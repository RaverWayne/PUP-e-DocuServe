<?php
/**
 * PUP e-DocuServe — Mailer Helper
 * Sends email through Brevo's transactional HTTPS API (api.brevo.com).
 * Switched away from PHPMailer/SMTP because Railway's Free/Hobby plans
 * block outbound SMTP ports (25/465/587) at the network level — the
 * HTTPS API runs over port 443, which is never blocked.
 * All outgoing email goes through sendMail().
 *
 * Brand palette (inline px stays — email clients require it):
 *   Maroon #6D1A1A · Gold #D4A017 · Functional green #2E7D32 / red #B3261E
 */

// Core send function
function sendMail(PDO $pdo, string $toEmail, string $toName, string $subject, string $htmlBody, string $plainBody = ''): bool
{
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings
                          WHERE setting_key IN ('brevo_api_key','smtp_from_name','smtp_from_email')");
    $cfg  = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $cfg[$row['setting_key']] = $row['setting_value'];
    }

    $apiKey    = $cfg['brevo_api_key']   ?? '';
    $fromName  = $cfg['smtp_from_name']  ?? 'PUP e-DocuServe';
    $fromEmail = $cfg['smtp_from_email'] ?? 'noreply@pup.edu.ph';

    // If Brevo isn't configured yet, log and silently skip — never crash the page
    if (empty($apiKey) || empty($fromEmail)) {
        error_log("[mailer] Brevo API not configured. Skipping email to $toEmail — Subject: $subject");
        return false;
    }

    $payload = [
        'sender'      => ['name' => $fromName, 'email' => $fromEmail],
        'to'          => [['email' => $toEmail, 'name' => $toName ?: $toEmail]],
        'replyTo'     => ['name' => $fromName, 'email' => $fromEmail],
        'subject'     => $subject,
        'htmlContent' => $htmlBody,
        'textContent' => $plainBody ?: strip_tags($htmlBody),
    ];

    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => [
            'accept: application/json',
            'content-type: application/json',
            'api-key: ' . $apiKey,
        ],
        CURLOPT_TIMEOUT        => 15,
    ]);
    $response  = curl_exec($ch);
    $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    // Brevo returns 201 Created on success
    if ($httpCode === 201) {
        return true;
    }

    error_log("[mailer] Brevo send failed to $toEmail — HTTP $httpCode — " . ($curlError ?: $response));
    return false;
}

