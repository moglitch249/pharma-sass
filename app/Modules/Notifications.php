<?php

declare(strict_types=1);

namespace App\Modules;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

final class Notifications
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // GET /api/notifications
    public function index(Request $request): void
    {
        $pharmacyId = Auth::pharmacyId();
        $userId     = Auth::user()['id'];

        $rows = $this->db->rows(
            'SELECT * FROM notifications
             WHERE pharmacy_id = ? AND (user_id = ? OR user_id IS NULL)
             ORDER BY created_at DESC LIMIT 50',
            [$pharmacyId, $userId]
        );

        $unread = (int) $this->db->value(
            'SELECT COUNT(*) FROM notifications
             WHERE pharmacy_id = ? AND (user_id = ? OR user_id IS NULL) AND is_read = FALSE',
            [$pharmacyId, $userId]
        );

        Response::json(['data' => $rows, 'unread' => $unread]);
    }

    // PATCH /api/notifications/:id
    public function markRead(Request $request, array $params): void
    {
        $pharmacyId = Auth::pharmacyId();
        $userId     = Auth::user()['id'];

        $this->db->execute(
            'UPDATE notifications SET is_read = TRUE
             WHERE id = ? AND pharmacy_id = ? AND (user_id = ? OR user_id IS NULL)',
            [(int) $params['id'], $pharmacyId, $userId]
        );

        Response::json(null);
    }
}
