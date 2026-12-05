<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * ClubGoverningBody Entity
 *
 * @property int $id
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $name
 * @property string|null $website
 * @property \App\Model\Entity\ClubGoverningBodyYear[] $club_governing_body_years
 * @property string $name_en
 * @property string $name_fr
 * @property string|null $website_en
 * @property string|null $website_fr
 */
class ClubGoverningBody extends Entity
{
    use TranslateTrait;

    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '_translations' => true,
        'name'          => true,
        'website'       => true,
        'website_en'    => true,
        'website_fr'    => true,
        'created'       => false,
        'created_by'    => false,
        'modified'      => false,
        'modified_by'   => false,
        'club_governing_body_years' => true,
    ];
}
