<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Auth\Staff;
use App\Controller\AppController;
use App\Controller\CodeEditorTrait;
use App\Controller\MediaUploadTrait;
use App\Lib\EncryptedSetting;
use App\Model\Entity\CmsMediaItem;
use App\Service\AbandonedSignups;
use App\Service\Cms\BuilderRegistry;
use App\Service\Cms\StyleTokens;
use App\Service\Cms\TokenUsages;
use App\Service\Cms\VisualBlocks;
use App\Service\Cms\Wording;
use App\Service\ContentTokens;
use App\Service\OrphanedUserReferences;
use App\Service\PaymentProblems;
use App\Service\SandboxStripe;
use App\Service\StripeHealth;
use App\Service\StripeProbe;
use App\Service\StripeService;
use App\Service\UnconfirmedAccounts;
use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Response;
use Cake\Log\Log;
use Cake\Mailer\Mailer;
use Cake\Routing\Router;
use DateTimeImmutable;
use Exception;
use HereGeocoding\Service\HereGeocoderService;
use Throwable;

class SettingsController extends AppController
{
    use CodeEditorTrait;
    use MediaUploadTrait;

    /**
     * Settings dashboard — overview of all configurable areas.
     */
    public function index(): void
    {
        $this->set('title', __('Site Administration'));

        // Members who registered and cannot sign in, because the link confirming their address
        // never arrived or expired before they read it. Nothing used to surface these people: the
        // account simply sat there, and the club heard about it only if the member wrote in.
        $this->set((new UnconfirmedAccounts())->forCard());

        // What a superuser could clean up: old sign-ups that never became members, and records
        // still naming accounts already deleted. Both pages delete, so nobody else is told.
        $cleanup = null;
        if (Staff::isSuperuser($this->request->getAttribute('identity'))) {
            $signups = 0;
            foreach ((new AbandonedSignups())->candidates(AbandonedSignups::DEFAULT_DAYS) as $rows) {
                $signups += count(array_filter($rows, fn($row) => $row['deletable']));
            }
            $cleanup = ['signups' => $signups, 'records' => (new OrphanedUserReferences())->actionable()];
        }
        $this->set('cleanup', $cleanup);
    }

    /**
     * System information — versions of the runtime, backend (Composer) and
     * frontend dependencies. Read-only; authorized by the Admin-prefix rule.
     */
    public function system(): void
    {
        $this->set('title', __('System Information'));
        $this->set('versions', $this->_collectVersions());
    }

    /**
     * Gather version info grouped into runtime / backend / frontend. Each entry is
     * [label => ['version' => string, 'note' => ?string]] so the template renders
     * uniformly.
     *
     * @return array<string, array<string, array{version: string, note?: ?string}>>
     */
    /**
     * Which build this is.
     *
     * The container carries `APP_VERSION`, set at build time from the tag the image was given, so
     * that a crash report can name the release it came from. The same value answers the question
     * this page exists for. A checkout has no such variable, so it falls back to the commit --
     * which is the honest answer there, and the one a developer actually wants.
     */
    private function _appVersion(): ?string
    {
        $configured = (string)env('APP_VERSION', '');
        if ($configured !== '') {
            return $configured;
        }

        $head = ROOT . DS . '.git' . DS . 'HEAD';
        if (!is_readable($head)) {
            return null;
        }

        $ref = trim((string)file_get_contents($head));
        if (str_starts_with($ref, 'ref: ')) {
            $refFile = ROOT . DS . '.git' . DS . trim(substr($ref, 5));

            return is_readable($refFile)
                ? substr(trim((string)file_get_contents($refFile)), 0, 12)
                : null;
        }

        return substr($ref, 0, 12) ?: null;
    }

    private function _collectVersions(): array
    {
        $root = ROOT . DS;

        // ── Runtime ──────────────────────────────────────────────────────────
        $dbVersion = null;
        try {
            // The driver asks the server once per connection; for MariaDB it is the
            // same string SELECT VERSION() returns.
            $connection = ConnectionManager::get('default');
            $dbVersion = $connection instanceof Connection
                ? $connection->getDriver()->version()
                : null;
        } catch (Throwable $e) {
            $dbVersion = null; // DB unreachable — show the rest anyway
        }

        $runtime = [];
        /*
         * This release, first, because it is the one answer somebody comes to this page for and
         * the one nothing else on the site states. It is baked into the image at build time from
         * the same string the image is tagged with; a developer's checkout has no such value and
         * falls back to the commit it is sitting on.
         */
        $runtime[__('This site')] = [
            'version' => $this->_appVersion() ?? __('not recorded'),
            'note'    => $this->_appVersion() === null
                ? __('Built without a version. Pass APP_VERSION when building the image.')
                : null,
        ];
        $runtime['PHP']     = ['version' => PHP_VERSION];
        $runtime['CakePHP'] = ['version' => Configure::version()];
        if ($dbVersion) {
            $runtime['Database'] = ['version' => $dbVersion];
        }
        $runtime['OS'] = ['version' => trim(php_uname('s') . ' ' . php_uname('r'))];
        if (!empty($_SERVER['SERVER_SOFTWARE'])) {
            $runtime['Web server'] = ['version' => (string)$_SERVER['SERVER_SOFTWARE']];
        }

        // ── Backend: direct Composer requires + their locked versions ────────
        $composerJson = $this->_readJson($root . 'composer.json');
        $lock         = $this->_readJson($root . 'composer.lock');
        $lockVersions = [];
        foreach (($lock['packages'] ?? []) as $pkg) {
            if (isset($pkg['name'], $pkg['version'])) {
                $lockVersions[$pkg['name']] = $pkg['version'];
            }
        }
        $backend = [];
        foreach (array_keys($composerJson['require'] ?? []) as $name) {
            if ($name === 'php' || str_starts_with($name, 'ext-')) {
                continue;
            }
            $backend[$name] = ['version' => $lockVersions[$name] ?? __('(not installed)')];
        }
        ksort($backend);

        // ── Frontend assets (not managed by Composer) ────────────────────────
        $frontend = [];
        $monaco = $this->_readJson($root . 'webroot' . DS . 'monaco-editor' . DS . 'package.json');
        if (!empty($monaco['version'])) {
            $frontend['Monaco Editor'] = ['version' => (string)$monaco['version'], 'note' => __('vendored')];
        }
        // Quill + quill-table-better are pulled from a CDN in the editor element.
        $editorEl = @file_get_contents($root . 'templates' . DS . 'element' . DS . 'rich-text-editor.php') ?: '';
        if (preg_match('~quill@([\d.]+)~', $editorEl, $m)) {
            $frontend['Quill'] = ['version' => $m[1], 'note' => __('CDN')];
        }
        if (preg_match('~quill-table-better@([\d.]+)~', $editorEl, $m)) {
            $frontend['quill-table-better'] = ['version' => $m[1], 'note' => __('CDN')];
        }

        return compact('runtime', 'backend', 'frontend');
    }

    /**
     * Read + decode a JSON file, returning [] on any failure.
     *
     * @return array<mixed>
     */
    private function _readJson(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }
        $data = json_decode((string)file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }

