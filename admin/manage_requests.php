<?php
session_start();
require_once '../config/db.php';
require_once "../includes/session_timeout.php";
require_once '../includes/mailer.php';
require_once '../includes/release_date.php';
require_once '../includes/slip_url.php';
require_once '../includes/purge_stale_requests.php';
require_once 'csrf.php';

if (!isset($_SESSION['admin_id']) || $_SESSION['admin_role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

$admin_name = $_SESSION['admin_name'];
$success = '';
$error   = '';

// Load system settings (needed for feedback_mode check)
$settings = [];
foreach ($pdo->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key = 'feedback_mode'")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $settings[$r['setting_key']] = $r['setting_value'];
}

// Consume flash error from redirect (Decision Matrix validation)
if (!empty($_SESSION['flash_error'])) {
    $error = $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
}

// 90-day noncompliance purge — runs at most once per day
$purged = purgeStaleRequests($pdo, $admin_name);
if ($purged > 0) {
    $success = $purged . ' stale request' . ($purged > 1 ? 's' : '') . ' auto-deleted (90-day noncompliance policy).';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $request_id           = intval($_POST['request_id'] ?? 0);
    $request_status       = $_POST['request_status'] ?? '';
    $payment_status       = $_POST['payment_status'] ?? '';
    $tentative_release    = $_POST['tentative_release_date'] ?? '';
    $admin_notes          = trim($_POST['admin_notes'] ?? '');
    $custom_requirements  = trim($_POST['custom_requirements'] ?? '');
    $admin_name           = $_SESSION['admin_name'] ?? 'Unknown Admin';

    $date_verified = ($payment_status === 'Payment Verified') ? date('Y-m-d') : null;

    // Fetch current status for forward-only check
    $cur = $pdo->prepare("SELECT request_status FROM requests WHERE id = ?");
    $cur->execute([$request_id]);
    $currentStatus = $cur->fetchColumn();

    // Forward-only pipeline order (Cancelled reachable from any non-Claimed)
    $pipeline = ['Submitted', 'Being Processed', 'Ready for Pickup', 'Claimed'];
    $curIdx   = array_search($currentStatus, $pipeline);
    $newIdx   = array_search($request_status, $pipeline);

    // Block backward transitions
    if ($curIdx !== false && $newIdx !== false && $newIdx < $curIdx) {
        $_SESSION['flash_error'] = "Cannot revert '$currentStatus' back to '$request_status'. Status transitions are forward-only.";
        header("Location: manage_requests.php");
        exit();
    }

    // Payment gate: Being Processed / Ready for Pickup / Claimed require Payment Verified
    if ($payment_status !== 'Payment Verified' && in_array($request_status, ['Being Processed', 'Ready for Pickup', 'Claimed'])) {
        $_SESSION['flash_error'] = "Cannot set request to '$request_status' — payment must be verified first.";
        header("Location: manage_requests.php");
        exit();
    }

    // Reason required on every status change
    $reason = trim($_POST['change_reason'] ?? '');
    if (empty($reason)) {
        $_SESSION['flash_error'] = "A reason is required for every status change.";
        header("Location: manage_requests.php");
        exit();
    }

    if ($request_status === 'Cancelled' && empty($admin_notes)) {
        $_SESSION['flash_error'] = "A cancellation reason is required. Please state the reason in Admin Notes.";
        header("Location: manage_requests.php");
        exit();
    }

    $old = $pdo->prepare("SELECT request_status, u.first_name, u.email,
                                  r.control_number, r.tentative_release_date,
                                  GROUP_CONCAT(d.document_name SEPARATOR ', ') AS documents
                           FROM requests r
                           LEFT JOIN users u ON r.user_id = u.id
                           LEFT JOIN request_items ri ON r.id = ri.request_id
                           LEFT JOIN documents d ON ri.document_id = d.id
                           WHERE r.id = ? GROUP BY r.id");
    $old->execute([$request_id]);
    $oldReq = $old->fetch();

    $stmt = $pdo->prepare("
        UPDATE requests
        SET request_status = ?, payment_status = ?,
            tentative_release_date = ?,
            admin_notes = ?, admin_name = ?, date_verified = ?,
            custom_requirements = ?
        WHERE id = ?
    ");
    $stmt->execute([
        $request_status, $payment_status,
        $tentative_release ?: null,
        $admin_notes, $admin_name, $date_verified,
        $custom_requirements ?: null,
        $request_id
    ]);

    // Log to request_history with required reason
    $pdo->prepare("INSERT INTO request_history (request_id, old_status, new_status, changed_by, notes) VALUES (?, ?, ?, ?, ?)")
        ->execute([$request_id, $currentStatus, $request_status, $admin_name, $reason]);

    if ($oldReq && $oldReq['request_status'] !== $request_status && !empty($oldReq['email'])) {
        $html = emailRequestStatusUpdate(
            $oldReq['first_name'],
            $oldReq['control_number'],
            $request_status,
            $oldReq['documents'] ?? 'N/A',
            $admin_notes,
            $custom_requirements ?: 'No requirements needed',
            $tentative_release ?: $oldReq['tentative_release_date']
        );
        sendMail($pdo, $oldReq['email'], $oldReq['first_name'],
            'Your Request ' . $oldReq['control_number'] . ' has been updated — PUP e-DocuServe',
            $html);
    }

    $success = "Request updated successfully.";
}

// Handle "Request Feedback" action (Manual feedback mode)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'request_feedback') {
    csrf_verify();
    $rf_id = intval($_POST['request_id'] ?? 0);
    if ($rf_id > 0) {
        $pdo->prepare("UPDATE requests SET feedback_requested = 1 WHERE id = ?")->execute([$rf_id]);
        $success = "Feedback prompt activated for this request.";
    }
}

$payment_filter = $_GET['payment_filter'] ?? 'All';
$status_filter  = $_GET['status_filter']  ?? 'All';
$search    = trim($_GET['search'] ?? '');
$sort      = trim($_GET['sort'] ?? 'newest');
$date_from = trim($_GET['date_from'] ?? '');
$date_to   = trim($_GET['date_to'] ?? '');

$where  = [];
$params = [];

if ($payment_filter !== 'All') {
    $where[]  = "r.payment_status = ?";
    $params[] = $payment_filter;
}

if ($status_filter !== 'All') {
    $where[]  = "r.request_status = ?";
    $params[] = $status_filter;
}

if (!empty($search)) {
    $where[]  = "(r.control_number LIKE ? OR u.last_name LIKE ? OR u.first_name LIKE ?)";
    $s        = "%$search%";
    $params   = array_merge($params, [$s, $s, $s]);
}

if (!empty($date_from)) {
    $where[]  = "DATE(r.date_filed) >= ?";
    $params[] = $date_from;
}
if (!empty($date_to)) {
    $where[]  = "DATE(r.date_filed) <= ?";
    $params[] = $date_to;
}

$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$orderBy  = ($sort === 'oldest') ? 'r.date_filed ASC' : 'r.date_filed DESC';

$requests = $pdo->prepare("
    SELECT r.*, u.first_name, u.last_name, u.course, u.student_number,
           u.email, u.mobile_number,
           GROUP_CONCAT(d.document_name SEPARATOR ', ') as documents
    FROM requests r
    LEFT JOIN users u ON r.user_id = u.id
    LEFT JOIN request_items ri ON r.id = ri.request_id
    LEFT JOIN documents d ON ri.document_id = d.id
    $whereSQL
    GROUP BY r.id
    ORDER BY $orderBy
");
$requests->execute($params);
$requests = $requests->fetchAll();

$manage_req   = null;
$manage_items = [];
if (isset($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT r.*, u.first_name, u.last_name, u.course, u.student_number, u.email, u.mobile_number FROM requests r LEFT JOIN users u ON r.user_id = u.id WHERE r.id = ?");
    $stmt->execute([intval($_GET['id'])]);
    $manage_req = $stmt->fetch();

    $stmt = $pdo->prepare("SELECT ri.*, d.document_name, d.price FROM request_items ri LEFT JOIN documents d ON ri.document_id = d.id WHERE ri.request_id = ?");
    $stmt->execute([intval($_GET['id'])]);
    $manage_items = $stmt->fetchAll();
}


?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Requests | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --pup-red: #6D1A1A; }
        body { background: #f0f0f0; font-family: 'Segoe UI', sans-serif; font-size: 13px; margin: 0; }

        .sidebar { position: fixed; top: 0; left: 0; width: 220px; height: 100vh; background: #1a1a1a; color: white; display: flex; flex-direction: column; z-index: 100; overflow-y: auto; }
        .sidebar-brand { padding: 16px 16px 12px; border-bottom: 1px solid #333; display: flex; align-items: center; gap: 10px; }
        .sidebar-brand img { height: 36px; }
        .sidebar-brand-text { font-size: 12px; font-weight: 700; line-height: 1.3; color: white; }
        .sidebar-brand-text span { display: block; font-size: 10px; font-weight: 400; opacity: 0.7; }
        .sidebar-role { padding: 10px 16px; background: var(--pup-red); font-size: 11px; font-weight: 600; text-transform: uppercase; }
        .sidebar-nav { flex: 1; padding: 10px 0; }
        .sidebar-nav a { display: flex; align-items: center; gap: 10px; padding: 10px 16px; color: #ccc; text-decoration: none; font-size: 13px; transition: all 0.2s; }
        .sidebar-nav a:hover { background: #2a2a2a; color: white; }
        .sidebar-nav a.active { background: var(--pup-red); color: white; }
        .sidebar-nav a i { width: 16px; text-align: center; }
        .sidebar-nav .nav-section { padding: 8px 16px 4px; font-size: 10px; color: #666; text-transform: uppercase; letter-spacing: 1px; }
        .sidebar-footer { padding: 12px 16px; border-top: 1px solid #333; font-size: 12px; color: #888; }
        .sidebar-footer a { color: #f66; text-decoration: none; font-size: 12px; }
        .walkin-badge { background: #f39c12; color: white; padding: 2px 7px; border-radius: 10px; font-size: 10px; font-weight: 600; }

        .main-content { margin-left: 220px; min-height: 100vh; display: flex; flex-direction: column; }
        .topbar { background: white; border-bottom: 1px solid #ddd; padding: 10px 24px; display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; z-index: 99; }
        .topbar-title { font-size: 15px; font-weight: 700; color: #333; }
        .page-content { padding: 24px; flex: 1; }

        .filter-bar { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 16px; align-items: center; }
        .filter-select { font-size: 12px; padding: 5px 8px; border: 1px solid #ccc; border-radius: 4px; height: 31px; background: white; color: #555; cursor: pointer; }
        .filter-select:focus { outline: none; border-color: var(--pup-red); }
        .filter-select.active { border-color: var(--pup-red); color: #333; font-weight: 600; }
        .filter-search { font-size: 12px; padding: 5px 10px; border: 1px solid #ccc; border-radius: 4px; width: 200px; height: 31px; }
        .filter-search:focus { outline: none; border-color: var(--pup-red); }
        .filter-btn-submit { background: var(--pup-red); color: white; border: none; padding: 5px 12px; border-radius: 4px; cursor: pointer; font-size: 13px; height: 31px; }
        .filter-btn-submit:hover { background: #8B2020; }

        .section-card { background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 1px 4px rgba(0,0,0,0.06); margin-bottom: 20px; }
        .section-header { background: #f5f5f5; padding: 12px 18px; font-weight: 700; font-size: 13px; color: #333; border-bottom: 1px solid #eee; }

        .data-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .data-table thead tr { background: #f8f8f8; }
        .data-table th { padding: 9px 14px; font-weight: 600; color: #555; border-bottom: 1px solid #eee; font-size: 12px; }
        .data-table td { padding: 9px 14px; border-bottom: 1px solid #f0f0f0; vertical-align: middle; }
        .data-table tbody tr:hover { background: #fafafa; }
        .data-table tbody tr:last-child td { border-bottom: none; }

        .btn-sm-action { padding: 4px 10px; border-radius: 4px; font-size: 11px; border: none; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; transition: all 0.2s; }
        .btn-manage { background: var(--pup-red); color: white; }
        .btn-manage:hover { background: #8B2020; color: white; }

        .modal-header { background: var(--pup-red); color: white; }
        .modal-header .btn-close { filter: invert(1); }

        .form-label { font-size: 12px; font-weight: 600; color: #555; margin-bottom: 3px; }
        .form-control, .form-select { font-size: 13px; border: 1px solid #ccc; border-radius: 4px; padding: 6px 10px; }
        .form-control:focus, .form-select:focus { border-color: var(--pup-red); box-shadow: 0 0 0 2px rgba(139,0,0,0.1); }

        .detail-row { display: flex; padding: 7px 0; border-bottom: 1px solid #f0f0f0; font-size: 13px; }
        .detail-row:last-child { border-bottom: none; }
        .detail-label { width: 150px; min-width: 150px; font-weight: 600; color: #555; }

        .items-table { width: 100%; border-collapse: collapse; font-size: 12px; }
        .items-table th { background: #f0f0f0; padding: 6px 10px; font-weight: 600; border: 1px solid #ddd; }
        .items-table td { padding: 6px 10px; border: 1px solid #eee; }
        .items-table tfoot td { background: #f8f8f8; font-weight: 700; }

        .footer-admin { background: white; border-top: 1px solid #eee; padding: 12px 24px; text-align: center; font-size: 12px; color: #aaa; }
    </style>
</head>
<body>

<?php $current_page = 'requests'; include 'sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-file-alt me-2" style="color:var(--pup-red);"></i>Manage Requests</div>
        <?php $account_href = 'account_settings.php'; include __DIR__ . '/../includes/admin_topbar.php'; ?>
    </div>

    <div class="page-content">

        <?php if ($success): ?>
            <div class="alert alert-success py-2 mb-3" style="font-size:13px;">
                <i class="fas fa-check-circle me-1"></i> <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger py-2 mb-3" style="font-size:13px;">
                <i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="GET" action="">
            <div class="filter-bar">
                <?php
                $payActive    = $payment_filter !== 'All';
                $statusActive = $status_filter  !== 'All';
                ?>
                <select name="payment_filter" class="filter-select <?= $payActive ? 'active' : '' ?>" onchange="this.form.submit()">
                    <option value="All"<?= $payment_filter === 'All' ? ' selected' : '' ?>>All Payment Statuses</option>
                    <option value="Awaiting Payment"<?= $payment_filter === 'Awaiting Payment' ? ' selected' : '' ?>>Awaiting Payment</option>
                    <option value="Payment Submitted"<?= $payment_filter === 'Payment Submitted' ? ' selected' : '' ?>>Payment Submitted</option>
                    <option value="Payment Verified"<?= $payment_filter === 'Payment Verified' ? ' selected' : '' ?>>Payment Verified</option>
                </select>
                <select name="status_filter" class="filter-select <?= $statusActive ? 'active' : '' ?>" onchange="this.form.submit()">
                    <option value="All"<?= $status_filter === 'All' ? ' selected' : '' ?>>All Request Statuses</option>
                    <option value="Submitted"<?= $status_filter === 'Submitted' ? ' selected' : '' ?>>Submitted</option>
                    <option value="Being Processed"<?= $status_filter === 'Being Processed' ? ' selected' : '' ?>>Being Processed</option>
                    <option value="Ready for Pickup"<?= $status_filter === 'Ready for Pickup' ? ' selected' : '' ?>>Ready for Pickup</option>
                    <option value="Claimed"<?= $status_filter === 'Claimed' ? ' selected' : '' ?>>Claimed</option>
                    <option value="Cancelled"<?= $status_filter === 'Cancelled' ? ' selected' : '' ?>>Cancelled</option>
                </select>
                <select name="sort" class="filter-select">
                    <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest First</option>
                    <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest First</option>
                </select>
                <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>" title="From date" class="filter-select">
                <input type="date" name="date_to"   value="<?= htmlspecialchars($date_to) ?>"   title="To date"   class="filter-select">
                <input type="text" name="search" placeholder="Search name or control no." value="<?= htmlspecialchars($search) ?>" class="filter-search">
                <button type="submit" class="filter-btn-submit"><i class="fas fa-search"></i></button>
                <a href="manage_requests.php" style="font-size:12px; color:#888; text-decoration:none; padding:5px 8px; white-space:nowrap;"><i class="fas fa-times me-1"></i>Clear</a>
            </div>
        </form>

        <div class="section-card">
            <div class="section-header">
                <i class="fas fa-list me-2" style="color:var(--pup-red);"></i>
                Requests
                <span style="font-weight:400; font-size:12px; color:#888; margin-left:8px;">(<?= count($requests) ?> records)</span>
            </div>
            <div style="overflow-x:auto;">
                <table class="data-table" role="table" aria-label="Document requests list">
                    <thead>

                        <tr>
                            <th scope="col">Control Number</th>
                            <th scope="col">Student</th>
                            <th scope="col">Documents</th>
                            <th scope="col">Purpose</th>
                            <th scope="col">Payment</th>
                            <th scope="col">Status</th>
                            <th scope="col">Date Filed</th>
                            <th scope="col" style="text-align:center;">SLA</th>
                            <th scope="col" style="text-align:center;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($requests)): ?>
                            <tr><td colspan="9" style="text-align:center; color:#aaa; padding:30px;">No requests found.</td></tr>
                        <?php else: ?>
                        <?php foreach ($requests as $r): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($r['control_number']) ?></strong></td>
                            <td>
                                <?= htmlspecialchars($r['last_name'] . ', ' . $r['first_name']) ?>
                                <?php if ($r['student_number']): ?>
                                    <div style="font-size:11px; color:#888;"><?= htmlspecialchars($r['student_number']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td style="max-width:180px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                                <?= htmlspecialchars($r['documents'] ?? 'N/A') ?>
                            </td>
                            <td><?= htmlspecialchars($r['purpose']) ?></td>
                            <td>
                                <?php
                                $pmap = ['Awaiting Payment' => ['danger','✗ Unpaid'], 'Payment Submitted' => ['__amber','<i class="fas fa-clock me-1"></i>Submitted'], 'Payment Verified' => ['success','✔ Verified']];
                                $pb = $pmap[$r['payment_status']] ?? ['secondary', $r['payment_status']];
                                if ($pb[0] === '__amber') {
                                    echo '<span class="badge" style="background:#e67e22;color:#fff;">' . $pb[1] . '</span>';
                                } else {
                                    echo '<span class="badge bg-' . $pb[0] . '">' . htmlspecialchars($pb[1]) . '</span>';
                                }
                                ?>
                            </td>
                            <td>
                                <?php
                                $smap = ['Being Processed'=>'primary','Ready for Pickup'=>'success','Claimed'=>'dark','Cancelled'=>'danger'];
                                $sc = $smap[$r['request_status']] ?? null;
                                ?>
                                <?php if ($r['request_status'] === 'Submitted'): ?>
                                    <span class="badge" style="background:#555;color:#fff;">Submitted</span>
                                <?php elseif ($sc): ?>
                                    <span class="badge bg-<?= $sc ?>"><?= $r['request_status'] ?></span>
                                <?php else: ?>
                                    <span class="badge bg-secondary"><?= htmlspecialchars($r['request_status']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= date('m/d/Y', strtotime($r['date_filed'])) ?></td>
                            <td style="text-align:center; min-width:115px;">
                                <?php
                                $trd    = $r['tentative_release_date'] ?? null;
                                $status = $r['request_status'];
                                if ($status === 'Cancelled') {
                                    echo '<span class="badge bg-secondary">N/A</span>';
                                } elseif (in_array($status, ['Claimed', 'Ready for Pickup'])) {
                                    $completed = $r['date_released'] ?? $r['updated_at'] ?? null;
                                    if ($trd && $completed) {
                                        $on_time = date('Y-m-d', strtotime($completed)) <= $trd;
                                        echo $on_time
                                            ? '<span class="badge bg-success"><i class="fas fa-check me-1"></i>On Time</span>'
                                            : '<span class="badge bg-warning text-dark"><i class="fas fa-clock me-1"></i>Late</span>';
                                    } else {
                                        echo '<span class="badge bg-dark">Completed</span>';
                                    }
                                } elseif ($trd) {
                                    $today = date('Y-m-d');
                                    if ($trd < $today) {
                                        $days_late = date_diff(date_create($trd), date_create($today))->days;
                                        echo '<span class="badge bg-danger"><i class="fas fa-exclamation-triangle me-1"></i>Overdue (' . $days_late . 'd)</span>';
                                    } elseif ($trd === $today) {
                                        echo '<span class="badge bg-warning text-dark"><i class="fas fa-clock me-1"></i>Due Today</span>';
                                    } else {
                                        $days_left = date_diff(date_create($today), date_create($trd))->days;
                                        echo '<span class="badge bg-info"><i class="fas fa-check me-1"></i>On Track (' . $days_left . 'd)</span>';
                                    }
                                } else {
                                    echo '<span style="color:#aaa;">—</span>';
                                }
                                if ($trd) {
                                    echo '<div style="font-size:10px; color:#888; margin-top:2px;">Target: ' . date('m/d/Y', strtotime($trd)) . '</div>';
                                }
                                ?>
                            </td>
                            <td style="text-align:center;">
                                <button class="btn-sm-action btn-manage"
                                    aria-label="Manage request <?= htmlspecialchars($r['control_number']) ?>"
                                    onclick="openManage(<?= htmlspecialchars(json_encode($r)) ?>, <?= htmlspecialchars(json_encode([])) ?>)">
                                    <i class="fas fa-edit" aria-hidden="true"></i> Manage
                                </button>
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

<div class="modal fade" id="manageModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title"><i class="fas fa-edit me-2"></i>Manage Request</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body" style="font-size:13px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="request_id" id="mgmt_id">

                    <div class="mb-3 p-3" style="background:#fafafa; border-radius:6px; border:1px solid #eee;">
                        <div style="font-weight:700; margin-bottom:8px; color:var(--pup-red);">Student Information</div>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <div class="detail-row"><div class="detail-label">Name:</div><div id="mgmt_name"></div></div>
                                <div class="detail-row"><div class="detail-label">Student No.:</div><div id="mgmt_stnum"></div></div>
                                <div class="detail-row"><div class="detail-label">Email:</div><div id="mgmt_email"></div></div>
                            </div>
                            <div class="col-md-6">
                                <div class="detail-row"><div class="detail-label">Mobile:</div><div id="mgmt_mobile"></div></div>
                                <div class="detail-row"><div class="detail-label">Course:</div><div id="mgmt_course"></div></div>
                                <div class="detail-row"><div class="detail-label">Purpose:</div><div id="mgmt_purpose"></div></div>
                                <div class="detail-row"><div class="detail-label">Academic Year:</div><div id="mgmt_ay"></div></div>
                                <div class="detail-row"><div class="detail-label">Term:</div><div id="mgmt_term"></div></div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div style="font-weight:700; margin-bottom:6px;">Requested Documents</div>
                        <div id="mgmt_docs" style="font-size:13px; color:#555;"></div>
                    </div>

                    <div class="mb-3">
                        <div style="font-weight:700; margin-bottom:6px;">Payment</div>
                        <div class="d-flex gap-2 flex-wrap align-items-center">
                            <span id="mgmt_pm_badge" class="badge bg-secondary" style="font-size:12px;"></span>
                            <span id="mgmt_slip_proof"></span>
                            <span id="mgmt_slip_receipt"></span>
                        </div>
                    </div>

                    <div class="row g-3 mt-1">
                        <div class="col-md-6">
                            <label class="form-label">Payment Status</label>
                            <select name="payment_status" id="mgmt_payment" class="form-select">
                                <option value="Awaiting Payment">Awaiting Payment</option>
                                <option value="Payment Submitted">Payment Submitted</option>
                                <option value="Payment Verified">Payment Verified</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Request Status</label>
                            <select name="request_status" id="mgmt_status" class="form-select">
                                <option value="Submitted">Submitted</option>
                                <option value="Being Processed">Being Processed</option>
                                <option value="Ready for Pickup">Ready for Pickup</option>
                                <option value="Claimed">Claimed</option>
                                <option value="Cancelled">Cancelled</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">
                                Tentative Release Date
                                <span style="font-weight:400; color:#888;">(override)</span>
                            </label>
                            <input type="date" name="tentative_release_date" id="mgmt_release" class="form-control">
                            <div style="font-size:11px; color:#888; margin-top:3px;">
                                Auto-calculated: <strong id="mgmt_release_hint" style="color:#555;">—</strong>
                                <span style="color:#aaa;">(edit to override)</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Total Amount</label>
                            <input type="text" id="mgmt_total" class="form-control" readonly style="background:#f5f5f5;">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Reason for Status Change <span style="color:var(--pup-red);">*</span></label>
                            <input type="text" name="change_reason" id="mgmt_reason" class="form-control" required placeholder="State the reason for this update...">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Admin Notes <span style="font-weight:400; color:#888;">(visible to student)</span></label>
                            <textarea name="admin_notes" id="mgmt_notes" class="form-control" rows="3" placeholder="Add notes for the student..."></textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label">
                                Requirements from Student
                                <span style="font-weight:400; color:#888;">(visible to student)</span>
                            </label>
                            <textarea name="custom_requirements" id="mgmt_requirements" class="form-control" rows="2"
                                placeholder="e.g. Present original receipt, bring valid ID... (leave blank for default)"></textarea>
                            <div style="font-size:11px; color:#888; margin-top:3px;">
                                If blank, student will see: <em>"No requirements needed."</em>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" id="btnRequestFeedback" class="btn btn-sm"
                        style="display:none; background:#f39c12; color:white; border:none;">
                        <i class="fas fa-star me-1"></i> Request Feedback
                    </button>
                    <button type="submit" class="btn btn-sm" style="background:var(--pup-red); color:white;">
                        <i class="fas fa-save me-1"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Format YYYY-MM-DD (or datetime) to MM/DD/YYYY
function fmtDate(s) {
    if (!s) return '-';
    const p = s.substring(0, 10).split('-');
    return p.length === 3 ? p[1] + '/' + p[2] + '/' + p[0] : s;
}

function openManage(req) {
    document.getElementById('mgmt_id').value      = req.id;
    document.getElementById('mgmt_name').textContent   = req.last_name + ', ' + req.first_name;
    document.getElementById('mgmt_stnum').textContent  = req.student_number || 'N/A';
    document.getElementById('mgmt_email').textContent  = req.email || 'N/A';
    document.getElementById('mgmt_mobile').textContent = req.mobile_number || 'N/A';
    document.getElementById('mgmt_course').textContent = req.course || 'N/A';
    document.getElementById('mgmt_purpose').textContent = req.purpose || 'N/A';
    document.getElementById('mgmt_ay').textContent   = req.school_year ? 'A.Y. ' + req.school_year : '—';
    document.getElementById('mgmt_term').textContent = req.term || '—';
    document.getElementById('mgmt_docs').textContent   = req.documents || 'N/A';
    document.getElementById('mgmt_total').value        = '₱ ' + parseFloat(req.total_amount).toFixed(2);
    document.getElementById('mgmt_notes').value        = req.admin_notes || '';
    document.getElementById('mgmt_requirements').value = req.custom_requirements || '';
    document.getElementById('mgmt_release').value = req.tentative_release_date || '';

    const hint = req.tentative_release_date ? fmtDate(req.tentative_release_date) : '—';
    document.getElementById('mgmt_release_hint').textContent = hint;

    document.getElementById('mgmt_payment').value = req.payment_status;
    document.getElementById('mgmt_status').value  = req.request_status;

    syncStatusConstraints();

    // Show "Request Feedback" button for Claimed/Cancelled in Manual mode
    const fbBtn = document.getElementById('btnRequestFeedback');
    if (fbBtn) {
        const isClosed = (req.request_status === 'Claimed' || req.request_status === 'Cancelled');
        const isManual = <?= json_encode(($settings['feedback_mode'] ?? 'automatic') === 'manual') ?>;
        fbBtn.style.display = (isClosed && isManual && !req.feedback_requested) ? 'inline-flex' : 'none';
        fbBtn.onclick = function () {
            if (!confirm('Send a feedback prompt to this student?')) return;
            const f = document.createElement('form');
            f.method = 'POST'; f.action = '';
            f.innerHTML = '<?= csrf_field() ?><input type="hidden" name="action" value="request_feedback"><input type="hidden" name="request_id" value="' + req.id + '">';
            document.body.appendChild(f); f.submit();
        };
    }

    // Payment method badge
    const pmBadge = document.getElementById('mgmt_pm_badge');
    pmBadge.textContent = req.payment_method || 'Unknown';

    // File links — start loading state
    const proofEl   = document.getElementById('mgmt_slip_proof');
    const receiptEl = document.getElementById('mgmt_slip_receipt');
    proofEl.innerHTML   = req.bank_slip_path ? '<i class="fas fa-spinner fa-spin me-1"></i>Proof…' : '<span style="color:#aaa;font-size:11px;">No proof uploaded</span>';
    receiptEl.innerHTML = req.receipt_path   ? '<i class="fas fa-spinner fa-spin me-1"></i>Receipt…' : '<span style="color:#aaa;font-size:11px;">No receipt uploaded</span>';

    new bootstrap.Modal(document.getElementById('manageModal')).show();

    if (req.bank_slip_path) {
        fetch('../includes/get_slip_url.php?request_id=' + req.id)
            .then(r => r.json())
            .then(data => {
                proofEl.innerHTML = data.url
                    ? `<a href="${data.url}" target="_blank" class="btn btn-sm btn-outline-secondary" style="font-size:12px;"><i class="fas fa-eye me-1"></i>View Proof</a>`
                    : '<span style="color:#aaa;font-size:11px;">Proof unavailable</span>';
            })
            .catch(() => { proofEl.innerHTML = '<span style="color:#aaa;font-size:11px;">Could not load proof</span>'; });
    }
    if (req.receipt_path) {
        fetch('../includes/get_slip_url.php?request_id=' + req.id + '&type=receipt')
            .then(r => r.json())
            .then(data => {
                receiptEl.innerHTML = data.url
                    ? `<a href="${data.url}" target="_blank" class="btn btn-sm btn-outline-success" style="font-size:12px;"><i class="fas fa-receipt me-1"></i>View Receipt</a>`
                    : '<span style="color:#aaa;font-size:11px;">Receipt unavailable</span>';
            })
            .catch(() => { receiptEl.innerHTML = '<span style="color:#aaa;font-size:11px;">Could not load receipt</span>'; });
    }
}

// Decision Matrix frontend constraints
function syncStatusConstraints() {
    const payment = document.getElementById('mgmt_payment');
    const status  = document.getElementById('mgmt_status');
    const verified = payment.value === 'Payment Verified';

    // Disable options that require Payment Verified
    const blockedByUnverified = ['Being Processed', 'Ready for Pickup', 'Claimed'];
    Array.from(status.options).forEach(opt => {
        opt.disabled = !verified && blockedByUnverified.includes(opt.value);
    });

    // If current selection is now invalid, fall back to Submitted
    if (status.options[status.selectedIndex]?.disabled) {
        status.value = 'Submitted';
    }
}

document.addEventListener('DOMContentLoaded', function () {
    const payment = document.getElementById('mgmt_payment');
    const status  = document.getElementById('mgmt_status');

    payment.addEventListener('change', syncStatusConstraints);

    // When Claimed is selected, lock payment to Payment Verified
    status.addEventListener('change', function () {
        if (this.value === 'Claimed') {
            payment.value = 'Payment Verified';
            syncStatusConstraints();
        }
    });
});
</script>

<div class="modal fade" id="saveConfirmModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background:var(--pup-red); color:white;">
                <h6 class="modal-title"><i class="fas fa-save me-2"></i>Confirm Update</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" style="filter:invert(1);"></button>
            </div>
            <div class="modal-body" style="font-size:13px;">
                <p class="mb-2">Save changes to request <strong id="scControlNum"></strong>?</p>
                <table style="width:100%; font-size:12px; border-collapse:collapse;">
                    <tr style="border-bottom:1px solid #f0f0f0;">
                        <td style="padding:6px 0; font-weight:600; color:#555; width:150px;">Request Status</td>
                        <td id="scReqStatus"></td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0; font-weight:600; color:#555;">Payment Status</td>
                        <td id="scPayStatus"></td>
                    </tr>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1"></i> Cancel
                </button>
                <button type="button" id="scProceedBtn" class="btn btn-sm" style="background:var(--pup-red); color:white; border:none;">
                    <i class="fas fa-save me-1"></i> Save Changes
                </button>
            </div>
        </div>
    </div>
</div>
<script>
(function() {
    document.addEventListener('DOMContentLoaded', function() {
        const manageModal = document.getElementById('manageModal');
        if (!manageModal) return;
        const form    = manageModal.querySelector('form');
        const saveBtn = manageModal.querySelector('button[type="submit"]');
        if (!saveBtn || !form) return;

        saveBtn.type = 'button';
        saveBtn.addEventListener('click', function() {
            const reqSel = document.getElementById('mgmt_status');
            const paySel = document.getElementById('mgmt_payment');
            const ctrlEl = document.getElementById('mgmt_id');
            document.getElementById('scControlNum').textContent = ctrlEl ? ctrlEl.value : '—';
            document.getElementById('scReqStatus').textContent  = reqSel ? (reqSel.options[reqSel.selectedIndex]?.text || '—') : '—';
            document.getElementById('scPayStatus').textContent  = paySel ? (paySel.options[paySel.selectedIndex]?.text || '—') : '—';
            new bootstrap.Modal(document.getElementById('saveConfirmModal')).show();
        });

        document.getElementById('scProceedBtn')?.addEventListener('click', function() {
            bootstrap.Modal.getInstance(document.getElementById('saveConfirmModal'))?.hide();
            setTimeout(function() { form.submit(); }, 200);
        });
    });
})();
</script>
</body>
</html>