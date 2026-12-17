<?php
declare(strict_types=1);

namespace App\Controller;

use App\Auth\Staff;
use App\Lib\PackageValidity;
use Cake\Http\Exception\NotFoundException;

/**
 * Public season pages for a logged-in user:
 *   - index: open-for-registration seasons + past seasons the user belonged to
 *   - view:  per-season detail page
 *            - For members: their membership info, attendance stats, group partners.
 *            - For admins/club executives without a membership: season roster
 *              grouped by practice group (rich admin tools live at /admin/season/*).
 *
 * The registration wizard lives in SeasonRegistrationsController.
 */
class SeasonsController extends AppController
{
    /**
     * Landing page — open seasons with the appropriate CTA per season
     * (Register / Continue / Registered), then past seasons.
     */
    public function index(): ?\Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();

        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            return $this->redirect('/login?redirect=' . urlencode('/seasons'));
        }

        $openSeasons = $this->fetchTable('Seasons')->find('translations')
            ->find('openForRegistration')
            ->all()
            ->toList();

        // All of the user's memberships, with their season. Used for two things:
        // - membershipBySeason: pick the CTA on each open-season card
        // - pastSeasons: seasons the user was a member of that are not in the open list
        $allMemberships = $this->fetchTable('SeasonMemberships')->find()
            ->where(['SeasonMemberships.user_id' => $identity->get('id')])
            ->contain(['Seasons' => ['finder' => 'translations']])
            ->all()
            ->toList();

        $openIds = array_column($openSeasons, 'id');
        $membershipBySeason = [];
        $pastSeasons        = [];
        foreach ($allMemberships as $m) {
            if (in_array($m->season_id, $openIds, true)) {
                $membershipBySeason[$m->season_id] = $m;
            } elseif ($m->season) {
                $pastSeasons[$m->season_id] ??= $m->season;
            }
        }
        usort($pastSeasons, fn($a, $b) => ($b->start_date <=> $a->start_date));

        $this->set(compact('openSeasons', 'membershipBySeason', 'pastSeasons'));
        return null;
    }

    /**
     * Season detail page.
     *
     * Behavior depends on whether the viewer has a membership for the season:
     *   - Member: personal view (membership, attendance, group partners).
     *   - Admin / superuser / club executive without a membership: roster view
     *     grouped by practice group. They can already manage seasons at
     *     /admin/season/*; this is the read-only counterpart so they aren't
     *     locked out of the public detail page.
     *   - Anyone else without a membership: 404.
     */
    public function view(int $seasonId): ?\Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();

        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            return $this->redirect('/login?redirect=' . urlencode("/seasons/view/{$seasonId}"));
        }

        $userId = $identity->get('id');

        $season = $this->fetchTable('Seasons')->find('translations')
            ->where(['Seasons.id' => $seasonId])
            ->first();
        if (!$season) {
            throw new NotFoundException(__('Season not found.'));
        }

        $membership = $this->fetchTable('SeasonMemberships')->find()
            ->where([
                'SeasonMemberships.user_id'   => $userId,
                'SeasonMemberships.season_id' => $seasonId,
            ])
            ->contain([
                'SeasonMembershipPackages' => ['finder' => 'translations'],
            ])
            // Who cancelled and came back has two, and is here for the one that counts.
            ->orderBy(['SeasonMemberships.is_cancelled' => 'ASC', 'SeasonMemberships.created' => 'DESC'])
            ->first();

        $isElevated = Staff::is($identity);

        if (!$membership && !$isElevated) {
            throw new NotFoundException(__('You do not have a membership for this season.'));
        }

        $viewVars = ['season' => $season, 'membership' => $membership];

        if ($membership) {
            $viewVars += $this->_buildMemberView($seasonId, $membership, $userId);
            // A membership that was only started, or was cancelled, shows its own details and nobody else's.
            /** @var \App\Model\Table\SeasonMembershipsTable $memberships */
            $memberships = $this->fetchTable('SeasonMemberships');
            $viewVars['maySeePartners'] = $isElevated || $memberships->isMemberOf((string)$userId, $seasonId);
            if (!$viewVars['maySeePartners']) {
                $viewVars['partners'] = [];
            }
        } else {
            $viewVars += $this->_buildRosterView($seasonId);
        }

        $this->set($viewVars);
        return null;
    }

    /**
     * Personal view: practice/attendance stats + other members in the same
     * practice group as the viewer.
     */
    private function _buildMemberView(int $seasonId, object $membership, string $userId): array
    {
        $practicesTable = $this->fetchTable('SeasonPractices');

        $notCancelled = ['SeasonPractices.is_cancelled' => false];

        // Every count below is bounded by the window the member's package covers.
        // A season can be sold as two sessions, and counting a Fall member's
        // attendance against all 123 practices of a September-to-June season
        // reports a rate of a third of what they actually attended.
        $season = $this->fetchTable('Seasons')->find()
            ->where(['Seasons.id' => $seasonId])->first();
        $window = PackageValidity::window($membership->season_membership_package ?? null, $season);
        $inWindow = function ($q) use ($window) {
            return $q->where([
                'SeasonPractices.date >=' => $window['start'],
                'SeasonPractices.date <=' => $window['end'],
            ]);
        };

        $totalSeasonPractices = $inWindow($practicesTable->find())
            ->where(['SeasonPractices.season_id' => $seasonId])
            ->where($notCancelled)
            ->count();

        $groupId = $membership->club_practice_group_id;

        $groupPractices = $groupId ? $inWindow($practicesTable->find())
            ->innerJoinWith(
                'ClubPracticeGroups',
                fn($q) => $q->where(['ClubPracticeGroups.id' => $groupId])
            )
            ->where(['SeasonPractices.season_id' => $seasonId])
            ->where($notCancelled)
            ->distinct(['SeasonPractices.id'])
            ->count() : 0;

        $attendedPractices = $inWindow($practicesTable->find())
            ->innerJoinWith(
                'SeasonMemberships',
                fn($q) => $q->where(['SeasonMemberships.id' => $membership->id])
            )
            ->where($notCancelled)
            ->distinct(['SeasonPractices.id'])
            ->count();

        $denom = $groupPractices ?: $totalSeasonPractices;
        $attendanceRate = $denom > 0 ? (int)round($attendedPractices * 100 / $denom) : null;

        $groupName = null;
        $partners  = [];
        if ($groupId) {
            $groupName = $this->fetchTable('ClubPracticeGroups')->find('translations')
                ->where(['ClubPracticeGroups.id' => $groupId])
                ->first()?->name;

            $partners = $this->fetchTable('SeasonMemberships')->find()
                ->where([
                    'SeasonMemberships.season_id'              => $seasonId,
                    'SeasonMemberships.club_practice_group_id' => $groupId,
                    'SeasonMemberships.user_id !='             => $userId,
                    'SeasonMemberships.is_cancelled'           => false,
                ])
                ->contain([
                    'Users',
                    'SeasonMembershipPackages' => ['finder' => 'translations'],
                ])
                ->all()
                ->toList();
        }

        return compact(
            'totalSeasonPractices', 'groupPractices', 'attendedPractices', 'attendanceRate',
            'groupName', 'partners',
        );
    }

    /**
     * Admin/executive view (no personal membership): full roster grouped by
     * practice group.
     */
    private function _buildRosterView(int $seasonId): array
    {
        $allMemberships = $this->fetchTable('SeasonMemberships')->find()
            ->where([
                'SeasonMemberships.season_id'    => $seasonId,
                'SeasonMemberships.is_cancelled' => false,
            ])
            ->contain([
                'Users',
                'SeasonMembershipPackages' => ['finder' => 'translations'],
                'ClubPracticeGroups'       => ['finder' => 'translations'],
            ])
            ->all();

        $rosterByGroup = [];   // [groupName => members[]]
        foreach ($allMemberships as $m) {
            $key = $m->club_practice_group->name ?? __('Unassigned');
            $rosterByGroup[$key][] = $m;
        }
        ksort($rosterByGroup);

        return ['rosterByGroup' => $rosterByGroup];
    }
}