// Helper: derive base URL (uses APP_URL if set; works on both WAMP /edocuserve and Railway root)
function appBaseUrl(): string
{
    $appUrl = getenv('APP_URL') ?: ($_ENV['APP_URL'] ?? '');
    if (!empty($appUrl)) {
        return rtrim($appUrl, '/');
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $isHttps ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $base   = '';
    foreach (['/admin/', '/superadmin/', '/cashier/', '/student/', '/auth/', '/includes/'] as $seg) {
        $pos = strpos($script, $seg);
        if ($pos !== false) {
            $base = substr($script, 0, $pos);
            break;
        }
    }
    return $scheme . '://' . $host . rtrim($base, '/');
}

// Email template wrapper
function emailWrap(string $title, string $bodyContent): string
{
    return '<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>' . htmlspecialchars($title) . '</title>
</head>
<body style="margin:0;padding:0;background:#FAF8F5;font-family:Segoe UI,Arial,sans-serif;font-size:14px;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#FAF8F5;padding:30px 0;">
    <tr><td align="center">
      <table width="600" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:8px;overflow:hidden;box-shadow:0 2px 8px rgba(43,37,35,0.12);">

        <tr>
          <td style="background:#6D1A1A;padding:24px 32px;text-align:center;">
            <div style="color:#D4A017;font-size:11px;font-weight:600;letter-spacing:2px;text-transform:uppercase;margin-bottom:4px;">
              Polytechnic University of the Philippines — Biñan Campus
            </div>
            <div style="color:#ffffff;font-size:20px;font-weight:700;">PUP e-DocuServe</div>
            <div style="color:rgba(255,255,255,0.75);font-size:12px;margin-top:2px;">Online Document Request System</div>
          </td>
        </tr>

        <tr>
          <td style="padding:32px;">
            ' . $bodyContent . '
          </td>
        </tr>

        <tr>
          <td style="background:#FAF8F5;padding:16px 32px;text-align:center;font-size:11px;color:#6B625D;border-top:1px solid #E7E2DC;">
            This is an automated message from PUP e-DocuServe. Please do not reply to this email.<br>
            &copy; ' . date('Y') . ' Polytechnic University of the Philippines &ndash; Biñan Campus
          </td>
        </tr>

      </table>
    </td></tr>
  </table>
</body>
</html>';
}

// Template: Account Approved
function emailAccountApproved(string $firstName): string
{
    $body = '
      <h2 style="color:#6D1A1A;margin:0 0 16px;">Account Approved</h2>
      <p style="color:#333;line-height:1.6;">Hi <strong>' . htmlspecialchars($firstName) . '</strong>,</p>
      <p style="color:#333;line-height:1.6;">
        Great news! Your student account on <strong>PUP e-DocuServe</strong> has been
        <strong style="color:#2E7D32;">approved</strong> by the Registrar\'s Office.
        You can now log in and submit document requests.
      </p>
      <div style="text-align:center;margin:28px 0;">
        <a href="' . htmlspecialchars(appBaseUrl() . '/auth/login.php') . '"
           style="background:#6D1A1A;color:#ffffff;text-decoration:none;padding:12px 32px;border-radius:5px;font-weight:600;font-size:14px;display:inline-block;">
          Log In Now
        </a>
      </div>
      <p style="color:#888;font-size:12px;line-height:1.6;">
        If you have any questions, please contact the Registrar\'s Office directly.
      </p>';
    return emailWrap('Account Approved — PUP e-DocuServe', $body);
}

// Template: Account Rejected
function emailAccountRejected(string $firstName): string
{
    $body = '
      <h2 style="color:#6D1A1A;margin:0 0 16px;">Account Registration Update</h2>
      <p style="color:#333;line-height:1.6;">Hi <strong>' . htmlspecialchars($firstName) . '</strong>,</p>
      <p style="color:#333;line-height:1.6;">
        We regret to inform you that your student account registration on
        <strong>PUP e-DocuServe</strong> has been <strong style="color:#B3261E;">rejected</strong>
        by the Registrar\'s Office.
      </p>
      <div style="background:#FBF3DC;border:1px solid #D4A017;border-radius:6px;padding:14px 18px;margin:20px 0;color:#6B625D;font-size:13px;">
        <strong>What to do next:</strong> Please visit or contact the Registrar\'s Office to clarify
        your registration details and request a manual review.
      </div>
      <p style="color:#888;font-size:12px;line-height:1.6;">
        If you believe this is an error, please contact the Registrar\'s Office with your student number.
      </p>';
    return emailWrap('Account Registration Update — PUP e-DocuServe', $body);
}

// Template: Request Status Update
function emailRequestStatusUpdate(
    string $firstName,
    string $controlNumber,
    string $newStatus,
    string $documents,
    string $adminNotes,
    string $customRequirements,
    ?string $releaseDate
): string {
    $statusColors = [
        'Being Processed'  => '#6D1A1A',
        'Ready for Pickup' => '#2E7D32',
        'Claimed'          => '#2B2523',
        'Cancelled'        => '#B3261E',
        'Submitted'        => '#531313',
    ];
    $statusColor = $statusColors[$newStatus] ?? '#6D1A1A';

    $releaseLine = $releaseDate
        ? '<tr><td style="padding:6px 0;color:#555;font-weight:600;width:160px;">Tentative Release:</td>
               <td style="padding:6px 0;color:#333;">' . date('m/d/Y', strtotime($releaseDate)) . '</td></tr>'
        : '';

    $notesBlock = !empty($adminNotes)
        ? '<div style="background:#FBF3DC;border-left:4px solid #D4A017;padding:12px 16px;margin:20px 0;border-radius:0 6px 6px 0;">
             <strong style="color:#6D1A1A;">Note from Registrar:</strong>
             <p style="margin:6px 0 0;color:#555;">' . nl2br(htmlspecialchars($adminNotes)) . '</p>
           </div>'
        : '';

    $reqBlock = ($customRequirements && $customRequirements !== 'No requirements needed')
        ? '<div style="background:#FBF3DC;border-left:4px solid #D4A017;padding:12px 16px;margin:20px 0;border-radius:0 6px 6px 0;">
             <strong style="color:#6D1A1A;">Requirements from You:</strong>
             <p style="margin:6px 0 0;color:#555;">' . nl2br(htmlspecialchars($customRequirements)) . '</p>
           </div>'
        : '';

    $body = '
      <h2 style="color:#6D1A1A;margin:0 0 16px;">Request Status Update</h2>
      <p style="color:#333;line-height:1.6;">Hi <strong>' . htmlspecialchars($firstName) . '</strong>,</p>
      <p style="color:#333;line-height:1.6;">
        Your document request has been updated. Here are the details:
      </p>

      <table width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0;font-size:13px;">
        <tr>
          <td style="padding:6px 0;color:#555;font-weight:600;width:160px;">Control Number:</td>
          <td style="padding:6px 0;color:#333;font-weight:700;">' . htmlspecialchars($controlNumber) . '</td>
        </tr>
        <tr>
          <td style="padding:6px 0;color:#555;font-weight:600;">Documents:</td>
          <td style="padding:6px 0;color:#333;">' . htmlspecialchars($documents) . '</td>
        </tr>
        <tr>
          <td style="padding:6px 0;color:#555;font-weight:600;">New Status:</td>
          <td style="padding:6px 0;">
            <span style="background:' . $statusColor . ';color:#fff;padding:3px 12px;border-radius:4px;font-size:12px;font-weight:600;">
              ' . htmlspecialchars($newStatus) . '
            </span>
          </td>
        </tr>
        ' . $releaseLine . '
      </table>

      ' . $notesBlock . '
      ' . $reqBlock . '

      ' . ($newStatus === 'Ready for Pickup' ? '
      <div style="background:#E7F2E8;border:1px solid rgba(46,125,50,0.35);border-radius:6px;padding:14px 18px;margin:20px 0;color:#2E7D32;">
        <strong>&#x2714; Your document is ready for pickup!</strong><br>
        Please visit the Registrar\'s Office during office hours to claim your document.
        Bring a valid ID and your control number.
      </div>' : '') . '

      ' . ($newStatus === 'Cancelled' ? '
      <div style="background:#F7E4E1;border:1px solid rgba(179,38,30,0.35);border-radius:6px;padding:14px 18px;margin:20px 0;color:#B3261E;">
        <strong>&#x26A0; Your request has been cancelled.</strong><br>
        Please contact the Registrar\'s Office for more information.
      </div>' : '') . '

      ' . ($newStatus === 'Claimed' ? '
      <div style="background:#FAF8F5;border:1px solid #E7E2DC;border-radius:6px;padding:14px 18px;margin:20px 0;color:#2B2523;">
        <strong>&#x2714; Your request is complete!</strong><br>
        We\'d love to hear about your experience. Please take a moment to share your feedback — it helps us improve the service for everyone.
        <div style="text-align:center;margin-top:14px;">
          <a href="' . htmlspecialchars(appBaseUrl() . '/auth/login.php?redirect=student%2Frequests.php') . '"
             style="background:#6D1A1A;color:#ffffff;text-decoration:none;padding:10px 28px;border-radius:5px;font-weight:600;font-size:13px;display:inline-block;">
            Give Feedback
          </a>
        </div>
      </div>' : '') . '

      <p style="color:#888;font-size:12px;line-height:1.6;margin-top:24px;">
        You can track your request status by logging in to PUP e-DocuServe.
      </p>';

    return emailWrap('Request Status Update — ' . $controlNumber, $body);
}

// Template: Admin New Request Notification
function emailAdminNewRequest(array $request, array $student): string
{
    $host = isset($_SERVER['HTTP_HOST']) ? 'http://' . $_SERVER['HTTP_HOST'] : '';
    $studentName = trim(($student['first_name'] ?? '') . ' ' . ($student['last_name'] ?? ''));
    $docs = $request['documents'] ?? '';
    $body = '
      <h2 style="color:#6D1A1A;margin:0 0 16px;">New Document Request</h2>
      <p style="color:#333;line-height:1.6;">A new student request has been submitted. Here are the details:</p>
      <table width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0;font-size:13px;">
        <tr><td style="padding:6px 0;color:#555;font-weight:600;width:180px;">Control Number:</td>
            <td style="padding:6px 0;color:#333;font-weight:700;">' . htmlspecialchars($request['control_number'] ?? '') . '</td></tr>
        <tr><td style="padding:6px 0;color:#555;font-weight:600;">Student Name:</td>
            <td style="padding:6px 0;color:#333;">' . htmlspecialchars($studentName) . '</td></tr>
        <tr><td style="padding:6px 0;color:#555;font-weight:600;">Student Number:</td>
            <td style="padding:6px 0;color:#333;">' . htmlspecialchars($student['student_number'] ?? '') . '</td></tr>
        <tr><td style="padding:6px 0;color:#555;font-weight:600;">Documents:</td>
            <td style="padding:6px 0;color:#333;">' . htmlspecialchars($docs) . '</td></tr>
        <tr><td style="padding:6px 0;color:#555;font-weight:600;">Total Amount:</td>
            <td style="padding:6px 0;color:#333;">&#8369;' . number_format((float)($request['total_amount'] ?? 0), 2) . '</td></tr>
        <tr><td style="padding:6px 0;color:#555;font-weight:600;">Payment Method:</td>
            <td style="padding:6px 0;color:#333;">' . htmlspecialchars($request['payment_method'] ?? '') . '</td></tr>
        <tr><td style="padding:6px 0;color:#555;font-weight:600;">Date Filed:</td>
            <td style="padding:6px 0;color:#333;">' . date('m/d/Y h:i A', strtotime($request['date_filed'] ?? 'now')) . '</td></tr>
      </table>
      <div style="text-align:center;margin:28px 0;">
        <a href="' . htmlspecialchars(appBaseUrl() . '/auth/login.php') . '" style="background:#6D1A1A;color:#ffffff;text-decoration:none;padding:12px 32px;border-radius:5px;font-weight:600;font-size:14px;display:inline-block;">Log In to Admin Panel</a>
      </div>';
    return emailWrap('New Request — ' . ($request['control_number'] ?? ''), $body);
}

function notifyAdminsNewRequest(PDO $pdo, array $request, array $student): void
{
    try {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('notify_on_new_request','notification_recipients')");
        $cfg = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $cfg[$row['setting_key']] = $row['setting_value'];
        if (($cfg['notify_on_new_request'] ?? '1') === '0') return;
        $raw = $cfg['notification_recipients'] ?? '';
        if (trim($raw) === '') return;
        $emails = array_filter(array_map('trim', preg_split('/[\s,;]+/', $raw)));
        $html = emailAdminNewRequest($request, $student);
        foreach ($emails as $email) sendMail($pdo, $email, '', 'New Request — ' . ($request['control_number'] ?? ''), $html);
    } catch (\Throwable $e) {
        error_log('[mailer] notifyAdminsNewRequest failed: ' . $e->getMessage());
    }
}

// Template: Admin New Registration Notification (plain — no button to avoid broken tracked links)
function emailAdminNewRegistration(array $student): string
{
    $studentName = trim(($student['first_name'] ?? '') . ' ' . ($student['last_name'] ?? ''));
    $body = '
      <h2 style="color:#6D1A1A;margin:0 0 16px;">New Student Registration</h2>
      <p style="color:#333;line-height:1.6;">A new student account has been registered and is pending your approval. Here are the details:</p>
      <table width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0;font-size:13px;">
        <tr><td style="padding:6px 0;color:#555;font-weight:600;width:180px;">Student Name:</td>
            <td style="padding:6px 0;color:#333;font-weight:700;">' . htmlspecialchars($studentName) . '</td></tr>
        <tr><td style="padding:6px 0;color:#555;font-weight:600;">Student Number:</td>
            <td style="padding:6px 0;color:#333;">' . htmlspecialchars($student['student_number'] ?? '') . '</td></tr>
        <tr><td style="padding:6px 0;color:#555;font-weight:600;">Email:</td>
            <td style="padding:6px 0;color:#333;">' . htmlspecialchars($student['email'] ?? '') . '</td></tr>
        <tr><td style="padding:6px 0;color:#555;font-weight:600;">Course:</td>
            <td style="padding:6px 0;color:#333;">' . htmlspecialchars($student['course'] ?? '') . '</td></tr>
        <tr><td style="padding:6px 0;color:#555;font-weight:600;">Date Registered:</td>
            <td style="padding:6px 0;color:#333;">' . date('m/d/Y h:i A', strtotime($student['date_registered'] ?? 'now')) . '</td></tr>
      </table>
      <p style="color:#888;font-size:12px;line-height:1.6;">Please log in to the admin panel to review and approve or reject this registration.</p>';
    return emailWrap('New Student Registration — PUP e-DocuServe', $body);
}

function notifyAdminsNewRegistration(PDO $pdo, array $student): void
{
    try {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('notify_on_new_request','notification_recipients')");
        $cfg  = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cfg[$row['setting_key']] = $row['setting_value'];
        }
        if (($cfg['notify_on_new_request'] ?? '1') === '0') return;
        $raw = $cfg['notification_recipients'] ?? '';
        if (trim($raw) === '') return;
        $emails  = array_filter(array_map('trim', preg_split('/[\s,;]+/', $raw)));
        $subject = 'New Student Registration — ' . ($student['first_name'] ?? '') . ' ' . ($student['last_name'] ?? '');
        $html    = emailAdminNewRegistration($student);
        foreach ($emails as $email) {
            sendMail($pdo, $email, '', $subject, $html);
        }
    } catch (\Throwable $e) {
        error_log('[mailer] notifyAdminsNewRegistration failed: ' . $e->getMessage());
    }
}

