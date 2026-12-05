<?php
/**
 * Favicon <link> tags, shared across all layouts.
 *
 * ## Why this is not simply three lines
 *
 * A browser is offered every icon a page declares and picks one, and which one is not something a
 * page controls: Chrome will take a PNG at a stated size over an SVG, the choice varies with the
 * cache, and it can differ from one navigation to the next.
 *
 * So all the icons on a page have to be the *same* icon. This element used to emit the club's
 * favicon and then, on the next two lines, the shipped Open Swim Club PNG and apple-touch icon --
 * whatever the club had set. Two of the three were always the wrong brand, and the reported symptom
 * was exactly what that produces: the club's icon on most pages, the default on some, changing as
 * you moved around.
 *
 * A club that has set an icon therefore gets that one and nothing else. A club that has not gets
 * the shipped set, whole.
 *
 * `/img/favicon.svg` was deleted from webroot/img in July 2026 while the setup wizard and the
 * Branding page's "Reset to default" kept pointing the favicon media item at it, so on every
 * install that had run setup the only icon declared was a 404. It is shipped again, and the three
 * shipped files are drawn from one source, so the whole set below is the same icon. A media item
 * that still points at the shipped SVG is the default, not branding, and gets the whole set.
 *
 * @var \App\View\AppView $this
 * @var string|null $faviconUrl The club's uploaded icon, or null when it has not set one.
 */
$favicon = $faviconUrl ?? null;
if ($favicon === '/img/favicon.svg') {
    $favicon = null;
}

if ($favicon === null):
    // No branding: the shipped set, which is internally consistent.
    ?>
    <link rel="icon" href="/img/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/img/favicon-32.png" type="image/png" sizes="32x32">
    <link rel="apple-touch-icon" href="/img/apple-touch-icon.png">
    <?php
else:
    $type = match (true) {
        str_ends_with($favicon, '.svg') => 'image/svg+xml',
        str_ends_with($favicon, '.png') => 'image/png',
        str_ends_with($favicon, '.ico') => 'image/x-icon',
        str_ends_with($favicon, '.jpg'), str_ends_with($favicon, '.jpeg') => 'image/jpeg',
        default => null,
    };
    ?>
    <link rel="icon" href="<?= h($favicon) ?>"<?= $type ? ' type="' . h($type) . '"' : '' ?>>
    <?php // Same file again rather than the shipped apple-touch icon. iOS ignores an SVG here, so
          // an SVG-branded club gets no home-screen icon -- which is better than being given
          // somebody else's logo, and is the club's own file to change. ?>
    <link rel="apple-touch-icon" href="<?= h($favicon) ?>">
<?php endif; ?>
