<?php

namespace App\Http\Controllers;

use App\Http\Requests\HrdCalendarEventRequest;
use App\Models\HrdCalendarEvent;
use App\Models\Training;
use App\Services\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The HRD calendar: every training, plus entries HRD adds by hand.
 * Port of admin/hrd/hrd_calendar.php.
 *
 * Trainings are read-only here; they are edited under Training Programmes.
 */
class HrdCalendarController extends Controller
{
    public function index(Request $request): Response
    {
        $asked = (string) $request->query('month');
        $month = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $asked)
            ? CarbonImmutable::parse($asked . '-01')
            : CarbonImmutable::now('Asia/Manila')->startOfMonth();

        // Whole weeks, Sunday first: the grid shows its neighbours' edges.
        $from = $month->startOfWeek(CarbonImmutable::SUNDAY)->toDateString();
        $to = $month->endOfMonth()->endOfWeek(CarbonImmutable::SATURDAY)->toDateString();

        $trainings = Training::query()
            ->whereDate('start_date', '<=', $to)
            ->whereDate(DB::raw('COALESCE(end_date, start_date)'), '>=', $from)
            ->orderBy('start_date')
            ->orderBy('name')
            ->get()
            ->map(fn (Training $training): array => [
                'id'     => $training->id,
                'title'  => $training->name,
                'start'  => $training->start_date->format('Y-m-d'),
                'end'    => ($training->end_date ?? $training->start_date)->format('Y-m-d'),
                'status' => $training->status_trng,
            ]);

        $events = HrdCalendarEvent::query()
            ->whereDate('start', '<=', $to)
            ->whereDate('end', '>=', $from)
            ->orderBy('start')
            ->get()
            ->map(fn (HrdCalendarEvent $event): array => [
                'id'    => $event->id,
                'title' => $event->title,
                'start' => $event->start->format('Y-m-d\TH:i'),
                'end'   => $event->end->format('Y-m-d\TH:i'),
                'color' => $event->color,
            ]);

        return Inertia::render('hrd-calendar/Index', [
            'month'     => $month->format('Y-m'),
            'from'      => $from,
            'to'        => $to,
            'today'     => CarbonImmutable::now('Asia/Manila')->toDateString(),
            'trainings' => $trainings,
            'events'    => $events,
            'types'     => HrdCalendarEvent::TYPES,
        ]);
    }

    public function store(HrdCalendarEventRequest $request): RedirectResponse
    {
        $row = $this->row($request);
        [$months, $copies] = HrdCalendarEvent::RECURRENCES[$request->validated('recurrence')] ?? [0, 0];

        $rows = [];

        for ($i = 0; $i <= $copies; $i++) {
            // Counted from the original each time and clamped to the month's
            // end. The legacy stepped from the previous copy, so a monthly
            // entry on the 31st slid into the next month and stayed there.
            $rows[] = [
                ...$row,
                'start' => $row['start']->addMonthsNoOverflow($i * $months)->format('Y-m-d H:i:s'),
                'end'   => $row['end']->addMonthsNoOverflow($i * $months)->format('Y-m-d H:i:s'),
            ];
        }

        HrdCalendarEvent::query()->insert($rows);

        AuditLog::record('CALENDAR_EVENT_CREATED', 'hrd_calendar', after: $rows[0], detail: count($rows) . ' entry(ies)');

        return $this->done(count($rows) === 1 ? 'Added to the calendar.' : count($rows) . ' entries added to the calendar.');
    }

    public function update(HrdCalendarEventRequest $request, HrdCalendarEvent $event): RedirectResponse
    {
        $before = $event->attributesToArray();
        $event->forceFill($this->row($request))->save();

        AuditLog::recordChange('CALENDAR_EVENT_UPDATED', 'hrd_calendar', $event->id, $before, $event->attributesToArray());

        return $this->done('Calendar entry updated.');
    }

    /**
     * `future` also removes the later copies of a recurring entry. The table
     * has no series id, so copies are recognised by title, type and start time
     * of day. (The legacy matched on id, so it never removed any.)
     */
    public function destroy(Request $request, HrdCalendarEvent $event): RedirectResponse
    {
        $doomed = $request->boolean('future')
            ? HrdCalendarEvent::query()
                ->where('title', $event->title)
                ->where('color', $event->color)
                ->where('start', '>=', $event->start)
                ->whereTime('start', $event->start->format('H:i:s'))
            : HrdCalendarEvent::query()->whereKey($event->id);

        $count = $doomed->delete();

        AuditLog::record('CALENDAR_EVENT_DELETED', 'hrd_calendar', $event->id, before: $event->attributesToArray(), detail: $count . ' entry(ies)');

        return $this->done($count === 1 ? 'Calendar entry deleted.' : $count . ' calendar entries deleted.');
    }

    /** @return array{title:string, start:CarbonImmutable, end:CarbonImmutable, color:string} */
    private function row(HrdCalendarEventRequest $request): array
    {
        return [
            'title' => $request->validated('title'),
            'start' => CarbonImmutable::parse($request->validated('start')),
            'end'   => CarbonImmutable::parse($request->validated('end')),
            'color' => $request->validated('color'),
        ];
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
