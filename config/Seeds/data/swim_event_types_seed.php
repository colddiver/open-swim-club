<?php
/**
 * Seed data for the swim_event_types table.
 *
 * Columns:
 *   {locale}_name — Translated event-type name.
 *
 * Ids are explicit and referenced by swim_event_definitions.swim_event_type_id.
 */
return [
    [
        'id' => 1,
        'en_name' => 'Pool',       'fr_name' => 'Piscine',
    ],
    [
        'id' => 2,
        'en_name' => 'Open Water', 'fr_name' => 'Eau libre',
    ],
];
