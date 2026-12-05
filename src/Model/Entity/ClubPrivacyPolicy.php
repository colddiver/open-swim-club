<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * PrivacyPolicy Entity — one published version of the privacy policy.
 *
 * @property int $id
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $description
 * @property \App\Model\Entity\User[] $users
 * @property string $description_en
 * @property string|null $description_fr
 */
class ClubPrivacyPolicy extends Entity
{
    use TranslateTrait;
    protected array $_accessible = [
        '_translations' => true,
        'description'   => true,
        'created'        => false,
        'created_by'     => false,
        'modified'       => false,
        'modified_by'    => false,
        'users'          => true,
    ];
}
