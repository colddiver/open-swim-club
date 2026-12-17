<?php
declare(strict_types=1);

namespace App\Controller;

use App\Auth\Staff;
use App\Lib\SwimmerStats;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiRefusedException;
use App\Service\Ai\AiSettings;
use App\Service\Ai\AiUnavailableException;
use App\Service\Ai\Drafting\RecordImages;
use App\Service\Ai\Task\DraftWorkout;
use App\Service\Ai\Task\WorkoutNotBuilt;
use App\Service\AuditTrail;
use App\Service\PracticeTimeComparison;
use App\Service\RequestThrottle;
use App\Service\Swim\NewMeets;
use App\Service\Swim\SwimServiceRegistry;
use App\Service\Swim\TimeEntryImporter;
use App\Service\Workouts\WorkoutEditing;
use Cake\Core\Configure;
use Cake\Http\Response;
use Cake\Log\Log;
use Cake\Routing\Router;
use Throwable;

class CoachingController extends AppController
{
    use SwimServiceSearchTrait;

    public function initialize(): void
    {
        parent::initialize();
    }

    /**
     * Resolve the current coach record for the logged-in user.
     * Returns null if none found (guard against bypassed access).
     */
    private function _currentCoach(\App\Model\Entity\Season $season): ?\App\Model\Entity\ClubCoach
    {
        return WorkoutEditing::coachFor($season, $this->request->getAttribute('identity')->get('id'));
    }

    /**
     * Whether the signed-in user may use the coaching area at all.
     *
     * Coaching a season is the ordinary reason. A superuser also qualifies
     * without holding a coach record: they administer the club and have to be
     * able to see what a coach sees -- to check a roster, read a workout, or
     * work out why a coach is reporting something odd -- and telling the person
     * who runs the site that they are not registered as a coach helps nobody.
     *
     * Read access only. Assigning yourself to a practice still requires a real
     * coach record, since there is otherwise nobody to assign.
     */
    private function _mayCoach(?\App\Model\Entity\ClubCoach $coach): bool
    {
        return $coach !== null
            || Staff::isSuperuser($this->request->getAttribute('identity'));
    }

    /**
     * Resolve the current season (active or most-recent-open-registration).
     */
    private function _currentSeason(): ?\App\Model\Entity\Season
    {
        return WorkoutEditing::currentSeason();
    }

    // ─────────────────────────────────────────────────────────────────────────

