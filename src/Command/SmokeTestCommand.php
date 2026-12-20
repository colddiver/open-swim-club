<?php
declare(strict_types=1);

namespace App\Command;

use App\Model\Entity\KnownFields;
use App\Model\Entity\User;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Http\ServerRequestFactory;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\TableRegistry;
use Cake\Utility\Inflector;

/**
 * Dispatches a GET request at every reachable controller action through the real
 * middleware stack and fails if any of them returns a 5xx.
 *
 *   bin/cake smoke_test                  # everything, summary + non-zero exit on failure
 *   bin/cake smoke_test --debug          # include the exception behind each failure
 *   bin/cake smoke_test --url /admin/...  # one URL
 *   bin/cake smoke_test --json out.json  # machine-readable results
 *
 * Why this exists: a rename left ~54 admin screens returning 500 for months
 * because nothing exercised them. This catches that class of breakage — a stale
 * association, a renamed column, a missing template — at commit time.
 *
 * READ-ONLY BY CONSTRUCTION:
 *  - GET only. No POST/PUT/DELETE is ever issued.
 *  - Actions whose names suggest mutation are skipped outright (see SKIP), so a
 *    missing allowMethod() guard cannot cause a write.
 *  - Table row counts are captured before and after and compared; any drift is
 *    reported and fails the run.
 *
 * Requires an active superuser to exist, and runs as that user. It therefore
 * belongs in dev/CI against a disposable database — not against production.
 *
 * `debug` is forced OFF unless --debug is passed. That matters: several actions
 * (PagesController::display) deliberately re-throw MissingTemplateException when
 * debug is on and return 404 otherwise, so running with debug on reports failures
 * that do not exist in production.
 *
 * Each request needs a freshly constructed Application because Server::run()
 * bootstraps the app, and bootstrapping twice in one process re-loads plugins and
 * throws. That leaks, so ~200 requests exhaust memory — hence the run is split
 * across worker subprocesses. --offset/--limit select one worker's slice.
 */
class SmokeTestCommand extends Command
{
    /** Action-name fragments never dispatched, even via GET. */
    private const SKIP = [
        'delete', 'remove', 'reset', 'restore', 'truncate', 'drop', 'purge', 'send', 'dispatch',
        'refund', 'cancel', 'fulfill', 'toggle', 'import', 'deploy', 'install', 'merge',
        'impersonate', 'webhook', 'logout', 'login', 'sync', 'seed', 'migrate', 'apply',
        'approve', 'reject', 'archive', 'duplicate', 'clone', 'reorder', 'setposition',
        'activate', 'deactivate', 'publish', 'unpublish', 'executesql', 'download', 'upload',
        'paymentintent', 'paymentreturn', 'validatebackup', 'confirm', 'regenerate', 'rebuild',
        'recalculate', 'recompute', 'clearcache', 'flush', 'backup', 'legacy', 'register',
        'checkout', 'addtocart', 'updatecart', 'removefromcart', 'resend', 'verify',
    ];

    /**
     * Pages that only show something on GET, though their names hold one of the fragments above. A
     * member's way in is made of them: the registration's last page crashed for days (FB-0053).
     */
    private const SHOWN = [
        'register', 'registerComplete', 'registerSession', 'login', 'requestLoginLink',
        'requestResetPassword', 'resetPassword', 'checkout', 'confirmation', 'storeOrders',
        'duplicates', 'possibleDuplicates',
    ];

    /** Who opens the pages outside /admin, besides the superuser who opens everything. */
    private const READERS = ['member', 'coach', 'visitor'];

    /** Requests per worker subprocess. */
    private const CHUNK = 30;

    /**
     * Slices under --debug used to be a sixth of the size, because DebugKit kept a panel and the
     * query log for every request and a full worker exhausted the limit. This command reads no
     * panel, so it now switches DebugKit off (see config/plugins.php) and the slices are the same.
     */
    private const CHUNK_DEBUG = self::CHUNK;

