<?php
/**
 * Seed data for the payment_types table (fresh installs).
 *
 * Explicit ids keep the built-in methods stable across installs (matching the
 * legacy-imported ids), so `code` and id agree everywhere — notably Stripe = 5,
 * the gap left between eTransfer (4) and Staff Payment (6).
 *
 * Columns:
 *   id             — explicit, stable primary key.
 *   code           — stable machine identifier (physical, not translated).
 *   is_system_type — built-in method admins cannot delete.
 *   {locale}_name  — translated display name (→ content_translations).
 */
return [
    ['id' => 1, 'code' => 'cash',      'is_system_type' => true, 'en_name' => 'Cash',               'fr_name' => 'Espèces'],
    ['id' => 2, 'code' => 'cheque',    'is_system_type' => true, 'en_name' => 'Cheque',             'fr_name' => 'Chèque'],
    ['id' => 3, 'code' => 'paypal',    'is_system_type' => true, 'en_name' => 'PayPal',             'fr_name' => 'PayPal'],
    [
        'id' => 4, 'code' => 'etransfer', 'is_system_type' => true,
        'en_name' => 'Interac e-Transfer', 'fr_name' => 'Virement Interac',
    ],
    ['id' => 5, 'code' => 'stripe',    'is_system_type' => true, 'en_name' => 'Stripe',             'fr_name' => 'Stripe'],
    ['id' => 6, 'code' => 'staff',     'is_system_type' => true, 'en_name' => 'Staff Payment',      'fr_name' => 'Paiement au personnel'],
];