    public function index(): ?Response
    {
        $season = $this->_currentSeason();
        if (!$season) {
            $this->Flash->error(__('No active season found.'));

            return $this->redirect('/');
        }

        $coach = $this->_currentCoach($season);
        if (!$this->_mayCoach($coach)) {
            $this->Flash->error(__('You are not registered as a coach for the current season.'));

            return $this->redirect('/');
        }

        // All practices for the current season with coaches and practice groups
        $practices = $this->fetchTable('SeasonPractices')->find()
            ->contain([
                'ClubCoaches' => ['Users'],
                'ClubPracticeGroups',
                'Places',
                'ClubWorkouts',
            ])
            ->where(['SeasonPractices.season_id' => $season->id])
            ->orderBy(['SeasonPractices.date' => 'ASC', 'SeasonPractices.start_time' => 'ASC'])
            ->all()->toList();

        // Mark which practices the current coach is assigned to
        $myPracticeIds = [];
        foreach ($practices as $practice) {
            foreach ($practice->club_coaches as $c) {
                if ($coach && $c->id === $coach->id) {
                    $myPracticeIds[] = $practice->id;
                    break;
                }
            }
        }

        // Swimmers registered in the current season (non-coach memberships)
        // is_coach_membership may be NULL (legacy rows) — treat NULL as false
        $swimmers = $this->fetchTable('SeasonMemberships')->find()
            ->contain(['Users', 'ClubPracticeGroups'])
            ->where([
                'SeasonMemberships.season_id'    => $season->id,
                'SeasonMemberships.is_cancelled' => false,
                'OR' => [
                    'SeasonMemberships.is_coach_membership' => false,
                    'SeasonMemberships.is_coach_membership IS' => null,
                ],
            ])
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
            ->all()->toList();

        // Practice groups present in this season
        $practiceGroups = $this->fetchTable('ClubPracticeGroups')
            ->find('translations')
            ->innerJoinWith('SeasonPractices', fn($q) => $q->where(['SeasonPractices.season_id' => $season->id]))
            ->groupBy(['ClubPracticeGroups.id'])
            ->orderBy(['ClubPracticeGroups.sort_order' => 'ASC'])
            ->all()->toList();

        // How often each swimmer came on each weekday and in each lane, for their usual ones.
        $attendance = $this->fetchTable('SeasonPracticesSeasonMemberships')->unhydratedFind();
        $attendanceRows = $attendance
            ->select([
                'user_id'     => 'SeasonMemberships.user_id',
                // 1 is Sunday, which the $dayNames map below assumes.
                'day_of_week' => $attendance->func()->dayOfWeek('SeasonPractices.date'),
                'lane'        => 'SeasonPracticesSeasonMemberships.lane',
                'times'       => $attendance->func()->count('*'),
            ])
            ->innerJoinWith('SeasonPractices')
            ->innerJoinWith('SeasonMemberships')
            ->where([
                'SeasonPractices.is_cancelled'   => 0,
                'SeasonPractices.season_id'      => $season->id,
                'SeasonMemberships.season_id'    => $season->id,
                'SeasonMemberships.is_cancelled' => 0,
            ])
            ->groupBy(['SeasonMemberships.user_id', 'day_of_week', 'SeasonPracticesSeasonMemberships.lane'])
            ->all()
            ->toList();

        // Compute typical days and typical lane per swimmer
        $dayNames = [
            1 => __('Sun'), 2 => __('Mon'), 3 => __('Tue'), 4 => __('Wed'),
            5 => __('Thu'), 6 => __('Fri'), 7 => __('Sat'),
        ];
        $swimmerAttendance = []; // user_id => ['days'=>[dow=>count], 'lanes'=>[lane=>count]]
        foreach ($attendanceRows as $row) {
            $uid = $row['user_id'];
            if (!isset($swimmerAttendance[$uid])) {
                $swimmerAttendance[$uid] = ['days' => [], 'lanes' => []];
            }
            $dow = (int)$row['day_of_week'];
            $times = (int)$row['times'];
            $swimmerAttendance[$uid]['days'][$dow] = ($swimmerAttendance[$uid]['days'][$dow] ?? 0) + $times;
            if (!empty($row['lane'])) {
                $lane = (int)$row['lane'];
                $swimmerAttendance[$uid]['lanes'][$lane] = ($swimmerAttendance[$uid]['lanes'][$lane] ?? 0) + $times;
            }
        }
        // Resolve to labels
        $swimmerStats = [];
        foreach ($swimmerAttendance as $uid => $data) {
            arsort($data['days']);
            $maxDay = max($data['days']);
            $typicalDays = [];
            foreach ($data['days'] as $dow => $cnt) {
                if ($cnt >= $maxDay * 0.5) {
                    $typicalDays[] = $dayNames[$dow] ?? (string)$dow;
                }
            }
            arsort($data['lanes']);
            $swimmerStats[$uid] = [
                'typical_days' => $typicalDays,
                'typical_lane' => !empty($data['lanes']) ? (int)array_key_first($data['lanes']) : null,
                'total'        => array_sum($data['days']),
            ];
        }

        $this->set(compact(
            'season',
            'coach',
            'practices',
            'myPracticeIds',
            'swimmers',
            'practiceGroups',
            'swimmerStats',
        ));
        $this->set('title', __('Coaching Dashboard'));

        return null;
    }

