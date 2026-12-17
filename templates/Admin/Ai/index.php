<?php
/**
 * AI assistance settings: connections, task categories, member data.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $stored site_settings
 * @var \App\Service\Ai\AiSettings $settings
 * @var array<string, array{enabled: bool, connection: int|null, model: string|null, timeout: int, max_tokens: int, max_input_chars: int}> $categories
 */
use App\Service\Ai\AiSettings;

$this->assign('title', $title ?? '');
$types = [
    '' => __('Not used'),
    'anthropic' => __('Anthropic'),
    'openai' => __('OpenAI-compatible (OpenAI, OpenRouter, a model run by the club)'),
];
$connectionOptions = ['' => __('No connection')];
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
        ['class' => 'btn btn-outline-secondary ms-auto', 'escapeTitle' => false],
    ) ?>
    <?= $this->Html->link(
        '<i class="bi bi-list-columns me-1" aria-hidden="true"></i>' . h(__('Run log')),
        ['action' => 'runs'],
        ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false],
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
<div class="card mb-4<?= $settings->isSwitchedOn() ? '' : ' border-warning' ?>">
    <div class="card-body">
        <div class="form-check form-switch fs-5 mb-1">
            <?= $this->Form->checkbox('ai_enabled', [
                'class' => 'form-check-input',
                'role' => 'switch',
                'id' => 'ai-enabled',
                'checked' => $settings->isSwitchedOn(),
            ]) ?>
            <label class="form-check-label fw-semibold" for="ai-enabled"><?= __('AI features are on') ?></label>
        </div>
        <div class="form-text"><?= __('Switch off to stop every AI feature at once, for everyone: its buttons and the assistant disappear, and nothing is sent to a provider. The connections and tasks below are kept for when you switch it back on.') ?></div>
        <?php if (!$settings->isSwitchedOn()): ?>
        <div class="alert alert-warning small mt-3 mb-0"><?= __('AI is switched off: no task runs, whatever is set below.') ?></div>
        <?php endif; ?>
    </div>
</div>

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
                    ['class' => 'btn btn-sm btn-outline-primary ms-auto', 'block' => 'testLinks', 'data-osc-busy' => true],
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
                <?php
                // Anthropic needs no endpoint, so the field shows only for an OpenAI-compatible
                // service, or when one is stored (a proxy in front of Anthropic) so it can be seen
                // and cleared. The script below follows the provider as it is changed.
                $endpoint = (string)($stored[AiSettings::keyName($n, 'endpoint')] ?? '');
                $showEndpoint = $endpoint !== ''
                    || ($stored[AiSettings::keyName($n, 'type')] ?? '') === 'openai';
                ?>
                <div data-ai-endpoint="<?= $n ?>"<?= $showEndpoint ? '' : ' class="d-none"' ?>>
                <?= $this->Form->control("connections.{$n}.endpoint", [
                    'label' => __('Endpoint'),
                    'value' => $endpoint,
                    'placeholder' => 'https://api.openai.com/v1',
                ]) ?>
                <div class="form-text mt-n2 mb-3"><?= __('Blank for Anthropic. For an OpenAI-compatible service, its base URL, usually ending in /v1.') ?></div>
                </div>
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
<p class="small text-muted"><?= __('Switch a kind of task off to hide its buttons without losing its settings. Each one uses one connection, or none. Leave the limits blank for the defaults shown.') ?></p>
<div class="table-responsive">
<table class="table align-middle">
    <thead>
        <tr>
            <th scope="col"><?= __('On') ?></th>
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
            <td>
                <div class="form-check form-switch m-0">
                    <?= $this->Form->checkbox("categories.{$category}.enabled", [
                        'class' => 'form-check-input',
                        'role' => 'switch',
                        'id' => 'ai-task-' . $category,
                        'checked' => $row['enabled'],
                        'aria-label' => __('{0} on', $label),
                    ]) ?>
                </div>
            </td>
            <th scope="row"><label for="ai-task-<?= h($category) ?>" class="form-label m-0"><?= h($label) ?></label></th>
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
<script>
(function () {
    // Show a connection's endpoint only for an OpenAI-compatible service, or while it holds a value.
    document.querySelectorAll('[data-ai-endpoint]').forEach(function (box) {
        var n = box.getAttribute('data-ai-endpoint');
        var type = document.querySelector('select[name="connections[' + n + '][type]"]');
        var input = box.querySelector('input');
        if (!type || !input) {
            return;
        }
        type.addEventListener('change', function () {
            box.classList.toggle('d-none', type.value !== 'openai' && input.value.trim() === '');
        });
    });
})();
</script>
