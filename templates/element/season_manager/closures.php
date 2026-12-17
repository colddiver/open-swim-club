<?php
/**
 * Proposed practice cancellations on the practices tab (Docs/ai-assistance.md, section 7.3):
 * the province's holidays, and closures a model read from a pool's notice. Each lists the
 * practices still on that it would cancel; Cancel them does what each row's Cancel button does.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var list<array{key: string, kind: string, from: string, to: string, name: string|null,
 *   quote: string|null, practices: list<\App\Model\Entity\SeasonPractice>}> $closureProposals
 * @var string|null $closureCalendar The province whose holidays are offered, or null.
 * @var bool $readsNotices Whether a model is connected to read a closure notice.
 */
use App\Lib\LocalDate;
use Cake\I18n\Date;

$url = '/admin/season/season-manager/closure/' . $season->id;
$day = fn(string $ymd): string => (new Date($ymd))->i18nFormat(\IntlDateFormatter::FULL);
?>
<?php if ($closureProposals !== [] || $readsNotices): ?>
<div class="card mb-3" id="closures">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><i class="bi bi-calendar-x me-1" aria-hidden="true"></i><?= __('Proposed cancellations') ?></span>
        <?php if ($readsNotices): ?>
        <button class="btn btn-sm btn-outline-primary ms-auto" type="button" data-bs-toggle="collapse"
                data-bs-target="#closure-notice" aria-expanded="false" aria-controls="closure-notice">
            <?= __('Read a closure notice') ?>
        </button>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if ($readsNotices): ?>
        <div class="collapse mb-3" id="closure-notice">
            <?= $this->Form->create(null, [
                'url' => '/admin/season/season-manager/read-closure-notice/' . $season->id,
                'type' => 'file',
                'id' => 'closure-notice-form',
            ]) ?>
            <p class="small text-muted">
                <?= __('Paste the pool’s notice of closures, or choose its file (PDF, Word or text). A model reads it into dates, each with the words it came from, and they are proposed below. Only the notice and the season’s dates are sent.') ?>
                <?= $this->Html->link(__('How this works'), '/help/season-manager-tour') ?>
            </p>
            <?= $this->Form->control('text', ['type' => 'textarea', 'rows' => 4, 'label' => __('The notice')]) ?>
            <?= $this->Form->control('file', ['type' => 'file', 'label' => __('Or its file'), 'accept' => '.pdf,.docx,.txt']) ?>
            <button type="submit" class="btn btn-sm btn-primary" id="closure-notice-submit"><?= __('Read it') ?></button>
            <span class="small text-muted d-none ms-2" id="closure-notice-wait" role="status">
                <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                <?= __('A model is reading the notice. This can take a minute.') ?>
            </span>
            <?= $this->Form->end() ?>
        </div>
        <script>
        document.getElementById('closure-notice-form').addEventListener('submit', function () {
            document.getElementById('closure-notice-submit').disabled = true;
            document.getElementById('closure-notice-wait').classList.remove('d-none');
        });
        </script>
        <?php endif; ?>

        <?php if ($closureProposals === []): ?>
        <p class="small text-muted mb-0">
            <?= $closureCalendar !== null
                ? __('No holiday or closure falls on a practice still to come.')
                : __('Holidays are offered once the club’s province is set in the site settings (Base Location).') ?>
        </p>
        <?php else: ?>
        <ul class="list-unstyled mb-0">
            <?php foreach ($closureProposals as $proposal): ?>
            <li class="d-flex align-items-start gap-2 py-2 border-top">
                <div class="flex-grow-1">
                    <div class="fw-semibold">
                        <?= h($proposal['from'] === $proposal['to']
                            ? $day($proposal['from'])
                            : __('{0} to {1}', $day($proposal['from']), $day($proposal['to']))) ?>
                        <?php if ($proposal['kind'] === 'holiday'): ?>
                        <span class="badge text-bg-secondary ms-1"><?= h($proposal['name']) ?></span>
                        <?php else: ?>
                        <span class="badge text-bg-info ms-1"><?= __('From the notice') ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($proposal['quote'] !== null): ?>
                    <div class="small text-muted fst-italic">“<?= h($proposal['quote']) ?>”</div>
                    <?php endif; ?>
                    <div class="small">
                        <?= __n('{0} practice still on:', '{0} practices still on:', count($proposal['practices']), count($proposal['practices'])) ?>
                        <?php
                        $list = [];
                        foreach ($proposal['practices'] as $practice) {
                            $list[] = ($proposal['from'] === $proposal['to'] ? '' : LocalDate::parts($practice->date, 'MMMEd') . ' ')
                                . $practice->start_time->i18nFormat(\IntlDateFormatter::SHORT)
                                . ($practice->place !== null ? ', ' . $practice->place->name : '');
                        }
                        ?>
                        <?= h(implode('; ', $list)) ?>
                    </div>
                </div>
                <?= $this->Form->create(null, ['url' => $url, 'class' => 'd-flex gap-1 flex-shrink-0']) ?>
                <?= $this->Form->hidden('key', ['value' => $proposal['key']]) ?>
                <button type="submit" name="decision" value="apply" class="btn btn-sm btn-outline-danger"><?= __('Cancel them') ?></button>
                <button type="submit" name="decision" value="dismiss" class="btn btn-sm btn-outline-secondary"><?= __('Keep them') ?></button>
                <?= $this->Form->end() ?>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
