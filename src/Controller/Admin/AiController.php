<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Auth\Staff;
use App\Controller\AppController;
use App\Lib\EncryptedSetting;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiSettings;
use App\Service\Ai\AiUnavailableException;
use App\Service\Ai\Connection;
use Cake\Event\EventInterface;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Response;

/**
 * AI assistance: the connections to models, which task category uses which, and the run log.
 *
 * Superusers only, like the database tools: the keys here spend the club's money. Open Swim Club
 * works the same with all of it off (Docs/ai-assistance.md).
 */
class AiController extends AppController
{
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $identity = $this->request->getAttribute('identity');
        if (!Staff::isSuperuser($identity)) {
            throw new ForbiddenException(__('This area is restricted to superadministrators.'));
        }
    }

    /**
     * The settings. A key left blank keeps the one stored; it is never shown back.
     */
    public function index(): ?Response
    {
        $table = $this->fetchTable('SiteSettings');
        $stored = $table->findAsKeyValue();

        if ($this->request->is(['post', 'put'])) {
            $values = [];
            for ($n = 1; $n <= AiSettings::MAX_CONNECTIONS; $n++) {
                $row = (array)$this->request->getData("connections.{$n}");
                $type = (string)($row['type'] ?? '');
                $values[AiSettings::keyName($n, 'type')] = in_array($type, Connection::TYPES, true) ? $type : '';
                $values[AiSettings::keyName($n, 'endpoint')] = trim((string)($row['endpoint'] ?? ''));
                $values[AiSettings::keyName($n, 'model')] = trim((string)($row['model'] ?? ''));
                $key = trim((string)($row['key'] ?? ''));
                if (!empty($row['clear_key'])) {
                    $values[AiSettings::keyName($n, 'key')] = '';
                } elseif ($key !== '') {
                    $values[AiSettings::keyName($n, 'key')] = EncryptedSetting::encrypt($key);
                }
            }
            foreach (AiSettings::CATEGORIES as $category) {
                $row = (array)$this->request->getData("categories.{$category}");
                $connection = (int)($row['connection'] ?? 0);
                $values[AiSettings::categoryKey($category)] = (string)json_encode([
                    'enabled' => !empty($row['enabled']),
                    'connection' => $connection >= 1 && $connection <= AiSettings::MAX_CONNECTIONS ? $connection : null,
                    'model' => trim((string)($row['model'] ?? '')),
                    'timeout' => (int)($row['timeout'] ?? 0) ?: null,
                    'max_tokens' => (int)($row['max_tokens'] ?? 0) ?: null,
                    'max_input_chars' => (int)($row['max_input_chars'] ?? 0) ?: null,
                ]);
            }
            $values[AiSettings::MEMBER_DATA] = $this->request->getData('send_member_data') ? '1' : '0';
            $values[AiSettings::SWITCH] = $this->request->getData('ai_enabled') ? '1' : '0';

            $saved = true;
            foreach ($values as $key => $value) {
                $setting = $table->find()->where(['setting_key' => $key])->first()
                    ?? $table->newEntity(['setting_key' => $key]);
                $setting->set('setting_value', $value);
                $saved = $table->save($setting) !== false && $saved;
            }
            if ($saved) {
                $this->Flash->success(__('AI settings saved. Use Test to check each connection.'));
            } else {
                $this->Flash->error(__('Some AI settings could not be saved.'));
            }

            return $this->redirect(['action' => 'index']);
        }

        $settings = new AiSettings($stored);
        $categories = [];
        foreach (AiSettings::CATEGORIES as $category) {
            $categories[$category] = $settings->category($category);
        }
        $this->set([
            'stored' => $stored,
            'settings' => $settings,
            'categories' => $categories,
            'title' => __('AI assistance'),
        ]);

        return null;
    }

    /**
     * Send one connection a one-line request and say what answered.
     */
    public function test(int $n): ?Response
    {
        $this->request->allowMethod('post');
        $client = AiClient::fromSettings();
        if ($client->settings()->connection($n) === null) {
            $this->Flash->error(__('Connection {0} is not set up: choose a provider, then save.', $n));

            return $this->redirect(['action' => 'index']);
        }
        try {
            $userId = $this->request->getAttribute('identity')?->get('id');
            $answer = $client->test($n, $userId);
            $this->Flash->success(__(
                'Connection {0} works: {1} answered “{2}”.',
                $n,
                $answer->model,
                mb_substr(trim($answer->text), 0, 40),
            ));
            // Then whether it reads pictures, recorded against what was tested (AiSettings).
            /** @var \App\Service\Ai\Connection $connection Checked above. */
            $connection = $client->settings()->connection($n);
            $reads = $client->testImages($n, $userId);
            $this->recordImages($n, $reads ? AiSettings::imageSignature($connection, $connection->model) : '');
            if ($reads) {
                $this->Flash->success(__('It reads images, so alt text and photos of workouts are offered.'));
            } else {
                // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                $this->Flash->warning(__('It did not read a test picture, so alt text and photos of workouts are not offered on it.'));
            }
        } catch (AiUnavailableException $e) {
            $this->Flash->error(__(
                'Connection {0} did not answer: {1}',
                $n,
                mb_substr(AiClient::describe($e->getPrevious() ?? $e), 0, 300),
            ));
        }

        return $this->redirect(['action' => 'index']);
    }

    private function recordImages(int $n, string $signature): void
    {
        $table = $this->fetchTable('SiteSettings');
        $key = AiSettings::keyName($n, 'reads_images');
        $setting = $table->find()->where(['setting_key' => $key])->first()
            ?? $table->newEntity(['setting_key' => $key]);
        $setting->set('setting_value', $signature);
        $table->save($setting);
    }

    /**
     * The run log: one row per call, failures included, with totals by category.
     */
    public function runs(): void
    {
        $runs = $this->fetchTable('AiRuns');
        $query = $runs->find()->contain(['Users'])->orderBy(['AiRuns.id' => 'DESC']);
        $this->set([
            'runs' => $this->paginate($query, ['limit' => 50]),
            'totals' => $runs->find('totals')->all()->toList(),
            'title' => __('AI run log'),
        ]);
    }
}
