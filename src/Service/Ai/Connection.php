<?php
declare(strict_types=1);

namespace App\Service\Ai;

use SensitiveParameter;

/**
 * One configured connection to a model: provider type, endpoint, key and default model.
 *
 * `fixture` is never offered on the settings screen; tests and demos use it to replay recorded
 * answers with no network (Provider\FixtureProvider).
 */
final class Connection
{
    public const ANTHROPIC = 'anthropic';
    public const OPENAI = 'openai';
    public const FIXTURE = 'fixture';

    /** The types the settings screen offers. */
    public const TYPES = [self::ANTHROPIC, self::OPENAI];

    public function __construct(
        public readonly int $number,
        public readonly string $type,
        public readonly ?string $endpoint,
        #[SensitiveParameter]
        public readonly ?string $key,
        public readonly ?string $model,
    ) {
    }

    /**
     * Never the key, in a dump or a log.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'number' => $this->number,
            'type' => $this->type,
            'endpoint' => $this->endpoint,
            'key' => $this->key ? '***' : null,
            'model' => $this->model,
        ];
    }
}
