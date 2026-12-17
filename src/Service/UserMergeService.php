<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Database\Connection;
use Cake\Database\Schema\Collection;
use Cake\Database\Schema\TableSchema;
use Cake\Database\Schema\TableSchemaInterface;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Merges a duplicate user account into another, re-associating every piece of
 * related content and then deleting the duplicate.
 *
 * Re-association is driven by the actual database schema: every char(36)/
 * varchar(36) column named user_id / created_by / modified_by / sent_by /
 * changed_by / fulfilled_by / decided_by / assigned_to holds a users.id UUID, so those are the
 * columns we repoint. Look-alike columns such as meet_swimmer_id or
 * meet_swimmer_registration_id reference OTHER tables and are deliberately
 * excluded by the name whitelist.
 */
class UserMergeService
{
    use LocatorAwareTrait;

    /**
     * Column names (of type char(36)/varchar(36)) that store a users.id UUID.
     */
    private const USER_REF_COLUMNS = [
        'user_id', 'created_by', 'modified_by', 'sent_by', 'changed_by', 'fulfilled_by', 'decided_by',
        'assigned_to',
    ];

    /**
     * Content the loser owns, for the review-page summary: table name => the Table that counts
     * it, by its `user_id`. Keyed by table name because that is what the labels are keyed by.
     */
    private const CONTENT_TABLES = [
        'season_memberships'                 => 'SeasonMemberships',
        'store_orders'                       => 'StoreOrders',
        'payments'                           => 'Payments',
        'club_coaches'                       => 'ClubCoaches',
        'club_executives'                    => 'ClubExecutives',
        'club_committee_members'             => 'ClubCommitteeMembers',
        'club_event_participants'            => 'ClubEventParticipants',
        'club_award_recipients'              => 'ClubAwardRecipients',
        'club_assets'                        => 'ClubAssets',
        'meet_participants'                  => 'MeetParticipants',
        'meet_swimmers'                      => 'MeetSwimmers',
        'meet_volunteers'                    => 'MeetVolunteers',
        'social_accounts'                    => 'CakeDC/Users.SocialAccounts',
        'club_governing_body_registrations'  => 'ClubGoverningBodyRegistrations',
        'user_swim_services'                 => 'UserSwimServices',
    ];

    /**
     * @var array<array{0: string, 1: string}>|null
     */
    private ?array $referenceColumns = null;

    /**
     * Each table's schema, as read by referenceColumns(), for dedupeForColumn() to reuse.
     *
     * @var array<string, \Cake\Database\Schema\TableSchemaInterface>
     */
    private array $schemas = [];

    /**
     * @var array<string, int>
     */
    private array $dropped = [];

    public function __construct(private Connection $conn)
    {
    }

    /**
     * All (table, column) pairs across the schema that hold a users.id UUID.
     *
     * The whole point of this service is to find user references the application has *not*
     * modelled -- tables with no Table class, columns no association names -- so it asks the
     * database what exists rather than the ORM what is mapped. Through an uncached schema
     * collection: a cached description from before the last migration would miss a column and
     * leave its rows pointing at an account that no longer exists.
     *
     * @return array<array{0:string,1:string}>
     */
    public function referenceColumns(): array
    {
        if ($this->referenceColumns !== null) {
            return $this->referenceColumns;
        }

        $collection = new Collection($this->conn);
        $tables = $collection->listTablesWithoutViews();
        sort($tables);

        $found = [];
        foreach ($tables as $table) {
            $schema = $collection->describe($table);
            $this->schemas[$table] = $schema;
            $columns = array_intersect(self::USER_REF_COLUMNS, $schema->columns());
            sort($columns);
            foreach ($columns as $column) {
                if ($this->holdsUuid($schema, $column)) {
                    $found[] = [$table, $column];
                }
            }
        }

        return $this->referenceColumns = $found;
    }

    /**
     * Count of content rows a user directly owns, per table name (only > 0).
     *
     * @return array<string,int>
     */
    public function contentSummary(string $userId): array
    {
        $out = [];
        foreach (self::CONTENT_TABLES as $table => $alias) {
            $model = $this->fetchTable($alias);
            $n = $model->find()->where([$model->aliasField('user_id') => $userId])->count();
            if ($n > 0) {
                $out[$table] = $n;
            }
        }

        return $out;
    }

    /**
     * {@see self::contentSummary()} for many users at once: one grouped query per table rather
     * than one per table per user, for the screens that weigh hundreds of accounts together.
     *
     * @param list<string> $userIds
     * @return array<string, array<string,int>> user id => table name => rows (only users holding any)
     */
    public function contentSummaries(array $userIds): array
    {
        $out = [];
        if (!$userIds) {
            return $out;
        }
        foreach (self::CONTENT_TABLES as $table => $alias) {
            $model = $this->fetchTable($alias);
            $userCol = $model->aliasField('user_id');
            $query = $model->unhydratedFind();
            $rows = $query
                ->select(['uid' => $userCol, 'n' => $query->func()->count('*')])
                ->where([$userCol . ' IN' => $userIds])
                ->groupBy([$userCol])
                ->all();
            foreach ($rows as $row) {
                $out[(string)$row['uid']][$table] = (int)$row['n'];
            }
        }

        return $out;
    }

