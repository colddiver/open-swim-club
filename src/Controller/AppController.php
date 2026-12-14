<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\Cms\MenuTree;
use App\Service\Cms\SiteTokens;
use App\Controller\Admin\ImpersonateController;
use App\Lib\EncryptedSetting;
use App\Service\Ai\AiSettings;
use App\Service\Ai\Assistant\Assistant;
use App\Service\AuditTrail;
use App\Service\RefundService;
use App\Service\RequestThrottle;
use App\Service\StripeHealth;
use App\Service\StripeService;
use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Database\Expression\QueryExpression;
use Cake\Event\EventInterface;
use Cake\Http\Response;
use Cake\I18n\DateTime;
use Cake\I18n\I18n;
use Cake\Log\Log;
use Cake\Mailer\MailerAwareTrait;
use Cake\Routing\Router;
use Exception;

/**
 * Application Controller
 *
 * Bootstraps language detection, auth identity exposure, site settings,
 * and season data for every request.
 *
 * @property \Authorization\Controller\Component\AuthorizationComponent $Authorization
 */
class AppController extends Controller
{
    use MailerAwareTrait;

    /**
     * How long a session may live from sign-in, however active (audit finding F11). Twelve hours
     * covers the longest real working day and a swim meet that runs into the evening, and still
     * closes a screen left signed in overnight.
     */
    private const SESSION_MAX_LIFETIME = 12 * 3600;

    public string $lang = 'en';
    public bool $isAdmin = false;

    public function initialize(): void
    {
        parent::initialize();

        $this->loadComponent('Flash');
        $this->loadComponent('Authorization.Authorization');

        // Detect admin panel via route prefix (set by CakePHP prefix routing).
        // Prefix is 'Admin', 'Admin/Club', 'Admin/Season', etc. for all admin routes.
        $prefix  = $this->request->getParam('prefix') ?? '';
        $isAdmin = str_starts_with($prefix, 'Admin');
        $this->isAdmin = $isAdmin;

        if ($isAdmin) {
            $this->viewBuilder()->setLayout('settings');
        }
        // Public routes use templates/layout/default.php (Bootstrap 5 club layout)

        // ── Language / locale detection ────────────────────────────────────────
        $session          = $this->request->getSession();
        $configuredLocales = ['en']; // fallback before site_settings loaded
        $langParam        = $this->request->getQuery('lang');
        if ($langParam !== null) {
            // Validate against configured locales (loaded below) — accept for now,
            // will be re-validated once site_settings are available.
            $session->write('App.lang', $langParam);
        }
        $this->lang = $session->read('App.lang') ?? 'en';

        // ── Publish GlobalAuth for WhoDidIt behavior ───────────────────────────
        $identity = $this->request->getAttribute('identity');
        if ($identity) {
            Configure::write('GlobalAuth', [
                'id'         => $identity->get('id'),
                'first_name' => $identity->get('first_name'),
                'last_name'  => $identity->get('last_name'),
            ]);
        }

        // ── Who the change history credits for this request ───────────────────
        // The address is the one behind the proxy, as for the rate limits. When an
        // administrator is signed in as somebody else, the row names both of them.
        $name = $identity
            ? trim((string)$identity->get('first_name') . ' ' . (string)$identity->get('last_name'))
                ?: (string)$identity->get('username')
            : null;
        AuditTrail::actor([
            'user_id' => $identity?->get('id'),
            'user_name' => $name,
            'ip' => RequestThrottle::resolveClientIp($this->request),
            'url' => $this->request->getRequestTarget(),
            'impersonated_by' => $session->read('Impersonation.real_user_id'),
        ]);

        // ── Load site settings, strings, and media ────────────────────────────
        $siteSettings     = [];
        $siteStringMap    = ['en' => [], 'fr' => []];
        $footerLinks      = [];
        $themeBlockMap    = [];
        $configuredLocales = ['en'];
        try {
            $siteSettings = $this->fetchTable('SiteSettings')->findAsKeyValue();

            // Configured locales (set in setup wizard; default ['en','fr'])
            $rawLocales = $siteSettings['locales'] ?? '["en","fr"]';
            $decoded    = json_decode($rawLocales, true);
            if (is_array($decoded) && count($decoded) > 0) {
                $configuredLocales = $decoded;
            }

            // Re-validate the current lang against configured locales
            if (!in_array($this->lang, $configuredLocales, true)) {
                $this->lang = $configuredLocales[0];
                $session->write('App.lang', $this->lang);
            }

            // Apply the logged-in user's preferred_language, but only to *seed* a session that
            // has not chosen one. It used to override on every request that carried no ?lang=,
            // which meant a language switch lasted exactly one page: the identity in the session
            // is a snapshot taken at login, so the next click read the old preference and wrote it
            // straight back over the choice just made.
            //
            // A preference is a default for a new session. A switch is a decision about this one,
            // and it wins until the person decides otherwise.
            if ($langParam === null && $identity && $session->read('App.lang') === null) {
                $preferred = $identity->get('preferred_language');
                if ($preferred && in_array($preferred, $configuredLocales, true)) {
                    $this->lang = $preferred;
                    $session->write('App.lang', $this->lang);
                }
            }

            // Set the locale the moment the language is settled, not later: it
            // used to be established a hundred lines further down, after the
            // widget token map had already formatted its dates — so a season
            // widget announced itself in French with "September 6, 2026".
            I18n::setLocale($this->lang);

            // A member switching language is stating a preference, so record it.
            // Until now the choice lived only in the session: every one of the
            // club's accounts had preferred_language null, so every email fell
            // back to the site default and a member who registered in French was
            // written to in English. Email is sent long after the session is
            // gone -- an admin applying a rebate has no idea what language the
            // member reads -- so the switch has to leave something behind.
            if ($langParam !== null && $identity && in_array($this->lang, $configuredLocales, true)) {
                $this->_rememberPreferredLanguage($identity, $this->lang);
            }

            // Load all locales in a single query via TranslateBehavior's eager-load finder
            $siteStrings = $this->fetchTable('CmsTokens')->find('translations')->all();
            foreach ($siteStrings as $s) {
                $allTrans = $s->get('_translations') ?? [];
                $enVal    = $allTrans['en']->value ?? $s->value ?? '';
                foreach ($configuredLocales as $loc) {
                    $siteStringMap[$loc][$s->token_key] =
                        $allTrans[$loc]->value ?? $enVal;
                }
                // Always keep 'en' as a universal fallback even if not in configuredLocales
                if (!isset($siteStringMap['en'][$s->token_key])) {
                    $siteStringMap['en'][$s->token_key] = $enVal;
                }
            }

            $mediaItems = $this->fetchTable('CmsMediaItems')->find('translations')->all();
            foreach ($mediaItems as $m) {
                $allTrans = $m->get('_translations') ?? [];
                foreach ($configuredLocales as $loc) {
                    $name = $allTrans[$loc]->name ?? $allTrans['en']->name ?? null;
                    if ($name !== null && $name !== '') {
                        $siteStringMap[$loc]['img.' . $name] = $m->file_path;
                    }
                }
            }

            // Footer links stored as JSON in site_settings key 'footer_links'
            $raw = $siteSettings['footer_links'] ?? null;
            if ($raw) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $footerLinks = $decoded;
                }
            }

