<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Http\Exception\NotFoundException;

class ContentController extends AppController
{
    public function beforeFilter(\Cake\Event\EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->Authorization->skipAuthorization();
    }

    public function view(string $slug): ?\Cake\Http\Response
    {
        // A handful of CMS pages are the body of a fixed route rather than pages in their own
        // right: /about is the About page, and /contact's page is the words above a form this
        // template knows nothing about. Serving them here too would publish the same words at two
        // addresses and, for Contact, show a page with its form missing. Send the reader to the
        // real one, which also keeps any /content/about link that already exists working.
        if (in_array($slug, PagesController::CMS_BACKED, true)) {
            return $this->redirect('/' . $slug, 301);
        }

        $identity    = $this->request->getAttribute('identity');
        $isSuperuser = $identity && (bool)$identity->get('is_superuser');

        $conditions = ['CmsPages.slug' => $slug];
        if (!$isSuperuser) {
            $conditions['CmsPages.status'] = 'published';
        }

        try {
            $cmsPage = $this->fetchTable('CmsPages')
                ->find('translations')
                ->where($conditions)
                ->firstOrFail();
        } catch (\Cake\Datasource\Exception\RecordNotFoundException) {
            throw new NotFoundException(__('Page not found.'));
        }

        $this->set(compact('cmsPage', 'isSuperuser'));
        return null;
    }
}
