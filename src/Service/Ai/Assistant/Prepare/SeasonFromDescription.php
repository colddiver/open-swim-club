<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant\Prepare;

use App\Service\Ai\AiSettings;
use App\Service\Ai\Assistant\AssistantContext;
use App\Service\Ai\Assistant\Data\DataTool;
use App\Service\Ai\Assistant\Drafts;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use Throwable;

/**
 * `prepare_season`: the new-season page filled in, template, dates and description, for the person
 * to check and continue (Docs/ai-assistance.md, 7.1 and 9, 6c). The page's own flow does the rest:
 * the model changes the template as described, each change is shown, the wizard validates.
 */
final class SeasonFromDescription extends DataTool
{
    public function name(): string
    {
        return 'prepare_season';
    }

    public function description(): string
    {
        return 'Prepare a new season: fills in the new-season page with a template season (from list_seasons), the '
            . 'new dates, and a description of how it differs from the template ("Masters moves to Tuesday and '
            . 'Thursday 6:00; the novice package goes up to $260"). Returns a link. Nothing is created: the person '
            . 'opens it, checks, and continues; each change is shown before the wizard opens. Ask the person for '
            . 'the template and dates if they have not said.';
    }

    public function schema(): array
    {
        return self::object([
            'template_season_id' => ['type' => 'integer', 'description' => 'From list_seasons'],
            'start_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
            'end_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
            'description' => [
                'type' => 'string',
                'description' => 'How the new season differs, in the person\'s words',
            ],
        ], ['template_season_id', 'start_date', 'end_date']);
    }

    protected function screen(array $input): array
    {
        return ['prefix' => 'Admin/Season', 'controller' => 'Seasons', 'action' => 'start'];
    }

    protected function read(array $input, AssistantContext $context): array|string
    {
        $prepared = self::prefill($input);
        if (is_string($prepared)) {
            return $prepared;
        }
        $out = [
            'open' => Drafts::link($this->screen($input), $context),
            'prepared' => $prepared,
            'next' => 'Give the person the link. They check the template, dates and description, and press Continue. '
                . 'Nothing is created until they finish the wizard.',
        ];
        if ($prepared['description'] !== '' && !AiSettings::load()->isEnabled('extraction')) {
            $out['note'] = 'No model is connected for reading documents, so the page will not apply the description: '
                . 'the wizard opens on the template, and the person makes the changes by hand.';
        }

        return $out;
    }

    /**
     * The page's fields from what the tool was called with, or why they cannot be.
     *
     * @param array<string, mixed> $input
     * @return array{mode: string, template_season_id: int, start_date: string, end_date: string, description: string}|string
     */
    public static function prefill(array $input): array|string
    {
        $template = self::id($input, 'template_season_id');
        $exists = $template !== null
            // Qualified: Seasons is translated, and its translations join tables with an id too.
            && TableRegistry::getTableLocator()->get('Seasons')->exists(['Seasons.id' => $template]);
        if (!$exists) {
            return 'There is no such template season. Use list_seasons, or ask the person which season to start from.';
        }
        $start = self::date($input['start_date'] ?? null);
        $end = self::date($input['end_date'] ?? null);
        if ($start === null || $end === null) {
            return 'The new season needs a start and an end date (YYYY-MM-DD). Ask the person.';
        }
        if ($end < $start) {
            return 'The end date is before the start date. Ask the person.';
        }

        return [
            'mode' => 'template',
            'template_season_id' => $template,
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
            'description' => mb_substr(trim((string)($input['description'] ?? '')), 0, 4000),
        ];
    }

    private static function date(mixed $value): ?Date
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Date::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
