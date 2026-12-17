<?php
/**
 * The tokens machines authenticate with.
 *
 * The new-token panel at the top is the only place a secret is ever shown, and it is shown once.
 * It is rendered from a session value consumed while this page was built, so a reload shows the
 * list without it — intended behaviour, not a bug to work around.
 *
 * No `<h1>`: this page wears the administration layout, which renders `$title` as the heading.
 * See ApiTokensController::beforeFilter().
 *
 * @var \App\View\AppView $this
 * @var list<\Feedback\Model\Entity\FeedbackApiToken> $tokens
 * @var array<string, string> $scopeLabels
 * @var array{name: string, secret: string}|null $newToken
 */
?>
<?= $this->element('Feedback.breadcrumbs') ?>

<p class="text-secondary">
    <?= __d(
        'feedback',
        'These let a build or a deployment answer a report without anybody opening this tool — moving it to released when the fix ships, and saying so where the person who reported it will read it.',
    ) ?>
</p>

<?php if ($newToken !== null): ?>
    <div class="alert alert-success">
        <h2 class="h5 alert-heading"><?= __d('feedback', 'Copy this now') ?></h2>
        <p>
            <?= __d(
                'feedback',
                'This is the only time {0} will be shown. It is stored as a fingerprint, so it cannot be looked up again — if it is lost, withdraw it and make another.',
                '<strong>' . h($newToken['name']) . '</strong>',
            ) ?>
        </p>
        <p class="mb-0">
            <code class="user-select-all text-break fs-6"><?= h($newToken['secret']) ?></code>
        </p>
    </div>
<?php endif; ?>

<div class="card mb-4">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= __d('feedback', 'Issue a token') ?></span>
    </div>
    <div class="card-body">
        <?= $this->Form->create(null, ['url' => ['action' => 'add']]) ?>
            <?= $this->Form->control('name', [
                'label' => __d('feedback', 'What is it for'),
                'placeholder' => __d('feedback', 'triage bot (production)'),
                'required' => true,
                'maxlength' => 100,
            ]) ?>

            <?php
            /*
             * A checkbox set rather than a multi-select: the whole point of the page is that
             * somebody reads what each scope allows before ticking it, and a multi-select hides
             * the descriptions behind a scroll.
             */
            ?>
            <?= $this->Form->control('scopes', [
                'type' => 'select',
                'multiple' => 'checkbox',
                'label' => __d('feedback', 'What it may do'),
                'options' => $scopeLabels,
                'help' => __d(
                    'feedback',
                    'Give it only what it needs. A token that can only move statuses cannot decline somebody’s report if it leaks.',
                ),
            ]) ?>

            <?= $this->Form->control('expires_at', [
                'type' => 'date',
                'label' => __d('feedback', 'Stops working on (optional)'),
                'required' => false,
                'empty' => true,
            ]) ?>

            <?= $this->Form->button(__d('feedback', 'Issue token'), ['class' => 'btn btn-primary mt-3']) ?>
        <?= $this->Form->end() ?>
    </div>
</div>

<h2 class="h5"><?= __d('feedback', 'Issued') ?></h2>

<?php if (!count($tokens)): ?>
    <p class="text-secondary"><?= __d('feedback', 'None yet.') ?></p>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead>
                <tr>
                    <th scope="col"><?= __d('feedback', 'Name') ?></th>
                    <th scope="col"><?= __d('feedback', 'Token') ?></th>
                    <th scope="col"><?= __d('feedback', 'May do') ?></th>
                    <th scope="col"><?= __d('feedback', 'Last used') ?></th>
                    <th scope="col"><?= __d('feedback', 'State') ?></th>
                    <th scope="col"><span class="visually-hidden"><?= __d('feedback', 'Actions') ?></span></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($tokens as $token): ?>
                <tr<?= $token->is_usable ? '' : ' class="text-secondary"' ?>>
                    <td><?= h($token->name) ?></td>
                    <td><code><?= h($token->token_hint) ?>…</code></td>
                    <td>
                        <?php foreach ($token->scope_list as $scope): ?>
                            <code class="me-1"><?= h($scope) ?></code>
                        <?php endforeach; ?>
                        <?php if (!$token->scope_list): ?>
                            <span class="text-secondary"><?= __d('feedback', 'nothing') ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?= $token->last_used_at
                            ? h($token->last_used_at->i18nFormat(
                                [\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT],
                            ))
                            : '<span class="text-secondary">' . __d('feedback', 'never') . '</span>' ?>
                    </td>
                    <td>
                        <?php if ($token->revoked_at !== null): ?>
                            <?= __d('feedback', 'Withdrawn') ?>
                        <?php elseif (!$token->is_usable): ?>
                            <?= __d('feedback', 'Expired') ?>
                        <?php elseif ($token->expires_at !== null): ?>
                            <?= __d(
                                'feedback',
                                'Until {0}',
                                h($token->expires_at->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE])),
                            ) ?>
                        <?php else: ?>
                            <?= __d('feedback', 'Active') ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?php if ($token->revoked_at === null): ?>
                            <?= $this->Form->postLink(
                                __d('feedback', 'Withdraw'),
                                ['action' => 'revoke', $token->id],
                                [
                                    'class' => 'btn btn-sm btn-outline-danger',
                                    'confirm' => __d(
                                        'feedback',
                                        'Withdraw {0}? Anything using it stops working immediately, and this cannot be undone.',
                                        $token->name,
                                    ),
                                ],
                            ) ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
