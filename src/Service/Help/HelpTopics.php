<?php
declare(strict_types=1);

namespace App\Service\Help;

use App\Auth\Staff;
use App\Lib\LocalPath;
use App\Service\Ai\AiSettings;
use Cake\Core\Configure;
use Cake\I18n\Number;
use Dom\HTMLDocument;
use League\CommonMark\CommonMarkConverter;
use League\CommonMark\Extension\Table\TableExtension;
use Throwable;

/**
 * The help topics: what there is, who may read it, and in which language.
 *
 * ## Why the content is files and not rows
 *
 * A help topic describes how *this application* works. It goes stale when a tab is renamed or a
 * button moves — not when the club changes — so it belongs beside the code it describes and should
 * be edited in the same commit that moves the button. Rows in a table would mean every club's copy
 * drifting from the app they are running, with nobody to notice.
 *
 * The trade is that a club cannot write its own topics. That is the right way round: this is the
 * manual, not the noticeboard.
 *
 * ## Layout
 *
 *     resources/help/manifest.php          slug => audience, icon, section, position
 *     resources/help/<slug>/en.md          the topic, one file per locale
 *     resources/help/<slug>/fr.md
 *     resources/help/<slug>/figures/*.svg  schematics, referenced as ordinary Markdown images
 *
 * The **title is the first heading of the localised file**, not a manifest entry, so it is
 * translated by the same edit that translates the topic and cannot fall out of step with it.
 */
class HelpTopics
{
    /** Who a topic is written for. Ordered widest first. */
    public const AUDIENCES = ['everyone', 'coach', 'executive'];

    /**
     * Every topic in the manifest, in reading order, whatever the reader is allowed to see.
     *
     * @return array<string, array{slug: string, audience: string, icon: string, section: string, position: int, requires: string|null}>
     */
    public static function all(): array
    {
        static $topics = null;
        if ($topics !== null) {
            return $topics;
        }

        $manifest = self::root() . 'manifest.php';
        $raw = is_file($manifest) ? (array)require $manifest : [];

        $topics = [];
        foreach ($raw as $slug => $meta) {
            // A manifest entry with no directory is a topic somebody started and did not finish.
            // Listing it would put a dead link on the index.
            if (!is_dir(self::root() . $slug)) {
                continue;
            }
            $topics[$slug] = [
                'slug' => (string)$slug,
                'audience' => in_array($meta['audience'] ?? '', self::AUDIENCES, true)
                    ? $meta['audience']
                    // An unrecognised audience is read as the narrowest one. A typo in the manifest
                    // should hide a topic from people, never show one to everybody.
                    : 'executive',
                'icon' => (string)($meta['icon'] ?? 'bi-book'),
                'section' => (string)($meta['section'] ?? ''),
                'position' => (int)($meta['position'] ?? 0),
                // What must be switched on for the topic to apply (see applies()); null is always.
                'requires' => isset($meta['requires']) ? (string)$meta['requires'] : null,
            ];
        }

        uasort($topics, fn(array $a, array $b): int => $a['position'] <=> $b['position']);

        return $topics;
    }

    /**
     * The topics this reader may open, grouped by section in reading order.
     *
     * @return array<string, list<array{slug: string, audience: string, icon: string, section: string, position: int, title: string}>>
     */
    public static function forReader(mixed $identity, string $locale): array
    {
        $sections = [];
        foreach (self::all() as $topic) {
            if (!self::mayRead($identity, $topic['audience']) || !self::applies($topic['requires'])) {
                continue;
            }
            $topic['title'] = self::title($topic['slug'], $locale);
            $sections[$topic['section']][] = $topic;
        }

        return $sections;
    }

