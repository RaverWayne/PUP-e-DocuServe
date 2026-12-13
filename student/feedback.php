<?php
session_start();
require_once '../config/db.php';
require_once 'csrf.php';

if (isset($_SESSION['user_id']) && isset($_SESSION['last_activity'])) {
    if (time() - $_SESSION['last_activity'] > 600) {
        session_unset(); session_destroy();
        header("Location: ../auth/login.php?timeout=1"); exit();
    }
}
$_SESSION['last_activity'] = time();

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php"); exit();
}

$user_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// Feedback mode
$feedback_mode = $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key = 'feedback_mode'")->fetchColumn() ?: 'automatic';

// ── Determine view mode ──────────────────────────────────
// ?request_id=N  → show feedback form for that request
// (no param)     → show list of pending + completed feedback
$request_id = intval($_GET['request_id'] ?? 0);
$form_type  = 'system';
$target_req = null;
$show_form  = false;

if ($request_id > 0) {
    $rs = $pdo->prepare("SELECT id, control_number, request_status FROM requests WHERE id = ? AND user_id = ? AND request_status IN ('Claimed','Cancelled')");
    $rs->execute([$request_id, $user_id]);
    $target_req = $rs->fetch();
    if ($target_req) { $form_type = 'process'; $show_form = true; }
    else { $request_id = 0; }
}

// System feedback via ?from=request (after first submit)
if (!$show_form && isset($_GET['from']) && $_GET['from'] === 'request') {
    $form_type = 'system';
    $show_form = true;
}

// Load questions for form view
$questions = [];
if ($show_form) {
    $q_stmt = $pdo->prepare("
        SELECT * FROM feedback_questions
        WHERE form_type = ? AND is_active = 1
        " . ($form_type === 'process' && $target_req
             ? "AND (applies_to = 'Claimed,Cancelled' OR FIND_IN_SET(?, applies_to) > 0)"
             : "") . "
        ORDER BY sort_order, id
    ");
    if ($form_type === 'process' && $target_req) {
        $q_stmt->execute([$form_type, $target_req['request_status']]);
    } else {
        $q_stmt->execute([$form_type]);
    }
    $questions = $q_stmt->fetchAll();

    // Check already submitted
    $chk = $pdo->prepare("SELECT id FROM feedback WHERE user_id = ? AND form_type = ?" . ($request_id > 0 ? " AND request_id = ?" : ""));
    if ($request_id > 0) $chk->execute([$user_id, $form_type, $request_id]);
    else                  $chk->execute([$user_id, $form_type]);
    $already_submitted = $chk->fetch();
} else {
    $already_submitted = false;
}

$success = false;
$error   = '';

