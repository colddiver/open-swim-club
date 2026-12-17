<?php
/**
 * @var \App\View\AppView $this
 * @var bool $isSuperuser Set for every page (AppController).
 * @var \App\Model\Entity\CmsToken[] $tokens
 * @var string[] $configuredLocales
 * @var array $mediaItems  All MediaItem entities (for media token picker)
 * @var array<int,int> $usageCounts  [token_id => usage_count]
 * @var array<string, array{label: string, url: array}> $owners  owned tokens' blocks, by owner tag
 */

use App\Service\Cms\Wording;

$locales = $configuredLocales ?? ['en'];
$wording = new Wording($lang);
$csrfToken = $this->request->getAttribute('csrfToken');

// Existing media token keys (so we can hide already-tokenised media from the picker)
$existingMediaKeys = [];
foreach ($tokens as $t) {
    if ($t->type === 'media' || str_starts_with($t->token_key, 'img.')) {
        $existingMediaKeys[] = str_replace('img.', '', $t->token_key);
    }
}
$availableMedia = array_filter($mediaItems, fn($m) => !in_array($m->name, $existingMediaKeys, true));
?>

<!-- Page header -->
<div class="mb-4">
    <h1 class="h4 fw-bold mb-1"><?= __('Tokens') ?></h1>
    <p class="text-muted small mb-0">
        <?= __('Tokens are named placeholders used in theme blocks, styles, and page content. Reference them as <code>{{token.key}}</code>.') ?>
    </p>
</div>

