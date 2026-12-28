<?php

namespace App\Http\Controllers;

use App\Models\StaffMember;
use App\Models\User;
use App\Services\StaffRoster;
use App\Support\BoardSchema;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StaffController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['q' => 'nullable|string|max:100', 'department' => ['nullable', Rule::in(array_keys(BoardSchema::departments()))], 'letter' => ['nullable', Rule::in([...range('A', 'Z'), '#'])]]);
        $query = StaffMember::query()->with('user')->orderByRaw('LOWER(name)')->orderBy('id');
        if ($request->filled('department')) {
            $query->where('department', $request->input('department'));
        }
        if ($request->filled('letter')) {
            if ($request->input('letter') === '#') {
                $query->whereRaw("UPPER(LEFT(name, 1)) !~ '^[A-Z]$'");
            } else {
                $query->whereRaw('UPPER(LEFT(name, 1)) = ?', [$request->input('letter')]);
            }
        }
        if ($request->filled('q')) {
            $search = trim($request->input('q'));
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $phoneDigits = preg_match('/^[+0-9() .\/,;-]+$/', $search) ? preg_replace('/[^0-9]/', '', $search) : '';
            $query->where(function ($q) use ($term, $request, $phoneDigits) {
                $q->whereLike('name', $term)->orWhereLike('designation', $term)->orWhereLike('staff_number', $term);
                if ($request->user()->can('view-staff-contacts')) {
                    $q->orWhereLike('phone', $term)->orWhereLike('email', $term);
                    if ($phoneDigits !== '') {
                        $q->orWhereRaw("regexp_replace(phone, '[^0-9/,;]', '', 'g') LIKE ?", ['%'.$phoneDigits.'%']);
                    }
                }
            });
        }

        $page = $query->paginate(30)->withQueryString();

        return view($request->header('X-Directory-Partial') === '1' ? 'staff.results' : 'staff', ['members' => $page->getCollection(), 'page' => $page, 'departments' => BoardSchema::departments()]);
    }

    public function store(Request $request, string $department): RedirectResponse
    {
        Gate::authorize('manage-staff', $department);
        $data = $this->validated($request, $department);
        $position = (int) StaffMember::where('department', $department)->max('position') + 1;
        StaffMember::create([...$data, 'department' => $department, 'position' => $position]);

        return redirect()->route('staff.index', ['department' => $department])->with('status', 'Staff member added. Active staff appear automatically in daily attendance.');
    }

    public function update(Request $request, StaffMember $staffMember): RedirectResponse
    {
        Gate::authorize('manage-staff', $staffMember->department);
        $data = $this->validated($request, $staffMember->department, $staffMember->id);
        DB::transaction(function () use ($staffMember, $data) {
            $oldName = $staffMember->name;
            $staffMember->update($data);
            app(StaffRoster::class)->rename($staffMember->department, $oldName, $staffMember->name);
            if ($staffMember->user_id) {
                User::whereKey($staffMember->user_id)->update(['name' => $staffMember->name, 'designation' => $staffMember->designation, 'phone' => $staffMember->phone, ...($staffMember->email ? ['email' => $staffMember->email] : [])]);
            }
        });

        return redirect()->route('staff.index', ['department' => $staffMember->department])->with('status', 'Staff record updated. Historical attendance and assignments are preserved.');
    }

    private function validated(Request $request, string $department, ?int $id = null): array
    {
        $name = trim((string) $request->input('name'));
        $request->merge(['email' => $request->filled('email') ? mb_strtolower(trim((string) $request->input('email'))) : null, 'name' => $name, 'normalized_name' => mb_strtolower($name), 'active' => $request->boolean('active'), 'on_daily_board' => $request->boolean('on_daily_board', true)]);
        $emailRules = ['nullable', 'email:rfc', 'max:255'];
        $linkedUserId = $id ? StaffMember::find($id)?->user_id : null;
        if ($linkedUserId) {
            $emailRules[] = Rule::unique('users', 'email')->ignore($linkedUserId);
        }

        return $request->validate([
            'name' => 'required|string|max:200',
            'normalized_name' => ['required', Rule::unique('staff_members')->where('department', $department)->ignore($id)],
            'work_location' => 'nullable|string|max:150',
            'on_daily_board' => 'required|boolean',
            'designation' => 'nullable|string|max:120',
            'phone' => ['nullable', 'string', 'max:50', 'regex:/^[+0-9() .\/,;-]+$/'],
            'email' => $emailRules,
            'active' => 'required|boolean',
        ], ['normalized_name.unique' => 'This department already has a record for that name. Edit the existing record instead.']);
    }
}
