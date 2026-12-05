<?php
declare(strict_types=1);

namespace App\Service;

use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Who registered and cannot sign in, for the card that says so.
 *
 * The query is one line; having it in one place is about the two numbers beside it. A card that
 * shows eight names and says nothing about the ninth is lying quietly, and three screens each
 * deciding their own limit is how one of them comes to lie differently from the others.
 *
 * @see \App\Model\Table\UsersTable::findWaitingToConfirm() for what counts as stranded, and why a
 *      registration from ten minutes ago does not.
 */
class UnconfirmedAccounts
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
     * @return array{waiting: list<\Cake\Datasource\EntityInterface>, overflow: bool}
     */
    public function forCard(): array
    {
        // One more than needed, which is how the card knows there is a ninth without counting them
        // all: a second query to answer "are there more" is a second query to answer "yes".
        $found = $this->fetchTable('Users')
            ->find('waitingToConfirm', withinDays: self::WITHIN_DAYS)
            ->limit(self::SHOWN + 1)
            ->all()
            ->toList();

        return [
            'waiting' => array_slice($found, 0, self::SHOWN),
            'overflow' => count($found) > self::SHOWN,
        ];
    }
}
