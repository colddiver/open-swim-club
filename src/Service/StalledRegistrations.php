<?php
declare(strict_types=1);

namespace App\Service;

use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Who confirmed their address and then never finished their profile, for the card that says so.
 *
 * The sibling of {@see \App\Service\UnconfirmedAccounts}, and shaped like it on purpose: the same
 * limit, the same overflow flag, the same one-query-answers-both trick. Two cards that answer
 * neighbouring questions should not come to disagree about how many names is too many.
 *
 * @see \App\Model\Table\UsersTable::findStalledProfile() for what counts as stalled, why it is
 *      limited to accounts that can sign in, and why the clock runs from `created`.
 */
class StalledRegistrations
{
    use LocatorAwareTrait;

    /** How many to name before the card stops and says there are more. */
    public const SHOWN = 8;

    /**
     * How far back the card looks. Older ones are still accounts, on the users list; they are no
     * longer news, and most of them are bots (see the help topic *Accounts and who can do what*).
     */
    public const WITHIN_DAYS = 30;

    /**
     * @return array{stalled: list<\Cake\Datasource\EntityInterface>, stalledOverflow: bool}
     */
    public function forCard(): array
    {
        // One more than needed, which is how the card knows there is a ninth without counting them
        // all. Same reasoning as UnconfirmedAccounts, which this deliberately mirrors.
        $found = $this->fetchTable('Users')
            ->find('stalledProfile', withinDays: self::WITHIN_DAYS)
            ->limit(self::SHOWN + 1)
            ->all()
            ->toList();

        return [
            'stalled' => array_slice($found, 0, self::SHOWN),
            // Prefixed rather than plain `overflow`, because both cards are set on the same three
            // screens and a bare key would have one quietly overwrite the other.
            'stalledOverflow' => count($found) > self::SHOWN,
        ];
    }
}
