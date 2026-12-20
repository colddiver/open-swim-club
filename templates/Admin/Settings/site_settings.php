<?php
/**
 * @var \App\View\AppView $this
 * @var array $stripeWebhook
 * @var array $stripeHealth
 * @var array|null $stripeProbe
 * @var list<string> $internalSettingKeys Bookkeeping rows the webhook handler keeps; not for editing.
 * @var \App\Model\Entity\SiteSetting[] $settings
 * @var list<string> $withheldKeys Settings only a superuser has: a group left with none is not shown.
 *
 * Renders a single form for all site_settings rows, plus static inputs
 * for well-known keys that may not yet be in the DB.
 */

// Keys stored as JSON arrays
$jsonKeys = ['locales'];
// Keys rendered as password inputs
$passwordKeys = [];

// All settings keyed by setting_key for easy lookup
$settingMap = [];
foreach ($settings as $s) {
    $settingMap[$s->setting_key] = $s->setting_value ?? '';
}

// ── Well-known settings groups ─────────────────────────────────────────────
$groups = [
    __('Club Identity') => [
        'name'         => ['label' => __('Club Name'),                'help' => __('Displayed in the site header and used as the {{site.name}} token.')],
        'title'        => ['label' => __('Site Title (browser tab)'), 'help' => null],
        'description'  => ['label' => __('Site Description'),        'help' => __('Used in the HTML meta description tag.')],
        'creator'      => ['label' => __('Creator / Author'),         'help' => null],
        'club_email'   => ['label' => __('Club Generic Email'),       'help' => __('Used as the recipient for the contact form and club notifications.')],
        'full_base_url' => ['label' => __('Public Base URL'), 'html' => true, 'help' => __('The canonical public URL of this site, e.g. <code>https://www.yourclub.ca</code>. Required when the server runs behind a reverse proxy (the app would otherwise generate links using the internal host). Used as the <code>{{site.url}}</code> token in campaign emails and as the base for all absolute links.')],
    ],
    __('Localisation') => [
        'timezone' => ['label' => __('Timezone'),   'help' => __('Server timezone for date display.'), 'type' => 'timezone'],
        'locales'  => ['label' => __('Languages'),  'help' => __('Languages available on the site.'),  'type' => 'locales'],
        'currency' => ['label' => __('Currency'),   'help' => __('ISO 4217 currency code used for all monetary displays (e.g. CAD, USD, EUR).'), 'type' => 'currency'],
    ],
    __('Geocoding (HERE API)') => [
        '_note' => '<div class="alert alert-info small mb-3">
            <strong>' . __('Setup instructions') . '</strong><br>
            ' . __('A free HERE API key is required for address autocomplete and location lookup.') . '
            <ol class="mb-0 mt-1">
                <li>' . __('Sign in or create a free account at <a href="https://platform.here.com/" target="_blank" rel="noopener">platform.here.com</a>.') . '</li>
                <li>' . __('Go to <strong>Access Manager → Apps</strong> and create a new app.') . '</li>
                <li>' . __('Under your app, click <strong>Create API key</strong> and copy the key below.') . '</li>
                <li>' . __('The free tier allows 250,000 transactions/month — more than sufficient for a club site.') . '</li>
            </ol>
        </div>',
        'here_api_key'               => ['label' => __('HERE Geocoding API Key'),          'help' => __('Paste your HERE API key here. Required for address autocomplete on location forms.'), 'type' => 'encrypted'],
        'base_location_country_code' => ['label' => __('Base Location — Country Code'),   'help' => __('ISO 3-letter code, e.g. CAN. Constrains place searches to this country. Leave blank to search globally.')],
        'base_location_state'        => ['label' => __('Base Location — Province/State'), 'help' => __('Used for display only. Not currently sent to the HERE API as a filter.')],
    ],
    __('Swimming') => [
        'age_group_policy' => [
            'label'   => __('Age Group Policy'),
            'help'    => __('Determines which age is used to assign swimmers to age groups.'),
            'type'    => 'radio',
            'options' => [
                'dec31'             => __('Age on December 31 of the year the season starts (most common in masters swimming)'),
                'registration_date' => __('Age at the time of registration'),
            ],
        ],
        \App\Service\MeetEntries\EntryCorrections::SETTING => [
            'label'       => __('Meet entries made by the club'),
            'type'        => 'switch',
            'switchLabel' => __('Let swimmers correct the events and seed times the club entered for them'),
            'help'        => __('Off by default: the club decides what is swum, as a children’s club usually does. On, a swimmer can change them from their payment link until they pay, or until the meet’s deadline for changes, within the meet’s rules; what they owe follows.'),
        ],
    ],
    __('Swim Times') => [
        '_note' => '<div class="alert alert-info small mb-3">
            ' . __('Swimmers can link their own account to a swim-times service — Masters Swimming Ontario, for instance — and pull their results in themselves, without anybody at the club typing them.') . '
            <br><br>' . __('Turn it off and the club keeps full control: only an administrator can import times, and members see no linking option at all. Nothing already imported is affected either way.') . '
        </div>',
        'swim.member_fetch_enabled' => [
            'label'       => __('Members may fetch their own times'),
            'type'        => 'switch',
            'switchLabel' => __('Let members link an account and fetch their times'),
            'help'        => __('Off by default. This does not change who may see times, only who may go and get them.'),
        ],
    ],
    __('Payments (Stripe)') => [
        '_note' => '<div class="alert alert-info small mb-3">
            <strong>' . __('Setup instructions') . '</strong><br>
            ' . __('Stripe processes all credit and debit card payments on the site.') . '
            <ol class="mb-0 mt-1">
                <li>' . __('Sign in at <a href="https://dashboard.stripe.com/" target="_blank" rel="noopener">dashboard.stripe.com</a> and go to <strong>Developers → API keys</strong>.') . '</li>
                <li>' . __('Copy the <strong>Publishable key</strong> (pk_live_…) and <strong>Secret key</strong> (sk_live_…) into the fields below.') . '</li>
                <li>' . __('Save the keys, then use the webhook check below — it can register the endpoint and store its signing secret for you, so there is nothing to copy by hand.') . '</li>
                <li>' . __('<strong>Test mode keys</strong> (pk_test_… / sk_test_…) in these fields make the whole site a sandbox: every payment, membership and store order is make-believe and no money moves. Use them to try the site before it goes live, then switch to live keys. To rehearse a meet while members pay for real, use the test-payment keys instead.') . '</li>
            </ol>
        </div>',
        'stripe_publishable_key' => ['label' => __('Stripe Publishable Key'),  'help' => __('Starts with pk_live_ or pk_test_. Embedded in the payment form JavaScript — safe to expose publicly.'), 'type' => 'api-key'],
        'stripe_secret_key'      => ['label' => __('Stripe Secret Key'),       'help' => __('Starts with sk_live_ or sk_test_.'), 'type' => 'encrypted'],
        'stripe_webhook_secret'  => ['label' => __('Stripe Webhook Secret'),   'help' => __('Starts with whsec_. Found in your Stripe Dashboard under Developers → Webhooks → your endpoint.'), 'type' => 'encrypted'],
        'stripe_test_secret_key' => ['label' => __('Test-payment key (test mode)'), 'help' => __('Optional. A test-mode secret key (sk_test_…) from the same Stripe account. The site uses it to make a test payment at every restart and when asked, and refunds it at once, and test meets take their payments with it; no money moves. It is never used for a real meet or any other member payment.'), 'type' => 'encrypted'],
        \App\Service\SandboxStripe::PUBLISHABLE_SETTING => ['label' => __('Test-payment publishable key (test mode)'), 'help' => __('Optional. The test-mode publishable key (pk_test_…) that goes with the test-payment key. With both, a test meet takes payment by the provider\'s test card, so the whole entry workflow can be tried and no money moves. Safe to expose publicly, like the live publishable key.'), 'type' => 'api-key'],
        \App\Service\SandboxStripe::WEBHOOK_SECRET_SETTING => ['label' => __('Sandbox webhook signing secret (test mode)'), 'help' => __('Optional. Starts with whsec_. The Sandbox webhook card below registers the endpoint and fills this in for you; paste one only if you registered the sandbox address yourself.'), 'type' => 'encrypted'],
    ],
    __('Email (SMTP)') => [
        '_note' => '<div class="alert alert-info small mb-3">
            <strong>' . __('How SMTP settings work') . '</strong><br>
            ' . __('When these settings are saved, they override the server-level SMTP configuration (<code>.env</code> / <code>app_local.php</code>) without requiring a restart. Leave all fields blank to fall back to the server configuration.') . '
            <br><br>' . __('The <strong>From Email</strong> and <strong>From Name</strong> fields control the sender identity shown to recipients. The username and password are encrypted in the database.') . '
        </div>',
        'smtp_host'        => ['label' => __('SMTP Host'),         'help' => __('e.g. smtp.mail.me.com or smtp.gmail.com')],
        'smtp_port'        => ['label' => __('SMTP Port'),         'help' => __('Common values: 587 (TLS/STARTTLS), 465 (SSL), 25 (unencrypted).')],
        'smtp_tls'         => ['label' => __('Use TLS'),           'help' => __('Enable STARTTLS encryption (recommended). Set to 1 to enable, 0 to disable.'), 'type' => 'radio',
                                'options' => ['1' => __('Enabled'), '0' => __('Disabled')]],
        'smtp_username'    => ['label' => __('SMTP Username'),     'help' => __('Usually your full email address.'), 'type' => 'encrypted'],
        'smtp_password'    => ['label' => __('SMTP Password'),     'help' => __('Stored encrypted in the database.'), 'type' => 'encrypted'],
        'smtp_from_email'  => ['label' => __('From Email'),        'help' => __('Sender address shown to recipients (e.g. noreply@yourclub.ca).')],
        'smtp_from_name'   => ['label' => __('From Name'),         'help' => __('Display name shown next to the sender address.')],
    ],
];

