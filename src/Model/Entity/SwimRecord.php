<?php
declare(strict_types=1);

namespace App\Model\Entity;

use App\Lib\SwimTime;
use Cake\ORM\Entity;

/**
 * SwimRecord Entity
 *
 * @property int $id
 * @property int $record_set_id
 * @property bool $is_current
 * @property int $min_age
 * @property int|null $max_age
 * @property int $distance
 * @property string $stroke
 * @property string $course
 * @property string $holder_name
 * @property string|null $holder_club
 * @property string|null $holder_external_id
 * @property string|null $meet_name
 * @property int $time
 * @property \Cake\I18n\Date|null $record_date
 * @property int|null $record_year
 * @property \App\Model\Entity\RecordSet $record_set
 */
class SwimRecord extends Entity
{
    protected array $_accessible = [
        'record_set_id'      => true,
        'is_current'         => true,
        'min_age'            => true,
        'max_age'            => true,
        'distance'           => true,
        'stroke'             => true,
        'course'             => true,
        'holder_name'        => true,
        'holder_club'        => true,
        'holder_external_id' => true,
        'meet_name'          => true,
        'time'               => true,
        'record_date'        => true,
        'record_year'        => true,
        'record_set'         => true,
    ];

    protected function _getAgeGroupLabel(): string
    {
        if ($this->max_age === null) return $this->min_age . '+';
        return $this->min_age . '-' . $this->max_age;
    }

    /** The record in centiseconds, the unit every time is stored in. */
    public function centiseconds(): int
    {
        return (int)$this->time;
    }

    protected function _getTimeFormatted(): string
    {
        return (string)SwimTime::format((int)$this->time);
    }
}
