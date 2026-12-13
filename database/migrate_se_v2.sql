-- SE v1.2 Migration: Cashier module, U3 duplicate payment reference, P4 Pre-2008 Alumni support
-- Safe to run on MySQL 8+ / 9+

-- 1. Add 'cashier' role to admins and system_logs
ALTER TABLE `admins`
    MODIFY COLUMN `role` ENUM('admin','superadmin','cashier') DEFAULT 'admin';

ALTER TABLE `system_logs`
    MODIFY COLUMN `performed_by_role` ENUM('admin','superadmin','cashier') DEFAULT NULL;

-- 2. Allow NULL student_number in email_verifications for Pre-2008 Alumni (P4)
ALTER TABLE `email_verifications`
    MODIFY COLUMN `student_number` VARCHAR(20) DEFAULT NULL;

-- 3. Add payment reference (U3) and Cashier cross-verification columns to requests
ALTER TABLE `requests`
    ADD COLUMN `payment_reference`     VARCHAR(100) DEFAULT NULL AFTER `bank_slip_path`,
    ADD COLUMN `cashier_verified_by`   INT          DEFAULT NULL AFTER `date_verified`,
    ADD COLUMN `cashier_verified_name` VARCHAR(200) DEFAULT NULL AFTER `cashier_verified_by`,
    ADD COLUMN `cashier_verified_at`   TIMESTAMP    NULL DEFAULT NULL AFTER `cashier_verified_name`,
    ADD COLUMN `cashier_or_number`     VARCHAR(100) DEFAULT NULL AFTER `cashier_verified_at`,
    ADD COLUMN `cashier_receipt_path`  VARCHAR(255) DEFAULT NULL AFTER `cashier_or_number`,
    ADD COLUMN `payment_rejected_reason` TEXT       DEFAULT NULL AFTER `cashier_receipt_path`,
    ADD UNIQUE KEY `uniq_payment_reference` (`payment_reference`);
