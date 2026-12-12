# Security audit — 14 September 2026

Application: Open Swim Club (CakePHP 5.4.2, PHP 8.5, MariaDB 11.4, nginx 1.26 in the container; TLS at the reverse proxy).
Audited at commit `74bd6051` (tag 1.5.8).

## How this was done, and what it is not

Every finding below was **verified against the running application**, not inferred from a
checklist: configuration was read, code was read, and where a claim could be tested it was tested
with anonymous HTTP requests from inside the container. Where something was *not* verifiable (the
proxy's configuration, for instance) it says so.

Two things it is not. It is not a penetration test — nobody tried to exploit anything against the
live site. And it is not exhaustive on cross-site scripting: the codebase renders hundreds of
values, and this audit sampled the riskiest patterns rather than reading every template. The
finding it did make there (F1) is a real, confirmed chain.

A note on method, because it nearly produced wrong conclusions. The first pass of anonymous
requests was made against `localhost:8080`, which turned out to be a *different* application on
this machine; every result said "redirects to login" and every public-exposure finding looked
closed. Repeating the requests from inside the application container reversed several of them. The
results below are the second set.

## Progress

| Date | Done |
|---|---|
| 14 Sep 2026 | **Week one complete.** F1 (three admin screens escape record data; shared `escHtml` in `webroot/js/osc-html.js`), F2 (practice pages and both JSON endpoints are members-only — decided: *members only*, not *schedule public*), F5 (Secure in production, SameSite on the CSRF and remember-me cookies, strict session ids), F6 (four headers in nginx, `server_tokens off`, `expose_php = Off`; CSP deferred to its own pass by decision; HSTS, Force SSL and HTTP/2 switched on in Nginx Proxy Manager the same day, and README § *Putting it behind Nginx Proxy Manager* records the expected proxy settings), F8 (both redirects validated). Plus `robots.txt`. |
| 14 Sep 2026 | **Week two, part one.** F4: `RequestThrottle` (lifted from `ContactFormGuard`, which now delegates to it) counts per visitor *and* per target through the `rate_limit` cache. Sign-in locks after 5 failures per (username, address) in 15 min and 30 per address — refused in `beforeFilter` with `logout()` so a correct password during a lockout is not persisted by the middleware (test proves it); failures counted on `Users.Authentication.afterLoginFailure`, wiped on success. Password reset, sign-in link and confirmation resend share one allowance (3 per address / 10 min, 8 / day); meet swimmer and volunteer links and the meet confirmation resend share another; self-registration has a honeypot (silent) plus its own cap (honest). `resendTokenValidation` overridden: the plugin said "not found" / "already active", it now answers the same for everyone. The disambiguation step of `_dispatchAccountLink` still confirms that an address has *several* accounts — a deliberate trade-off from the duplicate-email era, not changed. F13: `PermissionRulesTest` pins the exact list of `bypassAuth` rules; `PublicPagesTest` dispatches the public pages anonymously and the members-only ones. Proxy-level limits at NPM are noted in the README as optional defence in depth. |
| 14 Sep 2026 | **Audit trail (the "who changed what" ask).** `lorenzo/audit-stash` on a `TablePersister` (subclassed to lift the actor into `user_id`/`user_name`/`ip` columns). `App\Service\AuditTrail` attaches the behaviour to **every** ORM table through the `Model.initialize` event — a table added next year is covered the day it is added — skipping only logs, caches and staging tables; never records timestamps, WhoDidIt stamps, passwords or tokens; redacts the value of any `site_settings` key that looks like a credential (recorded as *changed*, not *to what*). The actor (person behind the proxy, URL, and impersonator when signed in as someone) is stamped once per request from AppController. Bulk imports triggered from the browser wrap themselves in `AuditTrail::silenced()`; CLI writes are off unless a process opts in (the suite does). Screen at **Admin › Site › Change History** (`/admin/audit-logs`): summary cards, filters (window, table, person, kind, one record by key), a diff per entry, and a per-record history — open to everyone with admin access, per decision. Help topic `change-history` (en+fr). `/admin/system` lists the new dependency. Vendor PHP-8.5 deprecations from audit-stash muted via `ignoredDeprecationPaths`. |
| 14 Sep 2026 | **F3 — uploaded files behind a sign-in.** Member photos, practice photos (`content_photos`) and club-asset photos are members-only now; store product photos and meet documents stay public (decided). `App\Controller\MediaController` is the single authority: `member`/`content`/`clubAsset` require a signed-in identity (a signed-out visitor gets a flat 404, the right reply for an `<img>`), `coach` serves the one member photo shown on a public page — the coaches list — and only for an actual coach. Files stay under `webroot/files` (the host mount unchanged); nginx marks `^/files/(users|practice_photos|clubassets)/` **`internal`**, so a direct request 404s and the only way in is an `X-Accel-Redirect` from the authorising action — the bytes never touch PHP (`Media.xAccel`; off in tests so they can read the body). The chokepoints moved with it: `User::photoUrl` → `/image/member/{id}` (and a new `coachPhotoUrl` for the public list), `ClubAsset::photoUrl`, `ContentPhoto::url`, and the roster JSON in `SeasonPracticesController`. Served under `/image/*`, not `/media/*` — the latter collides with nginx's static rule for `webroot/media` (the CMS media dir) and never reaches PHP; the internal dispatch in the tests hid that, real HTTP found it. Also (rec 4) an nginx `location ~ /\.` deny for dotfiles. Help topics *attendance-lanes*, *managing-accounts* and *club-property-and-records* now say what is public and what is not, en+fr. |
| 14 Sep 2026 | **F11 — session timeout with a "stay signed in?" prompt.** Server enforces a **60-minute** idle timeout (`Session.timeout`, which CakePHP checks itself, unlike gc_maxlifetime) and a **12-hour** absolute ceiling stamped in `AppController` (a separate top-level `sessionStartedAt` key — not nested under the identity entity — set on the first authenticated request, covering a remember-me restore). Both idle and ceiling route through the real `logout` action so the identity is actually cleared and the auth middleware does not re-persist it; the login page reads `?reason=idle`/`expired` and explains the sign-out. `POST /users/keepalive` (bypassAuth + FormProtection-unlocked) touches the session and 204s, or 401s a signed-out caller. `JsonUnauthenticatedMiddleware` turns the authz redirect-to-login into `401 {"error":"session_expired"}` for a JSON/XHR request, killing the "Search failed" class of bug. Browser half in `webroot/js/session-timeout.js`: cross-tab activity via localStorage, a countdown modal warning two minutes out, **Stay signed in** (keepalive) / **Sign out now**. Decided **60 min** (practices run 60–120 min) and the **practice/stopwatch page `holdOpen()`s** — pings keepalive and suppresses the prompt while a coach is running the session — so nobody re-authenticates on the pool deck. Magic-link lifetime kept at 24h by decision. |
| 14 Sep 2026 | **F10 — TOTP two-factor.** Installed `robthree/twofactorauth` + `endroid/qr-code` (were only *suggested*, not present) and set `OneTimePasswordAuthenticator.login => true` with a custom `App\Auth\TwoFactorRequirement` checker: **mandatory for admin and superuser** (challenged on their next sign-in, walked through QR enrolment via the plugin's verify screen, cannot proceed without it), **opt-in for members** (a profile *Turn on two-factor* → `twoFactorSetup` that shows a QR and confirms one code before switching it on). Recovery: `resetOneTimePasswordAuthenticator` **gated to superuser-or-self** (the plugin left it open to any id — a member could reset another's) exposed at `/users/two-factor-reset/*`, plus a `bin/cake reset_two_factor <user>` command for a locked-out sole superuser. Verified: admin login → `/verify`, member login → straight in, wrong password → no challenge; enrolment turns on only with a valid code; the reset gate holds. Tests in TwoFactorLoginTest / TwoFactorSetupTest. Strings en+fr. **On in prod, off in dev** (`TWO_FACTOR_AUTH`/`APP_ENV`), forced on in the suite — a prod-database dump into dev otherwise demands codes from an authenticator app the developer does not have. |
| 14 Sep 2026 | **F7 — admin HTML sanitised; SVG uploads locked down.** Rich text (meet/season/package/product descriptions, CMS pages) is cleaned on save through `symfony/html-sanitizer` at the `ContentTranslationsTable` chokepoint (every translated value, every locale, every save path), keeping Quill's exact output while stripping script/handlers/js-schemes; `bin/cake sweep_html_content` cleans what predates it, comparing meaning not bytes (found and would clean nothing once test pollution was removed). SVG: uploads restricted to **superusers**, sanitised on upload with `enshrined/svg-sanitize`, and served by nginx with **`Content-Security-Policy: sandbox`** so a directly-opened SVG cannot run script even if the sanitiser missed something; `bin/cake check_svg_integrity` re-checks stored SVGs for on-disk drift (the practical form of the requested tamper-detection, since serve-time hashing would mean routing images through PHP). Help in *tokens-and-media* (en+fr). Serve-time fingerprinting deliberately not built: the sandbox already neuters a swapped-in SVG, and detection is covered by the command. |
| 14 Sep 2026 | **F9 — email changes are confirmed before they take effect.** `updateAccount` no longer applies a new address on save: it parks it (in `additional_data` with a random token, 24h) and everything else is saved with the current address left in place. A confirmation link goes to the **new** address (`confirmEmailChange`) and a notice to the **old** one, so a borrowed session cannot repoint the account's mail and lock the owner out. The new address is validated and checked for uniqueness up front and again on confirm. Branded mail via two new `BrandedUsersMailer` methods (recipient overridable). Also completed the **F10 admin reset UI** the audit implied but did not spell out: a superuser-only *Reset two-factor* button on the admin user page (Admin › Users › a member), shown when 2FA is on and that member has enrolled. Tests in EmailChangeTest; strings en+fr. |
| 14 Sep 2026 | **F12 — step-up ("sudo mode") re-authentication before destructive tools.** Before the SQL console and backup restore (`/admin/database`), signing in as somebody else (`/admin/impersonate/user`), and granting another account superuser (`UsersController::edit`), the person proves it is still them: `AppController::_requireStepUp()` sends a stale session to `Users::stepUp`, which asks for the password (and a TOTP code when that account has 2FA enrolled and 2FA is on for the environment), and stamps a **top-level `stepUpAt`** key good for **5 minutes** (`_hasRecentStepUp()`). `stepUpReturn` carries the caller back to where they were headed. A refusal is throttled and logged through `RequestThrottle`/`AuditTrail`. Keys are top-level, not nested under the identity entity (same trap as F11). Tests in StepUpTest; the impersonation suite now carries a recent step-up. One test-harness note recorded in the test: under PHPUnit the session is in CLI mode, where `Session::start()` empties `$_SESSION` on every fresh start, so the write is asserted from the superglobal directly (production uses a real PHP session and is unaffected). Strings en+fr. |
| 14 Sep 2026 | **F14 — Feedback entities list their assignable fields.** The four `plugins/Feedback` entities set `'*' => true`; the wildcard is gone. Each now names exactly what a save legitimately mass-assigns: `FeedbackReport` only the reporter's own words (`title`, `summary`, `expected`, `steps`, `current_text`, `suggested_text`, `benefit`, `kind`, `status`, `url_is_relevant`), and events / occurrences / screenshots their creation columns. Everything else — id, timestamps, the crash-capture columns, the context observed from the request, and everything triage moves (status transitions, priority, `public_title`, `is_public`, assignment, resolution) — is set by the code that owns it, through direct assignment or raw SQL, so nothing changed at runtime (the four `newEntity` call sites all pass only listed fields; Feedback tests and the gate confirm). The point was the guard, not a live hole: the next controller cannot inherit one. |
| 14 Sep 2026 | **F16 — over-broad limits scoped to the tools that need them.** nginx applied `client_max_body_size 200M` and `fastcgi_read_timeout 3600` to *every* request, so a 200 MB POST to `/contact/submit` was buffered and any endpoint could hold a socket for an hour. Default body size dropped to **25 MB** (photo cap is 20 MB), default read to **600 s** (the longest synchronous browser op, a swim import, raises its own PHP limit to 600 s). The database tools — restore, SQL console, export/import — get a dedicated `location ^~ /admin/database` that keeps **200 MB / 3600 s**, passing straight to `index.php` (CakePHP routes on `REQUEST_URI`). `post_max_size` stays 200 MB in php.ini (restore needs it; nginx is now the real gate per-location). Verified the scoped block routes `/admin/database` and its sub-paths — query strings preserved — against a throwaway nginx on a spare port, since the dev container's config mount is stale (prod gets it from the Dockerfile `COPY` on rebuild). |
| 14 Sep 2026 | **F17 — one password policy, everywhere.** New `App\Service\PasswordPolicy`: **at least twelve characters** (length is the rule that reliably buys strength) and **not a known-breached password**, checked against Have I Been Pwned's range API by k-anonymity (only the first five SHA-1 chars leave the server; the reply is matched locally). Best-effort — an unreachable API never blocks a save, and `Users.breachCheck` turns it off (off in the suite, which must not touch the network). Enforced at every door that sets a password: self-registration (`validationSignup`), the complete-profile / account screens (`updateAccount`), a reset link and an account-page change (by overriding the plugin's `validationPasswordConfirm`, which `changePassword` builds fresh), and the first-run superuser (`SetupController`). The old scattered "eight characters" checks are gone; form hints and `minlength` say twelve. `PasswordPolicyTest` covers length and the switch. Strings en+fr. |
| 14 Sep 2026 | **F18 — a password change signs out the other sessions.** New `users.session_epoch` (additive, `default 0`, no back-fill — a safe prod migration). Each session records the value it saw at sign-in (top-level `sessionEpoch`, lazily stamped on the first authenticated request, like F11's ceiling); `AppController::beforeFilter` reads the account's **current** epoch from the database — not the frozen copy in the session identity, which would never show the change — and signs out through the real logout action (`?reason=password_changed`) any session carrying an older value. A change moves the stamp on via `_invalidateOtherSessions()`, which also re-stamps the current session so the person who made the change stays in; a reset from a link has no session to keep. Wired to both flows at once by listening for the plugin's `EVENT_AFTER_CHANGE_PASSWORD` (fired by account-page change and reset-link alike), plus the `updateAccount` password path. One indexed single-column read per authenticated request. `SessionEpochTest` covers old/current/fresh. |
| 14 Sep 2026 | **F15 — secrets get a key of their own, live-switchable.** The HERE geocoding key was stored in clear; it joins the encrypted set (`SettingsController::ENCRYPTED_SETTING_KEYS`). Encryption moved off `SECURITY_SALT` — which also signs cookies — onto an optional `APP_ENCRYPTION_KEY`, so a leaked cookie salt no longer decrypts every secret and the two rotate independently. `App\Lib\EncryptedSetting` now owns both `encrypt()` (primary key: the dedicated key when ≥ 32 chars, else the salt) and `decrypt()` (tries the primary key, **falls back to the salt**). The fallback is what makes the switch a no-outage deploy: deploy → set the key and restart (old salt-encrypted values still read) → `bin/cake reencrypt_secrets` once → optionally drop the fallback later. A still-plaintext HERE key reads straight through until the sweep reaches it. README § *Rotating the secrets key* has the ordered steps; `.env.example` documents the var. `EncryptedSettingTest` covers the round-trip, the salt fallback, a too-short key, and plaintext. **This completes F1–F18 — every finding in the audit is addressed.** |
| 12 Dec 2026 | **F11 revisited — remember-me no longer outlasts the idle timeout for staff.** An admin's tab left open for a day was still signed in: the session had idled out, but the remember-me cookie (CakeDC's default: box *ticked*, a month, and `skipTwoFactorVerify`) restored it on the next request, so for anyone who never unticked the box the 60-minute timeout never happened — and for an admin the cookie also stood in for the second factor. Decided: the box starts **unticked** (`Users.RememberMe.checked`), and accounts that reach the admin area (admin, superuser, current executive) are **never remembered** — `App\Auth\StaffAwareCookieAuthenticator` issues them no cookie and refuses one issued earlier. Members may still opt in. This reverses, for staff, the *Remember me* paragraph under F11 below. Also in `session-timeout.js`: activity arriving after the clock ran out (a tab whose timers were suspended by sleep) now signs out instead of restarting the clock. |

