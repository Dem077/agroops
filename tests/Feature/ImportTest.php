<?php

namespace Tests\Feature;

use App\Models\DepartmentBoard;
use App\Support\BoardSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_keeps_source_data_and_existing_sql_records_and_supports_dry_run(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'warehouse-import-');
        file_put_contents($path, "APPWRITE_ENDPOINT=https://appwrite.test/v1\nAPPWRITE_PROJECT_ID=fixture\nAPPWRITE_API_KEY=fixture-key\n");
        $source = BoardSchema::empty('production');
        $source['roster']['rows'][0] = ['Imported staff', 'P', 'Harvest', '', '', '', '', '', ''];
        $source['tables']['forecast']['rows'] = [['Farmer', 'Papaya', '25', '2026-12-28', '2026-12-29T08:00', 'Lead']];
        Http::preventStrayRequests();
        Http::fake(function ($request) use ($source) {
            if (str_contains($request->url(), '/daily_boards_production/')) {
                return Http::response(['documents' => [['$id' => '2026-12-28', 'payload' => json_encode($source)], ['$id' => 'staff', 'payload' => '["Imported staff"]']]]);
            }

            return Http::response(['documents' => []]);
        });
        try {
            $this->artisan('warehouse:import-appwrite', ['--source' => $path, '--dry-run' => true])->assertSuccessful();
            $this->assertDatabaseCount('department_boards', 0);
            $this->artisan('warehouse:import-appwrite', ['--source' => $path])->assertSuccessful();
            $this->assertSame('Imported staff', DepartmentBoard::first()->data['roster']['rows'][0][0]);
            $this->assertSame('Papaya', DepartmentBoard::first()->data['tables']['forecast']['rows'][0][1]);
            $this->assertDatabaseHas('staff_members', ['department' => 'production', 'name' => 'Imported staff']);
            $record = DepartmentBoard::first();
            $changed = $record->data;
            $changed['roster']['rows'][0][2] = 'Updated in Laravel';
            $record->update(['data' => $changed]);
            $this->artisan('warehouse:import-appwrite', ['--source' => $path])->assertSuccessful();
            $this->assertDatabaseCount('department_boards', 1);
            $this->assertDatabaseCount('staff_members', 1);
            $this->assertSame('Updated in Laravel', DepartmentBoard::first()->data['roster']['rows'][0][2]);
            Http::assertSent(fn ($request) => $request->method() === 'GET');
            Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
        } finally {
            unlink($path);
        }
    }
}
