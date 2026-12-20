<?php
declare(strict_types=1);

namespace App\Controller;

use App\Auth\Staff;
use App\Service\ContactFormGuard;
use App\Service\MeetEntries\TestMeets;
use App\Service\RequestThrottle;
use Cake\Core\Configure;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Mailer\Mailer;
use Cake\View\Exception\MissingTemplateException;
use Cake\Log\Log;

/**
 * Static content controller
 *
 * Handles the home page plus the three static public pages:
 *   /privacy  → templates/Pages/privacy.php
 *   /about    → templates/Pages/about.php
 *   /contact  → templates/Pages/contact.php
 *
 * Two of those have a body the club is meant to write, and it comes from a CMS page with the same
 * slug -- so About and Contact are edited at *Admin → Content → Pages*, beside every other page,
 * with the same editor, the same two languages and the same history.
 *
 * They were not always. The body used to come from a token named `page.about` / `page.contact`,
 * and no such token was ever created, so both pages had silently shown a placeholder since the day
 * they were written. Nothing in the admin mentioned the token, or that these pages were waiting for
 * one. The old lookup is still read as a fallback, so an installation that did create the token
 * keeps working.
 *
 * Contact is a page *and* a form. The CMS page supplies the words above the form; the form itself
 * stays in the template, where it belongs.
 *
 * @link https://book.cakephp.org/4/en/controllers/pages-controller.html
 */
class PagesController extends AppController
{
    /**
     * Fixed routes whose body is written by the club, in a CMS page of the same slug.
     *
     * Kept here rather than guessed per template so one list answers both questions: which pages
     * take their words from the CMS, and which slugs `/content/<slug>` should send to their real
     * address instead of serving twice.
     */
    public const CMS_BACKED = ['about', 'contact'];

    /** Templates here that an action of their own fills in, and its address. */
    private const OWN_ACTION = ['coaches' => '/coaches', 'club_records' => '/club-records'];

    /**
     * The club's own words for a fixed page, if they have written any.
     *
     * Draft and missing look the same to a visitor: the template falls back, so a page being
     * written is never half-published. A superuser sees a draft, matching ContentController, so the
     * work can be previewed where it will actually appear.
     *
     * @param string $slug The page slug, which is also the route.
     * @return void
     */
    protected function _loadCmsBody(string $slug): void
    {
        $identity = $this->request->getAttribute('identity');
        $conditions = ['CmsPages.slug' => $slug];
        if (!Staff::isSuperuser($identity)) {
            $conditions['CmsPages.status'] = 'published';
        }

        $this->set('cmsPage', $this->fetchTable('CmsPages')
            ->find('translations')
            ->where($conditions)
            ->first());
    }

    public function display(string ...$path): ?Response
    {
        if (!$path) {
            return $this->redirect('/');
        }
        if (in_array('..', $path, true) || in_array('.', $path, true)) {
            throw new ForbiddenException();
        }

        // Templates are found by either spelling, so the address may have a dash.
        $page = str_replace('-', '_', $path[0]);
        if (isset(self::OWN_ACTION[$page])) {
            return $this->redirect(self::OWN_ACTION[$page], 301);
        }

        match ($page) {
            'home'    => $this->_loadHomeData(),
            'privacy' => $this->_loadPrivacyData(),
            'contact' => $this->_loadContactData(),
            default   => null,
        };

        if (in_array($page, self::CMS_BACKED, true)) {
            $this->_loadCmsBody($page);
        }

        $subpage = $path[1] ?? null;
        $this->set(compact('page', 'subpage'));

        try {
            return $this->render(implode('/', $path));
        } catch (MissingTemplateException $exception) {
            if (Configure::read('debug')) {
                throw $exception;
            }
            throw new NotFoundException();
        }
    }

    // ── Data loaders ──────────────────────────────────────────────────────────

    /**
     * Contact page: the anti-spam token the form must post back, plus anything a
     * rejected submission left behind to repopulate the fields with.
     */
    private function _loadContactData(): void
    {
        $draft = (array)$this->request->getSession()->consume('Contact.draft');

        $this->set('contactDraft', $draft);
        $this->set('contactToken', (new ContactFormGuard())->issueToken($draft !== []));
    }

