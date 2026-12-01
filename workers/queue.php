<?php

declare(strict_types=1);

/**
 * Queue Worker.
 *
 * Runs as a long-lived PHP CLI process.
 * Uses the Redis Reliable Queue pattern:
 *   BRPOPLPUSH queue:pending queue:processing
 *
 * A supervisor (e.g., systemd or supervisord) should keep this running.
 * On graceful shutdown (SIGTERM/SIGINT), the worker finishes the current
 * job before exiting.
 *
 * Usage: php workers/queue.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

$cfg = require __DIR__ . '/../config/app.php';

// -----------------------------------------------------------
// Redis connection
// -----------------------------------------------------------

$redis = new Redis();
$redis->connect($cfg['redis']['host'], $cfg['redis']['port']);
if ($cfg['redis']['password']) {
    $redis->auth($cfg['redis']['password']);
}
$redis->select($cfg['redis']['db']);

$queueKey      = $cfg['queue']['key'];
$processingKey = $cfg['queue']['processing_key'];
$failedKey     = $cfg['queue']['failed_key'];

// -----------------------------------------------------------
// Database connection
// -----------------------------------------------------------

$db = \App\Core\Database::getInstance($cfg['db']);

// -----------------------------------------------------------
// Signal handling (graceful shutdown)
// -----------------------------------------------------------

$running = true;

if (function_exists('pcntl_signal')) {
    pcntl_signal(SIGTERM, function () use (&$running) { $running = false; });
    pcntl_signal(SIGINT,  function () use (&$running) { $running = false; });
}

echo '[worker] Started at ' . date('Y-m-d H:i:s') . PHP_EOL;

// -----------------------------------------------------------
// Main loop
// -----------------------------------------------------------

while ($running) {
    if (function_exists('pcntl_signal_dispatch')) {
        pcntl_signal_dispatch();
    }

    // Block for up to 3 seconds waiting for a job, then loop.
    $raw = $redis->brpoplpush($queueKey, $processingKey, 3);

    if (!$raw) {
        continue;
    }

    $job = json_decode($raw, true);
    if (!is_array($job)) {
        $redis->lrem($processingKey, 0, $raw);
        continue;
    }

    echo '[worker] Processing job: ' . ($job['type'] ?? 'unknown') . PHP_EOL;

    try {
        processJob($job, $db, $redis, $cfg);
        // Remove from processing queue on success.
        $redis->lrem($processingKey, 0, $raw);
        echo '[worker] Job done.' . PHP_EOL;
    } catch (\Throwable $e) {
        $retries = (int) ($job['retries'] ?? 0);

        if ($retries < 3) {
            // Requeue with incremented retry count.
            $job['retries']    = $retries + 1;
            $job['last_error'] = $e->getMessage();
            $redis->lpush($queueKey, json_encode($job));
            echo '[worker] Job requeued (retry ' . ($retries + 1) . '): ' . $e->getMessage() . PHP_EOL;
        } else {
            // Move to dead-letter queue.
            $job['failed_at'] = date('Y-m-d H:i:s');
            $redis->lpush($failedKey, json_encode($job));
            echo '[worker] Job moved to failed queue after 3 retries.' . PHP_EOL;
        }

        $redis->lrem($processingKey, 0, $raw);
        error_log('[worker] Job failed: ' . $e->getMessage() . ' | ' . $e->getTraceAsString());
    }
}

echo '[worker] Shutting down gracefully.' . PHP_EOL;

// -----------------------------------------------------------
// Job dispatcher
// -----------------------------------------------------------

function processJob(array $job, \App\Core\Database $db, Redis $redis, array $cfg): void
{
    switch ($job['type']) {

        // --- Report Export ---
        case 'report_export':
            handleReportExport($job, $db);
            break;

        // --- Expiry Notification Check ---
        case 'check_expiry':
            handleExpiryCheck($db);
            break;

        // --- Subscription Expiry Check ---
        case 'check_subscriptions':
            handleSubscriptionCheck($db);
            break;

        // --- Email Notification ---
        case 'send_email':
            handleSendEmail($job);
            break;

        default:
            throw new \RuntimeException("Unknown job type: {$job['type']}");
    }
}

function handleReportExport(array $job, \App\Core\Database $db): void
{
    $pharmacyId = $job['pharmacy_id'];
    $userId     = $job['user_id'];
    $params     = $job['params'];
    $type       = $params['type'] ?? 'sales';

    // Report generation logic would live here.
    // For now: log and create notification.
    echo "[worker] Generating {$type} report for pharmacy #{$pharmacyId}" . PHP_EOL;

    // TODO: Generate CSV/Excel/PDF and save to storage, then notify user.

    $db->execute(
        "INSERT INTO notifications (pharmacy_id, user_id, type, message)
         VALUES (?, ?, 'system', ?)",
        [$pharmacyId, $userId, "Your {$type} report is ready for download."]
    );
}

function handleExpiryCheck(\App\Core\Database $db): void
{
    // Find all batches expiring within 30 days that still have stock.
    $batches = $db->rows(
        "SELECT DISTINCT b.pharmacy_id, b.product_id, p.name AS product_name,
                b.batch_number, b.expiry_date
         FROM batches b
         JOIN products p ON p.id = b.product_id
         JOIN inventory i ON i.batch_id = b.id
         WHERE b.expiry_date BETWEEN CURRENT_DATE AND CURRENT_DATE + INTERVAL '30 days'
           AND i.quantity > 0"
    );

    foreach ($batches as $batch) {
        $alreadyNotified = $db->value(
            "SELECT id FROM notifications
             WHERE pharmacy_id = ? AND type = 'expiry_warning' AND message LIKE ?
               AND created_at >= CURRENT_DATE",
            [$batch['pharmacy_id'], '%' . $batch['batch_number'] . '%']
        );

        if (!$alreadyNotified) {
            $db->execute(
                "INSERT INTO notifications (pharmacy_id, type, message)
                 VALUES (?, 'expiry_warning', ?)",
                [
                    $batch['pharmacy_id'],
                    "Product '{$batch['product_name']}' (batch {$batch['batch_number']}) expires on {$batch['expiry_date']}.",
                ]
            );
        }
    }
}

function handleSubscriptionCheck(\App\Core\Database $db): void
{
    // Move past_due subscriptions to grace_period or expired.
    $db->execute(
        "UPDATE subscriptions
         SET status = CASE
             WHEN status = 'active' AND ends_at < CURRENT_TIMESTAMP THEN 'past_due'
             WHEN status = 'past_due' AND ends_at < CURRENT_TIMESTAMP - INTERVAL '7 days' THEN 'expired'
             ELSE status
         END
         WHERE status IN ('active', 'past_due')"
    );

    // Notify pharmacies whose subscriptions expire within 7 days.
    $expiring = $db->rows(
        "SELECT pharmacy_id FROM subscriptions
         WHERE status = 'active'
           AND ends_at BETWEEN CURRENT_TIMESTAMP AND CURRENT_TIMESTAMP + INTERVAL '7 days'"
    );

    foreach ($expiring as $sub) {
        $db->execute(
            "INSERT INTO notifications (pharmacy_id, type, message)
             VALUES (?, 'subscription_warning', 'Your subscription expires within 7 days. Please renew to avoid interruption.')",
            [$sub['pharmacy_id']]
        );
    }
}

function handleSendEmail(array $job): void
{
    // Placeholder — implement with PHPMailer or similar when needed.
    echo "[worker] Email to {$job['to']}: {$job['subject']}" . PHP_EOL;
}
