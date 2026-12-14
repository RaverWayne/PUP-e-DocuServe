<?php
/**
 * Central audit logger for system_logs.
 * Intentionally omits internal IDs and raw before/after values from display.
 */
function logSystemAction(PDO $pdo, string $action, string $performedBy, ?string $role = null, ?string $target = null, ?string $details = null): void {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role, target, details) VALUES (?, ?, NULL, ?, ?, ?)"
        );
        $stmt->execute([$action, $performedBy, $role, $target, $details]);
    } catch (Throwable $e) {
        error_log('logSystemAction failed: ' . $e->getMessage());
    }
}
