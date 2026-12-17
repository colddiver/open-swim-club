<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\EmailLog $log
 * @var list<\App\Model\Entity\ClubEvent> $announced Club events the email announced.
 */

use App\Lib\LocalDate;

$this->assign('title', __('Email Log — {0}', h($log->subject)));

$recipientFilter = $log->recipient_filter ? json_decode($log->recipient_filter, true) : [];
?>

<div class="mb-3">
    <?= $this->Html->link(
        '<i class="bi bi-arrow-left me-1"></i>' . __('Back to Log'),
        ['action' => 'index'],
        ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]
    ) ?>
</div>

<div class="row g-3">

    <div class="col-md-5">
        <div class="card mb-3">
            <div class="card-header fw-semibold"><?= __('Send Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Sent At') ?></dt>
                    <dd class="col-sm-7"><?= h(LocalDate::moment($log->sent_at)) ?></dd>

                    <dt class="col-sm-5"><?= __('Sent By') ?></dt>
                    <dd class="col-sm-7">
                        <?php $u = $log->sent_by_user ?? null; ?>
                        <?= $u ? h($u->first_name . ' ' . $u->last_name) : h($log->sent_by) ?>
                    </dd>

                    <dt class="col-sm-5"><?= __('Recipients') ?></dt>
                    <dd class="col-sm-7"><?= h($log->sent_to_count) ?></dd>

                    <dt class="col-sm-5"><?= __('Group') ?></dt>
                    <dd class="col-sm-7"><?= h(\App\Service\Email\RecipientGroups::describe($log->recipient_group)) ?></dd>

                    <?php if (!empty($recipientFilter)): ?>
                    <dt class="col-sm-5"><?= __('Filters') ?></dt>
                    <dd class="col-sm-7">
                        <?php foreach ($recipientFilter as $k => $v): ?>
                        <span class="badge text-bg-light border"><?= h($k) ?>: <?= h($v) ?></span>
                        <?php endforeach; ?>
                    </dd>
                    <?php endif; ?>

                    <dt class="col-sm-5"><?= __('Status') ?></dt>
                    <dd class="col-sm-7">
                        <?= match($log->status) {
                            'sent'    => '<span class="badge text-bg-success">'  . __('Sent')    . '</span>',
                            'partial' => '<span class="badge text-bg-warning">'  . __('Partial') . '</span>',
                            'failed'  => '<span class="badge text-bg-danger">'   . __('Failed')  . '</span>',
                            default   => '<span class="badge text-bg-secondary">' . h($log->status) . '</span>',
                        } ?>
                    </dd>

                    <?php if ($log->template_slug): ?>
                    <dt class="col-sm-5"><?= __('Template') ?></dt>
                    <dd class="col-sm-7"><code><?= h($log->template_slug) ?></code></dd>
                    <?php endif; ?>

                    <?php if ($log->period_start || $log->period_end): ?>
                    <dt class="col-sm-5"><?= __('Period') ?></dt>
                    <dd class="col-sm-7">
                        <?= h(LocalDate::day($log->period_start)) ?> – <?= h(LocalDate::day($log->period_end)) ?>
                    </dd>
                    <?php endif; ?>

                    <?php if (!empty($announced)): ?>
                    <dt class="col-sm-5"><?= __('Announces') ?></dt>
                    <dd class="col-sm-7">
                        <?php foreach ($announced as $event): ?>
                            <div><?= $this->Html->link(h($event->name), ['prefix' => 'Admin/Club', 'controller' => 'Events', 'action' => 'view', $event->id], ['escapeTitle' => false]) ?>
                            <span class="text-muted">— <?= h($event->date->i18nFormat(\IntlDateFormatter::MEDIUM)) ?></span></div>
                        <?php endforeach; ?>
                    </dd>
                    <?php endif; ?>

                    <?php if ($log->error_message): ?>
                    <dt class="col-sm-5"><?= __('Error') ?></dt>
                    <dd class="col-sm-7 text-danger small"><?= h($log->error_message) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-md-7">
        <div class="card mb-3">
            <div class="card-header fw-semibold"><?= __('Subject') ?></div>
            <div class="card-body"><code><?= h($log->subject) ?></code></div>
        </div>

        <div class="card">
            <div class="card-header fw-semibold"><?= __('Email Content (as sent)') ?></div>
            <div class="card-body p-0">
                <iframe
                    srcdoc="<?= h($log->body_html_sent ?? '') ?>"
                    style="width:100%;height:500px;border:none"
                    sandbox="allow-same-origin"
                    title="<?= __('Email preview') ?>">
                </iframe>
            </div>
        </div>
    </div>

</div>
