<?php
declare(strict_types=1);
namespace App\Model\Entity;
use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * ClubCoachRole Entity
 *
 * @property int $id
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $name
 */
class ClubCoachRole extends Entity
{
    use TranslateTrait;
    protected array $_accessible = [
        '_translations' => true,
        'name'          => true,
        'created' => false,
        'created_by' => false,
        'modified' => false,
        'modified_by' => false,
    ];
}
