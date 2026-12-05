<?php
/**
 * Seed data for the theme_blocks table.
 *
 * block_html   — The editable version (admin can customise this).
 * default_html — The factory-default fallback (used by the Restore button).
 *
 * Both fields may contain {{token}} placeholders resolved at render time.
 */

$banner = <<<'HTML'
<div class="container py-3">
    <a href="/" class="d-flex align-items-center gap-3 text-decoration-none">
        <img src="{{img.logo}}" alt="{{site.logo_alt}}" class="site-logo"
             onerror="this.style.display='none'">
        <span class="site-name">{{site.name}}</span>
    </a>
</div>
HTML;

$footer = <<<'HTML'
<div class="container">
    <div class="row align-items-start g-3">
        <div class="col-md-4">
            <strong class="d-block mb-2">{{footer.contact.heading}}</strong>
            <a href="{{footer.contact.link_url}}" class="site-footer-link d-block small mb-1">{{footer.contact.link_text}}</a>
        </div>
        <div class="col-md-4">
            <strong class="d-block mb-2">{{footer.about.heading}}</strong>
            <a href="{{footer.about.link_url}}" class="site-footer-link d-block small mb-1">{{footer.about.link_text}}</a>
            <a href="{{footer.news.link_url}}" class="site-footer-link d-block small mb-1">{{footer.news.link_text}}</a>
        </div>
        <div class="col-md-4">
            <strong class="d-block mb-2">{{footer.social.heading}}</strong>
            <a href="{{footer.social.facebook_url}}" class="site-footer-link d-block small mb-1">{{footer.social.facebook_text}}</a>
            <a href="{{footer.social.twitter_url}}" class="site-footer-link d-block small mb-1">{{footer.social.twitter_text}}</a>
        </div>
    </div>
    <hr class="opacity-25 mt-3">
    <p class="small mb-0 opacity-50">&copy; {{site.year}} {{site.name}}</p>
</div>
HTML;

return [
    [
        'block_name'   => 'site_banner',
        'label'        => 'Site Banner',
        'description'  => 'Inner content of the site header banner (logo and club name).',
        'block_html'   => $banner,
        'default_html' => $banner,
    ],
    [
        'block_name'   => 'site_footer',
        'label'        => 'Site Footer',
        'description'  => 'Inner content of the site footer (links and copyright).',
        'block_html'   => $footer,
        'default_html' => $footer,
    ],
];
