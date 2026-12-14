<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\EntityFields;

use App\Model\Entity\KnownFields;
use App\Service\EntityFields\TemplateScan;
use App\Test\TestCase\AppTestCase;

/**
 * The template half of `audit_entity_fields`: field names a template reads or posts, held to the
 * table behind the variable.
 */
class TemplateScanTest extends AppTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . DS . 'template-scan-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . DS . '*') ?: []);
        rmdir($this->dir);
        KnownFields::reset();
        parent::tearDown();
    }

    public function testAMisspeltReadIsFoundWithTheRealName(): void
    {
        $findings = $this->scan(<<<'PHP'
            <?php
            /** @var \App\Model\Entity\ClubEvent $event */
            echo $event->name;
            foreach ($event->event_participants as $p) {}
            PHP);

        $this->assertCount(1, $findings);
        $this->assertStringContainsString('t.php:4: $event->event_participants', $findings[0]);
        $this->assertStringContainsString('did you mean `club_event_participants`', $findings[0]);
    }

    public function testAChainIsFollowedThroughBelongsTo(): void
    {
        $findings = $this->scan(<<<'PHP'
            <?php
            /** @var \App\Model\Entity\ClubEventParticipant $p */
            echo $p->club_event->name;
            echo $p->event->name;
            echo $p->club_event->nme;
            PHP);

        $this->assertCount(2, $findings);
        $this->assertStringContainsString('t.php:4:', $findings[0]);
        $this->assertStringContainsString('t.php:5:', $findings[1]);
        $this->assertStringContainsString('ClubEvent has no field `nme`', $findings[1]);
    }

    public function testATrailingMethodCallIsNotAField(): void
    {
        $findings = $this->scan(<<<'PHP'
            <?php
            /** @var \App\Model\Entity\ClubEvent $event */
            echo $event->date?->i18nFormat(\IntlDateFormatter::MEDIUM);
            echo $event->get('anything');
            PHP);

        $this->assertSame([], $findings);
    }

    public function testFormControlsAreHeldToTheFormsEntity(): void
    {
        $findings = $this->scan(<<<'PHP'
            <?php
            /** @var \App\Model\Entity\ClubEvent $clubEvent */
            echo $this->Form->create($clubEvent);
            echo $this->Form->control('requires_travel');
            echo $this->Form->control('requiresTravel');
            echo $this->Form->end();
            PHP);

        $this->assertCount(1, $findings);
        $this->assertStringContainsString('form control `requiresTravel`', $findings[0]);
    }

    public function testTransientNamesAndCommentsAreLeftAlone(): void
    {
        $findings = $this->scan(<<<'PHP'
            <?php
            /** @var \App\Model\Entity\User $user */
            // This used to read $user->gender, which never existed.
            echo $this->Form->create($user);
            echo $this->Form->control('remove_photo', ['type' => 'checkbox']);
            echo $this->Form->end();
            PHP);

        $this->assertSame([], $findings);
    }

    public function testAVarNamingAClassThatIsGoneIsFound(): void
    {
        $findings = $this->scan(<<<'PHP'
            <?php
            /** @var \App\Model\Entity\Event $event */
            echo $event->name;
            PHP);

        $this->assertCount(1, $findings);
        $this->assertStringContainsString('@var names App\Model\Entity\Event, which does not exist', $findings[0]);
    }

    /**
     * @return list<string>
     */
    private function scan(string $source): array
    {
        $path = $this->dir . DS . 't.php';
        file_put_contents($path, $source);
        $tables = array_map(
            fn(string $alias) => $this->fetchTable($alias),
            ['ClubEvents', 'ClubEventParticipants', 'Users'],
        );

        return (new TemplateScan($tables))->file($path, 't.php');
    }
}
