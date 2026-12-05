<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\Entity;

/**
 * CmsToken Entity
 *
 * @property int $id
 * @property string $token_key
 * @property string $type
 * @property string|null $description
 * @property string|null $owner
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $value
 */
class CmsToken extends Entity
{
    // The table translates fields through TranslateBehavior, and
    // element/translation-row.php calls $entity->translation($locale),
    // which this trait provides.
    use TranslateTrait;

    protected array $_accessible = [
        'token_key'     => true,
        'value'         => true,
        '_translations' => true,
        'type'          => true,
        'description'   => true,
        'owner'         => true,
    ];
}
