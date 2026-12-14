<?php
declare(strict_types=1);

namespace App\Model\Entity;

/**
 * One file the host published for a meet: an events file or a document (App\Service\MeetEntries\MeetFiles).
 *
 * @property int $id
 * @property int $meet_id
 * @property string $kind
 * @property string $name
 * @property string|null $dir
 * @property string|null $file
 * @property string $sha256
 * @property int $size
 * @property string $status
 * @property int|null $suggests_replacing_id
 * @property int|null $replaced_by_id
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property \App\Model\Entity\Meet $meet
 * @property \App\Model\Entity\MeetFile|null $suggests_replacing
 * @property \App\Model\Entity\User|null $creator
 */
class MeetFile extends AppEntity
{
    protected array $_accessible = [
        'meet_id' => true,
        'kind' => true,
        'name' => true,
        'dir' => true,
        'file' => true,
        'sha256' => true,
        'size' => true,
        'status' => true,
        'suggests_replacing_id' => true,
        'replaced_by_id' => true,
        'created_by' => false,
        'modified_by' => false,
    ];

    /** The URL the file is served at, while it is on disk. */
    public function url(): ?string
    {
        if ($this->status !== 'current' || (string)$this->dir === '' || (string)$this->file === '') {
            return null;
        }

        return '/files/meets/meet_package_file/' . rawurlencode((string)$this->dir)
            . '/' . rawurlencode((string)$this->file);
    }
}
