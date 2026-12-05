<?php
/**
 * Seed data for the widget_types table.
 *
 * The slug is used as a stable identifier by widget_templates_seed.php
 * and by WidgetsController when generating widget HTML.
 */
return [
    ['name' => 'Jumbotron',   'slug' => 'jumbotron'],
    ['name' => 'Carousel',    'slug' => 'carousel'],
    ['name' => 'Custom HTML', 'slug' => 'custom'],
];
