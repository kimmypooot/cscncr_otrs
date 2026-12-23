<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterParticipantRequest;
use App\Models\TrainingName;
use App\Services\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The legacy "Manage Training Names" window. HRD only. */
class TrainingNameController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('training-names/Index', [
            'names' => TrainingName::query()->orderBy('name')->orderBy('id')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // `type` is NOT NULL with no default, and nothing reads it.
        $entry = TrainingName::query()->forceCreate(['name' => $this->name($request), 'type' => '']);

        AuditLog::record('TRAINING_NAME_ADDED', 'training_name', $entry->id, after: ['name' => $entry->name]);

        return $this->done('Training name added.');
    }

    public function update(Request $request, TrainingName $trainingName): RedirectResponse
    {
        $before = $trainingName->name;
        $trainingName->forceFill(['name' => $this->name($request, $trainingName)])->save();

        AuditLog::recordChange(
            'TRAINING_NAME_UPDATED',
            'training_name',
            $trainingName->id,
            ['name' => $before],
            ['name' => $trainingName->name],
        );

        return $this->done('Training name updated.');
    }

    public function destroy(TrainingName $trainingName): RedirectResponse
    {
        $trainingName->delete();

        AuditLog::record('TRAINING_NAME_DELETED', 'training_name', $trainingName->id, before: ['name' => $trainingName->name]);

        return $this->done('Training name deleted.');
    }

    private function name(Request $request, ?TrainingName $current = null): string
    {
        $request->merge([
            'name' => RegisterParticipantRequest::foldToLatin1(trim(strip_tags((string) $request->input('name')))),
        ]);

        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:254',
                Rule::unique('otrs_list_trainings', 'name')->ignore($current),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! RegisterParticipantRequest::isLatin1Representable((string) $value)) {
                        $fail('This field contains a character that cannot be stored. Please use plain text.');
                    }
                },
            ],
        ], [
            'name.required' => 'Training name is required.',
            'name.unique'   => 'This training name is already on the list.',
        ])['name'];
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
