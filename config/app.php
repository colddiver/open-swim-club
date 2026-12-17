<?php

use App\Error\UnknownPageException;
use Cake\Cache\Engine\FileEngine;
use Cake\Database\Connection;
use Cake\Database\Driver\Mysql;
use Cake\Log\Engine\FileLog;
use Cake\Mailer\Transport\MailTransport;
use Pdo\Mysql as PdoMysql;
use function Cake\Core\env;

return [
    /*
     * Debug Level:
     *
     * Production Mode:
     * false: No error messages, errors, or warnings shown.
     *
     * Development Mode:
     * true: Errors and warnings shown.
     */
    'debug' => filter_var(env('DEBUG', false), FILTER_VALIDATE_BOOLEAN),

    /*
     * Configure basic information about the application.
     *
     * - namespace - The namespace to find app classes under.
     * - defaultLocale - The default locale for translation, formatting currencies and numbers, date and time.
     * - encoding - The encoding used for HTML + database connections.
     * - base - The base directory the app resides in. If false this
     *   will be auto-detected.
     * - dir - Name of app directory.
     * - webroot - The webroot directory.
     * - wwwRoot - The file path to webroot.
     * - baseUrl - To configure CakePHP to *not* use mod_rewrite and to
     *   use CakePHP pretty URLs, remove these .htaccess
     *   files:
     *      /.htaccess
     *      /webroot/.htaccess
     *   And uncomment the baseUrl key below.
     * - fullBaseUrl - A base URL to use for absolute links. When set to false (default)
     *   CakePHP generates required value based on `HTTP_HOST` environment variable.
     *   However, you can define it manually to optimize performance or if you
     *   are concerned about people manipulating the `Host` header.
     * - imageBaseUrl - Web path to the public images/ directory under webroot.
     * - cssBaseUrl - Web path to the public css/ directory under webroot.
     * - jsBaseUrl - Web path to the public js/ directory under webroot.
     * - paths - Configure paths for non class-based resources. Supports the
     *   `plugins`, `templates`, `locales` subkeys, which allow the definition of
     *   paths for plugins, view templates and locale files respectively.
     */
    'App' => [
        // The proxies whose X-Forwarded-For is believed (RequestThrottle::resolveClientIp()): addresses or
        // networks, separated by commas. None: any private address.
        'trustedProxies' => env('TRUSTED_PROXIES', ''),
        'namespace' => 'App',
        'encoding' => env('APP_ENCODING', 'UTF-8'),
        'defaultLocale' => env('APP_DEFAULT_LOCALE', 'en'),
        'defaultTimezone' => env('APP_DEFAULT_TIMEZONE', 'UTC'),
        'base' => false,
        'dir' => 'src',
        'webroot' => 'webroot',
        'wwwRoot' => WWW_ROOT,
        //'baseUrl' => env('SCRIPT_NAME'),
        'fullBaseUrl' => false,
        'imageBaseUrl' => 'img/',
        'cssBaseUrl' => 'css/',
        'jsBaseUrl' => 'js/',
        'paths' => [
            'plugins' => [ROOT . DS . 'plugins' . DS],
            'templates' => [ROOT . DS . 'templates' . DS],
            'locales' => [RESOURCES . 'locales' . DS],
        ],
    ],

    /*
     * Security and encryption configuration
     *
     * - salt - A random string used in security hashing methods.
     *   The salt value is also used as the encryption key.
     *   You should treat it as extremely sensitive data.
     */
    'Security' => [
        'salt' => env('SECURITY_SALT'),
    ],

    /*
     * Apply timestamps with the last modified time to static assets (js, css, images).
     * Will append a querystring parameter containing the time the file was modified.
     * This is useful for busting browser caches.
     *
     * Set to true to apply timestamps when debug is true. Set to 'force' to always
     * enable timestamping regardless of debug value.
     */
    'Asset' => [
        // The time a file changed, on every script and stylesheet of ours: without it a browser keeps
        // the one it fetched last, and a release reaches nobody who has been here before.
        'timestamp' => 'force',
        // 'cacheTime' => '+1 year'
    ],

    /*
     * Configure the cache adapters.
     *
     * ## Every FileEngine here sets `mask`, and it is not decoration
     *
     * Two users write these files. `bin/cake` runs as **root** in this container and the web
     * application runs as **www-data**, so an import, a migration or a seed leaves cache files
     * owned by root — and FileEngine's default mask of 0664 then denies www-data the write it
     * needs to refresh them. The page does not fail cleanly: PHP emits a warning, the warning is
     * printed ahead of the response, and an endpoint that should have returned JSON returns HTML
     * with a warning glued to the front of it. What a user sees is a red "Search failed" on the
     * attendance panel, hours after somebody ran an import, with nothing connecting the two.
     *
     * 0666 lets either user rewrite the other's cache entry, which is the whole fix. Nothing
     * secret lives here — schema descriptions, compiled translations, scraped public pages — and
     * `tmp/` is already 0777 by the installer, so this is strictly narrower than its directory.
     *
     * The alternative is discipline: always run `bin/cake` as www-data. That has been the rule
     * and it has been forgotten, twice, in a way that took an afternoon to find each time.
     */
    'Cache' => [
        'default' => [
            'className' => FileEngine::class,
            'path' => CACHE,
            'mask' => 0666,
            'url' => env('CACHE_DEFAULT_URL', null),
        ],

        /*
         * Scraped pages from the external swim-time services. Two lifetimes, because
         * Cache::write() takes a config name and not a duration — a per-call TTL is not
         * something the API offers, so the choice has to be a config.
         *
         * swim_short: things that still change — a name search, the current season.
         * swim_long:  things that cannot — a finished meet's results, a past season's
         *             roster. Reviewing every season is 52 requests once rather than
         *             52 requests an hour.
         */
        'swim_short' => [
            'className' => FileEngine::class,
            'path' => CACHE . 'swim' . DS,
            'mask' => 0666,
            'duration' => '+1 hour',
            'prefix' => 'swim_s_',
        ],
        'swim_long' => [
            'className' => FileEngine::class,
            'path' => CACHE . 'swim' . DS,
            'mask' => 0666,
            'duration' => '+1 year',
            'prefix' => 'swim_l_',
        ],

        /*
         * Rolling abuse counters for public, unauthenticated forms (see
         * App\Service\ContactFormGuard). Each entry holds a list of attempt
         * timestamps, trimmed to the widest window in code -- the duration here is
         * only the backstop that lets an idle bucket age out on its own.
         */
        'rate_limit' => [
            'className' => FileEngine::class,
            'path' => CACHE . 'rate_limit' . DS,
            'mask' => 0666,
            'duration' => '+2 days',
            'prefix' => 'rl_',
        ],

        /*
         * Whether the payment provider's webhook is set up for this site.
         *
         * Answering it means asking the provider over the network, and the question is asked on
         * every admin page load, so the answer is kept for an hour. Cheap to be an hour out of
         * date; expensive to ask every time. Cleared as soon as the setting is changed from here.
         */
        'stripe_webhook' => [
            'className' => FileEngine::class,
            'path' => CACHE . 'stripe' . DS,
            'mask' => 0666,
            'duration' => '+1 hour',
            'prefix' => 'swh_',
        ],

        /*
         * How many records still name a deleted account (App\Service\OrphanedUserReferences), for the
         * card on the admin's first page. Counting them reads the description of every table, some
         * 900 queries, so the count is kept for an hour; a clean-up clears it.
         */
        'orphan_count' => [
            'className' => FileEngine::class,
            'path' => CACHE . 'models' . DS,
            'mask' => 0666,
            'duration' => '+1 hour',
            'prefix' => 'orphans_',
        ],

        /*
         * The last result of the Stripe probe (App\Service\StripeProbe): a test payment made at
         * container start and from the settings page. Kept here rather than in the database so a
         * probe that passes leaves no row anywhere. Lost on a cache clear, which only means the
         * settings page says "not run yet" until the next one.
         */
        'stripe_probe' => [
            'className' => FileEngine::class,
            'path' => CACHE . 'stripe' . DS,
            'mask' => 0666,
            'duration' => '+1 year',
            'prefix' => 'sprobe_',
        ],

        /*
         * Configure the cache used for general framework caching.
         * Translation cache files are stored with this configuration.
         * Duration will be set to '+2 minutes' in bootstrap.php when debug = true
         * If you set 'className' => 'Null' core cache will be disabled.
         */
        '_cake_translations_' => [
            'className' => FileEngine::class,
            'prefix' => 'myapp_cake_translations_',
            'path' => CACHE . 'persistent' . DS,
            'mask' => 0666,
            'serialize' => true,
            'duration' => '+1 years',
            'url' => env('CACHE_CAKECORE_URL', null),
        ],

        /*
         * Configure the cache for model and datasource caches. This cache
         * configuration is used to store schema descriptions, and table listings
         * in connections.
         * Duration will be set to '+2 minutes' in bootstrap.php when debug = true
         */
        '_cake_model_' => [
            'className' => FileEngine::class,
            'prefix' => 'myapp_cake_model_',
            'path' => CACHE . 'models' . DS,
            'mask' => 0666,
            'serialize' => true,
            'duration' => '+1 years',
            'url' => env('CACHE_CAKEMODEL_URL', null),
        ],
    ],

    /*
     * Configure the Error and Exception handlers used by your application.
     *
     * By default errors are displayed using Debugger, when debug is true and logged
     * by Cake\Log\Log when debug is false.
     *
     * In CLI environments exceptions will be printed to stderr with a backtrace.
     * In web environments an HTML page will be displayed for the exception.
     * With debug true, framework errors like Missing Controller will be displayed.
     * When debug is false, framework errors will be coerced into generic HTTP errors.
     *
     * Options:
     *
     * - `errorLevel` - int - The level of errors you are interested in capturing.
     * - `trace` - boolean - Whether backtraces should be included in
     *   logged errors/exceptions.
     * - `log` - boolean - Whether you want exceptions logged.
     * - `exceptionRenderer` - string - The class responsible for rendering uncaught exceptions.
     *   The chosen class will be used for both CLI and web environments. If you want different
     *   classes used in CLI and web environments you'll need to write that conditional logic as well.
     *   The conventional location for custom renderers is in `src/Error`. Your exception renderer needs to
     *   implement the `render()` method and return either a string or Http\Response.
     *   `errorRenderer` - string - The class responsible for rendering PHP errors. The selected
     *   class will be used for both web and CLI contexts. If you want different classes for each environment
     *   you'll need to write that conditional logic as well. Error renderers need to
     *   to implement the `Cake\Error\ErrorRendererInterface`.
     * - `skipLog` - array - List of exceptions to skip for logging. Exceptions that
     *   extend one of the listed exceptions will also be skipped for logging.
     *   E.g.:
     *   `'skipLog' => ['Cake\Http\Exception\NotFoundException', 'Cake\Http\Exception\UnauthorizedException']`
     * - `extraFatalErrorMemory` - int - The number of megabytes to increase the memory limit by
     *   when a fatal error is encountered. This allows
     *   breathing room to complete logging or error handling.
     * - `ignoredDeprecationPaths` - array - A list of glob-compatible file paths that deprecations
     *   should be ignored in. Use this to ignore deprecations for plugins or parts of
     *   your application that still emit deprecations.
     */
    'Error' => [
        /*
         * Deprecations are not logged in production, and the reason is not tidiness.
         *
         * With `trace` on, every one writes a forty-line stack trace to error.log — and they fire
         * per *request*, not once: a walk through /meets logged one per page. The log this
         * produces is almost entirely noise, which is how a real 500 came to be looked for in it
         * and not found. An error log nobody can read is an error log nobody reads.
         *
         * They stay on in development, where they are a to-do list and somebody is looking.
         * Exceptions and errors are logged in both.
         */
        // Read from the environment, not from Configure: this file *is* what populates Configure,
        // so `Configure::read('debug')` here is empty. Same expression as `debug` above.
        'errorLevel' => filter_var(env('DEBUG', false), FILTER_VALIDATE_BOOLEAN)
            ? E_ALL
            : E_ALL & ~E_USER_DEPRECATED,
        /*
         * CSRF rejections are not logged, and it is not because they do not matter.
         *
         * They were 11,713 of the 12,405 errors in production's log — bots POSTing to
         * `/api/auth/signin`, `/wp-json/batch/v1`, `/signup`, `/dashboard`, none of which exist
         * here. Each wrote a stack trace. That is what made the log unreadable, and an unreadable
         * log is how a real failure came to be searched for in it and not found.
         *
         * The signal is not lost. A CSRF rejection by somebody *signed in* — the case worth
         * knowing about, a stale form or a second tab — is captured by the Feedback plugin as a
         * blocked action and appears in triage, which is a better place for it than a log file.
         * Its capture deliberately ignores anonymous ones, so it filters exactly as wanted here:
         * bots have no session.
         *
         * The complete fix is to refuse these at the proxy so they never reach PHP at all. This is
         * the part that belongs in the application.
         */
        'skipLog' => [
            \Cake\Http\Exception\InvalidCsrfTokenException::class,
            // An address that leads nowhere, asked for by nobody in particular: crawlers, by the thousand.
            UnknownPageException::class,
        ],
        'log' => true,
        'trace' => true,
    ],

    /*
     * Debugger configuration
     *
     * Define development error values for Cake\Error\Debugger
     *
     * - `editor` Set the editor URL format you want to use.
     *   By default atom, emacs, macvim, phpstorm, sublime, textmate, and vscode are
     *   available. You can add additional editor link formats using
     *   `Debugger::addEditor()` during your application bootstrap.
     * - `outputMask` A mapping of `key` to `replacement` values that
     *   `Debugger` should replace in dumped data and logs generated by `Debugger`.
     */
    'Debugger' => [
        'editor' => 'phpstorm',
    ],

    /*
     * Email configuration.
     *
     * By defining transports separately from delivery profiles you can easily
     * re-use transport configuration across multiple profiles.
     *
     * You can specify multiple configurations for production, development and
     * testing.
     *
     * Each transport needs a `className`. Valid options are as follows:
     *
     *  Mail   - Send using PHP mail function
     *  Smtp   - Send using SMTP
     *  Debug  - Do not send the email, just return the result
     *
     * You can add custom transports (or override existing transports) by adding the
     * appropriate file to src/Mailer/Transport. Transports should be named
     * 'YourTransport.php', where 'Your' is the name of the transport.
     */
    'EmailTransport' => [
        'default' => [
            'className' => MailTransport::class,
            /*
             * The keys host, port, timeout, username, password, client and tls
             * are used in SMTP transports
             */
            'host' => 'localhost',
            'port' => 25,
            'timeout' => 30,
            /*
             * It is recommended to set these options through your environment or app_local.php
             */
            //'username' => null,
            //'password' => null,
            'client' => null,
            'tls' => false,
            'url' => env('EMAIL_TRANSPORT_DEFAULT_URL', null),
        ],
    ],

    /*
     * Email delivery profiles
     *
     * Delivery profiles allow you to predefine various properties about email
     * messages from your application and give the settings a name. This saves
     * duplication across your application and makes maintenance and development
     * easier. Each profile accepts a number of keys. See `Cake\Mailer\Mailer`
     * for more information.
     */
    'Email' => [
        'default' => [
            'transport' => 'default',
            'from' => 'you@localhost',
            /*
             * Will by default be set to config value of App.encoding, if that exists otherwise to UTF-8.
             */
            //'charset' => 'utf-8',
            //'headerCharset' => 'utf-8',
        ],
    ],

    /*
     * Connection information used by the ORM to connect
     * to your application's datastores.
     *
     * ### Notes
     * - Drivers include Mysql Postgres Sqlite Sqlserver
     *   See vendor\cakephp\cakephp\src\Database\Driver for the complete list
     * - Do not use periods in database name - it may lead to errors.
     *   See https://github.com/cakephp/cakephp/issues/6471 for details.
     * - 'encoding' is recommended to be set to full UTF-8 4-Byte support.
     *   E.g set it to 'utf8mb4' in MariaDB and MySQL and 'utf8' for any
     *   other RDBMS.
     */
    'Datasources' => [
        /*
         * These configurations should contain permanent settings used
         * by all environments.
         *
         * The values in app_local.php will override any values set here
         * and should be used for local and per-environment configurations.
         *
         * Environment variable-based configurations can be loaded here or
         * in app_local.php depending on the application's needs.
         */
        'default' => [
            'className' => Connection::class,
            'driver' => Mysql::class,
            'persistent' => false,
            'timezone' => 'UTC',

            /*
             * For MariaDB/MySQL the internal default changed from utf8 to utf8mb4, aka full utf-8 support
             */
            'encoding' => 'utf8mb4',

            /*
             * If your MySQL server is configured with `skip-character-set-client-handshake`
             * then you MUST use the `flags` config to set your charset encoding.
             * For e.g. `'flags' => [\PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4']`
             */
            // One statement at a time: what is slipped into a query cannot start another, and the SQL
            // console does not run a second statement without a word about how it went.
            'flags' => [PdoMysql::ATTR_MULTI_STATEMENTS => false],
            'cacheMetadata' => true,
            'log' => false,

            /*
             * Set identifier quoting to true if you are using reserved words or
             * special characters in your table or column names. Enabling this
             * setting will result in queries built using the Query Builder having
             * identifiers quoted when creating SQL. It should be noted that this
             * decreases performance because each query needs to be traversed and
             * manipulated before being executed.
             */
            'quoteIdentifiers' => false,

            /*
             * During development, if using MySQL < 5.6, uncommenting the
             * following line could boost the speed at which schema metadata is
             * fetched from the database. It can also be set directly with the
             * mysql configuration directive 'innodb_stats_on_metadata = 0'
             * which is the recommended value in production environments
             */
            //'init' => ['SET GLOBAL innodb_stats_on_metadata = 0'],
        ],

        /*
         * The test connection is used during the test suite.
         */
        'test' => [
            'className' => Connection::class,
            'driver' => Mysql::class,
            'persistent' => false,
            'timezone' => 'UTC',
            'encoding' => 'utf8mb4',
            'flags' => [PdoMysql::ATTR_MULTI_STATEMENTS => false],
            'cacheMetadata' => true,
            'quoteIdentifiers' => false,
            'log' => false,
            //'init' => ['SET GLOBAL innodb_stats_on_metadata = 0'],
        ],
    ],

    /*
     * Configures logging options
     */
    /*
     * Log files carry the same 0666 mask the caches do, and for the same reason.
     *
     * `bin/cake` runs as root in this container and php-fpm as www-data. FileLog defaults to
     * `'mask' => null`, which means a log file a root-run command happens to create is 0644 and
     * root-owned -- and from then on the web app cannot append to it. It does not fail loudly:
     * `display_errors` is Off in production, so the write simply does nothing and the site stops
     * logging, which is the worst possible way to lose logs because you find out when you need
     * them. Production went silent from 2026-09-11 13:46 and nobody noticed until a bug report
     * had no error behind it.
     *
     * See the matching note on the Cache block; that one was the same bug one directory over.
     */
    'Log' => [
        'debug' => [
            'className' => FileLog::class,
            'mask' => 0666,
            'path' => LOGS,
            'file' => 'debug',
            'url' => env('LOG_DEBUG_URL', null),
            'scopes' => null,
            'levels' => ['notice', 'info', 'debug'],
        ],
        'error' => [
            'className' => FileLog::class,
            'mask' => 0666,
            'path' => LOGS,
            'file' => 'error',
            'url' => env('LOG_ERROR_URL', null),
            'scopes' => null,
            'levels' => ['warning', 'error', 'critical', 'alert', 'emergency'],
        ],
        /*
         * Contact-form submissions that were turned away, and why. Its own file
         * because blocked spam is neither an error nor debug noise: this is the log
         * you read to see whether the form is under attack, and to spot a genuine
         * enquiry that a rule caught by mistake.
         *
         * The scope is what keeps it out of debug.log -- the loggers above declare
         * `scopes => null`, which in CakePHP means "unscoped messages only".
         */
        'contact' => [
            'className' => FileLog::class,
            'mask' => 0666,
            'path' => LOGS,
            'file' => 'contact',
            'url' => env('LOG_CONTACT_URL', null),
            'scopes' => ['contact'],
            'levels' => ['warning', 'notice', 'info'],
        ],
        // To enable this dedicated query log, you need to set your datasource's log flag to true
        'queries' => [
            'className' => FileLog::class,
            'mask' => 0666,
            'path' => LOGS,
            'file' => 'queries',
            'url' => env('LOG_QUERIES_URL', null),
            'scopes' => ['cake.database.queries'],
        ],
    ],

    /*
     * Session configuration.
     *
     * Contains an array of settings to use for session configuration. The
     * `defaults` key is used to define a default preset to use for sessions, any
     * settings declared here will override the settings of the default config.
     *
     * ## Options
     *
     * - `cookie` - The name of the cookie to use. Defaults to value set for `session.name` php.ini config.
     *    Avoid using `.` in cookie names, as PHP will drop sessions from cookies with `.` in the name.
     * - `cookiePath` - The url path for which session cookie is set. Maps to the
     *   `session.cookie_path` php.ini config. Defaults to base path of app.
     * - `timeout` - The time in minutes a session can be 'idle'. If no request is received in
     *    this duration, the session will be expired and rotated. Pass 0 to disable idle timeout checks.
     * - `defaults` - The default configuration set to use as a basis for your session.
     *    There are four built-in options: php, cake, cache, database.
     * - `handler` - Can be used to enable a custom session handler. Expects an
     *    array with at least the `engine` key, being the name of the Session engine
     *    class to use for managing the session. CakePHP bundles the `CacheSession`
     *    and `DatabaseSession` engines.
     * - `ini` - An associative array of additional 'session.*` ini values to set.
     *
     * Within the `ini` key, you will likely want to define:
     *
     * - `session.cookie_lifetime` - The number of seconds that cookies are valid for. This
     *    should be longer than `Session.timeout`.
     * - `session.gc_maxlifetime` - The number of seconds after which a session is considered 'garbage'
     *    that can be deleted by PHP's session cleanup behavior. This value should be greater than both
     *    `Sesssion.timeout` and `session.cookie_lifetime`.
     *
     * The built-in `defaults` options are:
     *
     * - 'php' - Uses settings defined in your php.ini.
     * - 'cake' - Saves session files in CakePHP's /tmp directory.
     * - 'database' - Uses CakePHP's database sessions.
     * - 'cache' - Use the Cache class to save sessions.
     *
     * To define a custom session handler, save it at src/Http/Session/<name>.php.
     * Make sure the class implements PHP's `SessionHandlerInterface` and set
     * Session.handler to <name>
     *
     * To use database sessions, load the SQL file located at config/schema/sessions.sql
     */
    'Session' => [
        /*
         * Session files in tmp/sessions rather than PHP's own save path. Unset, that was the
         * container's /tmp, so every deployment signed everybody out and anything looking for
         * sessions under tmp/ found none. tmp/ is a mounted volume in production and the
         * entrypoint creates tmp/sessions owned by www-data, so sessions now outlive the
         * container. PHP's garbage collector still clears them, using the lifetime `timeout`
         * below sets (60 minutes).
         */
        'defaults' => 'cake',

        // Idle timeout in minutes (audit finding F11). CakePHP checks a stamp it keeps in the
        // session on every request and expires it after this many minutes without one, which
        // gc_maxlifetime -- collected only by chance, 1/100 of requests -- never reliably did.
        // The browser prompt in webroot/js/session-timeout.js warns two minutes before this and
        // is the humane half; this is the half that holds when JavaScript is off. The practice
        // and stopwatch pages keep themselves alive while open so a coach is not signed out in
        // the middle of a session (see SessionTimeout.holdOpen).
        'timeout' => 60,
        /*
         * The cookie flags PHP does not set on its own.
         *
         * CakePHP already marks the session cookie HttpOnly and SameSite=Lax. `Secure` it leaves
         * to the deployment, and the deployment had not set it: a browser induced to make one
         * plain-HTTP request -- a captive portal, a typed http:// link, a mixed-content image --
         * would send the session with it. Production only, because development is
         * http://localhost and a Secure cookie there is a login that never sticks.
         *
         * Strict mode refuses a session id the server did not issue, which closes the
         * fixation route that renewing on login leaves ajar.
         */
        'ini' => [
            'session.cookie_secure'   => env('APP_ENV') === 'prod',
            'session.cookie_samesite' => 'Lax',
            'session.use_strict_mode' => true,
        ],
    ],

    /**
     * DebugKit configuration.
     *
     * Contains an array of configurations to apply to the DebugKit plugin, if loaded.
     * Documentation: https://book.cakephp.org/debugkit/5/en/index.html#configuration
     *
     * ## Options
     *
     *  - `panels` - Enable or disable panels. The key is the panel name, and the value is true to enable,
     *     or false to disable.
     *  - `includeSchemaReflection` - Set to true to enable logging of schema reflection queries. Disabled by default.
     *  - `safeTld` - Set an array of whitelisted TLDs for local development.
     *  - `forceEnable` - Force DebugKit to display. Careful with this, it is usually safer to simply whitelist
     *     your local TLDs.
     *  - `ignorePathsPattern` - Regex pattern (including delimiter) to ignore paths.
     *     DebugKit won’t save data for request URLs that match this regex.
     *  - `ignoreAuthorization` - Set to true to ignore Cake Authorization plugin for DebugKit requests.
     *     Disabled by default.
     *  - `maxDepth` - Defines how many levels of nested data should be shown in general for debug output.
     *     Default is 5. WARNING: Increasing the max depth level can lead to an out of memory error.
     *  - `variablesPanelMaxDepth` - Defines how many levels of nested data should be shown in the variables tab.
     *     Default is 5. WARNING: Increasing the max depth level can lead to an out of memory error.
     */
    'DebugKit' => [
        'forceEnable' => filter_var(env('DEBUG_KIT_FORCE_ENABLE', false), FILTER_VALIDATE_BOOLEAN),
        'safeTld' => env('DEBUG_KIT_SAFE_TLD', null),
        'ignoreAuthorization' => env('DEBUG_KIT_IGNORE_AUTHORIZATION', false),
    ],

    /**
     * TestSuite configuration.
     *
     * ## Options
     *
     *  - `errorLevel` - Defaults to `E_ALL`. Can be set to `false` to disable overwrite error level.
     *  - `fixtureStrategy` - Defaults to TruncateStrategy. Can be set to any class implementing FixtureStrategyInterface.
     */
    'TestSuite' => [
        'errorLevel' => null,
        'fixtureStrategy' => null,
    ],

    'CakePdf' => [
        'engine' => [
            'className' => 'CakePdf.Mpdf',
            'options'   => [
                'format'        => 'LETTER',
                'orientation'   => 'P',
                'margin_left'   => 8,
                'margin_right'  => 8,
                'margin_top'    => 12,
                'margin_bottom' => 12,
                'margin_header' => 0,
                'margin_footer' => 0,
            ],
        ],
        'download' => false,
    ],

    /*
     * The change history. Every table writes to audit_logs through App\Service\AuditTrail, by the
     * plugin's table persister: into the app's own AuditLogs table, not the plugin's, with who
     * acted and from where lifted out of the metadata into columns the screen filters on.
     */
    'AuditStash' => [
        // Written with the change itself and undone with it. The plugin's default waits for a save to
        // be committed, which one made inside a larger transaction never is: nothing that has to be
        // saved together (a payment and what it pays for, a season, a meet) was in the history.
        'saveType' => 'afterSave',
        'persisterConfig' => [
            // Not `user_id`: the plugin has moved that one by then, and asking for it again empties it.
            'extractMetaFields' => ['user_name', 'ip'],
            'table' => 'AuditLogs',
        ],
    ],

    /*
     * Members-only uploaded files (audit finding F3). `xAccel` true hands the file to nginx to
     * stream through X-Accel-Redirect after MediaController has checked the sign-in; false makes
     * PHP stream the bytes, for anywhere there is no nginx (the built-in server, the test runner).
     */
    'Media' => [
        'xAccel' => filter_var(env('MEDIA_X_ACCEL', true), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
     * Names an installation used before it ran this release, so what it wrote then is still
     * recognised. Empty everywhere but an installation that was renamed; comma-separated.
     *
     * - backupAppNames: `app` stamps of older backup archives that a restore accepts as ours
     *   (LEGACY_BACKUP_APP_NAMES).
     * - stripeProbeMetadataKeys: metadata keys the Stripe connection probe used to tag its charges
     *   with, so their late webhook events are still ignored (LEGACY_STRIPE_PROBE_KEYS).
     */
    'Legacy' => [
        'backupAppNames' => array_values(array_filter(array_map('trim', explode(',', (string)env('LEGACY_BACKUP_APP_NAMES', ''))))),
        'stripeProbeMetadataKeys' => array_values(array_filter(array_map('trim', explode(',', (string)env('LEGACY_STRIPE_PROBE_KEYS', ''))))),
    ],
];
