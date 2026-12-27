<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateEventPageRequest;
use App\Models\EventPage;
use App\Models\Training;
use App\Models\TrainingSpeaker;
use App\Services\AttendanceService;
use App\Services\AuditLog;
use App\Support\LandingContent;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Where HRD writes the public page of a special event. */
class EventPageController extends Controller
{
    public function edit(Training $training): Response
    {
        abort_unless($training->isSpecialEvent(), 404);
        $page = EventPage::of($training);

        return Inertia::render('event-page/Edit', [
            'heading'   => $training->heading(),
            'published' => $training->isPublished(),
            'days'      => array_map(fn ($date): string => $date->format('F j'), AttendanceService::dates($training)),
            'experts'   => TrainingSpeaker::query()->where('training_id', $training->id)->count(),
            'page'      => [
                'poster'       => $page?->poster,
                'poster_alt'   => $page->poster_alt ?? '',
                'programme'    => $page->programme ?? [],
                'show_experts' => $page->show_experts ?? true,
            ],
        ]);
    }

    public function update(UpdateEventPageRequest $request, Training $training): RedirectResponse
    {
        abort_unless($training->isSpecialEvent(), 404);
        $data = $request->validated();
        $before = EventPage::of($training);
        $old = $before?->poster;
        $poster = $request->hasFile('file') ? LandingContent::storePhoto($request->file('file')) : ($data['src'] ?? null);

        $after = EventPage::query()->updateOrCreate(['training_id' => $training->id], [
            'poster'       => $poster,
            'poster_alt'   => $poster === null ? null : $data['poster_alt'],
            'programme'    => array_map(fn (array $row): array => ['day' => (int) $row['day'], 'time' => (string) ($row['time'] ?? ''), 'title' => $row['title']], $data['programme'] ?? []),
            'show_experts' => $request->boolean('show_experts'),
            'updated_by'   => (string) $request->user()?->username,
        ]);

        if ($old !== null && $old !== $poster) {
            LandingContent::deletePhoto($old);
        }

        $kept = ['poster', 'poster_alt', 'programme', 'show_experts'];
        AuditLog::record('EVENT_PAGE_CHANGED', 'training', $training->id, before: $before?->only($kept) ?? [], after: $after->only($kept), detail: $training->name);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Event page saved.']);

        return back();
    }
}
