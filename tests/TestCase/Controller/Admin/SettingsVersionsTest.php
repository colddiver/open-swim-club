<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Controller\Admin\SettingsController;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\Http\ServerRequest;
use ReflectionMethod;

/**
 * The versions panel names the database server the site is running on.
 */
class SettingsVersionsTest extends AppTestCase
{
    public function testTheDatabaseVersionIsTheServers(): void
    {
        $expected = ConnectionManager::get('test')->execute('SELECT VERSION() AS v')->fetch('assoc')['v'];

        $controller = new SettingsController(new ServerRequest());
        $versions = (new ReflectionMethod($controller, '_collectVersions'))->invoke($controller);

        $this->assertSame(['version' => $expected], $versions['runtime']['Database']);
    }
}
