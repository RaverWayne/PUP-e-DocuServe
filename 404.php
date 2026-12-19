<?php
require_once __DIR__ . '/includes/security_headers.php';
http_response_code(404);
$base404 = str_starts_with($_SERVER['REQUEST_URI'] ?? '', '/edocuserve/') ? '/edocuserve' : '';
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Page Not Found | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="<?= $base404 ?>/assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="<?= $base404 ?>/assets/css/theme.css">
    <style>
        :root { --pup-red: #6D1A1A; }
        .wrapper {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 48px 16px;
        }
        .error-card {
            background: white;
            border: 1px solid #e7e2dc;
            border-radius: 12px;
            padding: 44px 36px;
            text-align: center;
            max-width: 460px;
            width: 100%;
            box-shadow: 0 6px 24px rgba(43, 37, 35, 0.08);
        }
        .error-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: #f7ecec;
            color: var(--pup-red);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
            margin-bottom: 14px;
        }
        .error-code { font-size: 64px; font-weight: 800; color: var(--pup-red); line-height: 1; margin-bottom: 8px; letter-spacing: -0.02em; }
        .error-title { font-size: 20px; font-weight: 700; color: #2b2523; margin-bottom: 10px; }
        .error-msg { font-size: 13px; color: #6b625d; line-height: 1.6; margin-bottom: 24px; }
        .btn-home {
            background: var(--pup-red); color: white; border: none;
            padding: 10px 28px; border-radius: 6px; font-size: 13px;
            font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 8px;
            transition: background 0.2s;
        }
        .btn-home:hover { background: #8B2020; color: white; }
    </style>
</head>
<body class="app-shell">

<nav class="navbar-pup">
    <a href="<?= $base404 ?>/" class="brand">
        <img src="<?= $base404 ?>/assets/images/pup-logo.png" alt="PUP Logo" onerror="this.style.display='none'">
        <div class="brand-text">PUP e-DocuServe<span>Biñan Campus — Online Document Request</span></div>
    </a>
</nav>

<div class="wrapper">
    <div class="error-card">
        <div class="error-icon"><i class="fas fa-compass"></i></div>
        <div class="error-code">404</div>
        <div class="error-title">Page Not Found</div>
        <div class="error-msg">
            The page you are looking for does not exist or has been moved.<br>
            Please check the URL or return to the homepage.
        </div>
        <a href="<?= $base404 ?>/" class="btn-home">
            <i class="fas fa-home"></i>Back to Home
        </a>
    </div>
</div>

<div class="footer-pup">
    &copy; <?= date('Y') ?> Polytechnic University of the Philippines &ndash; Biñan Campus |
    PUP e-DocuServe
</div>

</body>
</html>
