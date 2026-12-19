<?php
/**
 * The help topics, in reading order.
 *
 * Each key is a directory under `resources/help/`, holding one Markdown file per language plus an
 * optional `figures/` directory. The **title is not here** — it is the first heading of the
 * localised file, so translating a topic translates its title in the same edit.
 *
 * `audience` decides who sees the topic at all, and is checked again before the page renders:
 *
 *   everyone   any signed-in member
 *   coach      anyone coaching this season, plus the club executives and administrators
 *   executive  club executives and administrators — the people the admin panel is for
 *
 * An audience this file spells wrong is read as `executive`, the narrowest. A typo should hide a
 * topic from people, never show one to everybody.
 *
 * `section` groups the topics on the index and decides what "Related" offers at the foot of a
 * page. It is written here as plain English and translated where it is displayed — **not** with
 * `__()` in this file. This file is `require`d once per process and its return value is cached, so
 * a `__()` here would be resolved against whichever request happened to load it first and then
 * serve that language to everybody. Keep the sections few, and keep them in the catalogue.
 *
 * A topic listed here with no directory is skipped rather than shown as a dead link, which is what
 * lets a topic be planned here before it is written.
 */

return [
    // Written for whoever wires up the deployment rather than for a reader of the site, but the
    // page it describes is the triage audience's, so this follows it.
    'feedback-api' => [
        'audience' => 'executive',
        'icon' => 'bi-robot',
        'section' => 'Using this site',
        'position' => 6,
    ],
    'reporting-a-problem' => [
        'audience' => 'everyone',
        'icon' => 'bi-chat-left-dots',
        'section' => 'Using this site',
        'position' => 5,
    ],
    'two-factor-authentication' => [
        'audience' => 'everyone',
        'icon' => 'bi-shield-lock',
        'section' => 'Using this site',
        'position' => 6,
    ],
    'coaching-dashboard' => [
        'audience' => 'coach',
        'icon' => 'bi-stopwatch',
        'section' => 'Running practices',
        'position' => 8,
    ],
    'attendance-lanes' => [
        'audience' => 'coach',
        'icon' => 'bi-clipboard-check',
        'section' => 'Running practices',
        'position' => 10,
    ],
    // Everyone, because registered swimmers use the stopwatch too: a coach hands it round and they
    // time each other.
    'stopwatch' => [
        'audience' => 'everyone',
        'icon' => 'bi-stopwatch',
        'section' => 'Running practices',
        'position' => 15,
    ],
    'entering-practice-times' => [
        'audience' => 'coach',
        'icon' => 'bi-pencil-square',
        'section' => 'Running practices',
        'position' => 16,
    ],
    'assigning-coaches' => [
        'audience' => 'executive',
        'icon' => 'bi-person-badge',
        'section' => 'Running practices',
        'position' => 20,
    ],
    'managing-accounts' => [
        'audience' => 'executive',
        'icon' => 'bi-person-gear',
        'section' => 'Running the club',
        'position' => 64,
    ],
    'sign-ups-and-bots' => [
        'audience' => 'executive',
        'icon' => 'bi-shield-exclamation',
        'section' => 'Running the club',
        'position' => 65,
    ],
    'triaging-feedback' => [
        'audience' => 'executive',
        'icon' => 'bi-inbox',
        'section' => 'Running the club',
        'position' => 66,
    ],
    'theming-the-site' => [
        'audience' => 'executive',
        'icon' => 'bi-palette',
        'section' => 'Running the club',
        'position' => 58,
    ],
    'pages-and-menu' => [
        'audience' => 'executive',
        'icon' => 'bi-file-earmark-richtext',
        'section' => 'Running the club',
        'position' => 52,
    ],
    'front-page-widgets' => [
        'audience' => 'executive',
        'icon' => 'bi-images',
        'section' => 'Running the club',
        'position' => 54,
    ],
    'tokens-and-media' => [
        'audience' => 'executive',
        'icon' => 'bi-braces',
        'section' => 'Running the club',
        'position' => 56,
    ],
    'site-settings' => [
        'audience' => 'executive',
        'icon' => 'bi-sliders',
        'section' => 'Running the club',
        'position' => 60,
    ],
    // Never a 'requires': it explains how to connect a model, so it must show before one is
    // (audit_help checks).
    'ai-assistance' => [
        'audience' => 'executive',
        'icon' => 'bi-stars',
        'section' => 'Running the club',
        'position' => 61,
    ],
    // Only once a model is connected for translation: until then there are no buttons to explain.
    'translating-with-ai' => [
        'audience' => 'executive',
        'icon' => 'bi-translate',
        'section' => 'Running the club',
        'position' => 61,
        'requires' => 'ai:translation',
    ],
    // Only once a model is connected for the assistant: until then there is no panel.
    'ai-assistant' => [
        'audience' => 'coach',
        'icon' => 'bi-chat-dots',
        'section' => 'Running the club',
        'position' => 61,
        'requires' => 'ai:assistant',
    ],
    'backups-and-tools' => [
        'audience' => 'executive',
        'icon' => 'bi-shield-check',
        'section' => 'Running the club',
        'position' => 62,
    ],
    'setting-up-a-season' => [
        'audience' => 'executive',
        'icon' => 'bi-calendar-plus',
        'section' => 'Running the club',
        'position' => 22,
    ],
    'season-manager-tour' => [
        'audience' => 'executive',
        'icon' => 'bi-speedometer2',
        'section' => 'Running the club',
        'position' => 25,
    ],
    'email-templates' => [
        'audience' => 'executive',
        'icon' => 'bi-file-earmark-text',
        'section' => 'Running the club',
        'position' => 26,
    ],
    'automatic-emails' => [
        'audience' => 'executive',
        'icon' => 'bi-send-check',
        'section' => 'Running the club',
        'position' => 27,
    ],
    'sending-a-newsletter' => [
        'audience' => 'executive',
        'icon' => 'bi-envelope-paper',
        'section' => 'Running the club',
        'position' => 28,
    ],
    'announcing-club-events' => [
        'audience' => 'executive',
        'icon' => 'bi-calendar-event',
        'section' => 'Running the club',
        'position' => 29,
    ],
    'season-finances' => [
        'audience' => 'executive',
        'icon' => 'bi-cash-stack',
        'section' => 'Running the club',
        'position' => 30,
    ],
    'refunds-and-rebates' => [
        'audience' => 'executive',
        'icon' => 'bi-arrow-counterclockwise',
        'section' => 'Running the club',
        'position' => 32,
    ],
    'reading-a-payment' => [
        'audience' => 'executive',
        'icon' => 'bi-receipt',
        'section' => 'Running the club',
        'position' => 34,
    ],
    'paying-coaches' => [
        'audience' => 'executive',
        'icon' => 'bi-cash-coin',
        'section' => 'Running the club',
        'position' => 36,
    ],
    'new-meet-wizard' => [
        'audience' => 'executive',
        'icon' => 'bi-trophy',
        'section' => 'Running meets',
        'position' => 45,
    ],
    'running-a-meet' => [
        'audience' => 'executive',
        'icon' => 'bi-list-check',
        'section' => 'Running meets',
        'position' => 46,
    ],
    'meet-building-blocks' => [
        'audience' => 'executive',
        'icon' => 'bi-diagram-3',
        'section' => 'Running meets',
        'position' => 47,
    ],
    'meet-entry-files' => [
        'audience' => 'executive',
        'icon' => 'bi-file-earmark-arrow-up',
        'section' => 'Running meets',
        'position' => 48,
    ],
    'swim-time-services' => [
        'audience' => 'executive',
        'icon' => 'bi-cloud-download',
        'section' => 'Running meets',
        'position' => 48,
    ],
    'managing-the-store' => [
        'audience' => 'executive',
        'icon' => 'bi-shop',
        'section' => 'Running the store',
        'position' => 50,
    ],
    'committees-and-awards' => [
        'audience' => 'executive',
        'icon' => 'bi-people',
        'section' => 'Running the club',
        'position' => 38,
    ],
    'club-property-and-records' => [
        'audience' => 'executive',
        'icon' => 'bi-geo-alt',
        'section' => 'Running the club',
        'position' => 39,
    ],
    'governing-body-registrations' => [
        'audience' => 'executive',
        'icon' => 'bi-building-check',
        'section' => 'Running the club',
        'position' => 40,
    ],
    'change-history' => [
        'audience' => 'executive',
        'icon' => 'bi-clock-history',
        'section' => 'Running the club',
        'position' => 63,
    ],
];
