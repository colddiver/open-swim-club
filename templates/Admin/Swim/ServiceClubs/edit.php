<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SwimServiceClub $serviceClub
 * @var array<string, mixed> $availableServices
 */
$isNew = $serviceClub->isNew();
$this->assign('title', $isNew ? __('Add Swim Service Club') : __('Edit Swim Service Club'));

$serviceOptions = [];
foreach (array_keys($availableServices) as $identifier) {
    $serviceOptions[$identifier] = $identifier;
}
if (!$serviceOptions) {
    $serviceOptions = ['mso' => 'mso'];
}
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'),
        '/admin/swim/service-clubs',
        ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>

<?= $this->Form->create($serviceClub, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12 col-lg-8">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Club Identity') ?></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <?= $this->Form->control('service_identifier', [
                            'type'    => 'select',
                            'label'   => __('Service'),
                            'options' => $serviceOptions,
                            'required' => true,
                        ]) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('club_code', [
                            'label'     => __('Club Code'),
                            'maxlength' => 20,
                            'required'  => true,
                        ]) ?>
                        <div class="form-text">
                            <?= __('Exactly as it appears on imported times, e.g. RAC. Case does not matter.') ?>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('external_club_id', [
                            'label'     => __('Service Club ID'),
                            'maxlength' => 100,
                        ]) ?>
                        <div class="form-text">
                            <?= __('Needed to read the club roster. Search for it rather than typing it.') ?>
                        </div>
                    </div>
                    <div class="col-12">
                        <?php // Nobody knows a service's internal club id, so it is looked up by name. ?>
                        <label class="form-label" for="club-lookup"><?= __('Find the club on the service') ?></label>
                        <div class="input-group input-group-sm" style="max-width:32rem">
                            <input type="search" id="club-lookup" class="form-control" autocomplete="off"
                                   placeholder="<?= h(__('Type part of the club name…')) ?>">
                            <button class="btn btn-outline-secondary" type="button" id="club-lookup-btn">
                                <?= __('Search') ?>
                            </button>
                        </div>
                        <div class="list-group mt-1" id="club-lookup-results" style="max-width:32rem; display:none"></div>
                    </div>
                    <div class="col-12">
                        <?= $this->Form->control('club_name', [
                            'label'     => __('Club Name'),
                            'maxlength' => 200,
                        ]) ?>
                    </div>
                    <div class="col-12">
                        <?= $this->Form->control('is_own_club', [
                            'type'  => 'checkbox',
                            'label' => __('Times under this code count towards club records'),
                        ]) ?>
                        <div class="form-text">
                            <?= __('Leave this off for another club. Its times are still imported and still count towards the swimmer\'s personal bests.') ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check-lg"></i> <?= $isNew ? __('Add Club') : __('Save Changes') ?>
        </button>
        <?= $this->Html->link(__('Cancel'), '/admin/swim/service-clubs',
            ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>

<script>
(function () {
    var input   = document.getElementById('club-lookup');
    var btn     = document.getElementById('club-lookup-btn');
    var results = document.getElementById('club-lookup-results');
    var service = document.querySelector('[name="service_identifier"]');
    var codeF   = document.querySelector('[name="club_code"]');
    var idF     = document.querySelector('[name="external_club_id"]');
    var nameF   = document.querySelector('[name="club_name"]');
    if (!input || !results) return;

    function search() {
        var q = input.value.trim();
        if (q.length < 2) { results.style.display = 'none'; return; }
        results.innerHTML = '<span class="list-group-item small text-muted">' + <?= json_encode(h(__('Searching…'))) ?> + '</span>';
        results.style.display = 'block';
        fetch('/admin/swim/import-review/search-clubs?service=' +
                encodeURIComponent(service ? service.value : '') + '&q=' + encodeURIComponent(q),
              {headers: {'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                var clubs = d.clubs || [];
                results.innerHTML = '';
                if (!clubs.length) {
                    results.innerHTML = '<span class="list-group-item small text-muted">' + <?= json_encode(h(__('No clubs found.'))) ?> + '</span>';
                    return;
                }
                clubs.forEach(function (c) {
                    var a = document.createElement('button');
                    a.type = 'button';
                    a.className = 'list-group-item list-group-item-action small py-1 d-flex justify-content-between gap-2';
                    // Whatever the swim-times service sends back is somebody else's data.
                    a.innerHTML = '<span>' + (c.city ? escHtml(c.city) + ' · ' : '') + escHtml(c.name) + '</span>' +
                                  '<span class="text-muted font-monospace">' + escHtml(c.id) + '</span>';
                    a.addEventListener('click', function () {
                        if (idF) idF.value = c.id;
                        // Only fill the name when it is still blank, so a name the admin
                        // typed themselves is not overwritten by the service's spelling.
                        if (nameF && nameF.value.trim() === '') { nameF.value = c.name; }
                        results.style.display = 'none';
                        if (codeF && codeF.value.trim() === '') { codeF.focus(); }
                    });
                    results.appendChild(a);
                });
            })
            .catch(function () {
                results.innerHTML = '<span class="list-group-item small text-danger">' + <?= json_encode(h(__('Search failed.'))) ?> + '</span>';
            });
    }

    btn.addEventListener('click', search);
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); search(); }
    });
})();
</script>
