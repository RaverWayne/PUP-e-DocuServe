<?php
session_start();
require_once '../config/db.php';
require_once "../includes/session_timeout.php";
require_once 'csrf.php';

require_once __DIR__ . '/../includes/auth_guard.php';
requireStaffRole(['superadmin']);

$admin_name = $_SESSION['admin_name'];
$success = '';
$error   = '';

// Helper: upsert a system_settings key
function saveSetting(PDO $pdo, string $key, string $value): void {
    $ex = $pdo->prepare("SELECT COUNT(*) FROM system_settings WHERE setting_key = ?");
    $ex->execute([$key]);
    if ($ex->fetchColumn() > 0) {
        $pdo->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = ?")->execute([$value, $key]);
    } else {
        $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)")->execute([$key, $value]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $section = $_POST['section'] ?? '';

    // ── Feedback mode + term list ──
    if ($section === 'general') {
        saveSetting($pdo, 'feedback_mode', $_POST['feedback_mode'] ?? 'automatic');
        $term_raw = trim($_POST['term_list'] ?? '');
        $terms = array_filter(array_map('trim', explode(',', $term_raw)));
        saveSetting($pdo, 'term_list', implode(',', $terms) ?: '1st Term,2nd Term');
        $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role) VALUES (?, ?, ?, ?)")
            ->execute(["Updated feedback settings [General]", $admin_name, $_SESSION['admin_id'], 'superadmin']);
        $success = "Feedback settings saved.";
    }

    // ── Add question ──
    if ($section === 'add_question') {
        $text       = trim($_POST['question_text'] ?? '');
        $form_type  = in_array($_POST['form_type'] ?? '', ['system','process']) ? $_POST['form_type'] : 'system';
        $applies_to = trim($_POST['applies_to'] ?? 'Claimed,Cancelled');
        $sort_order = intval($_POST['sort_order'] ?? 99);
        if (empty($text)) {
            $error = "Question text is required.";
        } else {
            $pdo->prepare("INSERT INTO feedback_questions (question_text, form_type, applies_to, sort_order, is_active) VALUES (?, ?, ?, ?, 1)")
                ->execute([$text, $form_type, $applies_to, $sort_order]);
            $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role) VALUES (?, ?, ?, ?)")
                ->execute(["Added feedback question", $admin_name, $_SESSION['admin_id'], 'superadmin']);
            $success = "Question added.";
        }
    }

    // ── Edit question ──
    if ($section === 'edit_question') {
        $id         = intval($_POST['question_id'] ?? 0);
        $text       = trim($_POST['question_text'] ?? '');
        $form_type  = in_array($_POST['form_type'] ?? '', ['system','process']) ? $_POST['form_type'] : 'system';
        $applies_to = trim($_POST['applies_to'] ?? 'Claimed,Cancelled');
        $sort_order = intval($_POST['sort_order'] ?? 99);
        if ($id > 0 && !empty($text)) {
            $pdo->prepare("UPDATE feedback_questions SET question_text=?, form_type=?, applies_to=?, sort_order=? WHERE id=?")
                ->execute([$text, $form_type, $applies_to, $sort_order, $id]);
            $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role, target) VALUES (?, ?, ?, ?, ?)")
                ->execute(["Edited feedback question ID $id", $admin_name, $_SESSION['admin_id'], 'superadmin', "Q#$id"]);
            $success = "Question updated.";
        }
    }

    // ── Toggle question active/inactive ──
    if ($section === 'toggle_question') {
        $id     = intval($_POST['question_id'] ?? 0);
        $status = intval($_POST['new_status'] ?? 0);
        if ($id > 0) {
            $pdo->prepare("UPDATE feedback_questions SET is_active = ? WHERE id = ?")->execute([$status, $id]);
            $success = "Question " . ($status ? "activated" : "deactivated") . ".";
        }
    }
}

