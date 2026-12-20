<?php
declare(strict_types=1);

namespace App\Controller;

use App\Auth\Staff;
use App\Lib\SwimTime;
use App\Model\Entity\SwimTimeEntry;
use App\Service\Ai\AiSettings;
use App\Service\LaneCrowding;
use App\Service\PhotoOwners;
use App\Service\PracticeAccess;
use App\Service\PracticeTimeComparison;
use App\Service\PracticeTimeRecorder;
use App\Service\Workouts\WorkoutEditing;
use App\Service\Workouts\WorkoutFormat;
use Cake\Database\Expression\QueryExpression;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\ORM\Exception\PersistenceFailedException;
use Cake\ORM\Query\SelectQuery;
use Closure;
use Exception;
use Throwable;

/**
 * Public read-only + attendance/timing practices controller.
 *
 * @property \App\Model\Table\SeasonPracticesTable $SeasonPractices
 */
class SeasonPracticesController extends AppController
{
    /**
     * @var array<int, \Cake\Datasource\EntityInterface|null>
     */
    private array $_practices = [];

    /**
     * @var array<int, \App\Service\PracticeAccess>
     */
    private array $_access = [];

    public function index(): void
    {
        /*
         * `ClubCoaches.Users`, because a coach row holds a `user_id` and not a name.
         *
         * The list has always contained `ClubCoaches` and the template has always read
         * `$practice->coaches` -- an association whose property is `club_coaches` -- so the coach
         * line never rendered on either of these two screens, and would have been blank if it had.
         * FB-0039.
         */
        $contain = [
            'ClubCoaches' => ['Users'],
            'Places',
            'Seasons',
        ];

        /*
         * The season a member is in, and both ends of it. FB-0039.
         *
         * This page answered one question -- "what is on next?" -- and `findUpcomingPractices()`
         * is that question: `date >= today`, six rows, oldest first. The home page asks it too,
         * and a card on a home page wanting six is right. But the link under that card says "all
         * practices", and what it opened was the same six again.
         *
         * "A member only sees upcoming practices. Past practices in the current season are not
         * reachable, preventing a member to see who was swimming with them yesterday, what the
         * workout was." Every one of those things is already on the practice page -- the roster,
         * the times, the photograph of the board -- and had no route to it once the date passed.
         *
         * So the finder is left exactly as it is, because the home page still wants six upcoming,
         * and this page asks its own question instead: one season, both directions, no cap. A
         * season is a few hundred practices at the outside and each row is one list item, which is
         * what the admin practices tab already renders unpaginated.
         *
         * Scoped to the current season on purpose rather than to "everything before today". A
         * member is asking about the season they are swimming in; last year's roster is a
         * different question, and answering it here would put every member the club has ever had
         * one click from a page that was made members-only for exactly that reason on 2026-09-12.
         */
        $seasons = $this->fetchTable('Seasons');
        $season = $seasons->find('currentSeason')->first()
            ?? $seasons->find('currentRegistrationSeason')->first();

        $showPast = $this->request->getQuery('show') === 'past';
        $practicesTable = $this->fetchTable('SeasonPractices');

        if ($season === null) {
            // Nothing is in progress, so there is no season to look back over. The list is the six
            // upcoming it has always been, and the template offers no toggle.
            $practices = $practicesTable->find('upcomingPractices', contain: $contain)->all();
            $pastCount = 0;
        } else {
            $today = (new Date())->format('Y-m-d');
            $scoped = fn(): SelectQuery => $practicesTable->find()
                ->contain($contain)
                ->where(['SeasonPractices.season_id' => $season->get('id')]);

            // Counted whether or not it is being shown: the toggle is only worth offering when
            // there is something behind it, and on the first day of a season there is not.
            $pastCount = $scoped()->where(['SeasonPractices.date <' => $today])->count();

            $practices = $showPast
                ? $scoped()
                    ->where(['SeasonPractices.date <' => $today])
                    // Most recent first: "who was swimming with me yesterday" is the question, and
                    // yesterday is at the top rather than at the end of the season's history.
                    ->orderBy(['SeasonPractices.date' => 'DESC', 'SeasonPractices.start_time' => 'DESC'])
                    ->all()
                : $scoped()
                    ->where(['SeasonPractices.date >=' => $today])
                    ->orderBy(['SeasonPractices.date' => 'ASC', 'SeasonPractices.start_time' => 'ASC'])
                    ->all();
        }

        $this->set(compact('practices', 'season', 'showPast', 'pastCount'));
    }

