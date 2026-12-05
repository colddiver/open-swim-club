<?php
/**
 * What the reporter's browser recorded on the page: its console, and the requests that failed, were
 * slow or were still waiting.
 *
 * Closed by default — it is the developer's half of the report — and laid out the way DevTools
 * lays it out, so it reads the way the reporter would have seen it there. The agent brief carries
 * the same thing; both come from `Feedback\Service\BrowserLog`.
 *
 * @var \App\View\AppView $this
 * @var \Feedback\Model\Entity\FeedbackReport $report
 */
use Feedback\Service\BrowserLog;

$log = BrowserLog::decode($report->browser_log);
if ($log === null) {
    return;
}
$rows = BrowserLog::requestRows($log);
?>
<h2 class="h5 mt-4"><?= __d('feedback', 'What the browser recorded') ?></h2>
<details class="mb-3">
    <summary>
        <?= __d('feedback', '{0} messages, {1} requests', count($log['entries']), count($rows)) ?>
        <span class="small text-muted">
            &middot; <code><?= h($log['page']) ?></code>
        </span>
    </summary>

    <?php if ($log['nav'] !== null): ?>
        <p class="small text-muted mt-2">
            <?= __d(
                'feedback',
                'Page timings: first byte {0} ms, ready {1} ms, loaded {2} ms. Recorded {3} s after the page opened.',
                $log['nav']['ttfb'],
                $log['nav']['domReady'],
                $log['nav']['load'],
                \Cake\I18n\Number::precision($log['age'] / 1000, 1),
            ) ?>
        </p>
    <?php endif; ?>

    <?php if ($log['entries'] !== []): ?>
        <pre class="small mt-2" style="max-height:30em;overflow:auto;"><?= h(BrowserLog::consoleText($log)) ?></pre>
    <?php else: ?>
        <p class="small"><?= __d('feedback', 'No errors or warnings were recorded.') ?></p>
    <?php endif; ?>

    <?php if ($rows !== []): ?>
        <table class="table table-sm small">
            <caption class="small"><?= __d('feedback', 'Requests that failed, took a second or more, or were still waiting') ?></caption>
            <thead>
                <tr>
                    <th scope="col"><?= __d('feedback', 'State') ?></th>
                    <th scope="col"><?= __d('feedback', 'Request') ?></th>
                    <th scope="col"><?= __d('feedback', 'Status') ?></th>
                    <th scope="col"><?= __d('feedback', 'Started') ?></th>
                    <th scope="col"><?= __d('feedback', 'Took') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?= h([
                            'done' => __d('feedback', 'Answered'),
                            'failed' => __d('feedback', 'Failed'),
                            'pending' => __d('feedback', 'Still waiting'),
                        ][$row['state']] ?? $row['state']) ?></td>
                        <td><code style="word-break:break-all;"><?= h($row['request']) ?></code></td>
                        <td><?= h($row['status']) ?></td>
                        <td><?= h($row['started']) ?></td>
                        <td><?= h($row['took']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</details>
