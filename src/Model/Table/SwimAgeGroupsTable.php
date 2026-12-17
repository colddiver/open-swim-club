<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\SwimAgeGroup;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\I18n\Date;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * SwimAgeGroups Model
 *
 * @method \App\Model\Entity\SwimAgeGroup newEmptyEntity()
 * @method \App\Model\Entity\SwimAgeGroup newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimAgeGroup> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SwimAgeGroup get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SwimAgeGroup findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SwimAgeGroup patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimAgeGroup> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SwimAgeGroup|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SwimAgeGroup saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SwimAgeGroup>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimAgeGroup>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimAgeGroup>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimAgeGroup> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimAgeGroup>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimAgeGroup>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimAgeGroup>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimAgeGroup> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class SwimAgeGroupsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('swim_age_groups');
        $this->setDisplayField('label');
        $this->setPrimaryKey('id');

        $this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale'   => true,
            'fields'           => ['label'],
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->nonNegativeInteger('min_age')
            ->lessThanOrEqual('min_age', 150)
            ->allowEmptyString('min_age')
            ->nonNegativeInteger('max_age')
            ->lessThanOrEqual('max_age', 150)
            ->allowEmptyString('max_age');
    }

    /**
     * The day the club's rule takes somebody's age on (Site Settings, *Age Group Policy*): 31 December
     * of the season's first year, whichever side of the new year they register, or the day it is asked.
     * Without a season, 31 December of this year. A meet has a rule of its own: `Meet::ageOn()`.
     *
     * @param \Cake\I18n\Date|null $day What is asked about, when it is not today: the day of a practice.
     */
    public static function ageIsTakenOn(?Date $seasonStart = null, ?Date $day = null): Date
    {
        $day ??= Date::now();
        if (Configure::read('App.ageGroupPolicy', 'dec31') !== 'dec31') {
            return $day;
        }

        return new Date(($seasonStart ?? $day)->format('Y') . '-12-31');
    }

    /** The group somebody is in by the club's rule, or null when their birthday is not known. */
    public function forDateOfBirth(?Date $born, ?Date $seasonStart = null, ?Date $day = null): ?SwimAgeGroup
    {
        if ($born === null) {
            return null;
        }
        $group = self::groupOf(
            $this->find()->orderBy(['SwimAgeGroups.min_age' => 'ASC', 'SwimAgeGroups.id' => 'ASC']),
            $born->diffInYears(self::ageIsTakenOn($seasonStart, $day)),
        );
        assert($group === null || $group instanceof SwimAgeGroup);

        return $group;
    }

    public function idForDateOfBirth(?Date $born, ?Date $seasonStart = null, ?Date $day = null): ?int
    {
        return $this->forDateOfBirth($born, $seasonStart, $day)?->id;
    }

    /**
     * The group an age is in, out of groups already loaded, youngest first. Null when the age is not
     * known or no group has it.
     *
     * @param iterable<\Cake\Datasource\EntityInterface> $groups
     */
    public static function groupOf(iterable $groups, ?int $age): ?EntityInterface
    {
        foreach ($groups as $group) {
            $max = $group->get('max_age');
            if ($age !== null && $age >= (int)$group->get('min_age') && ($max === null || $age <= $max)) {
                return $group;
            }
        }

        return null;
    }
}
