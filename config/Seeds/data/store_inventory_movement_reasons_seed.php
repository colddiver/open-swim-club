<?php
/**
 * Seed data for the store_inventory_movement_reasons table (fresh installs).
 *
 * Stock only moves for a reason, and the code is what the application matches
 * on -- `sale` when an order is handed over, `restock_received` when an order
 * from a supplier arrives, `customer_return` when a refunded item goes back on
 * the shelf. The names are only for people reading the history.
 *
 * Columns:
 *   code          — stable machine identifier (physical, not translated).
 *   {locale}_name — translated display name (→ content_translations).
 */
return [
    ['code' => 'sale',             'en_name' => 'Sold and handed over',    'fr_name' => 'Vendu et remis'],
    ['code' => 'restock_received', 'en_name' => 'Restock received',        'fr_name' => 'Réapprovisionnement reçu'],
    ['code' => 'customer_return',  'en_name' => 'Returned by buyer',       'fr_name' => 'Retourné par l’acheteur'],
    ['code' => 'raffle',           'en_name' => 'Item used in raffle givaway', 'fr_name' => 'Article utilisé pour un tirage'],
    ['code' => 'correction',       'en_name' => 'Stock count correction',  'fr_name' => 'Correction d’inventaire'],
];