    public static function defaultName(): string
    {
        return 'smoke_test';
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('GET every controller action and fail on any 5xx.')
            ->addOption('url', ['help' => 'Test a single URL instead of discovering actions.'])
            ->addOption('offset', ['default' => null, 'help' => 'Worker mode: first target index.'])
            ->addOption('limit', ['default' => null, 'help' => 'Worker mode: number of targets.'])
            ->addOption('json', ['help' => 'Write full results to this file.'])
            ->addOption('debug', ['boolean' => true, 'help' => 'Report the exception behind each failure. Also surfaces debug-only failures.'])
            ->addOption('list', ['boolean' => true, 'help' => 'List the targets and exit.'])
            ->addOption('out-file', ['help' => 'Internal: worker writes its JSON slice here.']);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        // It signs in as a superuser and opens every page there is: for a database nobody minds.
        if (env('APP_ENV') === 'prod') {
            $io->error('This is a production site (APP_ENV=prod): the smoke test does not run here.');

            return self::CODE_ERROR;
        }
        Configure::write('debug', (bool)$args->getOption('debug'));

        /*
         * Nothing this command provokes is a finding.
         *
         * It signs in as a superuser and asks for every action in the application, including the
         * ones whose id it has to invent -- so about fifty answer 404 by design and one is refused
         * on purpose. To the automatic capture that is an authenticated user hitting fifty dead
         * ends in three seconds, and it files each one. The crashes are worth knowing about, and
         * this command already reports those itself, in the place somebody is looking when they
         * run it.
         */
        // Nor does it read a DebugKit panel, and five hundred of them will not fit in memory.
        // See config/plugins.php.
        Configure::write('App.skipDebugKit', true);

        Configure::write('Feedback.capture', [
            'crash' => false,
            'blocked_action' => false,
            'broken_link' => false,
            // Every page it asks for is read for long dropdowns too; a sweep is not a reader.
            'long_list' => false,
        ]);

        $this->collectDeprecations();

        if ($args->getOption('url')) {
            $url = (string)$args->getOption('url');
            $r = ['url' => $url] + $this->dispatch($url, $this->superuser($io), (bool)$args->getOption('debug'));
            $io->out($this->line($r));
            foreach ($this->deprecations as $message) {
                $io->err('  deprecated: ' . $message);
            }
            foreach (array_keys($this->unknownFields) as $message) {
                $io->err('  unknown field: ' . $message);
            }

            $failed = $r['status'] >= 500 || $r['status'] === 0 || $this->unknownFields;

            return $failed ? static::CODE_ERROR : static::CODE_SUCCESS;
        }

        $targets = $this->discover();

        if ($args->getOption('list')) {
            foreach ($targets as $t) {
                $io->out('  ' . $t['url']);
            }
            $io->out('  ' . count($targets) . ' targets');

            return static::CODE_SUCCESS;
        }

        // Worker mode — one slice, JSON on stdout for the parent to aggregate.
        if ($args->getOption('offset') !== null) {
            $slice = array_slice($targets, (int)$args->getOption('offset'), (int)$args->getOption('limit') ?: self::CHUNK);
            $user = $this->superuser($io);
            $out = [];
            foreach ($slice as $t) {
                $as = $t['as'] ?? null;
                $out[] = ['url' => $t['url'] . ($as === null ? '' : ' as ' . $as)] + $this->dispatch(
                    $t['url'],
                    $as === null ? $user : $this->reader($as),
                    (bool)$args->getOption('debug'),
                    // In the other language as well, at no more requests.
                    $as === 'member' ? 'fr' : null,
                );
            }
            // Deprecations come back with the slice; they belong to the run, not to one URL, and
            // the parent is the only place that can report them once.
            $payload = json_encode([
                'results' => $out,
                'deprecations' => array_values($this->deprecations),
                'unknown_fields' => array_keys($this->unknownFields),
                'warnings' => array_keys($this->warnings),
            ]);
            if ($args->getOption('out-file')) {
                file_put_contents((string)$args->getOption('out-file'), $payload);
            } else {
                $io->out($payload, 0);
            }

            return static::CODE_SUCCESS;
        }

        return $this->runAll($targets, $args, $io);
    }

