<?php
declare(strict_types=1);

namespace App\Service\Cms;

use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Where a token is used: which widgets, theme blocks and site styles name it.
 *
 * The token library counted theme blocks and site styles only, so a token used nowhere but in a
 * widget showed "0 usages" and could be deleted out from under the homepage. The visual editor
 * names its tokens by id (`widget.12.k3x9.heading`), which makes this list the way to find out
 * what a key is for, so it has to be complete.
 */
class TokenUsages
{
    use LocatorAwareTrait;

    /**
     * @var array<int, array{kind: string, id: int, label: string, owner: string, text: string}>|null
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
        foreach ($this->sources() as $source) {
            foreach ($keys as $key) {
                if (str_contains($source['text'], '{{' . $key . '}}')) {
                    $counts[$key]++;
                }
            }
        }

        return $counts;
    }

    /**
     * Every place that names this key.
     *
     * @return array<int, array{kind: string, id: int, label: string, owner: string}>
     */
    public function of(string $key): array
    {
        $out = [];
        foreach ($this->sources() as $source) {
            if (str_contains($source['text'], '{{' . $key . '}}')) {
                unset($source['text']);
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

    /** @return array<int, array{kind: string, id: int, label: string, owner: string, text: string}> */
    private function sources(): array
    {
        if ($this->sources !== null) {
            return $this->sources;
        }
        $sources = [];

        $widgets = $this->fetchTable('CmsWidgets')->unhydratedFind()
            ->select(['id', 'name', 'html_content'])
            ->all();
        foreach ($widgets as $w) {
            $sources[] = [
                'kind' => 'widget', 'id' => (int)$w['id'], 'label' => (string)$w['name'],
                'owner' => 'widget:' . $w['id'], 'text' => (string)$w['html_content'],
            ];
        }

        $blocks = $this->fetchTable('CmsThemeBlocks')->unhydratedFind()
            ->select(['id', 'block_name', 'label', 'block_html'])
            ->all();
        foreach ($blocks as $b) {
            $sources[] = [
                'kind' => 'theme_block', 'id' => (int)$b['id'], 'label' => (string)($b['label'] ?: $b['block_name']),
                'owner' => 'block:' . $b['block_name'], 'text' => (string)$b['block_html'],
            ];
        }

        $styles = $this->fetchTable('SiteStyles')->unhydratedFind()
            ->select(['id', 'style_key', 'css_content'])
            ->all();
        foreach ($styles as $s) {
            $sources[] = [
                'kind' => 'site_style', 'id' => (int)$s['id'], 'label' => (string)$s['style_key'],
                'owner' => 'style:' . $s['style_key'], 'text' => (string)$s['css_content'],
            ];
        }

        return $this->sources = $sources;
    }
}
