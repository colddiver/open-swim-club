<?php
/**
 * Seed data for the swim_strokes table.
 *
 * Columns:
 *   code              — Non-translated stroke code (FR, BK, BR, FL, IM, MR).
 *   {locale}_name     — Translated stroke name.
 *   {locale}_acronym  — Translated stroke acronym.
 *
 * Ids are explicit and referenced by swim_event_definitions.swim_stroke_id.
 */
return [
    [
        'id' => 1, 'code' => 'FR',
        'en_name' => 'Freestyle',          'fr_name' => 'Nage libre',
        'en_acronym' => 'FR',              'fr_acronym' => 'NL',
    ],
    [
        'id' => 2, 'code' => 'BK',
        'en_name' => 'Backstroke',         'fr_name' => 'Dos crawlé',
        'en_acronym' => 'BK',              'fr_acronym' => 'DO',
    ],
    [
        'id' => 3, 'code' => 'BR',
        'en_name' => 'Breaststroke',       'fr_name' => 'Brasse',
        'en_acronym' => 'BR',              'fr_acronym' => 'BR',
    ],
    [
        'id' => 4, 'code' => 'FL',
        'en_name' => 'Butterfly',          'fr_name' => 'Papillon',
        'en_acronym' => 'FL',              'fr_acronym' => 'PA',
    ],
    [
        'id' => 5, 'code' => 'IM',
        'en_name' => 'Individual Medley',  'fr_name' => 'Quatre nages',
        'en_acronym' => 'IM',              'fr_acronym' => 'QN',
    ],
    [
        'id' => 6, 'code' => 'MR',
        'en_name' => 'Medley Relay',       'fr_name' => 'Relais quatre nages',
        'en_acronym' => 'MR',              'fr_acronym' => 'RQ',
    ],
];
