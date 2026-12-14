<?php
declare(strict_types=1);

namespace App\Controller\Admin\Season;

use App\Controller\AppController;
use App\Lib\SwimmerStats;
use App\Mailer\BrandedUsersMailer;
use App\Model\Entity\Season;
use App\Model\Table\AiSuggestionsTable;
use App\Model\Table\ClubCoachesSeasonPracticesTable;
use App\Model\Table\ClubCoachesTable;
use App\Model\Table\ClubEventsTable;
use App\Model\Table\ClubExecutivesTable;
use App\Model\Table\ClubExpensesTable;
use App\Model\Table\ClubRevenuesTable;
use App\Model\Table\SeasonMembershipsTable;
use App\Model\Table\SeasonPracticesSeasonMembershipsTable;
use App\Model\Table\SeasonPracticesTable;
use App\Model\Table\SeasonsTable;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiSettings;
use App\Service\Ai\AiUnavailableException;
use App\Service\Ai\DocumentInput;
use App\Service\Ai\Task\ClosureNoticeExtraction;
use App\Service\CoachPayableService;
use App\Service\Email\CampaignCheck;
use App\Service\GoverningBodyName;
use App\Service\GuestAttendanceMatches;
use App\Service\LaneCrowding;
use App\Service\RegistrationHistory;
use App\Service\RequestThrottle;
use App\Service\Season\PracticeChanges;
use App\Service\Season\SeasonClosures;
use App\Service\SeasonWarnings;
use App\Service\StalledRegistrations;
use App\Service\UnconfirmedAccounts;
use Cake\Http\Response;
use Cake\I18n\Date;
use Cake\Log\Log;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use Cake\Routing\Router;
use RuntimeException;
use Throwable;

/**
 * Season Manager Controller
 *
 * One-stop operational dashboard for managing all day-to-day activities
 * within a season. The wizard handles initial setup; this handles everything
 * after the season is running.
 */
class SeasonManagerController extends AppController
{
    /**
     * Tables this controller reaches for, held as properties so its actions can read
     * `$this->Thing` rather than fetching one each time.
     *
     * Declared rather than conjured: PHP 8.2 deprecates creating a property that was never
     * declared, and in debug mode CakePHP renders each deprecation into the page before any header
     * is sent -- which then makes every redirect from the controller fail with "headers already
     * sent". The assignments themselves are unchanged.
     */
    protected SeasonsTable $Seasons;
    protected SeasonPracticesTable $SeasonPractices;
    // Typed concretely rather than as Table: this controller calls amountPaidForMany() on it, and
    // a bare Table cannot be checked for that.
    protected SeasonMembershipsTable $SeasonMemberships;
    protected ClubCoachesTable $ClubCoaches;
    protected ClubCoachesSeasonPracticesTable $ClubCoachesSeasonPractices;
    protected ClubExecutivesTable $ClubExecutives;
    protected ClubEventsTable $ClubEvents;
    protected ClubExpensesTable $ClubExpenses;
    protected ClubRevenuesTable $ClubRevenues;
    protected SeasonPracticesSeasonMembershipsTable $SeasonPracticesSeasonMemberships;

