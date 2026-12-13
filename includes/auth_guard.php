<?php
/**
 * Staff route guard (Option A):
 * Unauthenticated visitors or users without the required staff role
 * receive 404 Not Found instead of redirecting to login.php,
 * keeping /admin, /superadmin, and /cashier hidden from the public.
 */
function requireStaffRole(array $allowedRoles): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $role = $_SESSION['admin_role'] ?? '';
    if (!isset($_SESSION['admin_id']) || !in_array($role, $allowedRoles, true)) {
        require __DIR__ . '/../404.php';
        exit();
    }
}
