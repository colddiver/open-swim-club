<?php
declare(strict_types=1);

namespace App\Service\Cms;

use App\Model\Entity\CmsThemeBlock;
use App\Model\Entity\CmsWidget;

/**
 * The block a visual editor is writing for, and the names it writes under.
 *
 *   tag     `widget:12`    stored in cms_tokens.owner on the tokens this block's editor made
 *   prefix  `widget.12`    the start of every token key it makes: `widget.12.k3x9.heading`
 *   label   for people: the token library's description and owner badge
 *   context what the builder may need to render (the block's id for a DOM id; meet/season)
 *
 * Keys are made from the id, not the name, so renaming a widget moves nothing.
 */
final class BlockOwner
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        public readonly string $tag,
        public readonly string $prefix,
        public readonly string $label,
        public readonly array $context = [],
    ) {
    }

    public static function widget(CmsWidget $widget): self
    {
        return new self(
            'widget:' . $widget->id,
            'widget.' . $widget->id,
            __('Widget “{0}”', $widget->name),
            [
                'id'        => (int)$widget->id,
                'meet_id'   => $widget->meet_id,
                'season_id' => $widget->season_id,
            ],
        );
    }

    public static function themeBlock(CmsThemeBlock $block): self
    {
        return new self(
            'block:' . $block->block_name,
            'block.' . $block->block_name,
            __('Theme block “{0}”', $block->label ?: $block->block_name),
            ['id' => (int)$block->id, 'block_name' => $block->block_name],
        );
    }
}
