<?php

namespace App\Http\Middleware;

use App\Enums\MailedReceiptStatus;
use App\Enums\RefundStatus;
use App\Models\AgencyRequest;
use App\Models\MailedReceipt;
use App\Models\ParticipantNotification;
use App\Models\ParticipantProfile;
use App\Models\RefundRequest;
use App\Services\SlotService;
use App\Support\CourierSettings;
use App\Support\SiteVisits;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /** @return array{name:string,email:string}|null */
    private function participant(Request $request): ?array
    {
        $email = $request->hasSession() ? $request->session()->get('participant_email') : null;

        if ($email === null) {
            return null;
        }

        $profile = ParticipantProfile::valuesFor($email);

        return ['name' => trim(($profile['fname'] ?? '') . ' ' . ($profile['lname'] ?? '')), 'email' => $email];
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        // Not staff: Sent Emails would name whoever happened to open a page.
        if ($request->user() === null) {
            SlotService::moveLater();
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                // Drives nav visibility only. The real gate is the 'hrd'
                // middleware on the document routes — hiding a link is not a
                // permission check.
                'isHrdAdmin' => $request->user()?->isHrdAdmin() ?? false,
                'participant' => $this->participant($request),
            ],
            /*
             * Flashed status messages. Controllers across this app end a write
             * with ->with('status', ...), and several pages render it — but
             * nothing was sharing it, so every one of those messages was
             * silently dropped on the floor.
             */
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
            ],

            // The participant's bell. Read late: a stale session is ended after this runs.
            'notifications' => function () use ($request): ?array {
                $email = $request->hasSession() ? $request->session()->get('participant_email') : null;

                return $email === null ? null : ParticipantNotification::bell($email);
            },

            // How many of each HRD has not looked at, beside the link.
            'refundsWaiting' => fn (): int => $request->user()?->isHrdAdmin()
                ? RefundRequest::query()->where('status', RefundStatus::Review)->count()
                : 0,
            'agencyRequestsWaiting' => fn (): int => $request->user()?->isHrdAdmin()
                ? AgencyRequest::query()->waitingForHrd()->count()
                : 0,
            'mailedReceiptsWaiting' => fn (): int => $request->user()?->isHrdAdmin()
                ? MailedReceipt::query()->where('status', MailedReceiptStatus::Checking)->count()
                : 0,

            // Switched off, the link stays only while requests already paid for are unfinished.
            'courierShown' => fn (): bool => (bool) $request->user()?->isHrdAdmin()
                && (CourierSettings::enabled() || MailedReceipt::query()->whereIn('status', MailedReceiptStatus::open())->exists()),

            // For the public footer. Signed-in staff are not counted.
            'visits' => fn (): ?array => SiteVisits::record(count: $request->user() === null),

            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