## Summary

| # | Finding | Severity | Effort |
|---|---|---|---|
| F1 | Stored XSS from a member's own name into administrators' browsers | **High** | Small |
| F2 | Attendance rosters and practice times are readable anonymously | **High** | Small |
| F3 | Every uploaded file is world-readable by URL, including members' photographs | **High** | Medium |
| F4 | No rate limiting on login, registration, or the four email-sending flows | **High** | Medium |
| F5 | Cookies are missing `Secure`; the CSRF cookie is missing `SameSite` | Medium | Trivial |
| F6 | No security headers; nginx and PHP announce their versions | Medium | Small |
| F7 | Administrator-authored HTML is stored and rendered raw; SVG uploads are allowed | Medium | Medium |
| F8 | Two admin actions follow an unvalidated `redirect` parameter | Medium | Trivial |
| F9 | Email address can be changed without confirming the new one | Medium | Small |
| F10 | Two-factor authentication exists in the auth plugin and is switched off | Medium | Small |
| F11 | Session lifetime is PHP's 24-minute default, probabilistic, with no ceiling | Medium | Small |
| F12 | Destructive superuser tools have no step-up authentication and thin logging | Medium | Medium |
| F13 | `permissions.php` declares public what the screens treat as members-only | Low | Small |
| F14 | Feedback entities allow mass assignment of every field | Low | Trivial |
| F15 | Secrets: one API key stored in clear; the others decrypt with the session salt | Low | Small |
| F16 | Upload and timeout limits are generous enough to be a denial-of-service surface | Low | Small |
| F17 | Password rules stop at "eight characters" | Low | Small |
| F18 | Nothing invalidates other sessions when a password changes | Low | Small |

