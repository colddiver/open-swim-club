<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Service\Swim\SwimServiceRegistry;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * UserSwimServices Model
 *
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class UserSwimServicesTable extends Table
{
    use OnceOnlyTrait;

    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('user_swim_services');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('Users', ['foreignKey' => 'user_id']);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->uuid('user_id')->notEmptyString('user_id');
        $validator->scalar('service_identifier')->maxLength('service_identifier', 50)->notEmptyString('service_identifier');
        $validator->scalar('external_id')->maxLength('external_id', 100)->notEmptyString('external_id');
        $validator->scalar('display_name')->maxLength('display_name', 200)->allowEmptyString('display_name');
        $validator->dateTime('last_synced_at')->allowEmptyDateTime('last_synced_at');
        return $validator;
    }

    /**
     * Record that this account is this swimmer on this service. One identity is one person's: two
     * accounts under it would each be given the other's times.
     *
     * @return string|null Why not, in words; null when it is linked.
     */
    public function claim(string $userId, string $service, string $externalId, ?string $name = null): ?string
    {
        if (SwimServiceRegistry::getEnabled($service) === null) {
            return __('That swim-time service is turned off.');
        }
        if (!$this->Users->exists(['id' => $userId])) {
            return __('That account is no longer there.');
        }
        $link = $this->find()->where(['service_identifier' => $service, 'external_id' => $externalId])->first();
        if ($link !== null && $link->get('user_id') !== $userId) {
            return __('That identity is already linked to another account. It has to be removed there first.');
        }
        $link ??= $this->newEntity([
            'user_id' => $userId,
            'service_identifier' => $service,
            'external_id' => $externalId,
        ]);
        $link->set('display_name', $name !== null && $name !== '' ? mb_substr($name, 0, 200) : null);

        return $this->save($link) ? null : __('That identity could not be linked.');
    }

    /**
     * Take an identity off an account.
     *
     * @param bool $withTimes Delete the times it brought as well, for one that was somebody else's.
     * @return bool False when the account does not have it, and nothing was touched.
     */
    public function release(string $userId, string $service, string $externalId, bool $withTimes): bool
    {
        return $this->getConnection()->transactional(
            function () use ($userId, $service, $externalId, $withTimes): bool {
                $links = $this->find()->where([
                    'user_id' => $userId,
                    'service_identifier' => $service,
                    'external_id' => $externalId,
                ])->all()->toList();
                $gone = $links !== [];
                $this->deleteManyOrFail($links);
                if ($gone && $withTimes) {
                    $times = $this->Users->getTableLocator()->get('SwimTimeEntries');
                    assert($times instanceof SwimTimeEntriesTable);
                    $times->deleteBroughtBy($userId, $service, $externalId);
                }

                return $gone;
            },
        );
    }

    protected function onceOnlyField(string $message): string
    {
        return 'external_id';
    }
}
