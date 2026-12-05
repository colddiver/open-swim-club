<?php
declare(strict_types=1);

namespace Feedback\Service;

use League\CommonMark\CommonMarkConverter;
use League\CommonMark\Exception\CommonMarkException;
use Throwable;

/**
 * Report text, written as Markdown and read as HTML.
 *
 * ## Why Markdown and not a rich text editor
 *
 * {@see AgentBrief} already emits Markdown — headings, `**bold**`, fenced code — because that is
 * what a developer or an agent reads a report as. Storing the body as HTML would mean converting it
 * back out again for the brief, and a stray `<p>` in a brief is the same fault as a stray `<p>` in a
 * definition list: markup leaking into somewhere that wanted text. Markdown is the format the
 * pipeline already speaks, so the body is stored in it and rendered on the way out.
 *
 * It also degrades honestly. Markdown source is legible on its own, so a report written before this
 * existed, or read somewhere this class is not available, still says what it said.
 *
 * ## What is not allowed through
 *
 * Reporters are authenticated staff, not the public, but a report is read by an administrator on a
 * privileged page and that is exactly where a stored script would matter most. So raw HTML in the
 * source is **stripped**, not escaped and not passed through, and unsafe link schemes are refused.
 * Nothing a reporter types can put markup of their own into the triage queue.
 */
class Markdown
{
    /**
     * Markdown to HTML, or escaped plain text when the converter is not installed.
     *
     * The fallback matters: `league/commonmark` is the host application's dependency, and this
     * plugin is meant to lift into an application that may not have it. A report is then shown as
     * the Markdown a person typed, which is readable, rather than the page failing.
     */
    public static function toHtml(?string $markdown): string
    {
        $markdown = trim((string)$markdown);
        if ($markdown === '') {
            return '';
        }

        if (!class_exists(CommonMarkConverter::class)) {
            return '<p style="white-space:pre-wrap;">' . h($markdown) . '</p>';
        }

        try {
            $converter = new CommonMarkConverter([
                // The two that matter. `strip` removes author HTML outright — escaping it would
                // show `<script>` as text on the page, which is safe but reads as a bug.
                'html_input' => 'strip',
                'allow_unsafe_links' => false,
                'max_nesting_level' => 20,
            ]);

            return (string)$converter->convert($markdown);
        } catch (CommonMarkException | Throwable) {
            // Malformed input must not cost the reader the report.
            return '<p style="white-space:pre-wrap;">' . h($markdown) . '</p>';
        }
    }

    /** True when the host can render Markdown, so the form can say whether formatting will show. */
    public static function available(): bool
    {
        return class_exists(CommonMarkConverter::class);
    }
}
