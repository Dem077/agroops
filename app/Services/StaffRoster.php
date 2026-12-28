<?php

namespace App\Services;

use App\Models\DepartmentBoard;

class StaffRoster
{
    public function rename(string $department, string $oldName, string $newName): void
    {
        if ($oldName === $newName) {
            return;
        }
        $boards = DepartmentBoard::where('department', $department)->where('date', '>=', today()->format('Y-m-d'))->lockForUpdate()->get();
        foreach ($boards as $board) {
            $data = $board->data;
            $changed = false;
            foreach ($data['roster']['rows'] as &$row) {
                if (mb_strtolower(trim($row[0] ?? '')) === mb_strtolower($oldName)) {
                    $row[0] = $newName;
                    $changed = true;
                }
            }
            unset($row);
            if ($changed) {
                $board->update(['data' => $data, 'version' => $board->version + 1]);
            }
        }
    }
}
