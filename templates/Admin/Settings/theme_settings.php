<?php
$booleanKeys = [
    'ui.leftmenu', 'ui.megamenu', 'ui.breadcrumb', 'ui.search',
    'ui.auth-banner', 'ui.language-bar', 'ui.use-tinymce', 'ui.use-rich-text-editor',
];

$labels = [
    'ui.leftmenu'             => __('Left Sidebar Menu'),
    'ui.megamenu'             => __('Mega Menu'),
    'ui.breadcrumb'           => __('Breadcrumb Navigation'),
    'ui.search'               => __('Search Bar'),
    'ui.auth-banner'          => __('Authentication Banner'),
    'ui.language-bar'         => __('Language Switcher'),
    'ui.use-tinymce'          => __('Use TinyMCE Editor'),
    'ui.use-rich-text-editor' => __('Use Rich Text Editor (Quill)'),
];

$help = [
    'ui.leftmenu'             => __('Show a collapsible left sidebar with navigation links.'),
    'ui.megamenu'             => __('Show the top mega navigation menu.'),
    'ui.breadcrumb'           => __('Show breadcrumb trail on all pages.'),
    'ui.search'               => __('Show a site search bar in the header.'),
    'ui.auth-banner'          => __('Show the authentication status banner for signed-in users.'),
    'ui.language-bar'         => __('Show the English / Français language switcher.'),
    'ui.use-tinymce'          => __('Enable TinyMCE for rich-text textarea fields.'),
    'ui.use-rich-text-editor' => __('Enable Quill rich-text editor for textarea fields.'),
];
?>
<div class="row">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-body">
                <form method="post" action="<?= $this->Url->build(['action' => 'themeSettings']) ?>">
                    <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>

                    <fieldset>
                        <legend><?= __('UI Element Visibility') ?></legend>

                        <?php foreach ($settings as $setting) :
                            $key   = $setting->setting_key;
                            $value = $setting->setting_value;
                            $label = $labels[$key] ?? ucwords(str_replace(['.', '-'], ' ', $key));
                            $hint  = $help[$key] ?? null;
                            $isBool = in_array($key, $booleanKeys);
                        ?>
                        <div class="mb-3">
                            <label for="setting-<?= h($key) ?>" class="form-label fw-semibold">
                                <?= h($label) ?>
                                <small class="text-muted ms-1"><code><?= h($key) ?></code></small>
                            </label>
                            <?php if ($isBool) : ?>
                                <div class="form-check form-switch">
                                    <input class="form-check-input"
                                           type="checkbox"
                                           role="switch"
                                           name="settings[<?= h($key) ?>]"
                                           id="setting-<?= h($key) ?>"
                                           value="1"
                                           <?= $value == '1' ? 'checked' : '' ?>
                                           aria-describedby="<?= $hint ? 'help-' . h($key) : '' ?>">
                                    <!-- Hidden field ensures value=0 is submitted when unchecked -->
                                    <input type="hidden" name="settings[<?= h($key) ?>]" value="0"
                                           style="display:none" aria-hidden="true">
                                </div>
                            <?php else : ?>
                                <input type="text"
                                       name="settings[<?= h($key) ?>]"
                                       id="setting-<?= h($key) ?>"
                                       class="form-control"
                                       value="<?= h($value) ?>"
                                       aria-describedby="<?= $hint ? 'help-' . h($key) : '' ?>">
                            <?php endif; ?>
                            <?php if ($hint) : ?>
                                <div id="help-<?= h($key) ?>" class="form-text"><?= h($hint) ?></div>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </fieldset>

                    <button type="submit" class="btn btn-primary"><?= __('Save Theme Settings') ?></button>
                    <a href="<?= $this->Url->build(['action' => 'index']) ?>" class="btn btn-secondary ms-2">
                        <?= __('Cancel') ?>
                    </a>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><?= __('Help') ?></h3>
            </div>
            <div class="card-body">
                <p><?= __('Toggle layout elements on or off. Changes take effect immediately after saving.') ?></p>
                <p><?= __('Note: The mega menu and breadcrumb content are controlled via Theme Blocks.') ?></p>
            </div>
        </div>
    </div>
</div>

<script>
// Fix checkbox behaviour: ensure only the checked value is submitted
document.querySelectorAll('.form-switch input[type="checkbox"]').forEach(function(cb) {
    var hidden = cb.nextElementSibling;
    cb.addEventListener('change', function() {
        hidden.disabled = cb.checked;
    });
    hidden.disabled = cb.checked;
});
</script>
