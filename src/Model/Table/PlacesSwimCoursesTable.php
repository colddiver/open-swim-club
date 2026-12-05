<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * PlacesSwimCourses — pivot table between Places and SwimCourses.
 *
 * @property \App\Model\Table\PlacesTable&\Cake\ORM\Association\BelongsTo $Places
 * @property \App\Model\Table\SwimCoursesTable&\Cake\ORM\Association\BelongsTo $SwimCourses
 */
class PlacesSwimCoursesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('places_swim_courses');
        $this->setPrimaryKey(['place_id', 'swim_course_id']);

        $this->belongsTo('Places', ['foreignKey' => 'place_id']);
        $this->belongsTo('SwimCourses', ['foreignKey' => 'swim_course_id']);
    }
}
