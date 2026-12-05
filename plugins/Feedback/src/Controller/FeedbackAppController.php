<?php
declare(strict_types=1);

namespace Feedback\Controller;

use App\Controller\AppController as HostAppController;
use Cake\Event\EventInterface;

/**
 * The one place this plugin touches its host application.
 *
 * ## Why this file exists
 *
 * The reusability contract says the plugin never references `App\`. That is the right
 * instinct and, taken literally here, produces worse pages: the host's `AppController` sets the
 * language, the site settings, the navigation, the identity and the page chrome, and a plugin that
 * reproduced all of it would still drift out of step with the app the first time any of that
 * changed.
 *
 * So the coupling is kept, and confined. Every controller in this plugin extends *this* class.
 * Lifting the plugin into another CakePHP application means editing the `use` statement above — or
 * replacing it with `Cake\Controller\Controller` and losing nothing but the host's chrome.
 *
 * ## Which layout
 *
 * Open Swim Club has two: `default`, the public Bootstrap 5 site, and `settings`, the AdminLTE panel with the
 * administration sidebar. The host picks between them on the route prefix, and nothing here is
 * `/admin`-prefixed — see `config/routes.php` in this plugin for why — so every page in the plugin
 * would land on the public layout.
 *
 * That is right for reporting and wrong for triage. Reporting is the same form for everybody and
 * belongs on the site people were already using; triage is an administration screen reached from
 * the admin sidebar, and arriving there to find the sidebar gone reads as having left the panel.
 * So {@see \Feedback\Controller\TriageController} asks for `settings` and the rest do not.
 */
class FeedbackAppController extends HostAppController
{
    /**
     * Breadcrumbs for every page in this plugin.
     *
     * This is the plugin's navigation. Ordinarily it would be the host's job, but the plugin is
     * meant to be self-contained, so it builds its own trail — and, in a host whose layouts render
     * no breadcrumbs of their own as Open Swim Club's do not, the `Feedback.breadcrumbs` element draws it at
     * the top of each of these pages. Nothing else is needed: the trail is where people already
     * look, and it goes back one level at a time.
     *
     * A host whose theme *does* render breadcrumbs from a `$breadcrumbs` view variable gets them
     * for free and can drop the element from these templates.
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);

        if ($this->viewBuilder()->getVar('breadcrumbs') === null) {
            $this->crumbs();
        }
    }

    /**
     * Set the trail: always rooted at Feedback, plus whatever the action adds.
     *
     * The last crumb is where you are and is rendered unlinked by the theme, so an action passes
     * only the steps above it plus its own label.
     *
     * @param list<array{title: string, url?: array}> $extra
     */
    protected function crumbs(array $extra = []): void
    {
        $root = [[
            'title' => __d('feedback', 'Feedback'),
            'url' => ['plugin' => 'Feedback', 'prefix' => false,
                      'controller' => 'Reports', 'action' => 'choose'],
        ]];

        $this->set('breadcrumbs', array_merge($root, $extra));
    }

    /** The triage queue, as a crumb — the step above every triage page. */
    protected function triageCrumb(): array
    {
        return [
            'title' => __d('feedback', 'Triage'),
            'url' => ['plugin' => 'Feedback', 'prefix' => false,
                      'controller' => 'Triage', 'action' => 'index'],
        ];
    }
}
