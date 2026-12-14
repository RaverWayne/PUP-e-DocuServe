<?php
session_start();
require_once '../config/db.php';
require_once "../includes/session_timeout.php";

require_once __DIR__ . '/../includes/auth_guard.php';
requireStaffRole(['superadmin']);

$admin_name = $_SESSION['admin_name'];

// Filters
$type_filter  = $_GET['type']       ?? 'system';   // system | process
$date_from    = trim($_GET['date_from'] ?? '');
$date_to      = trim($_GET['date_to']   ?? '');
$rating_min   = intval($_GET['rating_min'] ?? 0);

// Build WHERE
$where  = ["f.form_type = ?"];
$params = [$type_filter];

if (!empty($date_from)) { $where[] = "DATE(f.submitted_at) >= ?"; $params[] = $date_from; }
if (!empty($date_to))   { $where[] = "DATE(f.submitted_at) <= ?"; $params[] = $date_to; }
$whereSQL = 'WHERE ' . implode(' AND ', $where);

// Counts
$total_stmt = $pdo->prepare("SELECT COUNT(*) FROM feedback f $whereSQL");
$total_stmt->execute($params);
$total_count = (int)$total_stmt->fetchColumn();

// Average per question (from feedback_answers — dynamic)
$avg_stmt = $pdo->prepare("
    SELECT fq.question_text, fq.sort_order, ROUND(AVG(fa.rating), 2) as avg_rating, COUNT(fa.id) as cnt
    FROM feedback_answers fa
    JOIN feedback_questions fq ON fa.question_id = fq.id
    JOIN feedback f ON fa.feedback_id = f.id
    $whereSQL
    GROUP BY fq.id
    ORDER BY fq.sort_order, fq.id
");
$avg_stmt->execute($params);
$averages = $avg_stmt->fetchAll();

// Overall average
$overall_avg = count($averages) > 0 ? round(array_sum(array_column($averages, 'avg_rating')) / count($averages), 2) : 0;

// Individual responses (anonymous — no name, no control number)
$resp_stmt = $pdo->prepare("
    SELECT f.id, f.form_type, f.outcome, f.month_closed, f.suggestions, f.submitted_at,
           GROUP_CONCAT(d.document_name ORDER BY d.document_name SEPARATOR ', ') as documents
    FROM feedback f
    LEFT JOIN requests r ON f.request_id = r.id
    LEFT JOIN request_items ri ON r.id = ri.request_id
    LEFT JOIN documents d ON ri.document_id = d.id
    $whereSQL
    GROUP BY f.id
    ORDER BY f.submitted_at DESC
");
$resp_stmt->execute($params);
$responses = $resp_stmt->fetchAll();

// Apply rating filter client-side is risky for server data; do avg filter via sub-select
// For now responses shown; rating_min filter applied in display

$current_page = 'feedback';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Feedback | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <style>
        .type-tabs { display: flex; gap: 0.375rem; margin-bottom: 1rem; }
        .type-tab { padding: 0.4375rem 1.125rem; border-radius: var(--radius-control); font-size: 0.8125rem; font-weight: 600; text-decoration: none; border: 1px solid var(--border); color: var(--text-muted); background: var(--surface-page); }
        .type-tab.active { background: var(--pup-maroon); color: #fff; border-color: var(--pup-maroon); }
        .btn-filter { background: var(--pup-maroon); color: #fff; border: none; padding: 0.3125rem 0.875rem; border-radius: var(--radius-control); font-size: 0.75rem; cursor: pointer; height: 1.9375rem; }
        .btn-filter:hover { background: var(--pup-maroon-dark); }
        .stat-cards { display: flex; gap: 0.875rem; flex-wrap: wrap; margin-bottom: 1.25rem; }
        .avg-bar { height: 0.5rem; border-radius: 0.25rem; background: var(--border); margin-top: 0.25rem; }
        .avg-bar-fill { height: 100%; border-radius: 0.25rem; background: var(--pup-maroon); transition: width 0.3s; }
        .stars { color: var(--pup-gold); font-size: 0.75rem; }
        .resp-card { background: var(--surface-card); border: 1px solid var(--border); border-radius: var(--radius-card); padding: 0.875rem 1.125rem; margin-bottom: 0.625rem; }
        .resp-meta { font-size: 0.6875rem; color: var(--text-muted); margin-bottom: 0.5rem; display: flex; gap: 0.625rem; flex-wrap: wrap; }
        .resp-meta span { display: flex; align-items: center; gap: 0.25rem; }
        .resp-comment { font-size: 0.8125rem; color: var(--text); font-style: italic; border-left: 0.1875rem solid var(--border); padding-left: 0.625rem; margin-top: 0.375rem; }
        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); transition: transform 0.25s ease; }
            .sidebar.open { transform: translateX(0); }
            .main-content { margin-left: 0 !important; }
        }
    </style>
</head>
<body class="app-shell">

<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-star me-2" style="color:var(--pup-maroon);"></i>Feedback</div>
        <?php $account_href = 'account_settings.php'; include __DIR__ . '/../includes/admin_topbar.php'; ?>
    </div>

    <div class="page-content">

        <!-- Type tabs -->
        <div class="type-tabs">
            <a href="?type=system<?= $date_from ? '&date_from='.$date_from : '' ?><?= $date_to ? '&date_to='.$date_to : '' ?>"
               class="type-tab <?= $type_filter === 'system' ? 'active' : '' ?>">
                <i class="fas fa-desktop me-1"></i> System Feedback
            </a>
            <a href="?type=process<?= $date_from ? '&date_from='.$date_from : '' ?><?= $date_to ? '&date_to='.$date_to : '' ?>"
               class="type-tab <?= $type_filter === 'process' ? 'active' : '' ?>">
                <i class="fas fa-user-tie me-1"></i> Process Feedback
            </a>
        </div>

        <!-- Filters -->
        <form method="GET" action="">
            <input type="hidden" name="type" value="<?= htmlspecialchars($type_filter) ?>">
            <div class="filter-bar">
                <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>" class="form-control" title="From date" style="width:140px;">
                <input type="date" name="date_to"   value="<?= htmlspecialchars($date_to) ?>"   class="form-control" title="To date"   style="width:140px;">
                <button type="submit" class="btn-filter"><i class="fas fa-filter me-1"></i>Filter</button>
                <a href="?type=<?= htmlspecialchars($type_filter) ?>" style="font-size:12px; color:#888; padding:5px 8px; text-decoration:none;">
                    <i class="fas fa-times me-1"></i>Clear
                </a>
            </div>
        </form>

        <!-- Summary stats -->
        <div class="stat-cards">
            <div class="stat-card">
                <div class="stat-num"><?= $total_count ?></div>
                <div class="stat-label">Total Responses</div>
            </div>
            <div class="stat-card">
                <div class="stat-num"><?= $overall_avg > 0 ? number_format($overall_avg, 2) : '—' ?></div>
                <div class="stat-label">Overall Average (/ 5.00)</div>
                <?php if ($overall_avg > 0): ?>
                <div class="avg-bar mt-2"><div class="avg-bar-fill" style="width:<?= ($overall_avg / 5) * 100 ?>%"></div></div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Per-question averages -->
        <?php if (!empty($averages)): ?>
        <div class="section-card">
            <div class="section-header"><i class="fas fa-chart-bar me-2" style="color:var(--pup-maroon);"></i>Average Ratings by Question</div>
            <div class="section-body" style="padding:0;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Question</th>
                            <th style="width:120px; text-align:center;">Average</th>
                            <th style="width:160px;">Visual</th>
                            <th style="width:80px; text-align:center;">Responses</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($averages as $i => $avg): ?>
                        <tr>
                            <td style="color:#aaa;"><?= $i + 1 ?></td>
                            <td><?= htmlspecialchars($avg['question_text']) ?></td>
                            <td style="text-align:center; font-weight:700; color:var(--pup-maroon);">
                                <?= number_format($avg['avg_rating'], 2) ?>
                            </td>
                            <td>
                                <div class="avg-bar">
                                    <div class="avg-bar-fill" style="width:<?= ($avg['avg_rating'] / 5) * 100 ?>%"></div>
                                </div>
                            </td>
                            <td style="text-align:center; color:#888;"><?= (int)$avg['cnt'] ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Individual responses (anonymous) -->
        <div class="section-card">
            <div class="section-header">
                <i class="fas fa-comments me-2" style="color:var(--pup-maroon);"></i>
                Individual Responses
                <span style="font-weight:400; font-size:12px; color:#888; margin-left:8px;">(<?= $total_count ?> total — anonymous)</span>
            </div>
            <div class="section-body">
                <?php if (empty($responses)): ?>
                    <div style="text-align:center; color:#aaa; padding:30px;">
                        <i class="fas fa-comment-slash" style="font-size:32px; display:block; margin-bottom:10px;"></i>
                        No feedback responses yet.
                    </div>
                <?php else: ?>
                    <?php foreach ($responses as $resp):
                        // Load this response's ratings
                        $rat_stmt = $pdo->prepare("
                            SELECT fa.rating, fq.question_text
                            FROM feedback_answers fa
                            JOIN feedback_questions fq ON fa.question_id = fq.id
                            WHERE fa.feedback_id = ?
                            ORDER BY fq.sort_order, fq.id
                        ");
                        $rat_stmt->execute([$resp['id']]);
                        $ratings = $rat_stmt->fetchAll();
                        $resp_avg = count($ratings) > 0
                            ? round(array_sum(array_column($ratings, 'rating')) / count($ratings), 1)
                            : null;
                    ?>
                    <div class="resp-card">
                        <div class="resp-meta">
                            <?php if (!empty($resp['month_closed'])): ?>
                            <span><i class="fas fa-calendar me-1"></i><?= htmlspecialchars($resp['month_closed']) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($resp['outcome'])): ?>
                            <span><i class="fas fa-tag me-1"></i><?= htmlspecialchars($resp['outcome']) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($resp['documents'])): ?>
                            <span><i class="fas fa-file-alt me-1"></i><?= htmlspecialchars($resp['documents']) ?></span>
                            <?php endif; ?>
                            <?php if ($resp_avg): ?>
                            <span style="color:var(--pup-maroon); font-weight:600;">
                                <i class="fas fa-star me-1"></i>Avg: <?= $resp_avg ?> / 5
                            </span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($ratings)): ?>
                        <div style="display:flex; gap:6px; flex-wrap:wrap; margin-bottom:6px;">
                            <?php foreach ($ratings as $ri => $rat): ?>
                            <span style="font-size:11px; background:#f0f0f0; border-radius:4px; padding:2px 7px; color:#555;"
                                  title="<?= htmlspecialchars($rat['question_text']) ?>">
                                Q<?= $ri + 1 ?>: <strong><?= (int)$rat['rating'] ?></strong>
                            </span>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($resp['suggestions'])): ?>
                        <div class="resp-comment"><?= htmlspecialchars($resp['suggestions']) ?></div>
                        <?php endif; ?>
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
