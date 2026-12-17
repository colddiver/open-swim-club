<?php
/**
 * "What would you like to do?"
 *
 * Four cards in plain language. The wording matters more than it looks: "bug", "enhancement" and
 * "feature request" are developer words, and somebody who cannot tell which of them their problem
 * is will pick one at random or give up. Every label here describes the *experience* — something
 * is broken, something is missing — and the developer word appears nowhere on the page.
 *
 * @var \App\View\AppView $this
 * @var array $context
 * @var int $mineCount
 */
$this->assign('title', __d('feedback', 'Report a problem or suggest an improvement'));

$from = $context['page_url'] ?? null;
// `capture` is the key the recorder stored the page's console under; the form collects it.
$query = ['?' => array_filter([
    'from' => $from,
    'title' => $from !== null ? $context['page_title'] ?? null : null,
    'capture' => \Feedback\Service\BrowserLog::captureKey($this->getRequest()),
])];

$kinds = [
    'bug' => [
        'icon' => 'bi-exclamation-triangle',
        'heading' => __d('feedback', 'Something is broken'),
        'blurb' => __d('feedback', 'It does not work, it shows an error, or it shows the wrong information.'),
    ],
    'translation' => [
        'icon' => 'bi-translate',
        'heading' => __d('feedback', 'The wording is wrong'),
        'blurb' => __d('feedback', 'A translation is inaccurate, awkward, or missing.'),
    ],
    'enhancement' => [
        'icon' => 'bi-speedometer2',
        'heading' => __d('feedback', 'Something could work better'),
        'blurb' => __d('feedback', 'It works, but it is slower or more confusing than it should be.'),
    ],
    'feature' => [
        'icon' => 'bi-plus-circle',
        'heading' => __d('feedback', 'Something is missing'),
        'blurb' => __d('feedback', 'The app cannot do something you need it to do.'),
    ],
];
?>
<?= $this->element('Feedback.breadcrumbs') ?>

<h1><?= __d('feedback', 'Report a problem or suggest an improvement') ?></h1>

<?php if ($from): ?>
    <p class="small text-muted">
        <i class="bi bi-link-45deg me-1" aria-hidden="true"></i>
        <?= __d('feedback', 'You came from {0}. The next page will ask whether your report is about it.', [
            '<code>' . h($from) . '</code>',
        ]) ?>
    </p>
<?php endif; ?>

<div class="row g-3 mt-2">
    <?php foreach ($kinds as $kind => $card): ?>
        <div class="col-md-6">
            <?php // The whole card is the target, not a link buried in it: this page is four
                  // choices and nothing else, so the choices should be the size of choices. ?>
            <?= $this->Html->link(
                '<span class="card-body d-block">'
                    . '<span class="d-block h5 mb-1">'
                    . '<i class="bi ' . $card['icon'] . ' me-2" aria-hidden="true"></i>'
                    . h($card['heading'])
                    . '</span>'
                    . '<span class="d-block small text-muted">' . h($card['blurb']) . '</span>'
                    . '</span>',
                ['action' => 'add', $kind] + $query,
                [
                    'escapeTitle' => false,
                    'class' => 'card h-100 text-decoration-none text-body',
                ],
            ) ?>
        </div>
    <?php endforeach; ?>
</div>

<hr class="mt-4">

<p>
    <?= $this->Html->link(
        __d('feedback', 'What I have reported ({0})', $mineCount),
        ['action' => 'mine'],
    ) ?>
    &middot;
    <?php // The board answers "is this already known", which is the question that decides whether
          // somebody bothers reporting at all. ?>
    <?= $this->Html->link(__d('feedback', 'What everyone has reported'), ['action' => 'board']) ?>
</p>

<p class="small text-muted">
    <?= __d(
        'feedback',
        'Your name is attached to your report so we can come back to you, and is never shown to '
            . 'other users.',
    ) ?>
</p>
