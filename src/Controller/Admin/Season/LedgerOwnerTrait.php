<?php
declare(strict_types=1);

namespace App\Controller\Admin\Season;

use App\Service\FinancialLockService;
use Cake\Datasource\EntityInterface;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Response;

/**
 * What an expense and a revenue have in common: each belongs to a season, a meet or the store, and
 * cannot be changed once the accounts it is in are closed.
 */
trait LedgerOwnerTrait
{
    /**
     * Turn what the form posted into the owner the ledger stores.
     *
     * These screens ask for a season, because that is what a club treasurer is usually recording
     * against; the table names its owner instead, so a meet or the store can hold rows of its own. A
     * caller that already knows better -- the meet manager, say -- can post model and foreign_key.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function _withOwner(array $data): array
    {
        if (!empty($data['model'])) {
            unset($data['season_id']);
            // An owner nobody has heard of is in no season, so its row would never be closed.
            if (!$this->_isOwner((string)$data['model'], (string)($data['foreign_key'] ?? ''))) {
                throw new BadRequestException(__('That is nothing an amount can be recorded against.'));
            }

            return $data;
        }

        if (isset($data['season_id']) && $data['season_id'] !== '') {
            $data['model'] = 'Seasons';
            $data['foreign_key'] = (string)(int)$data['season_id'];
        }
        unset($data['season_id']);

        return $data;
    }

    /**
     * The owner a caller named in the query string, if any.
     *
     * The meet manager links here with ?model=Meets&foreign_key=93 because it already knows what the
     * row belongs to, and the season manager with ?season_id=17, which the form can still change.
     *
     * @return array{model: string, foreign_key: string}|null
     */
    private function _ownerFromQuery(): ?array
    {
        $model = (string)$this->request->getQuery('model');
        $key = (string)$this->request->getQuery('foreign_key');
        if ($model === '' && $this->_seasonAsked() !== null) {
            [$model, $key] = ['Seasons', (string)$this->_seasonAsked()];
        }

        return $this->_isOwner($model, $key) ? ['model' => $model, 'foreign_key' => $key] : null;
    }

    private function _isOwner(string $model, string $key): bool
    {
        return match ($model) {
            'Store' => true,
            'Seasons', 'Meets' => $this->fetchTable($model)->exists([$model . '.id' => (int)$key]),
            default => false,
        };
    }

    /**
     * Refuse to change money that belongs to closed books: the books the row is in, and the ones it
     * is being moved to.
     *
     * Asked of the owner rather than of a season directly: a meet's amounts roll into the season its
     * dates fall inside, so editing one here can rewrite a season settled months ago.
     * FinancialLockService knows how each kind of owner reaches its season.
     *
     * @param \Cake\Datasource\EntityInterface|null $row The row as it is stored, when there is one.
     * @param array<string, mixed> $data What was posted, when something was.
     */
    private function _blockedByClosedBooks(?EntityInterface $row, array $data = []): ?Response
    {
        $stored = $row === null ? [] : [
            'model' => $row->get('model'),
            'foreign_key' => $row->get('foreign_key'),
            'date' => $row->get('date')?->format('Y-m-d'),
        ];
        $locks = new FinancialLockService();
        foreach ([$stored, $data + $stored] as $where) {
            if (empty($where['model'])) {
                continue;
            }
            $state = $locks->forOwner(
                (string)$where['model'],
                $where['foreign_key'] ?? null,
                ($where['date'] ?? '') === '' ? null : (string)$where['date'],
            );
            if ($state['locked']) {
                $this->Flash->error(
                    __('Those accounts are closed, so this can no longer be changed. {0}', $state['reason']),
                );

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
        }

        return null;
    }
}
