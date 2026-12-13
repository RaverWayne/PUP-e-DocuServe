<?php
$current_page = $current_page ?? '';
?>
<div class="sidebar" id="staffSidebar">
    <div class="sidebar-brand">
        <img src="../assets/images/pup-logo.png" alt="PUP" onerror="this.style.display='none'">
        <div>
            <div style="font-weight:700;font-size:0.9rem;color:#fff;">PUP e-DocuServe</div>
            <div style="font-size:0.7rem;color:rgba(255,255,255,0.75);">Biñan Campus</div>
        </div>
    </div>
    <div class="role-badge"><i class="fas fa-cash-register me-1"></i> Cashier Panel</div>
    <nav style="flex:1;overflow-y:auto;">
        <div class="nav-section">Payments</div>
        <a href="index.php" class="<?= $current_page === 'dashboard' ? 'active' : '' ?>"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a href="manage_payments.php" class="<?= $current_page === 'payments' ? 'active' : '' ?>"><i class="fas fa-receipt"></i> Verify Payments</a>

        <div class="nav-section">Account</div>
        <a href="account_settings.php" class="<?= $current_page === 'account' ? 'active' : '' ?>"><i class="fas fa-user-cog"></i> Account Settings</a>
        <a href="../auth/logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </nav>
    <div style="padding:0.75rem 1rem;font-size:0.7rem;color:#64748B;border-top:1px solid rgba(255,255,255,0.08);">
        PUP e-DocuServe • Cashier
    </div>
</div>
