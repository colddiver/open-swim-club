<?php
declare(strict_types=1);

namespace App\Service;

use App\Auth\Staff;
use Cake\ORM\TableRegistry;

/**
 * What may be photographed, and who may photograph it.
 *
 * `content_photos` is reached by one endpoint for every model, which is what makes it worth
 * having and also what makes it dangerous: without this, a signed-in member could post a file
 * against any row in the database by changing two words in a form. So the endpoint asks here
 * first, and a model that is not named below is refused outright rather than defaulted to
 * something permissive.
 */
class PhotoOwners
{
    /** Where each model's files are written, under webroot/files/. */
    private const DIRECTORIES = [
        'SeasonPractices' => 'practice_photos',
    ];

    /** Is this a model anybody may attach photographs to at all? */
    public static function isKnown(string $model): bool
    {
        return array_key_exists($model, self::DIRECTORIES);
    }

    public static function directory(string $model): ?string
    {
        return self::DIRECTORIES[$model] ?? null;
    }

    /**
     * May this identity add to, or remove from, this owner's photographs?
     *
     * A practice belongs to whoever runs it: the coaches and the club's officers, and not on the
     * attendance window, because the board is photographed after the session as often as during
     * it and the picture is worth as much a day later.
     */
    public static function mayManage(string $model, string $foreignKey, mixed $identity): bool
    {
        if ($identity === null || !self::isKnown($model)) {
            return false;
        }

        return match ($model) {
            'SeasonPractices' => self::mayManagePractice($foreignKey, $identity),
            default => false,
        };
    }

    private static function mayManagePractice(string $practiceId, mixed $identity): bool
    {
        $practice = TableRegistry::getTableLocator()->get('SeasonPractices')->find()
            ->where(['SeasonPractices.id' => (int)$practiceId])
            ->first();

        if ($practice === null) {
            return false;
        }

        return Staff::leads($identity);
    }
}
