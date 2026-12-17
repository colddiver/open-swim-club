<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * ClubCoachesSeasonPractices Model
 *
 * @property \App\Model\Table\ClubCoachesTable&\Cake\ORM\Association\BelongsTo $ClubCoaches
 * @property \App\Model\Table\SeasonPracticesTable&\Cake\ORM\Association\BelongsTo $SeasonPractices
 */
class ClubCoachesSeasonPracticesTable extends Table
{
    use OnceOnlyTrait;

    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('club_coaches_season_practices');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->belongsTo('ClubCoaches', [
            'foreignKey' => 'club_coach_id',
        ]);

        $this->belongsTo('SeasonPractices', [
            'foreignKey' => 'season_practice_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->nonNegativeInteger('season_practice_id')
            ->notEmptyString('season_practice_id');

        $validator
            ->numeric('coach_fee')
            ->greaterThanOrEqual('coach_fee', 0)
            ->allowEmptyString('coach_fee');

        $validator
            ->boolean('is_paid')
            ->notEmptyString('is_paid');

        return $validator;
    }

    protected function onceOnlyField(string $message): string
    {
        return 'club_coach_id';
    }
}
