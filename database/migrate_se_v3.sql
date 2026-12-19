-- Migration: Account Recovery Requests (Admin-Assisted Password Reset)
-- Target: PUP e-DocuServe

CREATE TABLE IF NOT EXISTS `account_recovery_requests` (
    `id`              INT NOT NULL AUTO_INCREMENT,
    `last_name`       VARCHAR(100) NOT NULL,
    `first_name`      VARCHAR(100) NOT NULL,
    `student_number`  VARCHAR(20) DEFAULT NULL,   -- nullable for pre-2011 alumni
    `date_of_birth`   DATE NOT NULL,
    `course`          VARCHAR(150) DEFAULT NULL,
    `year_admitted`   YEAR DEFAULT NULL,
    `contact_email`   VARCHAR(150) NOT NULL,       -- email to send the reset link to
    `concern`         TEXT DEFAULT NULL,           -- optional free-text description
    `ip_address`      VARCHAR(45) DEFAULT NULL,    -- for 3-per-IP-per-24h rate limiting
    `status`          ENUM('Pending','Resolved','Rejected') DEFAULT 'Pending',
    `resolved_by`     VARCHAR(200) DEFAULT NULL,   -- admin name who handled it
    `resolved_at`     TIMESTAMP NULL DEFAULT NULL,
    `created_at`      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_recovery_status` (`status`),
    KEY `idx_recovery_ip_time` (`ip_address`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
