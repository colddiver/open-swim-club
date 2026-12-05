<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * CmsPage Entity
 *
 * @property int $id
 * @property string|null $slug
 * @property string $status
 * @property \Cake\I18n\DateTime|null $published_at
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $title
 * @property string|null $content
 */
class CmsPage extends Entity
{
    use TranslateTrait;

    protected array $_accessible = [
        'slug'          => true,
        'status'        => true,
        'published_at'  => true,
        'title'         => true,
        'content'       => true,
        '_translations' => true,
    ];
}
