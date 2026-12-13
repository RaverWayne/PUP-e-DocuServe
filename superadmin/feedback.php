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
        .page-content { padding: 24px; flex: 1; }
        .section-card { background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 1px 4px rgba(0,0,0,0.06); margin-bottom: 20px; }
        .section-header { background: #f5f5f5; padding: 12px 18px; font-weight: 700; font-size: 13px; color: #333; border-bottom: 1px solid #eee; }
        .section-body { padding: 18px 20px; }
        .data-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .data-table th { padding: 9px 12px; font-weight: 600; color: #555; border-bottom: 1px solid #eee; background: #f8f8f8; font-size: 12px; }
        .data-table td { padding: 9px 12px; border-bottom: 1px solid #f0f0f0; vertical-align: middle; }
        .data-table tbody tr:hover { background: #fafafa; }
        .data-table tbody tr:last-child td { border-bottom: none; }
        .form-label { font-size: 12px; font-weight: 600; color: #555; margin-bottom: 3px; }
        .form-control, .form-select { font-size: 12px; border: 1px solid #ccc; border-radius: 4px; padding: 5px 9px; height: 31px; }
        .form-control:focus, .form-select:focus { border-color: var(--sa-color); box-shadow: 0 0 0 2px rgba(26,35,126,0.1); }
        .filter-bar { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; margin-bottom: 16px; }
        .btn-filter { background: var(--sa-color); color: white; border: none; padding: 5px 14px; border-radius: 4px; font-size: 12px; cursor: pointer; height: 31px; }
        .btn-filter:hover { background: #531313; }
        .type-tabs { display: flex; gap: 6px; margin-bottom: 16px; }
        .type-tab { padding: 7px 18px; border-radius: 4px; font-size: 13px; font-weight: 600; text-decoration: none; border: 1px solid #ccc; color: #555; background: #f0f0f0; }
        .type-tab.active { background: var(--sa-color); color: white; border-color: var(--sa-color); }
        .stat-cards { display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 20px; }
        .stat-card { flex: 1; min-width: 150px; background: white; border: 1px solid #eee; border-radius: 8px; padding: 16px 20px; text-align: center; box-shadow: 0 1px 4px rgba(0,0,0,0.05); }
        .stat-num { font-size: 28px; font-weight: 700; color: var(--sa-color); }
        .stat-label { font-size: 12px; color: #888; margin-top: 4px; }
        .avg-bar { height: 8px; border-radius: 4px; background: #e0e0e0; margin-top: 4px; }
        .avg-bar-fill { height: 100%; border-radius: 4px; background: var(--sa-color); transition: width 0.3s; }
        .stars { color: #f39c12; font-size: 12px; }
        .resp-card { background: white; border: 1px solid #eee; border-radius: 6px; padding: 14px 18px; margin-bottom: 10px; }
        .resp-meta { font-size: 11px; color: #aaa; margin-bottom: 8px; display: flex; gap: 10px; flex-wrap: wrap; }
        .resp-meta span { display: flex; align-items: center; gap: 4px; }
        .resp-comment { font-size: 13px; color: #444; font-style: italic; border-left: 3px solid #ddd; padding-left: 10px; margin-top: 6px; }
        .footer-admin { background: white; border-top: 1px solid #eee; padding: 12px 24px; text-align: center; font-size: 12px; color: #aaa; }

        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); transition: transform 0.25s ease; }
            .sidebar.open { transform: translateX(0); }
            .main-content { margin-left: 0 !important; }
        }
    </style>
</head>
<body>

<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-star me-2" style="color:var(--sa-color);"></i>Feedback</div>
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
            <div class="section-header"><i class="fas fa-chart-bar me-2" style="color:var(--sa-color);"></i>Average Ratings by Question</div>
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
                            <td style="text-align:center; font-weight:700; color:var(--sa-color);">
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
                <i class="fas fa-comments me-2" style="color:var(--sa-color);"></i>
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
                            <span style="color:var(--sa-color); font-weight:600;">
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

    <div class="footer-admin">
        &copy; <?= date('Y') ?> Polytechnic University of the Philippines &ndash; Biñan Campus | PUP e-DocuServe Super Admin
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
