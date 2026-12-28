<?php

namespace Tests\Feature;

use App\Models\DepartmentBoard;
use App\Models\User;
use App\Services\BoardStore;
use App\Support\BoardSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesForecastTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_forecast_shows_seven_days_of_dispatches_and_followups_without_handover(): void
    {
        $data = BoardSchema::empty('sales');
        $data['tables']['orders']['rows'] = [
            ['Tuesday buyer', 'Papaya · 50 kg', '2026-12-29T10:30', 'Sales lead', 'To do'],
            ['Friday buyer', 'Bananas · 80 kg', '2027-01-01T09:00', 'Sales officer', 'Doing'],
            ['Legacy buyer', 'Legacy quantity', 'Before lunch', 'Previous owner', 'Hold'],
        ];
        $data['tables']['contacts']['rows'][0] = ['Follow-up buyer', '09:00', 'Follow-up', 'Confirm next order', 'Sales lead', '2026-12-31T11:00'];
        $data['handoverRows'][0][1] = 'Historic handover retained';
        $data['roster']['rows'][0][0] = 'Scheduled sales staff';
        DepartmentBoard::create(['date' => '2026-12-28', 'department' => 'sales', 'data' => $data, 'version' => 1]);
        $response = $this->actingAs(User::factory()->create())->get('/?department=sales&date=2026-12-28')->assertOk()
            ->assertSee('Seven-day sales forecast')->assertSee('Daily staff schedule')->assertSee('Scheduled sales staff')
            ->assertDontSee('Handover / blockers / next-day actions')->assertDontSee('Orders &amp; dispatches', false)->assertDontSee('Customer follow-ups');
        $this->assertSame('Before lunch', DepartmentBoard::first()->data['tables']['orders']['rows'][2][2]);
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertCount(7, $xpath->query('//*[@data-sales-day]'));
        $tuesday = $xpath->query('//*[@data-sales-day="2026-12-29"]')->item(0)->textContent;
        $thursday = $xpath->query('//*[@data-sales-day="2026-12-31"]')->item(0)->textContent;
        $friday = $xpath->query('//*[@data-sales-day="2027-01-01"]')->item(0)->textContent;
        $this->assertStringContainsString('Tuesday buyer', $tuesday);
        $this->assertStringContainsString('10:30', $tuesday);
        $this->assertStringContainsString('Papaya · 50 kg', $tuesday);
        $this->assertStringContainsString('Follow-up buyer', $thursday);
        $this->assertStringContainsString('Confirm next order', $thursday);
        $this->assertStringContainsString('Friday buyer', $friday);
        $this->assertStringNotContainsString('Tuesday buyer', $friday);
        $response->assertDontSee('data-sales-plan-day')->assertDontSee('data-remove-sales-row');
    }

    public function test_sales_plans_save_dates_and_keep_legacy_handover_and_metrics(): void
    {
        $hod = User::factory()->create(['role' => 'hod', 'department' => 'sales']);
        $data = BoardSchema::empty('sales');
        $data['tables']['orders']['rows'] = [['Planned buyer', 'Cucumber · 30 kg', '2026-12-30T13:00', 'Sales lead', 'To do']];
        $data['tables']['contacts']['rows'] = [['Next buyer', '09:00', 'Follow-up', 'Confirm order', 'Sales lead', '2026-12-31T09:00']];
        $data['metrics'][0] = '1000';
        $data['handoverRows'][0][1] = 'Retained historic handover';
        $this->actingAs($hod)->putJson('/boards/2026-12-28/sales', ['version' => 0, 'data' => $data])->assertOk()->assertJsonPath('version', 1);
        $this->assertSame($data['tables'], DepartmentBoard::first()->data['tables']);
        $this->assertSame('1000', DepartmentBoard::first()->data['metrics'][0]);
        $this->assertSame('Retained historic handover', DepartmentBoard::first()->data['handoverRows'][0][1]);
        $this->get('/?department=sales&date=2026-12-28')->assertOk()->assertSee('data-sales-plan-day', false)->assertSee('data-remove-sales-row', false)->assertDontSee('Handover / blockers / next-day actions');
        $this->actingAs(User::factory()->create(['role' => 'hod', 'department' => 'production']))->putJson('/boards/2026-12-28/sales', ['version' => 1, 'data' => $data])->assertForbidden();
    }

    public function test_sales_orders_and_followups_continue_into_new_day_while_daily_totals_reset(): void
    {
        $data = BoardSchema::empty('sales');
        $data['tables']['orders']['rows'] = [['Future buyer', 'Papaya', '2026-12-30T10:00', 'Lead', 'To do']];
        $data['tables']['contacts']['rows'][0][5] = '2026-12-31T09:00';
        $data['metrics'][0] = '1500';
        DepartmentBoard::create(['date' => '2026-12-28', 'department' => 'sales', 'data' => $data, 'version' => 4]);
        $view = app(BoardStore::class)->view('2026-12-29')['sections']['sales'];
        $this->assertNull($view['record']);
        $this->assertSame($data['tables'], $view['data']['tables']);
        $this->assertSame('', $view['data']['metrics'][0]);
        $this->assertDatabaseCount('department_boards', 1);
        $this->assertSame(4, DepartmentBoard::first()->version);
        $this->assertSame('1500', DepartmentBoard::first()->data['metrics'][0]);
    }

    public function test_removing_all_sales_entries_persists_empty_lists_without_restoring_old_plans(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'hod', 'department' => 'sales']));
        $data = BoardSchema::empty('sales');
        $data['tables']['orders']['rows'] = [['Buyer', 'Crop', '2026-12-30T09:00', '', 'To do']];
        $this->putJson('/boards/2026-12-28/sales', ['version' => 0, 'data' => $data])->assertOk();
        $data['tables']['orders']['rows'] = null;
        $data['tables']['contacts']['rows'] = null;
        $this->putJson('/boards/2026-12-28/sales', ['version' => 1, 'data' => $data])->assertOk();
        $this->assertSame([], DepartmentBoard::first()->data['tables']['orders']['rows']);
        $view = app(BoardStore::class)->view('2026-12-29')['sections']['sales'];
        $this->assertSame([], $view['data']['tables']['orders']['rows']);
        $this->assertSame([], $view['data']['tables']['contacts']['rows']);
    }

    public function test_sales_summary_formats_read_only_totals_and_preserves_editable_values(): void
    {
        $data = BoardSchema::empty('sales');
        $data['metrics'] = ['12345.50', '80.25', '7', '3', '12', '<b>Legacy total</b>'];
        DepartmentBoard::create(['date' => '2026-12-28', 'department' => 'sales', 'data' => $data, 'version' => 1]);
        $this->actingAs(User::factory()->create())->get('/?department=sales&date=2026-12-28')->assertOk()
            ->assertSee('12,345.50')->assertSee('80.25')->assertSee('<b>Legacy total</b>')->assertDontSee('<b>Legacy total</b>', false);
        $response = $this->actingAs(User::factory()->create(['role' => 'hod', 'department' => 'sales']))->get('/?department=sales&date=2026-12-28')->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $value = $xpath->query('//input[@name="data[metrics][0]"]')->item(0);
        $this->assertSame('12345.50', $value->getAttribute('value'));
        $this->assertSame('any', $value->getAttribute('step'));
        $this->assertSame('Sales value · MVR', $value->getAttribute('aria-label'));
        $this->assertSame($data['metrics'], DepartmentBoard::first()->data['metrics']);
    }
}
