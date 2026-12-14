<?php
session_start();
require_once '../config/db.php';
require_once "../includes/session_timeout.php";
require_once 'csrf.php';

require_once __DIR__ . '/../includes/auth_guard.php';
requireStaffRole(['superadmin']);

$admin_name = $_SESSION['admin_name'];
$success = '';
$error = '';

// Load PhpSpreadsheet if available (needed for Excel export)
if (file_exists('../vendor/autoload.php')) {
    require_once '../vendor/autoload.php';
}

function handleTemplateUpload($pdo, $fileInputName, $settingKey, $filePrefix, $admin_name, &$success, &$error) {
    if (!isset($_FILES[$fileInputName]) || $_FILES[$fileInputName]['error'] !== UPLOAD_ERR_OK) {
        return;
    }
    $file = $_FILES[$fileInputName];

    // Verify real file content, not just extension
    $allowedTypes = [
        'png'  => ['image/png'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
    ];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $fileSize = $file['size'];

    $finfo    = new finfo(FILEINFO_MIME_TYPE);
    $realMime = $finfo->file($file['tmp_name']);

    if (!isset($allowedTypes[$ext])) {
        $error = "Only PNG or JPG images are allowed for the export template.";
        return;
    }
    if (!in_array($realMime, $allowedTypes[$ext])) {
        $error = "The uploaded file's content doesn't match a valid $ext file.";
        return;
    }
    if ($fileSize > 5 * 1024 * 1024) {
        $error = "Template file must be less than 5MB.";
        return;
    }

    // Upload to Cloudinary
    require_once '../includes/cloudinary.php';
    $cloudinary = getCloudinary();

    if ($cloudinary !== null) {
        try {
            $publicId     = $filePrefix . '_template';
            $uploadResult = $cloudinary->uploadApi()->upload($file['tmp_name'], [
                'folder'          => 'edocuserve/templates',
                'type'            => 'upload',
                'public_id'       => $publicId,
                'resource_type'   => 'image',
                'overwrite'       => true,
                'allowed_formats' => ['png', 'jpg', 'jpeg'],
            ]);
            $savedValue = $uploadResult['secure_url'];
        } catch (\Exception $e) {
            $error = "Failed to upload template. Please try again.";
            return;
        }
    } else {
        // Fallback: local save (dev only)
        $uploadDir  = '../assets/uploads/';
        $fileName   = $filePrefix . '_' . time() . '.' . $ext;
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        if (!move_uploaded_file($file['tmp_name'], $uploadDir . $fileName)) {
            $error = "Failed to upload template file.";
            return;
        }
        $savedValue = $fileName;
    }

    // Upsert setting
    $exists = $pdo->prepare("SELECT COUNT(*) FROM system_settings WHERE setting_key = ?");
    $exists->execute([$settingKey]);
    if ($exists->fetchColumn() > 0) {
        $pdo->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = ?")
            ->execute([$savedValue, $settingKey]);
    } else {
        $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?)")
            ->execute([$settingKey, $savedValue]);
    }

    $success = "Export template uploaded successfully.";
    $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role) VALUES (?, ?, ?, ?)")
        ->execute(["Uploaded PDF export template ($ext)", $admin_name, $_SESSION['admin_id'], $_SESSION['admin_role']]);
}

// Scale image to fit box, preserve aspect ratio
function fitImageBox($imagePath, $maxWidth, $maxHeight) {
    $imgSize = @getimagesize($imagePath);
    if ($imgSize && $imgSize[0] > 0) {
        $aspectRatio = $imgSize[1] / $imgSize[0];
        $w = $maxWidth;
        $h = $w * $aspectRatio;
        if ($h > $maxHeight) {
            $h = $maxHeight;
            $w = $h / $aspectRatio;
        }
    } else {
        $w = $maxWidth;
        $h = $maxHeight;
    }
    return [$w, $h];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    handleTemplateUpload($pdo, 'pdf_header_template', 'pdf_header_image', 'pdf_header', $admin_name, $success, $error);
    handleTemplateUpload($pdo, 'pdf_footer_template', 'pdf_footer_image', 'pdf_footer', $admin_name, $success, $error);
}

