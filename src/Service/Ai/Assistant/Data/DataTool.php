<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant\Data;

use App\Service\Ai\AiSettings;
use App\Service\Ai\Assistant\AssistantContext;
use App\Service\Ai\Assistant\ScreenAccess;
use App\Service\Ai\Assistant\Tool;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * A tool that reads the club's data the way one screen shows it (Docs/ai-assistance.md, 9, 6b).
 *
 * Three rules hold for every one, here rather than in each:
 * - **The screen's rule first.** It answers only if the person could open the screen it mirrors
 *   ({@see ScreenAccess}); otherwise it says so, and reads nothing.
 * - **Member data only when the club allows it** (`ai_send_member_data`): counts and totals by
 *   default, names only with the setting on. A tool asks {@see self::names()} before adding one.
 * - **It points at its screen**, so the answer can send the person to see for themselves.
 */
abstract class DataTool implements Tool
{
    use LocatorAwareTrait;

    /**
     * The screen this reads like, for this input.
     *
     * @param array<string, mixed> $input
     * @return array<string|int, mixed> A route array
     */
    abstract protected function screen(array $input): array;

    /**
     * What it found, once the screen's rule has let the person in.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|string Data, or why there is none (a missing record, say)
     */
    abstract protected function read(array $input, AssistantContext $context): array|string;

    public function available(AssistantContext $context): bool
    {
        return ScreenAccess::allows($context->identity, $this->screen([]));
    }

    public function run(array $input, AssistantContext $context): string
    {
        $screen = $this->screen($input);
        if (!ScreenAccess::allows($context->identity, $screen)) {
            return 'Refused: this person may not open the screen this comes from, so it is not shown to them '
                . 'either. Tell them so; do not guess the figures.';
        }
        $found = $this->read($input, $context);
        if (is_string($found)) {
            return $found;
        }
        $found['screen'] = ScreenAccess::url($screen);
        if ($this->offersNames() && !$this->names()) {
            $found['member_data'] = 'Off: counts only. Names are not sent unless the club turns on '
                . '"Let the assistant send member data" in AI assistance.';
        }

        return (string)json_encode($found, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Would this tool name members, if the club allowed it? Then it says when it does not. */
    protected function offersNames(): bool
    {
        return false;
    }

    /** May names of members be sent? Only with the club's setting on (Docs/ai-assistance.md, 3). */
    protected function names(): bool
    {
        return AiSettings::load()->sendsMemberData();
    }

    /**
     * An integer input, or null when it is missing.
     *
     * @param array<string, mixed> $input
     */
    protected static function id(array $input, string $key): ?int
    {
        $value = $input[$key] ?? null;

        return is_numeric($value) && (int)$value > 0 ? (int)$value : null;
    }

    /**
     * The schema of an object with these properties, all of them optional unless named. Never
     * empty: PHP would send `[]` where the schema wants an object.
     *
     * @param array<string, array<string, mixed>> $properties
     * @param list<string> $required
     * @return array<string, mixed>
     */
    protected static function object(array $properties, array $required = []): array
    {
        $schema = ['type' => 'object', 'properties' => $properties];
        if ($required !== []) {
            $schema['required'] = $required;
        }

        return $schema;
    }
}
