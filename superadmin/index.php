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

$by_payment_method_stmt = $pdo->prepare("SELECT payment_method, COUNT(*) as count FROM requests WHERE DATE(date_filed) BETWEEN ? AND ? AND payment_method IS NOT NULL GROUP BY payment_method ORDER BY count DESC");
$by_payment_method_stmt->execute([$date_from, $date_to]);
$by_payment_method = $by_payment_method_stmt->fetchAll();

$by_purpose_stmt = $pdo->prepare("SELECT purpose, COUNT(*) as count FROM requests WHERE DATE(date_filed) BETWEEN ? AND ? AND purpose IS NOT NULL AND purpose != '' GROUP BY purpose ORDER BY count DESC LIMIT 8");
$by_purpose_stmt->execute([$date_from, $date_to]);
$by_purpose = $by_purpose_stmt->fetchAll();

// suggestedMax for bar chart y-axis
$top_docs_max = 0;
foreach ($top_docs as $row) { if ((int)$row['count'] > $top_docs_max) $top_docs_max = (int)$row['count']; }
$top_docs_suggested_max = $top_docs_max + 1;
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
</head>
<body class="app-shell">

<?php $current_page = 'dashboard'; include 'sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-tachometer-alt me-2" style="color:var(--pup-maroon);"></i>Super Admin Dashboard</div>
        <?php $account_href = 'account_settings.php'; include __DIR__ . '/../includes/admin_topbar.php'; ?>
    </div>

    <div class="page-content">

        <div class="summary-grid">
            <div class="summary-card stat-card-maroon">
                <div class="card-icon stat-icon-maroon icon-chip--solid"><i class="fas fa-file-alt"></i></div>
                <div><div class="card-num"><?= $total ?></div><div class="card-label">Total Requests</div></div>
            </div>
            <div class="summary-card stat-card-submitted">
                <div class="card-icon stat-icon-submitted icon-chip--solid"><i class="fas fa-clock"></i></div>
                <div><div class="card-num"><?= $pending ?></div><div class="card-label">Pending</div></div>
            </div>
            <div class="summary-card stat-card-processing">
                <div class="card-icon stat-icon-processing icon-chip--solid"><i class="fas fa-spinner"></i></div>
                <div><div class="card-num"><?= $processing ?></div><div class="card-label">Processing</div></div>
            </div>
            <div class="summary-card stat-card-ready">
                <div class="card-icon stat-icon-ready icon-chip--solid"><i class="fas fa-check-circle"></i></div>
                <div><div class="card-num"><?= $ready ?></div><div class="card-label">Ready for Pickup</div></div>
            </div>
        </div>

        <div class="summary-grid">
            <div class="summary-card stat-card-claimed">
                <div class="card-icon stat-icon-claimed icon-chip--solid"><i class="fas fa-box"></i></div>
                <div><div class="card-num"><?= $claimed ?></div><div class="card-label">Claimed</div></div>
            </div>
            <div class="summary-card stat-card-payment">
                <div class="card-icon stat-icon-payment icon-chip--solid"><i class="fas fa-hourglass-half"></i></div>
                <div><div class="card-num"><?= $pending_payment ?></div><div class="card-label">Payment Submitted</div></div>
            </div>
            <div class="summary-card stat-card-users">
                <div class="card-icon stat-icon-users icon-chip--solid"><i class="fas fa-user-graduate"></i></div>
                <div><div class="card-num"><?= $total_students ?></div><div class="card-label">Registered Students</div></div>
            </div>
            <div class="summary-card <?= $overdue_count > 0 ? 'stat-card-cancelled' : 'stat-card-claimed' ?>">
                <div class="card-icon <?= $overdue_count > 0 ? 'stat-icon-cancelled' : 'stat-icon-claimed' ?> icon-chip--solid"><i class="fas <?= $overdue_count > 0 ? 'fa-exclamation-triangle' : 'fa-check' ?>"></i></div>
                <div><div class="card-num"><?= $overdue_count ?></div><div class="card-label">Overdue Target Date</div></div>
            </div>
        </div>

        <div class="summary-grid" style="margin-bottom:1rem;">
            <a href="students.php" style="text-decoration:none; grid-column: span 1;">
                <div class="summary-card stat-card-users" style="cursor:pointer;">
                    <div class="card-icon stat-icon-users icon-chip--solid"><i class="fas fa-users"></i></div>
                    <div><div style="font-size:0.8125rem; font-weight:700; color:var(--text);">Manage Students</div><div class="card-label">Verify &amp; view accounts</div></div>
                    <i class="fas fa-arrow-right card-arrow"></i>
                </div>
            </a>
            <a href="manage_requests.php" style="text-decoration:none; grid-column: span 1;">
                <div class="summary-card stat-card-submitted" style="cursor:pointer;">
                    <div class="card-icon stat-icon-submitted icon-chip--solid"><i class="fas fa-file-alt"></i></div>
                    <div><div style="font-size:0.8125rem; font-weight:700; color:var(--text);">Manage Requests</div><div class="card-label">View &amp; update all requests</div></div>
                    <i class="fas fa-arrow-right card-arrow"></i>
                </div>
            </a>
            <a href="system_logs.php" style="text-decoration:none; grid-column: span 1;">
                <div class="summary-card stat-card-maroon" style="cursor:pointer;">
                    <div class="card-icon stat-icon-maroon icon-chip--solid"><i class="fas fa-history"></i></div>
                    <div><div style="font-size:0.8125rem; font-weight:700; color:var(--text);">System Logs</div><div class="card-label">Full audit trail</div></div>
                    <i class="fas fa-arrow-right card-arrow"></i>
                </div>
            </a>
            <a href="export.php" style="text-decoration:none; grid-column: span 1;">
                <div class="summary-card stat-card-ready" style="cursor:pointer;">
                    <div class="card-icon stat-icon-ready icon-chip--solid"><i class="fas fa-file-export"></i></div>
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
                    <a href="export.php?export=analytics&format=pdf&date_from=<?= urlencode($date_from) ?>&date_to=<?= urlencode($date_to) ?>" class="btn btn-outline-success btn-sm"><i class="fas fa-file-export me-1"></i>Export Report Data</a>
                </form>
            </div>
            <div class="section-body">
                <small class="text-muted d-block mb-3">Date range applies to charts</small>
                <div class="settings-grid-2">
                    <div>
                        <div class="small fw-semibold text-muted mb-2">Requests by Status</div>
                        <div style="display:flex; flex-direction:column; align-items:center; gap:0.75rem;">
                            <div style="height:220px; max-width:320px; width:100%; position:relative;">
                                <canvas id="saStatusChart" height="220"></canvas>
                            </div>
                            <div id="saStatusLegend" style="display:flex; flex-wrap:wrap; gap:0.4rem 1rem; justify-content:center; font-size:0.8125rem;"></div>
                        </div>
                    </div>
                    <div>
                        <div class="small fw-semibold text-muted mb-2">Top Requested Documents</div>
                        <canvas id="saTopDocsChart" height="190"></canvas>
                    </div>
                </div>
                <div class="settings-grid-2 mt-3">
                    <div>
                        <div class="small fw-semibold text-muted mb-2">Requests by Payment Method</div>
                        <canvas id="saPaymentMethodChart" height="150"></canvas>
                    </div>
                    <div>
                        <div class="small fw-semibold text-muted mb-2">Requests by Purpose</div>
                        <canvas id="saPurposeChart" height="150"></canvas>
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

    <?php include '../includes/footer_admin.php'; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function() {
    // Data injected from PHP
    const statusData        = <?= json_encode($by_status) ?>;
    const docsData          = <?= json_encode($top_docs) ?>;
    const paymentMethodData = <?= json_encode($by_payment_method) ?>;
    const purposeData       = <?= json_encode($by_purpose) ?>;
    const topDocsSuggestedMax = <?= (int)$top_docs_suggested_max ?>;

    // Status color map — values match CSS variables in theme.css:
    // --color-submitted:#64748B  --color-processing:#2563EB  --color-ready:#0D9488
    // --color-claimed:#2E7D32    --color-cancelled:#B3261E
    const statusColorMap = {
        'Submitted':        '#64748B',
        'Being Processed':  '#2563EB',
        'Ready for Pickup': '#0D9488',
        'Claimed':          '#2E7D32',
        'Cancelled':        '#B3261E'
    };

    // Donut chart — Requests by Status
    if (document.getElementById('saStatusChart') && window.Chart) {
        const labels = statusData.map(r => r.request_status);
        const counts = statusData.map(r => parseInt(r.count, 10));
        const colors = statusData.map(r => statusColorMap[r.request_status] || '#6D1A1A');

        new Chart(document.getElementById('saStatusChart'), {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{ data: counts, backgroundColor: colors }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                }
            }
        });

        // Custom HTML legend
        const legendEl = document.getElementById('saStatusLegend');
        if (legendEl) {
            labels.forEach(function(label, i) {
                const item = document.createElement('span');
                item.style.cssText = 'display:inline-flex;align-items:center;gap:0.3rem;';
                item.innerHTML =
                    '<span style="display:inline-block;width:0.65rem;height:0.65rem;border-radius:50%;background:' + colors[i] + ';flex-shrink:0;"></span>' +
                    '<span>' + label + '</span>' +
                    '<strong>(' + counts[i] + ')</strong>';
                legendEl.appendChild(item);
            });
        }
    }

    // Bar chart — Top Requested Documents
    // --pup-maroon: #6D1A1A
    if (document.getElementById('saTopDocsChart') && window.Chart) {
        new Chart(document.getElementById('saTopDocsChart'), {
            type: 'bar',
            data: {
                labels: docsData.map(r => r.document_name.length > 26 ? r.document_name.slice(0, 26) + '\u2026' : r.document_name),
                datasets: [{ label: 'Requests', data: docsData.map(r => parseInt(r.count, 10)), backgroundColor: '#6D1A1A' }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                plugins: { legend: { display: false } },
                scales: {
                    x: {
                        beginAtZero: true,
                        suggestedMax: topDocsSuggestedMax,
                        ticks: { stepSize: 1, precision: 0 }
                    }
                }
            }
        });
    }

    // Horizontal bar chart — Requests by Payment Method
    // Uses a muted palette since there's no semantic color per payment method
    if (document.getElementById('saPaymentMethodChart') && window.Chart) {
        const pmColors = ['#6D1A1A', '#2563EB', '#0D9488', '#D4A017', '#64748B'];
        const pmMax = paymentMethodData.reduce(function(m, r) { return Math.max(m, parseInt(r.count, 10)); }, 0) + 1;
        new Chart(document.getElementById('saPaymentMethodChart'), {
            type: 'bar',
            data: {
                labels: paymentMethodData.map(r => r.payment_method || 'Unknown'),
                datasets: [{
                    label: 'Requests',
                    data: paymentMethodData.map(r => parseInt(r.count, 10)),
                    backgroundColor: paymentMethodData.map(function(r, i) { return pmColors[i % pmColors.length]; })
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                plugins: { legend: { display: false } },
                scales: {
                    x: {
                        beginAtZero: true,
                        suggestedMax: pmMax,
                        ticks: { stepSize: 1, precision: 0 }
                    }
                }
            }
        });
    }

    // Horizontal bar chart — Requests by Purpose
    if (document.getElementById('saPurposeChart') && window.Chart) {
        const purposeMax = purposeData.reduce(function(m, r) { return Math.max(m, parseInt(r.count, 10)); }, 0) + 1;
        new Chart(document.getElementById('saPurposeChart'), {
            type: 'bar',
            data: {
                labels: purposeData.map(r => (r.purpose || 'Not specified').length > 30 ? (r.purpose || 'Not specified').slice(0, 30) + '\u2026' : (r.purpose || 'Not specified')),
                datasets: [{
                    label: 'Requests',
                    data: purposeData.map(r => parseInt(r.count, 10)),
                    backgroundColor: '#2563EB'
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                plugins: { legend: { display: false } },
                scales: {
                    x: {
                        beginAtZero: true,
                        suggestedMax: purposeMax,
                        ticks: { stepSize: 1, precision: 0 }
                    }
                }
            }
        });
    }
})();
</script>
</body>
</html>
