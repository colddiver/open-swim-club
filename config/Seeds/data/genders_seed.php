<?php
/**
 * Seed data for the genders table.
 *
 * Columns:
 *   applies_to_individuals — Show in individual swimmer / user dropdowns
 *   applies_to_events      — Show in meet event dropdowns
 *   {locale}_name          — Translated display name
 *   {locale}_acronym       — Translated one-letter abbreviation (M/F/X/O)
 *                            Sports acronyms are internationally recognised;
 *                            non-English locales fall back to the English value.
 *
 */
return [
    [
        'id'                     => 1,
        'applies_to_individuals' => true,
        'applies_to_events'      => true,
        'en_name'    => 'Male',
        'fr_name'    => 'Masculin',
        'es_name'    => 'Masculino',
        'de_name'    => 'Männlich',
        'pt_name'    => 'Masculino',
        'nl_name'    => 'Man',
        'it_name'    => 'Maschio',
        'en_acronym' => 'M',
    ],
    [
        'id'                     => 2,
        'applies_to_individuals' => true,
        'applies_to_events'      => true,
        'en_name'    => 'Female',
        'fr_name'    => 'Féminin',
        'es_name'    => 'Femenino',
        'de_name'    => 'Weiblich',
        'pt_name'    => 'Feminino',
        'nl_name'    => 'Vrouw',
        'it_name'    => 'Femmina',
        'en_acronym' => 'F',
    ],
    [
        'id'                     => 3,
        'applies_to_individuals' => false,
        'applies_to_events'      => true,
        'en_name'    => 'Mixed',
        'fr_name'    => 'Mixte',
        'es_name'    => 'Mixto',
        'de_name'    => 'Gemischt',
        'pt_name'    => 'Misto',
        'nl_name'    => 'Gemengd',
        'it_name'    => 'Misto',
        'en_acronym' => 'X',
    ],
];
