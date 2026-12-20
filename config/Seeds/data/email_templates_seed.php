<?php
/**
 * Seed data for the email_templates table.
 *
 * One example template per category (system, group, newsletter).
 *
 * body_html   — Complete HTML email shell. Must contain {{body}}.
 *               Token placeholders ({{color.primary}}, {{site.name}}, etc.)
 *               are resolved at send time by the token engine.
 *
 * {locale}_subject      — Translatable subject line.
 * {locale}_default_body — Translatable default body (injected into {{body}}).
 *
 * Design goals:
 *   • Mobile-first: single column, max 580 px, 16 px body text.
 *   • No large image banners — club name as text in the header.
 *   • Brand colours via {{color.primary}} / {{color.secondary}} tokens.
 *   • Table-based layout for broad email-client compatibility.
 */

$shell = <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{{site.name}}</title>
</head>
<body style="margin:0;padding:0;background-color:#f0f2f5;font-family:Arial,Helvetica,sans-serif;-webkit-text-size-adjust:100%;text-size-adjust:100%;">

  <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
         style="background-color:#f0f2f5;">
    <tr>
      <td align="center" style="padding:24px 12px 32px;">

        <!-- Card — max 580 px -->
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
               style="max-width:580px;background:#ffffff;border-radius:6px;
                      box-shadow:0 1px 4px rgba(0,0,0,.08);overflow:hidden;">

          <!-- Header: primary colour + club name as text (no image banner) -->
          <tr>
            <td style="background-color:{{color.primary}};padding:20px 24px;">
              <p style="margin:0;font-size:18px;font-weight:700;
                         color:{{color.primary.text}};letter-spacing:.2px;line-height:1.3;">
                {{site.name}}
              </p>
            </td>
          </tr>

          <!-- Secondary accent bar -->
          <tr>
            <td style="background-color:{{color.secondary}};height:4px;
                        font-size:1px;line-height:1px;">&nbsp;</td>
          </tr>

          <!-- Body content — injected at send time -->
          <tr>
            <td style="padding:28px 24px 24px;color:#1a1a1a;
                        font-size:16px;line-height:1.65;">
              {{body}}
            </td>
          </tr>

          <!-- Footer -->
          <tr>
            <td style="padding:14px 24px;background-color:#f8f9fa;
                        border-top:3px solid {{color.secondary}};
                        font-size:13px;color:#6c757d;
                        text-align:center;line-height:1.5;">
              &copy; {{site.year}} {{site.name}}<br>
              <a href="{{site.url}}"
                 style="color:{{color.primary}};text-decoration:none;">{{site.url}}</a>
            </td>
          </tr>

        </table>

      </td>
    </tr>
  </table>

</body>
</html>
HTML;

