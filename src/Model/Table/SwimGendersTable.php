<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * Genders lookup table.
 *
 * Seeded rows (id / name / acronym):
 *   1 — Male   / M
 *   2 — Female / F
 *   3 — Mixed  / X   (events only)
 *
 * applies_to_individuals — ids 1 & 2 only (swimmer / user dropdowns)
 * applies_to_events      — all three (meet-event gender dropdowns)
 *
 * Both `name` and `acronym` are translatable via EAV (content_translations).
 *
 * @method \App\Model\Entity\SwimGender newEmptyEntity()
 * @method \App\Model\Entity\SwimGender newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimGender> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SwimGender get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SwimGender findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SwimGender patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimGender> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SwimGender|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SwimGender saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SwimGender>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimGender>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimGender>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimGender> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimGender>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimGender>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimGender>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimGender> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class SwimGendersTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('swim_genders');

        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale'   => true,
            'fields'           => ['name', 'acronym'],
        ]);
    }

    /**
     * Returns an id→name list filtered for individual swimmers/users (M, F).
     */
    public function listForIndividuals(): array
    {
        return $this->find('translations')
            ->where(['applies_to_individuals' => true])
            ->orderBy(['SwimGenders.id' => 'ASC'])
            ->all()
            ->combine('id', 'name')
            ->toArray();
    }

    /**
     * Returns an id→name list filtered for meet events (M, F, X, O).
     */
    public function listForEvents(): array
    {
        return $this->find('translations')
            ->where(['applies_to_events' => true])
            ->orderBy(['SwimGenders.id' => 'ASC'])
            ->all()
            ->combine('id', 'name')
            ->toArray();
    }
}
