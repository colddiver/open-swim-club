<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant\Data;

use App\Service\Ai\Assistant\AssistantContext;

/** `list_seasons`: the seasons, which one is under way, which is open for registration. */
final class Seasons extends DataTool
{
    public function name(): string
    {
        return 'list_seasons';
    }

    public function description(): string
    {
        return 'List the club\'s seasons, most recent first, with their ids and dates, and which one is under way '
            . 'and which is open for registration. Use it to find the season id other tools need.';
    }

    public function schema(): array
    {
        return self::object(['limit' => ['type' => 'integer', 'description' => 'How many, at most (default 10)']]);
    }

    protected function screen(array $input): array
    {
        return ['prefix' => 'Admin/Season', 'controller' => 'Seasons', 'action' => 'index'];
    }

    protected function read(array $input, AssistantContext $context): array
    {
        $seasons = $this->fetchTable('Seasons');
        $current = $seasons->find('currentSeason')->first()?->get('id');
        $open = $seasons->find('currentRegistrationSeason')->first()?->get('id');
        $limit = max(1, min(30, self::id($input, 'limit') ?? 10));
        $out = [];
        foreach ($seasons->find()->orderBy(['Seasons.start_date' => 'DESC'])->limit($limit)->all() as $season) {
            $out[] = [
                'id' => $season->get('id'),
                'name' => $season->get('name'),
                'start' => $season->get('start_date')?->format('Y-m-d'),
                'end' => $season->get('end_date')?->format('Y-m-d'),
                'under_way' => $season->get('id') === $current,
                'open_for_registration' => $season->get('id') === $open,
            ];
        }

        return ['seasons' => $out];
    }
}
