<?php
declare(strict_types=1);

namespace App\Controller;

/**
 * Public controller for season membership self-service actions.
 *
 * The `pay` action is the landing page coaches reach via the link
 * emailed to them when the season wizard auto-creates their swimmer membership.
 */
class SeasonMembershipsController extends AppController
{
    /**
     * Coach membership completion landing page.
     *
     * @param string $membershipId The season_membership UUID.
     * @return \Cake\Http\Response|null
     */
    public function pay(string $membershipId): \Cake\Http\Response|null
    {
        $membershipsTable = $this->fetchTable('SeasonMemberships');

        $membership = $membershipsTable->find()
            ->contain([
                'Users',
                'Seasons',
                'SeasonMembershipPackages',
                'ClubPracticeGroups',
            ])
            ->where([
                'SeasonMemberships.id'                  => $membershipId,
                'SeasonMemberships.is_coach_membership'  => true,
                'SeasonMemberships.is_cancelled'         => false,
            ])
            ->first();

        if (!$membership) {
            $this->Flash->error(__('Membership not found or no longer available.'));
            return $this->redirect('/');
        }

        $fee    = $membership->total_cost !== null ? (float)$membership->total_cost : (float)($membership->season_membership_package->fee ?? 0);
        $isFree = $fee <= 0;

        $this->set(compact('membership', 'fee', 'isFree'));
        return null;
    }
}
