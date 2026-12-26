<?php

namespace App\Http\Controllers;

use App\Services\UndoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class UndoController extends Controller
{
    public function __invoke(Request $request, UndoService $undo): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:64']]);

        try {
            $count = $undo->apply($data['token'], $request->user());
        } catch (ValidationException $e) {
            // The button is in a message on any page, so the answer is one too.
            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $count === 1 ? 'Undone.' : $count . ' participants put back as they were.']);

        return back();
    }
}
