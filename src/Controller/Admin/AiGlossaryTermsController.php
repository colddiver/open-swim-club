<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Model\Entity\AiGlossaryTerm;
use App\Model\Table\AiGlossaryTermsTable;
use Cake\Core\Configure;
use Cake\Http\Response;

/**
 * The translation glossary (Docs/ai-assistance.md, section 4.3): the club's own terms in each
 * language, sent with every translation request that contains them.
 *
 * Open to everyone who can use the translate buttons, not only to the superusers who connect the
 * model: knowing that a meet is a « compétition » here is club knowledge, not configuration.
 */
class AiGlossaryTermsController extends AppController
{
    /**
     * Declared rather than conjured: PHP 8.2 deprecates creating a property that was never
     * declared (see the other admin controllers).
     */
    protected AiGlossaryTermsTable $AiGlossaryTerms;

    public function initialize(): void
    {
        parent::initialize();
        $this->AiGlossaryTerms = $this->fetchTable('AiGlossaryTerms');
    }

    public function index(): void
    {
        $terms = $this->AiGlossaryTerms->allWithTranslations();
        $reference = (string)(Configure::read('App.configuredLocales', ['en'])[0] ?? 'en');
        // By the term in the reference language: a glossary is read alphabetically.
        usort($terms, fn(AiGlossaryTerm $a, AiGlossaryTerm $b): int => strcasecmp(
            (string)$a->translation($reference)->get('term'),
            (string)$b->translation($reference)->get('term'),
        ));
        $this->set([
            'terms' => $terms,
            'configuredLocales' => Configure::read('App.configuredLocales', ['en']),
        ]);
    }

    public function add(): ?Response
    {
        return $this->form($this->AiGlossaryTerms->newEmptyEntity());
    }

    public function edit(int $id): ?Response
    {
        return $this->form($this->AiGlossaryTerms->getWithTranslations($id));
    }

    public function delete(int $id): Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $term = $this->AiGlossaryTerms->get($id);
        if ($this->AiGlossaryTerms->delete($term)) {
            $this->Flash->success(__('The term was deleted.'));
        } else {
            $this->Flash->error(__('The term could not be deleted.'));
        }

        return $this->redirect(['action' => 'index']);
    }

    private function form(AiGlossaryTerm $term): ?Response
    {
        $locales = (array)Configure::read('App.configuredLocales', ['en']);
        if ($this->request->is(['post', 'put', 'patch'])) {
            $term = $this->AiGlossaryTerms->patchEntity($term, $this->request->getData());
            // A term is a pair: the wording in every language, or the model learns nothing.
            $missing = array_filter(
                $locales,
                fn(string $l): bool => trim((string)$this->request->getData("_translations.{$l}.term")) === '',
            );
            if ($missing !== []) {
                $this->Flash->error(__('Give the term in every language.'));
            } elseif ($this->AiGlossaryTerms->save($term)) {
                $this->Flash->success(__('The term was saved.'));

                return $this->redirect(['action' => 'index']);
            } else {
                $this->Flash->error(__('The term could not be saved. Please try again.'));
            }
        }
        $this->set(['term' => $term, 'configuredLocales' => $locales]);
        $this->viewBuilder()->setTemplate('form');

        return null;
    }
}