return [

    // ── System / Transactional ───────────────────────────────────────────────
    [
        'slug'        => 'system_notification',
        'name'        => 'System Notification',
        'category'    => 'system',
        'description' => 'Generic transactional template for automated messages '
                       . '(confirmations, account notices, password resets). '
                       . 'The {{body}} token is replaced with the specific message at send time.',
        'body_html'   => $shell,
        'is_active'   => true,

        'en_subject' => 'Message from {{site.name}}',
        'fr_subject' => 'Message de {{site.name}}',

        'en_default_body' => '<p>Hello {{user.first_name}},</p>
<p>This is a message from <strong>{{site.name}}</strong>.</p>
<p>If you have any questions, please reply to this email or visit us at
<a href="{{site.url}}" style="color:{{color.primary}};">{{site.url}}</a>.</p>
<p>Thank you,<br>The {{site.name}} Team</p>',

        'fr_default_body' => '<p>Bonjour {{user.first_name}},</p>
<p>Voici un message de <strong>{{site.name}}</strong>.</p>
<p>Si vous avez des questions, répondez à ce courriel ou visitez notre site au
<a href="{{site.url}}" style="color:{{color.primary}};">{{site.url}}</a>.</p>
<p>Merci,<br>L\'équipe de {{site.name}}</p>',
    ],

    // ── Group Broadcast ──────────────────────────────────────────────────────
    [
        'slug'        => 'group_broadcast',
        'name'        => 'Group Broadcast',
        'category'    => 'group',
        'description' => 'General-purpose template for targeted announcements sent to a '
                       . 'specific group of members (meet swimmers, volunteers, season '
                       . 'members, executives, etc.). Edit the default body or write a '
                       . 'fresh message at send time.',
        'body_html'   => $shell,
        'is_active'   => true,

        'en_subject' => 'Announcement from {{site.name}}',
        'fr_subject' => 'Annonce de {{site.name}}',

        'en_default_body' => '<p>Hello everyone,</p>
<p>We have an update to share with you from <strong>{{site.name}}</strong>.</p>
<p>[Write your message here. For meet-specific broadcasts you can use tokens such as
<strong>{{meet.name}}</strong>, <strong>{{meet.start_date}}</strong>,
and <strong>{{meet.register_url}}</strong>.]</p>
<p>If you have questions, feel free to reply to this message.</p>
<p>Best regards,<br>The {{site.name}} Team</p>',

        'fr_default_body' => '<p>Bonjour à tous,</p>
<p>Nous avons une mise à jour à partager avec vous de la part de <strong>{{site.name}}</strong>.</p>
<p>[Écrivez votre message ici. Pour les envois liés à une compétition, vous pouvez utiliser les jetons
<strong>{{meet.name}}</strong>, <strong>{{meet.start_date}}</strong>
et <strong>{{meet.register_url}}</strong>.]</p>
<p>Si vous avez des questions, n\'hésitez pas à répondre à ce message.</p>
<p>Cordialement,<br>L\'équipe de {{site.name}}</p>',
    ],

    // ── Newsletter ───────────────────────────────────────────────────────────
    [
        'slug'        => 'newsletter_club',
        'name'        => 'Club Newsletter',
        'category'    => 'newsletter',
        'description' => 'Periodic newsletter sent to season members. Uses period.* tokens '
                       . 'to automatically pull events, news articles, and practice-schedule '
                       . 'changes for the covered date range.',
        'body_html'   => $shell,
        'is_active'   => true,

        'en_subject' => '{{site.name}} Newsletter',
        'fr_subject' => 'Bulletin de {{site.name}}',

        'en_default_body' => '<p>Hello everyone,</p>
<p>Here is what\'s happening at <strong>{{site.name}}</strong>.</p>

<h2 style="font-size:17px;font-weight:700;color:{{color.primary}};
            margin:24px 0 8px;padding-bottom:6px;
            border-bottom:2px solid {{color.secondary}};">
  Upcoming Events
</h2>
{{period.events}}

<h2 style="font-size:17px;font-weight:700;color:{{color.primary}};
            margin:24px 0 8px;padding-bottom:6px;
            border-bottom:2px solid {{color.secondary}};">
  Latest News
</h2>
{{period.news}}

<h2 style="font-size:17px;font-weight:700;color:{{color.primary}};
            margin:24px 0 8px;padding-bottom:6px;
            border-bottom:2px solid {{color.secondary}};">
  Practice Schedule Changes
</h2>
{{period.practice_changes}}

<p style="margin-top:24px;">See you in the pool!<br>The {{site.name}} Team</p>',

        'fr_default_body' => '<p>Bonjour à tous,</p>
<p>Voici ce qui se passe à <strong>{{site.name}}</strong>.</p>

<h2 style="font-size:17px;font-weight:700;color:{{color.primary}};
            margin:24px 0 8px;padding-bottom:6px;
            border-bottom:2px solid {{color.secondary}};">
  Événements à venir
</h2>
{{period.events}}

<h2 style="font-size:17px;font-weight:700;color:{{color.primary}};
            margin:24px 0 8px;padding-bottom:6px;
            border-bottom:2px solid {{color.secondary}};">
  Dernières nouvelles
</h2>
{{period.news}}

<h2 style="font-size:17px;font-weight:700;color:{{color.primary}};
            margin:24px 0 8px;padding-bottom:6px;
            border-bottom:2px solid {{color.secondary}};">
  Changements aux entraînements
</h2>
{{period.practice_changes}}

<p style="margin-top:24px;">À la piscine !<br>L\'équipe de {{site.name}}</p>',
    ],

    // ── Season registration confirmation (trigger: season_registration.completed) ──
    [
        'slug'        => 'season_registration_completed',
        'name'        => 'Season Registration Confirmed',
        'category'    => 'system',
        'description' => 'Sent when a swimmer completes a season registration. '
                       . 'Tokens: {{user.first_name}}, {{season.name}}, {{membership.package}}, '
                       . '{{membership.total}}, {{membership.view_url}}, {{membership.order_recap}}, '
                       . '{{membership.next_practices}}.',
        'body_html'   => $shell,
        'is_active'   => true,

        'en_subject' => 'Registration confirmed — {{season.name}}',
        'fr_subject' => 'Inscription confirmée — {{season.name}}',

        'en_default_body' => '<p>Hi {{user.first_name}}!</p>
<p>Your registration for the <strong>{{season.name}}</strong> season is <strong>confirmed</strong>. Welcome to the club!</p>
<p><strong>Package:</strong> {{membership.package}}<br><strong>Total:</strong> ${{membership.total}}</p>
{{membership.order_recap}}
<p>We can\'t wait to see you in the water! Here are your upcoming practices:</p>
{{membership.next_practices}}
<p style="text-align:center;margin:32px 0;">
  <a href="{{membership.view_url}}" style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">View My Registration</a>
</p>',

        'fr_default_body' => '<p>Bonjour {{user.first_name}}!</p>
<p>Votre inscription pour la saison <strong>{{season.name}}</strong> est <strong>confirmée</strong>. Bienvenue au club !</p>
<p><strong>Forfait :</strong> {{membership.package}}<br><strong>Total :</strong> {{membership.total}} $</p>
{{membership.order_recap}}
<p>Nous avons hâte de vous voir dans l\'eau ! Voici vos prochains entraînements :</p>
{{membership.next_practices}}
<p style="text-align:center;margin:32px 0;">
  <a href="{{membership.view_url}}" style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">Voir mon inscription</a>
</p>',
    ],

    // ── Season registration saved for later (trigger: season_registration.saved → subject) ──
    [
        'slug'        => 'season_membership_rebate_applied',
        'name'        => 'Membership Rebate Applied',
        'category'    => 'system',
        'description' => 'Sent when an administrator applies a rebate to a membership. Itemises the package '
                       . 'fee, the rebate and the new balance, and links to the payment step. '
                       . 'Tokens: {{user.first_name}}, {{season.name}}, {{membership.package}}, {{membership.fee}}, '
                       . '{{rebate.name}}, {{rebate.amount}}, {{rebate.notes}}, {{membership.rebates}}, '
                       . '{{membership.amount_due}}, {{membership.payment_url}}.',
        'body_html'   => $shell,
        'is_active'   => true,

        'en_subject' => 'A rebate has been applied to your registration ({{season.name}})',
        'fr_subject' => 'Un rabais a été appliqué à votre inscription ({{season.name}})',

        'en_default_body' => '<p>Hi {{user.first_name}}!</p>
<p>Good news — the club has applied a rebate to your <strong>{{season.name}}</strong> registration.</p>
<table role="presentation" cellpadding="6" cellspacing="0" style="width:100%;max-width:460px;border-collapse:collapse;margin:20px 0;">
  <tr><td style="color:#6c757d;">{{membership.package}}</td><td align="right">{{membership.fee}}</td></tr>
  <tr><td style="color:#198754;">{{rebate.name}}</td><td align="right" style="color:#198754;">− {{rebate.amount}}</td></tr>
  <tr><td colspan="2" style="color:#6c757d;font-size:0.875em;padding-top:0;">{{rebate.notes}}</td></tr>
  <tr><td style="border-top:1px solid #dee2e6;font-weight:600;">Still owing</td>
      <td align="right" style="border-top:1px solid #dee2e6;font-weight:600;">{{membership.amount_due}}</td></tr>
</table>
<p>Total rebates on this registration: {{membership.rebates}}</p>
<p>You can pay the new balance by card at any time, or keep to the cheque or e-transfer arrangement if that is what you chose:</p>
<p style="text-align:center;margin:32px 0;">
  <a href="{{membership.payment_url}}" style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">Pay the new balance</a>
</p>
<p style="color:#6c757d;font-size:0.875em">If the button doesn\'t work, copy and paste this link into your browser:<br>{{membership.payment_url}}</p>',

        'fr_default_body' => '<p>Bonjour {{user.first_name}}!</p>
<p>Bonne nouvelle — le club a appliqué un rabais à votre inscription pour la saison <strong>{{season.name}}</strong>.</p>
<table role="presentation" cellpadding="6" cellspacing="0" style="width:100%;max-width:460px;border-collapse:collapse;margin:20px 0;">
  <tr><td style="color:#6c757d;">{{membership.package}}</td><td align="right">{{membership.fee}}</td></tr>
  <tr><td style="color:#198754;">{{rebate.name}}</td><td align="right" style="color:#198754;">− {{rebate.amount}}</td></tr>
  <tr><td colspan="2" style="color:#6c757d;font-size:0.875em;padding-top:0;">{{rebate.notes}}</td></tr>
  <tr><td style="border-top:1px solid #dee2e6;font-weight:600;">Solde à payer</td>
      <td align="right" style="border-top:1px solid #dee2e6;font-weight:600;">{{membership.amount_due}}</td></tr>
</table>
<p>Total des rabais sur cette inscription : {{membership.rebates}}</p>
<p>Vous pouvez payer le nouveau solde par carte à tout moment, ou conserver l\'entente de paiement par chèque ou virement si c\'est ce que vous avez choisi :</p>
<p style="text-align:center;margin:32px 0;">
  <a href="{{membership.payment_url}}" style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">Payer le nouveau solde</a>
</p>
<p style="color:#6c757d;font-size:0.875em">Si le bouton ne fonctionne pas, copiez ce lien dans votre navigateur :<br>{{membership.payment_url}}</p>',
    ],
    [
        'slug'        => 'season_registration_payment_pending',
        'name'        => 'Season Registration Awaiting Payment',
        'category'    => 'system',
        'description' => 'Sent when a swimmer finishes registering but chooses to pay by cheque or e-transfer. '
                       . 'Confirms the registration was received, states it stays pending until the club records '
                       . 'the payment, and links straight to the payment step so they can pay by card instead. '
                       . 'Tokens: {{user.first_name}}, {{season.name}}, {{membership.amount_due}}, {{membership.payment_url}}.',
        'body_html'   => $shell,
        'is_active'   => true,

        'en_subject' => 'Registration received — payment pending ({{season.name}})',
        'fr_subject' => 'Inscription reçue — paiement en attente ({{season.name}})',

        'en_default_body' => '<p>Hi {{user.first_name}}!</p>
<p>We have received your registration for the <strong>{{season.name}}</strong> season. Thank you!</p>
<p><strong>Your registration is not complete yet.</strong> You chose to pay by cheque or e-transfer, and a club volunteer records those by hand — so your registration will be marked complete a few days after your payment reaches us.</p>
<p>Amount still owing: <strong>{{membership.amount_due}}</strong></p>
<p>Would you rather pay by card? You can do that at any time — everything you chose has been saved:</p>
<p style="text-align:center;margin:32px 0;">
  <a href="{{membership.payment_url}}" style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">Pay by card</a>
</p>
<p style="color:#6c757d;font-size:0.875em">If the button doesn\'t work, copy and paste this link into your browser:<br>{{membership.payment_url}}</p>',

        'fr_default_body' => '<p>Bonjour {{user.first_name}}!</p>
<p>Nous avons reçu votre inscription pour la saison <strong>{{season.name}}</strong>. Merci!</p>
<p><strong>Votre inscription n\'est pas encore complète.</strong> Vous avez choisi de payer par chèque ou virement Interac, et un bénévole du club enregistre ces paiements manuellement — votre inscription sera donc confirmée quelques jours après la réception de votre paiement.</p>
<p>Montant à payer : <strong>{{membership.amount_due}}</strong></p>
<p>Vous préférez payer par carte? Vous pouvez le faire à tout moment — vos choix ont été conservés :</p>
<p style="text-align:center;margin:32px 0;">
  <a href="{{membership.payment_url}}" style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">Payer par carte</a>
</p>
<p style="color:#6c757d;font-size:0.875em">Si le bouton ne fonctionne pas, copiez ce lien dans votre navigateur :<br>{{membership.payment_url}}</p>',
    ],
    [
        'slug'        => 'season_registration_saved',
        'name'        => 'Season Registration Saved for Later',
        'category'    => 'system',
        'description' => 'Sent when a swimmer saves an in-progress season registration to finish later. '
                       . 'Tokens: {{user.first_name}}, {{season.name}}, {{membership.resume_url}}.',
        'body_html'   => $shell,
        'is_active'   => true,

        'en_subject' => 'Registration saved — {{season.name}}',
        'fr_subject' => 'Inscription enregistrée — {{season.name}}',

        'en_default_body' => '<p>Hi {{user.first_name}}!</p>
<p>Your registration for the <strong>{{season.name}}</strong> season has been <strong>saved</strong>. You can return at any time to pick up where you left off.</p>
<p style="text-align:center;margin:32px 0;">
  <a href="{{membership.resume_url}}" style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">Continue My Registration</a>
</p>
<p style="color:#6c757d;font-size:0.875em">If the button doesn\'t work, copy and paste this link into your browser:<br>{{membership.resume_url}}</p>',

        'fr_default_body' => '<p>Bonjour {{user.first_name}}!</p>
<p>Votre inscription pour la saison <strong>{{season.name}}</strong> a été <strong>enregistrée</strong>. Vous pouvez revenir à tout moment pour la compléter.</p>
<p style="text-align:center;margin:32px 0;">
  <a href="{{membership.resume_url}}" style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">Poursuivre mon inscription</a>
</p>
<p style="color:#6c757d;font-size:0.875em">Si le bouton ne fonctionne pas, copiez et collez ce lien dans votre navigateur :<br>{{membership.resume_url}}</p>',
    ],

    // ── New user welcome (trigger: user.registered → subject) ──
    [
        'slug' => 'user_welcome', 'name' => 'New User Welcome', 'category' => 'system',
        'description' => 'Welcome email to a newly registered user. Tokens: {{user.first_name}}, {{user.username}}, {{user.email}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'Welcome to {{site.name}}!',
        'fr_subject' => 'Bienvenue à {{site.name}} !',
        'en_default_body' => '<p>Hi {{user.first_name}}!</p>
<p>Welcome to <strong>{{site.name}}</strong> — your account has been created.</p>
<p>Your username is <strong>{{user.username}}</strong>. You can sign in any time at <a href="{{site.url}}" style="color:{{color.primary}};">{{site.url}}</a>.</p>
{{registration.cta}}
<p>See you in the water!</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}}!</p>
<p>Bienvenue à <strong>{{site.name}}</strong> — votre compte a été créé.</p>
<p>Votre nom d\'utilisateur est <strong>{{user.username}}</strong>. Vous pouvez vous connecter à tout moment au <a href="{{site.url}}" style="color:{{color.primary}};">{{site.url}}</a>.</p>
{{registration.cta}}
<p>À la piscine !</p>',
    ],

    // ── New user admin notification (trigger: user.registered → executives) ──
    [
        'slug' => 'user_registered_admin', 'name' => 'New User — Admin Notice', 'category' => 'system',
        'description' => 'Notifies club executives that a new user registered. Tokens: {{user.first_name}}, {{user.last_name}}, {{user.email}}, {{user.username}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'New registration: {{user.first_name}} {{user.last_name}}',
        'fr_subject' => 'Nouvelle inscription : {{user.first_name}} {{user.last_name}}',
        'en_default_body' => '<p>A new user just registered on <strong>{{site.name}}</strong>:</p>
<ul><li><strong>{{user.first_name}} {{user.last_name}}</strong></li><li>{{user.email}}</li><li>Username: {{user.username}}</li></ul>',
        'fr_default_body' => '<p>Un nouvel utilisateur vient de s\'inscrire sur <strong>{{site.name}}</strong> :</p>
<ul><li><strong>{{user.first_name}} {{user.last_name}}</strong></li><li>{{user.email}}</li><li>Nom d\'utilisateur : {{user.username}}</li></ul>',
    ],

    // ── Meet registration confirmation (trigger: meet_registration.confirmed) ──
    [
        'slug' => 'meet_registration_confirmed', 'name' => 'Meet Registration Confirmed', 'category' => 'system',
        'description' => 'Sent when a swimmer\'s meet registration is confirmed. Tokens: {{user.first_name}}, '
            . '{{meet.name}}, {{registration.event_list}}, {{registration.total}}, {{meet.view_url}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'Registration confirmed — {{meet.name}}',
        'fr_subject' => 'Inscription confirmée — {{meet.name}}',
        'en_default_body' => '<p>Hi {{user.first_name}}!</p>
<p>Great news — your registration for <strong>{{meet.name}}</strong> is confirmed!</p>
{{registration.event_list}}
<p><strong>Total:</strong> ${{registration.total}}</p>
<p style="text-align:center;margin:32px 0;"><a href="{{meet.view_url}}" style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">View My Registration</a></p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}}!</p>
<p>Bonne nouvelle — votre inscription à <strong>{{meet.name}}</strong> est confirmée !</p>
{{registration.event_list}}
<p><strong>Total :</strong> {{registration.total}} $</p>
<p style="text-align:center;margin:32px 0;"><a href="{{meet.view_url}}" style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">Voir mon inscription</a></p>',
    ],

    // ── Payment link for an entry the club made (trigger: meet_registration.payment_requested) ──
    // phpcs:disable Generic.Files.LineLength.TooLong
    [
        'slug' => 'meet_registration_payment_requested', 'name' => 'Meet Entry Payment Link', 'category' => 'system',
        'description' => 'Sent when the club enters a swimmer in a meet and they have not paid yet. Tokens: {{user.first_name}}, {{meet.name}}, {{registration.amount}}, {{registration.events}}, {{registration.pay_url}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'Your entry for {{meet.name}} — payment',
        'fr_subject' => 'Votre inscription à {{meet.name}} — paiement',
        'en_default_body' => '<p>Hi {{user.first_name}}!</p>
<p>The club has entered you in <strong>{{meet.name}}</strong> ({{registration.events}} events) and pays the host\'s entry fees.</p>
{{registration.event_list}}
<p>Your share for the entry is <strong>${{registration.amount}}</strong>. You can pay it by card, no sign-in needed:</p>
<p style="text-align:center;margin:32px 0;"><a href="{{registration.pay_url}}" style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">Pay ${{registration.amount}}</a></p>
<p>If you have already paid the club another way, you can ignore this message.</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}}!</p>
<p>Le club vous a inscrit à <strong>{{meet.name}}</strong> ({{registration.events}} épreuves) et règle les frais d\'inscription de l\'hôte.</p>
{{registration.event_list}}
<p>Votre part pour l\'inscription est de <strong>{{registration.amount}} $</strong>. Vous pouvez la payer par carte, sans vous connecter :</p>
<p style="text-align:center;margin:32px 0;"><a href="{{registration.pay_url}}" style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">Payer {{registration.amount}} $</a></p>
<p>Si vous avez déjà payé le club autrement, vous pouvez ignorer ce message.</p>',
    ],
    // phpcs:enable

    // ── Volunteer sign-up confirmation (trigger: meet_volunteer.signed_up) ──
    [
        'slug' => 'meet_volunteer_signed_up', 'name' => 'Volunteer Sign-up Confirmed', 'category' => 'system',
        'description' => 'Sent when a volunteer signs up for a meet. Tokens: {{user.first_name}}, {{meet.name}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'Volunteer sign-up confirmed — {{meet.name}}',
        'fr_subject' => 'Inscription bénévole confirmée — {{meet.name}}',
        'en_default_body' => '<p>Hi {{user.first_name}}!</p>
<p>Thank you for signing up to volunteer at <strong>{{meet.name}}</strong>!</p>
<p>The meet coordinator will be in touch with your assignment details.</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}}!</p>
<p>Merci de vous être inscrit(e) comme bénévole à <strong>{{meet.name}}</strong> !</p>
<p>Le coordonnateur de la compétition communiquera avec vous au sujet de votre affectation.</p>',
    ],

    // ── Coach membership invitation (trigger: coach_membership.invited) ──
    [
        'slug' => 'coach_membership_invited', 'name' => 'Coach Membership Invitation', 'category' => 'system',
        'description' => 'Sent when the season wizard auto-creates a coach\'s swimmer membership. Tokens: {{user.first_name}}, {{season.name}}, {{membership.package}}, {{membership.fee}}, {{membership.action_url}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'Your swimmer membership — {{season.name}}',
        'fr_subject' => 'Votre adhésion de nageur — {{season.name}}',
        'en_default_body' => '<p>Hi {{user.first_name}}!</p>
<p>A swimmer membership has been created for you as a coach for the <strong>{{season.name}}</strong> season.</p>
<p><strong>Package:</strong> {{membership.package}}<br><strong>Fee:</strong> ${{membership.fee}}</p>
<p style="text-align:center;margin:32px 0;"><a href="{{membership.action_url}}" style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">Complete My Membership</a></p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}}!</p>
<p>Une adhésion de nageur a été créée pour vous à titre d\'entraîneur pour la saison <strong>{{season.name}}</strong>.</p>
<p><strong>Forfait :</strong> {{membership.package}}<br><strong>Frais :</strong> {{membership.fee}} $</p>
<p style="text-align:center;margin:32px 0;"><a href="{{membership.action_url}}" style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">Compléter mon adhésion</a></p>',
    ],

    // ── Admin-created registration invitation (trigger: membership.admin_created) ──
    [
        'slug' => 'membership_admin_created', 'name' => 'Registration Created by Admin', 'category' => 'system',
        'description' => 'Sent (manually by an admin) when a registration is created on a member\'s behalf, inviting them to complete it. Tokens: {{user.first_name}}, {{season.name}}, {{membership.package}}, {{membership.amount_due}}, {{membership.action_url}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'Complete your registration — {{season.name}}',
        'fr_subject' => 'Complétez votre inscription — {{season.name}}',
        'en_default_body' => '<p>Hi {{user.first_name}}!</p>
<p>A registration has been created for you at <strong>{{site.name}}</strong> for the <strong>{{season.name}}</strong> season.</p>
<p>To finish, click the button below to sign in and complete your registration — set up your profile, accept the liability waiver, and pay any balance due.</p>
<p><strong>Package:</strong> {{membership.package}}<br><strong>Amount due:</strong> ${{membership.amount_due}}</p>
<p style="text-align:center;margin:32px 0;"><a href="{{membership.action_url}}" style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">Complete My Registration</a></p>
{{membership.link_note}}
<p style="font-size:13px;color:#666;">If you did not expect this, you can ignore this email.</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}}!</p>
<p>Une inscription a été créée pour vous sur <strong>{{site.name}}</strong> pour la saison <strong>{{season.name}}</strong>.</p>
<p>Pour terminer, cliquez sur le bouton ci-dessous pour vous connecter et compléter votre inscription — configurez votre profil, acceptez la décharge de responsabilité et acquittez tout solde dû.</p>
<p><strong>Forfait :</strong> {{membership.package}}<br><strong>Montant dû :</strong> {{membership.amount_due}} $</p>
<p style="text-align:center;margin:32px 0;"><a href="{{membership.action_url}}" style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">Compléter mon inscription</a></p>
{{membership.link_note}}
<p style="font-size:13px;color:#666;">Si vous n\'attendiez pas ce courriel, vous pouvez l\'ignorer.</p>',
    ],

    // ── Membership cancelled (trigger: season_membership.cancelled) ──
    [
        'slug' => 'season_membership_cancelled', 'name' => 'Membership Cancelled', 'category' => 'system',
        'description' => 'Sent when a membership is cancelled. Tokens: {{user.first_name}}, {{season.name}}, {{membership.package}}, {{membership.cancelled_on}}, {{membership.refund_amount}}, {{membership.notes}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'Your {{season.name}} membership has been cancelled',
        'fr_subject' => 'Votre adhésion {{season.name}} a été annulée',
        'en_default_body' => '<p>Hi {{user.first_name}},</p>
<p>Your <strong>{{membership.package}}</strong> membership for {{season.name}} was cancelled on {{membership.cancelled_on}}.</p>
<p>{{membership.notes}}</p>
<p>Refund issued with this cancellation: <strong>{{membership.refund_amount}}</strong>. If a refund was issued to a card, it usually appears within five to ten business days.</p>
<p>If any of this looks wrong, please reply to this message and we will sort it out.</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}},</p>
<p>Votre adhésion <strong>{{membership.package}}</strong> pour {{season.name}} a été annulée le {{membership.cancelled_on}}.</p>
<p>{{membership.notes}}</p>
<p>Remboursement émis avec cette annulation : <strong>{{membership.refund_amount}}</strong>. Un remboursement sur carte apparaît généralement en cinq à dix jours ouvrables.</p>
<p>Si quelque chose vous semble inexact, répondez à ce message et nous le corrigerons.</p>',
    ],

    // ── Refund issued — any payment (trigger: payment.refund_issued) ──
    [
        'slug' => 'payment_refund_issued', 'name' => 'Refund Issued', 'category' => 'system',
        'description' => 'Sent whenever a refund is recorded, whatever it was for. Tokens: {{user.first_name}}, {{refund.amount}}, {{refund.method}}, {{refund.reason}}, {{refund.for}}, {{refund.date}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'A refund of {{refund.amount}} is on its way',
        'fr_subject' => 'Un remboursement de {{refund.amount}} est en route',
        'en_default_body' => '<p>Hi {{user.first_name}},</p>
<p>The club has issued you a refund of <strong>{{refund.amount}}</strong> on {{refund.date}} for {{refund.for}}.</p>
<p>Reason: {{refund.reason}}<br>Returned by: {{refund.method}}</p>
<p>A refund to a card usually appears on your statement within five to ten business days. A refund by cheque or e-transfer is sent separately by the club.</p>
<p>If you were not expecting this, please reply to this message.</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}},</p>
<p>Le club vous a émis un remboursement de <strong>{{refund.amount}}</strong> le {{refund.date}} pour {{refund.for}}.</p>
<p>Raison : {{refund.reason}}<br>Remis par : {{refund.method}}</p>
<p>Un remboursement sur carte apparaît généralement sur votre relevé en cinq à dix jours ouvrables. Un remboursement par chèque ou virement est envoyé séparément par le club.</p>
<p>Si vous ne vous y attendiez pas, répondez à ce message.</p>',
    ],

    // ── Store order cancelled (trigger: store_order.cancelled) ──
    [
        'slug' => 'store_order_cancelled', 'name' => 'Store Order Cancelled', 'category' => 'system',
        'description' => 'Sent when a store/group order item is cancelled. Tokens: {{user.first_name}}, {{context.name}}, {{order.items}}, {{order.notes}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'Your order has been cancelled',
        'fr_subject' => 'Votre commande a été annulée',
        'en_default_body' => '<p>Hi {{user.first_name}},</p>
<p>The following item(s){{context.name}} have been <strong>cancelled</strong>:</p>
{{order.items}}
{{order.notes}}
<p>If you have any questions, please contact the organiser.</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}},</p>
<p>Le ou les articles suivants{{context.name}} ont été <strong>annulés</strong> :</p>
{{order.items}}
{{order.notes}}
<p>Pour toute question, veuillez communiquer avec l\'organisateur.</p>',
    ],

    // ── Store order refunded (trigger: store_order.refunded) ──
    [
        'slug' => 'store_order_refunded', 'name' => 'Store Order Refunded', 'category' => 'system',
        'description' => 'Sent when a paid store/group order item is refunded. Tokens: {{user.first_name}}, {{context.name}}, {{order.items}}, {{order.notes}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'Your order has been refunded',
        'fr_subject' => 'Votre commande a été remboursée',
        'en_default_body' => '<p>Hi {{user.first_name}},</p>
<p>The following item(s){{context.name}} have been <strong>refunded</strong>:</p>
{{order.items}}
{{order.notes}}
<p>The refund has been issued to your original payment method and may take a few business days to appear.</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}},</p>
<p>Le ou les articles suivants{{context.name}} ont été <strong>remboursés</strong> :</p>
{{order.items}}
{{order.notes}}
<p>Le remboursement a été effectué sur votre mode de paiement original et peut prendre quelques jours ouvrables à apparaître.</p>',
    ],

    // ── Store order fulfilled (trigger: store_order.fulfilled) ──
    [
        'slug' => 'store_order_fulfilled', 'name' => 'Store Order Fulfilled', 'category' => 'system',
        'description' => 'Sent when a store/group order item is fulfilled/ready. Tokens: {{user.first_name}}, {{context.name}}, {{order.items}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'Your order is ready',
        'fr_subject' => 'Votre commande est prête',
        'en_default_body' => '<p>Hi {{user.first_name}},</p>
<p>Good news — the following item(s){{context.name}} are ready:</p>
{{order.items}}
<p>Please see a club representative to collect your order.</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}},</p>
<p>Bonne nouvelle — le ou les articles suivants{{context.name}} sont prêts :</p>
{{order.items}}
<p>Veuillez vous adresser à un représentant du club pour récupérer votre commande.</p>',
    ],

    // ── Group order pickup ready (trigger: group_order.pickup_ready) ──
    [
        'slug' => 'group_order_pickup_ready', 'name' => 'Group Order Ready for Pickup', 'category' => 'system',
        'description' => 'Sent when a member\'s group-order items have arrived. Tokens: {{user.first_name}}, {{context.name}}, {{order.items}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'Your order is ready to pick up',
        'fr_subject' => 'Votre commande est prête à être récupérée',
        'en_default_body' => '<p>Hi {{user.first_name}},</p>
<p>The item(s) you ordered{{context.name}} have arrived and are ready to collect from the club:</p>
{{order.items}}
<p>Please see a club representative to pick up your order.</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}},</p>
<p>Le ou les articles que vous avez commandés{{context.name}} sont arrivés et peuvent être récupérés au club :</p>
{{order.items}}
<p>Veuillez vous adresser à un représentant du club pour récupérer votre commande.</p>',
    ],

    // ── Storefront purchase — buyer confirmation (trigger: store_order.purchased) ──
    [
        'slug' => 'store_order_purchased', 'name' => 'Store Purchase Confirmation', 'category' => 'system',
        'description' => 'Sent to the buyer after a storefront purchase. Tokens: {{user.first_name}}, {{order.items}}, {{order.total}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'Your order is confirmed',
        'fr_subject' => 'Votre commande est confirmée',
        'en_default_body' => '<p>Hi {{user.first_name}},</p>
<p>Thank you for your purchase! Here is what you ordered:</p>
{{order.items}}
<p><strong>Total paid:</strong> {{order.total}}</p>
<p>The club will let you know when your items are ready to pick up.</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}},</p>
<p>Merci pour votre achat ! Voici ce que vous avez commandé :</p>
{{order.items}}
<p><strong>Total payé :</strong> {{order.total}}</p>
<p>Le club vous avisera lorsque vos articles seront prêts à être récupérés.</p>',
    ],

    // ── Storefront purchase — executive notice (trigger: store_order.purchased) ──
    [
        'slug' => 'store_order_purchased_admin', 'name' => 'Store Purchase — Executive Notice', 'category' => 'system',
        'description' => 'Notifies executives of a storefront purchase. Tokens: {{user.first_name}}, {{order.items}}, {{order.total}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'New store order — {{order.total}}',
        'fr_subject' => 'Nouvelle commande boutique — {{order.total}}',
        'en_default_body' => '<p>A new store order was placed by {{user.first_name}}.</p>
{{order.items}}
<p><strong>Total:</strong> {{order.total}}</p>',
        'fr_default_body' => '<p>Une nouvelle commande boutique a été passée par {{user.first_name}}.</p>
{{order.items}}
<p><strong>Total :</strong> {{order.total}}</p>',
    ],

    // ── Group-order purchase — buyer confirmation (trigger: group_order.purchased) ──
    [
        'slug' => 'group_order_purchased', 'name' => 'Group Order Purchase Confirmation', 'category' => 'system',
        'description' => 'Sent to the buyer after a group-order purchase. Tokens: {{user.first_name}}, {{order.items}}, {{order.total}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'Your group order is confirmed',
        'fr_subject' => 'Votre commande groupée est confirmée',
        'en_default_body' => '<p>Hi {{user.first_name}},</p>
<p>Thank you! Your items have been added to the group order:</p>
{{order.items}}
<p><strong>Total paid:</strong> {{order.total}}</p>
<p>They will be ordered with the group, and the club will let you know when they are ready to pick up.</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}},</p>
<p>Merci ! Vos articles ont été ajoutés à la commande groupée :</p>
{{order.items}}
<p><strong>Total payé :</strong> {{order.total}}</p>
<p>Ils seront commandés avec le groupe et le club vous avisera lorsqu’ils seront prêts à être récupérés.</p>',
    ],

    // ── Group-order purchase — executive notice (trigger: group_order.purchased) ──
    [
        'slug' => 'group_order_purchased_admin', 'name' => 'Group Order Purchase — Executive Notice', 'category' => 'system',
        'description' => 'Notifies executives of a group-order purchase. Tokens: {{user.first_name}}, {{order.items}}, {{order.total}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'New group order purchase — {{order.total}}',
        'fr_subject' => 'Nouvel achat de commande groupée — {{order.total}}',
        'en_default_body' => '<p>{{user.first_name}} bought into a group order.</p>
{{order.items}}
<p><strong>Total:</strong> {{order.total}}</p>',
        'fr_default_body' => '<p>{{user.first_name}} a participé à une commande groupée.</p>
{{order.items}}
<p><strong>Total :</strong> {{order.total}}</p>',
    ],

    // ── Executive assigned (trigger: club_executive.assigned) ──
    [
        'slug' => 'club_executive_assigned', 'name' => 'Executive Assigned', 'category' => 'system',
        'description' => 'Sent when a user is assigned an executive role for a season. Tokens: {{user.first_name}}, {{season.name}}, {{role.name}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'Executive role — {{season.name}}',
        'fr_subject' => 'Rôle de dirigeant — {{season.name}}',
        'en_default_body' => '<p>Hi {{user.first_name}},</p>
<p>You have been assigned as <strong>{{role.name}}</strong> for the <strong>{{season.name}}</strong> season at {{site.name}}.</p>
<p>Thank you for serving on the executive team!</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}},</p>
<p>Vous avez été nommé(e) <strong>{{role.name}}</strong> pour la saison <strong>{{season.name}}</strong> à {{site.name}}.</p>
<p>Merci de faire partie de l\'équipe de direction !</p>',
    ],

    // ── Change to the executives asked for (trigger: club_executive.requested) ──
    [
        'slug' => 'club_executive_requested', 'name' => 'Executives — Change Asked For', 'category' => 'system',
        'description' => 'Sent to superusers when an executive asks for somebody to be added or removed. '
                       . 'Tokens: {{requester.name}}, {{season.name}}, {{request.changes}}, {{request.url}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'Executives to approve — {{season.name}}',
        'fr_subject' => 'Dirigeants à approuver — {{season.name}}',
        'en_default_body' => '<p>Hello,</p>
<p><strong>{{requester.name}}</strong> asks for a change to the executives of the <strong>{{season.name}}</strong>
season at {{site.name}}. This is waiting for you:</p>
{{request.changes}}
<p>An executive can open the whole administration area, so nothing changes until a superuser approves.</p>
<p style="text-align:center;margin:32px 0;">
  <a href="{{request.url}}"
     style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;
            border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;"
  >Decide</a>
</p>',
        'fr_default_body' => '<p>Bonjour,</p>
<p><strong>{{requester.name}}</strong> demande un changement aux dirigeants de la saison
<strong>{{season.name}}</strong> à {{site.name}}. Ceci attend votre décision :</p>
{{request.changes}}
<p>Un dirigeant a accès à toute l\'administration : rien ne change tant qu\'un superutilisateur n\'a pas
approuvé.</p>
<p style="text-align:center;margin:32px 0;">
  <a href="{{request.url}}"
     style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;
            border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;"
  >Décider</a>
</p>',
    ],

    // ── Change to the executives decided (trigger: club_executive.decided) ──
    [
        'slug' => 'club_executive_decided', 'name' => 'Executives — Change Decided', 'category' => 'system',
        'description' => 'Sent to the executive who asked for a change to the executives, once a superuser decides. '
                       . 'Tokens: {{requester.name}}, {{season.name}}, {{request.what}}, {{request.outcome}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => '{{request.outcome}}: {{request.what}}',
        'fr_subject' => '{{request.outcome}} : {{request.what}}',
        'en_default_body' => '<p>Hi {{requester.name}},</p>
<p>You asked for a change to the executives of the <strong>{{season.name}}</strong> season at {{site.name}}:</p>
<p>{{request.what}}</p>
<p>A superuser has decided: <strong>{{request.outcome}}</strong>.</p>',
        'fr_default_body' => '<p>Bonjour {{requester.name}},</p>
<p>Vous avez demandé un changement aux dirigeants de la saison <strong>{{season.name}}</strong> à {{site.name}} :</p>
<p>{{request.what}}</p>
<p>Un superutilisateur a décidé : <strong>{{request.outcome}}</strong>.</p>',
    ],

    // ── Coach assigned (trigger: club_coach.assigned) ──
    [
        'slug' => 'club_coach_assigned', 'name' => 'Coach Assigned', 'category' => 'system',
        'description' => 'Sent when a user is assigned a coaching role for a season. Tokens: {{user.first_name}}, {{season.name}}, {{role.name}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'Coaching assignment — {{season.name}}',
        'fr_subject' => 'Affectation d\'entraîneur — {{season.name}}',
        'en_default_body' => '<p>Hi {{user.first_name}},</p>
<p>You have been assigned as a coach (<strong>{{role.name}}</strong>) for the <strong>{{season.name}}</strong> season at {{site.name}}.</p>
<p>Welcome aboard!</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}},</p>
<p>Vous avez été affecté(e) comme entraîneur (<strong>{{role.name}}</strong>) pour la saison <strong>{{season.name}}</strong> à {{site.name}}.</p>
<p>Bienvenue dans l\'équipe !</p>',
    ],
    // ── Registration left unfinished — nudge to the member (trigger: user.profile_stalled) ──
    //
    // Sent by a registrar from the card on the admin screens, not by a timer. The tone is
    // deliberately light: the member has done nothing wrong, they stopped halfway through a form,
    // and the only thing this needs to do is hand them the way back.
    //
    // {{user.first_name}} falls back to the username in the token builder, because an unfinished
    // profile is exactly the case where there is no first name to greet.
    [
        'slug' => 'user_profile_stalled', 'name' => 'Registration Left Unfinished', 'category' => 'system',
        'description' => 'Nudges a member who confirmed their address but never finished their profile. '
                       . 'Tokens: {{user.first_name}}, {{user.username}}, {{user.email}}, {{profile.url}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'You are almost signed up at {{site.name}}',
        'fr_subject' => 'Votre inscription à {{site.name}} est presque terminée',
        'en_default_body' => '<p>Hi {{user.first_name}},</p>
<p>You created an account at <strong>{{site.name}}</strong> and confirmed your email address —
thank you. There is one short form left before you can register for a season: your name, date of
birth, phone number and address.</p>
<p>It takes about a minute, and everything you already filled in has been kept.</p>
<p style="text-align:center;margin:32px 0;">
  <a href="{{profile.url}}"
     style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;
            border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;"
  >Finish signing up</a>
</p>
<p>If you have changed your mind, you can simply ignore this — we will not send it again unless
somebody at the club asks us to.</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}},</p>
<p>Vous avez créé un compte sur <strong>{{site.name}}</strong> et confirmé votre adresse courriel —
merci. Il ne reste qu\'un court formulaire avant de pouvoir vous inscrire à une saison : votre nom,
date de naissance, numéro de téléphone et adresse.</p>
<p>Cela prend environ une minute, et tout ce que vous aviez déjà rempli a été conservé.</p>
<p style="text-align:center;margin:32px 0;">
  <a href="{{profile.url}}"
     style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;
            border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;"
  >Terminer mon inscription</a>
