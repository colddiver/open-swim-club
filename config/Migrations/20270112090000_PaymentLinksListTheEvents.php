<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The email that asks a member to pay for the entries the club made lists those entries, just before what they
 * cost. Only where that line still begins as it was installed: any other wording is the club's own.
 */
class PaymentLinksListTheEvents extends BaseMigration
{
    private const TOKEN = '{{registration.event_list}}';

    private const COSTS = [
        '<p>Your share for the entry is <strong>${{registration.amount}}</strong>.',
        '<p>Votre part pour l\'inscription est de <strong>{{registration.amount}} $</strong>.',
    ];

    public function up(): void
    {
        $this->rewrite(function (string $body): string {
            if (str_contains($body, self::TOKEN)) {
                return $body;
            }
            foreach (self::COSTS as $cost) {
                $body = str_replace($cost, self::TOKEN . "\n" . $cost, $body);
            }

            return $body;
        });
    }

    public function down(): void
    {
        $this->rewrite(fn(string $body): string => str_replace([self::TOKEN . "\n", self::TOKEN], '', $body));
    }

    /**
     * @param \Closure(string): string $change
     */
    private function rewrite(Closure $change): void
    {
        $template = $this->getSelectBuilder()
            ->select(['id'])
            ->from('email_templates')
            ->where(['slug' => 'meet_registration_payment_requested'])
            ->execute()
            ->fetch('assoc');
        if (!$template) {
            return;
        }
        $rows = $this->getSelectBuilder()
            ->select(['id', 'content'])
            ->from('content_translations')
            ->where([
                'model' => 'EmailTemplates',
                'field' => 'default_body',
                'foreign_key' => (string)$template['id'],
            ])
            ->execute()
            ->fetchAll('assoc');
        foreach ($rows as $row) {
            $changed = $change((string)$row['content']);
            if ($changed !== $row['content']) {
                $this->getUpdateBuilder()
                    ->update('content_translations')
                    ->set(['content' => $changed])
                    ->where(['id' => $row['id']])
                    ->execute();
            }
        }
    }
}