// Template: Password Reset
function emailPasswordReset(string $firstName, string $resetUrl, int $expiryMinutes = 60): string
{
    $body = '
      <h2 style="color:#6D1A1A;margin:0 0 16px;">Password Reset Request</h2>
      <p style="color:#333;line-height:1.6;">Hi <strong>' . htmlspecialchars($firstName) . '</strong>,</p>
      <p style="color:#333;line-height:1.6;">
        We received a request to reset the password for your PUP e-DocuServe account.
        Click the button below to set a new password:
      </p>
      <div style="text-align:center;margin:28px 0;">
        <a href="' . htmlspecialchars($resetUrl) . '"
           style="background:#6D1A1A;color:#ffffff;text-decoration:none;padding:12px 32px;border-radius:5px;font-weight:600;font-size:14px;display:inline-block;">
          Reset My Password
        </a>
      </div>
      <p style="color:#888;font-size:12px;line-height:1.6;">
        This link will expire in <strong>' . $expiryMinutes . ' minutes</strong>.
        If you did not request a password reset, you can safely ignore this email &mdash;
        your password will remain unchanged.
      </p>
      <div style="background:#FBF3DC;border:1px solid #D4A017;border-radius:6px;padding:12px 16px;margin:20px 0;font-size:12px;color:#6B625D;">
        <strong>Security tip:</strong> Never share this link with anyone. PUP staff will never ask for your password.
      </div>';
    return emailWrap('Password Reset — PUP e-DocuServe', $body);
}

