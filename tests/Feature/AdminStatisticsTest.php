<?php

namespace Tests\Feature;

use App\Models\DepartmentBoard;
use App\Models\StaffMember;
use App\Models\User;
use App\Services\AdminStatistics;
use App\Services\SalesAnalytics;
use App\Support\BoardSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminStatisticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_attendance_counts_recorded_statuses_only_and_rejects_ambiguous_duplicates(): void
    {
        StaffMember::create(['name' => 'Fixture Staff', 'normalized_name' => 'fixture staff', 'department' => 'production', 'staff_number' => '0501']);
        foreach (['2026-12-01' => 'P', '2026-12-02' => 'A', '2026-12-03' => 'L', '2026-12-04' => 'S', '2026-12-05' => 'O', '2026-12-06' => '', '2026-11-30' => 'P'] as $date => $status) {
            $data = BoardSchema::empty('production');
            $data['roster']['rows'][0] = ['Fixture Staff', $status, '', '', '', '', '', '', ''];
            DepartmentBoard::create(['date' => $date, 'department' => 'production', 'data' => $data]);
        }
        $result = app(AdminStatistics::class)->attendance('2026-12');
        $this->assertSame(['P' => 1, 'A' => 1, 'L' => 1, 'S' => 1, 'O' => 1], $result['rows']->first()['counts']);
        $data = BoardSchema::empty('production');
        $data['roster']['rows'][0] = ['Fixture Staff', 'P', '', '', '', '', '', '', ''];
        $data['roster']['rows'][1] = ['Fixture Staff', 'A', '', '', '', '', '', '', ''];
        DepartmentBoard::create(['date' => '2026-12-07', 'department' => 'production', 'data' => $data]);
        $result = app(AdminStatistics::class)->attendance('2026-12');
        $this->assertSame(1, $result['invalid']);
        $this->assertSame(5, array_sum($result['rows']->first()['counts']));
    }

    public function test_monthly_sales_find_highest_and_lowest_recorded_month_including_a_recorded_zero(): void
    {
        foreach (['2026-01-01' => '100', '2026-01-02' => '200', '2026-02-01' => '0', '2026-03-01' => '1,200.50', '2026-04-01' => 'invalid'] as $date => $sales) {
            $data = BoardSchema::empty('sales');
            $data['metrics'][0] = $sales;
            DepartmentBoard::create(['date' => $date, 'department' => 'sales', 'data' => $data]);
        }
        $result = app(AdminStatistics::class)->monthlySales(2026, 'main', app(SalesAnalytics::class));
        $this->assertSame(30000, $result['months'][0]['total']);
        $this->assertSame('March', $result['highest']->first()['label']);
        $this->assertSame(120050, $result['highest']->first()['total']);
        $this->assertSame('February', $result['lowest']->first()['label']);
        $this->assertSame(0, $result['months'][3]['recorded_days']);
        $this->actingAs(User::factory()->create())->get('/admin/dashboard')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/admin/dashboard?year=2026&month=2026-12')->assertOk()->assertSee('Highest month')->assertSee('March')->assertSee('February');
        $this->getJson('/admin/dashboard?month=bad')->assertUnprocessable();
    }
}