    private function _loadHomeData(): void
    {
        $newsSeasonId = null;
        try {
            $currentSeason = $this->fetchTable('Seasons')->find('currentSeason')->first();
            if (!empty($currentSeason)) {
                $newsSeasonId = (int)$currentSeason->id;
            }
        } catch (\Exception $e) {
            // Without a season_id, findSeasonNews() falls back to season 1, so this
            // silently changes which articles the home page shows.
            Log::warning('[Pages] could not resolve the current season for home news: ' . $e->getMessage());
        }

        try {
            $news = $this->fetchTable('ClubNewsArticles')
                ->find('seasonNews', season_id: $newsSeasonId, items: 5)
                ->contain(['ModifiedBy'])
                ->orderByDesc('ClubNewsArticles.created')
                ->all();
        } catch (\Exception $e) {
            // This fallback is what hid the findSeasonNews() alias bug: it drops the
            // season filter and the ModifiedBy contain, so the page looked fine
            // while showing the wrong articles. Never let it happen silently again.
            Log::error('[Pages] seasonNews finder failed, falling back to unfiltered news: ' . $e->getMessage());
            $news = $this->fetchTable('ClubNewsArticles')->find()->limit(5)
                ->orderByDesc('ClubNewsArticles.created')
                ->all();
        }
        $this->set('news', $news);

        $practices = $this->fetchTable('SeasonPractices')
            ->find('upcomingPractices')
            ->contain(['ClubCoaches', 'Places'])
            ->all();
        $this->set('practices', $practices);

        $events = $this->fetchTable('ClubEvents')->find()
            ->contain(['ClubEventTypes', 'Places'])
            ->where(['ClubEvents.date >=' => date('Y-m-d')])
            ->orderByAsc('ClubEvents.date')
            ->limit(6)
            ->all();
        $this->set('events', $events);

        try {
            // Drafts included on purpose. A season's meets are known long before
            // anyone has a meet package or a registration form, and a swimmer
            // deciding whether to train for one needs the date now, not in
            // February. They are marked tentative and do not link anywhere,
            // because a draft has no public page to link to.
            $meetsQuery = $this->fetchTable('Meets')->find('translations')
                ->contain(['Places', 'SwimCourses'])
                ->where(['Meets.start_datetime >=' => date('Y-m-d H:i:s')]);
            // A test meet is listed for the executives who register for it, and nobody else.
            if (!TestMeets::onHomePage($this->request->getAttribute('identity'))) {
                $meetsQuery->where(['Meets.is_test' => false]);
            }
            $upcomingMeets = $meetsQuery
                ->orderByAsc('Meets.start_datetime')
                ->limit(10)
                ->all();
        } catch (\Exception) {
            $upcomingMeets = [];
        }
        $this->set('upcomingMeets', $upcomingMeets);
    }

    /**
     * Public coaches roster for the current season (photos + bios).
     */
    public function coaches(): void
    {
        $this->Authorization->skipAuthorization();

        $seasons = $this->fetchTable('Seasons');
        // Prefer the active season, then the one open for registration, then the
        // most recent — so the roster is never empty in the off-season.
        $season = $seasons->find('currentSeason')->first()
            ?? $seasons->find('currentRegistrationSeason')->first()
            ?? $seasons->find('recentSeasons')->first();

        $coaches = [];
        if ($season) {
            $coaches = $this->fetchTable('ClubCoaches')->find('translations')
                ->where(['ClubCoaches.season_id' => $season->id])
                ->contain([
                    'Users',
                    'ClubCoachRoles' => fn($q) => $q->find('translations'),
                ])
                ->orderBy([
                    'ClubCoaches.club_coach_role_id' => 'ASC',
                    'Users.last_name'                => 'ASC',
                    'Users.first_name'               => 'ASC',
                ])
                ->all();
        }

        $this->set(compact('season', 'coaches'));
    }

    public function clubRecords(): void
    {
        $this->Authorization->skipAuthorization();

        /** @var \App\Model\Table\SwimTimeEntriesTable $entries */
        $entries = $this->fetchTable('SwimTimeEntries');
        ['absolute' => $absRecords, 'by_age_group' => $agRecords] = $entries->clubRecords($this->lang);
        $officialDistances = $entries::OFFICIAL_DISTANCES;

        $ageGroups = $this->fetchTable('SwimAgeGroups')->find()
            ->orderBy(['min_age' => 'ASC'])
            ->all()->toList();

        $selectedAgeGroupId = ($this->request->getQuery('age_group_id') !== null && $this->request->getQuery('age_group_id') !== '')
            ? (int)$this->request->getQuery('age_group_id')
            : null;

        if ($selectedAgeGroupId === null) {
            $displayRecords = $absRecords;
        } else {
            $displayRecords = [];
            foreach ($agRecords as $sc => $dists) {
                foreach ($dists as $d => $genders) {
                    foreach ($genders as $g => $courses) {
                        foreach ($courses as $c => $ags) {
                            if (isset($ags[$selectedAgeGroupId])) {
                                $displayRecords[$sc][$d][$g][$c] = $ags[$selectedAgeGroupId];
                            }
                        }
                    }
                }
            }
        }

        $strokeOrder  = ['FR', 'BK', 'BR', 'FL', 'IM'];
        $strokeLabels = [
            'FR' => __('Freestyle'),
            'BK' => __('Backstroke'),
            'BR' => __('Breaststroke'),
            'FL' => __('Butterfly'),
            'IM' => __('Individual Medley'),
        ];

        $this->set(compact(
            'displayRecords', 'officialDistances', 'ageGroups',
            'selectedAgeGroupId', 'strokeOrder', 'strokeLabels'
        ));
    }

