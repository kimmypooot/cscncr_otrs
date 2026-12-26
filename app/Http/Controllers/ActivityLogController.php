<?php

namespace App\Http\Controllers;

use App\Services\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/**
 * Who changed what, from the `audit_log` both applications write. Read only, HRD only.
 */
class ActivityLogController extends Controller
{
    /** That these changed is worth knowing; what they say is nobody's business here. */
    private const PRIVATE_FIELDS = [
        'home_address', 'agency_address', 'mobileno', 'birthdate', 'age', 'gender', 'civilstatus',
        'food_restrictions', 'salary_grade', 'pwd',
    ];

    /** Minutes to take off a stored time to get UTC. */
    private int $offset;

    public function __invoke(Request $request): Response
    {
        $this->offset = AuditLog::clockOffset();
        $filters = [
            'q'      => trim($request->string('q')->toString()),
            'action' => $request->string('action')->toString(),
            'actor'  => $request->string('actor')->toString(),
            'from'   => $this->day($request->string('from')->toString()),
            'to'     => $this->day($request->string('to')->toString()),
        ];

        $entries = DB::table('audit_log')
            ->when($filters['q'] !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any
                ->where('detail', 'like', '%' . $filters['q'] . '%')
                ->orWhere('actor', 'like', '%' . $filters['q'] . '%')
                ->orWhere('entity_id', $filters['q'])))
            ->when($filters['action'] !== '', fn (Builder $query) => $query->where('action', $filters['action']))
            ->when($filters['actor'] !== '', fn (Builder $query) => $query->where('actor', $filters['actor']))
            ->when($filters['from'] !== '', fn (Builder $query) => $query->where('created_at', '>=', $this->stored($filters['from'])))
            ->when($filters['to'] !== '', fn (Builder $query) => $query->where('created_at', '<', $this->stored($filters['to'], 1)))
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString()
            ->through($this->present(...));

        return Inertia::render('ActivityLog', [
            'entries' => $entries,
            'filters' => $filters,
            'actions' => DB::table('audit_log')->distinct()->orderBy('action')->pluck('action')
                ->map(fn (string $action): array => ['value' => $action, 'label' => self::words($action)]),
            // A failed login records whatever was typed as the user; only real accounts have a role.
            'actors'  => DB::table('audit_log')->whereNotNull('actor_role')->distinct()->orderBy('actor')->pluck('actor'),
        ]);
    }

    /** "PAYMENT_STATUS_CHANGED" as "Payment status changed". */
    public static function words(string $code): string
    {
        return Str::ucfirst(Str::lower(str_replace('_', ' ', $code)));
    }

    /** @return array<string, mixed> */
    private function present(stdClass $entry): array
    {
        $before = $this->decode($entry->before_json);
        $after = $this->decode($entry->after_json);
        // The whole record of somebody deleted: name what was filled in, show none of it.
        $deleted = $entry->action === 'PARTICIPANT_DELETED';

        return [
            'id'       => $entry->id,
            'at'       => CarbonImmutable::parse($entry->created_at)->subMinutes($this->offset)->timezone('Asia/Manila')->format('j M Y, g:i A'),
            'action'   => self::words($entry->action),
            'actor'    => $entry->actor,
            'subject'  => trim(self::words((string) $entry->entity_type) . ' ' . $entry->entity_id),
            'detail'   => $entry->detail,
            'changes'  => $deleted ? [] : array_map(fn (string $field): array => [
                'field' => self::words($field),
                'from'  => $this->value($field, $before[$field] ?? null),
                'to'    => $this->value($field, $after[$field] ?? null),
            ], array_map(strval(...), array_keys($before + $after))),
            'recorded' => $deleted
                ? array_map(self::words(...), array_map(strval(...), array_keys(array_filter($before, fn (mixed $value) => $value !== null && $value !== ''))))
                : [],
        ];
    }

    private function value(string $field, mixed $value): ?string
    {
        return match (true) {
            $value === null, in_array($field, self::PRIVATE_FIELDS, true) => null,
            is_array($value) => count($value) . ' item(s)',
            is_bool($value)  => $value ? 'Yes' : 'No',
            default          => Str::limit((string) $value, 200),
        };
    }

    /** @return array<array-key, mixed> Empty for an entry cut short because it was too long. */
    private function decode(?string $json): array
    {
        $data = json_decode((string) $json, true);

        return is_array($data) ? $data : [];
    }

    private function day(string $value): string
    {
        return CarbonImmutable::hasFormat($value, 'Y-m-d') ? $value : '';
    }

    /** A Manila day as the database writes its times. */
    private function stored(string $day, int $addDays = 0): string
    {
        return CarbonImmutable::parse($day, 'Asia/Manila')->addDays($addDays)->utc()->addMinutes($this->offset)->toDateTimeString();
    }
}
