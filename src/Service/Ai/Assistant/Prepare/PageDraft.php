<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant\Prepare;

use App\Service\Ai\Assistant\AssistantContext;
use App\Service\Ai\Assistant\Data\DataTool;
use App\Service\Ai\Assistant\Drafts;
use App\Service\Ai\Assistant\ScreenAccess;
use App\Service\Cms\SeasonPackageList;
use App\Service\Cms\Wording;
use App\Service\Help\HelpTopics;
use Cake\Utility\Text;

/**
 * `draft_page`: the new-page form opened with a title, an address and content the assistant wrote, in each
 * of the club's languages (Docs/ai-assistance.md, 9, 6c). The person reads it, saves it as a draft and
 * publishes it themselves.
 */
final class PageDraft extends DataTool
{
    /** What a page says to have the packages on sale shown there. */
    private const PACKAGES = '{{' . SeasonPackageList::TOKEN . '}}';

    public function name(): string
    {
        return 'draft_page';
    }

    public function description(): string
    {
        return 'Draft a new public page of the club\'s website: opens the new-page form with the title and content '
            . 'filled in, in each of the club\'s languages (' . implode(', ', Wording::languages()) . '). Write the '
            . 'content in Markdown for somebody who does not know the club: short sections with headings from ##, '
            . 'and tables for schedules. For the membership packages, put ' . self::PACKAGES . ' alone on a line, in '
            . 'every language: the site shows there a table of what is on sale the day the page is read, with the '
            . 'prices, so do not write packages or prices yourself. Do not repeat the title in it. Anyone can read '
            . 'the page, so name no member, and take every date and time from a data tool (season_packages), never '
            . 'from memory. Returns a link. Nothing is saved or published: the person opens it, checks it, saves it as '
            . 'a draft and publishes it. It makes new pages only; it cannot change one there is.';
    }

    public function schema(): array
    {
        $properties = [
            'slug' => [
                'type' => 'string',
                'description' => 'The end of its address, /content/<slug>: lowercase letters, numbers and hyphens',
            ],
        ];
        foreach (Wording::languages() as $locale) {
            $properties['title_' . $locale] = ['type' => 'string', 'description' => 'The title, in ' . $locale];
            $properties['content_' . $locale] = [
                'type' => 'string',
                'description' => 'The content in Markdown, in ' . $locale,
            ];
        }
        $first = Wording::mainLanguage();

        return self::object($properties, ['slug', 'title_' . $first, 'content_' . $first]);
    }

    protected function screen(array $input): array
    {
        return ['prefix' => 'Admin/Cms', 'controller' => 'Pages', 'action' => 'add'];
    }

    protected function read(array $input, AssistantContext $context): array|string
    {
        $prefill = self::prefill($input);
        $main = $prefill['_translations'][Wording::mainLanguage()] ?? [];
        if (!isset($main['title'], $main['content']) || $prefill['slug'] === '') {
            return 'A page needs an address, a title and content. Write them, then call this again.';
        }
        // Qualified: pages are translated, and their translations join a table with columns of its own.
        $taken = $this->fetchTable('CmsPages')->exists(['CmsPages.slug' => $prefill['slug']]);
        if ($taken) {
            return 'There is already a page at /content/' . $prefill['slug'] . '. Choose another slug, or, if the '
                . 'person wants that page changed, say that they edit it themselves at '
                . ScreenAccess::url(['action' => 'index'] + $this->screen($input)) . '.';
        }

        return [
            'open' => Drafts::link($this->screen($input), $context),
            'address' => '/content/' . $prefill['slug'],
            'languages' => array_keys($prefill['_translations']),
            'next' => 'Give the person the link. They check the wording and every figure, save the page as a draft, '
                . 'then publish it from the list of pages. Tell them that publishing does not put it in the menu '
                . '(they add it at ' . ScreenAccess::url(
                    ['prefix' => 'Admin/Cms', 'controller' => 'Menus', 'action' => 'index'],
                ) . '), and that ' . self::PACKAGES . ' follows the season, while anything written out, such as '
                . 'practice times, stays as written.',
        ];
    }

    /**
     * The form's fields from what the tool was called with: the content as HTML, sanitised.
     *
     * @param array<string, mixed> $input
     * @return array{slug: string, _translations: array<string, array<string, string>>}
     */
    public static function prefill(array $input): array
    {
        $translations = [];
        foreach (Wording::languages() as $locale) {
            $title = trim(mb_substr((string)($input['title_' . $locale] ?? ''), 0, 255));
            $content = trim(mb_substr((string)($input['content_' . $locale] ?? ''), 0, 40000));
            $fields = array_filter([
                'title' => $title,
                'content' => $content === '' ? '' : HelpTopics::safeHtml($content, outsideLinks: true),
            ], fn(string $value): bool => $value !== '');
            if ($fields !== []) {
                $translations[$locale] = $fields;
            }
        }

        return [
            'slug' => trim(mb_substr(strtolower(Text::slug((string)($input['slug'] ?? ''))), 0, 100), '-'),
            '_translations' => $translations,
        ];
    }
}
