<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * ClubLiabilityWaiver Entity
 *
 * @property int $id
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $waiver_body
 * @property \App\Model\Entity\Season[] $seasons
 * @property string $waiver_body_en
 * @property string $waiver_body_fr
 */
class ClubLiabilityWaiver extends Entity
{
    use TranslateTrait;

    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '_translations' => true,
        'waiver_body'   => true,
        'created'       => false,
        'created_by'    => false,
        'modified'      => false,
        'modified_by'   => false,
        'seasons'       => true,
    ];
}
