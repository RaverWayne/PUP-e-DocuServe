<?php
session_start();
require_once '../config/db.php';
require_once '../includes/slip_url.php';
require_once 'csrf.php';

if (isset($_SESSION['user_id']) && isset($_SESSION['last_activity'])) {
    if (time() - $_SESSION['last_activity'] > 600) {
        session_unset();
        session_destroy();
        header("Location: ../auth/login.php?timeout=1");
        exit();
    }
}
$_SESSION['last_activity'] = time();

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    session_unset();
    session_destroy();
    header("Location: ../auth/login.php");
    exit();
}

$upload_success = false;
$upload_error   = '';
$cancel_success = false;
$cancel_error   = '';
$max_size       = 10 * 1024 * 1024; // 10MB

// POST bigger than post_max_size: PHP empties $_POST and $_FILES, which also
// makes csrf_verify() fail. Detect it first and show a clear message instead.
$post_overflow = $_SERVER['REQUEST_METHOD'] === 'POST'
    && empty($_POST) && empty($_FILES)
    && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;

if ($post_overflow) {
    $upload_error = "The file is too large. Maximum allowed size is 10MB.";
}

if (!$post_overflow && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_request_id'])) {
    csrf_verify();
    $cancel_id     = intval($_POST['cancel_request_id']);
    $cancel_reason = trim($_POST['cancel_reason'] ?? '');

    if (empty($cancel_reason)) {
        $cancel_error = "Please provide a reason for cancellation.";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ? AND user_id = ? AND payment_status = 'Awaiting Payment'");
        $stmt->execute([$cancel_id, $user_id]);
        $to_cancel = $stmt->fetch();

        if (!$to_cancel) {
            $cancel_error = "This request cannot be cancelled.";
        } else {
            $pdo->prepare("UPDATE requests SET request_status = 'Cancelled', admin_notes = ? WHERE id = ? AND user_id = ?")
                ->execute(["Cancelled by student: " . $cancel_reason, $cancel_id, $user_id]);
            $cancel_success = true;
        }
    }
}

if (!$post_overflow && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['bank_slip'])) {
    csrf_verify();
    $request_id  = intval($_POST['request_id'] ?? 0);
    $upload_type = $_POST['upload_type'] ?? 'proof'; // 'proof' → bank_slip_path, 'receipt' → receipt_path
    $payment_ref = trim($_POST['payment_reference'] ?? '');
    $file        = $_FILES['bank_slip'];
    $allowed     = ['image/jpeg', 'image/jpg', 'image/png', 'application/pdf'];
    $ext_check   = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    $stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ? AND user_id = ?");
    $stmt->execute([$request_id, $user_id]);
    $req = $stmt->fetch();

    $detectedMime = (!empty($file['tmp_name']) && is_uploaded_file($file['tmp_name']))
        ? (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name'])
        : '';

    $dupRef = false;
    if (!empty($payment_ref)) {
        $refChk = $pdo->prepare("SELECT id FROM requests WHERE payment_reference = ? AND id != ?");
        $refChk->execute([$payment_ref, $request_id]);
        $dupRef = (bool)$refChk->fetch();
    }

    if (!$req) {
        $upload_error = "Invalid request.";
    } elseif (empty($payment_ref)) {
        $upload_error = "Transaction / Reference Number is required.";
    } elseif ($dupRef) {
        $upload_error = "This Transaction / Reference Number has already been used on another request.";
    } elseif ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        $upload_error = "The file is too large. Maximum allowed size is 10MB.";
    } elseif ($file['error'] === UPLOAD_ERR_NO_FILE) {
        $upload_error = "Please choose a file to upload.";
    } elseif ($file['error'] !== UPLOAD_ERR_OK) {
        $upload_error = "Upload failed. Please try again.";
    } elseif ($file['size'] > $max_size) {
        $upload_error = "The file is too large. Maximum allowed size is 10MB.";
    } elseif (!in_array($file['type'], $allowed) || !in_array($ext_check, ['jpg', 'jpeg', 'png', 'pdf'])) {
        $upload_error = "Only JPG, PNG, and PDF files are allowed.";
    } elseif (!in_array($detectedMime, ['image/jpeg', 'image/png', 'application/pdf'])) {
        $upload_error = "The uploaded file's content doesn't match a valid JPG, PNG, or PDF.";
    } elseif ($upload_type === 'receipt' && empty($req['bank_slip_path']) && in_array($req['payment_method'], ['GCash', 'Bank Deposit (LandBank)'])) {
        $upload_error = "Please upload your proof of payment first before uploading the receipt.";
    } else {
        $publicId = ($upload_type === 'receipt' ? 'receipt_' : 'slip_') . $request_id . '_' . time();

        require_once '../includes/cloudinary.php';
        $cloudinary = getCloudinary();

        if ($cloudinary !== null) {
            try {
                $uploadResult = $cloudinary->uploadApi()->upload($file['tmp_name'], [
                    'folder'          => 'edocuserve/slips',
                    'type'            => 'upload',
                    'public_id'       => $publicId,
                    'resource_type'   => 'auto',
                    'allowed_formats' => ['jpg', 'jpeg', 'png', 'pdf'],
                    'overwrite'       => true,
                ]);
                $savedPath = $uploadResult['public_id'];
                if ($upload_type === 'receipt') {
                    $pdo->prepare("UPDATE requests SET receipt_path = ?, payment_reference = ?, payment_rejected_reason = NULL, payment_status = 'Payment Submitted' WHERE id = ? AND user_id = ?")
                        ->execute([$savedPath, $payment_ref, $request_id, $user_id]);
                } else {
                    $pdo->prepare("UPDATE requests SET bank_slip_path = ?, payment_reference = ?, payment_rejected_reason = NULL, payment_status = 'Payment Submitted' WHERE id = ? AND user_id = ?")
                        ->execute([$savedPath, $payment_ref, $request_id, $user_id]);
                }
                $upload_success = true;
            } catch (\Exception $e) {
                error_log('[requests.php] Cloudinary upload failed: ' . $e->getMessage());
                $upload_error = "Failed to upload. Please try again.";
            }
        } else {
            $ext       = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $filename  = $publicId . '.' . $ext;
            $uploadDir = dirname(__DIR__) . '/assets/uploads/';
            $dest      = $uploadDir . $filename;

            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            if (move_uploaded_file($file['tmp_name'], $dest)) {
                if ($upload_type === 'receipt') {
                    $pdo->prepare("UPDATE requests SET receipt_path = ?, payment_reference = ?, payment_rejected_reason = NULL, payment_status = 'Payment Submitted' WHERE id = ? AND user_id = ?")
                        ->execute([$filename, $payment_ref, $request_id, $user_id]);
                } else {
                    $pdo->prepare("UPDATE requests SET bank_slip_path = ?, payment_reference = ?, payment_rejected_reason = NULL, payment_status = 'Payment Submitted' WHERE id = ? AND user_id = ?")
                        ->execute([$filename, $payment_ref, $request_id, $user_id]);
                }
                $upload_success = true;
            } else {
                $upload_error = "Failed to upload. Please try again.";
            }
        }
    }
}