    private function _loadPrivacyData(): void
    {
        // Through the table's own finder rather than an inline order: this used
        // to sort by "PrivacyPolicies.id", which is not the alias, so the query
        // threw an unknown-column error on every request -- and the catch turned
        // that into "no privacy policy has been published yet" on a site that has
        // published one. The catch stays for a database that predates the table,
        // but it now says so in the log instead of quietly rewriting the page.
        try {
            $policy = $this->fetchTable('ClubPrivacyPolicies')->find('latest')->first();
        } catch (\Cake\Database\Exception\DatabaseException $e) {
            \Cake\Log\Log::error('[Pages] could not read the privacy policy: ' . $e->getMessage());
            $policy = null;
        }
        $this->set('policy', $policy);
    }

    /**
     * Handle contact form submission. Sends an email to the club's generic
     * address (site_settings key 'club_email') and redirects back to /contact.
     */
    public function submitContact(): Response
    {
        $this->request->allowMethod('post');
        $this->Authorization->skipAuthorization();

        $name    = trim((string)$this->request->getData('name', ''));
        $email   = trim((string)$this->request->getData('email', ''));
        $subject = trim((string)$this->request->getData('subject', ''));
        $message = trim((string)$this->request->getData('message', ''));
        $draft   = compact('name', 'email', 'subject', 'message');

        if (!$name || !$email || !$subject || !$message) {
            $this->Flash->error(__('Please fill in all required fields.'));

            return $this->_backToContact($draft);
        }

        // The form is public and mails the club's generic address, so it is a free
        // relay unless something stands in front of it. See ContactFormGuard for
        // what is checked and why.
        $guard    = new ContactFormGuard();
        $reason   = $guard->inspect($this->request);
        // Behind Nginx Proxy Manager, REMOTE_ADDR is the proxy for everyone; this
        // is the address the rate limiter actually keys on, so log and report it.
        $clientIp = RequestThrottle::resolveClientIp($this->request) ?? 'unknown';

        if ($reason !== null) {
            Log::info(sprintf(
                '[Contact] rejected: %s | ip=%s | email=%s | subject=%s',
                $reason,
                $clientIp,
                $email,
                mb_substr($subject, 0, 120)
            ), ['scope' => ['contact']]);

            if (ContactFormGuard::isSilent($reason)) {
                // Deliberately indistinguishable from success. A bot that learns
                // which check caught it just tunes itself until it slips past.
                $this->Flash->success(__('Your message has been sent. We will be in touch shortly.'));

                return $this->redirect('/contact');
            }

            $this->Flash->error(ContactFormGuard::explain($reason));

            return $this->_backToContact($draft);
        }

        $clubEmail = $this->fetchTable('SiteSettings')
            ->find()
            ->where(['setting_key' => 'club_email'])
            ->first()
            ?->setting_value;

        if (empty($clubEmail)) {
            $this->Flash->error(__('The club contact email has not been configured. Please try again later.'));

            return $this->_backToContact($draft);
        }

        // Club-local wall clock, not the app's UTC default: whoever reads the
        // inbox compares this against their own day.
        $sentAt = (new \DateTimeImmutable('now', $this->fetchTable('SiteSettings')->timezone()))
            ->format('Y-m-d H:i:s T');

        try {
            $mailer = new Mailer('default');
            $mailer->setTo($clubEmail)
                ->setReplyTo($email, $name)
                ->setSubject('[Contact Form] ' . $subject)
                ->deliver(
                    __("Name: {0}\nEmail: {1}\n\n{2}", $name, $email, $message)
                    // Origin of the submission, so abuse that gets through can be
                    // reported and the sender's address blocked upstream.
                    . __("\n\n--\nSent from the website contact form on {0} by {1}.", $sentAt, $clientIp)
                );

            Log::info(sprintf(
                '[Contact] delivered | ip=%s | email=%s | subject=%s',
                $clientIp,
                $email,
                mb_substr($subject, 0, 120)
            ), ['scope' => ['contact']]);

            $this->Flash->success(__('Your message has been sent. We will be in touch shortly.'));
        } catch (\Exception $e) {
            Log::error('[Pages] contact form delivery failed: ' . $e->getMessage());
            $this->Flash->error(__('Your message could not be sent. Please try again later.'));

            return $this->_backToContact($draft);
        }

        return $this->redirect('/contact');
    }

    /**
     * Send a rejected submission back to the form with what was typed, so a real
     * person who trips a check does not lose the message they just wrote.
     *
     * @param array<string, string> $draft The submitted values.
     */
    private function _backToContact(array $draft): Response
    {
        $this->request->getSession()->write('Contact.draft', $draft);

        return $this->redirect('/contact');
    }

    // ── Before filter ─────────────────────────────────────────────────────────

    public function beforeFilter(\Cake\Event\EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->Authorization->skipAuthorization();
    }
}