    /**
     * Keys whose values are stored encrypted in the DB (enc: prefix + AES-256).
     * Leaving the field blank in the form means "keep existing value".
     */
    public const ENCRYPTED_SETTING_KEYS = [
        'stripe_secret_key',
        'stripe_webhook_secret',
        StripeProbe::SETTING_KEY,
        SandboxStripe::WEBHOOK_SECRET_SETTING,
        'smtp_username',
        'smtp_password',
        // The geocoding key was stored in clear (audit finding F15); it is a metered third-party
        // credential like the others and belongs with them.
        'here_api_key',
        // AI connections (Admin/AiController): listed so the re-encrypt command reaches them.
        'ai_connection_1_key',
        'ai_connection_2_key',
        'ai_connection_3_key',
    ];

    /**
     * Settings another screen owns, by key prefix: this page neither shows nor saves them. The AI
     * settings are superusers' (Admin/AiController); listed here under "Other Settings", any
     * administrator could change them, and each save encrypted the stored keys a second time.
     */
    private const OWNED_ELSEWHERE = ['ai_'];

    /**
     * The settings the Site Settings form has a field for, whether or not they are stored yet: the
     * keys of its groups in templates/Admin/Settings/site_settings.php
     * (SiteSettingsSavesOnlyItsFieldsTest holds the two lists together). With the stored settings
     * the page lists under "Other Settings", they are all the page saves: a posted key it does not
     * show is refused, so a hand-made request cannot write a setting that has its own screen, or
     * invent one.
     */
    public const FORM_KEYS = [
        'name', 'title', 'description', 'creator', 'club_email', 'full_base_url',
        'timezone', 'locales', 'currency',
        'here_api_key', 'base_location_country_code', 'base_location_state',
        'age_group_policy',
        'swim.member_fetch_enabled',
        'stripe_publishable_key', 'stripe_secret_key', 'stripe_webhook_secret',
        StripeProbe::SETTING_KEY, SandboxStripe::PUBLISHABLE_SETTING, SandboxStripe::WEBHOOK_SECRET_SETTING,
        'smtp_host', 'smtp_port', 'smtp_tls', 'smtp_username', 'smtp_password', 'smtp_from_email',
        'smtp_from_name',
    ];

    /**
     * Every key the Site Settings page shows, so every key it will save.
     *
     * @param list<\Cake\Datasource\EntityInterface> $settings The stored settings the page lists.
     * @return list<string>
     */
    private static function editableKeys(array $settings): array
    {
        $stored = array_map(fn($setting) => (string)$setting->get('setting_key'), $settings);
        $other = array_diff($stored, self::FORM_KEYS, StripeHealth::DELIVERY_KEYS);

        return array_values(array_merge(self::FORM_KEYS, $other));
    }

    /**
     * The address links are built on and the server mail leaves by: a password reset goes through both, so
     * whoever changes them can take over any account. The site's owners' alone: an executive neither sees
     * nor saves them.
     */
    private static function isForSuperusers(string $key): bool
    {
        return $key === 'full_base_url' || str_starts_with($key, 'smtp_');
    }