    /**
     * Rows of the removed account the last merge deleted, because the kept account has one for the same
     * thing: table => rows.
     *
     * @return array<string, int>
     */
    public function dropped(): array
    {
        return $this->dropped;
    }

    /**
     * Merge $loserId into $survivorId: repoint all related content, apply the
     * chosen field values to the survivor, then delete the loser.
     *
     * @param array<string,mixed> $columnValues users columns to set on the survivor
     * @return array<string,int> table.column => rows repointed
     */
    public function merge(string $survivorId, string $loserId, array $columnValues = []): array
    {
        $moved = [];
        $this->dropped = [];

        $this->conn->transactional(function () use ($survivorId, $loserId, $columnValues, &$moved) {
            // 0. The duplicate finder's rulings, which are pairs and so cannot be repointed one
            //    column at a time like everything below.
            $repointed = $this->repointDismissals($survivorId, $loserId);
            if ($repointed > 0) {
                $moved['user_duplicate_dismissals'] = $repointed;
            }

            $this->moveCoaching($survivorId, $loserId);

            // 1. Repoint every user reference from the loser to the survivor.
            foreach ($this->referenceColumns() as [$table, $col]) {
                $this->dedupeForColumn($table, $col, $survivorId, $loserId);
                // Raw, and deliberately so. The tables are whatever referenceColumns() found at
                // run time, and some have no Table class (junctions, plugin tables). That reach is
                // the point: it writes into the Feedback plugin's tables, crossing the plugin
                // boundary on purpose so a merged person keeps the reports they filed, and it
                // repoints audit_logs.user_id so the history of what the duplicate did follows
                // the person. Nothing written here is itself recorded in Change History.
                // Identifiers come from the schema, never from input; values are bound.
                $affected = $this->conn->execute(
                    "UPDATE `$table` SET `$col` = :s WHERE `$col` = :l",
                    ['s' => $survivorId, 'l' => $loserId]
                )->rowCount();
                if ($affected > 0) {
                    $moved["$table.$col"] = $affected;
                }
            }

            // The history of the account itself names it by its id, not in a column of users.
            $history = $this->fetchTable('AuditLogs')->updateAll(
                ['primary_key' => $survivorId],
                ['source' => 'users', 'primary_key' => $loserId],
            );
            if ($history > 0) {
                $moved['audit_logs.primary_key'] = $history;
            }

            // 2. Remove the loser BEFORE applying merged values, so the survivor
            //    may safely inherit a unique field (e.g. email/username).
            // deleteAll(), not delete($entity): an entity delete would run Proffer's afterDelete,
            // which removes the loser's photo files -- the very files the survivor may be about
            // to inherit in step 3 -- and cascade into the associations just repointed by hand.
            // Change History is told by hand too.
            $users = $this->fetchTable('Users');
            $loser = $users->unhydratedFind()->select(['username', 'email'])->where(['id' => $loserId])->first();
            $users->deleteAll(['id' => $loserId]);
            AuditTrail::deleted($users, $loserId, sprintf('%s (%s)', $loser['username'] ?? '', $loser['email'] ?? ''));

            // 3. Apply the chosen field values to the surviving account.
            if ($columnValues) {
                // Column names come from a hardcoded whitelist in
                // UsersController::resolveFieldValues() — request data only picks
                // *which* account each value is taken from, never a column name.
                // updateAll() rather than a save: it binds each value with its
                // column's type and skips validation and the Proffer/PhotoCleanup
                // hooks, which would treat an inherited photo_dir as an upload to
                // process. Like the rest of the merge, the survivor's new values
                // are not recorded in Change History.
                $users->updateAll($columnValues, ['id' => $survivorId]);
            }
        });

        return $moved;
    }

