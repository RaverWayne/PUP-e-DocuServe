<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once '../config/db.php';
require_once "../includes/session_timeout.php";

require_once __DIR__ . '/../includes/auth_guard.php';
require_once '../includes/status_badges.php';
requireStaffRole(['admin']);

// Kept because sidebar.php / admin_topbar.php may read these
$admin_id   = $_SESSION['admin_id'];
$admin_name = $_SESSION['admin_name'] ?? '';

$total           = (int)$pdo->query("SELECT COUNT(*) FROM requests")->fetchColumn();
$pending         = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status = 'Submitted'")->fetchColumn();
$processing      = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status = 'Being Processed'")->fetchColumn();
$ready           = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status = 'Ready for Pickup'")->fetchColumn();
$claimed         = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status = 'Claimed'")->fetchColumn();
$pending_payment = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE payment_status = 'Payment Submitted'")->fetchColumn();

$overdue_count = (int)$pdo->query("
    SELECT COUNT(*) FROM requests
    WHERE request_status IN ('Submitted', 'Being Processed')
      AND tentative_release_date IS NOT NULL
      AND tentative_release_date < CURDATE()
")->fetchColumn();

$recent = $pdo->query("
    SELECT r.*, u.first_name, u.last_name, u.course,
           GROUP_CONCAT(d.document_name SEPARATOR ', ') as documents
    FROM requests r
    LEFT JOIN users u ON r.user_id = u.id
    LEFT JOIN request_items ri ON r.id = ri.request_id
    LEFT JOIN documents d ON ri.document_id = d.id
    GROUP BY r.id
    ORDER BY r.date_filed DESC
    LIMIT 5
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <style>
        :root { --pup-red: #6D1A1A; }
        /* Page-specific summary card color variants */
        .card-orange { border-left-color: var(--pup-gold); }
        .card-orange .card-icon { background: var(--pup-gold); }
        .card-blue { border-left-color: var(--pup-maroon); }
        .card-blue .card-icon { background: var(--pup-maroon); }
        .card-purple { border-left-color: var(--text-muted); }
        .card-purple .card-icon { background: var(--text-muted); }
        .card-dark { border-left-color: var(--text-muted); }
        .card-dark .card-icon { background: var(--text-muted); }
        .card-yellow { border-left-color: var(--pup-gold); }
        .card-yellow .card-icon { background: var(--pup-gold); }
        .card-teal { border-left-color: var(--text-muted); }
        .card-teal .card-icon { background: var(--text-muted); }
    </style>
</head>
<body class="app-shell">

<?php $current_page = 'dashboard'; include 'sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-tachometer-alt me-2" style="color:var(--pup-red);"></i>Dashboard</div>
        <?php $account_href = 'account_settings.php'; include __DIR__ . '/../includes/admin_topbar.php'; ?>
    </div>

    <div class="page-content">

        <div class="summary-grid" style="grid-template-columns: repeat(3, 1fr);">
            <div class="summary-card card-red">
                <div class="card-icon"><i class="fas fa-file-alt"></i></div>
                <div class="card-info">
                    <div class="card-num"><?= $total ?></div>
                    <div class="card-label">Total Requests</div>
                </div>
            </div>
            <div class="summary-card card-orange">
                <div class="card-icon"><i class="fas fa-clock"></i></div>
                <div class="card-info">
                    <div class="card-num"><?= $pending ?></div>
                    <div class="card-label">Pending</div>
                </div>
            </div>
            <div class="summary-card card-blue">
                <div class="card-icon"><i class="fas fa-spinner"></i></div>
                <div class="card-info">
                    <div class="card-num"><?= $processing ?></div>
                    <div class="card-label">Processing</div>
                </div>
            </div>
        </div>

        <div class="summary-grid" style="grid-template-columns: repeat(3, 1fr); margin-top: -8px;">
            <div class="summary-card card-green">
                <div class="card-icon"><i class="fas fa-check-circle"></i></div>
                <div class="card-info">
                    <div class="card-num"><?= $ready ?></div>
                    <div class="card-label">Ready for Pickup</div>
                </div>
            </div>
            <div class="summary-card card-dark">
                <div class="card-icon"><i class="fas fa-box"></i></div>
                <div class="card-info">
                    <div class="card-num"><?= $claimed ?></div>
                    <div class="card-label">Claimed</div>
                </div>
            </div>
            <div class="summary-card card-purple">
                <div class="card-icon"><i class="fas fa-hourglass-half"></i></div>
                <div class="card-info">
                    <div class="card-num"><?= $pending_payment ?></div>
                    <div class="card-label">Pending Verification</div>
                </div>
            </div>
        </div>

        <?php if ($overdue_count > 0): ?>
            <div class="alert alert-danger d-flex align-items-center mb-3 py-2 px-3" role="alert" style="font-size:12px;">
                <i class="fas fa-exclamation-circle me-2 fs-5"></i>
                <div class="flex-grow-1">
                    <strong>Attention Needed:</strong> There are <strong><?= $overdue_count ?></strong> active requests that have passed their tentative release date.
                </div>
                <a href="manage_requests.php?status=Pending" class="btn btn-sm btn-outline-danger ms-2" style="font-size:11px;">View Active Requests</a>
            </div>
        <?php endif; ?>

        <div class="section-card">
            <div class="section-header">
                <span><i class="fas fa-history me-2" style="color:var(--pup-red);"></i>Recent Requests</span>
                <a href="manage_requests.php" class="btn-sm-action btn-manage">View All</a>
            </div>
            <div style="overflow-x:auto;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Control Number</th>
                            <th>Student</th>
                            <th>Documents</th>
                            <th>Purpose</th>
                            <th>Payment</th>
                            <th>Status</th>
                            <th>Date Filed</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recent)): ?>
                            <tr><td colspan="8" style="text-align:center; color:#aaa; padding:30px;">No requests yet.</td></tr>
                        <?php else: ?>
                        <?php foreach ($recent as $r):
                            $student_name = ($r['last_name'] !== null)
                                ? $r['last_name'] . ', ' . $r['first_name']
                                : 'Unknown student';
                        ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($r['control_number']) ?></strong></td>
                            <td><?= htmlspecialchars($student_name) ?></td>
                            <td style="max-width:200px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                                <?= htmlspecialchars($r['documents'] ?? 'N/A') ?>
                            </td>
                            <td><?= htmlspecialchars($r['purpose'] ?? '') ?></td>
                            <td>
                                <?= render_payment_badge($r['payment_status']) ?>
                                <?php if ($r['bank_slip_path'] === 'walkin'): ?>
                                    <span class="walkin-badge">Walk-in</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= render_request_status_badge($r['request_status']) ?>
                            </td>
                            <td><?= date('m/d/Y', strtotime($r['date_filed'])) ?></td>
                            <td>
                                <a href="manage_requests.php?id=<?= (int)$r['id'] ?>" class="btn-sm-action btn-manage">
                                    <i class="fas fa-edit"></i> Manage
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <div class="footer-admin">
        © <?= date('Y') ?> Polytechnic University of the Philippines – Biñan Campus | PUP e-DocuServe Admin
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>