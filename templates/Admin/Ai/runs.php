<?php
/**
 * The AI run log.
 *
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\AiRun> $runs
 * @var list<\App\Model\Entity\AiRun> $totals
 */
use App\Model\Table\AiRunsTable;
use App\Service\Ai\AiSettings;

$this->assign('title', $title ?? '');
$labels = AiSettings::categoryLabels() + ['test' => __('Connection test')];
$outcomes = AiRunsTable::outcomeOptions();
?>
<div class="d-flex align-items-center mb-3">
    <?= $this->Html->link(__('AI settings'), ['action' => 'index'], ['class' => 'btn btn-outline-secondary ms-auto']) ?>
</div>
<p class="text-muted small">
    <?= __('One line per call to a model, failures included. What the model wrote is not kept here.') ?>
</p>

<?php if ($totals): ?>
<div class="row g-3 mb-4">
    <?php foreach ($totals as $total): ?>
    <div class="col-sm-6 col-lg-3">
        <div class="card h-100 border-0 shadow-sm"><div class="card-body">
            <div class="fw-semibold"><?= h($labels[$total->get('category')] ?? $total->get('category')) ?></div>
            <div class="small text-muted"><?= __(
                '{0} calls, {1} tokens in, {2} tokens out',
                $this->Number->format((int)$total->get('calls')),
                $this->Number->format((int)$total->get('input')),
                $this->Number->format((int)$total->get('output')),
            ) ?></div>
        </div></div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="table-responsive">
<table class="table table-sm align-middle">
    <thead>
        <tr>
            <th scope="col"><?= __('When') ?></th>
            <th scope="col"><?= __('Who') ?></th>
            <th scope="col"><?= __('Task') ?></th>
            <th scope="col"><?= __('Model') ?></th>
            <th scope="col"><?= __('Tokens in / out') ?></th>
            <th scope="col"><?= __('Duration') ?></th>
            <th scope="col"><?= __('Outcome') ?></th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($runs as $run): ?>
        <tr>
            <td class="text-nowrap small"><?= $run->created?->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT]) ?></td>
            <td class="small"><?= h(trim((string)$run->user?->first_name . ' ' . (string)$run->user?->last_name)) ?></td>
            <td class="small"><?= h(($labels[$run->category] ?? $run->category) . ' · ' . $run->task) ?></td>
            <td><code class="small"><?= h((string)$run->model) ?></code></td>
            <td class="small"><?= $this->Number->format((int)$run->input_tokens) ?> / <?= $this->Number->format((int)$run->output_tokens) ?></td>
            <td class="small"><?= $run->latency_ms === null ? '' : h(__('{0} ms', $this->Number->format($run->latency_ms))) ?></td>
            <td>
                <span class="badge text-bg-<?= $run->outcome === AiRunsTable::OUTCOME_OK ? 'success' : ($run->outcome === AiRunsTable::OUTCOME_OFF ? 'secondary' : 'warning') ?>">
                    <?= h($outcomes[$run->outcome] ?? $run->outcome) ?>
                </span>
                <?php if ($run->error): ?>
                <div class="small text-muted"><?= h(mb_substr($run->error, 0, 200)) ?></div>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?= $this->element('paging') ?>
