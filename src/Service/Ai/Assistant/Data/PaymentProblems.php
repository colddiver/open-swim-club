<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant\Data;

use App\Service\Ai\Assistant\AssistantContext;
use Feedback\Service\Access;
use Feedback\Service\OpenReports;

/**
 * `payment_problems`: payment trouble filed for triage (App\Service\PaymentProblems) and still open.
 *
 * Not a screen of the admin panel: the reports are the Feedback plugin's, read through its public
 * service, and who may know about them is its rule, the one for triage.
 */
final class PaymentProblems extends DataTool
{
    public function name(): string
    {
        return 'payment_problems';
    }

    public function description(): string
    {
        return 'Open payment problems filed for triage: charges no payment records, refunds that failed or were '
            . 'never matched, disputes, webhooks refused or silent. How many, and the most recent with their titles '
            . 'and triage links.';
    }

    public function schema(): array
    {
        return self::object([
            'limit' => ['type' => 'integer', 'description' => 'How many to list, at most (default 10)'],
        ]);
    }

    public function available(AssistantContext $context): bool
    {
        return Access::canTriage($context->identity);
    }

    public function run(array $input, AssistantContext $context): string
    {
        if (!$this->available($context)) {
            return 'Refused: this person may not triage reports, where payment problems are kept, so they are not '
                . 'shown to them either. Tell them so.';
        }
        $found = (new OpenReports())->ofClass('payment', max(1, min(20, self::id($input, 'limit') ?? 10)));
        $found['screen'] = '/feedback/triage';

        return (string)json_encode($found, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    protected function screen(array $input): array
    {
        return ['plugin' => 'Feedback', 'controller' => 'Triage', 'action' => 'index'];
    }

    protected function read(array $input, AssistantContext $context): array
    {
        return [];
    }
}
