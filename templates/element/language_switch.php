<?php
/**
 * Switch the site's language, keeping the reader where they are.
 *
 * `?lang=` is read on every request (AppController::beforeFilter), so switching
 * is a link rather than a form. The link carries the rest of the query with it:
 * an admin screen is routinely a season, a page number or a filter, and losing
 * those on the way to the other language would send the reader back to the top
 * of a list they had worked their way into.
 *
 * Nothing is rendered when the club has only configured one language.
 *
 * @var \App\View\AppView $this
 * @var array $configuredLocales
 * @var string $lang
 * @var string|null $class Wrapper classes, so each layout can dress it its own way.
 */
$locales = array_values(array_filter($configuredLocales ?? []));
if (count($locales) < 2) {
    return;
}

$query = $this->request->getQueryParams();
$here  = $this->request->getPath();
$links = [];
foreach ($locales as $locale) {
    $label = strtoupper((string)$locale);
    if ($locale === ($lang ?? '')) {
        $links[] = '<strong>' . h($label) . '</strong>';
        continue;
    }
    $url = $here . '?' . http_build_query(array_merge($query, ['lang' => $locale]));
    $links[] = sprintf(
        '<a href="%s" hreflang="%s" title="%s">%s</a>',
        h($url),
        h($locale),
        h(__('Switch to {0}', $label)),
        h($label)
    );
}
?>
<div class="text-nowrap <?= h($class ?? 'small') ?>">
    <?= implode('&nbsp;|&nbsp;', $links) ?>
</div>
