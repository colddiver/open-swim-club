<?php
declare(strict_types=1);

namespace App\Test\TestCase\Lib;

use App\Lib\EncryptedSetting;
use App\Test\TestCase\AppTestCase;
use Cake\Utility\Security;

/**
 * The stored-secret crypto, with a dedicated key and a fallback to the salt (audit finding F15).
 *
 * The fallback is the whole point: a value written under the old salt has to keep reading once a
 * dedicated key is switched on, or the switch would be an outage.
 */
class EncryptedSettingTest extends AppTestCase
{
    private const KEY = 'a-dedicated-encryption-key-of-ample-length-0123456789'; // gitleaks:allow (test fixture)

    protected function tearDown(): void
    {
        putenv('APP_ENCRYPTION_KEY');
        unset($_ENV['APP_ENCRYPTION_KEY'], $_SERVER['APP_ENCRYPTION_KEY']);
        parent::tearDown();
    }

    private function setKey(?string $key): void
    {
        if ($key === null) {
            putenv('APP_ENCRYPTION_KEY');
            unset($_ENV['APP_ENCRYPTION_KEY']);

            return;
        }
        putenv('APP_ENCRYPTION_KEY=' . $key);
        $_ENV['APP_ENCRYPTION_KEY'] = $key;
    }

    public function testItRoundTripsUnderTheDedicatedKey(): void
    {
        $this->setKey(self::KEY);
        $stored = EncryptedSetting::encrypt('sk_live_secret');
        $this->assertStringStartsWith('enc:', $stored);
        $this->assertSame('sk_live_secret', EncryptedSetting::decrypt($stored));
    }

    public function testAValueWrittenUnderTheSaltStillReadsAfterTheKeyIsSet(): void
    {
        // Written the old way, with no dedicated key in force.
        $this->setKey(null);
        $stored = EncryptedSetting::encrypt('written-under-the-salt');

        // The key is switched on. The old value must still decrypt, through the fallback.
        $this->setKey(self::KEY);
        $this->assertSame('written-under-the-salt', EncryptedSetting::decrypt($stored));
    }

    public function testAValueWrittenUnderTheSaltEqualsAManualSaltEncrypt(): void
    {
        $this->setKey(null);
        $manual = 'enc:' . base64_encode(Security::encrypt('x', Security::getSalt()));
        $this->assertSame('x', EncryptedSetting::decrypt($manual));
    }

    public function testPlaintextPassesStraightThrough(): void
    {
        // A HERE key still in clear from before the switch has no enc: prefix.
        $this->assertSame('AbC-plain-key', EncryptedSetting::decrypt('AbC-plain-key'));
    }

    public function testAKeyTooShortToBeSafeFallsBackToTheSalt(): void
    {
        $this->setKey('too-short');
        $stored = EncryptedSetting::encrypt('value');
        // Encrypted under the salt (the short key was refused), so it also decrypts under the salt.
        $this->setKey(null);
        $this->assertSame('value', EncryptedSetting::decrypt($stored));
    }

    public function testGibberishReturnsNull(): void
    {
        $this->assertNull(EncryptedSetting::decrypt('enc:' . base64_encode('not a real ciphertext')));
    }
}
