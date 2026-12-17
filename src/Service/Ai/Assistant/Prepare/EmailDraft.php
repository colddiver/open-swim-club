<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant\Prepare;

use App\Service\Ai\Assistant\AssistantContext;
use App\Service\Ai\Assistant\Data\DataTool;
use App\Service\Ai\Assistant\Drafts;
use App\Service\Help\HelpTopics;
use Cake\Core\Configure;

/**
 * `draft_email`: the group email composer opened with a subject and message the assistant wrote,
 * in each of the club's languages, for the person to choose the recipients and a template, read,
 * change and send themselves (Docs/ai-assistance.md, 9, 6c). The send check runs as for any email.
 */
final class EmailDraft extends DataTool
{
    public function name(): string
    {
        return 'draft_email';
    }

    public function description(): string
    {
        return 'Draft a group email to members: opens the email composer with the subject and message filled in, '
            . 'in each of the club\'s languages (' . implode(', ', self::locales()) . '). Write the message in '
            . 'Markdown, warm and brief, as the club would. It goes to everyone at once, so greet them all and '
            . 'never use a {{user...}} token such as {{user.first_name}}: it cannot be filled. Returns a link. '
            . 'Nothing is sent: the person opens it, '
            . 'chooses the recipients and a template, checks the wording, and sends it themselves.';
    }

    public function schema(): array
    {
        $properties = [];
        foreach (self::locales() as $locale) {
            $properties['subject_' . $locale] = ['type' => 'string', 'description' => 'The subject, in ' . $locale];
            $properties['body_' . $locale] = [
                'type' => 'string',
                'description' => 'The message in Markdown, in ' . $locale,
            ];
        }
        $properties['season_id'] = ['type' => 'integer', 'description' => 'The season whose members it is for, if any'];
        $first = self::locales()[0];

        return self::object($properties, ['subject_' . $first, 'body_' . $first]);
    }

    protected function screen(array $input): array
    {
        return ['prefix' => 'Admin/Email', 'controller' => 'Campaigns', 'action' => 'add'];
    }

    protected function read(array $input, AssistantContext $context): array|string
    {
        $prefill = self::prefill($input);
        if ($prefill['subjects'] === [] || $prefill['bodies'] === []) {
            return 'An email needs a subject and a message. Write them, then call this again.';
        }

        return [
            'open' => Drafts::link($this->screen($input), $context),
            'languages' => array_keys($prefill['bodies']),
            'next' => 'Give the person the link. They choose the recipients and a template, check the wording, and '
                . 'send it themselves. Nothing is sent until they do.',
        ];
    }

    /**
     * The composer's prefill from what the tool was called with: the message as HTML, sanitised.
     *
     * @param array<string, mixed> $input
     * @return array{subjects: array<string, string>, bodies: array<string, string>, season_id: int|null}
     */
    public static function prefill(array $input): array
    {
        $subjects = [];
        $bodies = [];
        foreach (self::locales() as $locale) {
            $subject = trim(mb_substr((string)($input['subject_' . $locale] ?? ''), 0, 250));
            $body = trim(mb_substr((string)($input['body_' . $locale] ?? ''), 0, 20000));
            if ($subject !== '') {
                $subjects[$locale] = $subject;
            }
            if ($body !== '') {
                $bodies[$locale] = HelpTopics::safeHtml($body, outsideLinks: true);
            }
        }

        return ['subjects' => $subjects, 'bodies' => $bodies, 'season_id' => self::id($input, 'season_id')];
    }

    /** @return non-empty-list<string> */
    private static function locales(): array
    {
        $locales = array_values(array_filter((array)Configure::read('App.configuredLocales', ['en']), 'is_string'));

        return $locales !== [] ? $locales : ['en'];
    }
}
