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
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         0.10.8
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */

/*
 * This file is loaded by your src/Application.php bootstrap method.
 * Feel free to extend/extract parts of the bootstrap process into your own files
 * to suit your needs/preferences.
 */

/*
 * Configure paths required to find CakePHP + general filepath constants
 */
require __DIR__ . DIRECTORY_SEPARATOR . 'paths.php';

/*
 * Bootstrap CakePHP
 * Currently all this does is initialize the router (without loading your routes)
 */
require CORE_PATH . 'config' . DS . 'bootstrap.php';

use App\Model\ColumnLimits;
use App\Model\InstantColumns;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Core\Configure\Engine\PhpConfig;
use Cake\Database\Type\DateTimeType;
use Cake\Database\TypeFactory;
use Cake\Datasource\ConnectionManager;
use Cake\Error\ErrorTrap;
use Cake\Error\ExceptionTrap;
use Cake\Http\ServerRequest;
use Cake\Log\Log;
use Cake\Mailer\Mailer;
use Cake\Mailer\TransportFactory;
use Cake\Routing\Router;
use Cake\Utility\Security;
use function Cake\Core\env;

/*
 * Load global functions for collections, translations, debugging etc.
 */
require CAKE . 'functions.php';

/**
 * Like h(), but first decodes any pre-existing HTML entities.
 *
 * Use in place of h() for entity fields that may contain legacy
 * entity-encoded data (e.g. name stored as "32&#039; LCD TV" in the DB).
 * Safe to use on already-clean data — html_entity_decode is a no-op there.
 */
