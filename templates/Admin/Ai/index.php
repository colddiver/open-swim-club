<?php
/**
 * AI assistance settings: connections, task categories, member data.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $stored site_settings
 * @var \App\Service\Ai\AiSettings $settings
 * @var array<string, array{connection: int|null, model: string|null, timeout: int, max_tokens: int, max_input_chars: int}> $categories
 */
use App\Service\Ai\AiSettings;

$this->assign('title', $title ?? '');
$types = [
    '' => __('Not used'),
    'anthropic' => __('Anthropic'),
    'openai' => __('OpenAI-compatible (OpenAI, OpenRouter, a model run by the club)'),
];
$connectionOptions = ['' => __('Off')];
for ($n = 1; $n <= AiSettings::MAX_CONNECTIONS; $n++) {
    $connectionOptions[(string)$n] = __('Connection {0}', $n);
}
$limitLabels = [
    'timeout' => __('Timeout (seconds)'),
    'max_tokens' => __('Most output tokens'),
    'max_input_chars' => __('Most input characters'),
];
$helpLink = ['prefix' => false, 'plugin' => null, 'controller' => 'Help', 'action' => 'view', 'ai-assistance'];
?>
<div class="d-flex align-items-center gap-2 mb-3">
    <?= $this->Html->link(
        '<i class="bi bi-translate me-1" aria-hidden="true"></i>' . h(__('Translation glossary')),
        ['controller' => 'AiGlossaryTerms', 'action' => 'index'],
        ['class' => 'btn btn-outline-secondary ms-auto', 'escape' => false],
    ) ?>
    <?= $this->Html->link(
        '<i class="bi bi-list-columns me-1" aria-hidden="true"></i>' . h(__('Run log')),
        ['action' => 'runs'],
        ['class' => 'btn btn-outline-secondary', 'escape' => false],
    ) ?>
</div>
<p class="text-muted">
    <?= __('Open Swim Club works the same without AI. When a model is connected, it proposes and a person reviews, changes and saves; nothing it writes is saved or sent on its own.') ?>
    <?= $this->Html->link(__('How AI assistance works'), $helpLink) ?>
</p>
<div class="alert alert-info small">
    <?= __('Set a spending limit on each API key in the provider’s console. Open Swim Club keeps no budget of its own; the run log shows what was used.') ?>
</div>

<?= $this->Form->create(null, ['id' => 'ai-settings']) ?>
<h2 class="h5 mt-4"><?= __('Connections') ?></h2>
<div class="row g-3">
<?php for ($n = 1; $n <= AiSettings::MAX_CONNECTIONS; $n++):
    $hasKey = (string)($stored[AiSettings::keyName($n, 'key')] ?? '') !== '';
    $ready = $settings->connection($n) !== null; ?>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><?= __('Connection {0}', $n) ?></span>
                <?php if ($ready): ?>
                <?= $this->Form->postLink(
                    __('Test'),
                    ['action' => 'test', $n],
                    ['class' => 'btn btn-sm btn-outline-primary ms-auto', 'block' => 'testLinks'],
                ) ?>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if ($ready):
                    $connection = $settings->connection($n);
                    $imageKey = AiSettings::keyName($n, 'reads_images');
                    $tested = $stored[$imageKey] ?? null;
                    if ($tested === null) {
                        $imageNote = __('Not yet tested with a picture: press Test.');
                    } elseif ($tested === '') {
                        $imageNote = __('Did not read the test picture: no alt text or photos of workouts.');
                    } elseif ($connection !== null && $tested === AiSettings::imageSignature($connection, $connection->model)) {
                        $imageNote = __('Reads images: alt text and photos of workouts are offered.');
                    } else {
                        $imageNote = __('Changed since its picture test: press Test again.');
                    } ?>
                <p class="small text-muted"><i class="bi bi-image me-1" aria-hidden="true"></i><?= h($imageNote) ?></p>
                <?php endif; ?>
                <?= $this->Form->control("connections.{$n}.type", [
                    'label' => __('Provider'),
                    'options' => $types,
                    'value' => (string)($stored[AiSettings::keyName($n, 'type')] ?? ''),
                ]) ?>
                <?= $this->Form->control("connections.{$n}.endpoint", [
                    'label' => __('Endpoint'),
                    'value' => (string)($stored[AiSettings::keyName($n, 'endpoint')] ?? ''),
                    'placeholder' => 'https://api.openai.com/v1',
                ]) ?>
                <div class="form-text mt-n2 mb-3"><?= __('Blank for Anthropic. For an OpenAI-compatible service, its base URL, usually ending in /v1.') ?></div>
                <?= $this->Form->control("connections.{$n}.key", [
                    'label' => __('API key'),
                    'type' => 'password',
                    'value' => '',
                    'autocomplete' => 'new-password',
                ]) ?>
                <div class="form-text mt-n2 mb-3"><?= $hasKey ? __('A key is stored. Leave blank to keep it.') : __('Stored encrypted, and never shown again.') ?></div>
                <?php if ($hasKey): ?>
                <?= $this->Form->control("connections.{$n}.clear_key", ['label' => __('Remove the stored key'), 'type' => 'checkbox']) ?>
                <?php endif; ?>
                <?= $this->Form->control("connections.{$n}.model", [
                    'label' => __('Default model'),
                    'value' => (string)($stored[AiSettings::keyName($n, 'model')] ?? ''),
                    'placeholder' => 'claude-opus-5-5',
                ]) ?>
                <div class="form-text mt-n2 mb-3"><?= __('Required for an OpenAI-compatible service. Blank for Anthropic uses claude-opus-5-5.') ?></div>
            </div>
        </div>
    </div>