    public function initialize(): void
    {
        parent::initialize();
        $this->Seasons                       = $this->fetchTable('Seasons');
        $this->SeasonPractices               = $this->fetchTable('SeasonPractices');
        $memberships = $this->fetchTable('SeasonMemberships');
        assert($memberships instanceof SeasonMembershipsTable);
        $this->SeasonMemberships             = $memberships;
        $this->ClubCoaches                   = $this->fetchTable('ClubCoaches');
        $this->ClubCoachesSeasonPractices    = $this->fetchTable('ClubCoachesSeasonPractices');
        $this->ClubExecutives                = $this->fetchTable('ClubExecutives');
        $this->ClubEvents                    = $this->fetchTable('ClubEvents');
        $this->ClubExpenses                = $this->fetchTable('ClubExpenses');
        $this->ClubRevenues                = $this->fetchTable('ClubRevenues');
        $this->SeasonPracticesSeasonMemberships = $this->fetchTable('SeasonPracticesSeasonMemberships');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Shared helper: load season or 404
    // ─────────────────────────────────────────────────────────────────────────

    private function _loadSeason(int $id): Season
    {
        /** @var \App\Model\Entity\Season $season */
        $season = $this->Seasons->get($id);

        /*
         * How much is outstanding, for the badge on the Overview tab.
         *
         * Set here rather than in manage(), because the badge is on the navigation every tab
         * renders -- the point of it is to be visible from wherever you happen to be when a
         * registration goes wrong. The checks are counting queries and come to a few milliseconds.
         */
        $warnings = new SeasonWarnings();
        $this->set(
            'seasonWarningCount',
            $warnings->countFor($season, $season->club_governing_body_year_id),
        );

        /*
         * The governing-body tab is labelled with the body's own name -- a registrar recognises
         * "Swimming New Brunswick", not "Governing Body" -- and is absent altogether when the
         * season falls outside every governing-body year, because there is then nothing to file
         * against. Resolved here for the same reason as the badge above: the navigation is
         * rendered by every tab.
         */
        $govYear = $this->_resolveGovYearForSeason($season);
        $this->set('navGovBodyName', $govYear?->get('club_governing_body')?->get('name') ?: null);

        return $season;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Overview
    // ─────────────────────────────────────────────────────────────────────────

    public function manage(int $id): void
    {
        $season = $this->_loadSeason($id);
        $today  = Date::now();

        // Everything the season still needs somebody to do something about, with what to do.
        $warnings = (new SeasonWarnings())
            ->forSeason($season, $season->club_governing_body_year_id);

        // People who registered on the site and cannot sign in. Site-wide rather than scoped to
        // this season, and deliberately: an account that cannot sign in cannot have registered for
        // a season either, so scoping it here would reliably show nothing. It sits on the overview
        // because this is where whoever runs a season starts their day.
        $this->set((new UnconfirmedAccounts())->forCard());
        $this->set((new StalledRegistrations())->forCard());

        $totalMembers = $this->SeasonMemberships->find()
            ->where(['SeasonMemberships.season_id' => $id, 'SeasonMemberships.is_cancelled' => false])->count();
        $paidMembers = $this->SeasonMemberships->find()
            ->where(['SeasonMemberships.season_id' => $id, 'SeasonMemberships.is_paid' => true])->count();

        $totalPractices = $this->SeasonPractices->find()
            ->where(['SeasonPractices.season_id' => $id])->count();

        // Future practices with no coach assigned.
        $practicesWithCoach = $this->ClubCoachesSeasonPractices->find()
            ->innerJoinWith('SeasonPractices', fn($q) => $q->where([
                'SeasonPractices.season_id'   => $id,
                'SeasonPractices.date >='     => $today->format('Y-m-d'),
            ]))
            ->select(['SeasonPractices.id'])
            ->distinct()
            ->all()
            ->extract('season_practice.id')
            ->toArray();

        $futurePracticesTotal = $this->SeasonPractices->find()
            ->where(['SeasonPractices.season_id' => $id, 'SeasonPractices.date >=' => $today->format('Y-m-d')])->count();
        $futurePracticesNoCoach = max(0, $futurePracticesTotal - count($practicesWithCoach));

        $totalCoaches    = $this->ClubCoaches->find()->where(['ClubCoaches.season_id' => $id])->count();
        $totalExecutives = $this->ClubExecutives->find()->where(['ClubExecutives.season_id' => $id])->count();

        $expenseTotal = (float)($this->ClubExpenses->find()
            ->select(fn($q) => ['s' => $q->func()->sum('ClubExpenses.amount')])
            ->where(['ClubExpenses.model' => 'Seasons', 'ClubExpenses.foreign_key' => (string)$id])->first()?->s ?? 0);

        $revenueManual = (float)($this->ClubRevenues->find()
            ->select(fn($q) => ['s' => $q->func()->sum('ClubRevenues.amount')])
            ->where(['ClubRevenues.model' => 'Seasons', 'ClubRevenues.foreign_key' => (string)$id])->first()?->s ?? 0);

        $revenueMemberships = (float)($this->SeasonMemberships->find()
            ->select(fn($q) => ['s' => $q->func()->sum('SeasonMemberships.total_cost')])
            ->where(['SeasonMemberships.season_id' => $id, 'SeasonMemberships.is_paid' => true])->first()?->s ?? 0);

        $revenueTotal = $revenueManual + $revenueMemberships;
        $surplus      = $revenueTotal - $expenseTotal;

        $stats = compact(
            'totalMembers', 'paidMembers',
            'totalPractices', 'futurePracticesNoCoach',
            'totalCoaches', 'totalExecutives',
            'expenseTotal', 'revenueTotal', 'surplus'
        );

        /*
         * Guest attendance that belongs to somebody who has since registered.
         *
         * On the overview rather than on the practices tab, because nobody goes looking for it:
         * the swimmer registered a fortnight after the practice and the practice is long closed.
         */
        $guestMatches = (new GuestAttendanceMatches())->forSeason($id);

        $this->set(compact('season', 'stats', 'warnings', 'guestMatches'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Registrations
    // ─────────────────────────────────────────────────────────────────────────

    public function registrations(int $id): void
    {
        $season      = $this->_loadSeason($id);

        $memberships = $this->paginate(
            $this->SeasonMemberships->find()
                ->where(['SeasonMemberships.season_id' => $id])
                ->contain(['Users', 'SeasonMembershipPackages', 'SwimAgeGroups', 'ClubPracticeGroups'])
                ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
        );

        // Stats.
        $base = $this->SeasonMemberships->find()->where(['SeasonMemberships.season_id' => $id]);
        $stats = [
            'total'     => (clone $base)->count(),
            'paid'      => (clone $base)->where(['SeasonMemberships.is_paid' => true])->count(),
            'complete'  => (clone $base)->where(['SeasonMemberships.is_complete' => true])->count(),
            'cancelled' => (clone $base)->where(['SeasonMemberships.is_cancelled' => true])->count(),
        ];

        // Returning vs new swimmers.
        $memberUserIds = $this->SeasonMemberships->find()
            ->select(['user_id'])
            ->where(['SeasonMemberships.season_id' => $id])
            ->all()->extract('user_id')->toArray();

        // Per swimmer: new, back from last season, or back after a gap.
        //
        // Worked out once for the whole page rather than per row -- the list is paginated but the
        // question is asked of every line on it, and one query per swimmer is how a registrations
        // screen becomes slow the year the club grows.
        $history = (new RegistrationHistory())->forSeason($season, $memberUserIds);

        /*
         * The counts come from the same answer as the badges.
         *
         * They used to be a query of their own that counted a swimmer as returning if they held a
         * membership in *any other* season -- including a later one. On the 2024-25 list that read
         * "27 returning" above a table in which only 18 badges said so, because nine of them had
         * not joined until afterwards. Returning means they were here before.
         */
        $returningCount = count(array_filter($history, fn(array $e) => $e['kind'] !== 'new'));

        $stats['returning'] = $returningCount;
        $stats['new']       = count($history) - $returningCount;

        // By package — group by FK then resolve translated names separately.
        $pkgCounts = $this->SeasonMemberships->unhydratedFind()
            ->select(fn(SelectQuery $q) => ['season_membership_package_id', 'cnt' => $q->func()->count('*')])
            ->where(['SeasonMemberships.season_id' => $id])
            ->groupBy('SeasonMemberships.season_membership_package_id')
            ->all()
            ->combine(fn($r) => $r['season_membership_package_id'] ?? 0, 'cnt')->toArray();

        $pkgNames = empty($pkgCounts) ? [] : $this->fetchTable('SeasonMembershipPackages')
            ->find('translations')
            ->where(['SeasonMembershipPackages.id IN' => array_keys($pkgCounts)])
            ->all()
            ->combine('id', fn($p) => $p->name ?? '—')
            ->toArray();

        // Each breakdown sums by the name it prints rather than assigning, here and below: rows
        // that print the same name (a translation not yet entered, a name used twice) are one
        // line, and the second used to replace the first. The reference club's five unlabelled
        // age groups showed as "Unknown 6" under a total of 22.
        $byPackage = [];
        foreach ($pkgCounts as $pkgId => $cnt) {
            $name = $pkgNames[$pkgId] ?? '—';
            $byPackage[$name] = ($byPackage[$name] ?? 0) + (int)$cnt;
        }

        // By age group.
        $ageCounts = $this->SeasonMemberships->unhydratedFind()
            ->select(fn(SelectQuery $q) => ['swim_age_group_id', 'cnt' => $q->func()->count('*')])
            ->where(['SeasonMemberships.season_id' => $id])
            ->groupBy('SeasonMemberships.swim_age_group_id')
            ->all()
            ->combine(fn($r) => $r['swim_age_group_id'] ?? 0, 'cnt')->toArray();

        $ageNames = empty($ageCounts) ? [] : $this->fetchTable('SwimAgeGroups')
            ->find('translations')
            ->where(['SwimAgeGroups.id IN' => array_keys($ageCounts)])
            ->all()
            ->combine('id', fn($a) => $a->label ?? __('Unknown'))
            ->toArray();

        $byAgeGroup = [];
        foreach ($ageCounts as $ageId => $cnt) {
            $name = $ageNames[$ageId] ?? __('Unknown');
            $byAgeGroup[$name] = ($byAgeGroup[$name] ?? 0) + (int)$cnt;
        }

        // By practice group.
        $grpCounts = $this->SeasonMemberships->unhydratedFind()
            ->select(fn(SelectQuery $q) => ['club_practice_group_id', 'cnt' => $q->func()->count('*')])
            ->where(['SeasonMemberships.season_id' => $id])
            ->groupBy('SeasonMemberships.club_practice_group_id')
            ->all()
            ->combine(fn($r) => $r['club_practice_group_id'] ?? 0, 'cnt')->toArray();

        $grpNames = empty($grpCounts) ? [] : $this->fetchTable('ClubPracticeGroups')
            ->find('translations')
            ->where(['ClubPracticeGroups.id IN' => array_keys($grpCounts)])
            ->all()
            ->combine('id', fn($g) => $g->name ?? __('Unassigned'))
            ->toArray();

        $byPracticeGroup = [];
        foreach ($grpCounts as $grpId => $cnt) {
            $name = $grpNames[$grpId] ?? __('Unassigned');
            $byPracticeGroup[$name] = ($byPracticeGroup[$name] ?? 0) + (int)$cnt;
        }

        // Governing-body registration status for the registrar column.
        $govYear     = $this->_resolveGovYearForSeason($season);
        $govBodyName = $govYear?->club_governing_body?->name ?? $this->_defaultGovBodyName();
        $govSeasonLabel = $govYear
            ? trim(($govBodyName ? $govBodyName . ' ' : '') . ($govYear->year_label ?? ''))
            : null;
        $govRegs = []; // user_id => registration entity (number, registered_on)
        if ($govYear) {
            foreach (
                $this->fetchTable('ClubGoverningBodyRegistrations')->find()
                    ->where(['club_governing_body_year_id' => $govYear->id])->all() as $r
            ) {
                $govRegs[$r->user_id] = $r;
            }
        }

        // What each row has actually been paid, in one query rather than per row.
        // Drives the money buttons: is_paid alone cannot tell a member who owes
        // nothing from one who overpaid and is owed a refund.
        $membershipIds = [];
        foreach ($memberships as $m) {
            $membershipIds[] = (string)$m->id;
        }
        $paidAmounts = $this->SeasonMemberships->amountPaidForMany($membershipIds);

        // Closed books hide the money buttons; MembershipsController refuses the
        // actions themselves, so this is the courtesy half of the rule.
        $booksClosed = $this->Seasons->financialsLocked($season);

        /*
         * Which of these registrations the Overview is complaining about.
         *
         * The overview says "three registrations contradict themselves"; without this the reader
         * has to hold four names in their head and scan for them, which is how a warning gets
         * dismissed rather than fixed.
         */
        $memberWarnings = (new SeasonWarnings())
            ->forMemberships($season, $season->club_governing_body_year_id);

        $this->set(compact(
            'season',
            'memberships',
            'stats',
            'byPackage',
            'byAgeGroup',
            'byPracticeGroup',
            'govYear',
            'govBodyName',
            'govSeasonLabel',
            'govRegs',
            'paidAmounts',
            'booksClosed',
            'history',
            'memberWarnings',
        ));
    }

    /**
     * Close or reopen a season's accounts.
     *
     * Superuser only, and deliberately not silent: reopening writes the date it
     * happened, so a closed year that was edited says so afterwards. The point is
     * that nobody carries a hidden power to change settled books -- the season is
     * opened in the open, changed, and closed again.
     */
    public function setFinancialLock(int $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $season = $this->_loadSeason($id);

        $identity = $this->request->getAttribute('identity');
        if (!$identity?->get('is_superuser')) {
            $this->Flash->error(__('Only an administrator can close or reopen a season’s accounts.'));

            return $this->redirect(['action' => 'finances', $id]);
        }

        $now  = \Cake\I18n\DateTime::now();
        $open = $this->request->getData('action') === 'unlock';

        if ($open) {
            $season->set('financials_locked_at', null, ['guard' => false]);
            $season->set('financials_unlocked_at', $now, ['guard' => false]);
        } else {
            $season->set('financials_locked_at', $now, ['guard' => false]);
        }
        $season->set('modified_by', $identity->get('id'), ['guard' => false]);
        $this->Seasons->saveOrFail($season);

        $this->Flash->success($open
            ? __('The accounts for this season are open again. Close them again once the correction is made.')
            : __('The accounts for this season are closed. Its payments can no longer be changed.'));

        return $this->redirect(['action' => 'finances', $id]);
    }

    /**
     * Resolves the governing-body registration period (year) that applies to a
     * season. Uses the stored link if present; otherwise finds the latest period
     * whose date range covers the season's start date — defaulting to the most
     * recent when several governing bodies overlap — and backfills the link so it
     * is permanent. Returns the year entity (with its ClubGoverningBody), or null.
     */
    private function _resolveGovYearForSeason(Season $season): ?object
    {
        $yearsTable = $this->fetchTable('ClubGoverningBodyYears');

        if ($season->club_governing_body_year_id) {
            return $yearsTable->find()
                ->contain(['ClubGoverningBodies'])
                ->where(['ClubGoverningBodyYears.id' => $season->club_governing_body_year_id])
                ->first();
        }

        $start = $season->get('start_date');
        if (!$start) {
            return null;
        }
        $startStr = is_object($start) ? $start->format('Y-m-d') : (string)$start;

        $year = $yearsTable->find()
            ->contain(['ClubGoverningBodies'])
            ->where(['ClubGoverningBodyYears.start_date <=' => $startStr, 'ClubGoverningBodyYears.end_date >=' => $startStr])
            ->orderBy(['ClubGoverningBodyYears.start_date' => 'DESC'])
            ->first();

        if ($year) {
            // Backfill so the link becomes permanent (self-healing for seasons
            // saved before their governing-body period existed).
            $this->fetchTable('Seasons')->updateAll(
                ['club_governing_body_year_id' => $year->id],
                ['id' => $season->id]
            );
        }

        return $year;
    }

    /**
     * Record -- or take back -- the club's own registration with the governing body.
     *
     * POST /admin/season/season-manager/mark-club-registration/{seasonId}
     *
     * The club registers itself before it may register anybody else, and the date is what books
     * the annual club fee: blank, it sits in the projection as still owed; filled in, it is an
     * expense of the first season inside that year. It belongs to the **year**, not the season, so
     * recording it here settles it for every season the year covers.
     */
    public function markClubRegistration(int $id): Response
    {
        $this->request->allowMethod('post');
        $season = $this->_loadSeason($id);
        $govYear = $this->_resolveGovYearForSeason($season);

        if ($govYear === null) {
            $this->Flash->error(__('This season does not fall inside a governing-body year.'));

            return $this->redirect('/admin/season/season-manager/governing-body/' . $id);
        }

        $years = $this->fetchTable('ClubGoverningBodyYears');
        $year = $years->get($govYear->get('id'));

        if ($this->request->getData('registered')) {
            $on = trim((string)$this->request->getData('registered_on'));
            $year->set('club_registered_on', $on !== '' ? $on : Date::now()->format('Y-m-d'));
            $year->set('club_registration_number', trim((string)$this->request->getData('number')) ?: null);
            $message = __('The club is recorded as registered with {0}.', $this->_govBodyLabel($govYear));
        } else {
            $year->set('club_registered_on', null);
            $year->set('club_registration_number', null);
            $message = __('The club is no longer recorded as registered.');
        }

        $year->set('modified_by', $this->request->getAttribute('identity')?->getIdentifier(), [
            'guard' => false,
        ]);

        if ($years->save($year)) {
            $this->Flash->success($message);
        } else {
            $this->Flash->error(__('That could not be saved.'));
        }

        return $this->redirect('/admin/season/season-manager/governing-body/' . $id);
    }

    /** The governing body's own name, or a neutral stand-in. */
    private function _govBodyLabel(object $govYear): string
    {
        return (string)($govYear->get('club_governing_body')?->get('name')
            ?: $this->_defaultGovBodyName()
            ?: __('the governing body'));
    }

    /**
     * Move one guest's attendance onto the registration it belongs to.
     *
     * POST /admin/season/season-manager/convert-guest-attendance/{seasonId}
     */
    public function convertGuestAttendance(int $id): Response
    {
        $this->request->allowMethod('post');
        $season = $this->_loadSeason($id);

        $guestId = (int)$this->request->getData('guest_id');
        $membershipId = (string)$this->request->getData('membership_id');

        // Only a match this season actually offers: the ids arrive from a form, and converting an
        // arbitrary guest row onto an arbitrary membership is not something this screen can do.
        $offered = (new GuestAttendanceMatches())->offered($season->id, $guestId, $membershipId);
        if ($offered === null) {
            $this->Flash->error(__('That attendance is no longer waiting to be moved.'));

            return $this->_backToOverview($id);
        }

        if ((new GuestAttendanceMatches())->convert($guestId, $membershipId)) {
            $this->Flash->success(__(
                'The practice on {0} now counts towards {1}.',
                $offered['match']['date'],
                $offered['member_name'],
            ));
        } else {
            $this->Flash->error(__('That attendance is no longer waiting to be moved.'));
        }

        return $this->_backToOverview($id);
    }

    /**
     * Say that a guest is not the member they resemble.
     *
     * POST /admin/season/season-manager/dismiss-guest-match/{seasonId}
     */
    public function dismissGuestMatch(int $id): Response
    {
        $this->request->allowMethod('post');
        $season = $this->_loadSeason($id);

        $guestId = (int)$this->request->getData('guest_id');
        $matches = new GuestAttendanceMatches();

        foreach ($matches->forSeason($season->id) as $match) {
            if ($match['guest_id'] !== $guestId) {
                continue;
            }
            // Every name offered for this row, not only the one the button sat beside: the answer
            // is about the guest, and leaving the others brings the row back tomorrow under a
            // different name.
            $matches->dismiss(
                $guestId,
                array_column($match['candidates'], 'user_id'),
                $this->request->getAttribute('identity')?->getIdentifier(),
            );
            $this->Flash->success(__('Noted — that guest will not be offered again.'));
            break;
        }

        return $this->_backToOverview($id);
    }

    private function _backToOverview(int $seasonId): Response
    {
        return $this->redirect(
            '/admin/season/season-manager/manage/' . $seasonId . '#guest-attendance',
        );
    }

    /**
     * The club's default governing-body name for user-facing messages — the most
     * recently added body when more than one is configured. Null if none.
     */
    private function _defaultGovBodyName(): ?string
    {
        return GoverningBodyName::forClub();
    }

    /**
     * Ask members to check their own details, because the club cannot fill them in for them.
     *
     * A swimmer registered while a bug stopped an address being saved, and the overview has said so
     * ever since -- a swimmer paid up, ready to file, and unfileable, because the governing body
     * asks for an address and there is none. The registrar could see it and could do nothing about
     * it: the answer is not on any screen in this application, it is in the member's own head.
     *
     * So ask them. Clearing `info_confirmed_at` is the mechanism the site already has for exactly
     * this -- the next authenticated request holds them on their account page until they have
     * looked -- and the email is what stops that being baffling when it happens.
     *
     * Saved one at a time so the change history records who asked whom, and nobody is emailed twice
     * for one press: a member with no address is one row in one warning, however many seasons they
     * appear in.
     */
    public function askToConfirmDetails(int $id): Response
    {
        $this->request->allowMethod(['post']);
        $back = ['action' => 'manage', $id];

        $userIds = array_values(array_unique(array_filter(
            array_map('strval', (array)$this->request->getData('user_ids')),
        )));
        if (!$userIds) {
            $this->Flash->error(__('Nobody was selected.'));

            return $this->redirect($back);
        }

        $users = $this->fetchTable('Users')->find()->where(['Users.id IN' => $userIds])->all();
        $actor = $this->request->getAttribute('identity')?->get('id');
        $url = Router::url('/users/update-account', true);

        $asked = 0;
        $unreachable = [];
        foreach ($users as $user) {
            // The stamp is the gate. Cleared, the next request they make lands on their account
            // page and stays there until they have confirmed what is on it.
            $user->set('info_confirmed_at', null, ['guard' => false]);
            $user->set('modified_by', $actor, ['guard' => false]);
            if (!$this->fetchTable('Users')->save($user, ['checkRules' => false])) {
                continue;
            }

            try {
                $this->getMailer(BrandedUsersMailer::class)->send('confirmYourDetails', [$user, $url]);
                $asked++;
            } catch (Throwable $e) {
                // The gate is set either way, so they will still be asked when they next sign in.
                // Say who did not get the letter, because that is the half a registrar can chase.
                Log::error('[Season] could not ask for details: ' . $e->getMessage());
                $unreachable[] = (string)$user->get('email');
            }
        }

        if ($asked > 0) {
            $this->Flash->success(__n(
                'One member has been asked to check their details.',
                '{0} members have been asked to check their details.',
                $asked,
                $asked,
            ));
        }
        if ($unreachable) {
            $this->Flash->error(__(
                'They will be asked at their next sign-in, but no email reached: {0}',
                implode(', ', $unreachable),
            ));
        }

        return $this->redirect($back);
    }

    /**
     * The registrar's working screen for filing swimmers and coaches with the governing body.
     *
     * Filing a hundred swimmers meant opening a hundred registrations, one browser tab at a time,
     * to copy a name, an address and a birthday into somebody else's website -- and keeping track
     * by hand of how far you had got. This puts everything one registration needs on one card, in
     * a list that empties as you work: marking somebody moves them to the other tab, so the list
     * in front of you is always what is left to do.
     *
     * Swimmers appear once their money is in. Registering somebody the club has not been paid for
     * commits it to a fee it may not recover, so "ready" means paid in full rather than merely
     * signed up.
     */
    public function governingBody(int $id): void
    {
        $season = $this->_loadSeason($id);
        $govYear = $this->_resolveGovYearForSeason($season);
        $govBodyName = $govYear?->get('club_governing_body')?->get('name') ?: $this->_defaultGovBodyName();

        $registrations = [];
        if ($govYear) {
            foreach (
                $this->fetchTable('ClubGoverningBodyRegistrations')->find()
                    ->where(['club_governing_body_year_id' => $govYear->id])->all() as $registration
            ) {
                $registrations[(string)$registration->get('user_id')] = $registration;
            }
        }

        // Who did the filing, for the "already registered" lists. One query rather than one per row.
        $registrars = [];
        $registrarIds = array_values(array_filter(array_map(
            fn($registration) => $registration->get('created_by'),
            $registrations,
        )));
        if ($registrarIds) {
            foreach (
                $this->fetchTable('Users')->find()
                    ->select(['id', 'first_name', 'last_name'])
                    ->where(['Users.id IN' => array_unique($registrarIds)])->all() as $user
            ) {
                $registrars[(string)$user->get('id')] =
                    trim($user->get('first_name') . ' ' . $user->get('last_name'));
            }
        }

        $memberships = $this->SeasonMemberships->find()
            ->where(['SeasonMemberships.season_id' => $id, 'SeasonMemberships.is_cancelled' => false])
            ->contain(['Users' => ['Locations'], 'SeasonMembershipPackages'])
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
            ->all()
            ->toList();

        $paid = $this->SeasonMemberships->amountPaidForMany(
            array_map(fn($membership) => (string)$membership->get('id'), $memberships),
        );

        $swimmers = ['ready' => [], 'waiting' => [], 'done' => [], 'owing' => []];
        foreach ($memberships as $membership) {
            $userId = (string)$membership->get('user_id');
            $owed = (float)$membership->get('total_cost');
            $received = (float)($paid[(string)$membership->get('id')] ?? 0);
            $paidUp = $received + 0.005 >= $owed;
            $row = ['membership' => $membership, 'paid' => $received];

            if (isset($registrations[$userId])) {
                $swimmers['done'][] = $row;
                /*
                 * Filed, and still owing. FB-0037.
                 *
                 * `waiting` holds this back from happening -- somebody unpaid is not offered for
                 * registration, because filing them commits the club to a fee it may never
                 * recover. It happens anyway, and by every route except the one the screen
                 * controls: a payment refunded or charged back after the filing, a package changed
                 * to a dearer one afterwards, a bulk marking, a season imported. Until now those
                 * people sat in "Swimmers registered" looking exactly like the ones who had paid,
                 * and the club's exposure was a number nobody could see.
                 *
                 * A view over `done` rather than a bucket taken out of it: that tab's count is
                 * what the club has filed and will be invoiced for, and it has to stay that.
                 */
                if (!$paidUp) {
                    $swimmers['owing'][] = $row + ['owed' => $owed, 'short' => $owed - $received];
                }
            } elseif ($paidUp) {
                $swimmers['ready'][] = $row;
            } else {
                $swimmers['waiting'][] = $row;
            }
        }

        /*
         * New or returning, on the swimmer cards only.
         *
         * A returning swimmer almost certainly already has a record on the governing body's own
         * system, so the registrar looks them up instead of creating them -- which is the single
         * most useful thing to know before opening that site.
         */
        $history = (new RegistrationHistory())->forSeason(
            $season,
            array_map(fn($membership) => (string)$membership->get('user_id'), $memberships),
        );

        $coaches = ['ready' => [], 'done' => []];
        foreach (
            $this->fetchTable('ClubCoaches')->find()
                ->where(['ClubCoaches.season_id' => $id])
                ->contain(['Users' => ['Locations']])
                ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
                ->all() as $coach
        ) {
            $bucket = isset($registrations[(string)$coach->get('user_id')]) ? 'done' : 'ready';
            $coaches[$bucket][] = $coach;
        }

        $this->set(compact('season', 'govYear', 'govBodyName', 'registrations', 'registrars'));
        $this->set(compact('swimmers', 'coaches', 'history'));
    }

    /**
     * Registrar action: record governing-body registrations for the swimmers of a
     * season's governing-body year (manual marking, single or bulk). Authoritative
     * record lives in club_governing_body_registrations; the legacy per-membership
     * boolean is synced as a cache so existing read sites keep working.
     */
    public function markGoverningBodyRegistration(int $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $season = $this->_loadSeason($id);

        $identity = $this->request->getAttribute('identity');
        if (!($identity?->get('is_superuser') || $identity?->get('is_executive'))) {
            $this->Flash->error(__('Only club executives or administrators can manage governing-body registrations.'));

            return $this->redirect(['action' => 'registrations', $id]);
        }

        $govYear = $this->_resolveGovYearForSeason($season);
        if (!$govYear) {
            $bodyName = $this->_defaultGovBodyName();
            $this->Flash->error($bodyName
                ? __(
                    'This season does not fall within a {0} season. Add one covering these dates '
                    . 'under Governing Bodies.',
                    $bodyName,
                )
                : __('No governing body is configured yet. Add one under Governing Bodies first.'));

            return $this->redirect(['action' => 'registrations', $id]);
        }
        $yearId = $govYear->id;

        $regsTable = $this->fetchTable('ClubGoverningBodyRegistrations');
        $today     = date('Y-m-d');
        foreach ((array)$this->request->getData('reg') as $uid => $data) {
            $uid        = (string)$uid;
            $registered = !empty($data['registered']);
            $number     = trim((string)($data['number'] ?? ''));

            $existing = $regsTable->find()
                ->where(['user_id' => $uid, 'club_governing_body_year_id' => $yearId])->first();

            if ($registered) {
                $entity = $existing ?? $regsTable->newEntity([
                    'user_id'                     => $uid,
                    'club_governing_body_year_id' => $yearId,
                    'registered_on'               => $today,
                ]);
                $entity->set('registration_number', $number !== '' ? $number : null);
                $regsTable->save($entity);
            } elseif ($existing) {
                $regsTable->delete($existing);
            }
        }

        $this->_syncGoverningBodyBool($yearId);
        $this->Flash->success(__('Governing-body registrations updated.'));

        // Coaches are marked on their own tab, swimmers on theirs, and the registrar's screen
        // marks both. Either way the screen that asked gets the answer -- but `back` arrives from
        // a form, so it is checked rather than trusted.
        $back = $this->_localPath((string)$this->request->getData('back'));

        return $this->redirect($back ?? ['action' => 'registrations', $id]);
    }

    /**
     * Registrar action: set or change the number of somebody already filed. FB-0049.
     *
     * The number is optional when marking, and the governing body often sends it days later -- by
     * which time the card has moved to the "registered" tab with nowhere to type it, and undoing
     * the filing to redo it would rewrite who did it and when. This touches the number only, and
     * only on a registration that exists: creating one is what marking is for.
     *
     * The card saves as the registrar types (JSON); without JavaScript the same form posts and
     * comes back to the screen.
     */
    public function setGoverningBodyNumber(int $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $season = $this->_loadSeason($id);
        $ajax = $this->request->is('ajax');

        $identity = $this->request->getAttribute('identity');
        $govYear = $this->_resolveGovYearForSeason($season);
        $registration = null;
        $error = null;
        if (!($identity?->get('is_superuser') || $identity?->get('is_executive'))) {
            $error = __('Only club executives or administrators can manage governing-body registrations.');
        } elseif ($govYear) {
            $registration = $this->fetchTable('ClubGoverningBodyRegistrations')->find()
                ->where([
                    'user_id' => (string)$this->request->getData('user_id'),
                    'club_governing_body_year_id' => $govYear->id,
                ])
                ->first();
        }
        if (!$error && !$registration) {
            $error = __('This person is not registered for this year, so there is no number to record.');
        }

        $ok = false;
        if (!$error) {
            $number = trim((string)$this->request->getData('number'));
            $registration->set('registration_number', $number !== '' ? $number : null);
            $ok = !$registration->isDirty('registration_number')
                || (bool)$this->fetchTable('ClubGoverningBodyRegistrations')->save($registration);
            if (!$ok) {
                $error = __('The number could not be saved. It may be too long.');
            }
        }

        if ($ajax) {
            $this->viewBuilder()->setClassName('Json');
            $this->set([
                'ok' => $ok,
                'number' => $ok ? $registration->get('registration_number') : null,
                'message' => $error,
            ]);
            $this->viewBuilder()->setOption('serialize', ['ok', 'number', 'message']);

            return null;
        }

        if ($ok) {
            $this->Flash->success(__('Registration number saved.'));
        } else {
            $this->Flash->error($error);
        }
        $back = $this->_localPath((string)$this->request->getData('back'));

        return $this->redirect($back ?? ['action' => 'governingBody', $id]);
    }

    /**
     * Denormalise registration status onto season_memberships.is_registered_with_governing_body
     * for every membership in seasons linked to the given governing-body year, so the
     * (per-membership) read sites reflect the (per-year) registration record.
     */
    private function _syncGoverningBodyBool(int $yearId): void
    {
        $seasonIds = $this->Seasons->find()->select(['id'])
            ->where(['club_governing_body_year_id' => $yearId])->all()->extract('id')->toList();
        if (!$seasonIds) {
            return;
        }

        $registeredUserIds = $this->fetchTable('ClubGoverningBodyRegistrations')->find()
            ->select(['user_id'])->where(['club_governing_body_year_id' => $yearId])
            ->all()->extract('user_id')->toList();

        if ($registeredUserIds) {
            $this->SeasonMemberships->updateAll(
                ['is_registered_with_governing_body' => true],
                ['season_id IN' => $seasonIds, 'user_id IN' => $registeredUserIds]
            );
            $this->SeasonMemberships->updateAll(
                ['is_registered_with_governing_body' => false],
                ['season_id IN' => $seasonIds, 'user_id NOT IN' => $registeredUserIds]
            );
        } else {
            $this->SeasonMemberships->updateAll(
                ['is_registered_with_governing_body' => false],
                ['season_id IN' => $seasonIds]
            );
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Practices
    // ─────────────────────────────────────────────────────────────────────────

    public function practices(int $id): void
    {
        $season = $this->_loadSeason($id);
        $today  = Date::now()->format('Y-m-d');

        $practices = $this->SeasonPractices->find()
            ->where(['SeasonPractices.season_id' => $id])
            ->contain(['Places', 'ClubPracticeGroups', 'ClubCoaches' => ['Users']])
            ->orderBy(['SeasonPractices.date' => 'ASC', 'SeasonPractices.start_time' => 'ASC'])
            ->all();

        // Attendance counts for every practice, not only past ones. Today's
        // practice has usually already run by the time anyone looks at this
        // screen, and whether a practice may be deleted turns on nobody having
        // been marked present yet -- which has to be answerable for the future
        // dates this screen exists to prune.
        $allIds = $practices->extract('id')->toArray();

        $attendanceCounts = [];
        if (!empty($allIds)) {
            $rows = $this->SeasonPracticesSeasonMemberships->find()
                ->select(fn(SelectQuery $q) => ['season_practice_id', 'cnt' => $q->func()->count('*')])
                ->where(['season_practice_id IN' => $allIds])
                ->groupBy('season_practice_id')
                ->all();
            foreach ($rows as $row) {
                $attendanceCounts[$row->season_practice_id] = (int)$row->cnt;
            }
        }

        // Who was in which lane, guests included, and where a lane held more than it should.
        // Shown per practice and summed per weekly slot, so the executive can see whether a
        // crowded evening is one bad week or every week without asking for a query.
        $crowding     = new LaneCrowding();
        $laneCounts   = $crowding->countsFor($allIds);
        $slotCrowding = $crowding->slotSummary($practices, $laneCounts, Date::now());

        // Practices whose board was photographed but which have no workout yet: the photo is the
        // only record of the session until somebody turns it into one, on the practice's page.
        $boardWaiting = [];
        if (!empty($allIds)) {
            $photographed = $this->fetchTable('ContentPhotos')->find()
                ->select(['foreign_key'])
                ->distinct(['foreign_key'])
                ->where([
                    'model' => 'SeasonPractices',
                    'foreign_key IN' => array_map('strval', $allIds),
                ])
                ->all()
                ->extract('foreign_key')
                ->toList();
            /** @var \App\Model\Entity\SeasonPractice $p */
            foreach ($practices as $p) {
                if (!$p->club_workout_id && !$p->is_cancelled && in_array((string)$p->id, $photographed, true)) {
                    $boardWaiting[$p->id] = $p;
                }
            }
        }

        // Season coaches for the assignment picker.
        $seasonCoaches = $this->ClubCoaches->find()
            ->where(['ClubCoaches.season_id' => $id])
            ->contain(['Users'])
            ->orderBy(['Users.last_name' => 'ASC'])
            ->all()
            ->combine('id', fn($c) => $c->user->full_name ?? '—')
            ->toArray();

        // Practice groups for bulk assignment.
        $practiceGroups = $this->fetchTable('ClubPracticeGroups')
            ->find('list', keyField: 'id', valueField: 'name')
            ->orderBy(['sort_order' => 'ASC'])
            ->toArray();

        // Proposed cancellations: the province's holidays, and closures read from a pool's notice.
        $closures = SeasonClosures::forSite();
        $closureProposals = $closures->proposals($season, Date::now());
        $closureCalendar = $closures->calendar()?->province;
        $readsNotices = AiSettings::load()->isEnabled('extraction');

        $this->set(compact(
            'season',
            'practices',
            'today',
            'closureProposals',
            'closureCalendar',
            'readsNotices',
            'attendanceCounts',
            'laneCounts',
            'slotCrowding',
            'seasonCoaches',
            'practiceGroups',
            'boardWaiting',
        ));
    }

    // ── Attendance vs package allowance ───────────────────────────────────────

    /**
     * Per-swimmer attendance monitored against the practice limits included in
     * their package: average weekly attendance vs the weekly limit (yellow when
     * exceeded) and total practices attended vs the total limit (red).
     */
    public function attendance(int $id): void
    {
        $season = $this->_loadSeason($id);

        // is_coach_membership may be NULL on legacy rows, and `= false` does not
        // match NULL in SQL — those swimmers were silently missing from this tab
        // along with every practice they attended. Same NULL-tolerant test as
        // CoachingController's swimmer list.
        $memberships = $this->SeasonMemberships->find()
            ->contain(['Users', 'SeasonMembershipPackages'])
            ->where([
                'SeasonMemberships.season_id'    => $id,
                'SeasonMemberships.is_cancelled' => false,
                'OR' => [
                    'SeasonMemberships.is_coach_membership'    => false,
                    'SeasonMemberships.is_coach_membership IS' => null,
                ],
            ])
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
            ->all();

        $rows = [];
        foreach ($memberships as $m) {
            $pkg    = $m->season_membership_package;
            // Scoped to the package's validity window: a season sold as a Fall and
            // a Winter/Spring session must not measure either against all 42 weeks.
            $stats  = SwimmerStats::loadPracticeStats((string)$m->user_id, $season, $pkg);
            $weekly = $pkg && $pkg->weekly_practice_limit !== null ? (float)$pkg->weekly_practice_limit : null;
            $total  = $pkg && $pkg->total_practice_limit  !== null ? (float)$pkg->total_practice_limit  : null;
            $rows[] = [
                'name'           => $m->user->full_name ?? ($m->user->email ?? '—'),
                'package'        => $pkg->name ?? '—',
                'weekly_limit'   => $weekly,
                'total_limit'    => $total,
                'avg_per_week'   => (float)$stats['avg_per_week'],
                'total_attended' => (int)$stats['total_attended'],
                'eval'           => \App\Lib\SwimmerStats::evaluatePackageAttendance(
                    (float)$stats['avg_per_week'], (int)$stats['total_attended'], $weekly, $total
                ),
            ];
        }

        $this->set(compact('season', 'rows'));
    }

    // ── Coach assignment ──────────────────────────────────────────────────────

    public function assignCoach(int $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $practiceId = (int)$this->request->getData('practice_id');
        $coachId    = (string)$this->request->getData('coach_id');

        $practice = $this->SeasonPractices->find()
            ->where(['SeasonPractices.id' => $practiceId, 'SeasonPractices.season_id' => $id])->firstOrFail();

        $exists = $this->ClubCoachesSeasonPractices->find()
            ->where(['ClubCoachesSeasonPractices.club_coach_id' => $coachId, 'ClubCoachesSeasonPractices.season_practice_id' => $practiceId])
            ->count();

        if (!$exists) {
            $join = $this->ClubCoachesSeasonPractices->newEntity([
                'club_coach_id'      => $coachId,
                'season_practice_id' => $practiceId,
            ]);
            if (!$this->ClubCoachesSeasonPractices->save($join)) {
                $this->Flash->error(__('Could not assign coach.'));
            }
        }

        return $this->redirect($this->_safeRedirect(['action' => 'practices', $id]));
    }

    public function unassignCoach(int $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $practiceId = (int)$this->request->getData('practice_id');
        $coachId    = (string)$this->request->getData('coach_id');

        // Validate practice belongs to this season.
        $this->SeasonPractices->find()
            ->where(['SeasonPractices.id' => $practiceId, 'SeasonPractices.season_id' => $id])->firstOrFail();

        $join = $this->ClubCoachesSeasonPractices->find()
            ->where(['ClubCoachesSeasonPractices.club_coach_id' => $coachId, 'ClubCoachesSeasonPractices.season_practice_id' => $practiceId])
            ->first();

        if ($join) {
            $this->ClubCoachesSeasonPractices->delete($join);
        }

        return $this->redirect($this->_safeRedirect(['action' => 'practices', $id]));
    }

    public function bulkAssignCoach(int $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $coachId         = (string)$this->request->getData('coach_id');
        $mode            = (string)$this->request->getData('mode');
        $weekday         = $this->request->getData('weekday');
        $practiceGroupId = $this->request->getData('practice_group_id');

        // Validate coach belongs to this season.
        $this->ClubCoaches->find()->where(['ClubCoaches.id' => $coachId, 'ClubCoaches.season_id' => $id])->firstOrFail();

        $practicesQuery = $this->SeasonPractices->find()
            ->where(['SeasonPractices.season_id' => $id]);

        if ($mode === 'weekday' && $weekday !== null) {
            // Value is "mysql_dow|HH:mm" e.g. "2|06:00" for Monday 6 am.
            [$dow, $startTime] = explode('|', (string)$weekday) + [1 => null];
            $practicesQuery->where(['DAYOFWEEK(SeasonPractices.date)' => (int)$dow]);
            if ($startTime !== null) {
                $practicesQuery->where(['TIME(SeasonPractices.start_time)' => $startTime]);
            }
        } elseif ($mode === 'practice_group' && $practiceGroupId) {
            $practicesQuery->matching('ClubPracticeGroups', fn($q) =>
                $q->where(['ClubPracticeGroups.id' => (int)$practiceGroupId])
            );
        } else {
            $this->Flash->error(__('Invalid bulk assignment parameters.'));
            return $this->redirect($this->_safeRedirect(['action' => 'practices', $id]));
        }

        $assigned = 0;
        foreach ($practicesQuery->all() as $practice) {
            $exists = $this->ClubCoachesSeasonPractices->find()
                ->where(['ClubCoachesSeasonPractices.club_coach_id' => $coachId, 'ClubCoachesSeasonPractices.season_practice_id' => $practice->id])
                ->count();
            if (!$exists) {
                $join = $this->ClubCoachesSeasonPractices->newEntity([
                    'club_coach_id'      => $coachId,
                    'season_practice_id' => $practice->id,
                ]);
                if ($this->ClubCoachesSeasonPractices->save($join)) {
                    $assigned++;
                }
            }
        }

        $this->Flash->success(__('Coach assigned to {0} practice(s).', $assigned));
        return $this->redirect($this->_safeRedirect(['action' => 'practices', $id]));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Events
    // ─────────────────────────────────────────────────────────────────────────

    public function events(int $id): void
    {
        $season = $this->_loadSeason($id);
        $events = $this->ClubEvents->find()
            ->where(['ClubEvents.season_id' => $id])
            ->contain(['ClubEventTypes', 'Places'])
            ->orderBy(['ClubEvents.date' => 'ASC', 'ClubEvents.start_time' => 'ASC'])
            ->all();

        $eventTypes = $this->fetchTable('ClubEventTypes')
            ->find('list', keyField: 'id', valueField: 'name')
            ->find('selectable')->toArray();
        $places = $this->fetchTable('Places')
            ->find('list', keyField: 'id', valueField: 'name')
            ->orderBy(['Places_name_translation.content' => 'ASC'])->toArray();

        // Club events group emails announced for this season's dates and nobody has added.
        $announced = (new CampaignCheck())->outstanding($season->start_date, $season->end_date);
        $reasons = AiSuggestionsTable::reasonOptions();

        $this->set(compact('season', 'events', 'eventTypes', 'places', 'announced', 'reasons'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Finances
    // ─────────────────────────────────────────────────────────────────────────

    public function finances(int $id): void
    {
        $season = $this->_loadSeason($id);

        $expenses = $this->ClubExpenses->find('translations')
            ->find('forOwner', model: 'Seasons', foreignKey: $id)
            ->contain(['ClubExpenseTypes', 'Payments'])
            ->orderBy(['ClubExpenses.date' => 'DESC'])
            ->all();

        $revenues = $this->ClubRevenues->find('translations')
            ->find('forOwner', model: 'Seasons', foreignKey: $id)
            ->contain(['ClubRevenueTypes'])
            ->orderBy(['ClubRevenues.date' => 'DESC'])
            ->all();

        $expenseTotal = array_sum(array_map(fn($e) => (float)$e->amount, $expenses->toArray()));

        $revenueManual = array_sum(array_map(fn($r) => (float)$r->amount, $revenues->toArray()));

        // What the club expects to collect across the season. Driven by the price on each
        // membership, which is what a rebate restates -- comp somebody and the season stops
        // expecting their fee.
        $projectedMemberships = (float)($this->SeasonMemberships->find()
            ->select(fn($q) => ['s' => $q->func()->sum('SeasonMemberships.total_cost')])
            ->where(['SeasonMemberships.season_id' => $id, 'SeasonMemberships.is_cancelled' => false])->first()?->s ?? 0);

        // What the club charged is not what the club kept. Two things stand
        // between the two, and neither was on this screen before: money handed
        // back, and the card processor's cut.
        $finance       = new \App\Service\SeasonFinanceService();
        $processorFees = $finance->processorFees($id);
        $refundsTotal  = $finance->refunds($id);
        // Owed to the governing body per swimmer, counted rather than entered.
        $govCosts      = $finance->governingBodyCosts($id);
        // Coaching and pool time the club can see coming but has not been
        // invoiced for; kept apart from the expenses it has actually recorded.
        $projected     = $finance->projectedCosts($id);
        // Fees the governing body will charge for everybody not filed yet.
        $projectedGov  = $finance->projectedGoverningBodyCosts($id);
        // Meets falling inside the season bring their own books with them.
        $meetTotals    = $finance->meetTotals($id);
        // Restocking the store is a cost of the season it falls in.
        $storeCosts    = $finance->storeCosts($id);

        /*
         * Revenue comes from the ledger: money in, less money back out, per source.
         *
         * It used to be inferred -- the price of every membership flagged paid, plus money the
         * store took in -- and then a separate refunds total was subtracted from the result. Two
         * adjustments for one event. Refunding a member in full removed the whole membership price
         * from revenue *and* subtracted the refund, so the season lost twice what it handed back,
         * and a partial refund was worse still: the price leaving revenue had nothing to do with
         * the amount returned, so $50 given back cost the books $780.
         *
         * Nothing is subtracted after this. The subtraction already happened, once, where the
         * money moved.
         */
        $fromLedger         = $finance->netReceived($id);
        $revenueMemberships = $fromLedger['memberships'];
        $revenueStore       = $fromLedger['store'];

        // Memberships the club calls paid but holds no payment for. While revenue was counted from
        // the paid flag this could not show up, because the flag was the revenue.
        $paidUnrecorded = $finance->paidButUnrecorded($id);

        // Before anything was handed back, for a screen that shows the subtraction rather than
        // only its result.
        $revenueGross     = round($revenueManual + $fromLedger['received'] + $meetTotals['revenues'], 2);
        $refundsCounted   = round($fromLedger['refunded'], 2);
        $revenueActual    = round($revenueGross - $refundsCounted, 2);
        $revenueProjected = round($revenueManual + $projectedMemberships + $revenueStore + $meetTotals['revenues'], 2);

        // Fees are counted once, as an expense. The revenue figures stay gross of
        // them so the surplus cannot subtract the same money twice; `netReceived`
        // is the same arithmetic seen from the bank's side, for reading only.
        $feeTotal          = $processorFees['total'];
        $govTotal          = $govCosts['total'];
        $expenseWithFees   = round($expenseTotal + $feeTotal + $govTotal + $meetTotals['expenses'] + $storeCosts['expenses'], 2);
        $netReceived       = round($revenueActual - $feeTotal, 2);
        $surplusActual     = round($revenueActual - $expenseWithFees, 2);
        $surplusProjected  = round($revenueProjected - $expenseWithFees - $projected['total'] - $projectedGov['total'], 2);

        $expenseTypes = $this->fetchTable('ClubExpenseTypes')
            ->find('list', keyField: 'id', valueField: 'name')->toArray();
        $revenueTypes = $this->fetchTable('ClubRevenueTypes')
            ->find('list', keyField: 'id', valueField: 'name')->toArray();

        $lockState = $this->Seasons->financialLockState($season);

        $this->set('paidUnrecorded', $paidUnrecorded);
        $this->set('refundsCounted', $refundsCounted);
        $this->set(compact(
            'lockState',
            'season', 'expenses', 'revenues',
            'expenseTotal', 'revenueManual', 'revenueMemberships',
            'revenueActual', 'revenueProjected', 'revenueGross',
            'surplusActual', 'surplusProjected',
            'expenseTypes', 'revenueTypes',
            'processorFees', 'feeTotal', 'expenseWithFees', 'refundsTotal', 'netReceived', 'govCosts', 'govTotal', 'meetTotals', 'storeCosts',
            'revenueStore', 'projected', 'projectedGov'
        ));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Coaches
    // ─────────────────────────────────────────────────────────────────────────

    /** The old Coaches tab, now a section of Roles. Kept so bookmarks and help links still land. */
    public function coaches(int $id): Response
    {
        return $this->redirect(['action' => 'roles', $id, '#' => 'coaches']);
    }

    /**
     * What the coaches section of the Roles tab shows.
     *
     * @return array<string, mixed>
     */
    private function _coachVars(Season $season): array
    {
        $id = (int)$season->id;

        $coaches = $this->ClubCoaches->find('translations')
            ->where(['ClubCoaches.season_id' => $id])
            ->contain(['Users', 'ClubCoachRoles'])
            ->orderBy(['Users.last_name' => 'ASC'])
            ->all();

        // Practice counts per coach, excluding cancelled practices.
        $coachIds = $coaches->extract('id')->toArray() ?: [''];
        $practiceCounts = $this->ClubCoachesSeasonPractices->find()
            ->select(fn($q) => ['ClubCoachesSeasonPractices.club_coach_id', 'cnt' => $q->func()->count('*')])
            ->innerJoinWith('SeasonPractices', fn($q) => $q->where(['SeasonPractices.is_cancelled' => false]))
            ->where(['ClubCoachesSeasonPractices.club_coach_id IN' => $coachIds])
            ->groupBy('ClubCoachesSeasonPractices.club_coach_id')
            ->all()
            ->combine('club_coach_id', fn($r) => (int)$r->cnt)
            ->toArray();

        $paidCounts = $this->ClubCoachesSeasonPractices->find()
            ->select(fn($q) => ['ClubCoachesSeasonPractices.club_coach_id', 'cnt' => $q->func()->count('*')])
            ->innerJoinWith('SeasonPractices', fn($q) => $q->where(['SeasonPractices.is_cancelled' => false]))
            ->where([
                'ClubCoachesSeasonPractices.club_coach_id IN' => $coachIds,
                'ClubCoachesSeasonPractices.is_paid'          => true,
            ])
            ->groupBy('ClubCoachesSeasonPractices.club_coach_id')
            ->all()
            ->combine('club_coach_id', fn($r) => (int)$r->cnt)
            ->toArray();

        /*
         * What each coach is actually owed for: practices that have happened, were not cancelled,
         * and have not been paid. The Pay button is enabled from this and nothing else, so it can
         * never offer to pay for work nobody has done yet.
         */
        $payable       = new CoachPayableService();
        $payableCounts = $payable->countsFor($coachIds);
        // When each coach was last actually paid, so the screen can say whether one practice
        // outstanding is this week's or has been waiting since October.
        $lastPaid      = $payable->lastPaidFor($coachIds);

        $coachRoles = $this->fetchTable('ClubCoachRoles')
            ->find('list', keyField: 'id', valueField: 'name')->toArray();
        $users = $this->fetchTable('Users')
            ->find('list', keyField: 'id', valueField: 'full_name')
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
            ->toArray();

        // The club files its coaches with its governing body as well as its
        // swimmers, and owes a fee for each one it files, so the same mark is
        // kept here -- next to the coaches themselves.
        $govYear = $this->_resolveGovYearForSeason($season);
        $govRegs = [];
        if ($govYear) {
            foreach (
                $this->fetchTable('ClubGoverningBodyRegistrations')->find()
                    ->where(['club_governing_body_year_id' => $govYear->id])->all() as $r
            ) {
                $govRegs[$r->user_id] = $r;
            }
        }
        $govBodyName = $govYear?->club_governing_body?->name ?? $this->_defaultGovBodyName();

        return compact(
            'coaches',
            'practiceCounts',
            'paidCounts',
            'payableCounts',
            'lastPaid',
            'coachRoles',
            'users',
            'govYear',
            'govRegs',
            'govBodyName',
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Executives
    // ─────────────────────────────────────────────────────────────────────────

    /** The old Executives tab, now a section of Roles. Kept so bookmarks and help links still land. */
    public function executives(int $id): Response
    {
        return $this->redirect(['action' => 'roles', $id, '#' => 'executives']);
    }

    /**
     * Everyone with a role this season -- coaches, executives and committee members -- on one tab.
     *
     * They were two tabs and a screen under Club in the side menu, and the committee screen was
     * the one nobody found. So people who ran the social calendar were entered as executives,
     * which is the one role that opens the whole administration panel and puts them on every
     * notification the executives get. Side by side, with what each role grants stated above
     * them, the choice is at least made knowingly.
     */
    public function roles(int $id): void
    {
        $season = $this->_loadSeason($id);

        $executives = $this->ClubExecutives->find()
            ->where(['ClubExecutives.season_id' => $id])
            ->contain(['Users', 'ClubExecutiveRoles'])
            ->orderBy(['ClubExecutiveRoles.id' => 'ASC', 'Users.last_name' => 'ASC'])
            ->all();
        $executiveRoles = $this->fetchTable('ClubExecutiveRoles')
            ->find('list', keyField: 'id', valueField: 'name')->toArray();

        // Committees outlive seasons; who sits on them and what they set out to do does not.
        $committees = $this->fetchTable('ClubCommittees')->find()
            ->orderBy(['ClubCommittees.id' => 'ASC'])
            ->all();
        $committeeMembers = $this->fetchTable('ClubCommitteeMembers')->find()
            ->where(['ClubCommitteeMembers.season_id' => $id])
            ->contain(['Users'])
            ->orderBy(['ClubCommitteeMembers.is_chair' => 'DESC', 'Users.last_name' => 'ASC'])
            ->all()
            ->groupBy('club_committee_id')
            ->toArray();
        $committeeObjectives = $this->fetchTable('ClubCommitteeObjectives')->find()
            ->where(['ClubCommitteeObjectives.season_id' => $id])
            ->orderBy(['ClubCommitteeObjectives.id' => 'ASC'])
            ->all()
            ->groupBy('club_committee_id')
            ->toArray();

        $this->set(compact(
            'season',
            'executives',
            'executiveRoles',
            'committees',
            'committeeMembers',
            'committeeObjectives',
        ) + $this->_coachVars($season));
    }

    public function addExecutive(int $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $userId   = $this->fetchTable('Users')->get($this->request->getData('user_id'));
        $exec = $this->ClubExecutives->newEntity([
            'season_id'             => $id,
            'user_id'               => $this->request->getData('user_id'),
            'club_executive_role_id' => (int)$this->request->getData('club_executive_role_id'),
        ]);
        $exec->created_by  = $this->request->getAttribute('identity')?->id;
        $exec->modified_by = $exec->created_by;

        if (!$this->ClubExecutives->save($exec)) {
            $this->Flash->error(__('Could not add executive. Please check the form and try again.'));
        } else {
            $this->Flash->success(__('Executive added.'));
        }

        return $this->redirect(['action' => 'roles', $id, '#' => 'executives']);
    }

    /**
     * Change an existing executive's role.
     *
     * Roles move around mid-season -- somebody steps down, two people swap, a
     * post is renamed -- and until now the only way to record that was to remove
     * the person and add them back, which discards the row and the audit trail
     * with it. Nothing stops two people sharing a role: co-chairs are real, and
     * the table has no uniqueness rule saying otherwise.
     */
    public function updateExecutiveRole(int $id, int $execId): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $exec = $this->ClubExecutives->find()
            ->where(['ClubExecutives.id' => $execId, 'ClubExecutives.season_id' => $id])
            ->contain(['Users'])
            ->firstOrFail();

        $exec->club_executive_role_id = (int)$this->request->getData('club_executive_role_id');
        $exec->modified_by = $this->request->getAttribute('identity')?->get('id');

        if ($this->ClubExecutives->save($exec)) {
            $role = $this->fetchTable('ClubExecutiveRoles')->find()
                ->where(['ClubExecutiveRoles.id' => $exec->club_executive_role_id])->first();
            $this->Flash->success(__('{0} is now {1}.',
                $exec->user->full_name ?? __('This executive'), $role->name ?? ''));
        } else {
            $this->Flash->error(__('Could not change that role.'));
        }

        return $this->redirect(['action' => 'roles', $id, '#' => 'executives']);
    }

    public function deleteExecutive(int $id, int $execId): \Cake\Http\Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $exec = $this->ClubExecutives->find()
            ->where(['ClubExecutives.id' => $execId, 'ClubExecutives.season_id' => $id])->firstOrFail();
        $this->ClubExecutives->delete($exec);
        $this->Flash->success(__('Executive removed.'));

        return $this->redirect(['action' => 'roles', $id, '#' => 'executives']);
    }

    /**
     * Put somebody on a committee for this season.
     *
     * The season comes from the URL, never the form: the old committee screen asked for it, and a
     * member filed against the wrong season is not visibly wrong anywhere -- the record simply
     * belongs to a year nobody is looking at.
     */
    public function addCommitteeMember(int $id): Response
    {
        $this->request->allowMethod(['post']);
        $this->Seasons->get($id);

        $members = $this->fetchTable('ClubCommitteeMembers');
        $member = $members->newEntity([
            'season_id'         => $id,
            'club_committee_id' => (int)$this->request->getData('club_committee_id'),
            'user_id'           => (string)$this->request->getData('user_id'),
            'is_chair'          => (bool)$this->request->getData('is_chair'),
        ]);

        if ($members->save($member)) {
            $this->Flash->success(__('Committee member added.'));
        } else {
            $this->Flash->error(__('Could not add that committee member. Please check the form and try again.'));
        }

        return $this->redirect(['action' => 'roles', $id, '#' => 'committees']);
    }

    public function deleteCommitteeMember(int $id, int $memberId): Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $members = $this->fetchTable('ClubCommitteeMembers');
        $member = $members->find()
            ->where(['ClubCommitteeMembers.id' => $memberId, 'ClubCommitteeMembers.season_id' => $id])
            ->firstOrFail();
        $members->delete($member);
        $this->Flash->success(__('Committee member removed.'));

        return $this->redirect(['action' => 'roles', $id, '#' => 'committees']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Awards
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Who won what this season.
     *
     * Awards are handed out at the end of a season by the people running it, so they are recorded
     * here rather than under Club in the side menu, where nobody running a season went looking.
     * The award itself -- its name and what it is for -- is permanent and is edited from the
     * card on this tab.
     */
    public function awards(int $id): void
    {
        $season = $this->_loadSeason($id);

        $recipients = $this->fetchTable('ClubAwardRecipients')->find()
            ->where(['ClubAwardRecipients.season_id' => $id])
            ->contain(['Users', 'ClubAwards'])
            ->orderBy(['ClubAwardRecipients.club_award_id' => 'ASC', 'Users.last_name' => 'ASC'])
            ->all();
        $awards = $this->fetchTable('ClubAwards')->find()
            ->orderBy(['ClubAwards.id' => 'ASC'])
            ->all();

        $this->set(compact('season', 'recipients', 'awards'));
    }

    public function deleteCoach(int $id, int $coachId): \Cake\Http\Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $coach = $this->ClubCoaches->find()
            ->where(['ClubCoaches.id' => $coachId, 'ClubCoaches.season_id' => $id])->firstOrFail();
        $this->ClubCoaches->delete($coach);
        $this->Flash->success(__('Coach removed.'));

        return $this->redirect(['action' => 'roles', $id, '#' => 'coaches']);
    }

    /**
     * Apply a proposed cancellation, or set it aside for good (SeasonClosures).
     */
    public function closure(int $id): Response
    {
        $this->request->allowMethod(['post']);
        $season = $this->_loadSeason($id);
        $key = (string)$this->request->getData('key');
        $userId = $this->request->getAttribute('identity')?->get('id');
        $closures = SeasonClosures::forSite();
        if ($this->request->getData('decision') === 'apply') {
            $cancelled = $closures->apply($season, $key, $userId, Date::now());
            if ($cancelled === null) {
                $this->Flash->warning(__('That proposal is no longer open.'));
            } else {
                $this->Flash->success(__n(
                    '{0} practice cancelled. Members will see it in the next newsletter.',
                    '{0} practices cancelled. Members will see them in the next newsletter.',
                    $cancelled,
                    $cancelled,
                ));
            }
        } elseif (!$closures->dismiss($season, $key, $userId, Date::now())) {
            $this->Flash->warning(__('That proposal is no longer open.'));
        }

        return $this->redirect(['action' => 'practices', $id]);
    }

    /**
     * Read a pool's closure notice into proposed cancellations (Docs/ai-assistance.md, section 7.3).
     */
    public function readClosureNotice(int $id): Response
    {
        $this->request->allowMethod(['post']);
        $season = $this->_loadSeason($id);
        $back = $this->redirect(['action' => 'practices', $id]);
        if (!AiSettings::load()->isEnabled('extraction')) {
            return $back;
        }
        $userId = $this->request->getAttribute('identity')?->get('id');
        try {
            $text = DocumentInput::text($this->request, __('Paste the notice’s text, or choose its file.'));
        } catch (RuntimeException $e) {
            $this->Flash->warning($e->getMessage());

            return $back;
        }
        if (RequestThrottle::forAi()->hit($this->request, $userId)) {
            $this->Flash->warning(
                __('Too many requests to the model in a short time. Wait a few minutes, then try again.'),
            );

            return $back;
        }
        try {
            $reading = (new ClosureNoticeExtraction(AiClient::fromSettings()))
                ->read($text, $season->start_date, $season->end_date, $userId);
        } catch (AiUnavailableException $e) {
            Log::warning('Closure notice not read: ' . $e->getMessage());
            $this->Flash->warning(
                __('The model did not read the notice. Cancel the practices as usual, or try again later.'),
            );

            return $back;
        }
        SeasonClosures::forSite()->record($season, $reading['closures'], $reading['runId']);
        $read = count($reading['closures']);
        // A comment inside __n() would hide its strings from the extract, so the rule is off around it.
        // phpcs:disable Generic.Files.LineLength.TooLong
        $said = [$read === 0
            ? __('The notice was read, and it gives no whole-day closure in the season.')
            : __n(
                'The notice was read: {0} closure in the season, proposed below if it falls on a practice still to come.',
                'The notice was read: {0} closures in the season, proposed below where they fall on a practice still to come.',
                $read,
                $read,
            )];
        // phpcs:enable Generic.Files.LineLength.TooLong
        foreach ($reading['notes'] as $note) {
            $said[] = __('It also says: {0} (“{1}”)', $note['text'], $note['quote']);
        }
        if ($reading['dropped'] > 0) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $said[] = __('{0} closure(s) were left out: the words given for them are not in the notice, or their dates are not in the season.', $reading['dropped']);
        }
        $this->Flash->info(implode(' ', $said));

        return $back;
    }

    /**
     * Cancel a practice, or put it back.
     *
     * Cancelling is almost always what is meant, and until now it took opening
     * the practice and ticking a box while Delete sat one click away on the list.
     * The difference matters beyond the schedule: the newsletter's practice
     * changes section lists practices that are cancelled or moved, so a cancelled
     * practice tells members the club is closed that week, and a deleted one
     * tells them nothing -- the section reports that everything is running at its
     * regular hours.
     */
    public function toggleCancelled(int $id, int $practiceId): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        /** @var \App\Model\Entity\SeasonPractice $practice */
        $practice = $this->fetchTable('SeasonPractices')->find()
            ->where(['SeasonPractices.id' => $practiceId, 'SeasonPractices.season_id' => $id])
            ->firstOrFail();

        $when = $practice->date?->i18nFormat(\IntlDateFormatter::MEDIUM) ?? '';
        $userId = $this->request->getAttribute('identity')?->get('id');
        if ((new PracticeChanges())->setCancelled($practice, !$practice->is_cancelled, $userId)) {
            $this->Flash->success($practice->is_cancelled
                ? __('Practice on {0} is cancelled. Members will see it in the next newsletter.', $when)
                : __('Practice on {0} is back on.', $when));
        } else {
            $this->Flash->error(__('Could not change that practice.'));
        }

        return $this->redirect($this->_safeRedirect(['action' => 'practices', $id]));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Membership packages
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * What the season sells, and when.
     *
     * Packages were only reachable through the season wizard, which means
     * correcting a date or a price meant walking the whole wizard. Two pairs of
     * dates matter and are easily confused, so both are shown side by side: when
     * a package can be bought, and the stretch of season it covers.
     */
    public function packages(int $id): void
    {
        $season = $this->_loadSeason($id);

        $packages = $this->fetchTable('SeasonMembershipPackages')
            ->find('translations')
            ->where(['SeasonMembershipPackages.season_id' => $id])
            ->orderBy([
                'SeasonMembershipPackages.available_start_date' => 'ASC',
                'SeasonMembershipPackages.available_end_date' => 'ASC',
                'SeasonMembershipPackages_name_translation.content' => 'ASC',
            ])
            ->all();

        // How many members hold each one, so a package is not edited or removed
        // without knowing who it would affect.
        $counts = [];
        $rows = $this->SeasonMemberships->find()
            ->select(fn(SelectQuery $q) => ['season_membership_package_id', 'cnt' => $q->func()->count('*')])
            ->where(['SeasonMemberships.season_id' => $id, 'SeasonMemberships.is_cancelled' => false])
            ->groupBy('season_membership_package_id')
            ->all();
        foreach ($rows as $row) {
            $counts[$row->season_membership_package_id] = (int)$row->cnt;
        }

        $this->set(compact('season', 'packages', 'counts'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Meets
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * The season's meets, scoped by the governing body's year rather than by the
     * club's own dates.
     *
     * Meets carry no season_id, deliberately: they belong to the governing body's
     * year, which runs past the end of the club season -- a masters club is still
     * swimming meets in July after practices have stopped in June. Scoping to the
     * club's own dates would hide exactly the summer meets the club most needs to
     * advertise. Where a season has no governing body year recorded, its own dates
     * are the only window available.
     */
    public function meets(int $id): void
    {
        $season = $this->Seasons->get($id, contain: ['ClubGoverningBodyYears']);
        $year   = $season->club_governing_body_year ?? null;

        // Only one of seventeen seasons has a governing body year recorded: they
        // were not tracked before this year. A past season therefore falls back to
        // its own dates, and one with no dates either shows nothing rather than
        // failing -- those meets are still managed at /admin/meet/meets.
        $from = $year?->start_date ?? $season->start_date;
        $to   = $year?->end_date   ?? $season->end_date;

        $meets = ($from && $to)
            ? $this->fetchTable('Meets')->find('translations')
                ->contain(['Places'])
                ->where([
                    // A wall-clock column: the days are compared as typed, no zone involved.
                    'Meets.start_datetime >=' => $from->format('Y-m-d 00:00:00'),
                    'Meets.start_datetime <' => $to->addDays(1)->format('Y-m-d 00:00:00'),
                ])
                ->orderBy(['Meets.start_datetime' => 'ASC'])
                ->all()
            : new \Cake\Collection\Collection([]);

        // Entries and volunteers per meet, so the list says whether anyone has
        // signed up without a query per row in the template.
        $meetIds = $meets->extract('id')->toList();
        $counts  = ['swimmers' => [], 'volunteers' => []];
        if (!empty($meetIds)) {
            foreach ([
                'swimmers'   => ['MeetSwimmers', 'meet_id'],
                'volunteers' => ['MeetVolunteers', 'meet_id'],
            ] as $key => [$table, $fk]) {
                $rows = $this->fetchTable($table)->find()
                    ->select(fn(SelectQuery $q) => [$fk, 'cnt' => $q->func()->count('*')])
                    ->where([$fk . ' IN' => $meetIds])
                    ->groupBy($fk)
                    ->all();
                foreach ($rows as $row) {
                    $counts[$key][$row->get($fk)] = (int)$row->cnt;
                }
            }
        }

        $this->set(compact('season', 'meets', 'year', 'from', 'to', 'counts'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // News
    // ─────────────────────────────────────────────────────────────────────────

    public function news(int $id): void
    {
        $season   = $this->_loadSeason($id);
        $articles = $this->fetchTable('ClubNewsArticles')
            ->find('translations')
            ->where(['ClubNewsArticles.season_id' => $id])
            ->orderBy(['ClubNewsArticles.created' => 'DESC'])
            ->all();

        $this->set(compact('season', 'articles'));
    }

    public function addNews(int $id): ?\Cake\Http\Response
    {
        $season = $this->_loadSeason($id);
        $table  = $this->fetchTable('ClubNewsArticles');
        $article = $table->newEmptyEntity();

        if ($this->request->is('post')) {
            $article = $table->patchEntity($article, $this->request->getData());
            $article->season_id   = $id;
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $article->created_by  = $userId;
            $article->modified_by = $userId;
            if ($table->save($article)) {
                $this->Flash->success(__('Article saved.'));
                return $this->redirect('/admin/season/season-manager/news/' . $id);
            }
            $this->Flash->error(__('Could not save article. Please check for errors.'));
        }

        $this->set(compact('season', 'article'));
        return null;
    }

    public function editNews(int $id, int $articleId): ?\Cake\Http\Response
    {
        $season  = $this->_loadSeason($id);
        $table   = $this->fetchTable('ClubNewsArticles');
        $article = $table->find('translations')
            ->where(['ClubNewsArticles.id' => $articleId, 'ClubNewsArticles.season_id' => $id])
            ->firstOrFail();

        if ($this->request->is(['patch', 'post', 'put'])) {
            $article = $table->patchEntity($article, $this->request->getData());
            $article->modified_by = $this->request->getAttribute('identity')?->id ?? 0;
            if ($table->save($article)) {
                $this->Flash->success(__('Article updated.'));
                return $this->redirect('/admin/season/season-manager/news/' . $id);
            }
            $this->Flash->error(__('Could not save article. Please check for errors.'));
        }

        $this->set(compact('season', 'article'));
        return null;
    }

    public function deleteNews(int $id, int $articleId): \Cake\Http\Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $table   = $this->fetchTable('ClubNewsArticles');
        $article = $table->find()
            ->where(['ClubNewsArticles.id' => $articleId, 'ClubNewsArticles.season_id' => $id])
            ->firstOrFail();
        $table->delete($article);
        $this->Flash->success(__('Article deleted.'));
        return $this->redirect('/admin/season/season-manager/news/' . $id);
    }
}