// Load settings
$settings = [];
foreach ($pdo->query("SELECT setting_key, setting_value FROM system_settings")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $settings[$r['setting_key']] = $r['setting_value'];
}

// Load all questions
$questions = $pdo->query("SELECT * FROM feedback_questions ORDER BY form_type, sort_order, id")->fetchAll();

$current_page = 'feedback_settings';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Feedback Settings | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <style>
        :root { --pup-red: #6D1A1A; --sa-color: #6D1A1A; }
        body { background: #f0f0f0; font-family: 'Segoe UI', sans-serif; font-size: 13px; margin: 0; }
        .sidebar { position: fixed; top: 0; left: 0; width: 230px; height: 100vh; background: #0d0d0d; color: white; display: flex; flex-direction: column; z-index: 100; overflow-y: auto; }
        .sidebar-brand { padding: 16px 16px 12px; border-bottom: 1px solid #222; display: flex; align-items: center; gap: 10px; }
        .sidebar-brand img { height: 36px; }
        .sidebar-brand-text { font-size: 12px; font-weight: 700; line-height: 1.3; color: white; }
        .sidebar-brand-text span { display: block; font-size: 10px; font-weight: 400; opacity: 0.7; }
        .sidebar-role { padding: 10px 16px; background: var(--sa-color); font-size: 11px; font-weight: 600; text-transform: uppercase; }
        .sidebar-nav { flex: 1; padding: 10px 0; }
        .sidebar-nav a { display: flex; align-items: center; gap: 10px; padding: 9px 16px; color: #bbb; text-decoration: none; font-size: 12px; transition: all 0.2s; }
        .sidebar-nav a:hover { background: #1a1a1a; color: white; }
        .sidebar-nav a.active { background: var(--sa-color); color: white; }
        .sidebar-nav a i { width: 16px; text-align: center; font-size: 12px; }
        .sidebar-nav .nav-section { padding: 10px 16px 4px; font-size: 10px; color: #555; text-transform: uppercase; letter-spacing: 1px; }
        .sidebar-footer { padding: 12px 16px; border-top: 1px solid #222; font-size: 12px; color: #777; }
        .main-content { margin-left: 230px; min-height: 100vh; display: flex; flex-direction: column; }
        .topbar { background: white; border-bottom: 1px solid #ddd; padding: 10px 24px; display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; z-index: 99; }
        .topbar-title { font-size: 15px; font-weight: 700; color: #333; }
        .page-content { padding: 24px; flex: 1; max-width: 820px; }
        .section-card { background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 1px 4px rgba(0,0,0,0.06); margin-bottom: 20px; }
        .section-header { background: #f5f5f5; padding: 12px 18px; font-weight: 700; font-size: 13px; color: #333; border-bottom: 1px solid #eee; }
        .section-body { padding: 20px; }
        .form-label { font-size: 12px; font-weight: 600; color: #555; margin-bottom: 3px; }
        .form-control, .form-select { font-size: 13px; border: 1px solid #ccc; border-radius: 4px; padding: 7px 10px; }
        .form-control:focus, .form-select:focus { border-color: var(--sa-color); box-shadow: 0 0 0 2px rgba(26,35,126,0.1); }
        .btn-save { background: var(--sa-color); color: white; border: none; padding: 10px 28px; border-radius: 4px; font-size: 13px; font-weight: 600; cursor: pointer; }
        .btn-save:hover { background: #531313; }
        .data-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .data-table th { padding: 9px 12px; font-weight: 600; color: #555; border-bottom: 1px solid #eee; background: #f8f8f8; font-size: 12px; }
        .data-table td { padding: 9px 12px; border-bottom: 1px solid #f0f0f0; vertical-align: middle; }
        .data-table tbody tr:hover { background: #fafafa; }
        .data-table tbody tr:last-child td { border-bottom: none; }
        .btn-sm-action { padding: 4px 10px; border-radius: 4px; font-size: 11px; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; }
        .btn-edit    { background: #3498db; color: white; }
        .btn-edit:hover { background: #2980b9; }
        .btn-disable { background: #e74c3c; color: white; }
        .btn-disable:hover { background: #c0392b; }
        .btn-enable  { background: #27ae60; color: white; }
        .btn-enable:hover { background: #219a52; }
        .modal-header { background: var(--sa-color); color: white; }
        .modal-header .btn-close { filter: invert(1); }
        .footer-admin { background: white; border-top: 1px solid #eee; padding: 12px 24px; text-align: center; font-size: 12px; color: #aaa; }
        @media (max-width: 768px) { .main-content { margin-left: 0 !important; } }
    </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-star me-2" style="color:var(--sa-color);"></i>Feedback Settings</div>
        <?php $account_href = 'account_settings.php'; include __DIR__ . '/../includes/admin_topbar.php'; ?>
    </div>

    <div class="page-content">

        <?php if ($success): ?>
            <div class="alert alert-success py-2 mb-3" style="font-size:13px;"><i class="fas fa-check-circle me-1"></i> <?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger py-2 mb-3" style="font-size:13px;"><i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <!-- ══ General Settings ══ -->
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="section" value="general">
            <div class="section-card">
                <div class="section-header"><i class="fas fa-sliders-h me-2" style="color:var(--sa-color);"></i>General Feedback Settings</div>
                <div class="section-body">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label">Feedback Mode</label>
                            <select name="feedback_mode" class="form-select">
                                <option value="automatic" <?= ($settings['feedback_mode'] ?? 'automatic') === 'automatic' ? 'selected' : '' ?>>
                                    Automatic — prompt appears on every closed request
                                </option>
                                <option value="manual" <?= ($settings['feedback_mode'] ?? 'automatic') === 'manual' ? 'selected' : '' ?>>
                                    Manual — admin must trigger the prompt per request
                                </option>
                            </select>
                            <div style="font-size:11px; color:#888; margin-top:3px;">
                                In Manual mode, the "Give Feedback" button on the student's Requests page is hidden until an admin triggers it from Manage Requests.
                            </div>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label">Term List <span style="font-weight:400; color:#888;">(comma-separated)</span></label>
                            <input type="text" name="term_list" class="form-control"
                                value="<?= htmlspecialchars($settings['term_list'] ?? '1st Term,2nd Term') ?>"
                                placeholder="e.g. 1st Term,2nd Term,Summer">
                            <div style="font-size:11px; color:#888; margin-top:3px;">
                                These terms appear in the New Request form for students to select. Separate with commas.
                            </div>
                        </div>
                    </div>
                    <div class="mt-3">
                        <button type="submit" class="btn-save"><i class="fas fa-save me-2"></i>Save General Settings</button>
                    </div>
                </div>
            </div>
        </form>

        <!-- ══ Add Question ══ -->
        <div class="section-card">
            <div class="section-header"><i class="fas fa-plus-circle me-2" style="color:var(--sa-color);"></i>Add Feedback Question</div>
            <div class="section-body">
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="section" value="add_question">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Question Text <span style="color:var(--pup-red);">*</span></label>
                            <input type="text" name="question_text" class="form-control" required
                                placeholder="e.g. How satisfied are you with the speed of processing?">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Form Type</label>
                            <select name="form_type" class="form-select">
                                <option value="system">System (after first request)</option>
                                <option value="process">Process (after Claimed/Cancelled)</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Applies To</label>
                            <select name="applies_to" class="form-select">
                                <option value="Claimed,Cancelled">Claimed &amp; Cancelled</option>
                                <option value="Claimed">Claimed only</option>
                                <option value="Cancelled">Cancelled only</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Sort Order</label>
                            <input type="number" name="sort_order" class="form-control" value="99" min="1" max="999">
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn-save"><i class="fas fa-plus me-1"></i>Add Question</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- ══ Questions List ══ -->
        <div class="section-card">
            <div class="section-header"><i class="fas fa-list me-2" style="color:var(--sa-color);"></i>Feedback Questions (<?= count($questions) ?>)</div>
            <div style="overflow-x:auto;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Question</th>
                            <th style="width:90px;">Type</th>
                            <th style="width:120px;">Applies To</th>
                            <th style="width:60px; text-align:center;">Order</th>
                            <th style="width:80px; text-align:center;">Status</th>
                            <th style="width:120px; text-align:center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($questions)): ?>
                        <tr><td colspan="7" style="text-align:center; color:#aaa; padding:24px;">No questions yet.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($questions as $i => $q): ?>
                        <tr>
                            <td style="color:#aaa;"><?= $i + 1 ?></td>
                            <td><?= htmlspecialchars($q['question_text']) ?></td>
                            <td>
                                <span class="badge <?= $q['form_type'] === 'system' ? 'bg-primary' : 'bg-secondary' ?>" style="font-size:11px;">
                                    <?= $q['form_type'] === 'system' ? 'System' : 'Process' ?>
                                </span>
                            </td>
                            <td style="font-size:11px; color:#666;"><?= htmlspecialchars($q['applies_to']) ?></td>
                            <td style="text-align:center;"><?= (int)$q['sort_order'] ?></td>
                            <td style="text-align:center;">
                                <span class="badge bg-<?= $q['is_active'] ? 'success' : 'secondary' ?>">
                                    <?= $q['is_active'] ? 'Active' : 'Inactive' ?>
                                </span>
                            </td>
                            <td style="text-align:center;">
                                <div style="display:flex; gap:4px; justify-content:center;">
                                    <button class="btn-sm-action btn-edit"
                                        onclick="openEdit(<?= htmlspecialchars(json_encode($q), ENT_QUOTES) ?>)">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                    <form method="POST" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="section" value="toggle_question">
                                        <input type="hidden" name="question_id" value="<?= $q['id'] ?>">
                                        <input type="hidden" name="new_status" value="<?= $q['is_active'] ? 0 : 1 ?>">
                                        <button type="submit" class="btn-sm-action <?= $q['is_active'] ? 'btn-disable' : 'btn-enable' ?>">
                                            <i class="fas fa-<?= $q['is_active'] ? 'ban' : 'check' ?>"></i>
                                            <?= $q['is_active'] ? 'Off' : 'On' ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <div class="footer-admin">
        &copy; <?= date('Y') ?> Polytechnic University of the Philippines &ndash; Biñan Campus | PUP e-DocuServe Super Admin
    </div>
</div>

<!-- Edit Question Modal -->
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title"><i class="fas fa-edit me-2"></i>Edit Question</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="section" value="edit_question">
                <div class="modal-body" style="font-size:13px;">
                    <input type="hidden" name="question_id" id="editQId">
                    <div class="mb-3">
                        <label class="form-label">Question Text</label>
                        <input type="text" name="question_text" id="editQText" class="form-control" required>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label">Form Type</label>
                            <select name="form_type" id="editQType" class="form-select">
                                <option value="system">System</option>
                                <option value="process">Process</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Applies To</label>
                            <select name="applies_to" id="editQApplies" class="form-select">
                                <option value="Claimed,Cancelled">Claimed &amp; Cancelled</option>
                                <option value="Claimed">Claimed only</option>
                                <option value="Cancelled">Cancelled only</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Sort Order</label>
                            <input type="number" name="sort_order" id="editQOrder" class="form-control" min="1" max="999">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm" style="background:var(--sa-color); color:white;">
                        <i class="fas fa-save me-1"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function openEdit(q) {
    document.getElementById('editQId').value      = q.id;
    document.getElementById('editQText').value    = q.question_text;
    document.getElementById('editQType').value    = q.form_type;
    document.getElementById('editQApplies').value = q.applies_to;
    document.getElementById('editQOrder').value   = q.sort_order;
    new bootstrap.Modal(document.getElementById('editModal')).show();
}
</script>
</body>
</html>
