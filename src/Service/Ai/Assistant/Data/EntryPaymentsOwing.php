<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant\Data;

use App\Service\Ai\Assistant\AssistantContext;
use App\Service\MeetEntries\ClubEntryPayments;

/** `entry_payments_owing`: what members still owe for the entries the club made at a meet. */
final class EntryPaymentsOwing extends DataTool
{
    public function name(): string
    {
        return 'entry_payments_owing';
    }

    public function description(): string
    {
        return 'For a meet the club enters through an entry file: how many members still owe for the entries the '
            . 'club made for them, and the total, as the Entry Files page shows. Names only if member data is allowed.';
    }

    public function schema(): array
    {
        return self::object(['meet_id' => ['type' => 'integer', 'description' => 'From list_meets']], ['meet_id']);
    }

    protected function offersNames(): bool
    {
        return true;
    }

    protected function screen(array $input): array
    {
        return [
            'prefix' => 'Admin/Meet',
            'controller' => 'EntryFiles',
            'action' => 'index',
            (int)self::id($input, 'meet_id'),
        ];
    }

    protected function read(array $input, AssistantContext $context): array|string
    {
        $id = (int)self::id($input, 'meet_id');
        $meet = $this->fetchTable('Meets')->find()->where(['Meets.id' => $id])->first();
        if ($meet === null) {
            return 'There is no such meet. Use list_meets.';
        }
        $owing = (new ClubEntryPayments())->owing($id);
        $out = [
            'meet' => ['id' => $id, 'name' => $meet->get('name')],
            'members_owing' => $owing['count'],
            'total_owing' => $owing['total'],
        ];
        if ($this->names()) {
            $out['names'] = $owing['names'];
        }

        return $out;
    }
}
