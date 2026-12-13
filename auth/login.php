<?php
session_start();
require_once '../config/db.php';
require_once __DIR__ . '/csrf.php';

if (isset($_SESSION['user_id'])) {
    header("Location: ../student/index.php");
    exit();
}
if (isset($_SESSION['admin_id'])) {
    $role = $_SESSION['admin_role'];
    $roleDir = match($role) { 'superadmin' => 'superadmin', 'cashier' => 'cashier', default => 'admin' };
    header("Location: ../" . $roleDir . "/index.php");
    exit();
}

$error = '';
$timeout = isset($_GET['timeout']) && $_GET['timeout'] == 1;

// Store safe redirect path — only allow relative paths within the app
$redirect = '';
if (!empty($_GET['redirect'])) {
    $r = trim($_GET['redirect']);
    // Allow only relative paths starting with student/ — no protocol, no host, no slashes at start
    if (preg_match('#^student/[a-zA-Z0-9_\-\.]+\.php(\?[^\s<>"]*)?$#', $r)) {
        $redirect = $r;
    }
}

$max_attempts = 5;
$lockout_minutes = 15;
$ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

try {
    $pdo->query("DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 24 HOUR)");
} catch (Exception $e) {
    // Ignore cleanup error if table is busy
}

// Check IP-level lockout status
$ipStmt = $pdo->prepare("
    SELECT COUNT(*) as attempt_count, MAX(attempted_at) as last_attempt
    FROM login_attempts
    WHERE ip_address = ? AND attempted_at > (NOW() - INTERVAL 15 MINUTE)
");
$ipStmt->execute([$ip]);
$ipStatus = $ipStmt->fetch();

$is_ip_locked = false;
$ip_lockout_remaining = 0;

if ($ipStatus && $ipStatus['attempt_count'] >= $max_attempts) {
    $last_time = strtotime($ipStatus['last_attempt']);
    $lockout_end = $last_time + ($lockout_minutes * 60);
    $ip_lockout_remaining = $lockout_end - time();
    if ($ip_lockout_remaining > 0) {
        $is_ip_locked = true;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($is_ip_locked) {
        $mins = ceil($ip_lockout_remaining / 60);
        $error = "Too many failed login attempts. Your IP is temporarily locked out. Please wait $mins minute(s) before trying again.";
    } elseif (empty($email) || empty($password)) {
        $error = "Please enter your email and password.";
    } else {
        // Check email-level lockout status
        $emailStmt = $pdo->prepare("
            SELECT COUNT(*) as attempt_count, MAX(attempted_at) as last_attempt
            FROM login_attempts
            WHERE email = ? AND attempted_at > (NOW() - INTERVAL 15 MINUTE)
        ");
        $emailStmt->execute([$email]);
        $emailStatus = $emailStmt->fetch();

        $is_email_locked = false;
        $email_lockout_remaining = 0;

        if ($emailStatus && $emailStatus['attempt_count'] >= $max_attempts) {
            $last_time = strtotime($emailStatus['last_attempt']);
            $lockout_end = $last_time + ($lockout_minutes * 60);
            $email_lockout_remaining = $lockout_end - time();
            if ($email_lockout_remaining > 0) {
                $is_email_locked = true;
            }
        }

        if ($is_email_locked) {
            $mins = ceil($email_lockout_remaining / 60);
            $error = "Too many failed login attempts for this account. Please wait $mins minute(s) before trying again.";
        } else {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                $maintStmt = $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key = 'maintenance_mode'");
                $maintenance = $maintStmt ? ($maintStmt->fetchColumn() === '1') : false;

                if ($maintenance) {
                    $error = "The system is currently undergoing scheduled maintenance. Student access is temporarily unavailable.";
                } elseif ($user['verification_status'] === 'Rejected') {
                    $error = "Your account registration has been rejected. Please contact the Registrar's Office for assistance.";
                } elseif ($user['verification_status'] === 'Pending Verification') {
                    $error = "Your account is pending approval by the Registrar's Office. Please wait for the approval email before attempting to log in.";
                } elseif (($user['status'] ?? 'Active') !== 'Active' || $user['verification_status'] !== 'Active') {
                    $error = "Your account is not active. Please contact the Registrar's Office.";
                } else {
                    $pdo->prepare("DELETE FROM login_attempts WHERE ip_address = ? OR email = ?")->execute([$ip, $email]);

                    $_SESSION['user_id']                  = $user['id'];
                    $_SESSION['user_name']                = $user['first_name'] . ' ' . $user['last_name'];
                    $_SESSION['user_email']               = $user['email'];
                    $_SESSION['user_verification_status'] = $user['verification_status'];
                    $_SESSION['last_activity']            = time();
                    // Honour a safe redirect if one was provided
                    if (!empty($redirect)) {
                        header("Location: ../" . $redirect);
                    } else {
                        header("Location: ../student/index.php");
                    }
                    exit();
                }
            } else {
                $stmt = $pdo->prepare("SELECT * FROM admins WHERE email = ? AND status = 'Active'");
                $stmt->execute([$email]);
                $admin = $stmt->fetch();

                if ($admin && password_verify($password, $admin['password'])) {
                    $pdo->prepare("DELETE FROM login_attempts WHERE ip_address = ? OR email = ?")->execute([$ip, $email]);

                    $_SESSION['admin_id']      = $admin['id'];
                    $_SESSION['admin_name']    = $admin['name'];
                    $_SESSION['admin_role']    = $admin['role'];
                    $_SESSION['last_activity'] = time();
                    $roleDir = match($admin['role']) { 'superadmin' => 'superadmin', 'cashier' => 'cashier', default => 'admin' };
                    header("Location: ../" . $roleDir . "/index.php");
                    exit();
                }

                sleep(1); // slow down brute-force attacks
                $pdo->prepare("INSERT INTO login_attempts (ip_address, email, attempted_at) VALUES (?, ?, NOW())")->execute([$ip, $email]);

                // Count total failed attempts in window to inform user of remaining attempts
                $failStmt = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE (ip_address = ? OR email = ?) AND attempted_at > (NOW() - INTERVAL 15 MINUTE)");
                $failStmt->execute([$ip, $email]);
                $total_fails = (int)$failStmt->fetchColumn();
                $attempts_left = max(0, $max_attempts - $total_fails);

                if ($attempts_left > 0) {
                    $error = "Invalid email or password. You have $attempts_left attempt(s) remaining before a 15-minute lockout.";
                } else {
                    $error = "Too many failed login attempts. Your account/IP has been temporarily locked out for 15 minutes.";
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | PUP e-DocuServe</title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --pup-red: #6D1A1A;
            --pup-gold: #FFD700;
        }

        body {
            background-color: #f0f0f0;
            font-family: 'Segoe UI', sans-serif;
            font-size: 13px;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .navbar-pup {
            background-color: var(--pup-red);
            padding: 10px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 6px rgba(0,0,0,0.3);
        }

        .navbar-pup .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
        }

        .navbar-pup .brand img { height: 40px; }

        .navbar-pup .brand-text {
            color: white;
            font-size: 14px;
            font-weight: 600;
            line-height: 1.3;
        }

        .navbar-pup .brand-text span {
            display: block;
            font-size: 11px;
            font-weight: 400;
            opacity: 0.85;
        }

        .btn-nav-register {
            background: transparent;
            color: white;
            border: 1px solid white;
            padding: 6px 18px;
            border-radius: 4px;
            font-size: 13px;
            text-decoration: none;
            transition: all 0.2s;
        }

        .btn-nav-register:hover {
            background: white;
            color: var(--pup-red);
        }

        .login-wrapper {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 16px;
        }

        .login-card {
            background: white;
            border: 1px solid #ddd;
            border-radius: 8px;
            width: 100%;
            max-width: 420px;
            overflow: hidden;
            box-shadow: 0 4px 16px rgba(0,0,0,0.08);
        }

        .login-card-header {
            background: var(--pup-red);
            color: white;
            padding: 16px 24px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .login-card-header img {
            height: 36px;
            width: 36px;
            object-fit: contain;
        }

        .login-card-header .header-text {
            font-size: 16px;
            font-weight: 700;
        }

        .login-card-header .header-sub {
            font-size: 11px;
            opacity: 0.85;
        }

        .login-card-body {
            padding: 28px 24px;
        }

        .login-title {
            font-size: 18px;
            font-weight: 700;
            color: var(--pup-red);
            margin-bottom: 20px;
        }

        .form-label {
            font-size: 12px;
            font-weight: 600;
            color: #555;
            margin-bottom: 4px;
        }

        .form-control {
            font-size: 13px;
            border-radius: 4px;
            border: 1px solid #ccc;
            padding: 8px 10px;
        }

        .form-control:focus {
            border-color: var(--pup-red);
            box-shadow: 0 0 0 2px rgba(139,0,0,0.1);
        }

        .forgot-link {
            font-size: 12px;
            color: #888;
            text-decoration: none;
            display: block;
            text-align: right;
            margin-top: 4px;
        }

        .forgot-link:hover {
            color: var(--pup-red);
            text-decoration: underline;
        }

        .terms-text {
            font-size: 11px;
            color: #888;
            margin: 14px 0;
            line-height: 1.5;
        }

        .terms-text a {
            color: var(--pup-red);
            text-decoration: none;
        }

        .terms-text a:hover { text-decoration: underline; }

        .login-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
        }

        .btn-register {
            background: transparent;
            color: var(--pup-red);
            border: 1px solid var(--pup-red);
            padding: 8px 20px;
            border-radius: 4px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s;
        }

        .btn-register:hover {
            background: var(--pup-red);
            color: white;
        }

        .btn-login {
            background: var(--pup-red);
            color: white;
            border: none;
            padding: 8px 24px;
            border-radius: 4px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
        }

        .btn-login:hover { background: #8B2020; }

        .password-wrapper {
            position: relative;
        }

        .password-wrapper .toggle-pass {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #aaa;
            font-size: 13px;
        }

        .password-wrapper .toggle-pass:hover { color: var(--pup-red); }

        .footer-pup {
            background: #f8f8f8;
            border-top: 1px solid #ddd;
            padding: 12px 20px;
            text-align: center;
            font-size: 12px;
            color: #666;
        }

        .footer-pup a { color: var(--pup-red); text-decoration: none; }
        .footer-pup a:hover { text-decoration: underline; }
    </style>
</head>
<body>

<nav class="navbar-pup">
    <a href="../index.php" class="brand">
        <img src="../assets/images/pup-logo.png" alt="PUP Logo" onerror="this.style.display='none'">
        <div class="brand-text">
            PUP e-DocuServe
            <span>Biñan Campus — Online Document Request</span>
        </div>
    </a>
    <div>
        <a href="register.php" class="btn-nav-register">Register</a>
    </div>
</nav>

<div class="login-wrapper">
    <div class="login-card">

        <div class="login-card-header">
            <img src="../assets/images/pup-logo.png" alt="PUP" onerror="this.style.display='none'">
            <div>
                <div class="header-text">PUP e-DocuServe</div>
                <div class="header-sub">Biñan Campus — Online Document Request</div>
            </div>
        </div>

        <div class="login-card-body">
            <div class="login-title">Login</div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger py-2" role="alert" style="font-size: 13px;">
                    <i class="fas fa-exclamation-circle me-1"></i>
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <?php if ($timeout): ?>
                <div class="alert alert-warning py-2" role="alert" style="font-size: 13px;">
                    <i class="fas fa-clock me-1"></i>
                    Your session has expired due to inactivity. Please log in again.
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['registered'])): ?>
                <div class="alert alert-success py-2" role="alert" style="font-size: 13px;">
                    <i class="fas fa-check-circle me-1"></i>
                    Your email has been verified. Your account is now pending approval by the Registrar's Office. You will receive an email notification once your account is approved.
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['verify_sent'])): ?>
                <div class="alert alert-info py-2" role="alert" style="font-size: 13px;">
                    <i class="fas fa-envelope me-1"></i>
                    A verification email has been sent to your email address. Please check your inbox and click the link to complete your registration. The link expires in 24 hours.
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label for="loginEmail" class="form-label">Username: (Email)</label>
                    <input type="email" name="email" id="loginEmail" class="form-control"
                        placeholder="Email Address"
                        value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                        required
                        aria-required="true"
                        autofocus>
                </div>

                <div class="mb-1">
                    <label for="passwordInput" class="form-label">Password:</label>
                    <div class="password-wrapper">
                        <input type="password" name="password" id="passwordInput"
                            class="form-control" placeholder="Password" required aria-required="true">
                        <button type="button" class="toggle-pass" id="togglePass" aria-label="Toggle password visibility" style="background:none;border:none;padding:0;">
                            <i class="fas fa-eye" id="togglePassIcon"></i>
                        </button>
                    </div>
                </div>

                <a href="forgot_password.php" class="forgot-link">I forgot my username/password</a>

                <div class="terms-text">
                    By using this service, you understood and agree to the PUP Online Services
                    <a href="https://www.pup.edu.ph/terms/" target="_blank" rel="noopener noreferrer" style="color:var(--pup-red);">Terms of Use</a> and
                    <a href="https://www.pup.edu.ph/privacy/" target="_blank" rel="noopener noreferrer" style="color:var(--pup-red);">Privacy Statement</a>.
                </div>

                <div class="login-actions">
                    <a href="register.php" class="btn-register">Register</a>
                    <button type="submit" class="btn-login" <?= $is_ip_locked ? 'disabled' : '' ?>>Login</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="footer-pup">
    © <?= date('Y') ?> Polytechnic University of the Philippines – Biñan Campus |
    <a href="https://www.pup.edu.ph/terms/" target="_blank" rel="noopener noreferrer">Terms of Use</a> |
    <a href="https://www.pup.edu.ph/privacy/" target="_blank" rel="noopener noreferrer">Privacy Statement</a>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.getElementById('togglePass')?.addEventListener('click', function () {
        const input = document.getElementById('passwordInput');
        const icon = document.getElementById('togglePassIcon');
        if (input) {
            const isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            if (icon) {
                icon.classList.toggle('fa-eye', !isPassword);
                icon.classList.toggle('fa-eye-slash', isPassword);
            }
        }
    });
</script>

</body>
</html>
