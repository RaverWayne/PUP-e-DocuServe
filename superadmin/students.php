<?php
session_start();
require_once '../config/db.php';
require_once "../includes/session_timeout.php";
require_once '../includes/mailer.php';
require_once 'csrf.php';

require_once __DIR__ . '/../includes/auth_guard.php';
requireStaffRole(['superadmin']);

$admin_id   = $_SESSION['admin_id'];
$admin_name = $_SESSION['admin_name'];
$admin_role = $_SESSION['admin_role'];
$success = '';
$error   = '';

// Approve / Reject pending student accounts
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_action'])) {
    csrf_verify();
    $target_id = intval($_POST['student_id']);
    $action    = $_POST['verify_action'];

    $stuStmt = $pdo->prepare("SELECT first_name, email FROM users WHERE id = ?");
    $stuStmt->execute([$target_id]);
    $stu = $stuStmt->fetch();

    if ($action === 'approve') {
        $pdo->prepare("UPDATE users SET verification_status = 'Active' WHERE id = ?")
            ->execute([$target_id]);
        $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role, target)
                       VALUES (?, ?, ?, ?, ?)")
            ->execute(["Approved student account", $admin_name, $admin_id, $admin_role, "User ID $target_id"]);
        $success = "Student account approved.";
        if ($stu && !empty($stu['email'])) {
            sendMail($pdo, $stu['email'], $stu['first_name'],
                'Your PUP e-DocuServe Account Has Been Approved',
                emailAccountApproved($stu['first_name']));
        }
    } elseif ($action === 'reject') {
        $pdo->prepare("UPDATE users SET verification_status = 'Rejected' WHERE id = ?")
            ->execute([$target_id]);
        $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role, target)
                       VALUES (?, ?, ?, ?, ?)")
            ->execute(["Rejected student account", $admin_name, $admin_id, $admin_role, "User ID $target_id"]);
        $success = "Student account rejected.";
        if ($stu && !empty($stu['email'])) {
            sendMail($pdo, $stu['email'], $stu['first_name'],
                'Update on Your PUP e-DocuServe Account Registration',
                emailAccountRejected($stu['first_name']));
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'deactivate') {
    csrf_verify();
    $target_id  = intval($_POST['student_id']);
    $activeReqs = $pdo->prepare("SELECT COUNT(*) FROM requests WHERE user_id = ? AND request_status NOT IN ('Cancelled','Claimed')");
    $activeReqs->execute([$target_id]);
    if ($activeReqs->fetchColumn() > 0) {
        $error = "Cannot deactivate: this student has active requests in progress.";
    } else {
        $pdo->prepare("UPDATE users SET verification_status = 'Deactivated' WHERE id = ?")->execute([$target_id]);
        $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role, target) VALUES (?, ?, ?, ?, ?)")
            ->execute(["Deactivated student account", $admin_name, $admin_id, $admin_role, "User ID $target_id"]);
        $success = "Student account deactivated.";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reactivate') {
    csrf_verify();
    $target_id = intval($_POST['student_id']);
    $pdo->prepare("UPDATE users SET verification_status = 'Active' WHERE id = ?")->execute([$target_id]);
    $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role, target) VALUES (?, ?, ?, ?, ?)")
        ->execute(["Reactivated student account", $admin_name, $admin_id, $admin_role, "User ID $target_id"]);
    $success = "Student account reactivated.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_student') {
    csrf_verify();
    $target_id  = intval($_POST['student_id']);
    $activeReqs = $pdo->prepare("SELECT COUNT(*) FROM requests WHERE user_id = ? AND request_status NOT IN ('Cancelled','Claimed')");
    $activeReqs->execute([$target_id]);
    if ($activeReqs->fetchColumn() > 0) {
        $error = "Cannot delete: this student has active requests. Cancel or complete them first.";
    } else {
        $pdo->prepare("UPDATE users SET verification_status = 'Deleted' WHERE id = ?")->execute([$target_id]);
        $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role, target) VALUES (?, ?, ?, ?, ?)")
            ->execute(["Deleted student account", $admin_name, $admin_id, $admin_role, "User ID $target_id"]);
        $success = "Student account deleted.";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset_student_password') {
    csrf_verify();
    $target_id = intval($_POST['student_id']);
    $new_pass  = $_POST['new_password'] ?? '';
    if (strlen($new_pass) < 8) {
        $error = "Password must be at least 8 characters.";
    } elseif (!preg_match('/[A-Z]/', $new_pass)) {
        $error = "Password must contain at least 1 uppercase letter.";
    } elseif (!preg_match('/[a-z]/', $new_pass)) {
        $error = "Password must contain at least 1 lowercase letter.";
    } elseif (!preg_match('/[0-9]/', $new_pass)) {
        $error = "Password must contain at least 1 number.";
    } else {
        $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([password_hash($new_pass, PASSWORD_BCRYPT), $target_id]);
        $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role, target) VALUES (?, ?, ?, ?, ?)")
            ->execute(["Reset student password", $admin_name, $admin_id, $admin_role, "User ID $target_id"]);
        $success = "Student password reset successfully.";
    }
}

