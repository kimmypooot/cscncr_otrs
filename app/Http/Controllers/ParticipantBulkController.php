<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\Training;
use App\Services\AuditLog;
use App\Services\ParticipantService;
use App\Services\RosterService;
use App\Services\UndoService;
use App\Support\Office;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Actions on several participants of one training at once. */
class ParticipantBulkController extends Controller
{
    public function __construct(private readonly ParticipantService $participants, private readonly RosterService $roster) {}

    public function trainingStatus(Request $request, Training $training, UndoService $undo): RedirectResponse
    {
        $data = $request->validate([
            ...$this->selectionRules(),
            'status_training' => ['required', Rule::in(Participant::TRAINING_STATUSES)],
        ]);

        $selection = $this->selection($request, $training);
        $before = (clone $selection)->pluck('status_training', 'id')
            ->map(fn (string $old): array => ['status_training' => $old])->all();

        $count = $this->participants->setTrainingStatuses(
            $selection,
            $data['status_training'],
            $training,
            $request->user(),
        );

        return $this->done($count . ' participant(s) updated to ' . $data['status_training'] . '.', $undo->offer(
            $request->user(),
            $count . ' marked ' . $data['status_training'] . ' — ' . $training->name,
            $before,
            ['status_training' => $data['status_training']],
        ));
    }

    /** One receipt, or one promissory note, for several people. Each gets their own payment record. */
    public function payment(Request $request, Training $training, UndoService $undo): RedirectResponse
    {
        $data = $request->validate([
            // Everybody newly Paid is emailed, and the server runs no queue: hence the low limit.
            'ids'                => ['required', 'array', 'max:50'],
            'ids.*'              => ['integer'],
            'status'             => ['required', Rule::in([Participant::STATUS_PAID, Participant::STATUS_PROMISSORY_NOTE])],
            'orno'               => ['nullable', 'required_if:status,' . Participant::STATUS_PAID, 'string', 'max:12'],
            'ordate'             => ['nullable', 'required_if:status,' . Participant::STATUS_PAID, 'date_format:Y-m-d'],
            'collecting_officer' => ['nullable', 'string', 'max:64'],
        ], [
            'ids.max'            => 'Choose up to 50 people at a time.',
            'orno.required_if'   => 'Enter the OR number.',
            'ordate.required_if' => 'Enter the date of the OR.',
        ]);

        $paid = $data['status'] === Participant::STATUS_PAID;
        $after = [
            'status'             => $data['status'],
            'orno'               => $paid ? $data['orno'] : '',
            'ordate'             => $paid ? $data['ordate'] : '',
            'collecting_officer' => $paid ? (string) ($data['collecting_officer'] ?? '') : '',
        ];

        $before = DB::transaction(function () use ($request, $training, $after): array {
            // Only people who still owe: nobody's own receipt is replaced by the group's.
            $people = Participant::query()->forTraining($training)->visibleTo($request->user())->whereKey($request->input('ids'))
                ->whereIn('status', array_diff([Participant::STATUS_PENDING, Participant::STATUS_PROMISSORY_NOTE], [$after['status']]))
                ->lockForUpdate()->get();

            foreach ($people as $person) {
                $before[$person->id] = $person->only(array_keys($after));
                $this->participants->recordPayment($person, $after['status'], $after['orno'], $after['ordate'], $after['collecting_officer'], $request->user());
            }

            return $before ?? [];
        });

        if ($before === []) {
            throw ValidationException::withMessages(['ids' => 'None of the people you chose still owe a payment.']);
        }

        $skipped = count(array_unique($data['ids'])) - count($before);

        return $this->done(
            count($before) . ' participant(s) marked ' . $after['status'] . '.' . ($skipped > 0 ? " {$skipped} skipped: they do not owe a payment." : ''),
            $undo->offer($request->user(), 'payment of ' . count($before) . ' participant(s) — ' . $training->name, $before, $after),
        );
    }

