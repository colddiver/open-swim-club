<?php
declare(strict_types=1);

namespace App\Model\Table;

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

    /**
     * Resolve the swim age group for a date of birth using the club's Dec 31
     * policy (age as of December 31 of the current year). Returns null when the
     * DOB is missing or no group matches.
     *
     * @param \DateTimeInterface|\Cake\I18n\Date|\Cake\Chronos\Chronos|null $dob
     */
    public function idForDateOfBirth($dob): ?int
    {
        if (empty($dob)) {
            return null;
        }
        // $dob may be a Cake\I18n\Date (Chronos 3 no longer implements
        // DateTimeInterface), so normalise before the native diff().
        $dobNative = $dob instanceof \DateTimeInterface ? $dob : new \DateTime($dob->format('Y-m-d'));
        $refDate   = new \DateTime(date('Y') . '-12-31');
        $age       = (int)$refDate->diff($dobNative)->y;

        $group = $this->find()
            ->where(['OR' => ['min_age IS' => null, 'min_age <=' => $age]])
            ->andWhere(['OR' => ['max_age IS' => null, 'max_age >=' => $age]])
            ->first();

        return $group?->id;
    }
}
