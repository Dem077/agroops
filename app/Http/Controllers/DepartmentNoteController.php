<?php

namespace App\Http\Controllers;

use App\Services\BoardStore;
use App\Services\DepartmentNotes;
use App\Support\BoardSchema;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DepartmentNoteController extends Controller
{
    public function store(Request $request, string $department, BoardStore $store, DepartmentNotes $notes): RedirectResponse
    {
        Gate::authorize('edit-department', $department);
        $data = $request->validate(['date' => 'required|date_format:Y-m-d', 'department_note' => 'required|string|max:4000', 'client_token' => 'required|uuid']);
        $notes->share($request->user(), $department, $data['date'], $data['department_note'], $data['client_token'], $store);

        return back()->with('status', BoardSchema::DEPARTMENTS[$department].' note shared to the departments group chat.');
    }
}
