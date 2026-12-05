<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\Entity;

/**
 * SwimAgeGroup Entity
 *
 * @property int $id
 * @property int|null $min_age
 * @property int|null $max_age
 * @property string|null $label
 */
class SwimAgeGroup extends Entity
{
    // The table translates fields through TranslateBehavior, and
    // element/translation-row.php calls $entity->translation($locale),
    // which this trait provides.
    use TranslateTrait;

}