    private static function ownedElsewhere(string $key): bool
    {
        foreach (self::OWNED_ELSEWHERE as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Edit site settings (name, title, description, etc.) stored in site_settings table.
     */
    public function siteSettings(): ?Response
    {
        $siteSettingsTable = $this->fetchTable('SiteSettings');
        $settings = array_values(array_filter(
            $siteSettingsTable->find('all')->orderBy(['setting_key' => 'ASC'])->all()->toList(),
            fn($setting) => !self::ownedElsewhere((string)$setting->get('setting_key')),
        ));
        $withheld = Staff::isSuperuser($this->request->getAttribute('identity'))
            ? []
            : array_values(array_filter(
                array_merge(self::FORM_KEYS, array_column($settings, 'setting_key')),
                self::isForSuperusers(...),
            ));
        $settings = array_values(array_filter(
            $settings,
            fn($setting) => !in_array($setting->get('setting_key'), $withheld, true),
        ));

        if ($this->request->is(['patch', 'post', 'put'])) {
            $editable = array_diff(self::editableKeys($settings), $withheld);
            $data = array_filter(
                (array)$this->request->getData('settings', []),
                fn($key) => in_array((string)$key, $editable, true),
                ARRAY_FILTER_USE_KEY,
            );

            // Normalise locales: the template sends an array of checked codes;
            // if none checked, default to ['en'].
            if (isset($data['locales'])) {
                $locs = is_array($data['locales']) ? array_values($data['locales']) : [$data['locales']];
                $data['locales'] = json_encode(array_filter($locs) ?: ['en']);
            }

            $saved = true;

            // Keys that would do harm where they were pasted are refused, the rest of the form saved.
            [$data, $refused, $warnings] = StripeService::checkKeyFields($data, StripeHealth::expectedMode());
            foreach ($refused as $message) {
                $this->Flash->error($message);
            }

            // Build a map of existing settings for efficient upsert
            $settingIndex = [];
            foreach ($settings as $s) {
                $settingIndex[$s->setting_key] = $s;
            }

            foreach ($data as $key => $value) {
                // Encrypted keys: skip if blank (keep existing), encrypt if new plaintext value.
                if (in_array($key, self::ENCRYPTED_SETTING_KEYS, true)) {
                    if ((string)$value === '') {
                        continue; // User left blank — preserve existing encrypted value.
                    }
                    $value = EncryptedSetting::encrypt((string)$value);
                }

                if (isset($settingIndex[$key])) {
                    $settingIndex[$key]->setting_value = $value;
                    if (!$siteSettingsTable->save($settingIndex[$key])) {
                        $saved = false;
                    }
                } else {
                    // New key not yet in DB — create it
                    $newSetting = $siteSettingsTable->newEntity([
                        'setting_key'   => $key,
                        'setting_value' => $value,
                    ]);
                    if (!$siteSettingsTable->save($newSetting)) {
                        $saved = false;
                    }
                }
            }

            // Mirror club name into tokens 'site.name' so theme blocks stay in sync
            $newName = $data['name'] ?? null;
            if ($newName !== null && $newName !== '') {
                try {
                    $stringsTable = $this->fetchTable('CmsTokens');
                    $nameToken    = $stringsTable->find('translations')
                        ->where(['CmsTokens.token_key' => 'site.name'])
                        ->first();
                    if ($nameToken) {
                        $allTrans = $nameToken->get('_translations') ?? [];
                        $translations = [];
                        $main = Wording::mainLanguage();
                        foreach (Wording::languages() as $loc) {
                            $existing = $allTrans[$loc]->value ?? null;
                            // Another language keeps a name of its own.
                            if ($loc === $main || empty($existing) || $existing === ($allTrans[$main]->value ?? null)) {
                                $translations[$loc] = new \Cake\ORM\Entity(['value' => $newName]);
                            }
                        }
                        $nameToken->set('_translations', $translations);
                        if (!$stringsTable->save($nameToken)) {
                            Log::warning('[Settings] site.name token could not be saved: '
                                . json_encode($nameToken->getErrors()));
                        }
                    }
                } catch (Exception $e) {
                    // Leaves the site.name token out of sync with the setting, so
                    // theme blocks keep rendering the old club name.
                    Log::warning('[Settings] site.name token mirror failed: ' . $e->getMessage());
                }
            }

            if ($saved) {
                $this->Flash->success(__('Site settings have been saved.'));
                foreach ($warnings as $message) {
                    $this->Flash->warning($message);
                }
                $stripeKeys = [
                    'stripe_secret_key', 'stripe_publishable_key', StripeProbe::SETTING_KEY,
                    SandboxStripe::PUBLISHABLE_SETTING, SandboxStripe::WEBHOOK_SECRET_SETTING,
                ];
                if (array_intersect(array_keys($data), $stripeKeys)) {
                    StripeHealth::forget();
                }

                return $this->redirect(['action' => 'siteSettings']);
            }
            $this->Flash->error(__('Site settings could not be saved. Please try again.'));
        }

        $this->set('settings', $settings);
        $this->set('withheldKeys', $withheld);
        // Asked fresh when the treasurer presses "Run check now"; otherwise the cached answer.
        $health = (new StripeHealth())->check((bool)$this->request->getQuery('recheck'));
        $this->set('stripeHealth', $health);
        $this->set('stripeWebhook', $health['webhook']);
        $this->set('internalSettingKeys', StripeHealth::DELIVERY_KEYS);
        $this->set('stripeProbe', StripeProbe::last());
        $this->set('title', __('Site Settings'));

        return null;
    }

    /**
     * Register this site's webhook endpoint with the payment provider, or bring it up to date.
     *
     * Two quite different operations behind one button.
     *
     * When no endpoint exists for this site, one is created — and only then can the signing secret
     * be read. The provider shows it exactly once, at creation, never again through the API or its
     * dashboard, so it is stored here immediately or it is lost and the endpoint has to be made
     * again.
     *
     * When one already exists, only the missing events are added. The secret is left alone,
     * because it cannot be read back and replacing the endpoint to learn it would break every
     * event in flight.
     */
    public function applyStripeWebhook(): Response
    {
        $this->request->allowMethod(['post']);

        $stripe = new StripeService();
        if (!$stripe->isConfigured()) {
            $this->Flash->error(__('Add the payment provider keys first.'));

            return $this->redirect(['action' => 'siteSettings']);
        }

        $status = $this->_stripeWebhookStatus();
        $url    = $status['url'];

        try {
            if ($status['endpoint'] === null) {
                $created = $stripe->createWebhookEndpoint($url, StripeService::REQUIRED_WEBHOOK_EVENTS);
                $this->_storeEncryptedSetting('stripe_webhook_secret', $created['secret']);
                $this->Flash->success(__(
                    'Created the webhook and saved its signing secret. The site will now hear about payments, refunds and fees.',
                ));
            } elseif ($status['missing']) {
                $rejected = $stripe->addWebhookEvents(
                    $status['endpoint']['id'],
                    $status['endpoint']['events'],
                    StripeService::REQUIRED_WEBHOOK_EVENTS,
                );

                $added = count($status['missing']) - count($rejected);
                if ($added > 0) {
                    $this->Flash->success(__('Added {0} missing event(s) to the existing webhook.', $added));
                }
                if ($rejected) {
                    // Naming them matters: the treasurer has to fix these in the provider's own
                    // dashboard, and "it did not work" would not tell them which ones or where.
                    $this->Flash->warning(__(
                        'The provider would not accept {0} — usually because this webhook was registered '
                        . 'long enough ago that it predates those events. Delete the endpoint in the '
                        . 'provider’s dashboard, then use this button to register a fresh one. The reason '
                        . 'it gave is in the error log.',
                        implode(', ', $rejected),
                    ));
                }
            } else {
                $this->Flash->info(__('Nothing to change — the webhook is already set up correctly.'));
            }
        } catch (Throwable $e) {
            Log::error('[Stripe] Could not apply webhook configuration: ' . $e->getMessage());
            $this->Flash->error(__('The provider refused the change: {0}', $e->getMessage()));
        }

        // The admin-wide warning reads a cached answer; this just changed it.
        StripeHealth::forget();

        return $this->redirect(['action' => 'siteSettings']);
    }

    /**
     * Register the sandbox's webhook, for test meets on a site whose own keys are live, and keep its
     * signing secret.
     *
     * Always a new endpoint, then its secret stored and read back, then the endpoints it replaces at
     * the same address removed: the secret can only be read when an endpoint is made, and a sandbox
     * has nothing in flight that a moment with two endpoints could hurt.
     */
    public function registerSandboxWebhook(): Response
    {
        $this->request->allowMethod(['post']);
        $back = ['action' => 'siteSettings', '#' => 'stripe-sandbox'];

        $sandbox = SandboxStripe::own();
        if (!$sandbox->isConfigured()) {
            $this->Flash->error(__('Save the test-payment key and the test-payment publishable key first.'));

            return $this->redirect($back);
        }
        if ((new StripeService())->secretKeyMode() === 'test') {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $this->Flash->info(__('This site runs on test keys, so test meets are told of at its ordinary webhook. Nothing more is needed.'));

            return $this->redirect($back);
        }

        $url = Router::url(SandboxStripe::WEBHOOK_PATH, true);
        $earlier = array_filter(
            $sandbox->webhookEndpoints() ?? [],
            fn(array $endpoint): bool => rtrim($endpoint['url'], '/') === rtrim($url, '/'),
        );
        try {
            $created = $sandbox->createWebhookEndpoint($url, StripeService::REQUIRED_WEBHOOK_EVENTS);
        } catch (Throwable $e) {
            Log::error('[Stripe] Could not register the sandbox webhook: ' . $e->getMessage());
            $this->Flash->error(__('The provider refused the change: {0}', $e->getMessage()));

            return $this->redirect($back);
        }
        if (!$this->_storeEncryptedSettingVerified(SandboxStripe::WEBHOOK_SECRET_SETTING, $created['secret'])) {
            try {
                $sandbox->deleteWebhookEndpoint($created['id']);
            } catch (Throwable $e) {
                Log::error('[Stripe] Could not remove the sandbox webhook after a failed save: ' . $e->getMessage());
            }
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $this->Flash->error(__('The sandbox webhook’s signing secret could not be saved, so it was not registered.'));

            return $this->redirect($back);
        }
        foreach ($earlier as $endpoint) {
            try {
                $sandbox->deleteWebhookEndpoint($endpoint['id']);
            } catch (Throwable $e) {
                // It only fails to verify from now on, and only in the sandbox.
                Log::warning('[Stripe] Could not remove an earlier sandbox webhook: ' . $e->getMessage());
            }
        }
        StripeHealth::forget();
        // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
        $this->Flash->success(__('Registered the sandbox webhook and saved its signing secret. Test meets’ card payments are now told of by the provider too.'));

        return $this->redirect($back);
    }

    /**
     * Make the test payment now, rather than waiting for the next container start.
     */
    public function runStripeProbe(): Response
    {
        $this->request->allowMethod(['post']);

        $result = (new StripeProbe())->run();
        if ($result['status'] === 'passed') {
            $this->Flash->success(__('The test payment went through and was refunded. Payments are working.'));
        } elseif ($result['status'] === 'skipped') {
            $this->Flash->warning(__('No test-payment key is saved, so there was nothing to try.'));
        } else {
            $this->Flash->error(__(
                'The test payment failed at "{0}". A report has been filed in Feedback.',
                $result['failedStep'] ?? '?',
            ));
        }
        if ($result['status'] === 'failed') {
            PaymentProblems::probeFailed($result);
        }

        return $this->redirect(['action' => 'siteSettings', '#' => 'stripe-probe']);
    }

    /**
     * Retire the current webhook and register a fresh one in its place.
     *
     * The way out of an endpoint too old to learn a new event. An endpoint is pinned to the API
     * version it was registered under and that can never be changed, so once the provider refuses
     * an event name there is nothing left to add -- only to start again. The new endpoint is
     * created under the account's current version and accepts everything.
     *
     * The order is the whole of the safety, and it is deliberate:
     *
     * 1. Register the replacement *first*. The provider allows two endpoints on one URL, so the
     *    site keeps hearing everything throughout. A failure here changes nothing at all.
     * 2. Store its signing secret, and read it back to prove it stored. A secret that only reached
     *    a variable would leave the site unable to verify anything the new endpoint sends.
     * 3. Only then delete the old one -- and if that fails, say so and stop. Two endpoints is
     *    untidy; no endpoint is data loss.
     *
     * Between steps 1 and 2 both endpoints deliver and only one secret verifies, so an event can
     * arrive twice. That is safe here because every handler is written to reconcile rather than to
     * append: a settled payment that is already costed returns untouched, and refunds and
     * chargebacks record the difference between what the provider holds and what the books hold.
     */
    public function replaceStripeWebhook(): Response
    {
        $this->request->allowMethod(['post']);

        $stripe = new StripeService();
        if (!$stripe->isConfigured()) {
            $this->Flash->error(__('Add the payment provider keys first.'));

            return $this->redirect(['action' => 'siteSettings']);
        }

        $status = $this->_stripeWebhookStatus();
        if (!$status['reachable']) {
            $this->Flash->error(__('The provider could not be reached, so nothing was changed.'));

            return $this->redirect(['action' => 'siteSettings']);
        }

        $old = $status['endpoint'];

        try {
            $created = $stripe->createWebhookEndpoint($status['url'], StripeService::REQUIRED_WEBHOOK_EVENTS);
        } catch (Throwable $e) {
            Log::error('[Stripe] Could not register the replacement webhook: ' . $e->getMessage());
            $this->Flash->error(__('Could not register a new webhook, so the old one was left in place: {0}', $e->getMessage()));

            return $this->redirect(['action' => 'siteSettings']);
        }

        // A replacement whose secret cannot be stored is worse than the endpoint it replaces:
        // everything it sends would fail verification. Undo it and keep what works.
        if (!$this->_storeEncryptedSettingVerified('stripe_webhook_secret', $created['secret'])) {
            try {
                $stripe->deleteWebhookEndpoint($created['id']);
            } catch (Throwable $e) {
                Log::error('[Stripe] Could not remove the replacement webhook after a failed save: ' . $e->getMessage());
            }

            $this->Flash->error(__(
                'The new webhook’s signing secret could not be saved, so the change was undone and the '
                . 'old webhook is still in place. Nothing was lost.',
            ));

            return $this->redirect(['action' => 'siteSettings']);
        }

        if ($old !== null) {
            try {
                $stripe->deleteWebhookEndpoint($old['id']);
            } catch (Throwable $e) {
                Log::error('[Stripe] Could not remove the old webhook: ' . $e->getMessage());
                StripeHealth::forget();
                $this->Flash->warning(__(
                    'The new webhook is registered and working, but the old one could not be removed. '
                    . 'Delete {0} in the provider’s dashboard when you can — until then it will keep '
                    . 'retrying deliveries that this site now rejects.',
                    $old['id'],
                ));

                return $this->redirect(['action' => 'siteSettings']);
            }
        }

        StripeHealth::forget();
        $this->Flash->success(__(
            'Registered a new webhook and saved its signing secret. It receives every event this site '
            . 'needs, including refunds and chargebacks.',
        ));

        return $this->redirect(['action' => 'siteSettings']);
    }

    /**
     * Where an on-demand connection check leaves its answer.
     *
     * A plain flash renders at the top of the page, and both checks redirect to their own card's
     * anchor further down -- so the browser scrolled straight past the answer on its way to the
     * button, and what a reader saw was a result appearing and vanishing. The card asked the
     * question, so the card shows the answer.
     *
     * Still the flash mechanism, just under a key of its own, so it keeps the one property that
     * matters: shown once and gone. A verdict from the provider goes stale the moment a key is
     * edited, and one left lying on the page would be worse than none.
     *
     * @param string $key The flash key the card renders, e.g. `geocodingCheck`.
     * @param bool $ok Whether the provider was happy.
     * @param string $message What to show, already translated.
     * @return void
     */
    private function _reportCheck(string $key, bool $ok, string $message): void
    {
        if ($ok) {
            $this->Flash->success($message, ['key' => $key]);

            return;
        }

        $this->Flash->error($message, ['key' => $key]);
    }

    /**
     * Prove the geocoding key works, on request.
     *
     * One metered lookup against the provider, so it runs only when somebody presses the button --
     * never on page load. The answer is a flash rather than a card because there is nothing to keep:
     * the next press asks again.
     */
    public function testGeocoding(): Response
    {
        $this->request->allowMethod(['post']);

        $result = (new HereGeocoderService())->probe();
        $back = ['action' => 'siteSettings', '#' => 'geocoding-check'];

        if ($result['ok']) {
            $this->_reportCheck(
                'geocodingCheck',
                true,
                __('The geocoding key works: the provider found “{0}”.', $result['sample']),
            );

            return $this->redirect($back);
        }

        $this->_reportCheck('geocodingCheck', false, match ($result['problem']) {
            'missing' => __('Save a HERE API key first.'),
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            'invalid' => __('The provider refused the geocoding key — it is wrong, or has been disabled. ({0})', $result['detail']),
            'quota' => __('The provider says this key’s plan is out of requests for now. ({0})', $result['detail']),
            'unreachable' => __('The geocoding provider could not be reached: {0}', $result['detail']),
            default => __('The geocoding provider answered with an error: {0}', $result['detail']),
        });

        return $this->redirect($back);
    }

    /**
     * Send a short message to whoever is signed in, through the saved SMTP settings.
     *
     * The one check that cannot be read-only: the only proof that mail goes out is mail going out.
     * It goes to the person pressing the button so nobody else's inbox is involved, and the
     * transport's own complaint is shown when it fails -- a wrong password and a closed port say
     * different things, and the person fixing it needs to know which.
     */
    public function testEmail(): Response
    {
        $this->request->allowMethod(['post']);
        $back = ['action' => 'siteSettings', '#' => 'email-check'];

        $identity = $this->request->getAttribute('identity');
        $to = trim((string)$identity?->get('email'));
        if ($to === '') {
            $this->_reportCheck('emailCheck', false, __('Your account has no email address to send to.'));

            return $this->redirect($back);
        }

        /** @var \App\Model\Table\SiteSettingsTable $settings */
        $settings = $this->fetchTable('SiteSettings');
        $siteName = (string)($settings->findAsKeyValue()['name'] ?? '') ?: __('this site');
        $who = trim((string)$identity->get('first_name') . ' ' . (string)$identity->get('last_name'))
            ?: (string)$identity->get('username');
        $sentAt = (new DateTimeImmutable('now', $settings->timezone()))->format('Y-m-d H:i:s T');

        try {
            (new Mailer('default'))
                ->setTo($to)
                ->setSubject(__('Test message from {0}', $siteName))
                ->deliver(
                    // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                    __('This is a test message from the site settings of {0}, sent by {1} at {2}.', $siteName, $who, $sentAt)
                    . "\n\n"
                    . __('If you are reading it, outgoing email is working.'),
                );
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $this->_reportCheck('emailCheck', true, __('A test message was sent to {0}. Give it a few minutes, and check the spam folder before deciding it did not arrive.', $to));
        } catch (Throwable $e) {
            Log::warning('[Settings] test email failed: ' . $e->getMessage());
            $this->_reportCheck('emailCheck', false, __('The test message could not be sent: {0}', $e->getMessage()));
        }

        return $this->redirect($back);
    }

    /**
     * Store an encrypted setting and prove it can be read back out again.
     *
     * Used where losing the value silently would be expensive. Writing is not the risky part --
     * saving could succeed against a stale row, or the key the value is sealed with could differ
     * from the one that will later open it -- so this reads the row back and unseals it.
     */
    private function _storeEncryptedSettingVerified(string $key, string $value): bool
    {
        if ($value === '') {
            return false;
        }

        try {
            $this->_storeEncryptedSetting($key, $value);
        } catch (Throwable $e) {
            Log::error(sprintf('[Settings] Could not save %s: %s', $key, $e->getMessage()));

            return false;
        }

        $table  = $this->fetchTable('SiteSettings');
        $stored = $table->find()->where(['setting_key' => $key])->first();

        return $stored !== null
            && EncryptedSetting::decrypt((string)$stored->setting_value) === $value;
    }

    /** Write one encrypted site setting, in the same shape the settings form writes them. */
    private function _storeEncryptedSetting(string $key, string $value): void
    {
        if ($value === '') {
            return;
        }

        $table   = $this->fetchTable('SiteSettings');
        $stored  = EncryptedSetting::encrypt($value);
        $setting = $table->find()->where(['setting_key' => $key])->first()
            ?? $table->newEntity(['setting_key' => $key]);
        $setting->setting_value = $stored;
        $table->saveOrFail($setting);
    }

    /**
     * The webhook as the provider sees it. Lives in StripeHealth now, alongside the rest of the
     * provider check; kept here as a name so the repair actions above read unchanged.
     */
    private function _stripeWebhookStatus(): array
    {
        return (new StripeHealth())->webhookStatus();
    }

    /**
     * List all tokens.
     */
    public function tokens(): ?Response
    {
        $tokensTable = $this->fetchTable('CmsTokens');

        if ($this->request->is(['post', 'put', 'patch'])) {
            $token = $tokensTable->newEmptyEntity();
            // Only a visual editor makes an owned token; one typed here is shared.
            $data = $this->request->getData();
            unset($data['owner']);
            $token = $tokensTable->patchEntity($token, $data);
            if ($this->request->is('ajax')) {
                $this->disableAutoRender();
                if ($tokensTable->save($token)) {
                    $this->response = $this->_json([
                        'success' => true,
                        'token'   => ['id' => $token->id, 'token_key' => $token->token_key],
                    ]);

                    return null;
                }
                $this->response = $this->_json([
                    'success' => false,
                    'errors'  => $token->getErrors(),
                ]);

                return null;
            }
            if ($tokensTable->save($token)) {
                $this->Flash->success(__('Token has been added.'));
            } else {
                $this->Flash->error(__('Token could not be saved. Please try again.'));
            }

            return $this->redirect(['action' => 'tokens']);
        }

        $tokens = $tokensTable->find('translations')
            ->orderBy(['CmsTokens.token_key' => 'ASC'])->all()->toList();
        $mediaItems = $this->fetchTable('CmsMediaItems')
            ->find('translations')->orderBy(['CmsMediaItems_name_translation.content' => 'ASC'])->all()->toList();

        $counts = (new TokenUsages())->counts(array_map(fn($t): string => (string)$t->get('token_key'), $tokens));
        $usageCounts = [];
        foreach ($tokens as $token) {
            $usageCounts[$token->get('id')] = $counts[(string)$token->get('token_key')] ?? 0;
        }

        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set('tokens', $tokens);
        $this->set('mediaItems', $mediaItems);
        $this->set('usageCounts', $usageCounts);
        $this->set('owners', $this->_tokenOwners(array_filter(array_map(fn($t) => $t->get('owner'), $tokens))));
        $this->set('configuredLocales', $configuredLocales);
        $this->set('title', __('CmsTokens'));

        return null;
    }

    /**
     * Edit a single token.
     */
    public function editToken(int $id): ?Response
    {
        $tokensTable = $this->fetchTable('CmsTokens');
        $token = $tokensTable->find('translations')
            ->where(['CmsTokens.id' => $id])
            ->firstOrFail();

        if ($this->request->is(['patch', 'post', 'put'])) {
            $data = $this->request->getData();
            unset($data['owner']);
            // An owned token's key is how its block finds it: renaming it here would leave the
            // block pointing at nothing. Its wording can be changed; its name cannot.
            if ($token->get('owner') !== null) {
                unset($data['token_key']);
            }
            $token = $tokensTable->patchEntity($token, $data);
            if ($tokensTable->save($token)) {
                $this->Flash->success(__('Token has been saved.'));

                // Token values are baked into the deployed custom.css. If this token
                // is referenced by the site styles, redeploy so the change is visible
                // immediately without a manual redeploy from Site Styles.
                if ($this->_tokenUsedInSiteStyles($token->token_key)) {
                    if ($this->_redeploySiteStyles()) {
                        $this->Flash->success(__('Site styles redeployed with the updated token.'));
                    } else {
                        $this->Flash->warning(__(
                            'Token saved, but the site styles could not be redeployed automatically '
                            . '— redeploy manually from Site Styles.',
                        ));
                    }
                }

                return $this->redirect(['action' => 'tokens']);
            }
            $this->Flash->error(__('Token could not be saved. Please try again.'));
        }

        $mediaItems = $this->fetchTable('CmsMediaItems')
            ->find('translations')->orderBy(['CmsMediaItems_name_translation.content' => 'ASC'])->all()->toList();
        $this->set('token', $token);
        $this->set('mediaItems', $mediaItems);
        $tokenOwner = $token->get('owner');
        $this->set('owner', $tokenOwner !== null ? ($this->_tokenOwners([$tokenOwner])[$tokenOwner] ?? null) : null);
        $this->set('title', __('Edit Token: {0}', $token->token_key));

        return null;
    }

    /**
     * Delete a token (POST only). Blocked if the token is still in use.
     */
    public function deleteToken(int $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $tokensTable = $this->fetchTable('CmsTokens');
        $token = $tokensTable->get($id);

        $count = $this->_countTokenUsages($token->token_key);
        if ($count > 0) {
            $usagesUrl = Router::url(['action' => 'tokenUsages', $id]);
            $this->Flash->error(__(
                'Cannot delete "{0}" — it is used in {1} place(s). <a href="{2}">View usages</a>.',
                h($token->token_key),
                $count,
                $usagesUrl
            ), ['escape' => false]);

            return $this->redirect(['action' => 'tokens']);
        }

        if ($tokensTable->delete($token)) {
            $this->Flash->success(__('Token has been deleted.'));
        } else {
            $this->Flash->error(__('Token could not be deleted. Please try again.'));
        }

        return $this->redirect(['action' => 'tokens']);
    }

    /**
     * Show every place a token is used (see TokenUsages).
     */
    public function tokenUsages(int $id): void
    {
        $token = $this->fetchTable('CmsTokens')->find('translations')
            ->where(['CmsTokens.id' => $id])
            ->firstOrFail();

        $usages = (new TokenUsages())->of((string)$token->token_key);

        $this->set('token', $token);
        $this->set('usages', $usages);
        $this->set('title', __('Usages: {0}', $token->token_key));
    }

    /**
     * How many places use a token key (see TokenUsages).
     */
    private function _countTokenUsages(string $tokenKey): int
    {
        return (new TokenUsages())->counts([$tokenKey])[$tokenKey] ?? 0;
    }

    /**
     * For owned tokens: who owns each, for people, with the editor that writes it.
     *
     * @param array<string> $tags `widget:12`, `block:site_banner`
     * @return array<string, array{label: string, url: array}>
     */
    private function _tokenOwners(array $tags): array
    {
        $widgetIds = [];
        $blockNames = [];
        foreach (array_unique($tags) as $tag) {
            [$kind, $ref] = array_pad(explode(':', (string)$tag, 2), 2, '');
            if ($kind === 'widget' && ctype_digit($ref)) {
                $widgetIds[] = (int)$ref;
            } elseif ($kind === 'block' && $ref !== '') {
                $blockNames[] = $ref;
            }
        }

        $out = [];
        if ($widgetIds) {
            $widgets = $this->fetchTable('CmsWidgets')->unhydratedFind()
                ->select(['id', 'name'])
                ->where(['id IN' => $widgetIds])
                ->all();
            foreach ($widgets as $w) {
                $out['widget:' . $w['id']] = [
                    'label' => __('Widget “{0}”', $w['name']),
                    'url'   => ['controller' => 'BlockEditor', 'action' => 'widget', (int)$w['id']],
                ];
            }
        }
        if ($blockNames) {
            $blocks = $this->fetchTable('CmsThemeBlocks')->unhydratedFind()
                ->select(['id', 'block_name', 'label'])
                ->where(['block_name IN' => $blockNames])
                ->all();
            foreach ($blocks as $b) {
                $out['block:' . $b['block_name']] = [
                    'label' => __('Theme block “{0}”', $b['label'] ?: $b['block_name']),
                    'url'   => ['controller' => 'BlockEditor', 'action' => 'themeBlock', (int)$b['id']],
                ];
            }
        }

        return $out;
    }

    // -------------------------------------------------------------------------
    // Theme blocks
    // -------------------------------------------------------------------------

    /**
     * List all theme blocks.
     */
    public function themeBlocks(): void
    {
        $themeBlocks = $this->fetchTable('CmsThemeBlocks')
            ->find()->orderBy(['block_name' => 'ASC'])->all()->toList();

        $registry = new BuilderRegistry();
        $visualBlocks = [];
        foreach ($themeBlocks as $block) {
            $name = (string)$block->get('block_name');
            if ($registry->forThemeBlock($name) !== null) {
                $visualBlocks[] = $name;
            }
        }

        $this->set('themeBlocks', $themeBlocks);
        $this->set('visualBlocks', $visualBlocks);
        $this->set('title', __('Theme Blocks'));
    }

    /**
     * Edit a theme block's HTML using the Monaco editor.
     */
    public function editThemeBlock(int $id): ?Response
    {
        $themeBlocksTable = $this->fetchTable('CmsThemeBlocks');
        $themeBlock = $themeBlocksTable->get($id);

        if ($this->request->is(['patch', 'post', 'put'])) {
            $themeBlock = $themeBlocksTable->patchEntity($themeBlock, [
                'block_html' => $this->_codeToStore(
                    (string)$this->request->getData('block_html'),
                    (string)$themeBlock->block_html,
                ),
            ]);
            // Saving markup that differs from what the visual editor generated hands the block
            // over to this editor; its description is kept, for the visual editor to offer back.
            if (VisualBlocks::handEdited($themeBlock->block_html, $themeBlock->generated_hash)) {
                $themeBlock->builder = null;
            }
            if ($themeBlocksTable->save($themeBlock)) {
                $this->Flash->success(__('Theme block has been saved.'));

                return $this->redirect(['action' => 'themeBlocks']);
            }
            $this->Flash->error(__('The theme block could not be saved. Please try again.'));
        }

        $tokens = $this->fetchTable('CmsTokens')
            ->find('translations')->orderBy(['CmsTokens.token_key' => 'ASC'])->all()->toList();
        $mediaItems = $this->fetchTable('CmsMediaItems')
            ->find('translations')->orderBy(['CmsMediaItems_name_translation.content' => 'ASC'])->all()->toList();

        $this->set('themeBlock', $themeBlock);
        $this->set('hasVisual', (new BuilderRegistry())->forThemeBlock($themeBlock->block_name) !== null);
        $this->set('tokens', $tokens);
        $this->set('mediaItems', $mediaItems);
        $this->set('siteStringMap', $this->siteStrings());
        $this->set('title', __('Edit Theme Block: {0}', $themeBlock->label ?? $themeBlock->block_name));

        return null;
    }

    /**
     * Restore a theme block to its default HTML (POST only).
     */
    public function restoreThemeBlock(int $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $themeBlocksTable = $this->fetchTable('CmsThemeBlocks');
        $block = $themeBlocksTable->get($id);
        $block->block_html = $block->default_html;
        // Back to the block as shipped: no longer the visual editor's until it is saved there again.
        $block->builder = null;
        $block->config = null;
        $block->generated_hash = null;
        if ($themeBlocksTable->save($block)) {
            $this->Flash->success(__('Theme block has been restored to its default.'));
        } else {
            $this->Flash->error(__('Theme block could not be restored. Please try again.'));
        }

        return $this->redirect(['action' => 'themeBlocks']);
    }

    // -------------------------------------------------------------------------
    // Media library
    // -------------------------------------------------------------------------

    /**
     * Media library gallery.
     */
    public function media(): void
    {
        $mediaItems = $this->fetchTable('CmsMediaItems')
            ->find('translations')->orderBy(['CmsMediaItems_name_translation.content' => 'ASC'])->all()->toList();

        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set('mediaItems', $mediaItems);
        $this->set('configuredLocales', $configuredLocales);
        $this->set('title', __('Media Library'));
    }

    // -------------------------------------------------------------------------
    // Branding (logo + favicon)
    // -------------------------------------------------------------------------

    /** Extensions accepted for logo/favicon uploads (SVG preferred; not .ico). */
    private const BRANDING_ALLOWED_EXT = ['svg', 'png', 'jpg', 'jpeg', 'webp'];

    /** Shipped OSC defaults, keyed by slot. */
    private const BRANDING_DEFAULTS = [
        'logo'    => '/img/logo.svg',
        'favicon' => '/img/favicon.svg',
    ];

    /**
     * Branding page — replace the site logo and favicon. Both are stored as
     * CmsMediaItems named `logo` / `favicon`, so the {{img.logo}} token in the
     * site banner and the favicon <link> resolve to them.
     */
    public function branding(): void
    {
        $items = $this->_brandingItems();
        $this->set('logo', $items['logo']);
        $this->set('favicon', $items['favicon']);
        $this->set('defaults', self::BRANDING_DEFAULTS);
        $this->set('title', __('Branding'));
    }

    /** POST /admin/branding/upload — replace one branding slot (logo|favicon). */
    public function uploadBranding(): Response
    {
        $this->request->allowMethod('post');
        $slot = (string)$this->request->getData('slot');
        if (!isset(self::BRANDING_DEFAULTS[$slot])) {
            $this->Flash->error(__('Unknown branding item.'));

            return $this->redirect(['action' => 'branding']);
        }

        $stored = $this->_storeMediaFile(
            $this->request->getUploadedFile('media_file'),
            1,
            self::BRANDING_ALLOWED_EXT,
        );
        if (is_string($stored)) {
            $this->Flash->error($stored);

            return $this->redirect(['action' => 'branding']);
        }
        $this->_upsertBrandingItem($slot, $stored);

        $this->Flash->success($slot === 'logo' ? __('The logo has been updated.') : __('The favicon has been updated.'));

        return $this->redirect(['action' => 'branding']);
    }

    /** POST /admin/branding/reset — restore one slot to the shipped OSC default. */
    public function resetBranding(): Response
    {
        $this->request->allowMethod('post');
        $slot = (string)$this->request->getData('slot');
        if (!isset(self::BRANDING_DEFAULTS[$slot])) {
            $this->Flash->error(__('Unknown branding item.'));

            return $this->redirect(['action' => 'branding']);
        }

        $path = self::BRANDING_DEFAULTS[$slot];
        $this->_upsertBrandingItem($slot, [
            'file_name' => basename($path),
            'file_path' => $path,
            'mime_type' => 'image/svg+xml',
            'file_size' => (int)(@filesize(WWW_ROOT . ltrim($path, '/')) ?: 0),
        ]);

        $this->Flash->success($slot === 'logo'
            ? __('The logo has been reset to the default.')
            : __('The favicon has been reset to the default.'));

        return $this->redirect(['action' => 'branding']);
    }

    /**
     * @return array{logo: ?\Cake\Datasource\EntityInterface, favicon: ?\Cake\Datasource\EntityInterface}
     */
    private function _brandingItems(): array
    {
        $out = ['logo' => null, 'favicon' => null];
        foreach ($this->fetchTable('CmsMediaItems')->find('translations')->all() as $item) {
            // `name` is a translated field (EAV); under the defaultLocale=''
            // strategy $item->name is null, so read it from _translations the
            // same way AppController resolves the {{img.*}} tokens.
            $name = null;
            foreach ((array)$item->get('_translations') as $t) {
                if (!empty($t->name)) {
                    $name = $t->name;
                    break;
                }
            }
            if ($name !== null && array_key_exists($name, $out)) {
                $out[$name] = $item;
            }
        }

        return $out;
    }

    /**
     * Create or update the CmsMediaItem named $slot with the given file attributes.
     * Deletes the previously-uploaded file when it lived under /media (not a shipped default).
     *
     * @param array<string, mixed> $attrs
     */
    private function _upsertBrandingItem(string $slot, array $attrs): void
    {
        $table    = $this->fetchTable('CmsMediaItems');
        $existing = $this->_brandingItems()[$slot] ?? null;

        if ($existing) {
            $oldPath  = (string)$existing->file_path;
            $existing = $table->patchEntity($existing, $attrs, ['accessibleFields' => CmsMediaItem::FILE_FIELDS]);
            if ($table->save($existing)) {
                $this->_deleteMediaFile($oldPath);
            }

            return;
        }

        $locales      = Configure::read('App.configuredLocales', ['en']);
        $translations = [];
        foreach ($locales as $loc) {
            $translations[$loc] = ['name' => $slot, 'description' => ucfirst($slot)];
        }
        $item = $table->newEntity(
            ['_translations' => $translations, 'cms_media_item_type_id' => 1] + $attrs,
            ['accessibleFields' => CmsMediaItem::FILE_FIELDS],
        );
        $table->save($item);
    }

    /**
     * Bulk import — receives multiple files + parallel name/description arrays, saves all.
     * Returns JSON so the JS confirmation screen can handle success/errors.
     */
    public function importMedia(): void
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        $uploadedFiles = $this->request->getUploadedFiles();
        $files = $uploadedFiles['files'] ?? [];
        $names = (array)$this->request->getData('names', []);
        $descs = (array)$this->request->getData('descs', []);

        // Detect PHP silently dropping the POST body when post_max_size is exceeded
        if (empty($files) && empty($names)) {
            $contentLength = (int)$this->request->getHeaderLine('Content-Length');
            if ($contentLength > 0) {
                $limit = ini_get('post_max_size');
                // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                $tooLarge = __('Upload rejected: total size exceeds the server limit of {0}. Try uploading fewer files at once.', $limit);
                $this->response = $this->_json([
                    'saved'  => 0,
                    'errors' => [$tooLarge],
                    'redirect' => '/admin/media',
                ]);
                return;
            }
        }

        $table             = $this->fetchTable('CmsMediaItems');
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $primaryLocale     = $configuredLocales[0] ?? 'en';
        // tr[fileIdx][locale][name|description] — sent by the JS confirmation form
        $tr         = (array)$this->request->getData('tr', []);
        $savedCount = 0;
        $errors     = [];

        foreach ($files as $i => $file) {
            if (!$file || $file->getError() !== UPLOAD_ERR_OK) {
                $errors[] = __('File #{0}: upload error.', $i + 1);
                continue;
            }

            $localeData    = $tr[$i] ?? [];
            $primaryName   = trim($localeData[$primaryLocale]['name'] ?? ($names[$i] ?? ''));
            if ($primaryName === '') {
                $errors[] = __('File #{0}: name is required.', $i + 1);
                continue;
            }

            $stored = $this->_storeMediaFile($file);
            if (is_string($stored)) {
                $errors[] = __('"{0}": {1}', $primaryName, $stored);
                continue;
            }

            // Build translations: use submitted per-locale data, fall back to primary name for missing locales
            $translations = [];
            foreach ($configuredLocales as $locale) {
                $translations[$locale] = [
                    'name'        => trim($localeData[$locale]['name'] ?? $primaryName),
                    'description' => trim($localeData[$locale]['description'] ?? ''),
                ];
            }

            $item = $table->newEntity(
                ['_translations' => $translations] + $stored,
                ['accessibleFields' => CmsMediaItem::FILE_FIELDS],
            );

            if ($table->save($item)) {
                $savedCount++;
            } else {
                $this->_deleteMediaFile($stored['file_path']);
                $errors[] = __('"{0}": could not save.', $primaryName);
            }
        }

        $this->response = $this->_json([
            'saved'    => $savedCount,
            'errors'   => $errors,
            'redirect' => '/admin/media',
        ]);
    }

    /**
     * Edit a media item's name / description, and optionally replace the file.
     */
    public function editMedia(int $id): ?Response
    {
        $table             = $this->fetchTable('CmsMediaItems');
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $item              = $table->find('translations')->where(['CmsMediaItems.id' => $id])->firstOrFail();

        if ($this->request->is(['post', 'put', 'patch'])) {
            $item = $table->patchEntity($item, $this->request->getData());

            $file = $this->request->getUploadedFile('media_file');
            $oldPath = null;
            if ($file && $file->getError() === UPLOAD_ERR_OK) {
                $stored = $this->_storeMediaFile($file, (int)($item->cms_media_item_type_id ?? 1));
                if (is_string($stored)) {
                    $this->Flash->error($stored);
                    $this->set(compact('item', 'configuredLocales'));
                    $this->set('title', __('Edit Media: {0}', $item->name));

                    return null;
                }
                $oldPath = (string)$item->file_path;
                $item->patch($stored, ['guard' => false]);
            }

            if ($table->save($item)) {
                if ($oldPath !== null) {
                    $this->_deleteMediaFile($oldPath);
                }
                $this->Flash->success(__('Media item saved.'));

                return $this->redirect(['action' => 'media']);
            }
            if ($oldPath !== null) {
                $this->_deleteMediaFile((string)$item->file_path);
                $item->set('file_path', $oldPath);
            }
            $this->Flash->error(__('Media item could not be saved. Please try again.'));
        }

        $this->set(compact('item', 'configuredLocales'));
        $this->set('title', __('Edit Media: {0}', $item->name));

        return null;
    }

    /**
     * Delete a media item and its file on disk (POST only).
     */
    public function deleteMedia(int $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);

        $table    = $this->fetchTable('CmsMediaItems');
        $item     = $table->get($id);
        $name     = $item->name;

        if ($table->delete($item)) {
            $this->_deleteMediaFile((string)$item->file_path);
            $this->Flash->success(__('"{0}" has been deleted.', $name));
        } else {
            $this->Flash->error(__('Media item could not be deleted.'));
        }

        return $this->redirect(['action' => 'media']);
    }

