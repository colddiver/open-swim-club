<?php
declare(strict_types=1);

namespace App\Model\Entity;


/**
 * AiRun Entity
 *
 * @property int $id
 * @property string $task
 * @property string $category
 * @property int|null $connection
 * @property string|null $provider
 * @property string|null $model
 * @property string|null $user_id
 * @property string|null $record_source
 * @property string|null $record_id
 * @property int|null $input_tokens
 * @property int|null $output_tokens
 * @property int|null $latency_ms
 * @property string $outcome
 * @property string|null $error
 * @property \Cake\I18n\DateTime|null $created
 *
 * @property \App\Model\Entity\User $user
 */
class AiRun extends AppEntity
{
    /**
     * Written only by AiClient, which names every field it sets.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'task' => true,
        'category' => true,
        'connection' => true,
        'provider' => true,
        'model' => true,
        'user_id' => true,
        'record_source' => true,
        'record_id' => true,
        'input_tokens' => true,
        'output_tokens' => true,
        'latency_ms' => true,
        'outcome' => true,
        'error' => true,
    ];
}
