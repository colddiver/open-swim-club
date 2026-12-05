<?php
/**
 * Whether this swimmer is new to the club, back from last season, or back after a gap.
 *
 * Three states rather than two. "Returning" covering both a continuous member and somebody who sat
 * a year out would hide the distinction a registrar chasing renewals actually wants, so a gap says
 * which season it reaches back to.
 *
 * @var \App\View\AppView $this
 * @var array{kind: string, season: string|null}|null $entry
 */
if ($entry === null) {
    return;
}

[$class, $label] = match ($entry['kind']) {
    'new' => ['text-bg-success', __('New swimmer')],
    'returning' => ['text-bg-secondary', __('Returning')],
    default => [
        'text-bg-warning',
        $entry['season'] !== null
            ? __('Returning from {0}', $entry['season'])
            : __('Returning after a gap'),
    ],
};
?>
<?php // No margins of its own: it is placed on a line under the name, where badges of different
      // colours and lengths line up instead of pushing the names about. ?>
<span class="badge <?= $class ?> fw-normal"><?= h($label) ?></span>