    // -------------------------------------------------------------------------
    // Static Page Content (About, Contact)
    // -------------------------------------------------------------------------

    /**
     * Edit the About and Contact page content stored in site_strings.
     */
    public function pageContent(): ?Response
    {
        $stringsTable = $this->fetchTable('CmsTokens');
        $keys = ['page.about', 'page.contact'];

        $strings = $stringsTable->find('translations')
            ->where(['CmsTokens.token_key IN' => $keys])
            ->all()
            ->indexBy('token_key')
            ->toArray();

        if ($this->request->is(['patch', 'post', 'put'])) {
            $saved = true;

            $pageLocales = Configure::read('App.configuredLocales', ['en']);
            foreach ($keys as $key) {
                $values = [];
                foreach ($pageLocales as $loc) {
                    $values[$loc] = (string)$this->request->getData($key . '_' . $loc, '');
                }
                $saved = (new ContentTokens())->write($key, $values, 'page') && $saved;
            }

            if ($saved) {
                $this->Flash->success(__('Page content saved.'));

                return $this->redirect('/admin/pages');
            }
            $this->Flash->error(__('Could not save page content. Please try again.'));
        }

        $this->set('strings', $strings);
        $this->set('title', __('Static Page Content'));

        return null;
    }

    // -------------------------------------------------------------------------
    // Site Styles
    // -------------------------------------------------------------------------

