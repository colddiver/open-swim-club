<?php
/**
 * @var \App\View\AppView $this
 * @var \HereGeocoding\Model\Entity\Location $location
 */
$this->assign('title', hd($location->title ?? __('Location #{0}', $location->id)));
$allTrans = $location->get('_translations') ?? [];
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/locations', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/locations/edit/' . $location->id, ['class' => 'btn btn-primary btn-sm', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/locations/delete/' . $location->id, ['class' => 'btn btn-outline-danger btn-sm', 'escapeTitle' => false, 'confirm' => __('Delete this location?')]) ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Physical Fields') ?></div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-5"><?= __('HERE ID') ?></dt>
                    <dd class="col-sm-7"><code><?= h($location->here_id ?? '—') ?></code></dd>
                    <dt class="col-sm-5"><?= __('Result Type') ?></dt>
                    <dd class="col-sm-7"><?= h($location->result_type ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('House Number') ?></dt>
                    <dd class="col-sm-7"><?= h($location->house_number ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Postal Code') ?></dt>
                    <dd class="col-sm-7"><?= h($location->postal_code ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Country Code') ?></dt>
                    <dd class="col-sm-7"><?= h($location->country_code ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('State / Province Code') ?></dt>
                    <dd class="col-sm-7"><?= h($location->state_code ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Latitude') ?></dt>
                    <dd class="col-sm-7"><?= $location->lat !== null ? h($location->lat) : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Longitude') ?></dt>
                    <dd class="col-sm-7"><?= $location->lng !== null ? h($location->lng) : '—' ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Translated Fields') ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Field') ?></th>
                            <?php foreach (array_keys($allTrans) as $locale): ?>
                            <th><?= strtoupper(h($locale)) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach (['title', 'label', 'street', 'district', 'city', 'county', 'state', 'country_name'] as $field): ?>
                    <tr>
                        <td class="text-muted"><?= h($field) ?></td>
                        <?php foreach ($allTrans as $locale => $trans): ?>
                        <td><?= h($trans->$field ?? '—') ?></td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($location->lat) && !empty($location->lng)): ?>
<div class="card mt-3 overflow-hidden">
    <div class="card-header fw-semibold small">
        <i class="bi bi-map me-1"></i><?= __('Map') ?>
    </div>
    <?= $this->element('location_map', ['location' => $location, 'zoom' => 14, 'height' => '320px']) ?>
</div>
<?php endif; ?>
