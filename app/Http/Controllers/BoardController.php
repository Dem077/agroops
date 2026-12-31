<?php

namespace App\Http\Controllers;

use App\Models\AdminInstruction;
use App\Models\Conversation;
use App\Models\StaffMember;
use App\Models\User;
use App\Services\BoardStore;
use App\Services\SalesAnalytics;
use App\Support\BoardSchema;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class BoardController extends Controller
{
    public function index(Request $request, BoardStore $store, SalesAnalytics $analytics): View
    {
        $request->validate(['date' => 'nullable|date_format:Y-m-d', 'department' => ['nullable', Rule::in(array_keys(BoardSchema::DEPARTMENTS))], 'sales_basis' => ['nullable', Rule::in(['board', 'previous'])], 'sales_scope' => ['nullable', Rule::in(['main', 'all-centres', ...BoardSchema::CENTRES])]]);
        $date = $request->query('date') ?: now()->format('Y-m-d');

        $selectedDepartment = $request->routeIs('production') ? 'production' : ($request->query('department') ?: 'production');
        $remarkRecipients = [];
        $remarkAccounts = [];
        foreach (array_keys(BoardSchema::DEPARTMENTS) as $department) {
            $remarkRecipients[$department] = collect();
            $remarkAccounts[$department] = [];
            if ($request->user()->can('manage-staff', $department)) {
                $members = StaffMember::where('department', $department)->where('active', true)->where('on_daily_board', true)->whereNotNull('user_id')->select('user_id');
                $remarkRecipients[$department] = User::whereIn('id', $members)->where('id', '!=', $request->user()->id)->where('active', true)->whereNotNull('approved_at')->where('role', '!=', 'pending')->orderBy('name')->get();
                $remarkAccounts[$department] = StaffMember::where('department', $department)->whereIn('user_id', $remarkRecipients[$department]->modelKeys())->pluck('user_id', 'normalized_name')->all();
            }
        }

        return view('board', ['adminInstructions' => AdminInstruction::with('author')->whereJsonContains('departments', $selectedDepartment)->latest()->get(), 'salesAnalytics' => $selectedDepartment === 'sales' ? $analytics->forDate($date, $request->query('sales_basis') === 'previous', $request->query('sales_scope') ?: 'main') : null, 'productionGroup' => $request->user()->conversations()->where('system_key', Conversation::DEPARTMENT_GROUP)->first(), 'remarkRecipients' => $remarkRecipients, 'remarkAccounts' => $remarkAccounts, 'selectedDepartment' => $selectedDepartment, 'productionPage' => $selectedDepartment === 'production', 'date' => $date, ...$store->view($date)]);
    }

    public function analytics(Request $request, SalesAnalytics $analytics): JsonResponse
    {
        $data = $request->validate(['date' => 'required|date_format:Y-m-d', 'sales_basis' => ['nullable', Rule::in(['board', 'previous'])], 'sales_scope' => ['nullable', Rule::in(['main', 'all-centres', ...BoardSchema::CENTRES])]]);

        return response()->json($analytics->forDate($data['date'], ($data['sales_basis'] ?? 'board') === 'previous', $data['sales_scope'] ?? 'main'))->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, string $date, string $department, BoardStore $store): JsonResponse|RedirectResponse
    {
        Gate::authorize('edit-department', $department);
        validator(['date' => $date], ['date' => 'required|date_format:Y-m-d'])->validate();
        $currentData = $store->view($date)['sections'][$department]['data'];
        if (! $request->exists('data.roster') && is_array($request->input('data'))) {
            $request->merge(['data' => [...$request->input('data'), 'roster' => $currentData['roster']]]);
        }
        $keys = ['roster', 'tables', 'handoverRows', 'note'];
        if ($department === 'sales') {
            $keys[] = 'metrics';
        }
        if ($department === 'operations') {
            $keys[] = 'countedAt';
        }
        if (is_array($request->input('data.tables'))) {
            $input = $request->input('data');
            $currentTables = $store->view($date)['sections'][$department]['data']['tables'];
            $optionalTables = array_keys(BoardSchema::recordTables($department));
            if ($department === 'operations') {
                $optionalTables[] = 'work';
            }
            foreach ($optionalTables as $key) {
                if (! array_key_exists($key, $input['tables'])) {
                    $input['tables'][$key] = $currentTables[$key];
                }
            }
            $request->merge(['data' => $input]);
        }
        $rules = [
            'version' => 'required|integer|min:0',
            'data' => 'required|array:'.implode(',', $keys),
            'data.roster' => 'required|array:rows',
            'data.roster.rows' => 'required|array|min:1|max:200',
            'data.roster.rows.*' => 'required|array|size:9',
            'data.roster.rows.*.*' => 'nullable|string|max:2000',
            'data.roster.rows.*.1' => ['nullable', Rule::in(['P', 'L', 'S', 'O', 'A'])],
            'data.tables' => 'required|array:'.implode(',', array_keys(BoardSchema::tables($department))),
            'data.handoverRows' => 'required|array|min:1|max:200',
            'data.handoverRows.*' => 'required|array|size:5',
            'data.handoverRows.*.*' => 'nullable|string|max:2000',
        ];
        foreach (BoardSchema::tables($department) as $key => $table) {
            $rules["data.tables.$key"] = 'required|array:rows';
            $rules["data.tables.$key.rows"] = 'present|array|max:200';
            $rules["data.tables.$key.rows.*"] = 'required|array|size:'.count($table['headers']);
            $rules["data.tables.$key.rows.*.*"] = 'nullable|string|max:2000';
        }
        $rules['data.note'] = 'nullable|string|max:10000';
        if ($department === 'sales') {
            $rules['data.metrics'] = 'required|array|size:6';
            $rules['data.metrics.*'] = 'nullable|string|max:2000';
        }
        if ($department === 'operations') {
            $rules['data.countedAt'] = 'nullable|string|max:50';
        }
        foreach (array_keys(BoardSchema::tables($department)) as $key) {
            if ($request->input("data.tables.$key.rows") === null && $request->exists("data.tables.$key.rows")) {
                $input = $request->input('data');
                $input['tables'][$key]['rows'] = [];
                $request->merge(['data' => $input]);
            }
        }
        foreach (BoardSchema::recordTables($department) as $key => $table) {
            foreach ($table['headers'] as $column => $header) {
                $control = BoardSchema::control($header, $key);
                $field = "data.tables.$key.rows.*.$column";
                if ($control['type'] === 'number') {
                    $rules[$field] = ['nullable', 'numeric', 'between:'.($control['min'] === null ? '-1000000000' : '0').',1000000000'];
                } elseif ($control['type'] === 'date') {
                    $rules[$field] = 'nullable|date_format:Y-m-d';
                } elseif ($control['type'] === 'datetime-local') {
                    $rules[$field] = 'nullable|date_format:Y-m-d\TH:i';
                } elseif ($control['type'] === 'select') {
                    $rules[$field] = ['nullable', Rule::in(array_keys($control['options']))];
                }
            }
        }
        $validated = $request->validate($rules);
        $data = BoardSchema::calculateRecords($this->strings($validated['data']));
        if ($data['roster'] !== $currentData['roster']) {
            Gate::authorize('edit-schedule', $department);
        }
        if (! array_key_exists('note', $data)) {
            $data['note'] = $store->view($date)['sections'][$department]['data']['note'] ?? '';
        }
        $result = $store->saveDepartment($date, $department, $data, (int) $validated['version']);

        return $request->expectsJson() ? response()->json($result) : back()->with('status', 'Department saved.');
    }

    public function schedule(Request $request, string $date, string $department, BoardStore $store): JsonResponse|RedirectResponse
    {
        Gate::authorize('edit-schedule', $department);
        validator(['date' => $date], ['date' => 'required|date_format:Y-m-d'])->validate();
        $validated = $request->validate([
            'version' => 'required|integer|min:0',
            'data.roster' => 'required|array:rows',
            'data.roster.rows' => 'required|array|min:1|max:200',
            'data.roster.rows.*' => 'required|array|size:9',
            'data.roster.rows.*.*' => 'nullable|string|max:2000',
            'data.roster.rows.*.1' => ['nullable', Rule::in(['P', 'L', 'S', 'O', 'A'])],
        ]);
        $data = $store->view($date)['sections'][$department]['data'];
        $data['roster'] = $this->strings($validated['data']['roster']);
        $result = $store->saveDepartment($date, $department, $data, (int) $validated['version']);

        return $request->expectsJson() ? response()->json($result) : back()->with('status', 'Daily staff schedule saved.');
    }

    public function metadata(Request $request, string $date, BoardStore $store): JsonResponse|RedirectResponse
    {
        Gate::authorize('edit-metadata');
        validator(['date' => $date], ['date' => 'required|date_format:Y-m-d'])->validate();
        $validated = $request->validate(['version' => 'required|integer|min:0', 'site' => 'nullable|string|max:200', 'duty_lead' => 'nullable|string|max:200']);
        $result = $store->saveMetadata($date, $validated, (int) $validated['version']);

        return $request->expectsJson() ? response()->json($result) : back()->with('status', 'Board details saved.');
    }

    public function staff(Request $request, string $department, BoardStore $store): RedirectResponse
    {
        Gate::authorize('manage-staff', $department);
        $request->validate(['names' => 'nullable|string|max:20000', 'date' => 'required|date_format:Y-m-d']);
        $names = preg_split('/\R/u', $request->input('names') ?? '');
        validator(['names' => $names], ['names' => 'array|max:200', 'names.*' => 'nullable|string|max:200'])->validate();
        $store->saveStaff($department, array_map(fn ($name) => $name ?? '', $names));

        return redirect()->route('board', ['date' => $request->input('date'), 'department' => $department])->with('status', 'Staff list saved. Names appear on daily attendance boards.');
    }

    private function strings(array $data): array
    {
        $result = array_map(fn ($value) => is_array($value) ? $this->strings($value) : ($value ?? ''), $data);

        return count(array_filter(array_keys($result), 'is_string')) === 0 ? array_values($result) : $result;
    }
}
