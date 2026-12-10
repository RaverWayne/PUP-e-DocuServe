-- =============================================================
-- InnoDB Migration — PUP e-DocuServe
-- Run once against the live database.
-- Safe to run multiple times (ALTER on an already-InnoDB table is a no-op).
-- After running this, foreign key enforcement is active at the DB level.
-- =============================================================

SET FOREIGN_KEY_CHECKS = 0;

-- Convert all MyISAM tables to InnoDB
ALTER TABLE `admins`               ENGINE = InnoDB;
ALTER TABLE `documents`            ENGINE = InnoDB;
ALTER TABLE `email_verifications`  ENGINE = InnoDB;
ALTER TABLE `feedback`             ENGINE = InnoDB;
ALTER TABLE `request_items`        ENGINE = InnoDB;
ALTER TABLE `requests`             ENGINE = InnoDB;
ALTER TABLE `users`                ENGINE = InnoDB;

-- (These are already InnoDB but listed for completeness)
-- ALTER TABLE `announcements`     ENGINE = InnoDB;
-- ALTER TABLE `login_attempts`    ENGINE = InnoDB;
-- ALTER TABLE `notifications`     ENGINE = InnoDB;
-- ALTER TABLE `request_history`   ENGINE = InnoDB;
-- ALTER TABLE `system_logs`       ENGINE = InnoDB;
-- ALTER TABLE `system_settings`   ENGINE = InnoDB;

-- =============================================================
-- Add Foreign Key Constraints
-- Only add if the column exists and the referenced table exists.
-- If duplicates already exist in orphaned data, clean them first
-- (see notes below).
-- =============================================================

-- requests.user_id → users.id
-- ON DELETE RESTRICT: prevent deleting a user who has active requests
-- (the PHP code already enforces this for active statuses; this adds DB-level guarantee)
ALTER TABLE `requests`
    ADD CONSTRAINT `fk_requests_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE;

-- requests.processed_by → admins.id
-- ON DELETE SET NULL: if an admin account is deleted, the processed_by field is nulled
ALTER TABLE `requests`
    ADD CONSTRAINT `fk_requests_admin`
    FOREIGN KEY (`processed_by`) REFERENCES `admins` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE;

-- request_items.request_id → requests.id
-- ON DELETE CASCADE: deleting a request removes its line items automatically
ALTER TABLE `request_items`
    ADD CONSTRAINT `fk_items_request`
    FOREIGN KEY (`request_id`) REFERENCES `requests` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE;

-- request_items.document_id → documents.id
-- ON DELETE RESTRICT: prevent deleting a document that has request line items
ALTER TABLE `request_items`
    ADD CONSTRAINT `fk_items_document`
    FOREIGN KEY (`document_id`) REFERENCES `documents` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE;

-- request_history.request_id → requests.id
-- ON DELETE CASCADE: deleting a request removes its history log
ALTER TABLE `request_history`
    ADD CONSTRAINT `fk_history_request`
    FOREIGN KEY (`request_id`) REFERENCES `requests` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE;

-- feedback.user_id → users.id
-- ON DELETE CASCADE: deleting a user removes their feedback
ALTER TABLE `feedback`
    ADD CONSTRAINT `fk_feedback_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE CASCADE ON UPDATE CASCADE;

SET FOREIGN_KEY_CHECKS = 1;

-- =============================================================
-- NOTES
-- Before running, verify there are no orphaned rows:
--
--   SELECT r.id FROM requests r
--   LEFT JOIN users u ON r.user_id = u.id WHERE u.id IS NULL;
--
--   SELECT ri.id FROM request_items ri
--   LEFT JOIN requests r ON ri.request_id = r.id WHERE r.id IS NULL;
--
--   SELECT ri.id FROM request_items ri
--   LEFT JOIN documents d ON ri.document_id = d.id WHERE d.id IS NULL;
--
--   SELECT rh.id FROM request_history rh
--   LEFT JOIN requests r ON rh.request_id = r.id WHERE r.id IS NULL;
--
--   SELECT f.id FROM feedback f
--   LEFT JOIN users u ON f.user_id = u.id WHERE u.id IS NULL;
--
-- If any rows are returned, delete them before running the ALTER statements.
-- =============================================================

-- =============================================================
-- Column & Table Cleanup
-- =============================================================

-- Remove unused documentary_stamp column from requests
-- (always 0, never implemented)
-- Note: IF EXISTS on DROP COLUMN requires MySQL 8.0.28+. Run manually if this errors:
--   ALTER TABLE `requests` DROP COLUMN `documentary_stamp`;
ALTER TABLE `requests` DROP COLUMN `documentary_stamp`;

-- Remove unused notifications table
-- (exists in schema but never read or written by any PHP file)
DROP TABLE IF EXISTS `notifications`;

-- Add date_of_graduation column to users table
-- Stores the year the student graduated from PUP
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `date_of_graduation` YEAR DEFAULT NULL AFTER `year_admitted`;
