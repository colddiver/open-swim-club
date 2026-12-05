<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\TableRegistry;
use Cake\Core\Configure;

/**
 * EventParticipant Entity
 *
 * @property int $id
 * @property string $user_id
 * @property int $club_event_id
 * @property bool|null $is_needing_transportation
 * @property bool|null $is_providing_transportation
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property \App\Model\Entity\User $user
 * @property \App\Model\Entity\ClubEvent $club_event
 * @property \App\Model\Entity\User $createdBy
 * @property \App\Model\Entity\User $modifiedBy
 */
class ClubEventParticipant extends Entity
{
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
        'user_id' => true,
        'club_event_id' => true,
        'is_needing_transportation' => true,
        'is_providing_transportation' => true,
        'created' => false,
        'created_by' => false,
        'modified' => false,
        'modified_by' => false,
        'createdBy' => true,
        'modifiedBy' => true,
        'user' => true,
        'club_event' => true,
    ];

    protected array $_virtual = [
        'event_name',
        'user_name',
    ];

    protected function _getEventName()
    {
        $t = TableRegistry::getTableLocator()->get('ClubEvents');
        //get row property
        $v = $this->get('club_event_id');
        //if not empty, get fk row, return name
        if(!empty($v))
            return $t->find()->where([$t->getAlias() . '.id' => $v])->first()?->name ?? '';
    else
            return "";
    }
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
}