$settingsStmt = $pdo->query("SELECT * FROM system_settings");
$settings = [];
foreach ($settingsStmt->fetchAll() as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

if (isset($_GET['export']) && $_GET['format'] === 'pdf') {
    if (!file_exists('../includes/tcpdf/tcpdf.php')) {
        die('<h2>TCPDF Library Not Installed</h2>
             <p>To enable PDF export, please download TCPDF from <a href="https://github.com/tecnickcom/TCPDF/releases">GitHub</a> 
             and extract it to: <code>c:\wamp64\www\edocuserve\includes\tcpdf\</code></p>
             <p>See <code>c:\wamp64\www\edocuserve\includes\tcpdf\README_TCPDF.txt</code> for detailed instructions.</p>
             <p><a href="export.php">Back to Export Page</a></p>');
    }
    
    require_once '../includes/tcpdf/tcpdf.php';

    // Suppress error output (would corrupt binary PDF stream)
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);

    // Header/footer repeat on every page via TCPDF callbacks
    class PUPReportPDF extends TCPDF {
        public $headerImagePath = '';
        public $headerImgW = 0;
        public $headerImgH = 0;
        public $footerImagePath = '';
        public $footerImgW = 0;
        public $footerImgH = 0;
        public $usableWidth = 267;
        public $reportTitle = '';
        public $reportDateRange = '';
        public $reportGeneratedOn = '';

        public function Header() {
            $y = 10;

            if ($this->headerImagePath && file_exists($this->headerImagePath)) {
                $x = 15 + ($this->usableWidth - $this->headerImgW) / 2; // center if narrower than full width
                $this->Image($this->headerImagePath, $x, $y, $this->headerImgW, $this->headerImgH);
                $y += $this->headerImgH + 6;
            } else {
                $this->SetXY(15, $y);
                $this->SetFont('helvetica', 'B', 16);
                $this->SetTextColor(109, 26, 26); // PUP Maroon
                $this->Cell(0, 10, 'Polytechnic University of the Philippines', 0, 1, 'C');
                $this->SetX(15);
                $this->SetFont('helvetica', '', 12);
                $this->SetTextColor(0, 0, 0);
                $this->Cell(0, 6, 'Biñan Campus - e-DocuServe', 0, 1, 'C');
                $y = $this->GetY() + 4;
            }

            // Same header content on every page (top margin reserves the space)
            $this->SetXY(15, $y);
            $this->SetFont('helvetica', 'B', 14);
            $this->SetTextColor(0, 0, 0);
            $this->Cell(0, 8, $this->reportTitle, 0, 1, 'C');
            $this->SetX(15);
            $this->SetFont('helvetica', '', 10);
            $this->Cell(0, 6, $this->reportDateRange, 0, 1, 'C');
            $this->SetX(15);
            $this->Cell(0, 6, $this->reportGeneratedOn, 0, 1, 'C');
        }

        public function Footer() {
            if ($this->footerImagePath && file_exists($this->footerImagePath)) {
                $pageW = $this->getPageWidth();
                $x = ($pageW - $this->footerImgW) / 2;
                $imgY = $this->getPageHeight() - $this->footerImgH - 8;
                // Page X / Y line above the footer image
                $this->SetXY(15, $imgY - 6);
                $this->SetFont('helvetica', '', 8);
                $this->SetTextColor(128, 128, 128);
                $this->Cell(0, 5, 'Page ' . $this->getAliasNumPage() . ' / ' . $this->getAliasNbPages(), 0, 0, 'C');
                $this->Image($this->footerImagePath, $x, $imgY, $this->footerImgW, $this->footerImgH);
            } else {
                // Page X / Y line above the text footer
                $this->SetXY(15, -20);
                $this->SetFont('helvetica', '', 8);
                $this->SetTextColor(128, 128, 128);
                $this->Cell(0, 5, 'Page ' . $this->getAliasNumPage() . ' / ' . $this->getAliasNbPages(), 0, 1, 'C');
                $this->SetX(15);
                $this->SetFont('helvetica', 'I', 8);
                $this->Cell(0, 10, 'Generated by PUP e-DocuServe | (c) ' . date('Y') . ' Polytechnic University of the Philippines', 0, 0, 'C');
            }
        }
    }

    $type        = $_GET['export'];
    $date_from   = $_GET['date_from'] ?? '2000-01-01';
    $date_to     = $_GET['date_to']   ?? date('Y-m-d');
    $orientation = (isset($_GET['orientation']) && $_GET['orientation'] === 'P') ? 'P' : 'L';

    // Paper size (PH bond paper naming: Short=Letter, Long=Folio)
    $paperSizeParam = strtoupper($_GET['paper_size'] ?? 'LETTER');
    $paperSize = ($paperSizeParam === 'FOLIO') ? 'FOLIO' : 'LETTER';

    $headerFile    = $settings['pdf_header_image'] ?? '';
    $headerExt     = $headerFile ? strtolower(pathinfo(parse_url($headerFile, PHP_URL_PATH), PATHINFO_EXTENSION)) : '';
    $headerIsImage = in_array($headerExt, ['png', 'jpg', 'jpeg']);
    // If Cloudinary URL, download to temp file for TCPDF
    if ($headerIsImage && str_starts_with($headerFile, 'https://')) {
        $headerTmp = sys_get_temp_dir() . '/pdf_header_' . time() . '.' . $headerExt;
        @file_put_contents($headerTmp, @file_get_contents($headerFile));
        $headerPath = file_exists($headerTmp) ? $headerTmp : '';
    } else {
        $headerPath = $headerFile ? '../assets/uploads/' . $headerFile : '';
    }

    $footerFile    = $settings['pdf_footer_image'] ?? '';
    $footerExt     = $footerFile ? strtolower(pathinfo(parse_url($footerFile, PHP_URL_PATH), PATHINFO_EXTENSION)) : '';
    $footerIsImage = in_array($footerExt, ['png', 'jpg', 'jpeg']);
    if ($footerIsImage && str_starts_with($footerFile, 'https://')) {
        $footerTmp = sys_get_temp_dir() . '/pdf_footer_' . time() . '.' . $footerExt;
        @file_put_contents($footerTmp, @file_get_contents($footerFile));
        $footerPath = file_exists($footerTmp) ? $footerTmp : '';
    } else {
        $footerPath = $footerFile ? '../assets/uploads/' . $footerFile : '';
    }

    $pdf = new PUPReportPDF($orientation, 'mm', $paperSize, true, 'UTF-8', false);
    $pdf->SetCreator('PUP e-DocuServe');
    $pdf->SetAuthor('Polytechnic University of the Philippines - Biñan Campus');
    $pdf->SetTitle(ucfirst($type) . ' Report');

    $usableWidth = $pdf->getPageWidth() - 30; // 15mm margin each side
    $pdf->usableWidth = $usableWidth;
    $pdf->reportTitle = ucfirst($type) . ' Report';
    $pdf->reportDateRange = 'Date Range: ' . date('F j, Y', strtotime($date_from)) . ' to ' . date('F j, Y', strtotime($date_to));
    $pdf->reportGeneratedOn = 'Generated on: ' . date('F j, Y h:i A') . ' by ' . $admin_name;

    // Margins (top margin = header height, see Header() above)
    $pdf->SetHeaderMargin(5);
    $pdf->SetFooterMargin(15);

    $pdf->setPrintHeader(true);
    $pdf->setPrintFooter(true);

    $headerContentHeight = 10; // starting offset from page top
    if ($headerIsImage && file_exists($headerPath)) {
        [$hw, $hh] = fitImageBox($headerPath, $usableWidth, 30);
        $pdf->headerImagePath = $headerPath;
        $pdf->headerImgW = $hw;
        $pdf->headerImgH = $hh;
        $headerContentHeight += $hh + 6;
    } else {
        $headerContentHeight += 10 + 6 + 4; // two text lines + gap
    }
    $headerContentHeight += 8 + 6 + 6 + 6; // title + date range + generated-on + trailing gap

    $pdf->SetMargins(15, $headerContentHeight, 15);

    // Only PNG/JPG footers render live
    if ($footerIsImage && file_exists($footerPath)) {
        [$fw, $fh] = fitImageBox($footerPath, $usableWidth, 20); // footer capped shorter than header
        $pdf->footerImagePath = $footerPath;
        $pdf->footerImgW = $fw;
        $pdf->footerImgH = $fh;
        // Reserve bottom space for footer
        $pdf->SetAutoPageBreak(true, $fh + 14);
    } else {
        $pdf->SetAutoPageBreak(true, 20);
    }

    $pdf->AddPage(); // Header() fires automatically here, and again on every page break

    // Smaller font/padding for portrait (less width)
    $tableFontSize = ($orientation === 'P') ? 7 : 9;
    $tableCellPad  = ($orientation === 'P') ? 2 : 4;

    if ($type === 'analytics') {
        $date_from = $_GET['date_from'] ?? date('Y-m-01');
        $date_to   = $_GET['date_to']   ?? date('Y-m-d');

        // Summary counts (all-time totals)
        $total_req    = (int)$pdo->query("SELECT COUNT(*) FROM requests")->fetchColumn();
        $pend_count   = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status = 'Submitted'")->fetchColumn();
        $proc_count   = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status = 'Being Processed'")->fetchColumn();
        $ready_count  = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status = 'Ready for Pickup'")->fetchColumn();
        $claimed_cnt  = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status = 'Claimed'")->fetchColumn();
        $pay_sub      = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE payment_status = 'Payment Submitted'")->fetchColumn();
        $reg_students = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
        $overdue_cnt  = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status IN ('Submitted','Being Processed') AND tentative_release_date IS NOT NULL AND tentative_release_date < CURDATE()")->fetchColumn();

        // Analytics queries filtered by date range
        $st = $pdo->prepare("SELECT request_status, COUNT(*) as count FROM requests WHERE DATE(date_filed) BETWEEN ? AND ? GROUP BY request_status ORDER BY count DESC");
        $st->execute([$date_from, $date_to]);
        $an_by_status = $st->fetchAll();

        $td = $pdo->prepare("SELECT d.document_name, COUNT(ri.id) as count FROM request_items ri JOIN documents d ON ri.document_id = d.id JOIN requests r ON ri.request_id = r.id WHERE DATE(r.date_filed) BETWEEN ? AND ? GROUP BY d.document_name ORDER BY count DESC LIMIT 10");
        $td->execute([$date_from, $date_to]);
        $an_top_docs = $td->fetchAll();

        $pm = $pdo->prepare("SELECT payment_method, COUNT(*) as count FROM requests WHERE DATE(date_filed) BETWEEN ? AND ? AND payment_method IS NOT NULL GROUP BY payment_method ORDER BY count DESC");
        $pm->execute([$date_from, $date_to]);
        $an_by_payment = $pm->fetchAll();

        $pu = $pdo->prepare("SELECT purpose, COUNT(*) as count FROM requests WHERE DATE(date_filed) BETWEEN ? AND ? AND purpose IS NOT NULL AND purpose != '' GROUP BY purpose ORDER BY count DESC LIMIT 10");
        $pu->execute([$date_from, $date_to]);
        $an_by_purpose = $pu->fetchAll();

        // Override PDF report title/date range for analytics
        $pdf->reportTitle       = 'Analytics Report';
        $pdf->reportDateRange   = 'Date Range: ' . date('F j, Y', strtotime($date_from)) . ' to ' . date('F j, Y', strtotime($date_to));
        $pdf->reportGeneratedOn = 'Generated on: ' . date('F j, Y h:i A') . ' by ' . $admin_name;

        $cp  = $tableCellPad;
        $fs  = $tableFontSize;
        $mar = '#6D1A1A';
        $wht = '#ffffff';

        $html = '';

        // Section 1 — Summary
        $summary_rows = [
            ['Total Requests',       $total_req],
            ['Pending (Submitted)',  $pend_count],
            ['Being Processed',      $proc_count],
            ['Ready for Pickup',     $ready_count],
            ['Claimed',              $claimed_cnt],
            ['Payment Submitted',    $pay_sub],
            ['Registered Students',  $reg_students],
            ['Overdue',              $overdue_cnt],
        ];
        $html .= '<table border="1" cellpadding="' . $cp . '" cellspacing="0" style="font-size:' . $fs . 'px; width:100%;">';
        $html .= '<thead><tr style="background-color:' . $mar . '; color:' . $wht . '; font-weight:bold;"><th width="70%">Section 1 — Summary</th><th width="30%" style="text-align:right;">Count</th></tr></thead><tbody>';
        foreach ($summary_rows as $i => $r) {
            $bg = ($i % 2 === 0) ? '#ffffff' : '#F9F9F9';
            $html .= '<tr nobr="true" style="background-color:' . $bg . ';">';
            $html .= '<td width="70%" style="word-wrap:break-word;">' . htmlspecialchars($r[0]) . '</td>';
            $html .= '<td width="30%" style="text-align:right;">' . (int)$r[1] . '</td>';
            $html .= '</tr>';
        }
        $html .= '</tbody></table><br>';

        // Section 2 — Requests by Status
        $html .= '<table border="1" cellpadding="' . $cp . '" cellspacing="0" style="font-size:' . $fs . 'px; width:100%;">';
        $html .= '<thead><tr style="background-color:' . $mar . '; color:' . $wht . '; font-weight:bold;"><th width="70%">Section 2 — Requests by Status</th><th width="30%" style="text-align:right;">Count</th></tr></thead><tbody>';
        if (empty($an_by_status)) {
            $html .= '<tr><td colspan="2" style="text-align:center; color:#888;">No data for the selected date range.</td></tr>';
        } else {
            foreach ($an_by_status as $i => $row) {
                $bg = ($i % 2 === 0) ? '#ffffff' : '#F9F9F9';
                $html .= '<tr nobr="true" style="background-color:' . $bg . ';">';
                $html .= '<td width="70%" style="word-wrap:break-word;">' . htmlspecialchars($row['request_status']) . '</td>';
                $html .= '<td width="30%" style="text-align:right;">' . (int)$row['count'] . '</td>';
                $html .= '</tr>';
            }
        }
        $html .= '</tbody></table><br>';

        // Section 3 — Top Requested Documents
        $html .= '<table border="1" cellpadding="' . $cp . '" cellspacing="0" style="font-size:' . $fs . 'px; width:100%;">';
        $html .= '<thead><tr style="background-color:' . $mar . '; color:' . $wht . '; font-weight:bold;"><th width="70%">Section 3 — Top Requested Documents (Top 10)</th><th width="30%" style="text-align:right;">Requests</th></tr></thead><tbody>';
        if (empty($an_top_docs)) {
            $html .= '<tr><td colspan="2" style="text-align:center; color:#888;">No data for the selected date range.</td></tr>';
        } else {
            foreach ($an_top_docs as $i => $row) {
                $bg = ($i % 2 === 0) ? '#ffffff' : '#F9F9F9';
                $html .= '<tr nobr="true" style="background-color:' . $bg . ';">';
                $html .= '<td width="70%" style="word-wrap:break-word;">' . htmlspecialchars($row['document_name']) . '</td>';
                $html .= '<td width="30%" style="text-align:right;">' . (int)$row['count'] . '</td>';
                $html .= '</tr>';
            }
        }
        $html .= '</tbody></table><br>';

        // Section 4 — Requests by Payment Method
        $html .= '<table border="1" cellpadding="' . $cp . '" cellspacing="0" style="font-size:' . $fs . 'px; width:100%;">';
        $html .= '<thead><tr style="background-color:' . $mar . '; color:' . $wht . '; font-weight:bold;"><th width="70%">Section 4 — Requests by Payment Method</th><th width="30%" style="text-align:right;">Count</th></tr></thead><tbody>';
        if (empty($an_by_payment)) {
            $html .= '<tr><td colspan="2" style="text-align:center; color:#888;">No data for the selected date range.</td></tr>';
        } else {
            foreach ($an_by_payment as $i => $row) {
                $bg = ($i % 2 === 0) ? '#ffffff' : '#F9F9F9';
                $html .= '<tr nobr="true" style="background-color:' . $bg . ';">';
                $html .= '<td width="70%" style="word-wrap:break-word;">' . htmlspecialchars($row['payment_method'] ?? 'Unknown') . '</td>';
                $html .= '<td width="30%" style="text-align:right;">' . (int)$row['count'] . '</td>';
                $html .= '</tr>';
            }
        }
        $html .= '</tbody></table><br>';

        // Section 5 — Requests by Purpose
        $html .= '<table border="1" cellpadding="' . $cp . '" cellspacing="0" style="font-size:' . $fs . 'px; width:100%;">';
        $html .= '<thead><tr style="background-color:' . $mar . '; color:' . $wht . '; font-weight:bold;"><th width="70%">Section 5 — Requests by Purpose (Top 10)</th><th width="30%" style="text-align:right;">Count</th></tr></thead><tbody>';
        if (empty($an_by_purpose)) {
            $html .= '<tr><td colspan="2" style="text-align:center; color:#888;">No data for the selected date range.</td></tr>';
        } else {
            foreach ($an_by_purpose as $i => $row) {
                $bg = ($i % 2 === 0) ? '#ffffff' : '#F9F9F9';
                $html .= '<tr nobr="true" style="background-color:' . $bg . ';">';
                $html .= '<td width="70%" style="word-wrap:break-word;">' . htmlspecialchars($row['purpose'] ?? 'Not specified') . '</td>';
                $html .= '<td width="30%" style="text-align:right;">' . (int)$row['count'] . '</td>';
                $html .= '</tr>';
            }
        }
        $html .= '</tbody></table>';

        $pdf->writeHTML($html, true, false, true, false, '');

        $filename = 'Analytics_Report_' . date('Ymd') . '.pdf';
        $pdf->Output($filename, 'D');

        if (!empty($headerTmp) && file_exists($headerTmp)) @unlink($headerTmp);
        if (!empty($footerTmp) && file_exists($footerTmp)) @unlink($footerTmp);

        $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role) VALUES (?, ?, ?, ?)")
            ->execute(["Exported Analytics Report (PDF)", $admin_name, $_SESSION['admin_id'], $_SESSION['admin_role']]);
        exit();
    }

    if ($type === 'requests') {
        $rows = $pdo->prepare("
            SELECT r.control_number, CONCAT(u.last_name,', ',u.first_name) as name,
                   u.course,
                   GROUP_CONCAT(d.document_name SEPARATOR ', ') as documents,
                   r.purpose, r.payment_status, r.request_status,
                   DATE_FORMAT(r.date_filed, '%M %e, %Y %h:%i %p') as date_time_filed
            FROM requests r
            LEFT JOIN users u ON r.user_id = u.id
            LEFT JOIN request_items ri ON r.id = ri.request_id
            LEFT JOIN documents d ON ri.document_id = d.id
            WHERE DATE(r.date_filed) BETWEEN ? AND ?
            GROUP BY r.id
            ORDER BY r.date_filed DESC
        ");
        $rows->execute([$date_from, $date_to]);
        $data = $rows->fetchAll();

        // Total record count
        $pdf->SetFont('helvetica', '', 9);
        $pdf->SetTextColor(100, 100, 100);
        $pdf->Cell(0, 6, 'Total records: ' . count($data), 0, 1, 'L');
        $pdf->SetTextColor(0, 0, 0);

        // Usable page height for nobr decision
        $usablePageH = $pdf->getPageHeight() - $headerContentHeight - $pdf->getFooterMargin() - 10;
        // Documents column (index 3) is the longest; column width ~22% of usableWidth
        $docsColW    = $usableWidth * 0.22;
        $charsPerLine = max(1, (int)floor($docsColW / ($tableFontSize * 0.35)));

        $html = '<table border="1" cellpadding="' . $tableCellPad . '" cellspacing="0" style="font-size:' . $tableFontSize . 'px; width:100%;">
                  <thead><tr style="background-color:#6D1A1A; color:#ffffff; font-weight:bold;">
                    <th width="7%" style="width:7%;">Control #</th>
                    <th width="15%" style="width:15%;">Student</th>
                    <th width="8%" style="width:8%;">Course</th>
                    <th width="22%" style="width:22%;">Documents</th>
                    <th width="12%" style="width:12%;">Purpose</th>
                    <th width="10%" style="width:10%;">Payment</th>
                    <th width="10%" style="width:10%;">Status</th>
                    <th width="16%" style="width:16%;">Date &amp; Time</th>
                  </tr></thead><tbody>';
        foreach ($data as $i => $row) {
            $docsText   = $row['documents'] ?? '';
            $lines      = (int)ceil(strlen($docsText) / $charsPerLine);
            $estH       = $lines * ($tableFontSize * 0.5) + $tableCellPad * 2;
            $useNobr    = ($estH < $usablePageH * 0.85) ? ' nobr="true"' : '';
            $bg         = ($i % 2 === 0) ? '#ffffff' : '#F9F9F9';
            $html .= '<tr' . $useNobr . ' style="background-color:' . $bg . ';">';
            $html .= '<td width="7%" style="word-wrap:break-word;">'  . htmlspecialchars($row['control_number']) . '</td>';
            $html .= '<td width="15%" style="word-wrap:break-word;">' . htmlspecialchars($row['name'] ?? 'Unknown Student') . '</td>';
            $html .= '<td width="8%" style="word-wrap:break-word;">'  . htmlspecialchars($row['course'] ?? 'N/A') . '</td>';
            $html .= '<td width="22%" style="word-wrap:break-word;">' . htmlspecialchars($docsText !== '' ? $docsText : 'N/A') . '</td>';
            $html .= '<td width="12%" style="word-wrap:break-word;">' . htmlspecialchars($row['purpose'] ?? 'N/A') . '</td>';
            $html .= '<td width="10%">'                               . htmlspecialchars($row['payment_status'] ?? 'N/A') . '</td>';
            $html .= '<td width="10%">'                               . htmlspecialchars($row['request_status'] ?? 'N/A') . '</td>';
            $html .= '<td width="16%">'                               . htmlspecialchars($row['date_time_filed'] ?? 'N/A') . '</td>';
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';
        $pdf->writeHTML($html, true, false, true, false, '');
    }

    if ($type === 'students') {
        $rows = $pdo->query("
            SELECT student_number,
                   CONCAT(last_name, ', ', first_name,
                     CASE WHEN middle_name IS NOT NULL
                               AND TRIM(middle_name) != ''
                               AND LOWER(TRIM(middle_name)) NOT IN ('n/a','n.a','na')
                          THEN CONCAT(' ', middle_name)
                          ELSE ''
                     END
                   ) as name,
                   email, mobile_number, course, program_status, year_admitted,
                   date_of_graduation,
                   DATE_FORMAT(created_at, '%M %e, %Y %h:%i %p') as registered_date
            FROM users ORDER BY last_name
        ");
        $data = $rows->fetchAll();

        // Total record count
        $pdf->SetFont('helvetica', '', 9);
        $pdf->SetTextColor(100, 100, 100);
        $pdf->Cell(0, 6, 'Total records: ' . count($data), 0, 1, 'L');
        $pdf->SetTextColor(0, 0, 0);

        // Usable page height for nobr decision
        $usablePageH  = $pdf->getPageHeight() - $headerContentHeight - $pdf->getFooterMargin() - 10;
        // Name column (~16%) and course column (~11%) are the widest text columns; check name
        $nameColW     = $usableWidth * 0.16;
        $charsPerLine = max(1, (int)floor($nameColW / ($tableFontSize * 0.35)));

        $html = '<table border="1" cellpadding="' . $tableCellPad . '" cellspacing="0" style="font-size:' . $tableFontSize . 'px; width:100%;">
                  <thead><tr style="background-color:#6D1A1A; color:#ffffff; font-weight:bold;">
                    <th width="12%" style="width:12%;">Student #</th>
                    <th width="16%" style="width:16%;">Name</th>
                    <th width="16%" style="width:16%;">Email</th>
                    <th width="9%"  style="width:9%;">Mobile</th>
                    <th width="11%" style="width:11%;">Course</th>
                    <th width="8%"  style="width:8%;">Status</th>
                    <th width="6%"  style="width:6%;">Admitted</th>
                    <th width="6%"  style="width:6%;">Graduated</th>
                    <th width="10%" style="width:10%;">Registered</th>
                  </tr></thead><tbody>';
        foreach ($data as $i => $row) {
            $nameText   = $row['name'] ?? '';
            $courseText = $row['course'] ?? '';
            $longest    = strlen($nameText) >= strlen($courseText) ? $nameText : $courseText;
            $lines      = (int)ceil(strlen($longest) / $charsPerLine);
            $estH       = $lines * ($tableFontSize * 0.5) + $tableCellPad * 2;
            $useNobr    = ($estH < $usablePageH * 0.85) ? ' nobr="true"' : '';
            $bg         = ($i % 2 === 0) ? '#ffffff' : '#F9F9F9';
            $html .= '<tr' . $useNobr . ' style="background-color:' . $bg . ';">';
            $html .= '<td width="12%" style="word-wrap:break-word;">' . htmlspecialchars($row['student_number'] ?? 'N/A') . '</td>';
            $html .= '<td width="16%" style="word-wrap:break-word;">' . htmlspecialchars($nameText !== '' ? $nameText : 'N/A') . '</td>';
            $html .= '<td width="16%" style="word-wrap:break-word;">' . htmlspecialchars($row['email'] ?? 'N/A') . '</td>';
            $html .= '<td width="9%">'                                 . htmlspecialchars($row['mobile_number'] ?? 'N/A') . '</td>';
            $html .= '<td width="11%" style="word-wrap:break-word;">' . htmlspecialchars($courseText !== '' ? $courseText : 'N/A') . '</td>';
            $html .= '<td width="8%">'                                 . htmlspecialchars($row['program_status'] ?? 'N/A') . '</td>';
            $html .= '<td width="6%">'                                 . htmlspecialchars($row['year_admitted'] ?? 'N/A') . '</td>';
            $html .= '<td width="6%">'                                 . htmlspecialchars($row['date_of_graduation'] ?? '—') . '</td>';
            $html .= '<td width="10%">'                                . htmlspecialchars($row['registered_date'] ?? 'N/A') . '</td>';
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';
        $pdf->writeHTML($html, true, false, true, false, '');
    }

    // Footer drawn automatically via Footer() override
    $pdf->Output(ucfirst($type) . '_Report_' . date('Ymd_His') . '.pdf', 'D');

    // Clean up temp image files downloaded from Cloudinary
    if (!empty($headerTmp) && file_exists($headerTmp)) @unlink($headerTmp);
    if (!empty($footerTmp) && file_exists($footerTmp)) @unlink($footerTmp);

    $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role) VALUES (?, ?, ?, ?)")
        ->execute(["Exported $type data (PDF)", $admin_name, $_SESSION['admin_id'], $_SESSION['admin_role']]);
    exit();
}

if (isset($_GET['export']) && $_GET['format'] === 'excel') {
    if (!class_exists('PhpOffice\\PhpSpreadsheet\\Spreadsheet')) {
        die('<h2 style="font-family:sans-serif;">PhpSpreadsheet Not Installed</h2>
             <p style="font-family:sans-serif;">Run <code>composer require phpoffice/phpspreadsheet</code> in the project root, then redeploy.</p>
             <p><a href="export.php">← Back to Export</a></p>');
    }

    $type      = $_GET['export'];
    $date_from = $_GET['date_from'] ?? '2000-01-01';
    $date_to   = $_GET['date_to']   ?? date('Y-m-d');

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet       = $spreadsheet->getActiveSheet();

    if ($type === 'requests') {
        $headers = ['Control Number','Student Name','Course','Documents','Purpose','Payment Status','Request Status','Date Filed','Time Filed','Tentative Release'];
        foreach ($headers as $i => $h) {
            $sheet->setCellValue(chr(65 + $i) . '1', $h);
        }
        $sheet->getStyle('A1:J1')->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'fill'      => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF6D1A1A']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, 'wrapText' => true],
        ]);

        $rows = $pdo->prepare("
            SELECT r.control_number, CONCAT(u.last_name,', ',u.first_name) as name,
                   u.course,
                   GROUP_CONCAT(d.document_name SEPARATOR '; ') as documents,
                   r.purpose, r.payment_status, r.request_status,
                   DATE(r.date_filed) as date_filed, TIME(r.date_filed) as time_filed,
                   r.tentative_release_date
            FROM requests r
            LEFT JOIN users u ON r.user_id = u.id
            LEFT JOIN request_items ri ON r.id = ri.request_id
            LEFT JOIN documents d ON ri.document_id = d.id
            WHERE DATE(r.date_filed) BETWEEN ? AND ?
            GROUP BY r.id
            ORDER BY r.date_filed DESC
        ");
        $rows->execute([$date_from, $date_to]);
        $rowNum = 2;
        foreach ($rows->fetchAll() as $row) {
            $sheet->fromArray(array_values($row), null, 'A' . $rowNum);
            $rowNum++;
        }
        foreach (range('A', 'J') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->setTitle('Requests');
        $filename = 'Requests_Report_' . date('Ymd_His') . '.xlsx';
    }

    if ($type === 'students') {
        $headers = ['Student Number','Last Name','First Name','Middle Name','Display Name','Email','Mobile','Course','Program Status','Year Admitted','Year of Graduation','Date Registered'];
        foreach ($headers as $i => $h) {
            $sheet->setCellValue(chr(65 + $i) . '1', $h);
        }
        $sheet->getStyle('A1:L1')->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'fill'      => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF3498DB']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, 'wrapText' => true],
        ]);

        $rows = $pdo->query("SELECT student_number, last_name, first_name, middle_name, email, mobile_number, course, program_status, year_admitted, date_of_graduation, created_at FROM users ORDER BY last_name");
        $rowNum = 2;
        foreach ($rows->fetchAll() as $row) {
            $mn = $row['middle_name'] ?? '';
            $mnClean = strtolower(trim($mn));
            $displayName = $row['last_name'] . ', ' . $row['first_name']
                . (($mn !== '' && $mnClean !== '' && !in_array($mnClean, ['n/a','n.a','na']))
                    ? ' ' . $mn : '');
            $sheet->fromArray([
                $row['student_number'],
                $row['last_name'],
                $row['first_name'],
                $mn,
                $displayName,
                $row['email'],
                $row['mobile_number'],
                $row['course'],
                $row['program_status'],
                $row['year_admitted'],
                $row['date_of_graduation'],
                $row['created_at'],
            ], null, 'A' . $rowNum);
            $rowNum++;
        }
        foreach (range('A', 'L') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->setTitle('Students');
        $filename = 'Students_Report_' . date('Ymd_His') . '.xlsx';
    }

    if ($type === 'analytics') {
        $date_from = $_GET['date_from'] ?? date('Y-m-01');
        $date_to   = $_GET['date_to']   ?? date('Y-m-d');

        // All-time summary counts
        $total_req    = (int)$pdo->query("SELECT COUNT(*) FROM requests")->fetchColumn();
        $pend_count   = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status = 'Submitted'")->fetchColumn();
        $proc_count   = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status = 'Being Processed'")->fetchColumn();
        $ready_count  = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status = 'Ready for Pickup'")->fetchColumn();
        $claimed_cnt  = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status = 'Claimed'")->fetchColumn();
        $pay_sub      = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE payment_status = 'Payment Submitted'")->fetchColumn();
        $reg_students = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
        $overdue_cnt  = (int)$pdo->query("SELECT COUNT(*) FROM requests WHERE request_status IN ('Submitted','Being Processed') AND tentative_release_date IS NOT NULL AND tentative_release_date < CURDATE()")->fetchColumn();

        // Date-range analytics queries
        $st = $pdo->prepare("SELECT request_status, COUNT(*) as count FROM requests WHERE DATE(date_filed) BETWEEN ? AND ? GROUP BY request_status ORDER BY count DESC");
        $st->execute([$date_from, $date_to]);
        $an_by_status = $st->fetchAll();

        $td = $pdo->prepare("SELECT d.document_name, COUNT(ri.id) as count FROM request_items ri JOIN documents d ON ri.document_id = d.id JOIN requests r ON ri.request_id = r.id WHERE DATE(r.date_filed) BETWEEN ? AND ? GROUP BY d.document_name ORDER BY count DESC LIMIT 10");
        $td->execute([$date_from, $date_to]);
        $an_top_docs = $td->fetchAll();

        $pm = $pdo->prepare("SELECT payment_method, COUNT(*) as count FROM requests WHERE DATE(date_filed) BETWEEN ? AND ? AND payment_method IS NOT NULL GROUP BY payment_method ORDER BY count DESC");
        $pm->execute([$date_from, $date_to]);
        $an_by_payment = $pm->fetchAll();

        $pu = $pdo->prepare("SELECT purpose, COUNT(*) as count FROM requests WHERE DATE(date_filed) BETWEEN ? AND ? AND purpose IS NOT NULL AND purpose != '' GROUP BY purpose ORDER BY count DESC LIMIT 10");
        $pu->execute([$date_from, $date_to]);
        $an_by_purpose = $pu->fetchAll();

        $maroon = 'FF6D1A1A';
        $white  = 'FFFFFFFF';

        $headerStyle = [
            'font'      => ['bold' => true, 'color' => ['argb' => $white]],
            'fill'      => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['argb' => $maroon]],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, 'wrapText' => true],
        ];

        // Helper: apply common sheet formatting
        $applySheetFormat = function(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $ws, string $headerRange, int $dataRows) use ($headerStyle) {
            $ws->getStyle($headerRange)->applyFromArray($headerStyle);
            $ws->freezePane('A2');
            $ws->setAutoFilter($headerRange);
            $ws->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE);
            $ws->getPageSetup()->setFitToWidth(1);
            $ws->getPageSetup()->setFitToPage(true);
            $ws->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, 1);
            // Auto-size all columns
            $highestCol = $ws->getHighestColumn();
            $col = 'A';
            while (true) {
                $ws->getColumnDimension($col)->setAutoSize(true);
                if ($col === $highestCol) break;
                $col++;
            }
            // Integer format for column B (count column)
            if ($dataRows > 0) {
                $ws->getStyle('B2:B' . ($dataRows + 1))->getNumberFormat()->setFormatCode('0');
            }
        };

        // Sheet 1: Summary
        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Summary');
        $sheet1->setCellValue('A1', 'Metric');
        $sheet1->setCellValue('B1', 'Count');
        $summary_rows = [
            ['Total Requests',      $total_req],
            ['Pending (Submitted)', $pend_count],
            ['Being Processed',     $proc_count],
            ['Ready for Pickup',    $ready_count],
            ['Claimed',             $claimed_cnt],
            ['Payment Submitted',   $pay_sub],
            ['Registered Students', $reg_students],
            ['Overdue',             $overdue_cnt],
        ];
        $r = 2;
        foreach ($summary_rows as $row) {
            $sheet1->setCellValue('A' . $r, $row[0]);
            $sheet1->setCellValue('B' . $r, $row[1]);
            $r++;
        }
        $applySheetFormat($sheet1, 'A1:B1', count($summary_rows));

        // Sheet 2: By Status
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('By Status');
        $sheet2->setCellValue('A1', 'Status');
        $sheet2->setCellValue('B1', 'Count');
        $r = 2;
        foreach ($an_by_status as $row) {
            $sheet2->setCellValue('A' . $r, $row['request_status']);
            $sheet2->setCellValue('B' . $r, (int)$row['count']);
            $r++;
        }
        $applySheetFormat($sheet2, 'A1:B1', count($an_by_status));

        // Sheet 3: Top Documents
        $sheet3 = $spreadsheet->createSheet();
        $sheet3->setTitle('Top Documents');
        $sheet3->setCellValue('A1', 'Document');
        $sheet3->setCellValue('B1', 'Requests');
        $r = 2;
        foreach ($an_top_docs as $row) {
            $sheet3->setCellValue('A' . $r, $row['document_name']);
            $sheet3->setCellValue('B' . $r, (int)$row['count']);
            $r++;
        }
        $applySheetFormat($sheet3, 'A1:B1', count($an_top_docs));

        // Sheet 4: By Payment Method
        $sheet4 = $spreadsheet->createSheet();
        $sheet4->setTitle('By Payment Method');
        $sheet4->setCellValue('A1', 'Method');
        $sheet4->setCellValue('B1', 'Count');
        $r = 2;
        foreach ($an_by_payment as $row) {
            $sheet4->setCellValue('A' . $r, $row['payment_method'] ?? 'Unknown');
            $sheet4->setCellValue('B' . $r, (int)$row['count']);
            $r++;
        }
        $applySheetFormat($sheet4, 'A1:B1', count($an_by_payment));

        // Sheet 5: By Purpose
        $sheet5 = $spreadsheet->createSheet();
        $sheet5->setTitle('By Purpose');
        $sheet5->setCellValue('A1', 'Purpose');
        $sheet5->setCellValue('B1', 'Count');
        $r = 2;
        foreach ($an_by_purpose as $row) {
            $sheet5->setCellValue('A' . $r, $row['purpose'] ?? 'Not specified');
            $sheet5->setCellValue('B' . $r, (int)$row['count']);
            $r++;
        }
        $applySheetFormat($sheet5, 'A1:B1', count($an_by_purpose));

        $spreadsheet->setActiveSheetIndex(0);
        $filename = 'Analytics_Report_' . date('Ymd') . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');

        $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role) VALUES (?, ?, ?, ?)")
            ->execute(["Exported Analytics Report (Excel)", $admin_name, $_SESSION['admin_id'], $_SESSION['admin_role']]);
        exit();
    }

    if (!isset($filename)) {
        header("Location: export.php");
        exit();
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: max-age=0');

    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');

    $pdo->prepare("INSERT INTO system_logs (action, performed_by, performed_by_id, performed_by_role) VALUES (?, ?, ?, ?)")
        ->execute(["Exported $type data (Excel)", $admin_name, $_SESSION['admin_id'], $_SESSION['admin_role']]);
    exit();
}

