<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiRefusedException;
use App\Service\Ai\AiUnavailableException;
use App\Service\Ai\Task\TranslateFields;
use App\Service\RequestThrottle;
use Cake\Core\Configure;
use Cake\Http\Response;

/**
 * The translate buttons on every form with translation rows (Docs/ai-assistance.md, section 4.1).
 *
 * Under the Admin prefix, so `permissions.php` lets in exactly the people who can open the forms
 * these buttons sit on, and nobody else. It answers JSON and writes nothing: the page fills its
 * own fields, and the form's own Save is what stores them.
 */
class AiTranslationsController extends AppController
{
    /**
     * Translate the fields a form sends, from one of the site's languages into another.
     *
     * POST JSON {from, to, source, fields: {name: {text, type, maxlength}}}
     * → {ok: true, translations: {name: text}} or {ok: false, error}.
     */
    public function fill(): Response
    {
        $this->request->allowMethod('post');
        $refused = $this->refuse();
        if ($refused !== null) {
            return $refused;
        }
        $fields = (array)$this->request->getData('fields');

        return $this->answer(fn(TranslateFields $task, string $from, string $to, ?string $userId, string $source) => [
            'translations' => $task->fill($fields, $from, $to, $userId, $source),
        ]);
    }

    /**
     * Bring one field's translation in step with an edit of its source (section 4.2).
     *
     * POST JSON {from, to, source, field: {old, new, current, type, maxlength}}
     * → {ok: true, translation} or {ok: false, error}.
     */
    public function update(): Response
    {
        $this->request->allowMethod('post');
        $refused = $this->refuse();
        if ($refused !== null) {
            return $refused;
        }
        $field = (array)$this->request->getData('field');
        $field = [
            'old' => (string)($field['old'] ?? ''),
            'new' => (string)($field['new'] ?? ''),
            'current' => (string)($field['current'] ?? ''),
            'type' => (string)($field['type'] ?? 'text'),
            'maxlength' => is_numeric($field['maxlength'] ?? null) ? (int)$field['maxlength'] : null,
        ];
        if (trim(strip_tags($field['new'])) === '' || trim(strip_tags($field['current'])) === '') {
            return $this->error(__('There is nothing to bring up to date.'), 422);
        }

        return $this->answer(fn(TranslateFields $task, string $from, string $to, ?string $userId, string $source) => [
            'translation' => $task->update($field, $from, $to, $userId, $source),
        ]);
    }

    /**
     * Run a translation and turn every way it can fail into a sentence for the page.
     *
     * @param callable(\App\Service\Ai\Task\TranslateFields, string, string, ?string, string): array<string, mixed> $work
     */
    private function answer(callable $work): Response
    {
        $locales = (array)Configure::read('App.configuredLocales', ['en']);
        $from = (string)$this->request->getData('from');
        $to = (string)$this->request->getData('to');
        // Between any two of the site's languages: a person may write in either (section 4).
        if (!in_array($from, $locales, true) || $to === $from || !in_array($to, $locales, true)) {
            return $this->error(__('These languages cannot be translated here.'), 422);
        }
        // Where the request came from, for the run log: the form's path, nothing more.
        $source = (string)preg_replace('#[^A-Za-z0-9/_-]#', '', (string)$this->request->getData('source'));
        $source = substr($source, 0, 64);
        $userId = $this->request->getAttribute('identity')?->get('id');

        $client = AiClient::fromSettings();
        $task = new TranslateFields($client, $this->fetchTable('AiGlossaryTerms'));
        try {
            return $this->json(['ok' => true] + $work($task, $from, $to, $userId, $source));
        } catch (AiRefusedException $e) {
            return $this->error(self::refusal($e), 422);
        } catch (AiUnavailableException) {
            return $this->error(self::noAnswer(), 503);
        }
    }

    /**
     * Refuse before calling anything: AI translation off, or this user pressing too often.
     */
    private function refuse(): ?Response
    {
        if (!AiClient::fromSettings()->isEnabled('translation')) {
            return $this->error(__('AI translation is not connected on this site.'), 503);
        }
        $userId = (string)($this->request->getAttribute('identity')?->get('id') ?? '');
        if (RequestThrottle::forAi()->hit($this->request, $userId)) {
            return $this->error(__('Too many translations in a short time. Wait a few minutes, then try again.'), 429);
        }

        return null;
    }

    /**
     * Why nothing was filled, in words for the person at the form.
     */
    private static function refusal(AiRefusedException $e): string
    {
        if (str_starts_with($e->getMessage(), 'Input too large')) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $message = __('There is too much text to translate in one request. Translate the longest fields one at a time.');

            return $message;
        }
        if ($e->getMessage() === 'Nothing to translate.') {
            return __('There is nothing to translate yet: write the text in one language first.');
        }

        // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
        $message = __('The translation did not pass the checks (it changed a placeholder, a link or the formatting), so nothing was filled. Try again, or translate by hand.');

        return $message;
    }

    private static function noAnswer(): string
    {
        return __('The translation service did not answer. Try again in a moment, or translate by hand.');
    }

    private function error(string $message, int $status): Response
    {
        return $this->json(['ok' => false, 'error' => $message], $status);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function json(array $body, int $status = 200): Response
    {
        return $this->response
            ->withStatus($status)
            ->withType('application/json')
            ->withStringBody((string)json_encode($body, JSON_UNESCAPED_UNICODE));
    }
}
