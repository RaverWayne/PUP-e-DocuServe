
ALTER TABLE `requests`
    ADD COLUMN `school_year` VARCHAR(20) DEFAULT NULL AFTER `purpose`,
    ADD COLUMN `term`        VARCHAR(50) DEFAULT NULL AFTER `school_year`;

ALTER TABLE `request_items`
    ADD COLUMN `tor_copy` VARCHAR(20) DEFAULT NULL AFTER `subtotal`;


INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`) VALUES
    ('form_header_image',   'pup_letterhead_from_docx.png'),
    ('form_footer_image',   'pup_letterhead_footer.png'),
    ('form_title',          'Registrar\'s Office Request Form'),
    ('form_privacy_notice', 'We respect and value your rights as a data subject, under the Data Privacy Act (DPA), PUP Biñan Campus is committed to protecting the personal data you provide in accordance with the requirements of the DPA and its IRR. In this regard, PUP implement reasonable and appropriate security measures to maintain the confidentiality, integrity and availability of your personal data.');

-- Feature 2: Term list setting
INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`) VALUES
    ('term_list', '1st Term,2nd Term');

-- Feature 4: Feedback system — per-request, with questions and answers
-- New feedback_questions table (replaces hardcoded questions)
CREATE TABLE IF NOT EXISTS `feedback_questions` (
    `id`           INT NOT NULL AUTO_INCREMENT,
    `question_text` TEXT NOT NULL,
    `form_type`    ENUM('system','process') NOT NULL DEFAULT 'system'
                   COMMENT 'system = after first request submit; process = after Claimed/Cancelled',
    `applies_to`   SET('Claimed','Cancelled') NOT NULL DEFAULT 'Claimed,Cancelled'
                   COMMENT 'Which outcomes this question applies to (process type only)',
    `sort_order`   INT NOT NULL DEFAULT 0,
    `is_active`    TINYINT(1) NOT NULL DEFAULT 1,
    `created_at`   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- New feedback_answers table (one row per question per submission)
CREATE TABLE IF NOT EXISTS `feedback_answers` (
    `id`           INT NOT NULL AUTO_INCREMENT,
    `feedback_id`  INT NOT NULL,
    `question_id`  INT NOT NULL,
    `question_text` TEXT NOT NULL COMMENT 'Snapshot of question text at time of answer',
    `rating`       TINYINT NOT NULL,
    PRIMARY KEY (`id`),
    KEY `feedback_id` (`feedback_id`),
    KEY `question_id` (`question_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Alter feedback table: add request_id, form_type, outcome columns
-- Keep existing columns for backward compat; new submissions use new structure
ALTER TABLE `feedback`
    ADD COLUMN `request_id`   INT          DEFAULT NULL AFTER `user_id`,
    ADD COLUMN `form_type`    ENUM('system','process') DEFAULT 'system' AFTER `request_id`,
    ADD COLUMN `outcome`      VARCHAR(20)  DEFAULT NULL AFTER `form_type`,
    ADD COLUMN `month_closed` VARCHAR(7)   DEFAULT NULL AFTER `outcome`;

-- Seed the 10 original system questions as feedback_questions
INSERT IGNORE INTO `feedback_questions`
    (`id`, `question_text`, `form_type`, `applies_to`, `sort_order`, `is_active`)
VALUES
    (1,  'How easy was it to navigate and use the system?',                        'system',  'Claimed,Cancelled', 1,  1),
    (2,  'How satisfied are you with the document request process?',               'system',  'Claimed,Cancelled', 2,  1),
    (3,  'How would you rate the clarity of the instructions provided?',           'system',  'Claimed,Cancelled', 3,  1),
    (4,  'How satisfied are you with the payment process (bank slip / walk-in)?',  'system',  'Claimed,Cancelled', 4,  1),
    (5,  'How would you rate the speed and responsiveness of the system?',         'system',  'Claimed,Cancelled', 5,  1),
    (6,  'How satisfied are you with the request status monitoring feature?',      'system',  'Claimed,Cancelled', 6,  1),
    (7,  'How easy was it to register and set up your account?',                   'system',  'Claimed,Cancelled', 7,  1),
    (8,  'How would you rate the overall design and appearance of the system?',    'system',  'Claimed,Cancelled', 8,  1),
    (9,  'How confident are you that your personal information is secure?',        'system',  'Claimed,Cancelled', 9,  1),
    (10, 'Overall, how satisfied are you with PUP e-DocuServe?',                   'system',  'Claimed,Cancelled', 10, 1);

-- Process feedback questions (shown after Claimed/Cancelled, 2nd request onward)
INSERT IGNORE INTO `feedback_questions`
    (`question_text`, `form_type`, `applies_to`, `sort_order`, `is_active`)
VALUES
    ('How satisfied are you with the speed at which your request was processed?',      'process', 'Claimed,Cancelled', 1, 1),
    ('How would you rate the communication from the Registrar\'s Office?',             'process', 'Claimed,Cancelled', 2, 1),
    ('How satisfied are you with the accuracy of the documents you received?',         'process', 'Claimed',           3, 1),
    ('How professional and courteous was the Registrar\'s Office staff?',              'process', 'Claimed,Cancelled', 4, 1),
    ('How satisfied are you overall with the Registrar\'s Office service?',            'process', 'Claimed,Cancelled', 5, 1);

-- Feature 4: Feedback mode setting (Automatic / Manual)
INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`) VALUES
    ('feedback_mode', 'automatic');

-- Feature 4: FK constraints for new feedback tables
ALTER TABLE `feedback_answers`
    ADD CONSTRAINT `fk_fa_feedback`  FOREIGN KEY (`feedback_id`)  REFERENCES `feedback` (`id`)            ON DELETE CASCADE ON UPDATE CASCADE,
    ADD CONSTRAINT `fk_fa_question`  FOREIGN KEY (`question_id`)  REFERENCES `feedback_questions` (`id`)  ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE `feedback`
    ADD CONSTRAINT `fk_fb_request` FOREIGN KEY (`request_id`) REFERENCES `requests` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

-- Manual feedback mode: flag set by admin to trigger the feedback prompt for a specific request
ALTER TABLE `requests`
    ADD COLUMN `feedback_requested` TINYINT(1) NOT NULL DEFAULT 0 AFTER `admin_notes`;
