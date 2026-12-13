<?php
require_once '../config/db.php';
require_once '../includes/session_timeout.php';
require_once '../includes/auth_guard.php';
require_once 'csrf.php';
require_once '../includes/mailer.php';
require_once '../includes/audit_log.php';

requireStaffRole(['cashier']);

$cashier_id   = (int)$_SESSION['admin_id'];
$cashier_name = $_SESSION['admin_name'] ?? 'Cashier';
$flash_success = $_SESSION['flash_success'] ?? '';
$flash_error   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action     = $_POST['action'] ?? '';
    $request_id = intval($_POST['request_id'] ?? 0);

    if ($request_id <= 0 || !in_array($action, ['verify', 'reject'], true)) {
        $_SESSION['flash_error'] = 'Invalid action.';
        header('Location: manage_payments.php');
        exit();
    }

    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare("
            SELECT r.*, u.first_name, u.last_name, u.email, u.student_number
            FROM requests r
            JOIN users u ON r.user_id = u.id
            WHERE r.id = ?
            FOR UPDATE
        ");
        $lock->execute([$request_id]);
        $req = $lock->fetch();

        if (!$req) {
            $pdo->rollBack();
            $_SESSION['flash_error'] = 'Request not found.';
            header('Location: manage_payments.php');
            exit();
        }
        if ($req['request_status'] === 'Cancelled') {
            $pdo->rollBack();
            $_SESSION['flash_error'] = 'Cannot update payment for a cancelled request.';
            header('Location: manage_payments.php');
            exit();
        }

        if ($action === 'verify') {
            if (!empty($req['cashier_verified_at'])) {
                $pdo->rollBack();
                $_SESSION['flash_error'] = 'This payment was already verified by ' . htmlspecialchars($req['cashier_verified_name'] ?? 'Cashier') . '.';
                header('Location: manage_payments.php');
                exit();
            }

            $or_number = trim($_POST['cashier_or_number'] ?? '');
            $cashier_receipt_path = $req['cashier_receipt_path'] ?? null;

            if (!empty($_FILES['cashier_receipt']['tmp_name']) && $_FILES['cashier_receipt']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['cashier_receipt'];
                $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'pdf'], true) || !in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
                    $pdo->rollBack();
                    $_SESSION['flash_error'] = 'Cashier receipt must be JPG, PNG, or PDF.';
                    header('Location: manage_payments.php');
                    exit();
                }

                $publicId = 'cashier_or_' . $request_id . '_' . time();
                require_once '../includes/cloudinary.php';
                $cloudinary = getCloudinary();
                if ($cloudinary !== null) {
                    $up = $cloudinary->uploadApi()->upload($file['tmp_name'], [
                        'folder'          => 'edocuserve/slips',
                        'type'            => 'upload',
                        'public_id'       => $publicId,
                        'resource_type'   => 'auto',
                        'allowed_formats' => ['jpg', 'jpeg', 'png', 'pdf'],
                        'overwrite'       => true,
                    ]);
                    $cashier_receipt_path = $up['public_id'];
                } else {
                    $fname     = $publicId . '.' . $ext;
                    $uploadDir = dirname(__DIR__) . '/assets/uploads/';
                    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                    if (move_uploaded_file($file['tmp_name'], $uploadDir . $fname)) {
                        $cashier_receipt_path = $fname;
                    }
                }
            }

            $upd = $pdo->prepare("
                UPDATE requests
                SET payment_status = 'Payment Submitted',
                    cashier_verified_by = ?,
                    cashier_verified_name = ?,
                    cashier_verified_at = NOW(),
                    cashier_or_number = ?,
                    cashier_receipt_path = ?,
                    payment_rejected_reason = NULL
                WHERE id = ?
            ");
            $upd->execute([$cashier_id, $cashier_name, $or_number ?: null, $cashier_receipt_path, $request_id]);

            $pdo->prepare("INSERT INTO request_history (request_id, old_status, new_status, changed_by, notes) VALUES (?, ?, ?, ?, ?)")
                ->execute([$request_id, $req['request_status'], $req['request_status'], $cashier_name, 'Cashier verified payment' . ($or_number ? ' (OR #' . $or_number . ')' : '')]);

            logSystemAction($pdo, 'Cashier verified payment for request ' . $req['control_number'], $cashier_name, 'cashier', $req['control_number']);
            $pdo->commit();

            // Notify Admin/Super Admin recipients that Cashier verified payment
            $recRaw = $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key = 'notification_recipients'")->fetchColumn();
            if ($recRaw) {
                $emails = array_filter(array_map('trim', preg_split('/[\r\n,]+/', $recRaw)));
                $subj = 'Cashier Verified Payment — ' . $req['control_number'];
                $body = '<p>Cashier <strong>' . htmlspecialchars($cashier_name) . '</strong> verified payment for request <strong>' . htmlspecialchars($req['control_number']) . '</strong> (' . htmlspecialchars($req['last_name'] . ', ' . $req['first_name']) . ').</p>'
                      . ($or_number ? '<p><strong>OR Number:</strong> ' . htmlspecialchars($or_number) . '</p>' : '')
                      . '<p>Please cross-check the Cashier receipt against the student\'s upload in Manage Requests and proceed to processing.</p>';
                foreach ($emails as $em) {
                    if (filter_var($em, FILTER_VALIDATE_EMAIL)) {
                        sendMail($pdo, $em, 'Registrar Admin', $subj, $body);
                    }
                }
            }

            $_SESSION['flash_success'] = 'Payment verified for ' . htmlspecialchars($req['control_number']) . ' and Registrar notified.';
        } else {
            $reason = trim($_POST['reject_reason'] ?? '');
            if (empty($reason)) {
                $pdo->rollBack();
                $_SESSION['flash_error'] = 'Please enter a reason for rejecting the payment.';
                header('Location: manage_payments.php');
                exit();
            }

            $pdo->prepare("
                UPDATE requests
                SET payment_status = 'Awaiting Payment',
                    cashier_verified_by = NULL,
                    cashier_verified_name = NULL,
                    cashier_verified_at = NULL,
                    payment_rejected_reason = ?
                WHERE id = ?
            ")->execute([$reason, $request_id]);

            $pdo->prepare("INSERT INTO request_history (request_id, old_status, new_status, changed_by, notes) VALUES (?, ?, ?, ?, ?)")
                ->execute([$request_id, $req['request_status'], $req['request_status'], $cashier_name, 'Cashier rejected payment: ' . $reason]);

            logSystemAction($pdo, 'Cashier rejected payment for request ' . $req['control_number'], $cashier_name, 'cashier', $req['control_number']);
            $pdo->commit();

            if (!empty($req['email'])) {
                $body = '<p>Dear ' . htmlspecialchars($req['first_name']) . ',</p>'
                      . '<p>Your payment proof for request <strong>' . htmlspecialchars($req['control_number']) . '</strong> needs attention:</p>'
                      . '<p><em>' . htmlspecialchars($reason) . '</em></p>'
                      . '<p>Please upload a valid proof of payment and reference number in your Requests tab.</p>';
                sendMail($pdo, $req['email'], $req['first_name'], 'Payment Re-upload Needed — ' . $req['control_number'], $body);
            }

            $_SESSION['flash_success'] = 'Payment marked for re-upload on ' . htmlspecialchars($req['control_number']) . '.';
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[cashier/manage_payments] ' . $e->getMessage());
        $_SESSION['flash_error'] = 'An error occurred while updating payment status.';
    }

    header('Location: manage_payments.php');
    exit();
}

