<?php
/**
 * Seed data for the site's main navigation menu.
 *
 * The public layout falls back to a hardcoded list of links when no menu with
 * the handle "main" exists, and nothing ever created that menu — no seed, no
 * setup step, no admin screen — so the navigation looked editable but was not.
 * These rows are that fallback, made real: seeding them leaves the navigation
 * bar exactly as it appears and gives the club something it can actually edit.
 *
 * Keep in step with the fallback list in templates/layout/default.php.
 *
 * Columns:
 *   handle  — what AppController looks the menu up by. "main" drives the public
 *             navigation bar; nothing else reads any other handle today.
 *   label   — admin-facing name, not shown to visitors.
 *   items   — top-level links, in order. url is a plain path; labels are
 *             translated (EAV) and so are given per locale.
 */

return [
    'handle' => 'main',
    'label'  => 'Main navigation',
    'items'  => [
        ['url' => '/',             'en_label' => 'Home',         'fr_label' => 'Accueil'],
        ['url' => '/meets',        'en_label' => 'Meets',        'fr_label' => 'Compétitions'],
        ['url' => '/news',         'en_label' => 'News',         'fr_label' => 'Nouvelles'],
        ['url' => '/workouts',     'en_label' => 'Workouts',     'fr_label' => 'Entraînements'],
        ['url' => '/events',       'en_label' => 'Events',       'fr_label' => 'Événements'],
        ['url' => '/coaches',      'en_label' => 'Coaches',      'fr_label' => 'Entraîneurs'],
        ['url' => '/seasons',      'en_label' => 'Seasons',      'fr_label' => 'Saisons'],
        ['url' => '/store',        'en_label' => 'Store',        'fr_label' => 'Boutique'],
        ['url' => '/club-records', 'en_label' => 'Club Records', 'fr_label' => 'Records du club'],
    ],
];