// Every zone PHP knows, over 400 of them: searched for, not scrolled through (FB-0048).
$timezones = DateTimeZone::listIdentifiers();
$timezoneOptions = array_combine($timezones, $timezones);
// A stored zone the list leaves out (an alias such as US/Eastern) is shown as it is, not
// replaced by whatever the box would have fallen back to.
$storedTimezone = (string)($settingMap['timezone'] ?? '');
if ($storedTimezone !== '' && !isset($timezoneOptions[$storedTimezone])) {
    $timezoneOptions = [$storedTimezone => $storedTimezone] + $timezoneOptions;
}

foreach ($groups as $groupLabel => $groupFields) {
    $groups[$groupLabel] = array_diff_key($groupFields, array_flip($withheldKeys));
    if (array_diff(array_keys($groups[$groupLabel]), ['_note']) === []) {
        unset($groups[$groupLabel]);
    }
}

$supportedLocales = [
    'en' => 'English',
    'fr' => 'Français',
];

// Active locales (stored as JSON array in DB)
$rawLocales = $settingMap['locales'] ?? '["en","fr"]';
$activeLocales = json_decode($rawLocales, true) ?: ['en', 'fr'];

// Collect all keys that are part of the well-known groups (to render "other" keys at bottom).
// Skip the special '_note' key used for per-group help blocks.
$knownKeys = [];
foreach ($groups as $groupFields) {
    foreach ($groupFields as $k => $opts) {
        if ($k !== '_note') {
            $knownKeys[] = $k;
        }
    }
}
$knownKeys = array_merge($knownKeys, $internalSettingKeys);
$otherSettings = array_filter($settings, fn($s) => !in_array($s->setting_key, $knownKeys, true));