    /**
     * Move the duplicate finder's rulings about the loser onto the survivor.
     *
     * `user_duplicate_dismissals` holds pairs, smaller id first, unique as a pair -- so its two
     * columns are left out of USER_REF_COLUMNS: repointing them one at a time could turn a pair
     * round, make a pair of the survivor with itself, or record a pair twice the other way round,
     * none of which the unique index catches. Each row is decided here instead: a pair of the two
     * merged accounts is dropped, as is one the survivor already has; the rest are repointed in
     * order. Through the Table's updateAll()/deleteAll(), so, like the rest of the merge, nothing
     * here reaches Change History.
     *
     * @return int Rulings repointed.
     */
    private function repointDismissals(string $survivor, string $loser): int
    {
        $table = $this->fetchTable('UserDuplicateDismissals');
        $rows = $table->unhydratedFind()
            ->select(['id', 'user_a_id', 'user_b_id'])
            ->where(['OR' => ['user_a_id' => $loser, 'user_b_id' => $loser]])
            ->orderBy(['id' => 'ASC'])
            ->all();

        $repointed = 0;
        foreach ($rows as $row) {
            $other = $row['user_a_id'] === $loser ? $row['user_b_id'] : $row['user_a_id'];
            $pair = strcmp($survivor, $other) <= 0
                ? ['user_a_id' => $survivor, 'user_b_id' => $other]
                : ['user_a_id' => $other, 'user_b_id' => $survivor];

            // Not in Change History, as the rest of a merge.
            if ($other === $survivor || $other === $loser || $table->exists($pair)) {
                $table->deleteAll(['id' => $row['id']]);
                continue;
            }
            $table->updateAll($pair, ['id' => $row['id']]);
            $repointed++;
        }

        return $repointed;
    }

    /**
     * Where both accounts coached one season, put the practices on the survivor's row before the other
     * goes: the practices are what a coach is owed for, and the payments name them. One that both had
     * is kept once, as the paid one.
     */
    private function moveCoaching(string $survivor, string $loser): void
    {
        $coaches = $this->fetchTable('ClubCoaches');
        $assignments = $this->fetchTable('ClubCoachesSeasonPractices');
        $kept = $coaches->unhydratedFind()
            ->select(['id', 'season_id'])->where(['user_id' => $survivor])
            ->all()->combine('season_id', 'id')->toArray();
        $going = $coaches->unhydratedFind()->select(['id', 'season_id'])->where(['user_id' => $loser])->all();
        foreach ($going as $row) {
            $keptId = $kept[$row['season_id']] ?? null;
            if ($keptId === null) {
                continue;
            }
            foreach ($assignments->unhydratedFind()->where(['club_coach_id' => $row['id']])->all() as $practice) {
                $same = ['club_coach_id' => $keptId, 'season_practice_id' => $practice['season_practice_id']];
                // Not in Change History, as the rest of a merge.
                if ($practice['is_paid']) {
                    $assignments->deleteAll($same + ['is_paid' => false]);
                }
                if ($assignments->exists($same)) {
                    $assignments->deleteAll(['id' => $practice['id']]);
                    continue;
                }
                $assignments->updateAll(['club_coach_id' => $keptId], ['id' => $practice['id']]);
            }
        }
    }

    /**
     * Before repointing, delete loser rows that would collide with an existing
     * survivor row on any UNIQUE index (or PK) containing the user column —
     * otherwise the UPDATE would raise a duplicate-key error.
     */
    private function dedupeForColumn(string $table, string $col, string $survivor, string $loser): void
    {
        $schema = $this->schemas[$table] ?? (new Collection($this->conn))->describe($table);

        $keyTypes = [TableSchema::CONSTRAINT_PRIMARY, TableSchema::CONSTRAINT_UNIQUE];
        foreach ($schema->constraints() as $name) {
            $constraint = $schema->getConstraint($name);
            $cols = $constraint['columns'] ?? [];
            if (!in_array($constraint['type'] ?? null, $keyTypes, true) || !in_array($col, $cols, true)) {
                continue;
            }
            $siblings = array_values(array_filter($cols, fn($c) => $c !== $col));
            $on = "w.`$col` = :s";
            foreach ($siblings as $s) {
                // NULL-safe comparison so nullable key parts collide correctly.
                $on .= " AND w.`$s` <=> l.`$s`";
            }
            // Multi-table DELETE with a self-join -- MySQL/MariaDB syntax the ORM cannot
            // express. Drops loser rows whose unique key the survivor already occupies.
            $deleted = $this->conn->execute(
                "DELETE l FROM `$table` l JOIN `$table` w ON $on WHERE l.`$col` = :l",
                ['s' => $survivor, 'l' => $loser]
            )->rowCount();
            if ($deleted > 0) {
                $this->dropped[$table] = ($this->dropped[$table] ?? 0) + $deleted;
            }
        }
    }

    /**
     * Whether a column is shaped like a users.id: char(36) (which CakePHP reads as a uuid) or
     * varchar(36). An integer `created_by` belongs to some other table's scheme of things.
     */
    private function holdsUuid(TableSchemaInterface $schema, string $column): bool
    {
        $type = $schema->getColumnType($column);
        if ($type === TableSchemaInterface::TYPE_UUID) {
            return true;
        }
        $length = $schema->getColumn($column)['length'] ?? null;

        return in_array($type, [TableSchemaInterface::TYPE_STRING, TableSchemaInterface::TYPE_CHAR], true)
            && (int)$length === 36;
    }
}
