<?php
/**
 * @var \App\View\AppView $this
 * @var bool $isSuperuser Set for every page (AppController).
 * @var \App\Model\Entity\CmsToken $token
 * @var list<array{kind: string, id: int, label: string, owner: string, visual: bool}> $usages
 */

use App\Service\Cms\Wording;

$enVal = (new Wording())->of($token, 'value');

$typeIcons = [
    'text'  => 'bi-type',
    'color' => 'bi-palette',
    'url'   => 'bi-link-45deg',
    'media' => 'bi-image',
];
$typeIcon = $typeIcons[$token->type] ?? 'bi-braces';

$totalUsages = count($usages);
$kinds = [
    'widget' => [__('Widgets'), 'bi-grid-1x2'],
    'widget_template' => [__('Widget templates'), 'bi-grid'],
    'theme_block' => [__('Theme Blocks'), 'bi-layout-text-window'],
    'site_style' => [__('Site Styles'), 'bi-palette2'],
    'email_template' => [__('Email Templates'), 'bi-envelope'],
    'privacy_policy' => [__('Privacy Policies'), 'bi-shield-lock'],
    'token' => [__('Other tokens'), 'bi-braces'],
];
$screen = fn(array $place): string => match ($place['kind']) {
    'widget' => ($place['visual'] ? '/admin/block-editor/widget/' : '/admin/widgets/edit/') . $place['id'],
    'theme_block' => ($place['visual'] ? '/admin/block-editor/theme-block/' : '/admin/theme-blocks/edit/')
        . $place['id'],
    'widget_template' => '/admin/widgets/templates/edit/' . $place['id'],
    'site_style' => '/admin/styles',
    'email_template' => '/admin/email/templates/edit/' . $place['id'],
    'privacy_policy' => '/admin/club/privacy-policies/edit/' . $place['id'],
    default => '/admin/tokens/edit/' . $place['id'],
};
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
        <?= __('Nothing on the site uses this token. It is safe to delete.') ?>
    </div>
    <?php if ($isSuperuser): ?>
    <form method="post"
          action="<?= $this->Url->build(['action' => 'deleteToken', $token->id]) ?>"
          class="flex-shrink-0"
          onsubmit="return confirm(<?= h(json_encode(__('Delete token {0}?', $token->token_key))) ?>)">
        <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>
        <button type="submit" class="btn btn-sm btn-danger">
            <i class="bi bi-trash me-1"></i><?= __('Delete') ?>
        </button>
    </form>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php foreach ($kinds as $kind => [$heading, $icon]):
    $places = array_filter($usages, fn(array $place): bool => $place['kind'] === $kind);
    if (!$places) {
        continue;
    }
    ?>
<div class="card mb-4">
    <div class="card-header">
        <h3 class="card-title mb-0">
            <i class="bi <?= $icon ?> me-1" aria-hidden="true"></i>
            <?= $heading ?>
            <span class="badge bg-secondary fw-normal ms-1"><?= count($places) ?></span>
        </h3>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm table-hover mb-0">
            <tbody>
            <?php foreach ($places as $place): ?>
                <tr>
                    <td><span class="fw-semibold"><?= h($place['label']) ?></span></td>
                    <td class="text-end">
                        <a href="<?= $this->Url->build($screen($place)) ?>"
                           class="btn btn-xs btn-outline-primary py-0 px-2">
                            <i class="bi bi-pencil me-1" aria-hidden="true"></i><?= __('Edit') ?>
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; ?>
