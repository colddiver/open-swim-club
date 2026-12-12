# Email System

This document covers the email template and broadcast system available under **Admin → Email**.

---

## Table of Contents

1. [Overview](#overview)
2. [SMTP Configuration](#smtp-configuration)
3. [Email Templates](#email-templates)
   - [Template Categories](#template-categories)
   - [The Template Shell (Monaco Editor)](#the-template-shell-monaco-editor)
   - [The Default Body (Quill Editor)](#the-default-body-quill-editor)
   - [Subject Lines](#subject-lines)
   - [Available Tokens](#available-tokens)
4. [Sending a Group Email](#sending-a-group-email)
   - [Recipient Groups](#recipient-groups)
   - [Newsletter Mode](#newsletter-mode)
   - [Bilingual Emails](#bilingual-emails)
5. [Email Log](#email-log)
6. [Individual / Transactional Emails](#individual--transactional-emails)
7. [Developer Reference](#developer-reference)
   - [BroadcastMailer](#broadcastmailer)
   - [Token Resolution Pipeline](#token-resolution-pipeline)
   - [Adding a New Recipient Group](#adding-a-new-recipient-group)
   - [Database Schema](#database-schema)

---

## Overview

The email system has three parts that work together:

| Part | Purpose |
|---|---|
| **Email Templates** | Reusable HTML shells (layout, colours, logo) plus default message content |
| **Send Email (Campaigns)** | Compose a message for a specific group and send it in one step |
| **Email Log** | Permanent record of every email sent, including the exact HTML delivered |

All group emails are sent with recipients in **BCC** — members cannot see each other's addresses.

---

## SMTP Configuration

Before sending any email, configure your outgoing mail server under **Admin → Site Settings → Email (SMTP)**.

| Setting | Description |
|---|---|
| **SMTP Host** | Your mail server hostname (e.g. `smtp.mail.me.com`, `smtp.gmail.com`) |
| **SMTP Port** | `587` for TLS/STARTTLS (recommended), `465` for SSL, `25` for plain |
| **Use TLS** | Enable STARTTLS encryption — leave enabled unless your server requires otherwise |
| **SMTP Username** | Usually your full email address. Stored encrypted in the database |
| **SMTP Password** | Your mail account password. Stored encrypted in the database |
| **From Email** | The sender address recipients will see (e.g. `noreply@yourclub.ca`) |
| **From Name** | The display name next to the sender address (e.g. `Aquamaster Swimming Club`) |

> **Transition note:** When these settings are saved they immediately override the server-level SMTP configuration (`.env` / `app_local.php`) without requiring a server restart. Leave all fields blank to fall back to the server configuration.

---

## Email Templates

Navigate to **Admin → Email → Templates** to manage templates.

### Template Categories

| Category | Use Case |
|---|---|
| **System / Transactional** | Automated one-to-one emails triggered by the application: password reset, payment confirmation, meet registration confirmation, volunteer confirmation, etc. |
| **Group Broadcast** | Targeted emails sent manually to a specific group (meet swimmers, executives, committee members, etc.) |
| **Newsletter** | Periodic emails (weekly, biweekly, monthly, or ad-hoc) that can include automatically generated lists of upcoming events, news articles, and practice changes using `{{period.*}}` tokens |

### The Template Shell (Monaco Editor)

The **Template Shell** is the HTML wrapper around every email — the structural frame that includes your logo, header, footer, colour scheme, and layout. It is edited with Monaco (the same editor used in VS Code).

Key rules for the shell:

- **Must contain `{{body}}`** — this is the injection point where the message content is inserted at send time. The validator will warn you if it is missing.
- Write standard HTML. Inline CSS is recommended for maximum email client compatibility.
- Use `{{token_name}}` placeholders anywhere in the shell (see [Available Tokens](#available-tokens)). Tokens are resolved at send time.
- The shell is **not translated** — it is language-agnostic. Put bilingual labels (e.g. "Unsubscribe / Se désabonner") directly in the HTML or via CMS tokens.
- Press `{{` in the editor to trigger the token autocomplete list.

**Minimal shell example:**

```html
<!DOCTYPE html>
<html>
<head><meta charset="utf-8"></head>
<body style="font-family:Arial,sans-serif;background:#f4f4f4;margin:0;padding:0">
  <table width="600" align="center" cellpadding="0" cellspacing="0"
         style="background:#ffffff;margin:24px auto;border-radius:6px;overflow:hidden">
    <tr>
      <td style="background:#003087;padding:20px;text-align:center">
        <h1 style="color:#ffffff;margin:0">{{site.name}}</h1>
      </td>
    </tr>
    <tr>
      <td style="padding:32px">
        {{body}}
      </td>
    </tr>
    <tr>
      <td style="background:#f0f0f0;padding:12px;text-align:center;font-size:12px;color:#888">
        © {{site.year}} {{site.name}} — <a href="{{site.url}}">{{site.url}}</a>
      </td>
    </tr>
  </table>
</body>
</html>
```

### The Default Body (Quill Editor)

The **Default Body** is the actual message content — the text, paragraphs, lists, and links that appear inside `{{body}}` in the shell. It is edited with Quill (a rich-text editor) and is **translatable**: each configured site language gets its own editor panel.

- For **System / Transactional** templates, the default body provides the standard message text. It can include tokens like `{{user.first_name}}` that are resolved per-recipient at send time.
- For **Group / Newsletter** templates, the default body is a starting point that the sender can edit or replace each time they compose a campaign.
- The default body is **optional** — if left blank, the sender must provide body content each time at the campaign compose step.

### Subject Lines

Each template has a subject field per configured site language (e.g. English and French). The subject also supports `{{token_name}}` placeholders.

- For **individual** sends where the recipient has a `preferred_language` set, the matching locale subject is used.
- For **group / bilingual** sends, the subject field from the template is used as-is. Convention: write a bilingual subject in the template itself, e.g. `Spring Meet Results / Résultats de la compétition de printemps`.

### Available Tokens

Tokens are written as `{{token_name}}` and can appear in the shell, subject, or body content.

#### System Tokens (available in all templates)

| Token | Value |
|---|---|
| `{{site.name}}` | Club name from site settings |
| `{{site.url}}` | Full URL of the site |
| `{{site.year}}` | Current year (e.g. `2026`) |
| `{{site.email}}` | The club's address: Site Settings → Club Generic Email (`club_email`). Empty when that setting is. |
| `{{body}}` | Injection point for message body — **required in the shell** |

#### User / Recipient Tokens

| Token | Value |
|---|---|
| `{{user.first_name}}` | Recipient's first name |
| `{{user.last_name}}` | Recipient's last name |
| `{{user.email}}` | Recipient's email address |

> These are populated by the calling code (e.g. a Mailer method). They are most useful in System / Transactional templates.

#### Meet Tokens

| Token | Value |
|---|---|
| `{{meet.name}}` | Meet name |
| `{{meet.start_date}}` | Meet start date |
| `{{meet.end_date}}` | Meet end date |
| `{{meet.registration_deadline}}` | Registration deadline |
| `{{meet.location}}` | Meet location |
| `{{meet.register_url}}` | Swimmer registration URL |
| `{{meet.volunteer_url}}` | Volunteer sign-up URL |

#### Newsletter Period Tokens

These tokens are only meaningful in templates with category **Newsletter**. They are resolved at send time based on the start and end dates entered in the campaign compose form.

| Token | Resolves to |
|---|---|
| `{{period.events}}` | An HTML `<ul>` list of club events whose date falls within the specified period, each linked to its public view page |
| `{{period.news}}` | An HTML `<ul>` list of news articles published within the period, each linked to its public view page |
| `{{period.practice_changes}}` | An HTML `<ul>` list of practices within the period whose status is `cancelled` or `modified`, with links |

If there are no items for a given token, a localised "nothing to show" message is rendered instead of an empty list.

#### CMS Tokens

Any token defined in **Admin → Settings → Tokens** (the CMS token library) is also available in email templates using the same `{{token_key}}` syntax. This includes bilingual labels, URLs, images, and any other custom values defined for the site.

---

## Sending a Group Email

Navigate to **Admin → Email → Send Email** (or click **Send Campaign** from the template edit page).

### Compose Form

1. **Select a template** — the subject and default body are pre-filled from the template. Both can be edited before sending.
2. **Subject Override** — leave blank to use the template subject, or type a new one. For bilingual sends, convention is `EN subject | Sujet FR`.
3. **Message Body** — one Quill editor per configured site language. Content is written here and injected into `{{body}}` in the template shell. If editing bilingual content, write both languages in their respective editors.
4. **Tick one or more recipient groups** — see [Recipient Groups](#recipient-groups). *Season Members* and *Coaches* start ticked, with the season filter on the current season.
5. **Preview Recipient Count** — click the button to confirm how many addresses will be in the BCC list before sending.
6. **Send Email** — opens a confirmation modal showing the recipient count. Confirm to send.

### Recipient Groups

| Group | Source of email addresses |
|---|---|
| **Season Members** | All users with a membership record for the selected season (a season is required) |
| **Coaches** | All `club_coaches` for the selected season (or every season if none is chosen) |
| **Meet Swimmers** | All swimmer registration records for the selected meet (optionally filtered by registration status: Confirmed / Pending / Cancelled) |
| **Meet Volunteers** | All volunteer sign-ups for the selected meet |
| **Club Executives** | All executive board members for the selected season |
| **Committee Members** | All committee members for the selected season |

Any number of groups can be combined in one send. Addresses are deduplicated across all of them (case-insensitively) — each address appears in the BCC list only once regardless of how many groups or records it appears in. The season filter applies to every season-based group chosen, the meet filter to every meet-based one.

Large recipient lists are automatically split into batches of up to 490 BCC recipients per SMTP transaction to stay within common email provider limits.

### Newsletter Mode

When you select a template with category **Newsletter**, an additional **Newsletter Period** section appears with two date fields:

- **Start Date** — the beginning of the period to report on
- **End Date** — the end of the period to report on

These dates are used to resolve the `{{period.events}}`, `{{period.news}}`, and `{{period.practice_changes}}` tokens in the template body. A common workflow:

1. Create a Newsletter template with `{{period.events}}`, `{{period.news}}`, and `{{period.practice_changes}}` placed at appropriate spots in the default body or shell.
2. Each week (or month), go to Send Email, select the newsletter template, select Season Members as the group, set the period to the past week (or month), optionally add a personal note in the body editor, and send.

The recipients get a bilingual summary of what happened, with links back to the site, without the administrator having to manually compile the content.

### Bilingual Emails

Group emails are always sent in all languages configured for the site. The compose form provides one body editor per configured language. At send time, the per-locale bodies are merged into a single bilingual HTML email:

- If only one locale has content, it is sent as-is (no wrapper).
- If multiple locales have content, each is wrapped in a `<div lang="xx">` block. This signals to screen readers and email clients which language each section is in.

For the subject line, write both languages in the single Subject Override field, e.g.:  
`Spring Newsletter / Bulletin de printemps`

---

## Email Log

Navigate to **Admin → Email → Email Log** to review all emails sent through the system.

The log records:

- When the email was sent and by whom
- The recipient group and filter parameters used (e.g. which meet or season)
- How many recipients received it
- The exact subject line sent
- A full HTML preview of the email exactly as it was delivered (rendered in a sandboxed iframe)
- The send status: **Sent**, **Partial** (some batches failed), or **Failed**
- Any error messages from the SMTP server

The log is filterable by recipient group and date range.

> The log stores the resolved HTML (tokens already substituted) — it is a faithful record of what each recipient actually received, regardless of any subsequent changes to the template.

---

## Individual / Transactional Emails

System / Transactional templates are used by the application itself for automated one-to-one emails. Examples already in the system (using static PHP template files) include meet registration verification, payment confirmation, and volunteer confirmation.

**Preferred language:** When sending to a single user, the system checks `users.preferred_language`. If it is set to a valid configured locale (e.g. `fr`), the locale-specific subject is used. The email body is bilingual by default (written that way in the template).

### Using a Template in Code

```php
use App\Mailer\BroadcastMailer;

// Load the template (must be active)
$template = $this->fetchTable('EmailTemplates')->findBySlug('meet_registration_confirm');

if ($template) {
    $this->getMailer('Broadcast')->send('individual', [
        $template,
        $swimmer->email,                     // recipient address
        $swimmer->first_name,                // recipient display name
        $user->preferred_language ?? 'en',   // locale for subject selection
        null,                                // null = use template's default_body
        [                                    // extra token values
            'user.first_name' => $swimmer->first_name,
            'meet.name'       => $meet->name,
            'meet.start_date' => $meet->start_datetime->format('F j, Y'),
        ],
    ]);
}
```

If no DB template is found (e.g. slug does not exist yet), fall back to the existing static PHP template approach — the system degrades gracefully.

---

## Developer Reference

### BroadcastMailer

`src/Mailer/BroadcastMailer.php`

| Method | Description |
|---|---|
| `individual($template, $email, $name, $locale, $bodyContent, $extraTokens)` | Sends to one recipient. Uses locale-specific subject. |
| `group($template, $recipients, $bodyContent, $extraTokens, $subjectOverride)` | Sends to many recipients via BCC. Batches automatically. |

`$recipients` is an array of `['email' => '...', 'name' => '...']` entries.  
`$extraTokens` is a flat `['token.key' => 'value']` map that overrides the base token map.

### Token Resolution Pipeline

For every send, tokens are resolved in the following priority order (later entries win):

1. **Site builtins:** `site.name`, `site.url`, `site.year`, `site.email`
2. **CMS tokens** from the `cms_tokens` table for the active locale
3. **Caller-supplied `$extraTokens`** (meet data, user data, period lists, etc.)
4. **`{{body}}`** replaced last, with the fully-resolved body content string

Unrecognised tokens (no match in the map) are left as-is in the output (`{{unknown.token}}`), making them easy to spot during testing.

### Adding a New Recipient Group

1. Add the key and label to `RecipientGroups::labels()` (`src/Service/Email/RecipientGroups.php`); the compose form's checkboxes and the email log both read it.
2. Add a `case` to `RecipientGroups::people()` returning rows with `email`, `first_name`, `last_name`.
3. If it filters by season or meet, add its key to `SEASON_GROUPS` or `MEET_GROUPS`, which show the matching filter in the form. A new kind of sub-filter needs its HTML beside `filter-season` / `filter-meet` and a line in `syncGroupFilters()`.

### Database Schema

#### `email_templates`

| Column | Type | Notes |
|---|---|---|
| `id` | INT UNSIGNED | Primary key |
| `slug` | VARCHAR(100) | Unique machine name used in code to load the template |
| `name` | VARCHAR(200) | Human label shown in the admin UI |
| `category` | VARCHAR(20) | `system` \| `group` \| `newsletter` |
| `description` | TEXT | Admin notes on purpose and tokens |
| `body_html` | LONGTEXT | Monaco-edited HTML shell; must contain `{{body}}` |
| `subject` | VARCHAR(300) | Translatable via `content_translations` |
| `default_body` | LONGTEXT | Translatable via `content_translations`; Quill-edited |
| `is_active` | TINYINT(1) | Only active templates appear in the send form |
| `created / modified` | DATETIME | Timestamp behavior |
| `created_by / modified_by` | CHAR(36) | WhoDidIt behavior |

Translations for `subject` and `default_body` are stored in the shared `content_translations` EAV table (same as CMS tokens, seasons, etc.) under the `email_templates` model name.

#### `email_logs`

| Column | Type | Notes |
|---|---|---|
| `id` | INT UNSIGNED | Primary key |
| `email_template_id` | INT UNSIGNED | FK to `email_templates`; NULL for ad-hoc sends |
| `template_slug` | VARCHAR(100) | Snapshot of slug at send time |
| `recipient_group` | VARCHAR(255) | Group keys used for this send, comma-joined (`season_members,coaches`) |
| `recipient_filter` | TEXT (JSON) | Filter parameters (season_id, meet_id, status, etc.) |
| `subject` | VARCHAR(300) | Exact subject line sent |
| `body_html_sent` | LONGTEXT | Exact full HTML email delivered |
| `sent_to_count` | INT | Number of BCC recipients |
| `sent_at` | DATETIME | |
| `sent_by` | CHAR(36) | `users.id` of the sending admin |
| `status` | VARCHAR(20) | `sent` \| `partial` \| `failed` |
| `error_message` | TEXT | SMTP error detail if applicable |
| `period_start / period_end` | DATE | Newsletter period dates |
| `created` | DATETIME | |
