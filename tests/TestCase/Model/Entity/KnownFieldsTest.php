<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Entity;

use App\Model\Entity\ClubEvent;
use App\Model\Entity\KnownFields;
use App\Model\Entity\User;
use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\ORM\Entity;

/**
 * Which field names an entity answers to, and the warning a read of any other raises in debug.
 */
class KnownFieldsTest extends AppTestCase
{
    protected function tearDown(): void
    {
        KnownFields::reset();
        parent::tearDown();
    }

    public function testColumnsAssociationsAccessorsAndTransientsAreKnown(): void
    {
        $event = $this->fetchTable('ClubEvents')->newEmptyEntity();

        $this->assertTrue(KnownFields::has($event, 'requires_travel'), 'a column');
        $this->assertTrue(KnownFields::has($event, 'club_event_participants'), 'an association');
        $this->assertTrue(KnownFields::has($event, 'committee_name'), 'an accessor');
        $this->assertTrue(KnownFields::has($event, 'CommitteeName'), 'an accessor, in any casing');

        $user = $this->fetchTable('Users')->newEmptyEntity();
        $this->assertTrue(KnownFields::has($user, 'remove_photo'), 'listed in User::TRANSIENT');
        $this->assertTrue(KnownFields::has($user, '_joinData'), "CakePHP's own");
    }

    public function testTranslatedFieldsAreKnown(): void
    {
        $meet = $this->fetchTable('Meets')->newEmptyEntity();

        $this->assertTrue(KnownFields::has($meet, 'name'));
    }

    public function testTheNamesThatShippedAreNot(): void
    {
        $event = $this->fetchTable('ClubEvents')->newEmptyEntity();

        $this->assertFalse(KnownFields::has($event, 'requiresTravel'));
        $this->assertFalse(KnownFields::has($event, 'event_participants'));
    }

    public function testAnEntityWithNoTableIsNeverAccused(): void
    {
        $this->assertTrue(KnownFields::has(new Entity(), 'anything_at_all'));
    }

    public function testAnUnknownReadWarnsInDebug(): void
    {
        Configure::write('debug', true);
        $event = new ClubEvent();

        $messages = $this->warningsFrom(fn() => $event->event_participants);

        $this->assertCount(1, $messages);
        $this->assertStringStartsWith(KnownFields::WARNING, $messages[0]);
        $this->assertStringContainsString('has no field "event_participants"', $messages[0]);
        $this->assertStringContainsString('club_event_participants', $messages[0], 'names the real field');
    }

    public function testAKnownReadAndASetFieldAreSilent(): void
    {
        Configure::write('debug', true);
        $event = new ClubEvent(['requires_travel' => true]);
        $user = new User(['custom' => 1]);

        $messages = $this->warningsFrom(function () use ($event, $user): void {
            $event->requires_travel;
            $event->club_event_participants;
            $user->custom;
        });

        $this->assertSame([], $messages);
    }

    public function testNothingIsCheckedWithDebugOff(): void
    {
        Configure::write('debug', false);
        $event = new ClubEvent();

        $this->assertSame([], $this->warningsFrom(fn() => $event->event_participants));
    }

    /**
     * @return list<string>
     */
    private function warningsFrom(callable $read): array
    {
        $messages = [];
        set_error_handler(function (int $no, string $message) use (&$messages): bool {
            $messages[] = $message;

            return true;
        }, E_USER_WARNING);
        try {
            $read();
        } finally {
            restore_error_handler();
        }

        return $messages;
    }
}
