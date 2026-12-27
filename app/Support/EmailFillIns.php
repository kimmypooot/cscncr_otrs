<?php

namespace App\Support;

use App\Mail\ParticipantNotice;
use App\Models\Participant;
use App\Models\Training;

/** The {fill_ins} of an email template: the list shown to HRD, the check on saving, and the values. */
final class EmailFillIns
{
    /** Usable in the subject and the message. */
    public const TEXT = [
        'participant_name' => 'First and last name',
        'first_name'       => 'First name',
        'training_title'   => 'Training name',
        'training_dates'   => 'Training dates',
        'venue'            => 'Venue or platform',
        'fee'              => 'Registration fee',
        'payment_status'   => 'Payment status, such as Pending',
        'payment_deadline' => '"on or before" the deadline, or "as soon as possible" once it has passed',
        'deadline_note'    => 'A sentence giving the registration deadline, or nothing once it has passed',
    ];

    /** Usable in the message only. Each is set on its own line. */
    public const BLOCKS = [
        'proof_button' => 'Button for uploading proof of payment',
        'bank_details' => 'Bank account to pay to',
        'signature'    => 'Signature and disclaimer',
    ];

    /** Only staff sending the Zoom Link email are asked for a link and files. */
    public const ZOOM = [
        'zoom_link'        => 'The Zoom link',
        'zoom_button'      => 'Button for joining the meeting',
        'attachments_note' => 'A sentence about the attached files, or nothing when there are none',
    ];

    /** @return array<string,string> name => description */
    public static function for(?string $code, bool $subject = false): array
    {
        return match (true) {
            $subject                              => self::TEXT,
            $code === ParticipantNotice::ZOOM_LINK => [...self::TEXT, ...self::ZOOM, ...self::BLOCKS],
            default                               => [...self::TEXT, ...self::BLOCKS],
        };
    }

    /** @param  array<string,string>  $allowed */
    public static function problem(string $text, array $allowed): ?string
    {
        $rest = str_replace(array_map(fn (string $name) => '{' . $name . '}', array_keys($allowed)), '', $text);

        if (preg_match('/\{[^{}\s]*\}?|\}/', $rest, $found) !== 1) {
            return null;
        }

        return strlen($found[0]) > 2
            ? $found[0] . ' is not a fill-in that can be used here. Check its spelling against the list.'
            : 'There is a stray { or }. Those are only for fill-ins.';
    }

    /** @return array<string,string> '{name}' => value */
    public static function values(Participant $participant, Training $training, ?string $zoomLink, bool $hasFiles): array
    {
        $deadline = $training->deadlinePassed() ? null : $training->deadline?->format('F j, Y');

        return [
            '{participant_name}' => trim($participant->fname . ' ' . $participant->lname),
            '{first_name}'       => trim($participant->fname),
            '{training_title}'   => $participant->training,
            '{training_dates}'   => $participant->date_training,
            '{venue}'            => (string) $training->location,
            '{fee}'              => 'Php ' . number_format(Training::feeAmount($training->fee), 2),
            '{payment_status}'   => $training->statusLabel($participant->status),
            '{payment_deadline}' => $deadline === null ? 'as soon as possible' : 'on or before ' . $deadline,
            '{deadline_note}'    => $deadline === null ? '' : "The deadline for registration is until {$deadline} or until all available slots are filled.",
            '{zoom_link}'        => (string) $zoomLink,
            '{attachments_note}' => $hasFiles ? 'Please find the attached files for details on the requirements and preparations needed for the session.' : '',
        ];
    }

    /**
     * The message cut at its blocks, for mail/participant-notice.blade.php.
     *
     * @param  array<string,string>  $values
     * @return list<string> Text, or the bare name of a block.
     */
    public static function parts(string $body, array $values): array
    {
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        // Indented text would become a code block, and a single line break would be lost.
        $body = (string) preg_replace(['/^[ \t]+/m', '/(?<=\S)[ \t]*\n(?=\S)/'], ['', "  \n"], $body);
        $blocks = implode('|', [...array_keys(self::BLOCKS), 'zoom_button']);
        $parts = preg_split('/\{(' . $blocks . ')\}/', $body, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];

        // Odd positions are the block names. Values go in after the cut, so none is read as a fill-in.
        return array_map(
            fn (string $part, int $i): string => $i % 2 === 1 ? $part : strtr(trim($part, "\n"), $values),
            $parts,
            array_keys($parts),
        );
    }
}
