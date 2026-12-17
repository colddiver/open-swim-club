<?php
declare(strict_types=1);

namespace App\Controller;

use App\Lib\WebAddress;
use App\Model\Entity\User;
use App\Model\Table\UsersTable;
use App\Service\PasswordPolicy;
use App\Service\SetupAccess;
use Cake\Controller\Controller;
use Cake\Event\EventInterface;
use Cake\Http\Response;
use Cake\I18n\DateTime;

/**
 * First-run setup wizard (4 steps).
 *
 * Step 1 — Language selection   (/setup)
 * Step 2 — Site information     (/setup/site-info)
 * Step 3 — Admin account        (/setup/admin-user)
 * Step 4 — Run setup            (/setup/run)  ← execution only, no form
 *
 * This controller does NOT extend AppController because AppController tries
 * to load Seasons, SiteSettings, etc. which may not yet exist.
 *
 * @property \Authentication\Controller\Component\AuthenticationComponent $Authentication
 */
class SetupController extends Controller
{
    public function initialize(): void
    {
        parent::initialize();
        $this->loadComponent('Flash');
        $this->loadComponent('Authentication.Authentication');
        $this->viewBuilder()->setLayout('setup');
    }

    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->Authentication->allowUnauthenticated([
            'index', 'languageSelect',
            'siteInfo',
            'adminUser',
            'run',
            'complete',
            'unlock',
        ]);

