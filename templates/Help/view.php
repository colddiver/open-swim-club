<?php
/**
 * One topic.
 *
 * Narrow measure on purpose. This is prose to be read once and followed, and a line of instructions
 * running the full width of a desktop is a line people lose their place in.
 *
 * @var \App\View\AppView $this
 * @var array{slug: string, title: string, icon: string, audience: string, section: string} $topic
 * @var array{html: string, locale: string, requested: string} $rendered
 * @var list<array{slug: string, title: string, icon: string}> $related
 * @var string $title
 */
// The public layout builds the <title> tag from the `title` block, not from a view variable.
$this->assign('title', $title);
// Styles travel with the feature rather than living in site.css — see the element for why.
echo $this->element('help_styles');
?>
<nav aria-label="<?= h(__('Breadcrumb')) ?>">
    <ol class="breadcrumb small">
        <li class="breadcrumb-item">
            <?= $this->Html->link(__('Help'), ['controller' => 'Help', 'action' => 'index']) ?>
        </li>
        <li class="breadcrumb-item active" aria-current="page">
            <?= h($title) ?>
        </li>
    </ol>
</nav>

<?php if ($rendered['locale'] !== $rendered['requested']): ?>
    <?php // Said out loud rather than served quietly. A topic that silently falls back to English
          // is a translation nobody ever discovers is missing. ?>
    <div class="alert alert-warning">
        <?= __('This topic has not been translated yet. It is shown in {0}.', strtoupper($rendered['locale'])) ?>
    </div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-8">
        <article class="help-topic">
            <?= $rendered['html'] ?>
        </article>

        <?php if ($related): ?>
            <hr class="mt-4">
            <h2 class="h6 text-muted"><?= __('Related') ?></h2>
            <ul class="list-unstyled">
                <?php foreach ($related as $other): ?>
                    <li class="mb-1">
                        <i class="bi <?= h($other['icon']) ?> me-1 text-secondary" aria-hidden="true"></i>
                        <?= $this->Html->link(
                            $other['title'],
                            ['controller' => 'Help', 'action' => 'view', $other['slug']],
                        ) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <p class="mt-4">
            <?= $this->Html->link(
                '<i class="bi bi-arrow-left me-1"></i>' . h(__('All help topics')),
                ['controller' => 'Help', 'action' => 'index'],
                ['escapeTitle' => false],
            ) ?>
        </p>
    </div>
</div>
