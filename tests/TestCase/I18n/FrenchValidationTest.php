<?php
declare(strict_types=1);

namespace App\Test\TestCase\I18n;

use App\Test\TestCase\AppTestCase;
use Cake\I18n\I18n;
use Cake\Validation\Validator;

/**
 * What a form says is wrong with a field, in French. The wording is CakePHP's, which ships no French
 * catalogue and is not among what `i18n_gaps` reads, so every one of these was in English.
 */
class FrenchValidationTest extends AppTestCase
{
    private const CORE = ROOT . '/vendor/cakephp/cakephp/src/';

    public function testEveryValidationMessageIsTranslated(): void
    {
        $files = array_merge(
            [self::CORE . 'Validation/Validator.php', self::CORE . 'ORM/RulesChecker.php'],
            glob(self::CORE . 'ORM/Rule/*.php') ?: [],
        );
        $messages = [];
        foreach ($files as $file) {
            preg_match_all("/__d\\(\\s*'cake',\\s*'((?:[^'\\\\]|\\\\.)*)'/", (string)file_get_contents($file), $found);
            $messages = array_merge($messages, $found[1]);
        }
        $this->assertGreaterThan(50, count($messages), 'CakePHP still writes them this way');

        $was = I18n::getLocale();
        I18n::setLocale('fr');
        try {
            $english = array_filter(
                array_unique($messages),
                fn(string $message): bool => I18n::getTranslator('cake')->translate($message) === $message,
            );
        } finally {
            I18n::setLocale($was);
        }

        $this->assertSame([], array_values($english));
    }

    public function testAFieldSaysSoInFrench(): void
    {
        $was = I18n::getLocale();
        I18n::setLocale('fr');
        try {
            $errors = (new Validator())->maxLength('label', 200)->validate(['label' => str_repeat('x', 201)]);
        } finally {
            I18n::setLocale($was);
        }

        $this->assertSame('La valeur ne peut pas dépasser 200 caractères', $errors['label']['maxLength']);
    }
}
