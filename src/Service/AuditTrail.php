<?php
declare(strict_types=1);

namespace App\Service;

use AuditStash\Event\AuditCreateEvent;
use AuditStash\Event\AuditDeleteEvent;
use AuditStash\Event\AuditUpdateEvent;
use AuditStash\Event\BaseEvent;
use AuditStash\EventInterface as AuditEvent;
use AuditStash\Model\Behavior\AuditLogBehavior;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Event\EventListenerInterface;
use Cake\Event\EventManager;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Utility\Text;

/**
 * Who changed what, and when.
 *
 * AuditStash's `AuditLog` behaviour writes one `audit_logs` row per saved or deleted entity,
 * with the fields that changed and their values before and after. This is the one place that
 * decides where it is attached, what it never records, and who gets the credit:
 *
 *  - **Every table gets it**, through the `Model.initialize` event rather than a line in each
 *    of 120 table classes, so a table added next year is covered the day it is added. The
 *    exceptions are tables that are themselves logs, caches or staging areas -- see SKIP.
 *  - **Some fields are never written**: timestamps and the WhoDidIt stamps, which say nothing
 *    the row itself does not, and passwords and tokens, which must not sit in a second table in
 *    a second format. A site setting whose key says it is a secret has its value replaced too.
 *  - **A deletion records that it happened**, not what was deleted. The plugin would keep a copy
 *    of the whole row; a member whose record is deleted should not live on in the history.
 *  - **The actor comes from the request.** AppController hands over the signed-in person, the
 *    address behind the proxy and the URL once per request; every row written during that
 *    request carries them. When somebody is signed in *as* somebody else, both names go in.
 *  - **Nothing is recorded from the command line** unless a process asks for it. Migrations,
 *    seeds and the import commands have no "who", and a nightly import would bury the handful
 *    of rows anyone will ever search for. The same is true of the bulk imports an administrator
 *    triggers from the browser, which wrap themselves in {@see self::silenced()}.
 *
 * The screen that reads all this is Admin › Site › Change History.
 */
final class AuditTrail implements EventListenerInterface
{
    /**
     * Tables the trail leaves alone: the trail itself, the migration ledger, tables that are
     * logs already, the staging areas an import fills and empties by the thousand, and the
     * payments people start, most of which are never made.
     */
    private const SKIP = [
        'audit_logs',
        'cake_migrations',
        'cake_seeds',
        'card_checkouts',
        'email_logs',
        'failed_password_attempts',
        'staged_meets',
        'staged_swim_time_entries',
        'staged_swim_time_entry_splits',
        'user_import_sessions',
    ];

    /**
     * Plugins whose tables are not the club's records: the debug toolbar, and the feedback
     * board, which keeps its own history of every report.
     */
    private const SKIP_PLUGINS = ['DebugKit.', 'Feedback.'];

    /**
     * Fields never written to the trail, on any table that has them.
     */
    private const NEVER_RECORDED = [
        'created', 'modified', 'created_by', 'modified_by',
        'password', 'token_expires',
    ];

    /**
     * A field named like this holds a key, whatever the table: what it opens is open to whoever reads the
     * history. The end of the name is what counts: `token_key` is the name of a piece of wording.
     */
    private const KEY_FIELD = '/(^|_)(password|token|secret)$/';

    /**
     * A site setting whose key matches this is a credential: the trail records that it
     * changed, not what it changed to.
     */
    private const SECRET_SETTING = '/secret|password|token|api_key|private_key/i';

    private const REDACTED = '••••••';

    private static int $silenced = 0;

    /**
     * The one registered instance, kept so a second install() can remove it before adding a
     * fresh one -- which is what makes install() idempotent even across an event-manager reset
     * (as the test suite does between cases), where a plain "already installed" flag would leave
     * the listener stranded on a manager nobody uses any more.
     */
    private static ?self $listener = null;

    /**
     * What the current request knows about who is acting; see {@see self::actor()}.
     *
     * @var array<string, mixed>
     */
    private static array $meta = [];

    /**
     * @return array<string, string>
     */
    public function implementedEvents(): array
    {
        return [
            'Model.initialize' => 'attach',
            'AuditStash.beforeLog' => 'beforeLog',
        ];
    }

    /**
     * Put the trail in place, once per process.
     *
     * Application::bootstrap() calls this for the site; a test that drives the ORM directly
     * calls it too, because the application does not bootstrap until a request is dispatched.
     */
    public static function install(): void
    {
        $manager = EventManager::instance();
        if (self::$listener !== null) {
            $manager->off(self::$listener);
        }
        self::$listener = new self();
        $manager->on(self::$listener);
    }

    // ── Per request ───────────────────────────────────────────────────────────

    /**
     * Who is acting, for every row written until the request ends.
     *
     * @param array<string, mixed> $meta `user_id`, `user_name`, `ip`, `url`, `impersonated_by`.
     */
    public static function actor(array $meta): void
    {
        self::$meta = $meta;
    }

    /**
     * Run a bulk process without recording it.
     *
     * For an import an administrator triggers from the browser: hundreds of rows that say only
     * that the import ran. The person and the moment are still known -- the import's own log
     * line says so -- and the trail stays about the changes people make one at a time.
     */
    public static function silenced(callable $work): mixed
    {
        self::$silenced++;
        try {
            return $work();
        } finally {
            self::$silenced--;
        }
    }

    /**
     * Record a deletion made without the entity, which the behaviour never sees.
     */
    public static function deleted(Table $table, string $id, string $name): void
    {
        if (!self::recording() || !$table->hasBehavior('AuditLog')) {
            return;
        }
        $event = new AuditDeleteEvent(Text::uuid(), $id, $table->getTable(), null, [], $name);
        $event->setMetaInfo(self::$meta);
        $behavior = $table->getBehavior('AuditLog');
        assert($behavior instanceof AuditLogBehavior);
        $behavior->persister()->logEvents([$event]);
    }