<?php endfor; ?>
</div>

<h2 class="h5 mt-4"><?= __('Tasks') ?></h2>
<p class="small text-muted"><?= __('Each kind of task uses one connection, or none. Leave the limits blank for the defaults shown.') ?></p>
<div class="table-responsive">
<table class="table align-middle">
    <thead>
        <tr>
            <th scope="col"><?= __('Task') ?></th>
            <th scope="col"><?= __('Connection') ?></th>
            <th scope="col"><?= __('Model for this task') ?></th>
            <?php foreach ($limitLabels as $limitLabel): ?>
            <th scope="col"><?= h($limitLabel) ?></th>
            <?php endforeach; ?>
        </tr>
    </thead>
    <tbody>
    <?php foreach (AiSettings::categoryLabels() as $category => $label):
        $row = $categories[$category];
        $saved = json_decode((string)($stored[AiSettings::categoryKey($category)] ?? ''), true) ?: [];
        $defaults = AiSettings::LIMITS[$category];
        $cell = ['label' => false, 'templates' => ['inputContainer' => '{{content}}']]; ?>
        <tr>
            <th scope="row"><?= h($label) ?></th>
            <td><?= $this->Form->control("categories.{$category}.connection", $cell + [
                'options' => $connectionOptions,
                'value' => (string)($row['connection'] ?? ''),
                'aria-label' => __('Connection for {0}', $label),
                'style' => 'min-width: 10rem',
            ]) ?></td>
            <td><?= $this->Form->control("categories.{$category}.model", $cell + [
                'value' => (string)($saved['model'] ?? ''),
                'aria-label' => __('Model for {0}', $label),
            ]) ?></td>
            <?php foreach ($limitLabels as $limit => $limitLabel): ?>
            <td><?= $this->Form->control("categories.{$category}.{$limit}", $cell + [
                'type' => 'number',
                'min' => 1,
                'value' => (string)($saved[$limit] ?? ''),
                'placeholder' => (string)$defaults[$limit],
                'aria-label' => __('{0} for {1}', $limitLabel, $label),
            ]) ?></td>
            <?php endforeach; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<h2 class="h5 mt-4"><?= __('Member data') ?></h2>
<?= $this->Form->control('send_member_data', [
    'type' => 'checkbox',
    'label' => __('Let the assistant send member data (names, ages, registrations) to the provider'),
    'checked' => $settings->sendsMemberData(),
]) ?>
<div class="form-text mt-n2 mb-3"><?= __('Off unless the club has decided otherwise, under the privacy law that applies to it. Translation, reading documents and writing aids never send member data. A model the club runs itself is the way to have both.') ?></div>

<?= $this->Form->button(__('Save'), ['class' => 'btn btn-primary mt-3']) ?>
<?= $this->Form->end() ?>
<?= $this->fetch('testLinks') ?>