$search         = trim($_GET['search'] ?? '');
$filter_course  = trim($_GET['course'] ?? '');
$filter_year    = trim($_GET['year'] ?? '');
$filter_vstatus = trim($_GET['vstatus'] ?? '');
$sort           = trim($_GET['sort'] ?? 'newest');

$where  = ["verification_status != 'Deleted'"];
$params = [];

if (!empty($search)) {
    $where[]  = "(last_name LIKE ? OR first_name LIKE ? OR student_number LIKE ? OR email LIKE ?)";
    $s        = "%$search%";
    $params   = array_merge($params, [$s, $s, $s, $s]);
}
if (!empty($filter_course)) {
    $where[]  = "course = ?";
    $params[] = $filter_course;
}
if (!empty($filter_year)) {
    $where[]  = "year_admitted = ?";
    $params[] = $filter_year;
}
if (!empty($filter_vstatus)) {
    $where[]  = "verification_status = ?";
    $params[] = $filter_vstatus;
}

$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$sortOptions = [
    'oldest' => 'created_at ASC, id ASC',
    'newest' => 'created_at DESC, id DESC',
    'az'     => 'last_name ASC, first_name ASC',
    'za'     => 'last_name DESC, first_name DESC',
];
$orderBy = $sortOptions[$sort] ?? $sortOptions['newest'];

$stmt = $pdo->prepare("SELECT * FROM users $whereSQL ORDER BY $orderBy");
$stmt->execute($params);
$students = $stmt->fetchAll();

$courses = $pdo->query("SELECT DISTINCT course FROM users WHERE course IS NOT NULL AND course != '' ORDER BY course")->fetchAll(PDO::FETCH_COLUMN);
$years   = $pdo->query("SELECT DISTINCT year_admitted FROM users WHERE year_admitted IS NOT NULL ORDER BY year_admitted DESC")->fetchAll(PDO::FETCH_COLUMN);

