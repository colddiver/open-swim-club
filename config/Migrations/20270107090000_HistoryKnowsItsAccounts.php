<?php
declare(strict_types=1);

use App\Model\Table\AuditLogsTable;
use Cake\Log\Log;
use Migrations\BaseMigration;

/**
 * Change History kept the name of who acted and lost the account from October 2026 on, so it could not be
 * filtered by person. The rows whose name is one account's alone get it back.
 */
class HistoryKnowsItsAccounts extends BaseMigration
{
    public function up(): void
    {
        $history = new AuditLogsTable(['alias' => 'AuditLogs', 'connection' => $this->getAdapter()->getConnection()]);
        Log::info(sprintf('[Migration] %d rows of Change History given their account.', $history->nameTheirAccounts()));
    }

    /** The account is right either way. */
    public function down(): void
    {
    }
}
