<?php

namespace App\Services;

use App\Models\AccountMerge;
use App\Models\AgencyRequest;
use App\Models\Participant;
use App\Models\ParticipantProfile;
use App\Models\SlotRequest;
use App\Models\StaffUser;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * Finds people registered under more than one email address, and puts them under one.
 *
 * An account is an email address: there is no participant id to merge. So merging
 * changes the email on this person's registrations and nothing else on them.
 * Payments, certificates, files and names stay as they are.
 *
 * Colleagues often register under one shared address, so only the registrations in
 * this person's name move, never everything under an address.
 *
 * TEMPORARY, for cleaning up the old records. To remove it: this class, AccountMerge,
 * DuplicateAccountController, routes/duplicate-accounts.php (and its line in
 * bootstrap/app.php), pages/duplicate-accounts, components/DuplicateGroup.vue, types/duplicates.ts, its line in AppSidebar.vue, its tests,
 * and the account_merges table.
 *
 * @phpstan-type Account array{email: string, names: list<string>, keys: list<string>, initials: list<string>, mobiles: list<string>, birthdate: string|null, agency: string, hasPassword: bool, sharedWith: int, lastId: int, rows: list<stdClass>}
 * @phpstan-type Group array{key: string, person: string, likely: bool, reasons: list<string>, warnings: list<string>, keys: list<string>, keep: string, accounts: list<Account>}
 */
class DuplicateAccountService
{
    /**
     * Everybody with more than one account, the likely ones first.
     *
     * @return Collection<int, Group>
     */
    public function groups(): Collection
    {
        // [name][email] => registrations, in one pass: there are over 22,000.
        $people = [];
        $namesOn = [];
        $byMobile = [];

        foreach (DB::table('participants')->orderBy('id')->get([
            'id', 'fname', 'mname', 'lname', 'email', 'mobileno', 'agency_name', 'training', 'training_start_date', 'status',
        ]) as $row) {
            $email = self::email($row->email);

            if ($email === '') {
                continue;
            }

            $name = self::nameKey($row->fname, $row->lname);
            $people[$name][$email][] = $row;
            $namesOn[$email][$name] = true;

            if (($mobile = self::mobile($row->mobileno)) !== null) {
                $byMobile[$mobile][$name] = true;
            }
        }

        $profiles = ParticipantProfile::query()->get()->keyBy(fn (ParticipantProfile $p): string => self::email($p->email));
        $different = AccountMerge::query()->whereNull('kept_email')->whereNull('undone_at')->pluck('group_key')->flip();
        $groups = [];

        foreach ($this->sameName(array_map(strval(...), array_keys($people)), $byMobile) as $names) {
            $accounts = [];

            foreach ($names as $name) {
                foreach ($people[$name] as $email => $rows) {
                    $accounts[$email] = [...$accounts[$email] ?? [], ...$rows];
                }
            }

            if (count($accounts) < 2) {
                continue;
            }

            $group = $this->describe($names, $accounts, $namesOn, $profiles);

            if (! $different->has($group['key'])) {
                $groups[] = $group;
            }
        }

        return collect($groups)->sortBy([['likely', 'desc'], ['person', 'asc']])->values();
    }

