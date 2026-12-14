<?php
/**
 * Automated verification suite for SE v1.2 features.
 * Run via CLI: php tests/run_se_tests.php
 */

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] $label\n";
    } else {
        $failed++;
        echo "[FAIL] $label\n";
    }
}

// 1. Birth date validation (rejects 2026 / <15 years old)
$dob2026 = DateTime::createFromFormat('Y-m-d', '2026-01-15');
$minAgeCutoff = new DateTime('-15 years');
assertTrue($dob2026 > $minAgeCutoff, 'Birthdate 2026-01-15 is rejected by -15 years cutoff');

$dobValid = DateTime::createFromFormat('Y-m-d', '2004-05-10');
assertTrue($dobValid <= $minAgeCutoff, 'Birthdate 2004-05-10 is accepted');

// 2. Student Number format (YYYY-XXXXX-BN-0)
$snRegex = '/^\d{4}-\d{5}-BN-0$/';
assertTrue((bool)preg_match($snRegex, '2023-00001-BN-0'), 'Valid student number 2023-00001-BN-0 matches');
assertTrue(!preg_match($snRegex, '202300001BN0'), 'Unformatted student number without dashes is rejected');

// 3. ODRS Role/Status document eligibility
function testIsDocOrderable(string $docName, string $progStatus, int $yearAdmitted): bool {
    $ps = strtolower(trim($progStatus));
    $isGradOrAlumni = in_array($ps, ['graduate', 'graduated', 'alumni'], true);
    $isFirstYear    = ($yearAdmitted >= (int)date('Y')) && ($ps === 'undergraduate');
    // Diploma: graduates and alumni only
    if (stripos($docName, 'Diploma') !== false && !$isGradOrAlumni) return false;
    // TOR (non-per-page): not for 1st-year undergrads
    if (stripos($docName, 'Transcript of Records') !== false
        && stripos($docName, 'Per Page') === false
        && $isFirstYear) return false;
    // CAV/DFA: graduates and alumni only
    if (stripos($docName, 'CAV') !== false && !$isGradOrAlumni) return false;
    // Honorable Dismissal: enrolled students only (not grad/alumni)
    if (stripos($docName, 'Honorable Dismissal') !== false && $isGradOrAlumni) return false;
    return true;
}

assertTrue(!testIsDocOrderable('Diploma Fee', 'Undergraduate', 2023), 'Undergraduate cannot order Diploma');
assertTrue(testIsDocOrderable('Diploma Fee', 'Graduate', 2020), 'Graduate can order Diploma');
assertTrue(testIsDocOrderable('Diploma Fee', 'Alumni', 2018), 'Alumni can order Diploma');
assertTrue(!testIsDocOrderable('Transcript of Records (Engineering)', 'Undergraduate', (int)date('Y')), '1st-year undergrad cannot order TOR');
assertTrue(testIsDocOrderable('Transcript of Records (Engineering)', 'Undergraduate', (int)date('Y') - 2), '3rd-year undergrad can order TOR');
assertTrue(testIsDocOrderable('Transcript of Records (Per Page)', 'Undergraduate', (int)date('Y')), '1st-year undergrad CAN order TOR Per Page');
assertTrue(testIsDocOrderable('Transcript of Records (Engineering)', 'Graduate', 2018), 'Graduate can order TOR');
assertTrue(!testIsDocOrderable('CAV/DFA', 'Undergraduate', 2022), 'Undergraduate cannot order CAV/DFA');
assertTrue(testIsDocOrderable('CAV/DFA', 'Graduate', 2018), 'Graduate can order CAV/DFA');
assertTrue(testIsDocOrderable('CAV/DFA', 'Alumni', 2015), 'Alumni can order CAV/DFA');
assertTrue(testIsDocOrderable('Honorable Dismissal', 'Undergraduate', 2022), 'Undergraduate can order Honorable Dismissal');
assertTrue(!testIsDocOrderable('Honorable Dismissal', 'Graduate', 2018), 'Graduate cannot order Honorable Dismissal');
assertTrue(!testIsDocOrderable('Honorable Dismissal', 'Alumni', 2015), 'Alumni cannot order Honorable Dismissal');

// 4. Concurrency lock (FOR UPDATE) present in Cashier, Admin, and Super Admin handlers
$root = dirname(__DIR__);
foreach ([
    'cashier/manage_payments.php',
    'admin/manage_requests.php',
    'superadmin/manage_requests.php',
] as $rel) {
    $src = file_get_contents($root . '/' . $rel);
    assertTrue(str_contains($src, 'beginTransaction()') && str_contains($src, 'FOR UPDATE'), "$rel uses transaction + FOR UPDATE lock");
}

// 5. Hidden staff route guard present on admin, superadmin, and cashier
foreach ([
    'admin/manage_requests.php',
    'admin/students.php',
    'superadmin/manage_requests.php',
    'superadmin/index.php',
    'cashier/index.php',
    'cashier/manage_payments.php',
] as $rel) {
    $src = file_get_contents($root . '/' . $rel);
    assertTrue(str_contains($src, 'requireStaffRole('), "$rel enforces requireStaffRole() 404 guard");
}

// 6. Security headers file exists and defines all 6 headers
$sec = file_get_contents($root . '/includes/security_headers.php');
foreach ([
    'Strict-Transport-Security',
    'Content-Security-Policy',
    'X-Frame-Options',
    'X-Content-Type-Options',
    'Referrer-Policy',
    'Permissions-Policy',
] as $hdr) {
    assertTrue(str_contains($sec, $hdr), "security_headers.php sets $hdr");
}

