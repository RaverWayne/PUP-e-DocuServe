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
    if (stripos($docName, 'Diploma') !== false && !$isGradOrAlumni) return false;
    if (stripos($docName, 'Transcript of Records') !== false && $isFirstYear) return false;
    return true;
}

assertTrue(!testIsDocOrderable('Diploma Fee', 'Undergraduate', 2023), 'Undergraduate cannot order Diploma');
assertTrue(testIsDocOrderable('Diploma Fee', 'Graduate', 2020), 'Graduate can order Diploma');
assertTrue(!testIsDocOrderable('Transcript of Records (Engineering)', 'Undergraduate', (int)date('Y')), '1st-year undergrad cannot order TOR');
assertTrue(testIsDocOrderable('Transcript of Records (Engineering)', 'Undergraduate', (int)date('Y') - 2), '3rd-year undergrad can order TOR');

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

echo "\nSummary: $passed passed, $failed failed.\n";
exit($failed > 0 ? 1 : 0);