$search = trim($_GET['search'] ?? '');
$filter = $_GET['filter'] ?? 'pending';

$where = ["r.request_status != 'Cancelled'"];
$params = [];

if ($filter === 'pending') {
    $where[] = "r.cashier_verified_at IS NULL AND r.payment_status IN ('Payment Submitted', 'Awaiting Payment')";
} elseif ($filter === 'verified') {
    $where[] = "r.cashier_verified_at IS NOT NULL";
}

if ($search !== '') {
    $where[] = "(r.control_number LIKE ? OR r.payment_reference LIKE ? OR u.last_name LIKE ? OR u.first_name LIKE ? OR u.student_number LIKE ?)";
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

$sql = "
    SELECT r.*, u.first_name, u.last_name, u.student_number, u.email
    FROM requests r
    JOIN users u ON r.user_id = u.id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY (r.payment_status = 'Payment Submitted') DESC, r.date_filed DESC
    LIMIT 100
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Payments | PUP e-DocuServe Cashier</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
</head>
<body class="app-shell">

<?php $current_page = 'payments'; include __DIR__ . '/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="page-title">
            <button type="button" class="sidebar-toggle me-2" onclick="document.getElementById('staffSidebar').classList.toggle('open')"><i class="fas fa-bars"></i></button>
            <i class="fas fa-receipt" style="color:var(--pup-maroon);"></i> Verify Payments
        </div>
        <?php $account_href = 'account_settings.php'; include __DIR__ . '/../includes/admin_topbar.php'; ?>
    </div>

    <div class="page-content">
        <?php if ($flash_success): ?>
            <div class="alert alert-success alert-dismissible fade show"><?= htmlspecialchars($flash_success) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if ($flash_error): ?>
            <div class="alert alert-danger alert-dismissible fade show"><?= htmlspecialchars($flash_error) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>

        <div class="section-card">
            <div class="section-header">
                <span>Payment Verification Queue</span>
                <form method="GET" class="d-flex gap-2 flex-wrap">
                    <select name="filter" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                        <option value="pending" <?= $filter === 'pending' ? 'selected' : '' ?>>Pending Cashier</option>
                        <option value="verified" <?= $filter === 'verified' ? 'selected' : '' ?>>Cashier Verified</option>
                        <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>All Active</option>
                    </select>
                    <input type="text" name="search" class="form-control form-control-sm" style="width:14rem;" placeholder="Control no., Ref no., student..." value="<?= htmlspecialchars($search) ?>">
                    <button type="submit" class="btn btn-pup btn-sm"><i class="fas fa-search"></i></button>
                </form>
            </div>
            <div style="overflow-x:auto;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Control No.</th>
                            <th>Student</th>
                            <th>Method &amp; Ref No.</th>
                            <th>Amount</th>
                            <th>Cashier Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">No matching requests.</td></tr>
                        <?php else: foreach ($rows as $r): ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars($r['control_number']) ?></strong>
                                <div class="text-muted" style="font-size:0.75rem;"><?= date('m/d/Y', strtotime($r['date_filed'])) ?></div>
                            </td>
                            <td>
                                <?= htmlspecialchars($r['last_name'] . ', ' . $r['first_name']) ?>
                                <div class="text-muted" style="font-size:0.75rem;"><?= htmlspecialchars($r['student_number'] ?? 'Pre-2008 Alumni') ?></div>
                            </td>
                            <td>
                                <div><?= htmlspecialchars($r['payment_method'] ?? '—') ?></div>
                                <?php if (!empty($r['payment_reference'])): ?>
                                    <code style="font-size:0.78rem;"><?= htmlspecialchars($r['payment_reference']) ?></code>
                                <?php endif; ?>
                            </td>
                            <td><strong>&#8369; <?= number_format((float)$r['total_amount'], 2) ?></strong></td>
                            <td>
                                <?php if (!empty($r['cashier_verified_at'])): ?>
                                    <span class="badge bg-success"><i class="fas fa-check me-1"></i>Verified</span>
                                    <?php if (!empty($r['cashier_or_number'])): ?>
                                        <div class="text-muted" style="font-size:0.75rem;">OR: <?= htmlspecialchars($r['cashier_or_number']) ?></div>
                                    <?php endif; ?>
                                <?php elseif ($r['payment_status'] === 'Payment Submitted'): ?>
                                    <span class="badge bg-warning text-dark">Proof Uploaded</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Awaiting Payment</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-group">
                                    <button type="button" class="btn-icon" title="View Request Form / Payment Voucher"
                                        onclick="openRequestFormModal(<?= (int)$r['id'] ?>, '<?= htmlspecialchars($r['control_number'], ENT_QUOTES) ?>')">
                                        <i class="fas fa-file-invoice"></i>
                                    </button>
                                    <?php if (!empty($r['bank_slip_path']) || !empty($r['receipt_path'])): ?>
                                    <button type="button" class="btn-icon" title="Preview Student Upload"
                                        onclick="previewSlip(<?= (int)$r['id'] ?>, '<?= !empty($r['receipt_path']) ? 'receipt' : 'proof' ?>', 'Student Payment Proof')">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <?php endif; ?>
                                    <?php if (!empty($r['cashier_receipt_path'])): ?>
                                    <button type="button" class="btn-icon" title="Preview Cashier Receipt"
                                        onclick="previewSlip(<?= (int)$r['id'] ?>, 'cashier_receipt', 'Cashier Official Receipt')">
                                        <i class="fas fa-receipt"></i>
                                    </button>
                                    <?php endif; ?>
                                    <?php if (empty($r['cashier_verified_at'])): ?>
                                    <button type="button" class="btn-icon btn-icon-primary" title="Verify Payment"
                                        onclick="openVerifyModal(<?= (int)$r['id'] ?>, '<?= htmlspecialchars($r['control_number'], ENT_QUOTES) ?>', '<?= htmlspecialchars($r['payment_reference'] ?? '', ENT_QUOTES) ?>')">
                                        <i class="fas fa-check"></i>
                                    </button>
                                    <button type="button" class="btn-icon text-danger" title="Reject / Request Re-upload"
                                        onclick="openRejectModal(<?= (int)$r['id'] ?>, '<?= htmlspecialchars($r['control_number'], ENT_QUOTES) ?>')">
                                        <i class="fas fa-times"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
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

<!-- Verify Payment Modal -->
<div class="modal fade" id="verifyModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background:var(--pup-maroon);color:#fff;">
                <h5 class="modal-title"><i class="fas fa-check-circle me-2"></i>Verify Payment</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="verify">
                <input type="hidden" name="request_id" id="verifyReqId">
                <div class="modal-body">
                    <p class="mb-2">Control Number: <strong id="verifyCtrl"></strong></p>
                    <p class="mb-3 small text-muted">Student Reference: <span id="verifyStudentRef">—</span></p>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Cashier Official Receipt (OR) Number</label>
                        <input type="text" name="cashier_or_number" class="form-control" placeholder="e.g. OR-2026-00123">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Upload Cashier Receipt Copy (JPG, PNG, or PDF)</label>
                        <input type="file" name="cashier_receipt" class="form-control" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf">
                        <div class="form-text">Shared with Registrar Admin for cross-checking against the student's upload.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-pup btn-sm"><i class="fas fa-check"></i> Confirm Verification</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reject Payment Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="fas fa-times-circle me-2"></i>Reject Payment Proof</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="request_id" id="rejectReqId">
                <div class="modal-body">
                    <p class="mb-2">Control Number: <strong id="rejectCtrl"></strong></p>
                    <label class="form-label small fw-semibold">Reason for Re-upload <span class="text-danger">*</span></label>
                    <textarea name="reject_reason" class="form-control" rows="3" required placeholder="e.g. Unclear receipt photo, mismatched reference number..."></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm">Send Back to Student</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/preview_modal.php'; ?>

<!-- Request Form Modal (keeps Cashier inside /cashier/) -->
<div class="modal fade" id="requestFormModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background:var(--pup-maroon);color:#fff;">
                <h5 class="modal-title" id="reqFormModalTitle"><i class="fas fa-file-invoice me-2"></i>Request Form</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0" style="background:#f8fafc;">
                <iframe id="reqFormFrame" src="about:blank" style="width:100%;height:75vh;border:0;"></iframe>
            </div>
            <div class="modal-footer">
                <a href="#" id="reqFormPdfBtn" target="_blank" rel="noopener" class="btn btn-outline-danger btn-sm">
                    <i class="fas fa-file-pdf me-1"></i>Download PDF
                </a>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/ui.js"></script>
<script>
function openRequestFormModal(id, ctrl) {
    document.getElementById('reqFormModalTitle').innerHTML = '<i class="fas fa-file-invoice me-2"></i>Request Form — ' + ctrl;
    document.getElementById('reqFormFrame').src = 'request_form.php?id=' + encodeURIComponent(id);
    document.getElementById('reqFormPdfBtn').href = 'request_form.php?id=' + encodeURIComponent(id) + '&pdf=1';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('requestFormModal')).show();
}
function previewSlip(id, type, title) {
    fetch('../includes/get_slip_url.php?request_id=' + encodeURIComponent(id) + '&type=' + encodeURIComponent(type))
        .then(r => r.json())
        .then(d => {
            if (d.url) openUnifiedPreview(d.url, title);
            else alert('File unavailable.');
        })
        .catch(() => alert('Could not load file.'));
}
function openVerifyModal(id, ctrl, ref) {
    document.getElementById('verifyReqId').value = id;
    document.getElementById('verifyCtrl').textContent = ctrl;
    document.getElementById('verifyStudentRef').textContent = ref || 'None provided';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('verifyModal')).show();
}
function openRejectModal(id, ctrl) {
    document.getElementById('rejectReqId').value = id;
    document.getElementById('rejectCtrl').textContent = ctrl;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('rejectModal')).show();
}
</script>
</body>
</html>