Then two design sections the audit was asked for: **an audit trail** (who changed what, when) and
**a session timeout with a "stay signed in" prompt**. And a short list of what is already right,
because a document that only lists faults misrepresents the application.

---

## Findings

### F1 — Stored XSS: a member's name runs as script in an administrator's browser

**Severity: High.** Any member can put a script in their own name; it executes for whichever
administrator next opens the swimmer-linking screen, with that administrator's session.

**Evidence.**

- Members may edit `first_name` and `last_name` on their own account —
  `UsersController::updateAccount()` lists both in `$allowed`. The only validation is
  `scalar` + `maxLength(100)` (`UsersTable::validationDefault`, ~line 123). Nothing strips or
  refuses markup, and nothing should — a name is data, and the fault is at the point of output.
- `Admin/Swim/SwimmersController` line 126 builds `'name' => $u->last_name . ', ' . $u->first_name`
  into a JSON response.
- `templates/Admin/Swim/Swimmers/index.php` lines 333–356 then do
  `entry('<span>' + m.name + …)`, and `entry()` at line 319 assigns that string to `innerHTML`.
  No `escHtml`. The same page does the same with `s.name`, `s.club_code` and `s.external_id`
  from the swim-times service.
- The same pattern in `templates/Admin/Swim/ImportReview/index.php` lines 224–228
  (`d.session_id`, `d.service`, `d.external_id` — external data) and
  `templates/Admin/Swim/ServiceClubs/edit.php` lines 132–133 (`c.name`, `c.id` — external data).