// The groups on tabs, so nothing is a long scroll away. One form across every tab: Save saves
// them all. A group missing from here still shows, on the last tab, rather than vanish.
$tabs = [
    'general' => ['label' => __('General'), 'icon' => 'bi-house', 'groups' => [__('Club Identity'), __('Localisation')]],
    'swimming' => ['label' => __('Swimming'), 'icon' => 'bi-water', 'groups' => [__('Swimming'), __('Swim Times')]],
    'payments' => ['label' => __('Payments'), 'icon' => 'bi-credit-card', 'groups' => [__('Payments (Stripe)')]],
    'email' => ['label' => __('Email'), 'icon' => 'bi-envelope', 'groups' => [__('Email (SMTP)')]],
    'maps' => ['label' => __('Maps'), 'icon' => 'bi-geo-alt', 'groups' => [__('Geocoding (HERE API)')]],
];
$tabs = array_filter($tabs, fn(array $tab): bool => array_intersect($tab['groups'], array_keys($groups)) !== []);
$placed = array_merge(...array_values(array_column($tabs, 'groups')));
$unplaced = array_values(array_diff(array_keys($groups), $placed));
if ($unplaced !== [] || $otherSettings) {
    $tabs['other'] = ['label' => __('Other'), 'icon' => 'bi-three-dots', 'groups' => $unplaced];
}
// The AI settings are superusers' and have their own screen (Admin/AiController); the tab only
// leads there, so this form never carries them.
$isSuperuser = \App\Auth\Staff::isSuperuser($this->request->getAttribute('identity'));
?>

