<?php
session_start();
require_once '../config/db.php';
require_once '../includes/mailer.php';
require_once '../includes/release_date.php';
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

$blocked_for_verification = ($user && $user['verification_status'] === 'Pending Verification');

// Count prior requests (to determine if feedback is required)
$stmt_rc = $pdo->prepare("SELECT COUNT(*) FROM requests WHERE user_id = ?");
$stmt_rc->execute([$user_id]);
$request_count = (int)$stmt_rc->fetchColumn();

// Check for pending process feedback on a closed request (2nd request onward)
$pending_feedback_request = null;
if ($request_count > 0) {
    $stmt_pf = $pdo->prepare("
        SELECT r.id, r.control_number, r.request_status
        FROM requests r
        WHERE r.user_id = ?
          AND r.request_status IN ('Claimed', 'Cancelled')
          AND r.id NOT IN (
              SELECT COALESCE(request_id, 0)
              FROM feedback
              WHERE user_id = ? AND form_type = 'process' AND request_id IS NOT NULL
          )
        ORDER BY r.date_filed DESC
        LIMIT 1
    ");
    $stmt_pf->execute([$user_id, $user_id]);
    $pending_feedback_request = $stmt_pf->fetch();
}

// Load active documents & apply ODRS role/status restrictions (#10)
$all_docs   = $pdo->query("SELECT * FROM documents WHERE is_active = 1 ORDER BY category, document_name")->fetchAll();
$progStatus = strtolower(trim($user['program_status'] ?? 'Undergraduate'));
$isGradOrAlumni = in_array($progStatus, ['graduate', 'graduated', 'alumni'], true);
$isFirstYear    = ((int)($user['year_admitted'] ?? 0) >= (int)date('Y')) && ($progStatus === 'undergraduate');

function isDocOrderable(array $doc, bool $isGradOrAlumni, bool $isFirstYear): bool {
    $name = $doc['document_name'] ?? '';
    // Diploma: graduates and alumni only
    if (stripos($name, 'Diploma') !== false && !$isGradOrAlumni) {
        return false;
    }
    // Transcript of Records (excluding Per Page): not available to 1st-year undergrads
    if (stripos($name, 'Transcript of Records') !== false
        && stripos($name, 'Per Page') === false
        && $isFirstYear) {
        return false;
    }
    // CAV/DFA: graduates and alumni only
    if (stripos($name, 'CAV') !== false && !$isGradOrAlumni) {
        return false;
    }
    // Honorable Dismissal: currently enrolled students only (not graduates/alumni)
    if (stripos($name, 'Honorable Dismissal') !== false && $isGradOrAlumni) {
        return false;
    }
    return true;
}

$orderable_docs = array_values(array_filter($all_docs, fn($d) => isDocOrderable($d, $isGradOrAlumni, $isFirstYear)));
$hidden_doc_count = count($all_docs) - count($orderable_docs);
$categories = [];
foreach ($orderable_docs as $doc) $categories[$doc['category']][] = $doc;

// Load system settings
$settings = [];
foreach ($pdo->query("SELECT setting_key, setting_value FROM system_settings")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $settings[$r['setting_key']] = $r['setting_value'];
}

// Term list
$terms = array_filter(array_map('trim', explode(',', $settings['term_list'] ?? '1st Term,2nd Term')));

// Academic year range: year_admitted → current year
$current_year  = (int)date('Y');
$year_admitted = (int)($user['year_admitted'] ?? ($current_year - 5));
if ($year_admitted < 2000) $year_admitted = 2000;
$school_years = [];
for ($y = $current_year; $y >= $year_admitted; $y--) $school_years[] = $y . '-' . ($y + 1);

// TOR doc IDs (Transcript of Records, excluding Per Page)
$tor_doc_ids = [];
foreach ($all_docs as $doc) {
    if (stripos($doc['document_name'], 'Transcript of Records') !== false
        && stripos($doc['document_name'], 'Per Page') === false) {
        $tor_doc_ids[] = $doc['id'];
    }
}

$purposes = [
    'Employment', 'Scholarship', 'Further Studies', 'For Board Examination',
    'For Transfer of School', 'Personal Copy', 'Government Requirement', 'Others',
];

$success                  = false;
$error                    = '';
$control_number           = '';
$submitted_payment_method = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $raw_purpose   = trim($_POST['purpose'] ?? '');
    $purpose_other = trim($_POST['purpose_other'] ?? '');
    $purpose       = ($raw_purpose === 'Others' && !empty($purpose_other))
                     ? 'Others: ' . $purpose_other : $raw_purpose;

    $payment_method  = trim($_POST['payment_method'] ?? '');
    $doc_ids         = $_POST['doc_ids'] ?? [];
    $quantities      = $_POST['quantities'] ?? [];
    $tor_copies      = $_POST['tor_copy'] ?? [];
    $school_year_sel = trim($_POST['school_year'] ?? '');
    $term_sel        = trim($_POST['term'] ?? '');
    $allowed_methods = ['Direct Payment (Cashier)', 'GCash', 'Bank Deposit (LandBank)'];

    if ($blocked_for_verification) {
        $error = "Your account is pending approval. You cannot submit new requests yet.";
    } elseif ($pending_feedback_request) {
        $error = "__pending_feedback__";
    } elseif (empty($school_year_sel)) {
        $error = "Please select an academic year.";
    } elseif (empty($term_sel)) {
        $error = "Please select a term.";
    } elseif (empty($raw_purpose)) {
        $error = "Please select a purpose for your request.";
    } elseif ($raw_purpose === 'Others' && empty($purpose_other)) {
        $error = "Please specify your purpose.";
    } elseif (empty($payment_method) || !in_array($payment_method, $allowed_methods)) {
        $error = "Please select a valid payment method.";
    } elseif (empty($doc_ids) || !is_array($doc_ids)) {
        $error = "Please select at least one document.";
    } else {
        // Generate control number
        $date_part  = date('Ymd');
        $cnt        = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE DATE(date_filed) = CURDATE()")->fetchColumn();
        $control_number = $date_part . '-' . str_pad($cnt + 1, 4, '0', STR_PAD_LEFT);

        $total = 0; $items = []; $max_days = 0;
        foreach ($doc_ids as $doc_id) {
            $doc_id = intval($doc_id);
            $qty    = min(20, max(1, intval($quantities[$doc_id] ?? 1)));
            $stm    = $pdo->prepare("SELECT * FROM documents WHERE id = ? AND is_active = 1");
            $stm->execute([$doc_id]);
            $doc = $stm->fetch();
            if ($doc && isDocOrderable($doc, $isGradOrAlumni, $isFirstYear)) {
                $subtotal  = $doc['price'] * $qty;
                $total    += $subtotal;
                $tor_copy  = in_array($doc_id, $tor_doc_ids) ? ($tor_copies[$doc_id] ?? '1st Copy') : null;
                $items[]   = ['doc' => $doc, 'qty' => $qty, 'subtotal' => $subtotal, 'tor_copy' => $tor_copy];
                $doc_max   = intval($doc['processing_max_days'] ?? $doc['processing_days'] ?? 5);
                if ($doc_max > $max_days) $max_days = $doc_max;
            }
        }
        if (empty($items)) {
            $error = "No eligible documents were selected for your account status.";
        } else {

        $tentative = calculateReleaseDate($max_days > 0 ? $max_days : 5);

        $pdo->prepare("
            INSERT INTO requests
                (control_number, user_id, purpose, school_year, term, payment_method, total_amount, tentative_release_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([$control_number, $user_id, $purpose, $school_year_sel, $term_sel, $payment_method, $total, $tentative]);
        $request_id = (int)$pdo->lastInsertId();

        foreach ($items as $item) {
            $pdo->prepare("
                INSERT INTO request_items (request_id, document_id, quantity, unit_price, subtotal, tor_copy)
                VALUES (?, ?, ?, ?, ?, ?)
            ")->execute([$request_id, $item['doc']['id'], $item['qty'], $item['doc']['price'], $item['subtotal'], $item['tor_copy']]);
        }

        $student_name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
        $pdo->prepare("INSERT INTO request_history (request_id, old_status, new_status, changed_by, notes) VALUES (?, ?, ?, ?, ?)")
            ->execute([$request_id, null, 'Submitted', $student_name ?: 'Student', 'Request submitted by student']);

        $docNames = [];
        foreach ($items as $item) {
            $docNames[] = $item['doc']['document_name']
                . ($item['tor_copy'] ? ' (' . $item['tor_copy'] . ')' : '')
                . ' x' . $item['qty'];
        }
        notifyAdminsNewRequest($pdo, [
            'control_number' => $control_number,
            'documents'      => implode(', ', $docNames),
            'total_amount'   => $total,
            'payment_method' => $payment_method,
            'date_filed'     => date('Y-m-d H:i:s'),
        ], [
            'first_name'     => $user['first_name'] ?? '',
            'last_name'      => $user['last_name']  ?? '',
            'student_number' => $user['student_number'] ?? '',
        ]);

        // Show Control Number on first request (#7), then prompt for feedback
        $fb_chk = $pdo->prepare("SELECT COUNT(*) FROM feedback WHERE user_id = ? AND form_type = 'system'");
        $fb_chk->execute([$user_id]);
        $prompt_first_feedback = ((int)$fb_chk->fetchColumn() === 0 && $request_count === 0);

        $submitted_request_id     = $request_id;
        $submitted_payment_method = $payment_method;
        $success = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Request | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <style>
        :root { --pup-red: #6D1A1A; }
        body { font-size: 15px; }
        .section-num { background: var(--pup-red); color: white; width: 24px; height: 24px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; flex-shrink: 0; }
        .section-body { padding: 18px 22px; }

        /* Form controls */
        .form-label { font-size: 13px; font-weight: 600; color: #555; margin-bottom: 4px; }
        .form-control, .form-select { font-size: 14px; border-radius: 4px; border: 1px solid #ccc; padding: 8px 11px; }
        .form-control:focus, .form-select:focus { border-color: var(--pup-red); box-shadow: 0 0 0 2px rgba(109,26,26,0.12); }

        /* Info row (read-only) */
        .info-fields { display: flex; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
        .info-field { flex: 1; min-width: 200px; }
        .info-field label { display: block; font-size: 11px; font-weight: 600; color: #999; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 3px; }
        .info-field .info-val { font-size: 14px; font-weight: 600; color: #333; padding: 8px 11px; background: #f5f5f5; border: 1px solid #e0e0e0; border-radius: 4px; }

        /* Document tabs */
        .doc-tabs { display: flex; gap: 5px; flex-wrap: wrap; margin-bottom: 14px; }
        .doc-tab-btn { background: #f0f0f0; border: 1px solid #ccc; color: #555; padding: 7px 16px; border-radius: 4px; font-size: 13px; cursor: pointer; transition: all 0.2s; min-height: 38px; }
        .doc-tab-btn:hover, .doc-tab-btn.active { background: var(--pup-red); color: white; border-color: var(--pup-red); }
        .doc-category { display: none; }
        .doc-category.active { display: block; }

        /* Document table */
        .doc-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .doc-table thead tr { background: #FBF9F6; }
        .doc-table th { padding: 10px 12px; font-weight: 600; color: #333; border: 1px solid #ddd; font-size: 13px; }
        .doc-table td { padding: 9px 12px; border: 1px solid #eee; vertical-align: middle; }
        .doc-table tbody tr:hover { background: #fafafa; }
        .doc-table input[type="checkbox"] { width: 16px; height: 16px; cursor: pointer; accent-color: var(--pup-red); }

        .qty-input { width: 65px; text-align: center; padding: 5px 7px; border: 1px solid #ccc; border-radius: 4px; font-size: 14px; }
        .qty-input:disabled { background: #f5f5f5; color: #aaa; }

        /* TOR copy selector */
        .tor-copy-wrap { display: none; margin-top: 7px; }
        .tor-copy-wrap.visible { display: block; }
        .tor-copy-wrap select { font-size: 13px; padding: 5px 9px; border-radius: 4px; border: 1px solid #ccc; cursor: pointer; }
        .tor-copy-wrap select:focus { border-color: var(--pup-red); outline: none; }

        /* Totals */
        .totals-row { display: flex; justify-content: flex-end; align-items: center; gap: 20px; margin-top: 16px; padding-top: 14px; border-top: 2px solid #ddd; }
        .totals-label { font-size: 14px; font-weight: 700; color: #555; }
        .totals-amount { font-size: 18px; font-weight: 700; color: var(--pup-red); }

        /* Payment cards */
        .payment-cards { display: flex; gap: 14px; flex-wrap: wrap; }
        .payment-card { flex: 1; min-width: 200px; }
        .payment-card input[type="radio"] { display: none; }
        .payment-card label { display: flex; align-items: flex-start; gap: 14px; border: 2px solid #ddd; border-radius: 8px; padding: 14px 16px; cursor: pointer; transition: all 0.2s; background: #fafafa; min-height: 72px; }
        .payment-card label .pm-icon { font-size: 22px; color: #bbb; flex-shrink: 0; margin-top: 2px; }
        .payment-card label .pm-name { font-size: 14px; font-weight: 700; color: #444; display: block; margin-bottom: 2px; }
        .payment-card label .pm-desc { font-size: 12px; color: #888; display: block; line-height: 1.4; }
        .payment-card input[type="radio"]:checked + label { border-color: var(--pup-red); background: #fff5f5; }
        .payment-card input[type="radio"]:checked + label .pm-icon { color: var(--pup-red); }
        .payment-card input[type="radio"]:checked + label .pm-name { color: var(--pup-red); }

        /* Payment detail panel */
        .pm-detail { display: none; margin-top: 14px; border-radius: 6px; padding: 14px 18px; }
        .pm-detail.show { display: block; }
        .pm-detail.cashier-bg { background: #f5f5f5; border: 1px solid #ddd; }
        .pm-detail.gcash-bg   { background: #f0f8ff; border: 1px solid #bde0ff; }
        .pm-detail.bank-bg    { background: #fffbf0; border: 1px solid #ffe08a; }
        .pm-row { display: flex; padding: 6px 0; border-bottom: 1px solid rgba(0,0,0,0.06); font-size: 13px; }
        .pm-row:last-child { border-bottom: none; }
        .pm-label { width: 160px; min-width: 160px; font-weight: 600; color: #555; }
        .pm-val { color: #333; flex: 1; }
        .pm-qr img { max-width: 160px; border: 1px solid #ddd; border-radius: 4px; padding: 6px; background: white; cursor: zoom-in; display: block; margin-top: 6px; }
        .pm-qr .qr-hint { font-size: 11px; color: #aaa; margin-top: 4px; }

        /* Submit */
        .btn-submit-req { background: var(--pup-red); color: white; border: none; padding: 13px 36px; border-radius: 5px; font-size: 15px; font-weight: 600; cursor: pointer; transition: background 0.2s; min-height: 48px; }
        .btn-submit-req:hover { background: #8B2020; }

        /* Success */
        .success-box { background: #eaf4e8; border: 1px solid #b8ddb4; border-radius: 6px; padding: 28px; text-align: center; }
        .success-box h4 { color: var(--status-success); }
        .control-num { font-size: 22px; font-weight: 700; color: var(--pup-red); margin: 10px 0; }

        /* Modals */
        .summary-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .summary-table th { background: #f5f5f5; padding: 8px 12px; font-size: 13px; color: #555; border-bottom: 1px solid #ddd; }
        .summary-table td { padding: 8px 12px; border-bottom: 1px solid #f0f0f0; }
        .summary-total-row td { font-weight: 700; font-size: 15px; background: #fff5f5; color: var(--pup-red); border-top: 2px solid #ddd; }

        /* QR lightbox */
        #qrLightbox { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.78); z-index: 9999; align-items: center; justify-content: center; cursor: zoom-out; }
        #qrLightbox.show { display: flex; }
        #qrLightbox img { max-width: 90vw; max-height: 90vh; border-radius: 8px; }

        .hint-text { font-size: 13px; color: #777; margin-bottom: 8px; }
        .scroll-hint { display: none; font-size: 12px; color: #aaa; text-align: center; margin-bottom: 4px; }

        @media (max-width: 600px) {
            .doc-table-wrapper { overflow-x: auto; -webkit-overflow-scrolling: touch; }
            .doc-table { min-width: 480px; }
            .doc-table th, .doc-table td { font-size: 13px; padding: 7px 9px; }
            .scroll-hint { display: block; }
            .payment-cards { flex-direction: column; }
            .payment-card { min-width: 100%; }
            .content-wrapper { padding: 0 10px 40px; }
            .info-fields { flex-direction: column; }
        }
    </style>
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
        <li class="nav-item"><a class="nav-link active" href="new_request.php"><i class="fas fa-plus-circle"></i> New Request</a></li>
        <li class="nav-item"><a class="nav-link" href="requests.php"><i class="fas fa-list"></i> Requests</a></li>
        <li class="nav-item"><a class="nav-link" href="feedback.php"><i class="fas fa-star"></i> Feedback</a></li>
        <li class="nav-item"><a class="nav-link" href="account_settings.php"><i class="fas fa-cog"></i> Account Settings</a></li>
    </ul>
</div>

<div class="content-wrapper">

<?php if ($blocked_for_verification): ?>
    <div class="alert alert-warning py-3 mb-3" style="font-size:14px; font-weight:600;">
        <i class="fas fa-ban me-2"></i>
        Your account is pending verification. You cannot submit new requests until the Registrar approves your account.
    </div>

<?php elseif ($error === '__pending_feedback__' || ($pending_feedback_request && !$success)): ?>
    <div class="alert alert-warning py-3 mb-3" style="font-size:14px;">
        <i class="fas fa-exclamation-triangle me-2"></i>
        <strong>Feedback required before submitting a new request.</strong><br>
        Please complete the feedback for your request
        <strong><?= htmlspecialchars($pending_feedback_request['control_number']) ?></strong>
        (<?= htmlspecialchars($pending_feedback_request['request_status']) ?>).
        <a href="feedback.php?request_id=<?= (int)$pending_feedback_request['id'] ?>"
           class="btn btn-sm ms-2 mt-1" style="background:var(--pup-gold); color:#333; font-size:13px; font-weight:600; border:none;">
            <i class="fas fa-star me-1"></i> Give Feedback
        </a>
    </div>

<?php elseif (!empty($error) && $error !== '__pending_feedback__'): ?>
    <div class="alert alert-danger py-2 mb-3" style="font-size:14px;">
        <i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($error) ?>
    </div>
<?php endif; ?>

<?php if ($success): ?>
<div class="section-card">
    <div class="section-header">
        <i class="fas fa-check-circle" style="color:var(--status-success);"></i> Request Submitted
    </div>
    <div class="section-body">
        <div class="success-box">
            <i class="fas fa-check-circle" style="color:var(--status-success);"></i>
            <h4 class="mt-3">Request Submitted Successfully!</h4>
            <div class="control-num"><?= htmlspecialchars($control_number) ?></div>
            <p style="color:#555; font-size:14px;">Follow the steps in the popup to complete your payment.</p>
        </div>
    </div>
</div>

<?php elseif (!$blocked_for_verification && !$pending_feedback_request): ?>

<form method="POST" action="" id="requestForm">
    <?= csrf_field() ?>

    <div class="section-card">
        <div class="section-body">

    <!-- ═══════════════════════════════════
         SECTION 1 — DOCUMENTS
    ═══════════════════════════════════ -->
        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="section-num">1</span>
            <h5 class="mb-0">Documents</h5>
        </div>

            <!-- Student info (read-only) -->
            <div class="info-fields">
                <div class="info-field">
                    <label>Program / Course</label>
                    <div class="info-val"><?= htmlspecialchars($user['course'] ?? '—') ?></div>
                </div>
                <div class="info-field">
                    <label>Student Type</label>
                    <div class="info-val"><?= htmlspecialchars($user['program_status'] ?? '—') ?> Student</div>
                </div>
            </div>

            <!-- Academic Year + Term -->
            <div class="row g-3 mb-4">
                <div class="col-md-5">
                    <label class="form-label">Academic Year <span style="color:var(--pup-red);">*</span></label>
                    <select name="school_year" class="form-select" required>
                        <option value="">— Select Academic Year —</option>
                        <?php foreach ($school_years as $sy): ?>
                            <option value="<?= htmlspecialchars($sy) ?>"
                                <?= (isset($_POST['school_year']) && $_POST['school_year'] === $sy) ? 'selected' : '' ?>>
                                A.Y. <?= htmlspecialchars($sy) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Term <span style="color:var(--pup-red);">*</span></label>
                    <select name="term" class="form-select" required>
                        <option value="">— Select Term —</option>
                        <?php foreach ($terms as $t): ?>
                            <option value="<?= htmlspecialchars($t) ?>"
                                <?= (isset($_POST['term']) && $_POST['term'] === $t) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($t) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="hint-text mt-1">A different term requires a separate request.</div>
                </div>
            </div>

            <!-- Document tabs -->
            <div class="doc-tabs">
                <?php $first = true; foreach ($categories as $cat => $docs): ?>
                    <button type="button"
                        class="doc-tab-btn <?= $first ? 'active' : '' ?>"
                        onclick="showCategory('<?= htmlspecialchars(str_replace("'", "\\'", $cat)) ?>', this)">
                        <?= htmlspecialchars($cat) ?>
                    </button>
                <?php $first = false; endforeach; ?>
            </div>

            <p class="hint-text">* Processing time may vary depending on request load, number of documents, and year of admission.</p>
            <p class="hint-text">** Price may change without prior notice. The Office may request additional payment when needed.</p>

            <?php $first = true; foreach ($categories as $cat => $docs): ?>
            <div class="doc-category <?= $first ? 'active' : '' ?>"
                 id="cat-<?= htmlspecialchars(str_replace(' ', '_', $cat)) ?>">
                <p class="scroll-hint"><i class="fas fa-arrows-alt-h me-1"></i>Scroll to see all columns</p>
                <div class="doc-table-wrapper">
                <table class="doc-table">
                    <thead>
                        <tr>
                            <th style="width:36px;"></th>
                            <th>Document</th>
                            <th style="width:170px;">Processing Time*</th>
                            <th style="width:85px;">Qty</th>
                            <th style="width:110px;">Price**</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($docs as $doc):
                            $isTOR = in_array($doc['id'], $tor_doc_ids);
                            $min   = intval($doc['processing_min_days'] ?? $doc['processing_days'] ?? 1);
                            $max   = intval($doc['processing_max_days'] ?? $doc['processing_days'] ?? 1);
                            $proc  = $min === $max
                                   ? $min . ' working day' . ($min > 1 ? 's' : '')
                                   : $min . '–' . $max . ' working days';
                        ?>
                        <tr onclick="rowClickDoc(<?= $doc['id'] ?>)" style="cursor:pointer;">
                            <td style="text-align:center;">
                                <input type="checkbox" name="doc_ids[]"
                                    value="<?= $doc['id'] ?>"
                                    id="doc_<?= $doc['id'] ?>"
                                    onclick="event.stopPropagation(); toggleDoc(<?= $doc['id'] ?>, <?= $isTOR ? 'true' : 'false' ?>)">
                            </td>
                            <td>
                                <?= htmlspecialchars($doc['document_name']) ?>
                                <?php if ($isTOR): ?>
                                <div class="tor-copy-wrap" id="tor_wrap_<?= $doc['id'] ?>">
                                    <select name="tor_copy[<?= $doc['id'] ?>]"
                                            id="tor_copy_<?= $doc['id'] ?>"
                                            onclick="event.stopPropagation()">
                                        <option value="1st Copy">1st Copy</option>
                                        <option value="2nd Copy">2nd Copy</option>
                                    </select>
                                    <span style="font-size:12px; color:#888; margin-left:6px;">Select copy</span>
                                </div>
                                <?php endif; ?>
                            </td>
                            <td><?= $proc ?></td>
                            <td>
                                <input type="number" name="quantities[<?= $doc['id'] ?>]"
                                    id="qty_<?= $doc['id'] ?>"
                                    class="qty-input" value="1" min="1" max="20"
                                    disabled
                                    onclick="event.stopPropagation()"
                                    oninput="validateQty(this); updateTotal();">
                            </td>
                            <td style="text-align:right;">
                                &#8369; <span id="price_<?= $doc['id'] ?>"><?= number_format($doc['price'], 2) ?></span>
                                <input type="hidden" id="unitprice_<?= $doc['id'] ?>" value="<?= $doc['price'] ?>">
                                <input type="hidden" id="docname_<?= $doc['id'] ?>"   value="<?= htmlspecialchars($doc['document_name']) ?>">
                                <input type="hidden" id="maxdays_<?= $doc['id'] ?>"   value="<?= intval($doc['processing_max_days'] ?? $doc['processing_days'] ?? 5) ?>">
                                <input type="hidden" id="istor_<?= $doc['id'] ?>"     value="<?= $isTOR ? '1' : '0' ?>">
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>
            <?php $first = false; endforeach; ?>

            <div class="totals-row">
                <span class="totals-label">TOTAL AMOUNT:</span>
                <span class="totals-amount">&#8369; <span id="grandTotal">0.00</span></span>
            </div>

    <!-- ═══════════════════════════════════
         SECTION 2 — PURPOSE
    ═══════════════════════════════════ -->
        <hr class="my-3">
        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="section-num">2</span>
            <h5 class="mb-0">Purpose of Request</h5>
        </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Purpose <span style="color:var(--pup-red);">*</span></label>
                    <select name="purpose" class="form-select" id="purposeSelect" required>
                        <option value="">— Select Purpose —</option>
                        <?php foreach ($purposes as $p): ?>
                            <option value="<?= htmlspecialchars($p) ?>"
                                <?= (isset($_POST['purpose']) && $_POST['purpose'] === $p) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($p) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6" id="othersBox" style="display:none;">
                    <label class="form-label">Please specify <span style="color:var(--pup-red);">*</span></label>
                    <input type="text" name="purpose_other" id="purposeOtherInput" class="form-control"
                        placeholder="Describe your purpose..."
                        value="<?= htmlspecialchars($_POST['purpose_other'] ?? '') ?>">
                </div>
            </div>

    <!-- ═══════════════════════════════════
         SECTION 3 — PAYMENT METHOD
    ═══════════════════════════════════ -->
        <hr class="my-3">
        <div class="d-flex align-items-center gap-2 mb-3">
            <span class="section-num">3</span>
            <h5 class="mb-0">Payment Method</h5>
        </div>

            <div class="payment-cards">
                <div class="payment-card">
                    <input type="radio" name="payment_method" id="pm_cashier"
                        value="Direct Payment (Cashier)"
                        onchange="showPaymentDetail()"
                        <?= (isset($_POST['payment_method']) && $_POST['payment_method'] === 'Direct Payment (Cashier)') ? 'checked' : '' ?>>
                    <label for="pm_cashier">
                        <i class="fas fa-cash-register pm-icon"></i>
                        <span>
                            <span class="pm-name">Direct Payment (Cashier)</span>
                            <span class="pm-desc">Pay in person at the PUP Biñan Cashier's Office. Official receipt issued on the spot.</span>
                        </span>
                    </label>
                </div>
                <div class="payment-card">
                    <input type="radio" name="payment_method" id="pm_gcash"
                        value="GCash"
                        onchange="showPaymentDetail()"
                        <?= (isset($_POST['payment_method']) && $_POST['payment_method'] === 'GCash') ? 'checked' : '' ?>>
                    <label for="pm_gcash">
                        <i class="fas fa-mobile-alt pm-icon"></i>
                        <span>
                            <span class="pm-name">GCash</span>
                            <span class="pm-desc">Send payment via GCash. Upload your screenshot in the Requests tab after paying.</span>
                        </span>
                    </label>
                </div>
                <div class="payment-card">
                    <input type="radio" name="payment_method" id="pm_bank"
                        value="Bank Deposit (LandBank)"
                        onchange="showPaymentDetail()"
                        <?= (isset($_POST['payment_method']) && $_POST['payment_method'] === 'Bank Deposit (LandBank)') ? 'checked' : '' ?>>
                    <label for="pm_bank">
                        <i class="fas fa-university pm-icon"></i>
                        <span>
                            <span class="pm-name">Bank Deposit (LandBank)</span>
                            <span class="pm-desc">Deposit to the LandBank account. Upload your deposit slip in the Requests tab.</span>
                        </span>
                    </label>
                </div>
            </div>

            <!-- Cashier detail -->
            <div id="pmDetail_cashier" class="pm-detail cashier-bg">
                <div class="pm-row">
                    <span class="pm-label"><i class="fas fa-map-marker-alt me-1"></i> Where to pay</span>
                    <span class="pm-val">PUP Biñan Cashier's Office<br>
                        <small style="color:#888;"><?= htmlspecialchars($settings['office_hours'] ?? 'Monday to Friday, 8:00 AM – 5:00 PM') ?></small>
                    </span>
                </div>
                <div class="pm-row">
                    <span class="pm-label"><i class="fas fa-receipt me-1"></i> After paying</span>
                    <span class="pm-val">Upload your official receipt photo in the <strong>Requests</strong> tab.</span>
                </div>
            </div>

            <!-- GCash detail -->
            <div id="pmDetail_gcash" class="pm-detail gcash-bg">
                <?php if (!empty($settings['gcash_number'])): ?>
                <div class="pm-row">
                    <span class="pm-label"><i class="fas fa-mobile-alt me-1"></i> GCash Number</span>
                    <span class="pm-val"><strong style="font-size:16px;"><?= htmlspecialchars($settings['gcash_number']) ?></strong></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($settings['gcash_qr_path'])): ?>
                <div class="pm-row">
                    <span class="pm-label"><i class="fas fa-qrcode me-1"></i> QR Code</span>
                    <span class="pm-val">
                        <div class="pm-qr">
                            <img src="<?= htmlspecialchars($settings['gcash_qr_path']) ?>"
                                 alt="GCash QR Code" onclick="showQR(this.src)" title="Click to enlarge">
                            <div class="qr-hint"><i class="fas fa-search-plus me-1"></i>Click to enlarge</div>
                        </div>
                    </span>
                </div>
                <?php endif; ?>
                <div class="pm-row">
                    <span class="pm-label"><i class="fas fa-upload me-1"></i> After paying</span>
                    <span class="pm-val">Upload your GCash screenshot in the <strong>Requests</strong> tab.</span>
                </div>
            </div>

            <!-- Bank detail -->
            <div id="pmDetail_bank" class="pm-detail bank-bg">
                <?php if (!empty($settings['bank_name'])): ?>
                <div class="pm-row">
                    <span class="pm-label"><i class="fas fa-university me-1"></i> Bank</span>
                    <span class="pm-val"><strong><?= htmlspecialchars($settings['bank_name']) ?></strong></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($settings['bank_account_name'])): ?>
                <div class="pm-row">
                    <span class="pm-label"><i class="fas fa-user me-1"></i> Account Name</span>
                    <span class="pm-val"><?= htmlspecialchars($settings['bank_account_name']) ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($settings['bank_account_number'])): ?>
                <div class="pm-row">
                    <span class="pm-label"><i class="fas fa-hashtag me-1"></i> Account Number</span>
                    <span class="pm-val"><strong style="font-size:16px; letter-spacing:1px;"><?= htmlspecialchars($settings['bank_account_number']) ?></strong></span>
                </div>
                <?php endif; ?>
                <div class="pm-row">
                    <span class="pm-label"><i class="fas fa-upload me-1"></i> After depositing</span>
                    <span class="pm-val">Upload your deposit slip in the <strong>Requests</strong> tab.</span>
                </div>
            </div>

        </div><!-- /.section-body (outer canvas) -->
    </div><!-- /.section-card (outer canvas) -->

    <div class="text-end">
        <button type="button" class="btn-submit-req" onclick="openOrderSummary()">
            <i class="fas fa-paper-plane me-2"></i>Review &amp; Submit
        </button>
    </div>
</form>

<?php endif; ?>
</div>

<div class="footer-pup">
    &copy; <?= date('Y') ?> Polytechnic University of the Philippines &ndash; Biñan Campus |
    <a href="https://www.pup.edu.ph/terms/" target="_blank" rel="noopener noreferrer">Terms of Use</a> |
    <a href="https://www.pup.edu.ph/privacy/" target="_blank" rel="noopener noreferrer">Privacy Statement</a>
</div>

<!-- ═══════ Order Summary Modal ═══════ -->
<div class="modal fade" id="orderSummaryModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title"><i class="fas fa-file-alt me-2"></i>Review Your Request</h6>
            </div>
            <div class="modal-body" style="font-size:14px; padding:0;">
                <div style="padding:16px 20px; border-bottom:1px solid #eee;">
                    <div class="row g-3">
                        <div class="col-sm-3">
                            <div style="font-size:11px; color:#888; font-weight:600; text-transform:uppercase;">Academic Year</div>
                            <div id="summaryAY" style="font-weight:600; color:#333; margin-top:2px;"></div>
                        </div>
                        <div class="col-sm-2">
                            <div style="font-size:11px; color:#888; font-weight:600; text-transform:uppercase;">Term</div>
                            <div id="summaryTerm" style="font-weight:600; color:#333; margin-top:2px;"></div>
                        </div>
                        <div class="col-sm-3">
                            <div style="font-size:11px; color:#888; font-weight:600; text-transform:uppercase;">Purpose</div>
                            <div id="summaryPurpose" style="font-weight:600; color:#333; margin-top:2px;"></div>
                        </div>
                        <div class="col-sm-2">
                            <div style="font-size:11px; color:#888; font-weight:600; text-transform:uppercase;">Payment</div>
                            <div id="summaryPayment" style="font-weight:600; color:#333; margin-top:2px;"></div>
                        </div>
                        <div class="col-sm-2">
                            <div style="font-size:11px; color:#888; font-weight:600; text-transform:uppercase;">Est. Release</div>
                            <div id="summaryRelease" style="font-weight:600; color:var(--pup-red); margin-top:2px;"></div>
                        </div>
                    </div>
                </div>
                <div style="padding:16px 20px;">
                    <table class="summary-table">
                        <thead>
                            <tr>
                                <th>Document</th>
                                <th style="width:85px; text-align:center;">Qty</th>
                                <th style="width:110px; text-align:right;">Unit Price</th>
                                <th style="width:120px; text-align:right;">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody id="summaryItems"></tbody>
                        <tfoot>
                            <tr class="summary-total-row">
                                <td colspan="3" style="text-align:right;">TOTAL</td>
                                <td style="text-align:right;">&#8369; <span id="summaryTotal"></span></td>
                            </tr>
                        </tfoot>
                    </table>
                    <div id="summaryNotice" class="alert alert-info py-2 mt-3 mb-0" style="font-size:13px;"></div>
                </div>
            </div>
            <div class="modal-footer" style="gap:8px;">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-edit me-1"></i> Edit
                </button>
                <button type="button" class="btn btn-sm"
                    style="background:var(--pup-red); color:white; font-weight:600; padding:8px 24px;"
                    onclick="confirmSubmit()">
                    <i class="fas fa-check me-1"></i> Confirm &amp; Submit
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ═══════ What's Next Modal ═══════ -->
<div class="modal fade" id="whatsNextModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content overflow-hidden" style="border-radius:0.75rem;border:0;">
            <div class="modal-body p-0" style="font-size:0.9rem;">
                <div class="ticket-top" style="border-radius:0;">
                    <div class="d-flex align-items-center justify-content-center gap-2 mb-2" style="font-size:0.95rem;font-weight:700;">
                        <i class="fas fa-check-circle"></i> Request Submitted!
                    </div>
                    <div class="ticket-label">Your Control Number</div>
                    <div class="ticket-number" id="ticketCtrlNum"><?= htmlspecialchars($control_number) ?></div>
                    <button type="button" class="btn btn-gold btn-sm" id="btnCopyCtrl" onclick="navigator.clipboard?.writeText(document.getElementById('ticketCtrlNum').textContent.trim()).then(()=>{this.innerHTML='<i class=\'fas fa-check\'></i> Copied';setTimeout(()=>{this.innerHTML='<i class=\'fas fa-copy\'></i> Copy number';},1800);})">
                        <i class="fas fa-copy"></i> Copy number
                    </button>
                </div>
                <div style="border-top:2px dashed #E7E2DC; margin:0 1.25rem;"></div>
                <div class="p-4">
                    <?php if ($submitted_payment_method === 'GCash'): ?>
                    <div class="p-3 rounded border mb-3 text-center" style="background:#FAF8F5;">
                        <?php if (!empty($settings['gcash_number'])): ?>
                            <div class="small text-muted">GCash Number</div>
                            <div class="fw-bold fs-5 mb-2" style="color:var(--pup-maroon);"><?= htmlspecialchars($settings['gcash_number']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($settings['gcash_qr_path'])): ?>
                            <img src="<?= htmlspecialchars($settings['gcash_qr_path']) ?>" alt="GCash QR Code" style="max-width:150px; border-radius:0.5rem; border:1px solid #E7E2DC; cursor:pointer;" onclick="showQR(this.src)">
                            <div class="text-muted mt-1" style="font-size:0.75rem;">Click QR to enlarge</div>
                        <?php endif; ?>
                    </div>
                    <?php elseif ($submitted_payment_method === 'Bank Deposit (LandBank)'): ?>
                    <div class="p-3 rounded border mb-3 small" style="background:#FAF8F5;">
                        <?php if (!empty($settings['bank_name'])): ?><div><strong>Bank:</strong> <?= htmlspecialchars($settings['bank_name']) ?></div><?php endif; ?>
                        <?php if (!empty($settings['bank_account_name'])): ?><div><strong>Account Name:</strong> <?= htmlspecialchars($settings['bank_account_name']) ?></div><?php endif; ?>
                        <?php if (!empty($settings['bank_account_number'])): ?><div><strong>Account Number:</strong> <span class="fw-bold" style="color:var(--pup-maroon);"><?= htmlspecialchars($settings['bank_account_number']) ?></span></div><?php endif; ?>
                    </div>
                    <?php elseif ($submitted_payment_method === 'Direct Payment (Cashier)'): ?>
                    <div class="p-3 rounded border mb-3 small" style="background:#FAF8F5;">
                        <strong>PUP Biñan Cashier's Office</strong><br>
                        <span class="text-muted"><?= htmlspecialchars($settings['office_hours'] ?? 'Monday to Friday, 8:00 AM – 5:00 PM') ?></span>
                    </div>
                    <?php endif; ?>
                    <p class="small text-muted mb-2">Keep this control number for payment and pickup. Pay via Cashier, GCash, or LandBank and upload your receipt in My Requests.</p>
                    <ol id="whatsNextSteps" style="padding-left:1.25rem; margin:0; line-height:1.7; font-size:0.85rem;">
                        <li id="wnStep1" class="mb-1"></li>
                        <li id="wnStep2" class="mb-1"></li>
                        <li class="mb-1">Upload your proof of payment &amp; reference number in the <strong>Requests</strong> tab.</li>
                        <li>Once marked <strong>Ready for Pickup</strong>, visit the Registrar's Office with a valid ID and your control number.</li>
                    </ol>
                </div>
            </div>
            <div class="modal-footer" style="justify-content:center; gap:0.5rem; background:#FAF8F5; border-top:1px solid #E7E2DC;">
                <?php if (!empty($submitted_request_id)): ?>
                <a href="request_form.php?id=<?= (int)$submitted_request_id ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-secondary" style="font-size:14px;">
                    <i class="fas fa-print me-1"></i> Request Form / Payment Slip
                </a>
                <?php endif; ?>
                <?php if (!empty($prompt_first_feedback)): ?>
                <a href="feedback.php?from=request&control=<?= urlencode($control_number) ?>" class="btn" style="background:var(--pup-red); color:white; font-weight:600; padding:9px 24px; font-size:14px;">
                    <i class="fas fa-star me-1"></i> Continue to Feedback
                </a>
                <?php else: ?>
                <a href="requests.php" class="btn" style="background:var(--pup-red); color:white; font-weight:600; padding:9px 28px; font-size:14px;">
                    <i class="fas fa-list me-1"></i> Go to My Requests
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- QR Lightbox -->
<div id="qrLightbox" onclick="this.classList.remove('show')">
    <img id="qrLightboxImg" src="" alt="GCash QR Code">
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/ui-dialogs.js"></script>
<script>
const wnMethod  = <?= json_encode($submitted_payment_method) ?>;
const torDocIds = <?= json_encode(array_map('intval', $tor_doc_ids)) ?>;

// Student eligibility context (injected server-side)
const studentStatus      = <?= json_encode(strtolower(trim($user['program_status'] ?? ''))) ?>;
const studentYearAdmitted = <?= json_encode((int)($user['year_admitted'] ?? 0)) ?>;
const currentYear        = <?= date('Y') ?>;
const isGradOrAlumni     = ['graduate', 'graduated', 'alumni'].includes(studentStatus);
const isFirstYearUndergrad = (studentYearAdmitted >= currentYear) && (studentStatus === 'undergraduate');

// Per-document ineligibility reasons (keyed by doc id)
const docIneligibleReasons = {};
<?php foreach ($all_docs as $doc):
    $name   = $doc['document_name'] ?? '';
    $docId  = (int)$doc['id'];
    $reason = '';
    if (stripos($name, 'Diploma') !== false) {
        $reason = 'Only available to graduates and alumni.';
    } elseif (stripos($name, 'Transcript of Records') !== false && stripos($name, 'Per Page') === false) {
        $reason = 'Not available to first-year undergraduate students.';
    } elseif (stripos($name, 'CAV') !== false) {
        $reason = 'Only available to graduates and alumni.';
    } elseif (stripos($name, 'Honorable Dismissal') !== false) {
        $reason = 'Only available to currently enrolled students.';
    }
    if ($reason !== ''):
?>
docIneligibleReasons[<?= $docId ?>] = <?= json_encode($reason) ?>;
<?php endif; endforeach; ?>

const wnSteps = {
    'Direct Payment (Cashier)': [
        'Proceed to the PUP Biñan Cashier\'s Office to pay. You may pay in cash or via GCash at the cashier\'s terminal.',
        'The cashier will issue you a stamped official receipt. This is your proof of payment.'
    ],
    'GCash': [
        'Send the exact payment amount to the GCash number shown above. Take a clear screenshot of the confirmed transaction.',
        'Present your GCash screenshot at the Cashier\'s Office to receive a stamped official receipt.'
    ],
    'Bank Deposit (LandBank)': [
        'Deposit the exact amount to the LandBank account shown above. Keep your deposit slip.',
        'Present your deposit slip at the Cashier\'s Office to receive a stamped official receipt.'
    ]
};

document.addEventListener('DOMContentLoaded', function () {
    <?php if ($success): ?>
    const s = wnSteps[wnMethod] || wnSteps['Direct Payment (Cashier)'];
    document.getElementById('wnStep1').textContent = s[0];
    document.getElementById('wnStep2').textContent = s[1];
    bootstrap.Modal.getOrCreateInstance(document.getElementById('whatsNextModal')).show();
    <?php endif; ?>

    // Restore Others box on POST back
    if (document.getElementById('purposeSelect').value === 'Others') {
        document.getElementById('othersBox').style.display = 'block';
        document.getElementById('purposeOtherInput').required = true;
    }
    showPaymentDetail();
    applyEligibilityRestrictions();
});

function showCategory(cat, btn) {
    document.querySelectorAll('.doc-category').forEach(el => el.classList.remove('active'));
    document.querySelectorAll('.doc-tab-btn').forEach(el => el.classList.remove('active'));
    document.getElementById('cat-' + cat.replace(/ /g, '_')).classList.add('active');
    btn.classList.add('active');
}

function validateQty(input) {
    let v = parseInt(input.value);
    if (isNaN(v) || v < 1) v = 1;
    if (v > 20) v = 20;
    input.value = v;
}

// Apply eligibility restrictions to document rows based on student status
function applyEligibilityRestrictions() {
    document.querySelectorAll('input[name="doc_ids[]"]').forEach(cb => {
        const docId  = parseInt(cb.value);
        const reason = docIneligibleReasons[docId];
        if (!reason) return;

        let ineligible = false;
        // Diploma / CAV: grad or alumni only
        const name = (document.getElementById('docname_' + docId)?.value || '').toLowerCase();
        if (name.includes('diploma') || name.includes('cav')) {
            ineligible = !isGradOrAlumni;
        }
        // TOR (non-per-page): not for 1st-year undergrad
        if (name.includes('transcript of records') && !name.includes('per page')) {
            ineligible = isFirstYearUndergrad;
        }
        // Honorable Dismissal: enrolled only (not grad/alumni)
        if (name.includes('honorable dismissal')) {
            ineligible = isGradOrAlumni;
        }

        if (ineligible) {
            cb.disabled  = true;
            cb.checked   = false;
            const row    = cb.closest('tr');
            if (row) {
                row.style.opacity       = '0.5';
                row.style.pointerEvents = 'none';
                row.title               = reason;
                row.onclick             = null;
            }
            const qty = document.getElementById('qty_' + docId);
            if (qty) qty.disabled = true;
        }
    });
}

function rowClickDoc(docId) {
    const cb   = document.getElementById('doc_' + docId);
    if (cb.disabled) return;
    cb.checked = !cb.checked;
    toggleDoc(docId, torDocIds.includes(parseInt(docId)));
}

function toggleDoc(docId, isTOR) {
    const cb  = document.getElementById('doc_' + docId);
    const qty = document.getElementById('qty_' + docId);
    qty.disabled = !cb.checked;
    if (!cb.checked) qty.value = 1;
    if (isTOR) {
        const wrap = document.getElementById('tor_wrap_' + docId);
        if (wrap) wrap.classList.toggle('visible', cb.checked);
    }
    updateTotal();
}

function updateTotal() {
    let total = 0;
    document.querySelectorAll('input[name="doc_ids[]"]').forEach(cb => {
        if (!cb.checked) return;
        const id    = cb.value;
        const price = parseFloat(document.getElementById('unitprice_' + id).value);
        let qty     = parseInt(document.getElementById('qty_' + id).value);
        if (isNaN(qty) || qty < 1) qty = 1;
        if (qty > 20) qty = 20;
        total += price * qty;
    });
    document.getElementById('grandTotal').textContent = total.toFixed(2);
}

function showPaymentDetail() {
    ['cashier','gcash','bank'].forEach(k => {
        document.getElementById('pmDetail_' + k)?.classList.remove('show');
    });
    const checked = document.querySelector('input[name="payment_method"]:checked');
    if (!checked) return;
    const map = { 'Direct Payment (Cashier)': 'cashier', 'GCash': 'gcash', 'Bank Deposit (LandBank)': 'bank' };
    const key = map[checked.value];
    if (key) document.getElementById('pmDetail_' + key).classList.add('show');
}

document.getElementById('purposeSelect')?.addEventListener('change', function () {
    const show = this.value === 'Others';
    document.getElementById('othersBox').style.display = show ? 'block' : 'none';
    document.getElementById('purposeOtherInput').required = show;
});

function showQR(src) {
    document.getElementById('qrLightboxImg').src = src;
    document.getElementById('qrLightbox').classList.add('show');
}

function addWorkingDays(n) {
    const d = new Date();
    let added = 0;
    while (added < n) {
        d.setDate(d.getDate() + 1);
        const dow = d.getDay();
        if (dow !== 0 && dow !== 6) added++;
    }
    while (d.getDay() === 0 || d.getDay() === 6) d.setDate(d.getDate() + 1);
    return d;
}

function openOrderSummary() {
    const form       = document.getElementById('requestForm');
    const aySel      = form.querySelector('select[name="school_year"]');
    const termSel    = form.querySelector('select[name="term"]');
    const purpSel    = document.getElementById('purposeSelect');
    const otherInp   = document.getElementById('purposeOtherInput');
    const pmRadio    = form.querySelector('input[name="payment_method"]:checked');

    if (!aySel?.value)   { UI.alert({ title: 'Notice', message: 'Please select an academic year.', type: 'warning' }); aySel?.focus(); return; }
    if (!termSel?.value) { UI.alert({ title: 'Notice', message: 'Please select a term.', type: 'warning' }); termSel?.focus(); return; }
    if (!purpSel?.value) { UI.alert({ title: 'Notice', message: 'Please select a purpose.', type: 'warning' }); purpSel?.focus(); return; }
    if (purpSel.value === 'Others' && !otherInp?.value.trim()) {
        UI.alert({ title: 'Notice', message: 'Please specify your purpose.', type: 'warning' }); otherInp?.focus(); return;
    }
    if (!pmRadio) { UI.alert({ title: 'Notice', message: 'Please select a payment method.', type: 'warning' }); return; }

    const sel = [...form.querySelectorAll('input[name="doc_ids[]"]:checked')];
    if (sel.length === 0) { UI.alert({ title: 'Notice', message: 'Please select at least one document.', type: 'warning' }); return; }

    const displayPurpose = (purpSel.value === 'Others' && otherInp?.value.trim())
        ? 'Others: ' + otherInp.value.trim() : purpSel.value;

    let total = 0, rows = '', maxDays = 0;
    sel.forEach(cb => {
        const id    = cb.value;
        const name  = document.getElementById('docname_' + id).value;
        const price = parseFloat(document.getElementById('unitprice_' + id).value);
        let qty     = parseInt(document.getElementById('qty_' + id).value);
        if (isNaN(qty) || qty < 1) qty = 1;
        if (qty > 20) qty = 20;
        const sub   = price * qty;
        const dMax  = parseInt(document.getElementById('maxdays_' + id).value) || 5;
        const isTOR = document.getElementById('istor_' + id).value === '1';
        let torLbl  = '';
        if (isTOR) {
            const ts = document.getElementById('tor_copy_' + id);
            if (ts) torLbl = ' (' + ts.value + ')';
        }
        total += sub;
        if (dMax > maxDays) maxDays = dMax;
        rows += `<tr>
            <td>${name}${torLbl}</td>
            <td style="text-align:center;">${qty}</td>
            <td style="text-align:right;">&#8369; ${price.toFixed(2)}</td>
            <td style="text-align:right;">&#8369; ${sub.toFixed(2)}</td>
        </tr>`;
    });

    const relDate = addWorkingDays(maxDays);
    const relFmt  = relDate.toLocaleDateString('en-PH', { year:'numeric', month:'long', day:'numeric' });

    document.getElementById('summaryAY').textContent      = 'A.Y. ' + aySel.value;
    document.getElementById('summaryTerm').textContent    = termSel.value;
    document.getElementById('summaryPurpose').textContent = displayPurpose;
    document.getElementById('summaryPayment').textContent = pmRadio.value;
    document.getElementById('summaryRelease').textContent = relFmt;
    document.getElementById('summaryItems').innerHTML     = rows;
    document.getElementById('summaryTotal').textContent   = total.toFixed(2);

    const notices = {
        'Direct Payment (Cashier)': '<i class="fas fa-cash-register me-1"></i> Pay at the PUP Biñan Cashier\'s Office, then upload your receipt in the Requests tab.',
        'GCash':                    '<i class="fas fa-mobile-alt me-1"></i> Send payment via GCash, then upload your screenshot in the Requests tab.',
        'Bank Deposit (LandBank)':  '<i class="fas fa-university me-1"></i> Deposit to LandBank, then upload your deposit slip in the Requests tab.',
    };
    document.getElementById('summaryNotice').innerHTML = notices[pmRadio.value] || '';

    new bootstrap.Modal(document.getElementById('orderSummaryModal')).show();
}

function confirmSubmit() {
    const btn = document.querySelector('#orderSummaryModal button[onclick="confirmSubmit()"]');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Submitting...';
    }
    document.getElementById('requestForm').submit();
}
</script>
</body>
</html>
