<?php
/**
 * "What makes a report easy to act on?" — the worked before/after, beside the fields.
 *
 * A `<details>` rather than standing prose: this corrects an assumption once per person, and a
 * permanent paragraph above a form is scrolled past by everyone who has already read it.
 *
 * The examples are deliberately generic — they demonstrate the *shape* of a useful report using
 * only ideas every application has: a page, a field, a value, a button, a list. A host with strong
 * domain vocabulary replaces them through `Feedback.examples` rather than editing this file.
 *
 * @var \App\View\AppView $this
 * @var array{bad: string, good: string, why: string} $examples
 */
?>
<details class="mb-3">
    <summary>
        <i class="bi bi-question-circle me-1" aria-hidden="true"></i>
        <?= __d('feedback', 'What makes a report easy to act on?') ?>
    </summary>
    <div class="mt-2">
        <dl class="small">
            <dt class="text-muted"><?= __d('feedback', 'Instead of:') ?></dt>
            <dd class="mb-2"><em>&ldquo;<?= h($examples['bad']) ?>&rdquo;</em></dd>

            <dt class="text-muted"><?= __d('feedback', 'Try:') ?></dt>
            <dd class="mb-2">&ldquo;<?= h($examples['good']) ?>&rdquo;</dd>
        </dl>
        <p class="small text-muted mb-0"><?= h($examples['why']) ?></p>
    </div>
</details>