$stmt = $pdo->prepare("
    SELECT r.*, GROUP_CONCAT(d.document_name SEPARATOR ', ') as documents, r.admin_name
    FROM requests r
    LEFT JOIN request_items ri ON r.id = ri.request_id
    LEFT JOIN documents d ON ri.document_id = d.id
    WHERE r.user_id = ?
    GROUP BY r.id
    ORDER BY r.date_filed DESC
");
$stmt->execute([$user_id]);
$requests = $stmt->fetchAll();

// IDs of closed requests that already have process feedback submitted
$fb_done_stmt = $pdo->prepare("
    SELECT request_id FROM feedback
    WHERE user_id = ? AND form_type = 'process' AND request_id IS NOT NULL
");
$fb_done_stmt->execute([$user_id]);
$fb_done_ids = array_column($fb_done_stmt->fetchAll(PDO::FETCH_ASSOC), 'request_id');

// Check feedback mode — Manual mode hides Give Feedback unless admin triggered it
$feedback_mode = $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key = 'feedback_mode'")->fetchColumn() ?: 'automatic';

function paymentBadge(string $status) {
    $map = ['Submitted' => 'secondary', 'Being Processed' => 'primary', 'Ready for Pickup' => 'success', 'Claimed' => 'dark', 'Cancelled' => 'danger'];
    $color = $map[$status] ?? 'secondary';
    if ($status === 'Submitted') {
        return "<span class='badge' style='background:#555;color:#fff;'>" . htmlspecialchars($status) . "</span>";
    }
    return "<span class='badge bg-{$color}'>" . htmlspecialchars($status) . "</span>";
}

function statusBadge(string $status) {
    if ($status === 'Payment Submitted') {
        return '<span class="badge" style="background:#e67e22;color:#fff;"><i class="fas fa-clock me-1"></i>Submitted</span>';
    }
    $map = ['Awaiting Payment' => ['danger','✗ Unpaid'], 'Payment Verified' => ['success','✔ Verified']];
    $data = $map[$status] ?? ['secondary', htmlspecialchars($status)];
    return "<span class='badge bg-{$data[0]}'>" . htmlspecialchars($data[1]) . "</span>";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Requests | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <style>
        :root { --pup-red: #6D1A1A; --pup-gold: #FFD700; }
        body { background: #f0f0f0; font-family: 'Segoe UI', sans-serif; font-size: 13px; min-height: 100vh; display: flex; flex-direction: column; }
        .navbar-pup { background-color: var(--pup-red); padding: 8px 20px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 6px rgba(0,0,0,0.3); position: sticky; top: 0; z-index: 999; }
        .navbar-pup .brand { display: flex; align-items: center; gap: 10px; text-decoration: none; }
        .navbar-pup .brand img { height: 38px; }
        .navbar-pup .brand-text { color: white; font-size: 13px; font-weight: 600; line-height: 1.3; }
        .navbar-pup .brand-text span { display: block; font-size: 11px; font-weight: 400; opacity: 0.85; }
        .dropdown-toggle { background: none; border: none; color: white; font-size: 12px; cursor: pointer; display: flex; align-items: center; gap: 6px; }
        .dropdown-toggle:focus { box-shadow: none; }
        .tabs-bar { background: white; border-bottom: 1px solid #ddd; padding: 0 20px; }
        .tabs-bar .nav-tabs { border-bottom: none; }
        .tabs-bar .nav-link { color: #555; font-size: 13px; padding: 12px 16px; border: none; border-bottom: 3px solid transparent; border-radius: 0; text-decoration: none; display: flex; align-items: center; gap: 6px; }
        .tabs-bar .nav-link:hover { color: var(--pup-red); }
        .tabs-bar .nav-link.active { color: var(--pup-red); border-bottom-color: var(--pup-red); font-weight: 600; }
        .content-wrapper { width: 100%; max-width: 1100px; margin: 24px auto; padding: 0 16px 40px; flex: 1 0 auto; }
        .section-card { background: white; border: 1px solid #ddd; border-radius: 6px; margin-bottom: 16px; overflow: hidden; }
        .section-header { background: #e8e8e8; padding: 10px 16px; font-weight: 600; font-size: 13px; color: #333; border-bottom: 1px solid #ddd; }
        .advisory-box { background: #ffe8e8; border: 1px solid #f5c0c0; border-radius: 6px; padding: 16px 20px; margin-bottom: 16px; text-align: center; }
        .advisory-box h6 { color: var(--pup-red); font-weight: 700; font-style: italic; text-transform: uppercase; margin-bottom: 8px; }
        .advisory-box p { color: #6D1A1A; font-size: 12px; line-height: 1.6; margin: 0; }
        .requests-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .requests-table thead tr { background: #f0f0f0; }
        .requests-table th { padding: 9px 12px; font-weight: 600; color: #333; border: 1px solid #ddd; font-size: 12px; }
        .requests-table td { padding: 8px 12px; border: 1px solid #eee; vertical-align: top; }
        .requests-table tbody tr:hover { background: #fafafa; }
        .control-number { font-weight: 700; color: #333; font-size: 12px; }
        .date-info { font-size: 11px; color: #888; margin-top: 2px; }
        .btn-view { background: #5a9fd4; color: white; border: none; padding: 4px 10px; border-radius: 4px; font-size: 11px; cursor: pointer; text-decoration: none; transition: background 0.2s; display: inline-block; }
        .btn-view:hover { background: #4a8fc4; color: white; }
        .btn-action { color: white; border: none; padding: 5px 0; border-radius: 4px; font-size: 11px; cursor: pointer; transition: background 0.2s; width: 115px; display: block; text-align: center; }
        .btn-action.upload { background: var(--pup-red); }
        .btn-action.upload:hover { background: #8B2020; }
        .btn-action.walkin { background: #555; }
        .btn-action.walkin:hover { background: #333; }
        .btn-action.cancel { background: #c0392b; }
        .btn-action.cancel:hover { background: #a93226; }
        .empty-state { text-align: center; padding: 40px; color: #aaa; }
        .empty-state i { font-size: 40px; margin-bottom: 12px; display: block; }
        .footer-pup { background: #f8f8f8; border-top: 1px solid #ddd; padding: 12px 20px; text-align: center; font-size: 12px; color: #666; margin-top: auto; }
        .footer-pup a { color: var(--pup-red); text-decoration: none; }
        .modal-header { background: var(--pup-red); color: white; }
        .modal-header .btn-close { filter: invert(1); }
        .upload-file-error { font-size: 12px; color: #c0392b; margin-top: 6px; display: none; }

        @media (max-width: 600px) {
            .requests-table th, .requests-table td { font-size: 12px; padding: 6px 8px; }
            .requests-table { min-width: 520px; }
            .content-wrapper { padding: 0 8px 40px; }
        }
        .tabs-bar .nav-tabs {
            overflow-x: auto;
            flex-wrap: nowrap;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
        }
        .tabs-bar .nav-tabs::-webkit-scrollbar { display: none; }
        .tabs-bar .nav-link { white-space: nowrap; }
    </style>
</head>
<body>

<nav class="navbar-pup">
    <a href="index.php" class="brand">
        <img src="../assets/images/pup-logo.png" alt="PUP" onerror="this.style.display='none'">
        <div class="brand-text">PUP e-DocuServe<span>Biñan Campus — Online Document Request</span></div>
    </a>
    <div class="dropdown">
        <button class="dropdown-toggle" data-bs-toggle="dropdown">
            <i class="fas fa-user-circle" style="font-size:18px;"></i>
            <?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?>
            <i class="fas fa-caret-down"></i>
        </button>
        <ul class="dropdown-menu dropdown-menu-end" style="font-size:13px;">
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
        <li class="nav-item"><a class="nav-link active" href="requests.php"><i class="fas fa-list"></i> Requests</a></li>
        <li class="nav-item"><a class="nav-link" href="feedback.php"><i class="fas fa-star"></i> Feedback</a></li>
        <li class="nav-item"><a class="nav-link" href="account_settings.php"><i class="fas fa-cog"></i> Account Settings</a></li>
    </ul>
</div>

<div class="content-wrapper">

    <?php if ($upload_success): ?>
        <div class="alert alert-success py-2 mb-3" style="font-size:13px;"><i class="fas fa-check-circle me-1"></i> File uploaded successfully. The registrar will verify your payment shortly.</div>
    <?php endif; ?>
    <?php if (!empty($upload_error)): ?>
        <div class="alert alert-danger py-2 mb-3" style="font-size:13px;"><i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($upload_error) ?></div>
    <?php endif; ?>
    <?php if ($cancel_success): ?>
        <div class="alert alert-success py-2 mb-3" style="font-size:13px;"><i class="fas fa-check-circle me-1"></i> Your request has been cancelled successfully.</div>
    <?php endif; ?>
    <?php if (!empty($cancel_error)): ?>
        <div class="alert alert-danger py-2 mb-3" style="font-size:13px;"><i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($cancel_error) ?></div>
    <?php endif; ?>

    <div class="advisory-box">
        <h6>⚠ Advisory to Our Clients</h6>
        <p>All requests with incomplete and invalid requirements shall be automatically deleted after <strong>90 days</strong> of noncompliance. <br><strong>Always "View Details" for more specific updates.</strong></p>
    </div>

    <div class="section-card">
        <div class="section-header">Requests</div>
        <div style="overflow-x: auto;">
            <?php if (empty($requests)): ?>
                <div class="empty-state"><i class="fas fa-folder-open"></i>No requests found. <a href="new_request.php" style="color:var(--pup-red);">Submit a new request.</a></div>
            <?php else: ?>
            <table class="requests-table" role="table" aria-label="Your document requests">
                <thead>
                    <tr>
                        <th scope="col">Control Number</th>
                        <th scope="col">Details</th>
                        <th scope="col" style="text-align:center;">Status</th>
                        <th scope="col" style="text-align:center;">Tentative Release Date</th>
                        <th scope="col" style="text-align:center;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($requests as $req): ?>
                    <tr>
                        <td>
                            <div class="control-number"><?= htmlspecialchars($req['control_number']) ?></div>
                            <div class="date-info">Date Filed:<br><?= date('m/d/Y', strtotime($req['date_filed'])) ?></div>
                            <?php if ($req['date_verified']): ?>
                            <div class="date-info">Date Verified:<br><?= date('m/d/Y', strtotime($req['date_verified'])) ?></div>
                            <?php endif; ?>
                            <div class="mt-1">
                                <a href="request_form.php?id=<?= (int)$req['id'] ?>"
                                   class="btn-view" style="font-size:11px; background:#555;">
                                    <i class="fas fa-file-alt me-1"></i>Request Form
                                </a>
                            </div>
                        </td>
                        <td>
                            <div><strong>Documents:</strong> <?= htmlspecialchars($req['documents'] ?? 'N/A') ?></div>
                            <div><strong>Course:</strong> <?= htmlspecialchars($user['course']) ?></div>
                            <div><strong>Purpose:</strong> <?= htmlspecialchars($req['purpose']) ?></div>
                        </td>
                        <td style="text-align:center; min-width:150px;">
                            <?= statusBadge($req['request_status']) ?>
                            <button class="btn-view ms-1" style="font-size:11px; background:#888; padding:2px 6px;"
                                onclick="openStatusFlow()" title="View status flow">?</button>
                            <div class="mt-1">
                                <button class="btn-view" onclick="openDetails(<?= htmlspecialchars(json_encode($req)) ?>)">View Details</button>
                            </div>
                            <?php
                            $show_feedback_btn = in_array($req['request_status'], ['Claimed','Cancelled'])
                                && !in_array($req['id'], $fb_done_ids)
                                && ($feedback_mode === 'automatic' || !empty($req['feedback_requested']));
                            ?>
                            <?php if ($show_feedback_btn): ?>
                            <div class="mt-1">
                                <a href="feedback.php?request_id=<?= (int)$req['id'] ?>"
                                   class="btn-view" style="font-size:11px; background:#f1b800; color:#333; font-weight:600;">
                                    <i class="fas fa-star me-1"></i>Give Feedback
                                </a>
                            </div>
                            <?php elseif (in_array($req['request_status'], ['Claimed','Cancelled'])
                                          && in_array($req['id'], $fb_done_ids)): ?>
                            <div style="font-size:11px; color:#27ae60; margin-top:4px;">
                                <i class="fas fa-check-circle me-1"></i>Feedback submitted
                            </div>
                            <?php endif; ?>
                            <div style="font-size:11px; color:#888; margin-top:4px;">Always "View Details" for more specific updates</div>
                        </td>
                        <td style="text-align:center; min-width:140px;">
                            <div><?= $req['tentative_release_date'] ? date('m/d/Y', strtotime($req['tentative_release_date'])) : '<span style="color:#aaa;">-</span>' ?></div>
                            <div class="mt-1" style="font-size:12px;">Paid? <?= paymentBadge($req['payment_status']) ?></div>
                        </td>
                        <td style="text-align:center; min-width:150px;">
                            <?php
                            $pm     = $req['payment_method'] ?? '';
                            $pstat  = $req['payment_status'];
                            $rstat  = $req['request_status'];
                            $hasProof    = !empty($req['bank_slip_path']);
                            $hasReceipt  = !empty($req['receipt_path']);
                            // Direct Payment (Cashier): single receipt upload unlocks Payment Submitted
                            $isCashier   = ($pm === 'Direct Payment (Cashier)');
                            // GCash / Bank: two-step (proof first, then receipt)
                            $isTwoStep   = in_array($pm, ['GCash', 'Bank Deposit (LandBank)']);
                            ?>
                            <?php if ($rstat === 'Cancelled'): ?>
                                <span style="color:#aaa; font-size:11px;">-</span>
                            <?php elseif ($pstat === 'Payment Verified'): ?>
                                <span style="font-size:11px; color:#27ae60;"><i class="fas fa-check-circle me-1"></i>Verified</span>
                            <?php elseif ($pstat === 'Payment Submitted'): ?>
                                <span style="font-size:11px; color:#888;"><i class="fas fa-clock me-1"></i>Awaiting Verification</span>
                            <?php elseif ($isCashier && $pstat === 'Awaiting Payment'): ?>
                                <div style="display:flex; flex-direction:column; gap:5px; align-items:center;">
                                    <button class="btn-action upload"
                                        onclick="openUpload(<?= (int)$req['id'] ?>, '<?= htmlspecialchars($req['control_number']) ?>', 'receipt', 'Upload Official Receipt')">
                                        <i class="fas fa-upload me-1"></i> Upload Receipt
                                    </button>
                                    <button class="btn-action cancel" onclick="openCancel(<?= (int)$req['id'] ?>, '<?= htmlspecialchars($req['control_number']) ?>')">
                                        <i class="fas fa-times me-1"></i> Cancel
                                    </button>
                                </div>
                            <?php elseif ($isTwoStep && $pstat === 'Awaiting Payment'): ?>
                                <div style="display:flex; flex-direction:column; gap:5px; align-items:center;">
                                    <?php if (!$hasProof): ?>
                                        <div style="font-size:11px; color:#888; font-weight:600; margin-bottom:2px;">Step 1 of 2</div>
                                        <button class="btn-action upload"
                                            onclick="openUpload(<?= (int)$req['id'] ?>, '<?= htmlspecialchars($req['control_number']) ?>', 'proof', 'Upload Proof of Payment')">
                                            <i class="fas fa-upload me-1"></i> Upload Proof
                                        </button>
                                        <button class="btn-action cancel" onclick="openCancel(<?= (int)$req['id'] ?>, '<?= htmlspecialchars($req['control_number']) ?>')">
                                            <i class="fas fa-times me-1"></i> Cancel
                                        </button>
                                    <?php else: ?>
                                        <div style="font-size:11px; color:#27ae60; font-weight:600; margin-bottom:2px;"><i class="fas fa-check me-1"></i>Proof uploaded</div>
                                        <div style="font-size:11px; color:#888; font-weight:600; margin-bottom:2px;">Step 2 of 2</div>
                                        <button class="btn-action upload"
                                            onclick="openUpload(<?= (int)$req['id'] ?>, '<?= htmlspecialchars($req['control_number']) ?>', 'receipt', 'Upload Official Receipt')">
                                            <i class="fas fa-receipt me-1"></i> Upload Receipt
                                        </button>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span style="color:#aaa; font-size:11px;">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="footer-pup">
    © <?= date('Y') ?> Polytechnic University of the Philippines – Biñan Campus |
    <a href="https://www.pup.edu.ph/terms/" target="_blank" rel="noopener noreferrer">Terms of Use</a> |
    <a href="https://www.pup.edu.ph/privacy/" target="_blank" rel="noopener noreferrer">Privacy Statement</a>
</div>

<div class="modal fade" id="detailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header" style="background:var(--pup-maroon,#6D1A1A);color:#fff;">
                <h6 class="modal-title"><i class="fas fa-file-alt me-2"></i>Request Details</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0" id="detailsContent" style="font-size:0.875rem;"></div>
            <div class="modal-footer">
                <a href="#" id="detailsFormLink" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-print me-1"></i>Request Form / Payment Slip
                </a>
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="uploadModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title" id="uploadModalTitle"><i class="fas fa-upload me-2"></i>Upload File</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data" id="uploadForm">
                <?= csrf_field() ?>
                <div class="modal-body" style="font-size:13px;">
                    <input type="hidden" name="request_id" id="uploadRequestId">
                    <input type="hidden" name="upload_type" id="uploadType" value="proof">
                    <p class="mb-1">Control Number: <strong id="uploadControlNum"></strong></p>
                    <p class="text-muted mb-3" id="uploadHint" style="font-size:0.8rem;">Upload a clear photo or PDF of your payment proof.</p>
                    <div class="mb-3">
                        <label for="uploadRefInput" class="form-label" style="font-size:0.82rem;font-weight:600;">Transaction / Reference No. <span class="text-danger">*</span></label>
                        <input type="text" name="payment_reference" id="uploadRefInput" class="form-control" placeholder="e.g. GCash Ref / OR No. / Bank Trace No." required style="font-size:0.85rem;">
                    </div>
                    <input type="file" name="bank_slip" id="uploadFileInput" class="form-control" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" required style="font-size:0.85rem;">
                    <div id="uploadFileError" class="upload-file-error"></div>
                    <div style="font-size:0.75rem; color:#64748B; margin-top:0.3rem;">Accepted: JPG, PNG, PDF. Max file size: 10MB.</div>
                    <div class="upload-progress-wrap" id="uploadProgressWrap">
                        <div class="d-flex justify-content-between small mb-1"><span>Uploading...</span><span id="uploadProgressText">0%</span></div>
                        <div class="progress" style="height:0.5rem;">
                            <div class="progress-bar progress-bar-striped progress-bar-animated" id="uploadProgressBar" role="progressbar" style="width:0%;background:var(--pup-maroon,#6D1A1A);" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="btnUploadSubmit" class="btn btn-sm" style="background:var(--pup-red); color:white;">
                        <i class="fas fa-upload me-1"></i> Upload
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="cancelModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title"><i class="fas fa-times-circle me-2"></i>Cancel Request</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?= csrf_field() ?>
                <div class="modal-body" style="font-size:13px;">
                    <input type="hidden" name="cancel_request_id" id="cancelRequestId">
                    <p class="mb-3">Control Number: <strong id="cancelControlNum"></strong></p>
                    <div class="alert alert-warning py-2 mb-3" style="font-size:12px;">
                        <i class="fas fa-exclamation-triangle me-1"></i>
                        This action cannot be undone. Only unpaid requests can be cancelled.
                    </div>
                    <label style="font-size:12px; font-weight:600; color:#555; margin-bottom:4px; display:block;">
                        Reason for Cancellation <span style="color:var(--pup-red);">*</span>
                    </label>
                    <textarea name="cancel_reason" class="form-control" rows="3" placeholder="Please state your reason for cancelling this request..." required style="font-size:13px;"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Back</button>
                    <button type="submit" class="btn btn-sm btn-danger"><i class="fas fa-times me-1"></i> Confirm Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/preview_modal.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/ui.js"></script>
<script>
const MAX_UPLOAD_BYTES = 10 * 1024 * 1024; // keep in sync with $max_size in PHP

// Escape text before putting it into innerHTML
function esc(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[c]));
}

// Format YYYY-MM-DD (or datetime) to MM/DD/YYYY
function fmtDate(s) {
    if (!s) return '-';
    const p = s.substring(0, 10).split('-');
    return p.length === 3 ? p[1] + '/' + p[2] + '/' + p[0] : s;
}

function openDetails(req) {
    const statusMap = {
        'Submitted':        '<span class="badge" style="background:#555;color:#fff;">Submitted</span>',
        'Being Processed':  '<span class="badge bg-primary">Being Processed</span>',
        'Ready for Pickup': '<span class="badge bg-success">Ready for Pickup</span>',
        'Claimed':          '<span class="badge bg-dark">Claimed</span>',
        'Cancelled':        '<span class="badge bg-danger">Cancelled</span>'
    };
    const payMap = {
        'Awaiting Payment':  '<span class="badge bg-danger">✗ Awaiting Payment</span>',
        'Payment Submitted': '<span class="badge" style="background:#e67e22;color:#fff;"><i class="fas fa-clock me-1"></i>Submitted</span>',
        'Payment Verified':  '<span class="badge bg-success">✔ Verified</span>'
    };

    const formLink = document.getElementById('detailsFormLink');
    if (formLink) formLink.href = 'request_form.php?id=' + encodeURIComponent(req.id);

    // Visual Request Tracker (ODRS-inspired stages + e-DocuServe status)
    let trackerHtml = '';
    if (req.request_status === 'Cancelled') {
        trackerHtml = '<div class="alert alert-danger m-3 mb-0 py-2 small"><i class="fas fa-ban me-1"></i><strong>Cancelled</strong> — This request is closed.</div>';
    } else {
        const steps = ['Submitted', 'Being Processed', 'Ready for Pickup', 'Claimed'];
        const curIdx = Math.max(0, steps.indexOf(req.request_status));
        trackerHtml = '<div class="p-3 border-bottom" style="background:#FAF8F5;"><ol class="req-tracker">';
        steps.forEach((lbl, idx) => {
            const cls = idx < curIdx ? 'is-done' : (idx === curIdx ? 'is-current' : '');
            const sub = idx < curIdx ? fmtDate(req.date_filed) : (idx === curIdx ? 'In progress' : 'Pending');
            const circle = idx < curIdx ? '<i class="fas fa-check"></i>' : (idx + 1);
            trackerHtml += `<li class="req-tracker-step ${cls}" ${idx === curIdx ? 'aria-current="step"' : ''}>
                <span class="req-tracker-circle">${circle}</span>
                <span class="req-tracker-label">${esc(lbl)}</span>
                <span class="req-tracker-sub">${esc(sub)}</span>
            </li>`;
        });
        trackerHtml += '</ol>';
        if (req.tentative_release_date) {
            trackerHtml += `<div class="p-2 rounded text-center small mt-2" style="background:#FBF3DC;color:#2B2523;">
                <i class="fas fa-calendar-check me-1"></i>Expected release: <strong>${fmtDate(req.tentative_release_date)}</strong>
            </div>`;
        }
        trackerHtml += '</div>';
    }

    let html = trackerHtml;
    html += '<div class="p-3">';
    html += '<div class="row g-2 mb-3 p-2 rounded border" style="background:#fff;">';
    html += `<div class="col-sm-4"><div class="text-muted" style="font-size:0.72rem;text-transform:uppercase;">Control Number</div><div class="fw-bold">${esc(req.control_number)}</div></div>`;
    html += `<div class="col-sm-4"><div class="text-muted" style="font-size:0.72rem;text-transform:uppercase;">Request Status</div><div>${statusMap[req.request_status] || esc(req.request_status)}</div></div>`;
    html += `<div class="col-sm-4"><div class="text-muted" style="font-size:0.72rem;text-transform:uppercase;">Payment Status</div><div>${payMap[req.payment_status] || esc(req.payment_status)}</div></div>`;
    html += '</div>';

    html += '<table style="width:100%;font-size:0.85rem;border-collapse:collapse;">';
    html += row('Documents', esc(req.documents || '-'));
    html += row('Payment Method', esc(req.payment_method || '-') + (req.payment_reference ? ' &nbsp;<code>' + esc(req.payment_reference) + '</code>' : ''));
    if (req.cashier_verified_at) {
        html += row('Cashier Verification', '<span class="text-success fw-semibold"><i class="fas fa-check-circle me-1"></i>Verified</span>' + (req.cashier_or_number ? ' (OR #' + esc(req.cashier_or_number) + ')' : ''));
    }
    html += row('Purpose', esc(req.purpose));
    if (req.school_year || req.term) html += row('Academic Year / Term', (req.school_year ? 'A.Y. ' + esc(req.school_year) : '') + (req.term ? ' • ' + esc(req.term) : ''));
    html += row('Total Amount', '<strong>₱ ' + (parseFloat(req.total_amount) || 0).toFixed(2) + '</strong>');
    html += row('Date Filed', fmtDate(req.date_filed));
    html += row('Date Verified', fmtDate(req.date_verified));
    html += '<tr style="border-bottom:1px solid #f0f0f0;"><td style="padding:8px 12px;font-weight:600;color:#555;width:160px;background:#fafafa;">Proof of Payment:</td><td style="padding:8px 12px;color:#333;" id="slipCell">';
    html += req.bank_slip_path ? '<span style="color:#aaa;font-size:11px;"><i class="fas fa-spinner fa-spin me-1"></i>Loading…</span>' : '-';
    html += '</td></tr>';
    html += '<tr style="border-bottom:1px solid #f0f0f0;"><td style="padding:8px 12px;font-weight:600;color:#555;width:160px;background:#fafafa;">Official Receipt:</td><td style="padding:8px 12px;color:#333;" id="receiptCell">';
    html += req.receipt_path ? '<span style="color:#aaa;font-size:11px;"><i class="fas fa-spinner fa-spin me-1"></i>Loading…</span>' : '-';
    html += '</td></tr>';
    html += row('Requirements', req.custom_requirements ? esc(req.custom_requirements) : '<span style="color:#888;">No additional requirements</span>');
    html += row('Admin Notes', req.admin_notes ? esc(req.admin_notes) : '<span style="color:#888;">None</span>');
    if (req.payment_rejected_reason) {
        html += row('Payment Notice', '<span class="text-danger">' + esc(req.payment_rejected_reason) + '</span>');
    }
    html += '</table></div>';
    document.getElementById('detailsContent').innerHTML = html;
    const modal = new bootstrap.Modal(document.getElementById('detailsModal'));
    modal.show();

    if (req.bank_slip_path) {
        fetch('get_slip_url.php?request_id=' + encodeURIComponent(req.id))
            .then(r => r.json())
            .then(data => {
                const cell = document.getElementById('slipCell');
                if (cell) cell.innerHTML = data.url
                    ? '<button type="button" class="btn-view" onclick="openUnifiedPreview(\'' + esc(data.url) + '\', \'Proof of Payment\')"><i class="fas fa-eye me-1"></i>View Proof</button>'
                    : '<span style="color:#aaa;font-size:11px;">Unavailable</span>';
            })
            .catch(() => { const c = document.getElementById('slipCell'); if(c) c.innerHTML='<span style="color:#aaa;font-size:11px;">Could not load</span>'; });
    }
    if (req.receipt_path) {
        fetch('get_slip_url.php?request_id=' + encodeURIComponent(req.id) + '&type=receipt')
            .then(r => r.json())
            .then(data => {
                const cell = document.getElementById('receiptCell');
                if (cell) cell.innerHTML = data.url
                    ? '<button type="button" class="btn-view" onclick="openUnifiedPreview(\'' + esc(data.url) + '\', \'Official Receipt\')"><i class="fas fa-eye me-1"></i>View Receipt</button>'
                    : '<span style="color:#aaa;font-size:11px;">Unavailable</span>';
            })
            .catch(() => { const c = document.getElementById('receiptCell'); if(c) c.innerHTML='<span style="color:#aaa;font-size:11px;">Could not load</span>'; });
    }
}
function row(label, value) {
    return `<tr style="border-bottom:1px solid #f0f0f0;"><td style="padding:9px 16px;font-weight:600;color:#555;width:160px;background:#fafafa;">${label}:</td><td style="padding:9px 16px;color:#333;">${value}</td></tr>`;
}

const uploadForm   = document.getElementById('uploadForm');
const uploadInput  = document.getElementById('uploadFileInput');
const uploadError  = document.getElementById('uploadFileError');
const uploadSubmit = document.getElementById('btnUploadSubmit');

function showUploadError(msg) {
    uploadError.textContent = msg;
    uploadError.style.display = 'block';
    uploadSubmit.disabled = true;
}
function clearUploadError() {
    uploadError.textContent = '';
    uploadError.style.display = 'none';
    uploadSubmit.disabled = false;
}

// Returns an error message, or '' if the selected file is fine
function checkUploadFile() {
    const f = uploadInput.files[0];
    if (!f) return '';
    if (f.size > MAX_UPLOAD_BYTES) return 'The file is too large. Maximum allowed size is 10MB.';
    if (!/\.(jpe?g|png|pdf)$/i.test(f.name)) return 'Only JPG, PNG, and PDF files are allowed.';
    return '';
}

uploadInput.addEventListener('change', function () {
    const err = checkUploadFile();
    if (err) {
        showUploadError(err);
        this.value = '';
    } else {
        clearUploadError();
    }
});

uploadForm.addEventListener('submit', function (e) {
    e.preventDefault();
    const err = checkUploadFile();
    if (err) {
        showUploadError(err);
        return;
    }
    if (window.submitFormWithProgress) {
        window.submitFormWithProgress(uploadForm, 'uploadProgressWrap', 'uploadProgressBar', 'uploadProgressText', uploadSubmit);
    } else {
        uploadSubmit.disabled = true;
        uploadForm.submit();
    }
});

function openUpload(reqId, controlNum, uploadType, title) {
    document.getElementById('uploadRequestId').value = reqId;
    document.getElementById('uploadType').value = uploadType;
    document.getElementById('uploadControlNum').textContent = controlNum;
    document.getElementById('uploadModalTitle').innerHTML = '<i class="fas fa-upload me-2"></i>' + esc(title || 'Upload File');
    const hints = {
        proof:   'Upload a clear photo or screenshot of your GCash payment or bank deposit slip.',
        receipt: 'Upload a clear photo or scanned copy of your official receipt from the Registrar.'
    };
    document.getElementById('uploadHint').textContent = hints[uploadType] || '';
    uploadInput.value = '';
    clearUploadError();
    new bootstrap.Modal(document.getElementById('uploadModal')).show();
}
function openCancel(reqId, controlNum) {
    document.getElementById('cancelRequestId').value = reqId;
    document.getElementById('cancelControlNum').textContent = controlNum;
    new bootstrap.Modal(document.getElementById('cancelModal')).show();
}
function openStatusFlow() {
    new bootstrap.Modal(document.getElementById('statusFlowModal')).show();
}
</script>

<!-- Status Flow Modal -->
<div class="modal fade" id="statusFlowModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title"><i class="fas fa-info-circle me-2"></i>Request Status Flow</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="font-size:13px; padding:20px 24px;">
                <p style="color:#666; margin-bottom:16px;">Your request moves through these stages:</p>
                <?php
                $flow = [
                    ['Submitted',        'secondary', 'Request received. Upload your payment proof + reference number (or pay at Cashier).'],
                    ['Cashier Review',   'warning',   'Cashier verifies your payment/OR and attaches the Cashier receipt for Registrar cross-check.'],
                    ['Being Processed',  'primary',   'Registrar confirmed payment match and is preparing your document.'],
                    ['Ready for Pickup', 'success',   'Document is ready. Visit the Registrar\'s Office with a valid ID and your control number.'],
                    ['Claimed',          'dark',      'You have claimed your document. The request is complete.'],
                ];
                foreach ($flow as $i => [$label, $cls, $desc]):
                ?>
                <div style="display:flex; align-items:flex-start; gap:12px; margin-bottom:4px;">
                    <div style="display:flex; flex-direction:column; align-items:center;">
                        <span class="badge bg-<?= $cls ?>" style="<?= $cls === 'secondary' ? 'background:#555!important;' : '' ?> font-size:12px; padding:5px 10px; min-width:130px; text-align:center;"><?= htmlspecialchars($label) ?></span>
                        <?php if ($i < count($flow) - 1): ?>
                        <div style="width:2px; height:14px; background:#ddd; margin:2px 0;"></div>
                        <?php endif; ?>
                    </div>
                    <div style="color:#555; font-size:12px; padding-top:5px;"><?= htmlspecialchars($desc) ?></div>
                </div>
                <?php endforeach; ?>
                <div style="display:flex; align-items:flex-start; gap:12px; margin-top:4px;">
                    <span class="badge bg-danger" style="font-size:12px; padding:5px 10px; min-width:130px; text-align:center;">Cancelled</span>
                    <div style="color:#555; font-size:12px; padding-top:5px;">The request was cancelled by you or the Registrar's Office.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

</body>
</html>