    public function view(int $id): ?Response
    {
        try {
            /*
             * What a member comes to this page for: when, where, who is coaching, which group.
             *
             * `Places.Locations` is the pool's street address and its coordinates, which the page
             * showed none of; `ClubCoaches.Users` is the coach's name, which a `club_coaches` row
             * does not carry; `ClubPracticeGroups` is whether this practice is yours. All three
             * associations already existed and none of them was read. FB-0039.
             */
            $practice = $this->fetchTable('SeasonPractices')->get($id, contain: [
                'Seasons',
                'Places' => ['Locations'],
                'ClubCoaches' => ['Users'],
                'ClubWorkouts',
                'ClubPracticeGroups',
            ]);
        } catch (\Cake\Datasource\Exception\RecordNotFoundException) {
            $this->Flash->error(__('Practice not found.'));
            return $this->redirect(['action' => 'index']);
        }

        $lanes = $this->_decodeLanes($practice->lanes ?? null);
        // How many swimmers a lane holds before the pool view flags it: this practice's number, or
        // its pool's usual one, or none (counted, never flagged). A flag, not a refusal: whether
        // one more swimmer goes in is the coach's call on deck.
        $laneCapacity = LaneCrowding::laneCapacityOf($practice);

        // Determine default swim course from place pool_length
        $poolLength   = $practice->place->pool_length ?? null;
        $defaultCourseId     = 1; // SC fallback
        $needsCourseSelection = false;
        if ($poolLength === 50) {
            $defaultCourseId     = 2; // LC default for 50m
            $needsCourseSelection = true;
        }

        $identity      = $this->request->getAttribute('identity');
        $isLoggedIn    = $identity !== null;
        $isSuperuser   = Staff::isSuperuser($identity);

        // Who this visitor is here, and whether the practice is close enough to now for
        // attendance or the stopwatch. The same object guards the endpoints below, so the
        // page and the actions cannot disagree about it.
        $access         = $this->_practiceAccess($practice);
        $canEditWorkout = $access->isLeader();
        $variationLabels = PracticeTimeRecorder::variationLabels();

        /*
         * The workout off the whiteboard.
         *
         * Coaches write the session on the board and it is wiped before anybody writes it down, so
         * a photograph taken on the phone already in their hand is the only record that survives.
         * Uploading is theirs; everybody signed in can look.
         */
        $practiceId = (string)$practice->get('id');
        /** @var \App\Model\Table\ContentPhotosTable $photosTable */
        $photosTable = $this->fetchTable('ContentPhotos');
        $photos = $photosTable->forOwner('SeasonPractices', $practiceId);
        $canAddPhotos = PhotoOwners::mayManage('SeasonPractices', $practiceId, $identity);

        /*
         * Where Add/Edit Workout goes. The coaching page is tied to this practice and carries
         * *Build with AI*, so whoever may use it goes there and comes back here; the club's officers
         * who do not coach keep the plain workout form.
         *
         * With a board photo and no workout yet, a reader of images is offered as the first step:
         * the photo is the only record of the session, and the button opens the page with it chosen.
         */
        // The workout's total, from its sets (what the page shows below), else the stored figure.
        $workoutDistance = null;
        $workoutEntity = $practice->get('club_workout');
        if ($workoutEntity !== null) {
            $sets = json_decode((string)$workoutEntity->get('workout_json'), true);
            $workoutDistance = is_array($sets) ? WorkoutFormat::distance($sets) : 0;
            $workoutDistance = $workoutDistance ?: ((int)$workoutEntity->get('distance') ?: null);
        }

        $workoutUrl = null;
        $boardBuildUrl = null;
        if ($canEditWorkout) {
            $workoutId = $practice->get('club_workout_id');
            if (WorkoutEditing::mayEdit($identity, $practice)) {
                $workoutUrl = [
                    'controller' => 'Coaching',
                    'action' => 'workout',
                    $practice->get('id'),
                    '?' => ['from' => 'practice'],
                ];
                if (!$workoutId && $photos !== [] && AiSettings::load()->readsImages('drafting')) {
                    $boardBuildUrl = $workoutUrl;
                    $boardBuildUrl['?']['photo'] = $photos[0]->get('id');
                }
            } else {
                $workoutUrl = $workoutId ? '/admin/club/workouts/edit/' . $workoutId : '/admin/club/workouts/add';
            }
        }

        $swimmersHidden = $access->canSeeSwimmers() ? null : self::_swimmersAreForMembers();

        $this->set(compact(
            'practice',
            'swimmersHidden',
            'lanes',
            'laneCapacity',
            'defaultCourseId',
            'needsCourseSelection',
            'isLoggedIn',
            'isSuperuser',
            'canEditWorkout',
            'access',
            'photos',
            'canAddPhotos',
            'variationLabels',
            'workoutUrl',
            'boardBuildUrl',
            'workoutDistance',
        ));
        return null;
    }

    /**
     * Who the current visitor is at this practice, and whether the windows are open.
     *
     * Leaders are coaches, executives and superusers (App\Auth\Staff). Membership is checked against this
     * practice's own season, so last season's swimmers do not keep the stopwatch.
     */
    private function _practiceAccess(\Cake\Datasource\EntityInterface $practice): PracticeAccess
    {
        return $this->_access[(int)$practice->get('id')] ??= $this->_accessTo($practice);
    }

    private function _accessTo(EntityInterface $practice): PracticeAccess
    {
        $identity = $this->request->getAttribute('identity');
        $uid      = $identity?->get('id');

        $isLeader = false;
        $isMember = false;

        if ($uid !== null) {
            $isLeader = Staff::leads($identity);

            /** @var \App\Model\Table\SeasonMembershipsTable $memberships */
            $memberships = $this->fetchTable('SeasonMemberships');
            $isMember = $memberships->isMemberOf((string)$uid, (int)$practice->get('season_id'));
        }

        return new PracticeAccess(
            $practice,
            $this->fetchTable('SiteSettings')->timezone(),
            $isLeader,
            $isMember
        );
    }

    /**
     * Refuses an attendance change the visitor is not entitled to make.
     *
     * Returns the response to send, or null to carry on. Hiding the button is not the
     * control; this is.
     */
    private function _denyAttendance(int $practiceId): ?Response
    {
        $practice = $this->_practice($practiceId);
        if ($practice === null) {
            return $this->_jsonError('Not found', 404);
        }
        $access = $this->_practiceAccess($practice);

        return $access->canManageAttendance()
            ? null
            : $this->_jsonError($access->attendanceUnavailableReason() ?? 'Forbidden', 403);
    }

    /** Refuses a practice-time change outside the stopwatch window or the allowed roles. */
    private function _denyStopwatch(int $practiceId): ?Response
    {
        return $this->_deny(
            $practiceId,
            fn(PracticeAccess $a) => $a->canUseStopwatch(),
            fn(PracticeAccess $a) => $a->stopwatchUnavailableReason(),
        );
    }