    /**
     * Assign the current coach to a practice.
     */
    public function assign(int $practiceId): ?Response
    {
        $this->request->allowMethod(['post']);

        $season = $this->_currentSeason();
        $coach  = $season ? $this->_currentCoach($season) : null;

        if (!$season || !$coach) {
            $this->Flash->error(__('Session expired — please reload.'));

            return $this->redirect(['action' => 'index']);
        }

        $practicesTable = $this->fetchTable('SeasonPractices');
        $practice = $practicesTable->get($practiceId, contain: ['ClubCoaches']);

        if ((int)$practice->season_id !== (int)$season->id) {
            $this->Flash->error(__('Invalid practice.'));

            return $this->redirect(['action' => 'index']);
        }

        // Check not already assigned
        foreach ($practice->club_coaches as $c) {
            if ($c->id === $coach->id) {
                $this->Flash->warning(__('You are already assigned to this practice.'));

                return $this->redirect(['action' => 'index']);
            }
        }

        $practicesTable->ClubCoaches->link($practice, [$coach]);
        $this->Flash->success(__('You have been assigned to this practice.'));

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Swimmer profile view for coaches.
     */
    public function swimmer(string $userId): ?Response
    {
        $season = $this->_currentSeason();
        $coach  = $season ? $this->_currentCoach($season) : null;

        if (!$season || !$this->_mayCoach($coach)) {
            $this->Flash->error(__('You are not registered as a coach for the current season.'));

            return $this->redirect(['action' => 'index']);
        }

        $swimmer = $this->fetchTable('Users')->get($userId, contain: []);

        $swimmerStats  = SwimmerStats::loadMeetStats($userId);
        $orderedEvents = SwimmerStats::orderedEvents();
        $strokeOrder   = SwimmerStats::strokeOrder();
        $bests         = SwimmerStats::loadPersonalBests($userId);
        // The swimmer's package for this season decides the window their
        // attendance is measured over -- a Fall-session swimmer is not averaged
        // across a season sold in two halves.
        $swimmerPackage = $this->fetchTable('SeasonMemberships')->find()
            ->contain(['SeasonMembershipPackages'])
            ->where([
                'SeasonMemberships.user_id'      => $userId,
                'SeasonMemberships.season_id'    => $season->id,
                'SeasonMemberships.is_cancelled' => false,
            ])
            ->orderBy(['SeasonMemberships.created' => 'DESC'])
            ->first()?->season_membership_package;

        $practiceStats = SwimmerStats::loadPracticeStats($userId, $season, $swimmerPackage);
        // Beside the official ones, and never one of them. See PracticeTimeComparison.
        $practiceTimes = (new PracticeTimeComparison($this->lang))->forSwimmer($userId);

        $serviceLinksRaw = $this->fetchTable('UserSwimServices')->find()
            ->where(['user_id' => $userId])->all()->toList();
        $swimServiceLinks = array_reduce($serviceLinksRaw, function ($carry, $link) {
            $carry[$link->service_identifier][] = $link;
            return $carry;
        }, []);
        // Coaches manage their swimmers' links from a leadership screen, so this
        // follows the per-service switch but not the members' own fetch toggle.
        $availableServices = SwimServiceRegistry::enabled();

        $this->set(compact(
            'swimmer',
            'season',
            'coach',
            'swimmerStats',
            'orderedEvents',
            'strokeOrder',
            'bests',
            'practiceStats',
            'practiceTimes',
            'swimServiceLinks',
            'availableServices',
        ));
        $this->set('isOwnProfile', false);
        $this->set('title', h($swimmer->first_name . ' ' . $swimmer->last_name));

        return null;
    }

    /**
     * GET /coaching/swimmer-search — proxy external service swimmer autocomplete.
     */
    public function swimmerSearch(): Response
    {
        $this->request->allowMethod(['get']);
        $this->viewBuilder()->disableAutoLayout();

        return $this->_swimmersAtService();
    }

    /**
     * POST /coaching/swimmer-service-link — link a service identity to a swimmer.
     */
    public function swimmerServiceLink(): Response
    {
        $this->request->allowMethod(['post']);
        $this->viewBuilder()->disableAutoLayout();

        $targetUserId = trim((string)$this->request->getData('swimmer_user_id'));
        $serviceId    = trim((string)$this->request->getData('service_identifier'));
        $externalId   = trim((string)$this->request->getData('external_id'));
        $displayName  = trim((string)$this->request->getData('display_name'));

        if ($targetUserId === '' || $serviceId === '' || $externalId === '') {
            return $this->_jsonError(__('Something is missing from the request. Load the page again.'), 400);
        }
        if (!$this->_isSwimmer($targetUserId)) {
            return $this->_jsonError(__('This person is not a member of the club now.'), 403);
        }
        $links = $this->fetchTable('UserSwimServices');
        $refused = $links->claim($targetUserId, $serviceId, $externalId, $displayName);
        if ($refused !== null) {
            return $this->_jsonError($refused, 409);
        }

        return $this->_json(['success' => true]);
    }

    /** Whether somebody is a swimmer of the club today: a coach keeps the times of those, and of nobody else. */
    private function _isSwimmer(string $userId): bool
    {
        return $this->fetchTable('SeasonMemberships')->isMemberNow($userId);
    }

    /**
     * POST /coaching/swimmer-service-fetch — fetch & import times for a swimmer (coaches import directly).
     */
    public function swimmerServiceFetch(): Response
    {
        $this->request->allowMethod(['post']);
        $this->viewBuilder()->disableAutoLayout();

        $targetUserId = trim((string)$this->request->getData('swimmer_user_id'));
        $serviceId    = trim((string)$this->request->getData('service_identifier'));
        $externalId   = trim((string)$this->request->getData('external_id'));

        if ($targetUserId === '' || $serviceId === '' || $externalId === '') {
            return $this->_jsonError(__('Something is missing from the request. Load the page again.'), 400);
        }
        if (!$this->_isSwimmer($targetUserId)) {
            return $this->_jsonError(__('This person is not a member of the club now.'), 403);
        }

        $service = SwimServiceRegistry::getEnabled($serviceId);
        if ($service === null) {
            return $this->_jsonError(__('That swim-time service is turned off.'), 400);
        }
        $linked = $this->fetchTable('UserSwimServices')->exists([
            'user_id' => $targetUserId, 'service_identifier' => $serviceId, 'external_id' => $externalId,
        ]);
        if (!$linked) {
            return $this->_jsonError(__('That identity is not linked to this swimmer.'), 409);
        }

        try {
            set_time_limit(300);

            ['meets' => $meets, 'notRead' => $notRead] = (new NewMeets())->of($service, $targetUserId, $externalId);

            $importer = new TimeEntryImporter();
            $result   = AuditTrail::silenced(
                fn() => $importer->importDirect($targetUserId, $serviceId, $meets, $externalId),
            );

            return $this->_json([
                'success' => true,
                'created' => $result['created'],
                'skipped' => $result['skipped'],
                'not_read' => $notRead,
            ]);
        } catch (Throwable $e) {
            Log::error('[SwimService] times not fetched: ' . $e->getMessage(), ['exception' => $e]);

            return $this->_jsonError(__('The service did not answer as expected. Try again later.'), 502);
        }
    }

    /**
     * Add or edit the workout attached to a practice.
     */
    public function workout(int $practiceId): ?Response
    {
        $season = $this->_currentSeason();
        $coach  = $season ? $this->_currentCoach($season) : null;

        if (!$season || !$this->_mayCoach($coach)) {
            $this->Flash->error(__('You are not registered as a coach for the current season.'));

            return $this->redirect(['action' => 'index']);
        }

        $practicesTable = $this->fetchTable('SeasonPractices');
        $practice = $practicesTable->get($practiceId, contain: ['ClubWorkouts', 'ClubPracticeGroups', 'Places']);

        if ((int)$practice->season_id !== (int)$season->id) {
            $this->Flash->error(__('Invalid practice.'));

            return $this->redirect(['action' => 'index']);
        }

        $workoutsTable = $this->fetchTable('ClubWorkouts');

        // Opened from the practice's own page, the coach goes back there; otherwise to the dashboard.
        $backUrl = $this->request->getQuery('from') === 'practice'
            ? ['controller' => 'SeasonPractices', 'action' => 'view', $practice->id]
            : ['action' => 'index'];

        // Load or create the workout entity
        if ($practice->club_workout_id) {
            $workout = $workoutsTable->find('translations')->where(['ClubWorkouts.id' => $practice->club_workout_id])->firstOrFail();
        } else {
            $workout = $workoutsTable->newEmptyEntity();
        }

        if ($this->request->is(['post', 'put'])) {
            $userId   = $this->request->getAttribute('identity')->get('id');
            $data     = $this->request->getData();
            // Set by Build with AI when the workout was read off a board photograph.
            $builtFromPhoto = (int)($data['built_from_photo'] ?? 0);
            unset($data['built_from_photo']);

            $workout = $workoutsTable->patchEntity($workout, $data);
            $workout->created_by  = $workout->created_by ?? $userId;
            $workout->modified_by = $userId;

            if ($workoutsTable->save($workout)) {
                // Link the workout to the practice if not already linked
                if (!$practice->club_workout_id) {
                    $practice->club_workout_id = $workout->id;
                    $practicesTable->saveOrFail($practice);
                }
                $this->Flash->success(__('Workout saved.'));
                $this->_offerToDeleteBoardPhoto($builtFromPhoto, (int)$practice->id);

                return $this->redirect($backUrl);
            }
            $this->Flash->error(__('Could not save the workout. Please check the form.'));
        }

        $workoutTypes = $workoutsTable->ClubWorkoutTypes->find('list', keyField: 'id', valueField: 'name')->all();
        // The board photographed for this practice, offered to read when the model reads images.
        $aiSettings = AiSettings::load();
        /** @var \App\Model\Table\ContentPhotosTable $photosTable */
        $photosTable = $this->fetchTable('ContentPhotos');
        $boardPhotos = $aiSettings->readsImages('drafting')
            ? $photosTable->forOwner('SeasonPractices', (string)$practice->id)
            : [];
        $aiWorkouts = $aiSettings->isEnabled('drafting');
        // "Build from the board photo" on the practice page names the photograph to read.
        $chosenPhotoId = (int)$this->request->getQuery('photo');

        $this->set(compact(
            'practice',
            'workout',
            'workoutTypes',
            'season',
            'coach',
            'boardPhotos',
            'aiWorkouts',
            'backUrl',
            'chosenPhotoId',
        ));
        $this->set('title', __('Workout for {0}', $practice->name));

        return null;
    }

    /**
     * The workout page's *Build with AI*: a coach's shorthand, or a photograph of the board
     * attached to this practice, made into the builder's workout and a description in every
     * language (Docs/ai-assistance.md, section 8). Writes nothing; the form's Save does.
     *
     * POST JSON {shorthand, photo} → {ok, shorthand, workout, descriptions, totals} or {ok: false, error}.
     */
    public function workoutDraft(int $practiceId): Response
    {
        $this->request->allowMethod('post');
        $fail = fn(string $error, int $status): Response => $this->_json(['ok' => false, 'error' => $error], $status);
        $season = $this->_currentSeason();
        $coach = $season ? $this->_currentCoach($season) : null;
        /** @var \App\Model\Entity\SeasonPractice|null $practice */
        $practice = $this->fetchTable('SeasonPractices')->find()->where(['SeasonPractices.id' => $practiceId])->first();
        $ours = $season && $practice !== null && (int)$practice->season_id === (int)$season->id;
        if (!$ours || !$this->_mayCoach($coach)) {
            return $fail(__('You are not registered as a coach for the current season.'), 403);
        }
        $client = AiClient::fromSettings();
        if (!$client->isEnabled('drafting')) {
            return $fail(__('AI writing aids are not connected on this site.'), 503);
        }
        $userId = $this->request->getAttribute('identity')?->get('id');
        if (RequestThrottle::forAi()->hit($this->request, (string)($userId ?? ''))) {
            return $fail(__('Too many requests in a short time. Wait a few minutes, then try again.'), 429);
        }

        $images = [];
        $photoId = $this->request->getData('photo');
        if (is_numeric($photoId)) {
            if (!$client->settings()->readsImages('drafting')) {
                return $fail(__('The model connected for writing does not read images.'), 503);
            }
            $picture = (new RecordImages())->practicePhoto((int)$photoId, $practiceId);
            if ($picture === null) {
                return $fail(__('That photograph cannot be read.'), 422);
            }
            $images[] = $picture;
        }

        $locales = array_values((array)Configure::read('App.configuredLocales', ['en']));
        try {
            $draft = (new DraftWorkout($client))->draft(
                $images === [] ? mb_substr((string)$this->request->getData('shorthand'), 0, 4000) : '',
                $locales,
                $images,
                $userId,
                $practiceId,
            );
        } catch (WorkoutNotBuilt $e) {
            if ($e->shorthand === '') {
                return $fail(self::workoutRefusal($e, $images !== []), 422);
            }

            // What was read on the board reaches the coach, to correct and build from.
            return $this->_json([
                'ok' => false,
                // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                'error' => __('The workout read from the photograph did not add up, so nothing was filled. What was read is in the shorthand box: compare it with the photograph, correct it, and build again.'),
                'shorthand' => $e->shorthand,
            ], 422);
        } catch (AiRefusedException $e) {
            return $fail(self::workoutRefusal($e, $images !== []), 422);
        } catch (AiUnavailableException) {
            return $fail(__('The writing service did not answer. Try again in a moment.'), 503);
        }

        return $this->_json(['ok' => true] + $draft);
    }

    /**
     * Once the workout read off a board photograph is saved, the photograph has served its purpose:
     * offer to delete it, so the club does not keep pictures nobody needs. Only a photograph of this
     * practice; the delete itself is ContentPhotos::delete, which checks the coach's rights again.
     */
    private function _offerToDeleteBoardPhoto(int $photoId, int $practiceId): void
    {
        if ($photoId <= 0) {
            return;
        }
        $photo = $this->fetchTable('ContentPhotos')->find()
            ->where(['id' => $photoId, 'model' => 'SeasonPractices', 'foreign_key' => (string)$practiceId])
            ->first();
        if ($photo === null) {
            return;
        }
        $this->Flash->set(
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            __('The workout was built from this photo of the board. Now that it is saved, the photo is no longer needed: delete it?'),
            [
                'element' => 'board_photo',
                'params' => [
                    'photoId' => $photoId,
                    'thumbnail' => sprintf('/image/content/%d', $photoId),
                    'deleteUrl' => Router::url(['controller' => 'ContentPhotos', 'action' => 'delete', $photoId]),
                ],
            ],
        );
    }

    /**
     * Why no workout was built, in words for the coach.
     */
    private static function workoutRefusal(AiRefusedException $e, bool $fromPhoto): string
    {
        $message = $e->getMessage();
        if ($message === 'Nothing to draft from.') {
            return __('Write the workout in shorthand first, or choose a photograph of the board.');
        }
        if ($message === 'Shorthand not counted.' || str_contains($message, 'not counted')) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $sentence = __('The shorthand could not be counted. Write each set as repetitions × distance, such as 10x100 @1:40, and try again.');

            return $sentence;
        }
        if (str_contains($message, 'totals')) {
            return $fromPhoto
                // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                ? __('The workout read from the photograph did not add up to what was read, so nothing was filled. Try again, or type the shorthand.')
                // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                : __('The workout built did not add up to the shorthand\'s distances and send-offs, so nothing was filled. Try again.');
        }

        return __('The workout did not pass the checks, so nothing was filled. Try again.');
    }

    /**
     * Remove the current coach from a practice.
     */
    public function unassign(int $practiceId): ?Response
    {
        $this->request->allowMethod(['post']);

        $season = $this->_currentSeason();
        $coach  = $season ? $this->_currentCoach($season) : null;

        if (!$season || !$coach) {
            $this->Flash->error(__('Session expired — please reload.'));

            return $this->redirect(['action' => 'index']);
        }

        $practicesTable = $this->fetchTable('SeasonPractices');
        $practice = $practicesTable->get($practiceId, contain: ['ClubCoaches']);

        if ((int)$practice->season_id !== (int)$season->id) {
            $this->Flash->error(__('Invalid practice.'));

            return $this->redirect(['action' => 'index']);
        }

        $practicesTable->ClubCoaches->unlink($practice, [$coach]);
        $this->Flash->success(__('You have been removed from this practice.'));

        return $this->redirect(['action' => 'index']);
    }
}
