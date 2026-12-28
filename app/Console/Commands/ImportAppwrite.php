<?php

namespace App\Console\Commands;

use App\Models\BoardMetadata;
use App\Models\DepartmentBoard;
use App\Models\StaffMember;
use App\Services\BoardStore;
use App\Support\BoardSchema;
use Dotenv\Dotenv;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ImportAppwrite extends Command
{
    protected $signature = 'warehouse:import-appwrite {--source=.env.appwrite.local : Private source environment file} {--dry-run : Read and validate without writing SQL data}';

    protected $description = 'Import Appwrite boards/staff into PostgreSQL without changing the source or overwriting existing SQL records';

    public function handle(BoardStore $store): int
    {
        $path = $this->option('source');
        if (! is_file($path)) {
            $this->error('Private source environment file not found.');

            return self::FAILURE;
        }
        $env = Dotenv::parse(file_get_contents($path));
        foreach (['APPWRITE_ENDPOINT', 'APPWRITE_PROJECT_ID', 'APPWRITE_API_KEY'] as $key) {
            if (empty($env[$key])) {
                $this->error("The private source file is missing $key.");

                return self::FAILURE;
            }
        }
        $database = $env['APPWRITE_DATABASE_ID'] ?? 'warehouse';
        $base = $env['APPWRITE_COLLECTION_ID'] ?? 'daily_boards';
        $client = Http::baseUrl(rtrim($env['APPWRITE_ENDPOINT'], '/'))->withHeaders(['X-Appwrite-Project' => $env['APPWRITE_PROJECT_ID'], 'X-Appwrite-Key' => $env['APPWRITE_API_KEY']])->timeout(30);
        $read = function (string $collection) use ($client, $database): array {
            $documents = [];
            $cursor = null;
            do {
                $queries = [json_encode(['method' => 'limit', 'values' => [100]]), json_encode(['method' => 'orderAsc', 'attribute' => '$id'])];
                if ($cursor) {
                    $queries[] = json_encode(['method' => 'cursorAfter', 'values' => [$cursor]]);
                }
                $response = $client->get("/databases/$database/collections/$collection/documents", ['queries' => $queries]);
                if ($response->status() === 404) {
                    return [];
                }
                if (! $response->successful()) {
                    throw new \RuntimeException('Source read failed (HTTP '.$response->status().'). Check the private endpoint/project/key.');
                }
                $page = $response->json('documents', []);
                array_push($documents, ...$page);
                $cursor = count($page) ? end($page)['$id'] : null;
            } while (count($page) === 100);

            return $documents;
        };
        $boards = [];
        $staff = [];
        $metadata = [];
        // Prefer the most recent department-split records over legacy shared snapshots.
        foreach ([...array_keys(BoardSchema::DEPARTMENTS), 'meta'] as $role) {
            foreach ($read($base.'_'.$role) as $document) {
                $data = json_decode($document['payload'], true, 512, JSON_THROW_ON_ERROR);
                if ($document['$id'] === 'staff' && $role !== 'meta') {
                    $staff[$role] = $data;
                } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $document['$id'])) {
                    if ($role === 'meta') {
                        $metadata[$document['$id']] = $data;
                    } else {
                        $boards[$document['$id']][$role] = $data;
                    }
                }
            }
        }
        foreach ($read($base) as $document) {
            $data = json_decode($document['payload'], true, 512, JSON_THROW_ON_ERROR);
            if (str_starts_with($document['$id'], 'staff-')) {
                $role = substr($document['$id'], 6);
                if (isset(BoardSchema::DEPARTMENTS[$role])) {
                    $staff[$role] ??= $data;
                }
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $document['$id'])) {
                $date = $document['$id'];
                foreach (BoardSchema::DEPARTMENTS as $role => $title) {
                    $key = $role === 'production' ? 'warehouse' : $role;
                    if (! isset($data[$key])) {
                        throw new \RuntimeException("Legacy board $date is missing $key; no records have been imported.");
                    }
                    $part = $data[$key];
                    $part['handoverRows'] = array_values(array_filter($data['handovers']['rows'] ?? [], fn ($row) => $this->owner($row) === $role));
                    if ($role === 'operations') {
                        foreach (['inventory', 'disposal', 'cleaning'] as $module) {
                            $part['tables'][$module] ??= $data['warehouse']['tables'][$module] ?? ['rows' => []];
                        }
                        $part['countedAt'] ??= $data['warehouse']['countedAt'] ?? '';
                    }
                    $boards[$date][$role] ??= $part;
                }
                $metadata[$date] ??= ['site' => $data['site'] ?? '', 'dutyLead' => $data['dutyLead'] ?? '', 'handoverRows' => array_values(array_filter($data['handovers']['rows'] ?? [], fn ($row) => ! $this->owner($row)))];
            }
        }
        // Normalize every record before opening the transaction, so malformed data cannot partially import.
        foreach ($boards as $date => &$parts) {
            foreach ($parts as $role => &$data) {
                $data = $this->normalize($role, $data);
            }
        }
        unset($parts, $data);
        foreach ($staff as $names) {
            if (! is_array($names) || collect($names)->contains(fn ($name) => ! is_string($name))) {
                throw new \RuntimeException('Invalid staff list; no data imported.');
            }
        }
        $this->info('Found '.array_sum(array_map('count', $boards)).' department snapshots, '.count($staff).' staff lists, and '.count($metadata).' metadata records.');
        if ($this->option('dry-run')) {
            $this->info('Dry run only. No source or destination data changed.');

            return self::SUCCESS;
        }
        $created = 0;
        DB::transaction(function () use ($boards, $staff, $metadata, $store, &$created) {
            foreach ($boards as $date => $parts) {
                foreach ($parts as $department => $data) {
                    $record = DepartmentBoard::firstOrCreate(['date' => $date, 'department' => $department], ['data' => $data, 'version' => 1]);
                    $created += (int) $record->wasRecentlyCreated;
                }
            }
            foreach ($metadata as $date => $data) {
                BoardMetadata::firstOrCreate(['date' => $date], ['site' => $data['site'] ?? '', 'duty_lead' => $data['dutyLead'] ?? '', 'legacy_handovers' => $data['handoverRows'] ?? [], 'version' => 1]);
            }
            foreach ($staff as $department => $names) {
                if (! StaffMember::where('department', $department)->exists()) {
                    $store->saveStaff($department, $names);
                }
            }
        });
        $this->info("Imported $created new department snapshots. Existing SQL data and Appwrite source were preserved.");

        return self::SUCCESS;
    }

    private function owner(array $row): ?string
    {
        $name = strtolower(trim($row[0] ?? ''));

        return $name === 'warehouse' ? 'production' : (array_key_exists($name, BoardSchema::DEPARTMENTS) ? $name : null);
    }

    private function normalize(string $role, array $source): array
    {
        $data = BoardSchema::empty($role);
        $rows = function (array $rows, int $columns): array {
            return array_values(array_map(function ($row) use ($columns) {
                if (! is_array($row)) {
                    throw new \RuntimeException('Invalid source table row.');
                }

                return array_map(fn ($cell) => (string) ($cell ?? ''), array_pad(array_slice(array_values($row), 0, $columns), $columns, ''));
            }, $rows));
        };
        $data['roster']['rows'] = $rows($source['roster']['rows'] ?? $data['roster']['rows'], 9);
        foreach (BoardSchema::tables($role) as $key => $definition) {
            $data['tables'][$key]['rows'] = $rows($source['tables'][$key]['rows'] ?? $data['tables'][$key]['rows'], count($definition['headers']));
        }
        $data['handoverRows'] = $rows($source['handoverRows'] ?? $data['handoverRows'], 5);
        if (! $data['handoverRows']) {
            $data['handoverRows'] = BoardSchema::empty($role)['handoverRows'];
        }
        foreach ($data['handoverRows'] as &$row) {
            $row[0] = BoardSchema::DEPARTMENTS[$role];
        }
        if ($role === 'operations') {
            $data['countedAt'] = (string) ($source['countedAt'] ?? '');
        }
        if ($role === 'sales') {
            $data['metrics'] = $rows([$source['metrics'] ?? []], 6)[0];
        }

        return $data;
    }
}
