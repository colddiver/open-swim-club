<?php
declare(strict_types=1);

namespace App\Controller\Admin\Swim;

use App\Controller\AppController;
use App\Model\Table\SwimAgeGroupsTable;
use Cake\Core\Configure;

class AgeGroupsController extends AppController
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
    protected SwimAgeGroupsTable $SwimAgeGroups;

    public function initialize(): void
    {
        parent::initialize();
        $this->SwimAgeGroups = $this->fetchTable('SwimAgeGroups');
    }

    public function index()
    {
        $isEmpty = $this->SwimAgeGroups->find()->count() === 0;
        $swimAgeGroups = $isEmpty ? [] : $this->paginate(
            $this->SwimAgeGroups->find('translations')->orderBy(['SwimAgeGroups.min_age' => 'ASC'])
        );
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('swimAgeGroups', 'isEmpty', 'configuredLocales'));
    }

    /**
     * Quick-setup wizard: generate a standard set of age groups in one click.
     * Supports two styles: 'youth' (specific per-year definitions) and
     * 'masters' (regular increments starting from a configurable minimum age).
     */
    public function quickSetup(): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $style  = $this->request->getData('style');
        $locales = Configure::read('App.configuredLocales', ['en']);
        $groups = [];

        if ($style === 'youth') {
            // User-defined rows submitted from the dynamic table
            foreach ($this->request->getData('groups') ?? [] as $row) {
                $minAge = isset($row['min_age']) && $row['min_age'] !== '' ? (int)$row['min_age'] : null;
                if ($minAge === null) {
                    continue; // skip blank rows
                }
                $maxAge = isset($row['max_age']) && $row['max_age'] !== '' ? (int)$row['max_age'] : null;
                $translations = [];
                foreach ($locales as $locale) {
                    $translations[$locale] = ['label' => trim($row['labels'][$locale] ?? '')];
                }
                $this->SwimAgeGroups->save($this->SwimAgeGroups->newEntity([
                    'min_age'        => $minAge,
                    'max_age'        => $maxAge,
                    '_translations'  => $translations,
                ]));
            }
        } elseif ($style === 'masters') {
            $startAge    = max(1,  (int)($this->request->getData('start_age')     ?: 18));
            $firstEndAge = max($startAge, (int)($this->request->getData('first_end_age') ?: 24));
            $groupSize   = max(1,  (int)($this->request->getData('group_size')    ?: 5));
            $stopAtAge   = max($firstEndAge + 1, (int)($this->request->getData('stop_at_age') ?: 100));

            // First group (custom width)
            $groups[] = ['min_age' => $startAge, 'max_age' => $firstEndAge, 'label' => "{$startAge}-{$firstEndAge}"];

            // Regular incremental groups until stop_at_age
            $min = $firstEndAge + 1;
            while ($min <= $stopAtAge) {
                $isLast   = ($min >= $stopAtAge);
                $max      = $isLast ? null : $min + $groupSize - 1;
                $groups[] = ['min_age' => $min, 'max_age' => $max, 'label' => $isLast ? "{$min}+" : "{$min}-{$max}"];
                if ($isLast) {
                    break;
                }
                $min += $groupSize;
            }

            foreach ($groups as $data) {
                $label = (string)$data['label'];
                unset($data['label']);
                $translations = [];
                foreach ($locales as $locale) {
                    $translations[$locale] = ['label' => $label];
                }
                $data['_translations'] = $translations;
                $this->SwimAgeGroups->save($this->SwimAgeGroups->newEntity($data));
            }
        } else {
            $this->Flash->error(__('Unknown setup style.'));
            return $this->redirect(['action' => 'index']);
        }

        $this->Flash->success(__('Age groups created. You can rename or adjust them below.'));
        return $this->redirect(['action' => 'index']);
    }

    public function view($id = null)
    {
        $swimAgeGroup = $this->SwimAgeGroups->find('translations')->where(['SwimAgeGroups.id' => $id])->firstOrFail();
        $this->set(compact('swimAgeGroup'));
    }

    public function add()
    {
        $swimAgeGroup = $this->SwimAgeGroups->newEmptyEntity();
        if ($this->request->is('post')) {
            $swimAgeGroup = $this->SwimAgeGroups->patchEntity($swimAgeGroup, $this->request->getData());
            if ($this->SwimAgeGroups->save($swimAgeGroup)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('swimAgeGroup', 'configuredLocales'));
    }

    public function edit($id = null)
    {
        $swimAgeGroup = $this->SwimAgeGroups->find('translations')->where(['SwimAgeGroups.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $swimAgeGroup = $this->SwimAgeGroups->patchEntity($swimAgeGroup, $this->request->getData());
            if ($this->SwimAgeGroups->save($swimAgeGroup)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('swimAgeGroup', 'configuredLocales'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $swimAgeGroup = $this->SwimAgeGroups->get($id);
        if ($this->SwimAgeGroups->delete($swimAgeGroup)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
