<?php
declare(strict_types=1);

use Cake\Database\Connection;
use Cake\Log\Log;
use Migrations\BaseMigration;

/**
 * Somebody coaches a season once, holds each executive role in it once, and sits on each committee
 * once. A double click made two of them, and a second coach is a second payout.
 */
class OneRoleEach extends BaseMigration
{
    /** @var array<string, list<string>> table => what there may be only one of */
    private const KEYS = [
        'club_coaches' => ['user_id', 'season_id'],
        'club_executives' => ['user_id', 'season_id', 'club_executive_role_id'],
        'club_committee_members' => ['user_id', 'season_id', 'club_committee_id'],
    ];

    /** The plain index that says less than the new key does. */
    private const PLAIN = 'idx_user_id_season_id';

    /**
     * Which of two rows is right is for somebody who knows the club (a coach's carries the practices
     * and what was paid for them), so where there are two the index stays plain, and
     * `bin/cake unique_keys` says which they are, and makes it unique after.
     */
    public function up(): void
    {
        foreach (self::KEYS as $name => $columns) {
            $key = 'idx_' . implode('_', $columns);
            $twice = $this->heldTwice($name, $columns);
            if ($twice > 0) {
                Log::warning(sprintf(
                    '[Migration] %s (%s): %d are there more than once, so the key is not unique. '
                        . 'To see them: bin/cake unique_keys',
                    $name,
                    implode(', ', $columns),
                    $twice,
                ));
            }
            $table = $this->table($name);
            if ($table->hasIndexByName($key) && $key !== self::PLAIN) {
                continue;
            }
            if ($twice > 0 && $key === self::PLAIN) {
                continue;
            }
            // Added first: a foreign key needs an index on its column at every moment.
            $temporary = $key === self::PLAIN;
            if ($temporary && $table->hasIndexByName($key)) {
                $table->addIndex(['user_id'], ['name' => 'tmp_user_id'])->update();
                $this->table($name)->removeIndexByName($key)->update();
            }
            $this->table($name)->addIndex($columns, ['name' => $key, 'unique' => $twice === 0])->update();
            $leftover = $temporary ? 'tmp_user_id' : self::PLAIN;
            if ($this->table($name)->hasIndexByName($leftover)) {
                $this->table($name)->removeIndexByName($leftover)->update();
            }
        }
    }

    public function down(): void
    {
        foreach (self::KEYS as $name => $columns) {
            $key = 'idx_' . implode('_', $columns);
            $this->table($name)->addIndex(['user_id'], ['name' => 'tmp_user_id'])->update();
            $this->table($name)->removeIndexByName($key)->update();
            $this->table($name)->addIndex(['user_id', 'season_id'], ['name' => self::PLAIN])->update();
            $this->table($name)->removeIndexByName('tmp_user_id')->update();
        }
    }

    /** @param list<string> $columns */
    private function heldTwice(string $table, array $columns): int
    {
        $connection = $this->getAdapter()->getConnection();
        assert($connection instanceof Connection);
        $query = $connection->selectQuery($columns, $table)->groupBy($columns);

        return count($query->having($query->expr()->gt($query->func()->count('*'), 1))->execute()->fetchAll());
    }
}
