<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * SiteStyles Model
 *
 * @method \App\Model\Entity\SiteStyle newEmptyEntity()
 * @method \App\Model\Entity\SiteStyle newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SiteStyle> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SiteStyle get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SiteStyle findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SiteStyle patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SiteStyle> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SiteStyle|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SiteStyle saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SiteStyle>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SiteStyle>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SiteStyle>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SiteStyle> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SiteStyle>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SiteStyle>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SiteStyle>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SiteStyle> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class SiteStylesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('site_styles');
        $this->setEntityClass('App\Model\Entity\SiteStyle');
        $this->addBehavior('Timestamp');
    }
}
