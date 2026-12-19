<?php
session_start();
require_once '../config/db.php';
require_once '../includes/mailer.php';
require_once __DIR__ . '/csrf.php';

if (isset($_SESSION['user_id']))  { header("Location: ../student/index.php"); exit(); }
if (isset($_SESSION['admin_id'])) {
    $role = $_SESSION['admin_role'] ?? 'admin';
    $roleDir = match($role) { 'superadmin' => 'superadmin', 'cashier' => 'cashier', default => 'admin' };
    header("Location: ../" . $roleDir . "/index.php");
    exit();
}

$courses = [
    'BACHELOR OF SCIENCE IN PSYCHOLOGY',
    'BACHELOR OF SECONDARY EDUCATION MAJOR IN ENGLISH',
    'BACHELOR OF SECONDARY EDUCATION MAJOR IN SOCIAL STUDIES',
    'BACHELOR OF ELEMENTARY EDUCATION',
    'BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY',
    'BACHELOR OF SCIENCE IN COMPUTER ENGINEERING',
    'BACHELOR OF SCIENCE IN INDUSTRIAL ENGINEERING',
    'BACHELOR OF SCIENCE IN BUSINESS ADMINISTRATION MAJOR IN HUMAN RESOURCE MANAGEMENT',
    'DIPLOMA IN COMPUTER ENGINEERING TECHNOLOGY',
    'DIPLOMA IN INFORMATION TECHNOLOGY',
];

$ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
$maxPerDay = 3;
$isRateLimited = false;