    /**
     * Whether anything written right now would be recorded.
     */
    public static function recording(): bool
    {
        if (self::$silenced > 0) {
            return false;
        }

        return PHP_SAPI !== 'cli' || (bool)Configure::read('AuditTrail.cli');
    }

    // ── Listeners ────────────────────────────────────────────────────────────

    /**
     * `Model.initialize`: every table gets the behaviour as it is built.
     */
    public function attach(EventInterface $event): void
    {
        $table = $event->getSubject();
        if (!$table instanceof Table || $table->hasBehavior('AuditLog') || self::skips($table)) {
            return;
        }

        $table->addBehavior('AuditStash.AuditLog', [
            'blacklist' => array_values(array_unique([
                ...self::NEVER_RECORDED,
                ...array_filter($table->getSchema()->columns(), self::isKey(...)),
            ])),
        ]);
    }

    public static function isKey(string $field): bool
    {
        return preg_match(self::KEY_FIELD, $field) === 1;
    }

    /**
     * `AuditStash.beforeLog`: drop what should not be recorded, redact what should not be
     * readable, name the table the way the history always has, and say who did it.
     *
     * @param list<\AuditStash\EventInterface> $logs
     */
    public function beforeLog(EventInterface $event, array $logs): void
    {
        if (!self::recording()) {
            $event->setData('logs', []);

            return;
        }

        $kept = [];
        $subject = $event->getSubject();
        foreach ($logs as $log) {
            $log = $subject instanceof Table ? self::recast($log, $subject) : $log;
            $log->setMetaInfo(self::$meta + $log->getMetaInfo());
            $kept[] = $log;
        }
        $event->setData('logs', $kept);
    }

    // ── Internals ────────────────────────────────────────────────────────────

    public static function skips(Table $table): bool
    {
        $alias = $table->getRegistryAlias();
        foreach (self::SKIP_PLUGINS as $prefix) {
            if (str_starts_with($alias, $prefix)) {
                return true;
            }
        }

        return in_array($table->getTable(), self::SKIP, true);
    }

    /**
     * The event as the history records it.
     *
     * The plugin names a row's source by the table's registry alias (`SiteSettings`), where the
     * history -- its filters, its labels, the rows already in it, and the redaction below -- has
     * always used the table name (`site_settings`). A deletion keeps no copy of the row, and a
     * credential in `site_settings` is recorded as having changed and nothing more.
     *
     * The event has no setters for any of this, so a copy is built in its place.
     */
    private static function recast(AuditEvent $log, Table $subject): AuditEvent
    {
        if (
            !$log instanceof AuditCreateEvent
            && !$log instanceof AuditUpdateEvent
            && !$log instanceof AuditDeleteEvent
        ) {
            return $log;
        }

        $source = self::tableName($log->getSourceName(), $subject);
        $parent = $log->getParentSourceName();
        $parent = $parent === null ? null : self::tableName($parent, $subject);

        if ($log instanceof AuditDeleteEvent) {
            $copy = new AuditDeleteEvent(
                $log->getTransactionId(),
                $log->getId(),
                $source,
                $parent,
                [],
                $log->getDisplayValue(),
            );
        } else {
            [$changed, $original] = self::redacted($source, $log);
            $copy = new ($log::class)(
                $log->getTransactionId(),
                $log->getId(),
                $source,
                $changed,
                $original,
                $log->getEntity(),
                $log->getDisplayValue(),
            );
            if ($parent !== null) {
                $copy->setParentSourceName($parent);
            }
        }
        $copy->setMetaInfo($log->getMetaInfo());

        return $copy;
    }

    /**
     * The table name behind a registry alias: the table that raised the event, or one the
     * locator has built (a parent, in an associated save).
     */
    private static function tableName(string $alias, Table $subject): string
    {
        if ($alias === $subject->getRegistryAlias()) {
            return $subject->getTable();
        }
        $locator = TableRegistry::getTableLocator();

        return $locator->exists($alias) ? $locator->get($alias)->getTable() : $alias;
    }

    /**
     * Values with the keys inside them replaced, as in `users.additional_data`.
     *
     * @param array<string, mixed>|null $values
     * @return array<string, mixed>|null
     */
    private static function withoutKeys(?array $values): ?array
    {
        if ($values !== null) {
            array_walk_recursive($values, function (mixed &$value, int|string $field): void {
                $value = $value !== null && self::isKey((string)$field) ? self::REDACTED : $value;
            });
        }

        return $values;
    }

    /**
     * The changed and original values, with a secret site setting's value replaced.
     *
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null}
     */
    private static function redacted(string $source, BaseEvent $log): array
    {
        $original = $log->getOriginal();
        $changed = $log->getChanged();
        if ($source !== 'site_settings') {
            return [self::withoutKeys($changed), self::withoutKeys($original)];
        }

        // An update carries only what changed, which is the value and not the key; the entity
        // the behaviour attached still knows which setting it is.
        $key = (string)(
            $log->getEntity()?->get('setting_key')
            ?? $changed['setting_key']
            ?? $original['setting_key']
            ?? ''
        );
        if ($key === '' || !preg_match(self::SECRET_SETTING, $key)) {
            return [$changed, $original];
        }

        foreach ([&$original, &$changed] as &$values) {
            if (is_array($values) && array_key_exists('setting_value', $values) && $values['setting_value'] !== null) {
                $values['setting_value'] = self::REDACTED;
            }
        }
        unset($values);

        return [$changed, $original];
    }
}
