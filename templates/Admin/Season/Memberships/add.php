<?php
/**
 * Admin-created registration (Workflow C).
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonMembership $membership
 * @var array $users               [id => full name]
 * @var array $seasons             [id => name]
 * @var array $packagesBySeason    [season_id => [id => name]]
 * @var array $packageFees         [id => fee]
 * @var array $rebateTypesData     [id => ['name','is_percentage','amount','max_amount']]
 * @var array $paymentMethods      [code => name]
 * @var string $governingBodyName
 */
$this->assign('title', __('New Registration'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/season/memberships', ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>

<?= $this->Form->create($membership, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Member') ?></div>
            <div class="card-body">
                <div class="btn-group mb-3" role="group" aria-label="<?= __('Member type') ?>">
                    <input type="radio" class="btn-check" name="member_mode" id="mode-existing" value="existing" checked>
                    <label class="btn btn-outline-primary" for="mode-existing"><?= __('Existing member') ?></label>
                    <input type="radio" class="btn-check" name="member_mode" id="mode-new" value="new">
                    <label class="btn btn-outline-primary" for="mode-new"><?= __('New member') ?></label>
                </div>

                <div id="member-existing">
                    <?= $this->element('user_autocomplete', ['name' => 'user_id', 'users' => $users, 'label' => __('Search member'), 'required' => false]) ?>
                </div>

                <div id="member-new" class="d-none">
                    <div class="row g-2">
                        <div class="col-md-6"><?= $this->Form->control('new_first_name', ['label' => __('First name')]) ?></div>
                        <div class="col-md-6"><?= $this->Form->control('new_last_name', ['label' => __('Last name')]) ?></div>
                    </div>
                    <?= $this->Form->control('new_email', ['type' => 'email', 'label' => __('Email')]) ?>
                    <p class="form-text mb-0"><?= __('A guest account is created. The member completes their own profile (date of birth, password) and finishes the registration via the magic-link you send them.') ?></p>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Registration') ?></div>
            <div class="card-body">
                <?= $this->Form->control('season_id', ['id' => 'season-select', 'options' => $seasons, 'empty' => __('-- Select Season --'), 'label' => __('Season'), 'required' => true]) ?>
                <?= $this->Form->control('season_membership_package_id', ['id' => 'package-select', 'type' => 'select', 'options' => [], 'empty' => __('-- Select a season first --'), 'label' => __('Package'), 'required' => true, 'disabled' => true]) ?>
                <div class="alert alert-light border small mb-0">
                    <?= __('The member will be emailed to accept the liability waiver and pay any balance due. Registration is created as a draft — send the invitation from the next screen when you are ready.') ?>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Rebate (optional)') ?></div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label" for="rebate-type"><?= __('Rebate type') ?></label>
                    <select name="rebate_type_id" id="rebate-type" class="form-select">
                        <option value=""><?= __('-- No rebate --') ?></option>
                        <?php foreach ($rebateTypesData as $rtId => $rt): ?>
                        <option value="<?= h($rtId) ?>" data-is-pct="<?= $rt['is_percentage'] ? '1' : '0' ?>" data-amount="<?= h($rt['amount']) ?>" data-max="<?= h($rt['max_amount'] ?? '') ?>"><?= hd($rt['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?= $this->Form->control('rebate_amount', ['type' => 'number', 'min' => 0, 'step' => '0.01', 'label' => __('Rebate amount ($)'), 'id' => 'rebate-amount']) ?>
                <?= $this->Form->control('rebate_notes', ['type' => 'textarea', 'rows' => 2, 'label' => __('Reason / notes')]) ?>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Payment already received (optional)') ?></div>
            <div class="card-body">
                <?= $this->Form->control('payment_received', ['type' => 'checkbox', 'id' => 'payment-received', 'label' => __('Payment already received (eTransfer, cash, cheque…)')]) ?>
                <div id="payment-fields" class="d-none mt-2">
                    <?= $this->Form->control('payment_method', ['options' => $paymentMethods, 'empty' => false, 'label' => __('Method')]) ?>
                    <?= $this->Form->control('payment_amount', ['type' => 'number', 'min' => 0, 'step' => '0.01', 'label' => __('Amount received ($)')]) ?>
                    <?= $this->Form->control('payment_reference', ['label' => __('Reference (optional)')]) ?>
                    <p class="form-text mb-0"><?= __('Leave the amount blank to record the full amount due. If it covers the balance, the registration is marked paid.') ?></p>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= $governingBodyName
                ? __('{0} registration', hd($governingBodyName))
                : __('Governing body registration') ?></div>
            <div class="card-body">
                <?= $this->Form->control('is_registered_with_governing_body', ['type' => 'checkbox', 'label' => __('Already registered with {0}', $governingBodyName)]) ?>
                <p class="form-text mb-0"><?= __('Usually done later by an admin on the governing body’s portal, after the member registers.') ?></p>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <?php /* Draft is first so pressing Enter never fires an email by accident. */ ?>
            <button type="submit" name="submit_action" value="draft" class="btn btn-outline-primary"><i class="bi bi-save me-1"></i><?= __('Create Registration Draft') ?></button>
            <button type="submit" name="submit_action" value="invite" class="btn btn-primary"><i class="bi bi-send me-1"></i><?= __('Save & Invite User') ?></button>
            <?= $this->Html->link(__('Cancel'), '/admin/season/memberships', ['class' => 'btn btn-outline-secondary ms-auto']) ?>
        </div>
        <p class="form-text mb-0 mt-2"><?= __('“Create Registration Draft” saves without notifying the member. “Save & Invite User” also emails them the invitation to complete their registration right away.') ?></p>
    </div>
</div>
<?= $this->element('user_autocomplete_script', ['users' => $users]) ?>
<?= $this->Form->end() ?>

<script>
(function () {
    const packageFees      = <?= json_encode($packageFees, JSON_NUMERIC_CHECK) ?>;
    const packagesBySeason = <?= json_encode($packagesBySeason, JSON_UNESCAPED_UNICODE) ?>;
    const PLACEHOLDER_SEASON  = <?= json_encode(__('-- Select a season first --')) ?>;
    const PLACEHOLDER_PACKAGE = <?= json_encode(__('-- Select Package --')) ?>;
    const seasonSelect  = document.getElementById('season-select');
    const packageSelect = document.getElementById('package-select');

    // Package list depends on the chosen season: disabled until a season is
    // picked, then shows only that season's packages.
    function syncPackages() {
        const pkgs = packagesBySeason[seasonSelect.value] || null;
        packageSelect.innerHTML = '';
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = pkgs ? PLACEHOLDER_PACKAGE : PLACEHOLDER_SEASON;
        packageSelect.appendChild(placeholder);
        if (pkgs) {
            Object.keys(pkgs).forEach(function (pid) {
                const o = document.createElement('option');
                o.value = pid;
                o.textContent = pkgs[pid];
                packageSelect.appendChild(o);
            });
        }
        packageSelect.disabled = !pkgs;
        fillRebate(); // package (and its fee) may have changed
    }
    seasonSelect.addEventListener('change', syncPackages);
    syncPackages();

    // Member mode toggle.
    function syncMode() {
        const isNew = document.getElementById('mode-new').checked;
        document.getElementById('member-new').classList.toggle('d-none', !isNew);
        document.getElementById('member-existing').classList.toggle('d-none', isNew);
    }
    document.getElementById('mode-existing').addEventListener('change', syncMode);
    document.getElementById('mode-new').addEventListener('change', syncMode);

    // Payment fields toggle.
    document.getElementById('payment-received').addEventListener('change', function () {
        document.getElementById('payment-fields').classList.toggle('d-none', !this.checked);
    });

    // Rebate amount auto-fill from the selected type + package fee.
    function fillRebate() {
        const sel = document.getElementById('rebate-type');
        const opt = sel.options[sel.selectedIndex];
        if (!opt || !opt.value) { return; }
        const isPct = opt.dataset.isPct === '1';
        const amt   = parseFloat(opt.dataset.amount) || 0;
        const max   = opt.dataset.max ? parseFloat(opt.dataset.max) : null;
        const pkgId = document.getElementById('package-select').value;
        const fee   = parseFloat(packageFees[pkgId]) || 0;
        let computed = isPct ? Math.round(fee * amt / 100 * 100) / 100 : amt;
        if (max !== null && computed > max) { computed = max; }
        document.getElementById('rebate-amount').value = computed > 0 ? computed.toFixed(2) : '';
    }
    document.getElementById('rebate-type').addEventListener('change', fillRebate);
    document.getElementById('package-select').addEventListener('change', fillRebate);
}());
</script>
