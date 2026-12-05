<?php
/**
 * Seed data for season_rebate_rules — eligibility criteria that qualify a
 * membership for a rebate type.
 *
 * Only criteria the table can express are seeded. The `family` rebate maps to
 * `min_family_members`; date-based (mid-season join/cancel) and role-based
 * (executive) rebates have no corresponding columns and stay admin-applied.
 *
 * `season_id` is null → a global default rule that applies to every season
 * until a club overrides it per-season.
 *
 * rebate_type_code is resolved to season_rebate_type_id at seed time.
 */
return [
    [
        'rebate_type_code'        => 'family',
        'season_id'               => null,
        'min_family_members'      => 2,
        'min_age'                 => null,
        'max_age'                 => null,
        'requires_student_status' => null,
        'requires_senior_status'  => null,
    ],
];
