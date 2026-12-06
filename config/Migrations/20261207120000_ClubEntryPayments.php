<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * What a member owes for the entries the club made for them, and how they pay it.
 *
 * The club enters members itself for a meet somebody else hosts, and settles the host's fees. It
 * collects from the member separately: by hand (cash, a transfer), or through a link that lets the
 * member pay by card without signing in. The host's fees are the meet's own; the club may add its
 * own charge on top, mostly to cover what the card processor keeps.
 *
 * - `meets.club_charge_percent` / `club_charge_fixed`: the club's charge, as a share of the host's
 *   fees and a fixed amount per swimmer. Null is none.
 * - `meet_swimmer_registrations.payment_token`: the secret in the link; it can only pay that one
 *   registration's amount. Null until a link is made.
 * - `meet_swimmer_registrations.payment_requested_at`: an instant (UTC), when the link last went.
 */
class ClubEntryPayments extends BaseMigration
{
    public function change(): void
    {
        $this->table('meets')
            ->addColumn('club_charge_percent', 'decimal', [
                'precision' => 5,
                'scale' => 2,
                'null' => true,
                'default' => null,
                'comment' => 'Club charge on entries it makes, as a percentage of the host fees',
            ])
            ->addColumn('club_charge_fixed', 'decimal', [
                'precision' => 8,
                'scale' => 2,
                'null' => true,
                'default' => null,
                'comment' => 'Club charge on entries it makes, a fixed amount per swimmer',
            ])
            ->update();

        $this->table('meet_swimmer_registrations')
            ->addColumn('payment_token', 'string', [
                'limit' => 64,
                'null' => true,
                'default' => null,
                'after' => 'provider_payment_reference',
                'comment' => 'Secret in the link a member pays a club entry through',
            ])
            ->addColumn('payment_requested_at', 'datetime', [
                'null' => true,
                'default' => null,
                'after' => 'payment_token',
                'comment' => 'When the payment link was last emailed (UTC)',
            ])
            ->addIndex(['payment_token'], ['unique' => true, 'name' => 'payment_token'])
            ->update();
    }
}
