<?php
/**
 * Club events and extra practices group emails announced that the calendar does not have, each
 * with its decisions: create it (the events or practices form, filled from the email), say which
 * one it is, or dismiss it. Shown on Admin › Email › Announced events, and the club events in the
 * season manager's events tab.
 *
 * @var \App\View\AppView $this
 * @var list<array<string, mixed>> $announced As CampaignCheck::outstanding() returns them
 * @var string $back Where each decision returns to
 */
$back = $back ?? $this->request->getRequestTarget();
?>
<ul class="list-group">
    <?php foreach ($announced as $a): ?>
    <li class="list-group-item" data-announced="<?= (int)$a['id'] ?>">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <?php $isPractice = $a['kind'] === 'extra_practice'; ?>
            <span class="fw-semibold"><i class="bi <?= $isPractice ? 'bi-water' : 'bi-calendar-event' ?> me-1" aria-hidden="true"></i><?= h($a['name']) ?></span>
            <?php if ($isPractice): ?>
            <span class="badge text-bg-info"><?= __('Extra practice') ?></span>
            <?php endif; ?>
            <?php if ($a['later']): ?>
            <span class="badge text-bg-secondary"><?= __('Set aside for later') ?></span>
            <?php endif; ?>
        </div>
        <div class="small"><?= h(implode(' · ', array_filter([$a['when'], $a['place']]))) ?></div>
        <?php
        $quotes = [];
        foreach ($a['quotes'] as $fieldQuotes) {
            foreach ($fieldQuotes as $quote) {
                $quotes[] = '“' . $quote . '”';
            }
        }
        ?>
        <?php if ($quotes): ?>
        <div class="small text-body-secondary fst-italic"><?= h(implode(' · ', $quotes)) ?></div>
        <?php endif; ?>
        <?php if ($a['email'] !== null): ?>
        <div class="small text-body-secondary">
            <?= __('Announced by {0}, sent {1}.', $this->Html->link($a['email']['subject'] !== '' ? $a['email']['subject'] : __('an email'), ['prefix' => 'Admin/Email', 'controller' => 'Logs', 'action' => 'view', $a['email']['id']]), h((string)$a['email']['sent'])) ?>
        </div>
        <?php endif; ?>

        <?php if ($isPractice && !empty($a['practices'])): ?>
        <div class="small mt-1"><?= __('On that day the schedule has these practices:') ?></div>
        <?php foreach ($a['practices'] as $p): ?>
        <div class="d-flex align-items-center gap-2 small">
            <?= $this->Html->link($p['name'], $p['url']) ?>
            <?php if ($p['cancelled']): ?>
            <span class="text-body-secondary"><?= __('Cancelled') ?></span>
            <?php endif; ?>
            <?= $this->Form->postLink(
                __('It is this one'),
                ['prefix' => 'Admin/Email', 'controller' => 'AnnouncedEvents', 'action' => 'link', $a['id'], '?' => ['redirect' => $back]],
                ['data' => ['season_practice_id' => $p['id']], 'class' => 'btn btn-sm btn-outline-primary'],
            ) ?>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>

        <?php if (!$isPractice && !empty($a['candidates'])): ?>
        <div class="small mt-1"><?= __('On that day the calendar has:') ?></div>
        <?php foreach ($a['candidates'] as $c): ?>
        <div class="d-flex align-items-center gap-2 small">
            <?= $this->Html->link($c['name'] . ($c['time'] !== '' ? ' · ' . $c['time'] : ''), $c['url']) ?>
            <?= $this->Form->postLink(
                __('It is this one'),
                ['prefix' => 'Admin/Email', 'controller' => 'AnnouncedEvents', 'action' => 'link', $a['id'], '?' => ['redirect' => $back]],
                ['data' => ['club_event_id' => $c['id']], 'class' => 'btn btn-sm btn-outline-primary'],
            ) ?>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>

        <div class="d-flex align-items-center flex-wrap gap-2 mt-2">
            <?php if ($isPractice): ?>
            <?= $this->Html->link(
                '<i class="bi bi-plus-lg me-1" aria-hidden="true"></i>' . h(__('Add the practice')),
                ['prefix' => 'Admin/Season', 'controller' => 'Practices', 'action' => 'add', '?' => ['suggestion' => $a['id'], 'redirect' => $back]],
                ['class' => 'btn btn-sm btn-primary', 'escapeTitle' => false],
            ) ?>
            <?php else: ?>
            <?= $this->Html->link(
                '<i class="bi bi-calendar-plus me-1" aria-hidden="true"></i>' . h(__('Create the event')),
                ['prefix' => 'Admin/Club', 'controller' => 'Events', 'action' => 'add', '?' => ['suggestion' => $a['id'], 'redirect' => $back]],
                ['class' => 'btn btn-sm btn-primary', 'escapeTitle' => false],
            ) ?>
            <?php endif; ?>
            <?= $this->Form->create(null, [
                'url' => ['prefix' => 'Admin/Email', 'controller' => 'AnnouncedEvents', 'action' => 'dismiss', $a['id'], '?' => ['redirect' => $back]],
                'class' => 'd-flex align-items-center gap-2',
            ]) ?>
            <?= $this->Form->control('reason', [
                'options' => \App\Model\Table\AiSuggestionsTable::reasonOptions($a['kind']),
                'empty' => __('Or dismiss it as…'),
                'required' => true,
                'label' => false,
                'id' => 'dismiss-reason-' . $a['id'],
                'templates' => ['inputContainer' => '{{content}}', 'select' => '<select name="{{name}}" class="form-select form-select-sm w-auto"{{attrs}}>{{content}}</select>'],
            ]) ?>
            <?= $this->Form->button(__('Dismiss'), ['class' => 'btn btn-sm btn-outline-secondary']) ?>
            <?= $this->Form->end() ?>
        </div>
    </li>
    <?php endforeach; ?>
</ul>