// Template: Email Address Verification (sent before registration data is stored)
function emailVerifyAddress(string $firstName, string $verifyUrl): string
{
    $body = '
      <h2 style="color:#6D1A1A;margin:0 0 16px;">Verify Your Email Address</h2>
      <p style="color:#333;line-height:1.6;">Hi <strong>' . htmlspecialchars($firstName) . '</strong>,</p>
      <p style="color:#333;line-height:1.6;">
        Thank you for registering on <strong>PUP e-DocuServe</strong>. Before your registration
        can be reviewed by the Registrar\'s Office, please verify that this is your email address
        by clicking the button below.
      </p>
      <div style="text-align:center;margin:28px 0;">
        <a href="' . htmlspecialchars($verifyUrl) . '"
           style="background:#6D1A1A;color:#ffffff;text-decoration:none;padding:12px 32px;border-radius:5px;font-weight:600;font-size:14px;display:inline-block;">
          Verify My Email
        </a>
      </div>
      <p style="color:#888;font-size:12px;line-height:1.6;">
        This link will expire in <strong>24 hours</strong>. If you did not register on
        PUP e-DocuServe, you can safely ignore this email.
      </p>
      <div style="background:#FBF3DC;border:1px solid #D4A017;border-radius:6px;padding:12px 16px;margin:20px 0;font-size:12px;color:#6B625D;">
        <strong>Note:</strong> Your account will not be created until you verify this email address.
        After verification, the Registrar\'s Office will review and approve your account.
      </div>';
    return emailWrap('Verify Your Email — PUP e-DocuServe', $body);
}