function hd(mixed $text): string
{
    if ($text === null || $text === '') {
        return '';
    }
    return h(html_entity_decode((string)$text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

/*
 * See https://github.com/josegonzalez/php-dotenv for API details.
 *
 * Uncomment block of code below if you want to use `.env` file during development.
 * You should copy `config/.env.example` to `config/.env` and set/modify the
 * variables as required.
 *
 * The purpose of the .env file is to emulate the presence of the environment
 * variables like they would be present in production.
 *
 * If you use .env files, be careful to not commit them to source control to avoid
 * security risks. See https://github.com/josegonzalez/php-dotenv#general-security-information
 * for more information for recommended practices.
*/
// if (!env('APP_NAME') && file_exists(CONFIG . '.env')) {
//     $dotenv = new \josegonzalez\Dotenv\Loader([CONFIG . '.env']);
//     $dotenv->parse()
//         ->putenv()
//         ->toEnv()
//         ->toServer();
// }

/*
 * Initializes default Config store and loads the main configuration file (app.php)
 *
 * CakePHP contains 2 configuration files after project creation:
 * - `config/app.php` for the default application configuration.
 * - `config/app_local.php` for environment specific configuration.
 */
try {
    Configure::config('default', new PhpConfig());
    Configure::load('app', 'default', false);
} catch (\Exception $e) {
    exit($e->getMessage() . "\n");
}

/*
 * Load an environment local configuration file to provide overrides to your configuration.
 * Notice: For security reasons app_local.php **should not** be included in your git repo.
 */
if (file_exists(CONFIG . 'app_local.php')) {
    Configure::load('app_local', 'default');
}

/*
 * When debug = true the metadata cache should only last for a short time.
 */
if (Configure::read('debug')) {
    Configure::write('Cache._cake_model_.duration', '+2 minutes');
    Configure::write('Cache._cake_translations_.duration', '+2 minutes');
}

/*
 * Set the default server timezone. Using UTC makes time calculations / conversions easier.
 * Check https://php.net/manual/en/timezones.php for list of valid timezone strings.
 */
date_default_timezone_set(Configure::read('App.defaultTimezone'));

/*
 * Configure the mbstring extension to use the correct encoding.
 */
mb_internal_encoding(Configure::read('App.encoding'));

/*
 * Set the default locale. This controls how dates, number and currency is
 * formatted and sets the default language to use for translations.
 */
ini_set('intl.default_locale', Configure::read('App.defaultLocale'));

/*
 * Register application error and exception handlers.
 */
/*
 * The error trap is skipped under the test runner, and that is the whole point of the flag.
 *
 * ErrorTrap installs itself as PHP's error handler and returns true from handleError -- meaning
 * "handled" -- so nothing downstream ever sees a warning, a notice or a deprecation. Under PHPUnit
 * that includes PHPUnit, which has its own handler and the `failOnWarning`, `failOnNotice` and
 * `failOnDeprecation` gates built on it. Those gates were switched on in phpunit.xml.dist and had
 * been quietly doing nothing: CakePHP swallowed the events before they could reach them.
 *
 * Two deprecations were found by hand in one week, both on save paths the suite exercises, and both
 * were sitting in the middle of a green run. Letting PHPUnit own the handler is what turns them
 * red. Deprecations are worth catching early because they are a deadline: what warns in 5.x is
 * removed in 6.0.
 *
 * ExceptionTrap stays registered either way -- it is what renders an uncaught exception, and tests
 * that assert on error pages rely on it.
 */
if (!env('APP_TEST_RUNNER')) {
    (new ErrorTrap(Configure::read('Error')))->register();
}
(new ExceptionTrap(Configure::read('Error')))->register();

/*
 * CLI/Command specific configuration.
 */
if (PHP_SAPI === 'cli') {
    // Set the fullBaseUrl to allow URLs to be generated in commands.
    // This is useful when sending email from commands.
    // Configure::write('App.fullBaseUrl', php_uname('n'));

    // Set logs to different files so they don't have permission conflicts.
    if (Configure::check('Log.debug')) {
        Configure::write('Log.debug.file', 'cli-debug');
    }
    if (Configure::check('Log.error')) {
        Configure::write('Log.error.file', 'cli-error');
    }
}

/*
 * Set the full base URL.
 * This URL is used as the base of all absolute links.
 * Can be very useful for CLI/Commandline applications.
 */
$fullBaseUrl = Configure::read('App.fullBaseUrl');
if (!$fullBaseUrl) {
    /*
     * When using proxies or load balancers, SSL/TLS connections might
     * get terminated before reaching the server. If you trust the proxy,
     * you can enable `$trustProxy` to rely on the `X-Forwarded-Proto`
     * header to determine whether to generate URLs using `https`.
     *
     * See also https://book.cakephp.org/5/en/controllers/request-response.html#trusting-proxy-headers
     */
    $trustProxy = false;

    $s = null;
    if (env('HTTPS') || ($trustProxy && env('HTTP_X_FORWARDED_PROTO') === 'https')) {
        $s = 's';
    }

    $httpHost = env('HTTP_HOST');
    if ($httpHost) {
        $fullBaseUrl = 'http' . $s . '://' . $httpHost;
    }
    unset($httpHost, $s);
}
if ($fullBaseUrl) {
    Router::fullBaseUrl($fullBaseUrl);
}
unset($fullBaseUrl);

/*
 * Apply the loaded configuration settings to their respective systems.
 * This will also remove the loaded config data from memory.
 */
Cache::setConfig(Configure::consume('Cache'));
ConnectionManager::setConfig(Configure::consume('Datasources'));
TransportFactory::setConfig(Configure::consume('EmailTransport'));
Mailer::setConfig(Configure::consume('Email'));
Log::setConfig(Configure::consume('Log'));
Security::setSalt(Configure::consume('Security.salt'));

/*
 * ── Showing times in the club's own timezone ─────────────────────────────────
 *
 * Site Settings has always held a timezone and nothing displayed in it. Every timestamp on every
 * screen -- and in the Feedback plugin, which is where it was finally noticed -- rendered in UTC,
 * so a report filed at 9:23 in the evening read as 12:23 the next morning.
 *
 * The obvious fix is wrong, and expensively so: this database holds two different kinds of
 * datetime and only one of them may be converted.
 *
 *   **Instants.** `created`, `modified` and their kin are written by the application at the moment
 *   something happened, in the server's timezone, which is UTC. These want converting for display.
 *
 *   **Wall-clock times.** A meet's `start_datetime` reads `09:00:00` because somebody typed nine in
 *   the morning. It is not an instant in UTC and never was. Converting it would move every meet in
 *   the club's history three hours earlier.
 *
 * So the conversion is applied by column rather than to the type as a whole. `created` and
 * `modified` -- 199 of the 237 datetime columns, and uniformly instants because the Timestamp
 * behaviour writes them -- are read as UTC and handed back in the club's timezone. Everything else
 * keeps the behaviour it has always had: read and written exactly as typed.
 *
 * Order matters. `DateTimeType` captures the timezone it converts *to* when it is constructed, so
 * PHP's default has to be the club's before the type is built.
 */
$clubTimezone = 'UTC';
if (env('APP_TEST_RUNNER')) {
    // The test suite runs in one fixed zone rather than whatever the machine's database says --
    // Halifax on a developer's box with the reference data, UTC in an empty CI database -- so a
    // test means the same everywhere. Not UTC on purpose: that is the zone in which mistaking an
    // instant for a wall-clock time, or the database's NOW() for the club's, cannot show.
    $clubTimezone = 'America/Halifax';
} else {
    try {
        // Raw, and it has to be. Reading this through the ORM would describe site_settings and build
        // its column types -- DateTimeType among them, which would capture PHP's timezone as it is now,
        // still UTC, and keep it for every datetime the request reads. Nor would the instant-column
        // listener below be registered yet. One string from one row needs neither.
        $configured = ConnectionManager::get('default')
            ->execute('SELECT setting_value FROM site_settings WHERE setting_key = ?', ['timezone'])
            ->fetch('assoc')['setting_value'] ?? null;

        if (is_string($configured) && $configured !== '') {
            // Rejected rather than trusted: an unknown name here would throw on every request.
            new DateTimeZone($configured);
            $clubTimezone = $configured;
        }
    } catch (Throwable) {
        // No database yet -- installing, or running migrations against an empty schema. UTC is the
        // same answer this application gave before any of this existed.
    }
}

date_default_timezone_set($clubTimezone);
Configure::write('App.clubTimezone', $clubTimezone);

TypeFactory::map('datetimeutc', DateTimeType::class);
TypeFactory::build('datetimeutc')->setDatabaseTimezone('UTC');

// Which datetime columns are instants (stored UTC) rather than wall-clock: see InstantColumns.
InstantColumns::install();

// What a column cannot hold is an error on its field, for every table.
ColumnLimits::install();

/*
 * ── Feedback plugin ──────────────────────────────────────────────────────────
 *
 * Everything the plugin needs to know about *this* application. The plugin never
 * references App\, so all of it arrives through Configure — see plugins/Feedback/README.md.
 *
 * This runs before the plugin bootstraps, and the plugin merges its defaults
 * underneath what is set here, so anything left out simply keeps its default.
 */
require CONFIG . 'feedback.php';

/*
 * Setup detectors for mobile and tablet.
 * If you don't use these checks you can safely remove this code
 * and the mobiledetect package from composer.json.
 */
ServerRequest::addDetector('mobile', function ($request) {
    $detector = new \Detection\MobileDetect();

    return $detector->isMobile();
});
ServerRequest::addDetector('tablet', function ($request) {
    $detector = new \Detection\MobileDetect();

    return $detector->isTablet();
});

/*
 * You can enable default locale format parsing by adding calls
 * to `useLocaleParser()`. This enables the automatic conversion of
 * locale specific date formats when processing request data. For details see
 * @link https://book.cakephp.org/5/en/core-libraries/internationalization-and-localization.html#parsing-localized-datetime-data
 */
// \Cake\Database\TypeFactory::build('time')->useLocaleParser();
// \Cake\Database\TypeFactory::build('date')->useLocaleParser();
// \Cake\Database\TypeFactory::build('datetime')->useLocaleParser();
// \Cake\Database\TypeFactory::build('timestamp')->useLocaleParser();
// \Cake\Database\TypeFactory::build('datetimefractional')->useLocaleParser();
// \Cake\Database\TypeFactory::build('timestampfractional')->useLocaleParser();
// \Cake\Database\TypeFactory::build('datetimetimezone')->useLocaleParser();
// \Cake\Database\TypeFactory::build('timestamptimezone')->useLocaleParser();

/*
 * Custom Inflector rules, can be set to correctly pluralize or singularize
 * table, model, controller names or whatever other string is passed to the
 * inflection functions.
 */
// \Cake\Utility\Inflector::rules('plural', ['/^(inflect)or$/i' => '\1ables']);
// \Cake\Utility\Inflector::rules('irregular', ['red' => 'redlings']);
// \Cake\Utility\Inflector::rules('uninflected', ['dontinflectme']);

// set a custom date and time format
// see https://book.cakephp.org/5/en/core-libraries/time.html#setting-the-default-locale-and-format-string
// and https://unicode-org.github.io/icu/userguide/format_parse/datetime/#datetime-format-syntax
// \Cake\I18n\Date::setToStringFormat('dd.MM.yyyy');
// \Cake\I18n\Time::setToStringFormat('dd.MM.yyyy HH:mm');
