<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\StoreGroupOrder $groupOrder
 * @var array $imageOptions  file_path => label
 */

use App\Lib\LocalDate;

$this->assign('title', __('Create Jumbotron'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back to group order'), '/admin/store/group-orders/view/' . $groupOrder->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>

<div class="card" style="max-width:720px">
    <div class="card-header fw-semibold"><i class="bi bi-image me-1"></i><?= __('Home-page Jumbotron') ?></div>
    <div class="card-body">
        <p class="text-muted small">
            <?= __('Publishes a hero banner on the home page with a button into the group-order wizard. The deadline ({0}) and button link are filled in automatically, and the banner hides itself once the deadline passes.', h(LocalDate::moment($groupOrder->deadline, \IntlDateFormatter::LONG))) ?>
        </p>
        <?= $this->Form->create(null, ['url' => '/admin/store/group-orders/jumbotron/' . $groupOrder->id]) ?>
        <?= $this->Form->control('title', [
            'type' => 'text',
            'label' => __('Title'),
            'id' => 'jb-title',
            'maxlength' => '200',
            'placeholder' => __('e.g. Team Apparel Group Order'),
        ]) ?>
        <?= $this->Form->control('subtitle', [
            'type' => 'text',
            'label' => __('Subtitle (optional)'),
            'id' => 'jb-subtitle',
            'maxlength' => '300',
        ]) ?>
        <?= $this->Form->control('button_text', [
            'type' => 'text',
            'label' => __('Button text'),
            'id' => 'jb-button',
            'maxlength' => '60',
            'placeholder' => __('Order now'),
        ]) ?>
        <div class="mb-3">
            <label class="form-label" for="jb-image"><?= __('Product image URL (optional)') ?></label>
            <input type="text" class="form-control" id="jb-image" name="image" list="jb-image-options" placeholder="https://…">
            <?php if (!empty($imageOptions)): ?>
            <datalist id="jb-image-options">
                <?php foreach ($imageOptions as $url => $label): ?>
                <option value="<?= h($url) ?>"><?= h($label) ?></option>
                <?php endforeach; ?>
            </datalist>
            <div class="form-text"><?= __('Pick from this group order’s product photos, or paste any image URL.') ?></div>
            <?php endif; ?>
        </div>
        <button type="submit" class="btn btn-primary"><i class="bi bi-megaphone me-1"></i><?= __('Publish Jumbotron') ?></button>
        <?= $this->Form->end() ?>
    </div>
</div>
