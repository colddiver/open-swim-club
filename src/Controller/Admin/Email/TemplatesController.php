<?php
declare(strict_types=1);

namespace App\Controller\Admin\Email;

use App\Controller\AppController;
use App\Model\Entity\EmailTemplate;
use App\Service\Email\EmailTokens;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Http\Response;

class TemplatesController extends AppController
{
    public function index(): void
    {
        $templates = $this->fetchTable('EmailTemplates')
            ->find()
            ->orderBy(['category' => 'ASC', 'name' => 'ASC'])
            ->all();

        $this->set(compact('templates'));
    }

    public function add(): ?Response
    {
        $template = $this->fetchTable('EmailTemplates')->newEmptyEntity();

        if ($this->request->is('post')) {
            $data = $this->request->getData();
            $template = $this->fetchTable('EmailTemplates')->patchEntity($template, $data);
            if ($this->fetchTable('EmailTemplates')->save($template)) {
                $this->Flash->success(__('Template saved.'));
                $this->_warnOfRecipientTokens($template);

                return $this->redirect(['action' => 'edit', $template->id]);
            } else {
                $this->Flash->error(__('Could not save the template. Please check the errors below.'));
            }
        }

        $configuredLocales = $this->viewBuilder()->getVar('configuredLocales') ?? ['en'];
        $this->set(compact('template', 'configuredLocales'));
        $this->set('cmsTokens', $this->_getCmsTokenKeys());

        return null;
    }

    public function edit(int $id): ?Response
    {
        $template = $this->fetchTable('EmailTemplates')
            ->find('translations')
            ->where(['EmailTemplates.id' => $id])
            ->firstOrFail();

        if ($this->request->is(['post', 'put', 'patch'])) {
            $data = $this->request->getData();
            $template = $this->fetchTable('EmailTemplates')->patchEntity($template, $data);
            if ($this->fetchTable('EmailTemplates')->save($template)) {
                $this->Flash->success(__('Template saved.'));
                $this->_warnOfRecipientTokens($template);

                return $this->redirect(['action' => 'edit', $id]);
            } else {
                $this->Flash->error(__('Could not save the template. Please check the errors below.'));
            }
        }

        $configuredLocales = $this->viewBuilder()->getVar('configuredLocales') ?? ['en'];
        $this->set(compact('template', 'configuredLocales'));
        $this->set('cmsTokens', $this->_getCmsTokenKeys());

        return null;
    }

    /** A group email with a token for one person is refused when it is sent: better said here. */
    private function _warnOfRecipientTokens(EntityInterface $template): void
    {
        if (!$template instanceof EmailTemplate || !in_array($template->category, ['group', 'newsletter'], true)) {
            return;
        }
        $texts = [(string)$template->body_html];
        foreach ((array)Configure::read('App.configuredLocales', ['en']) as $locale) {
            $texts[] = $template->subjectForLocale((string)$locale);
            $texts[] = $template->defaultBodyForLocale((string)$locale);
        }
        $tokens = EmailTokens::recipientTokensIn(...$texts);
        if ($tokens !== []) {
            // phpcs:ignore Generic.Files.LineLength.TooLong
            $message = __('An email written from this template will be refused when it is sent: {0} cannot be filled in for each person in a group email. Greet everyone instead.', implode(', ', $tokens));
            $this->Flash->warning($message);
        }
    }

    public function delete(int $id): ?Response
    {
        $this->request->allowMethod('post');
        $template = $this->fetchTable('EmailTemplates')->get($id);
        if ($this->fetchTable('EmailTemplates')->delete($template)) {
            $this->Flash->success(__('Template deleted.'));
        } else {
            $this->Flash->error(__('Could not delete the template.'));
        }

        return $this->redirect(['action' => 'index']);
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    /**
     * Returns sorted list of cms_token keys for the Monaco token-autocomplete panel.
     */
    private function _getCmsTokenKeys(): array
    {
        try {
            return $this->fetchTable('CmsTokens')
                ->find()
                ->select(['token_key'])
                ->orderBy(['token_key' => 'ASC'])
                ->all()
                ->map(fn($t) => $t->token_key)
                ->toArray();
        } catch (\Throwable $e) {
            return [];
        }
    }
}
