<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Which club events a group email announced (see migration 20261213120000).
 *
 * @property \App\Model\Table\EmailLogsTable&\Cake\ORM\Association\BelongsTo $EmailLogs
 * @property \App\Model\Table\ClubEventsTable&\Cake\ORM\Association\BelongsTo $ClubEvents
 * @method \App\Model\Entity\EmailLogClubEvent newEmptyEntity()
 * @method \App\Model\Entity\EmailLogClubEvent newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\EmailLogClubEvent> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\EmailLogClubEvent get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\EmailLogClubEvent findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\EmailLogClubEvent patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\EmailLogClubEvent> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\EmailLogClubEvent|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\EmailLogClubEvent saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\EmailLogClubEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\EmailLogClubEvent>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\EmailLogClubEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\EmailLogClubEvent> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\EmailLogClubEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\EmailLogClubEvent>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\EmailLogClubEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\EmailLogClubEvent> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class EmailLogClubEventsTable extends Table
{
    /**
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('email_log_club_events');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => ['created' => 'new']]]);

        $this->belongsTo('EmailLogs', [
            'foreignKey' => 'email_log_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('ClubEvents', [
            'foreignKey' => 'club_event_id',
            'joinType' => 'INNER',
        ]);
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator->integer('email_log_id')->notEmptyString('email_log_id');
        $validator->integer('club_event_id')->notEmptyString('club_event_id');

        return $validator;
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsIn(['email_log_id'], 'EmailLogs'), ['errorField' => 'email_log_id']);
        $rules->add($rules->existsIn(['club_event_id'], 'ClubEvents'), ['errorField' => 'club_event_id']);
        $rules->add($rules->isUnique(['email_log_id', 'club_event_id']), ['errorField' => 'club_event_id']);

        return $rules;
    }
}
