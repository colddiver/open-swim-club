<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Cache\Cache;
use Cake\Database\Connection;
use Cake\Database\Expression\QueryExpression;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Table;
use Cake\Utility\Inflector;
use RuntimeException;
use Throwable;

/**
 * Rows that still name an account which has been deleted, and what may be done about each kind.
 *
 * Deleting a member from their record deletes the `users` row and very little else: the schema
 * cascades three tables, and everything else keeps the id of somebody who no longer exists. After
 * a few hundred bot accounts have been deleted by hand, that is a lot of rows pointing nowhere --
 * blank names in lists, stamps nobody can resolve, logins and links for accounts that are gone.
 *
 * The columns are found the way {@see UserMergeService::referenceColumns()} finds them -- from the
 * database, not the ORM -- so a table added next year is swept the day it exists. Each column then
 * gets one of four treatments:
 *
 *  - **clear**: set the reference to NULL and keep the row. Every who-did-it stamp, and the rows
 *    that carry their own name and stand without an account (a meet swimmer or volunteer is a
 *    person with a name whether or not they have a login; a feedback report is still a report).
 *  - **delete**: remove the row. Things that only mean something for the person: their social
 *    logins, swim-service links, duplicate-finder rulings, practice-guest dismissals, club-event
 *    sign-ups, swim-time import sessions.
 *  - **drafts**: season registrations. The unfinished ones -- not paid, not complete, no payment
 *    line -- are deleted; every other one is kept.
 *  - **keep**: money, history and club records, which are not ours to tidy away: payments,
 *    orders, the audit log, roles held, awards, assets lent out, governing-body registrations.
 *    Listed with the reason, never touched. **Anything not named here is kept**: a column this
 *    class has not been taught about is reported, not guessed at.
 *
 * Deletions go through the table's own class where there is one, entity by entity, so dependents
 * cascade and Change History records them. Clearing a reference is an `updateAll()`, which skips
 * the behaviours on purpose: a WhoDidIt stamp would otherwise put the administrator's id into
 * `modified_by` on rows they did not change.
 *
 * Tables with no Table class here -- CakeDC's `social_accounts`, the Feedback and HereGeocoding
 * plugins' tables, a couple of logs -- are reached through the connection's query builder. That
 * crosses the plugin line in the same way, and for the same reason, as the merge does: a sweep
 * over tables found at run time cannot go through classes it does not know.
 */
class OrphanedUserReferences
{
    use LocatorAwareTrait;

    public const CLEAR = 'clear';
    public const DELETE = 'delete';
    public const DRAFTS = 'drafts';
    public const KEEP = 'keep';

    /** Columns that only record who did something: always cleared. */
    private const STAMPS = ['created_by', 'modified_by', 'sent_by', 'changed_by', 'fulfilled_by'];

    /** What to do with each reference that is not a stamp, by `table.column`. */
    private const POLICY = [
        'social_accounts.user_id' => self::DELETE,
        'user_swim_services.user_id' => self::DELETE,
        'failed_password_attempts.user_id' => self::DELETE,
        'user_import_sessions.user_id' => self::DELETE,
        'card_checkouts.user_id' => self::DELETE,
        'season_practice_guest_dismissals.user_id' => self::DELETE,
        'club_event_participants.user_id' => self::DELETE,
        'meet_participants.user_id' => self::DELETE,
        'user_duplicate_dismissals.user_a_id' => self::DELETE,
        'user_duplicate_dismissals.user_b_id' => self::DELETE,
        'meet_swimmers.user_id' => self::CLEAR,
        'meet_volunteers.user_id' => self::CLEAR,
        'swim_time_entry_swimmers.user_id' => self::CLEAR,
        'feedback_reports.user_id' => self::CLEAR,
        'feedback_report_occurrences.user_id' => self::CLEAR,
        'season_memberships.user_id' => self::DRAFTS,
    ];

    /**
     * References {@see UserMergeService} does not look for, because they are not named like one:
     * the duplicate finder's pairs.
     */
    private const EXTRA_COLUMNS = [
        ['user_duplicate_dismissals', 'user_a_id'],
        ['user_duplicate_dismissals', 'user_b_id'],
    ];

    public const CACHE_CONFIG = 'orphan_count';

