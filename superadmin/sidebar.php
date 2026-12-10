<?php
// Usage: include 'sidebar.php'; (pass $current_page before including)
$current_page = $current_page ?? '';
?>
<style>
/* ── Mobile sidebar overlay ── */
.sidebar-overlay {
    display: none;
    position: fixed; inset: 0;
    background: rgba(0,0,0,0.5);
    z-index: 99;
}
.sidebar-overlay.show { display: block; }

/* ── Hamburger button in topbar ── */
.btn-sidebar-toggle {
    display: none;
    background: none;
    border: none;
    color: #555;
    font-size: 18px;
    cursor: pointer;
    padding: 4px 8px;
    margin-right: 8px;
    border-radius: 4px;
    line-height: 1;
}
.btn-sidebar-toggle:hover { background: #f0f0f0; }

@media (max-width: 768px) {
    .btn-sidebar-toggle { display: inline-flex; align-items: center; }

    /* Sidebar hidden off-screen by default on mobile */
    .sidebar {
        transform: translateX(-100%);
        transition: transform 0.25s ease;
        z-index: 100;
    }
    .sidebar.open { transform: translateX(0); }

    /* Main content fills full width on mobile */
    .main-content { margin-left: 0 !important; }

    /* Topbar stacks title + toggle nicely */
    .topbar { padding: 10px 14px; }
}
</style>

<div class="sidebar-overlay" id="saSidebarOverlay"></div>

<div class="sidebar" id="saSidebar">
    <div class="sidebar-brand">
        <img src="../assets/images/pup-logo.png" alt="PUP" onerror="this.style.display='none'">
        <div class="sidebar-brand-text">PUP e-DocuServe <span>Biñan Campus</span></div>
    </div>
    <div class="sidebar-role"><i class="fas fa-crown me-2"></i>Super Admin Panel</div>
    <nav class="sidebar-nav">
        <div class="nav-section">Main</div>
        <a href="index.php" class="<?= $current_page==='dashboard'?'active':'' ?>"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a href="manage_requests.php" class="<?= $current_page==='requests'?'active':'' ?>"><i class="fas fa-file-alt"></i> Manage Requests</a>
        <div class="nav-section">Management</div>
        <a href="students.php" class="<?= $current_page==='students'?'active':'' ?>"><i class="fas fa-users"></i> Students</a>
        <a href="manage_admins.php" class="<?= $current_page==='admins'?'active':'' ?>"><i class="fas fa-user-shield"></i> Manage Admins</a>
        <a href="manage_documents.php" class="<?= $current_page==='documents'?'active':'' ?>"><i class="fas fa-file-invoice"></i> Manage Documents</a>
        <div class="nav-section">Reports &amp; Tools</div>
        <a href="reports.php" class="<?= $current_page==='reports'?'active':'' ?>"><i class="fas fa-chart-bar"></i> Reports</a>
        <a href="feedback.php" class="<?= $current_page==='feedback'?'active':'' ?>"><i class="fas fa-star"></i> Feedback</a>
        <a href="announcements.php" class="<?= $current_page==='announcements'?'active':'' ?>"><i class="fas fa-bullhorn"></i> Announcements</a>
        <a href="export.php" class="<?= $current_page==='export'?'active':'' ?>"><i class="fas fa-file-export"></i> Export Data</a>
        <a href="system_logs.php" class="<?= $current_page==='logs'?'active':'' ?>"><i class="fas fa-history"></i> System Logs</a>
        <a href="system_settings.php" class="<?= $current_page==='settings'?'active':'' ?>"><i class="fas fa-sliders-h"></i> System Settings</a>
        <a href="notification_settings.php" class="<?= $current_page==='notifications'?'active':'' ?>"><i class="fas fa-bell"></i> Notification Settings</a>
        <a href="feedback_settings.php" class="<?= $current_page==='feedback_settings'?'active':'' ?>"><i class="fas fa-cog"></i> Feedback Settings</a>
        <div class="nav-section">Account</div>
        <a href="account_settings.php" class="<?= $current_page==='account'?'active':'' ?>"><i class="fas fa-cog"></i> Account Settings</a>
        <a href="../auth/logout.php" style="margin-top:4px;"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </nav>
    <div class="sidebar-footer">
        <div style="font-size:11px; opacity:0.8;">PUP e-DocuServe v1.2</div>
        <div style="font-size:11px; color:#888;">Biñan Campus</div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var sidebar = document.getElementById('saSidebar');
    var overlay = document.getElementById('saSidebarOverlay');

    // Inject hamburger button into the topbar title area
    var topbarTitle = document.querySelector('.topbar-title');
    if (topbarTitle) {
        var btn = document.createElement('button');
        btn.id = 'btnSidebarToggle';
        btn.className = 'btn-sidebar-toggle';
        btn.setAttribute('aria-label', 'Toggle navigation menu');
        btn.innerHTML = '<i class="fas fa-bars" aria-hidden="true"></i>';
        topbarTitle.parentNode.insertBefore(btn, topbarTitle);
    }

    function open()  { sidebar.classList.add('open');  overlay.classList.add('show'); }
    function close() { sidebar.classList.remove('open'); overlay.classList.remove('show'); }

    document.addEventListener('click', function (e) {
        var toggle = document.getElementById('btnSidebarToggle');
        if (toggle && toggle.contains(e.target)) {
            sidebar.classList.contains('open') ? close() : open();
        }
    });
    if (overlay) overlay.addEventListener('click', close);

    if (sidebar) {
        sidebar.querySelectorAll('.sidebar-nav a').forEach(function (a) {
            a.addEventListener('click', function () {
                if (window.innerWidth <= 768) close();
            });
        });
    }
});
</script>
