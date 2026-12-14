<?php
declare(strict_types=1);

namespace App\Service\Ai;

use App\Lib\EncryptedSetting;
use Cake\ORM\TableRegistry;
use Throwable;

/**
 * What the AI screen saved in site_settings: up to three connections and, per task category, the
 * connection it uses (or off), a model override and its limits.
 *
 * There is no environment fallback: like the payment and mail credentials, keys are entered on the
 * screen and stored encrypted (SettingsController::ENCRYPTED_SETTING_KEYS lists them, so the
 * re-encrypt command reaches them).
 *
 * | key                              | content                                             |
 * |----------------------------------|-----------------------------------------------------|
 * | `ai_connection_{n}_type`         | `anthropic`, `openai`, or empty                     |
 * | `ai_connection_{n}_endpoint`     | base URL; empty is the vendor's default             |
 * | `ai_connection_{n}_model`        | default model                                       |
 * | `ai_connection_{n}_key`          | API key, encrypted                                  |
 * | `ai_enabled`                     | `0` switches every AI feature off; absent is on      |
 * | `ai_category_{name}`             | JSON: enabled, connection, model, timeout, max_tokens, max_input_chars |
 * | `ai_send_member_data`            | `1` lets member data be sent (the assistant only)   |
 * | `ai_connection_{n}_reads_images` | the type, endpoint and model whose image test passed |
 */
final class AiSettings
{
    public const MAX_CONNECTIONS = 3;
    public const CATEGORIES = ['translation', 'extraction', 'drafting', 'assistant'];
    public const MEMBER_DATA = 'ai_send_member_data';

    /**
     * The superuser's switch for all of it. Off keeps the connections and the tasks' settings, so
     * switching it back on restores things as they were.
     */
    public const SWITCH = 'ai_enabled';

    /**
     * Per category: timeout in seconds, output tokens, input characters.
     *
     * @var array<string, array{timeout: int, max_tokens: int, max_input_chars: int}>
     */
    public const LIMITS = [
        'translation' => ['timeout' => 90, 'max_tokens' => 16000, 'max_input_chars' => 60000],
        'extraction' => ['timeout' => 180, 'max_tokens' => 16000, 'max_input_chars' => 200000],
        'drafting' => ['timeout' => 120, 'max_tokens' => 8000, 'max_input_chars' => 40000],
        'assistant' => ['timeout' => 180, 'max_tokens' => 16000, 'max_input_chars' => 100000],
    ];

    /**
     * @param array<string, mixed> $stored site_settings, key => value
     */
    public function __construct(private readonly array $stored = [])
    {
    }

    public static function load(): self
    {
        try {
            $stored = TableRegistry::getTableLocator()->get('SiteSettings')->findAsKeyValue();
        } catch (Throwable) {
            // No database yet: everything is off.
            $stored = [];
        }

        return new self((array)$stored);
    }

    public static function keyName(int $n, string $field): string
    {
        return "ai_connection_{$n}_{$field}";
    }

    public static function categoryKey(string $category): string
    {
        return 'ai_category_' . $category;
    }

    /** The connection numbered `$n` (1..3), or null when it is not set up. */
    public function connection(int $n): ?Connection
    {
        $field = function (string $name) use ($n): ?string {
            $value = trim((string)($this->stored[self::keyName($n, $name)] ?? ''));

            return $value === '' ? null : $value;
        };
        $type = $field('type');
        if (!in_array($type, [Connection::ANTHROPIC, Connection::OPENAI, Connection::FIXTURE], true)) {
            return null;
        }
        $key = $field('key');
        if ($key !== null) {
            $key = EncryptedSetting::decrypt($key);
        }

        return new Connection($n, $type, $field('endpoint'), $key, $field('model'));
    }

    /**
     * The connections set up, by number.
     *
     * @return array<int, \App\Service\Ai\Connection>
     */
    public function connections(): array
    {
        $out = [];
        for ($n = 1; $n <= self::MAX_CONNECTIONS; $n++) {
            $connection = $this->connection($n);
            if ($connection !== null) {
                $out[$n] = $connection;
            }
        }

        return $out;
    }

    /**
     * A category's settings: its switch, the connection number (null is none), a model override and
     * the limits. A category saved before the switch existed is on.
     *
     * @return array{enabled: bool, connection: int|null, model: string|null, timeout: int, max_tokens: int, max_input_chars: int}
     */
    public function category(string $category): array
    {
        $row = json_decode((string)($this->stored[self::categoryKey($category)] ?? ''), true);
        $row = is_array($row) ? $row : [];
        $connection = $row['connection'] ?? null;
        $connection = is_numeric($connection) && (int)$connection >= 1 && (int)$connection <= self::MAX_CONNECTIONS
            ? (int)$connection
            : null;
        $limits = self::LIMITS[$category] ?? self::LIMITS['drafting'];
        foreach ($limits as $key => $default) {
            if (isset($row[$key]) && is_numeric($row[$key]) && (int)$row[$key] > 0) {
                $limits[$key] = (int)$row[$key];
            }
        }
        $model = trim((string)($row['model'] ?? ''));

        return [
            'enabled' => ($row['enabled'] ?? true) !== false,
            'connection' => $connection,
            'model' => $model !== '' ? $model : null,
        ] + $limits;
    }

    /** Whether AI is switched on at all (the screen's main switch). */
    public function isSwitchedOn(): bool
    {
        return (string)($this->stored[self::SWITCH] ?? '1') !== '0';
    }

    /** Whether a category is switched on, AI as a whole too, and has a working connection. */
    public function isEnabled(string $category): bool
    {
        $row = $this->category($category);

        return $this->isSwitchedOn() && $row['enabled']
            && $row['connection'] !== null && $this->connection($row['connection']) !== null;
    }

    /** Whether any category is on: the help's `'requires' => 'ai'`. */
    public function anyEnabled(): bool
    {
        foreach (self::CATEGORIES as $category) {
            if ($this->isEnabled($category)) {
                return true;
            }
        }

        return false;
    }

    /**
     * What an image test result belongs to: a change of type, endpoint or model makes it stale.
     */
    public static function imageSignature(Connection $connection, ?string $model): string
    {
        return implode('|', [$connection->type, (string)$connection->endpoint, (string)$model]);
    }

    /**
     * Whether a category's connection, with the category's model, passed the image test.
     */
    public function readsImages(string $category): bool
    {
        $row = $this->category($category);
        $connection = $this->isEnabled($category) ? $this->connection((int)$row['connection']) : null;
        if ($connection === null) {
            return false;
        }
        $passed = (string)($this->stored[self::keyName($connection->number, 'reads_images')] ?? '');

        return $passed !== '' && $passed === self::imageSignature($connection, $row['model'] ?? $connection->model);
    }

    public function sendsMemberData(): bool
    {
        return (string)($this->stored[self::MEMBER_DATA] ?? '') === '1';
    }

    /**
     * The category names, in the reader's language.
     *
     * @return array<string, string>
     */
    public static function categoryLabels(): array
    {
        return [
            'translation' => __('Translation'),
            'extraction' => __('Reading documents'),
            'drafting' => __('Writing aids'),
            'assistant' => __('Assistant'),
        ];
    }
}