// 7. System logs hides performed_by_id
$logsSrc = file_get_contents($root . '/superadmin/system_logs.php');
assertTrue(!str_contains($logsSrc, "ID: <?= intval"), 'system_logs.php no longer displays raw performed_by_id');

// ── UI Cleanup Regression Assertions (Tasks 2-9) ──────────────────────────

// 8. theme.css contains status tokens
$themeCss = file_get_contents($root . '/assets/css/theme.css');
assertTrue(str_contains($themeCss, '--status-danger'), 'theme.css defines --status-danger token');
assertTrue(str_contains($themeCss, '--status-success'), 'theme.css defines --status-success token');

// 9. theme.css contains cancelled tracker and compact caption classes
assertTrue(str_contains($themeCss, 'is-cancelled'), 'theme.css defines .req-tracker-step.is-cancelled');
assertTrue(str_contains($themeCss, 'req-tracker-compact-caption'), 'theme.css defines .req-tracker-compact-caption');

// 10. status_badges.php exists with both render functions
$badgesSrc = file_get_contents($root . '/includes/status_badges.php');
assertTrue(str_contains($badgesSrc, 'render_payment_badge'), 'includes/status_badges.php defines render_payment_badge');
assertTrue(str_contains($badgesSrc, 'render_request_status_badge'), 'includes/status_badges.php defines render_request_status_badge');

// 11. All five badge pages include status_badges.php
foreach ([
    'admin/index.php',
    'admin/manage_requests.php',
    'superadmin/index.php',
    'superadmin/manage_requests.php',
    'student/requests.php',
] as $rel) {
    $src = file_get_contents($root . '/' . $rel);
    assertTrue(str_contains($src, 'status_badges.php'), "$rel includes status_badges.php");
}

// 12. None of the five badge pages contain amber #e67e22
foreach ([
    'admin/index.php',
    'admin/manage_requests.php',
    'superadmin/index.php',
    'superadmin/manage_requests.php',
    'student/requests.php',
] as $rel) {
    $src = file_get_contents($root . '/' . $rel);
    assertTrue(!str_contains($src, '#e67e22'), "$rel no longer contains amber #e67e22");
}

// 13. mailer.php: no navy, has maroon
$mailerSrc = file_get_contents($root . '/includes/mailer.php');
assertTrue(!str_contains($mailerSrc, '#1a237e'), 'includes/mailer.php contains no navy #1a237e');
assertTrue(str_contains($mailerSrc, '#6D1A1A'), 'includes/mailer.php uses brand maroon #6D1A1A');

// 14. admin_topbar.php: no navy fallback
$topbarSrc = file_get_contents($root . '/includes/admin_topbar.php');
assertTrue(!str_contains($topbarSrc, '#1a237e'), 'includes/admin_topbar.php contains no navy #1a237e');

// 15. student/requests.php: old cancelled alert branch gone, new tracker variant present
$reqsSrc = file_get_contents($root . '/student/requests.php');
assertTrue(!str_contains($reqsSrc, 'alert-danger m-3 mb-0 py-2 small'), 'student/requests.php: old standalone cancelled alert removed');
assertTrue(str_contains($reqsSrc, 'is-cancelled'), 'student/requests.php: cancelled tracker class present');
assertTrue(str_contains($reqsSrc, 'req-tracker-compact'), 'student/requests.php: compact tracker present');

// 16. No navy anywhere in app PHP/CSS (excluding vendor, .agents, .claude, md files, tcpdf)
$navyFound = [];
$excludeDirs = ['vendor', '.agents', '.claude', 'md files', 'tcpdf', '.git'];
$iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
foreach ($iter as $file) {
    if (!$file->isFile()) continue;
    $ext = strtolower($file->getExtension());
    if (!in_array($ext, ['php', 'css'], true)) continue;
    $rel = ltrim(str_replace($root, '', $file->getPathname()), DIRECTORY_SEPARATOR);
    $skip = false;
    foreach ($excludeDirs as $ex) {
        if (str_contains($rel, $ex)) { $skip = true; break; }
    }
    if ($skip) continue;
    $src = file_get_contents($file->getPathname());
    if (str_contains($src, '#1a237e') || str_contains($src, 'rgba(26,35,126')) {
        $navyFound[] = $rel;
    }
}
assertTrue(count($navyFound) === 0, 'No navy #1a237e or rgba(26,35,126 in any app PHP/CSS file' . (count($navyFound) ? ': ' . implode(', ', $navyFound) : ''));

// 17. users.status column is gone — login.php must not reference $user['status']
$loginSrc = file_get_contents($root . '/auth/login.php');
assertTrue(!str_contains($loginSrc, "\$user['status']"), "auth/login.php does not reference dropped users.status column");

// 18. Deactivated value is handled in login.php
assertTrue(str_contains($loginSrc, "'Deactivated'"), "auth/login.php handles Deactivated verification_status");

// 19. Deactivate action writes 'Deactivated', not 'Rejected', in both students pages
foreach (['admin/students.php', 'superadmin/students.php'] as $rel) {
    $src = file_get_contents($root . '/' . $rel);
    assertTrue(str_contains($src, "verification_status = 'Deactivated'"), "$rel deactivate action writes Deactivated");
}

// 20. Filter dropdown and badge map include Deactivated in both students pages
foreach (['admin/students.php', 'superadmin/students.php'] as $rel) {
    $src = file_get_contents($root . '/' . $rel);
    assertTrue(str_contains($src, 'vs-deactivated'), "$rel has vs-deactivated badge class");
    assertTrue(str_contains($src, "value=\"Deactivated\""), "$rel filter dropdown includes Deactivated option");
}

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