            // Set default currency for Number::currency() formatting
            $currency = $siteSettings['currency'] ?? 'CAD';
            \Cake\I18n\Number::setDefaultCurrency($currency);

            // Add dynamic tokens not stored in the DB
            foreach ($configuredLocales as $loc) {
                $siteStringMap[$loc]['site.year'] = date('Y');
            }

            // Resolve theme blocks for the current locale. Twice, as widgets are, so a value may
            // name another ("© {{site.year}} {{site.name}}" is one copyright line, typed once);
            // and with `{{menu.<handle>}}` rendered from the menu, which is how the footer shows
            // the footer menu's links in the reader's language.
            $themeBlocks = $this->fetchTable('CmsThemeBlocks')->find()->all();
            $menuTree    = new MenuTree();
            foreach ($themeBlocks as $block) {
                $html     = (string)($block->block_html ?? $block->default_html ?? '');
                $tokenMap = ($siteStringMap[$this->lang] ?? $siteStringMap['en'] ?? [])
                    + $menuTree->tokensIn($html);
                $themeBlockMap[$block->block_name] = SiteTokens::expand($html, $tokenMap);
            }
        } catch (Exception $e) {
            // Tables not yet created — first-run wizard will handle
        }

        // Belt and braces: the call above sits inside that try, so on a first run
        // where site_settings does not exist yet it never happens. Everything
        // below formats dates and reads translations, so the locale has to be set
        // by here regardless.
        I18n::setLocale($this->lang);

        // ── Load and resolve active widgets (public pages only) ───────────────
        $activeWidgets = [];
        if (!$isAdmin) {
            try {
                /*
                 * Hide group-order jumbotrons once their order deadline has passed.
                 *
                 * `deadline` is wall-clock -- what somebody typed, in the club's timezone -- so it
                 * is compared with a PHP DateTime in PHP's default timezone, which is the club's,
                 * as the store's own open-order checks do. SQL NOW() is UTC on this connection
                 * and took every banner down three or four hours early.
                 */
                $closedOrder = $this->fetchTable('StoreGroupOrders')->subquery()
                    ->select(['one' => 1])
                    ->where(fn(QueryExpression $exp) => $exp
                        ->equalFields('StoreGroupOrders.id', 'CmsWidgets.store_group_order_id')
                        ->lte('StoreGroupOrders.deadline', new DateTime(), 'datetime'));
                $widgets = $this->fetchTable('CmsWidgets')
                    ->find()
                    ->where(['is_active' => true])
                    ->where(fn(QueryExpression $exp) => $exp->or([
                        'CmsWidgets.store_group_order_id IS' => null,
                        $exp->notExists($closedOrder),
                    ]))
                    // A banner for a test meet is shown to nobody (TestMeets).
                    ->where(fn(QueryExpression $exp) => $exp->or([
                        'CmsWidgets.meet_id IS' => null,
                        $exp->notExists($this->fetchTable('Meets')->subquery()
                            ->select(['one' => 1])
                            ->where(fn(QueryExpression $e) => $e
                                ->equalFields('Meets.id', 'CmsWidgets.meet_id')
                                ->eq('Meets.is_test', true, 'boolean'))),
                    ]))
                    ->orderBy(['sort_order' => 'ASC'])
                    ->all();

                $widgetList = $widgets->toList();

                // A widget label, taken from its CMS token when one exists.
                $labelToken = function (string $key, string $fallback) use ($siteStringMap): string {
                    $value = $siteStringMap[$this->lang][$key] ?? $siteStringMap['en'][$key] ?? '';

                    return trim($value) !== '' ? $value : $fallback;
                };

                // Pre-load any meets linked to widgets (one query, avoids N+1)
                $meetTokenMaps = [];
                $meetIds = array_unique(array_filter(array_map(fn($w) => $w->meet_id, $widgetList)));
                if (!empty($meetIds)) {
                    $lang = $this->lang;
                    $meets = $this->fetchTable('Meets')
                        ->find('translations')
                        ->where(['Meets.id IN' => $meetIds])
                        ->all();
                    foreach ($meets as $meet) {
                        $allTrans   = $meet->get('_translations') ?? [];
                        $locTrans   = $allTrans[$lang] ?? $allTrans['en'] ?? null;
                        $enTrans    = $allTrans['en'] ?? null;
                        $name       = $locTrans->name        ?? $enTrans->name        ?? $meet->name        ?? '';
                        $desc       = $locTrans->description ?? $enTrans->description ?? $meet->description ?? '';
                        $startDate  = $meet->start_datetime  ? $meet->start_datetime->i18nFormat(\IntlDateFormatter::LONG)  : '';
                        $endDate    = $meet->end_datetime    ? $meet->end_datetime->i18nFormat(\IntlDateFormatter::LONG)    : '';
                        // Date plus a short time, in the club's timezone. LONG on a
                        // datetime rendered "June 1, 2026 at 12:00:00 AM UTC" —
                        // seconds nobody needs and a timezone the club does not
                        // swim in.
                        $deadline   = $meet->registration_deadline
                            ? $meet->registration_deadline->i18nFormat(
                                [\IntlDateFormatter::LONG, \IntlDateFormatter::SHORT],
                                $this->fetchTable('SiteSettings')->timezone()
                            )
                            : '';
                        $meetTokenMaps[$meet->id] = [
                            'meet.name'                  => $name,
                            'meet.description'           => $desc,
                            'meet.start_date'            => $startDate,
                            'meet.end_date'              => $endDate,
                            'meet.registration_deadline' => $deadline,
                            'meet.register_url'          => '/meets/register/' . $meet->id,
                            'meet.volunteer_url'         => '/meets/volunteer/' . $meet->id,
                            // Wording comes from cms_tokens so it can be reworded
                            // in the admin, like the season widget's. These were
                            // an inline English/French ternary: not editable, and
                            // silently English for any third locale. The literals
                            // stay only as the fallback for an install whose token
                            // rows are not in place yet.
                            'meet.register_by_label'     => $labelToken('meet.register_by_label', $lang === 'fr' ? 'Inscription avant le :' : 'Register by:'),
                            'meet.register_label'        => $labelToken('meet.register_label', $lang === 'fr' ? "S'inscrire (nageur)" : 'Register as Swimmer'),
                            'meet.volunteer_label'       => $labelToken('meet.volunteer_label', $lang === 'fr' ? 'Bénévole' : 'Volunteer'),
                        ];
                    }
                }

                // Pre-load any seasons linked to widgets
                $seasonTokenMaps = [];
                $seasonIds = array_unique(array_filter(array_map(fn($w) => $w->season_id, $widgetList)));
                if (!empty($seasonIds)) {
                    $lang = $this->lang;
                    $seasons = $this->fetchTable('Seasons')
                        ->find('translations')
                        ->where(['Seasons.id IN' => $seasonIds])
                        ->all();
                    foreach ($seasons as $season) {
                        $allTrans  = $season->get('_translations') ?? [];
                        $locTrans  = $allTrans[$lang] ?? $allTrans['en'] ?? null;
                        $enTrans   = $allTrans['en'] ?? null;
                        $name      = $locTrans->name        ?? $enTrans->name        ?? $season->name        ?? '';
                        $desc      = $locTrans->description ?? $enTrans->description ?? $season->description ?? '';
                        $startDate = $season->start_date ? $season->start_date->i18nFormat(\IntlDateFormatter::LONG) : '';
                        $endDate   = $season->end_date   ? $season->end_date->i18nFormat(\IntlDateFormatter::LONG)   : '';
                        $seasonTokenMaps[$season->id] = [
                            'season.name'         => $name,
                            'season.description'  => $desc,
                            'season.start_date'   => $startDate,
                            'season.end_date'     => $endDate,
                            'season.register_url' => '/seasons/register/' . $season->id,
                        ];
                    }
                }

                $validPositions = ['top', 'main-top', 'sidebar-top', 'sidebar-bottom'];
                $widgetZones    = array_fill_keys($validPositions, []);

                $baseTokenMap = $siteStringMap[$this->lang] ?? $siteStringMap['en'] ?? [];
                foreach ($widgets as $widget) {
                    $html = $widget->html_content ?? '';
                    if (!$html) continue;
                    $tokenMap = $baseTokenMap;
                    if (!empty($widget->meet_id) && isset($meetTokenMaps[$widget->meet_id])) {
                        $tokenMap = array_merge($tokenMap, $meetTokenMaps[$widget->meet_id]);
                    }
                    if (!empty($widget->season_id) && isset($seasonTokenMaps[$widget->season_id])) {
                        $tokenMap = array_merge($tokenMap, $seasonTokenMaps[$widget->season_id]);
                    }
                    // Two passes, so a token's own text may reference another —
                    // "Season {{season.name}} is now open" is one editable
                    // sentence with the name in the right place for the language,
                    // rather than three fragments glued together in an order that
                    // only works in English. Bounded at two: enough for a token to
                    // name a value, not enough to loop.
                    $expand = function (string $subject) use ($tokenMap): string {
                        return (string)preg_replace_callback(
                            '/\{\{([^}]+)\}\}/',
                            fn(array $m): string => $tokenMap[trim($m[1])] ?? $m[0],
                            $subject
                        );
                    };
                    $html = $expand($expand($html));
                    $pos = in_array($widget->position, $validPositions, true) ? $widget->position : 'top';
                    $widgetZones[$pos][] = $html;
                    $activeWidgets[]     = $html; // kept for backwards compat
                }
            } catch (Exception $e) {
                // Widgets table not yet created
            }
        }

        // ── Publish globally-needed config values ─────────────────────────────
        // Configured locales used by HereGeocoding plugin for multi-language saves.
        Configure::write('App.configuredLocales', $configuredLocales);
        // HERE API key — loaded from site_settings so it can be changed via admin UI. Stored
        // encrypted now (audit finding F15); a value still in clear from before the switch has no
        // enc: prefix and decrypt() hands it straight back, so this reads both.
        Configure::write(
            'Geocoding.here.apikey',
            EncryptedSetting::decrypt((string)($siteSettings['here_api_key'] ?? '')) ?? '',
        );
        // Age group policy: 'dec31' (age on Dec 31 of current year) or 'registration_date' (age today).
        Configure::write('App.ageGroupPolicy', $siteSettings['age_group_policy'] ?? 'dec31');
        // Full base URL override — corrects the URL when the app runs behind a reverse proxy.
        // bootstrap.php derives the base URL from HTTP_HOST which resolves to the internal
        // host (e.g. localhost:8080) rather than the public domain.  Setting full_base_url
        // in site_settings lets us override that at request time.
        if (!empty($siteSettings['full_base_url'])) {
            \Cake\Routing\Router::fullBaseUrl(rtrim($siteSettings['full_base_url'], '/'));
        }

        // Encrypted settings helper — decrypts values stored with the enc: prefix.
        // Accepts a by-ref error flag so callers can show setting-specific messages.
        $decrypt = static function (string $raw, bool &$errorFlag): string {
            $value = EncryptedSetting::decrypt($raw);
            if ($value === null) {
                $errorFlag = true;

                return '';
            }

            return $value;
        };

        // Stripe keys
        $stripeKeyError = false;
        Configure::write('Stripe.publishableKey', $siteSettings['stripe_publishable_key'] ?? '');
        Configure::write('Stripe.secretKey',      $decrypt($siteSettings['stripe_secret_key']      ?? '', $stripeKeyError));
        Configure::write('Stripe.webhookSecret',  $decrypt($siteSettings['stripe_webhook_secret']  ?? '', $stripeKeyError));

        if ($stripeKeyError && $isAdmin) {
            $this->_configWarning(
                __('The Stripe secret or webhook key could not be decrypted — online payments are disabled. Please re-enter the keys in <a href="/admin/settings/site-settings">Site Settings → Stripe</a>.')
            );
        }

        if ($isAdmin && !$stripeKeyError) {
            $this->_warnAboutWebhook();
        }

        // ── Dynamic SMTP transport from site settings ─────────────────────────
        // When smtp_host is configured in the DB, it overrides the file-based
        // (app_local.php / .env) transport so no restart is needed after a change.
        if (!empty($siteSettings['smtp_host'])) {
            $smtpError    = false;
            $smtpUsername = $decrypt($siteSettings['smtp_username'] ?? '', $smtpError);
            $smtpPassword = $decrypt($siteSettings['smtp_password'] ?? '', $smtpError);

            // Treat empty credentials as a configuration error: a blank username
            // causes CakePHP to skip SMTP AUTH entirely, which causes servers to
            // reject the relay with "access denied".  This typically happens when
            // the credentials were previously saved as plain-text (before encryption
            // was enforced) and were later overwritten with blank values.
            $smtpCredsBlank = ($smtpUsername === '' || $smtpPassword === '');

            if ($smtpError || $smtpCredsBlank) {
                if ($isAdmin) {
                    $this->_configWarning(
                        __('SMTP credentials are missing or could not be decrypted. Please re-enter the username and password in <a href="/admin/site-settings">Site Settings → Email</a>.')
                    );
                }
                // Do not override the transport — fall back to the .env / app_local.php config.
            } else {
                try {
                    \Cake\Mailer\TransportFactory::drop('default');
                } catch (\Throwable $e) {
                    // Already dropped or not configured — safe to ignore
                }

                \Cake\Mailer\TransportFactory::setConfig('default', [
                    'className' => 'Smtp',
                    'host'      => $siteSettings['smtp_host'],
                    'port'      => (int)($siteSettings['smtp_port'] ?? 587),
                    'tls'       => (bool)($siteSettings['smtp_tls'] ?? true),
                    'username'  => $smtpUsername,
                    'password'  => $smtpPassword,
                ]);
            }
        }

        // Publish from-address for BroadcastMailer and other mailers.
        Configure::write('App.emailFrom', [
            'email' => $siteSettings['smtp_from_email'] ?? ($siteSettings['club_email'] ?? ''),
            'name'  => $siteSettings['smtp_from_name']  ?? ($siteSettings['name']       ?? ''),
        ]);
        // Make site settings available to BroadcastMailer token resolution.
        Configure::write('App.siteSettings', $siteSettings);

        // ── Load main navigation menu (public only) ───────────────────────────
        $mainNavItems = [];
        if (!$isAdmin) {
            try {
                $mainNavItems = (new MenuTree())->items(MenuTree::MAIN_HANDLE);
            } catch (Exception $e) {
                // Tables not yet created — fall through to empty array
            }
        }

        // True while a superuser is signed in as somebody else. Set here rather than read from
        // the session in the layouts: a layout importing a controller to reach a constant is the
        // wrong way round, and both layouts plus the banner element need the same answer.
        $this->set(
            'isImpersonating',
            (bool)$session->read(ImpersonateController::REAL_USER_KEY),
        );
        $this->set('lang', $this->lang);
        $this->set('mainNavItems', $mainNavItems);
        $this->set('activeWidgets', $activeWidgets);
        $this->set('widgetZones', $widgetZones ?? []);
        $this->set('configuredLocales', $configuredLocales);
        $this->set('siteSettings', $siteSettings);
        $this->set('siteStringMap', $siteStringMap);
        // The club's own favicon, from the {{img.favicon}} media token, or null when it has not
        // set one. Null rather than a default: the element needs to tell the two apart, because a
        // club that has set an icon must not also be advertising the shipped one (see there).
        $brandMap = (($siteStringMap[$this->lang] ?? []) + ($siteStringMap['en'] ?? []));
        $favicon = trim((string)($brandMap['img.favicon'] ?? ''));
        $this->set('faviconUrl', $favicon !== '' ? $favicon : null);
        $this->set('footerLinks', $footerLinks);
        $this->set('themeBlockMap', $themeBlockMap);
        $this->set('isAdmin', $isAdmin);
        $this->set('identity', $identity);

        if ($isAdmin) {
            $this->set('adminController', $this->request->getParam('controller'));
            $this->set('adminAction', $this->request->getParam('action'));
        }

        // Whether to offer the manual in the user menu and the admin sidebar. Asked as "is there
        // anything here for you" rather than "are you an administrator", because a coach has topics
        // of their own and no admin panel to find them in -- see App\Service\Help\HelpTopics.
        $this->set('helpTopicsAvailable', (bool)\App\Service\Help\HelpTopics::forReader($identity, $this->lang));

        // ── Season info ────────────────────────────────────────────────────────
        try {
            $seasonsTable = $this->fetchTable('Seasons');
            $this->set('currentRegistrationSeason', $seasonsTable->find('currentRegistrationSeason')->first());
            $this->set('currentSeason', $seasonsTable->find('currentSeason')->first());
            $this->set('seasons', $seasonsTable->find('recentSeasons')->all());
        } catch (Exception $e) {
            $this->set('currentRegistrationSeason', null);
            $this->set('currentSeason', null);
            $this->set('seasons', []);
        }
    }

    // ── Shared store refund helpers ────────────────────────────────────────────

    /**
     * How the club says it is handing a refund back, when the provider cannot do it.
     *
     * Read from the submitted form. Null when nothing was chosen, which keeps the old behaviour for
     * any screen that has not been given the choice yet: a card refund still goes to the provider
     * and nothing else is refundable without saying how.
     */
    protected function _refundMethodChoice(): ?string
    {
        $method = (string)$this->request->getData('refund_method');

        return in_array($method, RefundService::MANUAL_METHODS, true) ? $method : null;
    }

    /**
     * Refund part of a meet swimmer registration's payment, and record it.
     *
     * The PI ID is stored on `meet_swimmer_registrations.provider_payment_reference`.
     * Retrieves the charge from the PI, calls createRefund(), then writes the
     * refund to the ledger.
     *
     * That last step is the point. This used to move real money through Stripe
     * and write nothing at all, so a buyer could be refunded while every screen
     * in the app still showed them as having paid in full -- the payment history,
     * the amount-paid arithmetic, the season's books and the refund notice all
     * missed it, and the only trace was a line in the log.
     *
     * Returns the provider's refund id (e.g. 're_xxx') when the provider issued it, the string
     * 'manual' when the club is handing the money back itself, or null on failure. Callers should
     * abort and show an error only on null — nothing has been persisted in that case.
     *
     * @param string $registrationId UUID of the meet_swimmer_registration row.
     * @param float  $amountDollars  Amount in dollars (e.g. 29.99).
     * @param array<int, array{model: string, foreign_key: string, amount: float}> $items
     *        What is being refunded, mirroring the payment_items the original
     *        charge created. Defaults to the registration itself.
     * @param string|null $label What to call it in the refund email.
     * @param string|null $manualMethod How the club is paying it back when the provider cannot:
     *        one of RefundService::MANUAL_METHODS. Without it, a payment the provider cannot
     *        return fails rather than going unrecorded.
     */
    protected function _issueStripeRefundForRegistration(
        string $registrationId,
        float $amountDollars,
        array $items = [],
        ?string $label = null,
        ?string $manualMethod = null
    ): ?string {
        if ($amountDollars <= 0) {
            return null;
        }

        /*
         * Not every meet place is paid for by card.
         *
         * This used to be able to do exactly one thing -- ask Stripe -- and returned null for
         * everything else, which the callers read as "the refund failed, abandon the cancellation".
         * So a registration paid by cheque or cash could not be cancelled at all: the screen said
         * the refund could not be issued, and the swimmer stayed registered for a meet they had
         * withdrawn from.
         *
         * When the club is handing the money back itself, there is nothing to ask and nothing can
         * fail. The refund is recorded against the chosen method and the cancellation proceeds.
         */
        $stripe = new StripeService();

        $reg = $this->fetchTable('MeetSwimmerRegistrations')
            ->find()
            ->select(['provider_payment_reference'])
            ->where(['id' => $registrationId])
            ->first();

        $intentId = $reg?->provider_payment_reference ?? null;

        $canAskStripe = $stripe->isConfigured()
            && $intentId
            && !in_array((string)$intentId, ['', 'offline', 'manual', 'legacy'], true);

        if (!$canAskStripe) {
            if (!in_array((string)$manualMethod, RefundService::MANUAL_METHODS, true)) {
                Log::warning(sprintf(
                    '[StoreRefund] Registration %s cannot be refunded through the provider (%s) and no '
                        . 'method was given for returning it by hand.',
                    $registrationId,
                    $stripe->isConfigured() ? 'no usable payment reference' : 'provider not configured',
                ));

                return null;
            }

            $this->_recordRegistrationRefund(
                $registrationId,
                $amountDollars,
                'manual',
                (string)$intentId,
                $items,
                $label,
                (string)$manualMethod,
            );

            // A reference the caller can treat as success. No provider issued it, so there is no
            // provider reference to give back.
            return 'manual';
        }

        try {
            $intent   = $stripe->retrievePaymentIntent($intentId);
            $chargeId = is_string($intent->latest_charge)
                ? $intent->latest_charge
                : ($intent->latest_charge?->id ?? null);

            if (!$chargeId) {
                Log::warning('[StoreRefund] No charge found for PaymentIntent ' . $intentId);
                return null;
            }

            $refund = $stripe->createRefund(
                $chargeId,
                (int)round($amountDollars * 100),
                'requested_by_customer'
            );
            Log::info('[StoreRefund] Issued refund ' . $refund->id . ' of $' . number_format($amountDollars, 2) . ' for registration ' . $registrationId);

            $this->_recordRegistrationRefund(
                $registrationId,
                $amountDollars,
                $refund->id,
                $intentId,
                $items,
                $label
            );

            return $refund->id;
        } catch (Exception $e) {
            Log::error('[StoreRefund] Stripe refund failed for registration ' . $registrationId . ': ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Write a registration refund to the ledger.
     *
     * Separate from the Stripe call so a bookkeeping failure can never be
     * mistaken for a refund that did not happen: by the time this runs the money
     * has already left, and the caller has been told it succeeded. Anything that
     * goes wrong here is logged loudly for reconciling rather than thrown.
     *
     * @param array<int, array{model: string, foreign_key: string, amount: float}> $items
     */
    private function _recordRegistrationRefund(
        string $registrationId,
        float $amountDollars,
        string $stripeRefundId,
        string $intentId,
        array $items,
        ?string $label,
        string $method = 'stripe'
    ): void {
        try {
            $payments = $this->fetchTable('Payments');

            // The charge this refund comes out of, so the ledger can say how much
            // of that payment is left. The meet flow files the intent id; the
            // webhook may since have replaced it with the charge id.
            // Not narrowed to Stripe any more: the payment being reversed may have come in as
            // cash or a cheque, and a refund that points at nothing leaves the ledger unable to
            // say how much of that payment is left.
            $original = $intentId === '' ? null : $payments->find()
                ->where([
                    'Payments.direction'               => 'inbound',
                    'Payments.provider_transaction_id' => $intentId,
                ])
                ->orderBy(['Payments.created' => 'DESC'])
                ->first();

            $swimmer = $this->fetchTable('MeetSwimmerRegistrations')->unhydratedFind()
                ->innerJoinWith('MeetSwimmers')
                ->where(['MeetSwimmerRegistrations.id' => $registrationId])
                ->select(['uid' => 'MeetSwimmers.user_id'])
                ->first();
            // A guest swimmer has no user account, so this can legitimately be null.
            $userId = $original?->user_id ?? ($swimmer['uid'] ?? null);

            // Nothing itemised: the refund is against the registration as a whole.
            if (empty($items)) {
                $items = [[
                    'model'       => 'MeetSwimmerRegistrations',
                    'foreign_key' => $registrationId,
                    'amount'      => $amountDollars,
                ]];
            }

            (new \App\Service\PaymentLedgerService())->refund([
                'userId'                => $userId,
                'amount'                => $amountDollars,
                'method'                => $method,
                'status'                => 'succeeded',
                'providerTransactionId' => $stripeRefundId,
                'refundedPaymentId'     => $original?->id,
                'refundReasonId'        => $this->fetchTable('PaymentRefundReasons')->idForCode('requested_by_customer'),
                'actorId'               => $this->request->getAttribute('identity')?->id ?? $userId,
                'subjectLabel'          => $label ?? __('your meet order'),
                'items'                 => $items,
                'notes'                 => $method === 'stripe'
                    ? __('Store item cancelled and refunded by an administrator.')
                    : __('Store item cancelled; refund paid by the club and recorded by an administrator.'),
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf(
                '[StoreRefund] Refund %s of $%s for registration %s was issued but could NOT be recorded: %s',
                $stripeRefundId,
                number_format($amountDollars, 2),
                $registrationId,
                $e->getMessage()
            ));
        }
    }

    /**
     * Compute the refund amount in dollars for a store product variant × quantity.
     * Uses variant.price if set, falls back to product.base_price, then 0.0.
     *
     * @param \App\Model\Entity\StoreProductVariant $variant
     */
    protected function _variantRefundAmount(object $variant, int $quantity = 1): float
    {
        $unitPrice = null;
        if (isset($variant->price)) {
            $unitPrice = (float)$variant->price;
        } elseif (isset($variant->store_product)) {
            $unitPrice = (float)($variant->store_product->base_price ?? 0);
        }
        return $unitPrice !== null ? round($unitPrice * $quantity, 2) : 0.0;
    }

    /**
     * Warn an administrator when the payment provider has no way to tell this site anything.
     *
     * Keys alone are not enough. Refunds raised in the provider's dashboard, processing fees that
     * settle seconds after the payment, refunds the bank later rejects -- all of them reach the
     * books through the webhook or not at all, and every one of those failures is silent. A club
     * can run for months looking fine and be quietly wrong about how much money it has.
     *
     * Cached for an hour because this asks the provider over the network and it runs on every
     * admin page. The check is cheap to be wrong about for an hour and expensive to repeat.
     */
    private function _warnAboutWebhook(): void
    {
        if (!(new StripeService())->isConfigured()) {
            return;
        }

        $health = (new StripeHealth())->check();

        // A key the provider refuses is the loudest of these: nothing can be paid until it is fixed,
        // and the settings page is the only place that would otherwise say so.
        if (in_array($health['key']['problem'], ['invalid', 'restricted'], true)) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $this->_configWarning(__('The payment provider is rejecting this site’s secret key, so no card payment can go through. Check it in <a href="/admin/settings/site-settings">Site Settings → Payments</a>.'));

            return;
        }

        $webhook = $health['webhook'];
        if (!$webhook['reachable']) {
            // Could not ask. Not the same as misconfigured, and not worth nagging about.
            return;
        }
        if ($webhook['endpoint'] !== null && $webhook['missing'] === []) {
            return;
        }

        $this->_configWarning($webhook['endpoint'] === null
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            ? __('The payment provider has no webhook pointing at this site, so refunds and processing fees will not reach the books. Set it up in <a href="/admin/settings/site-settings">Site Settings → Payments</a>.')
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            : __('The payment provider’s webhook is missing {0} event(s) this site needs, so some refunds and fees will not reach the books. Fix it in <a href="/admin/settings/site-settings">Site Settings → Payments</a>.', count($webhook['missing'])));
    }

    /**
     * Queue a configuration warning for administrators, at most once.
     *
     * beforeFilter runs on every request, and a single page is many requests:
     * the profile fetches seven fragments, each of which re-ran this and pushed
     * another identical message onto the session's flash queue, so the next full
     * render showed the same warning six or seven times over. Fragment responses
     * never render flash messages anyway, so they queue nothing; anything else
     * queues only if the same text is not already waiting.
     *
     * @param string $message Already-translated message; may contain a link.
     */
    private function _configWarning(string $message): void
    {
        if ($this->request->is('ajax')) {
            return;
        }
        foreach ((array)$this->request->getSession()->read('Flash.flash') as $queued) {
            if (is_array($queued) && ($queued['message'] ?? null) === $message) {
                return;
            }
        }

        $this->Flash->error($message, ['escape' => false]);
    }

    /**
     * Where to go after saving or deleting: back where the link came from.
     *
     * The season manager sends a ?redirect when it links out to the ordinary
     * admin screens, because those screens belong to their own index and that is
     * not where somebody working on a season wants to land. Local paths only --
     * the value arrives in the query string, so it must not be able to point at
     * another site.
     *
     * @param array<string, mixed>|string $default Used when nothing was supplied.
     * @return array<string, mixed>|string
     */
    protected function _safeRedirect(array|string $default): array|string
    {
        return $this->_localPath((string)$this->request->getQuery('redirect')) ?? $default;
    }

    /**
     * A path from a request, if it is one this site can safely send somebody to.
     *
     * Anything that came from the browser -- a query string, a hidden field -- can name any host
     * on the internet, so it is checked before it is used rather than passed to _safeRedirect() as
     * its *default*, which is a way of not checking it that reads like checking it.
     */
    protected function _localPath(?string $path): ?string
    {
        $path = trim((string)$path);
        $isLocal = $path !== ''
            && str_starts_with($path, '/')
            && !str_starts_with($path, '//')
            && !str_contains($path, '\\');

        return $isLocal ? $path : null;
    }

    /**
     * Redirect to the `back` query parameter when it is a local path, otherwise to `$default`.
     *
     * For a form that can be opened from somewhere other than its own index -- the season
     * manager's Roles and Awards tabs open the committee and award forms -- so saving returns the
     * person to the screen they came from. The form posts to its own request target, so the
     * parameter survives the POST.
     *
     * @param array<string, mixed>|string $default
     */
    protected function _redirectBack(array|string $default): Response
    {
        return $this->redirect($this->_localPath((string)$this->request->getQuery('back')) ?? $default);
    }

    /**
     * How recently a superuser must have re-authenticated to run a destructive tool (finding F12).
     */
    protected const STEP_UP_WINDOW = 300;

    /**
     * Whether the caller re-entered their password (and second factor) recently enough.
     */
    protected function _hasRecentStepUp(): bool
    {
        return time() - (int)$this->request->getSession()->read('stepUpAt') <= self::STEP_UP_WINDOW;
    }

    /**
     * Require a recent re-authentication before an irreversible action (audit finding F12).
     *
     * Running SQL, restoring a backup, resetting the site, downloading the database, signing in as
     * someone else and granting superuser are each one click away from a superuser session that is,
     * on its own, a password and a cookie. This asks the person to prove it is still them within the
     * last few minutes -- a "sudo" moment -- before any of those. When they have not, it sends them
     * to the step-up screen and remembers where they were headed so they land back there.
     *
     * @param string $returnUrl Where to return after a successful step-up (a local path).
     * @return bool True when a recent step-up is on file and the action may proceed.
     */
    protected function _requireStepUp(EventInterface $event, string $returnUrl): bool
    {
        if ($this->_hasRecentStepUp()) {
            return true;
        }

        $this->request->getSession()->write('stepUpReturn', $returnUrl);
        $event->setResult($this->redirect([
            'prefix' => false, 'plugin' => false, 'controller' => 'Users', 'action' => 'stepUp',
        ]));
        $event->stopPropagation();

        return false;
    }

    /**
     * The account's current session stamp, read straight from the database (audit finding F18).
     *
     * A single indexed lookup of one column per authenticated request -- cheap, and it has to be
     * the live value rather than the frozen copy in the session identity for the check to mean
     * anything.
     */
    protected function _currentSessionEpoch(string $userId): int
    {
        $row = $this->fetchTable('Users')->unhydratedFind()
            ->select(['session_epoch'])
            ->where(['id' => $userId])
            ->first();

        return (int)($row['session_epoch'] ?? 0);
    }

    /**
     * Move an account's session stamp on, signing out every other session it has (audit finding
     * F18). Called after a password change. The session that made the change -- if it is this
     * user's -- is re-stamped to the new value so it stays signed in; a change made from a reset
     * link has no session to keep.
     */
    protected function _invalidateOtherSessions(string $userId): void
    {
        $epoch = time();
        $this->fetchTable('Users')->updateQuery()
            ->set(['session_epoch' => $epoch])
            ->where(['id' => $userId])
            ->execute();

        if ((string)$this->request->getAttribute('identity')?->getIdentifier() === $userId) {
            $this->request->getSession()->write('sessionEpoch', $epoch);
        }
    }

    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);

        if ($this->request->getParam('controller') === 'Setup') {
            return;
        }

        // First-run detection: if site_settings is empty — or the tables don't
        // exist yet (fresh/wiped DB throws on describe) — send the visitor to the
        // setup wizard. Setting the result on the event (and halting) short-circuits
        // the request BEFORE the action runs, so we never query missing tables.
        // A bare $this->redirect() here would not stop the action (beforeFilter is
        // typed void), which let the homepage hit a missing table on a wiped DB.
        try {
            $needsSetup = $this->fetchTable('SiteSettings')->find()->count() === 0;
        } catch (Exception $e) {
            $needsSetup = true;
        }
        if ($needsSetup) {
            $event->setResult(
                $this->redirect(['controller' => 'Setup', 'action' => 'index', 'plugin' => false])
            );
            $event->stopPropagation();

            return;
        }

        $identity    = $this->request->getAttribute('identity');

        // Absolute session ceiling (audit finding F11). Session.timeout signs out an idle tab;
        // this signs out one left open and in use for too long -- a shared machine at the pool
        // that never goes idle because a browser extension pings it, a public library computer.
        // The stamp is set on the first authenticated request of a session, which also covers a
        // session silently restored from a remember-me cookie (that path raises no login event).
        // A remembered device re-signs itself in afterward, which is intended: the ceiling is
        // about walking away from a machine that is not yours, not about your own phone.
        if ($identity !== null && $this->request->getParam('action') !== 'logout') {
            $session   = $this->request->getSession();
            // A separate top-level key, not a path under `Auth`: that key holds the identity
            // entity, and a Hash-style nested write into an object is not something to rely on.
            $startedAt = (int)$session->read('sessionStartedAt');
            if ($startedAt === 0) {
                $session->write('sessionStartedAt', time());
            } elseif (time() - $startedAt > self::SESSION_MAX_LIFETIME) {
                // Sign out through the logout action rather than clearing the session here: the
                // Authentication middleware re-persists the identity after the request unless the
                // Authentication component (which this controller does not load) is told to clear
                // it, so a destroy() here would be undone and the ceiling would never bite.
                $event->setResult($this->redirect('/logout?reason=expired'));
                $event->stopPropagation();

                return;
            }

            // Sign out sessions that predate a password change (audit finding F18). The account
            // carries a stamp that moves on every password change; each session records the value
            // it saw, and one carrying an older value is signed out here. The stamp is read from
            // the database, not from the identity in the session -- that copy is frozen at sign-in
            // and would never show the change the whole check exists to catch. A session with no
            // stamp yet (just signed in, or predating this) takes the current value and is left
            // alone; the mismatch only bites a session that was stamped before the change.
            $stamped = $session->read('sessionEpoch');
            $current = $this->_currentSessionEpoch((string)$identity->getIdentifier());
            if ($stamped === null) {
                $session->write('sessionEpoch', $current);
            } elseif ((int)$stamped !== $current) {
                $event->setResult($this->redirect('/logout?reason=password_changed'));
                $event->stopPropagation();

                return;
            }
        }

        $isSuperuser = $identity && (bool)$identity->get('is_superuser');
        $this->set('isSuperuser', $isSuperuser);

        // Who the admin link is shown to. Mirrors the $isAdminOrExecutive rule
        // that actually guards the Admin prefix in config/permissions.php: club
        // business is run by the committee, so executives have had access all
        // along -- but the menu offered the way in only to superusers, so nine of
        // the ten current executives had no visible route to a screen they were
        // entitled to use.
        $this->set('canAccessAdmin', $identity && (
            $isSuperuser
            || in_array($identity->get('role'), ['admin', 'superuser'], true)
            || (bool)$identity->get('is_executive')
        ));

        if ($this->_redirectToConfirmDetails($event, $identity)) {
            return;
        }

        // Configuration gaps that make a feature fail quietly, shown as a banner in the
        // admin layout. Only gathered on admin requests: these are cheap counts, but
        // there is no reason to run them on every public page view.
        $prefix = (string)($this->request->getParam('prefix') ?? '');
        $this->set('adminSetupIssues', str_starts_with($prefix, 'Admin')
            ? \App\Service\AdminSetupChecks::all()
            : []);
        // The assistant's panel, in either layout: superusers, executives and coaches, with a model
        // connected for it. Who may use it is Assistant::mayUse(), as in config/permissions.php.
        $this->set('assistantPanel', Assistant::mayUse($identity)
            && AiSettings::load()->isEnabled('assistant'));
    }

    /**
     * Screens a member may reach before they have confirmed their details.
     *
     * Everything that signs in, signs out, or is itself part of confirming. Two-factor and
     * verification actions are in here because they happen between the password and the
     * session — bouncing them would lock the account out of its own login.
     */
    private const CONFIRM_EXEMPT_ACTIONS = [
        'updateAccount', 'completeProfile', 'logout', 'login', 'changePassword',
        'requestResetPassword', 'resetPassword', 'requestLoginLink', 'singleTokenLogin',
        'verify', 'resendTokenValidation', 'socialEmail', 'twofa', 'webauthn2fa', 'u2f',
    ];

    /**
     * Sends a member who has not confirmed their account details to the screen that does it.
     *
     * The post-login redirect alone was not enough: it fires once, and a member who clicks
     * away from it is never asked again. Every account on this site came from the old one —
     * some of them merged — so the details on file are inherited rather than given, and the
     * date of birth among them decides age-group categories and is passed to the governing
     * bodies. So the ask is a gate, not a suggestion.
     *
     * Guests go to completeProfile instead, which also sets the password they do not have.
     *
     * XHR is left alone. A redirect answering fetch() is not a prompt, it is a JSON parse
     * error, and the page underneath it would carry on as though nothing had happened.
     *
     * There is no exemption by role, deliberately — an administrator's own date of birth is
     * as wrong as anyone's. /users/update-account stays reachable throughout, so confirming
     * is always the way out.
     *
     * @return bool True when the request has been redirected and beforeFilter should stop.
     */
    /**
     * Store a member's language choice on their account.
     *
     * Written straight through updateAll rather than through the entity: this
     * runs in beforeFilter on any request carrying ?lang=, and a full save would
     * drag in validation, WhoDidIt and the modified timestamp for what is a
     * single-column preference. Failure is swallowed -- a language switch must
     * never break the page it was clicked on.
     */
    private function _rememberPreferredLanguage(mixed $identity, string $lang): void
    {
        if ($identity->get('preferred_language') === $lang) {
            return;
        }

        try {
            $this->fetchTable('Users')->updateAll(
                ['preferred_language' => $lang],
                ['id' => $identity->get('id')]
            );
            // Keep the identity in step so the rest of this request agrees with what is now on
            // the row.
            //
            // Through getOriginalData(), because `Authentication\Identity` has no `set()` and its
            // __call proxy throws rather than forwarding it. That threw on every single language
            // switch, was swallowed by the catch below, and left a warning in the log that nobody
            // was reading -- see logs/error.log for "[Lang] could not store preferred_language".
            $original = $identity->getOriginalData();
            if ($original instanceof \Cake\Datasource\EntityInterface) {
                $original->set('preferred_language', $lang);
            }
        } catch (\Throwable $e) {
            \Cake\Log\Log::warning('[Lang] could not store preferred_language: ' . $e->getMessage());
        }
    }

    private function _redirectToConfirmDetails(EventInterface $event, mixed $identity): bool
    {
        if (!$identity || $this->request->is('ajax') || $this->request->is('json')) {
            return false;
        }

        $needsConfirmation = (bool)$identity->get('needs_info_confirmation');
        $isGuest           = !$identity->get('is_profile_complete');
        if (!$needsConfirmation && !$isGuest) {
            return false;
        }

        $action = (string)$this->request->getParam('action');
        if (in_array($action, self::CONFIRM_EXEMPT_ACTIONS, true)) {
            return false;
        }

        $event->setResult($this->redirect($isGuest ? '/users/complete-profile' : '/users/update-account'));
        $event->stopPropagation();

        return true;
    }

    /**
     * Convert an entity's getErrors() array into a human-readable flash string.
     * e.g. "name: This field is required; available_start_date: Invalid date"
     */
    protected function _formatEntityErrors(array $errors): string
    {
        if (empty($errors)) {
            return __('The form could not be saved. Please try again.');
        }
        $messages = [];
        array_walk_recursive($errors, function ($msg) use (&$messages) {
            if (is_string($msg)) {
                $messages[] = $msg;
            }
        });
        return __('Could not save: {0}', implode('; ', $messages));
    }
}