    /**
     * Whether there is anything here for this reader. The menus ask it on every page, so it opens
     * none of the topics, as forReader() does for their titles.
     */
    public static function anyFor(mixed $identity): bool
    {
        foreach (self::all() as $topic) {
            if (self::mayRead($identity, $topic['audience']) && self::applies($topic['requires'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * May this reader open a topic written for this audience?
     *
     * The three audiences map onto what somebody actually does with the application:
     *
     * - `executive` — the committee and the administrators, the people the admin panel is for.
     * - `coach` — plus anyone coaching this season. A coach has no admin panel, so a topic they
     *   need is reached from the user menu instead.
     * - `everyone` — any signed-in member.
     *
     * Nothing here is public. Help describes screens you need an account to reach, and a page
     * explaining how to run a club's finances is not something to hand a passer-by.
     */
    public static function mayRead(mixed $identity, string $audience): bool
    {
        if ($identity === null) {
            return false;
        }

        // Mirrors AppController's $canAccessAdmin, which mirrors $isExecutive in
        // config/permissions.php — the rule that actually guards the admin panel.
        $isExecutive = Staff::is($identity);

        return match ($audience) {
            'everyone' => true,
            'coach' => Staff::leads($identity),
            default => $isExecutive,
        };
    }

    /**
     * Does a topic, or a passage, apply to this club as it is set up?
     *
     * A reader whose club has not connected a model should not read about buttons they will never
     * see. `ai` holds when any task category is connected, `ai:<category>` when that one is
     * (Docs/ai-assistance.md, 11.4). Null always holds; a condition this does not know never does,
     * so a typo hides a passage rather than showing one that does not apply.
     */
    public static function applies(?string $requires): bool
    {
        if ($requires === null || $requires === '') {
            return true;
        }
        if ($requires === 'ai') {
            return AiSettings::load()->anyEnabled();
        }
        if (str_starts_with($requires, 'ai:') && in_array(substr($requires, 3), AiSettings::CATEGORIES, true)) {
            return AiSettings::load()->isEnabled(substr($requires, 3));
        }

        return false;
    }

    /** Whether a `requires` value is one applies() knows. */
    public static function knownRequirement(string $requires): bool
    {
        return $requires === 'ai'
            || (str_starts_with($requires, 'ai:') && in_array(substr($requires, 3), AiSettings::CATEGORIES, true));
    }

    /**
     * The topic's Markdown without the passages that do not apply:
     * `<!-- requires: ai:translation -->` … `<!-- /requires -->`.
     */
    public static function withoutPassagesOff(string $markdown): string
    {
        return (string)preg_replace_callback(
            '/<!--\s*requires:\s*([a-z:]+)\s*-->(.*?)<!--\s*\/requires\s*-->\n?/s',
            fn(array $m): string => self::applies($m[1]) ? $m[2] : '',
            $markdown,
        );
    }

    /**
     * A topic's Markdown in the best available language, without the passages that do not apply,
     * or null: what the assistant reads (App\Service\Ai\Assistant\HelpTools).
     */
    public static function markdown(string $slug, string $locale): ?string
    {
        $source = self::source($slug, $locale);

        return $source !== null ? self::withoutPassagesOff($source['markdown']) : null;
    }

    /**
     * Markdown to HTML for what a model wrote: as a topic is rendered, author HTML stripped, and no
     * pictures. A browser fetches one by itself, and a text planted where the model reads could have it
     * put what it read in the address. Links go to this site only, for the same reason; the address of
     * any other is written out.
     */
    public static function safeHtml(string $markdown, bool $outsideLinks = false): string
    {
        $document = HTMLDocument::createFromString(
            '<!DOCTYPE html><body>' . self::toHtml($markdown) . '</body>',
            LIBXML_NOERROR,
            'UTF-8',
        );
        foreach (iterator_to_array($document->querySelectorAll('img')) as $picture) {
            $picture->replaceWith((string)$picture->getAttribute('alt'));
        }
        foreach (iterator_to_array($document->querySelectorAll('a')) as $link) {
            $address = (string)$link->getAttribute('href');
            if ($outsideLinks || LocalPath::from($address) !== null) {
                continue;
            }
            $words = $link->textContent;
            $link->replaceWith($address === '' || $words === $address ? $words : $words . ' (' . $address . ')');
        }

        return $document->body->innerHTML ?? '';
    }

    /** Is this a slug the manifest knows about? */
    public static function exists(string $slug): bool
    {
        return isset(self::all()[$slug]);
    }

    /** One topic's metadata, or null. */
    public static function find(string $slug): ?array
    {
        return self::all()[$slug] ?? null;
    }

    /**
     * The topic's title: the first heading of the localised file.
     *
     * Falls back to the slug rather than to nothing, so a topic whose file is missing its heading
     * still has something clickable on the index instead of a blank row.
     */
    public static function title(string $slug, string $locale): string
    {
        $body = self::source($slug, $locale);
        if ($body !== null && preg_match('/^\#\s+(.+)$/m', $body['markdown'], $m)) {
            return trim($m[1]);
        }

        return str_replace('-', ' ', $slug);
    }

    /**
     * The topic as HTML, plus which language it is actually in.
     *
     * `locale` is what came back; when it differs from what was asked for, the reader is told —
     * see templates/Help/view.php. Silently serving English to somebody reading in French is how a
     * missing translation stays missing for a year.
     *
     * @return array{html: string, locale: string, requested: string}|null
     */
    public static function render(string $slug, string $locale): ?array
    {
        $source = self::source($slug, $locale);
        if ($source === null) {
            return null;
        }

        return [
            'html' => self::figures($slug, self::toHtml(self::withoutPassagesOff($source['markdown']))),
            'locale' => $source['locale'],
            'requested' => $locale,
        ];
    }

    /**
     * Which locales a topic has been written in.
     *
     * Used by `bin/cake audit_help`, so "the French is missing" is something the build says rather
     * than something a French reader discovers.
     *
     * @return list<string>
     */
    public static function locales(string $slug): array
    {
        $files = glob(self::root() . $slug . DS . '*.md') ?: [];

        return array_values(array_map(fn(string $f): string => basename($f, '.md'), $files));
    }

    // ── Internals ─────────────────────────────────────────────────────────────

    /**
     * The topic's Markdown in the best available language.
     *
     * The order is: what was asked for, then the club's first configured locale, then English,
     * then whatever exists. The last step matters for a club that runs French only — falling all
     * the way through to "nothing" because no `en.md` was written would be absurd.
     *
     * @return array{markdown: string, locale: string}|null
     */
    private static function source(string $slug, string $locale): ?array
    {
        if (!self::exists($slug)) {
            return null;
        }

        // Written by AppController from `site_settings.locales`, so a club running French only
        // prefers its own language over English when a topic is missing the reader's.
        $configured = (array)Configure::read('App.configuredLocales', []);
        $candidates = array_unique(array_filter(array_merge(
            [$locale],
            $configured,
            ['en'],
            self::locales($slug),
        )));

        foreach ($candidates as $candidate) {
            $path = self::root() . $slug . DS . $candidate . '.md';
            if (is_file($path)) {
                return ['markdown' => (string)file_get_contents($path), 'locale' => (string)$candidate];
            }
        }

        return null;
    }

    /**
     * Markdown to HTML.
     *
     * Author HTML is **stripped**, exactly as it is for a feedback report. That is not about
     * trusting the author — this content is in the repository and was reviewed — but about the one
     * way in: a topic is rendered on a privileged page, and leaving the door open costs nothing to
     * close. Figures get in through {@see self::figures()} instead, which only ever inlines a file
     * that is already in the topic's own directory.
     */
    private static function toHtml(string $markdown): string
    {
        if (!class_exists(CommonMarkConverter::class)) {
            return '<pre>' . h($markdown) . '</pre>';
        }

        try {
            $converter = new CommonMarkConverter([
                'html_input' => 'strip',
                'allow_unsafe_links' => false,
                'max_nesting_level' => 20,
            ]);

            // Tables are not in the CommonMark core spec — they are a GitHub extension — so
            // without this a `| a | b |` table renders as a paragraph full of pipe characters.
            // Several topics use one, and it is the right shape for "this column, that column":
            // which ledger line comes from where, what each tab is for.
            $converter->getEnvironment()->addExtension(new TableExtension());

            return (string)$converter->convert($markdown);
        } catch (Throwable) {
            return '<pre>' . h($markdown) . '</pre>';
        }
    }

    /**
     * Turn `![Caption](figures/thing.svg)` into the drawing itself.
     *
     * ## Why inline, and not an `<img>`
     *
     * These are schematics of the application's own screens, drawn rather than photographed —
     * a screenshot of this application shows real members and real money, which is not something to
     * ship to every club that installs it.
     *
     * Inlining the SVG rather than linking it buys two things an `<img>` cannot have: the drawing
     * inherits the page's colours through `currentColor`, so it is legible in either theme and
     * follows the club's palette; and its labels can be translated, because they are tokens the
     * renderer substitutes rather than pixels. See {@see self::localiseFigure()}.
     *
     * Anything that is not an SVG in the topic's own `figures/` directory is left exactly as the
     * Markdown wrote it, so dropping a `.png` in later needs no code change.
     */
    private static function figures(string $slug, string $html): string
    {
        return (string)preg_replace_callback(
            '~<img src="figures/(?<name>[A-Za-z0-9._-]+)\.svg" alt="(?<alt>[^"]*)"[^>]*>~',
            function (array $m) use ($slug): string {
                $path = self::root() . $slug . DS . 'figures' . DS . $m['name'] . '.svg';
                if (!is_file($path)) {
                    // Say so, rather than rendering a gap. A figure that was renamed and not
                    // updated is otherwise invisible until somebody wonders what the text refers to.
                    return '<p class="text-muted small"><em>'
                        . h(__('Diagram missing: {0}', $m['name'])) . '</em></p>';
                }

                // Authoring notes are stripped rather than shipped: they explain the drawing to
                // whoever edits it next, and a {{token}} inside one is not a label.
                $svg = (string)preg_replace('~<!--.*?-->~s', '', (string)file_get_contents($path));
                $svg = self::localiseFigure(trim($svg));
                $caption = html_entity_decode($m['alt'], ENT_QUOTES | ENT_HTML5, 'UTF-8');

                return '<figure class="help-figure">' . $svg
                    . ($caption === '' ? '' : '<figcaption>' . h($caption) . '</figcaption>')
                    . '</figure>';
            },
            $html,
        );
    }

    /**
     * Put the reader's own language into the drawing.
     *
     * A figure writes a screen's labels as `{{Finances}}` rather than as text, and every one of
     * them is a string this application already shows somewhere — the tab really is called
     * *Finances*, and the catalogue really does translate it. So the drawing reuses the
     * application's own translations and cannot caption a tab differently from the tab.
     *
     * A token with no translation renders as the English inside it, which is what the rest of the
     * application does too.
     */
    private static function localiseFigure(string $svg): string
    {
        return (string)preg_replace_callback(
            '~\{\{(?<text>.+?)\}\}~',
            function (array $m): string {
                // `{{msgid}}`, or `{{msgid|arg|arg}}` for a message with placeholders — the guest
                // button really does read *Add "Smith, John" as guest*, and a figure that showed
                // the bare format string would be showing something the screen never says. The
                // non-greedy match is what lets a msgid contain `{0}` without ending the token.
                // Entities first: a figure has to write `&amp;` to be valid XML, while the msgid
                // in the catalogue is the plain `&` somebody typed into a template.
                $token = html_entity_decode($m['text'], ENT_QUOTES | ENT_XML1, 'UTF-8');
                $parts = array_map('trim', explode('|', $token));
                $msgid = array_shift($parts);
                $parts = array_map(self::money(...), $parts);

                return h($parts === [] ? __($msgid) : __($msgid, ...$parts));
            },
            $svg,
        );
    }

    /**
     * An amount in a figure, written the way the reader's locale writes money.
     *
     * A figure is a static file, so an argument like `$40.00` is stored one way and has to read
     * correctly in every language. Left alone it produced *"Rabais de $40.00"* — English money in a
     * French sentence, which is exactly the half-translated seam this application keeps sweeping up.
     *
     * Only something that is unambiguously an amount is touched. Every other argument — a name, a
     * date, a label — passes through untouched, because guessing at those would be worse than the
     * problem being solved.
     */
    private static function money(string $arg): string
    {
        if (!preg_match('/^\$?(-?\d+(?:\.\d{1,2})?)$/', $arg, $m)) {
            return $arg;
        }

        // Currency and locale are both already set for this request by App\Controller\AppController.
        //
        // The country code is then stripped. ICU disambiguates a dollar currency with it —
        // "CA$40.00" in English, "40,00 $CA" in French — while every screen in this application
        // shows a bare "$". A figure is a picture of a screen, so it follows the screen; what it
        // keeps from ICU is the part that actually differs by language, which is where the symbol
        // sits and which mark separates the decimals.
        return trim((string)preg_replace(
            '/[A-Z]{2}(?=\p{Sc})|(?<=\p{Sc})[A-Z]{2}/u',
            '',
            Number::currency((float)$m[1]),
        ));
    }

    private static function root(): string
    {
        return ROOT . DS . 'resources' . DS . 'help' . DS;
    }
}
