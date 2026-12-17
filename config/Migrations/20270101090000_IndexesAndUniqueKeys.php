<?php
declare(strict_types=1);

use Cake\Database\Connection;
use Cake\Log\Log;
use Migrations\BaseMigration;

/**
 * Indexes for the columns every page filters on, which were read by scanning the whole table, and
 * unique keys where the code already counted on there being one row.
 *
 * Not `season_memberships (user_id, season_id)`: somebody who cancels and comes back has two rows.
 */
class IndexesAndUniqueKeys extends BaseMigration
{
    /** @var list<array{string, list<string>}> table, columns */
    private const INDEXES = [
        // Every find('translations'), of which a page makes several.
        ['content_translations', ['model', 'foreign_key']],
        ['season_memberships', ['user_id', 'season_id']],
        ['season_memberships', ['season_id']],
        ['season_membership_packages', ['season_id']],
        ['season_practices', ['season_id', 'date']],
        ['season_practice_guests', ['season_practice_id']],
        ['season_practices_season_memberships', ['season_membership_id']],
        // Read for the role flags on every signed-in request.
        ['club_coaches', ['user_id', 'season_id']],
        ['club_coaches', ['season_id']],
        ['club_executives', ['user_id', 'season_id']],
        ['club_executives', ['season_id']],
        ['club_coaches_season_practices', ['season_practice_id']],
        ['club_committee_members', ['user_id', 'season_id']],
        ['club_committee_members', ['season_id']],
        ['club_award_recipients', ['user_id']],
        ['club_award_recipients', ['season_id']],
        ['club_events', ['season_id', 'date']],
        ['club_event_participants', ['club_event_id']],
        ['club_event_participants', ['user_id']],
        ['club_news_articles', ['season_id']],
        ['meet_swimmers', ['user_id']],
        ['meet_swimmers', ['email']],
        ['meet_volunteers', ['user_id']],
        ['meet_volunteers', ['email']],
        ['payments', ['user_id']],
        // Every webhook and every return from the card form.
        ['payments', ['provider_transaction_id']],
        // Every reading of the books.
        ['payment_items', ['model', 'foreign_key']],
        ['store_orders', ['user_id']],
        ['store_orders', ['season_id']],
        ['store_products_meets', ['meet_id']],
        ['store_products_seasons', ['season_id']],
    ];

    /** @var list<array{string, list<string>}> table, columns */
    private const UNIQUE = [
        ['season_practices_season_memberships', ['season_practice_id', 'season_membership_id']],
        ['club_coaches_season_practices', ['club_coach_id', 'season_practice_id']],
        ['users', ['username']],
        ['users', ['email']],
    ];

    public function up(): void
    {
        $this->markPresentOnce();
        $this->assignOnce();
        // Any number of accounts may have no address; only one may have the empty one.
        $this->execute("UPDATE users SET email = NULL WHERE email = ''");

        foreach (self::INDEXES as [$table, $columns]) {
            $this->addKey($table, $columns, false);
        }
        foreach (self::UNIQUE as [$table, $columns]) {
            $twice = $this->heldTwice($table, $columns);
            if ($twice > 0) {
                // Which of the two is right is for somebody who knows them, and both may be: a couple
                // from the old site can share a mailbox. The site runs without the key, as it always
                // has, and a container that cannot start helps nobody.
                Log::warning(sprintf(
                    '[Migration] %s (%s): %d value(s) are there more than once, so the key is not unique. '
                        . 'To see them: bin/cake unique_keys',
                    $table,
                    implode(', ', $columns),
                    $twice,
                ));
            }
            $this->addKey($table, $columns, $twice === 0);
        }
    }

    public function down(): void
    {
        foreach ([...self::INDEXES, ...self::UNIQUE] as [$table, $columns]) {
            $name = self::keyName($columns);
            if ($this->table($table)->hasIndexByName($name)) {
                $this->table($table)->removeIndexByName($name)->update();
            }
        }
    }

    /** @param list<string> $columns */
    private function addKey(string $table, array $columns, bool $unique): void
    {
        $name = self::keyName($columns);
        if (!$this->table($table)->hasIndexByName($name)) {
            $this->table($table)->addIndex($columns, ['name' => $name, 'unique' => $unique])->update();
        }
    }

    /** @param list<string> $columns */
    private static function keyName(array $columns): string
    {
        return 'idx_' . implode('_', $columns);
    }

    /** @param list<string> $columns */
    private function heldTwice(string $table, array $columns): int
    {
        $query = $this->connection()->selectQuery($columns, $table)->groupBy($columns);
        foreach ($columns as $column) {
            $query->where([$column . ' IS NOT' => null]);
        }

        return count($query->having($query->newExpr()->gt($query->func()->count('*'), 1))->execute()->fetchAll());
    }

    /** Somebody marked present twice at one practice was there once. The row with a lane is kept. */
    private function markPresentOnce(): void
    {
        $this->execute(
            'DELETE later FROM season_practices_season_memberships later
             JOIN season_practices_season_memberships kept
               ON kept.season_practice_id = later.season_practice_id
              AND kept.season_membership_id = later.season_membership_id
              AND ((kept.lane IS NOT NULL) > (later.lane IS NOT NULL)
                OR ((kept.lane IS NOT NULL) = (later.lane IS NOT NULL) AND kept.id < later.id))',
        );
    }

    /**
     * A coach assigned twice to one practice coached it once. Only a row nobody has paid goes: two
     * that were both paid are money that left twice, and stay for the treasurer to see.
     */
    private function assignOnce(): void
    {
        $this->execute(
            'DELETE later FROM club_coaches_season_practices later
             JOIN club_coaches_season_practices kept
               ON kept.club_coach_id = later.club_coach_id
              AND kept.season_practice_id = later.season_practice_id
              AND (kept.is_paid > later.is_paid OR (kept.is_paid = later.is_paid AND kept.id < later.id))
             WHERE later.is_paid = 0',
        );
    }

    private function connection(): Connection
    {
        /** @var \Cake\Database\Connection $connection */
        $connection = $this->getAdapter()->getConnection();

        return $connection;
    }
}
