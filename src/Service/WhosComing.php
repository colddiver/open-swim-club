<?php
declare(strict_types=1);

namespace App\Service;

use App\Auth\Staff;
use Cake\ORM\TableRegistry;

/**
 * Who may read the names of the people going to a meet or a club event, and who needs a ride.
 *
 * Members, coaches and the committee. Everybody else is told how many: the pages are public, and an
 * account is free, so neither is a reason to say who will be where on which day.
 */
final class WhosComing
{
    /**
     * @param object|null $identity The signed-in account, or null for a visitor.
     */
    public static function mayReadNames(?object $identity): bool
    {
        if ($identity === null) {
            return false;
        }
        if (Staff::leads($identity)) {
            return true;
        }
        /** @var \App\Model\Table\SeasonMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('SeasonMemberships');

        return $memberships->isMemberNow((string)$identity->get('id'));
    }
}