    /**
     * Put this person's registrations under one of their own addresses.
     *
     * @param  list<string>  $emails  The accounts that are this person, the one to keep included.
     */
    public function merge(string $key, string $keep, array $emails, StaffUser $actor): AccountMerge
    {
        abort_unless($actor->isHrdAdmin(), 403);

        $group = $this->find($key);
        $accounts = collect($group['accounts'])->keyBy('email');
        $from = array_values(array_diff(array_unique($emails), [$keep]));

        // Only addresses this person already uses: whoever reads the mail there can open the account.
        if ($from === [] || ! $accounts->has($keep) || $accounts->only($from)->count() !== count($from)) {
            throw ValidationException::withMessages(['emails' => 'Choose at least two of these accounts, and which one to keep.']);
        }

        $ids = $accounts->only($from)->flatMap(fn (array $a): array => array_column($a['rows'], 'id'))->all();

        $merge = DB::transaction(function () use ($group, $accounts, $keep, $from, $ids, $actor): AccountMerge {
            $rows = Participant::query()->whereKey($ids)->lockForUpdate()->get();

            if ($rows->count() !== count($ids) || $rows->contains(fn (Participant $p): bool => ! in_array(self::email($p->email), $from, true))) {
                $this->changed();
            }

            $undo = ['emails' => $rows->mapWithKeys(fn (Participant $p): array => [$p->id => $p->email])->all(), 'requests' => [], 'slots' => [], 'groups' => [], 'profiles' => []];
            Participant::query()->whereKey($ids)->update(['email' => $keep]);

            foreach ($from as $email) {
                // Somebody else still uses this address: the account itself is theirs.
                if (Participant::query()->registeredWith($email)->exists()) {
                    continue;
                }

                foreach (AgencyRequest::query()->where('email', $email)->lockForUpdate()->get() as $request) {
                    $undo['requests'][$request->id] = $email;
                    $request->forceFill(['email' => $keep])->save();
                }

                // One for each training: where both addresses have one, each stays.
                foreach (SlotRequest::query()->where('email', $email)
                    ->whereNotIn('training_id', SlotRequest::query()->where('email', $keep)->pluck('training_id'))->lockForUpdate()->get() as $slot) {
                    $undo['slots'][$slot->id] = $email;
                    $slot->update(['email' => $keep]);
                }
                // The slots they reserved for others.
                $undo['groups'][$email] = SlotRequest::query()->where('invited_by', $email)->pluck('id')->all();
                SlotRequest::query()->whereKey($undo['groups'][$email])->update(['invited_by' => $keep]);

                if (($moved = $this->moveProfile($email, $keep, $group['keys'], $accounts[$keep]['sharedWith'] > 0)) !== null) {
                    $undo['profiles'][] = $moved;
                }
            }

            return AccountMerge::query()->create([
                'group_key'     => $group['key'],
                'person'        => $group['person'],
                'kept_email'    => $keep,
                'registrations' => count($ids),
                'undo'          => $undo,
                'decided_by'    => $actor->username,
            ]);
        });

        // After the commit: an audit entry outlives a rollback.
        AuditLog::record(
            'ACCOUNTS_MERGED',
            'account_merge',
            $merge->id,
            before: $accounts->only($from)->map(fn (array $a): array => array_column($a['rows'], 'id'))->all(),
            after: ['email' => $keep],
            detail: "Put {$group['person']} under {$keep}, from " . implode(', ', $from),
        );

        return $merge;
    }

    /** These accounts belong to different people: do not show them again. */
    public function keepApart(string $key, StaffUser $actor): AccountMerge
    {
        abort_unless($actor->isHrdAdmin(), 403);

        $group = $this->find($key);
        $merge = AccountMerge::query()->create([
            'group_key'  => $group['key'],
            'person'     => $group['person'],
            'decided_by' => $actor->username,
        ]);

        AuditLog::record('ACCOUNTS_KEPT_APART', 'account_merge', $merge->id, detail: "{$group['person']}: "
            . implode(', ', array_column($group['accounts'], 'email')) . ' are different people');

        return $merge;
    }

    /** Take a decision back. All of it, or none and an error. */
    public function undo(AccountMerge $merge, StaffUser $actor): void
    {
        abort_unless($actor->isHrdAdmin(), 403);

        DB::transaction(function () use ($merge): void {
            $locked = AccountMerge::query()->lockForUpdate()->findOrFail($merge->id);

            if ($locked->undone_at !== null) {
                throw ValidationException::withMessages(['undo' => 'That has already been undone.']);
            }

            if ($locked->kept_email !== null) {
                $this->putBack($locked->undo ?? [], $locked->kept_email);
            }

            // What it held is used up, and it includes password hashes.
            $locked->forceFill(['undone_at' => now(), 'undo' => null])->save();
        });

        AuditLog::record('ACCOUNT_MERGE_UNDONE', 'account_merge', $merge->id, detail: $merge->kept_email === null
            ? "{$merge->person} is listed as a possible duplicate again"
            : "Undid putting {$merge->person} under {$merge->kept_email}");
    }

