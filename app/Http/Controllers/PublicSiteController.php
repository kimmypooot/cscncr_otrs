<?php

namespace App\Http\Controllers;

use App\Models\EventPage;
use App\Models\Participant;
use App\Models\SlotRequest;
use App\Models\Training;
use App\Models\TrainingSpeaker;
use App\Services\ParticipantService;
use App\Services\RegistrationService;
use App\Support\LandingContent;
use App\Support\PublicCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public face of OTRS: the landing page and the programme register.
 *
 * No authentication. Everything served here goes through
 * Training::scopePublished(), which mirrors the legacy site's single filter
 * (`status = 'Active'`). Nothing else is exposed, and no other scope should be
 * introduced here — which programmes the public can see is the office's call.
 */
class PublicSiteController extends Controller
{
    /** @var Collection<int, int>|null */
    private ?Collection $queued = null;

    public function landing(): Response
    {
        return Inertia::render('public/Landing', [
            'register' => $this->register(),
            'content'  => PublicCache::remember(LandingContent::CACHED, LandingContent::current(...)),
        ]);
    }

    /**
     * The full register, with the filter vocabulary the office actually uses.
     *
     * Filtering is client-side: the published set is small (0 today, tens at
     * most in a cycle), and sending it whole keeps each filter's count honest
     * against the rows it reveals.
     */
    public function trainings(?int $opened = null): Response
    {
        return Inertia::render('public/Trainings', [
            'register' => $this->register(),
            'opened'   => $opened,
            'filters'  => [
                'levels' => Training::LEVELS,
                'modes'  => Training::MODES,
                'cycles' => [
                    Training::CYCLE_ONGOING_REGISTRATION,
                    Training::CYCLE_ACCEPTING_PAYMENTS,
                    Training::CYCLE_COMPLETED,
                ],
            ],
        ]);
    }

    /**
     * One training's own address, for sharing: a special event's page, or the
     * register with the training's details open. The preview goes to the root view, because the sites that show it
     * do not run JavaScript.
     */
    public function show(int $training): Response
    {
        $training = Training::query()->published()->findOrFail($training);
        $facts = implode('. ', array_filter([
            RegistrationService::formatTrainingDate($training->start_date?->toDateString(), $training->end_date?->toDateString()),
            implode(', ', array_filter([$training->mode, $training->location])),
            $training->feeLabel(),
        ]));

        $page = $training->isSpecialEvent() ? EventPage::of($training) : null;
        $response = $training->isSpecialEvent() ? $this->event($training, $page) : $this->trainings($training->id);

        return $response->withViewData('preview', [
            'title'       => $training->name,
            'description' => Str::limit(Str::squish($facts . '. ' . $training->description), 300),
            'url'         => route('trainings.show', $training->id),
            ...($page?->poster === null ? [] : ['image' => url($page->poster), 'image_alt' => $page->poster_alt]),
        ]);
    }

    /** Names are shown only once HRD has saved the page and chosen to show them. */
    private function event(Training $training, ?EventPage $page): Response
    {
        $experts = $page?->show_experts
            ? TrainingSpeaker::query()->with('speaker')->where('training_id', $training->id)->orderBy('id')->get()
            : collect();

        return Inertia::render('public/Event', [
            'event'     => $this->presentTraining($training),
            'poster'    => $page?->poster === null ? null : ['src' => $page->poster, 'alt' => $page->poster_alt],
            'programme' => $page?->days($training) ?? [],
            'experts'   => $experts->map(fn (TrainingSpeaker $row): array => [
                'name'  => $row->speaker->name,
                'title' => $row->speaker->title(),
                'topic' => $row->topic,
            ])->all(),
        ]);
    }

    /** The same register, inside the participant's dashboard. */
    public function offered(ParticipantService $participants): Response|RedirectResponse
    {
        $email = session('participant_email');

        return $email === null ? to_route('trainings.index') : Inertia::render('participant/Offered', [
            'registeredIds' => Participant::query()->registeredWith($email)
                ->where('status', '!=', Participant::STATUS_CANCELLED)->get()
                ->map(fn (Participant $p) => $participants->trainingOf($p)?->id)->filter()->unique()->values(),
            'register' => Training::query()
                ->published()
                ->soonestFirst()
                ->get()
                ->map(fn (Training $t) => $this->presentTraining($t)),
        ]);
    }

    /** @return list<array<string, mixed>> The published trainings, as every visitor sees them. */
    private function register(): array
    {
        return PublicCache::remember(Training::CACHED, fn (): array => array_values(Training::query()
            ->published()
            ->soonestFirst()
            ->get()
            ->map(fn (Training $t) => $this->presentTraining($t))
            ->all()));
    }

    /** @return Collection<int, int> Trainings with people waiting. */
    private function queued(): Collection
    {
        return $this->queued ??= SlotRequest::query()->where('status', SlotRequest::WAITING)->distinct()->pluck('training_id');
    }

    /**
     * The public projection.
     *
     * An explicit allowlist, like the document module's. `status` is
     * deliberately absent: it is the publish gate, and every row that reaches
     * here is published by definition, so sending it would only invite a
     * client-side filter that duplicates the server's decision.
     *
     * @return array<string, mixed>
     */
    private function presentTraining(Training $training): array
    {
        return [
            'id'                  => $training->id,
            'name'                => $training->name,
            'description'         => $training->description,
            'target'              => $training->target,
            'level'               => $training->level,
            'mode'                => $training->mode,
            'location'            => $training->location,
            'date_range'          => RegistrationService::formatTrainingDate($training->start_date?->toDateString(), $training->end_date?->toDateString()),
            'start_date'          => $training->start_date?->toDateString(),
            'end_date'            => $training->end_date?->toDateString(),
            'deadline'            => $training->deadline?->toDateString(),
            'deadline_label'      => $training->deadline?->format('F j, Y'),
            'days_until_deadline' => $training->daysUntilDeadline(),
            'registration_closed' => $training->registrationClosed(),
            'late_registration'   => $training->acceptsLateRegistration(),
            'fee_label'           => $training->feeLabel(),
            // None for a visitor while others wait their turn.
            'slots'               => $this->queued()->contains($training->id) ? 0 : $training->slots,
            'cycle'               => $training->status_trng,
            'special_event'       => trim((string) $training->special_event) !== ''
                ? $training->special_event
                : null,
        ];
    }
}
