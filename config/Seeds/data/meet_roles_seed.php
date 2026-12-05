<?php
/**
 * Seed data for the meet_roles table.
 *
 * Columns:
 *   is_core_official — true = certified official, false = support/admin/safety role.
 *   number_required  — How many of this role are required.
 *   per_session      — number_required applies per session.
 *   per_pool_lane    — number_required applies per pool lane.
 *   {locale}_name    — Translated role name.
 *
 * Ids are explicit and stable (referenced by meet staffing requirements).
 */
return [
    [
        'id' => 1, 'is_core_official' => false, 'number_required' => 1, 'per_session' => true, 'per_pool_lane' => false,
        'en_name' => 'Safety Marshal',
        'fr_name' => 'Officier de sécurité',
    ],
    [
        'id' => 2, 'is_core_official' => true, 'number_required' => 1, 'per_session' => true, 'per_pool_lane' => false,
        'en_name' => 'Meet Referee',
        'fr_name' => 'Arbitre en chef',
    ],
    [
        'id' => 3, 'is_core_official' => true, 'number_required' => 1, 'per_session' => true, 'per_pool_lane' => false,
        'en_name' => 'Starter',
        'fr_name' => 'Starter',
    ],
    [
        'id' => 4, 'is_core_official' => true, 'number_required' => 2, 'per_session' => true, 'per_pool_lane' => false,
        'en_name' => 'Stroke Judge',
        'fr_name' => 'Juge de nage',
    ],
    [
        'id' => 5, 'is_core_official' => true, 'number_required' => 1, 'per_session' => false, 'per_pool_lane' => true,
        'en_name' => 'Turn Judge',
        'fr_name' => 'Juge de virage',
    ],
    [
        'id' => 6, 'is_core_official' => true, 'number_required' => 1, 'per_session' => true, 'per_pool_lane' => false,
        'en_name' => 'Chief Judge Electronics',
        'fr_name' => 'Juge en chef (électronique)',
    ],
    [
        'id' => 7, 'is_core_official' => false, 'number_required' => 1, 'per_session' => true, 'per_pool_lane' => false,
        'en_name' => 'Desk Administrator / Computer Operator',
        'fr_name' => 'Administrateur de bureau / Opérateur informatique',
    ],
    [
        'id' => 8, 'is_core_official' => true, 'number_required' => 1, 'per_session' => true, 'per_pool_lane' => false,
        'en_name' => 'Chief Timekeeper',
        'fr_name' => 'Chef chronométreur',
    ],
    [
        'id' => 9, 'is_core_official' => true, 'number_required' => 2, 'per_session' => false, 'per_pool_lane' => true,
        'en_name' => 'Timekeeper',
        'fr_name' => 'Chronométreur',
    ],
];
