<?php
session_start();
require_once '../config/db.php';
require_once "../includes/session_timeout.php";
require_once 'csrf.php';

require_once __DIR__ . '/../includes/auth_guard.php';
requireStaffRole(['superadmin']);

$admin_name = $_SESSION['admin_name'];
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $section = $_POST['section'] ?? '';
    if ($section === 'email') {
        $keys = ['smtp_from_name', 'smtp_from_email'];
        foreach ($keys as $key) {
            if (isset($_POST[$key])) {
                $exists = $pdo->prepare("SELECT COUNT(*) FROM system_settings WHERE setting_key = ?");
                $exists->execute([$key]);
                if ($exists->fetchColumn() > 0) {
                    $pdo->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = ?")->execute([$_POST[$key], $key]);
                } else {
                    $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)")->execute([$key, $_POST[$key]]);
                }
            }
        }
        if (!empty($_POST['brevo_api_key'])) {
            $exists = $pdo->query("SELECT COUNT(*) FROM system_settings WHERE setting_key = 'brevo_api_key'")->fetchColumn();
            if ($exists) $pdo->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = 'brevo_api_key'")->execute([$_POST['brevo_api_key']]);
            else $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES ('brevo_api_key', ?)")->execute([$_POST['brevo_api_key']]);
        }
        $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role) VALUES (?, ?, ?, ?)")
            ->execute(["Updated system settings [Email Notifications]", $admin_name, $_SESSION['admin_id'], $_SESSION['admin_role']]);
        $success = "Email settings saved successfully.";
    } elseif ($section === 'recipients') {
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
        .btn-save:hover { background: var(--pup-maroon-dark); }
        .brevo-api-row { display:flex; gap:0.5rem; align-items:center; }
        .brevo-api-row input { flex:1; min-height:2.5rem; height:2.5rem; }
        .brevo-api-row button { min-height:2.5rem; height:2.5rem; white-space:nowrap; }
        .notification-settings-card input.form-control,
        .notification-settings-card select.form-select { min-height:2.5rem; }
        .notification-settings-card textarea.form-control { min-height:2.5rem; padding:0.375rem 0.75rem; }
        .notify-label { white-space:nowrap; }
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

        <div class="settings-grid-2">
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="email">
            <div class="section-card notification-settings-card">
                <div class="section-header"><i class="fas fa-envelope me-2" style="color:var(--pup-maroon);"></i>Email Provider (Brevo API)</div>
                <div class="section-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Brevo API Key <span style="font-weight:400; color:#888;">(leave blank to keep current)</span></label>
                            <div class="brevo-api-row">
                                <div style="position:relative; flex:1;">
                                    <input type="password" name="brevo_api_key" id="brevoApiKeyInput" class="form-control" placeholder="<?= !empty($settings['brevo_api_key']) ? '••••••••••••' : 'xkeysib-...' ?>" autocomplete="new-password">
                                    <i class="fas fa-eye" id="toggleBrevoKey" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);cursor:pointer;color:#aaa;font-size:13px;"></i>
                                </div>
                                <button type="button" id="btnTestBrevo" class="btn-save" data-csrf="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>"><i class="fas fa-plug me-1"></i> Test</button>
                            </div>
                            <?php if (!empty($settings['brevo_api_key'])): ?><div style="font-size:11px; color:var(--status-success); margin-top:3px;"><i class="fas fa-check-circle me-1"></i>API key is saved.</div><?php endif; ?>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">From Name</label>
                            <input type="text" name="smtp_from_name" class="form-control" value="<?= htmlspecialchars($settings['smtp_from_name'] ?? 'PUP e-DocuServe') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">From Email Address</label>
                            <input type="email" name="smtp_from_email" class="form-control" value="<?= htmlspecialchars($settings['smtp_from_email'] ?? '') ?>">
                            <div style="font-size:11px; color:#888; margin-top:3px;">Must be a verified sender in your Brevo account.</div>
                        </div>
                    </div>
                    <div id="brevoTestResult" style="display:none; margin-top:14px;"></div>
                    <div class="mt-3"><button type="submit" class="btn-save"><i class="fas fa-save me-2"></i>Save Email Settings</button></div>
                </div>
            </div>
        </form>

        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="recipients">
            <div class="section-card notification-settings-card">
                <div class="section-header"><i class="fas fa-users me-2" style="color:var(--pup-maroon);"></i>Admin Notification Recipients</div>
                <div class="section-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Recipient Email Addresses</label>
                            <textarea name="notification_recipients" class="form-control" rows="3" placeholder="e.g. registrar@pup.edu.ph, admin@pup.edu.ph"><?= htmlspecialchars($settings['notification_recipients'] ?? '') ?></textarea>
                            <div style="font-size:11px; color:#888; margin-top:3px;">One email per line or separated by commas.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label notify-label">Notify on New Request</label>
                            <select name="notify_on_new_request" class="form-select w-100">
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
    </div>
    <?php include '../includes/footer_admin.php'; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('toggleBrevoKey')?.addEventListener('click', function () {
    const inp = document.getElementById('brevoApiKeyInput');
    inp.type = inp.type === 'password' ? 'text' : 'password';
    this.classList.toggle('fa-eye'); this.classList.toggle('fa-eye-slash');
});
document.getElementById('btnTestBrevo')?.addEventListener('click', function () {
    const apiKey = document.querySelector('[name=brevo_api_key]').value.trim();
    const csrfToken = this.dataset.csrf || '';
    const result = document.getElementById('brevoTestResult');
    this.disabled = true; this.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Testing…'; result.style.display = 'none';
    fetch('brevo_test.php', { method: 'POST', body: new URLSearchParams({ action: 'test_brevo', api_key: apiKey, csrf_token: csrfToken }) })
        .then(r => r.json()).then(data => {
            result.style.display = 'block';
            result.innerHTML = data.ok ? '<div class="alert alert-success py-2" style="font-size:12px;"><i class="fas fa-check-circle me-1"></i>' + data.message + '</div>' : '<div class="alert alert-danger py-2" style="font-size:12px;"><i class="fas fa-times-circle me-1"></i>' + data.message + '</div>';
        }).catch(() => { result.style.display = 'block'; result.innerHTML = '<div class="alert alert-danger py-2" style="font-size:12px;"><i class="fas fa-times-circle me-1"></i>Test request failed.</div>'; })
        .finally(() => { this.disabled = false; this.innerHTML = '<i class="fas fa-plug me-1"></i> Test'; });
});
</script>
</body>
</html>
