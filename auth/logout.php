<?php
require_once dirname(__DIR__) . '/includes/security_headers.php';
session_start();
session_destroy();
header("Location: ../auth/login.php");
exit();
?>
