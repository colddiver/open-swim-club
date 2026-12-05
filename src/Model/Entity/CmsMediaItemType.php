<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\Entity;

/**
 * CmsMediaItemType Entity
 *
 * @property int $id
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $name
 */
class CmsMediaItemType extends Entity
{
    // The table translates `name`, and element/translation-row.php calls
    // $entity->translation($locale) — which this trait provides.
    use TranslateTrait;
}
