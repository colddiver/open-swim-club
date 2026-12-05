<?php
/**
 * Seed data for the club_expense_types table (fresh installs).
 *
 * Legacy-imported installs already hold these rows; the
 * GiveExpenseTypesAStableCode migration backfills their codes instead. Ids are
 * explicit so that both routes end up agreeing about which type is which.
 *
 * `governing_body_fees` is the one the application files by itself: the meet
 * wizard records a hosted meet's sanction fee against it, so it must exist on
 * every install, seeded or imported.
 *
 * Columns:
 *   id            — explicit, stable primary key.
 *   code          — stable machine identifier (physical, not translated).
 *   {locale}_name — translated display name (→ content_translations).
 */
return [
    ['id' => 1,  'code' => 'coach_travel',        'en_name' => 'Coach travel to meets', 'fr_name' => 'Voyage d’entraîneur à une compétition'],
    ['id' => 2,  'code' => 'coach_training',      'en_name' => 'Coach training',        'fr_name' => 'Formation d’entraîneur'],
    ['id' => 3,  'code' => 'awards',              'en_name' => 'Awards',                'fr_name' => 'Prix'],
    ['id' => 4,  'code' => 'merchandise',         'en_name' => 'Club Merchandise',      'fr_name' => 'Marchandises du Club'],
    ['id' => 5,  'code' => 'equipment',           'en_name' => 'Equipment',             'fr_name' => 'Équipement'],
    ['id' => 6,  'code' => 'promotional',         'en_name' => 'Promotional Material',  'fr_name' => 'Matériel de promotion'],
    ['id' => 7,  'code' => 'membership_refund',   'en_name' => 'Membership Refund',     'fr_name' => 'Remboursement d’adhésion'],
    ['id' => 8,  'code' => 'meet_hosting',        'en_name' => 'Meet Hosting',          'fr_name' => 'Frais de compétitions'],
    ['id' => 9,  'code' => 'web_hosting',         'en_name' => 'Web site/hosting',      'fr_name' => 'Site web/hébergement'],
    ['id' => 10, 'code' => 'social',              'en_name' => 'Social activities',     'fr_name' => 'Activités sociales'],
    ['id' => 11, 'code' => 'pool_rental',         'en_name' => 'Pool Rental',           'fr_name' => 'Location de piscine'],
    ['id' => 12, 'code' => 'administrative',      'en_name' => 'Administrative',        'fr_name' => 'Administrative'],
    ['id' => 13, 'code' => 'credits',             'en_name' => 'Credits',               'fr_name' => 'Crédits'],
    ['id' => 14, 'code' => 'coaching_fees',       'en_name' => 'Coaching Fees',         'fr_name' => 'Frais d’entraîneur'],
    ['id' => 15, 'code' => 'governing_body_fees', 'en_name' => 'Governing body fees',   'fr_name' => 'Frais de fédération'],
];
