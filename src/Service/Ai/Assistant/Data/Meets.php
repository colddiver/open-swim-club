<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant\Data;

use App\Service\Ai\Assistant\AssistantContext;
use App\Service\MeetFinanceService;
use Cake\I18n\DateTime;

/** `list_meets`: upcoming or recent meets, with how many swimmers are registered. */
final class Meets extends DataTool
{
    public function name(): string
    {
        return 'list_meets';
    }

    public function description(): string
    {
        return 'List swim meets with their ids, dates, registration deadline, whether the club hosts them or '
            . 'enters another club\'s, whether they are published, and how many swimmers are registered. '
            . 'when: "upcoming" (default) or "recent".';
    }

    public function schema(): array
    {
        return self::object([
            'when' => ['type' => 'string', 'enum' => ['upcoming', 'recent']],
            'limit' => ['type' => 'integer', 'description' => 'How many, at most (default 10)'],
        ]);
    }

    protected function screen(array $input): array
    {
        return ['prefix' => 'Admin/Meet', 'controller' => 'Meets', 'action' => 'index'];
    }

    protected function read(array $input, AssistantContext $context): array
    {
        $recent = ($input['when'] ?? 'upcoming') === 'recent';
        // Meet times are wall-clock values in the club's zone (CONTRIBUTING: two kinds of datetime).
        $now = DateTime::now();
        $query = $this->fetchTable('Meets')->find()
            ->where(['Meets.is_test' => false])
            ->limit(max(1, min(30, self::id($input, 'limit') ?? 10)));
        $query = $recent
            ? $query->where(['Meets.start_datetime <' => $now])->orderBy(['Meets.start_datetime' => 'DESC'])
            : $query->where(['OR' => ['Meets.end_datetime >=' => $now, 'Meets.start_datetime >=' => $now]])
                ->orderBy(['Meets.start_datetime' => 'ASC']);
        $finance = new MeetFinanceService();
        $out = [];
        foreach ($query->all() as $meet) {
            $out[] = [
                'id' => $meet->get('id'),
                'name' => $meet->get('name'),
                'start' => $meet->get('start_datetime')?->format('Y-m-d H:i'),
                'end' => $meet->get('end_datetime')?->format('Y-m-d H:i'),
                'registration_deadline' => $meet->get('registration_deadline')?->format('Y-m-d H:i'),
                'hosted_by' => $meet->get('is_externally_hosted') ? 'another club' : 'this club',
                'published' => (bool)$meet->get('is_published'),
                'swimmers_registered' => $finance->liveRegistrationCount($meet),
            ];
        }

        return ['meets' => $out];
    }
}
