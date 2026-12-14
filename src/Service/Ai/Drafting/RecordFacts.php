<?php
declare(strict_types=1);

namespace App\Service\Ai\Drafting;

use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\I18n\Time;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * The facts a drafted text must state, read from the record it describes (Docs/ai-assistance.md,
 * section 8: "Only fields of the meet are sent").
 *
 * Each method names the fields it reads, so what leaves the server is here to read: never a
 * person (a meet's manager, who registered), never the club's own money (its charges, the pool's
 * hourly cost), and never anything the members' page does not already show. Dates and times are
 * wall-clock values and go out as stored, in machine formats the model writes out for people.
 */
final class RecordFacts
{
    use LocatorAwareTrait;

    /**
     * A meet's dates, place, course, deadlines, sessions and fees.
     *
     * @return array<string, mixed>
     */
    public function meet(int $id): array
    {
        $sessionOrder = ['MeetSessions.date' => 'ASC', 'MeetSessions.start_time' => 'ASC'];
        $meet = $this->fetchTable('Meets')->find()
            ->contain([
                'Places', 'SwimCourses', 'MeetFees',
                'MeetSessions' => fn($q) => $q->orderBy($sessionOrder),
            ])
            ->where(['Meets.id' => $id])
            ->first();
        if ($meet === null) {
            return [];
        }
        /** @var \App\Model\Entity\Meet $meet */
        $sessions = [];
        foreach ($meet->meet_sessions ?? [] as $session) {
            $sessions[] = array_filter([
                'name' => $session->name,
                'date' => self::date($session->date),
                'warm_up' => self::time($session->warm_up_start_time),
                'starts' => self::time($session->start_time),
                'ends' => self::time($session->end_time),
            ], fn($v) => $v !== null && $v !== '');
        }
        $fees = [];
        foreach ($meet->meet_fees ?? [] as $fee) {
            $fees[] = array_filter([
                'kind' => $fee->fee_type,
                'label' => $fee->label,
                'amount' => number_format((float)$fee->amount, 2, '.', ''),
            ], fn($v) => $v !== null && $v !== '');
        }

        return array_filter([
            'name' => $meet->name,
            'hosted_by_the_club' => !$meet->is_externally_hosted,
            'place' => $meet->place?->name,
            'course' => $meet->swim_course?->name,
            'starts' => self::dateTime($meet->start_datetime),
            'ends' => self::dateTime($meet->end_datetime),
            'registration_deadline' => self::dateTime($meet->registration_deadline),
            'changes_accepted_until' => self::dateTime($meet->registration_change_deadline),
            'more_information' => $meet->url,
            'sessions' => $sessions,
            'fees' => $fees,
        ], fn($v) => $v !== null && $v !== '' && $v !== []);
    }

    /**
     * A store product's name and the sizes and colours it comes in.
     *
     * @return array<string, mixed>
     */
    public function product(int $id): array
    {
        $product = $this->fetchTable('StoreProducts')->find()
            ->contain(['StoreProductVariants'])
            ->where(['StoreProducts.id' => $id])
            ->first();
        if ($product === null) {
            return [];
        }
        /** @var \App\Model\Entity\StoreProduct $product */
        $sizes = [];
        $colours = [];
        foreach ($product->store_product_variants ?? [] as $variant) {
            $sizes[] = (string)$variant->size;
            $colours[] = (string)$variant->color;
        }

        return array_filter([
            'name' => $product->name,
            'sizes' => array_values(array_unique(array_filter($sizes))),
            'colours' => array_values(array_unique(array_filter($colours))),
        ], fn($v) => $v !== null && $v !== '' && $v !== []);
    }

    private static function date(?Date $date): ?string
    {
        return $date?->format('Y-m-d');
    }

    private static function time(?Time $time): ?string
    {
        return $time?->format('H:i');
    }

    private static function dateTime(?DateTime $at): ?string
    {
        return $at?->format('Y-m-d H:i');
    }
}
