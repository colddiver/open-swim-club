<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant;

use App\Service\Help\HelpTopics;

/**
 * The help topics, as the assistant reads them: `search_help` finds the topics on a question,
 * `read_help` reads one. Only the topics the person may open, in their language.
 */
final class HelpTools
{
    /** Topics a search returns at most. */
    public const RESULTS = 6;

    /** A topic is cut here: long enough for any one of them, short enough for several in a turn. */
    public const MAX_CHARS = 16000;

    /** @return list<\App\Service\Ai\Assistant\Tool> */
    public static function all(): array
    {
        return [new class implements Tool {
            public function name(): string
            {
                return 'search_help';
            }

            public function description(): string
            {
                return 'Search the club application\'s help topics (how to do things in this application: '
                    . 'seasons, meets, entry files, payments, email, settings, AI assistance…). Returns the best '
                    . 'matching topics with a short excerpt. Search before answering any "how do I" question.';
            }

            public function schema(): array
            {
                return [
                    'type' => 'object',
                    'properties' => ['query' => [
                        'type' => 'string',
                        'description' => 'A few words, in the reader\'s language or English',
                    ]],
                    'required' => ['query'],
                ];
            }

            public function available(AssistantContext $context): bool
            {
                return true;
            }

            public function run(array $input, AssistantContext $context): string
            {
                return (string)json_encode(
                    HelpTools::search((string)($input['query'] ?? ''), $context),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                );
            }
        }, new class implements Tool {
            public function name(): string
            {
                return 'read_help';
            }

            public function description(): string
            {
                return 'Read one help topic in full, by its slug (from search_help). Answer from what it says, '
                    . 'and link to it as [its title](/help/slug).';
            }

            public function schema(): array
            {
                return [
                    'type' => 'object',
                    'properties' => ['slug' => ['type' => 'string']],
                    'required' => ['slug'],
                ];
            }

            public function available(AssistantContext $context): bool
            {
                return true;
            }

            public function run(array $input, AssistantContext $context): string
            {
                return HelpTools::read((string)($input['slug'] ?? ''), $context);
            }
        }];
    }

    /**
     * The topics the person may open, best match first: words of the query found in the title
     * count three times what they count in the text.
     *
     * @return array{topics: list<array{slug: string, title: string, url: string, excerpt: string}>}|array{none: string}
     */
    public static function search(string $query, AssistantContext $context): array
    {
        $words = array_values(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query)) ?: [],
            fn(string $w): bool => mb_strlen($w) > 2,
        ));
        $scored = [];
        foreach (HelpTopics::forReader($context->identity, $context->locale) as $topics) {
            foreach ($topics as $topic) {
                $text = (string)HelpTopics::markdown($topic['slug'], $context->locale);
                $title = mb_strtolower($topic['title']);
                $body = mb_strtolower($text);
                $score = 0;
                foreach ($words as $word) {
                    $score += 3 * substr_count($title, $word) + min(5, substr_count($body, $word));
                }
                if ($score > 0 || $words === []) {
                    $scored[] = [$score, $topic, $text, $words];
                }
            }
        }
        usort($scored, fn(array $a, array $b): int => $b[0] <=> $a[0]);
        $out = [];
        foreach (array_slice($scored, 0, self::RESULTS) as [, $topic, $text, $words]) {
            $out[] = [
                'slug' => $topic['slug'],
                'title' => $topic['title'],
                'url' => '/help/' . $topic['slug'],
                'excerpt' => self::excerpt($text, $words),
            ];
        }

        return $out === []
            ? ['none' => 'No help topic matches. Try other words, or say that the help does not cover it.']
            : ['topics' => $out];
    }

    /** A topic's text, if the person may open it; otherwise why not. */
    public static function read(string $slug, AssistantContext $context): string
    {
        $topic = HelpTopics::find($slug);
        if ($topic === null || !HelpTopics::applies($topic['requires'])) {
            return 'There is no help topic "' . $slug . '". Use search_help to find one.';
        }
        if (!HelpTopics::mayRead($context->identity, $topic['audience'])) {
            return 'This person may not open the help topic "' . $slug . '".';
        }
        $text = (string)HelpTopics::markdown($slug, $context->locale);
        if (mb_strlen($text) > self::MAX_CHARS) {
            $text = mb_substr($text, 0, self::MAX_CHARS) . "\n\n[The topic goes on; this is its first part.]";
        }

        return 'URL: /help/' . $slug . "\n\n" . $text;
    }

    /**
     * The passage around the first word found, or the topic's start.
     *
     * @param list<string> $words
     */
    private static function excerpt(string $text, array $words): string
    {
        // Comments and figures are not prose.
        $text = (string)preg_replace('/<!--.*?-->|!\[[^\]]*\]\([^)]*\)/s', '', $text);
        $text = (string)preg_replace('/\s+/u', ' ', $text);
        $at = 0;
        foreach ($words as $word) {
            $found = mb_stripos($text, $word);
            if ($found !== false) {
                $at = max(0, $found - 80);
                break;
            }
        }

        return trim(mb_substr($text, $at, 300));
    }
}
