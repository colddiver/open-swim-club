<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant\Data;

use App\Service\Ai\Assistant\AssistantContext;
use App\Service\SeasonFinanceService;

/** `season_finances`: a season's books, as its Finances tab shows them. */
final class SeasonFinances extends DataTool
{
    public function name(): string
    {
        return 'season_finances';
    }

    public function description(): string
    {
        return 'A season\'s finances as its Finances tab shows them: revenue (actual and projected), expenses with '
            . 'processor and governing-body fees, refunds, surplus (actual and projected), meets and store within '
            . 'the season, and memberships marked paid with no payment recorded. Amounts in dollars. '
            . 'Without season_id, the season under way.';
    }

    public function schema(): array
    {
        return self::object(['season_id' => ['type' => 'integer', 'description' => 'From list_seasons']]);
    }

    protected function screen(array $input): array
    {
        return [
            'prefix' => 'Admin/Season',
            'controller' => 'SeasonManager',
            'action' => 'finances',
            $this->seasonId($input),
        ];
    }

    protected function read(array $input, AssistantContext $context): array|string
    {
        $id = $this->seasonId($input);
        $season = $this->fetchTable('Seasons')->find()->where(['Seasons.id' => $id])->first();
        if ($season === null) {
            return 'There is no such season. Use list_seasons.';
        }
        $f = (new SeasonFinanceService())->summary($id);

        return [
            'season' => ['id' => $id, 'name' => $season->get('name')],
            'revenue' => [
                'actual' => $f['revenueActual'],
                'gross_before_refunds' => $f['revenueGross'],
                'refunds' => $f['refundsCounted'],
                'memberships' => $f['revenueMemberships'],
                'store' => $f['revenueStore'],
                'other_recorded' => round((float)$f['revenueManual'], 2),
                'projected' => $f['revenueProjected'],
            ],
            'expenses' => [
                'total_with_fees' => $f['expenseWithFees'],
                'recorded' => round((float)$f['expenseTotal'], 2),
                'processor_fees' => $f['feeTotal'],
                'processor_fees_not_yet_known' => $f['processorFees']['uncosted_count'] ?? 0,
                'governing_body' => $f['govTotal'],
                'store_restocking' => $f['storeCosts']['expenses'] ?? 0,
                'projected_not_yet_invoiced' => $f['projected']['total'] ?? 0,
                'projected_governing_body' => $f['projectedGov']['total'] ?? 0,
            ],
            'meets_in_season' => [
                'revenues' => $f['meetTotals']['revenues'],
                'expenses' => $f['meetTotals']['expenses'],
            ],
            'net_received_after_fees' => $f['netReceived'],
            'surplus' => ['actual' => $f['surplusActual'], 'projected' => $f['surplusProjected']],
            'memberships_paid_without_payment' => $f['paidUnrecorded'],
        ];
    }

    /**
     * @param array<string, mixed> $input
     */
    private function seasonId(array $input): int
    {
        return self::id($input, 'season_id')
            ?? (int)($this->fetchTable('Seasons')->find('currentSeason')->first()?->get('id') ?? 0);
    }
}