</p>
<p>Si vous avez changé d\'avis, vous pouvez simplement ignorer ce message — nous ne le renverrons
pas à moins qu\'une personne du club ne le demande.</p>',
    ],

    // ── Season registration — executive notice (trigger: season_registration.completed → executives) ──
    //
    // The same event as the swimmer's confirmation, with a second trigger row pointing here. Two
    // triggers on one event is the shape already used for store and group orders; the dispatcher
    // dedupes per recipient, so nobody is sent both.
    //
    // No order recap and no practice list: those tokens are built for the registrant, and an
    // executive wants to know that somebody registered and for how much, not to read their receipt.
    [
        'slug' => 'season_registration_completed_admin', 'name' => 'Season Registration — Executive Notice',
        'category' => 'system',
        'description' => 'Notifies club executives that a swimmer completed a season registration. '
                       . 'Tokens: {{user.first_name}}, {{user.last_name}}, {{user.email}}, {{season.name}}, '
                       . '{{membership.package}}, {{membership.total}}, {{membership.view_url}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'New registration: {{user.first_name}} {{user.last_name}} — {{season.name}}',
        'fr_subject' => 'Nouvelle inscription : {{user.first_name}} {{user.last_name}} — {{season.name}}',
        'en_default_body' => '<p>A swimmer has completed their registration for <strong>{{season.name}}</strong>.</p>
<ul>
  <li><strong>{{user.first_name}} {{user.last_name}}</strong></li>
  <li>{{user.email}}</li>
  <li>Package: {{membership.package}}</li>
  <li>Total: ${{membership.total}}</li>
</ul>
<p style="text-align:center;margin:32px 0;">
  <a href="{{membership.view_url}}"
     style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;
            border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;"
  >View the registration</a>
</p>',
        'fr_default_body' => '<p>Un nageur a complété son inscription pour <strong>{{season.name}}</strong>.</p>
<ul>
  <li><strong>{{user.first_name}} {{user.last_name}}</strong></li>
  <li>{{user.email}}</li>
  <li>Forfait : {{membership.package}}</li>
  <li>Total : {{membership.total}} $</li>
</ul>
<p style="text-align:center;margin:32px 0;">
  <a href="{{membership.view_url}}"
     style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;
            border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;"
  >Voir l\'inscription</a>
</p>',
    ],

    // ── Coach payouts — invitation (trigger: coach_payouts.invited) ──
    [
        'slug' => 'coach_payouts_invited', 'name' => 'Coach Payouts — Invitation', 'category' => 'system',
        'description' => 'Sent when the club invites a coach to be paid straight to their bank account. '
                       . 'Tokens: {{user.first_name}}, {{payouts.setup_url}}.',
        'body_html' => $shell, 'is_active' => true,
        'en_subject' => 'Being paid to your bank account — {{site.name}}',
        'fr_subject' => 'Être payé dans votre compte bancaire — {{site.name}}',
        'en_default_body' => '<p>Hi {{user.first_name}},</p>
<p><strong>{{site.name}}</strong> would like to pay you for your coaching straight to your bank account.
It takes a few minutes to set up, once.</p>
<p style="text-align:center;margin:32px 0;">
  <a href="{{payouts.setup_url}}"
     style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;
            border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;"
  >Set it up</a>
</p>
<p>You will be asked to sign in, then to give your banking and tax details to Stripe, our payment
provider. The club never sees them.</p>
<p>If you would rather be paid another way, simply tell the club.</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}},</p>
<p><strong>{{site.name}}</strong> aimerait vous payer pour votre travail d\'entraîneur directement dans votre
compte bancaire. La configuration prend quelques minutes, une seule fois.</p>
<p style="text-align:center;margin:32px 0;">
  <a href="{{payouts.setup_url}}"
     style="background:{{color.primary}};color:{{color.primary.text}};padding:12px 28px;
            border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;"
  >Commencer</a>
</p>
<p>On vous demandera de vous connecter, puis de donner vos renseignements bancaires et fiscaux à Stripe,
notre fournisseur de paiement. Le club ne les voit jamais.</p>
<p>Si vous préférez être payé autrement, dites-le simplement au club.</p>',
    ],
];
