<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;

/**
 * MeetRelayTeams Model
 *
 * @property \App\Model\Table\MeetSessionEventsTable&\Cake\ORM\Association\BelongsTo $MeetSessionEvents
 * @property \App\Model\Table\MeetRelayTeamMembersTable&\Cake\ORM\Association\HasMany $MeetRelayTeamMembers
 * @method \App\Model\Entity\MeetRelayTeam newEmptyEntity()
 * @method \App\Model\Entity\MeetRelayTeam newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetRelayTeam> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetRelayTeam get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetRelayTeam findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetRelayTeam patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetRelayTeam> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetRelayTeam|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetRelayTeam saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRelayTeam>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRelayTeam>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRelayTeam>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRelayTeam> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRelayTeam>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRelayTeam>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRelayTeam>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRelayTeam> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class MeetRelayTeamsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_relay_teams');
        $this->setDisplayField('team_name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->belongsTo('MeetSessionEvents', [
            'foreignKey' => 'meet_session_event_id',
            'joinType'   => 'INNER',
        ]);

        $this->hasMany('MeetRelayTeamMembers', [
            'foreignKey'       => 'meet_relay_team_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
            'sort'             => ['MeetRelayTeamMembers.position' => 'ASC'],
        ]);
    }

    /**
     * Make the team's saved time, if it has one, that of the swimmers now in the team.
     *
     * A guest is linked by the registration alone: results are read by the account.
     */
    public function updateSavedTime(int $teamId): void
    {
        $entries = TableRegistry::getTableLocator()->get('SwimTimeEntries');
        $entry = $entries->find()->where(['SwimTimeEntries.meet_relay_team_id' => $teamId])->first();
        if ($entry === null) {
            return;
        }
        $swimmers = $this->MeetRelayTeamMembers->find()
            ->contain(['MeetSwimmers'])
            ->where(['MeetRelayTeamMembers.meet_relay_team_id' => $teamId])
            ->orderBy(['MeetRelayTeamMembers.position' => 'ASC'])
            ->all();

        $links = TableRegistry::getTableLocator()->get('SwimTimeEntrySwimmers');
        // Change History has the links that replace them.
        $links->deleteAll(['swim_time_entry_id' => $entry->get('id')]);
        foreach ($swimmers as $member) {
            $links->saveOrFail($links->newEntity([
                'swim_time_entry_id' => $entry->get('id'),
                'meet_swimmer_id' => $member->get('meet_swimmer_id'),
                'user_id' => $member->get('meet_swimmer')->get('user_id'),
            ]));
        }
        $entries->saveOrFail($entry->set('club_code', $this->get($teamId)->get('club_code')));
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->nonNegativeInteger('meet_session_event_id')
            ->requirePresence('meet_session_event_id', 'create')
            ->notEmptyString('meet_session_event_id');

        $validator
            ->scalar('team_name')
            ->maxLength('team_name', 100)
            ->allowEmptyString('team_name');

        $validator
            ->scalar('club_code')
            ->maxLength('club_code', 20)
            ->allowEmptyString('club_code');

        $validator
            ->nonNegativeInteger('seed_time')
            ->allowEmptyString('seed_time');

        return $validator;
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsIn('meet_session_event_id', 'MeetSessionEvents'));
        return $rules;
    }
}
