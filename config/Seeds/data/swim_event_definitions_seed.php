<?php
/**
 * Seed data for the swim_event_definitions table.
 *
 * All events are pool events (swim_event_type_id = 1).
 *
 * max_course_length (the maximum pool length at which the event is valid):
 *   25   → short course only — a 25 m event cannot be swum in a 50 m long-course pool.
 *   null → valid in any course length (25 m or 50 m).
 */
$type = 1; // Pool
$r4   = 1; // swim_relay_size_id for a 4-person relay

$rows = [];

// 25 m sprints — short course only (FR, BK, BR, FL; there is no 25 m IM).
foreach ([1, 2, 3, 4] as $strokeId) {
    $rows[] = [
        'swim_event_type_id' => $type,
        'swim_stroke_id'     => $strokeId,
        'distance'           => 25,
        'is_relay'           => false,
        'swim_relay_size_id' => null,
        'max_course_length'  => 25,
    ];
}

// Individual events (valid in any course length): [stroke_id, distance]
$individual = [
    [1, 50], [1, 100], [1, 200], [1, 400], [1, 800], [1, 1500],
    [2, 50], [2, 100], [2, 200],
    [3, 50], [3, 100], [3, 200],
    [4, 50], [4, 100], [4, 200],
    [5, 100], [5, 200], [5, 400],
];
foreach ($individual as [$strokeId, $distance]) {
    $rows[] = [
        'swim_event_type_id' => $type,
        'swim_stroke_id'     => $strokeId,
        'distance'           => $distance,
        'is_relay'           => false,
        'swim_relay_size_id' => null,
        'max_course_length'  => null,
    ];
}

// Relay events (4-person): [stroke_id, total distance]
$relays = [
    [1, 200], [1, 400], [1, 800],  // freestyle relays (4×50, 4×100, 4×200)
    [6, 200], [6, 400],            // medley relays (4×50, 4×100)
];
foreach ($relays as [$strokeId, $distance]) {
    $rows[] = [
        'swim_event_type_id' => $type,
        'swim_stroke_id'     => $strokeId,
        'distance'           => $distance,
        'is_relay'           => true,
        'swim_relay_size_id' => $r4,
        'max_course_length'  => null,
    ];
}

return $rows;
