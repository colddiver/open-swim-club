<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var list<string> $externalIds
 * @var \App\Service\Swim\Dto\ParsedClubMeetResults|null $results
 * @var array<int, array{key: string, name: string, swims: int, user_id: ?string, ambiguous: bool}> $rows
 * @var int $alreadyHere
 * @var string|null $serviceId
 * @var array<string, string> $members
 * @var \Cake\Datasource\EntityInterface|null $ourClub
 * @var array<int, array{external_id: string, name: string, date: ?string, days_off: int, taken_by: ?int}> $candidates
 * @var int $linkedSwimmerCount
 */
$this->assign('title', __('Import Results'));
$label = strtoupper((string)($serviceId ?? ''));
?>
<?= $this->element('meet_management/nav', ['meet' => $meet, 'active' => 'import']) ?>

<?php if ($serviceId === null): ?>
    <div class="alert alert-secondary">
        <?= __('No swim-time service is turned on.') ?>
        <?= $this->Html->link(__('Time Services'), '/admin/swim/services') ?>
    </div>
<?php return; endif; ?>

<?php if ($ourClub === null): ?>
    <div class="alert alert-warning">
        <?= __('Set your club\'s code and its ID on {0} before importing — results are read per club.', $label) ?>
        <?= $this->Html->link(__('Club Codes'), '/admin/swim/service-clubs') ?>
    </div>
<?php return; endif; ?>

