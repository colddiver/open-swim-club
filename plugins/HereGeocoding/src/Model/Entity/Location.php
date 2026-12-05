<?php
declare(strict_types=1);

namespace HereGeocoding\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * Location entity.
 *
 * Stores a geocoded result from the HERE API.
 * Geographic name fields are translatable via CakePHP's EAV TranslateBehavior
 * (shared content_translations table).
 *
 * @property int $id
 * @property string|null $here_id
 * @property string|null $result_type
 * @property string|null $title
 * @property string|null $label
 * @property string|null $country_name
 * @property string|null $state
 * @property string|null $county
 * @property string|null $city
 * @property string|null $district
 * @property string|null $street
 * @property string|null $house_number
 * @property string|null $postal_code
 * @property string|null $country_code
 * @property string|null $state_code
 * @property float|null $lat
 * @property float|null $lng
 */
class Location extends Entity
{
    use TranslateTrait;

    protected array $_accessible = [
        '_translations' => true,
        'here_id'       => true,
        'result_type'   => true,
        'title'         => true,
        'label'         => true,
        'country_name'  => true,
        'state'         => true,
        'county'        => true,
        'city'          => true,
        'district'      => true,
        'street'        => true,
        'house_number'  => true,
        'postal_code'   => true,
        'country_code'  => true,
        'state_code'    => true,
        'lat'           => true,
        'lng'           => true,
    ];
}
