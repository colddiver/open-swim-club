<?php
/**
 * Seed data for the season_rebate_types table (starter catalogue).
 *
 * These are example rebate types a club can apply to a swimmer's membership.
 * The amounts/percentages are sensible defaults — admins are expected to tune
 * them (and the amount can always be overridden at the moment a rebate is
 * applied to a membership).
 *
 * Columns:
 *   code           — stable machine identifier (physical, not translated).
 *   is_percentage  — true = `amount` is a % of the package fee; false = fixed $.
 *   amount         — default percentage or fixed dollar amount.
 *   max_amount     — optional cap (dollars) when is_percentage is true.
 *   {locale}_name  — translated display name (→ content_translations).
 *   {locale}_notes — translated help text  (→ content_translations).
 */
return [
    [
        'code'          => 'family',
        'is_percentage' => true,
        'amount'        => 10.00,
        'max_amount'    => null,
        'en_name'       => 'Family / multi-swimmer discount',
        'fr_name'       => 'Rabais famille / multi-nageurs',
        'en_notes'      => 'Applied to the 2nd and each additional swimmer from the same family. Adjust the percentage to your club\'s policy.',
        'fr_notes'      => 'Appliqué au 2e nageur et à chaque nageur supplémentaire d\'une même famille. Ajustez le pourcentage selon la politique de votre club.',
    ],
    [
        'code'          => 'mid_season_join',
        'is_percentage' => true,
        'amount'        => 50.00,
        'max_amount'    => null,
        'en_name'       => 'Mid-season join (prorated)',
        'fr_name'       => 'Inscription en cours de saison (au prorata)',
        'en_notes'      => 'For swimmers joining after the season has started. Override the amount based on the number of weeks remaining.',
        'fr_notes'      => 'Pour les nageurs qui s\'inscrivent après le début de la saison. Ajustez le montant selon le nombre de semaines restantes.',
    ],
    [
        'code'          => 'executive',
        'is_percentage' => true,
        'amount'        => 50.00,
        'max_amount'    => null,
        'en_name'       => 'Club executive discount',
        'fr_name'       => 'Rabais pour dirigeant du club',
        'en_notes'      => 'Discount for club executives / board members serving during the season.',
        'fr_notes'      => 'Rabais pour les dirigeants / membres du conseil du club en poste pendant la saison.',
    ],
    [
        'code'          => 'mid_season_cancel',
        'is_percentage' => false,
        'amount'        => 0.00,
        'max_amount'    => null,
        'en_name'       => 'Mid-season cancellation credit',
        'fr_name'       => 'Crédit d\'annulation en cours de saison',
        'en_notes'      => 'Credit for a swimmer who cancels mid-season (e.g. moves away). For an already-paid membership, prefer issuing an ad-hoc refund instead. Enter the credit amount case-by-case.',
        'fr_notes'      => 'Crédit pour un nageur qui annule en cours de saison (p. ex. déménagement). Pour une adhésion déjà payée, privilégiez un remboursement ponctuel. Saisissez le montant au cas par cas.',
    ],
    [
        'code'          => 'custom',
        'is_percentage' => false,
        'amount'        => 0.00,
        'max_amount'    => null,
        'en_name'       => 'Other / one-off discount',
        'fr_name'       => 'Autre rabais ponctuel',
    ],
];
