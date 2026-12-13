<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once '../config/db.php';
require_once "../includes/session_timeout.php";

require_once __DIR__ . '/../includes/auth_guard.php';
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
        :root { --pup-red: #6D1A1A; --sa-color: #6D1A1A; }
        body { background: #f0f0f0; font-family: 'Segoe UI', sans-serif; font-size: 13px; margin: 0; }

        .sidebar { position: fixed; top: 0; left: 0; width: 230px; height: 100vh; background: #0d0d0d; color: white; display: flex; flex-direction: column; z-index: 100; overflow-y: auto; }
        .sidebar-brand { padding: 16px 16px 12px; border-bottom: 1px solid #222; display: flex; align-items: center; gap: 10px; }
        .sidebar-brand img { height: 36px; }
        .sidebar-brand-text { font-size: 12px; font-weight: 700; line-height: 1.3; color: white; }
        .sidebar-brand-text span { display: block; font-size: 10px; font-weight: 400; opacity: 0.7; }
        .sidebar-role { padding: 10px 16px; background: var(--sa-color); font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }
        .sidebar-nav { flex: 1; padding: 10px 0; }
        .sidebar-nav a { display: flex; align-items: center; gap: 10px; padding: 9px 16px; color: #bbb; text-decoration: none; font-size: 12px; transition: all 0.2s; }
        .sidebar-nav a:hover { background: #1a1a1a; color: white; }
        .sidebar-nav a.active { background: var(--sa-color); color: white; }
        .sidebar-nav a i { width: 16px; text-align: center; font-size: 12px; }
        .sidebar-nav .nav-section { padding: 10px 16px 4px; font-size: 10px; color: #555; text-transform: uppercase; letter-spacing: 1px; }
        .sidebar-footer { padding: 12px 16px; border-top: 1px solid #222; font-size: 12px; color: #777; }
        .sidebar-footer a { color: #f66; text-decoration: none; font-size: 12px; }

        .main-content { margin-left: 230px; min-height: 100vh; display: flex; flex-direction: column; }
        .topbar { background: white; border-bottom: 1px solid #ddd; padding: 10px 24px; display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; z-index: 99; }
        .topbar-title { font-size: 15px; font-weight: 700; color: #333; }
        .topbar-user { font-size: 12px; color: #666; }
        .topbar-user strong { color: var(--sa-color); }
        .page-content { padding: 24px; flex: 1; }

        .summary-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 16px; }
        .summary-card { background: white; border-radius: 8px; padding: 16px 18px; border-left: 4px solid #ddd; box-shadow: 0 1px 4px rgba(0,0,0,0.06); display: flex; align-items: center; gap: 14px; }
        .summary-card .card-icon { width: 42px; height: 42px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 17px; color: white; flex-shrink: 0; }
        .summary-card .card-num { font-size: 22px; font-weight: 700; color: #333; line-height: 1; }
        .summary-card .card-label { font-size: 11px; color: #888; margin-top: 3px; }

        .card-red { border-left-color: var(--pup-red); } .card-red .card-icon { background: var(--pup-red); }
        .card-orange { border-left-color: #e67e22; } .card-orange .card-icon { background: #e67e22; }
        .card-blue { border-left-color: #3498db; } .card-blue .card-icon { background: #3498db; }
        .card-green { border-left-color: #27ae60; } .card-green .card-icon { background: #27ae60; }
        .card-dark { border-left-color: #555; } .card-dark .card-icon { background: #555; }
        .card-yellow { border-left-color: #f39c12; } .card-yellow .card-icon { background: #f39c12; }
        .card-purple { border-left-color: #8e44ad; } .card-purple .card-icon { background: #8e44ad; }
        .card-teal { border-left-color: #16a085; } .card-teal .card-icon { background: #16a085; }
        .card-navy { border-left-color: var(--sa-color); } .card-navy .card-icon { background: var(--sa-color); }
        .card-gray { border-left-color: #95a5a6; } .card-gray .card-icon { background: #95a5a6; }
        .card-pink { border-left-color: #e91e63; } .card-pink .card-icon { background: #e91e63; }

        .section-card { background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 1px 4px rgba(0,0,0,0.06); margin-bottom: 20px; }
        .section-header { background: #f5f5f5; padding: 12px 18px; font-weight: 700; font-size: 13px; color: #333; border-bottom: 1px solid #eee; display: flex; justify-content: space-between; align-items: center; }
        .data-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .data-table th { padding: 9px 14px; font-weight: 600; color: #555; border-bottom: 1px solid #eee; font-size: 12px; background: #f8f8f8; }
        .data-table td { padding: 9px 14px; border-bottom: 1px solid #f0f0f0; vertical-align: middle; }
        .data-table tbody tr:last-child td { border-bottom: none; }
        .data-table tbody tr:hover { background: #fafafa; }

        .btn-sm-action { padding: 4px 10px; border-radius: 4px; font-size: 11px; border: none; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; transition: all 0.2s; }
        .btn-manage { background: var(--pup-red); color: white; }
        .btn-manage:hover { background: #8B2020; color: white; }
        .walkin-badge { background: #f39c12; color: white; padding: 2px 7px; border-radius: 10px; font-size: 10px; font-weight: 600; }

        .two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }

        .footer-admin { background: white; border-top: 1px solid #eee; padding: 12px 24px; text-align: center; font-size: 12px; color: #aaa; }
    </style>
</head>
<body>

<?php $current_page = 'dashboard'; include 'sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-tachometer-alt me-2" style="color:var(--sa-color);"></i>Super Admin Dashboard</div>
        <?php $account_href = 'account_settings.php'; include __DIR__ . '/../includes/admin_topbar.php'; ?>
    </div>

    <div class="page-content">

        <div class="summary-grid">
            <div class="summary-card card-red">
                <div class="card-icon"><i class="fas fa-file-alt"></i></div>
                <div><div class="card-num"><?= $total ?></div><div class="card-label">Total Requests</div></div>
            </div>
            <div class="summary-card card-orange">
                <div class="card-icon"><i class="fas fa-clock"></i></div>
                <div><div class="card-num"><?= $pending ?></div><div class="card-label">Pending</div></div>
            </div>
            <div class="summary-card card-blue">
                <div class="card-icon"><i class="fas fa-spinner"></i></div>
                <div><div class="card-num"><?= $processing ?></div><div class="card-label">Processing</div></div>
            </div>
            <div class="summary-card card-green">
                <div class="card-icon"><i class="fas fa-check-circle"></i></div>
                <div><div class="card-num"><?= $ready ?></div><div class="card-label">Ready for Pickup</div></div>
            </div>
        </div>

        <div class="summary-grid">
            <div class="summary-card card-dark">
                <div class="card-icon"><i class="fas fa-box"></i></div>
                <div><div class="card-num"><?= $claimed ?></div><div class="card-label">Claimed</div></div>
            </div>
            <div class="summary-card card-purple">
                <div class="card-icon"><i class="fas fa-hourglass-half"></i></div>
                <div><div class="card-num"><?= $pending_payment ?></div><div class="card-label">Payment Submitted</div></div>
            </div>
            <div class="summary-card card-navy">
                <div class="card-icon"><i class="fas fa-user-graduate"></i></div>
                <div><div class="card-num"><?= $total_students ?></div><div class="card-label">Registered Students</div></div>
            </div>
            <div class="summary-card" style="border-left-color: <?= $overdue_count > 0 ? '#c0392b' : '#27ae60' ?>;">
                <div class="card-icon" style="background: <?= $overdue_count > 0 ? '#c0392b' : '#27ae60' ?>;"><i class="fas <?= $overdue_count > 0 ? 'fa-exclamation-triangle' : 'fa-check' ?>"></i></div>
                <div><div class="card-num"><?= $overdue_count ?></div><div class="card-label">Overdue Target Date</div></div>
            </div>
        </div>

        <div class="summary-grid" style="margin-bottom:16px;">
            <a href="students.php" style="text-decoration:none; grid-column: span 1;">
                <div class="summary-card" style="border-left-color:#6D1A1A; cursor:pointer; transition: box-shadow 0.2s;" onmouseover="this.style.boxShadow='0 4px 12px rgba(0,0,0,0.12)'" onmouseout="this.style.boxShadow=''">
                    <div class="card-icon" style="background:#6D1A1A;"><i class="fas fa-users"></i></div>
                    <div><div style="font-size:13px; font-weight:700; color:#333;">Manage Students</div><div class="card-label">Verify &amp; view accounts</div></div>
                    <i class="fas fa-arrow-right ms-auto" style="color:#6D1A1A; font-size:14px;"></i>
                </div>
            </a>
            <a href="manage_requests.php" style="text-decoration:none; grid-column: span 1;">
                <div class="summary-card" style="border-left-color:#e67e22; cursor:pointer; transition: box-shadow 0.2s;" onmouseover="this.style.boxShadow='0 4px 12px rgba(0,0,0,0.12)'" onmouseout="this.style.boxShadow=''">
                    <div class="card-icon" style="background:#e67e22;"><i class="fas fa-file-alt"></i></div>
                    <div><div style="font-size:13px; font-weight:700; color:#333;">Manage Requests</div><div class="card-label">View &amp; update all requests</div></div>
                    <i class="fas fa-arrow-right ms-auto" style="color:#e67e22; font-size:14px;"></i>
                </div>
            </a>
            <a href="system_logs.php" style="text-decoration:none; grid-column: span 1;">
                <div class="summary-card" style="border-left-color:#555; cursor:pointer; transition: box-shadow 0.2s;" onmouseover="this.style.boxShadow='0 4px 12px rgba(0,0,0,0.12)'" onmouseout="this.style.boxShadow=''">
                    <div class="card-icon" style="background:#555;"><i class="fas fa-history"></i></div>
                    <div><div style="font-size:13px; font-weight:700; color:#333;">System Logs</div><div class="card-label">Full audit trail</div></div>
                    <i class="fas fa-arrow-right ms-auto" style="color:#555; font-size:14px;"></i>
                </div>
            </a>
            <a href="export.php" style="text-decoration:none; grid-column: span 1;">
                <div class="summary-card" style="border-left-color:#27ae60; cursor:pointer; transition: box-shadow 0.2s;" onmouseover="this.style.boxShadow='0 4px 12px rgba(0,0,0,0.12)'" onmouseout="this.style.boxShadow=''">
                    <div class="card-icon" style="background:#27ae60;"><i class="fas fa-file-export"></i></div>
                    <div><div style="font-size:13px; font-weight:700; color:#333;">Export Data</div><div class="card-label">Download Excel &amp; PDF</div></div>
                    <i class="fas fa-arrow-right ms-auto" style="color:#27ae60; font-size:14px;"></i>
                </div>
            </a>
        </div>

        <?php if ($overdue_count > 0): ?>
            <div class="alert alert-danger d-flex align-items-center mb-3 py-2 px-3" role="alert" style="font-size:12px;">
                <i class="fas fa-exclamation-circle me-2 fs-5"></i>
                <div class="flex-grow-1">
                    <strong>SLA Alert:</strong> There are <strong><?= $overdue_count ?></strong> active requests exceeding their target release date.
                </div>
                <a href="manage_requests.php?status=Pending" class="btn btn-sm btn-outline-danger ms-2" style="font-size:11px;">Review Requests</a>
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
                    <span><i class="fas fa-history me-2" style="color:var(--pup-red);"></i>Recent Requests</span>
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
                                <tr><td colspan="4" style="text-align:center; color:#aaa; padding:20px;">No requests yet.</td></tr>
                            <?php else: ?>
                            <?php foreach ($recent as $r):
                                $student_name = ($r['last_name'] !== null)
                                    ? $r['last_name'] . ', ' . $r['first_name']
                                    : 'Unknown student';
                                $pmap = ['Awaiting Payment'=>['danger','✗'],'Payment Submitted'=>['__amber','<i class="fas fa-clock me-1"></i>'],'Payment Verified'=>['success','✔']];
                                $pb = $pmap[$r['payment_status']] ?? ['secondary','?'];
                                $smap = ['Being Processed'=>'primary','Ready for Pickup'=>'success','Claimed'=>'dark','Cancelled'=>'danger'];
                                $sc = $smap[$r['request_status']] ?? null;
                            ?>
                            <tr>
                                <td><strong style="font-size:12px;"><?= htmlspecialchars($r['control_number']) ?></strong></td>
                                <td><?= htmlspecialchars($student_name) ?></td>
                                <td>
                                    <?php if ($pb[0] === '__amber'): ?>
                                        <span class="badge" style="background:#e67e22;color:#fff;"><?= $pb[1] ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-<?= $pb[0] ?>"><?= $pb[1] ?></span>
                                    <?php endif; ?>
                                    <?php if ($r['bank_slip_path']==='walkin'): ?> <span class="walkin-badge">WI</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($r['request_status'] === 'Submitted'): ?>
                                        <span class="badge" style="background:#555;color:#fff;">Submitted</span>
                                    <?php elseif ($sc): ?>
                                        <span class="badge bg-<?= $sc ?>"><?= htmlspecialchars($r['request_status']) ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary"><?= htmlspecialchars($r['request_status']) ?></span>
                                    <?php endif; ?>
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
                    <span><i class="fas fa-history me-2" style="color:var(--sa-color);"></i>Recent System Logs</span>
                    <a href="system_logs.php" class="btn-sm-action" style="background:var(--sa-color); color:white;">View All</a>
                </div>
                <div style="overflow-x:auto;">
                    <table class="data-table">
                        <thead>
                            <tr><th>Action</th><th>By</th><th>Date</th></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($logs)): ?>
                                <tr><td colspan="3" style="text-align:center; color:#aaa; padding:20px;">No logs yet.</td></tr>
                            <?php else: ?>
                            <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?= htmlspecialchars($log['action']) ?></td>
                                <td><?= htmlspecialchars($log['performed_by']) ?></td>
                                <td style="font-size:11px; color:#888;"><?= date('m/d/Y h:i A', strtotime($log['created_at'])) ?></td>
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
        © <?= date('Y') ?> Polytechnic University of the Philippines – Biñan Campus | PUP e-DocuServe Super Admin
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
                datasets: [{ data: statusData.map(r => parseInt(r.count, 10)), backgroundColor: ['#64748B','#2563EB','#16A34A','#1E293B','#DC2626'] }]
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