    public function reschedule(Request $request, Training $training): RedirectResponse
    {
        $data = $request->validate([
            ...$this->selectionRules(),
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date'   => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        [$count, $dates] = $this->participants->reschedule(
            $this->selection($request, $training),
            $data['start_date'],
            $data['end_date'] ?? $data['start_date'],
            $training,
            $request->user(),
        );

        return $this->done($count . ' participant(s) rescheduled to ' . $dates . '.');
    }

    /** The current list, every page of it. Field offices get their own rows and the legacy's shorter columns. */
    public function export(Request $request, Training $training): StreamedResponse
    {
        $user = $request->user();
        $hrd = $user->isHrdAdmin();
        $query = $this->filtered($request, $training)->withExclusiveFlag();
        $this->roster->sorted($query, $request);

        $columns = array_filter([
            'Name of Participant'   => fn (Participant $p) => $p->fullName(),
            'Registration Type'     => $hrd ? fn (Participant $p) => $p->isExclusiveRegistration() ? 'Exclusive' : 'Normal' : null,
            'Gender'                => fn (Participant $p) => $p->gender,
            'Age'                   => fn (Participant $p) => $p->age,
            'Civil Status'          => fn (Participant $p) => $p->civilstatus,
            'Position Title'        => fn (Participant $p) => $p->positiontitle,
            'Salary Grade'          => $hrd ? fn (Participant $p) => $p->salary_grade : null,
            'Nature of Appointment' => $hrd ? fn (Participant $p) => $p->employment_status : null,
            'Position Level'        => $hrd ? fn (Participant $p) => $p->position_level : null,
            'Home Address'          => $hrd ? fn (Participant $p) => $p->home_address : null,
            'Agency/Office'         => fn (Participant $p) => $p->agency_name,
            'Sector'                => $hrd ? fn (Participant $p) => $p->sector : null,
            'Agency Address'        => fn (Participant $p) => $p->agency_address,
            'Email Address'         => fn (Participant $p) => $p->email,
            'Contact No.'           => fn (Participant $p) => $p->mobileno,
            'FO'                    => fn (Participant $p) => $p->officeCode(),
            'Status'                => fn (Participant $p) => $training->statusLabel($p->status),
            'PRIME-HRM 20%'         => fn (Participant $p) => $p->hasPrimeHrmDiscount() ? 'Yes' : 'No',
            'OR No.'                => fn (Participant $p) => $p->orno,
            'Date of OR'            => fn (Participant $p) => $p->ordate,
            'Collecting Officer'    => fn (Participant $p) => $p->collecting_officer,
            'Food Restrictions'     => fn (Participant $p) => $p->food_restrictions,
            'Remarks'               => fn (Participant $p) => $p->remarks,
            'Attendance'            => fn (Participant $p) => implode('; ', array_filter(array_map(
                fn (int $day): string => $p->{"day{$day}_status"} ? "Day {$day}: " . $p->{"day{$day}_status"} : '',
                range(1, 5),
            ))),
            'Training Status'       => fn (Participant $p) => $p->status_training,
            'Reg Date & Time'       => fn (Participant $p) => $p->timereg,
        ]);

        AuditLog::record(
            'PARTICIPANTS_EXPORTED',
            'training',
            $training->id,
            detail: (clone $query)->count() . ' participant(s) of ' . $training->name,
        );

        $name = Str::limit(Str::slug($training->name), 80, '') . '_' . ($hrd ? 'HRD' : Office::normalize($user->type))
            . '_' . now('Asia/Manila')->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($query, $columns): void {
            $out = fopen('php://output', 'w') ?: throw new RuntimeException('The download could not be opened.');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads the file as ANSI without it.
            fputcsv($out, array_keys($columns), escape: '');

            foreach ($query->lazy(500) as $participant) {
                fputcsv($out, array_map(fn ($value) => self::cell($value($participant)), $columns), escape: '');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Text the public typed must not run as a formula in Excel, and numbers
     * starting with 0 (mobile, OR No.) must keep it.
     */
    public static function cell(mixed $value): string
    {
        $text = (string) $value;

        return match (true) {
            preg_match('/^[=+\-@\t\r]/', $text) === 1 => "'" . $text,
            preg_match('/^0\d+$/', $text) === 1       => "\t" . $text,
            default                                   => $text,
        };
    }

    /** @return array<string, mixed> */
    private function selectionRules(): array
    {
        return [
            'all'   => ['boolean'],
            'ids'   => ['exclude_if:all,true', 'required', 'array', 'max:200'],
            'ids.*' => ['integer'],
        ];
    }

    /**
     * The ticked rows, or everyone the list currently shows. Never beyond this training and account.
     *
     * @return Builder<Participant>
     */
    private function selection(Request $request, Training $training): Builder
    {
        return $request->boolean('all')
            ? $this->filtered($request, $training)
            : Participant::query()->forTraining($training)->visibleTo($request->user())->whereKey($request->input('ids'));
    }

    /** @return Builder<Participant> */
    private function filtered(Request $request, Training $training): Builder
    {
        return $this->roster->filtered(Participant::query()->forTraining($training)->visibleTo($request->user()), $request);
    }

    private function done(string $message, ?string $undo = null): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message, 'undo' => $undo]);

        return back();
    }
}
