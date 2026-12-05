<?php
/**
 * Seed data for the site_styles table.
 *
 * css_content may contain {{token}} placeholders which are resolved at
 * render time by the styles deploy process.
 */
return [
    [
        'style_key'   => 'custom',
        'css_content' => <<<'CSS'
/* === Club Colour Overrides — managed via Admin › Theme › Styles ===
   These variables are consumed by /css/site.css. */

:root {
    --club-primary:        {{color.primary}};
    --club-primary-text:   {{color.primary.text}};
    --club-secondary:      {{color.secondary}};
    --club-secondary-text: {{color.secondary.text}};
    --club-banner-bg:      {{color.banner.bg}};
    --club-footer-bg:      {{color.footer.bg}};
    --club-footer-text:    {{color.footer.text}};
}

/* Optional: banner background image (set img.banner in Media Library) */
@media (min-width: 768px) {
    .site-banner {
        background-image: url({{img.banner}});
        background-size: cover;
        background-position: center;
    }
}
CSS,
    ],
];
