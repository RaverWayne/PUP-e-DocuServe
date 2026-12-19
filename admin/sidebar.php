<?php
// Usage: include 'sidebar.php'; (pass $current_page before including)
$current_page = $current_page ?? '';
require_once dirname(__DIR__).'/config/version.php';
$pendingRecoveryCount = 0;
if (isset($pdo)) {
    try {
        $pendingRecoveryCount = (int)$pdo->query("SELECT COUNT(*) FROM account_recovery_requests WHERE status = 'Pending'")->fetchColumn();
    } catch (Throwable $e) {
        $pendingRecoveryCount = 0;
    }
}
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
    color: var(--text-muted);
    font-size: 1.125rem;
    cursor: pointer;
    padding: 0.25rem 0.5rem;
    margin-right: 0.5rem;
    border-radius: var(--radius-control);
    line-height: 1;
}
.btn-sidebar-toggle:hover { background: var(--surface-page); }

@media (max-width: 48em) {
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
    .topbar { padding: 0.625rem 0.875rem; }
}
</style>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<div class="sidebar" id="adminSidebar" style="display:flex; flex-direction:column;">
    <div class="sidebar-brand">
        <img src="../assets/images/pup-logo.png" alt="PUP" onerror="this.style.display='none'">
        <div class="sidebar-brand-text">PUP e-DocuServe <span>Biñan Campus</span></div>
    </div>
    <div class="sidebar-role"><i class="fas fa-user-shield me-2"></i>Admin Panel</div>
    <nav class="sidebar-nav" id="adminSidebarNav">
        <div class="nav-section">Main</div>
        <a href="index.php" class="<?= $current_page==='dashboard'?'active':'' ?>"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a href="manage_requests.php" class="<?= $current_page==='requests'?'active':'' ?>"><i class="fas fa-file-alt"></i> Manage Requests</a>

        <div class="nav-section">Users</div>
        <a href="students.php" class="<?= $current_page==='students'?'active':'' ?>"><i class="fas fa-users"></i> Students</a>
        <a href="account_recovery.php" class="<?= $current_page==='account_recovery'?'active':'' ?>"><i class="fas fa-user-lock"></i> Account Recovery<?php if ($pendingRecoveryCount > 0): ?> <span class="badge bg-warning text-dark ms-auto"><?= $pendingRecoveryCount ?></span><?php endif; ?></a>

        <div class="nav-section">Reports</div>
        <a href="feedback.php" class="<?= $current_page==='feedback'?'active':'' ?>"><i class="fas fa-star"></i> Feedback</a>

        <div class="nav-section">Settings</div>
        <a href="notification_settings.php" class="<?= $current_page==='notifications'?'active':'' ?>"><i class="fas fa-bell"></i> Notification Settings</a>

        <div class="nav-section">Account</div>
        <a href="account_settings.php" class="<?= $current_page==='account'?'active':'' ?>"><i class="fas fa-cog"></i> Account Settings</a>
    </nav>
    <div class="sidebar-footer" style="margin-top:auto; padding:0.75rem 1rem;">
        <div style="font-size:0.6875rem; opacity:0.8;">PUP e-DocuServe <?php if(defined('EDOCU_VERSION')) echo 'v'.EDOCU_VERSION; else echo 'v1.2'; ?></div>
        <div style="font-size:0.6875rem; color:var(--text-muted);">Bi&ntilde;an Campus</div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var sidebar  = document.getElementById('adminSidebar');
    var overlay  = document.getElementById('sidebarOverlay');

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
