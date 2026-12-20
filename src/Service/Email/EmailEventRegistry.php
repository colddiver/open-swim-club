<?php
declare(strict_types=1);

namespace App\Service\Email;

/**
 * Catalog of application events that can drive configurable email triggers.
 *
 * This is the contract between code (which dispatches `event_key`s) and config
 * (email_triggers rows + the admin UI). For each event it declares:
 *  - label:      human name (gettext — code-defined, not DB-translated)
 *  - model:      the source entity table (for token providers / recipient season scope)
 *  - tokens:     the {{tokens}} a template for this event may use
 *  - recipients: which recipient roles make sense for this event
 *
 * Recipient roles:
 *  - actor       the user who triggered the change
 *  - subject     the user the entity is about (registrant / member); for guest
 *                meet swimmers, the row's own email
 *  - executives  club_executives for the entity's season
 *  - coaches     club_coaches for the entity's season
 *  - superusers  those who run the site, whatever the season
 */
class EmailEventRegistry
{
    public const ROLE_ACTOR      = 'actor';
    public const ROLE_SUBJECT    = 'subject';
    public const ROLE_EXECUTIVES = 'executives';
    public const ROLE_COACHES    = 'coaches';
    public const ROLE_SUPERUSERS = 'superusers';

    /**
     * @return array<string, array{label:string, model:string, tokens:array<string,string>, recipients:array<int,string>}>
     */
    public static function all(): array
    {
        return [
            'season_registration.completed' => [
                'label'      => __('Season registration completed'),
                'model'      => 'SeasonMemberships',
                'tokens'     => [
                    'user.first_name'           => __('Swimmer\'s first name'),
                    'user.last_name'            => __('Swimmer\'s last name'),
                    'user.email'                => __('Swimmer\'s email address'),
                    'season.name'               => __('Season name'),
                    'membership.package'        => __('Membership package name'),
                    'membership.total'          => __('Total amount (formatted)'),
                    'membership.order_recap'    => __('Itemised order summary — membership fee + store items (HTML table)'),
                    'membership.next_practices' => __('The swimmer\'s next practices (HTML table)'),
                    'membership.view_url'       => __('Link to view the registration'),
                ],
                'recipients' => [self::ROLE_SUBJECT, self::ROLE_EXECUTIVES, self::ROLE_COACHES],
            ],
            'season_registration.saved' => [
                'label'      => __('Season registration saved for later'),
                'model'      => 'SeasonMemberships',
                'tokens'     => [
                    'user.first_name'       => __('Swimmer\'s first name'),
                    'season.name'           => __('Season name'),
                    'membership.resume_url' => __('Link to resume the registration'),
                ],
                'recipients' => [self::ROLE_SUBJECT],
            ],
            'season_registration.payment_pending' => [
                'label'      => __('Season registration awaiting cheque / e-transfer'),
                'model'      => 'SeasonMemberships',
                'tokens'     => [
                    'user.first_name'         => __('Swimmer\'s first name'),
                    'season.name'             => __('Season name'),
                    'membership.amount_due'   => __('Amount still owing (formatted)'),
                    'membership.payment_url'  => __('Link straight to the payment step, to pay by card instead'),
                ],
                'recipients' => [self::ROLE_SUBJECT],
            ],
            'season_membership.rebate_applied' => [
                'label'      => __('Rebate applied to a membership'),
                'model'      => 'SeasonMemberships',
                'tokens'     => [
                    'user.first_name'        => __('Swimmer\'s first name'),
                    'season.name'            => __('Season name'),
                    'membership.package'     => __('Package name'),
                    'membership.fee'         => __('Package fee before rebates (formatted)'),
                    'rebate.name'            => __('Rebate type just applied'),
                    'rebate.amount'          => __('Amount of the rebate just applied (formatted)'),
                    'rebate.notes'           => __('Reason recorded for the rebate'),
                    'membership.rebates'     => __('All rebates on this membership, totalled (formatted)'),
                    'membership.amount_due'  => __('New balance still owing (formatted)'),
                    'membership.payment_url' => __('Link to the payment step of the registration wizard'),
                ],
                'recipients' => [self::ROLE_SUBJECT],
            ],
            'meet_registration.confirmed' => [
                'label'      => __('Meet registration confirmed'),
                'model'      => 'MeetSwimmerRegistrations',
                'tokens'     => [
                    'user.first_name'    => __('Swimmer\'s first name'),
                    'meet.name'          => __('Meet name'),
                    'meet.view_url'      => __('Link to view the registration'),
                    'registration.total' => __('Total amount paid (formatted)'),
                    'registration.event_list' => __('Events entered, by session, with seed times (HTML table)'),
                ],
                'recipients' => [self::ROLE_SUBJECT, self::ROLE_EXECUTIVES],
            ],
            // Never fires on its own: sent when the club enters a member and they have not paid, or
            // when an administrator sends the link again. See ClubEntryPayments::request().
            'meet_registration.payment_requested' => [
                'label'      => __('Meet entry made by the club — payment link'),
                'model'      => 'MeetSwimmerRegistrations',
                'tokens'     => [
                    'user.first_name'      => __('Swimmer\'s first name'),
                    'meet.name'            => __('Meet name'),
                    'registration.amount'  => __('Amount owed to the club (formatted)'),
                    'registration.events'  => __('Number of events the club entered'),
                    'registration.event_list' => __('Events entered, by session, with seed times (HTML table)'),
                    'registration.pay_url' => __('Link to pay by card, no sign-in needed'),
                ],
                'recipients' => [self::ROLE_SUBJECT],
            ],
            'meet_volunteer.signed_up' => [
                'label'      => __('Meet volunteer signed up'),
                'model'      => 'MeetVolunteers',
                'tokens'     => [
                    'user.first_name' => __('Volunteer\'s first name'),
                    'meet.name'       => __('Meet name'),
                ],
                'recipients' => [self::ROLE_SUBJECT, self::ROLE_EXECUTIVES],
            ],
            'coach_membership.invited' => [
                'label'      => __('Coach membership invitation'),
                'model'      => 'SeasonMemberships',
                'tokens'     => [
                    'user.first_name'        => __('Coach\'s first name'),
                    'season.name'            => __('Season name'),
                    'membership.package'     => __('Coach package name'),
                    'membership.fee'         => __('Membership fee (formatted)'),
                    'membership.action_url'  => __('Link for the coach to complete their membership'),
                ],
                'recipients' => [self::ROLE_SUBJECT],
            ],
            'membership.admin_created' => [
                'label'      => __('Admin-created registration invitation'),
                'model'      => 'SeasonMemberships',
                'tokens'     => [
                    'user.first_name'        => __('Member\'s first name'),
                    'season.name'            => __('Season name'),
                    'membership.package'     => __('Membership package name'),
                    'membership.amount_due'  => __('Amount still due (formatted) — 0 if already paid'),
                    'membership.action_url'  => __('Link for the member to complete their registration (waiver + payment)'),
                    'membership.link_note'   => __('Note about the sign-in link validity (only shown for new/guest members)'),
                ],
                'recipients' => [self::ROLE_SUBJECT],
            ],
            'season_membership.cancelled' => [
                'label'      => __('Membership cancelled'),
                'model'      => 'SeasonMemberships',
                'tokens'     => [
                    'user.first_name'          => __('Swimmer\'s first name'),
                    'season.name'              => __('Season name'),
                    'membership.package'       => __('Package name'),
                    'membership.cancelled_on'  => __('Date the cancellation took effect'),
                    'membership.refund_amount' => __('Amount refunded with the cancellation (formatted; "none" when nothing was refunded)'),
                    'membership.notes'         => __('The registrar\'s note about why it was cancelled, if any'),
                ],
                'recipients' => [self::ROLE_SUBJECT, self::ROLE_EXECUTIVES],
            ],
            // Deliberately not tied to memberships: it fires for every refund
            // written to the ledger, whatever the money was originally for, so a
            // new kind of refund does not need a new event and a new template.
            'payment.refund_issued' => [
                'label'      => __('Refund issued (any payment)'),
                'model'      => 'Payments',
                'tokens'     => [
                    'user.first_name' => __('Payer\'s first name'),
                    'refund.amount'   => __('Amount refunded (formatted)'),
                    'refund.method'   => __('How it was returned, e.g. Stripe, cheque'),
                    'refund.reason'   => __('The club\'s reason for the refund'),
                    'refund.for'      => __('What the refund was against, e.g. a season membership'),
                    'refund.date'     => __('Date the refund was issued'),
                    'refund.is_card'  => __('"1" when the money went back to a card, empty otherwise'),
                ],
                'recipients' => [self::ROLE_SUBJECT],
            ],
            'store_order.cancelled' => [
                'label'      => __('Store order cancelled'),
                'model'      => 'StoreOrders',
                'tokens'     => [
                    'user.first_name' => __('Buyer\'s first name'),
                    'context.name'    => __('Meet/season context, e.g. " for Spring Meet" (may be empty)'),
                    'order.items'     => __('Affected items (HTML table)'),
                    'order.notes'     => __('Admin note to the buyer (HTML), if any'),
                ],
                'recipients' => [self::ROLE_SUBJECT],
            ],
            'store_order.refunded' => [
                'label'      => __('Store order refunded'),
                'model'      => 'StoreOrders',
                'tokens'     => [
                    'user.first_name' => __('Buyer\'s first name'),
                    'context.name'    => __('Meet/season context, e.g. " for Spring Meet" (may be empty)'),
                    'order.items'     => __('Refunded items (HTML table)'),
                    'order.notes'     => __('Admin note to the buyer (HTML), if any'),
                ],
                'recipients' => [self::ROLE_SUBJECT],
            ],
            'store_order.fulfilled' => [
                'label'      => __('Store order fulfilled'),
                'model'      => 'StoreOrders',
                'tokens'     => [
                    'user.first_name' => __('Buyer\'s first name'),
                    'context.name'    => __('Meet/season context, e.g. " for Spring Meet" (may be empty)'),
                    'order.items'     => __('Fulfilled items (HTML table)'),
                ],
                'recipients' => [self::ROLE_SUBJECT],
            ],
            'store_order.purchased' => [
                'label'      => __('Store order placed (storefront)'),
                'model'      => 'StoreOrders',
                'tokens'     => [
                    'user.first_name' => __('Buyer\'s first name'),
                    'order.items'     => __('Purchased items (HTML table)'),
                    'order.total'     => __('Order total (formatted)'),
                ],
                'recipients' => [self::ROLE_SUBJECT, self::ROLE_EXECUTIVES],
            ],
            'group_order.purchased' => [
                'label'      => __('Group order purchased (storefront)'),
                'model'      => 'StoreGroupOrderUserItems',
                'tokens'     => [
                    'user.first_name' => __('Buyer\'s first name'),
                    'order.items'     => __('Ordered items (HTML table)'),
                    'order.total'     => __('Order total (formatted)'),
                ],
                'recipients' => [self::ROLE_SUBJECT, self::ROLE_EXECUTIVES],
            ],
            'group_order.pickup_ready' => [
                'label'      => __('Group order ready for pickup'),
                'model'      => 'StoreGroupOrderUserItems',
                'tokens'     => [
                    'user.first_name' => __('Member\'s first name'),
                    'context.name'    => __('Meet/season context, e.g. " for Spring Meet" (may be empty)'),
                    'order.items'     => __('The member\'s ordered items ready for pickup (HTML table)'),
                ],
                'recipients' => [self::ROLE_SUBJECT],
            ],
            'user.registered' => [
                'label'      => __('New user registered'),
                'model'      => 'Users',
                'tokens'     => [
                    'user.first_name'   => __('New user\'s first name'),
                    'user.last_name'    => __('New user\'s last name'),
                    'user.email'        => __('New user\'s email address'),
                    'user.username'     => __('New user\'s username'),
                    'registration.cta'  => __('Season registration call-to-action — "register now" button or "check back later" (HTML)'),
                ],
                'recipients' => [self::ROLE_SUBJECT, self::ROLE_EXECUTIVES],
            ],
            /*
             * Registered, confirmed their address, and then stopped on the profile form.
             *
             * Sent by hand from the card on the admin screens rather than on a timer, because the
             * person on the other end has done nothing wrong and an automatic sequence chasing them
             * would read as one. A registrar looks at the list, recognises a name, and decides.
             *
             * `user.first_name` is very often empty here -- not finishing the form is the whole
             * reason they are on the list -- so EmailTokenBuilder::user() falls back to the
             * username, and the shipped wording does not lean on a name.
             */
            'user.profile_stalled' => [
                'label'      => __('Registration left unfinished'),
                'model'      => 'Users',
                'tokens'     => [
                    'user.first_name' => __('Member\'s first name, or their username when they never gave one'),
                    'user.email'      => __('Member\'s email address'),
                    'user.username'   => __('Member\'s username'),
                    'profile.url'     => __('Link straight back to the form they left'),
                ],
                'recipients' => [self::ROLE_SUBJECT],
            ],
            'coach_payouts.invited' => [
                'label'      => __('Coach invited to be paid to their bank account'),
                'model'      => 'Users',
                'tokens'     => [
                    'user.first_name'   => __('Coach\'s first name'),
                    'payouts.setup_url' => __('Link to the page where the coach sets it up, once signed in'),
                ],
                'recipients' => [self::ROLE_SUBJECT],
            ],
            'club_executive.assigned' => [
                'label'      => __('Executive assigned to a season'),
                'model'      => 'ClubExecutives',
                'tokens'     => [
                    'user.first_name' => __('Executive\'s first name'),
                    'season.name'     => __('Season name'),
                    'role.name'       => __('Executive role name (e.g. President)'),
                ],
                'recipients' => [self::ROLE_SUBJECT, self::ROLE_EXECUTIVES],
            ],
            'club_executive.requested' => [
                'label' => __('Change to the executives asked for'),
                'model' => 'ClubExecutiveRequests',
                'tokens' => [
                    'requester.name' => __('Name of the executive who asked'),
                    'season.name' => __('Season name'),
                    'request.changes' => __('Everything that waits for that season (HTML list)'),
                    'request.url' => __('Link to the page where a superuser decides'),
                ],
                'recipients' => [self::ROLE_SUPERUSERS],
            ],
            'club_executive.decided' => [
                'label' => __('Change to the executives decided'),
                'model' => 'ClubExecutiveRequests',
                'tokens' => [
                    'requester.name' => __('Name of the executive who asked'),
                    'season.name' => __('Season name'),
                    'request.what' => __('What was asked for'),
                    'request.outcome' => __('Approved or refused'),
                ],
                'recipients' => [self::ROLE_SUBJECT],
            ],
            'club_coach.assigned' => [
                'label'      => __('Coach assigned to a season'),
                'model'      => 'ClubCoaches',
                'tokens'     => [
                    'user.first_name' => __('Coach\'s first name'),
                    'season.name'     => __('Season name'),
                    'role.name'       => __('Coaching role name'),
                ],
                'recipients' => [self::ROLE_SUBJECT, self::ROLE_EXECUTIVES],
            ],
        ];
    }

    public static function has(string $eventKey): bool
    {
        return array_key_exists($eventKey, self::all());
    }

    /**
     * @return array{label:string, model:string, tokens:array<string,string>, recipients:array<int,string>}|null
     */
    public static function get(string $eventKey): ?array
    {
        return self::all()[$eventKey] ?? null;
    }

    /** All recipient roles that exist. */
    public static function roles(): array
    {
        return [self::ROLE_ACTOR, self::ROLE_SUBJECT, self::ROLE_EXECUTIVES, self::ROLE_COACHES, self::ROLE_SUPERUSERS];
    }
}
