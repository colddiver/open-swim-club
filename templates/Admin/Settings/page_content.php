<?php
/**
 * Static page content editor (About, Contact)
 *
 * @var \App\View\AppView $this
 * @var array $strings          indexed by token_key
 * @var string[] $configuredLocales
 */
$about   = $strings['page.about']   ?? null;
$contact = $strings['page.contact'] ?? null;
$locales = $configuredLocales ?? ['en'];

$aboutTrans   = $about?->get('_translations')   ?? [];
$contactTrans = $contact?->get('_translations') ?? [];

$localeLabels = ['en' => 'English', 'fr' => 'French', 'es' => 'Spanish', 'de' => 'German'];
?>

<div class="mb-4">
    <h1 class="h4 fw-bold mb-1"><?= __('Static Page Content') ?></h1>
    <p class="text-muted small mb-0">
        <?= __('Content shown on the public /about and /contact pages. Basic HTML is supported.') ?>
    </p>
</div>

<?= $this->Form->create(null, ['url' => ['/admin/pages']]) ?>

<!-- ── About ─────────────────────────────────────────────────────────────── -->
<div class="card mb-4">
    <div class="card-header fw-semibold d-flex align-items-center">
        <span><i class="bi bi-info-circle me-1"></i><?= __('About Page') ?></span>
        <a href="/about" target="_blank" class="btn btn-sm btn-outline-secondary py-0 ms-auto">
            <i class="bi bi-box-arrow-up-right me-1"></i><?= __('Preview') ?>
        </a>
    </div>
    <div class="card-body">
        <?php foreach ($locales as $i => $loc):
            $label = $localeLabels[$loc] ?? strtoupper($loc);
            $val   = $aboutTrans[$loc]->value ?? $aboutTrans['en']->value ?? '';
        ?>
        <div class="<?= $i < count($locales) - 1 ? 'mb-3' : 'mb-0' ?>">
            <?= $this->Form->label('page.about_' . $loc, $label . ' <span class="badge bg-secondary fw-normal ms-1">' . strtoupper(h($loc)) . '</span>', [
                'class'  => 'form-label fw-semibold',
                'escape' => false,
            ]) ?>
            <?= $this->Form->textarea('page.about_' . $loc, [
                'value'       => $val,
                'class'       => 'form-control font-monospace small',
                'rows'        => 10,
                'placeholder' => __('HTML content for the About page ({0})', strtoupper($loc)),
            ]) ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- ── Contact ────────────────────────────────────────────────────────────── -->
<div class="card mb-4">
    <div class="card-header fw-semibold d-flex align-items-center">
        <span><i class="bi bi-envelope me-1"></i><?= __('Contact Page') ?></span>
        <a href="/contact" target="_blank" class="btn btn-sm btn-outline-secondary py-0 ms-auto">
            <i class="bi bi-box-arrow-up-right me-1"></i><?= __('Preview') ?>
        </a>
    </div>
    <div class="card-body">
        <?php foreach ($locales as $i => $loc):
            $label = $localeLabels[$loc] ?? strtoupper($loc);
            $val   = $contactTrans[$loc]->value ?? $contactTrans['en']->value ?? '';
        ?>
        <div class="<?= $i < count($locales) - 1 ? 'mb-3' : 'mb-0' ?>">
            <?= $this->Form->label('page.contact_' . $loc, $label . ' <span class="badge bg-secondary fw-normal ms-1">' . strtoupper(h($loc)) . '</span>', [
                'class'  => 'form-label fw-semibold',
                'escape' => false,
            ]) ?>
            <?= $this->Form->textarea('page.contact_' . $loc, [
                'value'       => $val,
                'class'       => 'form-control font-monospace small',
                'rows'        => 8,
                'placeholder' => __('HTML content for the Contact page ({0})', strtoupper($loc)),
            ]) ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<?= $this->Form->submit(__('Save All'), ['class' => 'btn btn-primary']) ?>
<?= $this->Form->end() ?>
