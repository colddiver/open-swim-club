<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * Place Entity
 *
 * Translatable fields (stored in content_translations):
 *   name, url
 *
 * Address data is stored in the HereGeocoding.Locations table via location_id FK.
 *
 * @property int $id
 * @property int|null $place_type_id
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property int|null $lanes
 * @property int|null $lane_capacity
 * @property int|null $pool_length
 * @property string|null $pool_length_unit
 * @property int|null $location_id
 * @property bool $is_used_for_season_practices
 * @property float|string|null $hourly_rental_rate
 * @property bool $is_used_for_club_events
 * @property string|null $name
 * @property string|null $url
 * @property \App\Model\Entity\PlaceType $place_type
 * @property \App\Model\Entity\SwimCourse[] $swim_courses
 * @property \App\Model\Entity\SeasonPractice[] $season_practices
 * @property \App\Model\Entity\MeetSession[] $meet_sessions
 * @property \HereGeocoding\Model\Entity\Location|null     $location
 */
class Place extends Entity
{
    use TranslateTrait;

    protected array $_accessible = [
        '_translations'               => true,
        'name'                        => true,
        'url'                         => true,
        'place_type_id'               => true,
        'location_id'                 => true,
        'lanes'                       => true,
        'lane_capacity'               => true,
        'pool_length'                 => true,
        'pool_length_unit'            => true,
        'is_used_for_season_practices'=> true,
        'hourly_rental_rate'          => true,
        'is_used_for_club_events'     => true,
        'swim_courses'                => true,
        'lat'                         => true,
        'lng'                         => true,
        'created'                     => false,
        'created_by'                  => false,
        'modified'                    => false,
        'modified_by'                 => false,
    ];
}