<div class="row g-3">
    <div class="col-12 col-lg-5">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('{0} link', $label) ?></div>
            <div class="card-body">
                <?php if (!$externalIds): ?>
                    <?php if (!empty($candidates)): ?>
                        <p class="small text-muted">
                            <?= __('Meets our swimmers attended around this date. Pick the one that matches.') ?>
                        </p>
                        <div class="list-group mb-3">
                        <?php foreach ($candidates as $c): ?>
                            <div class="list-group-item d-flex justify-content-between align-items-center gap-2 flex-wrap">
                                <div>
                                    <div class="small fw-semibold"><?= hd($c['name']) ?></div>
                                    <div class="text-muted" style="font-size:.8rem">
                                        <?= hd($c['date']) ?>
                                        <?php if ($c['days_off'] > 0): ?>
                                            · <?= __('{0} day(s) from this meet', $c['days_off']) ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php if ($c['taken_by'] !== null): ?>
                                    <span class="badge text-bg-light border text-muted">
                                        <?= __('already linked elsewhere') ?>
                                    </span>
                                <?php else: ?>
                                    <?= $this->Form->postLink(__('This one'),
                                        '/admin/swim/meet-import/link/' . $meet->id,
                                        ['class' => 'btn btn-sm btn-primary flex-shrink-0',
                                         'data'  => ['external_meet_id' => $c['external_id']]]) ?>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    <?php elseif ($linkedSwimmerCount === 0): ?>
                        <div class="alert alert-secondary small mb-3">
                            <?= __('No swimmer is linked to {0} yet, so there is no meet history to search.', $label) ?>
                            <?= $this->Html->link(__('Link swimmers first'), '/admin/swim/swimmers') ?>.
                        </div>
                    <?php else: ?>
                        <p class="small text-muted">
                            <?= __('None of our linked swimmers has a {0} meet within a couple of days of this date.', $label) ?>
                        </p>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="mb-2"><?= __('Linked to {0} meet', $label) ?></p>
                    <ul class="list-group mb-3">
                    <?php foreach ($externalIds as $externalId): ?>
                        <li class="list-group-item d-flex align-items-center">
                            <span class="font-monospace fw-semibold"><?= h($externalId) ?></span>
                            <?= $this->Form->postLink(__('Unlink'), '/admin/swim/meet-import/unlink/' . $meet->id, [
                                'class' => 'btn btn-sm btn-outline-secondary ms-auto',
                                'data' => ['external_meet_id' => $externalId],
                                'confirm' => __('Unlink this meet? Times already imported are kept.'),
                            ]) ?>
                        </li>
                    <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <details>
                    <summary class="small text-muted"><?= $externalIds ? __('Link another ID') : __('Enter the ID by hand') ?></summary>
                    <?= $this->Form->create(null, ['url' => '/admin/swim/meet-import/link/' . $meet->id, 'class' => 'mt-2']) ?>
                        <div class="input-group">
                            <?= $this->Form->text('external_meet_id', [
                                'class' => 'form-control', 'required' => true,
                                'placeholder' => __('Meet ID'),
                                'aria-label' => __('Meet ID on {0}', $label),
                            ]) ?>
                            <button class="btn btn-outline-primary" type="submit"><?= __('Link') ?></button>
                        </div>
                    <?= $this->Form->end() ?>
                </details>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header fw-semibold"><?= __('On file') ?></div>
            <div class="card-body">
                <p class="mb-1"><?= __('{0} time(s) recorded for this meet.', $this->Number->format($alreadyHere)) ?></p>
                <p class="small text-muted mb-0">
                    <?= __('Importing again only adds what is missing — times already on file are left alone.') ?>
                </p>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-7">
        <?php if (!$externalIds): ?>
            <div class="alert alert-secondary mb-0">
                <?= __('Link the meet first, then its results can be read.') ?>
            </div>
        <?php elseif ($results === null): ?>
            <div class="alert alert-secondary mb-0"><?= __('Could not read the results.') ?></div>
        <?php elseif (empty($rows)): ?>
            <div class="alert alert-secondary mb-0">
                <?= __('{0} has no results for our club at this meet.', $label) ?>
            </div>
        <?php else: ?>
        <?= $this->Form->create(null, ['url' => '/admin/swim/meet-import/import/' . $meet->id]) ?>
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><?= __('Swimmers in the {0} results', $label) ?></span>
                <span class="badge text-bg-secondary ms-auto">
                    <?= __n('{0} swimmer', '{0} swimmers', count($rows), count($rows)) ?>,
                    <?= __n('{0} swim', '{0} swims', count($results->entries), count($results->entries)) ?>
                </span>
            </div>
            <div class="card-body p-0">
                <table class="table table-hover mb-0 align-middle">
                    <thead>
                        <tr>
                            <th><?= __('Name on {0}', $label) ?></th>
                            <th class="text-end"><?= __('Swims') ?></th>
                            <th><?= __('Member') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold"><?= hd($row['name']) ?></span>
                                <?php if ($row['ambiguous']): ?>
                                    <span class="badge text-bg-warning ms-1"><?= __('more than one match') ?></span>
                                <?php elseif ($row['user_id'] === null): ?>
                                    <span class="badge text-bg-light border text-muted ms-1"><?= __('no match') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end small"><?= $row['swims'] ?></td>
                            <td>
                                <?= $this->Form->select(
                                    'member[' . $row['key'] . ']',
                                    $members,
                                    [
                                        'class' => 'form-select form-select-sm',
                                        'empty' => __('— skip —'),
                                        'value' => $row['user_id'],
                                        'aria-label' => __('Member for {0}', $row['name']),
                                    ]
                                ) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer d-flex align-items-center flex-wrap gap-2">
                <span class="small text-muted">
                    <?= __('Names left on “skip” are not imported. Split times are not on this page and are fetched separately.') ?>
                </span>
                <button type="submit" class="btn btn-primary ms-auto">
                    <i class="bi bi-cloud-arrow-down"></i> <?= __('Import times') ?>
                </button>
            </div>
        </div>
        <?= $this->Form->end() ?>

        <?php if ($alreadyHere > 0): ?>
        <div class="card mt-3">
            <div class="card-header fw-semibold"><?= __('Split times') ?></div>
            <div class="card-body d-flex align-items-start gap-3 flex-wrap">
                <p class="small text-muted mb-0" style="max-width: 48ch">
                    <?= __('The club results page carries no splits. This reads one page per swimmer to fill them in, and only for swimmers with a linked identity.') ?>
                </p>
                <?= $this->Form->postLink(__('Fetch splits'),
                    '/admin/swim/meet-import/fetch-splits/' . $meet->id,
                    ['class' => 'btn btn-sm btn-outline-primary ms-auto']) ?>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