<form method="post" id="site-settings-form" action="<?= $this->Url->build(['action' => 'siteSettings']) ?>">
    <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>

<div class="row">
    <div class="col-lg-8">

        <ul class="nav nav-tabs mb-3" id="settings-tabs" role="tablist">
            <?php $first = true; foreach ($tabs as $tabKey => $tab): ?>
            <li class="nav-item" role="presentation">
                <button class="nav-link<?= $first ? ' active' : '' ?>" id="tab-<?= h($tabKey) ?>" data-bs-toggle="tab"
                        data-bs-target="#pane-<?= h($tabKey) ?>" type="button" role="tab"
                        aria-controls="pane-<?= h($tabKey) ?>" aria-selected="<?= $first ? 'true' : 'false' ?>">
                    <i class="bi <?= h($tab['icon']) ?> me-1" aria-hidden="true"></i><?= h($tab['label']) ?>
                </button>
            </li>
            <?php $first = false; endforeach; ?>
            <?php if ($isSuperuser): ?>
            <li class="nav-item ms-auto">
                <?= $this->Html->link(
                    '<i class="bi bi-stars me-1" aria-hidden="true"></i>' . h(__('AI assistance')) . ' <i class="bi bi-box-arrow-up-right small" aria-hidden="true"></i>',
                    ['controller' => 'Ai', 'action' => 'index'],
                    ['class' => 'nav-link', 'escapeTitle' => false, 'title' => __('Its own page, for superusers')],
                ) ?>
            </li>
            <?php endif; ?>
        </ul>

        <div class="tab-content">
        <?php $first = true; foreach ($tabs as $tabKey => $tab): ?>
        <div class="tab-pane fade<?= $first ? ' show active' : '' ?>" id="pane-<?= h($tabKey) ?>" role="tabpanel" aria-labelledby="tab-<?= h($tabKey) ?>" tabindex="0">
        <?php $first = false; foreach ($tab['groups'] as $groupLabel):
            $fields = $groups[$groupLabel] ?? null;
            if ($fields === null) {
                continue;
            } ?>
        <div class="card mb-4">
            <div class="card-header">
                <h3 class="card-title"><?= h($groupLabel) ?></h3>
            </div>
            <div class="card-body">
                <?php if (!empty($fields['_note'])): ?>
                <?= $fields['_note'] ?>
                <?php endif; ?>
                <?php foreach ($fields as $key => $opts):
                    if ($key === '_note') continue;
                    $value    = $settingMap[$key] ?? '';
                    $type     = $opts['type'] ?? (in_array($key, $passwordKeys) ? 'password' : 'text');
                    $hint     = $opts['help'] ?? null;
                    $inputId  = 'setting-' . h($key);
                ?>
                <div class="mb-3">
                    <label for="<?= $inputId ?>" class="form-label fw-semibold">
                        <?= h($opts['label']) ?>
                        <small class="text-muted ms-1"><code><?= h($key) ?></code></small>
                    </label>

                    <?php if ($type === 'timezone'): ?>
                        <?= $this->element('user_autocomplete', [
                            'name'        => 'settings[' . $key . ']',
                            'users'       => $timezoneOptions,
                            'selId'       => (string)$value,
                            'required'    => true,
                            'id'          => $inputId,
                            'class'       => '',
                            'placeholder' => __('Search time zones, e.g. Halifax or Europe/Paris…'),
                        ]) ?>
                        <?php
                        // The clock this setting produces, so it can be checked rather than
                        // assumed. Practice attendance and the stopwatch open and close
                        // against this time, not against the visitor's own clock.
                        $tzNow = null;
                        if (is_string($value) && $value !== '') {
                            try {
                                $tzNow = new \Cake\I18n\DateTime('now', $value);
                            } catch (\Throwable) {
                                $tzNow = null;
                            }
                        }
                        ?>
                        <div class="form-text">
                            <?php if ($tzNow !== null): ?>
                                <i class="bi bi-clock me-1"></i>
                                <?= __('It is currently {0} here.', h($tzNow->i18nFormat([IntlDateFormatter::FULL, IntlDateFormatter::SHORT]))) ?>
                                <?php if ($tzNow->format('H:i') !== date('H:i')): ?>
                                    <span class="text-muted">
                                        <?= __('The server clock reads {0}.', h((new \Cake\I18n\DateTime('now', date_default_timezone_get()))->i18nFormat([IntlDateFormatter::NONE, IntlDateFormatter::SHORT]))) ?>
                                    </span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-warning-emphasis">
                                    <i class="bi bi-exclamation-triangle me-1"></i>
                                    <?= __('No usable timezone is set, so times fall back to the server clock.') ?>
                                </span>
                            <?php endif; ?>
                        </div>

                    <?php elseif ($type === 'locales'): ?>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach ($supportedLocales as $code => $label):
                                $isEnglish = $code === 'en'; ?>
                            <div class="form-check">
                                <?php if ($isEnglish): ?>
                                <input type="hidden" name="settings[<?= h($key) ?>][]" value="en">
                                <?php endif; ?>
                                <input class="form-check-input" type="checkbox"
                                       name="settings[<?= h($key) ?>][]"
                                       id="locale-<?= h($code) ?>"
                                       value="<?= h($code) ?>"
                                       <?= in_array($code, $activeLocales, true) ? 'checked' : '' ?>
                                       <?= $isEnglish ? 'disabled' : '' ?>>
                                <label class="form-check-label" for="locale-<?= h($code) ?>">
                                    <span class="badge bg-secondary"><?= strtoupper(h($code)) ?></span>
                                    <?= h($label) ?>
                                    <?= $isEnglish ? '<small class="text-muted">(' . __('always on') . ')</small>' : '' ?>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        </div>

                    <?php elseif ($type === 'currency'): ?>
                        <?php
                        $currencies = [
                            'CAD' => 'CAD — Canadian Dollar',
                            'USD' => 'USD — US Dollar',
                            'EUR' => 'EUR — Euro',
                            'GBP' => 'GBP — British Pound',
                            'AUD' => 'AUD — Australian Dollar',
                            'NZD' => 'NZD — New Zealand Dollar'
                        ];
                        ?>
                        <select name="settings[<?= h($key) ?>]" id="<?= $inputId ?>" class="form-select"
                                <?= $hint ? 'aria-describedby="help-' . h($key) . '"' : '' ?>>
                            <?php foreach ($currencies as $code => $label): ?>
                            <option value="<?= h($code) ?>"<?= $value === $code ? ' selected' : '' ?>><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>

                    <?php elseif ($type === 'api-key'): ?>
                        <div class="input-group">
                            <span class="input-group-text text-secondary" title="<?= __('API key') ?>">
                                <i class="bi bi-key-fill"></i>
                            </span>
                            <input type="text"
                                   name="settings[<?= h($key) ?>]"
                                   id="<?= $inputId ?>"
                                   class="form-control font-monospace"
                                   value="<?= h($value) ?>"
                                   autocomplete="off"
                                   spellcheck="false"
                                   <?= $hint ? 'aria-describedby="help-' . h($key) . '"' : '' ?>>
                        </div>

                    <?php elseif ($type === 'password'): ?>
                        <div class="input-group">
                            <span class="input-group-text text-secondary"><i class="bi bi-key-fill"></i></span>
                            <input type="password"
                                   name="settings[<?= h($key) ?>]"
                                   id="<?= $inputId ?>"
                                   class="form-control font-monospace"
                                   value="<?= h($value) ?>"
                                   autocomplete="new-password"
                                   spellcheck="false"
                                   <?= $hint ? 'aria-describedby="help-' . h($key) . '"' : '' ?>>
                            <button type="button" class="btn btn-outline-secondary toggle-pw"
                                    data-target="<?= $inputId ?>" title="<?= __('Show / hide') ?>">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>

                    <?php elseif ($type === 'encrypted'): ?>
                        <?php /* Anything stored counts as saved: a value from before this key was
                                 encrypted has no enc: prefix, and is not "missing". */ ?>
                        <?php $isSet = (string)$value !== ''; ?>
                        <div class="input-group">
                            <?php if ($isSet): ?>
                            <span class="input-group-text bg-success-subtle border-success-subtle"
                                  title="<?= __('Stored encrypted in the database') ?>">
                                <i class="bi bi-lock-fill text-success"></i>
                            </span>
                            <input type="password"
                                   name="settings[<?= h($key) ?>]"
                                   id="<?= $inputId ?>"
                                   class="form-control font-monospace border-success-subtle"
                                   placeholder="<?= __('Saved — enter a new value to replace') ?>"
                                   value=""
                                   autocomplete="new-password"
                                   spellcheck="false">
                            <?php else: ?>
                            <span class="input-group-text bg-warning-subtle border-warning-subtle"
                                  title="<?= __('Will be encrypted when saved') ?>">
                                <i class="bi bi-lock text-warning-emphasis"></i>
                            </span>
                            <input type="password"
                                   name="settings[<?= h($key) ?>]"
                                   id="<?= $inputId ?>"
                                   class="form-control font-monospace"
                                   placeholder="<?= __('Paste key here…') ?>"
                                   value=""
                                   autocomplete="new-password"
                                   spellcheck="false">
                            <?php endif; ?>
                            <button type="button" class="btn btn-outline-secondary toggle-pw"
                                    data-target="<?= $inputId ?>" title="<?= __('Show / hide') ?>">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <?php if ($isSet): ?>
                        <div class="d-flex align-items-center gap-2 mt-1">
                            <span class="badge text-bg-success">
                                <i class="bi bi-shield-check me-1"></i><?= __('Encrypted at rest') ?>
                            </span>
                            <small class="text-muted"><?= h($hint ?? '') ?></small>
                        </div>
                        <?php else: ?>
                        <div class="mt-1 small text-muted">
                            <i class="bi bi-shield-lock me-1"></i><?= __('Will be encrypted before saving.') ?>
                            <?= $hint ? h($hint) : '' ?>
                        </div>
                        <?php endif; ?>

                    <?php elseif ($type === 'radio'): ?>
                        <div class="d-flex flex-column gap-2">
                            <?php foreach (($opts['options'] ?? []) as $optValue => $optLabel): ?>
                            <div class="form-check">
                                <input class="form-check-input" type="radio"
                                       name="settings[<?= h($key) ?>]"
                                       id="<?= $inputId ?>-<?= h($optValue) ?>"
                                       value="<?= h($optValue) ?>"
                                       <?= $value === (string)$optValue ? 'checked' : '' ?>>
                                <label class="form-check-label" for="<?= $inputId ?>-<?= h($optValue) ?>">
                                    <?= h($optLabel) ?>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        </div>

                    <?php elseif ($type === 'switch'): ?>
                        <?php /* The hidden field is what makes "off" mean anything: an unchecked
                                 box posts nothing, so without it turning something off would leave
                                 the old value in place. */ ?>
                        <input type="hidden" name="settings[<?= h($key) ?>]" value="0">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch"
                                   name="settings[<?= h($key) ?>]"
                                   id="<?= $inputId ?>"
                                   value="1"
                                   <?= (string)$value === '1' ? 'checked' : '' ?>
                                   <?= $hint ? 'aria-describedby="help-' . h($key) . '"' : '' ?>>
                            <label class="form-check-label" for="<?= $inputId ?>">
                                <?= h($opts['switchLabel'] ?? __('Enabled')) ?>
                            </label>
                        </div>

                    <?php else: ?>
                        <input type="text"
                               name="settings[<?= h($key) ?>]"
                               id="<?= $inputId ?>"
                               class="form-control"
                               value="<?= h($value) ?>"
                               autocomplete="off"
                               <?= $hint ? 'aria-describedby="help-' . h($key) . '"' : '' ?>>
                    <?php endif; ?>

                    <?php if ($hint && $type !== 'encrypted'): ?>
                        <div id="help-<?= h($key) ?>" class="form-text"><?= empty($opts['html']) ? h($hint) : $hint ?></div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>

                <?php /* The groups whose settings can be checked against the outside world rather
                         than just stored. Rendered inside the group because that is where somebody
                         is when they wonder whether it worked. */ ?>
                <?php if ($groupLabel === __('Payments (Stripe)')): ?>
                <?= $this->element('admin/stripe_provider_card', ['health' => $stripeHealth]) ?>
                <?= $this->element('admin/stripe_webhook_card', ['status' => $stripeWebhook]) ?>
                <?= $this->element('admin/stripe_probe_card', ['probe' => $stripeProbe, 'hasKey' => ($settingMap[\App\Service\StripeProbe::SETTING_KEY] ?? '') !== '']) ?>
                <?= $this->element('admin/stripe_sandbox_card', ['status' => $stripeHealth['sandbox'] ?? null]) ?>
                <?php elseif ($groupLabel === __('Geocoding (HERE API)')): ?>
                <?= $this->element('admin/geocoding_check_card') ?>
                <?php elseif ($groupLabel === __('Email (SMTP)')): ?>
                <?= $this->element('admin/email_check_card') ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
        <?php if ($tabKey === 'other' && $otherSettings): ?>
        <div class="card mb-4">
            <div class="card-header">
                <h3 class="card-title"><?= __('Other Settings') ?></h3>
            </div>
            <div class="card-body">
                <p class="small text-muted">
                    <?= __('Keys stored in the database that this screen does not recognise, shown so nothing is hidden. They are labelled by key because the app has no description for them — a key here is usually left over from a feature that has moved elsewhere, and editing it may have no effect.') ?>
                </p>
                <?php foreach ($otherSettings as $setting):
                    $key   = $setting->setting_key;
                    $value = $setting->setting_value ?? '';
                ?>
                <?php
                /*
                 * A setting whose stored value is literally 0 or 1 is a switch, and typing a digit
                 * into a text box to turn something on is a needless way to get it wrong -- 2, or
                 * "yes", or a stray space all read as something, and none of them as off.
                 *
                 * Only 0 and 1 qualify. Anything else stays a text box, because this section exists
                 * precisely for keys the screen knows nothing about and guessing at their meaning
                 * is how a port number becomes a toggle.
                 */
                $isSwitch = in_array((string)$value, ['0', '1'], true);
                ?>
                <div class="mb-3">
                    <?php if ($isSwitch): ?>
                    <?php /* The hidden field is what makes "off" mean anything: an unchecked box
                             posts nothing at all, so without it turning something off would leave
                             the old value untouched. */ ?>
                    <input type="hidden" name="settings[<?= h($key) ?>]" value="0">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox"
                               role="switch"
                               name="settings[<?= h($key) ?>]"
                               id="setting-<?= h($key) ?>"
                               value="1"
                               <?= (string)$value === '1' ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="setting-<?= h($key) ?>">
                            <?= h(\Cake\Utility\Inflector::humanize(str_replace('.', ' ', $key))) ?>
                            <small class="text-muted ms-1"><code><?= h($key) ?></code></small>
                        </label>
                    </div>
                    <?php else: ?>
                    <label for="setting-<?= h($key) ?>" class="form-label fw-semibold">
                        <?= h(\Cake\Utility\Inflector::humanize(str_replace('.', ' ', $key))) ?>
                        <small class="text-muted ms-1"><code><?= h($key) ?></code></small>
                    </label>
                    <input type="text"
                           name="settings[<?= h($key) ?>]"
                           id="setting-<?= h($key) ?>"
                           class="form-control"
                           value="<?= h($value) ?>"
                           autocomplete="off">
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        </div>
        <?php endforeach; ?>
        </div><!-- /tab-content -->

        <button type="submit" class="btn btn-primary"><?= __('Save Site Settings') ?></button>
        <a href="<?= $this->Url->build(['action' => 'index']) ?>" class="btn btn-secondary ms-2">
            <?= __('Cancel') ?>
        </a>

    </div><!-- /col-lg-8 -->

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><?= __('Help') ?></h3>
            </div>
            <div class="card-body">
                <p><?= __('These settings control the site identity, localisation, and integrations.') ?></p>
                <ul>
                    <li><?= __('<strong>Club Name</strong> — also updates the <code>{{site.name}}</code> token used in the banner and footer.') ?></li>
                    <li><?= __('<strong>Public Base URL</strong> — set this when the app is behind a reverse proxy. Without it, links in campaign emails will point to the internal host instead of the public domain.') ?></li>
                    <li><?= __('<strong>Club Generic Email</strong> — where contact form messages are sent.') ?></li>
                    <li><?= __('<strong>Languages</strong> — controls which language tabs appear in content editing forms and which locales are available to visitors.') ?></li>
                    <li><?= __('<strong>HERE API Key</strong> — required for address autocomplete on the pool and user forms.') ?></li>
                </ul>
            </div>
        </div>
    </div>