<!-- ── Add New Token ──────────────────────────────────────────────────────── -->
<div class="card mb-4">
    <div class="card-header d-flex align-items-center">
        <h3 class="card-title mb-0">
            <i class="bi bi-plus-circle me-1"></i><?= __('Add New Token') ?>
        </h3>
        <button class="btn btn-sm btn-outline-secondary ms-auto"
                data-bs-toggle="collapse" data-bs-target="#add-token-panel"
                aria-expanded="false">
            <i class="bi bi-chevron-down"></i>
        </button>
    </div>
    <div class="collapse" id="add-token-panel">
        <div class="card-body">
            <!-- Type selector tabs -->
            <ul class="nav nav-pills mb-3" id="token-type-tabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tab-text" type="button">
                        <i class="bi bi-type me-1"></i><?= __('Text') ?>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-color" type="button">
                        <i class="bi bi-palette me-1"></i><?= __('Color') ?>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-url" type="button">
                        <i class="bi bi-link-45deg me-1"></i><?= __('URL') ?>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-media" type="button">
                        <i class="bi bi-image me-1"></i><?= __('Media') ?>
                    </button>
                </li>
            </ul>

            <div class="tab-content">

                <!-- ── Text Tab ──────────────────────────────────────────── -->
                <div class="tab-pane fade show active" id="tab-text">
                    <form method="post" action="<?= $this->Url->build(['action' => 'tokens']) ?>" id="add-text-form">
                        <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                        <input type="hidden" name="type" value="text">
                        <div class="row g-2 mb-2">
                            <div class="col-md-4">
                                <label class="form-label form-label-sm fw-semibold" for="text-key"><?= __('Token Key') ?></label>
                                <input type="text" id="text-key" name="token_key"
                                       class="form-control form-control-sm"
                                       placeholder="e.g. site.phone" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label form-label-sm" for="text-description"><?= __('Description') ?></label>
                                <input type="text" id="text-description" name="description"
                                       class="form-control form-control-sm"
                                       placeholder="<?= __('Optional description') ?>">
                            </div>
                        </div>
                        <?php foreach ($locales as $loc): ?>
                        <div class="mb-2">
                            <label class="form-label form-label-sm" for="text-val-<?= h($loc) ?>">
                                <?= __('Value') ?> <span class="badge bg-secondary fw-normal"><?= strtoupper(h($loc)) ?></span>
                            </label>
                            <div class="position-relative">
                                <textarea id="text-val-<?= h($loc) ?>"
                                          name="_translations[<?= h($loc) ?>][value]"
                                          class="form-control form-control-sm"
                                          rows="2"
                                          placeholder="<?= __('Value in {0}', strtoupper(h($loc))) ?>"></textarea>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="bi bi-plus-lg me-1"></i><?= __('Add Text Token') ?>
                        </button>
                    </form>
                </div>

                <!-- ── Color Tab ─────────────────────────────────────────── -->
                <div class="tab-pane fade" id="tab-color">
                    <form method="post" action="<?= $this->Url->build(['action' => 'tokens']) ?>" id="add-color-form">
                        <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                        <input type="hidden" name="type" value="color">
                        <div class="row g-2 mb-3">
                            <div class="col-md-4">
                                <label class="form-label form-label-sm fw-semibold" for="color-key"><?= __('Token Key') ?></label>
                                <input type="text" id="color-key" name="token_key"
                                       class="form-control form-control-sm"
                                       placeholder="e.g. club.primary" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label form-label-sm" for="color-description"><?= __('Description') ?></label>
                                <input type="text" id="color-description" name="description"
                                       class="form-control form-control-sm">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label form-label-sm fw-semibold"><?= __('Color') ?></label>
                            <div class="d-flex align-items-center gap-3">
                                <div id="add-color-pickr"></div>
                                <div>
                                    <input type="hidden" id="add-color-value" name="_translations[en][value]" value="#000000">
                                    <code id="add-color-display" class="small">#000000</code>
                                </div>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="bi bi-plus-lg me-1"></i><?= __('Add Color Token') ?>
                        </button>
                    </form>
                </div>

                <!-- ── URL Tab ───────────────────────────────────────────── -->
                <div class="tab-pane fade" id="tab-url">
                    <form method="post" action="<?= $this->Url->build(['action' => 'tokens']) ?>" id="add-url-form">
                        <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                        <input type="hidden" name="type" value="url">
                        <div class="row g-2 mb-3">
                            <div class="col-md-4">
                                <label class="form-label form-label-sm fw-semibold" for="url-key"><?= __('Token Key') ?></label>
                                <input type="text" id="url-key" name="token_key"
                                       class="form-control form-control-sm"
                                       placeholder="e.g. footer.facebook" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label form-label-sm" for="url-description"><?= __('Description') ?></label>
                                <input type="text" id="url-description" name="description"
                                       class="form-control form-control-sm">
                            </div>
                        </div>

                        <!-- URL mode: internal vs external, unilingual vs multilingual -->
                        <div class="mb-3 d-flex flex-wrap gap-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="url-multilingual" role="switch">
                                <label class="form-check-label form-label-sm" for="url-multilingual">
                                    <?= __('Multilingual URLs') ?>
                                </label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="url-internal" role="switch">
                                <label class="form-check-label form-label-sm" for="url-internal">
                                    <?= __('Internal URL (CakePHP route)') ?>
                                </label>
                            </div>
                        </div>

                        <!-- Single URL input (default) -->
                        <div id="url-single-section">
                            <div id="url-external-single" class="mb-2">
                                <label class="form-label form-label-sm" for="url-single-input"><?= __('URL') ?></label>
                                <input type="url" name="_translations[en][value]" id="url-single-input"
                                       class="form-control form-control-sm" placeholder="https://...">
                            </div>
                            <div id="url-internal-single" class="mb-2 d-none">
                                <div class="row g-2">
                                    <div class="col">
                                        <label class="form-label form-label-sm" for="url-ctrl"><?= __('Controller') ?></label>
                                        <input type="text" id="url-ctrl" class="form-control form-control-sm url-internal-builder"
                                               placeholder="e.g. Pages" data-field="controller">
                                    </div>
                                    <div class="col">
                                        <label class="form-label form-label-sm" for="url-action"><?= __('Action') ?></label>
                                        <input type="text" id="url-action" class="form-control form-control-sm url-internal-builder"
                                               placeholder="e.g. display" data-field="action">
                                    </div>
                                    <div class="col">
                                        <label class="form-label form-label-sm" for="url-id"><?= __('ID / Param') ?></label>
                                        <input type="text" id="url-id" class="form-control form-control-sm url-internal-builder"
                                               placeholder="e.g. home" data-field="id">
                                    </div>
                                </div>
                                <div class="mt-1 text-muted small">
                                    <?= __('Preview:') ?> <code id="url-internal-preview">/</code>
                                </div>
                            </div>
                        </div>

                        <!-- Multi-locale URL inputs (hidden by default) -->
                        <div id="url-multi-section" class="d-none">
                            <?php foreach ($locales as $loc): ?>
                            <div class="mb-2">
                                <label class="form-label form-label-sm">
                                    <?= __('URL') ?> <span class="badge bg-secondary fw-normal"><?= strtoupper(h($loc)) ?></span>
                                </label>
                                <div id="url-multi-external-<?= h($loc) ?>">
                                    <input type="url" name="_translations[<?= h($loc) ?>][value]"
                                           class="form-control form-control-sm" placeholder="https://...">
                                </div>
                                <div id="url-multi-internal-<?= h($loc) ?>" class="d-none">
                                    <div class="row g-2">
                                        <div class="col">
                                            <input type="text" class="form-control form-control-sm url-internal-builder-multi"
                                                   placeholder="Controller" data-locale="<?= h($loc) ?>" data-field="controller">
                                        </div>
                                        <div class="col">
                                            <input type="text" class="form-control form-control-sm url-internal-builder-multi"
                                                   placeholder="Action" data-locale="<?= h($loc) ?>" data-field="action">
                                        </div>
                                        <div class="col">
                                            <input type="text" class="form-control form-control-sm url-internal-builder-multi"
                                                   placeholder="Param" data-locale="<?= h($loc) ?>" data-field="id">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="bi bi-plus-lg me-1"></i><?= __('Add URL Token') ?>
                        </button>
                    </form>
                </div>

                <!-- ── Media Tab ─────────────────────────────────────────── -->
                <div class="tab-pane fade" id="tab-media">
                    <!-- Pick from existing media library (only items without a token) -->
                    <?php if (!empty($availableMedia)): ?>
                    <p class="text-muted small mb-2"><?= __('Select an image from the media library to create a token for it:') ?></p>
                    <form method="post" action="<?= $this->Url->build(['action' => 'tokens']) ?>" id="add-media-select-form">
                        <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                        <input type="hidden" name="type" value="media">
                        <div class="row g-2 mb-3" id="media-picker-grid">
                            <?php foreach ($availableMedia as $m): ?>
                            <div class="col-6 col-md-3 col-lg-2">
                                <label class="media-pick-card border rounded p-1 d-block cursor-pointer"
                                       style="cursor:pointer">
                                    <input type="radio" name="media_pick" value="<?= h($m->name) ?>"
                                           class="visually-hidden media-pick-radio"
                                           data-name="<?= h($m->name) ?>"
                                           data-path="<?= h($m->file_path) ?>">
                                    <?php if ($m->isImage()): ?>
                                    <img src="<?= h($m->file_path) ?>" alt="<?= h($m->name) ?>"
                                         class="img-fluid rounded mb-1" style="height:60px;width:100%;object-fit:cover;">
                                    <?php else: ?>
                                    <div class="text-center py-2 text-muted"><i class="bi bi-file-earmark-image fs-4"></i></div>
                                    <?php endif; ?>
                                    <p class="small text-center mb-0 text-truncate"><?= h($m->name) ?></p>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <div id="media-pick-selected" class="d-none mb-2">
                            <input type="hidden" name="token_key" id="media-pick-key" value="">
                            <input type="hidden" name="_translations[en][value]" id="media-pick-value" value="">
                            <div class="alert alert-info py-2 small">
                                <?= __('Token key:') ?> <code id="media-pick-key-display"></code>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm" id="add-media-select-btn" disabled>
                            <i class="bi bi-plus-lg me-1"></i><?= __('Create Media Token') ?>
                        </button>
                    </form>
                    <hr class="my-3">
                    <?php endif; ?>

                    <!-- Upload new image -->
                    <p class="text-muted small mb-2"><?= __('Or upload a new image to create a media token:') ?></p>
                    <form method="post" action="<?= $this->Url->build(['action' => 'uploadMedia']) ?>"
                          enctype="multipart/form-data" id="token-media-upload-form">
                        <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                        <input type="hidden" name="create_token" value="1">
                        <div class="row g-2">
                            <div class="col-md-3">
                                <label class="form-label form-label-sm fw-semibold" for="upload-media-name"><?= __('Name') ?></label>
                                <input type="text" id="upload-media-name" name="name"
                                       class="form-control form-control-sm"
                                       placeholder="e.g. hero-banner"
                                       pattern="[a-z0-9._-]+"
                                       title="<?= __('Lowercase letters, numbers, dots, dashes and underscores only') ?>"
                                       required>
                                <div class="form-text"><?= __('Token: {{img.name}}') ?></div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label form-label-sm" for="upload-media-desc"><?= __('Description') ?></label>
                                <input type="text" id="upload-media-desc" name="description" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label form-label-sm fw-semibold" for="upload-media-file"><?= __('File') ?></label>
                                <!-- Drag-drop zone -->
                                <div id="media-drop-zone"
                                     class="border border-dashed rounded p-3 text-center text-muted small"
                                     style="border-style:dashed!important;cursor:pointer;">
                                    <i class="bi bi-cloud-upload fs-4 d-block mb-1"></i>
                                    <?= __('Drag & drop or') ?>
                                    <label for="upload-media-file" class="text-primary" style="cursor:pointer;"><?= __('choose file') ?></label>
                                    <input type="file" id="upload-media-file" name="media_file"
                                           class="d-none"
                                           accept=".jpg,.jpeg,.png,.gif,.svg,.webp,.avif">
                                    <div id="media-drop-filename" class="mt-1 fw-semibold d-none"></div>
                                </div>
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary btn-sm w-100">
                                    <i class="bi bi-upload me-1"></i><?= __('Upload') ?>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>

            </div><!-- /tab-content -->
        </div>
    </div>
