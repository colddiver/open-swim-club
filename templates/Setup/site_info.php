<?php
/**
 * Setup Step 2 — Site information.
 * @var array  $locales   Selected locales from step 1 (always includes 'en').
 * @var array  $formData  Re-populated field values on validation error.
 */
$formData    = $formData ?? [];
$multiLocale = count($locales) > 1;

$localeNames = [
    'en' => 'English',
    'fr' => 'Français',
    'es' => 'Español',
    'de' => 'Deutsch',
    'pt' => 'Português',
    'nl' => 'Nederlands',
    'it' => 'Italiano',
];

// Helper: get saved value for a locale-keyed field (e.g. site_name[en])
$v = fn(string $field, string $locale): string =>
    h($formData[$field][$locale] ?? '');
?>
<nav aria-label="<?= __('Setup wizard progress') ?>">
    <div class="wizard-steps mb-4">
        <div class="wizard-step done"><small><?= __('Languages') ?></small></div>
        <div class="wizard-step active"><small><?= __('Site Info') ?></small></div>
        <div class="wizard-step"><small><?= __('Admin User') ?></small></div>
        <div class="wizard-step"><small><?= __('Complete') ?></small></div>
    </div>
</nav>

<h2><?= __('Site Information') ?></h2>
<p class="text-muted">
    <?= __('Basic details about your club. All of these can be changed later from the admin panel.') ?>
</p>

