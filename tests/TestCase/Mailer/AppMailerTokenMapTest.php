<?php
declare(strict_types=1);

namespace App\Test\TestCase\Mailer;

use App\Mailer\AppMailer;
use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;

/**
 * The site.* tokens every email template can use.
 *
 * `{{site.email}}` exists because the old templates hard-coded a club webmaster address, and that mailbox
 * was deleted: a template that names the club's address has to read it from Site Settings, where
 * the contact form already reads it, or it will name an address that bounces.
 */
class AppMailerTokenMapTest extends AppTestCase
{
    protected function tearDown(): void
    {
        Configure::delete('App.siteSettings');
        parent::tearDown();
    }

    public function testSiteEmailIsTheClubGenericEmail(): void
    {
        Configure::write('App.siteSettings', ['name' => 'Club', 'club_email' => 'club@example.com']);

        $this->assertSame('club@example.com', $this->tokenMap()['site.email']);
    }

    public function testSiteEmailIsEmptyWhenTheSettingIs(): void
    {
        Configure::write('App.siteSettings', ['name' => 'Club']);

        $this->assertSame('', $this->tokenMap()['site.email']);
    }

    /**
     * @return array<string, mixed>
     */
    private function tokenMap(): array
    {
        $mailer = new class extends AppMailer {
            /**
             * @return array<string, mixed>
             */
            public function map(): array
            {
                return $this->_buildEmailTokenMap();
            }
        };

        return $mailer->map();
    }
}
