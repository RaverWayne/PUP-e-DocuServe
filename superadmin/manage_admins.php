<?php
session_start();
require_once '../config/db.php';
require_once "../includes/session_timeout.php";
require_once 'csrf.php';

require_once __DIR__ . '/../includes/auth_guard.php';
requireStaffRole(['superadmin']);

$admin_name  = $_SESSION['admin_name'];
$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'add') {
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name  = trim($_POST['last_name'] ?? '');
    $email      = trim($_POST['email'] ?? '');
    $password   = $_POST['password'] ?? '';
    $role       = in_array($_POST['role'] ?? 'admin', ['admin', 'cashier'], true) ? $_POST['role'] : 'admin';
    $name       = trim("$first_name $last_name");

    if (empty($first_name) || empty($last_name) || empty($email) || empty($password)) {
        $error = "All fields are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email format.";
    } elseif (!str_ends_with(strtolower($email), '@pup.edu.ph')) {
        $error = "Admin email must end with @pup.edu.ph.";
    } elseif (strlen($password) < 8) {
        $error = "Password must be at least 8 characters.";
    } elseif (!preg_match('/[A-Z]/', $password)) {
        $error = "Password must contain at least 1 uppercase letter.";
    } elseif (!preg_match('/[a-z]/', $password)) {
        $error = "Password must contain at least 1 lowercase letter.";
    } elseif (!preg_match('/[0-9]/', $password)) {
        $error = "Password must contain at least 1 number.";
    } else {
        $check = $pdo->prepare("SELECT id FROM admins WHERE email = ?");
        $check->execute([$email]);
        if ($check->fetch()) {
            $error = "An admin with this email already exists.";
        } else {
            $stmt = $pdo->prepare("INSERT INTO admins (name, email, password, role) VALUES (?, ?, ?, ?)");
            $stmt->execute([$name, $email, password_hash($password, PASSWORD_BCRYPT), $role]);

            require_once '../includes/audit_log.php';
            logSystemAction($pdo, "Added new $role account", $admin_name, $_SESSION['admin_role'], $email);

            $success = ucfirst($role) . " account created successfully.";
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'toggle') {
    $id         = intval($_POST['admin_id']);
    $new_status = $_POST['new_status'];
    $pdo->prepare("UPDATE admins SET status = ? WHERE id = ? AND role IN ('admin','cashier')")->execute([$new_status, $id]);
    require_once '../includes/audit_log.php';
    logSystemAction($pdo, "Updated staff account status to $new_status", $admin_name, $_SESSION['admin_role']);
    $success = "Staff status updated.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'reset_password') {
    $id       = intval($_POST['admin_id']);
    $new_pass = $_POST['new_password'] ?? '';
    if (strlen($new_pass) < 8) {
        $error = "Password must be at least 8 characters.";
    } elseif (!preg_match('/[A-Z]/', $new_pass)) {
        $error = "Password must contain at least 1 uppercase letter.";
    } elseif (!preg_match('/[a-z]/', $new_pass)) {
        $error = "Password must contain at least 1 lowercase letter.";
    } elseif (!preg_match('/[0-9]/', $new_pass)) {
        $error = "Password must contain at least 1 number.";
    } else {
        $pdo->prepare("UPDATE admins SET password = ? WHERE id = ? AND role IN ('admin','cashier')")->execute([password_hash($new_pass, PASSWORD_BCRYPT), $id]);
        require_once '../includes/audit_log.php';
        logSystemAction($pdo, "Reset staff account password", $admin_name, $_SESSION['admin_role']);
        $success = "Staff password reset successfully.";
    }
}

$admins = $pdo->query("SELECT * FROM admins WHERE role IN ('admin','cashier') ORDER BY created_at DESC")->fetchAll();
$current_page = 'admins';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Admins | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <style>
        .btn-disable { background: var(--status-danger); color: #fff; }
        .btn-disable:hover { background: #8C1A14; color: #fff; }
        .btn-enable  { background: var(--status-success); color: #fff; }
        .btn-enable:hover  { background: #1B5E20; color: #fff; }
        .btn-reset   { background: var(--pup-gold); color: var(--text); }
        .btn-reset:hover   { background: #B88A12; color: var(--text); }
    </style>
</head>
<body class="app-shell">

<?php $current_page = 'admins'; include 'sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-user-shield me-2" style="color:var(--pup-maroon);"></i>Manage Admins</div>
        <?php $account_href = 'account_settings.php'; include __DIR__ . '/../includes/admin_topbar.php'; ?>
    </div>

    <div class="page-content">

        <?php if ($success): ?>
            <div class="alert alert-success py-2 mb-3" style="font-size:0.8125rem;"><i class="fas fa-check-circle me-1"></i> <?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger py-2 mb-3" style="font-size:0.8125rem;"><i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="section-card">
            <div class="section-header">Add New Admin Account</div>
            <div class="section-body">
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">First Name <span style="color:var(--pup-maroon);">*</span></label>
                            <input type="text" name="first_name" class="form-control" placeholder="First Name" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Last Name <span style="color:var(--pup-maroon);">*</span></label>
                            <input type="text" name="last_name" class="form-control" placeholder="Last Name" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Email <span style="color:var(--pup-maroon);">*</span></label>
                            <input type="email" name="email" class="form-control"
                                placeholder="username@pup.edu.ph" required>
                            <div style="font-size:0.6875rem; color:#888; margin-top:2px;">Must end in @pup.edu.ph</div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Role <span style="color:var(--pup-maroon);">*</span></label>
                            <select name="role" class="form-select">
                                <option value="admin">Registrar Admin</option>
                                <option value="cashier">Cashier</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Password <span style="color:var(--pup-maroon);">*</span></label>
                            <div class="password-wrapper">
                                <input type="password" name="password" id="addPass" class="form-control"
                                    placeholder="New Password" required autocomplete="new-password">
                                <i class="fas fa-eye toggle-pass" onclick="togglePass('addPass',this)"></i>
                            </div>
                            <ul class="pwd-checklist" id="addPwdChecklist" aria-live="polite">
                                <li id="add-req-len" class="pwd-req invalid"><i class="fas fa-circle-xmark"></i> At least 8 characters</li>
                                <li id="add-req-upper" class="pwd-req invalid"><i class="fas fa-circle-xmark"></i> At least 1 uppercase letter (A-Z)</li>
                                <li id="add-req-lower" class="pwd-req invalid"><i class="fas fa-circle-xmark"></i> At least 1 lowercase letter (a-z)</li>
                                <li id="add-req-num" class="pwd-req invalid"><i class="fas fa-circle-xmark"></i> At least 1 number (0-9)</li>
                            </ul>
                        </div>
                        <div class="col-md-6 d-flex align-items-end">
                            <button type="submit" class="btn-add" style="padding:8px 24px;">
                                <i class="fas fa-plus me-2"></i>Add Admin
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="section-card">
            <div class="section-header">
                Admin Accounts (<?= count($admins) ?>)
            </div>
            <div style="overflow-x:auto;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Status</th>
                            <th>Date Created</th>
                            <th style="text-align:center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($admins)): ?>
                            <tr><td colspan="6" style="text-align:center; color:#aaa; padding:30px;">No admin accounts yet.</td></tr>
                        <?php else: ?>
                        <?php foreach ($admins as $i => $a): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><strong><?= htmlspecialchars($a['name']) ?></strong></td>
                            <td><?= htmlspecialchars($a['email']) ?></td>
                            <td>
                                <span class="badge bg-<?= $a['status'] === 'Active' ? 'success' : 'secondary' ?>">
                                    <?= $a['status'] ?>
                                </span>
                            </td>
                            <td><?= date('m/d/Y', strtotime($a['created_at'])) ?></td>
                            <td style="text-align:center;">
                                <div style="display:flex; gap:5px; justify-content:center;">
                                    <form method="POST" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="admin_id" value="<?= $a['id'] ?>">
                                        <input type="hidden" name="new_status" value="<?= $a['status'] === 'Active' ? 'Inactive' : 'Active' ?>">
                                        <button type="submit" class="btn-sm-action <?= $a['status'] === 'Active' ? 'btn-disable' : 'btn-enable' ?>">
                                            <i class="fas fa-<?= $a['status'] === 'Active' ? 'ban' : 'check' ?>"></i>
                                            <?= $a['status'] === 'Active' ? 'Deactivate' : 'Activate' ?>
                                        </button>
                                    </form>
                                    <button class="btn-sm-action btn-reset"
                                        onclick="openReset(<?= $a['id'] ?>, '<?= htmlspecialchars($a['name']) ?>')">
                                        <i class="fas fa-key"></i> Reset Password
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <?php include '../includes/footer_admin.php'; ?>
</div>

<div class="modal fade" id="resetModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title"><i class="fas fa-key me-2"></i>Reset Admin Password</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset_password">
                <div class="modal-body" style="font-size:0.8125rem;">
                    <input type="hidden" name="admin_id" id="resetAdminId">
                    <p class="mb-3">Resetting password for: <strong id="resetAdminName"></strong></p>
                    <label class="form-label">New Password <span style="color:var(--pup-maroon);">*</span></label>
                    <div class="password-wrapper">
                        <input type="password" name="new_password" id="resetPass" class="form-control" placeholder="New Password" required autocomplete="new-password">
                        <i class="fas fa-eye toggle-pass" onclick="togglePass('resetPass',this)"></i>
                    </div>
                    <ul class="pwd-checklist" id="resetPwdChecklist" aria-live="polite">
                        <li id="reset-req-len" class="pwd-req invalid"><i class="fas fa-circle-xmark"></i> At least 8 characters</li>
                        <li id="reset-req-upper" class="pwd-req invalid"><i class="fas fa-circle-xmark"></i> At least 1 uppercase letter (A-Z)</li>
                        <li id="reset-req-lower" class="pwd-req invalid"><i class="fas fa-circle-xmark"></i> At least 1 lowercase letter (a-z)</li>
                        <li id="reset-req-num" class="pwd-req invalid"><i class="fas fa-circle-xmark"></i> At least 1 number (0-9)</li>
                    </ul>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-pup">
                        <i class="fas fa-save me-1"></i> Reset Password
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function openReset(id, name) {
    document.getElementById('resetAdminId').value       = id;
    document.getElementById('resetAdminName').textContent = name;
    const resetInput = document.getElementById('resetPass');
    if (resetInput) {
        resetInput.value = '';
        checkResetPasswordComplexity();
    }
    new bootstrap.Modal(document.getElementById('resetModal')).show();
}

function togglePass(id, icon) {
    const input = document.getElementById(id);
    if (input) {
        input.type = input.type === 'password' ? 'text' : 'password';
        icon.classList.toggle('fa-eye');
        icon.classList.toggle('fa-eye-slash');
    }
}

function updateRequirement(elemId, isValid) {
    const elem = document.getElementById(elemId);
    if (!elem) return;
    const icon = elem.querySelector('i');
    if (isValid) {
        elem.classList.remove('invalid');
        elem.classList.add('valid');
        if (icon) icon.className = 'fas fa-circle-check';
    } else {
        elem.classList.remove('valid');
        elem.classList.add('invalid');
        if (icon) icon.className = 'fas fa-circle-xmark';
    }
}

function checkAddPasswordComplexity() {
    const input = document.getElementById('addPass');
    if (!input) return;
    const val = input.value;
    updateRequirement('add-req-len', val.length >= 8);
    updateRequirement('add-req-upper', /[A-Z]/.test(val));
    updateRequirement('add-req-lower', /[a-z]/.test(val));
    updateRequirement('add-req-num', /[0-9]/.test(val));
}

function checkResetPasswordComplexity() {
    const input = document.getElementById('resetPass');
    if (!input) return;
    const val = input.value;
    updateRequirement('reset-req-len', val.length >= 8);
    updateRequirement('reset-req-upper', /[A-Z]/.test(val));
    updateRequirement('reset-req-lower', /[a-z]/.test(val));
    updateRequirement('reset-req-num', /[0-9]/.test(val));
}

document.getElementById('addPass')?.addEventListener('input', checkAddPasswordComplexity);
document.getElementById('resetPass')?.addEventListener('input', checkResetPasswordComplexity);
</script>
</body>
</html>