$current_page = 'students';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Students | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <style>
        .btn-disable { background: var(--status-danger); color: #fff; }
        .btn-disable:hover { background: var(--pup-maroon-dark); color: #fff; }
        .btn-enable  { background: var(--status-success); color: #fff; }
        .btn-enable:hover  { background: var(--pup-maroon-dark); color: #fff; }
        .btn-reset   { background: var(--pup-gold); color: var(--text); }
        .btn-reset:hover   { background: var(--pup-gold); filter: brightness(0.9); }
        .vs-pending      { background: var(--pup-gold); color: var(--text); }
        .vs-active       { background: var(--status-success); color: #fff; }
        .vs-rejected     { background: var(--status-danger); color: #fff; }
        .vs-deactivated  { background: var(--text-muted); color: #fff; }
    </style>
</head>
<body class="app-shell">

<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-users me-2" style="color:var(--pup-maroon);"></i>Students</div>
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
            <div class="section-header">
                <i class="fas fa-users me-2" style="color:var(--pup-maroon);"></i>Registered Students
                <span style="font-weight:400; font-size:0.75rem; color:#888; margin-left:6px;">(<?= count($students) ?> records)</span>
            </div>

            <form method="GET" action="">
                <div class="filter-bar filter-bar-unified">
                    <input type="text" name="search" placeholder="Search name, student no., email..."
                        value="<?= htmlspecialchars($search) ?>" class="form-control search-input">

                    <select name="vstatus" class="form-select">
                        <option value="">All Statuses</option>
                        <option value="Pending Verification" <?= $filter_vstatus === 'Pending Verification' ? 'selected' : '' ?>>Pending Verification</option>
                        <option value="Active"               <?= $filter_vstatus === 'Active'               ? 'selected' : '' ?>>Active</option>
                        <option value="Rejected"             <?= $filter_vstatus === 'Rejected'             ? 'selected' : '' ?>>Rejected</option>
                        <option value="Deactivated"          <?= $filter_vstatus === 'Deactivated'          ? 'selected' : '' ?>>Deactivated</option>
                    </select>

                    <select name="course" class="form-select">
                        <option value="">All Courses</option>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?= htmlspecialchars($c) ?>" <?= $filter_course === $c ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <select name="year" class="form-select">
                        <option value="">All Years Admitted</option>
                        <?php foreach ($years as $y): ?>
                            <option value="<?= $y ?>" <?= $filter_year == $y ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endforeach; ?>
                    </select>

                    <select name="sort" class="form-select">
                        <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>First to Latest</option>
                        <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Latest to First</option>
                        <option value="az"     <?= $sort === 'az'     ? 'selected' : '' ?>>Name A to Z</option>
                        <option value="za"     <?= $sort === 'za'     ? 'selected' : '' ?>>Name Z to A</option>
                    </select>

                    <button type="submit" class="btn btn-pup"><i class="fas fa-search me-1"></i>Filter</button>
                    <a href="students.php" class="btn-clear-filter"><i class="fas fa-times me-1"></i>Clear</a>
                </div>
            </form>

            <div style="overflow-x:auto;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Full Name</th>
                            <th>Student Number</th>
                            <th>Course</th>
                            <th>Year Admitted</th>
                            <th>Program Status</th>
                            <th>Verification Status</th>
                            <th>Date Registered</th>
                            <th style="text-align:center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($students)): ?>
                            <tr><td colspan="8" style="text-align:center; color:#aaa; padding:30px;">No students found.</td></tr>
                        <?php else: ?>
                        <?php foreach ($students as $s): ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars(strtoupper($s['last_name']) . ', ' . $s['first_name']) ?></strong>
                                <div style="font-size:0.6875rem; color:#888;"><?= htmlspecialchars($s['email']) ?></div>
                            </td>
                            <td><?= htmlspecialchars($s['student_number'] ?? 'N/A') ?></td>
                            <td style="max-width:180px; font-size:0.75rem;"><?= htmlspecialchars($s['course'] ?? '&mdash;') ?></td>
                            <td><?= htmlspecialchars($s['year_admitted'] ?? '&mdash;') ?></td>
                            <td><?= htmlspecialchars($s['program_status'] ?? '&mdash;') ?></td>
                            <td>
                                <?php
                                $vs    = $s['verification_status'] ?? 'Pending Verification';
                                $vscls = match($vs) {
                                    'Active'      => 'vs-active',
                                    'Rejected'    => 'vs-rejected',
                                    'Deactivated' => 'vs-deactivated',
                                    default       => 'vs-pending',
                                };
                                ?>
                                <span class="badge <?= $vscls ?>"><?= htmlspecialchars($vs) ?></span>
                            </td>
                            <td style="font-size:0.75rem;"><?= date('m/d/Y', strtotime($s['created_at'])) ?></td>
                            <td style="text-align:center; white-space:nowrap;">
                                <?php $fullNameJson = htmlspecialchars(json_encode(strtoupper($s['last_name']) . ', ' . $s['first_name'])); ?>
                                <div class="action-group justify-content-center">
                                    <button type="button" class="btn-icon" title="View Profile"
                                        onclick="openStudentProfile(<?= htmlspecialchars(json_encode($s)) ?>)">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <?php if (($s['verification_status'] ?? '') === 'Pending Verification'): ?>
                                        <button type="button" class="btn-icon text-success" title="Approve Student"
                                            onclick="openStudentConfirm(<?= $s['id'] ?>, 'approve', <?= $fullNameJson ?>)">
                                            <i class="fas fa-check"></i>
                                        </button>
                                        <button type="button" class="btn-icon text-danger" title="Reject Student"
                                            onclick="openStudentConfirm(<?= $s['id'] ?>, 'reject', <?= $fullNameJson ?>)">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    <?php else: ?>
                                        <div class="dropdown">
                                            <button type="button" class="btn-icon" data-bs-toggle="dropdown" title="More Actions" aria-label="More actions">
                                                <i class="fas fa-ellipsis-v"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end">
                                                <?php if (($s['verification_status'] ?? '') === 'Active'): ?>
                                                <li><button type="button" class="dropdown-item" onclick="openStudentConfirm(<?= $s['id'] ?>, 'deactivate', <?= $fullNameJson ?>)"><i class="fas fa-ban text-warning me-2"></i>Deactivate</button></li>
                                                <li><button type="button" class="dropdown-item" onclick="openStudentReset(<?= $s['id'] ?>, <?= $fullNameJson ?>)"><i class="fas fa-key text-primary me-2"></i>Reset Password</button></li>
                                                <?php elseif (($s['verification_status'] ?? '') === 'Rejected'): ?>
                                                <li><button type="button" class="dropdown-item" onclick="openStudentConfirm(<?= $s['id'] ?>, 'reactivate', <?= $fullNameJson ?>)"><i class="fas fa-undo text-success me-2"></i>Reactivate</button></li>
                                                <?php endif; ?>
                                                <li><hr class="dropdown-divider"></li>
                                                <li><button type="button" class="dropdown-item text-danger" onclick="openStudentConfirm(<?= $s['id'] ?>, 'delete_student', <?= $fullNameJson ?>)"><i class="fas fa-trash me-2"></i>Delete</button></li>
                                            </ul>
                                        </div>
                                    <?php endif; ?>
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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/ui.js"></script>

<div class="modal fade" id="studentProfileModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header" style="background:var(--pup-maroon); color:white;">
                <h6 class="modal-title"><i class="fas fa-user me-2"></i>Student Profile</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" style="filter:invert(1);"></button>
            </div>
            <div class="modal-body" style="font-size:0.8125rem; padding:0;">
                <div style="display:flex; gap:20px; padding:20px; border-bottom:1px solid #eee; align-items:flex-start;">
                    <div style="flex-shrink:0; text-align:center; width:90px;">
                        <div id="spPhotoWrap" style="width:90px; height:100px; border:1px solid #ddd; border-radius:4px; overflow:hidden; display:flex; align-items:center; justify-content:center; background:#f5f5f5; margin-bottom:6px;">
                            <i class="fas fa-user-circle" style="font-size:50px; color:#ccc;"></i>
                        </div>
                        <div id="spStatusBadge"></div>
                    </div>
                    <div style="flex:1;">
                        <div style="font-size:0.9375rem; font-weight:700; color:#333;" id="spName"></div>
                        <div style="font-size:0.75rem; color:#888; margin-top:2px;" id="spStudentNum"></div>
                        <div style="font-size:0.8125rem; color:#555; margin-top:6px;" id="spCourse"></div>
                        <div style="font-size:0.75rem; color:#888; margin-top:2px;" id="spEmail"></div>
                        <div style="font-size:0.75rem; color:#888;" id="spMobile"></div>
                    </div>
                </div>
                <div style="padding:16px 20px;">
                    <table style="width:100%; font-size:0.8125rem; border-collapse:collapse;">
                        <tr style="border-bottom:1px solid #f0f0f0;"><td style="padding:7px 0; font-weight:600; color:#555; width:180px;">Date of Birth</td><td id="spDob"></td></tr>
                        <tr style="border-bottom:1px solid #f0f0f0;"><td style="padding:7px 0; font-weight:600; color:#555;">Address</td><td id="spAddress"></td></tr>
                        <tr style="border-bottom:1px solid #f0f0f0;"><td style="padding:7px 0; font-weight:600; color:#555;">Year Admitted</td><td id="spYear"></td></tr>
                        <tr style="border-bottom:1px solid #f0f0f0;"><td style="padding:7px 0; font-weight:600; color:#555;">Year of Graduation</td><td id="spGrad"></td></tr>
                        <tr style="border-bottom:1px solid #f0f0f0;"><td style="padding:7px 0; font-weight:600; color:#555;">Admitted As</td><td id="spAdmitted"></td></tr>
                        <tr style="border-bottom:1px solid #f0f0f0;"><td style="padding:7px 0; font-weight:600; color:#555;">Program Status</td><td id="spProgram"></td></tr>
                        <tr style="border-bottom:1px solid #f0f0f0;"><td style="padding:7px 0; font-weight:600; color:#555;">High School</td><td id="spHS"></td></tr>
                        <tr style="border-bottom:1px solid #f0f0f0;"><td style="padding:7px 0; font-weight:600; color:#555;">Elementary</td><td id="spElem"></td></tr>
                        <tr><td style="padding:7px 0; font-weight:600; color:#555;">Date Registered</td><td id="spReg"></td></tr>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="studentConfirmModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" id="studentConfirmHeader" style="background:var(--status-danger); color:white;">
                <h6 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>Confirm Action</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" style="filter:invert(1);"></button>
            </div>
            <div class="modal-body" style="font-size:0.8125rem;">
                <p id="studentConfirmMsg" class="mb-0"></p>
            </div>
            <form method="POST" id="studentConfirmForm">
                <?= csrf_field() ?>
                <input type="hidden" name="student_id"   id="scStudentId">
                <input type="hidden" name="action"        id="scAction">
                <input type="hidden" name="verify_action" id="scVerifyAction">
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="scSubmitBtn" class="btn btn-sm" style="background:var(--status-danger); color:white; border:none;">Confirm</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="studentResetModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background:var(--pup-maroon); color:white;">
                <h6 class="modal-title"><i class="fas fa-key me-2"></i>Reset Student Password</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" style="filter:invert(1);"></button>
            </div>
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset_student_password">
                <div class="modal-body" style="font-size:0.8125rem;">
                    <input type="hidden" name="student_id" id="srStudentId">
                    <p class="mb-3">Resetting password for: <strong id="srStudentName"></strong></p>
                    <label style="font-size:0.75rem; font-weight:600; color:#555; margin-bottom:3px; display:block;">New Password <span style="color:var(--pup-red);">*</span></label>
                    <div style="position:relative;">
                        <input type="password" name="new_password" id="srPass" class="form-control" placeholder="New Password" required autocomplete="new-password">
                        <i class="fas fa-eye" id="srToggle" style="position:absolute;right:10px;top:50%;transform:translateY(-50%);cursor:pointer;color:#aaa;font-size:0.8125rem;"></i>
                    </div>
                    <ul style="list-style:none; padding:8px 0 0; margin:0; font-size:0.75rem;">
                        <li id="sr-len"><i class="fas fa-circle-xmark me-1" style="color:#aaa;"></i><span style="color:#aaa;">At least 8 characters</span></li>
                        <li id="sr-upper"><i class="fas fa-circle-xmark me-1" style="color:#aaa;"></i><span style="color:#aaa;">At least 1 uppercase letter</span></li>
                        <li id="sr-lower"><i class="fas fa-circle-xmark me-1" style="color:#aaa;"></i><span style="color:#aaa;">At least 1 lowercase letter</span></li>
                        <li id="sr-num"><i class="fas fa-circle-xmark me-1" style="color:#aaa;"></i><span style="color:#aaa;">At least 1 number</span></li>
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

<script>
function openStudentProfile(s) {
    const photoWrap = document.getElementById('spPhotoWrap');
    photoWrap.innerHTML = '<i class="fas fa-user-circle" style="font-size:50px; color:#ccc;"></i>';
    if (s.profile_photo) {
        fetch('../includes/get_profile_url.php?user_id=' + s.id)
            .then(r => r.json())
            .then(data => {
                if (data.url) photoWrap.innerHTML = '<img src="' + data.url + '" style="width:100%;height:100%;object-fit:cover;" alt="Profile" onerror="this.parentNode.innerHTML=\'<i class=&quot;fas fa-user-circle&quot; style=&quot;font-size:50px;color:#ccc;&quot;></i>\';">';
            }).catch(() => {});
    }
    const vsMap = { 'Active':'success','Rejected':'danger','Pending Verification':'warning text-dark','Deleted':'secondary' };
    document.getElementById('spStatusBadge').innerHTML = '<span class="badge bg-' + (vsMap[s.verification_status] || 'secondary') + '">' + (s.verification_status || '') + '</span>';
    document.getElementById('spName').textContent       = (s.last_name + ', ' + s.first_name + (s.middle_name && s.middle_name.toUpperCase() !== 'N/A' ? ' ' + s.middle_name : '')).toUpperCase();
    document.getElementById('spStudentNum').textContent = s.student_number || 'N/A';
    document.getElementById('spCourse').textContent     = s.course || '\u2014';
    document.getElementById('spEmail').textContent      = s.email || '\u2014';
    document.getElementById('spMobile').textContent     = s.mobile_number || '\u2014';
    document.getElementById('spDob').textContent        = s.date_of_birth || '\u2014';
    document.getElementById('spAddress').textContent    = s.address || '\u2014';
    document.getElementById('spYear').textContent       = s.year_admitted || '\u2014';
    document.getElementById('spGrad').textContent       = s.date_of_graduation || '\u2014';
    document.getElementById('spAdmitted').textContent   = s.admitted_as || '\u2014';
    document.getElementById('spProgram').textContent    = s.program_status || '\u2014';
    document.getElementById('spHS').textContent         = s.high_school ? (s.high_school + (s.hs_year_grad ? ' (' + s.hs_year_grad + ')' : '')) : '\u2014';
    document.getElementById('spElem').textContent       = s.elementary ? (s.elementary + (s.elem_year_grad ? ' (' + s.elem_year_grad + ')' : '')) : '\u2014';
    document.getElementById('spReg').textContent        = s.created_at ? s.created_at.substring(0, 10) : '\u2014';
    new bootstrap.Modal(document.getElementById('studentProfileModal')).show();
}

function openStudentConfirm(id, action, name) {
    const msgs = {
        deactivate:     'Deactivate the account of <strong>' + name + '</strong>? They will not be able to log in until reactivated.',
        reactivate:     'Reactivate the account of <strong>' + name + '</strong>?',
        delete_student: 'Permanently remove the account of <strong>' + name + '</strong>? Their request history is preserved but they will no longer be able to log in. This cannot be undone.',
        approve:        'Approve the account of <strong>' + name + '</strong>? They will receive an email notification and will be able to log in.',
        reject:         'Reject the account of <strong>' + name + '</strong>? They will receive an email notification and will not be able to log in.',
    };
    const colors = { deactivate:'var(--status-danger)', reactivate:'var(--status-success)', delete_student:'var(--pup-maroon)', approve:'var(--status-success)', reject:'var(--status-danger)' };
    document.getElementById('studentConfirmMsg').innerHTML  = msgs[action] || 'Are you sure?';
    document.getElementById('studentConfirmHeader').style.background = colors[action] || 'var(--status-danger)';
    document.getElementById('scStudentId').value            = id;
    document.getElementById('scSubmitBtn').style.background = colors[action] || 'var(--status-danger)';
    // approve/reject use verify_action field; all others use action field
    if (action === 'approve' || action === 'reject') {
        document.getElementById('scVerifyAction').value = action;
        document.getElementById('scAction').value       = '';
    } else {
        document.getElementById('scVerifyAction').value = '';
        document.getElementById('scAction').value       = action;
    }
    new bootstrap.Modal(document.getElementById('studentConfirmModal')).show();
}

function openStudentReset(id, name) {
    document.getElementById('srStudentId').value         = id;
    document.getElementById('srStudentName').textContent = name;
    document.getElementById('srPass').value              = '';
    checkSrComplexity();
    new bootstrap.Modal(document.getElementById('studentResetModal')).show();
}

document.getElementById('srToggle')?.addEventListener('click', function() {
    const inp = document.getElementById('srPass');
    inp.type = inp.type === 'password' ? 'text' : 'password';
    this.classList.toggle('fa-eye'); this.classList.toggle('fa-eye-slash');
});

function setSrReq(id, ok) {
    const el = document.getElementById(id); if (!el) return;
    const ic = el.querySelector('i'), sp = el.querySelector('span');
    el.style.color = ok ? 'var(--status-success)' : 'var(--text-muted)';
    if (ic) { ic.className = (ok ? 'fas fa-circle-check' : 'fas fa-circle-xmark') + ' me-1'; ic.style.color = ok ? 'var(--status-success)' : 'var(--text-muted)'; }
    if (sp) sp.style.color = ok ? 'var(--status-success)' : 'var(--text-muted)';
}
function checkSrComplexity() {
    const v = document.getElementById('srPass')?.value || '';
    setSrReq('sr-len',   v.length >= 8);
    setSrReq('sr-upper', /[A-Z]/.test(v));
    setSrReq('sr-lower', /[a-z]/.test(v));
    setSrReq('sr-num',   /[0-9]/.test(v));
}
document.getElementById('srPass')?.addEventListener('input', checkSrComplexity);
</script>
</body>
</html>
