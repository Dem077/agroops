<?php

namespace App\Http\Controllers;

use App\Services\BoardStore;
use App\Services\DepartmentNotes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProductionNoteController extends Controller
{
    public function store(Request $request, BoardStore $store, DepartmentNotes $notes): RedirectResponse
    {
        Gate::authorize('edit-department', 'production');
        $data = $request->validate(['date' => 'required|date_format:Y-m-d', 'production_note' => 'required|string|max:4000', 'client_token' => 'required|uuid']);
        $notes->share($request->user(), 'production', $data['date'], $data['production_note'], $data['client_token'], $store);

        return back()->with('status', 'Production note shared to the departments group chat.');
    }
}
