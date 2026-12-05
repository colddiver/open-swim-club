<?php
/**
 * Seed data for the store_order_statuses table (fresh installs).
 *
 * The store manager reads these by code -- active means "not finished, not
 * cancelled, not refunded" -- so the codes are what matter and the ids are only
 * a convenience. Legacy-imported installs already hold "Completed" and
 * "Cancelled"; the GiveStoreOrderStatusesTheirRealSet migration attaches their
 * codes and adds the rest.
 *
 * Columns:
 *   id            — explicit, stable primary key.
 *   code          — stable machine identifier (physical, not translated).
 *   display_order — the order the club's own workflow runs in.
 *   {locale}_name — translated display name (→ content_translations).
 */
return [
    ['id' => 3, 'code' => 'pending',   'display_order' => 1, 'en_name' => 'Awaiting payment', 'fr_name' => 'En attente de paiement'],
    ['id' => 4, 'code' => 'paid',      'display_order' => 2, 'en_name' => 'Paid',             'fr_name' => 'Payée'],
    ['id' => 5, 'code' => 'ready',     'display_order' => 3, 'en_name' => 'Ready for pickup', 'fr_name' => 'Prête pour la cueillette'],
    ['id' => 1, 'code' => 'fulfilled', 'display_order' => 4, 'en_name' => 'Completed',        'fr_name' => 'Complétée'],
    ['id' => 2, 'code' => 'cancelled', 'display_order' => 5, 'en_name' => 'Cancelled',        'fr_name' => 'Annulée'],
    ['id' => 6, 'code' => 'refunded',  'display_order' => 6, 'en_name' => 'Refunded',         'fr_name' => 'Remboursée'],
];