</div><!-- /row -->
</form>

<?php /*
 * The webhook card's buttons submit through these. They are emitted here, after the settings form
 * has closed, because a form inside a form is invalid HTML -- the browser silently drops the inner
 * one, and the button then submits nothing at all.
 */ ?>
<?= $this->fetch('settingsCheckForms') ?>
<?= $this->element('user_autocomplete_script', ['users' => $timezoneOptions]) ?>
<script>
(function () {
    // The tab in the address (#general, #payments...): reloading, or saving, comes back to it. The
    // form posts to an address carrying the tab, and the browser keeps it through the redirect.
    var form = document.getElementById('site-settings-form');
    var base = form ? form.getAttribute('action').split('#')[0] : '';
    function remember(key) {
        if (form) { form.setAttribute('action', base + '#' + key); }
        history.replaceState(null, '', '#' + key);
    }
    document.querySelectorAll('#settings-tabs button[data-bs-toggle="tab"]').forEach(function (btn) {
        btn.addEventListener('shown.bs.tab', function () { remember(btn.id.replace(/^tab-/, '')); });
    });
    var wanted = document.getElementById('tab-' + location.hash.slice(1));
    if (wanted) {
        bootstrap.Tab.getOrCreateInstance(wanted).show();
        if (form) { form.setAttribute('action', base + location.hash); }
    }
    // A field the browser refuses on another tab would stop the save without a word: show its tab.
    if (form) {
        form.addEventListener('invalid', function (e) {
            var pane = e.target.closest('.tab-pane');
            if (pane && !pane.classList.contains('active')) {
                bootstrap.Tab.getOrCreateInstance(document.getElementById(pane.id.replace(/^pane-/, 'tab-'))).show();
            }
        }, true);
    }
})();
document.querySelectorAll('.toggle-pw').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const input = document.getElementById(btn.dataset.target);
        if (!input) return;
        const showing = input.type === 'text';
        input.type = showing ? 'password' : 'text';
        btn.querySelector('i').className = showing ? 'bi bi-eye' : 'bi bi-eye-slash';
    });
});
</script>
