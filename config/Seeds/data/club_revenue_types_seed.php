<?php
/**
 * Seed data for the club_revenue_types table (fresh installs).
 *
 * Legacy-imported installs already hold these rows. Ids are explicit so both
 * routes agree about which type is which.
 *
 * Note that most of what a club takes in is not typed in against one of these:
 * membership fees, meet entries and store sales all reach the books through the
 * payment ledger. These cover the money that arrives with no transaction behind
 * it -- a sponsor's cheque, a fundraiser's takings.
 *
 * Columns:
 *   id            — explicit, stable primary key.
 *   code          — stable machine identifier (physical, not translated).
 *   {locale}_name — translated display name (→ content_translations).
 */
return [
    ['id' => 1, 'code' => 'fundraising',       'en_name' => 'Fundraising',          'fr_name' => 'Activité de financement'],
    ['id' => 2, 'code' => 'sponsorship',       'en_name' => 'Gift from sponsor',    'fr_name' => 'Cadeau d’un commanditaire'],
    ['id' => 3, 'code' => 'meet_registrations', 'en_name' => 'Meet Registrations',  'fr_name' => 'Inscriptions de compétition'],
    ['id' => 4, 'code' => 'pay_as_you_swim',   'en_name' => 'Pay-as-you-Swim fee',  'fr_name' => 'Frais Pay-as-you-Swim'],
    ['id' => 5, 'code' => 'donation',          'en_name' => 'Donation',             'fr_name' => 'Don'],
];
