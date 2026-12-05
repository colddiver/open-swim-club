<?php
/**
 * Setup Step 1 — Language selection.
 * This must be the first question so that subsequent steps can offer
 * per-locale inputs for translatable content.
 */
$availableLocales = [
    'en' => ['name' => __('English'), 'flag' => '🇬🇧'],
    'fr' => ['name' => __('French'),  'flag' => '🇫🇷'],
];
?>

<nav aria-label="<?= __('Setup wizard progress') ?>">
    <div class="wizard-steps mb-4">
        <div class="wizard-step active"><small><?= __('Languages') ?></small></div>
        <div class="wizard-step"><small><?= __('Site Info') ?></small></div>
        <div class="wizard-step"><small><?= __('Admin User') ?></small></div>
        <div class="wizard-step"><small><?= __('Complete') ?></small></div>
    </div>
</nav>

<h2><?= __('Welcome! Let\'s set up your site.') ?></h2>
<p class="text-muted">
    <?= __('Choose whether your site will be bilingual (English and French) or English-only. You can change this later from the admin panel.') ?>
</p>

<form method="post" action="<?= $this->Url->build(['action' => 'languageSelect']) ?>">
    <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>

    <fieldset class="mb-4">
        <legend class="h5 mb-3"><?= __('Supported Languages') ?></legend>
        <p class="text-muted small mb-3">
            <?= __('English is always included. Check French to enable bilingual content throughout the site.') ?>
        </p>
        <div class="row g-2" id="locale-cards">
            <?php foreach ($availableLocales as $code => $info): ?>
            <div class="col-6 col-sm-4 col-md-3">
                <label class="locale-card d-block p-3 border rounded text-center"
                       style="cursor:pointer"
                       data-code="<?= h($code) ?>">
                    <input class="d-none locale-checkbox"
                           type="checkbox"
                           name="locales[]"
                           id="locale-<?= h($code) ?>"
                           value="<?= h($code) ?>"
                           <?= in_array($code, ['en', 'fr']) ? 'checked' : '' ?>>
                    <span class="fs-2 d-block"><?= $info['flag'] ?></span>
                    <strong class="d-block"><?= h($info['name']) ?></strong>
                    <small class="text-muted"><?= h($code) ?></small>
                </label>
            </div>
            <?php endforeach; ?>
        </div>
        <div id="locale-error" class="text-danger small mt-2 d-none">
            <?= __('Please select at least one language.') ?>
        </div>
    </fieldset>

    <div class="d-flex justify-content-end">
        <button type="submit" class="btn btn-primary" id="lang-next-btn">
            <?= __('Next: Site Information') ?>
            <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
        </button>
    </div>
</form>

<style>
.locale-card { transition: border-color 0.15s, background 0.15s; }
.locale-card:hover { border-color: #0d6efd !important; }
.locale-card.selected { border-color: #0d6efd; background: #e7f1ff; }
</style>

<script>
(function () {
    var cards = document.querySelectorAll('.locale-card');
    var errEl = document.getElementById('locale-error');

    function syncCard(card) {
        var cb = card.querySelector('input[type=checkbox]');
        card.classList.toggle('selected', cb.checked);
    }

    cards.forEach(function (card) {
        syncCard(card); // reflect pre-checked state
        card.addEventListener('click', function (e) {
            e.preventDefault();
            var cb    = card.querySelector('input[type=checkbox]');
            var isEn  = card.dataset.code === 'en';
            if (isEn) {
                cb.checked = true; // English is always required
            } else {
                cb.checked = !cb.checked;
            }
            syncCard(card);
        });
    });

    document.querySelector('form').addEventListener('submit', function (e) {
        var any = Array.from(document.querySelectorAll('.locale-checkbox:checked')).length > 0;
        if (!any) {
            e.preventDefault();
            errEl.classList.remove('d-none');
        }
    });
}());
</script>
