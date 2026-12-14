<?php
session_start();
require_once '../config/db.php';
require_once "../includes/session_timeout.php";

require_once __DIR__ . '/../includes/auth_guard.php';
requireStaffRole(['superadmin']);

$admin_name = $_SESSION['admin_name'];
$search     = trim($_GET['search'] ?? '');
$params     = [];
$where      = '';

if (!empty($search)) {
    $where    = "WHERE action LIKE ? OR performed_by LIKE ? OR target LIKE ?";
    $s        = "%$search%";
    $params   = [$s, $s, $s];
}

$stmt = $pdo->prepare("SELECT * FROM system_logs $where ORDER BY created_at DESC LIMIT 200");
$stmt->execute($params);
$logs = $stmt->fetchAll();

$current_page = 'logs';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>System Logs | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">

</head>
<body class="app-shell">

<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-history me-2" style="color:var(--pup-maroon);"></i>System Logs</div>
        <?php $account_href = 'account_settings.php'; include __DIR__ . '/../includes/admin_topbar.php'; ?>
    </div>

    <div class="page-content">
        <div class="section-card">
            <div class="section-header">
                <span>Activity Logs <span style="font-weight:400; font-size:0.75rem; color:#888;">(last 200 entries)</span></span>
                <form method="GET">
                    <div class="search-box">
                        <input type="text" name="search" placeholder="Search action, user, target..." value="<?= htmlspecialchars($search) ?>">
                        <button type="submit"><i class="fas fa-search"></i></button>
                    </div>
                </form>
            </div>
            <div style="overflow-x:auto;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Action</th>
                            <th>Performed By</th>
                            <th>Role</th>
                            <th>Target</th>
                            <th>Date & Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($logs)): ?>
                            <tr><td colspan="6" style="text-align:center; color:#aaa; padding:30px;">No logs found.</td></tr>
                        <?php else: ?>
                        <?php foreach ($logs as $i => $log):
                            $cleanAction = preg_replace('/\s*\([^)]*->[^)]*\)/', '', $log['action'] ?? '');
                            $cleanTarget = preg_replace('/\b(?:Admin|User|Request)\s+ID\s+\d+\b/i', 'Account', $log['target'] ?? '-');
                        ?>
                        <tr>
                            <td style="color:#aaa;"><?= $i + 1 ?></td>
                            <td><?= htmlspecialchars($cleanAction) ?></td>
                            <td>
                                <strong><?= htmlspecialchars($log['performed_by']) ?></strong>
                            </td>
                            <td>
                                <?php if (!empty($log['performed_by_role'])): ?>
                                    <?php if ($log['performed_by_role'] === 'superadmin'): ?>
                                        <span class="badge" style="background:var(--pup-maroon); font-size:10px;">Super Admin</span>
                                    <?php elseif ($log['performed_by_role'] === 'cashier'): ?>
                                        <span class="badge" style="background:var(--pup-gold); color:var(--text); font-size:10px;">Cashier</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger" style="font-size:10px;">Admin</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span style="color:#ccc; font-size:0.6875rem;">—</span>
                                <?php endif; ?>
                            </td>
                            <td style="color:#888;"><?= htmlspecialchars($cleanTarget) ?></td>
                            <td style="color:#888; font-size:0.75rem; white-space:nowrap;"><?= date('m/d/Y h:i A', strtotime($log['created_at'])) ?></td>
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
</body>
</html>
