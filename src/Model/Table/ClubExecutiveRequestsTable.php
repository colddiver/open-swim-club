<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\ClubExecutiveRequest;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Changes to who the executives are, asked for and not decided yet, or decided (App\Service\ExecutiveChanges).
 *
 * @property \App\Model\Table\ClubExecutiveRolesTable&\Cake\ORM\Association\BelongsTo $ClubExecutiveRoles
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsTo $Seasons
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $CreatedBy
 * @method \App\Model\Entity\ClubExecutiveRequest newEmptyEntity()
 * @method \App\Model\Entity\ClubExecutiveRequest newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubExecutiveRequest> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubExecutiveRequest get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubExecutiveRequest patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method \App\Model\Entity\ClubExecutiveRequest|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubExecutiveRequest saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class ClubExecutiveRequestsTable extends Table
{
    use OnceOnlyTrait;

    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('club_executive_requests');
        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt', ['modified_by' => null]);
        $this->belongsTo('ClubExecutiveRoles', ['foreignKey' => 'club_executive_role_id', 'joinType' => 'INNER']);
        $this->belongsTo('Users', ['foreignKey' => 'user_id', 'joinType' => 'INNER']);
        $this->belongsTo('Seasons', ['foreignKey' => 'season_id', 'joinType' => 'INNER']);
    }

    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->requirePresence(['season_id', 'user_id', 'club_executive_role_id', 'wants'], 'create')
            ->nonNegativeInteger('season_id')
            ->notEmptyString('user_id', __('Choose somebody.'))
            ->nonNegativeInteger('club_executive_role_id')
            ->inList('wants', [ClubExecutiveRequest::ADD, ClubExecutiveRequest::REMOVE]);
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsIn('club_executive_role_id', 'ClubExecutiveRoles', __('Choose a role.')));
        $rules->add($rules->existsIn('user_id', 'Users', __('Choose somebody.')));
        $rules->add($rules->existsIn('season_id', 'Seasons'));
        $rules->addCreate(
            fn(ClubExecutiveRequest $request): bool => !$this->exists([
                'season_id' => $request->season_id,
                'user_id' => $request->user_id,
                'club_executive_role_id' => $request->club_executive_role_id,
                'waiting' => true,
            ]),
            'onceWaiting',
            ['errorField' => 'user_id', 'message' => __('That has been asked for already, and waits for a superuser.')],
        );

        return $rules;
    }

    /**
     * Those a superuser still has to decide, the oldest first, with what their list shows.
     */
    public function findWaiting(SelectQuery $query): SelectQuery
    {
        return $query
            ->where(['ClubExecutiveRequests.waiting' => true])
            ->contain(['Users', 'ClubExecutiveRoles', 'CreatedBy', 'Seasons' => ['finder' => 'translations']])
            ->orderBy(['ClubExecutiveRequests.id' => 'ASC']);
    }

    protected function onceOnlyField(string $message): string
    {
        return 'user_id';
    }
}
