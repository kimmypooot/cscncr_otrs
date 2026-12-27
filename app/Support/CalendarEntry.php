<?php

namespace App\Support;

use App\Models\Participant;
use App\Models\Training;

/**
 * A registration as an entry for the participant's own calendar. All day,
 * because no training has a time on record. Calendars are often shared, so it
 * holds no name and no online link.
 */
class CalendarEntry
{
    private function __construct(
        private readonly int $id,
        private readonly string $title,
        private readonly string $place,
        /** Ymd. */
        private readonly string $start,
        /** Ymd, the day after the last one: calendars leave the end date out. */
        private readonly string $end,
    ) {}

    /** Null when there is nothing left to attend. */
    public static function of(Participant $participant, ?Training $training): ?self
    {
        $start = $participant->training_start_date;
        $end = $participant->training_end_date ?? $start;

        if ($start === null
            || $end->toDateString() < now('Asia/Manila')->toDateString()
            || in_array($participant->status, [Participant::STATUS_CANCELLED, Participant::STATUS_NOT_QUALIFIED], true)
            || in_array($training?->status_trng, [Training::CYCLE_CANCELLED, Training::CYCLE_SCHEDULED], true)) {
            return null;
        }

        return new self(
            $participant->id,
            (string) $participant->training,
            (string) $training?->location,
            $start->format('Ymd'),
            $end->copy()->addDay()->format('Ymd'),
        );
    }

    public function google(): string
    {
        return 'https://calendar.google.com/calendar/render?' . http_build_query([
            'action'   => 'TEMPLATE',
            'text'     => $this->title,
            'dates'    => $this->start . '/' . $this->end,
            'location' => $this->place,
            'details'  => $this->details(),
        ]);
    }

    /** An iCalendar file (RFC 5545), for Outlook, Apple and phone calendars. */
    public function ics(): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//CSC NCR//OTRS//EN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            // The same each time, so adding it again replaces the earlier entry.
            'UID:registration-' . $this->id . '@' . parse_url((string) config('app.url'), PHP_URL_HOST),
            'DTSTAMP:' . now('UTC')->format('Ymd\THis\Z'),
            'DTSTART;VALUE=DATE:' . $this->start,
            'DTEND;VALUE=DATE:' . $this->end,
            'SUMMARY:' . self::escape($this->title),
            'LOCATION:' . self::escape($this->place),
            'DESCRIPTION:' . self::escape($this->details()),
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
    }

    private function details(): string
    {
        return 'See My Trainings for your payment, QR code and online link: ' . route('my-trainings.index');
    }

    private static function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n', '\n'], $text);
    }

    /** At most 75 bytes a line, never cutting a letter in two. */
    private static function fold(string $line): string
    {
        $folded = '';

        while (strlen($line) > 74) {
            $part = mb_strcut($line, 0, 74, 'UTF-8');
            $folded .= $part . "\r\n ";
            $line = substr($line, strlen($part));
        }

        return $folded . $line;
    }
}
