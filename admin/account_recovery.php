<?php
session_start();
require_once '../config/db.php';
require_once '../includes/session_timeout.php';
require_once '../includes/mailer.php';
require_once 'csrf.php';

require_once __DIR__ . '/../includes/auth_guard.php';
requireStaffRole(['admin', 'superadmin']);

$admin_id   = $_SESSION['admin_id'];
$admin_name = $_SESSION['admin_name'];
$admin_role = $_SESSION['admin_role'];

require __DIR__ . '/../includes/account_recovery_panel.php';
