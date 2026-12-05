<?php
declare(strict_types=1);

namespace Feedback;

use Cake\Console\CommandCollection;
use Cake\Core\BasePlugin;
use Cake\Core\Configure;
use Cake\Core\PluginApplicationInterface;
use Cake\Event\EventManager;
use Cake\Http\MiddlewareQueue;
use Cake\I18n\I18n;
use Cake\I18n\MessagesFileLoader;
use Feedback\Command\FeedbackIngestCommand;
use Feedback\Command\FeedbackNotifyCommand;
use Feedback\Command\FeedbackPurgeCommand;
use Feedback\Error\CrashCapture;
use Feedback\Middleware\PageInspectionMiddleware;

/**
 * Feedback — report a bug, a bad translation, or ask for something, from any page.
 *
 * Self-contained by design: its own tables, routes, translation catalogue and screenshot store.
 * It never references `App\`. Everything host-specific arrives through `Configure`, which is what
 * the defaults below are.
 *
 * See `plugins/Feedback/README.md`, and `config/feedback.php` for what this application sets.
 */
class FeedbackPlugin extends BasePlugin
{
    /**
     * Point the `feedback` domain at this plugin's own catalogue.
     *
     * Without this the domain resolved to the host application's `default` catalogue, and the 225
     * translations shipped here were never read. It looked like it worked, which is the awkward
     * part: a string the plugin and the host both happen to use -- Remove, Save, Breadcrumb --
     * came back translated from the host's file, so French appeared wherever the two catalogues
     * overlapped and silently stopped wherever they did not. Nothing reported a missing
     * translation, because as far as the framework was concerned nothing was missing.
     *
     * Registering the loader per locale removes the guesswork. A plugin that carries its own
     * catalogue should say where it is rather than hope to be found.
     */
    private function loadOwnTranslations(): void
    {
        // The locales this plugin has a catalogue for, read off its own folder. It asked
        // App.configuredLocales, which the host fills in per request, after bootstrap: so it saw
        // only `en` and registered nothing, and French worked by CakePHP's fallback alone.
        $folder = dirname(__DIR__) . DS . 'resources' . DS . 'locales' . DS;

        foreach (glob($folder . '*', GLOB_ONLYDIR) ?: [] as $localeFolder) {
            $locale = basename($localeFolder);
            // The compiled catalogue, which is the one tracked and kept current (CONTRIBUTING.md).
            $extension = is_file($localeFolder . DS . 'feedback.mo') ? 'mo' : 'po';
            I18n::setTranslator(
                'feedback',
                new MessagesFileLoader('feedback', $locale, $extension),
                $locale,
            );
        }
    }

