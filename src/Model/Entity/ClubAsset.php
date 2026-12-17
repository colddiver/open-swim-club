<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\TableRegistry;

/**
 * ClubAsset Entity
 *
 * @property int $id
 * @property int $quantity
 * @property string|null $unit_purchase_price
 * @property \Cake\I18n\Date|null $purchase_date
 * @property string|null $serial_number
 * @property bool|null $is_discarded
 * @property \Cake\I18n\Date|null $discarded_date
 * @property string|null $photo
 * @property string|null $photo_dir
 * @property string $user_id
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $name
 * @property string|null $description
 * @property \App\Model\Entity\User $user
 */
class ClubAsset extends AppEntity
{
    /**
     * Never stored: the form's "Remove photo", read by PhotoCleanupBehavior before the save.
     */
    public const TRANSIENT = ['remove_photo'];

    public const PHOTO_CROP_W = 300;
    public const PHOTO_CROP_H = 300;

    use TranslateTrait;
    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * Note that when '*' is set to true, this allows all unspecified fields to
     * be mass assigned. For security purposes, it is advised to set '*' to false
     * (or remove it), and explicitly make individual fields accessible as needed.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '_translations' => true,
        'name'          => true,
        'description'   => true,
        'quantity' => true,
        'unit_purchase_price' => true,
        'purchase_date' => true,
        'serial_number' => true,
        'is_discarded' => true,
        'discarded_date' => true,
        'photo' => true,
        // Proffer's to set, from an upload; a posted value once named any folder on the server.
        'photo_dir' => false,
        'remove_photo' => true,
        'user_id' => true,
        'created' => false,
        'created_by' => false,
        'modified' => false,
        'modified_by' => false,
        'user' => false,
    ];

    protected array $_virtual = [
        'user_name',
    ];

    protected function _getUserName()
    {
        $t = TableRegistry::getTableLocator()->get('Users');
        //get row property
        $v = $this->get('user_id');
        //if not empty, get fk row, return name
        if(!empty($v))
            return $t->find()->where([$t->getAlias() . '.id' => $v])->first()?->FullName ?? '';
        else
            return "";
    }

    protected function _getPhotoUrl(): ?string
    {
        if (empty($this->photo) || empty($this->photo_dir)) {
            return null;
        }
        // Members-only now (audit finding F3): served through MediaController::clubAsset().
        return sprintf('/image/club-asset/%s', $this->id);
    }
}