    /** Parent mode: fan the targets out across worker subprocesses. */
    private function runAll(array $targets, Arguments $args, ConsoleIo $io): int
    {
        $conn = ConnectionManager::get('default');
        if (!$conn instanceof Connection) {
            $io->error('The smoke test needs the default connection to be a SQL database.');

            return static::CODE_ERROR;
        }
        $before = $this->rowCounts($conn);
        $total = count($targets);
        $io->out("Smoke-testing {$total} controller actions (GET only)…");

        // cake.php, not cake: the latter is a shell wrapper, not a PHP entrypoint.
        $cake = ROOT . DS . 'bin' . DS . 'cake.php';
        $debug = (bool)$args->getOption('debug');
        $flags = $debug ? ' --debug' : '';
        $chunk = $debug ? self::CHUNK_DEBUG : self::CHUNK;
        $results = [];
        $deprecations = [];
        $unknownFields = [];
        $warnings = [];

        for ($offset = 0; $offset < $total; $offset += $chunk) {
            $slice = tempnam(sys_get_temp_dir(), 'smoke_');
            $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($cake)
                 . ' smoke_test --offset ' . $offset . ' --limit ' . $chunk . $flags
                 . ' --out-file ' . escapeshellarg($slice) . ' > /dev/null 2>&1';
            shell_exec($cmd);
            $decoded = json_decode((string)@file_get_contents($slice), true);
            @unlink($slice);
            if (is_array($decoded) && isset($decoded['results'])) {
                foreach ((array)($decoded['deprecations'] ?? []) as $message) {
                    $deprecations[$message] = true;
                }
                foreach ((array)($decoded['unknown_fields'] ?? []) as $message) {
                    $unknownFields[$message] = true;
                }
                foreach ((array)($decoded['warnings'] ?? []) as $message) {
                    $warnings[$message] = true;
                }
                $decoded = $decoded['results'];
            }
            if (!is_array($decoded)) {
                // A worker died outright (fatal, OOM). Record the slice as failed
                // rather than silently shrinking coverage.
                foreach (array_slice($targets, $offset, $chunk) as $t) {
                    $results[] = ['url' => $t['url'], 'status' => 0, 'error' => 'worker process produced no result', 'bytes' => 0];
                }
                continue;
            }
            $results = array_merge($results, $decoded);
            $io->out(sprintf('  %d/%d', min($offset + $chunk, $total), $total), 1, ConsoleIo::VERBOSE);
        }

        $failures = array_values(array_filter($results, fn($r) => $r['status'] >= 500 || $r['status'] === 0));
        $drift = $this->drift($before, $this->rowCounts($conn));

        $counts = [];
        foreach ($results as $r) {
            $key = (string)($r['status'] ?: 'ERR');
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        ksort($counts);

        $io->out('');
        foreach ($counts as $code => $n) {
            $io->out(sprintf('  %-4s %d', $code, $n));
        }
        // 405 used to appear here for the POST-only actions this GETs. They now redirect instead
        // -- see App\Middleware\PostOnlyRedirectMiddleware -- so they land in the 302 count.
        $io->out('  (404 = no record matched the id supplied; 302 includes POST-only actions, which redirect)');

        if ($args->getOption('json')) {
            file_put_contents((string)$args->getOption('json'), json_encode([
                'generated' => date('c'), 'results' => $results, 'drift' => $drift,
            ], JSON_PRETTY_PRINT));
        }

        if ($drift) {
            $io->err('');
            $io->err('Row counts changed — the smoke test must be read-only:');
            foreach ($drift as $table => $change) {
                $io->err("  {$table}: {$change}");
            }
        }

        if ($failures) {
            $io->err('');
            $io->err(count($failures) . ' action(s) returned 5xx:');
            foreach ($failures as $r) {
                $io->err($this->line($r));
            }
            if (!$debug) {
                $io->err('');
                $io->err('Re-run with --debug to see the exception behind each.');
            }
        }

        if ($deprecations) {
            $io->err('');
            $io->err(count($deprecations) . ' deprecation(s) raised while rendering:');
            foreach (array_keys($deprecations) as $message) {
                $io->err('  ' . $message);
            }
            $io->err('');
            $io->err('These do not change the status code, which is why they can ship unnoticed.');
        }

        $ignored = AuditEntityFieldsCommand::ignored();
        $unknownFields = array_filter(
            $unknownFields,
            fn(string $message) => !AuditEntityFieldsCommand::isIgnored($message, $ignored),
            ARRAY_FILTER_USE_KEY,
        );
        if ($unknownFields) {
            ksort($unknownFields);
            $io->err('');
            $io->err(count($unknownFields) . ' read(s) of an entity field that does not exist:');
            foreach (array_keys($unknownFields) as $message) {
                $io->err('  ' . $message);
            }
            $io->err('');
            $io->err('Each reads as null, so the page leaves something out without an error.');
        }

        if ($warnings) {
            $io->err('');
            $io->err(count($warnings) . ' PHP warning(s) while rendering:');
            foreach (array_keys($warnings) as $message) {
                $io->err('  ' . $message);
            }
        }

        if (!$failures && !$drift && !$deprecations && !$unknownFields && !$warnings) {
            $io->success(sprintf('All %d actions responded without a server error.', count($results)));
        }

        $isBad = $failures || $drift || $deprecations || $unknownFields || $warnings;

        return $isBad ? static::CODE_ERROR : static::CODE_SUCCESS;
    }

    private function line(array $r): string
    {
        $s = sprintf('  %-4s %s', $r['status'] ?: 'ERR', $r['url']);

        return trim($r['error'] ?? '') !== '' ? $s . "\n        " . $r['error'] : $s;
    }

    /**
     * Deprecations raised while rendering, keyed so the same one is reported once.
     *
     * @var array<string, string>
     */
    private array $deprecations = [];

    /**
     * Reads of fields that do not exist, keyed by the message: file, line, entity and name.
     *
     * @var array<string, true>
     */
    private array $unknownFields = [];

    /**
     * What PHP itself complained of: a variable nobody set, a key that is not there. Where and first seen.
     *
     * @var array<string, true>
     */
    private array $warnings = [];

    /**
     * Watch for deprecation notices.
     *
     * A deprecation does not change the status code, so a page can render a framework warning into
     * every response and this command would still call it a success -- which is exactly what
     * happened to a `toList()` on a paginated set that shipped and was found by somebody reading
     * their own screen.
     *
     * Two things about where this goes. `deprecationWarning()` returns early when `debug` is off,
     * so nothing is raised at all unless the run has `--debug`; that is why bin/check passes it.
     * And it has to be re-armed *after* each request's bootstrap, which installs CakePHP's own
     * handler over whatever was there -- an `Error.beforeRender` listener on the global event
     * manager looks right and never fires.
     */
    private function collectDeprecations(): void
    {
        set_error_handler(
            function (int $code, string $message, string $file = '', int $line = 0): bool {
                if ($code === E_USER_DEPRECATED) {
                    // CakePHP appends two sentences of "you can turn this off" to every
                    // deprecation, and repeats the file it came from inside the message. The
                    // first line is the finding; the rest is the same boilerplate each time.
                    $lines = explode("\n", trim($message));
                    $this->deprecations[$lines[0]] = trim($lines[0] . ' ' . ($lines[1] ?? ''));
                }
                // A read of a field the entity's table does not have: a misspelt property that
                // would have rendered as nothing (see KnownFields).
                if ($code === E_USER_WARNING && str_starts_with($message, KnownFields::WARNING)) {
                    $this->unknownFields[substr($message, strlen(KnownFields::WARNING) + 1)] = true;
                }

                // Not what was silenced with an `@`.
                $isPhps = E_WARNING | E_NOTICE | E_DEPRECATED;
                if (($code & $isPhps) !== 0 && (error_reporting() & $code) !== 0) {
                    $this->warnings[str_replace(ROOT . DS, '', $file) . ':' . $line . ' ' . $message] = true;
                }

                // Never handled here: returning false hands the error straight back to whatever
                // CakePHP has installed, so this only watches.
                return false;
            },
            E_ALL,
        );
    }

    private function dispatch(string $url, ?object $user, bool $withError, ?string $lang = null): array
    {
        try {
            $app = new \App\Application(CONFIG);
            $server = new \Cake\Http\Server($app);
            /*
             * Re-arm the watcher after the application has bootstrapped.
             *
             * Every request builds a fresh Application, and its bootstrap installs CakePHP's own
             * error handler over whatever was there. `Server.buildMiddleware` is the first event
             * after that, so this is the point at which watching works; registered any earlier and
             * the handler is simply replaced and nothing is ever seen.
             */
            $server->getEventManager()->on('Server.buildMiddleware', function (): void {
                $this->collectDeprecations();
            });
            $request = ServerRequestFactory::fromGlobals([
                'REQUEST_METHOD' => 'GET',
                'REQUEST_URI' => $url,
                'HTTP_HOST' => 'localhost',
                'HTTPS' => 'off',
            ], $lang === null ? [] : ['lang' => $lang]);
            $request->getSession()->destroy();
            if ($user !== null) {
                $request->getSession()->write('Auth', $user);
            }
            $response = $server->run($request);
            $status = $response->getStatusCode();
            $body = (string)$response->getBody();

            return [
                'status' => $status,
                'error' => $status >= 500 && $withError ? $this->exceptionFrom($body) : '',
                'bytes' => strlen($body),
            ];
        } catch (\Throwable $e) {
            return ['status' => 0, 'error' => get_class($e) . ': ' . $e->getMessage(), 'bytes' => 0];
        }
    }

    /** Pull "[Class] message" out of a debug error page. */
    private function exceptionFrom(string $body): string
    {
        $text = preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($body)));
        if (preg_match('/((?:\\\\?[A-Za-z0-9_]+)*(?:Exception|Error))\s*:?\s*(.{0,300})/', (string)$text, $m)) {
            return trim($m[1] . ': ' . trim(preg_split('/\s\*\s|\{|:root|@media/', $m[2])[0]));
        }

