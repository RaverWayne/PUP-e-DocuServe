<?php
require_once '../config/db.php';
require_once '../includes/session_timeout.php';
require_once '../includes/auth_guard.php';
requireStaffRole(['cashier']);

$cashier_name = $_SESSION['admin_name'] ?? 'Cashier';

$awaitingCount = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status != 'Cancelled' AND payment_status = 'Awaiting Payment'")->fetchColumn();
$reviewCount   = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status != 'Cancelled' AND payment_status = 'Payment Submitted' AND cashier_verified_at IS NULL")->fetchColumn();
$verifiedToday = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE DATE(cashier_verified_at) = CURDATE()")->fetchColumn();
$totalVerified = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE cashier_verified_at IS NOT NULL")->fetchColumn();

$queue = $pdo->query("
    SELECT r.id, r.control_number, r.payment_method, r.payment_reference, r.total_amount, r.payment_status, r.date_filed,
           u.first_name, u.last_name, u.student_number
    FROM requests r
    JOIN users u ON r.user_id = u.id
    WHERE r.request_status != 'Cancelled'
      AND r.cashier_verified_at IS NULL
      AND r.payment_status IN ('Payment Submitted', 'Awaiting Payment')
    ORDER BY (r.payment_status = 'Payment Submitted') DESC, r.date_filed ASC
    LIMIT 10
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cashier Dashboard | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
</head>
<body class="app-shell">

<?php $current_page = 'dashboard'; include __DIR__ . '/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="page-title">
            <button type="button" class="sidebar-toggle me-2" onclick="document.getElementById('staffSidebar').classList.toggle('open')"><i class="fas fa-bars"></i></button>
            <i class="fas fa-cash-register" style="color:var(--pup-maroon);"></i> Cashier Dashboard
        </div>
        <?php $account_href = 'account_settings.php'; include __DIR__ . '/../includes/admin_topbar.php'; ?>
    </div>

    <div class="page-content">
        <div class="stats-grid">
            <div class="stat-card stat-card-payment">
                <div class="stat-icon stat-icon-payment icon-chip--solid"><i class="fas fa-hourglass-half"></i></div>
                <div>
                    <div style="font-size:1.5rem;font-weight:700;"><?= $reviewCount ?></div>
                    <div style="font-size:0.78rem;color:var(--text-muted);">For Cashier Review</div>
                </div>
            </div>
            <div class="stat-card stat-card-submitted">
                <div class="stat-icon stat-icon-submitted icon-chip--solid"><i class="fas fa-clock"></i></div>
                <div>
                    <div style="font-size:1.5rem;font-weight:700;"><?= $awaitingCount ?></div>
                    <div style="font-size:0.78rem;color:var(--text-muted);">Awaiting Payment</div>
                </div>
            </div>
            <div class="stat-card stat-card-ready">
                <div class="stat-icon stat-icon-ready icon-chip--solid"><i class="fas fa-check-circle"></i></div>
                <div>
                    <div style="font-size:1.5rem;font-weight:700;"><?= $verifiedToday ?></div>
                    <div style="font-size:0.78rem;color:var(--text-muted);">Verified Today</div>
                </div>
            </div>
            <div class="stat-card stat-card-claimed">
                <div class="stat-icon stat-icon-claimed icon-chip--solid"><i class="fas fa-receipt"></i></div>
                <div>
                    <div style="font-size:1.5rem;font-weight:700;"><?= $totalVerified ?></div>
                    <div style="font-size:0.78rem;color:var(--text-muted);">Total Cashier Verified</div>
                </div>
            </div>
        </div>

        <div class="section-card">
            <div class="section-header">
                <span><i class="fas fa-list-check me-2" style="color:var(--pup-maroon);"></i>Payment Queue</span>
                <a href="manage_payments.php" class="btn btn-pup btn-sm">Open Full Queue <i class="fas fa-arrow-right"></i></a>
            </div>
            <div style="overflow-x:auto;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Control No.</th>
                            <th>Student</th>
                            <th>Method</th>
                            <th>Reference No.</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($queue)): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">No pending payments right now.</td></tr>
                        <?php else: foreach ($queue as $q): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($q['control_number']) ?></strong></td>
                            <td>
                                <?= htmlspecialchars($q['last_name'] . ', ' . $q['first_name']) ?>
                                <div class="text-muted" style="font-size:0.75rem;"><?= htmlspecialchars($q['student_number'] ?? 'Pre-2008 Alumni') ?></div>
                            </td>
                            <td><?= htmlspecialchars($q['payment_method']) ?></td>
                            <td><?= $q['payment_reference'] ? '<code>' . htmlspecialchars($q['payment_reference']) . '</code>' : '<span class="text-muted">—</span>' ?></td>
                            <td>&#8369; <?= number_format((float)$q['total_amount'], 2) ?></td>
                            <td>
                                <?php if ($q['payment_status'] === 'Payment Submitted'): ?>
                                    <span class="badge bg-warning text-dark">For Review</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Awaiting</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="manage_payments.php?search=<?= urlencode($q['control_number']) ?>" class="btn-icon btn-icon-primary" title="Review Payment">
                                    <i class="fas fa-magnifying-glass"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="footer-admin">
        © <?= date('Y') ?> Polytechnic University of the Philippines – Biñan Campus | PUP e-DocuServe Cashier
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/ui.js"></script>
</body>
</html>
