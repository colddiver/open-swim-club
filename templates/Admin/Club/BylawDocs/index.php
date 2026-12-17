<?php
/**
 * @var \App\View\AppView $this
 * @var iterable $bylawDocs
 */

use App\Lib\LocalDate;

$this->assign('title', __('Bylaw Documents'));
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link(
        '<i class="bi bi-plus-lg"></i> ' . __('New Bylaw Document'),
        '/admin/club/bylaw-docs/add',
        ['class' => 'btn btn-primary', 'escapeTitle' => false]
    ) ?>
</div>

<div class="card shadow-sm">
    <div class="card-body p-0">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th class="col-1 text-center"><?= __('#') ?></th>
                    <th><?= __('Title') ?></th>
                    <th><?= __('Modified') ?></th>
                    <th class="text-end"><?= __('Actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($bylawDocs as $doc): ?>
                <tr>
                    <td class="text-center text-muted"><?= h($doc->id) ?></td>
                    <td>
                        <?= $this->Html->link(
                            hd($doc->title ?? '—'),
                            '/admin/club/bylaw-docs/view/' . $doc->id
                        , ['escapeTitle' => false]) ?>
                    </td>
                    <td class="text-muted small"><?= h(LocalDate::day($doc->modified)) ?></td>
                    <td class="text-end">
                        <?= $this->Html->link(
                            '<i class="bi bi-eye"></i>', '/admin/club/bylaw-docs/view/' . $doc->id,
                            ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('View')]
                        ) ?>
                        <?= $this->Html->link(
                            '<i class="bi bi-pencil"></i>', '/admin/club/bylaw-docs/edit/' . $doc->id,
                            ['class' => 'btn btn-sm btn-outline-primary', 'escapeTitle' => false, 'title' => __('Edit')]
                        ) ?>
                        <?= $this->Form->postLink(
                            '<i class="bi bi-trash"></i>', '/admin/club/bylaw-docs/delete/' . $doc->id,
                            ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false,
                             'confirm' => __('Delete bylaw document "{0}"?', html_entity_decode($doc->title ?? '#' . $doc->id, ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                             'title' => __('Delete')]
                        ) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (!count($bylawDocs)): ?>
                <tr>
                    <td colspan="4" class="text-center text-muted py-4"><?= __('No bylaw documents have been added yet.') ?></td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