if ($show_form && $_SERVER['REQUEST_METHOD'] === 'POST' && !$already_submitted) {
    csrf_verify();
    $suggestions = trim($_POST['suggestions'] ?? '');
    $answers     = $_POST['answers'] ?? [];
    $valid       = true;

    foreach ($questions as $q) {
        if (intval($answers[$q['id']] ?? 0) < 1 || intval($answers[$q['id']] ?? 0) > 5) { $valid = false; break; }
    }

    if (!$valid) {
        $error = "Please answer all questions before submitting.";
    } else {
        $legacy = array_fill_keys(['q1','q2','q3','q4','q5','q6','q7','q8','q9','q10'], 0);
        $qi = 1;
        foreach ($questions as $q) {
            if ($qi <= 10) { $legacy['q' . $qi] = intval($answers[$q['id']] ?? 0); $qi++; }
        }
        $month_closed = $target_req ? date('Y-m') : null;
        $outcome      = $target_req['request_status'] ?? null;

        try {
            $ins = $pdo->prepare("
                INSERT INTO feedback (user_id, request_id, form_type, outcome, month_closed,
                    q1,q2,q3,q4,q5,q6,q7,q8,q9,q10, suggestions)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ");
            $ins->execute([
                $user_id, $request_id > 0 ? $request_id : null,
                $form_type, $outcome, $month_closed,
                $legacy['q1'],$legacy['q2'],$legacy['q3'],$legacy['q4'],$legacy['q5'],
                $legacy['q6'],$legacy['q7'],$legacy['q8'],$legacy['q9'],$legacy['q10'],
                $suggestions,
            ]);
            $fb_id = (int)$pdo->lastInsertId();
            foreach ($questions as $q) {
                $r = intval($answers[$q['id']] ?? 0);
                if ($r >= 1 && $r <= 5) {
                    $pdo->prepare("INSERT INTO feedback_answers (feedback_id,question_id,question_text,rating) VALUES (?,?,?,?)")
                        ->execute([$fb_id, $q['id'], $q['question_text'], $r]);
                }
            }
            $success = true;
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') { $already_submitted = true; }
            else throw $e;
        }
    }
}

// ── Load list data (for the main Feedback list view) ─────
// All submitted feedbacks by this user
$submitted_fb = $pdo->prepare("SELECT request_id, form_type FROM feedback WHERE user_id = ?");
$submitted_fb->execute([$user_id]);
$submitted_map = []; // request_id => true
foreach ($submitted_fb->fetchAll() as $fb) {
    if ($fb['request_id']) $submitted_map[$fb['request_id']] = true;
}
$has_system_fb = $pdo->prepare("SELECT COUNT(*) FROM feedback WHERE user_id = ? AND form_type = 'system'");
$has_system_fb->execute([$user_id]);
$has_system_fb = (int)$has_system_fb->fetchColumn() > 0;

// Closed requests needing feedback
$closed_stmt = $pdo->prepare("
    SELECT r.id, r.control_number, r.request_status, r.date_filed,
           r.feedback_requested,
           GROUP_CONCAT(d.document_name SEPARATOR ', ') as documents
    FROM requests r
    LEFT JOIN request_items ri ON r.id = ri.request_id
    LEFT JOIN documents d ON ri.document_id = d.id
    WHERE r.user_id = ? AND r.request_status IN ('Claimed','Cancelled')
    GROUP BY r.id
    ORDER BY r.date_filed DESC
");
$closed_stmt->execute([$user_id]);
$closed_requests = $closed_stmt->fetchAll();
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
    <style>
        :root { --pup-red: #6D1A1A; --gold: #f1b800; }
        body { background: #f0f0f0; font-family: 'Segoe UI', sans-serif; font-size: 13px; }
        .navbar-pup { background: var(--pup-red); padding: 8px 20px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 6px rgba(0,0,0,0.3); position: sticky; top: 0; z-index: 999; }
        .navbar-pup .brand { display: flex; align-items: center; gap: 10px; text-decoration: none; }
        .navbar-pup .brand img { height: 38px; }
        .navbar-pup .brand-text { color: white; font-size: 13px; font-weight: 600; line-height: 1.3; }
        .navbar-pup .brand-text span { display: block; font-size: 11px; font-weight: 400; opacity: 0.85; }
        .dropdown-toggle { background: none; border: none; color: white; font-size: 12px; cursor: pointer; display: flex; align-items: center; gap: 6px; }
        .dropdown-toggle:focus { box-shadow: none; }
        /* Tabs */
        .tabs-bar { background: white; border-bottom: 1px solid #ddd; padding: 0 20px; }
        .tabs-bar .nav-tabs { border-bottom: none; overflow-x: auto; flex-wrap: nowrap; -webkit-overflow-scrolling: touch; scrollbar-width: none; }
        .tabs-bar .nav-tabs::-webkit-scrollbar { display: none; }
        .tabs-bar .nav-link { color: #555; font-size: 13px; padding: 12px 16px; border: none; border-bottom: 3px solid transparent; border-radius: 0; text-decoration: none; display: flex; align-items: center; gap: 6px; white-space: nowrap; }
        .tabs-bar .nav-link:hover { color: var(--pup-red); }
        .tabs-bar .nav-link.active { color: var(--pup-red); border-bottom-color: var(--pup-red); font-weight: 600; }
        /* Layout */
        .content-wrapper { max-width: 900px; margin: 24px auto; padding: 0 16px 60px; }
        /* Section card */
        .section-card { background: white; border: 1px solid #ddd; border-radius: 8px; margin-bottom: 16px; overflow: hidden; }
        .section-header { background: #e8e8e8; padding: 10px 18px; font-weight: 700; font-size: 13px; color: #333; border-bottom: 1px solid #ddd; }
        .section-body { padding: 0; }
        /* Feedback list table */
        .fb-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .fb-table th { padding: 9px 14px; font-weight: 600; color: #555; border-bottom: 1px solid #eee; background: #f8f8f8; font-size: 12px; }
        .fb-table td { padding: 9px 14px; border-bottom: 1px solid #f0f0f0; vertical-align: middle; }
        .fb-table tbody tr:hover { background: #fafafa; }
        .fb-table tbody tr:last-child td { border-bottom: none; }
        .control-number { font-weight: 700; color: #333; font-size: 12px; }
        .date-info { font-size: 11px; color: #888; margin-top: 2px; }
        /* Buttons */
        .btn-give-fb { background: var(--gold); color: #333; border: none; padding: 5px 12px; border-radius: 4px; font-size: 12px; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; }
        .btn-give-fb:hover { background: #d4a000; color: #111; }
        .btn-view { background: #5a9fd4; color: white; border: none; padding: 4px 10px; border-radius: 4px; font-size: 11px; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn-view:hover { background: #4a8fc4; color: white; }
        /* Empty state */
        .empty-state { text-align: center; padding: 36px; color: #aaa; }
        .empty-state i { font-size: 36px; margin-bottom: 10px; display: block; }
        /* Feedback form styles */
        .feedback-header { text-align: center; margin-bottom: 24px; }
        .feedback-header h4 { font-size: 18px; font-weight: 700; color: var(--pup-red); margin-bottom: 6px; }
        .feedback-header p { font-size: 13px; color: #666; }
        .form-card { background: white; border: 1px solid #ddd; border-radius: 8px; margin-bottom: 16px; overflow: hidden; }
        .form-card-header { background: var(--pup-red); color: white; padding: 11px 18px; font-weight: 700; font-size: 13px; }
        .form-card-body { padding: 20px 24px; }
        .question-row { display: flex; align-items: center; justify-content: space-between; padding: 13px 0; border-bottom: 1px solid #f0f0f0; gap: 16px; }
        .question-row:last-child { border-bottom: none; }
        .question-text { flex: 1; font-size: 13px; color: #333; font-weight: 500; }
        .question-num { font-size: 11px; color: #aaa; margin-right: 6px; }
        .rating-group { display: flex; gap: 6px; flex-shrink: 0; }
        .rating-group input[type="radio"] { display: none; }
        .rating-group label { width: 36px; height: 36px; border: 2px solid #ddd; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; cursor: pointer; color: #888; transition: all 0.2s; user-select: none; }
        .rating-group label:hover { border-color: var(--pup-red); color: var(--pup-red); background: #fff0f0; }
        .rating-group input[type="radio"]:checked + label { background: var(--pup-red); border-color: var(--pup-red); color: white; }
        .rating-legend { display: flex; justify-content: flex-end; gap: 14px; font-size: 11px; color: #aaa; margin-bottom: 8px; }
        .form-label { font-size: 12px; font-weight: 600; color: #555; margin-bottom: 4px; }
        .form-control { font-size: 13px; border: 1px solid #ccc; border-radius: 4px; padding: 8px 10px; }
        .form-control:focus { border-color: var(--pup-red); box-shadow: 0 0 0 2px rgba(109,26,26,0.1); outline: none; }
        .btn-submit { background: var(--pup-red); color: white; border: none; padding: 11px 36px; border-radius: 5px; font-size: 14px; font-weight: 600; cursor: pointer; width: 100%; transition: background 0.2s; }
        .btn-submit:hover { background: #8B2020; }
        .success-box, .already-box { text-align: center; background: white; border-radius: 8px; padding: 50px 30px; border: 1px solid #ddd; }
        .success-box i { font-size: 52px; color: #27ae60; margin-bottom: 16px; display: block; }
        .already-box i { font-size: 52px; color: var(--gold); margin-bottom: 16px; display: block; }
        .success-box h5, .already-box h5 { font-size: 18px; font-weight: 700; color: #333; margin-bottom: 8px; }
        .success-box p, .already-box p { font-size: 13px; color: #666; margin-bottom: 20px; }
        .btn-go { background: var(--pup-red); color: white; border: none; padding: 10px 28px; border-radius: 5px; font-size: 13px; font-weight: 600; text-decoration: none; display: inline-flex; flex-direction: column; align-items: center; gap: 2px; }
        .btn-go:hover { background: #8B2020; color: white; }
        .pending-badge { background: #fff3cd; color: #856404; border: 1px solid #ffc107; border-radius: 10px; font-size: 10px; font-weight: 600; padding: 2px 7px; }
        .done-badge { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; border-radius: 10px; font-size: 10px; font-weight: 600; padding: 2px 7px; }
        .footer-pup { background: #f8f8f8; border-top: 1px solid #ddd; padding: 12px 20px; text-align: center; font-size: 12px; color: #666; }
        .footer-pup a { color: var(--pup-red); text-decoration: none; }
        @media (max-width: 600px) {
            .question-row { flex-direction: column; align-items: flex-start; }
            .fb-table { min-width: 480px; }
            .fb-table-wrap { overflow-x: auto; }
        }
        body { min-height: 100vh; display: flex; flex-direction: column; }
        .content-wrapper { width: 100%; flex: 1 0 auto; }
    </style>
    <link rel="stylesheet" href="../assets/css/theme.css">
</head>
<body class="app-shell">

<nav class="navbar-pup">
    <a href="index.php" class="brand">
        <img src="../assets/images/pup-logo.png" alt="PUP" onerror="this.style.display='none'">
        <div class="brand-text">PUP e-DocuServe <span>Biñan Campus — Online Document Request</span></div>
    </a>
    <div class="dropdown">
        <button class="dropdown-toggle" data-bs-toggle="dropdown">
            <i class="fas fa-user-circle" style="font-size:18px;"></i>
            <?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?>
            <i class="fas fa-caret-down"></i>
        </button>
        <ul class="dropdown-menu dropdown-menu-end" style="font-size:13px;">
            <li><a class="dropdown-item" href="index.php"><i class="fas fa-user me-2"></i>My Profile</a></li>
            <li><a class="dropdown-item" href="account_settings.php"><i class="fas fa-cog me-2"></i>Account Settings</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item text-danger" href="../auth/logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
        </ul>
    </div>
</nav>

<div class="tabs-bar">
    <ul class="nav nav-tabs">
        <li class="nav-item"><a class="nav-link" href="index.php"><i class="fas fa-user"></i> Profile</a></li>
        <li class="nav-item"><a class="nav-link" href="new_request.php"><i class="fas fa-plus-circle"></i> New Request</a></li>
        <li class="nav-item"><a class="nav-link" href="requests.php"><i class="fas fa-list"></i> Requests</a></li>
        <li class="nav-item"><a class="nav-link active" href="feedback.php"><i class="fas fa-star"></i> Feedback</a></li>
        <li class="nav-item"><a class="nav-link" href="account_settings.php"><i class="fas fa-cog"></i> Account Settings</a></li>
    </ul>
</div>

<div class="content-wrapper">

<?php if ($show_form): ?>

    <?php if ($success): ?>
    <div class="success-box">
        <i class="fas fa-check-circle"></i>
        <h5>Thank you for your feedback!</h5>
        <p>Your response has been recorded. We appreciate you taking the time to help us improve.</p>
        <a href="feedback.php" class="btn-go">
            <i class="fas fa-star" style="color:#f1b800; font-size:18px; display:block; text-align:center; margin-bottom:4px;"></i>
            Back to Feedback
        </a>
    </div>

    <?php elseif ($already_submitted): ?>
    <div class="already-box">
        <i class="fas fa-star" style="color:var(--gold);"></i>
        <h5>Feedback already submitted</h5>
        <p>You have already submitted feedback for this <?= $form_type === 'process' ? 'request' : 'account' ?>. Thank you!</p>
        <a href="feedback.php" class="btn-go">
            <i class="fas fa-star" style="color:#f1b800; font-size:18px; display:block; text-align:center; margin-bottom:4px;"></i>
            Back to Feedback
        </a>
    </div>

    <?php else: ?>
    <div style="margin-bottom:16px;">
        <a href="feedback.php" style="color:#888; font-size:12px; text-decoration:none;">
            <i class="fas fa-arrow-left me-1"></i>Back to Feedback
        </a>
    </div>

    <div class="feedback-header">
        <h4>
            <i class="fas fa-star me-2" style="color:var(--gold);"></i>
            <?= $form_type === 'process' ? 'Request Feedback' : 'System Feedback' ?>
        </h4>
        <p>
            <?php if ($form_type === 'process' && $target_req): ?>
                Rate your experience with request
                <strong><?= htmlspecialchars($target_req['control_number']) ?></strong>
                (<?= htmlspecialchars($target_req['request_status']) ?>).
            <?php else: ?>
                Rate your overall experience with PUP e-DocuServe.
            <?php endif; ?>
        </p>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger py-2 mb-3" style="font-size:13px;">
            <i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <?php if (empty($questions)): ?>
        <div class="alert alert-warning" style="font-size:13px;">
            <i class="fas fa-exclamation-triangle me-1"></i>
            No feedback questions configured. Please contact the system administrator.
        </div>
    <?php else: ?>
    <form method="POST" id="feedbackForm">
        <?= csrf_field() ?>
        <?php if ($request_id > 0): ?>
            <input type="hidden" name="request_id" value="<?= $request_id ?>">
        <?php endif; ?>

        <div class="form-card">
            <div class="form-card-header">
                <i class="fas fa-clipboard-list me-2"></i>
                <?= $form_type === 'process' ? 'Rate the Registrar\'s Service' : 'Rate Your Experience' ?>
            </div>
            <div class="form-card-body">
                <div class="rating-legend">
                    <span>1 = Poor</span><span>2 = Fair</span><span>3 = Good</span>
                    <span>4 = Very Good</span><span>5 = Excellent</span>
                </div>
                <?php foreach ($questions as $i => $q): ?>
                <div class="question-row">
                    <div class="question-text">
                        <span class="question-num"><?= $i + 1 ?>.</span>
                        <?= htmlspecialchars($q['question_text']) ?>
                    </div>
                    <div class="rating-group" id="group_q<?= $q['id'] ?>">
                        <?php for ($r = 1; $r <= 5; $r++): ?>
                            <input type="radio" name="answers[<?= $q['id'] ?>]"
                                   id="q<?= $q['id'] ?>_<?= $r ?>" value="<?= $r ?>">
                            <label for="q<?= $q['id'] ?>_<?= $r ?>"><?= $r ?></label>
                        <?php endfor; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-card">
            <div class="form-card-header"><i class="fas fa-comment-alt me-2"></i>Suggestions &amp; Comments</div>
            <div class="form-card-body">
                <label class="form-label">Comments <span style="font-weight:400;color:#aaa;">(Optional)</span></label>
                <textarea name="suggestions" class="form-control" rows="4"
                    placeholder="Share your thoughts..."></textarea>
            </div>
        </div>

        <button type="submit" class="btn-submit">
            <i class="fas fa-paper-plane me-2"></i>Submit Feedback
        </button>
        <?php if ($form_type === 'system'): ?>
        <a href="requests.php" class="btn btn-sm btn-secondary mt-2 d-block text-center" style="font-size:13px;">
            Skip for now
        </a>
        <?php endif; ?>
    </form>
    <?php endif; ?>
    <?php endif; // form states ?>

<?php else: ?>
    <?php /* ═══ LIST VIEW ═══ */ ?>

    <?php
    // Count pending
    $pending_count = 0;
    foreach ($closed_requests as $cr) {
        $needs = ($feedback_mode === 'automatic' || !empty($cr['feedback_requested']));
        if ($needs && !isset($submitted_map[$cr['id']])) $pending_count++;
    }
    ?>

    <?php if ($pending_count > 0): ?>
    <div class="alert py-2 mb-3" style="background:#fff3cd; border:1px solid #ffc107; font-size:13px; color:#856404;">
        <i class="fas fa-exclamation-triangle me-1"></i>
        You have <strong><?= $pending_count ?></strong> pending feedback
        <?= $pending_count === 1 ? 'item' : 'items' ?>.
        You cannot submit a new request until all pending feedback is completed.
    </div>
    <?php endif; ?>

    <div class="section-card">
        <div class="section-header">
            <i class="fas fa-star me-2" style="color:var(--gold);"></i>
            Request Feedback
            <span style="font-weight:400; font-size:12px; color:#888; margin-left:8px;">(<?= count($closed_requests) ?> closed requests)</span>
        </div>
        <div class="section-body">
            <?php if (empty($closed_requests)): ?>
                <div class="empty-state">
                    <i class="fas fa-star"></i>
                    No closed requests yet. Feedback will appear here once your requests are Claimed or Cancelled.
                </div>
            <?php else: ?>
            <div class="fb-table-wrap">
            <table class="fb-table">
                <thead>
                    <tr>
                        <th>Control Number</th>
                        <th>Documents</th>
                        <th style="text-align:center;">Outcome</th>
                        <th style="text-align:center;">Feedback</th>
                        <th style="text-align:center;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($closed_requests as $cr):
                        $done       = isset($submitted_map[$cr['id']]);
                        $manual_ok  = ($feedback_mode === 'automatic' || !empty($cr['feedback_requested']));
                        $show_btn   = !$done && $manual_ok;
                    ?>
                    <tr>
                        <td>
                            <div class="control-number"><?= htmlspecialchars($cr['control_number']) ?></div>
                            <div class="date-info"><?= date('m/d/Y', strtotime($cr['date_filed'])) ?></div>
                        </td>
                        <td style="font-size:12px; color:#555; max-width:220px;">
                            <?= htmlspecialchars($cr['documents'] ?? '—') ?>
                        </td>
                        <td style="text-align:center;">
                            <?php if ($cr['request_status'] === 'Claimed'): ?>
                                <span class="badge bg-dark" style="font-size:11px;">Claimed</span>
                            <?php else: ?>
                                <span class="badge bg-danger" style="font-size:11px;">Cancelled</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:center;">
                            <?php if ($done): ?>
                                <span class="done-badge"><i class="fas fa-check me-1"></i>Submitted</span>
                            <?php elseif (!$manual_ok): ?>
                                <span style="font-size:11px; color:#aaa;">Not required</span>
                            <?php else: ?>
                                <span class="pending-badge"><i class="fas fa-clock me-1"></i>Pending</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:center;">
                            <?php if ($show_btn): ?>
                                <a href="feedback.php?request_id=<?= (int)$cr['id'] ?>"
                                   class="btn-give-fb">
                                    <i class="fas fa-star"></i> Give Feedback
                                </a>
                            <?php elseif ($done): ?>
                                <span style="font-size:11px; color:#27ae60;">
                                    <i class="fas fa-check-circle me-1"></i>Done
                                </span>
                            <?php else: ?>
                                <span style="font-size:11px; color:#aaa;">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

<?php endif; // show_form vs list ?>

</div>

<div class="footer-pup">
    &copy; <?= date('Y') ?> Polytechnic University of the Philippines &ndash; Biñan Campus |
    <a href="https://www.pup.edu.ph/terms/" target="_blank" rel="noopener noreferrer">Terms of Use</a> |
    <a href="https://www.pup.edu.ph/privacy/" target="_blank" rel="noopener noreferrer">Privacy Statement</a>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.rating-group input[type="radio"]').forEach(radio => {
    radio.addEventListener('change', function () {
        const name = this.name;
        const val  = parseInt(this.value);
        document.querySelectorAll(`.rating-group input[name="${CSS.escape(name)}"] + label`).forEach((label, i) => {
            label.style.background  = i < val ? 'var(--pup-red)' : '';
            label.style.borderColor = i < val ? 'var(--pup-red)' : '#ddd';
            label.style.color       = i < val ? 'white' : '#888';
        });
    });
});

document.getElementById('feedbackForm')?.addEventListener('submit', function (e) {
    for (const group of document.querySelectorAll('.rating-group')) {
        if (!group.querySelector('input[type="radio"]:checked')) {
            e.preventDefault();
            alert('Please answer all questions before submitting.');
            group.scrollIntoView({ behavior: 'smooth', block: 'center' });
            group.querySelectorAll('label').forEach(l => l.style.borderColor = '#e74c3c');
            return;
        }
    }
});
</script>
</body>
</html>
