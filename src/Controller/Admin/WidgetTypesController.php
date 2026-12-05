<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use Cake\Http\Response;

class WidgetTypesController extends AppController
{
    public function index(): void
    {
        $types = $this->fetchTable('CmsWidgetTypes')->find()
            ->contain(['CmsWidgetTemplates'])
            ->orderBy(['CmsWidgetTypes.name' => 'ASC'])
            ->all()->toList();

        $this->set('widgetTypes', $types);
        $this->set('title', __('Widget Types'));
    }

    public function create(): ?Response
    {
        $table  = $this->fetchTable('CmsWidgetTypes');
        $entity = $table->newEmptyEntity();

        if ($this->request->is('post')) {
            $data   = $this->request->getData();
            $entity = $table->patchEntity($entity, [
                'name'        => $data['name'] ?? '',
                'slug'        => $data['slug'] ?? '',
                'description' => $data['description'] ?? null,
            ]);
            if ($table->save($entity)) {
                $this->Flash->success(__('Widget type created.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('Please correct the errors below.'));
        }

        $this->set('entity', $entity);
        $this->set('title', __('Add Widget Type'));

        return null;
    }

    public function edit(int $id): ?Response
    {
        $table  = $this->fetchTable('CmsWidgetTypes');
        $entity = $table->get($id);

        if ($this->request->is(['post', 'put'])) {
            $data   = $this->request->getData();
            $entity = $table->patchEntity($entity, [
                'name'        => $data['name'] ?? $entity->name,
                'slug'        => $data['slug'] ?? $entity->slug,
                'description' => $data['description'] ?? null,
            ]);
            if ($table->save($entity)) {
                $this->Flash->success(__('Widget type updated.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('Please correct the errors below.'));
        }

        $this->set('entity', $entity);
        $this->set('title', __('Edit Widget Type: {0}', $entity->name));

        return null;
    }

    public function delete(int $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $table  = $this->fetchTable('CmsWidgetTypes');
        $entity = $table->get($id);

        if ($table->delete($entity)) {
            $this->Flash->success(__('Widget type deleted.'));
        } else {
            $this->Flash->error(__('Could not delete the widget type — it may be in use.'));
        }

        return $this->redirect(['action' => 'index']);
    }
}