// Template: Cashier Verified Payment (sent to Registrar Admin recipients)
function emailCashierPaymentVerified(string $cashierName, string $controlNumber, string $studentName, ?string $orNumber): string
{
    $orRow = $orNumber
        ? '<tr><td style="padding:6px 0;color:#555;font-weight:600;width:180px;">OR Number:</td>
                <td style="padding:6px 0;color:#333;">' . htmlspecialchars($orNumber) . '</td></tr>'
        : '';
    $body = '
      <h2 style="color:#6D1A1A;margin:0 0 16px;">Cashier Verified a Payment</h2>
      <p style="color:#333;line-height:1.6;">
        Cashier <strong>' . htmlspecialchars($cashierName) . '</strong> verified payment for the request below:
      </p>
      <table width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0;font-size:13px;">
        <tr><td style="padding:6px 0;color:#555;font-weight:600;width:180px;">Control Number:</td>
            <td style="padding:6px 0;color:#333;font-weight:700;">' . htmlspecialchars($controlNumber) . '</td></tr>
        <tr><td style="padding:6px 0;color:#555;font-weight:600;">Student:</td>
            <td style="padding:6px 0;color:#333;">' . htmlspecialchars($studentName) . '</td></tr>
        ' . $orRow . '
      </table>
      <div style="background:#FBF3DC;border-left:4px solid #D4A017;padding:12px 16px;margin:20px 0;border-radius:0 6px 6px 0;color:#555;">
        Please cross-check the Cashier receipt against the student\'s upload in Manage Requests and proceed to processing.
      </div>';
    return emailWrap('Cashier Verified Payment — ' . $controlNumber, $body);
}

