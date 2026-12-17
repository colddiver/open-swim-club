<?php
declare(strict_types=1);

namespace App\Service\Cms;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Where a token is used: every place the site fills one in.
 *
 * The visual editor names its tokens by id (`widget.12.k3x9.heading`), which makes this list the way
 * to find out what a key is for; and what nothing uses may be deleted, or claimed by a block. So it
 * has to be complete: widgets and their templates, theme blocks (their default HTML too), the site's
 * styles, the emails in every language, the privacy policy, and the wording of other tokens. The
 * pages are not in it: they are printed as written.
 */
class TokenUsages
{
    use LocatorAwareTrait;

    /** As SiteTokens and the mailers read one: spaces inside the braces are allowed. */
    private const PLACEHOLDER = '/\{\{([^}]+)\}\}/';

    /**
     * @var list<array{kind: string, id: int, label: string, owner: string, visual: bool, keys: array<string, true>}>|null
     */
    private ?array $sources = null;

    /**
     * How many places name each of these keys, as [key => count].
     *
     * @param array<string> $keys
     * @return array<string, int>
     */
    public function counts(array $keys): array
    {
        $counts = array_fill_keys($keys, 0);
        foreach ($keys as $key) {
            $counts[$key] = count($this->of($key));
        }

        return $counts;
    }

    /**
     * Every place that names this key.
     *
     * @return list<array{kind: string, id: int, label: string, owner: string, visual: bool}>
     */
    public function of(string $key): array
    {
        $out = [];
        foreach ($this->sources() as $source) {
            if (isset($source['keys'][$key]) && ($source['kind'] !== 'token' || $source['label'] !== $key)) {
                unset($source['keys']);
                $out[] = $source;
            }
        }

        return $out;
    }

    /** True when something other than $owner names this key. */
    public function usedOutside(string $key, string $owner): bool
    {
        foreach ($this->of($key) as $place) {
            if ($place['owner'] !== $owner) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{kind: string, id: int, label: string, owner: string, visual: bool, keys: array<string, true>}>
     */
    private function sources(): array
    {
        if ($this->sources !== null) {
            return $this->sources;
        }
        $this->sources = [];

        foreach ($this->fetchTable('CmsWidgets')->unhydratedFind()->all() as $w) {
            $text = (string)$w['html_content'];
            $this->add('widget', $w['id'], $w['name'], 'widget:' . $w['id'], [$text], $w['builder'] !== null);
        }
        foreach ($this->fetchTable('CmsThemeBlocks')->unhydratedFind()->all() as $b) {
            $this->add(
                'theme_block',
                $b['id'],
                $b['label'] ?: $b['block_name'],
                'block:' . $b['block_name'],
                [$b['block_html'], $b['default_html']],
                $b['builder'] !== null,
            );
        }
        foreach ($this->fetchTable('SiteStyles')->unhydratedFind()->all() as $s) {
            $this->add('site_style', $s['id'], $s['style_key'], 'style:' . $s['style_key'], [$s['css_content']]);
        }
        foreach ($this->fetchTable('CmsWidgetTemplates')->unhydratedFind()->all() as $t) {
            $this->add('widget_template', $t['id'], $t['name'], 'widget_template:' . $t['id'], [$t['template_html']]);
        }
        foreach ($this->fetchTable('EmailTemplates')->find('translations')->all() as $e) {
            $texts = [$e->get('body_html'), ...$this->saidIn($e, ['subject', 'default_body'])];
            $this->add('email_template', $e->get('id'), $e->get('name'), 'email_template:' . $e->get('id'), $texts);
        }
        foreach ($this->fetchTable('ClubPrivacyPolicies')->find('translations')->all() as $p) {
            $texts = $this->saidIn($p, ['description']);
            $this->add('privacy_policy', $p->get('id'), '#' . $p->get('id'), 'privacy_policy:' . $p->get('id'), $texts);
        }
        foreach ($this->fetchTable('CmsTokens')->find('translations')->all() as $token) {
            $key = (string)$token->get('token_key');
            $owner = (string)($token->get('owner') ?? 'token:' . $key);
            $this->add('token', $token->get('id'), $key, $owner, $this->saidIn($token, ['value']));
        }

        return $this->sources;
    }

    /** @param array<mixed> $texts */
    private function add(
        string $kind,
        mixed $id,
        mixed $label,
        string $owner,
        array $texts,
        bool $visual = false,
    ): void {
        preg_match_all(self::PLACEHOLDER, implode("\n", array_map(strval(...), $texts)), $found);
        if ($found[1]) {
            $this->sources[] = [
                'kind' => $kind, 'id' => (int)$id, 'label' => (string)$label, 'owner' => $owner, 'visual' => $visual,
                'keys' => array_fill_keys(array_map(trim(...), $found[1]), true),
            ];
        }
    }

    /**
     * Some fields of a row, in every language it has.
     *
     * @param list<string> $fields
     * @return list<string>
     */
    private function saidIn(EntityInterface $row, array $fields): array
    {
        $texts = [];
        foreach ([$row, ...array_values((array)($row->get('_translations') ?? []))] as $said) {
            foreach ($fields as $field) {
                $texts[] = $said->has($field) ? (string)$said->get($field) : '';
            }
        }

        return $texts;
    }
}
