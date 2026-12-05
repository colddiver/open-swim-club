<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * Junction table linking SeasonMembershipPackages to ClubPracticeGroups.
 *
 * @property \App\Model\Table\SeasonMembershipPackagesTable&\Cake\ORM\Association\BelongsTo $SeasonMembershipPackages
 * @property \App\Model\Table\ClubPracticeGroupsTable&\Cake\ORM\Association\BelongsTo $ClubPracticeGroups
 */
class SeasonMembershipPackagePracticeGroupsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('season_membership_package_practice_groups');
        $this->setPrimaryKey(['season_membership_package_id', 'club_practice_group_id']);

        $this->belongsTo('SeasonMembershipPackages', [
            'foreignKey' => 'season_membership_package_id',
        ]);

        $this->belongsTo('ClubPracticeGroups', [
            'foreignKey' => 'club_practice_group_id',
        ]);
    }
}
