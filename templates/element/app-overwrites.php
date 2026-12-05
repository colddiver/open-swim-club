<?php
use Cake\Core\Configure;
use Cake\Utility\Inflector;
?>

<?php
/*
 * App-level dynamic theme blocks.
 *
 * This element sets CakePHP view blocks that require server-side PHP logic
 * (authentication state, database queries, etc.) and therefore cannot be stored
 * as plain HTML in the theme_blocks database table.
 *
 * Static/editable blocks (site title, footer, search widget, left menu) are
 * managed via the theme_blocks table and the /settings dashboard.
 *
 * Blocks defined here override any same-named blocks loaded from the database.
 */

