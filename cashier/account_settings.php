<?php
require_once '../config/db.php';
require_once '../includes/session_timeout.php';
require_once '../includes/auth_guard.php';
require_once 'csrf.php';
require_once '../includes/audit_log.php';

requireStaffRole(['cashier']);

$admin_id   = (int)$_SESSION['admin_id'];
$admin_name = $_SESSION['admin_name'] ?? 'Cashier';
$success = '';
$error   = '';

$stmt = $pdo->prepare("SELECT * FROM admins WHERE id = ?");
$stmt->execute([$admin_id]);
$admin = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!$admin || !password_verify($current, $admin['password'])) {
        $error = 'Current password is incorrect.';
    } elseif (strlen($new) < 8 || !preg_match('/[A-Z]/', $new) || !preg_match('/[a-z]/', $new) || !preg_match('/[0-9]/', $new)) {
        $error = 'New password must be at least 8 characters with 1 uppercase letter, 1 lowercase letter, and 1 number.';
    } elseif ($new !== $confirm) {
        $error = 'New passwords do not match.';
    } else {
        $pdo->prepare("UPDATE admins SET password = ? WHERE id = ?")->execute([password_hash($new, PASSWORD_DEFAULT), $admin_id]);
        logSystemAction($pdo, 'Cashier updated account password', $admin_name, 'cashier');
        $success = 'Password updated successfully.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Settings | PUP e-DocuServe Cashier</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <style>
        .pwd-wrap { position: relative; }
        .pwd-wrap .toggle-pass { position: absolute; right: 0.75rem; top: 50%; transform: translateY(-50%); cursor: pointer; color: #6B625D; }
        .pwd-checklist { list-style: none; padding: 0; margin: 0.5rem 0 0; font-size: 0.8rem; }
        .pwd-req.valid { color: #16A34A; font-weight: 600; }
        .pwd-req.invalid { color: #6B625D; }
    </style>
</head>
<body class="app-shell">

<?php $current_page = 'account'; include __DIR__ . '/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="page-title">
            <button type="button" class="sidebar-toggle me-2" onclick="document.getElementById('staffSidebar').classList.toggle('open')"><i class="fas fa-bars"></i></button>
            <i class="fas fa-user-cog" style="color:var(--pup-maroon);"></i> Account Settings
        </div>
        <?php $account_href = 'account_settings.php'; include __DIR__ . '/../includes/admin_topbar.php'; ?>
    </div>

    <div class="page-content">
        <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <div class="section-card" style="max-width:34rem;">
            <div class="section-header"><span>Change Password</span></div>
            <div class="section-body">
                <form method="POST">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Current Password</label>
                        <div class="pwd-wrap">
                            <input type="password" name="current_password" id="curPass" class="form-control" required>
                            <i class="fas fa-eye toggle-pass" onclick="togglePwd('curPass', this)"></i>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">New Password</label>
                        <div class="pwd-wrap">
                            <input type="password" name="new_password" id="newPass" class="form-control" required autocomplete="new-password">
                            <i class="fas fa-eye toggle-pass" onclick="togglePwd('newPass', this)"></i>
                        </div>
                        <ul class="pwd-checklist" aria-live="polite">
                            <li id="c-len" class="pwd-req invalid"><i class="fas fa-circle-xmark me-1"></i> At least 8 characters</li>
                            <li id="c-upper" class="pwd-req invalid"><i class="fas fa-circle-xmark me-1"></i> At least 1 uppercase letter (A-Z)</li>
                            <li id="c-lower" class="pwd-req invalid"><i class="fas fa-circle-xmark me-1"></i> At least 1 lowercase letter (a-z)</li>
                            <li id="c-num" class="pwd-req invalid"><i class="fas fa-circle-xmark me-1"></i> At least 1 number (0-9)</li>
                            <li id="c-match" class="pwd-req invalid"><i class="fas fa-circle-xmark me-1"></i> Passwords match</li>
                        </ul>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Confirm New Password</label>
                        <div class="pwd-wrap">
                            <input type="password" name="confirm_password" id="confPass" class="form-control" required autocomplete="new-password">
                            <i class="fas fa-eye toggle-pass" onclick="togglePwd('confPass', this)"></i>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-pup"><i class="fas fa-save"></i> Update Password</button>
                </form>
            </div>
        </div>
    </div>

    <div class="footer-admin">
        © <?= date('Y') ?> Polytechnic University of the Philippines – Biñan Campus | PUP e-DocuServe Cashier
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function togglePwd(id, icon) {
    const el = document.getElementById(id);
    if (!el) return;
    const isPwd = el.type === 'password';
    el.type = isPwd ? 'text' : 'password';
    icon.classList.toggle('fa-eye', !isPwd);
    icon.classList.toggle('fa-eye-slash', isPwd);
}
function setReq(id, ok) {
    const el = document.getElementById(id);
    if (!el) return;
    el.className = 'pwd-req ' + (ok ? 'valid' : 'invalid');
    const ic = el.querySelector('i');
    if (ic) ic.className = 'fas ' + (ok ? 'fa-circle-check' : 'fa-circle-xmark') + ' me-1';
}
function checkComplexity() {
    const v = document.getElementById('newPass').value;
    const c = document.getElementById('confPass').value;
    setReq('c-len', v.length >= 8);
    setReq('c-upper', /[A-Z]/.test(v));
    setReq('c-lower', /[a-z]/.test(v));
    setReq('c-num', /[0-9]/.test(v));
    setReq('c-match', v.length > 0 && v === c);
}
document.getElementById('newPass').addEventListener('input', checkComplexity);
document.getElementById('confPass').addEventListener('input', checkComplexity);
</script>
</body>
</html>
