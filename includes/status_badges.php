<?php
/**
 * Shared status/payment badge renderer (single source of truth).
 * Used by student, admin, super admin, and cashier pages.
 * Badge classes and tokens come from assets/css/theme.css.
 * Text is always present alongside color; icons are FontAwesome only.
 */

if (!function_exists('render_payment_badge')) {
    function render_payment_badge(?string $status): string
    {
        $status = (string)$status;
        $map = [
            'Awaiting Payment'  => ['badge-status-danger',  'fa-circle-exclamation'],
            'Payment Submitted' => ['badge-status-neutral', 'fa-clock'],
            'Payment Verified'  => ['badge-status-success', 'fa-check'],
        ];
        $cls = $map[$status][0] ?? 'badge-status-neutral';
        $ico = $map[$status][1] ?? 'fa-circle-question';
        return '<span class="badge badge-status ' . $cls . '"><i class="fas ' . $ico . ' me-1" aria-hidden="true"></i>'
            . htmlspecialchars($status) . '</span>';
    }
}

if (!function_exists('render_request_status_badge')) {
    function render_request_status_badge(?string $status): string
    {
        $status = (string)$status;
        $map = [
            'Submitted'        => ['badge-status-neutral', 'fa-inbox'],
            'Being Processed'  => ['badge-status-maroon', 'fa-spinner'],
            'Ready for Pickup' => ['badge-status-gold',   'fa-box-open'],
            'Claimed'          => ['badge-status-success', 'fa-check-circle'],
            'Cancelled'        => ['badge-status-danger', 'fa-ban'],
        ];
        $cls = $map[$status][0] ?? 'badge-status-neutral';
        $ico = $map[$status][1] ?? 'fa-circle-question';
        return '<span class="badge badge-status ' . $cls . '"><i class="fas ' . $ico . ' me-1" aria-hidden="true"></i>'
            . htmlspecialchars($status) . '</span>';
    }
}
