<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><?= __('Theme Blocks') ?></h3>
            </div>
            <div class="card-body">
                <p><?= __('Theme blocks are HTML fragments that define sections of the site layout. Edit a block to customize its appearance. Changes are reflected immediately on the site after saving.') ?></p>
                <div class="alert alert-info" role="alert">
                    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                    <?= __('Dynamic blocks requiring server-side logic (navigation menu, breadcrumbs, auth banner) are managed via the <code>templates/element/app-overwrites.php</code> file and are not listed here.') ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-body p-0">
                <table class="table table-striped table-hover mb-0" aria-label="<?= __('Theme Blocks') ?>">
                    <thead>
                        <tr>
                            <th scope="col"><?= __('Block Name') ?></th>
                            <th scope="col"><?= __('Preview') ?></th>
                            <th scope="col" style="width:200px"><?= __('Actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($themeBlocks as $block) : ?>
                        <tr>
                            <td>
                                <code><?= h($block->block_name) ?></code>
                                <?php if ($block->builder === null && $block->config !== null) : ?>
                                <span class="badge text-bg-warning fw-normal ms-1"><?= __('Edited as HTML') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="text-muted small">
                                    <?= h(mb_strimwidth(strip_tags($block->block_html ?? ''), 0, 100, '…')) ?>
                                </span>
                            </td>
                            <td>
                                <?php /*
                                 * Edit opens the visual editor wherever a builder exists for the block,
                                 * the code editor otherwise; the code editor stays one press along.
                                 */ ?>
                                <?php $visual = in_array($block->block_name, $visualBlocks ?? [], true); ?>
                                <a href="<?= $this->Url->build($visual
                                    ? ['controller' => 'BlockEditor', 'action' => 'themeBlock', $block->id]
                                    : ['action' => 'editThemeBlock', $block->id]) ?>"
                                   class="btn btn-sm btn-primary me-1"
                                   aria-label="<?= __('Edit {0}', h($block->block_name)) ?>">
                                    <i class="bi bi-pencil" aria-hidden="true"></i>
                                    <?= __('Edit') ?>
                                </a>
                                <?php if ($visual) : ?>
                                <a href="<?= $this->Url->build(['action' => 'editThemeBlock', $block->id]) ?>"
                                   class="btn btn-sm btn-outline-secondary me-1"
                                   title="<?= __('Edit the HTML') ?>"
                                   aria-label="<?= __('Edit the HTML of {0}', h($block->block_name)) ?>">
                                    <i class="bi bi-code-slash" aria-hidden="true"></i>
                                </a>
                                <?php endif; ?>
                                <?php if ($block->default_html !== null) : ?>
                                <form method="post"
                                      action="<?= $this->Url->build(['action' => 'restoreThemeBlock', $block->id]) ?>"
                                      class="d-inline"
                                      onsubmit="return confirm('<?= h(addslashes(__('Restore {0} to its default HTML?', $block->block_name))) ?>')">
                                    <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>
                                    <button type="submit" class="btn btn-sm btn-outline-danger"
                                            aria-label="<?= __('Restore default for {0}', h($block->block_name)) ?>">
                                        <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                                        <?= __('Restore') ?>
                                    </button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
