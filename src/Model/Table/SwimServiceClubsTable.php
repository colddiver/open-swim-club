<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Rule\Given;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * The club identities known on each external swim service, and which of them are ours.
 *
 * Imported entries are stamped with the club code the swimmer represented at that
 * meet. This table is what turns that code into an answer: a time swum under a code
 * flagged is_own_club counts towards club records, anything else does not.
 *
 * @method \App\Model\Entity\SwimServiceClub newEmptyEntity()
 * @method \App\Model\Entity\SwimServiceClub newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimServiceClub> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SwimServiceClub get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SwimServiceClub findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SwimServiceClub patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimServiceClub> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SwimServiceClub|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SwimServiceClub saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SwimServiceClub>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimServiceClub>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimServiceClub>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimServiceClub> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimServiceClub>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimServiceClub>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimServiceClub>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimServiceClub> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class SwimServiceClubsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('swim_service_clubs');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->scalar('service_identifier')
            ->maxLength('service_identifier', 50)
            ->notEmptyString('service_identifier');

        $validator->scalar('club_code')
            ->maxLength('club_code', 20)
            ->notEmptyString('club_code');

        $validator->scalar('external_club_id')
            ->maxLength('external_club_id', 100)
            ->allowEmptyString('external_club_id');

        $validator->scalar('club_name')
            ->maxLength('club_name', 200)
            ->allowEmptyString('club_name');

        $validator->boolean('is_own_club')
            ->notEmptyString('is_own_club');

        return $validator;
    }

    public function buildRules(\Cake\ORM\RulesChecker $rules): \Cake\ORM\RulesChecker
    {
        $rules->add(new Given('service_identifier'), [
            'errorField' => 'service_identifier',
            'message' => __d('cake', 'This field is required'),
        ]);
        $rules->add(new Given('club_code'), [
            'errorField' => 'club_code',
            'message' => __d('cake', 'This field is required'),
        ]);
        $rules->add(
            $rules->isUnique(
                ['service_identifier', 'club_code'],
                __('This club code is already recorded for that service.')
            ),
            'uniqueServiceCode'
        );

        return $rules;
    }

    /**
     * Club codes whose times count towards club records, upper-cased for comparison.
     *
     * @param string|null $serviceIdentifier Limit to one service, or null for all.
     * @return array<int, string>
     */
    public function ownClubCodes(?string $serviceIdentifier = null): array
    {
        $query = $this->find()
            ->select(['club_code'])
            ->where(['is_own_club' => true]);

        if ($serviceIdentifier !== null) {
            $query->where(['service_identifier' => $serviceIdentifier]);
        }

        $codes = [];
        foreach ($query->all() as $row) {
            $code = strtoupper(trim((string)$row->club_code));
            if ($code !== '') {
                $codes[$code] = $code;
            }
        }

        return array_values($codes);
    }

    /**
     * Whether a time stamped with this club code counts towards club records.
     *
     * An empty code counts as ours: entries predating the swim-service integration
     * were entered by the club — a practice time, or a result an admin typed in —
     * so there is no other club it could belong to.
     *
     * With no own club configured everything counts, which is how the record board
     * behaved before eligibility existed.
     *
     * @param array<int, string>|null $ownCodes Pass a pre-loaded list to avoid a query per row.
     */
    public function isOwnClubCode(?string $clubCode, ?string $serviceIdentifier = null, ?array $ownCodes = null): bool
    {
        $code = strtoupper(trim((string)$clubCode));
        if ($code === '') {
            return true;
        }

        $ownCodes ??= $this->ownClubCodes($serviceIdentifier);
        if (!$ownCodes) {
            return true;
        }

        return in_array($code, $ownCodes, true);
    }
}
