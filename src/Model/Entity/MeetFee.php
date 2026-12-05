<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * MeetFee Entity
 *
 * @property int $id
 * @property int $meet_id
 * @property string $fee_type
 * @property float|string $amount
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $label
 * @property \App\Model\Entity\Meet $meet
 */
class MeetFee extends Entity
{
    protected array $_accessible = [
        'meet_id' => true,
        'fee_type' => true,
        'amount' => true,
        'currency' => true,
        'created_by' => false,
        'modified_by' => false,
        'meet' => true,
    ];
}
