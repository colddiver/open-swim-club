<?php
/**
 * Seed data for the club_fee_types table (fresh installs).
 *
 * What a governing body charges the club for, one row per kind. A season's
 * finance tab reads these by `applies_to` to work out what is owed per swimmer,
 * per coach, and once a year for the club itself; the fee schedules attached to
 * a governing-body year carry the amounts.
 *
 * Columns:
 *   id                    — explicit, stable primary key.
 *   code                  — stable machine identifier.
 *   applies_to            — 'club' | 'coach' | 'swimmer'; what the fee counts.
 *   is_governing_body_fee — whether the club owes it onward to its governing body.
 */
return [
    ['id' => 1, 'code' => 'club_registration_fee',    'applies_to' => 'club',    'is_governing_body_fee' => true],
    ['id' => 2, 'code' => 'coach_registration_fee',   'applies_to' => 'coach',   'is_governing_body_fee' => true],
    ['id' => 3, 'code' => 'swimmer_registration_fee', 'applies_to' => 'swimmer', 'is_governing_body_fee' => true],
];
