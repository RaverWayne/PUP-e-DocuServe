<?php
$admin_display_name = htmlspecialchars($admin_name ?? 'Administrator');
$admin_role_label = htmlspecialchars($_SESSION['admin_role'] === 'superadmin'
    ? 'Super Administrator'
    : ($_SESSION['admin_role'] === 'cashier' ? 'Cashier' : 'Registrar Admin'));
?>
<style>
    /* Profile dropdown — scoped to this partial; focus ring comes from theme.css only */
    .admin-profile-menu {
        position: relative;
        display: flex;
        align-items: center;
    }
    .admin-profile-menu-toggle {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        border: 0;
        background: transparent;
        color: var(--text-muted, #6B625D);
        font-family: 'Segoe UI', system-ui, sans-serif;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        padding: 0.375rem 0.5rem;
        border-radius: var(--radius-control, 0.5rem);
    }
    .admin-profile-menu-toggle:hover,
    .admin-profile-menu-toggle:focus {
        background: var(--surface-page, #FAF8F5);
        outline: none;
    }
    .admin-profile-menu-toggle .fa-user-circle {
        color: var(--pup-maroon, #6D1A1A);
        font-size: 1.125rem;
    }
    .admin-profile-menu-toggle .fa-caret-down {
        color: var(--text-muted, #6B625D);
    }
    .admin-profile-menu .dropdown-menu {
        position: absolute;
        top: calc(100% + 0.375rem);
        right: 0;
        z-index: 1060;
        display: none;
        min-width: 13rem;
        border: 1px solid var(--border, #E7E2DC);
        border-radius: var(--radius-card, 0.75rem);
        background: var(--surface-card, #fff);
        box-shadow: 0 0.25rem 0.75rem rgba(43,37,35,0.12);
        padding: 0.3rem;
        font-size: 0.85rem;
    }
    .admin-profile-menu-toggle[aria-expanded="true"] + .dropdown-menu {
        display: block;
    }
    .admin-profile-menu .dropdown-item {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.5rem 0.625rem;
        border-radius: var(--radius-control, 0.5rem);
        color: var(--text, #2B2523);
        text-decoration: none;
    }
    .admin-profile-menu .dropdown-item:hover,
    .admin-profile-menu .dropdown-item:focus {
        background: var(--surface-page, #FAF8F5);
        outline: none;
    }
    .admin-profile-menu .dropdown-item.text-danger { color: var(--status-danger, #B3261E); }
    .admin-profile-menu .dropdown-item.text-danger:hover,
    .admin-profile-menu .dropdown-item.text-danger:focus {
        background: var(--status-danger-50, #F7E4E1);
    }
    .admin-profile-menu .dropdown-divider { margin: 0.3rem 0; }
    .admin-profile-role {
        display: inline-block;
        padding: 0.15rem 0.5rem;
        border-radius: 999px;
        font-size: 0.65rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        background: var(--pup-maroon, #6D1A1A);
        color: #fff;
    }
    @media (max-width: 35.99em) {
        .admin-profile-menu-toggle { max-width: 11rem; }
        .admin-profile-menu-toggle .admin-profile-name {
            max-width: 7rem;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .admin-profile-menu .dropdown-menu { left: 0; right: auto; }
    }
</style>

<div class="admin-profile-menu">
    <button class="admin-profile-menu-toggle" type="button"
        data-bs-toggle="dropdown" aria-expanded="false"
        aria-label="Open admin account menu">
        <i class="fas fa-user-circle" aria-hidden="true"></i>
        <span class="admin-profile-name"><?= $admin_display_name ?></span>
        <i class="fas fa-caret-down" aria-hidden="true"></i>
    </button>
    <div class="dropdown-menu dropdown-menu-end">
        <span class="admin-profile-role"><?= $admin_role_label ?></span>
        <hr class="dropdown-divider">
        <a class="dropdown-item" href="<?= $account_href ?? 'account_settings.php' ?>">
            <i class="fas fa-cog me-2" aria-hidden="true"></i>Account Settings
        </a>
        <a class="dropdown-item text-danger" href="<?= $logout_href ?? '../auth/logout.php' ?>">
            <i class="fas fa-sign-out-alt me-2" aria-hidden="true"></i>Logout
        </a>
    </div>
</div>
<script src="../assets/js/ui-dialogs.js"></script>