// Template: Payment Re-upload Needed (sent to the student after cashier rejection)
function emailPaymentReuploadNeeded(string $firstName, string $controlNumber, string $reason): string
{
    $body = '
      <h2 style="color:#6D1A1A;margin:0 0 16px;">Payment Re-upload Needed</h2>
      <p style="color:#333;line-height:1.6;">Dear <strong>' . htmlspecialchars($firstName) . '</strong>,</p>
      <p style="color:#333;line-height:1.6;">
        Your payment proof for request <strong>' . htmlspecialchars($controlNumber) . '</strong> needs attention:
      </p>
      <div style="background:#F7E4E1;border-left:4px solid #B3261E;padding:12px 16px;margin:20px 0;border-radius:0 6px 6px 0;color:#555;">
        <strong>Reason:</strong> ' . nl2br(htmlspecialchars($reason)) . '
      </div>
      <div style="text-align:center;margin:24px 0;">
        <a href="' . htmlspecialchars(appBaseUrl() . '/auth/login.php?redirect=student%2Frequests.php') . '"
           style="background:#6D1A1A;color:#ffffff;text-decoration:none;padding:12px 32px;border-radius:5px;font-weight:600;font-size:14px;display:inline-block;">
          Upload a New Proof
        </a>
      </div>
      <p style="color:#888;font-size:12px;line-height:1.6;">
        Please upload a valid proof of payment and reference number in your Requests tab.
      </p>';
    return emailWrap('Payment Re-upload Needed — ' . $controlNumber, $body);
}

