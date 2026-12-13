<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once '../config/db.php';
require_once 'csrf.php';

if (isset($_SESSION['user_id']) && isset($_SESSION['last_activity'])) {
    if (time() - $_SESSION['last_activity'] > 600) {
        session_unset(); session_destroy();
        header("Location: ../auth/login.php?timeout=1"); exit();
    }
}
$_SESSION['last_activity'] = time();

$isStaff = isset($_SESSION['admin_id']) && in_array($_SESSION['admin_role'] ?? '', ['admin', 'superadmin', 'cashier'], true);

if (!$isStaff && !isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php?redirect=student/request_form.php"); exit();
}

$user_id    = $_SESSION['user_id'] ?? 0;
$request_id = intval($_GET['id'] ?? 0);

if ($request_id <= 0) {
    http_response_code(404); echo "Request not found."; exit();
}

// Fetch request — student owns it, or staff can view for verification
if ($isStaff) {
    $stmt = $pdo->prepare("
        SELECT r.*, u.last_name, u.first_name, u.middle_name, u.suffix,
               u.student_number, u.course, u.mobile_number, u.email,
               u.date_of_graduation
        FROM requests r
        JOIN users u ON r.user_id = u.id
        WHERE r.id = ?
    ");
    $stmt->execute([$request_id]);
} else {
    $stmt = $pdo->prepare("
        SELECT r.*, u.last_name, u.first_name, u.middle_name, u.suffix,
               u.student_number, u.course, u.mobile_number, u.email,
               u.date_of_graduation
        FROM requests r
        JOIN users u ON r.user_id = u.id
        WHERE r.id = ? AND r.user_id = ?
    ");
    $stmt->execute([$request_id, $user_id]);
}
$req = $stmt->fetch();

if (!$req) {
    http_response_code(404);
    echo '<p style="font-family:sans-serif;padding:40px;">Request not found or access denied.</p>';
    exit();
}

// Fetch request items
$items_stmt = $pdo->prepare("
    SELECT ri.*, d.document_name, d.category
    FROM request_items ri
    JOIN documents d ON ri.document_id = d.id
    WHERE ri.request_id = ?
    ORDER BY d.category, d.document_name
");
$items_stmt->execute([$request_id]);
$items = $items_stmt->fetchAll();

// Load settings
$settings = [];
foreach ($pdo->query("SELECT setting_key, setting_value FROM system_settings")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $settings[$r['setting_key']] = $r['setting_value'];
}

$form_header = $settings['form_header_image'] ?? 'pup_letterhead_from_docx.png';
$form_footer = $settings['form_footer_image'] ?? 'pup_letterhead_footer.png';
$form_title  = $settings['form_title']        ?? "Registrar's Office Request Form";
$privacy_notice = $settings['form_privacy_notice'] ??
    'We respect and value your rights as a data subject, under the Data Privacy Act (DPA), PUP Biñan Campus is committed to protecting the personal data you provide in accordance with the requirements of the DPA and its IRR. In this regard, PUP implement reasonable and appropriate security measures to maintain the confidentiality, integrity and availability of your personal data.';

$header_path = '../assets/images/' . $form_header;
$footer_path = '../assets/images/' . $form_footer;

$date_filed = $req['date_filed'] ? date('m/d/Y', strtotime($req['date_filed'])) : '';
$generated  = date('m/d/Y h:i A');

// ═══════════════════════════════════════════════════════════
// PDF GENERATION — triggered by ?pdf=1
// Runs before any HTML output, then exits.
// ═══════════════════════════════════════════════════════════
if (isset($_GET['pdf'])) {
    if (!file_exists('../vendor/autoload.php')) {
        http_response_code(500);
        die("PDF library not available. Run: php composer.phar require dompdf/dompdf");
    }
    require_once '../vendor/autoload.php';

    $opts = new \Dompdf\Options();
    $opts->set('defaultFont', 'DejaVu Sans');
    $opts->set('isLocalFileAccessEnabled', false);
    $opts->set('isRemoteEnabled', false);
    $opts->set('isHtml5ParserEnabled', true);
    $opts->set('dpi', 96);
    $dompdf = new \Dompdf\Dompdf($opts);

    // Embed images as base64 data URIs — avoids all file:// path issues on Windows
    $base  = realpath(__DIR__ . '/../assets/images') . DIRECTORY_SEPARATOR;
    $hPath = $base . $form_header;
    $fPath = $base . $form_footer;

    function imgToDataUri(string $path): string {
        if (!file_exists($path)) return '';
        $mime = mime_content_type($path) ?: 'image/png';
        return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($path));
    }

    $hSrc = imgToDataUri($hPath);
    $fSrc = imgToDataUri($fPath);

    // ── Build PDF HTML ──────────────────────────────────────
    // Exact 1:1 reproduction of the physical PUP Request Form
    // Card: 268pt wide (10.16cm × 93%), auto height, top-left on Letter sheet
    $p  = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>';
    $p .= '*{box-sizing:border-box;margin:0;padding:0;}';
    $p .= 'html,body{font-family:DejaVu Sans,Arial,sans-serif;background:white;color:#000;}';
    $p .= '.card{display:block;width:268pt;margin:12pt 0 0 12pt;border:1pt dashed #bbb;}';
    $p .= '.card-inner{padding:4pt 7pt 5pt 7pt;font-size:7pt;line-height:1.35;}';
    $p .= '.card img.hdr{width:100%;height:auto;display:block;}';
    $p .= '.card img.ftr{width:100%;height:auto;display:block;}';
    // Title
    $p .= '.ttl{text-align:center;margin:4pt 0 2pt;}';
    $p .= '.ttl .t1{font-size:9pt;font-weight:bold;text-transform:uppercase;display:block;}';
    $p .= '.ttl .t2{font-size:8.5pt;font-weight:bold;text-transform:uppercase;display:block;}';
    // Date + control row
    $p .= '.dcrow{text-align:right;font-size:7pt;margin-bottom:5pt;}';
    $p .= '.dcrow .dateline{text-align:left;display:inline-block;width:40%;}';
    $p .= '.dcrow .cnline{text-align:right;display:inline-block;width:59%;}';
    $p .= '.cn{font-weight:bold;color:#6D1A1A;font-size:8pt;}';
    // Section headers
    $p .= '.sec{font-size:7.5pt;font-weight:bold;text-transform:uppercase;margin:5pt 0 3pt;display:block;}';
    // Underline field
    $p .= '.fld{border-bottom:0.75pt solid #000;display:inline-block;min-width:1pt;padding:0 1pt 0.5pt;}';
    $p .= '.fld-wide{border-bottom:0.75pt solid #000;display:block;width:100%;margin-top:1pt;padding:0 1pt 0.5pt;}';
    $p .= '.flbl{font-size:5.5pt;color:#555;display:block;text-align:center;margin-top:0.5pt;}';
    // Personal info table
    $p .= 'table.pi{width:100%;border-collapse:collapse;font-size:7pt;margin-bottom:1pt;}';
    $p .= 'table.pi td{padding:1pt 2pt;vertical-align:bottom;}';
    $p .= 'table.pi .row-label{font-size:7pt;white-space:nowrap;}';
    // Name row — 3 cols
    $p .= '.name-row td{padding:1pt 2pt;vertical-align:bottom;width:33%;}';
    // Request checkboxes
    $p .= '.req-grid{display:table;width:100%;margin-top:1pt;}';
    $p .= '.req-col{display:table-cell;width:50%;vertical-align:top;padding-right:3pt;}';
    $p .= '.req-item{font-size:6.5pt;padding:1pt 0;display:block;}';
    $p .= '.chk{display:inline-block;width:7pt;height:7pt;border:0.75pt solid #000;background:#111;vertical-align:middle;margin-right:2pt;}';
    // Total
    $p .= '.tot-row{text-align:right;font-weight:bold;font-size:7.5pt;margin:3pt 0 2pt;border-top:0.75pt solid #ccc;padding-top:2pt;}';
    // Purpose
    $p .= '.purp{font-size:7pt;margin:4pt 0 2pt;}';
    // Privacy
    $p .= '.priv{border:0.75pt solid #ccc;padding:3pt 4pt;font-size:6pt;line-height:1.5;margin:4pt 0 3pt;background:#fafafa;}';
    $p .= '.priv .ptitle{font-size:6.5pt;font-weight:bold;text-transform:uppercase;display:block;margin-bottom:1pt;}';
    // Signature
    $p .= '.sig-area{margin:12pt 0 3pt;text-align:center;}';
    $p .= '.sig-line{border-top:0.75pt solid #000;width:140pt;display:inline-block;margin-bottom:1.5pt;}';
    $p .= '.sig-lbl{font-size:6pt;text-transform:uppercase;text-align:center;display:block;}';
    // Registrar row
    $p .= '.dash-sep{border-top:0.75pt dashed #555;margin:3pt 0;}';
    $p .= '.reg-row{display:table;width:100%;font-size:6.5pt;padding-top:2pt;}';
    $p .= '.reg-l{display:table-cell;vertical-align:top;}';
    $p .= '.reg-r{display:table-cell;text-align:right;vertical-align:top;}';
    $p .= '.reg-label{font-weight:bold;font-size:7pt;text-transform:uppercase;display:block;}';
    $p .= '.reg-line{border-bottom:0.75pt solid #000;display:inline-block;min-width:60pt;}';
    // Generated
    $p .= '.gen{font-size:5pt;color:#aaa;text-align:right;margin-top:2pt;}';
    // Cut hint
    $p .= '.cut{font-size:5pt;color:#bbb;text-align:center;padding:2pt 0;}';
    $p .= '</style></head><body>';

    $p .= '<div class="card">';

    // Header image — full bleed
    if ($hSrc) $p .= '<img class="hdr" src="' . $hSrc . '" alt="">';

    $p .= '<div class="card-inner">';

    // ── Title ──
    $p .= '<div class="ttl"><span class="t1">Registrar\'s Office</span><span class="t2">Request Form</span></div>';

    // ── Date + Control Number (no total here) ──
    $p .= '<table style="width:100%;font-size:7pt;border-collapse:collapse;margin-bottom:4pt;"><tr>'
        . '<td style="width:50%;vertical-align:bottom;">Date: <span class="fld" style="min-width:70pt;">' . $date_filed . '</span></td>'
        . '<td style="width:50%;text-align:right;vertical-align:bottom;">Control No.: <span class="cn">' . htmlspecialchars($req['control_number']) . '</span></td>'
        . '</tr></table>';

    // ── Personal Information ──
    $p .= '<span class="sec">Personal Information</span>';

    // Name row: Last | First | Middle — with column underlines and labels
    $p .= '<table style="width:100%;border-collapse:collapse;font-size:7pt;margin-bottom:2pt;">'
        . '<tr>'
        . '<td style="width:3%;vertical-align:bottom;font-size:6.5pt;white-space:nowrap;">Name:</td>'
        . '<td style="width:30%;vertical-align:bottom;padding:0 2pt;">'
            . '<div class="fld-wide">' . htmlspecialchars(strtoupper($req['last_name'])) . ((!empty($req['suffix']) && strtoupper($req['suffix']) !== 'NONE') ? ', ' . strtoupper($req['suffix']) : '') . '</div>'
            . '<span class="flbl">Last Name</span></td>'
        . '<td style="width:30%;vertical-align:bottom;padding:0 2pt;">'
            . '<div class="fld-wide">' . htmlspecialchars(strtoupper($req['first_name'])) . '</div>'
            . '<span class="flbl">First Name</span></td>'
        . '<td style="width:30%;vertical-align:bottom;padding:0 2pt;">'
            . '<div class="fld-wide">' . htmlspecialchars(strtoupper($req['middle_name'] ?? '')) . '</div>'
            . '<span class="flbl">Middle Name</span></td>'
        . '</tr></table>';

    // Student No + Program
    $p .= '<table style="width:100%;border-collapse:collapse;font-size:7pt;margin-bottom:2pt;"><tr>'
        . '<td style="width:50%;vertical-align:bottom;">Student no.: <span class="fld" style="min-width:60pt;">' . htmlspecialchars($req['student_number'] ?? '') . '</span></td>'
        . '<td style="width:50%;vertical-align:bottom;">Program: <span class="fld" style="min-width:60pt;font-size:6.5pt;">' . htmlspecialchars($req['course'] ?? '') . '</span></td>'
        . '</tr></table>';

    // Date of Graduation
    $p .= '<div style="font-size:7pt;margin-bottom:2pt;">Date of Graduation: <span class="fld" style="min-width:140pt;">' . htmlspecialchars($req['date_of_graduation'] ?? '') . '</span></div>';

    // Contact No
    $p .= '<div style="font-size:7pt;margin-bottom:2pt;">Contact No.: <span class="fld" style="min-width:150pt;">' . htmlspecialchars($req['mobile_number'] ?? '') . '</span></div>';

    // Email
    $p .= '<div style="font-size:7pt;margin-bottom:3pt;">Email address: <span class="fld" style="min-width:150pt;">' . htmlspecialchars($req['email'] ?? '') . '</span></div>';

    // ── REQUEST ──
    $p .= '<span class="sec">Request <span style="font-weight:normal;font-size:6pt;">(Check from the list below):</span></span>';

    if (!empty($req['school_year'])) {
        $p .= '<div style="font-size:6.5pt;margin-bottom:2pt;">Term requested: <strong>A.Y. '
            . htmlspecialchars($req['school_year']) . ', ' . htmlspecialchars($req['term'] ?? '') . '</strong></div>';
    }

    // Document grid — 2 columns like the original
    $lc = ''; $rc = ''; $ci = 0;
    foreach ($items as $item) {
        $torL = !empty($item['tor_copy']) ? ' (' . htmlspecialchars($item['tor_copy']) . ')' : '';
        $qtyL = $item['quantity'] > 1 ? ' &times;' . (int)$item['quantity'] : '';
        $entry = '<span class="req-item"><span class="chk">&nbsp;</span>'
               . htmlspecialchars($item['document_name']) . $torL . $qtyL . '</span>';
        if ($ci % 2 === 0) $lc .= $entry;
        else               $rc .= $entry;
        $ci++;
    }
    $p .= '<div class="req-grid"><div class="req-col">' . $lc . '</div><div class="req-col">' . $rc . '</div></div>';

    // ── Purpose ──
    $p .= '<div class="purp">PURPOSE: <span class="fld" style="min-width:160pt;">' . htmlspecialchars($req['purpose'] ?? '') . '</span></div>';

    // ── Total Amount (after purpose) ──
    $p .= '<div class="tot-row">TOTAL AMOUNT: &#8369; ' . number_format((float)$req['total_amount'], 2) . '</div>';

    // ── Data Privacy Notice ──
    $p .= '<div class="priv"><span class="ptitle">Data Privacy Notice</span>'
        . htmlspecialchars($privacy_notice) . '</div>';

    // ── Signature ──
    $p .= '<div class="sig-area"><div class="sig-line"></div><span class="sig-lbl">(Signature over Printed Name)</span></div>';

    // ── Dashed separator ──
    $p .= '<div class="dash-sep"></div>';

    // ── For the Registrar ──
    $p .= '<div class="reg-row">'
        . '<div class="reg-l"><span class="reg-label">(For the Registrar)</span>RECEIVED: <span class="reg-line"></span></div>'
        . '<div class="reg-r">OR No.: <span class="reg-line"></span></div>'
        . '</div>';

    $p .= '<div class="gen">Generated on ' . $generated . ' via PUP e-DocuServe</div>';

    $p .= '</div>'; // close card-inner

    // Footer image — full bleed
    if ($fSrc) $p .= '<img class="ftr" src="' . $fSrc . '" alt="">';

    $p .= '<div class="cut">&#x2702; Cut along this border</div>';
    $p .= '</div>'; // close .card
    $p .= '</body></html>';
    // ── End PDF HTML ────────────────────────────────────────

    $dompdf->loadHtml($p, 'UTF-8');
    $dompdf->setPaper('letter', 'portrait'); // 8.5 × 11 inches (612 × 792 pt)
    $dompdf->render();
    $dompdf->stream(
        'RequestForm_' . preg_replace('/[^A-Za-z0-9\-]/', '_', $req['control_number']) . '.pdf',
        ['Attachment' => true]
    );
    exit();
}
// ═══════════════════════════════════════════════════════════
// SCREEN VIEW (HTML)
// ═══════════════════════════════════════════════════════════
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request Form <?= htmlspecialchars($req['control_number']) ?> | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --pup-red: #6D1A1A; }
        body { background: #f0f0f0; font-family: 'Segoe UI', sans-serif; font-size: 13px; }

        /* ── Navbar ── */
        .navbar-pup { background: var(--pup-red); padding: 8px 20px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 6px rgba(0,0,0,0.3); position: sticky; top: 0; z-index: 999; }
        .navbar-pup .brand { display: flex; align-items: center; gap: 10px; text-decoration: none; }
        .navbar-pup .brand img { height: 38px; }
        .navbar-pup .brand-text { color: white; font-size: 13px; font-weight: 600; line-height: 1.3; }
        .navbar-pup .brand-text span { display: block; font-size: 11px; font-weight: 400; opacity: 0.85; }
        .dropdown-toggle { background: none; border: none; color: white; font-size: 12px; cursor: pointer; display: flex; align-items: center; gap: 6px; }
        .dropdown-toggle:focus { box-shadow: none; }

        /* ── Tabs ── */
        .tabs-bar { background: white; border-bottom: 1px solid #ddd; padding: 0 20px; }
        .tabs-bar .nav-tabs { border-bottom: none; overflow-x: auto; flex-wrap: nowrap; -webkit-overflow-scrolling: touch; scrollbar-width: none; }
        .tabs-bar .nav-tabs::-webkit-scrollbar { display: none; }
        .tabs-bar .nav-link { color: #555; font-size: 13px; padding: 12px 16px; border: none; border-bottom: 3px solid transparent; border-radius: 0; text-decoration: none; display: flex; align-items: center; gap: 6px; white-space: nowrap; }
        .tabs-bar .nav-link:hover { color: var(--pup-red); }
        .tabs-bar .nav-link.active { color: var(--pup-red); border-bottom-color: var(--pup-red); font-weight: 600; }

        /* ── Page layout ── */
        .page-wrapper { max-width: 560px; margin: 24px auto; padding: 0 16px 40px; }

        /* ── Action bar ── */
        .action-bar { background: white; border: 1px solid #ddd; border-radius: 6px; padding: 12px 18px; margin-bottom: 16px; display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
        .action-bar .info { font-size: 13px; color: #555; }
        .action-bar .info strong { color: var(--pup-red); font-size: 15px; }
        .btn-action { color: white; border: none; padding: 8px 18px; border-radius: 4px; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
        .btn-print { background: #555; }
        .btn-print:hover { background: #333; color: white; }
        .btn-pdf   { background: var(--pup-red); }
        .btn-pdf:hover { background: #8B2020; color: white; }
        .btn-back  { background: #f0f0f0; color: #555; border: 1px solid #ccc; }
        .btn-back:hover { background: #e0e0e0; color: #333; }

        /* ══════════════════════════════════════
           REQUEST FORM CARD — 1:1 with physical
        ══════════════════════════════════════ */
        .rf-card {
            background: white;
            border: 1px solid #bbb;
            border-radius: 2px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.10);
            font-family: Arial, sans-serif;
            font-size: 11.5px;
            color: #111;
        }
        /* Header/footer images — full bleed, no padding */
        .rf-hdr { width: 100%; height: auto; display: block; }
        .rf-ftr { width: 100%; height: auto; display: block; }

        /* Inner content padding */
        .rf-inner { padding: 10px 16px 12px; }

        /* Title — two lines, centered, bold uppercase */
        .rf-title { text-align: center; margin: 8px 0 8px; }
        .rf-title .t1 { font-size: 13px; font-weight: 700; text-transform: uppercase; display: block; letter-spacing: 0.3px; }
        .rf-title .t2 { font-size: 12.5px; font-weight: 700; text-transform: uppercase; display: block; }

        /* Date (left) + Control No (right) — no Total */
        .rf-datecn { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 10px; font-size: 11.5px; }
        .rf-cn { font-size: 13px; font-weight: 700; color: var(--pup-red); }

        /* Section headers — bold uppercase, no border-bottom (matches original) */
        .rf-sec { font-size: 11.5px; font-weight: 700; text-transform: uppercase; display: block; margin: 10px 0 5px; }

        /* Underline fields */
        .rf-fld { border-bottom: 1px solid #555; display: inline-block; padding: 0 2px; min-width: 20px; }
        .rf-fld-block { border-bottom: 1px solid #555; display: block; width: 100%; padding: 0 2px; min-height: 15px; }
        .rf-lbl { font-size: 9px; color: #555; display: block; text-align: center; margin-top: 2px; }

        /* Personal info table */
        .rf-pi { width: 100%; border-collapse: collapse; font-size: 11.5px; }
        .rf-pi td { padding: 2px 3px; vertical-align: bottom; }

        /* Document checklist grid — 2 columns */
        .rf-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 2px 12px; margin: 4px 0 6px; }
        .rf-crow { display: flex; align-items: flex-start; gap: 4px; font-size: 11px; padding: 1.5px 0; }
        .rf-chk  { width: 10px; height: 10px; border: 1px solid #111; background: #111; display: inline-block; flex-shrink: 0; margin-top: 1px; }

        /* Total — right-aligned, after documents, with top rule */
        .rf-tot { font-size: 11.5px; font-weight: 700; text-align: right; margin: 6px 0 4px; border-top: 1px solid #ccc; padding-top: 4px; }

        /* Purpose */
        .rf-purp { font-size: 11.5px; margin: 6px 0 4px; }
        .rf-purv { border-bottom: 1px solid #555; display: inline-block; padding: 0 2px; }

        /* Data Privacy Notice */
        .rf-priv { border: 1px solid #bbb; padding: 7px 9px; font-size: 10px; line-height: 1.6; margin: 8px 0 6px; background: #fafafa; }
        .rf-priv strong { text-transform: uppercase; font-size: 10.5px; display: block; margin-bottom: 2px; }

        /* Signature area */
        .rf-sig-area { text-align: center; margin: 24px 0 6px; }
        .rf-sig-line { border-top: 1px solid #333; width: 200px; display: inline-block; margin-bottom: 3px; }
        .rf-sig-lbl  { font-size: 10px; text-transform: uppercase; display: block; letter-spacing: 0.3px; }

        /* Dashed separator */
        .rf-dash-sep { border-top: 1px dashed #666; margin: 6px 0; }

        /* For the Registrar row */
        .rf-regt { display: flex; justify-content: space-between; align-items: flex-start; font-size: 11px; padding-top: 3px; }
        .rf-regt .rlbl { font-weight: 700; font-size: 11px; text-transform: uppercase; display: block; margin-bottom: 3px; }
        .rf-regln { border-bottom: 1px solid #555; display: inline-block; min-width: 90px; }

        /* Generated */
        .rf-gen { text-align: right; font-size: 9px; color: #aaa; margin-top: 8px; }

        /* Footer */
        .footer-pup { background: #f8f8f8; border-top: 1px solid #ddd; padding: 12px 20px; text-align: center; font-size: 12px; color: #666; }
        .footer-pup a { color: var(--pup-red); text-decoration: none; }

        @media print {
            body { background: white; }
            .navbar-pup, .tabs-bar, .action-bar, .footer-pup { display: none !important; }
            .page-wrapper { max-width: 100%; margin: 0; padding: 0; }
            .rf-card { border: none; box-shadow: none; }
        }
    </style>
</head>
<body>
<?php $embedMode = !empty($CASHIER_EMBED) || !empty($_GET['embed']); ?>
<?php if (!$embedMode): ?>
<nav class="navbar-pup">
    <a href="index.php" class="brand">
        <img src="../assets/images/pup-logo.png" alt="PUP" onerror="this.style.display='none'">
        <div class="brand-text">PUP e-DocuServe <span>Biñan Campus — Online Document Request</span></div>
    </a>
    <div class="dropdown">
        <button class="dropdown-toggle" data-bs-toggle="dropdown">
            <i class="fas fa-user-circle" style="font-size:18px;"></i>
            <?= htmlspecialchars($req['first_name'] . ' ' . $req['last_name']) ?>
            <i class="fas fa-caret-down"></i>
        </button>
        <ul class="dropdown-menu dropdown-menu-end" style="font-size:13px;">
            <li><a class="dropdown-item" href="index.php"><i class="fas fa-user me-2"></i>My Profile</a></li>
            <li><a class="dropdown-item" href="requests.php"><i class="fas fa-list me-2"></i>My Requests</a></li>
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
        <li class="nav-item"><a class="nav-link" href="feedback.php"><i class="fas fa-star"></i> Feedback</a></li>
        <li class="nav-item"><a class="nav-link" href="account_settings.php"><i class="fas fa-cog"></i> Account Settings</a></li>
    </ul>
</div>
<?php endif; ?>

<div class="page-wrapper"<?= $embedMode ? ' style="margin:0.75rem auto;"' : '' ?>>

    <div class="action-bar">
        <div class="info">
            Request Form &mdash; <strong><?= htmlspecialchars($req['control_number']) ?></strong>
            <span style="margin-left:12px; font-size:12px; color:#888;">Filed: <?= $date_filed ?></span>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
            <?php if (!$embedMode): ?>
            <a href="requests.php" class="btn-action btn-back">
                <i class="fas fa-arrow-left"></i> Back
            </a>
            <?php endif; ?>
            <button onclick="window.print()" class="btn-action btn-print">
                <i class="fas fa-print"></i> Print
            </button>
            <a href="request_form.php?id=<?= $request_id ?>&pdf=1" class="btn-action btn-pdf">
                <i class="fas fa-file-pdf"></i> Download PDF
            </a>
        </div>
    </div>

    <!-- ══════════════════════════════════════
         REQUEST FORM CARD
    ══════════════════════════════════════ -->
    <div class="rf-card">

        <?php if (file_exists($header_path)): ?>
        <img src="<?= htmlspecialchars($header_path) ?>" alt="PUP Letterhead" class="rf-hdr">
        <?php endif; ?>

        <div class="rf-inner">

            <!-- Title: "REGISTRAR'S OFFICE" / "REQUEST FORM" (two lines, centered) -->
            <div class="rf-title">
                <span class="t1">Registrar's Office</span>
                <span class="t2">Request Form</span>
            </div>

            <!-- Date (left) | Control No (right) — no Total at top -->
            <div class="rf-datecn">
                <div>Date: <span class="rf-fld" style="min-width:140px;"><?= $date_filed ?></span></div>
                <div style="text-align:right;">
                    Control No.: <span class="rf-cn"><?= htmlspecialchars($req['control_number']) ?></span>
                </div>
            </div>

            <!-- PERSONAL INFORMATION -->
            <span class="rf-sec">Personal Information</span>

            <!-- Name: 3 columns (Last | First | Middle) with labels below each underline -->
            <table style="width:100%; border-collapse:collapse; margin-bottom:4px;">
                <tr>
                    <td style="width:5%; font-size:11px; vertical-align:bottom; padding-right:3px; white-space:nowrap;">Name:</td>
                    <td style="width:30%; vertical-align:bottom; padding:0 3px;">
                        <div class="rf-fld-block"><?= htmlspecialchars(strtoupper($req['last_name'])) ?><?= (!empty($req['suffix']) && strtoupper($req['suffix']) !== 'NONE') ? ', '.strtoupper($req['suffix']) : '' ?></div>
                        <span class="rf-lbl">Last Name</span>
                    </td>
                    <td style="width:30%; vertical-align:bottom; padding:0 3px;">
                        <div class="rf-fld-block"><?= htmlspecialchars(strtoupper($req['first_name'])) ?></div>
                        <span class="rf-lbl">First Name</span>
                    </td>
                    <td style="width:30%; vertical-align:bottom; padding:0 3px;">
                        <div class="rf-fld-block"><?= htmlspecialchars(strtoupper($req['middle_name'] ?? '')) ?></div>
                        <span class="rf-lbl">Middle Name</span>
                    </td>
                </tr>
            </table>

            <!-- Student No + Program -->
            <table class="rf-pi" style="margin-bottom:3px;">
                <tr>
                    <td style="width:50%;">Student no.: <span class="rf-fld" style="min-width:120px;"><?= htmlspecialchars($req['student_number'] ?? '') ?></span></td>
                    <td style="width:50%;">Program: <span class="rf-fld" style="min-width:110px; font-size:11px;"><?= htmlspecialchars($req['course'] ?? '') ?></span></td>
                </tr>
            </table>

            <!-- Date of Graduation — full width -->
            <div style="font-size:11.5px; margin-bottom:3px;">
                Date of Graduation: <span class="rf-fld" style="min-width:200px;"><?= htmlspecialchars($req['date_of_graduation'] ?? '') ?></span>
            </div>

            <!-- Contact No — full width -->
            <div style="font-size:11.5px; margin-bottom:3px;">
                Contact No.: <span class="rf-fld" style="min-width:220px;"><?= htmlspecialchars($req['mobile_number'] ?? '') ?></span>
            </div>

            <!-- Email — full width -->
            <div style="font-size:11.5px; margin-bottom:8px;">
                Email address: <span class="rf-fld" style="min-width:220px;"><?= htmlspecialchars($req['email'] ?? '') ?></span>
            </div>

            <!-- REQUEST -->
            <span class="rf-sec">Request <small style="font-size:10px; font-weight:400;">(Check from the list below):</small></span>

            <?php if (!empty($req['school_year']) || !empty($req['term'])): ?>
            <div style="font-size:11px; margin-bottom:4px;">
                Term requested: <strong>A.Y. <?= htmlspecialchars($req['school_year'] ?? '') ?>,
                <?= htmlspecialchars($req['term'] ?? '') ?></strong>
            </div>
            <?php endif; ?>

            <!-- Document checklist — 2 columns -->
            <div class="rf-grid">
                <?php foreach ($items as $item):
                    $torLabel = !empty($item['tor_copy']) ? ' (' . htmlspecialchars($item['tor_copy']) . ')' : '';
                ?>
                <div class="rf-crow">
                    <span class="rf-chk"></span>
                    <span>
                        <?= htmlspecialchars($item['document_name']) ?><?= $torLabel ?>
                        <?php if ($item['quantity'] > 1): ?>
                            <span style="font-size:10px; color:#555;"> &times;<?= (int)$item['quantity'] ?></span>
                        <?php endif; ?>
                    </span>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- PURPOSE — full-width underline -->
            <div class="rf-purp">
                PURPOSE: <span class="rf-purv" style="min-width:300px;"><?= htmlspecialchars($req['purpose'] ?? '') ?></span>
            </div>

            <!-- TOTAL AMOUNT — after purpose -->
            <div class="rf-tot">TOTAL AMOUNT: &#8369; <?= number_format((float)$req['total_amount'], 2) ?></div>

            <!-- DATA PRIVACY NOTICE -->
            <div class="rf-priv">
                <strong>Data Privacy Notice</strong>
                <?= htmlspecialchars($privacy_notice) ?>
            </div>

            <!-- SIGNATURE — space above, centered line + label -->
            <div class="rf-sig-area">
                <div class="rf-sig-line"></div>
                <span class="rf-sig-lbl">(Signature over Printed Name)</span>
            </div>

            <!-- DASHED SEPARATOR (matches original) -->
            <div class="rf-dash-sep"></div>

            <!-- FOR THE REGISTRAR -->
            <div class="rf-regt">
                <div>
                    <span class="rlbl">(For the Registrar)</span>
                    RECEIVED: <span class="rf-regln"></span>
                </div>
                <div>OR No.: <span class="rf-regln"></span></div>
            </div>

            <div class="rf-gen">Generated on <?= $generated ?> via PUP e-DocuServe</div>

        </div><!-- /rf-inner -->

        <?php if (file_exists($footer_path)): ?>
        <img src="<?= htmlspecialchars($footer_path) ?>" alt="PUP Footer" class="rf-ftr">
        <?php endif; ?>

    </div><!-- /rf-card -->

</div><!-- /page-wrapper -->

<div class="footer-pup">
    &copy; <?= date('Y') ?> Polytechnic University of the Philippines &ndash; Biñan Campus |
    <a href="https://www.pup.edu.ph/terms/" target="_blank" rel="noopener noreferrer">Terms of Use</a> |
    <a href="https://www.pup.edu.ph/privacy/" target="_blank" rel="noopener noreferrer">Privacy Statement</a>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