$current_page = 'export';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Export Data | PUP e-DocuServe</title>
    <link rel="icon" type="image/png" href="../assets/images/pup-logo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    <style>
        .export-card { border: 1px solid var(--border); border-radius: var(--radius-card); padding: 1.25rem; display: flex; align-items: center; gap: 1rem; margin-bottom: 0.875rem; transition: box-shadow 0.2s; }
        .export-card:hover { box-shadow: var(--shadow-card); }
        .export-icon { width: 3.125rem; height: 3.125rem; border-radius: 0.625rem; display: flex; align-items: center; justify-content: center; font-size: 1.375rem; color: #fff; flex-shrink: 0; }
        .export-info { flex: 1; }
        .export-title { font-size: 0.875rem; font-weight: 700; color: var(--text); margin-bottom: 0.25rem; }
        .export-desc { font-size: 0.75rem; color: var(--text-muted); }
        .btn-export { background: var(--pup-maroon); color: #fff; border: none; padding: 0.5rem 1.25rem; border-radius: var(--radius-control); font-size: 0.8125rem; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 0.375rem; }
        .btn-export:hover { background: var(--pup-maroon-dark); color: #fff; }
    </style>
</head>
<body class="app-shell">

<?php include 'sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title"><i class="fas fa-file-export me-2" style="color:var(--pup-maroon);"></i>Export Data</div>
        <?php $account_href = 'account_settings.php'; include __DIR__ . '/../includes/admin_topbar.php'; ?>
    </div>

    <div class="page-content">

        <?php if ($success): ?>
            <div class="alert alert-success py-2 mb-3" style="font-size:13px;"><i class="fas fa-check-circle me-1"></i> <?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger py-2 mb-3" style="font-size:13px;"><i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="section-card">
            <div class="section-header"><i class="fas fa-file-pdf me-2" style="color:#6D1A1A;"></i>PDF / Excel Export Template</div>
            <div class="section-body">  
                <form method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>

                    <label class="form-label">Header (Letterhead) <span style="font-weight:400; color:#888;">(top of exported PDF reports)</span></label>
                    <div style="margin-bottom:10px; font-size:12px; color:#888;">
                        <i class="fas fa-info-circle me-1"></i>
                        Accepts PNG or JPG only. Recommended image size: 1200x300px. Max file size: 5MB.
                    </div>

                    <?php
                    $currentHeader    = $settings['pdf_header_image'] ?? '';
                    $currentHeaderExt = $currentHeader ? strtolower(pathinfo(parse_url($currentHeader, PHP_URL_PATH), PATHINFO_EXTENSION)) : '';
                    $headerImgOk      = in_array($currentHeaderExt, ['png', 'jpg', 'jpeg']);
                    $headerDisplayUrl = $headerImgOk ? (str_starts_with($currentHeader, 'https://') ? $currentHeader : '../assets/uploads/' . $currentHeader) : '';
                    ?>

                    <?php if ($currentHeader): ?>
                        <div style="margin-bottom:12px; padding:12px; background:#f8f8f8; border-radius:6px; border:1px solid #e0e0e0;">
                            <div style="font-size:12px; font-weight:600; color:#555; margin-bottom:6px;">Current Header:</div>
                            <?php if ($headerImgOk && $headerDisplayUrl): ?>
                                <img src="<?= htmlspecialchars($headerDisplayUrl) ?>"
                                     alt="PDF Header"
                                     style="max-width:100%; height:auto; border:1px solid #ddd; border-radius:4px;">
                                <div style="font-size:11px; color:var(--status-success); margin-top:6px;">
                                    <i class="fas fa-check-circle me-1"></i>This image is applied to the top of every exported PDF.
                                </div>
                            <?php else: ?>
                                <div style="font-size:11px; color:#856404; margin-top:6px;">
                                    <i class="fas fa-exclamation-triangle me-1"></i>
                                    Template stored but cannot be previewed. Upload a new PNG/JPG to replace it.
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div style="margin-bottom:12px; padding:12px; background:#fff3cd; border:1px solid #ffc107; border-radius:6px; font-size:12px; color:#856404;">
                            <i class="fas fa-exclamation-triangle me-1"></i>
                            No header uploaded. Default PUP text header will be used in PDF exports.
                        </div>
                    <?php endif; ?>

                    <input type="file" name="pdf_header_template" class="form-control" accept=".png,.jpg,.jpeg,image/png,image/jpeg">
                    <div style="font-size:11px; color:#999; margin-top:4px; margin-bottom:24px;">
                        Leave blank to keep the current header. Uploading a new file replaces the existing one.
                    </div>

                    <label class="form-label">Footer <span style="font-weight:400; color:#888;">(bottom of every page — repeats automatically on multi-page reports)</span></label>
                    <div style="margin-bottom:10px; font-size:12px; color:#888;">
                        <i class="fas fa-info-circle me-1"></i>
                        Same accepted formats as the header. Recommended image size: 1600x300px. Max file size: 5MB.
                    </div>

                    <?php
                    $currentFooter    = $settings['pdf_footer_image'] ?? '';
                    $currentFooterExt = $currentFooter ? strtolower(pathinfo(parse_url($currentFooter, PHP_URL_PATH), PATHINFO_EXTENSION)) : '';
                    $footerImgOk      = in_array($currentFooterExt, ['png', 'jpg', 'jpeg']);
                    $footerDisplayUrl = $footerImgOk ? (str_starts_with($currentFooter, 'https://') ? $currentFooter : '../assets/uploads/' . $currentFooter) : '';
                    ?>

                    <?php if ($currentFooter): ?>
                        <div style="margin-bottom:12px; padding:12px; background:#f8f8f8; border-radius:6px; border:1px solid #e0e0e0;">
                            <div style="font-size:12px; font-weight:600; color:#555; margin-bottom:6px;">Current Footer:</div>
                            <?php if ($footerImgOk && $footerDisplayUrl): ?>
                                <img src="<?= htmlspecialchars($footerDisplayUrl) ?>"
                                     alt="PDF Footer"
                                     style="max-width:100%; height:auto; border:1px solid #ddd; border-radius:4px;">
                                <div style="font-size:11px; color:var(--status-success); margin-top:6px;">
                                    <i class="fas fa-check-circle me-1"></i>This image is applied to the bottom of every page in exported PDFs.
                                </div>
                            <?php else: ?>
                                <div style="font-size:11px; color:#856404; margin-top:6px;">
                                    <i class="fas fa-exclamation-triangle me-1"></i>
                                    Template stored but cannot be previewed. Upload a new PNG/JPG to replace it.
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div style="margin-bottom:12px; padding:12px; background:#fff3cd; border:1px solid #ffc107; border-radius:6px; font-size:12px; color:#856404;">
                            <i class="fas fa-exclamation-triangle me-1"></i>
                            No footer uploaded. Default text footer ("Generated by PUP e-DocuServe...") will be used.
                        </div>
                    <?php endif; ?>

                    <input type="file" name="pdf_footer_template" class="form-control" accept=".png,.jpg,.jpeg,image/png,image/jpeg">
                    <div style="font-size:11px; color:#999; margin-top:4px;">
                        Leave blank to keep the current footer. Uploading a new file replaces the existing one.
                    </div>

                    <button type="submit" class="btn-export" style="margin-top:0.875rem;"><i class="fas fa-upload me-1"></i> Upload Templates</button>
                </form>
            </div>
        </div>

        <div class="section-card">
            <div class="section-header"><i class="fas fa-file-excel me-2" style="color:var(--status-success);"></i>Export to Excel / PDF</div>
            <div class="section-body">

                <div style="font-size:12px; color:#888; margin-bottom:20px;">
                    <i class="fas fa-info-circle me-1"></i>
                    Select a date range and export type. Excel downloads as a formatted <strong>.xlsx</strong> file. PDF uses the uploaded header/footer template.
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label style="font-size:12px; font-weight:600; color:#555;">From Date</label>
                        <input type="date" id="date_from" class="form-control mt-1" value="<?= date('Y-m-01') ?>">
                    </div>
                    <div class="col-md-4">
                        <label style="font-size:12px; font-weight:600; color:#555;">To Date</label>
                        <input type="date" id="date_to" class="form-control mt-1" value="<?= date('Y-m-d') ?>">
                    </div>
                </div>

                <div class="mb-3">
                    <label style="font-size:12px; font-weight:600; color:#555; display:block; margin-bottom:6px;">PDF Page Orientation</label>
                    <div class="btn-group" role="group">
                        <input type="radio" class="btn-check" name="pdf_orientation" id="orientLandscape" value="L" checked>
                        <label class="btn btn-outline-secondary btn-sm" for="orientLandscape" style="font-size:12px;"><i class="fas fa-file me-1" style="transform:rotate(90deg); display:inline-block;"></i> Landscape (recommended — wide tables)</label>

                        <input type="radio" class="btn-check" name="pdf_orientation" id="orientPortrait" value="P">
                        <label class="btn btn-outline-secondary btn-sm" for="orientPortrait" style="font-size:12px;"><i class="fas fa-file me-1"></i> Portrait</label>
                    </div>
                </div>

                <div class="mb-4">
                    <label style="font-size:12px; font-weight:600; color:#555; display:block; margin-bottom:6px;">PDF Paper Size</label>
                    <div class="btn-group" role="group">
                        <input type="radio" class="btn-check" name="pdf_paper_size" id="paperShort" value="LETTER" checked>
                        <label class="btn btn-outline-secondary btn-sm" for="paperShort" style="font-size:12px;"><i class="fas fa-file me-1"></i> Short (Letter, 8.5×11in)</label>

                        <input type="radio" class="btn-check" name="pdf_paper_size" id="paperLong" value="FOLIO">
                        <label class="btn btn-outline-secondary btn-sm" for="paperLong" style="font-size:12px;"><i class="fas fa-file me-1"></i> Long (Folio, 8.5×13in)</label>
                    </div>
                </div>

                <div class="export-card">
                    <div class="export-icon" style="background: var(--pup-maroon);"><i class="fas fa-file-alt"></i></div>
                    <div class="export-info">
                        <div class="export-title">Document Requests</div>
                        <div class="export-desc">All requests with student info, documents requested, payment status, request status, and date/time filed.</div>
                    </div>
                    <div style="display:flex; gap:8px;">
                        <a href="#" onclick="doExport('requests', 'excel')" class="btn-export" style="background:var(--status-success);">
                            <i class="fas fa-file-excel"></i> Excel
                        </a>
                        <a href="#" onclick="doExport('requests', 'pdf')" class="btn-export" style="background:var(--status-danger);">
                            <i class="fas fa-file-pdf"></i> PDF
                        </a>
                    </div>
                </div>

                <div class="export-card">
                    <div class="export-icon" style="background: var(--pup-maroon);"><i class="fas fa-users"></i></div>
                    <div class="export-info">
                        <div class="export-title">Student List</div>
                        <div class="export-desc">All registered students with student number, name, course, contact info, and registration date with full timestamp.</div>
                    </div>
                    <div style="display:flex; gap:8px;">
                        <a href="#" onclick="doExport('students', 'excel')" class="btn-export" style="background:var(--status-success);">
                            <i class="fas fa-file-excel"></i> Excel
                        </a>
                        <a href="#" onclick="doExport('students', 'pdf')" class="btn-export" style="background:var(--status-danger);">
                            <i class="fas fa-file-pdf"></i> PDF
                        </a>
                    </div>
                </div>

                <div class="export-card">
                    <div class="export-icon" style="background: var(--pup-maroon);"><i class="fas fa-chart-bar"></i></div>
                    <div class="export-info">
                        <div class="export-title">Analytics Report</div>
                        <div class="export-desc">Summary of requests by status, payment method, purpose, and top documents.</div>
                    </div>
                    <div style="display:flex; gap:8px;">
                        <a href="#" onclick="doExportAnalytics('excel')" class="btn-export" style="background:var(--status-success);">
                            <i class="fas fa-file-excel"></i> Excel
                        </a>
                        <a href="#" onclick="doExportAnalytics('pdf')" class="btn-export" style="background:var(--status-danger);">
                            <i class="fas fa-file-pdf"></i> PDF
                        </a>
                    </div>
                </div>

            </div>
        </div>

    </div>

    <?php include '../includes/footer_admin.php'; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function doExport(type, format) {
    const from = document.getElementById('date_from').value;
    const to   = document.getElementById('date_to').value;
    if (!from || !to) { UI.alert({ title: 'Notice', message: 'Please select a date range first.', type: 'warning' }); return; }

    let url = `export.php?export=${type}&format=${format}&date_from=${from}&date_to=${to}`;

    if (format === 'pdf') {
        const orientation = document.querySelector('input[name="pdf_orientation"]:checked').value;
        const paperSize   = document.querySelector('input[name="pdf_paper_size"]:checked').value;
        url += `&orientation=${orientation}&paper_size=${paperSize}`;
    }

    window.location.href = url;
}

function doExportAnalytics(format) {
    const from = document.getElementById('date_from').value;
    const to   = document.getElementById('date_to').value;
    if (!from || !to) { UI.alert({ title: 'Notice', message: 'Please select a date range first.', type: 'warning' }); return; }
    let url = `export.php?export=analytics&format=${format}&date_from=${encodeURIComponent(from)}&date_to=${encodeURIComponent(to)}`;
    if (format === 'pdf') {
        const orientation = document.querySelector('input[name="pdf_orientation"]:checked').value;
        const paperSize   = document.querySelector('input[name="pdf_paper_size"]:checked').value;
        url += `&orientation=${orientation}&paper_size=${paperSize}`;
    }
    window.location.href = url;
}
</script>
</body>
</html>