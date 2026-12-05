<?php
/**
 * Seed data for the payment_refund_reasons table (fresh installs).
 *
 * Every refund the club issues names one of these, and the application picks
 * three of them by code without being asked: `requested_by_customer` for a
 * refund started from a store order, `membership_cancelled` when a cancellation
 * settles money, `overpayment` when a member paid more than the balance. A
 * fresh install without them records refunds with no reason at all.
 *
 * Columns:
 *   id            — explicit, stable primary key.
 *   code          — stable machine identifier (physical, not translated).
 *   {locale}_name — translated display name (→ content_translations).
 */
return [
    ['id' => 1, 'code' => 'requested_by_customer', 'en_name' => 'Requested by the member', 'fr_name' => 'Demandé par le membre'],
    ['id' => 2, 'code' => 'membership_cancelled',  'en_name' => 'Membership cancelled',    'fr_name' => 'Adhésion annulée'],
    ['id' => 3, 'code' => 'overpayment',           'en_name' => 'Overpayment corrected',   'fr_name' => 'Trop-perçu corrigé'],
    ['id' => 4, 'code' => 'duplicate',             'en_name' => 'Duplicate charge',        'fr_name' => 'Transaction en double'],
    ['id' => 5, 'code' => 'fraudulent',            'en_name' => 'Fraudulent charge',       'fr_name' => 'Transaction frauduleuse'],
    ['id' => 6, 'code' => 'volunteer',             'en_name' => 'Volunteer contribution',  'fr_name' => 'Contribution bénévole'],
    ['id' => 7, 'code' => 'club_decision',         'en_name' => 'Club decision',           'fr_name' => 'Décision du club'],
    // Never sent to the provider: this one records a refund the provider made without us.
    ['id' => 8, 'code' => 'refunded_at_provider',  'en_name' => 'Refunded outside the site', 'fr_name' => 'Remboursé hors du site'],
    // Not a refund the club chose to make: the cardholder's bank took the money back.
    ['id' => 9, 'code' => 'charged_back',          'en_name' => 'Charged back by the bank',  'fr_name' => 'Rétrofacturé par la banque'],
];
