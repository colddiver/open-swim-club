<?php
/**
 * What a description changed in the template season, step by step, before the wizard opens
 * (Docs/ai-assistance.md, section 7.1).
 *
 * @var \App\View\AppView $this
 * @var array{description: string, summary: array<int, list<string>>, changes: list<array{change: string, reason: string}>,
 *   not_done: list<string>, notes: list<string>, errors: list<string>} $described
 */
$steps = [
    1 => __('Basic Information'),
    2 => __('Fee Schedules'),
    3 => __('Practice Schedule'),
    4 => __('Membership Fees & Packages'),
];
?>
<div class="row justify-content-center">
    <div class="col-lg-9">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <span class="card-title"><i class="bi bi-magic"></i> <?= __('The season, as described') ?></span>
                <?= $this->Html->link(
                    '<i class="bi bi-question-circle"></i> ' . __('How this works'),
                    '/help/setting-up-a-season',
                    ['class' => 'btn btn-sm btn-link ms-auto', 'escapeTitle' => false],
                ) ?>
            </div>
            <div class="card-body">
                <p class="text-muted mb-2"><?= __('You wrote:') ?></p>
                <blockquote class="border-start border-3 ps-3 mb-4"><?= nl2br(h($described['description'])) ?></blockquote>

                <p><?= __('A model changed the template as below. Nothing is saved: check each step in the wizard, then create the season as usual.') ?></p>

                <?php if ($described['errors'] !== []): ?>
                <div class="alert alert-warning">
                    <div class="fw-semibold mb-1"><?= __('To fix in the wizard before the season can be created') ?></div>
                    <ul class="mb-0">
                        <?php foreach ($described['errors'] as $error): ?>
                        <li><?= h($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>

                <?php if ($described['notes'] !== [] || $described['not_done'] !== []): ?>
                <div class="alert alert-info">
                    <div class="fw-semibold mb-1"><?= __('Not done') ?></div>
                    <ul class="mb-0">
                        <?php foreach (array_merge($described['notes'], $described['not_done']) as $note): ?>
                        <li><?= h($note) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>

                <?php if ($described['summary'] === []): ?>
                <p class="text-muted"><?= __('The season is the template as it was: nothing in it changed.') ?></p>
                <?php endif; ?>
                <?php foreach ($described['summary'] as $step => $lines): ?>
                <h3 class="h6 mt-3">
                    <?= $this->Html->link(
                        __('Step {0}: {1}', $step, $steps[$step] ?? ''),
                        '/admin/season/seasons/wizard/' . (int)$step,
                    ) ?>
                </h3>
                <ul>
                    <?php foreach ($lines as $line): ?>
                    <li><?= h($line) ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php endforeach; ?>

                <?php if ($described['changes'] !== []): ?>
                <details class="mt-3">
                    <summary><?= __('What the model says it changed, and why') ?></summary>
                    <ul class="mt-2 small">
                        <?php foreach ($described['changes'] as $change): ?>
                        <li><?= h($change['change']) ?><?php if (trim((string)($change['reason'] ?? '')) !== ''): ?>
                            <span class="text-muted fst-italic">— “<?= h($change['reason']) ?>”</span><?php endif; ?></li>
                        <?php endforeach; ?>
                    </ul>
                </details>
                <?php endif; ?>

                <?= $this->Form->create(null, ['url' => '/admin/season/seasons/described', 'class' => 'd-flex gap-2 justify-content-end mt-4']) ?>
                <button type="submit" name="discard" value="1" class="btn btn-outline-secondary">
                    <?= __('Discard the changes') ?>
                </button>
                <button type="submit" class="btn btn-primary">
                    <?= __('Open the wizard') ?> <i class="bi bi-arrow-right"></i>
                </button>
                <?= $this->Form->end() ?>
            </div>
        </div>
    </div>
</div>
