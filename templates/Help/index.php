<?php
/**
 * The manual's front page.
 *
 * Topics grouped by section, each with the one-line "what this is for" that the manifest calls a
 * blurb — because a list of eleven titles is a list somebody scrolls past, and the question people
 * arrive with is "which of these is mine".
 *
 * The list is already filtered: a coach never sees a topic they cannot open, so there is nothing
 * here that leads to a locked door.
 *
 * @var \App\View\AppView $this
 * @var array<string, list<array{slug: string, title: string, icon: string, audience: string}>> $sections
 */
// The public layout builds the <title> tag from the `title` block, not from a view variable.
$this->assign('title', __('Help'));
// Styles travel with the feature rather than living in site.css — see the element for why.
echo $this->element('help_styles');
$audienceLabel = [
    'coach' => __('Coaches'),
    'executive' => __('Club executives'),
];
?>
<div class="row">
    <div class="col-lg-9">
        <h1><?= __('Help') ?></h1>
        <p class="text-muted">
            <?= __('How to do specific things with this application, one task at a time.') ?>
        </p>

        <?php if (!$sections): ?>
            <p class="text-muted"><?= __('There are no help topics for your account yet.') ?></p>
        <?php else: ?>
            <?php foreach ($sections as $section => $topics): ?>
                <?php // Translated here rather than in the manifest, which is cached per process
                      // and would otherwise serve one reader's language to everybody. ?>
                <?php if ($section !== ''): ?>
                    <h2 class="h5 mt-4"><?= h(__($section)) ?></h2>
                <?php endif; ?>
                <div class="list-group mb-3">
                    <?php foreach ($topics as $topic): ?>
                        <a class="list-group-item list-group-item-action d-flex gap-3 align-items-start"
                           href="<?= $this->Url->build(['controller' => 'Help', 'action' => 'view', $topic['slug']]) ?>">
                            <i class="bi <?= h($topic['icon']) ?> fs-4 text-secondary" aria-hidden="true"></i>
                            <span>
                                <span class="d-block fw-semibold"><?= h($topic['title']) ?></span>
                                <?php if (isset($audienceLabel[$topic['audience']])): ?>
                                    <span class="badge fw-normal text-bg-light border">
                                        <?= h($audienceLabel[$topic['audience']]) ?>
                                    </span>
                                <?php endif; ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
