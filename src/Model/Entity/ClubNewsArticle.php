<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\TableRegistry;

/**
 * News Entity
 *
 * @property int $id
 * @property int $season_id
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $title
 * @property string|null $message
 * @property \App\Model\Entity\Season $season
 * @property string $title_en
 * @property string $title_fr
 * @property string $message_en
 * @property string $message_fr
 */
class ClubNewsArticle extends Entity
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
        'season_id' => true,
        '_translations' => true,
        'title'         => true,
        'message'       => true,
        'created' => false,
        'created_by' => false,
        'modified' => false,
        'modified_by' => false,
        'season' => true,
    ];

    protected array $_virtual = [
        'season_name',
    ];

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
}