        // The result is set on the event: one that is returned would not stop the action for long.
        $to = null;
        if (!SetupAccess::isOpen()) {
            $to = '/';
        } elseif (
            !in_array($this->request->getParam('action'), ['index', 'unlock'], true)
            && !SetupAccess::accepts($this->request->getSession()->read(SetupAccess::SESSION))
        ) {
            $to = '/setup';
        }
        if ($to !== null) {
            $event->setResult($this->redirect($to));
            $event->stopPropagation();
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Step 1 — Language selection
    // ─────────────────────────────────────────────────────────────────────────

    public function index(): void
    {
        if (!SetupAccess::accepts($this->request->getSession()->read(SetupAccess::SESSION))) {
            $this->viewBuilder()->setTemplate('locked');
            $this->set('title', __('Welcome'));

            return;
        }
        $this->set('step', 1);
        $this->set('title', __('Welcome'));
    }

    /** The code of a site that was reset. */
    public function unlock(): Response
    {
        $this->request->allowMethod('post');
        $code = $this->request->getData('code');
        if (SetupAccess::accepts($code)) {
            $this->request->getSession()->write(SetupAccess::SESSION, trim((string)$code));
        } else {
            $this->Flash->error(__('That is not the code.'));
        }

        return $this->redirect('/setup');
    }

    /** POST handler for step 1 */
    public function languageSelect(): ?Response
    {
        if ($this->request->is('post')) {
            $locales = $this->request->getData('locales') ?? ['en'];
            if (!is_array($locales) || empty($locales)) {
                $locales = ['en'];
            }
            if (!in_array('en', $locales, true)) {
                array_unshift($locales, 'en');
            }
            $this->request->getSession()->write('setup.locales', array_values($locales));

            return $this->redirect(['action' => 'siteInfo']);
        }

        return $this->redirect(['action' => 'index']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Step 2 — Site information
    // ─────────────────────────────────────────────────────────────────────────

    public function siteInfo(): ?Response
    {
        if (!$this->request->getSession()->read('setup.locales')) {
            return $this->redirect(['action' => 'index']);
        }

        if ($this->request->is('post')) {
            $address = WebAddress::site($this->request->getData('full_base_url'));
            if ($address === null) {
                $this->Flash->error(__('Type the address of the site in full, e.g. https://www.yourclub.ca'));
                $this->_setSiteInfoVars($this->request->getData());

                return null;
            }
            $this->request->getSession()->write(
                'setup.siteInfo',
                ['full_base_url' => $address] + $this->request->getData(),
            );

            // Run migrations and seed reference data here so that the gender
            // selector (and any other seeded lookups) are populated on step 3.
            try {
                $locales = $this->request->getSession()->read('setup.locales') ?? ['en'];
                $this->_runMigrations();
                // Flush the schema cache so the seeder sees the freshly-migrated
                // column types rather than anything cached from a previous run.
                \Cake\Cache\Cache::clear('_cake_model_');
                $this->_seedDatabase($locales);
            } catch (\Exception $e) {
                $this->Flash->error(__('Database initialisation failed: {0}', $e->getMessage()));
                $this->_setSiteInfoVars($this->request->getData());

                return null;
            }

            return $this->redirect(['action' => 'adminUser']);
        }

        $this->_setSiteInfoVars($this->request->getSession()->read('setup.siteInfo') ?? []);

        return null;
    }

    /**
     * @param array<string, mixed> $formData What was typed, or nothing yet.
     */
    private function _setSiteInfoVars(array $formData): void
    {
        // As the browser asked for it, which somebody can put right: behind a proxy the name is the
        // visitor's and the scheme is what the proxy says.
        $scheme = $this->request->getHeaderLine('X-Forwarded-Proto') === 'https' ? 'https' : $this->request->scheme();
        $formData += ['full_base_url' => $scheme . '://' . $this->request->host()];
        $this->set('step', 2);
        $this->set('title', __('Site Information'));
        $this->set('locales', $this->request->getSession()->read('setup.locales'));
        $this->set('formData', $formData);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Step 3 — Admin account
    // ─────────────────────────────────────────────────────────────────────────

    public function adminUser(): ?Response
    {
        if (!$this->request->getSession()->read('setup.siteInfo')) {
            return $this->redirect(['action' => 'siteInfo']);
        }

        if ($this->request->is('post')) {
            $data = $this->request->getData();

            // Client-side password match is also validated here
            if (($data['password'] ?? '') !== ($data['password_confirm'] ?? '')) {
                $this->Flash->error(__('Passwords do not match.'));
                $this->set('step', 3);
                $this->set('title', __('Admin Account'));
                $this->set('formData', $data);
                $this->_setGendersVar();

                return null;
            }

            // The first account on the site is a superuser; hold it to the same policy as every
            // other password (audit finding F17). Full validation still runs again in run().
            $policyError = PasswordPolicy::errorFor($data['password'] ?? null);
            if ($policyError === null && !preg_match(User::USERNAME_PATTERN, (string)($data['username'] ?? ''))) {
                $policyError = UsersTable::usernameMessage();
            }
            if ($policyError !== null) {
                $this->Flash->error($policyError);
                $this->set('step', 3);
                $this->set('title', __('Admin Account'));
                $this->set('formData', $data);
                $this->_setGendersVar();

                return null;
            }

            $this->request->getSession()->write('setup.adminUser', $data);

            return $this->redirect(['action' => 'run']);
        }

        $this->set('step', 3);
        $this->set('title', __('Admin Account'));
        $this->set('formData', []);
        $this->_setGendersVar();

        return null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Step 4 — Execute setup (no form)
    // ─────────────────────────────────────────────────────────────────────────

    public function run(): ?Response
    {
        $locales   = $this->request->getSession()->read('setup.locales');
        $siteInfo  = $this->request->getSession()->read('setup.siteInfo');
        $adminData = $this->request->getSession()->read('setup.adminUser');

        if (!$locales || !$siteInfo || !$adminData) {
            return $this->redirect(['action' => 'index']);
        }

        try {
            // 1. Run all pending migrations (creates tables / applies schema changes)
            $this->_runMigrations();

            // 2. Seed all reference data (genders, theme blocks, tokens, etc.)
            $this->_seedDatabase($locales);

            // 3. Write site settings from wizard inputs
            $this->_seedSiteSettings($siteInfo, $locales);

            // 3b. Install default branding (logo + favicon) media items so the
            // seeded site banner and styles ({{img.logo}}) resolve out of the box.
            (new \App\Command\InstallBrandingDefaultsCommand())->install(false, $locales);

            // 4. Create the first superuser (genders are now seeded)
            $user = $this->_createAdminUser($adminData, $locales);

            // 5. Log the admin in immediately
            $this->Authentication->setIdentity($user);

            $this->request->getSession()->delete('setup');
            $this->request->getSession()->delete(SetupAccess::SESSION);
            SetupAccess::finish();
            $this->Flash->success(__('Setup complete! Welcome to your new site.'));

            return $this->redirect('/admin');
        } catch (\Exception $e) {
            $this->Flash->error(__('Setup failed: {0}', $e->getMessage()));

            return $this->redirect(['action' => 'index']);
        }
    }

    public function complete(): void
    {
        $this->set('step', 4);
        $this->set('title', __('Setup Complete'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Private helpers
    // ─────────────────────────────────────────────────────────────────────────

    private function _runMigrations(): void
    {
        (new \Migrations\Migrations())->migrate();
    }

    /**
     * Seed all reference data via CakePHP's native seed runner.
     *
     * Publishes the chosen locales to Configure so the AppSeed-based seeds write
     * translations for exactly those locales. The runner executes in-process,
     * so Configure is shared with the seeds.
     *
     * @param string[] $locales
     */
    private function _seedDatabase(array $locales): void
    {
        \Cake\Core\Configure::write('App.configuredLocales', $locales);
        (new \Migrations\Migrations())->seed();
    }

    private function _seedSiteSettings(array $data, array $locales): void
    {
        $table = $this->fetchTable('SiteSettings');

        // site_name / site_title / site_description are now locale-keyed arrays
        // (e.g. $data['site_name']['en'], $data['site_name']['fr']).
        // SiteSettings stores the English (primary) value for each.
        $primaryName  = $data['site_name']['en']        ?? ($data['site_name']        ?? '');
        $primaryTitle = $data['site_title']['en']       ?? ($data['site_title']       ?? '');
        $primaryDesc  = $data['site_description']['en'] ?? ($data['site_description'] ?? '');

        $mapping = [
            'name'        => $primaryName,
            'title'       => $primaryTitle,
            'description' => $primaryDesc,
            'creator'     => $data['site_creator'] ?? '',
            'timezone'    => $data['site_timezone'] ?? 'UTC',
            // Links in emails are built on it, never on the name a request gives the site.
            'full_base_url' => $data['full_base_url'] ?? '',
            'locales'     => json_encode(array_values($locales)),
        ];

        foreach ($mapping as $key => $value) {
            $existing = $table->find()->where(['setting_key' => $key])->first();
            if ($existing) {
                $existing->setting_value = $value;
                $table->save($existing);
            } else {
                $table->save($table->newEntity(
                    ['setting_key' => $key, 'setting_value' => $value],
                    ['accessibleFields' => ['*' => true]]
                ));
            }
        }

        // Write each locale's club name into the site.name token.
        $namesByLocale = is_array($data['site_name'] ?? null)
            ? $data['site_name']
            : array_fill_keys($locales, $primaryName);

        $enName = $namesByLocale['en'] ?? $primaryName;
        try {
            $tokensTable = $this->fetchTable('CmsTokens');
            $nameToken   = $tokensTable->find('translations')
                ->where(['CmsTokens.token_key' => 'site.name'])
                ->first();
            if ($nameToken) {
                $trans = [];
                foreach ($locales as $loc) {
                    $locName = trim($namesByLocale[$loc] ?? '');
                    $trans[$loc] = new \Cake\ORM\Entity(['value' => $locName !== '' ? $locName : $enName]);
                }
                $nameToken->set('_translations', $trans);
                $tokensTable->save($nameToken);
            }
        } catch (\Exception) {
            // Non-fatal — admin can update the token manually
        }
    }

    private function _createAdminUser(array $data, array $locales): \CakeDC\Users\Model\Entity\User
    {
        $usersTable = $this->fetchTable('CakeDC/Users.Users');

        $entity = $usersTable->newEntity([
            'username'    => $data['username'],
            'email'       => $data['email'],
            'password'    => $data['password'],
            'first_name'  => $data['first_name'],
            'last_name'   => $data['last_name'],
            'swim_gender_id' => $data['swim_gender_id'] ?? null,
            'date_of_birth' => !empty($data['date_of_birth']) ? $data['date_of_birth'] : null,
            'phone'       => $data['phone']        ?? null,
            // Account state
            'active'           => true,
            'is_superuser'     => true,
            'role'             => 'user',
            'tos_date'         => DateTime::now(),
            'activation_date'  => DateTime::now(),
            // Clear any token fields so no verification step is needed
            'token'            => null,
            'token_expires'    => null,
            // No privacy policy at first-run
            'privacy_policy_id' => null,
        ], [
            'validate'          => 'setup',        // uses validationSetup ruleset
            'accessibleFields'  => ['*' => true],
        ]);

        if ($entity->hasErrors()) {
            throw new \RuntimeException(
                __('Admin user validation failed: {0}', json_encode($entity->getErrors()))
            );
        }

        // Temporarily remove WhoDidIt — no auth identity exists yet
        if ($usersTable->hasBehavior('WhoDidIt')) {
            $usersTable->removeBehavior('WhoDidIt');
        }

        $saved = $usersTable->save($entity, ['checkRules' => false]);

        if ($usersTable->hasBehavior('WhoDidIt') === false) {
            try {
                $usersTable->addBehavior('WhoDidIt');
            } catch (\Exception) {
                // Defensive only — the behaviour may already be attached by another
                // code path. Nothing to report either way.
            }
        }

        if (!$saved) {
            throw new \RuntimeException(
                __('Could not create admin user: {0}', json_encode($entity->getErrors()))
            );
        }

        return $entity;
    }

    /**
     * Load genders for the admin user form's gender selector.
     */
    private function _setGendersVar(): void
    {
        try {
            $genders = $this->fetchTable('SwimGenders')
                ->find('translations')
                ->where(['applies_to_individuals' => true])
                ->all()->toList();
        } catch (\Exception) {
            $genders = [];
        }
        $this->set('genders', $genders);
    }
}
