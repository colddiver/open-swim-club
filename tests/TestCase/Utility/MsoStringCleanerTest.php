<?php
declare(strict_types=1);

namespace App\Test\TestCase\Utility;

use App\Test\TestCase\AppTestCase;
use App\Utility\MsoStringCleaner;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Damaged accents are repaired, and a name that was right is left alone.
 */
class MsoStringCleanerTest extends AppTestCase
{
    #[DataProvider('names')]
    public function testAName(string $from, string $to): void
    {
        $this->assertSame($to, MsoStringCleaner::repair($from));
        $this->assertSame($to, MsoStringCleaner::repair(MsoStringCleaner::repair($from)), 'some are repaired twice');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function names(): array
    {
        $right = [
            'Marie-Ève Côté', 'Îles-de-la-Madeleine', 'Łukasz Zieliński', 'Kamiński', 'Nguyễn', 'Óscar Ruiz',
            'NOËL TREMBLAY', 'HÉLÈNE CÔTÉ', 'Émile Vautrin', 'Michael O\'Neil',
        ];
        $damaged = [
            'HÃ©lÃ¨ne' => 'Hélène', 'Ã‰ric' => 'Éric',
            'RÌjean' => 'Réjean', 'FrÌdÌric CÓtÌ' => 'Frédéric Côté', 'Ëric' => 'Éric',
            'NoÎl' => 'Noël', 'LÌa' => 'Léa',
        ];

        $out = [];
        foreach ($right as $name) {
            $out['right: ' . $name] = [$name, $name];
        }
        foreach ($damaged as $from => $to) {
            $out['damaged: ' . $to] = [$from, $to];
        }

        return $out;
    }
}
