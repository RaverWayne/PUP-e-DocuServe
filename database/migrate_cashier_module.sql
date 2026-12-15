-- Migration: Add Cashier module columns to requests table
-- Run this on Railway (or any deployed DB) after deploying the SE UI overhaul commit.
-- Safe to run multiple times — each ALTER uses IF NOT EXISTS (MySQL 8+).

ALTER TABLE `requests`
    ADD COLUMN IF NOT EXISTS `cashier_verified_by`   INT           DEFAULT NULL AFTER `date_verified`,
    ADD COLUMN IF NOT EXISTS `cashier_verified_name` VARCHAR(200)  DEFAULT NULL AFTER `cashier_verified_by`,
    ADD COLUMN IF NOT EXISTS `cashier_verified_at`   TIMESTAMP     NULL DEFAULT NULL AFTER `cashier_verified_name`,
    ADD COLUMN IF NOT EXISTS `cashier_or_number`     VARCHAR(100)  DEFAULT NULL AFTER `cashier_verified_at`,
    ADD COLUMN IF NOT EXISTS `cashier_receipt_path`  VARCHAR(255)  DEFAULT NULL AFTER `cashier_or_number`;
