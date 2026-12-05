<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * RevenueType Entity
 *
 * @property int $id
 * @property string|null $code
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $name
 * @property string|null $description
 * @property \App\Model\Entity\ClubRevenue[] $club_revenues
 * @property string $name_en
 * @property string $name_fr
 * @property string $description_en
 * @property string $description_fr
 */
class ClubRevenueType extends Entity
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
        'code' => true,
        '_translations' => true,
        'name'          => true,
        'description'   => true,
        'created' => false,
        'created_by' => false,
        'modified' => false,
        'modified_by' => false,
        'club_revenues' => true,
    ];
}
