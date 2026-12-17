<?php
declare(strict_types=1);

namespace App\Controller\Admin\Email;

use App\Controller\AppController;
use App\Service\Email\EmailEventRegistry;
use App\Service\Email\RecipientResolver;
use Cake\Datasource\EntityInterface;
use Cake\Http\Response;

/**
 * Admin UI for configurable email triggers.
 *
 * Auto-routed under /admin/email/triggers via the Email prefix fallbacks.
 */
class TriggersController extends AppController
{
    public function index(): void
    {
        $triggers = $this->fetchTable('EmailTriggers')
            ->find('translations')
            ->contain(['EmailTemplates'])
            ->orderBy(['EmailTriggers.event_key' => 'ASC', 'EmailTriggers.id' => 'ASC'])
            ->all();

        $eventLabels = [];
        foreach (EmailEventRegistry::all() as $key => $meta) {
            $eventLabels[$key] = $meta['label'];
        }

        $this->set(compact('triggers', 'eventLabels'));
    }

    public function add(): ?Response
    {
        $triggers = $this->fetchTable('EmailTriggers');
        $trigger  = $triggers->newEmptyEntity();

        if ($this->request->is('post')) {
            $data = $this->_withResolvedTemplate($this->request->getData(), $trigger);
            if ($data !== null) {
                $trigger = $this->_patch($trigger, $data);
                if ($triggers->save($trigger)) {
                    $this->_saveExistingTemplateEdits($data);
                    $this->Flash->success(__('Trigger saved.'));

                    return $this->redirect(['action' => 'edit', $trigger->id]);
                }
                $this->Flash->error(__('Could not save the trigger. Please check the errors below.'));
            }
        }

        $this->_setFormVars($trigger);

        return null;
    }

    public function edit(int $id): ?Response
    {
        $triggers = $this->fetchTable('EmailTriggers');
        $trigger  = $triggers->find('translations')
            ->where(['EmailTriggers.id' => $id])
            ->firstOrFail();

        if ($this->request->is(['post', 'put', 'patch'])) {
            $data = $this->_withResolvedTemplate($this->request->getData(), $trigger);
            if ($data !== null) {
                $trigger = $this->_patch($trigger, $data);
                if ($triggers->save($trigger)) {
                    $this->_saveExistingTemplateEdits($data);
                    $this->Flash->success(__('Trigger saved.'));

                    return $this->redirect(['action' => 'edit', $id]);
                }
                $this->Flash->error(__('Could not save the trigger. Please check the errors below.'));
            }
        }

        $this->_setFormVars($trigger);

        return null;
    }

