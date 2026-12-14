<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\Datasource\EntityInterface;
use Cake\View\Helper;

/**
 * Turns the club's money into the lines a financial report is made of.
 *
 * The season, the store and a meet all keep books, and they used to present
 * them three different ways -- different columns, different wording, expenses
 * beside revenues in one place and beneath them in another. The figures behind
 * them differ, but the report should not, so every screen builds the same kind
 * of line here and hands it to the same element.
 *
 * A line is either recorded -- somebody typed it, so it can be edited or
 * deleted -- or computed, meaning it is the sum of something the club already
 * knows: memberships paid, the processor's cut, a per-swimmer fee that follows
 * the headcount. Computed lines have no buttons, which is the honest way to
 * show a figure nobody can edit here.
 */
class FinanceHelper extends Helper
{
    /**
     * Lines for recorded expenses or revenues.
     *
     * @param iterable<EntityInterface> $rows club_expenses or club_revenues
     * @param string $kind 'expenses' or 'revenues' -- which admin screen edits them
     * @param string|null $redirect where those screens should return to
     * @param bool $locked whether these books are closed to editing
     * @return list<array<string, mixed>>
     */
    public function ledgerLines(iterable $rows, string $kind, ?string $redirect = null, bool $locked = false): array
    {
        $typeField = $kind === 'expenses' ? 'club_expense_type' : 'club_revenue_type';
        $back      = $redirect !== null ? '?redirect=' . urlencode($redirect) : '';

        $lines = [];
        foreach ($rows as $row) {
            $lines[] = [
                'date'        => $row->get('date'),
                'type'        => (string)($row->get($typeField)->name ?? __('Other')),
                // Only an expense has a covered period; a revenue is for the day it came in.
                'description' => $kind === 'expenses'
                    ? $this->withPeriod($this->plain($row->get('description')), $row)
                    : $this->plain($row->get('description')),
                'amount'      => (float)$row->get('amount'),
                'computed'    => false,
                'edit_url'    => $locked ? null : "/admin/season/{$kind}/edit/" . $row->get('id') . $back,
                'delete_url'  => $locked ? null : "/admin/season/{$kind}/delete/" . $row->get('id') . $back,
            ];
        }

        return $lines;
    }

    /**
     * A line the club cannot edit here, because it is the sum of something else.
     *
     * @return array<string, mixed>
     */
    public function computed(
        string $type,
        string $description,
        float $amount,
        ?string $tone = null,
        ?string $title = null,
        // Not typed DateTimeInterface: Cake\I18n\Date is a ChronosDate, which
        // does not implement it, and a date column hands one of those over.
        ?object $date = null,
        // What the figure is made of, one line each: which coach, which pool.
        array $details = []
    ): array {
        return [
            'date'        => $date,
            'details'     => $details,
            'type'        => $type,
            'description' => $description,
            'amount'      => $amount,
            'computed'    => true,
            'tone'        => $tone,
            'title'       => $title,
            'edit_url'    => null,
            'delete_url'  => null,
        ];
    }

    /**
     * Say what an expense covers, where it covers more than its own month.
     *
     * A season's pool time settled in one August cheque reads as an August
     * expense otherwise, which is exactly the confusion the covered period
     * exists to clear up -- and it is why the months either side of August
     * stopped being projected.
     */
    private function withPeriod(string $description, EntityInterface $row): string
    {
        $from = $row->get('covers_from');
        $to   = $row->get('covers_to');
        if (!$from && !$to) {
            return $description;
        }

        $month = fn($date) => $date ? $date->i18nFormat('MMMM yyyy') : null;
        $span  = $from && $to && $month($from) !== $month($to)
            ? __('covers {0} to {1}', $month($from), $month($to))
            : __('covers {0}', $month($from) ?? $month($to));

        return $description !== '' ? $description . ' · ' . $span : (string)$span;
    }

    /** What the lines add up to. */
    public function total(array $lines): float
    {
        return round(array_sum(array_column($lines, 'amount')), 2);
    }

    /**
     * Does this payment go through something that takes a cut?
     *
     * The answer decides whether a missing fee is worth flagging. Cash across a table and a cheque
     * in the post cost nothing to accept, so a blank fee on those is the truth; a card payment or a
     * PayPal payment always cost something, so a blank there means nobody has asked yet.
     *
     * Read from the payment *type* rather than the provider, because the provider column says how
     * the money arrived and reads `legacy` for everything imported from the old system -- including
     * a hundred PayPal payments that certainly did carry a fee.
     *
     * The question is asked of three screens, so it is answered once. A new provider is a line
     * here, not a hunt through templates.
     */
    public function chargesAFee(EntityInterface $payment): bool
    {
        $type = $payment->get('payment_type')?->get('code')
            ?? $payment->get('payment_type_code');

        return in_array($type, ['stripe', 'paypal'], true);
    }

    /** Money, written the way every one of these screens writes it. */
    public function money(float $value, bool $sign = false): string
    {
        $prefix = $value < 0 ? '−' : ($sign && $value > 0 ? '+' : '');

        return $prefix . '$' . number_format(abs($value), 2);
    }

    /** Descriptions are rich text; a report line wants one flat line of it. */
    public function plain(?string $html): string
    {
        return trim(html_entity_decode(strip_tags((string)$html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
