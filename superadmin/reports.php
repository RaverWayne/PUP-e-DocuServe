<?php
require_once '../config/db.php';
require_once '../includes/session_timeout.php';
require_once __DIR__ . '/../includes/auth_guard.php';
requireStaffRole(['superadmin']);

header('Location: index.php');
exit();
