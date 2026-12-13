<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once '../config/db.php';
require_once "../includes/session_timeout.php";

require_once __DIR__ . '/../includes/auth_guard.php';
require_once '../includes/status_badges.php';
requireStaffRole(['superadmin']);

// Kept because sidebar.php / admin_topbar.php may read this
$admin_name = $_SESSION['admin_name'] ?? '';

$total           = (int)$pdo->query("SELECT COUNT(*) FROM requests")->fetchColumn();
$pending         = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status = 'Submitted'")->fetchColumn();
$processing      = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status = 'Being Processed'")->fetchColumn();
$ready           = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status = 'Ready for Pickup'")->fetchColumn();
$claimed         = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status = 'Claimed'")->fetchColumn();
$pending_payment = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE payment_status = 'Payment Submitted'")->fetchColumn();
$total_students  = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();

$overdue_count = (int)$pdo->query("
    SELECT COUNT(*) FROM requests
    WHERE request_status IN ('Submitted', 'Being Processed')
      AND tentative_release_date IS NOT NULL
      AND tentative_release_date < CURDATE()
")->fetchColumn();

$recent = $pdo->query("
    SELECT r.*, u.first_name, u.last_name,
           GROUP_CONCAT(d.document_name SEPARATOR ', ') as documents
    FROM requests r
    LEFT JOIN users u ON r.user_id = u.id
    LEFT JOIN request_items ri ON r.id = ri.request_id
    LEFT JOIN documents d ON ri.document_id = d.id
    GROUP BY r.id
    ORDER BY r.date_filed DESC
    LIMIT 5
")->fetchAll();

$logs = $pdo->query("SELECT * FROM system_logs ORDER BY created_at DESC LIMIT 5")->fetchAll();

// Consolidated Analytics & Reports (merged from reports.php)
$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to   = $_GET['date_to']   ?? date('Y-m-d');

$by_status_stmt = $pdo->prepare("SELECT request_status, COUNT(*) as count FROM requests WHERE DATE(date_filed) BETWEEN ? AND ? GROUP BY request_status");
$by_status_stmt->execute([$date_from, $date_to]);
$by_status = $by_status_stmt->fetchAll();

$top_docs_stmt = $pdo->prepare("
    SELECT d.document_name, COUNT(ri.id) as count
    FROM request_items ri
    JOIN documents d ON ri.document_id = d.id
    JOIN requests r ON ri.request_id = r.id
    WHERE DATE(r.date_filed) BETWEEN ? AND ?
    GROUP BY d.document_name
    ORDER BY count DESC
    LIMIT 6
");
$top_docs_stmt->execute([$date_from, $date_to]);
$top_docs = $top_docs_stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin Dashboard | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        .two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 1.25rem; }
        @media (max-width: 47.99em) { .two-col { grid-template-columns: 1fr; } }
    </style>
</head>
<body>

<?php $current_page = 'dashboard'; include 'sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-tachometer-alt me-2" style="color:var(--pup-maroon);"></i>Super Admin Dashboard</div>
        <?php $account_href = 'account_settings.php'; include __DIR__ . '/../includes/admin_topbar.php'; ?>
    </div>

    <div class="page-content">

        <div class="summary-grid">
            <div class="summary-card card-red">
                <div class="card-icon"><i class="fas fa-file-alt"></i></div>
                <div><div class="card-num"><?= $total ?></div><div class="card-label">Total Requests</div></div>
            </div>
            <div class="summary-card card-gold">
                <div class="card-icon"><i class="fas fa-clock"></i></div>
                <div><div class="card-num"><?= $pending ?></div><div class="card-label">Pending</div></div>
            </div>
            <div class="summary-card card-red">
                <div class="card-icon"><i class="fas fa-spinner"></i></div>
                <div><div class="card-num"><?= $processing ?></div><div class="card-label">Processing</div></div>
            </div>
            <div class="summary-card card-green">
                <div class="card-icon"><i class="fas fa-check-circle"></i></div>
                <div><div class="card-num"><?= $ready ?></div><div class="card-label">Ready for Pickup</div></div>
            </div>
        </div>

        <div class="summary-grid">
            <div class="summary-card card-neutral">
                <div class="card-icon"><i class="fas fa-box"></i></div>
                <div><div class="card-num"><?= $claimed ?></div><div class="card-label">Claimed</div></div>
            </div>
            <div class="summary-card card-gold">
                <div class="card-icon"><i class="fas fa-hourglass-half"></i></div>
                <div><div class="card-num"><?= $pending_payment ?></div><div class="card-label">Payment Submitted</div></div>
            </div>
            <div class="summary-card card-red">
                <div class="card-icon"><i class="fas fa-user-graduate"></i></div>
                <div><div class="card-num"><?= $total_students ?></div><div class="card-label">Registered Students</div></div>
            </div>
            <div class="summary-card <?= $overdue_count > 0 ? 'card-danger' : 'card-green' ?>">
                <div class="card-icon"><i class="fas <?= $overdue_count > 0 ? 'fa-exclamation-triangle' : 'fa-check' ?>"></i></div>
                <div><div class="card-num"><?= $overdue_count ?></div><div class="card-label">Overdue Target Date</div></div>
            </div>
        </div>

        <div class="summary-grid" style="margin-bottom:1rem;">
            <a href="students.php" style="text-decoration:none; grid-column: span 1;">
                <div class="summary-card card-red" style="cursor:pointer;">
                    <div class="card-icon"><i class="fas fa-users"></i></div>
                    <div><div style="font-size:0.8125rem; font-weight:700; color:var(--text);">Manage Students</div><div class="card-label">Verify &amp; view accounts</div></div>
                    <i class="fas fa-arrow-right card-arrow"></i>
                </div>
            </a>
            <a href="manage_requests.php" style="text-decoration:none; grid-column: span 1;">
                <div class="summary-card card-gold" style="cursor:pointer;">
                    <div class="card-icon"><i class="fas fa-file-alt"></i></div>
                    <div><div style="font-size:0.8125rem; font-weight:700; color:var(--text);">Manage Requests</div><div class="card-label">View &amp; update all requests</div></div>
                    <i class="fas fa-arrow-right card-arrow"></i>
                </div>
            </a>
            <a href="system_logs.php" style="text-decoration:none; grid-column: span 1;">
                <div class="summary-card card-neutral" style="cursor:pointer;">
                    <div class="card-icon"><i class="fas fa-history"></i></div>
                    <div><div style="font-size:0.8125rem; font-weight:700; color:var(--text);">System Logs</div><div class="card-label">Full audit trail</div></div>
                    <i class="fas fa-arrow-right card-arrow"></i>
                </div>
            </a>
            <a href="export.php" style="text-decoration:none; grid-column: span 1;">
                <div class="summary-card card-green" style="cursor:pointer;">
                    <div class="card-icon"><i class="fas fa-file-export"></i></div>
                    <div><div style="font-size:0.8125rem; font-weight:700; color:var(--text);">Export Data</div><div class="card-label">Download Excel &amp; PDF</div></div>
                    <i class="fas fa-arrow-right card-arrow"></i>
                </div>
            </a>
        </div>

        <?php if ($overdue_count > 0): ?>
            <div class="alert alert-danger d-flex align-items-center mb-3 py-2 px-3" role="alert" style="font-size:0.75rem;">
                <i class="fas fa-exclamation-circle me-2 fs-5"></i>
                <div class="flex-grow-1">
                    <strong>SLA Alert:</strong> There are <strong><?= $overdue_count ?></strong> active requests exceeding their target release date.
                </div>
                <a href="manage_requests.php?status=Pending" class="btn btn-sm btn-outline-danger ms-2" style="font-size:0.6875rem;">Review Requests</a>
            </div>
        <?php endif; ?>

        <!-- Consolidated Reports & Export Section -->
        <div class="section-card mb-3">
            <div class="section-header">
                <span><i class="fas fa-chart-bar me-2" style="color:var(--pup-maroon);"></i>Reports &amp; Analytics</span>
                <form method="GET" class="d-flex gap-2 flex-wrap align-items-center">
                    <input type="date" name="date_from" class="form-control form-control-sm" style="width:auto;" value="<?= htmlspecialchars($date_from) ?>">
                    <span class="small text-muted">to</span>
                    <input type="date" name="date_to" class="form-control form-control-sm" style="width:auto;" value="<?= htmlspecialchars($date_to) ?>">
                    <button type="submit" class="btn btn-pup btn-sm">Apply</button>
                    <a href="export.php" class="btn btn-outline-success btn-sm"><i class="fas fa-file-export me-1"></i>Export Report Data</a>
                </form>
            </div>
            <div class="section-body">
                <div class="settings-grid-2">
                    <div>
                        <div class="small fw-semibold text-muted mb-2">Requests by Status</div>
                        <canvas id="saStatusChart" height="190"></canvas>
                    </div>
                    <div>
                        <div class="small fw-semibold text-muted mb-2">Top Requested Documents</div>
                        <canvas id="saTopDocsChart" height="190"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="two-col">
            <div class="section-card">
                <div class="section-header">
                    <span><i class="fas fa-history me-2" style="color:var(--pup-maroon);"></i>Recent Requests</span>
                    <a href="manage_requests.php" class="btn-sm-action btn-manage">View All</a>
                </div>
                <div style="overflow-x:auto;">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Control No.</th>
                                <th>Student</th>
                                <th>Payment</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recent)): ?>
                                <tr><td colspan="4" style="text-align:center; color:var(--text-muted); padding:1.25rem;">No requests yet.</td></tr>
                            <?php else: ?>
                            <?php foreach ($recent as $r):
                                $student_name = ($r['last_name'] !== null)
                                    ? $r['last_name'] . ', ' . $r['first_name']
                                    : 'Unknown student';
                            ?>
                            <tr>
                                <td><strong style="font-size:0.75rem;"><?= htmlspecialchars($r['control_number']) ?></strong></td>
                                <td><?= htmlspecialchars($student_name) ?></td>
                                <td>
                                    <?= render_payment_badge($r['payment_status']) ?>
                                    <?php if ($r['bank_slip_path']==='walkin'): ?> <span class="walkin-badge">WI</span><?php endif; ?>
                                </td>
                                <td>
                                    <?= render_request_status_badge($r['request_status']) ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="section-card">
                <div class="section-header">
                    <span><i class="fas fa-history me-2" style="color:var(--pup-maroon);"></i>Recent System Logs</span>
                    <a href="system_logs.php" class="btn-sm-action btn-manage">View All</a>
                </div>
                <div style="overflow-x:auto;">
                    <table class="data-table">
                        <thead>
                            <tr><th>Action</th><th>By</th><th>Date</th></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($logs)): ?>
                                <tr><td colspan="3" style="text-align:center; color:var(--text-muted); padding:1.25rem;">No logs yet.</td></tr>
                            <?php else: ?>
                            <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?= htmlspecialchars($log['action']) ?></td>
                                <td><?= htmlspecialchars($log['performed_by']) ?></td>
                                <td style="font-size:0.6875rem; color:var(--text-muted);"><?= date('m/d/Y h:i A', strtotime($log['created_at'])) ?></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>

    <div class="footer-admin">
        &copy; <?= date('Y') ?> Polytechnic University of the Philippines &ndash; Bi&ntilde;an Campus | PUP e-DocuServe Super Admin
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function() {
    const statusData = <?= json_encode($by_status) ?>;
    const docsData   = <?= json_encode($top_docs) ?>;
    if (document.getElementById('saStatusChart') && window.Chart) {
        new Chart(document.getElementById('saStatusChart'), {
            type: 'doughnut',
            data: {
                labels: statusData.map(r => r.request_status),
                datasets: [{ data: statusData.map(r => parseInt(r.count, 10)), backgroundColor: ['#6B625D','#6D1A1A','#2E7D32','#2B2523','#B3261E'] }]
            },
            options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
        });
    }
    if (document.getElementById('saTopDocsChart') && window.Chart) {
        new Chart(document.getElementById('saTopDocsChart'), {
            type: 'bar',
            data: {
                labels: docsData.map(r => r.document_name.length > 26 ? r.document_name.slice(0, 26) + '…' : r.document_name),
                datasets: [{ label: 'Requests', data: docsData.map(r => parseInt(r.count, 10)), backgroundColor: '#6D1A1A' }]
            },
            options: { indexAxis: 'y', responsive: true, plugins: { legend: { display: false } } }
        });
    }
})();
</script>
</body>
</html>