    /** @param  array<string, mixed>  $undo */
    private function putBack(array $undo, string $kept): void
    {
        $rows = Participant::query()->whereKey(array_keys($undo['emails']))->lockForUpdate()->get();

        // A registration deleted since has nothing to go back to. One moved since is somebody's later decision.
        if ($rows->contains(fn (Participant $p): bool => self::email($p->email) !== $kept)) {
            throw ValidationException::withMessages(['undo' => 'That can no longer be undone. The email address was changed again since.']);
        }

        foreach ($rows as $row) {
            $row->forceFill(['email' => $undo['emails'][$row->id]])->save();
        }

        foreach ($undo['requests'] as $id => $email) {
            AgencyRequest::query()->whereKey($id)->where('email', $kept)->update(['email' => $email]);
        }

        foreach ($undo['slots'] ?? [] as $id => $email) {
            SlotRequest::query()->whereKey($id)->where('email', $kept)->update(['email' => $email]);
        }

        foreach ($undo['groups'] ?? [] as $email => $ids) {
            SlotRequest::query()->whereKey($ids)->where('invited_by', $kept)->update(['invited_by' => $email]);
        }

        foreach (array_reverse($undo['profiles']) as $moved) {
            $old = $moved['row'];

            // They made a new account there since, which is theirs to keep.
            if (ParticipantProfile::query()->where('email', $old['email'])->exists()) {
                continue;
            }

            if ($moved['renamed']) {
                ParticipantProfile::query()->whereKey($old['id'])->update(['email' => $old['email']]);

                continue;
            }

            // Raw: the password is already hashed, and the id is in the person's QR code.
            DB::table('participant_profiles')->insert($old);
            $profile = ParticipantProfile::query()->where('email', $kept)->first();
            $profile?->update(['data' => array_filter(
                $profile->data,
                fn (mixed $value, string $field): bool => ! array_key_exists($field, $moved['filled']) || $value !== $moved['filled'][$field],
                ARRAY_FILTER_USE_BOTH,
            )]);
        }
    }

    /**
     * The saved details, password and QR code of an address nobody is registered under any more.
     *
     * @param  list<string>  $names
     * @return array{row: array<string, mixed>, renamed: bool, filled: array<string, mixed>}|null
     */
    private function moveProfile(string $email, string $keep, array $names, bool $shared): ?array
    {
        $old = ParticipantProfile::query()->where('email', $email)->lockForUpdate()->first();

        if ($old === null || (filled($old->data['lname'] ?? null) && ! in_array(self::nameKey($old->data['fname'] ?? '', $old->data['lname']), $names, true))) {
            return null;
        }

        $row = $old->getRawOriginal();
        $kept = ParticipantProfile::query()->where('email', $keep)->lockForUpdate()->first();

        // The kept address has nothing of its own: the whole account moves, so the password and QR code still work.
        if ($kept === null && ! $shared) {
            $old->update(['email' => $keep]);

            return ['row' => $row, 'renamed' => true, 'filled' => []];
        }

        $filled = [];

        // A shared account does not take on one person's details.
        if ($kept !== null && ! $shared) {
            $filled = array_diff_key(array_filter($old->data, filled(...)), array_filter($kept->data, filled(...)));
            $kept->update(['data' => [...$kept->data, ...$filled]]);
        }

        $old->delete();

        return ['row' => $row, 'renamed' => false, 'filled' => $filled];
    }

    /** @return Group */
    private function find(string $key): array
    {
        return $this->groups()->firstWhere('key', $key) ?? $this->changed();
    }

    private function changed(): never
    {
        throw ValidationException::withMessages(['emails' => 'These accounts have changed since you opened the page. Please check them again.']);
    }

    /**
     * Names that are one person: the same name, or nearly, with the same mobile number.
     *
     * @param  list<string>  $names
     * @param  array<array-key, array<string, true>>  $byMobile
     * @return list<list<string>>
     */
    private function sameName(array $names, array $byMobile): array
    {
        $parent = array_combine($names, $names);
        $root = function (string $name) use (&$parent): string {
            while ($parent[$name] !== $name) {
                $name = $parent[$name];
            }

            return $name;
        };

        foreach ($byMobile as $sharing) {
            $sharing = array_map(strval(...), array_keys($sharing));

            foreach ($sharing as $i => $one) {
                foreach (array_slice($sharing, $i + 1) as $other) {
                    // A typing mistake, or a new surname after marriage. A shared office number alone is not a person.
                    if (levenshtein($one, $other) <= 2 || Str::before($one, '|') === Str::before($other, '|')) {
                        $parent[$root($other)] = $root($one);
                    }
                }
            }
        }

        $sets = [];

        foreach ($names as $name) {
            $sets[$root($name)][] = $name;
        }

        return array_values($sets);
    }