// Template: Account Recovery Request Received (auto-reply to student)
function emailRecoveryReceived(string $firstName): string
{
    $body = '
      <h2 style="color:#6D1A1A;margin:0 0 16px;">Account Recovery Request Received</h2>
      <p style="color:#333;line-height:1.6;">Hi <strong>' . htmlspecialchars($firstName) . '</strong>,</p>
      <p style="color:#333;line-height:1.6;">
        We received your account recovery request. Our staff will review it and respond to this email address within <strong>1&ndash;3 business days</strong>.
      </p>
      <p style="color:#333;line-height:1.6;">
        If your request is approved, you will receive a password reset link at this email.
      </p>
      <div style="background:#FBF3DC;border:1px solid #D4A017;border-radius:6px;padding:12px 16px;margin:20px 0;font-size:12px;color:#6B625D;">
        <strong>Note:</strong> Please check your spam or junk folder if you do not see our follow-up email in your inbox.
      </div>';
    return emailWrap('Account Recovery Request Received — PUP e-DocuServe', $body);
}

// Template: Account Recovery Notification to Admin
function emailRecoveryAdminNotify(array $request, string $reviewUrl = ''): string
{
    $fullName = trim(($request['first_name'] ?? '') . ' ' . ($request['last_name'] ?? ''));
    $sn = !empty($request['student_number']) ? $request['student_number'] : 'N/A (Pre-2011 / No Student No.)';
    $btnHtml = '';
    if ($reviewUrl !== '') {
        $btnHtml = '
      <div style="text-align:center;margin:24px 0;">
        <a href="' . htmlspecialchars($reviewUrl) . '"
           style="background:#6D1A1A;color:#ffffff;text-decoration:none;padding:12px 28px;border-radius:5px;font-weight:600;font-size:14px;display:inline-block;">
          Review Account Recovery Requests
        </a>
      </div>';
    }
    $body = '
      <h2 style="color:#6D1A1A;margin:0 0 16px;">New Account Recovery Request</h2>
      <p style="color:#333;line-height:1.6;">
        A new account recovery request has been submitted by <strong>' . htmlspecialchars($fullName) . '</strong>
        (<strong>' . htmlspecialchars($sn) . '</strong>). Please log in to review and take action.
      </p>
      <table width="100%" cellpadding="0" cellspacing="0" style="margin:20px 0;font-size:13px;">
        <tr><td style="padding:6px 0;color:#555;font-weight:600;width:160px;">Name:</td>
            <td style="padding:6px 0;color:#333;font-weight:700;">' . htmlspecialchars($fullName) . '</td></tr>
        <tr><td style="padding:6px 0;color:#555;font-weight:600;">Student Number:</td>
            <td style="padding:6px 0;color:#333;">' . htmlspecialchars($sn) . '</td></tr>
        <tr><td style="padding:6px 0;color:#555;font-weight:600;">Course:</td>
            <td style="padding:6px 0;color:#333;">' . htmlspecialchars($request['course'] ?? '') . '</td></tr>
        <tr><td style="padding:6px 0;color:#555;font-weight:600;">Year Admitted:</td>
            <td style="padding:6px 0;color:#333;">' . htmlspecialchars((string)($request['year_admitted'] ?? '')) . '</td></tr>
        <tr><td style="padding:6px 0;color:#555;font-weight:600;">Contact Email:</td>
            <td style="padding:6px 0;color:#333;">' . htmlspecialchars($request['contact_email'] ?? '') . '</td></tr>
      </table>' . $btnHtml;
    return emailWrap('New Account Recovery Request — PUP e-DocuServe', $body);
}

