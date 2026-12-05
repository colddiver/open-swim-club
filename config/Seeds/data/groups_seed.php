<?php
/**
 * Seed data for the groups table.
 *
 * Groups have no non-translated content columns — all name/description
 * values live in content_translations via TranslateBehavior.
 *
 * Row order determines the auto-increment id: Admin = 1, User = 2.
 * SetupController::_createAdminUser() finds the admin group by id = 1.
 */
return [
    [
        'en_name' => 'Admin',
        'fr_name' => 'Administrateur',
        'es_name' => 'Administrador',
        'de_name' => 'Administrator',
        'pt_name' => 'Administrador',
        'nl_name' => 'Beheerder',
        'it_name' => 'Amministratore',

        'en_description' => 'Administrators with full site access',
        'fr_description' => 'Administrateurs avec accès complet au site',
        'es_description' => 'Administradores con acceso completo',
        'de_description' => 'Administratoren mit vollem Zugriff',
        'pt_description' => 'Administradores com acesso total',
        'nl_description' => 'Beheerders met volledige toegang',
        'it_description' => 'Amministratori con accesso completo',
    ],
    [
        'en_name' => 'User',
        'fr_name' => 'Utilisateur',
        'es_name' => 'Usuario',
        'de_name' => 'Benutzer',
        'pt_name' => 'Usuário',
        'nl_name' => 'Gebruiker',
        'it_name' => 'Utente',

        'en_description' => 'Regular club members',
        'fr_description' => 'Membres réguliers du club',
        'es_description' => 'Miembros regulares del club',
        'de_description' => 'Reguläre Clubmitglieder',
        'pt_description' => 'Membros regulares do clube',
        'nl_description' => 'Gewone clubleden',
        'it_description' => 'Membri regolari del club',
    ],
];
