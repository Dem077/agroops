<?php

namespace Tests\Feature;

use App\Models\DepartmentBoard;
use App\Models\User;
use App\Support\BoardSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_charts_use_saved_daily_sales_and_compare_matching_month_periods(): void
    {
        foreach (['2026-11-01' => '100', '2026-11-29' => '900', '2026-12-01' => '1,200.50', '2026-12-02' => '0', '2026-12-03' => 'invalid', '2026-12-04' => '999'] as $date => $value) {
            $data = BoardSchema::empty('sales');
            $data['metrics'][0] = $value;
            DepartmentBoard::create(['date' => $date, 'department' => 'sales', 'data' => $data, 'version' => 1]);
        }
        $this->actingAs(User::factory()->create())->getJson('/sales/analytics?date=2026-12-03')->assertOk()
            ->assertJsonPath('current.0', 120050)->assertJsonPath('current.1', 0)->assertJsonPath('current.2', null)
            ->assertJsonPath('current.3', null)->assertJsonPath('currentTotal', 120050)
            ->assertJsonPath('previousComparableTotal', 10000)->assertJsonPath('previousFullTotal', 100000)
            ->assertJsonPath('latestDate', '2026-12-02')->assertJsonPath('priorDayValue', 120050)
            ->assertJsonPath('dailyChange', -100)->assertJsonPath('invalidEntries', 1);
        $this->get('/?department=sales&date=2026-12-03')->assertOk()->assertSee('Sales trends')->assertSee('data-sales-analytics', false);
    }

    public function test_previous_day_reporting_handles_month_and_year_boundary_without_rewriting_entries(): void
    {
        $data = BoardSchema::empty('sales');
        $data['metrics'][0] = '125.25';
        DepartmentBoard::create(['date' => '2027-01-01', 'department' => 'sales', 'data' => $data, 'version' => 1]);
        $this->actingAs(User::factory()->create())->getJson('/sales/analytics?date=2027-01-01&sales_basis=previous')->assertOk()
            ->assertJsonPath('asOf', '2026-12-31')->assertJsonPath('current.30', 12525)->assertJsonPath('latestDate', '2026-12-31')
            ->assertJsonPath('priorDayValue', null)->assertJsonPath('dailyChange', null);
        $this->assertSame('125.25', DepartmentBoard::first()->data['metrics'][0]);
        $this->assertDatabaseCount('department_boards', 1);
    }

    public function test_analytics_requires_sign_in_and_valid_parameters(): void
    {
        $this->getJson('/sales/analytics?date=2026-12-03')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/sales/analytics?date=bad')->assertUnprocessable();
        $this->getJson('/sales/analytics?date=2026-12-03&sales_basis=bad')->assertUnprocessable();
    }
}
