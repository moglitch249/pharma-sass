<?php

namespace App\Services;

use App\Core\Database;
use Exception;

class AccountingService {
    private $db;

    public function __construct(Database $db) {
        $this->db = $db;
    }

    /**
     * Create a double-entry journal record.
     * 
     * @param int $pharmacyId
     * @param string $reference e.g., 'SALE-123'
     * @param string $description
     * @param string $date 'YYYY-MM-DD'
     * @param array $lines Array of associative arrays: [['account_id' => 1, 'debit' => 100, 'credit' => 0, 'description' => '...'], ...]
     * @param int|null $userId
     * @return int The journal_entry_id
     * @throws Exception if debits and credits do not balance.
     */
    public function postJournalEntry($pharmacyId, $reference, $description, $date, $lines, $userId = null) {
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($lines as $line) {
            $totalDebit += (float) ($line['debit'] ?? 0);
            $totalCredit += (float) ($line['credit'] ?? 0);
        }

        // Validate double entry equation
        if (round($totalDebit, 2) !== round($totalCredit, 2)) {
            throw new Exception(sprintf("Journal entry must balance. Debits: %s, Credits: %s", $totalDebit, $totalCredit));
        }
        
        if (round($totalDebit, 2) === 0.0) {
            throw new Exception("Journal entry must have non-zero amounts.");
        }

        // Insert Header
        $entryId = $this->db->insert(
            "INSERT INTO journal_entries (pharmacy_id, reference, description, date, created_by) VALUES (?, ?, ?, ?, ?)",
            [$pharmacyId, $reference, $description, $date, $userId]
        );

        // Insert Lines and update Account Balances
        foreach ($lines as $line) {
            $accountId = $line['account_id'];
            $debit = (float) ($line['debit'] ?? 0);
            $credit = (float) ($line['credit'] ?? 0);
            $lineDesc = $line['description'] ?? null;

            if ($debit == 0 && $credit == 0) continue;

            $this->db->execute(
                "INSERT INTO journal_lines (journal_entry_id, account_id, description, debit, credit) VALUES (?, ?, ?, ?, ?)",
                [$entryId, $accountId, $lineDesc, $debit, $credit]
            );

            // Update running balance on the account
            // Asset & Expense increase with Debit. Liability, Equity, Revenue increase with Credit.
            $accountType = $this->db->value("SELECT type FROM accounts WHERE id = ?", [$accountId]);
            
            $balanceChange = 0;
            if (in_array($accountType, ['asset', 'expense'])) {
                $balanceChange = $debit - $credit;
            } else {
                $balanceChange = $credit - $debit;
            }

            if ($balanceChange != 0) {
                $this->db->execute(
                    "UPDATE accounts SET balance = balance + ? WHERE id = ?",
                    [$balanceChange, $accountId]
                );
            }
        }

        return (int) $entryId;
    }

    public function getAccountByCode($pharmacyId, $code) {
        return $this->db->row(
            "SELECT * FROM accounts WHERE pharmacy_id = ? AND code = ? LIMIT 1",
            [$pharmacyId, $code]
        ) ?: null;
    }
}