    /**
     * Refuses whatever `$allowed` says no to, with the reason `$reason` gives.
     *
     * @param \Closure(\App\Service\PracticeAccess): bool $allowed
     * @param \Closure(\App\Service\PracticeAccess): ?string $reason
     */
    private function _deny(int $practiceId, Closure $allowed, Closure $reason): ?Response
    {
        $practice = $this->_practice($practiceId);
        if ($practice === null) {
            return $this->_jsonError('Not found', 404);
        }
        $access = $this->_practiceAccess($practice);

        return $allowed($access) ? null : $this->_jsonError($reason($access) ?? __('Forbidden'), 403);
    }

    /** What somebody reads in place of the swimmers at a practice, on the page and from its endpoints. */
    private static function _swimmersAreForMembers(): string
    {
        return __('Who swims and their times are shown to this season’s members, once their payment is recorded.');
    }

    /** A practice with what the time recorder needs of it, read once: to let somebody in, and to save. */
    private function _practice(int $practiceId): ?EntityInterface
    {
        return $this->_practices[$practiceId] ??= $this->fetchTable('SeasonPractices')->find()
            ->contain(['Places'])
            ->where(['SeasonPractices.id' => $practiceId])
            ->first();
    }

    /** The recorder for whoever is asking. */
    private function _recorder(int $practiceId): PracticeTimeRecorder
    {
        $practice = $this->_practice($practiceId) ?? throw new RecordNotFoundException();

        return new PracticeTimeRecorder($practice, $this->_practiceAccess($practice)->isLeader());
    }

    /**
     * A recorder's refusal as JSON: the first message for a form that shows one, and every one by row
     * for a form that shows them where they belong.
     *
     * @param array<int, string> $errors
     */
    private function _recordErrors(array $errors): Response
    {
        return $this->_json([
            'error'  => reset($errors) ?: __('Not saved.'),
            'errors' => array_map(
                fn($row, $message) => ['row' => $row, 'message' => $message],
                array_keys($errors),
                array_values($errors),
            ),
        ])->withStatus(422);
    }

    // ── Attendance endpoints ───────────────────────────────────────────────────

    /** GET /season-practices/attendance-data/{id} */
    public function attendanceData(int $id): Response
    {
        $this->request->allowMethod('get');
        // The static rule in config/permissions.php requires an identity too; this is the
        // controller being the authority, as it is for every write endpoint below.
        if (!$this->request->getAttribute('identity')) {
            return $this->_jsonError('Unauthorized', 401);
        }
        $denied = $this->_deny(
            $id,
            fn(PracticeAccess $a) => $a->canSeeSwimmers(),
            fn(PracticeAccess $a) => self::_swimmersAreForMembers(),
        );
        if ($denied) {
            return $denied;
        }
        $members = $this->fetchTable('SeasonPracticesSeasonMemberships')->unhydratedFind()
            ->select([
                'id'                   => 'SeasonPracticesSeasonMemberships.id',
                'user_id'              => 'Users.id',
                'season_membership_id' => 'SeasonPracticesSeasonMemberships.season_membership_id',
                'lane'                 => 'SeasonPracticesSeasonMemberships.lane',
                'first_name'           => 'Users.first_name',
                'last_name'            => 'Users.last_name',
                'photo'                => 'Users.photo',
                'photo_dir'            => 'Users.photo_dir',
            ])
            ->innerJoinWith('SeasonMemberships.Users')
            ->where(['SeasonPracticesSeasonMemberships.season_practice_id' => $id])
            // First name first, to match how the screen names everybody. FB-0019.
            ->orderBy([
                'SeasonPracticesSeasonMemberships.lane' => 'ASC',
                'Users.first_name' => 'ASC',
                'Users.last_name'  => 'ASC',
            ])
            ->all()
            ->toList();

        foreach ($members as &$m) {
            $m['photo_url'] = (!empty($m['photo']) && !empty($m['photo_dir']))
                ? sprintf('/image/member/%s', $m['user_id'])
                : null;
            unset($m['photo'], $m['photo_dir'], $m['user_id']);
        }
        unset($m);

        $guests = $this->fetchTable('SeasonPracticeGuests')->find()
            ->where(['season_practice_id' => $id])
            ->orderBy(['id' => 'ASC'])
            ->all()
            ->map(fn($g) => [
                'id' => $g->id,
                'name' => $g->name,
                'lane' => $g->lane,
                'is_guest' => true,
            ])
            ->toArray();

        return $this->_json(['members' => $members, 'guests' => $guests]);
    }

    /** POST /season-practices/toggle-attendance/{id}   body: season_membership_id, lane */
    public function toggleAttendance(int $id): Response
    {
        $this->request->allowMethod('post');
        if (!$this->request->getAttribute('identity')) return $this->_jsonError('Unauthorized', 401);
        if ($denied = $this->_denyAttendance($id)) return $denied;

        $membershipId = (string)$this->request->getData('season_membership_id');
        if ($membershipId === '') {
            return $this->_jsonError(__d('cake', 'This field is required'), 400);
        }
        $lane = $this->_lane($this->request->getData('lane'), $id);
        if ($lane === false) {
            return $this->_jsonError(__('That is not one of this practice’s lanes.'), 400);
        }

        $table    = $this->fetchTable('SeasonPracticesSeasonMemberships');
        $who      = ['season_practice_id' => $id, 'season_membership_id' => $membershipId];

        try {
            $existing = $table->find()->where($who)->first();
            if ($existing === null) {
                $record = $table->newEntity($who + ['lane' => $lane]);
                if ($table->save($record)) {
                    return $this->_json(['action' => 'added', 'id' => $record->get('id'), 'lane' => $lane]);
                }
                // Somebody else marked them present in the same moment, which is what was asked for.
                $existing = $table->find()->where($who)->first()
                    ?? throw new PersistenceFailedException($record, ['save']);
            }
            $existing->set('lane', $lane);
            $table->saveOrFail($existing);
        } catch (Exception $e) {
            return $this->_jsonFailure($e);
        }

        return $this->_json(['action' => 'updated', 'id' => $existing->get('id'), 'lane' => $lane]);
    }

