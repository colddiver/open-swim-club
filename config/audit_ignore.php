<?php
declare(strict_types=1);

/**
 * Findings the audit commands should not fail on.
 *
 * Each entry is a substring matched against a finding's detail line. Add one only
 * with a comment saying why it is acceptable — an unexplained entry here is how an
 * audit quietly stops being useful.
 */
return [
    'audit_translations' => [
        // Empty on purpose. The former 'Seasons.waiver' entry was resolved by
        // migration RestoreHistoricalLiabilityWaivers: each distinct historical
        // waiver is now a ClubLiabilityWaivers row and every season points at the
        // version it was registered under, so the orphaned translations are gone.
    ],
    // Also read by smoke_test, for the reads it sees while rendering.
    'audit_entity_fields' => [
    ],
];
