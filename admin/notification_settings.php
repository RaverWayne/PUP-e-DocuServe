<?php
session_start();
require_once '../config/db.php';
require_once "../includes/session_timeout.php";
require_once 'csrf.php';

require_once __DIR__ . '/../includes/auth_guard.php';
requireStaffRole(['admin']);

$admin_name = $_SESSION['admin_name'];
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $keys = ['notification_recipients', 'notify_on_new_request'];
    foreach ($keys as $key) {
        $val = $_POST[$key] ?? '';
        $exists = $pdo->prepare("SELECT COUNT(*) FROM system_settings WHERE setting_key = ?");
        $exists->execute([$key]);
        if ($exists->fetchColumn() > 0) $pdo->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = ?")->execute([$val, $key]);
        else $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)")->execute([$key, $val]);
    }
    $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role) VALUES (?, ?, ?, ?)")
        ->execute(["Updated system settings [Notification Recipients]", $admin_name, $_SESSION['admin_id'], $_SESSION['admin_role']]);
    $success = "Notification recipients saved successfully.";
}

$stmt = $pdo->query("SELECT * FROM system_settings");
$settings = [];
foreach ($stmt->fetchAll() as $row) $settings[$row['setting_key']] = $row['setting_value'];

$current_page = 'notifications';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notification Settings | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <style>
        :root { --pup-red: #6D1A1A; }
        /* Page-specific: constrain content width on this settings page */
        .page-content { max-width: 48.75rem; }
    </style>
</head>
<body class="app-shell">
<?php include 'sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-bell me-2" style="color:var(--pup-maroon);"></i>Notification Settings</div>
        <?php $account_href = 'account_settings.php'; include __DIR__ . '/../includes/admin_topbar.php'; ?>
    </div>
    <div class="page-content">
        <?php if ($success): ?><div class="alert alert-success py-2 mb-3" style="font-size:13px;"><i class="fas fa-check-circle me-1"></i> <?= htmlspecialchars($success) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-danger py-2 mb-3" style="font-size:13px;"><i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($error) ?></div><?php endif; ?>

        <form method="POST">
            <?= csrf_field() ?>
            <div class="section-card">
                <div class="section-header"><i class="fas fa-users me-2" style="color:var(--pup-maroon);"></i>Admin Notification Recipients</div>
                <div class="section-body">
                    <div style="font-size:0.75rem; color:var(--text-muted); margin-bottom:1rem; padding:0.625rem 0.875rem; background:var(--pup-gold-50); border-radius:var(--radius-control); border-left:0.25rem solid var(--pup-maroon);">
                        <i class="fas fa-info-circle me-1"></i> These email addresses receive a notification whenever a student submits a new document request.
                    </div>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Recipient Email Addresses</label>
                            <textarea name="notification_recipients" class="form-control" rows="3" placeholder="e.g. registrar@pup.edu.ph, admin@pup.edu.ph"><?= htmlspecialchars($settings['notification_recipients'] ?? '') ?></textarea>
                            <div style="font-size:11px; color:#888; margin-top:3px;">One email per line or separated by commas.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Notify on New Request</label>
                            <select name="notify_on_new_request" class="form-select">
                                <option value="1" <?= ($settings['notify_on_new_request'] ?? '1') == '1' ? 'selected' : '' ?>>ON - Send notifications</option>
                                <option value="0" <?= ($settings['notify_on_new_request'] ?? '1') == '0' ? 'selected' : '' ?>>OFF - Do not send</option>
                            </select>
                        </div>
                    </div>
                    <div class="mt-3"><button type="submit" class="btn-save"><i class="fas fa-save me-2"></i>Save Recipients</button></div>
                </div>
            </div>
        </form>
    </div>
    <div class="footer-admin">© <?= date('Y') ?> Polytechnic University of the Philippines – Biñan Campus | PUP e-DocuServe Admin</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
