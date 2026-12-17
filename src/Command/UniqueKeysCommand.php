<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Database\Schema\Collection;
use Cake\Database\Schema\TableSchema;

/**
 * Finish what the migrations IndexesAndUniqueKeys and WhereATimeCameFrom could not: where a value was already there twice,
 * it left the index without its unique key. This says which values those are, and once there are
 * none, makes the key unique. Safe to run at any time; it changes no row.
 */
class UniqueKeysCommand extends Command
{
    /** Table class => the columns there may be only one of. The index is idx_<columns>. */
    public const KEYS = [
        ['Users', ['username']],
        ['Users', ['email']],
        ['SeasonPracticesSeasonMemberships', ['season_practice_id', 'season_membership_id']],
        ['ClubCoachesSeasonPractices', ['club_coach_id', 'season_practice_id']],
        ['UserSwimServices', ['service_identifier', 'external_id']],
        ['ClubCoaches', ['user_id', 'season_id']],
        ['ClubExecutives', ['user_id', 'season_id', 'club_executive_role_id']],
        ['ClubCommitteeMembers', ['user_id', 'season_id', 'club_committee_id']],
    ];

    public static function getDescription(): string
    {
        return 'Make the keys unique that a migration could not, because of values held twice.';
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription(static::getDescription());
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $left = 0;
        foreach (self::KEYS as [$alias, $columns]) {
            $model = $this->fetchTable($alias);
            $table = $model->getTable();
            $label = $table . ' (' . implode(', ', $columns) . ')';
            $name = 'idx_' . implode('_', $columns);

            // Uncached: a cached description is from before the key changed.
            $schema = (new Collection($model->getConnection()))->describe($table);
            if (($schema->getConstraint($name)['type'] ?? null) === TableSchema::CONSTRAINT_UNIQUE) {
                $io->out($label . ': unique.');
                continue;
            }

            $query = $model->unhydratedFind();
            foreach ($columns as $column) {
                $query->where([$column . ' IS NOT' => null]);
            }
            $twice = $query->select($columns)
                ->select(['n' => $query->func()->count('*')])
                ->groupBy($columns)
                ->having(['n >' => 1])
                ->all();
            if (!$twice->isEmpty()) {
                $left++;
                $io->warning($label . ': these are there more than once.');
                foreach ($twice as $row) {
                    $n = array_pop($row);
                    $io->out('  ' . implode(', ', array_map(strval(...), $row)) . ' × ' . $n);
                }
                continue;
            }

            // DDL, which the query builder does not write. The names are from the list above.
            $drop = in_array($name, $schema->indexes(), true) ? "DROP INDEX `$name`, " : '';
            $model->getConnection()->execute(
                "ALTER TABLE `$table` {$drop}ADD UNIQUE KEY `$name` (`" . implode('`, `', $columns) . '`)',
            );
            $io->success($label . ': now unique.');
        }

        if ($left > 0) {
            $io->out('Once they are sorted out, run this again. Two people who share a mailbox can stay as they');
            $io->out('are: everything works without the key, which only stops two sign-ups in the same instant.');
        }

        return $left === 0 ? static::CODE_SUCCESS : static::CODE_ERROR;
    }
}
