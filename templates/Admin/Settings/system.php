<?php
/**
 * @var \App\View\AppView $this
 * @var array{runtime: array, backend: array, frontend: array} $versions
 */
$this->assign('title', __('System Information'));

/** Render a <tbody> of label/version rows (with an optional source note badge). */
$rows = function (array $items): string {
    $html = '';
    foreach ($items as $label => $info) {
        $note = !empty($info['note'])
            ? ' <span class="badge text-bg-light text-muted fw-normal ms-1">' . h($info['note']) . '</span>'
            : '';
        $html .= '<tr>'
            . '<th class="fw-normal">' . h($label) . '</th>'
            . '<td class="text-end"><code>' . h($info['version'] ?? '') . '</code>' . $note . '</td>'
            . '</tr>';
    }

    return $html;
};
?>
<div class="row">
    <div class="col-lg-6 mb-4">
        <div class="card h-100">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="bi bi-cpu me-2"></i><?= __('Runtime') ?></h3>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm align-middle mb-0">
                    <tbody><?= $rows($versions['runtime']) ?></tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6 mb-4">
        <div class="card h-100">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="bi bi-palette me-2"></i><?= __('Frontend Assets') ?></h3>
            </div>
            <div class="card-body p-0">
                <?php if (!empty($versions['frontend'])): ?>
                    <table class="table table-sm align-middle mb-0">
                        <tbody><?= $rows($versions['frontend']) ?></tbody>
                    </table>
                <?php else: ?>
                    <p class="text-muted p-3 mb-0"><?= __('No frontend assets detected.') ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 mb-4">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <span class="card-title mb-0"><i class="bi bi-box-seam me-2"></i><?= __('Backend Dependencies') ?></span>
                <span class="badge text-bg-secondary ms-auto"><?= count($versions['backend']) ?></span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-striped align-middle mb-0">
                        <thead>
                            <tr>
                                <?php // Context-qualified: "Package" here is a Composer library, but the
                                      // catalogue also translates the membership sense of the word,
                                      // where French wants "Forfait" -- which is nonsense for software. ?>
                                <th><?= __x('software', 'Package') ?></th>
                                <th class="text-end"><?= __('Version') ?></th>
                            </tr>
                        </thead>
                        <tbody><?= $rows($versions['backend']) ?></tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer text-muted small">
                <?= __('Direct Composer dependencies with the versions locked in {0}.', '<code>composer.lock</code>') ?>
            </div>
        </div>
    </div>
</div>
