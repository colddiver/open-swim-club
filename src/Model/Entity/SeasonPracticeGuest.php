<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\TableRegistry;

/**
 * A guest at a practice: somebody who swam but is not a registered member.
 *
 * @property int $id
 * @property int $season_practice_id
 * @property string $name
 * @property int|null $lane
 * @property \App\Model\Entity\SeasonPractice $season_practice
 */
class SeasonPracticeGuest extends Entity
{
    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * `season_practice_id`, not `practice_id`. The column was renamed in the schema refactor and
     * this list was not, so `newEntity(['season_practice_id' => …])` dropped the key it did not
     * recognise — silently, which is what mass-assignment protection is supposed to do. The insert
     * then went out without the column, MySQL refused it for having no default, and adding a guest
     * to a practice returned a bare 500 to whoever tried.
     *
     * It failed for everybody, superuser included: a whitelist is not a permission check.
     */
    protected array $_accessible = [
        'season_practice_id' => true,
        'name' => true,
        'lane' => true,
        'season_practice' => true,
    ];

    /**
     * The practice's name, for screens that show a guest out of context.
     *
     * Reads `season_practice_id` for the same reason as above — it was looking up a property that
     * no longer exists and quietly returning an empty string.
     */
    protected function _getPracticeName(): string
    {
        $practiceId = $this->get('season_practice_id');
        if (empty($practiceId)) {
            return '';
        }

        $practices = TableRegistry::getTableLocator()->get('SeasonPractices');

        return $practices->find()
            ->where([$practices->getAlias() . '.id' => $practiceId])
            ->first()?->name ?? '';
    }
}