<form method="post" action="<?= $this->Url->build(['action' => 'siteInfo']) ?>">
    <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>

    <fieldset class="mb-4">
        <legend class="h5 mb-3"><?= __('Site Details') ?></legend>

        <!-- ── Club / Site Name ──────────────────────────────────────────── -->
        <div class="mb-3">
            <label class="form-label fw-semibold">
                <?= __('Club / Site Name') ?> <span class="text-danger" aria-hidden="true">*</span>
            </label>
            <?php foreach ($locales as $locale): ?>
            <div class="<?= $multiLocale ? 'input-group mb-2' : '' ?>">
                <?php if ($multiLocale): ?>
                <span class="input-group-text" style="min-width:7rem">
                    <?= h($localeNames[$locale] ?? strtoupper($locale)) ?>
                </span>
                <?php endif; ?>
                <input type="text"
                       name="site_name[<?= h($locale) ?>]"
                       id="site_name_<?= h($locale) ?>"
                       class="form-control"
                       value="<?= $v('site_name', $locale) ?>"
                       <?= $locale === 'en' ? 'required' : '' ?>
                       maxlength="150"
                       placeholder="<?= __('e.g. Springfield Masters Swim Club') ?>">
            </div>
            <?php endforeach; ?>
        </div>

        <!-- ── Address ───────────────────────────────────────────────────── -->
        <?= $this->Form->control('full_base_url', [
            'type' => 'url',
            'label' => ['text' => __('Address of the site') . ' <span class="text-danger" aria-hidden="true">*</span>', 'escape' => false],
            'value' => $formData['full_base_url'] ?? '',
            'id' => 'full_base_url',
            'required' => true,
            'help' => __('What people type to open it, e.g. https://www.yourclub.ca. The links in emails are built on it.'),
        ]) ?>

        <!-- ── Browser Tab Title ─────────────────────────────────────────── -->
        <div class="mb-3">
            <label class="form-label fw-semibold">
                <?= __('Browser Tab Title') ?> <span class="text-danger" aria-hidden="true">*</span>
            </label>
            <?php foreach ($locales as $locale): ?>
            <div class="<?= $multiLocale ? 'input-group mb-2' : '' ?>">
                <?php if ($multiLocale): ?>
                <span class="input-group-text" style="min-width:7rem">
                    <?= h($localeNames[$locale] ?? strtoupper($locale)) ?>
                </span>
                <?php endif; ?>
                <input type="text"
                       name="site_title[<?= h($locale) ?>]"
                       id="site_title_<?= h($locale) ?>"
                       class="form-control"
                       value="<?= $v('site_title', $locale) ?>"
                       <?= $locale === 'en' ? 'required' : '' ?>
                       maxlength="150"
                       placeholder="<?= __('e.g. Springfield Masters Swim Club') ?>">
            </div>
            <?php endforeach; ?>
        </div>

        <!-- ── Short Description ─────────────────────────────────────────── -->
        <div class="mb-3">
            <label class="form-label fw-semibold">
                <?= __('Short Description') ?>
            </label>
            <?php foreach ($locales as $locale): ?>
            <div class="<?= $multiLocale ? 'input-group mb-2 align-items-start' : '' ?>">
                <?php if ($multiLocale): ?>
                <span class="input-group-text" style="min-width:7rem">
                    <?= h($localeNames[$locale] ?? strtoupper($locale)) ?>
                </span>
                <?php endif; ?>
                <textarea name="site_description[<?= h($locale) ?>]"
                          id="site_description_<?= h($locale) ?>"
                          class="form-control"
                          rows="2"
                          maxlength="500"
                          placeholder="<?= __('Brief description for search engines') ?>"><?= $v('site_description', $locale) ?></textarea>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- ── Timezone & Creator ─────────────────────────────────────────── -->
        <div class="row g-3">
            <div class="col-md-6">
                <label for="site_timezone" class="form-label fw-semibold">
                    <?= __('Timezone') ?> <span class="text-danger" aria-hidden="true">*</span>
                </label>
                <select name="site_timezone" id="site_timezone" class="form-select" required>
                    <?php foreach ([
                        'UTC'                 => 'UTC',
                        'America/St_Johns'    => 'Newfoundland (UTC−3:30)',
                        'America/Halifax'     => 'Atlantic (UTC−4)',
                        'America/Toronto'     => 'Eastern (UTC−5)',
                        'America/Winnipeg'    => 'Central (UTC−6)',
                        'America/Edmonton'    => 'Mountain (UTC−7)',
                        'America/Vancouver'   => 'Pacific (UTC−8)',
                        'America/New_York'    => 'US Eastern (UTC−5)',
                        'America/Chicago'     => 'US Central (UTC−6)',
                        'America/Denver'      => 'US Mountain (UTC−7)',
                        'America/Los_Angeles' => 'US Pacific (UTC−8)',
                        'America/Anchorage'   => 'US Alaska (UTC−9)',
                        'Pacific/Honolulu'    => 'US Hawaii (UTC−10)',
                        'Europe/London'       => 'UK (UTC+0)',
                        'Europe/Paris'        => 'Central Europe (UTC+1)',
                        'Europe/Helsinki'     => 'Eastern Europe (UTC+2)',
                        'Australia/Sydney'    => 'Australia Eastern (UTC+10)',
                        'Pacific/Auckland'    => 'New Zealand (UTC+12)',
                    ] as $tz => $label): ?>
                    <option value="<?= h($tz) ?>"
                        <?= ($formData['site_timezone'] ?? '') === $tz ? 'selected' : '' ?>>
                        <?= h($label) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <?= $this->Form->control('site_creator', [
                    'type' => 'text',
                    'label' => __('Creator / Author'),
                    'value' => $formData['site_creator'] ?? '',
                    'id' => 'site_creator',
                    'maxlength' => '150',
                    'placeholder' => __('Your name or organization'),
                ]) ?>
            </div>
        </div>
    </fieldset>

    <div class="d-flex justify-content-between">
        <a href="<?= $this->Url->build(['action' => 'index']) ?>" class="btn btn-secondary">
            <i class="bi bi-arrow-left me-1"></i><?= __('Back') ?>
        </a>
        <button type="submit" class="btn btn-primary">
            <?= __('Next: Admin Account') ?>
            <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
        </button>
    </div>
</form>
