<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <h3 class="card-title me-auto"><?= __('Privacy Releases') ?></h3>
                <a href="<?= $this->Url->build(['controller' => 'PrivacyReleases', 'action' => 'add']) ?>"
                   class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-circle me-1" aria-hidden="true"></i>
                    <?= __('Add Privacy Release') ?>
                </a>
            </div>
            <div class="card-body p-0">
                <table class="table table-striped table-hover mb-0" aria-label="<?= __('Privacy Releases') ?>">
                    <thead>
                        <tr>
                            <th scope="col"><?= __('ID') ?></th>
                            <th scope="col"><?= __('Actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($privacyReleases->toArray())) : ?>
                        <tr>
                            <td colspan="2" class="text-center text-muted py-4">
                                <?= __('No privacy releases found.') ?>
                            </td>
                        </tr>
                        <?php else : ?>
                        <?php foreach ($privacyReleases as $release) : ?>
                        <tr>
                            <td><?= h($release->id) ?></td>
                            <td>
                                <a href="<?= $this->Url->build(['controller' => 'PrivacyReleases', 'action' => 'view', $release->id]) ?>"
                                   class="btn btn-sm btn-secondary me-1">
                                    <?= __('View') ?>
                                </a>
                                <a href="<?= $this->Url->build(['controller' => 'PrivacyReleases', 'action' => 'edit', $release->id]) ?>"
                                   class="btn btn-sm btn-primary">
                                    <?= __('Edit') ?>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
