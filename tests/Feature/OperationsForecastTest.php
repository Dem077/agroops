<?php

namespace Tests\Feature;

use App\Models\DepartmentBoard;
use App\Models\User;
use App\Services\BoardStore;
use App\Support\BoardSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationsForecastTest extends TestCase
{
    use RefreshDatabase;

    public function test_operations_calendar_shows_tasks_on_their_days_and_staff_without_handover(): void
    {
        $data = BoardSchema::empty('operations');
        $data['tables']['work']['rows'] = [['Deliver harvest', 'Logistics', '2026-12-30T10:30', 'Duty lead', 'To do', 'Use refrigerated vehicle']];
        $data['roster']['rows'][0][0] = 'Scheduled operations staff';
        DepartmentBoard::create(['date' => '2026-12-28', 'department' => 'operations', 'data' => $data, 'version' => 1]);
        $response = $this->actingAs(User::factory()->create())->get('/?department=operations&date=2026-12-28')->assertOk()
            ->assertSee('Seven-day operations forecast')->assertSee('Daily staff schedule')->assertSee('Scheduled operations staff')
            ->assertDontSee('Handover / blockers / next-day actions');
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertCount(7, $xpath->query('//*[@data-operations-day]'));
        $this->assertStringContainsString('Deliver harvest', $xpath->query('//*[@data-operations-day="2026-12-30"]')->item(0)->textContent);
        $this->assertStringNotContainsString('Deliver harvest', $xpath->query('//*[@data-operations-day="2026-12-29"]')->item(0)->textContent);
        $next = app(BoardStore::class)->view('2026-12-29')['sections']['operations']['data'];
        $this->assertSame($data['tables']['work'], $next['tables']['work']);
        $this->actingAs(User::factory()->create(['role' => 'hod', 'department' => 'operations']))->putJson('/boards/2026-12-29/operations', ['version' => 0, 'data' => $next])->assertOk();
        $this->actingAs(User::factory()->create(['role' => 'hod', 'department' => 'sales']))->putJson('/boards/2026-12-29/operations', ['version' => 1, 'data' => $next])->assertForbidden();
    }

    public function test_older_operations_payloads_preserve_new_work_plans(): void
    {
        $data = BoardSchema::empty('operations');
        $data['tables']['work']['rows'] = [['Stock count', 'Inventory', '2026-12-30T09:00', '', 'To do', '']];
        DepartmentBoard::create(['date' => '2026-12-28', 'department' => 'operations', 'data' => $data, 'version' => 1]);
        $legacy = $data;
        unset($legacy['tables']['work']);
        $this->actingAs(User::factory()->create(['role' => 'hod', 'department' => 'operations']))->putJson('/boards/2026-12-28/operations', ['version' => 1, 'data' => $legacy])->assertOk();
        $this->assertSame($data['tables']['work'], DepartmentBoard::first()->data['tables']['work']);
    }
}
