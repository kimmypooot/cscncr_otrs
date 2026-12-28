<?php

namespace App\Http\Controllers;

use App\Services\TestRecordService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Temporary, HRD only: clears test records before the public opening. See TestRecordService. */
class TestRecordController extends Controller
{
    public function __construct(private readonly TestRecordService $records) {}

    public function index(): Response
    {
        return Inertia::render('test-records/Index', [
            'sections' => $this->records->sections(),
            'since'    => Carbon::parse(TestRecordService::SINCE)->format('F j, Y'),
        ]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'records'   => ['required', 'array', 'max:500'],
            'records.*' => ['string', 'regex:/^(' . implode('|', TestRecordService::KINDS) . '):[1-9]\d{0,9}$/'],
        ], ['records.required' => 'Tick at least one record to delete.']);

        $result = $this->records->delete(array_values($data['records']), $request->user());

        if ($result['deleted'] > 0) {
            Inertia::flash('toast', ['type' => 'success', 'message' => $result['deleted'] === 1 ? '1 test record deleted.' : "{$result['deleted']} test records deleted."]);
        }

        $errors = [];

        foreach ($result['refused'] as $i => $why) {
            $errors["refused_{$i}"] = $why;
        }

        return $errors === [] ? back() : back()->withErrors($errors);
    }
}
