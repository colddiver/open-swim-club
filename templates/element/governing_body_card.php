<?php
/**
 * One person, with everything the governing body's form asks for.
 *
 * The point of the card is that nothing on it needs another click. Filing a hundred swimmers used
 * to mean a hundred browser tabs, each opened to copy out one address or one birthday; whatever is
 * missing here is a field somebody has to go and find, so the card shows the gaps too rather than
 * quietly leaving them blank.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $user
 * @var string|null $note A line under the name — the package, or the coaching role.
 * @var \Cake\Datasource\EntityInterface|null $registration Set once they are filed.
 * @var string|null $registrar Who filed them.
 * @var array{kind: string, season: string|null}|null $history New, returning, or back after a gap.
 * @var int $seasonId
 * @var string $backTo
 */
$missing = [];
if (!$user->date_of_birth) {
    $missing[] = __('date of birth');
}
if (!$user->address_line) {
    $missing[] = __('address');
}
if (!$user->email) {
    $missing[] = __('email');
}
?>
<div class="col-md-6 col-xl-4">
    <div class="card h-100 <?= $registration ? 'border-success-subtle' : '' ?>">
        <div class="card-body d-flex gap-3">
            <?php // Most members have no photo, and there is no placeholder image in webroot --
                  // initials, the same fallback the coaching screens use. ?>
            <?php if ($user->photo_url): ?>
            <img src="<?= h($user->photo_url) ?>"
                 alt="" width="72" height="72"
                 class="rounded object-fit-cover flex-shrink-0 border">
            <?php else: ?>
            <div class="rounded border flex-shrink-0 d-flex align-items-center justify-content-center
                        bg-body-secondary text-secondary-emphasis fw-bold"
                 style="width:72px;height:72px" aria-hidden="true">
                <?= h(mb_strtoupper(
                    mb_substr($user->first_name ?? '?', 0, 1) . mb_substr($user->last_name ?? '', 0, 1)
                )) ?>
            </div>
            <?php endif; ?>

            <div class="flex-grow-1 small">
                <div class="fw-semibold"><?= h($user->full_name) ?></div>
                <?php if ($note): ?>
                    <div class="text-muted"><?= h($note) ?></div>
                <?php endif; ?>
                <?php // A returning swimmer usually already exists on the governing body's system,
                      // so this is what decides between looking them up and creating them. ?>
                <?php if ($history ?? null): ?>
                    <div class="mt-1">
                        <?= $this->element('registration_history', ['entry' => $history]) ?>
                    </div>
                <?php endif; ?>

                <dl class="row mb-0 mt-2 gy-1">
                    <dt class="col-4 fw-normal text-muted"><?= __('Born') ?></dt>
                    <dd class="col-8 mb-0">
                        <?= $user->date_of_birth
                            ? h($user->date_of_birth->i18nFormat(\IntlDateFormatter::MEDIUM))
                            : '<span class="text-danger">' . __('not recorded') . '</span>' ?>
                    </dd>

                    <dt class="col-4 fw-normal text-muted"><?= __('Address') ?></dt>
                    <dd class="col-8 mb-0">
                        <?= $user->address_line
                            ? h($user->address_line)
                            : '<span class="text-danger">' . __('not recorded') . '</span>' ?>
                    </dd>

                    <dt class="col-4 fw-normal text-muted"><?= __('Email') ?></dt>
                    <dd class="col-8 mb-0 text-break"><?= h($user->email) ?></dd>
                </dl>
            </div>
        </div>

        <div class="card-footer bg-white">
            <?php if ($registration): ?>
                <div class="small text-success mb-1">
                    <i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>
                    <?= __('Registered') ?>
                </div>
                <div class="small text-muted">
                    <?= $registration->registered_on
                        ? h($registration->registered_on->i18nFormat(\IntlDateFormatter::MEDIUM))
                        : '' ?>
                    <?= $registrar ? '· ' . h($registrar) : '' ?>
                </div>
                <?php // The number often arrives after the filing, so it stays editable here and saves
                      // as it is typed (the script is on the governing-body screen). FB-0049. ?>
                <?= $this->Form->create(null, [
                    'url' => ['action' => 'setGoverningBodyNumber', $seasonId],
                    'class' => 'gb-number-form mt-2',
                ]) ?>
                <?= $this->Form->hidden('back', ['value' => $backTo]) ?>
                <?= $this->Form->hidden('user_id', ['value' => (string)$user->id]) ?>
                <?= $this->Form->control('number', [
                    'id' => 'gb-number-' . $user->id,
                    'label' => ['text' => __('Their number'), 'class' => 'form-label small mb-1'],
                    'class' => 'form-control form-control-sm',
                    'value' => (string)$registration->registration_number,
                    'maxlength' => 100,
                    'autocomplete' => 'off',
                    'templates' => [
                        'inputContainer' => '<div class="{{type}}{{required}}">{{content}}</div>',
                    ],
                ]) ?>
                <div class="gb-number-status small text-muted mt-1" aria-live="polite"></div>
                <?= $this->Form->end() ?>
                <?= $this->Form->postLink(
                    __('Undo'),
                    ['action' => 'markGoverningBodyRegistration', $seasonId],
                    [
                        'class' => 'btn btn-sm btn-outline-secondary mt-2',
                        'data' => [
                            'reg' => [(string)$user->id => ['registered' => 0]],
                            'back' => $backTo,
                        ],
                        'confirm' => __('Put {0} back on the list to register?', $user->full_name),
                    ],
                ) ?>
            <?php else: ?>
                <?= $this->Form->create(null, [
                    'url' => ['action' => 'markGoverningBodyRegistration', $seasonId],
                    'class' => 'd-flex gap-2 align-items-end',
                ]) ?>
                <?= $this->Form->hidden('back', ['value' => $backTo]) ?>
                <?= $this->Form->hidden('reg.' . $user->id . '.registered', ['value' => 1]) ?>
                <div class="flex-grow-1">
                    <?= $this->Form->control('reg.' . $user->id . '.number', [
                        'label' => ['text' => __('Their number'), 'class' => 'form-label small mb-1'],
                        'class' => 'form-control form-control-sm',
                        'placeholder' => __('optional'),
                        // The app's default input container carries mb-3, which pushes the field
                        // a row's worth above the button it sits beside.
                        'templates' => [
                            'inputContainer' => '<div class="{{type}}{{required}}">{{content}}</div>',
                        ],
                    ]) ?>
                </div>
                <?= $this->Form->button(__('Mark registered'), [
                    'class' => 'btn btn-sm btn-primary flex-shrink-0',
                ]) ?>
                <?= $this->Form->end() ?>
            <?php endif; ?>
        </div>
    </div>
</div>