    public function delete(int $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $triggers = $this->fetchTable('EmailTriggers');
        $trigger  = $triggers->get($id);
        if ($triggers->delete($trigger)) {
            $this->Flash->success(__('Trigger deleted.'));
        } else {
            $this->Flash->error(__('Could not delete the trigger.'));
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Flip a trigger's active state from the index switch. Responds with JSON to
     * an AJAX call (no reload); falls back to a flash + redirect otherwise.
     */
    /**
     * Switch every trigger on or off in one go.
     *
     * Useful when working on the site: a restore, an import or a bulk edit can
     * otherwise mail the whole club, and turning a dozen triggers off one at a
     * time -- then remembering exactly which ones had been off to begin with --
     * is how a notification quietly stays disabled for months.
     *
     * Only rows that actually change are written, so the audit columns of
     * triggers already in the wanted state are left alone.
     */
    public function toggleAll(): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $active   = $this->request->getData('active') === '1';
        $triggers = $this->fetchTable('EmailTriggers');
        $others   = $triggers->find()->where(['is_active !=' => $active])->all()
            ->each(fn(EntityInterface $trigger) => $trigger->set('is_active', $active));
        $triggers->saveManyOrFail($others);
        $changed = $others->count();

        if ($changed > 0) {
            $this->Flash->success($active
                ? __n('{0} trigger enabled.', '{0} triggers enabled.', $changed, $changed)
                : __n('{0} trigger disabled.', '{0} triggers disabled.', $changed, $changed));
        } else {
            $this->Flash->info($active
                ? __('Every trigger was already enabled.')
                : __('Every trigger was already disabled.'));
        }

        return $this->redirect(['action' => 'index']);
    }

    public function toggle(int $id): ?\Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $triggers = $this->fetchTable('EmailTriggers');
        $trigger  = $triggers->get($id);
        $trigger->is_active = !$trigger->is_active;
        $ok = (bool)$triggers->save($trigger);

        if ($this->request->is('ajax')) {
            $this->viewBuilder()->setClassName('Json');
            $this->set(['ok' => $ok, 'is_active' => $trigger->is_active]);
            $this->viewBuilder()->setOption('serialize', ['ok', 'is_active']);

            return null;
        }

        if ($ok) {
            $this->Flash->success($trigger->is_active ? __('Trigger enabled.') : __('Trigger disabled.'));
        } else {
            $this->Flash->error(__('Could not update the trigger.'));
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Marshal the posted form into the entity: recipient checkboxes → JSON,
     * blank conditions → null.
     */
    /**
     * If the form asked to create a new template, create it and inject its id.
     * Returns the (possibly augmented) data, or null + a Flash error if the new
     * template couldn't be created (so the caller re-renders the form).
     */
    private function _withResolvedTemplate(array $data, \Cake\Datasource\EntityInterface $trigger): ?array
    {
        if (($data['template_mode'] ?? 'existing') !== 'new') {
            return $data;
        }
        $newId = $this->_createTemplateFromForm((array)($data['new_template'] ?? []));
        if ($newId === null) {
            $this->Flash->error(__('To create a new template, please provide a name plus a subject and body for the primary language.'));

            return null;
        }
        $data['email_template_id'] = $newId;

        return $data;
    }

    /**
     * Create an email_templates row from the inline "new template" fields, reusing
     * the standard branded shell. Returns the new id, or null when the minimum
     * (name + primary-locale subject + body) is missing.
     */
    private function _createTemplateFromForm(array $nt): ?int
    {
        $name = trim((string)($nt['name'] ?? ''));
        if ($name === '') {
            return null;
        }
        $templates = $this->fetchTable('EmailTemplates');
        $locales   = $this->viewBuilder()->getVar('configuredLocales') ?? ['en'];
        $primary   = $locales[0] ?? 'en';

        $subjects = (array)($nt['subject'] ?? []);
        $bodies   = (array)($nt['body'] ?? []);
        if (trim((string)($subjects[$primary] ?? '')) === '' || trim((string)($bodies[$primary] ?? '')) === '') {
            return null;
        }

        // Unique slug from the name.
        $base = trim((string)preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_') ?: 'template';
        $slug = $base;
        $i = 2;
        while ($templates->exists(['slug' => $slug])) {
            $slug = $base . '_' . $i++;
        }

        // Reuse the standard branded shell so the admin only writes subject + body.
        $shellRow = $templates->find()->where(['slug' => 'system_notification'])->first();
        $shell    = $shellRow->body_html ?? '{{body}}';

        $translations = [];
        foreach ($locales as $loc) {
            $translations[$loc] = [
                'subject'      => (string)($subjects[$loc] ?? ''),
                'default_body' => (string)($bodies[$loc] ?? ''),
            ];
        }

        $tpl = $templates->newEntity([
            'slug'          => $slug,
            'name'          => $name,
            'category'      => 'system',
            'body_html'     => $shell,
            'subject'       => $translations[$primary]['subject'],
            'default_body'  => $translations[$primary]['default_body'],
            'is_active'     => true,
            '_translations' => $translations,
        ], ['accessibleFields' => ['*' => true], 'validate' => false]);

        return $templates->save($tpl, ['checkRules' => false]) ? $tpl->id : null;
    }

    /**
     * When an existing template is selected, persist any inline edits the admin
     * made to its subject/body back onto the email_templates row. Guarded so a
     * no-JS submit (empty inline fields) can never wipe the template: edits apply
     * only when the hidden template_id the JS stamped matches the chosen template.
     */
    private function _saveExistingTemplateEdits(array $data): void
    {
        if (($data['template_mode'] ?? 'existing') !== 'existing') {
            return;
        }
        $tplId = (int)($data['email_template_id'] ?? 0);
        $et    = (array)($data['existing_template'] ?? []);
        if ($tplId <= 0 || (int)($et['template_id'] ?? 0) !== $tplId) {
            return;
        }

        $templates = $this->fetchTable('EmailTemplates');
        $tpl = $templates->find('translations')
            ->where(['EmailTemplates.id' => $tplId])
            ->first();
        if ($tpl === null) {
            return;
        }

        $subjects = (array)($et['subject'] ?? []);
        $bodies   = (array)($et['body'] ?? []);
        $locales  = $this->viewBuilder()->getVar('configuredLocales') ?? ['en'];

        $translations = [];
        foreach ($locales as $loc) {
            $translations[$loc] = [
                'subject'      => (string)($subjects[$loc] ?? ''),
                'default_body' => (string)($bodies[$loc] ?? ''),
            ];
        }

        $tpl = $templates->patchEntity($tpl, ['_translations' => $translations], ['validate' => false]);
        $templates->save($tpl, ['checkRules' => false]);
    }

    private function _patch(\Cake\Datasource\EntityInterface $trigger, array $data): \Cake\Datasource\EntityInterface
    {
        $roles = array_values(array_filter((array)($data['recipient_roles'] ?? []), 'is_string'));
        $data['recipient_roles'] = empty($roles) ? null : json_encode($roles);

        // Fixed addresses: free-text (comma/space/semicolon separated) → JSON array.
        $emails = array_values(array_filter(array_map(
            'trim',
            preg_split('/[,;\s]+/', (string)($data['recipient_emails_raw'] ?? '')) ?: []
        )));
        $wrong = array_filter($emails, fn(string $email): bool => !filter_var($email, FILTER_VALIDATE_EMAIL));
        $data['recipient_emails'] = empty($emails) ? null : json_encode($emails);
        unset($data['recipient_emails_raw']);

        $cond = trim((string)($data['conditions'] ?? ''));
        $data['conditions'] = $cond === '' ? null : $cond;

        $trigger = $this->fetchTable('EmailTriggers')->patchEntity($trigger, $data);
        if ($wrong !== []) {
            $trigger->setError('recipient_emails', [
                'email' => __('Not an email address: {0}', implode(', ', $wrong)),
            ]);
        }

        return $trigger;
    }

    private function _setFormVars(\Cake\Datasource\EntityInterface $trigger): void
    {
        $configuredLocales = $this->viewBuilder()->getVar('configuredLocales') ?? ['en'];

        $events = EmailEventRegistry::all();
        $eventOptions = [];
        foreach ($events as $key => $meta) {
            $eventOptions[$key] = $meta['label'];
        }

        $templates = $this->fetchTable('EmailTemplates')
            ->find('list', keyField: 'id', valueField: 'name')
            ->where(['EmailTemplates.is_active' => true])
            ->orderBy(['EmailTemplates.name' => 'ASC'])
            ->toArray();

        // Per-template, per-locale subject + body so the form can show (and edit)
        // the selected existing template's content inline in a rich-text editor.
        $templateContents = [];
        $templateRows = $this->fetchTable('EmailTemplates')
            ->find('translations')
            ->where(['EmailTemplates.is_active' => true])
            ->all();
        foreach ($templateRows as $t) {
            $perLocale = [];
            foreach ($configuredLocales as $loc) {
                $tr = $t->translation($loc);
                $perLocale[$loc] = [
                    'subject' => (string)($tr->subject ?? ''),
                    'body'    => (string)($tr->default_body ?? ''),
                ];
            }
            $templateContents[$t->id] = $perLocale;
        }

        // Season-pinned preview of who the group roles reach right now, so the
        // admin sees exactly who an executives/coaches rule will notify.
        $rolePreviews = (new RecipientResolver())->preview([
            EmailEventRegistry::ROLE_EXECUTIVES,
            EmailEventRegistry::ROLE_COACHES,
            EmailEventRegistry::ROLE_SUPERUSERS,
        ]);

        $selectedRoles = $trigger->isNew() ? [] : (array)$trigger->recipient_roles_list;
        $allRoles      = EmailEventRegistry::roles();

        $this->set(compact(
            'trigger',
            'configuredLocales',
            'events',
            'eventOptions',
            'templates',
            'templateContents',
            'rolePreviews',
            'selectedRoles',
            'allRoles'
        ));
    }
}
