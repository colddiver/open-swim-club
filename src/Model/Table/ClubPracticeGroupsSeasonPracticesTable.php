<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * Junction table linking ClubPracticeGroups to SeasonPractices.
 *
 * @property \App\Model\Table\ClubPracticeGroupsTable&\Cake\ORM\Association\BelongsTo $ClubPracticeGroups
 * @property \App\Model\Table\SeasonPracticesTable&\Cake\ORM\Association\BelongsTo $SeasonPractices
 */
class ClubPracticeGroupsSeasonPracticesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('club_practice_groups_season_practices');
        $this->setPrimaryKey(['club_practice_group_id', 'season_practice_id']);

        $this->belongsTo('ClubPracticeGroups', [
            'foreignKey' => 'club_practice_group_id',
        ]);

        $this->belongsTo('SeasonPractices', [
            'foreignKey' => 'season_practice_id',
        ]);
    }
}
