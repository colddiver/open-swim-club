<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 *
 * @property int $id
 * @property string $model
 * @property string $foreign_key
 * @property string $file_path
 * @property string|null $caption
 * @property int $display_order
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property-read string $url
 */
class ContentPhoto extends Entity
{
    /**
     * Where to load the image from.
     *
     * Not `file_path`, which names the file under webroot/files where nginx will no longer serve
     * it directly (audit finding F3). The photos hang off practice pages, which are members-only;
     * this routes through the sign-in check. See App\Controller\MediaController::content().
     */
    protected function _getUrl(): string
    {
        return sprintf('/image/content/%s', $this->id);
    }

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'model' => true,
        'foreign_key' => true,
        'file_path' => true,
        'caption' => true,
        'display_order' => true,
        'created' => true,
        'created_by' => true,
        'modified' => true,
        'modified_by' => true,
    ];
}
