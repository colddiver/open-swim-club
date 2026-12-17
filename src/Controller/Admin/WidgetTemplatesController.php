<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Controller\CodeEditorTrait;
use Cake\Http\Response;
use Cake\Routing\Router;

class WidgetTemplatesController extends AppController
{
    use CodeEditorTrait;

    public function index(): void
    {
        $templates = $this->fetchTable('CmsWidgetTemplates')->find()
            ->contain(['CmsWidgetTypes'])
            ->orderBy(['CmsWidgetTypes.name' => 'ASC', 'CmsWidgetTemplates.name' => 'ASC'])
            ->all()->toList();

        $this->set('templates', $templates);
        $this->set('title', __('Widget Templates'));
    }

    public function create(): ?Response
    {
        $table     = $this->fetchTable('CmsWidgetTemplates');
        $types     = $this->fetchTable('CmsWidgetTypes')->find()->orderBy(['name' => 'ASC'])->all()->toList();
        $entity    = $table->newEmptyEntity();

        if ($this->request->is('post')) {
            $data = $this->request->getData();
            $entity = $table->patchEntity($entity, [
                'cms_widget_type_id' => (int)($data['cms_widget_type_id'] ?? 0),
                'name'               => $data['name'] ?? '',
                'description'        => $data['description'] ?? null,
                'template_html'      => $this->_codeToStore((string)($data['template_html'] ?? ''), ''),
                'is_system'          => false,
            ], ['accessibleFields' => ['*' => true]]);
            if ($table->save($entity)) {
                $this->Flash->success(__('Template created.'));

                return $this->redirect(['action' => 'edit', $entity->id]);
            }
            $this->Flash->error(__('Please correct the errors below.'));
        }

        $this->set('entity', $entity);
        $this->set('widgetTypes', $types);
        $this->set('title', __('Add Widget Template'));

        return null;
    }

    public function edit(int $id): ?Response
    {
        $table     = $this->fetchTable('CmsWidgetTemplates');
        $types     = $this->fetchTable('CmsWidgetTypes')->find()->orderBy(['name' => 'ASC'])->all()->toList();
        $entity    = $table->get($id, contain: ['CmsWidgetTypes']);
        $monacoBasePath = Router::url('/monaco-editor/min/vs');

        if ($this->request->is(['post', 'put'])) {
            $data = $this->request->getData();
            $entity = $table->patchEntity($entity, [
                'cms_widget_type_id' => (int)($data['cms_widget_type_id'] ?? $entity->cms_widget_type_id),
                'name'               => $data['name'] ?? $entity->name,
                'description'        => $data['description'] ?? null,
                'template_html'      => $this->_codeToStore(
                    (string)($data['template_html'] ?? $entity->template_html),
                    (string)$entity->template_html,
                ),
            ], ['accessibleFields' => ['*' => true]]);
            if ($table->save($entity)) {
                $this->Flash->success(__('Template saved.'));

                return $this->redirect(['action' => 'edit', $entity->id]);
            }
            $this->Flash->error(__('Could not save template.'));
        }

        $this->set('entity', $entity);
        $this->set('widgetTypes', $types);
        $this->set('monacoBasePath', $monacoBasePath);
        $this->set('title', __('Edit Template: {0}', $entity->name));

        return null;
    }

    public function delete(int $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $table  = $this->fetchTable('CmsWidgetTemplates');
        $entity = $table->get($id);

        if ($entity->is_system ?? false) {
            $this->Flash->error(__('System templates cannot be deleted.'));
        } elseif ($table->delete($entity)) {
            $this->Flash->success(__('Template deleted.'));
        } else {
            $this->Flash->error(__('Could not delete the template.'));
        }

        return $this->redirect(['action' => 'index']);
    }
}
