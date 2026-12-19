<?php
/**
 * Shared Account Recovery management panel for Admin and Super Admin.
 * Expects $pdo, $admin_id, $admin_name, $admin_role to be set, and csrf.php / mailer.php / session_timeout.php loaded.
 */

$success = '';
$error   = '';

/**
 * Find best-matching user row and compute match confidence.
 */
function findRecoveryMatch(PDO $pdo, array $req): array
{
    $user = null;
    $sn = trim((string)($req['student_number'] ?? ''));

    if ($sn !== '') {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE student_number = ? LIMIT 1");
        $stmt->execute([$sn]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    if (!$user) {
        $stmt = $pdo->prepare("
            SELECT * FROM users
            WHERE LOWER(last_name) = LOWER(?) AND LOWER(first_name) = LOWER(?) AND date_of_birth = ?
            LIMIT 1
        ");
        $stmt->execute([$req['last_name'], $req['first_name'], $req['date_of_birth']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    if (!$user) {
        $stmt = $pdo->prepare("
            SELECT * FROM users
            WHERE LOWER(last_name) = LOWER(?) AND date_of_birth = ?
            LIMIT 1
        ");
        $stmt->execute([$req['last_name'], $req['date_of_birth']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    if (!$user) {
        return ['user' => null, 'confidence' => 'none'];
    }

    $checks = [
        strcasecmp(trim($user['last_name']), trim($req['last_name'])) === 0,
        strcasecmp(trim($user['first_name']), trim($req['first_name'])) === 0,
        ($user['date_of_birth'] ?? '') === ($req['date_of_birth'] ?? ''),
        strcasecmp(trim((string)($user['course'] ?? '')), trim((string)($req['course'] ?? ''))) === 0,
        (string)($user['year_admitted'] ?? '') === (string)($req['year_admitted'] ?? ''),
    ];
    if ($sn !== '') {
        $checks[] = strcasecmp(trim((string)($user['student_number'] ?? '')), $sn) === 0;
    }

    $allMatch = !in_array(false, $checks, true);
    return ['user' => $user, 'confidence' => $allMatch ? 'exact' : 'partial'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['recovery_action'])) {
    csrf_verify();
    $action    = $_POST['recovery_action'];
    $requestId = intval($_POST['request_id'] ?? 0);

    $reqStmt = $pdo->prepare("SELECT * FROM account_recovery_requests WHERE id = ? LIMIT 1");
    $reqStmt->execute([$requestId]);
    $reqRow = $reqStmt->fetch(PDO::FETCH_ASSOC);

    if (!$reqRow) {
        $error = "Recovery request not found.";
    } elseif ($action === 'send_reset') {
        $userId = intval($_POST['user_id'] ?? 0);
        $uStmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $uStmt->execute([$userId]);
        $matchedUser = $uStmt->fetch(PDO::FETCH_ASSOC);

        if (!$matchedUser) {
            $error = "No matching student account selected.";
        } elseif ($reqRow['status'] !== 'Pending') {
            $error = "This recovery request has already been processed.";
        } else {
            $newEmail = trim($reqRow['contact_email']);
            $oldEmail = trim($matchedUser['email']);
            $emailConflict = false;

            if (strcasecmp($newEmail, $oldEmail) !== 0) {
                $dupStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
                $dupStmt->execute([$newEmail, $userId]);
                if ($dupStmt->fetch()) {
                    $emailConflict = true;
                    $error = "Cannot update student email: another account already uses " . htmlspecialchars($newEmail) . ".";
                }
            }

            if (!$emailConflict) {
                if (strcasecmp($newEmail, $oldEmail) !== 0) {
                    $pdo->prepare("UPDATE users SET email = ? WHERE id = ?")
                        ->execute([$newEmail, $userId]);

                    $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role, target, details) VALUES (?, ?, ?, ?, ?, ?)")
                        ->execute([
                            'Updated student email via account recovery',
                            $admin_name,
                            $admin_id,
                            $admin_role,
                            "User ID $userId",
                            "Updated email from {$oldEmail} to {$newEmail} (Recovery ID {$requestId})"
                        ]);
                }

                $token   = bin2hex(random_bytes(32));
                $expires = date('Y-m-d H:i:s', time() + 3600);
                $pdo->prepare("UPDATE users SET reset_token = ?, reset_token_expires = ? WHERE id = ?")
                    ->execute([$token, $expires, $userId]);

                $appUrl = getenv('APP_URL') ?: ($_ENV['APP_URL'] ?? '');
                if (!empty($appUrl)) {
                    $resetUrl = rtrim($appUrl, '/') . '/auth/reset_password.php?token=' . $token;
                } else {
                    $scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                    $host     = $_SERVER['HTTP_HOST'] ?? 'localhost';
                    $basePath = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
                    $resetUrl = $scheme . '://' . $host . $basePath . '/auth/reset_password.php?token=' . $token;
                }

                $html = emailPasswordReset($matchedUser['first_name'], $resetUrl, 60);
                sendMail($pdo, $newEmail, $matchedUser['first_name'], 'Reset Your PUP e-DocuServe Password', $html);

                $pdo->prepare("UPDATE account_recovery_requests SET status = 'Resolved', resolved_by = ?, resolved_at = NOW() WHERE id = ?")
                    ->execute([$admin_name, $requestId]);

                $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role, target, details) VALUES (?, ?, ?, ?, ?, ?)")
                    ->execute([
                        'Sent account recovery reset link',
                        $admin_name,
                        $admin_id,
                        $admin_role,
                        "User ID $userId",
                        "Recovery ID {$requestId} resolved; reset link sent to {$newEmail}"
                    ]);

                $success = "Password reset link sent to " . htmlspecialchars($newEmail) . " and request marked as Resolved.";
            }
        }
    } elseif ($action === 'reject') {
        if ($reqRow['status'] !== 'Pending') {
            $error = "This recovery request has already been processed.";
        } else {
            $pdo->prepare("UPDATE account_recovery_requests SET status = 'Rejected', resolved_by = ?, resolved_at = NOW() WHERE id = ?")
                ->execute([$admin_name, $requestId]);

            $html = emailRecoveryRejected($reqRow['first_name']);
            sendMail($pdo, $reqRow['contact_email'], $reqRow['first_name'], 'Account Recovery Update — PUP e-DocuServe', $html);

            $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role, target, details) VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([
                    'Rejected account recovery request',
                    $admin_name,
                    $admin_id,
                    $admin_role,
                    "Recovery ID $requestId",
                    "Contact email: {$reqRow['contact_email']}"
                ]);

            $success = "Recovery request rejected and notification sent to " . htmlspecialchars($reqRow['contact_email']) . ".";
        }
    } elseif ($action === 'more_info') {
        $infoMessage = trim($_POST['info_message'] ?? '');
        if ($infoMessage === '') {
            $error = "Please enter a message before sending a request for more information.";
        } else {
            $html = emailRecoveryMoreInfo($reqRow['first_name'], $infoMessage);
            sendMail($pdo, $reqRow['contact_email'], $reqRow['first_name'], 'Account Recovery — Additional Information Needed', $html);

            $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role, target, details) VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([
                    'Requested more info for account recovery',
                    $admin_name,
                    $admin_id,
                    $admin_role,
                    "Recovery ID $requestId",
                    "Sent inquiry to {$reqRow['contact_email']}"
                ]);

            $success = "Follow-up email sent to " . htmlspecialchars($reqRow['contact_email']) . ".";
        }
    }
}

$filterStatus = $_GET['status'] ?? 'Pending';
if (!in_array($filterStatus, ['Pending', 'Resolved', 'Rejected', 'All'], true)) {
    $filterStatus = 'Pending';
}

$requests = [];
$counts = ['Pending' => 0, 'Resolved' => 0, 'Rejected' => 0];
$tableMissing = false;

try {
    $cStmt = $pdo->query("SELECT status, COUNT(*) AS cnt FROM account_recovery_requests GROUP BY status");
    foreach ($cStmt->fetchAll(PDO::FETCH_ASSOC) as $cRow) {
        $counts[$cRow['status']] = (int)$cRow['cnt'];
    }

    if ($filterStatus === 'All') {
        $rStmt = $pdo->query("SELECT * FROM account_recovery_requests ORDER BY FIELD(status, 'Pending', 'Resolved', 'Rejected'), created_at DESC");
    } else {
        $rStmt = $pdo->prepare("SELECT * FROM account_recovery_requests WHERE status = ? ORDER BY created_at DESC");
        $rStmt->execute([$filterStatus]);
    }
    $requests = $rStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $tableMissing = true;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Account Recovery | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <style>
        .match-exact   { background: var(--status-success); color: #fff; }
        .match-partial { background: var(--pup-gold); color: var(--text); }
        .match-none    { background: var(--status-danger); color: #fff; }
        .recovery-card {
            border: 1px solid var(--border, #E7E2DC);
            border-radius: 10px;
            background: #fff;
            margin-bottom: 16px;
            overflow: hidden;
        }
        .recovery-card-header {
            background: #FAF8F5;
            padding: 12px 16px;
            border-bottom: 1px solid var(--border, #E7E2DC);
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
        }
        .recovery-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            padding: 16px;
        }
        @media (max-width: 768px) {
            .recovery-grid { grid-template-columns: 1fr; }
        }
        .detail-box {
            border: 1px solid #eee;
            border-radius: 8px;
            padding: 12px 14px;
            background: #fcfcfc;
            font-size: 13px;
        }
        .detail-box h6 {
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--pup-maroon, #6D1A1A);
            font-weight: 700;
            margin-bottom: 10px;
        }
        .detail-row { display: flex; justify-content: space-between; gap: 8px; padding: 3px 0; border-bottom: 1px dashed #eee; }
        .detail-row:last-child { border-bottom: none; }
        .detail-label { color: #666; font-weight: 600; }
        .detail-val { color: #222; text-align: right; word-break: break-word; }
    </style>
</head>
<body class="app-shell">

<?php $current_page = 'account_recovery'; include 'sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-user-lock me-2" style="color:var(--pup-maroon);"></i>Account Recovery Requests</div>
        <?php $account_href = 'account_settings.php'; include __DIR__ . '/../includes/admin_topbar.php'; ?>
    </div>

    <div class="page-content">
        <?php if ($tableMissing): ?>
            <div class="alert alert-warning py-2 mb-3" style="font-size:13px;">
                <i class="fas fa-database me-1"></i>
                The <code>account_recovery_requests</code> table does not exist yet. Please run <code>database/migrate_se_v3.sql</code>.
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success py-2 mb-3" style="font-size:13px;"><i class="fas fa-check-circle me-1"></i> <?= $success ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger py-2 mb-3" style="font-size:13px;"><i class="fas fa-exclamation-circle me-1"></i> <?= $error ?></div>
        <?php endif; ?>

        <div class="section-card">
            <div class="section-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <i class="fas fa-life-ring me-2" style="color:var(--pup-maroon);"></i>Recovery Queue
                </div>
                <div class="btn-group btn-group-sm" role="group">
                    <a href="?status=Pending" class="btn <?= $filterStatus === 'Pending' ? 'btn-dark' : 'btn-outline-secondary' ?>">
                        Pending (<?= $counts['Pending'] ?>)
                    </a>
                    <a href="?status=Resolved" class="btn <?= $filterStatus === 'Resolved' ? 'btn-dark' : 'btn-outline-secondary' ?>">
                        Resolved (<?= $counts['Resolved'] ?>)
                    </a>
                    <a href="?status=Rejected" class="btn <?= $filterStatus === 'Rejected' ? 'btn-dark' : 'btn-outline-secondary' ?>">
                        Rejected (<?= $counts['Rejected'] ?>)
                    </a>
                    <a href="?status=All" class="btn <?= $filterStatus === 'All' ? 'btn-dark' : 'btn-outline-secondary' ?>">
                        All
                    </a>
                </div>
            </div>

            <div class="p-3">
                <?php if (empty($requests)): ?>
                    <div class="text-center text-muted py-4" style="font-size:13px;">
                        <i class="fas fa-inbox fa-2x mb-2 d-block opacity-50"></i>
                        No <?= strtolower($filterStatus) ?> account recovery requests found.
                    </div>
                <?php else: ?>
                    <?php foreach ($requests as $req):
                        $match = findRecoveryMatch($pdo, $req);
                        $mu = $match['user'];
                        $conf = $match['confidence'];
                        $confLabel = match($conf) {
                            'exact'   => 'Exact Match',
                            'partial' => 'Partial Match',
                            default   => 'No Match Found',
                        };
                        $confClass = match($conf) {
                            'exact'   => 'match-exact',
                            'partial' => 'match-partial',
                            default   => 'match-none',
                        };
                        $statusBadge = match($req['status']) {
                            'Resolved' => 'bg-success',
                            'Rejected' => 'bg-danger',
                            default    => 'bg-warning text-dark',
                        };
                    ?>
                    <div class="recovery-card">
                        <div class="recovery-card-header">
                            <div>
                                <strong>#<?= (int)$req['id'] ?> &mdash; <?= htmlspecialchars($req['first_name'] . ' ' . $req['last_name']) ?></strong>
                                <span class="badge <?= $statusBadge ?> ms-2"><?= htmlspecialchars($req['status']) ?></span>
                                <span class="badge <?= $confClass ?> ms-1"><?= $confLabel ?></span>
                            </div>
                            <div class="text-muted" style="font-size:12px;">
                                Submitted: <?= date('M d, Y h:i A', strtotime($req['created_at'])) ?>
                                <?php if (!empty($req['resolved_by'])): ?>
                                    &bull; Handled by <?= htmlspecialchars($req['resolved_by']) ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="recovery-grid">
                            <div class="detail-box">
                                <h6><i class="fas fa-file-signature me-1"></i> Submitted Details</h6>
                                <div class="detail-row"><span class="detail-label">Name:</span><span class="detail-val"><?= htmlspecialchars($req['first_name'] . ' ' . $req['last_name']) ?></span></div>
                                <div class="detail-row"><span class="detail-label">Student Number:</span><span class="detail-val"><?= htmlspecialchars($req['student_number'] ?: 'N/A (Pre-2011)') ?></span></div>
                                <div class="detail-row"><span class="detail-label">Date of Birth:</span><span class="detail-val"><?= htmlspecialchars($req['date_of_birth']) ?></span></div>
                                <div class="detail-row"><span class="detail-label">Course:</span><span class="detail-val"><?= htmlspecialchars($req['course'] ?? '') ?></span></div>
                                <div class="detail-row"><span class="detail-label">Year Admitted:</span><span class="detail-val"><?= htmlspecialchars((string)($req['year_admitted'] ?? '')) ?></span></div>
                                <div class="detail-row"><span class="detail-label">Contact Email:</span><span class="detail-val"><strong><?= htmlspecialchars($req['contact_email']) ?></strong></span></div>
                                <?php if (!empty($req['concern'])): ?>
                                <div class="mt-2 pt-2 border-top">
                                    <div class="detail-label mb-1">Concern:</div>
                                    <div style="color:#333; white-space:pre-line;"><?= htmlspecialchars($req['concern']) ?></div>
                                </div>
                                <?php endif; ?>
                            </div>

                            <div class="detail-box">
                                <h6><i class="fas fa-user-check me-1"></i> Matched Student Record</h6>
                                <?php if ($mu): ?>
                                    <div class="detail-row"><span class="detail-label">Name:</span><span class="detail-val"><?= htmlspecialchars($mu['first_name'] . ' ' . $mu['last_name']) ?></span></div>
                                    <div class="detail-row"><span class="detail-label">Student Number:</span><span class="detail-val"><?= htmlspecialchars($mu['student_number'] ?: 'N/A') ?></span></div>
                                    <div class="detail-row"><span class="detail-label">Date of Birth:</span><span class="detail-val"><?= htmlspecialchars($mu['date_of_birth'] ?? 'N/A') ?></span></div>
                                    <div class="detail-row"><span class="detail-label">Course:</span><span class="detail-val"><?= htmlspecialchars($mu['course'] ?? 'N/A') ?></span></div>
                                    <div class="detail-row"><span class="detail-label">Year Admitted:</span><span class="detail-val"><?= htmlspecialchars((string)($mu['year_admitted'] ?? 'N/A')) ?></span></div>
                                    <div class="detail-row"><span class="detail-label">Current Email:</span><span class="detail-val"><?= htmlspecialchars($mu['email']) ?></span></div>
                                    <div class="detail-row"><span class="detail-label">Account Status:</span><span class="detail-val"><span class="badge bg-secondary"><?= htmlspecialchars($mu['verification_status']) ?></span></span></div>
                                <?php else: ?>
                                    <div class="text-muted py-3 text-center">
                                        <i class="fas fa-user-times fa-lg mb-2 d-block"></i>
                                        No matching student record found in <code>users</code>.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if ($req['status'] === 'Pending'): ?>
                        <div class="px-3 pb-3 d-flex flex-wrap gap-2 justify-content-end">
                            <?php if ($mu): ?>
                            <form method="POST" action="" class="d-inline" onsubmit="return confirm('Send a password reset link to <?= htmlspecialchars($req['contact_email'], ENT_QUOTES) ?> and update their account email if changed?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="recovery_action" value="send_reset">
                                <input type="hidden" name="request_id" value="<?= (int)$req['id'] ?>">
                                <input type="hidden" name="user_id" value="<?= (int)$mu['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-success">
                                    <i class="fas fa-paper-plane me-1"></i>Send Reset Link
                                </button>
                            </form>
                            <?php endif; ?>

                            <button type="button" class="btn btn-sm btn-outline-primary"
                                onclick="openMoreInfoModal(<?= (int)$req['id'] ?>, '<?= htmlspecialchars($req['first_name'] . ' ' . $req['last_name'], ENT_QUOTES) ?>', '<?= htmlspecialchars($req['contact_email'], ENT_QUOTES) ?>')">
                                <i class="fas fa-envelope me-1"></i>Request More Info
                            </button>

                            <form method="POST" action="" class="d-inline" onsubmit="return confirm('Reject this recovery request and instruct the student to visit the Registrar\'s Office?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="recovery_action" value="reject">
                                <input type="hidden" name="request_id" value="<?= (int)$req['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-danger">
                                    <i class="fas fa-times me-1"></i>Reject
                                </button>
                            </form>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Request More Info Modal -->
<div class="modal fade" id="moreInfoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="recovery_action" value="more_info">
            <input type="hidden" name="request_id" id="moreInfoRequestId" value="">
            <div class="modal-header">
                <h5 class="modal-title" style="font-size:16px;"><i class="fas fa-envelope me-2"></i>Request More Info</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" style="font-size:13px;">
                <p class="mb-2">Sending inquiry to <strong id="moreInfoStudentName"></strong> (<span id="moreInfoEmail"></span>):</p>
                <textarea name="info_message" rows="4" class="form-control" required
                    placeholder="Specify what details or clarification you need from the student..."></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-paper-plane me-1"></i>Send Email</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function openMoreInfoModal(reqId, studentName, email) {
    document.getElementById('moreInfoRequestId').value = reqId;
    document.getElementById('moreInfoStudentName').textContent = studentName;
    document.getElementById('moreInfoEmail').textContent = email;
    const modal = new bootstrap.Modal(document.getElementById('moreInfoModal'));
    modal.show();
}
</script>
</body>
</html>
