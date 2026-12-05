<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\TableRegistry;

/**
 * Workout Entity
 *
 * @property int $id
 * @property int $club_workout_type_id
 * @property string $workout_json
 * @property int $distance
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $description
 * @property \App\Model\Entity\ClubWorkoutType $club_workout_type
 * @property \App\Model\Entity\SeasonPractice[] $season_practices
 * @property int $workout_type_id
 * @property string $description_en
 * @property string $description_fr
 */
class ClubWorkout extends Entity
{
    use TranslateTrait;
    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * Note that when '*' is set to true, this allows all unspecified fields to
     * be mass assigned. For security purposes, it is advised to set '*' to false
     * (or remove it), and explicitly make individual fields accessible as needed.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'club_workout_type_id' => true,
        '_translations' => true,
        'description'   => true,
        'workout_json' => true,
        'distance' => true,
        'created' => false,
        'created_by' => false,
        'modified' => false,
        'modified_by' => false,
        'workout_type' => true,
        'practices' => true,
    ];

    protected array $_virtual = [
        'workout_type_name',
    ];

    protected function _getWorkoutTypeName()
    {
        $t = TableRegistry::getTableLocator()->get('ClubWorkoutTypes');
        //get row property
        $v = $this->get('workout_type_id');
        //if not empty, get fk row, return name
        if(!empty($v))
            return $t->find()->where([$t->getAlias() . '.id' => $v])->first()?->name ?? '';
    else
            return "";
    }
}