        return trim(substr((string)$text, 0, 200));
    }

    /**
     * The identity every request in the sweep is made as.
     *
     * Two launch-time gates are satisfied in memory, never saved: an account that has not
     * confirmed its details, or is still flagged a guest, is redirected to the screen that
     * fixes that from everywhere else — which would turn this whole sweep into 381 identical
     * redirects reported as "no server error". Neither gate is what this command tests.
     */
    private function superuser(ConsoleIo $io): object
    {
        $user = TableRegistry::getTableLocator()->get('Users')->find()
            ->where(['is_superuser' => true, 'active' => true])->first();
        if (!$user) {
            $io->error('No active superuser found — the smoke test needs one to reach admin routes.');
            exit(static::CODE_ERROR);
        }

        assert($user instanceof User);

        return $this->pastTheGates($user);
    }

    /** Whom a page is opened as, null for a visitor. Without a coach in the database, a member. */
    private function reader(string $as): ?object
    {
        if ($as === 'visitor') {
            return null;
        }
        $users = TableRegistry::getTableLocator()->get('Users');
        $coach = $as !== 'coach' ? null : TableRegistry::getTableLocator()->get('ClubCoaches')->find()
            ->innerJoin(['u' => 'users'], ['u.id = ClubCoaches.user_id'])
            ->where(['u.active' => true, 'u.is_superuser' => false])
            ->orderByDesc('ClubCoaches.season_id')
            ->first();
        $id = $coach?->get('user_id') ?? $this->memberships()->first()?->get('user_id');

        $user = $id === null ? null : $users->get($id);

        return $user instanceof User ? $this->pastTheGates($user) : null;
    }

    /** Completed registrations of ordinary accounts, the latest season first. */
    private function memberships(): SelectQuery
    {
        return TableRegistry::getTableLocator()->get('SeasonMemberships')->find()
            ->innerJoin(['u' => 'users'], ['u.id = SeasonMemberships.user_id'])
            ->where([
                'SeasonMemberships.is_complete' => true, 'SeasonMemberships.is_cancelled' => false,
                'u.active' => true, 'u.is_superuser' => false,
            ])
            ->orderByDesc('SeasonMemberships.season_id')
            ->orderByAsc('SeasonMemberships.id');
    }

    /** See superuser(). */
    private function pastTheGates(User $user): User
    {
        if ($user->info_confirmed_at === null) {
            $user->info_confirmed_at = new \Cake\I18n\DateTime('now');
        }
        $extra = is_array($user->additional_data) ? $user->additional_data : [];
        if (!empty($extra['is_guest'])) {
            unset($extra['is_guest']);
            $user->additional_data = $extra ?: null;
        }

        return $user;
    }

    /**
     * Every public controller action, with real ids substituted for parameters.
     *
     * @return array<int, array{url: string, controller: string, action: string, as?: string}>
     */
    private function discover(): array
    {
        $frameworkMethods = [
            'initialize', 'beforeFilter', 'beforeRender', 'afterFilter', 'implementedEvents',
            'startupProcess', 'shutdownProcess', 'invokeAction', 'getEventManager', '__construct',
        ];

        $out = [];
        foreach ($this->controllerFiles() as $file) {
            $class = 'App\\' . str_replace(['/', '.php'], ['\\', ''], str_replace(APP, '', $file));
            if (!class_exists($class)) {
                continue;
            }
            $ref = new \ReflectionClass($class);
            if ($ref->isAbstract()) {
                continue;
            }

            [$prefix, $controller] = $this->routeParts($class);
            if (in_array($controller, ['App', 'Error'], true)) {
                continue;
            }

            /*
             * PagesController is not reachable action-by-action.
             *
             * `/pages/*` is a catch-all connected to `display`, so every URL built from an action
             * name arrives as a request for a *template* of that name: `/pages/submit-contact`
             * renders Pages/submit_contact, and `/pages/display/home` renders Pages/display/home.
             * Neither exists, and both were reported as failures of actions that were never called.
             * The pages that do exist are the templates, so those are what is asked for.
             */
            if ($prefix === '' && $controller === 'Pages') {
                foreach (glob(ROOT . DS . 'templates' . DS . 'Pages' . DS . '*.php') ?: [] as $page) {
                    $out[] = [
                        'url' => '/pages/' . str_replace('_', '-', basename($page, '.php')),
                        'controller' => 'Pages',
                        'action' => 'display',
                    ];
                }
                continue;
            }

            foreach ($ref->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== $class) {
                    continue;
                }
                $name = $method->getName();
                if (in_array($name, $frameworkMethods, true) || str_starts_with($name, '_')) {
                    continue;
                }
                /*
                 * Skip this action, not the whole controller.
                 *
                 * `continue 3` counted outward past the methods loop to the classes loop, so one
                 * unsafe-looking action abandoned every action declared after it in that
                 * controller. Adding a method with `apply` in its name to SettingsController
                 * silently dropped two of its later actions from the run -- the smoke test has
                 * been quietly checking less than it reported, and saying "all N actions" about
                 * whatever survived.
                 */
                $lower = strtolower($name);
                $skip  = false;
                foreach (self::SKIP as $fragment) {
                    if (str_contains($lower, $fragment) && !in_array($name, self::SHOWN, true)) {
                        $skip = true;
                        break;
                    }
                }
                if ($skip) {
                    continue;
                }

                // Count ALL parameters: bake writes view($id = null) / edit($id = null),
                // optional in the signature but mandatory in practice.
                $params = count($method->getParameters());
                if ($params > 2) {
                    continue;
                }

                $ids = $params > 0 ? $this->idsFor($controller) : [];
                $path = ($prefix !== '' ? $this->dasherize($prefix) . '/' : '')
                      . $this->dasherize($controller) . '/' . Inflector::dasherize($name);

                // The first record and the last: the season that is running has what an old one has not.
                foreach (array_unique([$ids[0] ?? '', $ids[array_key_last($ids) ?? 0] ?? '']) as $id) {
                    $segments = [];
                    foreach ($method->getParameters() as $i => $parameter) {
                        // A wizard loads its record on the first step.
                        $isStep = $parameter->getName() === 'step';
                        $segments[] = $isStep ? '1' : ($i === 0 ? $id : $ids[$i] ?? $id);
                    }
                    $url = '/' . trim($path . '/' . implode('/', $segments), '/');
                    $out[] = ['url' => $url, 'controller' => $controller, 'action' => $name];
                }
            }
        }

        // The site as the others see it: whoever signs in to /admin sees everything there is.
        foreach ($out as $target) {
            if (!str_starts_with($target['url'], '/admin')) {
                foreach (self::READERS as $as) {
                    $out[] = ['as' => $as] + $target;
                }
            }
        }
        $season = $this->memberships()->first()?->get('season_id');
        if ($season !== null) {
            $out[] = [
                'url' => '/seasons/registration-complete/' . $season, 'as' => 'member',
                'controller' => 'SeasonRegistrations', 'action' => 'registerComplete',
            ];
        }

        return $out;
    }

    /** Real primary keys for a controller's likely table, so detail pages resolve. */
    private function idsFor(string $controller): array
    {
        static $cache = [];
        if (isset($cache[$controller])) {
            return $cache[$controller];
        }

        // Every table in the database, listed once per run rather than asked about per alias. A
        // guessed alias with no table behind it resolves to a generic Table, which would throw.
        static $tables = null;

        $aliases = [
            $controller, 'Store' . $controller, 'Club' . $controller, 'Meet' . $controller,
            'Season' . $controller, 'Cms' . $controller, 'Swim' . $controller,
        ];
        foreach ($aliases as $alias) {
            try {
                $table = TableRegistry::getTableLocator()->get($alias);
                $tables ??= array_flip($table->getConnection()->getSchemaCollection()->listTables());
                if (!isset($tables[$table->getTable()])) {
                    continue;
                }
                $key = $table->getPrimaryKey();
                $ids = $table->find()->select([$key])->limit(2)->all()->extract($key)->toList();
                if ($ids) {
                    // Last in the list, the latest; after the two, unless it is one of them.
                    $last = $table->find()->select([$key])->orderByDesc($table->aliasField($key))->first()?->get($key);
                    $ids = array_values(array_unique([...array_diff($ids, [$last]), $last]));
                    return $cache[$controller] = array_map('strval', $ids);
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return $cache[$controller] = ['1'];
    }

    private function controllerFiles(): array
    {
        $out = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(APP . 'Controller'));
        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), 'Controller.php')) {
                $out[] = $file->getRealPath();
            }
        }
        sort($out);

        return $out;
    }

    /** [prefix, controller] from a controller FQCN. */
    private function routeParts(string $class): array
    {
        $parts = explode('\\', preg_replace('/Controller$/', '', str_replace('App\\Controller\\', '', $class)));
        $controller = array_pop($parts);

        return [implode('/', $parts), $controller];
    }

    private function dasherize(string $path): string
    {
        return implode('/', array_map(fn($p) => Inflector::dasherize($p), explode('/', $path)));
    }

    /** @return array<string, int> */
    private function rowCounts(Connection $conn): array
    {
        $out = [];
        foreach ($conn->getSchemaCollection()->listTablesWithoutViews() as $table) {
            try {
                /*
                 * On the connection, not through a Table: this is the physical row count of every
                 * base table, join tables and plugin tables included, many of which have no Table
                 * class -- and where one exists, a finder or a beforeFind could scope the count and
                 * hide the very write this exists to catch. The name is quoted by the driver:
                 * this connection does not quote identifiers on its own (`quoteIdentifiers`).
                 */
                $query = $conn->selectQuery();
                $out[$table] = (int)$query
                    ->select(['c' => $query->func()->count('*')])
                    ->from($conn->getDriver()->quoteIdentifier($table))
                    ->execute()
                    ->fetch('assoc')['c'];
            } catch (\Throwable) {
                // Table vanished mid-run (should not happen); ignore.
            }
        }

        return $out;
    }

    /** @return array<string, string> */
    private function drift(array $before, array $after): array
    {
        $out = [];
        foreach ($after as $table => $count) {
            if (($before[$table] ?? null) !== $count) {
                $out[$table] = ($before[$table] ?? 0) . ' -> ' . $count;
            }
        }

        return $out;
    }
}
