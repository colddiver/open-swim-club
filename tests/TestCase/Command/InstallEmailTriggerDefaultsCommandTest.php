<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Test\TestCase\AppTestCase;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;

/**
 * The deploy step that installs the email triggers, and what it may not touch.
 *
 * The entrypoint runs this on every production container start. It used to reconcile the active
 * state of triggers that already existed, which meant every deploy silently overwrote what an
 * administrator had chosen with the table in the command. Exactly one trigger defaults to off --
 * the executives' "new user" notice -- so that one was turned off on every release, for months,
 * while the change history said nothing because a command-line write is not audited.
 */
class InstallEmailTriggerDefaultsCommandTest extends AppTestCase
{
    use ConsoleIntegrationTestTrait;

    /** The one trigger in the defaults table that is created switched off. */
    private const OPT_IN = 'user_registered_admin';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /**
     * The regression itself: a deploy must not undo an administrator's choice.
     */
    public function testADeployLeavesATriggerAnAdministratorSwitchedOn(): void
    {
        $this->exec('install_email_trigger_defaults --activate');
        $this->assertExitSuccess();
        $this->assertFalse($this->isOn(self::OPT_IN), 'this one is created switched off, by design');

        // The administrator turns it on in the admin screen.
        $this->setOn(self::OPT_IN, true);

        // The next release ships. This is the line that used to undo the click.
        $this->exec('install_email_trigger_defaults --activate');
        $this->assertExitSuccess();
        $this->assertTrue($this->isOn(self::OPT_IN), 'a deploy must leave an installed trigger alone');
    }

    /**
     * And the other direction: one turned off stays off, rather than coming back on.
     */
    public function testADeployLeavesATriggerAnAdministratorSwitchedOff(): void
    {
        $this->exec('install_email_trigger_defaults --activate');
        $this->assertTrue($this->isOn('user_welcome'), 'this one is created switched on');

        $this->setOn('user_welcome', false);

        $this->exec('install_email_trigger_defaults --activate');
        $this->assertExitSuccess();
        $this->assertFalse($this->isOn('user_welcome'), 'nobody should be re-subscribed by a deploy');
    }

    /**
     * Reconciling is still possible, but only when asked for by name.
     */
    public function testResetActivationPutsEverythingBackToItsDefault(): void
    {
        $this->exec('install_email_trigger_defaults --activate');
        $this->setOn(self::OPT_IN, true);
        $this->setOn('user_welcome', false);

        $this->exec('install_email_trigger_defaults --reset-activation');
        $this->assertExitSuccess();
        $this->assertFalse($this->isOn(self::OPT_IN), 'reset puts the opt-in notice back to off');
        $this->assertTrue($this->isOn('user_welcome'), 'and the standard mail back to on');
    }

    /**
     * Without either flag nothing is switched on, so a development box never starts sending.
     */
    public function testWithoutAFlagEverythingIsCreatedSwitchedOff(): void
    {
        $this->exec('install_email_trigger_defaults');
        $this->assertExitSuccess();
        $this->assertFalse($this->isOn(self::OPT_IN));
        $this->assertFalse($this->isOn('user_welcome'));
    }

    private function isOn(string $slug): bool
    {
        $row = ConnectionManager::get('test')->execute(
            'SELECT t.is_active FROM email_triggers t '
            . 'JOIN email_templates e ON e.id = t.email_template_id WHERE e.slug = ?',
            [$slug],
        )->fetch('assoc');

        $this->assertNotFalse($row, "no trigger was installed for '{$slug}'");

        return (bool)$row['is_active'];
    }

    private function setOn(string $slug, bool $on): void
    {
        ConnectionManager::get('test')->execute(
            'UPDATE email_triggers t JOIN email_templates e ON e.id = t.email_template_id '
            . 'SET t.is_active = ? WHERE e.slug = ?',
            [$on ? 1 : 0, $slug],
        );
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM email_triggers');
        $conn->execute('DELETE FROM email_templates');
        TableRegistry::getTableLocator()->clear();
    }
}
