<?php

namespace App\Http\Controllers;

use App\Models\AdminInstruction;
use App\Services\AdminStatistics;
use App\Services\SalesAnalytics;
use App\Support\BoardSchema;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

class AdminDashboardController extends Controller
{
    public function index(Request $request, AdminStatistics $statistics, SalesAnalytics $analytics): View
    {
        abort_unless($request->user()->role === 'admin', 403);
        $data = $request->validate(['month' => 'nullable|date_format:Y-m', 'year' => 'nullable|integer|between:2000,2100', 'department' => ['nullable', Rule::in(array_keys(BoardSchema::departments()))], 'q' => 'nullable|string|max:100', 'sales_scope' => ['nullable', Rule::in(['main', 'all-centres', ...BoardSchema::CENTRES])], 'page' => 'nullable|integer|min:1']);
        $month = $data['month'] ?? now()->format('Y-m');
        $year = (int) ($data['year'] ?? now()->year);
        $scope = $data['sales_scope'] ?? 'main';
        $attendance = $statistics->attendance($month);
        $rows = $attendance['rows']->filter(fn (array $row): bool => (! ($data['department'] ?? '') || $row['department'] === $data['department'])
            && (! ($data['q'] ?? '') || str_contains(mb_strtolower($row['name'].' '.$row['staff_number']), mb_strtolower($data['q']))))->values();
        $page = (int) ($data['page'] ?? 1);
        $staff = new LengthAwarePaginator($rows->forPage($page, 30)->values(), $rows->count(), 30, $page, ['path' => route('admin.dashboard'), 'query' => $request->query()]);

        return view('admin-dashboard', ['month' => $month, 'year' => $year, 'scope' => $scope, 'attendance' => $staff, 'invalidAttendance' => $attendance['invalid'], 'sales' => $statistics->monthlySales($year, $scope, $analytics), 'instructions' => AdminInstruction::with('author')->latest()->paginate(15, ['*'], 'instruction_page')]);
    }
}
