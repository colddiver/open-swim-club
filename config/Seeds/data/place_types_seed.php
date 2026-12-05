<?php
/**
 * Seed data for the place_types table.
 *
 * Columns:
 *   {locale}_name   — Translated display name for the place type.
 *   is_system_type  — Built-in types that admins cannot delete.
 */
return [
    [
        'id'             => 1,
        'en_name'        => 'Pool',
        'fr_name'        => 'Piscine',
        'is_system_type' => true,
    ],
    [
        'id'             => 2,
        'en_name'        => 'Open Water',
        'fr_name'        => 'Eau libre',
        'is_system_type' => true,
    ],
    [
        'id'             => 3,
        'en_name'        => 'Dry Land',
        'fr_name'        => 'Hors de l\'eau',
        'is_system_type' => true,
    ],
];