    /**
     * Site Styles editor — Monaco CSS editor that saves to DB and deploys to webroot/css/custom.css
     */
    public function siteStyles(): ?Response
    {
        $table = $this->fetchTable('SiteStyles');
        $siteStyle = $table->find()->where(['style_key' => 'custom'])->first();
        if (!$siteStyle) {
            $siteStyle = $table->newEntity(['style_key' => 'custom', 'css_content' => '', 'deployed_hash' => null]);
        }

        if ($this->request->is(['post', 'put', 'patch'])) {
            $cssContent = $this->request->getData('css_content', '');
            $siteStyle->css_content = $cssContent;

            // Resolve tokens and write to file
            $deployError = null;
            $deployed = false;
            try {
                $resolvedCss = $this->_resolveStyleTokens($cssContent);
                $cssFile = WWW_ROOT . 'css' . DS . 'custom.css';
                if (file_put_contents($cssFile, $resolvedCss) === false) {
                    $deployError = __('Could not write CSS file to disk. Check file permissions on webroot/css/.');
                } else {
                    $siteStyle->deployed_hash = hash('sha256', $resolvedCss);
                    $deployed = true;
                }
            } catch (Exception $e) {
                $deployError = $e->getMessage();
            }

            if ($table->save($siteStyle)) {
                if ($deployed) {
                    $this->Flash->success(__('Styles saved and deployed successfully.'));
                } else {
                    $this->Flash->warning(__('Styles saved to database but could not deploy to disk: {0}', $deployError));
                }
            } else {
                $this->Flash->error(__('Styles could not be saved.'));
            }

            return $this->redirect(['action' => 'siteStyles']);
        }

        // Sync status: compare deployed_hash to current file hash
        $syncStatus = 'unknown'; // 'synced', 'out-of-sync', 'no-file', 'unknown'
        $cssFile = WWW_ROOT . 'css' . DS . 'custom.css';
        if ($siteStyle->deployed_hash !== null) {
            if (!file_exists($cssFile)) {
                $syncStatus = 'no-file';
            } else {
                $resolvedCss = $this->_resolveStyleTokens($siteStyle->css_content);
                $currentHash = hash('sha256', $resolvedCss);
                $syncStatus = $currentHash === $siteStyle->deployed_hash ? 'synced' : 'out-of-sync';
            }
        }

        $colorTokens = $this->fetchTable('CmsTokens')
            ->find('translations')->where(['CmsTokens.type' => 'color'])
            ->orderBy(['CmsTokens.token_key' => 'ASC'])->all()->toList();

        $mediaItems = $this->fetchTable('CmsMediaItems')
            ->find('translations')->orderBy(['CmsMediaItems_name_translation.content' => 'ASC'])->all()->toList();

        $this->set(compact('siteStyle', 'colorTokens', 'mediaItems', 'syncStatus'));
        $this->set('title', __('Site Styles'));

        return null;
    }