    private const COUNT_KEY = 'actionable';

    /** How many ids go into one IN (…). */
    private const CHUNK = 500;

    private Connection $conn;

    public function __construct(?Connection $conn = null)
    {
        $this->conn = $conn ?? $this->fetchTable('Users')->getConnection();
    }

    /**
     * Every column that names a deleted account, with how many rows and what would be done.
     *
     * `rows` is every row naming somebody deleted; `actionable` the part of it a clean-up would
     * change (all of it, except for registrations, where only the drafts go, and kept columns,
     * where none of it does).
     *
     * @return list<array{key: string, table: string, column: string, action: string, rows: int, accounts: int, actionable: int}>
     */
    public function scan(): array
    {
        $out = [];
        foreach ($this->columns() as [$table, $column]) {
            $ids = $this->orphanIds($table, $column);
            if (!$ids) {
                continue;
            }
            $rows = $this->countRows($table, $column, $ids);
            $action = $this->action($table, $column);
            $actionable = match ($action) {
                self::KEEP => 0,
                self::DRAFTS => count($this->draftIds($ids)),
                default => $rows,
            };
            $out[] = [
                'key' => $table . '.' . $column,
                'table' => $table,
                'column' => $column,
                'action' => $action,
                'rows' => $rows,
                'accounts' => count($ids),
                'actionable' => $actionable,
            ];
        }

        return $out;
    }

    /**
     * How many rows a clean-up would change, for the card on the admin's first page. Counted once an
     * hour, and again after a clean-up: scan() reads the description of every table there is.
     */
    public function actionable(): int
    {
        return (int)Cache::remember(
            self::COUNT_KEY,
            fn(): int => (int)array_sum(array_column($this->scan(), 'actionable')),
            self::CACHE_CONFIG,
        );
    }

    /**
     * Clean up the named columns, as {@see self::scan()} describes. A kept column, or a key that
     * does not name a column with orphans, is ignored.
     *
     * Each column in its own transaction: one that fails is logged and the rest go ahead.
     *
     * @param list<string> $keys `table.column`, as scan() gave them.
     * @return array{changed: int, columns: int, failed: list<string>}
     */
    public function clean(array $keys): array
    {
        $wanted = array_flip($keys);
        $result = ['changed' => 0, 'columns' => 0, 'failed' => []];

        foreach ($this->columns() as [$table, $column]) {
            $key = $table . '.' . $column;
            $action = $this->action($table, $column);
            if (!isset($wanted[$key]) || $action === self::KEEP) {
                continue;
            }
            $ids = $this->orphanIds($table, $column);
            if (!$ids) {
                continue;
            }
            try {
                $changed = $this->conn->transactional(fn(): int => $this->apply($table, $column, $action, $ids));
            } catch (Throwable $e) {
                $result['failed'][] = $key;
                Log::error(sprintf('[OrphanedUserReferences] Could not clean %s.', $key), ['exception' => $e]);
                continue;
            }
            $result['changed'] += $changed;
            $result['columns']++;
            Cache::delete(self::COUNT_KEY, self::CACHE_CONFIG);
            Log::info(sprintf(
                '[OrphanedUserReferences] %s: %s %d row(s) naming %d deleted account(s).',
                $key,
                $action,
                $changed,
                count($ids),
            ));
        }

        return $result;
    }