The practice page and the media library were checked and **do** escape (`escHtml()` throughout),
so the application has the right habit; these screens missed it.

**Why it matters more than usual.** The session cookie is `HttpOnly` (see F5, this part is fine),
so the script cannot simply read it — but it can do anything the administrator can do from that
page: create accounts, change roles, fetch every member's details, and post to any admin endpoint
with the CSRF token that is sitting in the page. A member promoting themselves to administrator
is a few lines of JavaScript.

**Recommendation.**

1. Escape at every `innerHTML` site that carries record data. The three files above; then a sweep
   with `grep -rn "innerHTML" templates | grep -v escHtml` and a read of each survivor.
2. Make the habit enforceable: a shared `escHtml` in `webroot/js/` rather than one copied into
   each template, and a note in the coding conventions that string-built HTML must go through it.
3. A Content Security Policy (F6) as the backstop. It would not have prevented this specific case
   without nonces, since the page's own inline scripts have to run — but it stops the injected
   script from calling home, which turns a takeover into a defacement.

### F2 — Attendance rosters and practice times are public

**Severity: High.** Anyone on the internet can list who attended which practice, in which lane,
with a link to their photograph, for every practice the club has ever run.

**Evidence.** From inside the container, with no session:

```
GET /season-practices/attendance-data/1175   → 200 application/json
{"members":[{"id":4103,"season_membership_id":"…","lane":2,"first_name":"Jordan",
             "last_name":"Example","photo_url":null}, …
GET /season-practices/practice-times-data/1175 → 200 application/json
GET /season-practices/view/1175              → 200
```

`config/permissions.php` line 138 grants `attendanceData` and `practiceTimesData` with
`bypassAuth => true`, and `SeasonPracticesController::attendanceData()` has no identity check of
its own (the write endpoints — `toggleAttendance`, `addGuest`, and so on — do). The practice page
only *renders* the panel `if (IS_LOGGED_IN)` (`view.php` line 696), which hides it from a browser
and from nobody else.

**Why it matters.** This is a swimming club with members who are minors. The data is a named
person's weekly whereabouts — the day, the hour, and the pool — assembled over a season. It is
exactly what a privacy regulator means by "personal information", and it is the kind of thing a
parent would reasonably assume requires a login. The season and practice ids are small sequential
integers, so enumeration is trivial.

**Recommendation.**

1. Require an identity on both JSON endpoints — one line each, mirroring the write endpoints —
   and remove them from the `bypassAuth` rule. This is the minimum and it is a five-minute change.
2. Decide deliberately whether the practice *page* should be public at all. The schedule (dates,
   times, pools) is reasonable to publish; the roster is not. If the page stays public, the
   roster panel must never be fetched for an anonymous visitor, which the JavaScript already
   does — the fix is entirely server-side.
3. Same question for `/season-practices` (the list) and `/club-events`, which are public and were
   presumably meant to be. Confirm that is still the intent.

### F3 — Uploaded files are world-readable by URL

**Severity: High.** Every file under `webroot/files/` is served by nginx to anyone who has, or
guesses, its URL. That tree holds members' photographs (`files/user/photo/…`), store product
photos, meet documents (`files/meetinfo/`), club asset photos, and now practice photographs.

