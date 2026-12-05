<?php
/**
 * Seed data for the tokens table.
 *
 * Columns:
 *   token_key   — Unique key used in {{placeholders}}
 *   type        — 'text' | 'color' | 'url' | 'media'
 *   description — Admin-facing description
 *   {locale}_value — Translated value (color tokens use the same hex for all locales)
 */
return [
    // ── Site identity ──────────────────────────────────────────────────────────
    [
        'token_key'   => 'site.name',
        'type'        => 'text',
        'description' => 'Club name — updated automatically from site settings',
        'en_value' => 'My Swim Club',
        'fr_value' => 'Mon Club de Natation',
        'es_value' => 'Mi Club de Natación',
        'de_value' => 'Mein Schwimmverein',
        'pt_value' => 'Meu Clube de Natação',
        'nl_value' => 'Mijn Zwemclub',
        'it_value' => 'Il Mio Club di Nuoto',
    ],
    [
        'token_key'   => 'site.logo_alt',
        'type'        => 'text',
        'description' => 'Alt text for the club logo image',
        'en_value' => 'Club logo',
        'fr_value' => 'Logo du club',
        'es_value' => 'Logo del club',
        'de_value' => 'Vereinslogo',
        'pt_value' => 'Logo do clube',
        'nl_value' => 'Clublogo',
        'it_value' => 'Logo del club',
    ],

    // ── Brand colours ──────────────────────────────────────────────────────────
    // Color tokens are locale-independent; only en_value is needed.
    // Default values must match the :root fallbacks in webroot/css/site.css.
    [
        'token_key'   => 'color.primary',
        'type'        => 'color',
        'description' => 'Primary brand colour (navbar, topbar, buttons)',
        'en_value'    => '#003366',
    ],
    [
        'token_key'   => 'color.primary.text',
        'type'        => 'color',
        'description' => 'Text / icon colour on primary backgrounds',
        'en_value'    => '#ffffff',
    ],
    [
        'token_key'   => 'color.secondary',
        'type'        => 'color',
        'description' => 'Secondary / accent colour (hover highlights, borders)',
        'en_value'    => '#ffd700',
    ],
    [
        'token_key'   => 'color.secondary.text',
        'type'        => 'color',
        'description' => 'Text colour on secondary / accent backgrounds',
        'en_value'    => '#000000',
    ],
    [
        'token_key'   => 'color.banner.bg',
        'type'        => 'color',
        'description' => 'Site header / banner background colour',
        'en_value'    => '#e8f0f8',
    ],
    [
        'token_key'   => 'color.footer.bg',
        'type'        => 'color',
        'description' => 'Footer background colour',
        'en_value'    => '#1a1a2e',
    ],
    [
        'token_key'   => 'color.footer.text',
        'type'        => 'color',
        'description' => 'Footer text and link colour',
        'en_value'    => '#f0f0f0',
    ],

    // ── Footer — Contact ───────────────────────────────────────────────────────
    [
        'token_key'   => 'footer.contact.heading',
        'type'        => 'text',
        'description' => 'Footer — Contact section heading',
        'en_value' => 'Contact Us',
        'fr_value' => 'Contactez-nous',
        'es_value' => 'Contáctenos',
        'de_value' => 'Kontakt',
        'pt_value' => 'Contate-nos',
        'nl_value' => 'Neem contact op',
        'it_value' => 'Contattaci',
    ],
    [
        'token_key'   => 'footer.contact.link_url',
        'type'        => 'url',
        'description' => 'Footer — Contact link URL',
        'en_value' => '/contact',
        'fr_value' => '/contact',
        'es_value' => '/contacto',
        'de_value' => '/kontakt',
        'pt_value' => '/contato',
        'nl_value' => '/contact',
        'it_value' => '/contatti',
    ],
    [
        'token_key'   => 'footer.contact.link_text',
        'type'        => 'text',
        'description' => 'Footer — Contact link label',
        'en_value' => 'Contact',
        'fr_value' => 'Contact',
        'es_value' => 'Contacto',
        'de_value' => 'Kontakt',
        'pt_value' => 'Contato',
        'nl_value' => 'Contact',
        'it_value' => 'Contatto',
    ],

    // ── Footer — About ─────────────────────────────────────────────────────────
    [
        'token_key'   => 'footer.about.heading',
        'type'        => 'text',
        'description' => 'Footer — About section heading',
        'en_value' => 'About',
        'fr_value' => 'À propos',
        'es_value' => 'Acerca de',
        'de_value' => 'Über uns',
        'pt_value' => 'Sobre nós',
        'nl_value' => 'Over ons',
        'it_value' => 'Chi siamo',
    ],
    [
        'token_key'   => 'footer.about.link_url',
        'type'        => 'url',
        'description' => 'Footer — About page URL',
        'en_value' => '/about',
        'fr_value' => '/a-propos',
        'es_value' => '/acerca',
        'de_value' => '/ueber-uns',
        'pt_value' => '/sobre',
        'nl_value' => '/over-ons',
        'it_value' => '/chi-siamo',
    ],
    [
        'token_key'   => 'footer.about.link_text',
        'type'        => 'text',
        'description' => 'Footer — About link label',
        'en_value' => 'About',
        'fr_value' => 'À propos',
        'es_value' => 'Acerca',
        'de_value' => 'Über uns',
        'pt_value' => 'Sobre',
        'nl_value' => 'Over ons',
        'it_value' => 'Chi siamo',
    ],

    // ── Footer — News ──────────────────────────────────────────────────────────
    [
        'token_key'   => 'footer.news.link_url',
        'type'        => 'url',
        'description' => 'Footer — News page URL',
        'en_value' => '/news',
        'fr_value' => '/actualites',
        'es_value' => '/noticias',
        'de_value' => '/nachrichten',
        'pt_value' => '/noticias',
        'nl_value' => '/nieuws',
        'it_value' => '/notizie',
    ],
    [
        'token_key'   => 'footer.news.link_text',
        'type'        => 'text',
        'description' => 'Footer — News link label',
        'en_value' => 'News',
        'fr_value' => 'Actualités',
        'es_value' => 'Noticias',
        'de_value' => 'Nachrichten',
        'pt_value' => 'Notícias',
        'nl_value' => 'Nieuws',
        'it_value' => 'Notizie',
    ],

    // ── Footer — Social ────────────────────────────────────────────────────────
    [
        'token_key'   => 'footer.social.heading',
        'type'        => 'text',
        'description' => 'Footer — Social media section heading',
        'en_value' => 'Follow Us',
        'fr_value' => 'Suivez-nous',
        'es_value' => 'Síguenos',
        'de_value' => 'Folgen Sie uns',
        'pt_value' => 'Siga-nos',
        'nl_value' => 'Volg ons',
        'it_value' => 'Seguici',
    ],
    [
        'token_key'   => 'footer.social.facebook_url',
        'type'        => 'url',
        'description' => 'Footer — Facebook page URL',
        'en_value' => '#',
        'fr_value' => '#',
        'es_value' => '#',
        'de_value' => '#',
        'pt_value' => '#',
        'nl_value' => '#',
        'it_value' => '#',
    ],
    [
        'token_key'   => 'footer.social.facebook_text',
        'type'        => 'text',
        'description' => 'Footer — Facebook link label',
        'en_value' => 'Facebook',
        'fr_value' => 'Facebook',
        'es_value' => 'Facebook',
        'de_value' => 'Facebook',
        'pt_value' => 'Facebook',
        'nl_value' => 'Facebook',
        'it_value' => 'Facebook',
    ],
    [
        'token_key'   => 'footer.social.twitter_url',
        'type'        => 'url',
        'description' => 'Footer — Twitter/X page URL',
        'en_value' => '#',
        'fr_value' => '#',
        'es_value' => '#',
        'de_value' => '#',
        'pt_value' => '#',
        'nl_value' => '#',
        'it_value' => '#',
    ],
    [
        'token_key'   => 'footer.social.twitter_text',
        'type'        => 'text',
        'description' => 'Footer — Twitter/X link label',
        'en_value' => 'Twitter / X',
        'fr_value' => 'Twitter / X',
        'es_value' => 'Twitter / X',
        'de_value' => 'Twitter / X',
        'pt_value' => 'Twitter / X',
        'nl_value' => 'Twitter / X',
        'it_value' => 'Twitter / X',
    ],

    // ── Season registration widget ─────────────────────────────────────────────
    // Wording for the jumbotron the season wizard creates. Held as tokens so the
    // announcement can be reworded — or translated differently — without anyone
    // editing the widget's HTML. {{season.*}} inside a value is resolved too, so
    // the season name sits wherever the sentence needs it in each language.
    [
        'token_key'   => 'season.registration.headline',
        'type'        => 'text',
        'description' => 'Season registration widget — announcement sentence',
        'en_value' => 'Season {{season.name}} is now open for registrations.',
        'fr_value' => 'La saison {{season.name}} est maintenant ouverte aux inscriptions.',
    ],
    [
        'token_key'   => 'season.registration.starts',
        'type'        => 'text',
        'description' => 'Season registration widget — label before the start date',
        'en_value' => 'Season starts',
        'fr_value' => 'Début de la saison',
    ],
    [
        'token_key'   => 'season.registration.ends',
        'type'        => 'text',
        'description' => 'Season registration widget — label before the end date',
        'en_value' => 'Season ends',
        'fr_value' => 'Fin de la saison',
    ],
    [
        'token_key'   => 'season.registration.cta',
        'type'        => 'text',
        'description' => 'Season registration widget — text on the register button',
        'en_value' => 'Register now',
        'fr_value' => "S'inscrire maintenant",
    ],

    // ── Meet registration widget ───────────────────────────────────────────────
    // Wording for the jumbotron the meet wizard creates. Previously an inline
    // English/French ternary in AppController: not editable, and English for any
    // other locale.
    [
        'token_key'   => 'meet.register_label',
        'type'        => 'text',
        'description' => 'Meet registration widget — text on the swimmer registration button',
        'en_value' => 'Register as Swimmer',
        'fr_value' => "S'inscrire (nageur)",
    ],
    [
        'token_key'   => 'meet.volunteer_label',
        'type'        => 'text',
        'description' => 'Meet registration widget — text on the volunteer button',
        'en_value' => 'Volunteer',
        'fr_value' => 'Bénévole',
    ],
    [
        'token_key'   => 'meet.register_by_label',
        'type'        => 'text',
        'description' => 'Meet registration widget — label before the registration deadline',
        'en_value' => 'Register by:',
        'fr_value' => 'Inscription avant le :',
    ],
    // ── Registration ───────────────────────────────────────────────────────────
    [
        'token_key'   => 'payment.offline_instructions',
        'type'        => 'text',
        'description' => 'Registration — how to pay by cheque or e-transfer',
        'en_value'    => '<p>Send an Interac e-transfer to the club treasurer, or mail a cheque payable to the club. '
                       . 'Please include your name and the season in the message so we can match the payment to your registration.</p>'
                       . '<p><em>Club administrators: edit these instructions under Site Administration.</em></p>',
        'fr_value'    => '<p>Envoyez un virement Interac au trésorier du club, ou postez un chèque à l\'ordre du club. '
                       . 'Veuillez indiquer votre nom et la saison dans le message afin que nous puissions associer le paiement à votre inscription.</p>'
                       . '<p><em>Administrateurs du club : modifiez ces instructions dans l\'administration du site.</em></p>',
    ],
];
