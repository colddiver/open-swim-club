<?php
declare(strict_types=1);

namespace HereGeocoding\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;

/**
 * Locations table — geocoded HERE API results.
 *
 * Translatable fields (title, label, country_name, state, county, city,
 * district, street) are stored in the shared content_translations EAV table.
 *
 * @method \HereGeocoding\Model\Entity\Location newEmptyEntity()
 * @method \HereGeocoding\Model\Entity\Location newEntity(array $data, array $options = [])
 * @method \HereGeocoding\Model\Entity\Location patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method \HereGeocoding\Model\Entity\Location|false save(\Cake\Datasource\EntityInterface $entity, $options = [])
 */
class LocationsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('locations');
        $this->setDisplayField('title');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale'   => true,
            'fields'           => [
                'title',
                'label',
                'country_name',
                'state',
                'county',
                'city',
                'district',
                'street',
            ],
        ]);
    }

    /**
     * One row per HERE id. Two saves of the same pick (a double click, two tabs) raced to the unique
     * index and the loser was an uncaught 500; a rule answers false instead, and the caller looks
     * the winner up.
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['here_id'], ['allowMultipleNulls' => true]), ['errorField' => 'here_id']);

        return $rules;
    }
}
