<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant\Prepare;

use App\Service\Ai\Assistant\AssistantContext;
use App\Service\Ai\Assistant\Data\DataTool;
use Cake\Routing\Router;

/**
 * `open_meet_wizard`: the way to set up a meet from its package. The package is a file, and the
 * conversation carries no files, so the tool sends the person to the wizard's drop zone, where the
 * document is read into proposals they accept step by step (Docs/ai-assistance.md, 6 and 9, 6c).
 */
final class MeetFromDocument extends DataTool
{
    public function name(): string
    {
        return 'open_meet_wizard';
    }

    public function description(): string
    {
        return 'Set up a new meet from its meet package (the host\'s PDF or Word document, and the events file): '
            . 'returns the link to the new-meet wizard, where the person drops the files and each step is filled '
            . 'from them, to check and accept. Use it when someone wants to add a meet from a document; this '
            . 'conversation cannot take files itself.';
    }

    public function schema(): array
    {
        return self::object([
            'hosted_by_this_club' => ['type' => 'boolean', 'description' => 'Whether the club hosts it, if known'],
        ]);
    }

    protected function screen(array $input): array
    {
        return ['prefix' => 'Admin/Meet', 'controller' => 'Meets', 'action' => 'wizard', 1];
    }

    protected function read(array $input, AssistantContext $context): array
    {
        return [
            'open' => Router::url($this->screen($input)),
            'next' => 'Give the person the link. On the first step they drop the meet package and the events file '
                . 'together; each step then shows what was read, to accept or change, and nothing is created until '
                . 'they finish the wizard. Help topic: new-meet-wizard.',
        ];
    }
}