function notifyAdminsRecoveryRequest(PDO $pdo, array $request): void
{
    try {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('notify_on_new_request','notification_recipients')");
        $cfg  = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cfg[$row['setting_key']] = $row['setting_value'];
        }
        $raw = $cfg['notification_recipients'] ?? '';
        if (trim($raw) === '') return;
        $emails = array_filter(array_map('trim', preg_split('/[\s,;]+/', $raw)));

        $appUrl = getenv('APP_URL') ?: ($_ENV['APP_URL'] ?? '');
        if (!empty($appUrl)) {
            $reviewUrl = rtrim($appUrl, '/') . '/admin/account_recovery.php';
        } else {
            $scheme    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host      = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $basePath  = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
            $reviewUrl = $scheme . '://' . $host . $basePath . '/admin/account_recovery.php';
        }

        $fullName = trim(($request['first_name'] ?? '') . ' ' . ($request['last_name'] ?? ''));
        $subject  = 'New Account Recovery Request — ' . $fullName;
        $html     = emailRecoveryAdminNotify($request, $reviewUrl);
        foreach ($emails as $email) {
            sendMail($pdo, $email, '', $subject, $html);
        }
    } catch (\Throwable $e) {
        error_log('[mailer] notifyAdminsRecoveryRequest failed: ' . $e->getMessage());
    }
}

// Template: Account Recovery Rejected
function emailRecoveryRejected(string $firstName): string
{
    $body = '
      <h2 style="color:#B3261E;margin:0 0 16px;">Account Recovery Request Update</h2>
      <p style="color:#333;line-height:1.6;">Hi <strong>' . htmlspecialchars($firstName) . '</strong>,</p>
      <p style="color:#333;line-height:1.6;">
        We reviewed your account recovery request, but we were unable to verify your account details in our records.
      </p>
      <p style="color:#333;line-height:1.6;">
        Please visit the <strong>Registrar&rsquo;s Office</strong> at PUP Bi&ntilde;an Campus in person with a valid ID so our staff can assist you with recovering your account.
      </p>';
    return emailWrap('Account Recovery Update — PUP e-DocuServe', $body);
}

// Template: Account Recovery — Request More Info
function emailRecoveryMoreInfo(string $firstName, string $message): string
{
    $body = '
      <h2 style="color:#6D1A1A;margin:0 0 16px;">Additional Information Needed</h2>
      <p style="color:#333;line-height:1.6;">Hi <strong>' . htmlspecialchars($firstName) . '</strong>,</p>
      <p style="color:#333;line-height:1.6;">
        Regarding your account recovery request, our staff needs additional information to verify your identity:
      </p>
      <div style="background:#FAF8F5;border-left:4px solid #6D1A1A;padding:12px 16px;margin:20px 0;border-radius:0 6px 6px 0;color:#333;line-height:1.6;">
        ' . nl2br(htmlspecialchars($message)) . '
      </div>
      <p style="color:#888;font-size:12px;line-height:1.6;">
        Please reply to this email or submit a new account recovery request with the requested details.
      </p>';
    return emailWrap('Account Recovery — More Info Needed', $body);
}
