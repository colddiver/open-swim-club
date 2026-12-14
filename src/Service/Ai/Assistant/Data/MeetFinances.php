<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant\Data;

use App\Service\Ai\Assistant\AssistantContext;
use App\Service\MeetFinanceService;

/** `meet_finances`: one meet's books, as its Finances tab shows them. */
final class MeetFinances extends DataTool
{
    public function name(): string
    {
        return 'meet_finances';
    }

    public function description(): string
    {
        return 'One meet\'s finances as its Finances tab shows them: expenses (recorded, and per-swimmer fees), '
            . 'revenues (entry payments and other recorded revenue), swimmers counted, sanction fee, net. Dollars.';
    }

    public function schema(): array
    {
        return self::object(['meet_id' => ['type' => 'integer', 'description' => 'From list_meets']], ['meet_id']);
    }

    protected function screen(array $input): array
    {
        return [
            'prefix' => 'Admin/Meet',
            'controller' => 'Meets',
            'action' => 'finances',
            (int)self::id($input, 'meet_id'),
        ];
    }

    protected function read(array $input, AssistantContext $context): array|string
    {
        $meet = $this->fetchTable('Meets')->find()->where(['Meets.id' => (int)self::id($input, 'meet_id')])->first();
        if ($meet === null) {
            return 'There is no such meet. Use list_meets.';
        }

        return ['meet' => ['id' => $meet->get('id'), 'name' => $meet->get('name')]]
            + (new MeetFinanceService())->summary($meet);
    }
}