**Evidence.** `docker/nginx.conf` line 30: `location / { try_files $uri $uri/ /index.php?$args; }`
— an existing file is served before the application is consulted. Verified anonymously:

```
GET /files/store_product_photos/product/8/SpeedoJacket.jpg → 200 image/jpeg
```

Member photographs live in the same tree under the same rule. F2 hands out the URLs.

The Feedback plugin's screenshots are the counter-example done right: stored at
`ROOT/feedback_uploads/` (outside the docroot) and served by
`ReportsController::screenshot()`, which checks `Access::canReadFully()` first.

**Why it matters.** The photographs are of identifiable people, many of them children, uploaded on
the understanding that coaches would use them to recognise swimmers. An unguessable path is not
access control — the paths are in the public JSON (F2), in page source for anyone signed in, and
in any email or message that ever quoted one.

**Recommendation.**

1. Move member photographs (at least) out of the web root and serve them through an action that
   checks for an identity — the same pattern as feedback screenshots. Proffer's `root` option
   controls where it writes.
2. For performance, use nginx's `X-Accel-Redirect`: the PHP action authorises, then hands the
   file back to nginx to stream from an `internal` location. This keeps the auth check in PHP and
   the bytes off PHP's hands.
3. Store product photos can stay public — they are meant to be seen. Meet documents and club
   asset photos need a decision.
4. Whatever is chosen, add a `location ~ /\.` deny and confirm that `webroot/files` never holds
   anything executable. The current upload whitelists (`ContentPhotosController`,
   `SettingsController`) refuse `.php`, and nginx only executes `\.php$`, so this is holding — but
   it is holding on two independent whitelists that have to stay correct forever.

### F4 — No rate limiting on authentication or on anything that sends email

**Severity: High.** The contact form was hardened after bots abused it; the same class of abuse
is open on five other doors.

**Evidence.** Checked and found no throttle, lockout, captcha, or delay on:

- `Users::login` — CakeDC's `LoginComponent` has no attempt counting, and nothing wraps it.
  Unlimited password guesses against any username, at the speed the server will answer.
- `Users::register` — the application's own `register()` never calls `validateReCaptcha()`,
  although `ReCaptchaTrait` is imported. An account per request, each one triggering a validation
  email to whatever address was typed.
- `Users::requestResetPassword` and `Users::requestLoginLink` — one email per request, unlimited.
- `Meets::requestAccess`, `Meets::volunteerRequestAccess`, `Meets::resendConfirmation` — the
  same, for meet magic links.

The `ContactFormGuard` (honeypot, per-address rate limit through the `rate_limit` cache, CR/LF
rejection, forwarded-address handling) is a good piece of work and exactly the model to reuse.

**Why it matters.** Three separate consequences. **Credential stuffing:** a leaked
password list from elsewhere can be tried against every username with no resistance.
**Email bombing:** any of the four senders can be pointed at a victim's address, and the club's
mail reputation pays for it — which is what happened with the contact form. **Enumeration:** the
reset flow's messages differ between "no such account" and "sent" in at least one branch
(`_dispatchAccountLink`: *"That username does not match any account using this email address"*),
which lets an attacker confirm addresses.

**Recommendation.**

1. **Login.** Count failures per (username, forwarded IP) in the `rate_limit` cache; after 5 in
   15 minutes, refuse for 15 minutes with a flat message. Log it. Reset on success. This is a
   small `beforeFilter` on `login`, or a listener on `Users.Authentication.afterLoginFailure`,
   which CakeDC already dispatches.
2. **Email senders.** Lift `ContactFormGuard`'s rate-limit half into a reusable
   `RequestThrottle` service keyed on forwarded IP *and* on the target address, and apply it to
   the six actions above. One link per address per 10 minutes is generous for humans and fatal
   for bots.
3. **Registration.** Honeypot plus the same throttle; Cloudflare Turnstile or hCaptcha if the
   honeypot proves insufficient (CakeDC's reCAPTCHA hooks are already there and could be wired to
   any of them).
4. **Messages.** Every "we sent you something" flow answers identically whether or not the
   account exists.
5. **At the proxy**, independent of the application: the reverse proxy (Nginx Proxy Manager, for instance) can apply a
   request-rate limit to `/login`, `/users/*`, `/contact/submit` and `/feedback`, and fail2ban
   can read the access log for repeated 401/403s. This is the cheapest layer and it protects PHP
   from ever seeing the flood. It could not be verified from here and should be confirmed.

### F5 — Cookies lack `Secure`; the CSRF cookie lacks `SameSite`

**Severity: Medium.** Observed on a real response:

```
Set-Cookie: PHPSESSID=…; path=/; HttpOnly; SameSite=Lax
Set-Cookie: csrfToken=…; path=/; HttpOnly
```

The session cookie is correctly `HttpOnly` and `SameSite=Lax` (CakePHP sets these regardless of
`'defaults' => 'php'`). Neither cookie carries `Secure`, so a browser will send both over plain
HTTP if it is ever induced to make such a request — a captive portal, a typed `http://` link, a
mixed-content image. The CSRF cookie has no `SameSite` at all, and the remember-me cookie is
`httponly` only (`vendor/cakedc/users/config/users.php` lines 144–150, not overridden).

**Recommendation.** Three settings, all in `config/app.php`:

```php
'Session' => [
    'defaults' => 'php',
    'ini' => [
        'session.cookie_secure'   => true,
        'session.cookie_samesite' => 'Lax',
        'session.use_strict_mode' => true,   // refuse session ids the server did not issue
    ],
],
```

In `Application::middleware()`:
`new CsrfProtectionMiddleware(['httponly' => true, 'secure' => true, 'samesite' => 'Lax'])`.

In `config/users.php`: `'Users.RememberMe.Cookie.Config.secure' => true`, and the same under
`Auth.Authenticators.Cookie.cookie`.

