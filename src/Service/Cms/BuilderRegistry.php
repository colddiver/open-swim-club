<?php
declare(strict_types=1);

namespace App\Service\Cms;

use App\Service\Cms\Builder\BannerBuilder;
use App\Service\Cms\Builder\CarouselBuilder;
use App\Service\Cms\Builder\FooterBuilder;
use App\Service\Cms\Builder\HeroBuilder;

/**
 * The builders there are, and which one a given widget or theme block belongs to.
 */
class BuilderRegistry
{
    /** Widget type slug → builder. A type not listed here (custom) is edited as HTML only. */
    private const WIDGET_TYPES = [
        'carousel'  => CarouselBuilder::SLUG,
        'jumbotron' => HeroBuilder::SLUG,
    ];

    /** Theme block name → builder. */
    private const THEME_BLOCKS = [
        'site_banner' => BannerBuilder::SLUG,
        'site_footer' => FooterBuilder::SLUG,
    ];

    /**
     * @var array<string, \App\Service\Cms\BlockBuilder>
     */
    private array $builders = [];

    public function __construct()
    {
        foreach ([new CarouselBuilder(), new HeroBuilder(), new BannerBuilder(), new FooterBuilder()] as $builder) {
            $this->builders[$builder->slug()] = $builder;
        }
    }

    public function get(?string $slug): ?BlockBuilder
    {
        return $slug !== null ? ($this->builders[$slug] ?? null) : null;
    }

    /** The builder that can edit widgets of this type, if any. */
    public function forWidgetType(?string $typeSlug): ?BlockBuilder
    {
        return $this->get(self::WIDGET_TYPES[(string)$typeSlug] ?? null);
    }

    /**
     * Widget type slugs a builder edits.
     *
     * @return array<string>
     */
    public function widgetTypes(): array
    {
        return array_keys(self::WIDGET_TYPES);
    }

    /** The builder that can edit this theme block, if any. */
    public function forThemeBlock(?string $blockName): ?BlockBuilder
    {
        return $this->get(self::THEME_BLOCKS[(string)$blockName] ?? null);
    }
}
