<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Lib\PlainText;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;

/**
 * The change history. Written by AuditStash's table persister (configured in config/app.php),
 * read by the admin screen, never edited.
 *
 * No Timestamp behaviour: the persister stamps `created` with the moment the change was
 * committed. No WhoDidIt: `user_id` is the person who made the change, not the row.
 *
 * @method \App\Model\Entity\AuditLog newEmptyEntity()
 * @method \App\Model\Entity\AuditLog newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\AuditLog> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\AuditLog get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\AuditLog findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\AuditLog patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\AuditLog> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\AuditLog|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\AuditLog saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\AuditLog>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\AuditLog>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\AuditLog>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\AuditLog> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\AuditLog>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\AuditLog>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\AuditLog>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\AuditLog> deleteManyOrFail(iterable $entities, array $options = [])
 */
class AuditLogsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('audit_logs');
        $this->setPrimaryKey('id');
    }

    /**
     * Every entry for one record, newest first.
     *
     * @param array{source: string, id: string} $options
     */
    public function findForRecord(SelectQuery $query, array $options): SelectQuery
    {
        return $query
            ->where(['AuditLogs.source' => $options['source'], 'AuditLogs.primary_key' => $options['id']])
            ->orderBy(['AuditLogs.created' => 'DESC', 'AuditLogs.id' => 'DESC']);
    }

    /**
     * Give the rows that only have a name the account it belongs to, where one account alone has it.
     *
     * From October 2026 to January 2027 the history kept who acted by name only, and the screen's filter
     * and an account merge both go by the account.
     *
     * @return int How many rows.
     */
    public function nameTheirAccounts(): int
    {
        $accounts = [];
        $users = (new Table(['table' => 'users', 'alias' => 'People', 'connection' => $this->getConnection()]))
            ->unhydratedFind()
            ->select(['id', 'first_name', 'last_name', 'username']);
        foreach ($users as $user) {
            $name = trim($user['first_name'] . ' ' . $user['last_name']) ?: (string)$user['username'];
            $accounts[PlainText::fold($name)][] = $user['id'];
        }

        $unnamed = ['user_id IS' => null, 'user_name IS NOT' => null];
        $given = 0;
        foreach ($this->unhydratedFind()->select(['user_name'])->where($unnamed)->distinct()->all() as $row) {
            $theirs = $accounts[PlainText::fold($row['user_name'])] ?? [];
            if (count($theirs) === 1) {
                // Change History has no history of its own.
                $given += $this->updateAll(['user_id' => $theirs[0]], ['user_name' => $row['user_name']] + $unnamed);
            }
        }

        return $given;
    }
}
