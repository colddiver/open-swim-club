<?php
/**
 * Seed data for the swim_relay_sizes table.
 *
 * Columns:
 *   team_size — Number of swimmers in the relay team (non-translated).
 *
 * Ids are explicit and referenced by swim_event_definitions.swim_relay_size_id.
 */
return [
    ['id' => 1, 'team_size' => 4],
    ['id' => 2, 'team_size' => 8],
];