`Secure` requires HTTPS, which production has; development is `http://localhost:8081`, so make
it `env('APP_ENV') === 'prod'` or the dev login will break.

### F6 — No security headers; version disclosure

**Severity: Medium.** The response to `/` carries no `Strict-Transport-Security`,
`Content-Security-Policy`, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` or
`Permissions-Policy`, and announces `Server: nginx/1.26.3` and `X-Powered-By: PHP/8.5.5`.
`docker/nginx.conf` has no `add_header` at all and no `server_tokens off`; `docker/php-prod.ini`
does not set `expose_php = Off`.

**Recommendation.**

- `expose_php = Off` in `php-prod.ini`; `server_tokens off;` in `nginx.conf`. Two lines.
- Add headers in nginx (they then cover static files too):
  `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`,
  `Referrer-Policy: strict-origin-when-cross-origin`,
  `Permissions-Policy: camera=(), microphone=(), geolocation=()`.
- **HSTS at the proxy**, since that is where TLS terminates: `max-age=31536000` after a week at a
  shorter value to be sure nothing else on the hostname is plain HTTP.
- **CSP** is the one that needs care. The templates carry a great deal of inline JavaScript, so a
  strict policy would break the site. The workable path is `Content-Security-Policy-Report-Only`
  first, with `default-src 'self'; img-src 'self' data:; script-src 'self' 'nonce-…' cdnjs…` and
  a reporting endpoint (the Feedback plugin could receive reports), then a nonce emitted per
  request by a small middleware and added to each `<script>` by the layout. Even the
  report-only mode is worth having: it is an inventory of every inline script.

### F7 — Administrator-authored HTML is rendered raw; SVG uploads are allowed

**Severity: Medium** (the authors are trusted; the risk is what a compromised administrator
account can do, which F1 makes a live question).

**Evidence.** `<?= $meet->description ?>`, `$season->description`, `$pkg->description`,
`$product->description` and CMS page content are printed without escaping, by design — they come
from rich-text editors in the admin. No sanitiser runs on save (no HTMLPurifier or equivalent in
`composer.json`). The media library accepts `.svg`
(`SettingsController::MEDIA_ALLOWED_EXT`), and an SVG served inline can carry `<script>`.

**Recommendation.** Sanitise on save with `ezyang/htmlpurifier` (a whitelist of the tags the
editor actually produces), so what is stored is what will be shown. For SVG, either drop it from
the media list — PNG/WebP serve the same purpose for a logo — or run uploads through
`enshrined/svg-sanitize` and serve the media directory with `Content-Security-Policy: sandbox`.

### F8 — Open redirect in two admin actions

**Severity: Medium** (admin-only URLs, so the victim is an administrator; phishing-grade).

`Admin/Club/EventsController` line 246 and `Admin/Club/GoverningBodyYearsController` line 79 pass
the raw `redirect` parameter to `$this->redirect()`. Every other site (`AppController::_localPath`,
`SeasonsController`, `MembershipsController`, `UsersController::_safeLocalRedirect`) validates it.
Route the two through `_localPath()`.

### F9 — Email address changes without confirmation

**Severity: Medium.** `updateAccount()` accepts a new `email` and saves it. The address is what
password resets and login links are sent to, so a briefly-borrowed session becomes a permanent
account: change the email, sign out, request a reset. Confirm the new address before it takes
effect (CakeDC's validation-token flow can be reused), and notify the old one.

### F10 — Two-factor authentication is available and off

**Severity: Medium.** `OneTimePasswordAuthenticator.login => false` (plugin default, not
overridden). The superuser account can run arbitrary SQL, restore backups, reset the site and
impersonate anyone; the administrator role can create accounts and change roles. Both are
protected by a password alone. Enable TOTP for those two roles — the plugin ships it, the
`robthree/twofactorauth` dependency is already installed, and enforcement by role is a small
policy check. Members can stay on a password.

### F11 — Session lifetime

**Severity: Medium** (mostly a policy gap; see the design section below).

Nothing sets `Session.timeout`, so the session lives as long as PHP's garbage collector lets it:
`gc_maxlifetime = 1440` seconds, collected with probability 1/100 per request. On a quiet site a
session can outlive that by hours. There is no absolute ceiling, the remember-me cookie is a month,
and the one-time login link is valid for **24 hours** (`OneTimeLogin.tokenLifeTime => 86400` in
`config/users.php`) — long for a link that grants a full session from any device.

**Recommendation.** `Session.timeout` explicitly (minutes), an absolute lifetime enforced in
`AppController` from a session-start stamp (e.g. 12 hours regardless of activity), remember-me at
14 days, and the one-time link at 2 hours. Then the idle-timeout prompt designed below.

### F12 — Destructive tools without step-up authentication

**Severity: Medium.** `Admin/DatabaseController` (run arbitrary SQL, restore a backup, download
the database, reset the site) and `Admin/Impersonate` are superuser-only and the gate holds
(`beforeFilter` throws `ForbiddenException`). But a superuser session is a password and a cookie,
and the actions are irreversible. Only impersonation logs anything (two `Log::warning` calls).

**Recommendation.** Re-authentication (password, or the TOTP from F10) within the last five
minutes before any of: run SQL, restore, reset, download backup, impersonate, grant superuser.
Log every one of them with actor, target and time — the audit trail below is the place. Consider
restricting `/admin/database` to the club's own network at the proxy.

### F13 — `permissions.php` says public where the screens say members-only

**Severity: Low.** The RBAC file and the templates disagree about the practice endpoints (F2 is
the consequence). The file's own header warns about drift — this is a second instance after the
attendance-refusal bug of 12 September, in the other direction. A test that dispatches every
`bypassAuth` action anonymously and asserts each response was *meant* to be public would catch
the next one; the smoke test's discovery code is most of it.

### F14 — Feedback entities allow mass assignment of every field

**Severity: Low.** `plugins/Feedback/src/Model/Entity/*.php` set `'*' => true`. Not exploitable
today — `ReportsController::buildFromRequest()` copies only whitelisted fields and forces
`status => 'new'` — but the guard is in the controller, and the next controller may not have it.
List the fields.

### F15 — Secrets at rest

**Severity: Low.** Stripe and SMTP secrets are encrypted in `site_settings`
(`SettingsController::ENCRYPTED_SETTING_KEYS`); the HERE geocoding key is not. Encryption uses
`Security::getSalt()` — the same `SECURITY_SALT` that signs cookies — so a database backup plus
the `.env` file decrypts everything. Add the HERE key to the encrypted list; consider a separate
`APP_ENCRYPTION_KEY` for settings so that rotating one does not require rotating the other.

### F16 — Limits

**Severity: Low.** `client_max_body_size 200M`, `post_max_size = 200M`,
`fastcgi_read_timeout 3600`. These exist for backup restore and the legacy import, and they apply
to every request. A 200 MB POST to `/contact/submit` is accepted and buffered. Scope the large
limits to `location /admin/database` and drop the default to 25 MB (the photo upload cap is 20 MB).

### F17 — Password rules

**Severity: Low.** Minimum eight characters on sign-up and change; nothing on admin-created
accounts; no check against known-breached passwords. Twelve characters, and a check against the
Have I Been Pwned k-anonymity range API (`icawebdesign/hibp-php` or a 20-line `Client` call) at
sign-up and change.

### F18 — No session invalidation on password change

**Severity: Low.** Changing a password does not sign out other sessions. Store a `session_epoch`
on the user, bump it on password change, and have `AppController::beforeFilter` compare it with
the value stamped into the session at login.

---

## Design: an audit trail

The request was "we always know who changed what and when". Today the application knows *who*
for about half its tables — `WhoDidItBehavior` stamps `created_by`/`modified_by` on 60 of 121 —
and *what* for none: the previous value is gone the moment a row is saved. Among the tables that
lack even the stamp are `site_settings` (Stripe keys, email configuration),
`payment_items`, and `season_practices_season_memberships` (attendance).

### Recommended: AuditStash

`lorenzo/audit-stash` is the established CakePHP plugin for this and it has a CakePHP 5 release.
Its `AuditLog` behaviour records, for every save and delete, the primary key, the changed
fields **with their before and after values**, the type of change, and metadata the
application supplies. It is attached per table, so it can be turned on for what matters and left
off the noise.

Sketch:

```php
// composer require lorenzo/audit-stash
// config/bootstrap.php — persist to a table, not to Elasticsearch
Configure::write('AuditStash.persister', \AuditStash\Persister\TablePersister::class);

// In each table that matters
$this->addBehavior('AuditStash.AuditLog', [
    'blacklist' => ['created', 'modified', 'password', 'token'],  // never log these values
]);

// One listener, registered once, that stamps who and from where
EventManager::instance()->on('AuditStash.beforeLog', function ($event, array $logs) {
    $request = Router::getRequest();
    $identity = $request?->getAttribute('identity');
    foreach ($logs as $log) {
        $log->setMetaInfo([
            'user_id'   => $identity?->getIdentifier(),
            'user_name' => $identity?->get('full_name'),
            'ip'        => ForwardedAddress::of($request),   // the ContactFormGuard logic, extracted
            'impersonated_by' => $request?->getSession()->read('Impersonation.real_user_id'),
        ]);
    }
});
```

**Tables to attach it to, in order of value:** `users` (role, superuser, email, active),
`site_settings`, `season_memberships`, `payments` and `payment_items`, `club_expenses`,
`club_revenues`, `season_membership_rebates`, `club_governing_body_registrations`,
`season_practices_season_memberships`, `club_coaches`, `club_executives`, `store_orders`.
Not `content_translations` or the caches.

**Application events that are not row changes** and need logging explicitly: login success and
failure, logout, password change, password-reset request, impersonation start and stop (already
logged; move it here), role grant and revoke, backup download, SQL execution, site reset, restore.
A single `audit_events` table with `(occurred_at, actor_id, action, subject_type, subject_id,
ip, detail JSON)` and a `SecurityEvents::record()` service covers all of them.

**Screen.** A read-only page under Admin → Site: filter by table, record, actor and date; show a
diff per entry. Superuser-only, since it contains everything. The Feedback plugin's triage
board is the pattern to copy.

**Retention.** Audit rows are small but they accumulate; a monthly command that archives entries
older than two years to a file in the backups directory keeps the table useful.

### Alternative, if a dependency is unwelcome

`WhoDidItBehavior` already exists. Extending it with a `beforeSave` that writes
`$entity->extractOriginalChanged(...)` into an `audit_logs` table gets most of the value in about
a hundred lines, at the cost of maintaining it. AuditStash is the better trade.

---

## Design: session timeout with a "stay signed in?" prompt

Two halves: the server decides, the browser makes it humane.

### Server

```php
// config/app.php
'Session' => [
    'defaults' => 'php',
    'timeout'  => 30,            // minutes idle — CakePHP enforces this itself, unlike gc_maxlifetime
    'ini' => [ /* F5 settings */ ],
],
```

An **absolute** ceiling in `AppController::beforeFilter`: stamp `Auth.started_at` at login; if it
is older than 12 hours, log the identity out with a flash that says why. Idle timeout catches an
abandoned tab; the ceiling catches a shared machine left signed in for a week.

A **keep-alive endpoint**, `POST /users/keepalive`, that does nothing but touch the session and
return 204. It must be cheap and it must not itself be reachable without a session.

**AJAX awareness.** Every JSON endpoint the site's own JavaScript calls must answer an expired
session with a **401 and a JSON body**, not a 302 to `/login` — a fetch that follows the
redirect gets an HTML login page and reports "Search failed". The attendance panel had exactly
this bug in a different form on 12 September. A small middleware that converts the auth
redirect to `401 {"error":"session_expired"}` when the request is `application/json` or
`X-Requested-With: XMLHttpRequest` is the clean fix; the page-level script then redirects.

### Browser

A single script in the shared layout, active only when `IS_LOGGED_IN`:

1. Reads the timeout (30 min) and a warning lead (2 min) from `data-` attributes on `<body>`.
2. Resets a timer on any keypress, click, or scroll — throttled to once per 30 seconds so it does
   not chatter.
3. **At 28 minutes idle** shows a modal: *"You'll be signed out in 2:00 for inactivity."* with a
   countdown and two buttons: **Stay signed in** (POSTs `/users/keepalive`, closes the modal,
   resets the timer) and **Sign out now**.
4. **At 30 minutes** with no answer, it navigates to `/logout?reason=idle`; the login page reads
   the reason and says *"You were signed out after 30 minutes of inactivity."* rather than
   presenting a bare form.
5. The timer is stored in `localStorage` with a timestamp so that two open tabs agree, and a tab
   that was hidden recomputes on `visibilitychange` rather than trusting a suspended `setTimeout`.

**What a coach on the pool deck needs.** The attendance and stopwatch screens are used for an
hour at a stretch with long gaps between touches. Either exempt those two routes from the idle
prompt while a practice is running (the `PracticeAccess` window is already known to the page), or
have those pages keep-alive on their own timer while open. The second is simpler and honest: a
page that is open is in use.

**Remember me.** A remembered device gets a fresh session silently after the idle logout, which is
the intended behaviour and should stay — the prompt is about unattended screens, not about
making people type passwords.
*(12 Dec 2026: no longer for accounts that reach the admin area, and the box now starts unticked;
see the log above.)*

---

## Bots and abuse: the short list

For the class of surprise the contact form produced, in the order they pay back:

1. Rate limits at the proxy on `/login`, `/users/register`, `/users/request-*`,
   `/meets/*request-access`, `/contact/submit`, `/feedback` (F4). Nothing reaches PHP.
2. The application-side throttle from F4, so the protection travels with the code.
3. `robots.txt` with `Disallow: /admin`, `/users`, `/feedback`, `/season-practices` — not a
   security control, but it keeps well-behaved crawlers out of the parts that look like content
   and are not, and out of F2's JSON.
4. The honeypot field from `ContactFormGuard` on registration and the two meet access forms.
5. fail2ban on the nginx access log for repeated 401/403/429.
6. A weekly glance at the Feedback plugin's `blocked_action` and `broken_link` captures — they
   are already a bot detector, which is how the icon probes in FB-0011/12 surfaced.

---

## What is already right

So that the list above is read in proportion:

- CSRF protection on every state-changing request, with the one exception (the Stripe webhook)
  scoped to a single path and verified by signature instead.
- Sessions are renewed on login (`SessionAuthenticator::persistIdentity` calls `renew()`), so
  session fixation is closed.
- Passwords are bcrypt; the reset token lives one hour; changing a password requires the current
  one; the setup wizard locks itself once the site has settings and a user.
- `is_superuser` is not mass-assignable and may only be granted by a superuser to somebody else;
  `role` is validated against the configured list, which does not contain `superuser`.
- Every admin `delete` and the account `merge` are refused to non-superusers by a rule that runs
  before the general admin allow.
- Raw SQL in the finance and warning services is parameterised throughout; the one interpolated
  identifier (`SiteResetService` table names) comes from a fixed list and is superuser-only.
- The contact form guard: honeypot, rate limit keyed on the forwarded address with the
  proxy's own address excluded, and CR/LF refused in anything that becomes a mail header.
- Feedback screenshots live outside the docroot and are served through an authorisation check.
- Stripe and SMTP secrets are encrypted at rest; `.env` and `app_local.php` never enter the
  image; the image no longer carries tests, logs, caches or uploads (1.5.8).
- `composer audit` is clean; PHPStan, phpcs, the test suite and a 505-page smoke run gate every
  push and now fail on deprecations.
- Impersonation is superuser-only, reads the real user from the session rather than the identity
  in front of it, and logs start and stop with both names.

---

## Suggested order of work

**Week one — small, high value.** F2 (require login on the two JSON endpoints), F5 (cookie
flags), F6 (headers and version disclosure), F8 (two redirects), F1 (escape the three screens).
None is more than an hour; together they close everything an anonymous attacker can reach.

**Week two — the throttles.** F4 as a reusable service applied to six actions, plus the proxy
rules. Then F13's test so the RBAC file cannot drift silently again.

**Then, as their own pieces.** F3 (photographs behind auth — touches Proffer paths and nginx),
the audit trail, the session prompt, F10 (2FA for admin roles), F9, F7.

**Background.** F11, F12, F14–F18.

---

## Appendix — reproducing the verifications

From inside the container, which is the only vantage point that reflects production's routing:

```bash
docker compose exec -T app curl -s -o /dev/null -w '%{http_code} %{content_type}\n' \
    http://127.0.0.1/season-practices/attendance-data/1175        # F2: expect 401/302 after fix
docker compose exec -T app curl -s -D - -o /dev/null http://127.0.0.1/login | grep -i set-cookie   # F5
docker compose exec -T app curl -s -D - -o /dev/null http://127.0.0.1/ | grep -iE 'server|powered|strict|frame|content-type-opt'   # F6
```

Not from `localhost:8080` — that is a different application on the development machine.
