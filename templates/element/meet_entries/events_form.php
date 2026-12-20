<?php
/**
 * The events a swimmer can be entered in, with a box and a seed time each: the club's form for a member, and
 * the member's own to correct it.
 *
 * @var \App\View\AppView $this
 * @var list<array{name: string, date: \Cake\I18n\Date|null, events: list<array{id: int, code: string, label: string, seed: int|null, chosen: bool, theirs: bool}>}> $sessions
 * @var array<int, array<string, string>>|null $typed What was posted and not saved, by event id.
 */
use App\Lib\LocalDate;
use App\Lib\SwimTime;

$typed = $typed ?? null;
?>
<?php foreach ($sessions as $i => $session): ?>
<div class="card mb-3">
    <div class="card-header">
        <span class="fw-semibold"><?= h($session['name'] !== '' ? $session['name'] : __('Session {0}', $i + 1)) ?></span>
        <?php if ($session['date'] !== null): ?>
            <span class="text-muted small ms-1"><?= h(LocalDate::day($session['date'], \IntlDateFormatter::LONG)) ?></span>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col" class="text-center"><?= __('Enter') ?></th>
                    <th scope="col" class="text-end pe-3"><?= __('No.') ?></th>
                    <th scope="col"><?= __('Swim event') ?></th>
                    <th scope="col"><?= __('Seed time') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($session['events'] as $e):
                    $said = trim($e['code'] . ' – ' . $e['label'], ' –'); ?>
                <tr>
                    <?php if ($e['theirs']): ?>
                    <td class="text-center"><i class="bi bi-check2" aria-hidden="true"></i></td>
                    <td class="text-end pe-3 text-muted"><?= h($e['code']) ?></td>
                    <td><?= h($e['label']) ?> <span class="badge text-bg-light border"><?= __('registered themselves') ?></span></td>
                    <td><?= h(SwimTime::format($e['seed']) ?? __('NT')) ?></td>
                    <?php else: ?>
                    <td class="text-center">
                        <?php // A bare checkbox: the control's form-check wrapper does not sit in a table cell. ?>
                        <?= $this->Form->checkbox("events.{$e['id']}.entered", [
                            'checked' => $typed !== null ? !empty($typed[$e['id']]['entered']) : $e['chosen'],
                            'hiddenField' => false,
                            'class' => 'form-check-input',
                            'aria-label' => $said,
                        ]) ?>
                    </td>
                    <td class="text-end pe-3 text-muted"><?= h($e['code']) ?></td>
                    <td><?= h($e['label']) ?></td>
                    <td style="width: 9rem">
                        <?= $this->Form->control("events.{$e['id']}.seed", [
                            'label' => false,
                            'value' => $typed !== null
                                ? (string)($typed[$e['id']]['seed'] ?? '')
                                : (SwimTime::format($e['seed']) ?? ''),
                            'placeholder' => __('NT'),
                            'aria-label' => __('Seed time for {0}', $said),
                            'templates' => ['inputContainer' => '{{content}}'],
                        ]) ?>
                    </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; ?>
