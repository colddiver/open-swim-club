<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubNewsArticlesTable;

/**
 * News Controller
 *
 * @property \App\Model\Table\ClubNewsArticlesTable $ClubNewsArticles
 */
class NewsArticlesController extends AppController
{
    /**
     * Tables this controller reaches for, held as properties so its actions can read
     * `$this->Thing` rather than fetching one each time.
     *
     * Declared rather than conjured: PHP 8.2 deprecates creating a property that was never
     * declared, and in debug mode CakePHP renders each deprecation into the page before any header
     * is sent -- which then makes every redirect from the controller fail with "headers already
     * sent". The assignments themselves are unchanged.
     */
    protected ClubNewsArticlesTable $ClubNewsArticles;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubNewsArticles = $this->fetchTable('ClubNewsArticles');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        // Newest first, as the public list does. With no order at all the rows came back
        // by id, which put the club's oldest article — a 2013 note about launching a web
        // site — at the top of the page, where the most recent one is expected. One was
        // deleted that way.
        $news = $this->paginate(
            $this->ClubNewsArticles->find()
                ->contain(['Seasons'])
                ->orderBy(['ClubNewsArticles.created' => 'DESC', 'ClubNewsArticles.id' => 'DESC'])
        );

        $this->set(compact('news'));
    }

    /**
     * View method
     *
     * @param string|null $id News id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $news = $this->ClubNewsArticles->find('translations')->where(['ClubNewsArticles.id' => $id])->contain(['Seasons'])->firstOrFail();

        $this->set('news', $news);
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $news = $this->ClubNewsArticles->newEmptyEntity();
        if ($this->request->is('post')) {
            $news = $this->ClubNewsArticles->patchEntity($news, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $news->created_by = $user_id;
            $news->modified_by = $user_id;
            
            if ($this->ClubNewsArticles->save($news)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
                $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $seasons = $this->ClubNewsArticles->Seasons->find('list', limit: 200);
        
        $this->set(compact('news', 'seasons'));
    }

    /**
     * Edit method
     *
     * @param string|null $id News id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $news = $this->ClubNewsArticles->find('translations')->where(['ClubNewsArticles.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $news = $this->ClubNewsArticles->patchEntity($news, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $news->modified_by = $user_id;
            
            if ($this->ClubNewsArticles->save($news)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $seasons = $this->ClubNewsArticles->Seasons->find('list', limit: 200);
        
        $this->set(compact('news', 'seasons'));
        
        
    }

    /**
     * Delete method
     *
     * @param string|null $id News id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $news = $this->ClubNewsArticles->get($id);
        if ($this->ClubNewsArticles->delete($news)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }

}
