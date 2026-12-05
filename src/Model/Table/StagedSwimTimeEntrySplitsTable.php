<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * StagedSwimTimeEntrySplits Model
 *
 * @property \App\Model\Table\StagedSwimTimeEntriesTable&\Cake\ORM\Association\BelongsTo $StagedSwimTimeEntries
 */
class StagedSwimTimeEntrySplitsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('staged_swim_time_entry_splits');
        $this->setPrimaryKey('id');

        $this->belongsTo('StagedSwimTimeEntries', ['foreignKey' => 'staged_swim_time_entry_id']);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->nonNegativeInteger('staged_swim_time_entry_id')->notEmptyString('staged_swim_time_entry_id');
        $validator->nonNegativeInteger('distance')->notEmptyString('distance');
        $validator->nonNegativeInteger('lap_time')->notEmptyString('lap_time');
        $validator->nonNegativeInteger('cumulative_time')->notEmptyString('cumulative_time');
        return $validator;
    }
}
