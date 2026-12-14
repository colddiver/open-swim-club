<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CmsToken $token
 * @var array{widgets: array, theme_blocks: array, site_styles: array} $usages
 */
$allTrans = $token->get('_translations') ?? [];
$enVal    = $allTrans['en']->value ?? $token->value ?? '';

$typeIcons = [
    'text'  => 'bi-type',
    'color' => 'bi-palette',
    'url'   => 'bi-link-45deg',
    'media' => 'bi-image',
];
$typeIcon = $typeIcons[$token->type] ?? 'bi-braces';

$totalUsages = count($usages['widgets'] ?? []) + count($usages['theme_blocks'] ?? []) + count($usages['site_styles'] ?? []);
?>

<!-- Page header -->
<div class="mb-4 d-flex align-items-start gap-3">
    <div class="flex-grow-1">
        <h1 class="h4 fw-bold mb-1">
            <i class="bi <?= h($typeIcon) ?> me-1"></i>
            <?= __('Usages:') ?> <code><?= h($token->token_key) ?></code>
        </h1>
        <?php if ($token->description): ?>
        <p class="text-muted small mb-0"><?= h($token->description) ?></p>
        <?php endif; ?>
    </div>
    <div class="d-flex gap-2 flex-shrink-0">
        <a href="<?= $this->Url->build(['action' => 'editToken', $token->id]) ?>"
           class="btn btn-sm btn-primary">
            <i class="bi bi-pencil me-1"></i><?= __('Edit Token') ?>
        </a>
        <a href="<?= $this->Url->build(['action' => 'tokens']) ?>"
           class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i><?= __('Back to Tokens') ?>
        </a>
    </div>
</div>

<!-- Token summary card -->
<div class="card mb-4">
    <div class="card-body py-2">
        <div class="row g-3 align-items-center">
            <div class="col-auto">
                <span class="badge bg-secondary"><?= h($token->type) ?></span>
            </div>
            <div class="col-auto">
                <code class="text-muted small">{{<?= h($token->token_key) ?>}}</code>
            </div>
            <?php if ($token->type === 'color' && $enVal): ?>
            <div class="col-auto d-flex align-items-center gap-2">
                <span class="d-inline-block rounded"
                      style="width:18px;height:18px;background:<?= h($enVal) ?>;border:1px solid #ccc;"></span>
                <code class="small"><?= h($enVal) ?></code>
            </div>
            <?php elseif ($token->type === 'media' && $enVal): ?>
            <div class="col-auto">
                <img src="<?= h($enVal) ?>" alt="" style="height:32px;max-width:80px;object-fit:contain;">
            </div>
            <?php elseif ($enVal): ?>
            <div class="col text-muted small text-truncate"><?= h($enVal) ?></div>
            <?php endif; ?>
            <div class="col-auto ms-auto">
                <?php if ($totalUsages === 0): ?>
                    <span class="badge bg-light text-muted border"><?= __('Not used') ?></span>
                <?php else: ?>
                    <span class="badge bg-info text-dark">
                        <?= __n('{0} usage', '{0} usages', $totalUsages, $totalUsages) ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($totalUsages === 0): ?>
<div class="alert alert-success d-flex align-items-center justify-content-between gap-3">
    <div>
        <i class="bi bi-check-circle me-2"></i>
        <?= __('This token is not used in any widget, theme block or site style. It is safe to delete.') ?>
    </div>
    <form method="post"
          action="<?= $this->Url->build(['action' => 'deleteToken', $token->id]) ?>"
          class="flex-shrink-0"
          onsubmit="return confirm('<?= h(addslashes(__('Delete token {0}?', $token->token_key))) ?>')">
        <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>
        <button type="submit" class="btn btn-sm btn-danger">
            <i class="bi bi-trash me-1"></i><?= __('Delete') ?>
        </button>
    </form>
</div>
<?php endif; ?>

<!-- ── Widgets ─────────────────────────────────────────────────────────────── -->
<?php if (!empty($usages['widgets'])): ?>
<div class="card mb-4">
    <div class="card-header">
        <h3 class="card-title mb-0">
            <i class="bi bi-grid-1x2 me-1"></i>
            <?= __('Widgets') ?>
            <span class="badge bg-secondary fw-normal ms-1"><?= count($usages['widgets']) ?></span>
        </h3>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm table-hover mb-0">
            <tbody>
            <?php foreach ($usages['widgets'] as $widget): ?>
                <tr>
                    <td><span class="fw-semibold"><?= h($widget->name) ?></span></td>
                    <td style="width:80px">
                        <a href="<?= $this->Url->build($widget->builder !== null
                            ? ['controller' => 'BlockEditor', 'action' => 'widget', $widget->id]
                            : ['controller' => 'Widgets', 'action' => 'edit', $widget->id]) ?>"
                           class="btn btn-xs btn-outline-primary py-0 px-2">
                            <i class="bi bi-pencil me-1"></i><?= __('Edit') ?>
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- ── Theme Blocks ────────────────────────────────────────────────────────── -->
<?php if (!empty($usages['theme_blocks'])): ?>
<div class="card mb-4">
    <div class="card-header">
        <h3 class="card-title mb-0">
            <i class="bi bi-layout-text-window me-1"></i>
            <?= __('Theme Blocks') ?>
            <span class="badge bg-secondary fw-normal ms-1"><?= count($usages['theme_blocks']) ?></span>
        </h3>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Block') ?></th>
                    <th class="text-center" style="width:120px"><?= __('Found in') ?></th>
                    <th style="width:80px"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($usages['theme_blocks'] as $row):
                $block = $row['entity'];
            ?>
                <tr>
                    <td>
                        <span class="fw-semibold"><?= h($block->label ?? $block->block_name) ?></span>
                        <?php if ($block->label && $block->label !== $block->block_name): ?>
                        <br><code class="small text-muted"><?= h($block->block_name) ?></code>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <?php if ($row['in_block']): ?>
                        <span class="badge bg-warning text-dark" title="<?= __('Found in the active block HTML') ?>">
                            <?= __('Active HTML') ?>
                        </span>
                        <?php endif; ?>
                        <?php if ($row['in_default']): ?>
                        <span class="badge bg-light text-muted border" title="<?= __('Found in the default/fallback HTML') ?>">
                            <?= __('Default HTML') ?>
                        </span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a href="<?= $this->Url->build($block->builder !== null
                            ? ['controller' => 'BlockEditor', 'action' => 'themeBlock', $block->id]
                            : ['action' => 'editThemeBlock', $block->id]) ?>"
                           class="btn btn-xs btn-outline-primary py-0 px-2">
                            <i class="bi bi-pencil me-1"></i><?= __('Edit') ?>
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- ── Site Styles ─────────────────────────────────────────────────────────── -->
<?php if (!empty($usages['site_styles'])): ?>
<div class="card mb-4">
    <div class="card-header">
        <h3 class="card-title mb-0">
            <i class="bi bi-palette2 me-1"></i>
            <?= __('Site Styles') ?>
            <span class="badge bg-secondary fw-normal ms-1"><?= count($usages['site_styles']) ?></span>
        </h3>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Style Key') ?></th>
                    <th style="width:80px"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($usages['site_styles'] as $style): ?>
                <tr>
                    <td><code><?= h($style->style_key) ?></code></td>
                    <td>
                        <a href="<?= $this->Url->build(['action' => 'siteStyles']) ?>"
                           class="btn btn-xs btn-outline-primary py-0 px-2">
                            <i class="bi bi-pencil me-1"></i><?= __('Edit') ?>
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