</div>

<!-- ── Token List ─────────────────────────────────────────────────────────── -->
<div class="card">
    <div class="card-header d-flex align-items-center">
        <span class="card-title mb-0 fw-semibold"><?= __('All Tokens') ?></span>
        <?php /*
         * The visual editors make a token for every piece of wording they hold. They are listed --
         * the library is where every word on the site can be found -- but marked as belonging to
         * their block, and this narrows the list to the wording that is meant to be shared.
         */ ?>
        <div class="form-check form-switch ms-auto mb-0">
            <input class="form-check-input" type="checkbox" role="switch" id="tokens-shared-only">
            <label class="form-check-label small" for="tokens-shared-only"><?= __('Shared wording only') ?></label>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-striped table-hover table-sm mb-0" aria-label="<?= __('Tokens') ?>">
                <thead>
                    <tr>
                        <th><?= __('Key') ?></th>
                        <th><?= __('Type') ?></th>
                        <th><?= __('Value') ?></th>
                        <th><?= __('Description') ?></th>
                        <th style="width:60px" class="text-center"><?= __('Usage') ?></th>
                        <th style="width:120px" class="text-nowrap"><?= __('Actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($tokens as $token): ?>
                    <tr<?= $token->owner !== null ? ' data-owned="1"' : '' ?>>
                        <?php $val = $wording->of($token, 'value'); ?>
                        <td>
                            <code><?= h($token->token_key) ?></code>
                            <?php if ($token->owner !== null): $own = $owners[$token->owner] ?? null; ?>
                            <div>
                                <?php if ($own !== null): ?>
                                <a href="<?= $this->Url->build($own['url']) ?>" class="badge text-bg-primary fw-normal text-decoration-none"
                                   title="<?= __('Written by the visual editor of this block. Change it there.') ?>">
                                    <i class="bi bi-sliders me-1" aria-hidden="true"></i><?= h($own['label']) ?>
                                </a>
                                <?php else: ?>
                                <span class="badge text-bg-secondary fw-normal"><?= h($token->owner) ?></span>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge bg-secondary"><?= h($token->type) ?></span></td>
                        <td class="text-truncate" style="max-width:180px" title="<?= h($val) ?>">
                            <?php if ($token->type === 'color' && $val): ?>
                                <span class="d-inline-block rounded me-1"
                                      style="width:14px;height:14px;background:<?= h($val) ?>;border:1px solid #ccc;vertical-align:middle;"></span>
                                <?= h($val) ?>
                            <?php elseif ($token->type === 'media' || str_starts_with($token->token_key, 'img.')): ?>
                                <?php if ($val): ?>
                                <img src="<?= h($val) ?>" alt="" style="height:24px;width:32px;object-fit:contain;">
                                <?php endif; ?>
                            <?php else: ?>
                                <?= h($val) ?>
                            <?php endif; ?>
                        </td>
                        <td class="text-muted small"><?= h($token->description) ?></td>
                        <td class="text-center">
                            <?php $uc = $usageCounts[$token->id] ?? 0; ?>
                            <a href="<?= $this->Url->build(['action' => 'tokenUsages', $token->id]) ?>"
                               class="badge <?= $uc > 0 ? 'bg-info text-dark' : 'bg-light text-muted border' ?> text-decoration-none"
                               title="<?= __('View usages') ?>">
                                <?= $uc ?>
                            </a>
                        </td>
                        <td class="text-nowrap">
                            <a href="<?= $this->Url->build(['action' => 'editToken', $token->id]) ?>"
                               class="btn btn-sm btn-outline-primary me-1"
                               aria-label="<?= __('Edit {0}', h($token->token_key)) ?>">
                                <i class="bi bi-pencil" aria-hidden="true"></i>
                            </a>
                            <?php if (!$isSuperuser): ?>
                            <?php elseif ($uc > 0): ?>
                                <button type="button" class="btn btn-sm btn-outline-danger" disabled
                                        title="<?= h(__('Token is in use — view usages before deleting')) ?>"
                                        aria-label="<?= __('Delete {0}', h($token->token_key)) ?>">
                                    <i class="bi bi-trash" aria-hidden="true"></i>
                                </button>
                            <?php else: ?>
                            <form method="post"
                                  action="<?= $this->Url->build(['action' => 'deleteToken', $token->id]) ?>"
                                  class="d-inline"
                                  onsubmit="return confirm(<?= h(json_encode(__('Delete token {0}?', $token->token_key))) ?>)">
                                <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                                <button type="submit" class="btn btn-sm btn-outline-danger"
                                        aria-label="<?= __('Delete {0}', h($token->token_key)) ?>">
                                    <i class="bi bi-trash" aria-hidden="true"></i>
                                </button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($tokens)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">
                            <?= __('No tokens defined yet.') ?>
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>


<?= $this->element('color_picker', [
    'pickrElId' => 'add-color-pickr',
    'inputId'   => 'add-color-value',
    'displayId' => 'add-color-display',
]) ?>

<script>
// ── URL tab: multilingual / internal toggles ──────────────────────────────
(function () {
    var multiSwitch    = document.getElementById('url-multilingual');
    var internalSwitch = document.getElementById('url-internal');
    var singleSection  = document.getElementById('url-single-section');
    var multiSection   = document.getElementById('url-multi-section');
    var extSingle      = document.getElementById('url-external-single');
    var intSingle      = document.getElementById('url-internal-single');
    var singleInput    = document.getElementById('url-single-input');

    if (!multiSwitch) return;

    function syncVisibility() {
        var multi    = multiSwitch.checked;
        var internal = internalSwitch.checked;

        singleSection.classList.toggle('d-none', multi);
        multiSection.classList.toggle('d-none', !multi);

        if (!multi) {
            extSingle.classList.toggle('d-none', internal);
            intSingle.classList.toggle('d-none', !internal);
        }

        // Show/hide per-locale internal inputs
        <?php foreach ($locales as $loc): ?>
        var extM<?= h($loc) ?> = document.getElementById('url-multi-external-<?= h($loc) ?>');
        var intM<?= h($loc) ?> = document.getElementById('url-multi-internal-<?= h($loc) ?>');
        if (extM<?= h($loc) ?>) extM<?= h($loc) ?>.classList.toggle('d-none', internal);
        if (intM<?= h($loc) ?>) intM<?= h($loc) ?>.classList.toggle('d-none', !internal);
        <?php endforeach; ?>
    }

    multiSwitch.addEventListener('change', syncVisibility);
    internalSwitch.addEventListener('change', syncVisibility);

    // Internal URL builder (single)
    var ctrlInput   = document.getElementById('url-ctrl');
    var actionInput = document.getElementById('url-action');
    var idInput     = document.getElementById('url-id');
    var preview     = document.getElementById('url-internal-preview');
    var hiddenInput = document.getElementById('url-single-input');

    function buildInternalUrl(ctrl, action, id) {
        var parts = [];
        if (ctrl)   parts.push(ctrl.toLowerCase().replace(/([A-Z])/g, (m, c, i) => (i ? '-' : '') + c.toLowerCase()).replace(/^-/, ''));
        if (action) parts.push(action.toLowerCase().replace(/([A-Z])/g, (m, c, i) => (i ? '-' : '') + c.toLowerCase()).replace(/^-/, ''));
        if (id)     parts.push(id);
        return '/' + parts.join('/');
    }

    function updateSinglePreview() {
        var ctrl   = ctrlInput ? ctrlInput.value.trim() : '';
        var action = actionInput ? actionInput.value.trim() : '';
        var id     = idInput ? idInput.value.trim() : '';
        var url    = buildInternalUrl(ctrl, action, id);
        if (preview) preview.textContent = url;
        if (hiddenInput && internalSwitch && internalSwitch.checked && !multiSwitch.checked) {
            hiddenInput.value = url;
        }
    }

    [ctrlInput, actionInput, idInput].forEach(function (el) {
        if (el) el.addEventListener('input', updateSinglePreview);
    });

    // Internal URL builder (multi-locale)
    document.querySelectorAll('.url-internal-builder-multi').forEach(function (el) {
        el.addEventListener('input', function () {
            var locale  = el.dataset.locale;
            var inputs  = document.querySelectorAll('[data-locale="' + locale + '"].url-internal-builder-multi');
            var vals    = {};
            inputs.forEach(function (i) { vals[i.dataset.field] = i.value.trim(); });
            var url     = buildInternalUrl(vals.controller || '', vals.action || '', vals.id || '');
            // Find and update the hidden input for this locale
            var multiSection = document.getElementById('url-multi-section');
            if (multiSection) {
                var hidden = multiSection.querySelector('input[name="_translations[' + locale + '][value]"]');
                if (hidden && internalSwitch && internalSwitch.checked) hidden.value = url;
            }
        });
    });
}());

// ── Media tab: card selection ─────────────────────────────────────────────
(function () {
    var grid      = document.getElementById('media-picker-grid');
    var selDiv    = document.getElementById('media-pick-selected');
    var keyHidden = document.getElementById('media-pick-key');
    var valHidden = document.getElementById('media-pick-value');
    var keyDisplay = document.getElementById('media-pick-key-display');
    var addBtn    = document.getElementById('add-media-select-btn');

    if (!grid) return;

    grid.addEventListener('change', function (e) {
        var radio = e.target.closest('.media-pick-radio');
        if (!radio) return;

        var name = radio.dataset.name;
        var path = radio.dataset.path;
        var key  = 'img.' + name;

        if (keyHidden) keyHidden.value = key;
        if (valHidden) valHidden.value = path;
        if (keyDisplay) keyDisplay.textContent = key;
        if (selDiv)    selDiv.classList.remove('d-none');
        if (addBtn)    addBtn.disabled = false;

        // Highlight selected card
        grid.querySelectorAll('.media-pick-card').forEach(function (card) {
            card.classList.remove('border-primary', 'bg-light');
        });
        radio.closest('.media-pick-card').classList.add('border-primary', 'bg-light');
    });

    // Media upload: drag-drop zone
    var dropZone   = document.getElementById('media-drop-zone');
    var fileInput  = document.getElementById('upload-media-file');
    var fileLabel  = document.getElementById('media-drop-filename');

    if (!dropZone || !fileInput) return;

    dropZone.addEventListener('click', function (e) {
        if (e.target !== fileInput && !e.target.classList.contains('text-primary')) {
            fileInput.click();
        }
    });

    fileInput.addEventListener('change', function () {
        if (this.files.length > 0) {
            if (fileLabel) {
                fileLabel.textContent = this.files[0].name;
                fileLabel.classList.remove('d-none');
            }
            dropZone.classList.add('border-primary');
        }
    });

    ['dragover', 'dragenter'].forEach(function (evt) {
        dropZone.addEventListener(evt, function (e) {
            e.preventDefault();
            dropZone.classList.add('border-primary', 'bg-light');
        });
    });
    ['dragleave', 'dragend'].forEach(function (evt) {
        dropZone.addEventListener(evt, function () {
            dropZone.classList.remove('border-primary', 'bg-light');
        });
    });
    dropZone.addEventListener('drop', function (e) {
        e.preventDefault();
        dropZone.classList.remove('border-primary', 'bg-light');
        var files = e.dataTransfer.files;
        if (files.length > 0) {
            fileInput.files = files;
            if (fileLabel) {
                fileLabel.textContent = files[0].name;
                fileLabel.classList.remove('d-none');
            }
            dropZone.classList.add('border-primary');
        }
    });
}());
</script>

<script>
(function () {
    var toggle = document.getElementById('tokens-shared-only');
    if (!toggle) { return; }
    var apply = function () {
        document.querySelectorAll('tr[data-owned]').forEach(function (row) {
            row.classList.toggle('d-none', toggle.checked);
        });
    };
    try { toggle.checked = localStorage.getItem('tokens.sharedOnly') === '1'; } catch (e) { /* private mode */ }
    toggle.addEventListener('change', function () {
        try { localStorage.setItem('tokens.sharedOnly', toggle.checked ? '1' : '0'); } catch (e) { /* private mode */ }
        apply();
    });
    apply();
}());
</script>
