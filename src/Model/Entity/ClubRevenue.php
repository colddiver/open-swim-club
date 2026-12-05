<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\TableRegistry;

/**
 * ClubRevenue Entity
 *
 * @property int $id
 * @property string $model
 * @property string|null $foreign_key
 * @property int $club_revenue_type_id
 * @property float|string $amount
 * @property \Cake\I18n\Date $date
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $description
 * @property \App\Model\Entity\Season $season
 * @property \App\Model\Entity\ClubRevenueType $club_revenue_type
 * @property int|null $season_id Virtual: derived from model/foreign_key.
 * @property string $description_en
 * @property string $description_fr
 */
class ClubRevenue extends Entity
{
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
        // What owns this row, and which one — see ClubExpensesTable.
        'model'       => true,
        'foreign_key' => true,
        // Not a column: the owner is named by model + foreign_key.
        'season_id'            => false,
        'club_revenue_type_id' => true,
        'amount' => true,
        '_translations' => true,
        'description'   => true,
        'date' => true,
        'created' => false,
        'created_by' => false,
        'modified' => false,
        'modified_by' => false,
        'season' => true,
        'revenue_type' => true,
    ];

    protected array $_virtual = [
        'revenue_type_name',
        'season_name',
    ];

    protected function _getRevenueTypeName()
    {
        $t = TableRegistry::getTableLocator()->get('ClubRevenueTypes');
        //get row property
        $v = $this->get('club_revenue_type_id');
        //if not empty, get fk row, return name
        if(!empty($v))
            return $t->find()->where([$t->getAlias() . '.id' => $v])->first()?->name ?? '';
    else
            return "";
    }
    protected function _getSeasonName()
    {
        $t = TableRegistry::getTableLocator()->get('Seasons');
        //get row property
        $v = $this->get('season_id');
        //if not empty, get fk row, return name
        if(!empty($v))
            return $t->find()->where([$t->getAlias() . '.id' => $v])->first()?->name ?? '';
    else
            return "";
    }

    /**
     * The season this row belongs to, derived from the owner columns.
     *
     * Kept as a virtual field because the screens still speak in seasons -- the
     * form's Season picker reads it, and so do the name accessors below -- while
     * the table itself names whichever kind of owner holds the row.
     */
    protected function _getSeasonId(): ?int
    {
        return $this->get('model') === 'Seasons' && $this->get('foreign_key') !== null
            ? (int)$this->get('foreign_key')
            : null;
    }
}
