<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link      https://cakephp.org CakePHP(tm) Project
 * @since     3.0.0
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Utility\Security;
use Migrations\TestSuite\Migrator;

/**
 * Test runner bootstrap.
 *
 * Add additional configuration/setup your application needs when running
 * unit tests in this file.
 */
require dirname(__DIR__) . '/vendor/autoload.php';

/*
 * Set before the application's own bootstrap, which is what reads it: with this on, config/bootstrap
 * skips registering CakePHP's ErrorTrap so PHPUnit keeps its own error handler. Warnings, notices
 * and deprecations then reach the gates in phpunit.xml.dist instead of being swallowed. An env var
 * rather than a Configure value, because Configure is not populated yet at that point.
 */
putenv('APP_TEST_RUNNER=1');
$_ENV['APP_TEST_RUNNER'] = '1';
$_SERVER['APP_TEST_RUNNER'] = '1';

require dirname(__DIR__) . '/config/bootstrap.php';

if (empty($_SERVER['HTTP_HOST']) && !Configure::read('App.fullBaseUrl')) {
    Configure::write('App.fullBaseUrl', 'http://localhost');
}

// DebugKit skips settings these connection config if PHP SAPI is CLI / PHPDBG.
// But since PagesControllerTest is run with debug enabled and DebugKit is loaded
// in application, without setting up these config DebugKit errors out.
ConnectionManager::setConfig('test_debug_kit', [
    'className' => 'Cake\Database\Connection',
    'driver' => 'Cake\Database\Driver\Sqlite',
    'database' => TMP . 'debug_kit.sqlite',
    'encoding' => 'utf8',
    'cacheMetadata' => true,
    'quoteIdentifiers' => false,
]);

ConnectionManager::alias('test_debug_kit', 'debug_kit');

// Fixate sessionid early on, as php7.2+
// does not allow the sessionid to be set after stdout
// has been written to.
session_id('cli');

// Use migrations to build test database schema.
//
// Will rebuild the database if the migration state differs
// from the migration history in files.
//
// If you are not using CakePHP's migrations you can
// hook into your migration tool of choice here or
// load schema from a SQL dump file with
// use Cake\TestSuite\Fixture\SchemaLoader;
// (new SchemaLoader())->loadSqlFiles('./tests/schema.sql', 'test');
/*
 * The application's migrations, and those of each plugin that has some: Feedback and HereGeocoding.
 *
 * runMany() rather than run(): plugin migrations are a separate scope, so without naming Feedback
 * here its tables are simply absent from the test database and anything touching them fails in a
 * way that looks like a missing table rather than a missing line in this file.
 */
// The change history is off on the command line; the suite is the one CLI that exercises it.
Configure::write('AuditTrail.cli', true);
// Force two-factor on for the suite: config/users.php reads TWO_FACTOR_AUTH from the environment
// on every request, so this must be an env var, not a Configure value (which the per-request
// plugin bootstrap would overwrite). Off in ordinary development; see config/users.php.
putenv('TWO_FACTOR_AUTH=1');
$_ENV['TWO_FACTOR_AUTH'] = '1';
$_SERVER['TWO_FACTOR_AUTH'] = '1';
Configure::write('Media.xAccel', false);
// The password strength policy's breach check calls Have I Been Pwned over the network (audit
// finding F17); the suite must not, so switch it off. The twelve-character minimum still applies.
Configure::write('Users.breachCheck', false);

/*
 * A key the suite can actually encrypt with.
 *
 * Security::encrypt() refuses anything under 32 bytes, and the stored-secret tests (audit finding
 * F15) encrypt for real rather than against a double. Until now they used whatever salt came from
 * however app_local.php was produced: a developer machine has a real one, while CI copies
 * app_local.example.php, whose salt falls back to the literal `__SALT__` when SECURITY_SALT is not
 * set -- eight bytes. Seven tests that pass here died in the Gitea runner on "Invalid key for
 * encrypt()", and a fresh clone would fail the same way.
 *
 * Set unconditionally rather than only when the inherited salt is too short. A suite whose crypto
 * depends on how the local config happened to be generated is the same class of fault, just
 * quieter. This is a test key and announces itself as one; no fixture carries ciphertext, so there
 * is nothing that needs to keep decrypting under an ambient salt.
 */
Security::setSalt('osc-test-suite-salt-not-a-secret-0123456789abcdef');

(new Migrator())->runMany([
    ['connection' => 'test'],
    ['plugin' => 'Feedback', 'connection' => 'test'],
    // Its table comes with the application's baseline; these record themselves as applied.
    ['plugin' => 'HereGeocoding', 'connection' => 'test'],
]);

// A migration that changed a column leaves the old description of its table in the cache.
Cache::clear('_cake_model_');

/*
 * The suite does not file feedback reports.
 *
 * Several tests assert that an action is *refused* -- that is the thing being checked -- and the
 * automatic capture files every one of those as a finding. They cannot reach the database from
 * here, so they fall through to logs/feedback-capture.log, which `bin/cake feedback ingest`
 * replays onto the triage board: ninety-seven passing assertions waiting to be read as bugs.
 *
 * A test that wants the capture turns it back on for itself; FeedbackCaptureTest does exactly that.
 */
Configure::write('Feedback.capture', [
    'crash' => false,
    'blocked_action' => false,
    'broken_link' => false,
    // Nor a long dropdown in a page an integration test happened to render.
    'long_list' => false,
    // Nor a payment webhook a test drove into one of the cases it reports.
    'payment' => false,
]);

/*
 * The health check refreshes Stripe's list of webhook addresses from stripe.com. Not from a test:
 * the suite stays off the network, and StripeWebhookSourcesTest hands refresh() its document.
 */
Configure::write('Stripe.webhookSourcesUrl', false);

/*
 * And it does not announce them either.
 *
 * `config/feedback.php` switches Telegram on from the environment, so a developer who has put a
 * real bot token in their `.env` would have every report the suite files posted into the team chat
 * from a test run -- and reach the public internet to do it. Off here, unconditionally: the tests
 * that exercise the announcement set their own configuration and mock the HTTP client.
 */
Configure::write('Feedback.telegram', null);