    /**
     * @param  list<string>  $names
     * @param  array<string, list<stdClass>>  $byEmail
     * @param  array<string, array<string, true>>  $namesOn
     * @param  Collection<string, ParticipantProfile>  $profiles
     * @return Group
     */
    private function describe(array $names, array $byEmail, array $namesOn, Collection $profiles): array
    {
        ksort($byEmail);
        $accounts = [];

        foreach ($byEmail as $email => $rows) {
            // Two spellings of the name are two lists put together.
            usort($rows, fn (stdClass $a, stdClass $b): int => $a->id <=> $b->id);
            $latest = collect($rows)->sortByDesc('id')->firstOrFail();
            $profile = $profiles->get($email);
            // The birthdate saved on a shared address may be a colleague's.
            $own = $profile !== null && in_array(self::nameKey($profile->data['fname'] ?? $latest->fname, $profile->data['lname'] ?? $latest->lname), $names, true)
                && count($namesOn[$email]) === 1;

            $accounts[] = [
                'email'       => $email,
                'names'       => array_values(array_unique(array_map(fn (stdClass $r): string => trim("{$r->lname}, {$r->fname} {$r->mname}"), $rows))),
                'keys'        => array_values(array_unique(array_map(fn (stdClass $r): string => self::nameKey($r->fname, $r->lname), $rows))),
                'initials'    => array_values(array_unique(array_filter(array_map(fn (stdClass $r): string => substr(self::letters($r->mname), 0, 1), $rows), filled(...)))),
                'mobiles'     => array_values(array_unique(array_filter(array_map(fn (stdClass $r): ?string => self::mobile($r->mobileno), $rows)))),
                'birthdate'   => $own && filled($profile->data['birthdate'] ?? null) ? (string) $profile->data['birthdate'] : null,
                'agency'      => (string) $latest->agency_name,
                'hasPassword' => $profile?->password !== null,
                'sharedWith'  => count(array_diff(array_map(strval(...), array_keys($namesOn[$email])), $names)),
                'lastId'      => (int) $latest->id,
                'rows'        => $rows,
            ];
        }

        $differ = fn (array $lists): bool => count(array_unique(array_merge(...$lists))) > 1;
        $birthdates = array_filter(array_column($accounts, 'birthdate'));
        $sameMobile = $this->linked(array_column($accounts, 'mobiles'));
        $sameBirthdate = count($birthdates) === count($accounts) && count(array_unique($birthdates)) === 1;
        $agencies = array_map(fn (array $a): string => self::letters($a['agency']), $accounts);

        $reasons = array_keys(array_filter([
            'Same mobile number' => $sameMobile,
            'Same birthdate'     => $sameBirthdate,
            'Same agency'        => $agencies[0] !== '' && count(array_unique($agencies)) === 1,
        ]));
        $warnings = array_keys(array_filter([
            'Names are not the same'                => $differ(array_column($accounts, 'keys')),
            'Different middle initials'             => $differ(array_column($accounts, 'initials')),
            'Different birthdates'                  => count(array_unique($birthdates)) > 1,
            'No mobile number or birthdate in common' => ! $sameMobile && ! $sameBirthdate,
        ]));

        // An address of their own, one they already log in with, then the latest one used.
        $keep = collect($accounts)->sortBy([['sharedWith', 'asc'], ['hasPassword', 'desc'], ['lastId', 'desc']])->firstOrFail();
        sort($names);

        return [
            'key'      => sha1((string) json_encode([$names, array_column($accounts, 'email')])),
            'person'   => mb_strtoupper($keep['names'][0]),
            'likely'   => $warnings === [],
            'reasons'  => $reasons,
            'warnings' => $warnings,
            'keys'     => $names,
            'keep'     => $keep['email'],
            'accounts' => $accounts,
        ];
    }

    /**
     * Whether every account shares a number with the rest, directly or through another.
     *
     * @param  list<list<string>>  $sets
     */
    private function linked(array $sets): bool
    {
        $known = array_shift($sets) ?? [];

        while ($sets !== []) {
            $next = array_find_key($sets, fn (array $set): bool => array_intersect($set, $known) !== []);

            if ($next === null) {
                return false;
            }

            $known = [...$known, ...$sets[$next]];
            unset($sets[$next]);
        }

        return true;
    }

    private static function email(?string $email): string
    {
        return mb_strtolower(trim((string) $email));
    }

    private static function nameKey(?string $first, ?string $last): string
    {
        return self::letters($first) . '|' . self::letters($last);
    }

    /** "Dela Peña" and "DELA PENA " are the same. */
    private static function letters(?string $text): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper(Str::ascii((string) $text)));
    }

    /** "+63 917 123 4567" and "09171234567" are the same. Null for anything that is not a mobile number. */
    private static function mobile(?string $number): ?string
    {
        $digits = substr((string) preg_replace('/\D/', '', (string) $number), -10);

        // 9999999999 and the like are typed to get past the form.
        return preg_match('/^9(?!(\d)\1{8})\d{9}$/', $digits) === 1 ? $digits : null;
    }
}
