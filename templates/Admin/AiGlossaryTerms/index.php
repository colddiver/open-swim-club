<?php
/**
 * @var \App\View\AppView $this
 * @var list<\App\Model\Entity\AiGlossaryTerm> $terms
 * @var list<string> $configuredLocales
 */

use App\Service\Help\HelpTopics;

$this->assign('title', __('Translation glossary'));
?>
<div class="d-flex align-items-center flex-wrap gap-2 mb-3">
    <p class="text-body-secondary mb-0">
        <?= __('The club\'s own words in each language. When a text being translated contains one of these terms, the translation uses the wording given here.') ?>
        <?php if (HelpTopics::applies('ai:translation')): // The topic is there once a model is connected. ?>
        <?= $this->Html->link(__('How this works'), '/help/translating-with-ai') ?>
        <?php endif; ?>
    </p>
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New term'), ['action' => 'add'], ['class' => 'btn btn-primary ms-auto', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?php if ($terms === []): ?>
        <p class="text-body-secondary p-3 mb-0"><?= __('No terms yet.') ?></p>
        <?php else: ?>
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <?php foreach ($configuredLocales as $locale): ?>
                    <th scope="col"><?= h(strtoupper($locale)) ?></th>
                    <?php endforeach; ?>
                    <th scope="col"><?= __('Notes') ?></th>
                    <th scope="col" class="text-end"><?= __('Actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($terms as $term): ?>
                <tr>
                    <?php foreach ($configuredLocales as $locale): ?>
                    <td><?= h((string)$term->translation($locale)->get('term')) ?></td>
                    <?php endforeach; ?>
                    <td class="small text-body-secondary"><?= h((string)$term->notes) ?></td>
                    <td class="text-end text-nowrap">
                        <?= $this->Html->link('<i class="bi bi-pencil"></i>', ['action' => 'edit', $term->id], ['class' => 'btn btn-sm btn-outline-primary', 'escapeTitle' => false, 'title' => __('Edit')]) ?>
                        <?= $this->Form->postLink('<i class="bi bi-trash"></i>', ['action' => 'delete', $term->id], ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'title' => __('Delete'), 'confirm' => __('Delete this term?')]) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>