    /** POST /season-practices/remove-attendee/{id}   body: type (member|guest), record_id */
    public function removeAttendee(int $id): Response
    {
        $this->request->allowMethod('post');
        if (!$this->request->getAttribute('identity')) return $this->_jsonError('Unauthorized', 401);
        if ($denied = $this->_denyAttendance($id)) return $denied;

        $type     = $this->request->getData('type');
        $recordId = (int)$this->request->getData('record_id');

        $attendance = $this->fetchTable(
            $type === 'guest' ? 'SeasonPracticeGuests' : 'SeasonPracticesSeasonMemberships',
        );
        $row = $attendance->find()->where(['id' => $recordId, 'season_practice_id' => $id])->first();
        if ($row !== null) {
            $attendance->deleteOrFail($row);
        }

        return $this->_json(['success' => true]);
    }

    /**
     * Move somebody already on the practice into another lane, or out of all of them.
     *
     * POST /season-practices/move-attendee/{id}   body: type (member|guest), record_id, lane
     *
     * Members could always be moved -- `toggleAttendance` updates the lane when the row already
     * exists -- but only by searching for the swimmer again, and guests could not be moved at all.
     * This works on the row that is already there, which is what the screen has to hand when a
     * coach taps somebody's name, and it is the only way to rescue the guests added before a lane
     * was something a guest could have.
     *
     * An empty lane means the practice but no lane, which is a real answer, not a failure to
     * choose one.
     */
    public function moveAttendee(int $id): Response
    {
        $this->request->allowMethod('post');
        if (!$this->request->getAttribute('identity')) return $this->_jsonError('Unauthorized', 401);
        if ($denied = $this->_denyAttendance($id)) return $denied;

        $type     = $this->request->getData('type');
        $recordId = (int)$this->request->getData('record_id');
        $lane     = $this->_lane($this->request->getData('lane'), $id);
        if ($lane === false) {
            return $this->_jsonError(__('That is not one of this practice’s lanes.'), 400);
        }

        $table = $this->fetchTable(
            $type === 'guest' ? 'SeasonPracticeGuests' : 'SeasonPracticesSeasonMemberships',
        );

        // Scoped to this practice so a stale screen cannot reach into another one.
        $record = $table->find()
            ->where(['id' => $recordId, 'season_practice_id' => $id])
            ->first();

        if (!$record) {
            return $this->_jsonError('That swimmer is no longer on this practice.', 404);
        }

        try {
            $record->lane = $lane;
            $table->saveOrFail($record);
        } catch (Exception $e) {
            return $this->_jsonFailure($e);
        }

        return $this->_json(['id' => $record->id, 'lane' => $lane]);
    }

    /**
     * A lane as the database wants it: one of this practice's own lanes, or null.
     *
     * The screen sends '' for the no-lane column, and an absent key reads as null; both mean "on
     * the practice, lane unknown", which is the case this whole path exists to allow.
     *
     * Anything else is checked against the practice rather than waved through. `lane` is an
     * unsigned smallint, and setting a property straight onto an entity skips validation entirely
     * -- it only runs when marshalling -- so a junk value went to MySQL and came back as a bare
     * 500 out of the driver. Returns false for "not a lane here", which the caller turns into a
     * plain 400 instead.
     *
     * @return int|false|null
     */
    private function _lane(mixed $value, int $practiceId): int|false|null
    {
        if ($value === '' || $value === null) {
            return null;
        }

        $lane    = (int)$value;
        $practice = $this->SeasonPractices->find()
            ->select(['lanes'])
            ->where(['id' => $practiceId])
            ->first();

        return in_array($lane, $this->_decodeLanes($practice->lanes ?? null), false)
            ? $lane
            : false;
    }

