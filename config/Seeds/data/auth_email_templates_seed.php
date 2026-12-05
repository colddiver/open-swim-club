<?php
/**
 * Admin-editable copy for CakeDC auth emails, rendered by BrandedUsersMailer
 * inside the site's `system_notification` shell (so branding is automatic —
 * body_html here is unused, the message lives in {locale}_default_body).
 *
 * Tokens: {{user.first_name}}, {{action.url}}, {{site.name}}, {{color.*}}.
 */
$btn = function (string $label): string {
    return '<p style="text-align:center;margin:32px 0;">'
        . '<a href="{{action.url}}" style="background:{{color.primary}};color:{{color.primary.text}};'
        . 'padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;">'
        . $label . '</a></p>';
};

return [
    [
        'slug' => 'auth_one_time_login', 'name' => 'Auth — One-Time Sign-In Link', 'category' => 'system',
        'description' => 'Magic-link sign-in email (CakeDC one-time login). Tokens: {{user.first_name}}, {{action.url}}, {{site.name}}.',
        'body_html' => '{{body}}',
        'en_subject' => 'Your sign-in link for {{site.name}}',
        'fr_subject' => 'Votre lien de connexion pour {{site.name}}',
        'en_default_body' => '<p>Hi {{user.first_name}}!</p>'
            . '<p>Here is your secure one-time sign-in link for {{site.name}}.</p>'
            . $btn('Sign In')
            . '<p style="font-size:13px;color:#666;">This link is valid for a short time. If you did not request it, you can ignore this email.</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}}!</p>'
            . '<p>Voici votre lien de connexion sécurisé à usage unique pour {{site.name}}.</p>'
            . $btn('Se connecter')
            . '<p style="font-size:13px;color:#666;">Ce lien est valide pour une courte période. Si vous n\'en avez pas fait la demande, ignorez ce courriel.</p>',
    ],
    [
        'slug' => 'auth_password_reset', 'name' => 'Auth — Password Reset', 'category' => 'system',
        'description' => 'Password-reset email (CakeDC). Tokens: {{user.first_name}}, {{action.url}}, {{site.name}}.',
        'body_html' => '{{body}}',
        'en_subject' => 'Reset your {{site.name}} password',
        'fr_subject' => 'Réinitialisez votre mot de passe {{site.name}}',
        'en_default_body' => '<p>Hi {{user.first_name}}!</p>'
            . '<p>We received a request to reset your password for {{site.name}}. Click below to choose a new one.</p>'
            . $btn('Reset Password')
            . '<p style="font-size:13px;color:#666;">If you did not request this, you can safely ignore this email.</p>',
        'fr_default_body' => '<p>Bonjour {{user.first_name}}!</p>'
            . '<p>Nous avons reçu une demande de réinitialisation de votre mot de passe pour {{site.name}}. Cliquez ci-dessous pour en choisir un nouveau.</p>'
            . $btn('Réinitialiser le mot de passe')
            . '<p style="font-size:13px;color:#666;">Si vous n\'en avez pas fait la demande, ignorez ce courriel.</p>',
    ],
    [
        'slug' => 'auth_email_validation', 'name' => 'Auth — Email Validation', 'category' => 'system',
        'description' => 'Email-confirmation link (CakeDC). Tokens: {{user.first_name}}, {{action.url}}, {{site.name}}.',
        'body_html' => '{{body}}',
        'en_subject' => 'Confirm your email for {{site.name}}',
        'fr_subject' => 'Confirmez votre courriel pour {{site.name}}',
        'en_default_body' => '<p>Hi {{user.first_name}}!</p>'
            . '<p>Please confirm your email address to activate your account on {{site.name}}.</p>'
            . $btn('Confirm Email'),
        'fr_default_body' => '<p>Bonjour {{user.first_name}}!</p>'
            . '<p>Veuillez confirmer votre adresse courriel pour activer votre compte sur {{site.name}}.</p>'
            . $btn('Confirmer le courriel'),
    ],
];
