<?php
declare(strict_types=1);

namespace App\Model\Entity;

/**
 * An address that asked not to get newsletters and announcements.
 *
 * @property int $id
 * @property string $email
 * @property \Cake\I18n\DateTime|null $created
 */
class EmailOptOut extends AppEntity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = ['email' => true];
}