    /** The lanes a practice has, from the JSON column that may already be decoded for us. */
    private function _decodeLanes(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values($raw);
        }
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);

            return is_array($decoded) ? array_values($decoded) : [];
        }

        return [];
    }

    /** POST /season-practices/add-guest/{id}   body: name */
    public function addGuest(int $id): Response
    {
        $this->request->allowMethod('post');
        if (!$this->request->getAttribute('identity')) return $this->_jsonError('Unauthorized', 401);
        if ($denied = $this->_denyAttendance($id)) return $denied;

        $name = trim((string)$this->request->getData('name'));
        if ($name === '') return $this->_jsonError('Name is required', 400);

        $lane = $this->_lane($this->request->getData('lane'), $id);
        if ($lane === false) {
            return $this->_jsonError(__('That is not one of this practice’s lanes.'), 400);
        }

        $table = $this->fetchTable('SeasonPracticeGuests');

        try {
            $guest = $table->saveOrFail($table->newEntity([
                'season_practice_id' => $id,
                'name'               => $name,
                'lane'               => $lane,
            ]));
        } catch (Exception $e) {
            return $this->_jsonFailure($e);
        }

        return $this->_json([
            'id' => $guest->id,
            'name' => $guest->name,
            'lane' => $guest->lane,
            'is_guest' => true,
        ]);
    }

    /**
     * The swimmers marked present, for the list a coach types times against.
     *
     * GET /season-practices/present-swimmers/{id}
     *
     * Separate from attendanceData(), which every signed-in member reads and which leaves out who each
     * swimmer is; entering times needs the user, and is for coaches only.
     */
    public function presentSwimmers(int $id): Response
    {
        $this->request->allowMethod('get');
        $denied = $this->_deny(
            $id,
            fn(PracticeAccess $a) => $a->canEnterTimes(),
            fn(PracticeAccess $a) => $a->enterTimesUnavailableReason(),
        );
        if ($denied) {
            return $denied;
        }

        $rows = $this->fetchTable('SeasonPracticesSeasonMemberships')->unhydratedFind()
            ->select([
                'user_id'    => 'Users.id',
                'first_name' => 'Users.first_name',
                'last_name'  => 'Users.last_name',
                'lane'       => 'SeasonPracticesSeasonMemberships.lane',
            ])
            ->innerJoinWith('SeasonMemberships.Users')
            ->where(['SeasonPracticesSeasonMemberships.season_practice_id' => $id])
            // First name first, as everywhere on this page. FB-0019.
            ->orderBy([
                'SeasonPracticesSeasonMemberships.lane' => 'ASC',
                'Users.first_name' => 'ASC',
                'Users.last_name'  => 'ASC',
            ])
            ->all()
            ->toList();

        return $this->_json(['swimmers' => $rows]);
    }

    /** GET /season-practices/member-search/{id}?q=name */
    public function memberSearch(int $id): Response
    {
        $this->request->allowMethod('get');
        // Attendance and both ways of recording a time search the same swimmers; a member holding
        // the stopwatch was refused here, and so could time somebody but never save it.
        $denied = $this->_deny(
            $id,
            fn(PracticeAccess $a) => $a->canSearchSwimmers(),
            fn(PracticeAccess $a) => $a->stopwatchUnavailableReason(),
        );
        if ($denied) {
            return $denied;
        }
        $q = trim((string)$this->request->getQuery('q', ''));
        if (strlen($q) < 2) {
            return $this->_json([]);
        }
        $excludeAttending = $this->request->getQuery('exclude') === 'attending';

        $practice = $this->fetchTable('SeasonPractices')->get($id);
        $like     = '%' . $q . '%';

        // Who is timed is a member. Whoever came is marked present, their registration finished or not.
        $search = $this->fetchTable('SeasonMemberships')->unhydratedFind($excludeAttending ? 'all' : 'held');
        $concat = fn(string $a, string $b) => $search->func()->concat([
            $a => 'identifier', ' ', $b => 'identifier',
        ]);
        $rows = $search
            ->select([
                'membership_id'  => 'SeasonMemberships.id',
                'user_id'        => 'Users.id',
                'first_name'     => 'Users.first_name',
                'last_name'      => 'Users.last_name',
                'date_of_birth'  => 'Users.date_of_birth',
                'photo'          => 'Users.photo',
                'photo_dir'      => 'Users.photo_dir',
                'swim_gender_id' => 'Users.swim_gender_id',
                'min_age'        => 'SwimAgeGroups.min_age',
                'max_age'        => 'SwimAgeGroups.max_age',
            ])
            ->innerJoinWith('Users')
            // Explicit join: leftJoinWith would need SeasonMemberships.swim_age_group_id
            // in the SELECT, which would leak an extra key into the JSON response.
            ->leftJoin(
                ['SwimAgeGroups' => $this->fetchTable('SwimAgeGroups')->getTable()],
                fn(QueryExpression $on): QueryExpression => $on
                    ->equalFields('SwimAgeGroups.id', 'SeasonMemberships.swim_age_group_id'),
            )
            ->where([
                'SeasonMemberships.season_id'    => $practice->season_id,
                'SeasonMemberships.is_cancelled' => 0,
                'OR' => [
                    ['Users.first_name LIKE' => $like],
                    ['Users.last_name LIKE'  => $like],
                    $search->expr()->like($concat('Users.first_name', 'Users.last_name'), $like),
                    $search->expr()->like($concat('Users.last_name', 'Users.first_name'), $like),
                ],
            ])
            /*
             * Whoever is already marked present drops out of the suggestions. FB-0018.
             *
             * The attendance picker exists to add somebody; offering the swimmers already in the
             * pool is noise, and it is worst exactly where it hurts most -- among the several
             * swimmers who share a first name, where the one you want is the one not yet listed.
             * The stopwatch does not pass this, because there the swimmers present are the only
             * ones worth timing.
             */
            ->where(function ($exp) use ($id, $excludeAttending) {
                if (!$excludeAttending) {
                    return $exp;
                }
                $attending = $this->fetchTable('SeasonPracticesSeasonMemberships')->find()
                    ->select(['SeasonPracticesSeasonMemberships.season_membership_id'])
                    ->where(['SeasonPracticesSeasonMemberships.season_practice_id' => $id]);

                return $exp->notIn('SeasonMemberships.id', $attending);
            })
            // First name first, because that is what a coach on the pool deck knows. FB-0019.
            ->orderBy(['Users.first_name' => 'ASC', 'Users.last_name' => 'ASC'])
            ->limit(10)
            // Belt and braces: if WhoDidIt is ever enabled for SeasonMemberships,
            // its createdBy/modifiedBy objects would be appended to every row and
            // leak into this JSON autocomplete response. This pins them off.
            ->applyOptions(['whoDidIt' => false])
            ->all()
            ->toList();

        /*
         * Whether each is already marked present, so a coach recording a time for somebody who is
         * not is offered a lane for them: saving the time marks them present.
         */
        $present = $this->fetchTable('SeasonPracticesSeasonMemberships')->unhydratedFind()
            ->select(['season_membership_id'])
            ->where(['season_practice_id' => $id])
            ->all()
            ->extract('season_membership_id')
            ->toList();
        $present = array_fill_keys(array_map('strval', $present), true);
        foreach ($rows as &$row) {
            $row['attending'] = isset($present[(string)$row['membership_id']]);
        }
        unset($row);

        return $this->_json(array_values($this->_decorateSwimmers($rows, $practice)));
    }

    /**
     * Everything that tells two swimmers of the same name apart.
     *
     * The club has several swimmers sharing a first name and has had two sharing both names, so a
     * list of names is not enough to pick from: a photograph, an age and the lanes they usually
     * swim in at this pool are what a coach actually recognises. FB-0020.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function _decorateSwimmers(array $rows, EntityInterface $practice): array
    {
        $lanes = $this->_usualLanes(
            array_map(strval(...), array_column($rows, 'user_id')),
            $practice->get('place_id') !== null ? (int)$practice->get('place_id') : null,
        );
        $today = Date::now();

        foreach ($rows as &$row) {
            $row['photo_url'] = !empty($row['photo']) && !empty($row['photo_dir'])
                ? sprintf('/image/member/%s', $row['user_id'])
                : null;
            unset($row['photo'], $row['photo_dir']);

            $born = $row['date_of_birth'] ?? null;
            $row['age'] = $born instanceof Date ? $born->diffInYears($today) : null;
            unset($row['date_of_birth']);

            $row['usual_lanes'] = $lanes[(string)$row['user_id']] ?? [];
        }

        return $rows;
    }

    /**
     * The lanes each of these swimmers is most often put in at this pool.
     *
     * By user rather than by membership, so a swimmer who has been in the club for three seasons
     * brings three seasons of habit with them; by place, because lane 1 at one pool is not lane 1
     * at another.
     *
     * @param array<int, string> $userIds
     * @return array<string, array<int, int>>
     */
    private function _usualLanes(array $userIds, ?int $placeId): array
    {
        if (!$userIds || $placeId === null) {
            return [];
        }

        $rows = $this->fetchTable('SeasonPracticesSeasonMemberships')->unhydratedFind()
            ->select(fn(SelectQuery $q) => [
                'user_id' => 'SeasonMemberships.user_id',
                'lane'    => 'SeasonPracticesSeasonMemberships.lane',
                'n'       => $q->func()->count('*'),
            ])
            ->innerJoinWith('SeasonMemberships')
            ->innerJoinWith('SeasonPractices')
            ->where([
                'SeasonMemberships.user_id IN' => $userIds,
                'SeasonPracticesSeasonMemberships.lane IS NOT' => null,
                'SeasonPractices.place_id' => $placeId,
            ])
            ->groupBy(['SeasonMemberships.user_id', 'SeasonPracticesSeasonMemberships.lane'])
            ->orderBy(['n' => 'DESC', 'lane' => 'ASC'])
            ->all()
            ->toList();

        $byUser = [];
        foreach ($rows as $row) {
            $userId = (string)$row['user_id'];
            // Two is as many as a coach reads at a glance; a third is noise.
            if (count($byUser[$userId] ?? []) >= 2) {
                continue;
            }
            $byUser[$userId][] = (int)$row['lane'];
        }

        return $byUser;
    }

    // ── Stopwatch / time entry endpoint ───────────────────────────────────────

    /**
     * The stopwatch's save: one swimmer, one time, its laps.
     *
     * POST /season-practices/save-time-entry/{id}
     * body: user_id, stroke_code, distance, swim_course_id, total_time (centiseconds), variation,
     *       note, lane, laps[i][distance|lap_time|cumulative_time], save_key
     */
    public function saveTimeEntry(int $id): Response
    {
        $this->request->allowMethod('post');
        $identity = $this->request->getAttribute('identity');
        if (!$identity) return $this->_jsonError('Unauthorized', 401);
        if ($denied = $this->_denyStopwatch($id)) return $denied;

        $userId    = (string)$this->request->getData('user_id');
        $totalTime = (int)$this->request->getData('total_time'); // centiseconds
        if ($userId === '' || !$this->request->getData('stroke_code') || !$this->request->getData('distance')) {
            return $this->_jsonError(__('Choose a swimmer, a stroke and a distance.'), 400);
        }

        $splits = [];
        foreach ((array)$this->request->getData('laps') as $lap) {
            $splits[] = [
                'distance'        => (float)($lap['distance'] ?? 0),
                'lap_time'        => (int)($lap['lap_time'] ?? 0),
                'cumulative_time' => (int)($lap['cumulative_time'] ?? 0),
            ];
        }

        try {
            $result = $this->_recorder($id)->record($this->_timedEvent(), [[
                'user_id' => $userId,
                'time'    => $totalTime > 0 ? $totalTime : null,
                'lane'    => $this->request->getData('lane'),
                'splits'  => $splits,
            ]]);
        } catch (Exception $e) {
            return $this->_jsonFailure($e);
        }
        if ($result['errors']) {
            return $this->_recordErrors($result['errors']);
        }

        return $this->_json([
            'id'             => $result['saved'][0],
            'success'        => true,
            'marked_present' => $result['marked_present'] !== [],
        ]);
    }

    /**
     * Times typed in by a coach: one event, any number of swimmers.
     *
     * POST /season-practices/save-time-entries/{id}
     * body: stroke_code, distance, swim_course_id, variation, note, save_key,
     *       rows[i][user_id|time|lane] with `time` as written ("1:05.32", "65,3")
     *
     * A row with no time is left out, so a coach can work down the list of swimmers present and
     * fill in only the ones who swam. Anything else wrong saves nothing and says which row.
     */
    public function saveTimeEntries(int $id): Response
    {
        $this->request->allowMethod('post');
        if (!$this->request->getAttribute('identity')) {
            return $this->_jsonError('Unauthorized', 401);
        }
        $denied = $this->_deny(
            $id,
            fn(PracticeAccess $a) => $a->canEnterTimes(),
            fn(PracticeAccess $a) => $a->enterTimesUnavailableReason(),
        );
        if ($denied) {
            return $denied;
        }

        $rows = [];
        $rowKeys = [];
        foreach ((array)$this->request->getData('rows') as $key => $row) {
            $written = trim((string)($row['time'] ?? ''));
            if ($written === '' || empty($row['user_id'])) {
                continue;
            }
            $rowKeys[] = $key;
            $rows[] = [
                'user_id' => (string)$row['user_id'],
                'time'    => SwimTime::parse($written),
                'lane'    => $row['lane'] ?? null,
            ];
        }

        try {
            $result = $this->_recorder($id)->record($this->_timedEvent(), $rows);
        } catch (Exception $e) {
            return $this->_jsonFailure($e);
        }
        if ($result['errors']) {
            // Back to the keys the form sent, so each message lands on its own row.
            $byFormRow = [];
            foreach ($result['errors'] as $index => $message) {
                $byFormRow[$index < 0 ? -1 : $rowKeys[$index]] = $message;
            }

            return $this->_recordErrors($byFormRow);
        }

        return $this->_json([
            'success'        => true,
            'saved'          => count($result['saved']),
            'marked_present' => count($result['marked_present']),
        ]);
    }

    /**
     * Correct a recorded time, its variation or its note.
     *
     * POST /season-practices/update-time-entry/{id}   body: entry_id, time, variation, note
     */
    public function updateTimeEntry(int $id): Response
    {
        $this->request->allowMethod('post');
        if (!$this->request->getAttribute('identity')) {
            return $this->_jsonError('Unauthorized', 401);
        }
        $denied = $this->_deny(
            $id,
            fn(PracticeAccess $a) => $a->canEnterTimes(),
            fn(PracticeAccess $a) => $a->enterTimesUnavailableReason(),
        );
        if ($denied) {
            return $denied;
        }

        $entry = $this->fetchTable('SwimTimeEntries')->find()
            ->where(['id' => (int)$this->request->getData('entry_id'), 'practice_id' => $id])
            ->first();
        if (!$entry instanceof SwimTimeEntry) {
            return $this->_jsonError(__('That time is not from this practice.'), 404);
        }

        try {
            $refused = $this->_recorder($id)->correct(
                $entry,
                SwimTime::parse((string)$this->request->getData('time')),
                (string)$this->request->getData('variation'),
                (string)$this->request->getData('note'),
            );
        } catch (Exception $e) {
            return $this->_jsonFailure($e);
        }

        return $refused !== null ? $this->_jsonError($refused, 400) : $this->_json(['success' => true]);
    }

    /**
     * The event both save forms describe at the top.
     *
     * @return array{stroke: string, distance: int, course_id: int|null, variation: string|null, note: string|null}
     */
    private function _timedEvent(): array
    {
        $course = $this->request->getData('swim_course_id');

        return [
            'stroke'    => (string)$this->request->getData('stroke_code'),
            'distance'  => (int)$this->request->getData('distance'),
            'course_id' => $course !== null && $course !== '' ? (int)$course : null,
            'variation' => (string)$this->request->getData('variation'),
            'note'      => (string)$this->request->getData('note'),
            'save_key'  => (string)$this->request->getData('save_key'),
        ];
    }

    /**
     * The times recorded at a practice, each beside the swimmer's personal best and the records.
     *
     * GET /season-practices/practice-times-data/{id}
     *
     * Says too what this reader may do with them, so the list offers edit and delete buttons only to
     * somebody the endpoints behind them will accept.
     */
    public function practiceTimesData(int $id): Response
    {
        $this->request->allowMethod('get');
        // The static rule in config/permissions.php requires an identity too; this is the
        // controller being the authority, as it is for every write endpoint below.
        if (!$this->request->getAttribute('identity')) {
            return $this->_jsonError('Unauthorized', 401);
        }
        $practice = $this->fetchTable('SeasonPractices')->find()->where(['SeasonPractices.id' => $id])->first();
        if ($practice === null) {
            return $this->_jsonError('Not found', 404);
        }
        $access = $this->_practiceAccess($practice);
        if (!$access->canSeeSwimmers()) {
            return $this->_jsonError(self::_swimmersAreForMembers(), 403);
        }
        $can = ['edit' => $access->canEnterTimes(), 'delete' => $access->canDeleteTimes()];

        $entries = $this->fetchTable('SwimTimeEntries')->unhydratedFind()
            ->select([
                'id'          => 'SwimTimeEntries.id',
                'time'        => 'SwimTimeEntries.time',
                'course_id'   => 'SwimTimeEntries.swim_course_id',
                'gender_id'   => 'SwimTimeEntries.swim_gender_id',
                'date'        => 'SwimTimeEntries.date',
                'variation'   => 'SwimTimeEntries.sub_event_name',
                'note'        => 'SwimTimeEntries.notes',
                'stroke_id'   => 'SwimEventDefinitions.swim_stroke_id',
                'distance'    => 'SwimEventDefinitions.distance',
                'user_id'     => 'Users.id',
                'birth_date'  => 'Users.date_of_birth',
                'first_name'  => 'Users.first_name',
                'last_name'   => 'Users.last_name',
            ])
            // Not through to SwimStrokes: see SwimStrokesTable::codesById(). This list failed to
            // load at every practice that had a time.
            ->innerJoinWith('SwimEvents.SwimEventDefinitions')
            ->innerJoinWith('SwimTimeEntrySwimmers.Users')
            ->where(['SwimTimeEntries.practice_id' => $id])
            ->orderBy([
                'SwimEventDefinitions.distance' => 'ASC',
                'SwimEventDefinitions.swim_stroke_id' => 'ASC',
                'SwimTimeEntries.sub_event_name' => 'ASC',
                'SwimTimeEntries.time' => 'ASC',
            ])
            ->applyOptions(['whoDidIt' => false])
            ->all()
            ->toList();

        if (empty($entries)) {
            return $this->_json(['entries' => [], 'can' => $can]);
        }

        /** @var \App\Model\Table\SwimStrokesTable $strokes */
        $strokes = $this->fetchTable('SwimStrokes');
        $strokeCodes = $strokes->codesById();
        foreach ($entries as &$entry) {
            $entry['stroke_code'] = $strokeCodes[(int)$entry['stroke_id']] ?? '';
        }
        unset($entry);

        $entryIds = array_column($entries, 'id');

        $splits = $this->fetchTable('SwimTimeEntrySplits')->unhydratedFind()
            ->select([
                'swim_time_entry_id' => 'SwimTimeEntrySplits.swim_time_entry_id',
                'distance'           => 'SwimTimeEntrySplits.distance',
                'lap_time'           => 'SwimTimeEntrySplits.lap_time',
                'cumulative_time'    => 'SwimTimeEntrySplits.cumulative_time',
            ])
            ->where(['SwimTimeEntrySplits.swim_time_entry_id IN' => $entryIds])
            ->orderBy(['SwimTimeEntrySplits.cumulative_time' => 'ASC'])
            ->all()
            ->toList();

        $splitMap = [];
        foreach ($splits as $s) {
            $splitMap[$s['swim_time_entry_id']][] = $s;
        }

        $comparison = new PracticeTimeComparison($this->lang);
        $seasonStart = $this->fetchTable('Seasons')->get($practice->get('season_id'))->get('start_date');
        $compared = $comparison->compare(array_map(fn(array $e) => [
            'user_id'    => (string)$e['user_id'],
            'stroke'     => (string)$e['stroke_code'],
            'distance'   => (int)$e['distance'],
            'course_id'  => $e['course_id'] !== null ? (int)$e['course_id'] : null,
            'gender_id'  => (int)$e['gender_id'],
            'date'       => $e['date'],
            'birth_date' => $e['birth_date'],
            'season_start' => $seasonStart,
            'variation'  => $e['variation'] !== null && $e['variation'] !== '' ? (string)$e['variation'] : null,
            'time'       => (int)$e['time'],
        ], $entries));
        $variations = PracticeTimeRecorder::variationLabels();

        $result = [];
        foreach ($entries as $i => $e) {
            $variation = $e['variation'] !== null && $e['variation'] !== '' ? (string)$e['variation'] : null;
            $result[] = [
                'id'          => (int)$e['id'],
                'stroke_code' => $e['stroke_code'],
                'distance'    => (int)$e['distance'],
                'course'      => $comparison->courseLength($e['course_id'] !== null ? (int)$e['course_id'] : null),
                'variation'   => $variation,
                'variation_label' => $variation !== null ? ($variations[$variation] ?? $variation) : null,
                'note'        => $e['note'],
                // First name first, as everywhere on this page. FB-0019.
                'swimmer'     => trim($e['first_name'] . ' ' . $e['last_name']),
                'time'        => (int)$e['time'], // centiseconds
                'splits'      => array_map(fn($s) => [
                    'distance'        => (int)$s['distance'],
                    'lap_time'        => (int)$s['lap_time'],
                    'cumulative_time' => (int)$s['cumulative_time'],
                ], $splitMap[$e['id']] ?? []),
            ] + $compared[$i];
        }

        return $this->_json(['entries' => $result, 'can' => $can]);
    }

    /** POST /season-practices/delete-time-entry/{id}  body: entry_id */
    public function deleteTimeEntry(int $id): Response
    {
        $this->request->allowMethod('post');
        if (!$this->request->getAttribute('identity')) return $this->_jsonError('Unauthorized', 401);
        // Coaches, executives and administrators, at any time. Members time each other, and a time
        // saved against the wrong name is for a coach to take out.
        $denied = $this->_deny(
            $id,
            fn(PracticeAccess $a) => $a->canDeleteTimes(),
            fn(PracticeAccess $a) => __('Only coaches, executives and administrators can delete a time.'),
        );
        if ($denied) {
            return $denied;
        }

        $entryId = (int)$this->request->getData('entry_id');
        $table   = $this->fetchTable('SwimTimeEntries');

        try {
            $entry = $table->find()->where(['SwimTimeEntries.id' => $entryId])->first();
            if ($entry === null || (int)$entry->get('practice_id') !== $id) {
                return $this->_jsonError('Not found', 404);
            }
            $table->deleteOrFail($entry);
        } catch (Exception $e) {
            return $this->_jsonFailure($e);
        }

        return $this->_json(['success' => true]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * A handled failure, logged so it is not invisible.
     *
     * These three endpoints catch their own exceptions and answer 500 in JSON. That keeps the
     * attendance panel from dying on an error page — but a caught exception never reaches the
     * ExceptionTrap, so nothing is written to error.log and the Feedback plugin never sees it
     * either. A 500 was reported from this controller, and it was in no log anywhere: not the
     * error log, not the capture's fallback, not triage. There was nothing to look at.
     *
     * The message still goes to the browser, which is how a coach can read it out over the phone,
     * and now it goes to the log with its stack trace as well.
     */
    private function _jsonFailure(Throwable $e): Response
    {
        \Cake\Log\Log::error(sprintf(
            '[SeasonPractices] %s in %s: %s',
            $this->request->getParam('action'),
            get_class($e),
            $e->getMessage(),
        // No `scope`: both log engines are configured `'scopes' => null`, which in CakePHP means
        // "unscoped messages only" — a scoped message is rejected by every engine and vanishes,
        // which is the fault this method exists to fix.
        ), ['exception' => $e]);

        return $this->_jsonError($e->getMessage(), 500);
    }
}
