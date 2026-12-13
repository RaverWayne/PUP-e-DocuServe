<?php
require_once '../config/db.php';
require_once '../includes/session_timeout.php';
require_once '../includes/auth_guard.php';
requireStaffRole(['cashier']);

$CASHIER_EMBED = true;
require __DIR__ . '/../student/request_form.php';
