<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\Help\HelpTopics;
use Cake\Event\EventInterface;
use Cake\Http\Exception\NotFoundException;

/**
 * The manual.
 *
 * ## Why this is not under /admin
 *
 * Coaches need it. A coach records attendance and assigns swimmers to lanes, which is exactly the
 * sort of thing a written procedure helps with — and a coach has no admin panel to find it in.
 * Putting help at `/help` and linking it from the user menu means one address for everybody, and
 * the admin sidebar simply links to the same place.
 *
 * What a reader is allowed to open is decided per topic by its audience, not by where the URL
 * lives; see {@see \App\Service\Help\HelpTopics::mayRead()}.
 */
class HelpController extends AppController
{
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);

        // Reading the manual needs an account. Every screen described here needs one, and a page
        // explaining how to run a club's finances is not something to leave open to the internet.
        if (!$this->request->getAttribute('identity')) {
            $event->setResult($this->redirect([
                'plugin' => null, 'controller' => 'Users', 'action' => 'login',
                '?' => ['redirect' => $this->request->getRequestTarget()],
            ]));
            $event->stopPropagation();

            return;
        }

        $this->Authorization->skipAuthorization();
    }

    /** Everything this reader may open, grouped by section. */
    public function index(): void
    {
        $this->set('sections', HelpTopics::forReader(
            $this->request->getAttribute('identity'),
            $this->lang,
        ));
        $this->set('title', __('Help'));
    }

    /**
     * One topic.
     *
     * A topic the reader is not entitled to is **not found** rather than forbidden. Whether this
     * club's finance procedure exists is not something to confirm to somebody who may not read it,
     * and "you are not allowed" on a help page reads as a fault in the application.
     */
    public function view(string $slug): void
    {
        $topic = HelpTopics::find($slug);
        if (
            $topic === null
            || !HelpTopics::mayRead($this->request->getAttribute('identity'), $topic['audience'])
            || !HelpTopics::applies($topic['requires'])
        ) {
            throw new NotFoundException();
        }

        $rendered = HelpTopics::render($slug, $this->lang);
        if ($rendered === null) {
            throw new NotFoundException();
        }

        $this->set('topic', $topic);
        $this->set('rendered', $rendered);
        $this->set('related', $this->related($slug));
        $this->set('title', HelpTopics::title($slug, $this->lang));
    }

    /**
     * The rest of this topic's section, so the end of one page is the way into the next.
     *
     * @return list<array{slug: string, title: string, icon: string}>
     */
    private function related(string $slug): array
    {
        $topic = HelpTopics::find($slug);
        $sections = HelpTopics::forReader($this->request->getAttribute('identity'), $this->lang);

        return array_values(array_filter(
            $sections[$topic['section']] ?? [],
            fn(array $t): bool => $t['slug'] !== $slug,
        ));
    }
}
