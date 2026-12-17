<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * CmsMediaItem Entity
 *
 * @property int $id
 * @property int $cms_media_item_type_id
 * @property string $file_name
 * @property string $file_path
 * @property string|null $mime_type
 * @property int|null $file_size
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $name
 * @property string|null $description
 * @property string|null $alt_text
 * @property \App\Model\Entity\CmsMediaItemType $cms_media_item_type
 */
class CmsMediaItem extends AppEntity
{
    use TranslateTrait;

    /** For `accessibleFields`, where the code itself records a file it has stored. */
    public const FILE_FIELDS = [
        'cms_media_item_type_id' => true,
        'file_name' => true,
        'file_path' => true,
        'mime_type' => true,
        'file_size' => true,
    ];

    protected array $_accessible = [
        '_translations'         => true,
        'name'                  => true,
        'description'           => true,
        'alt_text'              => true,
        // Which file it is comes from the upload that stored it, never from a form: the path is
        // printed into pages, and is what gets deleted with the item.
        'cms_media_item_type_id' => false,
        'file_name'             => false,
        'file_path'             => false,
        'mime_type'             => false,
        'file_size'             => false,
        'created'               => false,
        'modified'              => false,
    ];

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type ?? '', 'image/');
    }

    public function formattedSize(): string
    {
        $bytes = $this->file_size ?? 0;
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1_048_576) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return round($bytes / 1_048_576, 1) . ' MB';
    }
}
