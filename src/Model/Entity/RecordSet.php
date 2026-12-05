<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * RecordSet Entity
 *
 * @property int $id
 * @property string $service_identifier
 * @property string $region_id
 * @property string $region_name
 * @property string|null $country
 * @property string|null $province
 * @property string|null $record_category
 * @property string $gender
 * @property \Cake\I18n\DateTime|null $last_fetched
 * @property \App\Model\Entity\SwimRecord[] $swim_records
 */
class RecordSet extends Entity
{
    protected array $_accessible = [
        'service_identifier' => true,
        'region_id'          => true,
        'region_name'        => true,
        'country'            => true,
        'province'           => true,
        'record_category'    => true,
        'gender'             => true,
        'last_fetched'       => true,
        'swim_records'       => true,
    ];
}
