<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * ClubFeeType Entity
 *
 * @property int $id
 * @property string $code
 * @property string $applies_to
 * @property bool $is_governing_body_fee
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $description
 * @property \App\Model\Entity\ClubFeeSchedule[] $club_fee_schedules
 * @property string $description_en
 * @property string $description_fr
 */
class ClubFeeType extends Entity
{
    use TranslateTrait;

    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '_translations'       => true,
        'code'                => true,
        'description'         => true,
        'applies_to'          => true,
        'is_governing_body_fee' => true,
        'created'             => false,
        'created_by'          => false,
        'modified'            => false,
        'modified_by'         => false,
        'club_fee_schedules'  => true,
    ];
}
