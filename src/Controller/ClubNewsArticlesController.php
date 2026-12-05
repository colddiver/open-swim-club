<?php
declare(strict_types=1);

namespace App\Controller;

/**
 * Public read-only club news controller.
 */
class ClubNewsArticlesController extends AppController
{
    public function beforeFilter(\Cake\Event\EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->Authorization->skipAuthorization();
    }

    public function index(): void
    {
        $news = $this->fetchTable('ClubNewsArticles')
            ->find()
            ->contain(['Seasons'])
            ->orderByDesc('ClubNewsArticles.created')
            ->limit(50)
            ->all();

        $this->set(compact('news'));
    }

    public function view(int $id): ?\Cake\Http\Response
    {
        try {
            $article = $this->fetchTable('ClubNewsArticles')
                ->find('translations')
                ->where(['ClubNewsArticles.id' => $id])
                ->contain(['Seasons'])
                ->firstOrFail();
        } catch (\Cake\Datasource\Exception\RecordNotFoundException) {
            $this->Flash->error(__('Article not found.'));
            return $this->redirect(['action' => 'index']);
        }

        $this->set(compact('article'));
        return null;
    }
}
