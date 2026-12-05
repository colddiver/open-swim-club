<?php
/**
 * One kind, in the plain language the chooser used — never "bug" or "enhancement".
 *
 * @var \App\View\AppView $this
 * @var string $kind
 * @var string|null $autoClass  set on reports that filed themselves
 */
$autoClass = $autoClass ?? null;
$map = [
    'bug' => __d('feedback', 'Broken'),
    'translation' => __d('feedback', 'Wording'),
    'enhancement' => __d('feedback', 'Could be better'),
    'feature' => __d('feedback', 'Missing'),
];
// A report the app filed about itself says so, because "Broken · reported by nobody" is confusing
// in a list where everything else has a person behind it.
$auto = [
    'crash' => __d('feedback', 'Crash'),
    'blocked_action' => __d('feedback', 'Blocked action'),
    'broken_link' => __d('feedback', 'Broken link'),
    'long_list' => __d('feedback', 'Long list'),
    'payment' => __d('feedback', 'Payment'),
];
?>
<span class="badge fw-normal text-bg-light border"><?= h($map[$kind] ?? $kind) ?></span>
<?php if ($autoClass !== null && isset($auto[$autoClass])): ?>
    <?php // Red for a failure; a long list is a page that works, only not as it should. ?>
    <span class="badge fw-normal <?= $autoClass === 'long_list' ? 'text-bg-warning' : 'text-bg-danger' ?> ms-1"
          title="<?= h(__d('feedback', 'Recorded automatically by the application')) ?>">
        <?= h($auto[$autoClass]) ?>
    </span>
<?php endif; ?>
