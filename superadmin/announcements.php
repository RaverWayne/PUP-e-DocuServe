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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $title   = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        if (empty($title) || empty($content)) {
            $error = "Title and content are required.";
        } else {
            $pdo->prepare("INSERT INTO announcements (title, content, created_by) VALUES (?, ?, ?)")
                ->execute([$title, $content, $admin_name]);
            $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role, target) VALUES (?, ?, ?, ?, ?)")
                ->execute(["Posted announcement: $title", $admin_name, $_SESSION['admin_id'], $_SESSION['admin_role'], $title]);
            $success = "Announcement posted successfully.";
        }
    }

    if ($action === 'toggle') {
        $id     = intval($_POST['ann_id']);
        $status = intval($_POST['new_status']);
        $pdo->prepare("UPDATE announcements SET is_active = ? WHERE id = ?")->execute([$status, $id]);
        $success = "Announcement status updated.";
    }

    if ($action === 'delete') {
        $id = intval($_POST['ann_id']);
        $pdo->prepare("DELETE FROM announcements WHERE id = ?")->execute([$id]);
        $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role, target) VALUES (?, ?, ?, ?, ?)")
            ->execute(["Deleted announcement ID $id", $admin_name, $_SESSION['admin_id'], $_SESSION['admin_role'], "Announcement ID $id"]);
        $success = "Announcement deleted.";
    }
}

$announcements = $pdo->query("SELECT * FROM announcements ORDER BY created_at DESC")->fetchAll();
$current_page  = 'announcements';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Announcements | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <style>
        .btn-disable { background: var(--status-danger); color: #fff; }
        .btn-enable  { background: var(--status-success); color: #fff; }
        .btn-delete  { background: var(--text-muted); color: #fff; }
        .btn-delete:hover { background: var(--text); color: #fff; }
        .ann-card { background: var(--surface-card); border: 1px solid var(--border); border-radius: var(--radius-card); padding: 1rem 1.25rem; margin-bottom: 0.875rem; border-left: 0.25rem solid var(--pup-maroon); }
        .ann-card.inactive { border-left-color: var(--border); opacity: 0.7; }
        .ann-title { font-size: 0.875rem; font-weight: 700; color: var(--text); margin-bottom: 0.375rem; }
        .ann-content { color: var(--text-muted); font-size: 0.8125rem; line-height: 1.6; margin-bottom: 0.625rem; }
        .ann-meta { font-size: 0.6875rem; color: var(--text-muted); display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap; }
    </style>
</head>
<body class="app-shell">

<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-bullhorn me-2" style="color:var(--pup-maroon);"></i>Announcements</div>
        <?php $account_href = 'account_settings.php'; include __DIR__ . '/../includes/admin_topbar.php'; ?>
    </div>

    <div class="page-content">

        <?php if ($success): ?>
            <div class="alert alert-success py-2 mb-3" style="font-size:13px;"><i class="fas fa-check-circle me-1"></i> <?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger py-2 mb-3" style="font-size:13px;"><i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="section-card">
            <div class="section-header">Post New Announcement</div>
            <div class="section-body">
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add">
                    <div class="mb-3">
                        <label class="form-label">Title <span style="color:var(--pup-maroon);">*</span></label>
                        <input type="text" name="title" class="form-control" placeholder="Announcement title" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Content <span style="color:var(--pup-maroon);">*</span></label>
                        <textarea name="content" class="form-control" rows="4" placeholder="Write the announcement content here..." required></textarea>
                    </div>
                    <div style="font-size:11px; color:#888; margin-bottom:12px;">
                        <i class="fas fa-info-circle me-1"></i> Active announcements will be visible to students on their dashboard.
                    </div>
                    <button type="submit" class="btn-add"><i class="fas fa-bullhorn me-2"></i>Post Announcement</button>
                </form>
            </div>
        </div>

        <div class="section-card">
            <div class="section-header">All Announcements (<?= count($announcements) ?>)</div>
            <div class="section-body">
                <?php if (empty($announcements)): ?>
                    <div style="text-align:center; color:#aaa; padding:30px;">No announcements yet.</div>
                <?php else: ?>
                <?php foreach ($announcements as $ann): ?>
                <div class="ann-card <?= !$ann['is_active'] ? 'inactive' : '' ?>">
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px;">
                        <div style="flex:1;">
                            <div class="ann-title">
                                <?= htmlspecialchars($ann['title']) ?>
                                <?php if ($ann['is_active']): ?>
                                    <span class="badge bg-success ms-2" style="font-size:10px;">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary ms-2" style="font-size:10px;">Hidden</span>
                                <?php endif; ?>
                            </div>
                            <div class="ann-content"><?= nl2br(htmlspecialchars($ann['content'])) ?></div>
                            <div class="ann-meta">
                                <span><i class="fas fa-user me-1"></i><?= htmlspecialchars($ann['created_by']) ?></span>
                                <span><i class="fas fa-clock me-1"></i><?= date('m/d/Y h:i A', strtotime($ann['created_at'])) ?></span>
                            </div>
                        </div>
                        <div style="display:flex; gap:5px; flex-shrink:0; margin-top:2px;">
                            <form method="POST" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="ann_id" value="<?= $ann['id'] ?>">
                                <input type="hidden" name="new_status" value="<?= $ann['is_active'] ? 0 : 1 ?>">
                                <button type="submit" class="btn-sm-action <?= $ann['is_active'] ? 'btn-disable' : 'btn-enable' ?>">
                                    <i class="fas fa-<?= $ann['is_active'] ? 'eye-slash' : 'eye' ?>"></i>
                                    <?= $ann['is_active'] ? 'Hide' : 'Show' ?>
                                </button>
                            </form>
                            <form method="POST" style="display:inline;" data-confirm="Delete this announcement?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="ann_id" value="<?= $ann['id'] ?>">
                                <button type="submit" class="btn-sm-action btn-delete">
                                    <i class="fas fa-trash"></i> Delete
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

    </div>

    <?php include '../includes/footer_admin.php'; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
