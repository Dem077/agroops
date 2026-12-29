<?php

namespace Tests\Feature;

use App\Models\DepartmentBoard;
use App\Models\User;
use App\Services\BoardStore;
use App\Support\BoardSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DistributionRecordsTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_requests_communications_and_prices_save_and_continue_to_the_next_day(): void
    {
        $data = BoardSchema::empty('production');
        $data['tables']['islandRequests']['rows'] = [['L. Gaadhoo', 'Fuel', 'Generator fuel', '50', 'litre', '1500', '2027-01-02', 'Requested']];
        $data['tables']['coordinatorLog']['rows'] = [['2026-12-29T10:30', 'F. Magoodhoo', 'Island coordinator', 'Coordinator', 'Procurement', '<script>alert(1)</script>']];
        $data['tables']['islandPrices']['rows'] = [['2026-12-29', 'L. Gaadhoo', 'Cucumber', 'kg', '25.50', 'Confirmed by coordinator']];
        $this->actingAs(User::factory()->create(['role' => 'hod', 'department' => 'production']))->putJson('/boards/2026-12-29/production', ['version' => 0, 'data' => $data])->assertOk();
        $this->assertSame($data['tables'], DepartmentBoard::first()->data['tables']);
        $next = app(BoardStore::class)->view('2026-12-30')['sections']['production']['data'];
        $this->assertSame($data['tables'], $next['tables']);
        $this->get('/production?date=2026-12-30')->assertOk()->assertSee('L. Gaadhoo requests &amp; utilities', false)
            ->assertSee('Island coordinator communications')->assertSee('Island crop selling prices')->assertSee('Generator fuel')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_centre_stock_calculates_closing_and_carries_only_the_balance_into_a_new_day(): void
    {
        $data = BoardSchema::empty('operations');
        $data['tables']['centreInventory']['rows'] = [['F. Magoodhoo', 'Papaya', 'kg', '100', '25', '30', '5', '-2', '999']];
        $this->actingAs(User::factory()->create(['role' => 'hod', 'department' => 'operations']))->putJson('/boards/2026-12-29/operations', ['version' => 0, 'data' => $data])->assertOk();
        $this->assertSame('88.00', DepartmentBoard::first()->data['tables']['centreInventory']['rows'][0][8]);
        $next = app(BoardStore::class)->view('2026-12-30')['sections']['operations']['data'];
        $this->assertSame(['F. Magoodhoo', 'Papaya', 'kg', '88.00', '', '', '', '', '88.00'], $next['tables']['centreInventory']['rows'][0]);
        $this->get('/?department=operations&date=2026-12-29')->assertOk()->assertSee('Distribution centres inventory')->assertSee('F. Magoodhoo');
    }

    public function test_centre_sales_calculate_totals_and_chart_without_double_counting_main_sales_or_carrying_sales_forward(): void
    {
        $data = BoardSchema::empty('sales');
        $data['metrics'][0] = '2000';
        $data['tables']['centreSales']['rows'] = [
            ['F. Magoodhoo', 'Cucumber', 'kg', '12.5', '20', '999'],
            ['L. Gan', 'Coconut', 'piece', '10', '15', '999'],
        ];
        $this->actingAs(User::factory()->create(['role' => 'hod', 'department' => 'sales']))->putJson('/boards/2026-12-29/sales', ['version' => 0, 'data' => $data])->assertOk();
        $this->assertSame('250.00', DepartmentBoard::first()->data['tables']['centreSales']['rows'][0][5]);
        $this->getJson('/sales/analytics?date=2026-12-29')->assertOk()->assertJsonPath('currentTotal', 200000);
        $this->getJson('/sales/analytics?date=2026-12-29&sales_scope=all-centres')->assertOk()->assertJsonPath('currentTotal', 40000);
        $this->getJson('/sales/analytics?date=2026-12-29&sales_scope=F.%20Magoodhoo')->assertOk()->assertJsonPath('currentTotal', 25000);
        $next = app(BoardStore::class)->view('2026-12-30')['sections']['sales']['data'];
        $this->assertSame([], $next['tables']['centreSales']['rows']);
        $this->assertSame('', $next['metrics'][0]);
        $this->get('/?department=sales&date=2026-12-29')->assertOk()->assertSee('Distribution centre sales')->assertSee('All distribution centres');
    }

    public function test_legacy_payload_keeps_new_records_and_explicit_empty_rows_remove_them(): void
    {
        $data = BoardSchema::empty('production');
        $data['tables']['islandRequests']['rows'] = [['L. Gaadhoo', 'Food order', 'Staff meals', '', '', '', '', 'Requested']];
        DepartmentBoard::create(['date' => '2026-12-29', 'department' => 'production', 'data' => $data, 'version' => 1]);
        $legacy = $data;
        foreach (array_keys(BoardSchema::recordTables('production')) as $key) {
            unset($legacy['tables'][$key]);
        }
        $this->actingAs(User::factory()->create(['role' => 'hod', 'department' => 'production']))->putJson('/boards/2026-12-29/production', ['version' => 1, 'data' => $legacy])->assertOk();
        $this->assertSame($data['tables']['islandRequests'], DepartmentBoard::first()->data['tables']['islandRequests']);
        $data['tables']['islandRequests']['rows'] = null;
        $this->putJson('/boards/2026-12-29/production', ['version' => 2, 'data' => $data])->assertOk();
        $this->assertSame([], DepartmentBoard::first()->data['tables']['islandRequests']['rows']);
    }

    public function test_empty_sections_explain_entry_fields_and_permissions_without_creating_fake_records(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'staff', 'department' => 'production']))->get('/production?date=2026-12-29')->assertOk()
            ->assertSee('No Gaadhoo requests yet')->assertSee('No communications logged yet')->assertSee('No crop prices recorded yet')
            ->assertSee('<th scope="col">Communication regarding</th>', false)->assertSee('Selling price · MVR')
            ->assertSee('The Production HOD or an administrator adds entries here.')->assertSee('View only')->assertDontSee('data-add-record', false);
        $this->actingAs(User::factory()->create(['role' => 'hod', 'department' => 'production']))->get('/production?date=2026-12-29')->assertOk()
            ->assertSee('+ Add request')->assertSee('+ Log communication')->assertSee('+ Add crop price')
            ->assertSee('data-record-template', false)->assertSee('Changes save automatically.');
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/?department=operations&date=2026-12-29')->assertOk()
            ->assertSee('No centre stock recorded yet')->assertSee('+ Add stock record');
        $this->assertDatabaseCount('department_boards', 0);
    }

    public function test_empty_table_grid_contains_only_display_placeholders_and_not_saved_inputs(): void
    {
        $response = $this->actingAs(User::factory()->create(['role' => 'hod', 'department' => 'production']))->get('/production?date=2026-12-29')->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $rows = $xpath->query('//*[@data-record-section="islandRequests"]//*[@data-record-rows]//tr[contains(@class,"table-placeholder-row")]');
        $this->assertCount(3, $rows);
        foreach ($rows as $row) {
            $this->assertCount(9, $xpath->query('./td', $row));
            $this->assertCount(0, $xpath->query('.//input|.//select|.//textarea|.//button', $row));
            $this->assertCount(9, $xpath->query('.//span[text()="—"]', $row));
        }
        $this->assertDatabaseCount('department_boards', 0);
    }

    public function test_new_records_reject_invalid_centres_crops_numbers_dates_and_cross_department_writes(): void
    {
        $data = BoardSchema::empty('sales');
        $data['tables']['centreSales']['rows'] = [['Unknown', 'Unknown', 'kg', '-1', 'NaN', '']];
        $this->actingAs(User::factory()->create(['role' => 'hod', 'department' => 'sales']))->putJson('/boards/2026-12-29/sales', ['version' => 0, 'data' => $data])
            ->assertUnprocessable()->assertJsonValidationErrors(['data.tables.centreSales.rows.0.0', 'data.tables.centreSales.rows.0.1', 'data.tables.centreSales.rows.0.3', 'data.tables.centreSales.rows.0.4']);
        $data = BoardSchema::empty('production');
        $data['tables']['islandRequests']['rows'] = [['L. Gaadhoo', 'Fuel', '', '', '', '', 'bad date', 'Unknown']];
        $this->putJson('/boards/2026-12-29/production', ['version' => 0, 'data' => $data])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'hod', 'department' => 'production']))->putJson('/boards/2026-12-29/production', ['version' => 0, 'data' => $data])
            ->assertUnprocessable()->assertJsonValidationErrors(['data.tables.islandRequests.rows.0.6', 'data.tables.islandRequests.rows.0.7']);
        $this->assertDatabaseCount('department_boards', 0);
    }
}
