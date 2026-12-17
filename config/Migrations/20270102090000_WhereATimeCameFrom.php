<?php
declare(strict_types=1);

use Cake\Database\Connection;
use Cake\Log\Log;
use Migrations\BaseMigration;

/**
 * Which swim-service identity brought a time, so that taking a wrong identity off an account takes
 * its times and no others; and the whole team code a relay came under, because two clubs of two
 * provinces can share the short one. And an identity on a service is one member's.
 *
 * Nothing is filled in for the rows already there: no record says where they came from.
 */
class WhereATimeCameFrom extends BaseMigration
{
    private const KEY = 'idx_service_identifier_external_id';

    public function up(): void
    {
        $times = $this->table('swim_time_entries');
        if (!$times->hasColumn('source_service')) {
            $times
                ->addColumn('source_service', 'string', [
                    'limit' => 50, 'null' => true, 'default' => null, 'after' => 'save_key',
                    'comment' => 'The swim service it was imported from',
                ])
                ->addColumn('source_external_id', 'string', [
                    'limit' => 100, 'null' => true, 'default' => null, 'after' => 'source_service',
                    'comment' => 'The identity on that service it was fetched through; null for a whole club’s results',
                ])
                ->update();
        }
        $relays = $this->table('meet_relay_teams');
        if (!$relays->hasColumn('team_code')) {
            $relays
                ->addColumn('team_code', 'string', [
                    'limit' => 10, 'null' => true, 'default' => null, 'after' => 'club_code',
                    'comment' => 'The team code of the entry file it came from; null when made here',
                ])
                ->update();
        }
        $this->oneMemberEach();
    }

    /**
     * Where two accounts hold one identity already, which of them is right is for somebody who knows
     * them: the key stays plain, and `bin/cake unique_keys` says which, and makes it unique after.
     */
    private function oneMemberEach(): void
    {
        $links = $this->table('user_swim_services');
        if ($links->hasIndexByName(self::KEY)) {
            return;
        }
        $connection = $this->getAdapter()->getConnection();
        assert($connection instanceof Connection);
        $columns = ['service_identifier', 'external_id'];
        $query = $connection->selectQuery($columns, 'user_swim_services')->groupBy($columns);
        $twice = count(
            $query->having($query->expr()->gt($query->func()->count('*'), 1))->execute()->fetchAll(),
        );
        if ($twice > 0) {
            Log::warning(sprintf(
                '[Migration] %d swim-service identities are linked to more than one account. '
                    . 'To see them: bin/cake unique_keys',
                $twice,
            ));
        }
        $links->addIndex($columns, ['name' => self::KEY, 'unique' => $twice === 0])->update();
    }

    public function down(): void
    {
        if ($this->table('user_swim_services')->hasIndexByName(self::KEY)) {
            $this->table('user_swim_services')->removeIndexByName(self::KEY)->update();
        }
        $this->table('swim_time_entries')->removeColumn('source_service')->removeColumn('source_external_id')->update();
        $this->table('meet_relay_teams')->removeColumn('team_code')->update();
    }
}
