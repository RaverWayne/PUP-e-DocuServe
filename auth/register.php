<?php
session_start();
require_once '../config/db.php';
require_once '../includes/mailer.php';
require_once '../includes/cloudinary.php';
require_once __DIR__ . '/csrf.php';

$errors = [];

$current_year = date('Y');
$years        = range($current_year, 2010);
$grad_years   = range($current_year + 10, 2000); // graduation: past graduates up to ~10 years ahead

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

$suffix_options = ['Jr.', 'Sr.', 'II', 'III', 'IV', 'V'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $student_number  = trim($_POST['student_number'] ?? '');
    $alumni_no_id    = !empty($_POST['alumni_no_id']);
    $email           = trim($_POST['email'] ?? '');
    $confirm_email   = trim($_POST['confirm_email'] ?? '');
    $password        = $_POST['password'] ?? '';
    $confirm_pass    = $_POST['confirm_password'] ?? '';
    $mobile          = trim($_POST['mobile_number'] ?? '');
    $last_name       = trim($_POST['last_name'] ?? '');
    $first_name      = trim($_POST['first_name'] ?? '');
    $middle_name     = trim($_POST['middle_name'] ?? '');
    $suffix_select   = $_POST['suffix_select'] ?? '';
    $suffix_custom   = trim($_POST['suffix_custom'] ?? '');
    $dob             = trim($_POST['date_of_birth'] ?? '');
    $address         = trim($_POST['address'] ?? '');
    $program_status  = $_POST['program_status'] ?? 'Undergraduate';
    $course          = trim($_POST['course'] ?? '');
    $year_admitted        = $_POST['year_admitted'] ?? '';
    $date_of_graduation   = $_POST['date_of_graduation'] ?? '';
    $admitted_as     = $_POST['admitted_as'] ?? 'New Freshman';
    $high_school     = trim($_POST['high_school'] ?? '');
    $hs_year_grad    = $_POST['hs_year_grad'] ?? '';
    $elementary      = trim($_POST['elementary'] ?? '');
    $elem_year_grad  = $_POST['elem_year_grad'] ?? '';

    $suffix_final = '';
    if (!empty($suffix_custom)) {
        $suffix_final = $suffix_custom;
    } elseif (!empty($suffix_select) && $suffix_select !== 'none') {
        $suffix_final = $suffix_select;
    }

    if ($alumni_no_id) {
        if (empty($year_admitted) || (int)$year_admitted > 2011) {
            $errors['_global'][] = "Missing Student Number option is only available for Alumni who graduated in 2011 or earlier (the last graduating batch of PUP Biñan Campus without the standard student number format).";
        }
        $student_number = null;
    } elseif (empty($student_number)) {
        $errors['student_number'] = "Student Number is required.";
    } elseif (!preg_match('/^\d{4}-\d{5}-BN-0$/', $student_number)) {
        $errors['student_number'] = "Student Number format is invalid. Expected format: YYYY-XXXXX-BN-0 (e.g. 2023-00001-BN-0).";
    } else {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE student_number = ?");
        $stmt->execute([$student_number]);
        if ($stmt->fetch()) {
            $errors['_global'][] = "This Student Number is already registered. Please check your number or contact the Registrar.";
        }
    }

    if (empty($email)) {
        $errors['email'] = "Email address is required.";
    } elseif (strtolower($email) === 'n/a') {
        $errors['email'] = "Email address cannot be 'N/A'.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = "Invalid email format.";
    } elseif ($email !== $confirm_email) {
        $errors['confirm_email'] = "Email addresses do not match.";
    } else {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $errors['_global'][] = "This email is already registered. Please use a different email.";
        }
    }

    if (empty($password)) {
        $errors['password'] = "Password is required.";
    } elseif (strlen($password) < 8) {
        $errors['password'] = "Password must be at least 8 characters.";
    } elseif (!preg_match('/[A-Z]/', $password)) {
        $errors['password'] = "Password must contain at least one uppercase letter (A-Z).";
    } elseif (!preg_match('/[a-z]/', $password)) {
        $errors['password'] = "Password must contain at least one lowercase letter (a-z).";
    } elseif (!preg_match('/[0-9]/', $password)) {
        $errors['password'] = "Password must contain at least one number (0-9).";
    } elseif ($password !== $confirm_pass) {
        $errors['confirm_password'] = "Passwords do not match.";
    }

    if (empty($mobile)) {
        $errors['mobile_number'] = "Mobile number is required.";
    } elseif (strtolower($mobile) === 'n/a') {
        $errors['mobile_number'] = "Mobile number cannot be 'N/A'.";
    } elseif (!preg_match('/^\d{11}$/', $mobile)) {
        $errors['mobile_number'] = "Mobile number must be exactly 11 numeric digits (e.g. 09171234567).";
    }

    if (empty($last_name))  $errors['last_name']  = "Last name is required.";
    if (empty($first_name)) $errors['first_name'] = "First name is required.";

    if (empty($middle_name)) {
        $errors['middle_name'] = "Middle name is required. Enter \"N/A\" if you have no middle name.";
    }

    // Date of birth: must be a real Y-m-d date with a 4-digit year
    if (empty($dob)) {
        $errors['date_of_birth'] = "Date of birth is required.";
    } else {
        $d     = DateTime::createFromFormat('Y-m-d', $dob);
        $valid = $d && $d->format('Y-m-d') === $dob;

        if (!$valid) {
            $errors['date_of_birth'] = "Date of birth is invalid. Please use a 4-digit year.";
        } elseif ($d > new DateTime('today')) {
            $errors['date_of_birth'] = "Date of birth cannot be in the future.";
        } elseif ($d > new DateTime('-15 years')) {
            $errors['date_of_birth'] = "Invalid date of birth. Applicant must be at least 15 years old.";
        } elseif ((int)$d->format('Y') < 1920) {
            $errors['date_of_birth'] = "Date of birth year must be 1920 or later.";
        }
    }

    if (empty($address)) $errors['address'] = "Permanent address is required.";

    if (empty($course)) {
        $errors['course'] = "Course/Program is required.";
    } elseif (!in_array($course, $courses, true)) {
        $errors['course'] = "Please select a valid Course/Program.";
    }

    if (empty($year_admitted)) {
        $errors['year_admitted'] = "Year admitted is required.";
    }

    if (empty($date_of_graduation)) {
        $errors['date_of_graduation'] = "Year of graduation is required.";
    }

    // Required profile photo validation (JPG/PNG, max 7MB = 5MB + 2MB allowance)
    $max_photo_size = 7 * 1024 * 1024;
    $photo_file     = $_FILES['profile_photo'] ?? null;
    $photo_ext      = $photo_file ? strtolower(pathinfo($photo_file['name'] ?? '', PATHINFO_EXTENSION)) : '';
    if (!$photo_file || $photo_file['error'] === UPLOAD_ERR_NO_FILE) {
        $errors['profile_photo'] = "Profile photo is required.";
    } elseif ($photo_file['error'] === UPLOAD_ERR_INI_SIZE || $photo_file['error'] === UPLOAD_ERR_FORM_SIZE || $photo_file['size'] > $max_photo_size) {
        $errors['profile_photo'] = "Profile photo is too large. Maximum allowed size is 7MB.";
    } elseif ($photo_file['error'] !== UPLOAD_ERR_OK) {
        $errors['profile_photo'] = "Profile photo upload failed. Please try again.";
    } elseif (!in_array($photo_ext, ['jpg', 'jpeg', 'png'], true)
        || !in_array((new finfo(FILEINFO_MIME_TYPE))->file($photo_file['tmp_name']), ['image/jpeg', 'image/png'], true)) {
        $errors['profile_photo'] = "Profile photo must be a valid JPG or PNG image.";
    }

    if (empty($errors)) {
        try {
                // Upload profile photo now that all fields passed validation
                $savedPhotoPath = null;
                $photoToken     = 'reg_' . bin2hex(random_bytes(8)) . '_' . time();
                $cloudinary     = getCloudinary();
                if ($cloudinary !== null) {
                    try {
                        $uploadResult = $cloudinary->uploadApi()->upload($photo_file['tmp_name'], [
                            'folder'          => 'edocuserve/profiles/students',
                            'type'            => 'upload',
                            'public_id'       => $photoToken,
                            'resource_type'   => 'image',
                            'allowed_formats' => ['jpg', 'jpeg', 'png'],
                        ]);
                        $savedPhotoPath = $uploadResult['public_id'];
                    } catch (\Exception $e) {
                        error_log('Registration profile upload failed: ' . $e->getMessage());
                        $errors['profile_photo'] = "Failed to upload profile photo. Please try again.";
                    }
                } else {
                    $filename = $photoToken . '.' . $photo_ext;
                    $dest     = '../assets/uploads/' . $filename;
                    if (!is_dir('../assets/uploads/')) mkdir('../assets/uploads/', 0755, true);
                    if (move_uploaded_file($photo_file['tmp_name'], $dest)) {
                        $savedPhotoPath = $filename;
                    } else {
                        $errors['profile_photo'] = "Failed to save profile photo. Please try again.";
                    }
                }

                if (empty($errors)) {
                $hashed_password = password_hash($password, PASSWORD_BCRYPT);

                // Store all form data as JSON — do NOT insert into users yet.
                // The user row is only created after they click the verification link.
                $formData = json_encode([
                    'student_number' => $student_number,
                    'last_name'      => $last_name,
                    'first_name'     => $first_name,
                    'middle_name'    => $middle_name,
                    'suffix'         => $suffix_final ?: null,
                    'email'          => $email,
                    'password'       => $hashed_password,
                    'date_of_birth'  => $dob,
                    'address'        => $address,
                    'mobile_number'  => $mobile,
                    'course'         => $course,
                    'year_admitted'  => $year_admitted ?: null,
                    'date_of_graduation' => $date_of_graduation ?: null,
                    'admitted_as'    => $admitted_as,
                    'program_status' => $program_status,
                    'high_school'    => $high_school,
                    'hs_year_grad'   => $hs_year_grad ?: null,
                    'elementary'     => $elementary,
                    'elem_year_grad' => $elem_year_grad ?: null,
                    'profile_photo'  => $savedPhotoPath,
                ]);

                $token     = bin2hex(random_bytes(32)); // 64-char secure token
                $expiresAt = date('Y-m-d H:i:s', strtotime('+24 hours'));

                // INSERT or replace if same email re-submits before expiry
                $pdo->prepare("
                    INSERT INTO email_verifications (token, student_number, email, form_data, expires_at)
                    VALUES (?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        token          = VALUES(token),
                        student_number = VALUES(student_number),
                        form_data      = VALUES(form_data),
                        expires_at     = VALUES(expires_at)
                ")->execute([$token, $student_number, $email, $formData, $expiresAt]);

                $scheme    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $host      = $_SERVER['HTTP_HOST'] ?? 'localhost';
                // Derive base path from current script so this works on both
                // localhost/edocuserve/ and Railway's root path.
                $scriptDir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
                $basePath  = rtrim(dirname($scriptDir), '/\\'); // one level up from /auth
                $verifyUrl = $scheme . '://' . $host . $basePath . '/auth/verify_email.php?token=' . urlencode($token);

                // Send verification email — failure must never block the page
                try {
                    sendMail($pdo, $email, $first_name,
                        'Verify Your Email — PUP e-DocuServe',
                        emailVerifyAddress($first_name, $verifyUrl));
                } catch (Throwable $e) {
                    error_log('Verification email send failed: ' . $e->getMessage());
                }
                } // end if empty($errors) after photo upload

            } catch (PDOException $e) {
                error_log('Email verification store failed: ' . $e->getMessage());
                if ($e->getCode() === '23000') {
                    $errors['_global'][] = "This Student Number or email is already registered.";
                } else {
                    $errors['_global'][] = "Registration failed. Please check your details and try again.";
                }
            }

        if (empty($errors)) {
            header("Location: login.php?verify_sent=1");
            exit();
        }
    }
}

// Collect field-level errors (excludes _global)
$fieldErrors = array_filter($errors, fn($k) => $k !== '_global', ARRAY_FILTER_USE_KEY);
$globalErrors = $errors['_global'] ?? [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | PUP e-DocuServe</title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <style>
        :root { --pup-red: #6D1A1A; }

        .navbar-pup .nav-actions { display: flex; gap: 8px; }

        .btn-nav-login {
            background: var(--pup-gold);
            color: #1a1a1a;
            border: none;
            padding: 6px 18px;
            border-radius: 4px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
        }
        .btn-nav-login:hover { background: var(--pup-gold-50); color: #1a1a1a; }

        .section-header {
            background: #FBF9F6;
            padding: 10px 16px;
            font-weight: 600;
            font-size: 13px;
            color: #333;
            border-bottom: 1px solid #ddd;
        }

        .section-body { padding: 20px; }

        .form-label { font-size: 12px; font-weight: 600; color: #555; margin-bottom: 4px; }
        .form-label .req { color: var(--pup-red); }

        .field-hint { font-size: 11px; color: #888; margin-top: 3px; }
        .field-hint.warn { color: var(--pup-red); }

        .program-status-group { display: flex; gap: 20px; margin-bottom: 12px; }
        .program-status-group label { font-size: 13px; cursor: pointer; }

        .btn-submit {
            background: var(--pup-red); color: white; border: none;
            padding: 10px 32px; border-radius: 5px; font-size: 14px;
            font-weight: 600; cursor: pointer; transition: background 0.2s;
        }
        .btn-submit:hover { background: #8B2020; }

        .suffix-wrapper { display: flex; gap: 8px; }
        .suffix-wrapper select { flex: 0 0 120px; }
        .suffix-wrapper input  { flex: 1; }

        .pwd-req.valid { color: var(--status-success); font-weight: 600; }
        .pwd-req.valid i { color: var(--status-success); }
    </style>
</head>
<body class="app-shell">

<nav class="navbar-pup">
    <a href="../index.php" class="brand">
        <img src="../assets/images/pup-logo.png" alt="PUP Logo" onerror="this.style.display='none'">
        <div class="brand-text">
            PUP e-DocuServe
            <span>Biñan Campus — Online Document Request</span>
        </div>
    </a>
    <div class="nav-actions">
        <a href="login.php" class="btn-nav-login">Login</a>
    </div>
</nav>

<div class="register-wrapper">

    <div class="register-notice">
         <strong>For all students and graduates of PUP Biñan Campus, including bachelor's degree and diploma programs.</strong>
    </div>

    <p class="text-muted mb-1" style="font-size:13px;">Use the form below to create a new account.</p>
    <div class="register-title"><i class="fas fa-pencil-alt me-2"></i>Register</div>
    <hr class="mb-4">

    <?php if (!empty($globalErrors) || !empty($fieldErrors)): ?>
        <?php if (!empty($globalErrors)): ?>
        <div class="alert alert-danger" style="font-size:13px;">
            <strong><i class="fas fa-exclamation-triangle me-1"></i>
            <?php if (!empty($fieldErrors)): ?>
                Please fix <?= count($fieldErrors) ?> field(s) below.
            <?php endif; ?>
            </strong>
            <ul class="mb-0 ps-3 mt-1">
                <?php foreach ($globalErrors as $ge): ?>
                    <li><?= htmlspecialchars($ge) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php elseif (!empty($fieldErrors)): ?>
        <div class="alert alert-danger" style="font-size:13px;">
            <strong><i class="fas fa-exclamation-triangle me-1"></i> Please fix <?= count($fieldErrors) ?> field(s) below.</strong>
        </div>
        <?php endif; ?>
    <?php endif; ?>

    <form method="POST" action="" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="row g-4">

            <div class="col-md-6">

                <div class="section-card">
                    <div class="section-header">Account Information</div>
                    <div class="section-body">

                        <div class="mb-3">
                            <label for="student_number" class="form-label">Student Number <span class="req" id="snReqStar">*</span></label>
                            <input type="text" id="student_number" name="student_number" class="form-control"
                                placeholder="e.g. 2023-00001-BN-0" maxlength="16"
                                aria-required="true"
                                aria-describedby="snHint<?= !empty($errors['student_number']) ? ' err-student_number' : '' ?>"
                                <?php if (!empty($errors['student_number'])): ?> aria-invalid="true"<?php endif; ?>
                                value="<?= htmlspecialchars($_POST['student_number'] ?? '') ?>">
                            <?php if (!empty($errors['student_number'])): ?>
                            <div class="field-error visible" id="err-student_number" role="alert" aria-live="polite"><i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($errors['student_number']) ?></div>
                            <?php endif; ?>
                            <div id="snHint" class="field-hint">Format: YYYY-XXXXX-BN-0</div>
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="checkbox" id="alumni_no_id" name="alumni_no_id" value="1"
                                    <?= !empty($_POST['alumni_no_id']) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="alumni_no_id" style="font-size:12.5px; color:#555;">
                                    Alumni who graduated in 2011 or earlier (Forgotten Student Number)
                                </label>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label">Email Address <span class="req">*</span></label>
                            <input type="email" id="email" name="email" class="form-control" placeholder="Email"
                                aria-required="true"
                                aria-describedby="<?= !empty($errors['email']) ? 'err-email' : 'emailHint' ?>"
                                <?php if (!empty($errors['email'])): ?> aria-invalid="true"<?php endif; ?>
                                value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                            <?php if (!empty($errors['email'])): ?>
                            <div class="field-error visible" id="err-email" role="alert" aria-live="polite"><i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($errors['email']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="mb-3">
                            <label for="confirm_email" class="form-label">Confirm Email <span class="req">*</span></label>
                            <input type="email" id="confirm_email" name="confirm_email" class="form-control" placeholder="Repeat Email"
                                aria-required="true"
                                <?php if (!empty($errors['confirm_email'])): ?> aria-invalid="true" aria-describedby="err-confirm_email"<?php endif; ?>
                                value="<?= htmlspecialchars($_POST['confirm_email'] ?? '') ?>">
                            <?php if (!empty($errors['confirm_email'])): ?>
                            <div class="field-error visible" id="err-confirm_email" role="alert" aria-live="polite"><i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($errors['confirm_email']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="mb-3">
                            <label for="password" class="form-label">Password <span class="req">*</span></label>
                            <div class="password-wrapper">
                                <input type="password" id="password" name="password" class="form-control" placeholder="Password"
                                    aria-required="true"
                                    aria-describedby="pwdChecklist<?= !empty($errors['password']) ? ' err-password' : '' ?>"
                                    <?php if (!empty($errors['password'])): ?> aria-invalid="true"<?php endif; ?>
                                    autocomplete="new-password">
                                <button type="button" class="toggle-pass" id="togglePasswordBtn" aria-label="Toggle password visibility">
                                    <i class="fas fa-eye" id="togglePasswordIcon"></i>
                                </button>
                            </div>
                            <?php if (!empty($errors['password'])): ?>
                            <div class="field-error visible" id="err-password" role="alert" aria-live="polite"><i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($errors['password']) ?></div>
                            <?php endif; ?>
                            <ul class="pwd-checklist" id="pwdChecklist" aria-live="polite">
                                <li id="req-len" class="pwd-req invalid"><i class="fas fa-circle-xmark"></i> At least 8 characters</li>
                                <li id="req-upper" class="pwd-req invalid"><i class="fas fa-circle-xmark"></i> At least 1 uppercase letter (A-Z)</li>
                                <li id="req-lower" class="pwd-req invalid"><i class="fas fa-circle-xmark"></i> At least 1 lowercase letter (a-z)</li>
                                <li id="req-num" class="pwd-req invalid"><i class="fas fa-circle-xmark"></i> At least 1 number (0-9)</li>
                                <li id="req-match" class="pwd-req invalid"><i class="fas fa-circle-xmark"></i> Passwords match</li>
                            </ul>
                        </div>
                        <div class="mb-3">
                            <label for="confirm_password" class="form-label">Confirm Password <span class="req">*</span></label>
                            <div class="password-wrapper">
                                <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Repeat Password"
                                    aria-required="true"
                                    <?php if (!empty($errors['confirm_password'])): ?> aria-invalid="true" aria-describedby="err-confirm_password"<?php endif; ?>
                                    autocomplete="new-password">
                                <button type="button" class="toggle-pass" id="toggleConfirmBtn" aria-label="Toggle confirm password visibility">
                                    <i class="fas fa-eye" id="toggleConfirmIcon"></i>
                                </button>
                            </div>
                            <?php if (!empty($errors['confirm_password'])): ?>
                            <div class="field-error visible" id="err-confirm_password" role="alert" aria-live="polite"><i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($errors['confirm_password']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="mb-0">
                            <label for="mobile_number" class="form-label">Mobile Number <span class="req">*</span></label>
                            <input type="text" id="mobile_number" name="mobile_number" class="form-control"
                                placeholder="e.g. 09171234567"
                                maxlength="11"
                                aria-required="true"
                                aria-describedby="mobileHint<?= !empty($errors['mobile_number']) ? ' err-mobile_number' : '' ?>"
                                <?php if (!empty($errors['mobile_number'])): ?> aria-invalid="true"<?php endif; ?>
                                value="<?= htmlspecialchars($_POST['mobile_number'] ?? '') ?>">
                            <?php if (!empty($errors['mobile_number'])): ?>
                            <div class="field-error visible" id="err-mobile_number" role="alert" aria-live="polite"><i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($errors['mobile_number']) ?></div>
                            <?php endif; ?>
                            <div id="mobileHint" class="field-hint">11 digits, numbers only.</div>
                        </div>

                    </div>
                </div>

                <div class="section-card">
                    <div class="section-header">Educational Information</div>
                    <div class="section-body">

                        <div class="mb-3">
                            <label class="form-label">Program Status <span class="req">*</span></label>
                            <div class="program-status-group" id="program_status"
                                <?php if (!empty($errors['program_status'])): ?> aria-invalid="true" aria-describedby="err-program_status"<?php endif; ?>>
                                <label>
                                    <input type="radio" name="program_status" value="Undergraduate"
                                        <?= (!isset($_POST['program_status']) || $_POST['program_status'] === 'Undergraduate') ? 'checked' : '' ?>>
                                    Undergraduate (Unfinished Degree)
                                </label>
                                <label>
                                    <input type="radio" name="program_status" value="Graduate"
                                        <?= (isset($_POST['program_status']) && $_POST['program_status'] === 'Graduate') ? 'checked' : '' ?>>
                                    Graduate (Finished Degree)
                                </label>
                            </div>
                            <?php if (!empty($errors['program_status'])): ?>
                            <div class="field-error visible" id="err-program_status" role="alert" aria-live="polite"><i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($errors['program_status']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Course/Program <span class="req">*</span></label>
                            <select name="course" id="course" class="form-select"
                                <?php if (!empty($errors['course'])): ?> aria-invalid="true" aria-describedby="err-course"<?php endif; ?>>
                                <option value="">-- Select Course --</option>
                                <?php foreach ($courses as $c): ?>
                                    <option value="<?= htmlspecialchars($c) ?>" <?= (isset($_POST['course']) && $_POST['course'] === $c) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($c) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['course'])): ?>
                            <div class="field-error visible" id="err-course" role="alert" aria-live="polite"><i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($errors['course']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="row mb-3">
                            <div class="col-6">
                                <label class="form-label">Year Admitted <span class="req">*</span></label>
                                <select name="year_admitted" id="year_admitted" class="form-select"
                                    <?php if (!empty($errors['year_admitted'])): ?> aria-invalid="true" aria-describedby="err-year_admitted"<?php endif; ?>>
                                    <option value="">Year</option>
                                    <?php foreach ($years as $y): ?>
                                        <option value="<?= $y ?>" <?= (isset($_POST['year_admitted']) && $_POST['year_admitted'] == $y) ? 'selected' : '' ?>>
                                            <?= $y ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (!empty($errors['year_admitted'])): ?>
                                <div class="field-error visible" id="err-year_admitted" role="alert" aria-live="polite"><i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($errors['year_admitted']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="col-6">
                                <label class="form-label">Admitted As <span class="req">*</span></label>
                                <select name="admitted_as" class="form-select">
                                    <option value="New Freshman" <?= (!isset($_POST['admitted_as']) || $_POST['admitted_as'] === 'New Freshman') ? 'selected' : '' ?>>New Freshman</option>
                                    <option value="Transferee"   <?= (isset($_POST['admitted_as']) && $_POST['admitted_as'] === 'Transferee')   ? 'selected' : '' ?>>Transferee</option>
                                    <option value="Cross Enrollee" <?= (isset($_POST['admitted_as']) && $_POST['admitted_as'] === 'Cross Enrollee') ? 'selected' : '' ?>>Cross Enrollee</option>
                                </select>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-6">
                                <label class="form-label">Year of Graduation/Graduated <span class="req">*</span></label>
                                <select name="date_of_graduation" id="date_of_graduation" class="form-select" required
                                    <?php if (!empty($errors['date_of_graduation'])): ?> aria-invalid="true" aria-describedby="err-date_of_graduation"<?php endif; ?>>
                                    <option value="">Select year</option>
                                    <?php foreach ($grad_years as $y): ?>
                                        <option value="<?= $y ?>" <?= (isset($_POST['date_of_graduation']) && $_POST['date_of_graduation'] == $y) ? 'selected' : '' ?>>
                                            <?= $y ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (!empty($errors['date_of_graduation'])): ?>
                                <div class="field-error visible" id="err-date_of_graduation" role="alert" aria-live="polite"><i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($errors['date_of_graduation']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="row mb-3">
                            <div class="col-8">
                                <label class="form-label">High School Graduated From</label>
                                <input type="text" name="high_school" class="form-control" placeholder="High School"
                                    value="<?= htmlspecialchars($_POST['high_school'] ?? '') ?>">
                            </div>
                            <div class="col-4">
                                <label class="form-label">Year Graduated</label>
                                <select name="hs_year_grad" class="form-select">
                                    <option value="">Year</option>
                                    <?php foreach ($years as $y): ?>
                                        <option value="<?= $y ?>" <?= (isset($_POST['hs_year_grad']) && $_POST['hs_year_grad'] == $y) ? 'selected' : '' ?>>
                                            <?= $y ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="row mb-0">
                            <div class="col-8">
                                <label class="form-label">Elementary School Graduated From</label>
                                <input type="text" name="elementary" class="form-control" placeholder="Elementary School"
                                    value="<?= htmlspecialchars($_POST['elementary'] ?? '') ?>">
                            </div>
                            <div class="col-4">
                                <label class="form-label">Year Graduated</label>
                                <select name="elem_year_grad" class="form-select">
                                    <option value="">Year</option>
                                    <?php foreach ($years as $y): ?>
                                        <option value="<?= $y ?>" <?= (isset($_POST['elem_year_grad']) && $_POST['elem_year_grad'] == $y) ? 'selected' : '' ?>>
                                            <?= $y ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                    </div>
                </div>

            </div><!-- /LEFT COLUMN -->

            <div class="col-md-6">

                <div class="section-card">
                    <div class="section-header">Personal Information</div>
                    <div class="section-body">

                        <div class="mb-3">
                            <label class="form-label">Last Name (while in PUP) <span class="req">*</span></label>
                            <input type="text" id="last_name" name="last_name" class="form-control" placeholder="Last Name"
                                <?php if (!empty($errors['last_name'])): ?> aria-invalid="true" aria-describedby="err-last_name"<?php endif; ?>
                                value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>">
                            <?php if (!empty($errors['last_name'])): ?>
                            <div class="field-error visible" id="err-last_name" role="alert" aria-live="polite"><i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($errors['last_name']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">First Name <span class="req">*</span></label>
                            <input type="text" id="first_name" name="first_name" class="form-control" placeholder="First Name"
                                <?php if (!empty($errors['first_name'])): ?> aria-invalid="true" aria-describedby="err-first_name"<?php endif; ?>
                                value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>">
                            <?php if (!empty($errors['first_name'])): ?>
                            <div class="field-error visible" id="err-first_name" role="alert" aria-live="polite"><i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($errors['first_name']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Middle Name (while in PUP) <span class="req">*</span></label>
                            <input type="text" name="middle_name" id="middle_name" class="form-control"
                                placeholder='Middle Name (enter "N/A" if none)'
                                <?php if (!empty($errors['middle_name'])): ?> aria-invalid="true" aria-describedby="err-middle_name"<?php endif; ?>
                                value="<?= htmlspecialchars($_POST['middle_name'] ?? '') ?>">
                            <?php if (!empty($errors['middle_name'])): ?>
                            <div class="field-error visible" id="err-middle_name" role="alert" aria-live="polite"><i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($errors['middle_name']) ?></div>
                            <?php endif; ?>
                            <div class="field-hint">
                                If you have no middle name, type <strong>N/A</strong> in the field above.
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Suffix <span style="color:#aaa; font-weight:400;">(optional)</span></label>
                            <div class="suffix-wrapper">
                                <select name="suffix_select" id="suffixSelect" class="form-select">
                                    <option value="none" <?= (($_POST['suffix_select'] ?? 'none') === 'none') ? 'selected' : '' ?>>None</option>
                                    <?php foreach ($suffix_options as $s): ?>
                                        <option value="<?= $s ?>" <?= (isset($_POST['suffix_select']) && $_POST['suffix_select'] === $s) ? 'selected' : '' ?>>
                                            <?= $s ?>
                                        </option>
                                    <?php endforeach; ?>
                                    <option value="other" <?= (isset($_POST['suffix_select']) && $_POST['suffix_select'] === 'other') ? 'selected' : '' ?>>Other...</option>
                                </select>
                                <input type="text" name="suffix_custom" id="suffixCustom"
                                    class="form-control"
                                    placeholder="Type suffix"
                                    style="display:none;"
                                    value="<?= htmlspecialchars($_POST['suffix_custom'] ?? '') ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Date of Birth <span class="req">*</span></label>
                            <input type="date" id="date_of_birth" name="date_of_birth" class="form-control"
                                min="1920-01-01" max="<?= date('Y-m-d', strtotime('-15 years')) ?>"
                                <?php if (!empty($errors['date_of_birth'])): ?> aria-invalid="true" aria-describedby="err-date_of_birth"<?php endif; ?>
                                value="<?= htmlspecialchars($_POST['date_of_birth'] ?? '') ?>">
                            <?php if (!empty($errors['date_of_birth'])): ?>
                            <div class="field-error visible" id="err-date_of_birth" role="alert" aria-live="polite"><i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($errors['date_of_birth']) ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Permanent Address <span class="req">*</span></label>
                            <textarea name="address" id="address" class="form-control" rows="3"
                                placeholder="No. | Street | Barangay | City/Town | Zip Code"
                                <?php if (!empty($errors['address'])): ?> aria-invalid="true" aria-describedby="err-address"<?php endif; ?>><?= htmlspecialchars($_POST['address'] ?? '') ?></textarea>
                            <?php if (!empty($errors['address'])): ?>
                            <div class="field-error visible" id="err-address" role="alert" aria-live="polite"><i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($errors['address']) ?></div>
                            <?php endif; ?>
                            <div class="field-hint">No. | Street | Barangay | City/Town | Zip Code</div>
                        </div>

                        <div class="mb-0">
                            <label for="profile_photo" class="form-label">Profile Photo <span class="req">*</span></label>
                            <div class="d-flex align-items-center gap-3 p-3 border rounded" style="background:#faf8f5; border-color:#e7e2dc !important;">
                                <div id="photoPreviewWrap" style="width:84px; height:84px; border-radius:8px; border:1px solid #ddd; background:#fff; display:flex; align-items:center; justify-content:center; overflow:hidden; flex-shrink:0;">
                                    <i class="fas fa-user-circle" style="font-size:44px; color:#ccc;"></i>
                                </div>
                                <div class="flex-grow-1" style="min-width:0;">
                                    <input type="file" id="profile_photo" name="profile_photo" class="form-control form-control-sm"
                                        accept=".jpg,.jpeg,.png,image/jpeg,image/png" required
                                        <?php if (!empty($errors['profile_photo'])): ?> aria-invalid="true" aria-describedby="err-profile_photo"<?php endif; ?>>
                                    <div id="photoFileMeta" class="field-hint mt-1">JPG or PNG only, max 7MB. Clear 1x1 or 2x2 ID photo recommended.</div>
                                    <div id="photoClientError" class="field-error" role="alert" aria-live="polite"></div>
                                </div>
                            </div>
                            <?php if (!empty($errors['profile_photo'])): ?>
                            <div class="field-error visible" id="err-profile_photo" role="alert" aria-live="polite"><i class="fas fa-exclamation-circle me-1"></i><?= htmlspecialchars($errors['profile_photo']) ?></div>
                            <?php endif; ?>
                        </div>

                    </div>
                </div>

                <div class="section-card">
                    <div class="section-body">
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="agreeTerms" name="agree_terms" required>
                            <label class="form-check-label" for="agreeTerms" style="font-size:12px;">
                                I am a student/graduate of PUP Biñan Campus and I agree to the
                                <a href="https://www.pup.edu.ph/terms/" target="_blank" rel="noopener noreferrer" style="color: var(--pup-red);">Terms of Use</a> and
                                <a href="https://www.pup.edu.ph/privacy/" target="_blank" rel="noopener noreferrer" style="color: var(--pup-red);">Privacy Statement</a>.
                            </label>
                        </div>
                        <button type="submit" class="btn-submit w-100">
                            <i class="fas fa-user-plus me-2"></i>Create Account
                        </button>
                        <div class="text-center mt-3" style="font-size:12px; color:#666;">
                            Already have an account? <a href="login.php" style="color: var(--pup-red); font-weight:600;">Login here</a>
                        </div>
                    </div>
                </div>

            </div><!-- /RIGHT COLUMN -->
        </div>
    </form>

<?php
$firstErrorField = null;
foreach (['student_number','email','confirm_email','password','confirm_password','mobile_number','last_name','first_name','middle_name','date_of_birth','address','profile_photo','program_status','course','year_admitted'] as $f) {
    if (!empty($errors[$f])) { $firstErrorField = $f; break; }
}
if ($firstErrorField): ?>
<script>document.getElementById('<?= htmlspecialchars($firstErrorField) ?>')?.scrollIntoView({behavior:'smooth', block:'center'});</script>
<?php endif; ?>

</div><!-- /register-wrapper -->

<div class="footer-pup">
    © <?= date('Y') ?> Polytechnic University of the Philippines – Biñan Campus |
    <a href="https://www.pup.edu.ph/terms/" target="_blank" rel="noopener noreferrer">Terms of Use</a> |
    <a href="https://www.pup.edu.ph/privacy/" target="_blank" rel="noopener noreferrer">Privacy Statement</a>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const photoInput = document.getElementById('profile_photo');
    const photoWrap  = document.getElementById('photoPreviewWrap');
    const photoMeta  = document.getElementById('photoFileMeta');
    const photoErr   = document.getElementById('photoClientError');

    photoInput?.addEventListener('change', function () {
        const f = this.files && this.files[0];
        photoErr.textContent = '';
        photoErr.classList.remove('visible');
        if (!f) {
            photoWrap.innerHTML = '<i class="fas fa-user-circle" style="font-size:44px; color:#ccc;"></i>';
            photoMeta.textContent = 'JPG or PNG only, max 7MB. Clear 1x1 or 2x2 ID photo recommended.';
            return;
        }
        if (!['image/jpeg', 'image/png'].includes(f.type)) {
            photoErr.innerHTML = '<i class="fas fa-exclamation-circle me-1"></i>Only JPG and PNG images are allowed.';
            photoErr.classList.add('visible');
            this.value = '';
            photoWrap.innerHTML = '<i class="fas fa-user-circle" style="font-size:44px; color:#ccc;"></i>';
            return;
        }
        if (f.size > 7 * 1024 * 1024) {
            photoErr.innerHTML = '<i class="fas fa-exclamation-circle me-1"></i>Profile photo exceeds 7MB limit.';
            photoErr.classList.add('visible');
            this.value = '';
            photoWrap.innerHTML = '<i class="fas fa-user-circle" style="font-size:44px; color:#ccc;"></i>';
            return;
        }
        const reader = new FileReader();
        reader.onload = function (ev) {
            photoWrap.innerHTML = '<img src="' + ev.target.result + '" alt="Profile Preview" style="width:100%;height:100%;object-fit:cover;">';
        };
        reader.readAsDataURL(f);
        const sizeMB = (f.size / (1024 * 1024)).toFixed(2);
        photoMeta.textContent = f.name + ' (' + sizeMB + ' MB)';
    });
</script>
<script>
    const suffixSelect = document.getElementById('suffixSelect');
    const suffixCustom = document.getElementById('suffixCustom');

    function toggleSuffixCustom() {
        if (suffixSelect.value === 'other') {
            suffixCustom.style.display = 'block';
            suffixCustom.focus();
        } else {
            suffixCustom.style.display = 'none';
            suffixCustom.value = '';
        }
    }

    suffixSelect.addEventListener('change', toggleSuffixCustom);

    // On page load: if "other" was previously selected (form re-render after error), show it
    if (suffixSelect.value === 'other') {
        suffixCustom.style.display = 'block';
    }

    document.querySelector('input[name="mobile_number"]')?.addEventListener('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 11);
    });

    function setupPassToggle(btnId, iconId, inputId) {
        const btn = document.getElementById(btnId);
        const icon = document.getElementById(iconId);
        const input = document.getElementById(inputId);
        if (btn && icon && input) {
            btn.addEventListener('click', function () {
                const isPassword = input.type === 'password';
                input.type = isPassword ? 'text' : 'password';
                icon.classList.toggle('fa-eye', !isPassword);
                icon.classList.toggle('fa-eye-slash', isPassword);
            });
        }
    }
    setupPassToggle('togglePasswordBtn', 'togglePasswordIcon', 'password');
    setupPassToggle('toggleConfirmBtn', 'toggleConfirmIcon', 'confirm_password');

    const pwdInput = document.getElementById('password');
    const confirmInput = document.getElementById('confirm_password');

    function updatePwdRequirement(elemId, isValid) {
        const elem = document.getElementById(elemId);
        if (!elem) return;
        const icon = elem.querySelector('i');
        if (isValid) {
            elem.classList.remove('invalid');
            elem.classList.add('valid');
            if (icon) {
                icon.className = 'fas fa-circle-check';
            }
        } else {
            elem.classList.remove('valid');
            elem.classList.add('invalid');
            if (icon) {
                icon.className = 'fas fa-circle-xmark';
            }
        }
    }

    function checkPasswordComplexity() {
        if (!pwdInput) return;
        const val = pwdInput.value;
        const confVal = confirmInput ? confirmInput.value : '';

        updatePwdRequirement('req-len', val.length >= 8);
        updatePwdRequirement('req-upper', /[A-Z]/.test(val));
        updatePwdRequirement('req-lower', /[a-z]/.test(val));
        updatePwdRequirement('req-num', /[0-9]/.test(val));
        updatePwdRequirement('req-match', val.length > 0 && val === confVal);
    }

    if (pwdInput) {
        pwdInput.addEventListener('input', checkPasswordComplexity);
    }
    if (confirmInput) {
        confirmInput.addEventListener('input', checkPasswordComplexity);
    }

    // Auto-dash formatter for Student Number: YYYY-XXXXX-BN-0
    const snInput = document.getElementById('student_number');
    const alumniNoId = document.getElementById('alumni_no_id');
    const snReqStar = document.getElementById('snReqStar');

    if (snInput) {
        snInput.addEventListener('input', function (e) {
            if (e.inputType && e.inputType.startsWith('delete')) return;
            let raw = snInput.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
            let formatted = '';
            if (raw.length > 0) formatted += raw.slice(0, 4);
            if (raw.length > 4) formatted += '-' + raw.slice(4, 9);
            if (raw.length > 9) formatted += '-' + raw.slice(9, 11);
            if (raw.length > 11) formatted += '-' + raw.slice(11, 12);
            snInput.value = formatted;
        });
    }

    function syncAlumniToggle() {
        if (!alumniNoId || !snInput) return;
        const checked = alumniNoId.checked;
        snInput.disabled = checked;
        if (checked) snInput.value = '';
        if (snReqStar) snReqStar.style.display = checked ? 'none' : 'inline';
    }
    if (alumniNoId) {
        alumniNoId.addEventListener('change', syncAlumniToggle);
        syncAlumniToggle();
    }

    // Prevent double submit with spinner
    const regForm = document.querySelector('form[method="POST"]');
    if (regForm) {
        regForm.addEventListener('submit', function () {
            const btn = regForm.querySelector('button[type="submit"]');
            if (btn && !btn.disabled) {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Creating Account...';
            }
        });
    }
</script>

</body>
</html>
