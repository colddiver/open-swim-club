<?php
declare(strict_types=1);

namespace Feedback\Inspector;

/**
 * Something an inspector saw on a page that should become a report.
 *
 * `subject` is what on the page it is about — a field name — and, with the page's route, the
 * identity of the report: the same subject on the same route is the same report seen again.
 */
final class Observation
{
    public function __construct(
        public readonly string $class,
        public readonly string $subject,
        public readonly string $title,
        public readonly string $summary,
    ) {
    }
}