try {
    $rlStmt = $pdo->prepare("
        SELECT COUNT(*) FROM account_recovery_requests
        WHERE ip_address = ? AND created_at > (NOW() - INTERVAL 24 HOUR)
    ");
    $rlStmt->execute([$ip]);
    if ((int)$rlStmt->fetchColumn() >= $maxPerDay) {
        $isRateLimited = true;
    }
} catch (Throwable $e) {
    // Table may not exist yet before migration is run
}

$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $lastName      = trim($_POST['last_name'] ?? '');
    $firstName     = trim($_POST['first_name'] ?? '');
    $studentNumber = trim($_POST['student_number'] ?? '');
    $dob           = trim($_POST['date_of_birth'] ?? '');
    $courseSelect  = trim($_POST['course'] ?? '');
    $courseOther   = trim($_POST['course_other'] ?? '');
    $yearAdmitted  = trim($_POST['year_admitted'] ?? '');
    $contactEmail  = trim($_POST['contact_email'] ?? '');
    $concern       = trim($_POST['concern'] ?? '');

    $course = ($courseSelect === '__OTHER__') ? $courseOther : $courseSelect;

    if ($isRateLimited) {
        $error = "You have reached the maximum number of account recovery requests (3 per 24 hours). Please try again tomorrow or visit the Registrar's Office.";
    } elseif ($lastName === '' || $firstName === '') {
        $error = "First Name and Last Name are required.";
    } elseif ($dob === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
        $error = "Please enter a valid Date of Birth.";
    } elseif ($course === '') {
        $error = "Please select or enter your Course / Program.";
    } elseif ($yearAdmitted === '' || !ctype_digit($yearAdmitted) || (int)$yearAdmitted < 1950 || (int)$yearAdmitted > (int)date('Y')) {
        $error = "Please enter a valid Year Admitted.";
    } elseif ($contactEmail === '' || !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid Contact Email address.";
    } else {
        $snVal = ($studentNumber !== '') ? $studentNumber : null;
        $concernVal = ($concern !== '') ? $concern : null;

        try {
            $ins = $pdo->prepare("
                INSERT INTO account_recovery_requests
                    (last_name, first_name, student_number, date_of_birth, course, year_admitted, contact_email, concern, ip_address)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([
                $lastName,
                $firstName,
                $snVal,
                $dob,
                $course,
                (int)$yearAdmitted,
                $contactEmail,
                $concernVal,
                $ip,
            ]);

            $studentHtml = emailRecoveryReceived($firstName);
            sendMail($pdo, $contactEmail, $firstName, 'Account Recovery Request Received — PUP e-DocuServe', $studentHtml);

            notifyAdminsRecoveryRequest($pdo, [
                'first_name'     => $firstName,
                'last_name'      => $lastName,
                'student_number' => $snVal,
                'course'         => $course,
                'year_admitted'  => $yearAdmitted,
                'contact_email'  => $contactEmail,
            ]);

            $success = "We received your account recovery request. Our staff will review it and respond to " . htmlspecialchars($contactEmail) . " within 1–3 business days.";
        } catch (Throwable $e) {
            error_log('Account recovery submission failed: ' . $e->getMessage());
            $error = "Unable to submit your request right now. Please try again later or visit the Registrar's Office.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Recovery | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <style>
        :root { --pup-red: #6D1A1A; }
        .card-box { max-width: 560px; }
        .page-title { font-size: 18px; font-weight: 700; color: var(--pup-red); margin-bottom: 8px; }
        .page-sub { font-size: 12px; color: #888; margin-bottom: 20px; line-height: 1.5; }
        .btn-submit { background: var(--pup-red); color: white; border: none; padding: 9px 24px; border-radius: 4px; font-size: 13px; font-weight: 600; cursor: pointer; width: 100%; transition: background 0.2s; }
        .btn-submit:hover { background: #8B2020; }
        .btn-submit:disabled { background: #999; cursor: not-allowed; }
        .req { color: #B3261E; }
    </style>
</head>
<body class="app-shell">

<nav class="navbar-pup">
    <a href="../index.php" class="brand">
        <img src="../assets/images/pup-logo.png" alt="PUP" onerror="this.style.display='none'">
        <div class="brand-text">PUP e-DocuServe <span>Biñan Campus — Online Document Request</span></div>
    </a>
</nav>

<div class="wrapper">
    <div class="card-box">
        <div class="card-header-pup">
            <img src="../assets/images/pup-logo.png" alt="PUP" onerror="this.style.display='none'">
            <div>
                <div class="header-text">PUP e-DocuServe</div>
                <div class="header-sub">Biñan Campus — Online Document Request</div>
            </div>
        </div>

        <div class="card-body-pup">
            <div class="page-title"><i class="fas fa-user-lock me-2"></i>Account Recovery</div>
            <div class="page-sub">
                Forgot your registered email or no longer have access to it? Submit your details below so the Registrar&rsquo;s Office can verify your identity and send a password reset link to your new contact email.
            </div>

            <?php if ($success): ?>
                <div class="alert alert-success py-2 mb-3" role="alert" style="font-size:13px;">
                    <i class="fas fa-check-circle me-1"></i> <?= $success ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger py-2 mb-3" role="alert" style="font-size:13px;">
                    <i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <?php if ($isRateLimited && !$success && !$error): ?>
                <div class="alert alert-warning py-2 mb-3" role="alert" style="font-size:13px;">
                    <i class="fas fa-clock me-1"></i> You have reached the limit of 3 recovery requests in 24 hours. Please wait before submitting again.
                </div>
            <?php endif; ?>

            <?php if (!$success): ?>
            <form method="POST" action="">
                <?= csrf_field() ?>

                <div class="row g-2 mb-2">
                    <div class="col-md-6">
                        <label for="lastName" class="form-label">Last Name <span class="req">*</span></label>
                        <input type="text" name="last_name" id="lastName" class="form-control"
                            placeholder="As registered at PUP"
                            value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label for="firstName" class="form-label">First Name <span class="req">*</span></label>
                        <input type="text" name="first_name" id="firstName" class="form-control"
                            placeholder="First Name"
                            value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>" required>
                    </div>
                </div>

                <div class="row g-2 mb-2">
                    <div class="col-md-6">
                        <label for="studentNumber" class="form-label">Student Number <span class="text-muted" style="font-weight:400;">(Optional for pre-2011)</span></label>
                        <input type="text" name="student_number" id="studentNumber" class="form-control"
                            placeholder="e.g. 2023-00001-BN-0"
                            value="<?= htmlspecialchars($_POST['student_number'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label for="dob" class="form-label">Date of Birth <span class="req">*</span></label>
                        <input type="date" name="date_of_birth" id="dob" class="form-control"
                            value="<?= htmlspecialchars($_POST['date_of_birth'] ?? '') ?>" required>
                    </div>
                </div>

                <div class="mb-2">
                    <label for="courseSelect" class="form-label">Course / Program <span class="req">*</span></label>
                    <select name="course" id="courseSelect" class="form-select" required>
                        <option value="">-- Select Course / Program --</option>
                        <?php foreach ($courses as $c): ?>
                            <option value="<?= htmlspecialchars($c) ?>" <?= (($_POST['course'] ?? '') === $c) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c) ?>
                            </option>
                        <?php endforeach; ?>
                        <option value="__OTHER__" <?= (($_POST['course'] ?? '') === '__OTHER__') ? 'selected' : '' ?>>Other (please specify)</option>
                    </select>
                </div>

                <div class="mb-2" id="courseOtherWrap" style="display: <?= (($_POST['course'] ?? '') === '__OTHER__') ? 'block' : 'none' ?>;">
                    <label for="courseOther" class="form-label">Specify Course / Program <span class="req">*</span></label>
                    <input type="text" name="course_other" id="courseOther" class="form-control"
                        placeholder="Enter your course / program name"
                        value="<?= htmlspecialchars($_POST['course_other'] ?? '') ?>">
                </div>

                <div class="row g-2 mb-2">
                    <div class="col-md-5">
                        <label for="yearAdmitted" class="form-label">Year Admitted <span class="req">*</span></label>
                        <input type="number" name="year_admitted" id="yearAdmitted" class="form-control"
                            min="1950" max="<?= date('Y') ?>" placeholder="e.g. 2023"
                            value="<?= htmlspecialchars($_POST['year_admitted'] ?? '') ?>" required>
                    </div>
                    <div class="col-md-7">
                        <label for="contactEmail" class="form-label">Contact Email (for Reset Link) <span class="req">*</span></label>
                        <input type="email" name="contact_email" id="contactEmail" class="form-control"
                            placeholder="your.active.email@example.com"
                            value="<?= htmlspecialchars($_POST['contact_email'] ?? '') ?>" required>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="concern" class="form-label">Additional Concern <span class="text-muted" style="font-weight:400;">(Optional)</span></label>
                    <textarea name="concern" id="concern" rows="3" class="form-control"
                        placeholder="Briefly describe your issue (e.g., lost access to old email, misspelled name)..."><?= htmlspecialchars($_POST['concern'] ?? '') ?></textarea>
                </div>

                <button type="submit" class="btn-submit" <?= $isRateLimited ? 'disabled' : '' ?>>
                    <i class="fas fa-paper-plane me-2"></i>Submit Recovery Request
                </button>
            </form>
            <?php endif; ?>

            <a href="login.php" class="back-link">
                <i class="fas fa-arrow-left me-1"></i>Back to Login
            </a>
        </div>
    </div>
</div>

<div class="footer-pup">
    &copy; <?= date('Y') ?> Polytechnic University of the Philippines &ndash; Biñan Campus
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('courseSelect')?.addEventListener('change', function () {
    const wrap = document.getElementById('courseOtherWrap');
    const otherInput = document.getElementById('courseOther');
    if (this.value === '__OTHER__') {
        wrap.style.display = 'block';
        otherInput.setAttribute('required', 'required');
    } else {
        wrap.style.display = 'none';
        otherInput.removeAttribute('required');
    }
});
</script>
</body>
</html>