    /**
     * Re-deploy the stored CSS to disk without editing (e.g. after a container restart wiped the file).
     */
    public function deploySiteStyles(): ?Response
    {
        $this->request->allowMethod(['post']);
        if ($this->_redeploySiteStyles()) {
            $this->Flash->success(__('Styles re-deployed to disk successfully.'));
        } else {
            $this->Flash->error(__('Could not deploy styles. Ensure styles exist and webroot/css/ is writable.'));
        }

        return $this->redirect(['action' => 'siteStyles']);
    }

    /**
     * Whether a token key is referenced by the deployed ('custom') site styles.
     */
    private function _tokenUsedInSiteStyles(string $tokenKey): bool
    {
        $siteStyle = $this->fetchTable('SiteStyles')
            ->find()->where(['style_key' => 'custom'])->select(['css_content'])->first();

        return $siteStyle !== null
            && str_contains($siteStyle->css_content ?? '', '{{' . $tokenKey . '}}');
    }

    /**
     * Re-resolve tokens from the stored 'custom' site style and write the
     * deployed webroot/css/custom.css. Returns true on success.
     *
     * Shared by deploySiteStyles() and editToken() so token edits and manual
     * redeploys stay in sync.
     */
    private function _redeploySiteStyles(): bool
    {
        $table = $this->fetchTable('SiteStyles');
        $siteStyle = $table->find()->where(['style_key' => 'custom'])->first();
        if (!$siteStyle) {
            return false;
        }

        try {
            $resolvedCss = $this->_resolveStyleTokens($siteStyle->css_content);
            $cssFile = WWW_ROOT . 'css' . DS . 'custom.css';
            if (file_put_contents($cssFile, $resolvedCss) === false) {
                return false;
            }
            $siteStyle->deployed_hash = hash('sha256', $resolvedCss);
            $table->save($siteStyle);

            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Replace {{token}} placeholders in CSS with their language-neutral (en) values (see StyleTokens).
     */
    private function _resolveStyleTokens(string $css): string
    {
        return (new StyleTokens())->resolve($css);
    }
}
