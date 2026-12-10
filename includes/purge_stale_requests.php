<?php
/**
 * purge_stale_requests.php
 *
 * Auto-deletes requests that have been sitting in "Submitted" status with
 * "Awaiting Payment" for 90+ days — the noncompliance policy displayed to
 * students in the advisory box on their requests page.
 *
 * Runs at most once per day (last run time stored in system_settings).
 * Call once per admin/superadmin manage_requests page load.
 *
 * Requires: $pdo (PDO), $admin_name (string)
 * Returns:  int — number of requests deleted (0 if purge was skipped today)
 */
function purgeStaleRequests(PDO $pdo, string $admin_name = 'System'): int
{
    // Check when the purge last ran
    $lastRun = $pdo->query(
        "SELECT setting_value FROM system_settings WHERE setting_key = 'last_stale_purge'"
    )->fetchColumn();

    $today = date('Y-m-d');

    // Skip if already ran today
    if ($lastRun === $today) {
        return 0;
    }

    // Find stale requests: Submitted + Awaiting Payment + filed 90+ days ago
    $stale = $pdo->query("
        SELECT id, control_number
        FROM requests
        WHERE request_status  = 'Submitted'
          AND payment_status  = 'Awaiting Payment'
          AND date_filed      < NOW() - INTERVAL 90 DAY
    ")->fetchAll(PDO::FETCH_ASSOC);

    if (empty($stale)) {
        // Record the run even if nothing deleted, so we don't re-query all day
        _upsertLastPurge($pdo, $today);
        return 0;
    }

    $deleted = 0;
    foreach ($stale as $req) {
        try {
            // Delete request_history rows first (no CASCADE if still on MyISAM)
            $pdo->prepare("DELETE FROM request_history WHERE request_id = ?")
                ->execute([$req['id']]);

            // Delete request_items rows (same safety net)
            $pdo->prepare("DELETE FROM request_items WHERE request_id = ?")
                ->execute([$req['id']]);

            // Delete the request itself
            $pdo->prepare("DELETE FROM requests WHERE id = ?")
                ->execute([$req['id']]);

            // Log to system_logs
            $pdo->prepare("
                INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role, target, details)
                VALUES (?, ?, ?, ?, ?, ?)
            ")->execute([
                'Auto-deleted stale request (90-day noncompliance)',
                $admin_name,
                null,
                'system',
                'Request ' . $req['control_number'],
                'Request had status Submitted / Awaiting Payment for 90+ days with no student action.',
            ]);

            $deleted++;
        } catch (\Throwable $e) {
            error_log('[purge_stale_requests] Failed to delete request ' . $req['id'] . ': ' . $e->getMessage());
        }
    }

    // Record today as last purge date
    _upsertLastPurge($pdo, $today);

    return $deleted;
}

function _upsertLastPurge(PDO $pdo, string $today): void
{
    $exists = $pdo->prepare("SELECT COUNT(*) FROM system_settings WHERE setting_key = 'last_stale_purge'");
    $exists->execute();
    if ($exists->fetchColumn() > 0) {
        $pdo->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = 'last_stale_purge'")
            ->execute([$today]);
    } else {
        $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES ('last_stale_purge', ?)")
            ->execute([$today]);
    }
}
