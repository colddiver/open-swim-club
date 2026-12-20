<?php
/**
 * The meet's swimmers, and members the club enters itself.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var list<array{swimmer: \Cake\Datasource\EntityInterface, events: int, clubs: \Cake\Datasource\EntityInterface|null, theirs: list<\Cake\Datasource\EntityInterface>, lists: list<array{byClub: bool, sessions: list<array{session: string, when: string, entries: list<array{code: string, label: string, time: string}>}>}>}> $entered
 * @var array{count: int, total: float, names: list<string>} $owing
 * @var \App\Service\MeetEntries\ClubEntryPayments $payments
 * @var bool $emailIsOn
 * @var array<string, string> $members Whom the club may enter, by user id
 * @var bool $mayCorrect Whether swimmers may correct what the club entered
 */
$this->assign('title', $title ?? '');
?>
<?= $this->element('meet_management/nav', ['meet' => $meet, 'active' => 'registrations']) ?>

<h2 class="h4"><?= __('Enter a swimmer yourself') ?></h2>
<p class="text-muted">
    <?= __('For a member who does not register on the site: choose them, tick their events, give their seed times, then say whether they have paid or should get a link to pay. An event a member entered themselves stays theirs.') ?>
    <?= $this->Html->link(__('Back to Registrations'), '/admin/meet/meets/registrations/' . $meet->id) ?>
</p>

<div class="card mb-3">
    <div class="card-header fw-semibold"><?= __('Choose a member') ?></div>
    <div class="card-body">
        <?php if ($members): ?>
        <?= $this->Form->create(null, ['type' => 'get', 'url' => ['action' => 'entries', $meet->id], 'id' => 'enter-member']) ?>
        <?php if ($this->request->getQuery('redirect')): ?>
        <?= $this->Form->hidden('redirect', ['value' => (string)$this->request->getQuery('redirect')]) ?>
        <?php endif; ?>
        <div class="row g-2 align-items-end">
            <div class="col-sm-8">
                <label class="form-label" for="member-name"><?= __('Member’s name') ?></label>
                <?= $this->element('user_autocomplete', [
                    'name' => 'user_id', 'users' => $members, 'required' => true, 'id' => 'member-name',
                    'placeholder' => __('Start typing a name…'), 'class' => '',
                ]) ?>
            </div>
            <div class="col-sm-4">
                <?= $this->Form->button(__('Choose their events'), ['class' => 'btn btn-primary']) ?>
            </div>
        </div>
        <p class="form-text mb-0">
            <?= __('Only members whose registration is complete for the season of the meet are listed.') ?>
        </p>
        <?= $this->Form->end() ?>
        <?= $this->element('user_autocomplete_script', ['users' => $members]) ?>
        <?php else: ?>
        <p class="mb-0">
            <?= __('No member has a complete registration for a season that covers the date of this meet, so there is nobody to enter.') ?>
        </p>
        <?php endif; ?>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header fw-semibold"><?= __('The club’s charge for this meet') ?></div>
    <div class="card-body">
        <p class="small text-muted">
            <?= __('What a swimmer the club enters owes starts as the host’s fees for their events plus this charge, which mostly covers what the card processor keeps (about 2.9% + $0.30 a payment). You can still change the amount for each swimmer.') ?>
        </p>
        <?= $this->Form->create(null, ['url' => ['action' => 'charge', $meet->id]]) ?>
        <div class="row g-2 align-items-end">
            <div class="col-sm-4">
                <?= $this->Form->control('club_charge_percent', [
                    'label' => __('Percentage of the host’s fees'),
                    'value' => $meet->club_charge_percent !== null ? (string)(float)$meet->club_charge_percent : '',
                    'inputmode' => 'decimal',
                ]) ?>
            </div>
            <div class="col-sm-4">
                <?= $this->Form->control('club_charge_fixed', [
                    'label' => __('Fixed amount per swimmer'),
                    'value' => $meet->club_charge_fixed !== null ? number_format((float)$meet->club_charge_fixed, 2, '.', '') : '',
                    'inputmode' => 'decimal',
                ]) ?>
            </div>
            <div class="col-sm-4">
                <?= $this->Form->button(__('Save the charge'), ['class' => 'btn btn-outline-primary mb-3']) ?>
            </div>
        </div>
        <?= $this->Form->end() ?>
    </div>
</div>

<p class="small text-muted">
    <i class="bi bi-pencil-square me-1" aria-hidden="true"></i>
    <?= $mayCorrect
        ? __('Swimmers may correct the events and seed times you enter, from their payment link, until they pay.')
        : __('Swimmers see the events you enter on their payment link, and cannot change them.') ?>
    <?= $this->Html->link(__('Change this in Site Settings, Swimming'), '/admin/settings/site-settings') ?>
</p>

<?php if ($owing['count'] > 0): ?>
<div class="alert alert-warning">
    <?= __n(
        '{0} swimmer the club entered has not paid yet ({1} in all).',
        '{0} swimmers the club entered have not paid yet ({1} in all).',
        $owing['count'],
        $owing['count'],
        $this->Number->currency($owing['total']),
    ) ?>
</div>
<?php endif; ?>

<?= $this->element('meet_entries/entered', compact('meet', 'entered', 'payments', 'emailIsOn')) ?>
