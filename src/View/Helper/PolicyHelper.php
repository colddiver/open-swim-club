<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\View\Helper;

/**
 * Renders admin-authored policy text — currently the privacy policy — inside a page.
 *
 * Two things have to happen that a bare echo did not do.
 *
 * The text carries the same {{token}} placeholders as the theme blocks: {{site.name}} was
 * showing up literally in the middle of a sentence about consenting to disclosure, which
 * reads as a broken page at exactly the wrong moment. AppController already builds the
 * token map and hands it to the view, so this expands them the same way theme blocks do —
 * an unknown token is left alone rather than blanked, so a typo is visible instead of
 * silently swallowing a clause.
 *
 * And the text is authored as a standalone document, so it opens with its own "Privacy
 * Policy" heading. Every screen that shows it supplies a heading of its own — a page title,
 * a card header, a label above the consent checkbox — so the reader saw the title twice.
 * The document's own leading heading is dropped when it is embedded.
 */
class PolicyHelper extends Helper
{
    /**
     * Expands {{token}} placeholders using the current locale's map.
     *
     * Falls back to the English value for a token that has no translation, matching how
     * theme blocks resolve, so a policy is never half-empty in French.
     */
    public function tokens(?string $html): string
    {
        $html = (string)$html;
        if ($html === '' || !str_contains($html, '{{')) {
            return $html;
        }

        $map  = (array)($this->getView()->get('siteStringMap') ?? []);
        $lang = (string)($this->getView()->get('lang') ?? 'en');
        $tokens = (array)($map[$lang] ?? []) + (array)($map['en'] ?? []);

        return (string)preg_replace_callback(
            '/\{\{([^}]+)\}\}/',
            fn(array $m): string => (string)($tokens[trim($m[1])] ?? $m[0]),
            $html
        );
    }

    /**
     * The policy body ready to embed: tokens expanded, its own title removed.
     *
     * Only a heading at the very start goes — the numbered section headings inside the
     * document are the document's structure and stay.
     */
    public function body(?string $html): string
    {
        $html = $this->tokens($html);
        if ($html === '') {
            return '';
        }

        return (string)preg_replace(
            '~^\s*<h[1-6][^>]*>.*?</h[1-6]>\s*~is',
            '',
            $html,
            1
        );
    }
}
