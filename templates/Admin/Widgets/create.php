<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CmsWidget $widget
 * @var \App\Model\Entity\CmsWidgetType[] $widgetTypes
 * @var \App\Model\Entity\CmsWidgetTemplate[] $widgetTemplates
 * @var bool $fromAssistant Whether the assistant described it (WidgetDraft::prefill())
 * @var string $templatesByTypeJson  JSON map: type_id → [{id, name, description}]
 */
?>
<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title mb-0">
                    <i class="bi bi-layout-wtf me-1"></i>
                    <?= __('Add Widget: Choose Type & Template') ?>
                </h3>
            </div>
            <div class="card-body">
                <?php if ($fromAssistant): ?>
                <div class="alert alert-info d-flex align-items-center">
                    <i class="bi bi-stars me-2" aria-hidden="true"></i>
                    <?php // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence ?>
                    <span><?= __('Drafted by the assistant. Press Next to create the widget, switched off, and open it in the editor: check it there, then turn it on in the list of widgets.') ?></span>
                </div>
                <?php endif; ?>
                <form method="post" action="<?= h($this->request->getRequestTarget()) ?>" novalidate>
                    <?= $this->Form->hidden('_csrfToken',
                        ['value' => $this->request->getAttribute('csrfToken')]) ?>

                    <!-- Name -->
                    <div class="mb-4">
                        <label class="form-label fw-semibold" for="widget-name">
                            <?= __('Widget Name') ?> <span class="text-danger">*</span>
                        </label>
                        <input type="text" id="widget-name" name="name"
                               class="form-control <?= $widget->getError('name') ? 'is-invalid' : '' ?>"
                               value="<?= h($widget->name ?? '') ?>"
                               placeholder="<?= __('e.g. Welcome Banner') ?>" required>
                        <?php if ($widget->getError('name')): ?>
                        <div class="invalid-feedback">
                            <?= implode(', ', (array)$widget->getError('name')) ?>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Widget Type -->
                    <div class="mb-4">
                        <label class="form-label fw-semibold"><?= __('Widget Type') ?> <span class="text-danger">*</span></label>
                        <div class="row g-2" id="widget-type-cards">
                            <?php foreach ($widgetTypes as $type): ?>
                            <?php
                            $typeIcon = match($type->slug) {
                                'jumbotron' => 'bi-card-text',
                                'carousel'  => 'bi-images',
                                default     => 'bi-layout-wtf',
                            };
                            $typeDesc = match($type->slug) {
                                'jumbotron' => __('A large hero section with title, optional subtitle and button.'),
                                'carousel'  => __('An image slideshow with navigation controls.'),
                                default     => '',
                            };
                            ?>
                            <div class="col-6">
                                <label class="type-card d-block p-3 border rounded text-center"
                                       style="cursor:pointer"
                                       data-type-id="<?= $type->id ?>">
                                    <input type="radio" name="cms_widget_type_id"
                                           value="<?= $type->id ?>"
                                           class="d-none widget-type-radio"
                                           <?= ($widget->cms_widget_type_id == $type->id) ? 'checked' : '' ?>
                                           required>
                                    <i class="bi <?= h($typeIcon) ?> fs-2 d-block mb-1 text-primary"></i>
                                    <strong><?= h($type->name) ?></strong>
                                    <p class="small text-muted mb-0 mt-1"><?= $typeDesc ?></p>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Template (filtered by type via JS) -->
                    <div class="mb-4">
                        <label class="form-label fw-semibold" for="widget-template">
                            <?= __('Template') ?> <span class="text-danger">*</span>
                        </label>
                        <select id="widget-template" name="cms_widget_template_id"
                                class="form-select <?= $widget->getError('cms_widget_template_id') ? 'is-invalid' : '' ?>"
                                required>
                            <option value="" disabled selected><?= __('— select a type first —') ?></option>
                        </select>
                        <div class="form-text template-description text-muted"></div>
                        <?php if ($widget->getError('cms_widget_template_id')): ?>
                        <div class="invalid-feedback">
                            <?= implode(', ', (array)$widget->getError('cms_widget_template_id')) ?>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Position -->
                    <div class="mb-4">
                        <label class="form-label fw-semibold" for="widget-position">
                            <?= __('Position') ?>
                        </label>
                        <select id="widget-position" name="position" class="form-select">
                            <option value="top"<?= $widget->position === 'top' ? ' selected' : '' ?>><?= __('Top — full-width, above all content') ?></option>
                            <option value="main-top"<?= $widget->position === 'main-top' ? ' selected' : '' ?>><?= __('Main top — above news/content, inside main column') ?></option>
                            <option value="sidebar-top"<?= $widget->position === 'sidebar-top' ? ' selected' : '' ?>><?= __('Sidebar top — top of the sidebar') ?></option>
                            <option value="sidebar-bottom"<?= $widget->position === 'sidebar-bottom' ? ' selected' : '' ?>><?= __('Sidebar bottom — bottom of the sidebar') ?></option>
                        </select>
                        <div class="form-text"><?= __('Widgets only appear on the home page.') ?></div>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <?= __('Next') ?> <i class="bi bi-arrow-right ms-1"></i>
                        </button>
                        <a href="<?= $this->Url->build(['action' => 'index']) ?>"
                           class="btn btn-secondary"><?= __('Cancel') ?></a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var templatesByType = <?= $templatesByTypeJson ?>;
    var radios     = document.querySelectorAll('.widget-type-radio');
    var typeCards  = document.querySelectorAll('.type-card');
    var select     = document.getElementById('widget-template');
    var descEl     = document.querySelector('.template-description');

    function selectType(typeId) {
        // Highlight the selected card
        typeCards.forEach(function (card) {
            var active = card.dataset.typeId == typeId;
            card.classList.toggle('border-primary', active);
            card.classList.toggle('bg-light',       active);
        });
        // Populate the template select
        var templates = templatesByType[typeId] || [];
        select.innerHTML = '';
        if (templates.length === 0) {
            select.innerHTML = '<option value="" disabled selected>' + <?= json_encode(h(__("No templates available"))) ?> + '</option>';
            return;
        }
        templates.forEach(function (t) {
            var opt = document.createElement('option');
            opt.value       = t.id;
            opt.textContent = t.name;
            opt.dataset.desc = t.description;
            select.appendChild(opt);
        });
        // Pre-select first and show description
        select.value = templates[0].id;
        if (descEl) descEl.textContent = templates[0].description;
    }

    // Card click → check radio and update templates
    typeCards.forEach(function (card) {
        card.addEventListener('click', function () {
            var radio = card.querySelector('input[type=radio]');
            if (radio) {
                radio.checked = true;
                selectType(card.dataset.typeId);
            }
        });
    });

    // Template change → update description
    select.addEventListener('change', function () {
        var opt = select.options[select.selectedIndex];
        if (descEl) descEl.textContent = opt ? (opt.dataset.desc || '') : '';
    });

    // Restore state on page load (e.g. after validation error)
    radios.forEach(function (r) {
        if (r.checked) selectType(r.value);
    });
}());
</script>

<style>
.type-card { transition: border-color 0.15s, background 0.15s; }
.type-card:hover { border-color: #0d6efd !important; background: #f8f9fa; }
</style>
