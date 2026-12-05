<?php
declare(strict_types=1);

namespace App\Lib;

/**
 * How to describe whatever moved the money.
 *
 * `payments.provider` is deliberately open: the schema names no processor, and a
 * provider is expected to arrive as a plugin that talks to its own API and maps
 * its own payloads onto these columns. The club may run with no provider at all
 * and enter every payment by hand, or with several at once — the ledger already
 * carries a decade of PayPal beside a season of Stripe.
 *
 * The rule for turning a provider code into something a person can read lives
 * here, once, so that adding a provider means adding a plugin rather than
 * hunting through templates.
 */
final class PaymentProvider
{
    /**
     * Providers whose money a person handled rather than an API. `legacy` counts:
     * those rows came off the previous site, where an administrator typed them in.
     */
    private const MANUAL = ['', 'cash', 'cheque', 'etransfer', 'staff', 'legacy', 'manual', 'offline'];

    /** Online providers we can name properly, and how to colour them. */
    private const KNOWN = [
        'stripe' => ['label' => 'Stripe', 'class' => 'text-bg-primary'],
        'paypal' => ['label' => 'PayPal', 'class' => 'text-bg-info'],
    ];

    /**
     * @return array{label: string, class: string, title: string, manual: bool}
     */
    public static function describe(?string $provider): array
    {
        $code = strtolower(trim((string)$provider));

        if (in_array($code, self::MANUAL, true)) {
            return [
                'label'  => (string)__('Manual'),
                'class'  => 'text-bg-secondary',
                'manual' => true,
                'title'  => $code === 'legacy'
                    ? (string)__('Recorded by hand on the previous site and imported.')
                    : (string)__('Recorded by an administrator — no payment provider was involved.'),
            ];
        }

        // A provider this build has never heard of is still shown under its own
        // name rather than mislabelled, so a new plugin needs no change here.
        $known = self::KNOWN[$code] ?? ['label' => ucfirst($code), 'class' => 'text-bg-dark'];

        return [
            'label'  => $known['label'],
            'class'  => $known['class'],
            'manual' => false,
            'title'  => (string)__('Handled by {0}.', $known['label']),
        ];
    }
}
