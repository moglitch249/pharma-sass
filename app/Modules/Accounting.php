<?php

declare(strict_types=1);

namespace App\Modules;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\AccountingService;

final class Accounting
{
    private Database $db;
    private AccountingService $accountingService;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->accountingService = new AccountingService($this->db);
    }

    // -----------------------------------------------------------
    // Chart of Accounts
    // -----------------------------------------------------------

    /**
     * GET /api/accounting/accounts
     */
    public function getAccounts(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        
        $type = $request->query('type');
        $query = 'SELECT * FROM accounts WHERE pharmacy_id = ?';
        $params = [$pharmacyId];

        if ($type) {
            $query .= ' AND type = ?';
            $params[] = $type;
        }

        $query .= ' ORDER BY code ASC';

        $accounts = $this->db->rows($query, $params);
        Response::json($accounts);
    }

    /**
     * POST /api/accounting/accounts
     */
    public function createAccount(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $data = $request->only(['code', 'name', 'type', 'balance']);
        
        if (empty($data['code']) || empty($data['name']) || empty($data['type'])) {
            Response::validationError(['message' => 'Code, Name, and Type are required.']);
        }

        // Check if code exists
        $exists = $this->db->value(
            'SELECT COUNT(*) FROM accounts WHERE pharmacy_id = ? AND code = ?',
            [$pharmacyId, $data['code']]
        );

        if ($exists > 0) {
            Response::error('Account code already exists.', 409);
        }

        $id = $this->db->insert(
            'INSERT INTO accounts (pharmacy_id, code, name, type, balance) VALUES (?, ?, ?, ?, ?)',
            [$pharmacyId, $data['code'], $data['name'], $data['type'], $data['balance'] ?? 0]
        );

        Response::json(['message' => 'Account created successfully', 'id' => $id]);
    }

    // -----------------------------------------------------------
    // Journal Entries
    // -----------------------------------------------------------

    /**
     * GET /api/accounting/journals
     */
    public function getJournals(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        
        $page = (int) $request->query('page', 1);
        $limit = 50;
        $offset = ($page - 1) * $limit;

        $total = $this->db->value('SELECT COUNT(*) FROM journal_entries WHERE pharmacy_id = ?', [$pharmacyId]);
        
        $entries = $this->db->rows(
            'SELECT j.*, u.name as created_by_name 
             FROM journal_entries j
             LEFT JOIN users u ON u.id = j.created_by
             WHERE j.pharmacy_id = ? 
             ORDER BY j.date DESC, j.id DESC 
             LIMIT ? OFFSET ?',
            [$pharmacyId, $limit, $offset]
        );

        // Fetch lines for each entry
        foreach ($entries as &$entry) {
            $entry['lines'] = $this->db->rows(
                'SELECT l.*, a.code as account_code, a.name as account_name 
                 FROM journal_lines l
                 JOIN accounts a ON a.id = l.account_id
                 WHERE l.journal_entry_id = ?',
                [$entry['id']]
            );
        }

        Response::json([
            'data' => $entries,
            'total' => $total,
            'page' => $page,
            'limit' => $limit
        ]);
    }

    /**
     * POST /api/accounting/journals
     * Manual Journal Entry
     */
    public function createJournal(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $userId = Auth::user()['id'];
        
        $data = $request->only(['reference', 'description', 'date', 'lines']);
        
        if (empty($data['reference']) || empty($data['date']) || empty($data['lines']) || !is_array($data['lines'])) {
            Response::validationError(['message' => 'Reference, Date, and Lines are required.']);
        }

        try {
            $this->db->transaction(function(Database $db) use ($pharmacyId, $userId, $data) {
                $this->accountingService->postJournalEntry(
                    $pharmacyId,
                    $data['reference'],
                    $data['description'] ?? '',
                    $data['date'],
                    $data['lines'],
                    $userId
                );
            });
            Response::json(['message' => 'Journal entry posted successfully.']);
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
        }
    }
}
