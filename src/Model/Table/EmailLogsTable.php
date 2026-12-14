<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * EmailLogs Model
 *
 * @property \App\Model\Table\EmailTemplatesTable&\Cake\ORM\Association\BelongsTo $EmailTemplates
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $SentBy
 * @property \App\Model\Table\EmailLogClubEventsTable&\Cake\ORM\Association\HasMany $EmailLogClubEvents
 * @method \App\Model\Entity\EmailLog newEmptyEntity()
 * @method \App\Model\Entity\EmailLog newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\EmailLog> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\EmailLog get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\EmailLog findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\EmailLog patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\EmailLog> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\EmailLog|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\EmailLog saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\EmailLog>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\EmailLog>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\EmailLog>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\EmailLog> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\EmailLog>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\EmailLog>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\EmailLog>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\EmailLog> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class EmailLogsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('email_logs');
        $this->setDisplayField('subject');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => ['created' => 'new']]]);

        $this->belongsTo('EmailTemplates', [
            'foreignKey' => 'email_template_id',
        ]);

        $this->belongsTo('SentBy', [
            'className'    => 'Users',
            'foreignKey'   => 'sent_by',
            'propertyName' => 'sent_by_user',
            'joinType'     => 'LEFT',
        ]);

        // The club events a group email announced.
        $this->hasMany('EmailLogClubEvents', [
            'foreignKey' => 'email_log_id',
            'dependent'  => true,
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->notEmptyString('subject');
        $validator->notEmptyString('sent_by');
        $validator->notEmptyString('sent_at');

        return $validator;
    }
}