    public function bootstrap(PluginApplicationInterface $app): void
    {
        parent::bootstrap($app);

        $this->loadOwnTranslations();

        Configure::write('Feedback', (array)Configure::read('Feedback') + [
            // Who may triage. Given the identity, returns bool. The default is deliberately the
            // narrowest useful answer: a host that says nothing gets superuser-only rather than
            // an open admin panel.
            'canTriage' => null,

            // What to call a reporter, given the id stored in `user_id`. The plugin has no idea
            // what a user is in the host — the soft reference exists so the host can store
            // whatever it stores. Without this, triage shows the raw id.
            'userName' => null,

            // The reporter's record, given the id stored in `user_id`, for the questions that are
            // asked about a report rather than about whoever is looking at it — the API's
            // `reporter_can_triage` is the one today. Returns whatever `canTriage` above accepts,
            // or null. Without it those questions answer no, which is the safe way to be wrong.
            'userIdentity' => null,

            // Which failures file their own report. The split is by what the failure means, not
            // by status number, because CSRF rejections render as 403 and FormProtection
            // rejections as 400 — see Service/Classifier.php.
            'capture' => [
                'crash' => true,
                'blocked_action' => true,
                // 'all' | 'authenticated' | 'internal_referer' | false.
                // `authenticated` suits a closed network, where every request is staff and a 404
                // with no referer is a real dead end — and stays safe on an internet-facing app,
                // because a scanner has no session.
                'broken_link' => 'authenticated',
                // Observations of a page that rendered but should not look like that — filed
                // by PageInspectionMiddleware's inspectors, for a signed-in reader only.
                'long_list' => true,
                // Filed by the host through SystemReport::file(), with nobody signed in -- a
                // payment provider's webhook is the case it was built for. Never public.
                'payment' => true,
            ],

            // Reading the pages the application serves. False switches it off entirely.
            //   'inspectors' — InspectorInterface classes; LongListInspector when not set.
            //   'longList'   — more options than this in a select or datalist is reported; 0 = off.
            'inspect' => [],

            // The cache that remembers, for an hour, that a reader has already been counted
            // against an observation — so a long list costs one lookup per reader per hour rather
            // than one per page view. Any configured cache name; false to ask the database every time.
            'observationCache' => 'default',

            /*
             * Obvious probes, dropped before they reach the database.
             *
             * `.map` is not a probe. A minified library ships a trailing `sourceMappingURL`
             * comment, and a browser with developer tools open dutifully asks for a source map
             * that was never vendored alongside it. Nobody followed a link, nothing is broken for
             * anybody, and the request arrives only from the machines of the few people who run
             * the club — so it reads as a broken link reported by a real signed-in user, which is
             * exactly the report this plugin is least able to dismiss on its own.
             */
            'denyPaths' => ['wp-', '.env', '.git', 'phpmyadmin', 'xmlrpc', '.aspx', '.map'],

            // Distinct broken-link reports per hour before the capture gives up and says so once.
            'brokenLinkCap' => 50,

            // New auto reports one account can open per hour. The cap above is global and the
            // deduplication is per fingerprint, so neither bounds one signed-in person varying a
            // path. Trusted people are outside it; anonymous requests have no account to count
            // against. See CrashCapture::withinUserCap().
            'autoReportsPerUserPerHour' => 5,

            // New reports the host can file through SystemReport::file() per hour, all classes
            // together. Nobody is signed in to count them against, so this is their only ceiling
            // after the fingerprint. See CrashCapture::withinSystemCap().
            'systemReportsPerHour' => 20,

            // A separate connection for crash writes: the exception may have escaped a transaction
            // that is about to be discarded, and a report written inside it would be rolled away.
            // Null means "use default" — correct until the host defines one.
            'captureConnection' => null,

            // Screenshots. Never under webroot: this app serves any file that exists on disk
            // directly, bypassing the app entirely, and a screenshot is a picture of whatever the
            // reporter had on screen.
            'screenshots' => true,
            'screenshotPath' => null,
            'maxScreenshotBytes' => 5 * 1024 * 1024,

            // Shown beside the form fields. A host with strong domain vocabulary can replace them.
            'examples' => null,

            // Catalogues MsgidResolver searches to turn a reported phrase back into a msgid.
            'catalogues' => null,

            // A Configure key holding the language the reader is on, for a host that decides it
            // somewhere `I18n::getLocale()` cannot see. Null means ask the framework.
            'localeKey' => null,

            // Identifies the build a report came from, so "is this already fixed" is answerable.
            'appVersion' => null,

            /*
             * What to call this application in a notification — `openswimclub`, `another_app`.
             *
             * One bot posting into one chat is expected to serve every application that carries
             * this plugin, so the app has to name itself: it is the first thing on the first line
             * of every message, and the `#appName` hashtag is what makes Telegram's own search
             * able to filter the one thread down to one app.
             *
             * Null means the feature is off, the same as `telegram` below — a message that cannot
             * say where it came from is worse than no message.
             */
            'appName' => null,

            /*
             * Where a new report is announced.
             *
             *   ['enabled' => bool, 'botToken' => ?string, 'chatId' => ?string,
             *    'threadId' => ?string, 'baseUrl' => ?string]
             *
             * Outbound only: a report announces itself the moment it is filed
             * ({@see \Feedback\Service\ReportAnnouncer}), and `bin/cake feedback notify` picks up
             * whatever that could not deliver. `threadId` is the topic of a forum-mode supergroup,
             * optional. `baseUrl` builds the link back into this application, which neither a
             * console run nor a failing request can be relied on to derive.
             *
             * Null — the default — means nothing is sent. The rows are stamped anyway, so turning
             * this on later announces what happens next rather than the whole archive.
             */
            'telegram' => null,

            'submissionsPerHour' => 10,

            // A route that exists to throw, for confirming the capture works on a real deployment.
            // Never on by default.
            'selfTest' => false,
        ]);

        // Every unhandled exception passes through here.
        //
        // `ExceptionTrap::handleException()` dispatches `Exception.beforeRender` before rendering,
        // and `EventManager::listeners()` merges the global manager's listeners into any non-global
        // manager's — so a listener registered here reaches the trap that ErrorHandlerMiddleware
        // builds, with no middleware change and no custom exception renderer.
        //
        // Registered last, after the configuration above, because the listener reads it.
        if (Configure::read('Feedback.capture') !== false) {
            EventManager::instance()->on('Exception.beforeRender', CrashCapture::handle(...));
        }
    }

    /**
     * Reads each page on its way out, for what the inspectors report.
     *
     * Wherever this lands relative to the host's authentication, it learns who was shown the
     * page — see PageInspectionMiddleware, "Who was shown the page".
     */
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        if (Configure::read('Feedback.inspect') !== false) {
            $middlewareQueue->add(new PageInspectionMiddleware());
        }

        return $middlewareQueue;
    }

    public function console(CommandCollection $commands): CommandCollection
    {
        return $commands
            ->add('feedback ingest', FeedbackIngestCommand::class)
            ->add('feedback notify', FeedbackNotifyCommand::class)
            ->add('feedback purge', FeedbackPurgeCommand::class);
    }
}