    /** What is done to `$table.$column`. */
    public function action(string $table, string $column): string
    {
        if (in_array($column, self::STAMPS, true)) {
            return self::CLEAR;
        }

        return self::POLICY[$table . '.' . $column] ?? self::KEEP;
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function columns(): array
    {
        $found = (new UserMergeService($this->conn))->referenceColumns();
        $schema = $this->conn->getSchemaCollection();
        $tables = $schema->listTablesWithoutViews();
        foreach (self::EXTRA_COLUMNS as [$table, $column]) {
            if (in_array($table, $tables, true) && $schema->describe($table)->hasColumn($column)) {
                $found[] = [$table, $column];
            }
        }

        return array_values(array_unique($found, SORT_REGULAR));
    }

    /**
     * The ids in `$table.$column` that no account has any more.
     *
     * @return list<string>
     */
    private function orphanIds(string $table, string $column): array
    {
        // On the connection: a sweep over tables found at run time, as the top of this class says.
        $users = $this->conn->selectQuery(['u.id'], ['u' => 'users'])
            ->where(fn(QueryExpression $exp) => $exp->equalFields('u.id', 't.' . $column));

        $rows = $this->conn->selectQuery(['ref' => 't.' . $column], ['t' => $table])
            ->distinct()
            ->where(fn(QueryExpression $exp) => $exp->isNotNull('t.' . $column)->notExists($users))
            ->execute()
            ->fetchAll('assoc');

        return array_map(fn(array $row): string => (string)$row['ref'], $rows);
    }

    /**
     * @param list<string> $ids
     */
    private function countRows(string $table, string $column, array $ids): int
    {
        $n = 0;
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            // On the connection: a sweep over tables found at run time, as the top of this class says.
            $query = $this->conn->selectQuery();
            $query->select(['n' => $query->func()->count('*')])
                ->from($table)
                ->where([$column . ' IN' => $chunk], [$column => 'string[]']);
            $n += (int)$query->execute()->fetchColumn(0);
        }

        return $n;
    }

    /**
     * @param list<string> $ids
     */
    private function apply(string $table, string $column, string $action, array $ids): int
    {
        $model = $this->tableFor($table);
        $changed = 0;

        if ($action === self::DRAFTS) {
            $memberships = $this->fetchTable('SeasonMemberships');
            foreach ($this->draftIds($ids) as $id) {
                $memberships->deleteOrFail($memberships->get($id));
                $changed++;
            }

            return $changed;
        }

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            if ($action === self::CLEAR) {
                // On the connection where a table has no class, and without Change History: both as the top
                // of this class says.
                $changed += $model !== null
                    ? $model->updateAll([$column => null], [$model->aliasField($column) . ' IN' => $chunk])
                    : $this->conn->updateQuery($table)
                        ->set([$column => null])
                        ->where([$column . ' IN' => $chunk], [$column => 'string[]'])
                        ->execute()
                        ->rowCount();
                continue;
            }

            if ($action !== self::DELETE) {
                throw new RuntimeException('Unknown clean-up action ' . $action);
            }
            if ($model === null) {
                // On the connection: a sweep over tables found at run time, as the top of this class says.
                $changed += $this->conn->deleteQuery($table)
                    ->where([$column . ' IN' => $chunk], [$column => 'string[]'])
                    ->execute()
                    ->rowCount();
                continue;
            }
            // Entity by entity, so that dependents cascade (an import session's staged rows) and
            // Change History records each one.
            foreach ($model->find()->where([$model->aliasField($column) . ' IN' => $chunk])->all() as $entity) {
                $model->deleteOrFail($entity);
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * The unfinished registrations among those of `$userIds`: not paid, not complete, and with no
     * payment line against them. Whoever created them, since the person they were for is gone.
     *
     * @param list<string> $userIds
     * @return list<string>
     */
    private function draftIds(array $userIds): array
    {
        $memberships = $this->fetchTable('SeasonMemberships');
        $paid = $this->fetchTable('PaymentItems')->find()
            ->select(['PaymentItems.id'])
            ->where(['PaymentItems.model' => 'SeasonMemberships'])
            ->where(fn(QueryExpression $exp) => $exp->equalFields('PaymentItems.foreign_key', 'SeasonMemberships.id'));

        $out = [];
        foreach (array_chunk($userIds, self::CHUNK) as $chunk) {
            $rows = $memberships->unhydratedFind()
                ->select(['SeasonMemberships.id'])
                ->where([
                    'SeasonMemberships.user_id IN' => $chunk,
                    'SeasonMemberships.is_paid' => false,
                    'SeasonMemberships.is_complete' => false,
                ])
                ->where(fn(QueryExpression $exp) => $exp->notExists($paid))
                ->all();
            foreach ($rows as $row) {
                $out[] = (string)$row['id'];
            }
        }

        return $out;
    }

    /** The application's own Table for `$table`, if it has one; plugin and vendor tables are not. */
    private function tableFor(string $table): ?Table
    {
        $name = Inflector::camelize($table);
        if (!class_exists('App\\Model\\Table\\' . $name . 'Table')) {
            return null;
        }

        return $this->fetchTable($name);
    }
}
