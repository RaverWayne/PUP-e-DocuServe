-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Generation Time: Dec 14, 2026 at 12:46 PM
-- Server version: 9.1.0
-- PHP Version: 8.3.14

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `edocuserve`
--

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

DROP TABLE IF EXISTS `admins`;
CREATE TABLE IF NOT EXISTS `admins` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password` varchar(255) NOT NULL,
  `profile_photo` varchar(255) DEFAULT NULL,
  `role` enum('admin','superadmin','cashier') DEFAULT 'admin',
  `status` enum('Active','Inactive') DEFAULT 'Active',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`id`, `name`, `email`, `password`, `profile_photo`, `role`, `status`, `created_at`, `updated_at`) VALUES
(1, 'Super Administrator', 'superadmin@pup-binan.edu.ph', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin_1_1788166624.png', 'superadmin', 'Active', '2026-03-12 04:57:43', '2026-08-31 08:57:04'),
(2, 'Registrar Admin', 'admin@pup-binan.edu.ph', '$2y$10$7Q118V3bzzeHWfvn80KEaOXH52.VQ/HjHMzicQTXzjh4Q2hL/FuY2', NULL, 'admin', 'Active', '2026-03-12 04:57:43', '2026-09-23 12:06:18'),
(3, 'raver', 'raveradmin@gmail.com', '$2y$10$P7BdsTzgsuLJVTPXm7dRm.YkApFnFy8eOqYoG84DUzkweAOB9q6u6', 'admin_3_1788166399.png', 'admin', 'Active', '2026-03-12 11:51:58', '2026-12-14 02:31:17'),
(4, 'Raver Bondoc', 'jotarodiostar@pup.edu.ph', '$2y$10$q.YDs9CkJwl8ijiHqGIT2OctoYdqudPLwZIO.Wk5un96Gxb4vwWPq', NULL, 'cashier', 'Active', '2026-12-10 11:08:59', '2026-12-14 02:39:49');

-- --------------------------------------------------------

--
-- Table structure for table `announcements`
--

DROP TABLE IF EXISTS `announcements`;
CREATE TABLE IF NOT EXISTS `announcements` (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `content` text NOT NULL,
  `is_active` tinyint(1) DEFAULT '1',
  `created_by` varchar(100) NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `announcements`
--

INSERT INTO `announcements` (`id`, `title`, `content`, `is_active`, `created_by`, `created_at`, `updated_at`) VALUES
(4, 'Online Registration', 'Please register now for students in 3rd Year hehe :D', 1, 'Super Administrator', '2026-06-06 09:24:15', '2026-06-06 09:24:15');

-- --------------------------------------------------------

--
-- Table structure for table `documents`
--

DROP TABLE IF EXISTS `documents`;
CREATE TABLE IF NOT EXISTS `documents` (
  `id` int NOT NULL AUTO_INCREMENT,
  `document_name` varchar(200) NOT NULL,
  `category` enum('Transcript of Records','Certifications','Unclaimed','CAV','Others') DEFAULT 'Certifications',
  `price` decimal(10,2) NOT NULL DEFAULT '0.00',
  `processing_days` int DEFAULT '5',
  `processing_min_days` int DEFAULT NULL,
  `processing_max_days` int DEFAULT NULL,
  `description` text,
  `requirements` text,
  `requires_clearance` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `documents`
--

INSERT INTO `documents` (`id`, `document_name`, `category`, `price`, `processing_days`, `processing_min_days`, `processing_max_days`, `description`, `requirements`, `requires_clearance`, `is_active`, `created_at`) VALUES
(1, 'Transcript of Records (Non-Engineering)', 'Transcript of Records', 350.00, 7, 15, 21, 'Official academic record listing all courses taken and grades earned. For Non-Engineering graduates.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)\n- 2x2 Picture in Formal Attire (white background)\n- Valid Identification Card (ID)', 0, 1, '2026-03-12 04:57:43'),
(2, 'Transcript of Records (Engineering)', 'Transcript of Records', 450.00, 7, 15, 21, 'Official academic record listing all courses taken and grades earned. For Engineering graduates.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)\n- 2x2 Picture in Formal Attire (white background)\n- Valid Identification Card (ID)', 0, 1, '2026-03-12 04:57:43'),
(3, 'Transcript of Records (Per Page)', 'Transcript of Records', 100.00, 5, 5, 5, 'Per-page copy of the official Transcript of Records.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)\n- Valid Identification Card (ID)', 0, 1, '2026-03-12 04:57:43'),
(4, 'Certification of Grades/COR', 'Certifications', 150.00, 3, 3, 5, 'Official certification of grades or Certificate of Registration issued by the Registrar\'s Office.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)', 0, 1, '2026-03-12 04:57:43'),
(5, 'Good Moral Character', 'Certifications', 150.00, 3, 3, 3, 'Official certification attesting to the student\'s good moral standing as verified by the Registrar\'s Office.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)', 0, 1, '2026-03-12 04:57:43'),
(6, 'Honorable Dismissal', 'Certifications', 150.00, 3, 5, 7, 'Issued to students voluntarily withdrawing from PUP to transfer to another school.', '- ODRS Application Voucher\n- Signed General Clearance (from all required offices)\n- Proof of Payment (Official Receipt)\n- Request Letter from the transferring school (if applicable)', 1, 1, '2026-03-12 04:57:43'),
(7, 'Certification (Grades/Latin Honor/Graduation)', 'Certifications', 150.00, 3, 3, 5, 'Official certification for grades, Latin honor, or graduation status.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)', 0, 1, '2026-03-12 04:57:43'),
(8, 'Certification Authentication (Per Document)', 'Certifications', 150.00, 3, 3, 3, 'Authentication of an existing document per piece, certified by the Registrar\'s Office.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)\n- Original document to be authenticated', 0, 1, '2026-03-12 04:57:43'),
(9, 'Certification of Ladderized Grades', 'Certifications', 150.00, 3, 3, 5, 'Certification of grades under a ladderized program.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)', 0, 1, '2026-03-12 04:57:43'),
(10, 'Statement of Accounts', 'Certifications', 150.00, 3, 3, 3, 'Official statement of the student\'s financial account with the university.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)', 0, 1, '2026-03-12 04:57:43'),
(11, 'Informative Copy of Grades', 'Certifications', 150.00, 3, 3, 5, 'Informative (unofficial) copy of the student\'s grades for personal reference.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)', 0, 1, '2026-03-12 04:57:43'),
(12, 'Detailed Description of Grades (Per Subject)', 'Certifications', 150.00, 3, 3, 3, 'Detailed description of grades per subject, typically required for board exam applications.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)', 0, 1, '2026-03-12 04:57:43'),
(13, 'Diploma Fee', 'Others', 200.00, 10, 15, 21, 'Fee for issuance or replacement of the official PUP Diploma.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)\n- 2x2 Picture in Academic Gown (Toga) with white background', 0, 1, '2026-03-12 04:57:43'),
(14, 'Re-printing of COR (Per Page)', 'Unclaimed', 150.00, 2, 2, 2, 'Re-printing of a Certificate of Registration page that was unclaimed or lost.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)\n- Valid Identification Card (ID)', 0, 1, '2026-03-12 04:57:43'),
(15, 'Verification Fee', 'Others', 200.00, 3, 3, 3, 'Academic verification of credentials, typically requested by employers or government agencies.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)\n- Authorization letter (if requested by a company or agency)', 0, 1, '2026-03-12 04:57:43'),
(16, 'CAV/DFA', 'CAV', 920.00, 10, 5, 10, 'Certification, Authentication, and Verification (CAV) for submission to DFA or CHED for international use.', '- ODRS Application Voucher\n- Signed General Clearance (from all required offices)\n- Original or photocopy of Transcript of Records and Diploma\n- 2x2 Picture in Formal Attire (white background)\n- Proof of Payment (Official Receipt)', 1, 1, '2026-03-12 04:57:43'),
(17, 'Cross-Enroll', 'Others', 150.00, 2, 2, 3, 'Documentation for cross-enrollment to another school.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)\n- Acceptance letter from the receiving school', 0, 1, '2026-03-12 04:57:43'),
(18, 'Completion Fee (Per Subject)', 'Others', 30.00, 3, 3, 3, 'Fee for completion of a subject with an incomplete grade.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)', 0, 1, '2026-03-12 04:57:43'),
(19, 'Correction/Change of Name', 'Others', 150.00, 5, 5, 5, 'Request for correction or change of name in academic records.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)\n- PSA Birth Certificate (original or certified true copy)\n- Court Order or Marriage Certificate (if applicable)', 0, 1, '2026-03-12 04:57:43'),
(20, 'Retrieval Fee', 'Others', 100.00, 3, 3, 3, 'Fee for retrieval of archived academic documents.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)\n- Valid Identification Card (ID)', 0, 1, '2026-03-12 04:57:43'),
(21, 'Certified True Copy', 'Certifications', 150.00, 3, 3, 3, 'Certified true copy of any registrar document.', '- ODRS Application Voucher\n- Proof of Payment (Official Receipt)\n- Original document to be copied', 0, 1, '2026-08-31 08:31:52');

-- --------------------------------------------------------

--
-- Table structure for table `email_verifications`
--

DROP TABLE IF EXISTS `email_verifications`;
CREATE TABLE IF NOT EXISTS `email_verifications` (
  `id` int NOT NULL AUTO_INCREMENT,
  `token` varchar(64) NOT NULL,
  `student_number` varchar(20) DEFAULT NULL,
  `email` varchar(200) NOT NULL,
  `form_data` text NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token` (`token`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `email_verifications`
--

INSERT INTO `email_verifications` (`id`, `token`, `student_number`, `email`, `form_data`, `expires_at`, `created_at`) VALUES
(1, 'b7a17452cca9a9353c66822c38298356aedaa10f09f9d7760bce3a70790b68d6', '2025-00001-BN-0', 'deephex123@gmail.com', '{\"student_number\":\"2025-00001-BN-0\",\"last_name\":\"Bondoc\",\"first_name\":\"Raver\",\"middle_name\":\"aaa\",\"suffix\":\"IV\",\"email\":\"deephex123@gmail.com\",\"password\":\"$2y$10$fJCTnjPlk0tGUCK1MfJtVu7ihlY2sraDihCleILTuHLHB7nSVihEK\",\"date_of_birth\":\"2005-10-10\",\"address\":\"Barangay Zapote, Bi\\u00f1an, Laguna\",\"mobile_number\":\"13122313211\",\"course\":\"BACHELOR OF SECONDARY EDUCATION MAJOR IN ENGLISH\",\"year_admitted\":\"2025\",\"admitted_as\":\"New Freshman\",\"program_status\":\"Undergraduate\",\"high_school\":\"\",\"hs_year_grad\":null,\"elementary\":\"\",\"elem_year_grad\":null}', '2026-11-27 10:22:58', '2026-11-26 10:22:58');

-- --------------------------------------------------------

--
-- Table structure for table `feedback`
--

DROP TABLE IF EXISTS `feedback`;
CREATE TABLE IF NOT EXISTS `feedback` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `request_id` int DEFAULT NULL,
  `form_type` enum('system','process') DEFAULT 'system',
  `outcome` varchar(20) DEFAULT NULL,
  `month_closed` varchar(7) DEFAULT NULL,
  `q1` tinyint NOT NULL COMMENT 'How easy was it to navigate and use the system?',
  `q2` tinyint NOT NULL COMMENT 'How satisfied are you with the document request process?',
  `q3` tinyint NOT NULL COMMENT 'How would you rate the clarity of the instructions provided?',
  `q4` tinyint NOT NULL COMMENT 'How satisfied are you with the payment process?',
  `q5` tinyint NOT NULL COMMENT 'How would you rate the speed and responsiveness of the system?',
  `q6` tinyint NOT NULL COMMENT 'How satisfied are you with the request status monitoring feature?',
  `q7` tinyint NOT NULL COMMENT 'How easy was it to register and set up your account?',
  `q8` tinyint NOT NULL COMMENT 'How would you rate the overall design and appearance of the system?',
  `q9` tinyint NOT NULL COMMENT 'How confident are you that your personal information is secure?',
  `q10` tinyint NOT NULL COMMENT 'Overall, how satisfied are you with PUP e-DocuServe?',
  `suggestions` text COMMENT 'Open-ended suggestions and comments',
  `submitted_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_fb_request` (`request_id`)
) ENGINE=InnoDB AUTO_INCREMENT=33 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `feedback`
--

INSERT INTO `feedback` (`id`, `user_id`, `request_id`, `form_type`, `outcome`, `month_closed`, `q1`, `q2`, `q3`, `q4`, `q5`, `q6`, `q7`, `q8`, `q9`, `q10`, `suggestions`, `submitted_at`) VALUES
(2, 1, NULL, 'system', NULL, NULL, 5, 5, 5, 5, 5, 5, 5, 5, 5, 5, 'None for now.', '2026-03-17 12:32:03'),
(3, 2, NULL, 'system', NULL, NULL, 5, 5, 5, 5, 5, 5, 5, 5, 5, 5, 'wala pa sa ngayon', '2026-03-17 12:59:45'),
(4, 4, NULL, 'system', NULL, NULL, 5, 5, 5, 5, 5, 5, 5, 5, 5, 5, '', '2026-06-19 11:39:20'),
(6, 10, NULL, 'system', NULL, NULL, 5, 5, 5, 5, 5, 5, 5, 5, 5, 5, '', '2026-09-19 03:58:40'),
(7, 11, NULL, 'system', NULL, NULL, 5, 5, 5, 5, 5, 5, 5, 5, 5, 5, '', '2026-10-19 09:14:38'),
(11, 1, 1, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-11-30 17:11:53'),
(12, 1, 29, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-11-30 17:12:03'),
(13, 1, 24, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-11-30 17:12:11'),
(14, 1, 5, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-11-30 17:12:20'),
(15, 1, 6, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-11-30 17:12:27'),
(16, 1, 23, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-11-30 17:12:44'),
(17, 1, 22, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-11-30 17:12:50'),
(18, 1, 19, 'process', 'Cancelled', '2026-12', 5, 5, 5, 5, 0, 0, 0, 0, 0, 0, '', '2026-11-30 17:12:55'),
(19, 1, 18, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-11-30 17:13:01'),
(20, 1, 17, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-11-30 17:13:05'),
(21, 1, 16, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-11-30 17:13:11'),
(22, 1, 14, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-11-30 17:13:16'),
(23, 1, 11, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-11-30 17:13:21'),
(24, 1, 10, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-11-30 17:15:00'),
(25, 1, 9, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-11-30 17:15:07'),
(26, 1, 8, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-11-30 17:15:15'),
(27, 1, 7, 'process', 'Cancelled', '2026-12', 5, 5, 5, 5, 0, 0, 0, 0, 0, 0, '', '2026-11-30 17:15:20'),
(28, 11, 35, 'process', 'Cancelled', '2026-12', 5, 5, 5, 5, 0, 0, 0, 0, 0, 0, '', '2026-12-02 00:58:47'),
(29, 11, 34, 'process', 'Cancelled', '2026-12', 5, 5, 5, 5, 0, 0, 0, 0, 0, 0, '', '2026-12-02 00:59:06'),
(30, 1, 33, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-12-07 06:04:10'),
(31, 1, 36, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-12-10 11:41:19'),
(32, 1, 39, 'process', 'Claimed', '2026-12', 5, 5, 5, 5, 5, 0, 0, 0, 0, 0, '', '2026-12-10 11:50:03');

-- --------------------------------------------------------

--
-- Table structure for table `feedback_answers`
--

DROP TABLE IF EXISTS `feedback_answers`;
CREATE TABLE IF NOT EXISTS `feedback_answers` (
  `id` int NOT NULL AUTO_INCREMENT,
  `feedback_id` int NOT NULL,
  `question_id` int NOT NULL,
  `question_text` text NOT NULL,
  `rating` tinyint NOT NULL,
  PRIMARY KEY (`id`),
  KEY `feedback_id` (`feedback_id`),
  KEY `question_id` (`question_id`)
) ENGINE=InnoDB AUTO_INCREMENT=107 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `feedback_answers`
--

INSERT INTO `feedback_answers` (`id`, `feedback_id`, `question_id`, `question_text`, `rating`) VALUES
(1, 11, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(2, 11, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(3, 11, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(4, 11, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(5, 11, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(6, 12, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(7, 12, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(8, 12, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(9, 12, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(10, 12, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(11, 13, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(12, 13, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(13, 13, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(14, 13, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(15, 13, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(16, 14, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(17, 14, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(18, 14, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(19, 14, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(20, 14, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(21, 15, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(22, 15, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(23, 15, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(24, 15, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(25, 15, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(26, 16, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(27, 16, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(28, 16, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(29, 16, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(30, 16, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(31, 17, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(32, 17, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(33, 17, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(34, 17, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(35, 17, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(36, 18, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(37, 18, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(38, 18, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(39, 18, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(40, 19, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(41, 19, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(42, 19, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(43, 19, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(44, 19, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(45, 20, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(46, 20, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(47, 20, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(48, 20, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(49, 20, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(50, 21, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(51, 21, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(52, 21, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(53, 21, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(54, 21, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(55, 22, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(56, 22, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(57, 22, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(58, 22, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(59, 22, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(60, 23, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(61, 23, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(62, 23, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(63, 23, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(64, 23, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(65, 24, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(66, 24, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(67, 24, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(68, 24, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(69, 24, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(70, 25, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(71, 25, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(72, 25, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(73, 25, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(74, 25, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(75, 26, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(76, 26, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(77, 26, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(78, 26, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(79, 26, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(80, 27, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(81, 27, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(82, 27, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(83, 27, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(84, 28, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(85, 28, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(86, 28, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(87, 28, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(88, 29, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(89, 29, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(90, 29, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(91, 29, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(92, 30, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(93, 30, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(94, 30, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(95, 30, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(96, 30, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(97, 31, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(98, 31, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(99, 31, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(100, 31, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(101, 31, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5),
(102, 32, 11, 'How satisfied are you with the speed at which your request was processed?', 5),
(103, 32, 12, 'How would you rate the communication from the Registrar\'s Office?', 5),
(104, 32, 13, 'How satisfied are you with the accuracy of the documents you received?', 5),
(105, 32, 14, 'How professional and courteous was the Registrar\'s Office staff?', 5),
(106, 32, 15, 'How satisfied are you overall with the Registrar\'s Office service?', 5);

-- --------------------------------------------------------

--
-- Table structure for table `feedback_questions`
--

DROP TABLE IF EXISTS `feedback_questions`;
CREATE TABLE IF NOT EXISTS `feedback_questions` (
  `id` int NOT NULL AUTO_INCREMENT,
  `question_text` text NOT NULL,
  `form_type` enum('system','process') NOT NULL DEFAULT 'system',
  `applies_to` varchar(50) NOT NULL DEFAULT 'Claimed,Cancelled',
  `sort_order` int NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `feedback_questions`
--

INSERT INTO `feedback_questions` (`id`, `question_text`, `form_type`, `applies_to`, `sort_order`, `is_active`, `created_at`) VALUES
(1, 'How easy was it to navigate and use the system?', 'system', 'Claimed,Cancelled', 1, 1, '2026-11-30 13:07:03'),
(2, 'How satisfied are you with the document request process?', 'system', 'Claimed,Cancelled', 2, 1, '2026-11-30 13:07:03'),
(3, 'How would you rate the clarity of the instructions provided?', 'system', 'Claimed,Cancelled', 3, 1, '2026-11-30 13:07:03'),
(4, 'How satisfied are you with the payment process (bank slip / walk-in)?', 'system', 'Claimed,Cancelled', 4, 1, '2026-11-30 13:07:03'),
(5, 'How would you rate the speed and responsiveness of the system?', 'system', 'Claimed,Cancelled', 5, 1, '2026-11-30 13:07:03'),
(6, 'How satisfied are you with the request status monitoring feature?', 'system', 'Claimed,Cancelled', 6, 1, '2026-11-30 13:07:03'),
(7, 'How easy was it to register and set up your account?', 'system', 'Claimed,Cancelled', 7, 1, '2026-11-30 13:07:03'),
(8, 'How would you rate the overall design and appearance of the system?', 'system', 'Claimed,Cancelled', 8, 1, '2026-11-30 13:07:03'),
(9, 'How confident are you that your personal information is secure?', 'system', 'Claimed,Cancelled', 9, 1, '2026-11-30 13:07:03'),
(10, 'Overall, how satisfied are you with PUP e-DocuServe?', 'system', 'Claimed,Cancelled', 10, 1, '2026-11-30 13:07:03'),
(11, 'How satisfied are you with the speed at which your request was processed?', 'process', 'Claimed,Cancelled', 1, 1, '2026-11-30 13:07:03'),
(12, 'How would you rate the communication from the Registrar\'s Office?', 'process', 'Claimed,Cancelled', 2, 1, '2026-11-30 13:07:03'),
(13, 'How satisfied are you with the accuracy of the documents you received?', 'process', 'Claimed', 3, 1, '2026-11-30 13:07:03'),
(14, 'How professional and courteous was the Registrar\'s Office staff?', 'process', 'Claimed,Cancelled', 4, 1, '2026-11-30 13:07:03'),
(15, 'How satisfied are you overall with the Registrar\'s Office service?', 'process', 'Claimed,Cancelled', 5, 1, '2026-11-30 13:07:03');

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

DROP TABLE IF EXISTS `login_attempts`;
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` int NOT NULL AUTO_INCREMENT,
  `ip_address` varchar(45) NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `attempted_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ip_time` (`ip_address`,`attempted_at`),
  KEY `idx_email_time` (`email`,`attempted_at`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `requests`
--

DROP TABLE IF EXISTS `requests`;
CREATE TABLE IF NOT EXISTS `requests` (
  `id` int NOT NULL AUTO_INCREMENT,
  `control_number` varchar(30) NOT NULL,
  `user_id` int NOT NULL,
  `purpose` varchar(200) DEFAULT NULL,
  `school_year` varchar(20) DEFAULT NULL,
  `term` varchar(50) DEFAULT NULL,
  `payment_method` enum('Direct Payment (Cashier)','GCash','Bank Deposit (LandBank)') DEFAULT NULL,
  `total_amount` decimal(10,2) DEFAULT '0.00',
  `bank_slip_path` varchar(255) DEFAULT NULL,
  `payment_reference` varchar(100) DEFAULT NULL,
  `receipt_path` varchar(255) DEFAULT NULL,
  `payment_status` enum('Awaiting Payment','Payment Submitted','Payment Verified') DEFAULT 'Awaiting Payment',
  `request_status` enum('Submitted','Being Processed','Ready for Pickup','Claimed','Cancelled') DEFAULT 'Submitted',
  `tentative_release_date` date DEFAULT NULL,
  `admin_notes` text,
  `feedback_requested` tinyint(1) NOT NULL DEFAULT '0',
  `custom_requirements` text,
  `processed_by` int DEFAULT NULL,
  `date_filed` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `date_verified` timestamp NULL DEFAULT NULL,
  `cashier_verified_by` int DEFAULT NULL,
  `cashier_verified_name` varchar(200) DEFAULT NULL,
  `cashier_verified_at` timestamp NULL DEFAULT NULL,
  `cashier_or_number` varchar(100) DEFAULT NULL,
  `cashier_receipt_path` varchar(255) DEFAULT NULL,
  `payment_rejected_reason` text,
  `date_released` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `admin_name` varchar(200) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `control_number` (`control_number`),
  UNIQUE KEY `uniq_payment_reference` (`payment_reference`),
  KEY `idx_date_filed` (`date_filed`),
  KEY `idx_request_status` (`request_status`),
  KEY `idx_user_id` (`user_id`),
  KEY `fk_requests_admin` (`processed_by`)
) ENGINE=InnoDB AUTO_INCREMENT=43 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `requests`
--

INSERT INTO `requests` (`id`, `control_number`, `user_id`, `purpose`, `school_year`, `term`, `payment_method`, `total_amount`, `bank_slip_path`, `payment_reference`, `receipt_path`, `payment_status`, `request_status`, `tentative_release_date`, `admin_notes`, `feedback_requested`, `custom_requirements`, `processed_by`, `date_filed`, `date_verified`, `cashier_verified_by`, `cashier_verified_name`, `cashier_verified_at`, `cashier_or_number`, `cashier_receipt_path`, `payment_rejected_reason`, `date_released`, `updated_at`, `admin_name`) VALUES
(1, '20260312-0001', 1, 'Scholarship', NULL, NULL, NULL, 180.00, 'slip_1_1773294912.jpg', NULL, NULL, 'Payment Verified', 'Claimed', '2026-03-13', 'Please Bring the Document Stamp.', 0, NULL, NULL, '2026-03-12 05:45:08', '2026-08-30 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(5, '20260312-0002', 1, 'Scholarship', NULL, NULL, 'Direct Payment (Cashier)', 180.00, 'walkin', NULL, NULL, 'Payment Verified', 'Claimed', NULL, '', 0, NULL, NULL, '2026-03-12 06:04:41', '2026-03-16 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(6, '20260312-0003', 1, 'Personal Copy', NULL, NULL, NULL, 900.00, NULL, NULL, NULL, 'Payment Verified', 'Claimed', '2026-03-16', '', 0, NULL, NULL, '2026-03-12 11:36:07', '2026-08-30 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(7, '20260312-0004', 1, 'Employment', NULL, NULL, NULL, 180.00, NULL, NULL, NULL, 'Payment Verified', 'Cancelled', NULL, 'Cancelled by student: change of mind', 0, NULL, NULL, '2026-03-12 12:09:43', '2026-08-30 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(8, '20260317-0001', 1, 'Scholarship', NULL, NULL, NULL, 180.00, NULL, NULL, NULL, 'Payment Verified', 'Claimed', NULL, 'Cancelled by student: wrong document', 0, NULL, NULL, '2026-03-17 12:24:13', '2026-08-30 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(9, '20260317-0002', 1, 'Scholarship', NULL, NULL, NULL, 180.00, NULL, NULL, NULL, 'Payment Verified', 'Claimed', NULL, 'Cancelled by student: aaaa', 0, NULL, NULL, '2026-03-17 12:26:05', '2026-08-30 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(10, '20260317-0003', 1, 'Scholarship', NULL, NULL, 'Direct Payment (Cashier)', 60.00, 'walkin', NULL, NULL, 'Payment Verified', 'Claimed', NULL, 'uohjoilijoijio', 0, NULL, NULL, '2026-03-17 12:27:54', '2026-08-30 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(11, '20260317-0004', 1, 'Personal Copy', NULL, NULL, 'Direct Payment (Cashier)', 180.00, 'walkin', NULL, NULL, 'Payment Verified', 'Claimed', '2026-03-20', '', 0, NULL, NULL, '2026-03-17 12:31:30', '2026-08-30 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(12, '20260317-0005', 2, 'Scholarship', NULL, NULL, 'Direct Payment (Cashier)', 180.00, 'walkin', NULL, NULL, 'Payment Verified', 'Claimed', NULL, '', 0, NULL, NULL, '2026-03-17 12:59:32', '2026-03-16 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(14, '20260318-0001', 1, 'Other', NULL, NULL, NULL, 1640.00, NULL, NULL, NULL, 'Payment Verified', 'Claimed', NULL, '', 0, NULL, NULL, '2026-03-18 03:06:51', '2026-08-30 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(15, '20260619-0001', 4, 'Scholarship', NULL, NULL, NULL, 560.00, 'slip_15_1781958000.jpg', NULL, NULL, 'Payment Verified', 'Claimed', '2026-06-22', '', 0, NULL, NULL, '2026-06-19 11:39:09', '2026-08-30 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(16, '20260831-0001', 1, 'Employment', NULL, NULL, NULL, 1530.00, NULL, NULL, NULL, 'Payment Verified', 'Claimed', NULL, '', 0, NULL, NULL, '2026-08-31 07:42:41', '2026-08-30 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(17, '20260831-0002', 1, 'Scholarship', NULL, NULL, 'Direct Payment (Cashier)', 150.00, 'walkin', NULL, NULL, 'Payment Verified', 'Claimed', NULL, '', 0, NULL, NULL, '2026-08-31 08:38:10', '2026-08-30 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(18, '20260831-0003', 1, 'Scholarship', NULL, NULL, 'Direct Payment (Cashier)', 150.00, 'walkin', NULL, NULL, 'Payment Verified', 'Claimed', '2026-09-03', '', 0, NULL, NULL, '2026-08-31 08:44:24', '2026-08-30 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(19, '20260831-0004', 1, 'Others: hehe', NULL, NULL, 'Direct Payment (Cashier)', 150.00, NULL, NULL, NULL, 'Awaiting Payment', 'Cancelled', '2026-09-07', 'Cancelled by student: AAAA', 0, NULL, NULL, '2026-08-31 10:43:50', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(20, '20260831-0005', 1, 'Scholarship', NULL, NULL, 'Bank Deposit (LandBank)', 150.00, 'slip_20_1788173124.jpg', NULL, NULL, 'Payment Submitted', 'Ready for Pickup', '2026-09-03', '', 0, NULL, NULL, '2026-08-31 10:44:28', NULL, 4, 'Raver Bondoc', '2026-12-10 11:40:00', NULL, NULL, NULL, NULL, '2026-12-10 11:40:00', NULL),
(22, '20260831-0007', 1, 'Scholarship', NULL, NULL, 'Bank Deposit (LandBank)', 350.00, 'slip_22_1788174828.jpg', NULL, NULL, 'Payment Verified', 'Claimed', '2026-09-29', '', 0, NULL, NULL, '2026-08-31 11:13:36', '2026-09-08 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(23, '20260904-0001', 1, 'Employment', NULL, NULL, 'Bank Deposit (LandBank)', 450.00, 'slip_23_1788503996.jpg', NULL, NULL, 'Payment Verified', 'Claimed', '2026-10-05', 'comee', 0, 'bring a document stamp from BIR at UMBRIA', NULL, '2026-09-04 06:23:53', '2026-09-08 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(24, '20260919-0001', 1, 'Employment', NULL, NULL, 'Direct Payment (Cashier)', 150.00, NULL, NULL, NULL, 'Payment Verified', 'Claimed', '2026-09-25', 'Cancelled by student: aaa', 0, NULL, NULL, '2026-09-19 01:59:42', '2026-10-17 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', 'raver'),
(25, '20260919-0002', 10, 'Employment', NULL, NULL, 'Direct Payment (Cashier)', 1250.00, NULL, NULL, NULL, 'Payment Verified', 'Ready for Pickup', '2026-10-19', 'AAAAA', 0, NULL, NULL, '2026-09-19 03:57:14', '2026-12-09 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-10 10:46:54', 'Registrar Admin'),
(26, '20260919-0003', 10, 'Scholarship', NULL, NULL, 'Bank Deposit (LandBank)', 150.00, 'slip_26_1789790943.JPG', NULL, NULL, 'Payment Verified', 'Claimed', '2026-09-25', '', 0, NULL, NULL, '2026-09-19 04:08:02', '2026-09-22 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-05 17:51:06', NULL),
(27, '20260923-0001', 1, 'Scholarship', NULL, NULL, 'Direct Payment (Cashier)', 150.00, NULL, NULL, NULL, 'Payment Submitted', 'Submitted', '2026-11-06', 'aaa', 0, NULL, NULL, '2026-09-23 11:39:24', NULL, 4, 'Raver Bondoc', '2026-12-10 11:40:04', NULL, NULL, NULL, NULL, '2026-12-10 11:40:04', 'Super Administrator'),
(28, '20261019-0001', 11, 'Scholarship', NULL, NULL, 'Direct Payment (Cashier)', 450.00, NULL, NULL, NULL, 'Payment Submitted', 'Submitted', '2026-11-18', 'Cancelled by student: aaaa', 0, NULL, NULL, '2026-10-19 09:14:30', NULL, 4, 'Raver Bondoc', '2026-12-10 11:40:07', NULL, NULL, NULL, NULL, '2026-12-10 11:40:07', 'Super Administrator'),
(29, '20261105-0001', 1, 'Scholarship', NULL, NULL, NULL, 150.00, NULL, NULL, NULL, 'Payment Verified', 'Claimed', '2026-11-12', '', 0, NULL, NULL, '2026-11-05 17:43:24', '2026-11-08 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-09 02:59:07', 'Super Administrator'),
(30, '20261109-0001', 11, 'Scholarship', NULL, NULL, 'GCash', 350.00, NULL, NULL, NULL, 'Payment Submitted', 'Submitted', '2026-12-10', NULL, 0, NULL, NULL, '2026-11-09 03:02:16', NULL, 4, 'Raver Bondoc', '2026-12-10 11:40:08', NULL, NULL, NULL, NULL, '2026-12-10 11:40:08', NULL),
(31, '20261109-0002', 11, 'Scholarship', NULL, NULL, 'Bank Deposit (LandBank)', 150.00, NULL, NULL, NULL, 'Payment Verified', 'Ready for Pickup', '2026-11-12', '', 0, NULL, NULL, '2026-11-09 03:04:26', '2026-11-11 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-11-12 01:29:56', 'Super Administrator'),
(32, '20261112-0001', 1, 'Scholarship', NULL, NULL, 'Direct Payment (Cashier)', 150.00, NULL, NULL, NULL, 'Payment Submitted', 'Submitted', '2026-11-17', NULL, 0, NULL, NULL, '2026-11-12 01:37:44', NULL, 4, 'Raver Bondoc', '2026-12-10 11:40:11', NULL, NULL, NULL, NULL, '2026-12-10 11:40:11', NULL),
(33, '20261201-0001', 1, 'Others: hehe', '2026-2027', '2nd Term', 'GCash', 150.00, NULL, NULL, NULL, 'Payment Verified', 'Claimed', '2026-12-09', '', 0, NULL, NULL, '2026-11-30 17:20:45', '2026-12-06 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-07 06:03:42', 'Super Administrator'),
(34, '20261201-0002', 11, 'Personal Copy', '2025-2026', '1st Term', 'GCash', 800.00, NULL, NULL, NULL, 'Payment Verified', 'Claimed', '2027-01-05', '', 0, NULL, NULL, '2026-12-01 07:31:44', '2026-12-13 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-14 02:31:06', 'Super Administrator'),
(35, '20261202-0001', 11, 'Scholarship', '2026-2027', '1st Term', 'Direct Payment (Cashier)', 4300.00, NULL, NULL, NULL, 'Awaiting Payment', 'Cancelled', '2027-01-06', 'Cancelled by student: ee', 0, NULL, NULL, '2026-12-01 23:28:29', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-02 00:58:33', NULL),
(36, '20261207-0001', 1, 'Others: hehe', '2023-2024', '1st Term', 'Bank Deposit (LandBank)', 150.00, NULL, NULL, NULL, 'Payment Verified', 'Claimed', '2026-12-15', '', 0, NULL, NULL, '2026-12-07 06:00:29', '2026-12-06 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-07 06:05:25', 'Super Administrator'),
(37, '20261207-0002', 11, 'Scholarship', '2026-2027', '1st Term', 'Direct Payment (Cashier)', 3000.00, NULL, NULL, NULL, 'Payment Verified', 'Claimed', '2026-12-15', 'aaa', 0, NULL, NULL, '2026-12-07 06:09:47', '2026-12-09 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-10 11:22:13', 'Super Administrator'),
(38, '20261210-0001', 11, 'Scholarship', '2024-2025', '1st Term', 'Direct Payment (Cashier)', 450.00, NULL, NULL, NULL, 'Payment Verified', 'Claimed', '2027-01-13', '', 0, NULL, NULL, '2026-12-10 08:42:01', '2026-12-09 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-10 09:45:38', 'Registrar Admin'),
(39, '20261210-0002', 1, 'Scholarship', '2025-2026', '1st Term', 'GCash', 150.00, NULL, NULL, NULL, 'Payment Verified', 'Claimed', '2026-12-17', '', 0, NULL, NULL, '2026-12-10 11:41:48', '2026-12-09 16:00:00', 4, 'Raver Bondoc', '2026-12-10 11:44:04', 'dadada', NULL, NULL, NULL, '2026-12-10 11:44:34', 'Super Administrator'),
(40, '20261210-0003', 1, 'Government Requirement', '2026-2027', '2nd Term', 'Bank Deposit (LandBank)', 100.00, NULL, NULL, NULL, 'Payment Submitted', 'Submitted', '2026-12-17', NULL, 0, NULL, NULL, '2026-12-10 11:50:22', NULL, 4, 'Raver Bondoc', '2026-12-14 12:11:07', NULL, NULL, NULL, NULL, '2026-12-14 12:11:07', NULL),
(41, '20261210-0004', 1, 'For Board Examination', '2024-2025', '2nd Term', 'GCash', 150.00, NULL, NULL, NULL, 'Payment Verified', 'Being Processed', '2026-12-15', '', 0, NULL, NULL, '2026-12-10 11:55:24', '2026-12-13 16:00:00', 4, 'Raver Bondoc', '2026-12-14 03:10:28', NULL, NULL, NULL, NULL, '2026-12-14 12:10:49', 'Registrar Admin'),
(42, '20261210-0005', 1, 'Employment', '2026-2027', '1st Term', 'GCash', 150.00, NULL, NULL, NULL, 'Payment Verified', 'Ready for Pickup', '2026-12-17', '', 0, NULL, NULL, '2026-12-10 11:59:46', '2026-12-13 16:00:00', NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-14 09:54:19', 'Super Administrator');

-- --------------------------------------------------------

--
-- Table structure for table `request_history`
--

DROP TABLE IF EXISTS `request_history`;
CREATE TABLE IF NOT EXISTS `request_history` (
  `id` int NOT NULL AUTO_INCREMENT,
  `request_id` int NOT NULL,
  `old_status` varchar(50) DEFAULT NULL,
  `new_status` varchar(50) DEFAULT NULL,
  `changed_by` varchar(100) DEFAULT NULL,
  `changed_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `notes` text,
  PRIMARY KEY (`id`),
  KEY `request_id` (`request_id`),
  KEY `changed_at` (`changed_at`)
) ENGINE=InnoDB AUTO_INCREMENT=60 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `request_history`
--

INSERT INTO `request_history` (`id`, `request_id`, `old_status`, `new_status`, `changed_by`, `changed_at`, `notes`) VALUES
(1, 26, 'Pending', 'Claimed', 'Super Administrator', '2026-09-23 19:38:42', 'Status updated by superadmin'),
(2, 27, NULL, 'Pending', 'Raver Wayne Bondoc', '2026-09-23 19:39:24', 'Request submitted by student'),
(3, 27, 'Pending', 'Claimed', 'Super Administrator', '2026-09-23 19:39:45', 'Status updated by superadmin'),
(4, 27, 'Claimed', 'Processing', 'Super Administrator', '2026-09-23 19:41:43', 'Status updated by superadmin'),
(5, 28, NULL, 'Pending', 'Raver Bondoc', '2026-10-19 17:14:30', 'Request submitted by student'),
(6, 28, 'Cancelled', 'Submitted', 'Super Administrator', '2026-11-06 01:14:42', 'payment received'),
(7, 28, '', 'Submitted', 'Super Administrator', '2026-11-06 01:15:02', 'payment received'),
(8, 27, 'Pending', 'Submitted', 'Super Administrator', '2026-11-06 01:42:08', 'ra'),
(9, 29, NULL, 'Submitted', 'Raver Wayne Bondoc', '2026-11-06 01:43:24', 'Request submitted by student'),
(10, 29, 'Pending', 'Submitted', 'Registrar Admin', '2026-11-06 01:48:28', 'unkw'),
(11, 29, 'Submitted', 'Submitted', 'Registrar Admin', '2026-11-06 01:53:30', 'unkw'),
(12, 29, 'Submitted', 'Submitted', 'Registrar Admin', '2026-11-06 01:53:43', 'ra'),
(13, 29, 'Submitted', 'Ready for Pickup', 'Registrar Admin', '2026-11-06 01:54:03', 'ra'),
(14, 29, 'Ready for Pickup', 'Claimed', 'Super Administrator', '2026-11-09 10:59:07', 'claimed'),
(15, 30, NULL, 'Submitted', 'Raveraaaaa Bondocaaaaaaaa', '2026-11-09 11:02:16', 'Request submitted by student'),
(16, 31, NULL, 'Submitted', 'Raveraaaaa Bondocaaaaaaaa', '2026-11-09 11:04:26', 'Request submitted by student'),
(17, 31, 'Submitted', 'Ready for Pickup', 'Super Administrator', '2026-11-12 09:29:56', 'unkw'),
(18, 32, NULL, 'Submitted', 'Raver Wayne Bondoc', '2026-11-12 09:37:44', 'Request submitted by student'),
(19, 33, NULL, 'Submitted', 'Raver Wayne Bondoc', '2026-12-01 01:20:45', 'Request submitted by student'),
(20, 34, NULL, 'Submitted', 'Raveraaaaa Bondocaaaaaaaa', '2026-12-01 15:31:44', 'Request submitted by student'),
(21, 35, NULL, 'Submitted', 'Raveraaaaa Bondocaaaaaaaa', '2026-12-02 07:28:29', 'Request submitted by student'),
(22, 34, 'Cancelled', 'Submitted', 'Super Administrator', '2026-12-05 15:55:17', 'submitted'),
(23, 34, 'Submitted', 'Submitted', 'Super Administrator', '2026-12-05 15:55:39', 'subm'),
(24, 34, 'Submitted', 'Ready for Pickup', 'Super Administrator', '2026-12-05 15:55:56', 'ready for pickup'),
(25, 36, NULL, 'Submitted', 'Raver Wayne Bondoc', '2026-12-07 14:00:29', 'Request submitted by student'),
(26, 33, 'Submitted', 'Claimed', 'Super Administrator', '2026-12-07 14:03:42', 'Claimed'),
(27, 36, 'Submitted', 'Claimed', 'Super Administrator', '2026-12-07 14:05:25', 'Claimed'),
(28, 37, NULL, 'Submitted', 'Raveraaaaa Bondocaaaaaaaa', '2026-12-07 14:09:47', 'Request submitted by student'),
(29, 38, NULL, 'Submitted', 'Raveraaaaa Bondocaaaaaaaa', '2026-12-10 16:42:01', 'Request submitted by student'),
(30, 38, 'Submitted', 'Claimed', 'Registrar Admin', '2026-12-10 17:45:38', 'claimed'),
(31, 25, 'Being Processed', 'Ready for Pickup', 'Registrar Admin', '2026-12-10 18:46:54', 'Document ready for pickup'),
(32, 37, 'Submitted', 'Being Processed', 'Super Administrator', '2026-12-10 19:22:07', 'a'),
(33, 37, 'Being Processed', 'Ready for Pickup', 'Super Administrator', '2026-12-10 19:22:11', 'Document ready for pickup'),
(34, 37, 'Ready for Pickup', 'Claimed', 'Super Administrator', '2026-12-10 19:22:13', 'Document claimed by student'),
(35, 32, 'Submitted', 'Submitted', 'Raver Bondoc', '2026-12-10 19:39:49', 'Cashier rejected payment: a'),
(36, 20, 'Ready for Pickup', 'Ready for Pickup', 'Raver Bondoc', '2026-12-10 19:39:52', 'Cashier rejected payment: aa'),
(37, 20, 'Ready for Pickup', 'Ready for Pickup', 'Raver Bondoc', '2026-12-10 19:39:57', 'Cashier rejected payment: aa'),
(38, 20, 'Ready for Pickup', 'Ready for Pickup', 'Raver Bondoc', '2026-12-10 19:40:00', 'Cashier verified payment'),
(39, 27, 'Submitted', 'Submitted', 'Raver Bondoc', '2026-12-10 19:40:04', 'Cashier verified payment'),
(40, 28, 'Submitted', 'Submitted', 'Raver Bondoc', '2026-12-10 19:40:07', 'Cashier verified payment'),
(41, 30, 'Submitted', 'Submitted', 'Raver Bondoc', '2026-12-10 19:40:08', 'Cashier verified payment'),
(42, 32, 'Submitted', 'Submitted', 'Raver Bondoc', '2026-12-10 19:40:11', 'Cashier verified payment'),
(43, 39, NULL, 'Submitted', 'Raver Wayne Bondoc', '2026-12-10 19:41:48', 'Request submitted by student'),
(44, 39, 'Submitted', 'Submitted', 'Raver Bondoc', '2026-12-10 19:44:04', 'Cashier verified payment (OR #dadada)'),
(45, 39, 'Submitted', 'Being Processed', 'Super Administrator', '2026-12-10 19:44:21', 'Payment verified and processing started'),
(46, 39, 'Being Processed', 'Ready for Pickup', 'Super Administrator', '2026-12-10 19:44:32', 'Document ready for pickup'),
(47, 39, 'Ready for Pickup', 'Claimed', 'Super Administrator', '2026-12-10 19:44:34', 'Document claimed by student'),
(48, 40, NULL, 'Submitted', 'Raver Wayne Bondoc', '2026-12-10 19:50:22', 'Request submitted by student'),
(49, 41, NULL, 'Submitted', 'Raver Wayne Bondoc', '2026-12-10 19:55:24', 'Request submitted by student'),
(50, 40, 'Submitted', 'Submitted', 'Raver Bondoc', '2026-12-10 19:56:38', 'Cashier rejected payment: aa'),
(51, 40, 'Submitted', 'Submitted', 'Raver Bondoc', '2026-12-10 19:56:42', 'Cashier rejected payment: rarara'),
(52, 41, 'Submitted', 'Submitted', 'Raver Bondoc', '2026-12-10 19:59:11', 'Cashier rejected payment: a'),
(53, 42, NULL, 'Submitted', 'Raver Wayne Bondoc', '2026-12-10 19:59:46', 'Request submitted by student'),
(54, 34, 'Ready for Pickup', 'Claimed', 'Super Administrator', '2026-12-14 10:31:06', 'Document claimed by student'),
(55, 42, 'Submitted', 'Being Processed', 'Registrar Admin', '2026-12-14 10:46:36', 'Payment verified and processing started'),
(56, 41, 'Submitted', 'Submitted', 'Raver Bondoc', '2026-12-14 11:10:28', 'Cashier verified payment'),
(57, 42, 'Being Processed', 'Ready for Pickup', 'Super Administrator', '2026-12-14 17:54:19', 'Document ready for pickup'),
(58, 41, 'Submitted', 'Being Processed', 'Registrar Admin', '2026-12-14 20:10:49', 'Payment verified and processing started'),
(59, 40, 'Submitted', 'Submitted', 'Raver Bondoc', '2026-12-14 20:11:07', 'Cashier verified payment');

-- --------------------------------------------------------

--
-- Table structure for table `request_items`
--

DROP TABLE IF EXISTS `request_items`;
CREATE TABLE IF NOT EXISTS `request_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `request_id` int NOT NULL,
  `document_id` int NOT NULL,
  `quantity` int DEFAULT '1',
  `unit_price` decimal(10,2) NOT NULL,
  `subtotal` decimal(10,2) NOT NULL,
  `tor_copy` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_request_id` (`request_id`),
  KEY `fk_items_document` (`document_id`)
) ENGINE=InnoDB AUTO_INCREMENT=81 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `request_items`
--

INSERT INTO `request_items` (`id`, `request_id`, `document_id`, `quantity`, `unit_price`, `subtotal`, `tor_copy`) VALUES
(1, 1, 4, 1, 150.00, 150.00, NULL),
(5, 5, 5, 1, 150.00, 150.00, NULL),
(6, 6, 4, 1, 150.00, 150.00, NULL),
(7, 6, 9, 1, 150.00, 150.00, NULL),
(8, 6, 12, 1, 150.00, 150.00, NULL),
(9, 6, 5, 1, 150.00, 150.00, NULL),
(10, 6, 6, 1, 150.00, 150.00, NULL),
(11, 7, 4, 1, 150.00, 150.00, NULL),
(12, 8, 11, 1, 150.00, 150.00, NULL),
(13, 9, 11, 1, 150.00, 150.00, NULL),
(14, 10, 18, 1, 30.00, 30.00, NULL),
(15, 11, 14, 1, 150.00, 150.00, NULL),
(16, 12, 11, 1, 150.00, 150.00, NULL),
(18, 14, 1, 1, 350.00, 350.00, NULL),
(19, 14, 3, 1, 100.00, 100.00, NULL),
(20, 14, 8, 1, 150.00, 150.00, NULL),
(21, 14, 16, 1, 920.00, 920.00, NULL),
(22, 15, 1, 1, 350.00, 350.00, NULL),
(23, 15, 9, 1, 150.00, 150.00, NULL),
(24, 16, 2, 1, 450.00, 450.00, NULL),
(25, 16, 1, 1, 350.00, 350.00, NULL),
(26, 16, 3, 1, 100.00, 100.00, NULL),
(27, 16, 7, 1, 150.00, 150.00, NULL),
(28, 16, 8, 1, 150.00, 150.00, NULL),
(29, 16, 4, 1, 150.00, 150.00, NULL),
(30, 17, 21, 1, 150.00, 150.00, NULL),
(31, 18, 21, 1, 150.00, 150.00, NULL),
(32, 19, 4, 1, 150.00, 150.00, NULL),
(33, 20, 8, 1, 150.00, 150.00, NULL),
(35, 22, 1, 1, 350.00, 350.00, NULL),
(36, 23, 2, 1, 450.00, 450.00, NULL),
(37, 24, 7, 1, 150.00, 150.00, NULL),
(38, 25, 2, 1, 450.00, 450.00, NULL),
(39, 25, 1, 1, 350.00, 350.00, NULL),
(40, 25, 7, 1, 150.00, 150.00, NULL),
(41, 25, 8, 1, 150.00, 150.00, NULL),
(42, 25, 6, 1, 150.00, 150.00, NULL),
(43, 26, 4, 1, 150.00, 150.00, NULL),
(44, 27, 4, 1, 150.00, 150.00, NULL),
(45, 28, 2, 1, 450.00, 450.00, NULL),
(46, 29, 4, 1, 150.00, 150.00, NULL),
(47, 30, 1, 1, 350.00, 350.00, NULL),
(48, 31, 8, 1, 150.00, 150.00, NULL),
(49, 32, 21, 1, 150.00, 150.00, NULL),
(50, 33, 4, 1, 150.00, 150.00, NULL),
(51, 34, 2, 1, 450.00, 450.00, '2nd Copy'),
(52, 34, 1, 1, 350.00, 350.00, '1st Copy'),
(53, 35, 2, 1, 450.00, 450.00, '1st Copy'),
(54, 35, 1, 1, 350.00, 350.00, '1st Copy'),
(55, 35, 3, 1, 100.00, 100.00, NULL),
(56, 35, 7, 1, 150.00, 150.00, NULL),
(57, 35, 8, 1, 150.00, 150.00, NULL),
(58, 35, 4, 1, 150.00, 150.00, NULL),
(59, 35, 9, 1, 150.00, 150.00, NULL),
(60, 35, 21, 1, 150.00, 150.00, NULL),
(61, 35, 12, 1, 150.00, 150.00, NULL),
(62, 35, 5, 1, 150.00, 150.00, NULL),
(63, 35, 6, 1, 150.00, 150.00, NULL),
(64, 35, 11, 1, 150.00, 150.00, NULL),
(65, 35, 10, 1, 150.00, 150.00, NULL),
(66, 35, 14, 1, 150.00, 150.00, NULL),
(67, 35, 16, 1, 920.00, 920.00, NULL),
(68, 35, 18, 1, 30.00, 30.00, NULL),
(69, 35, 19, 1, 150.00, 150.00, NULL),
(70, 35, 17, 1, 150.00, 150.00, NULL),
(71, 35, 13, 1, 200.00, 200.00, NULL),
(72, 35, 20, 1, 100.00, 100.00, NULL),
(73, 35, 15, 1, 200.00, 200.00, NULL),
(74, 36, 7, 1, 150.00, 150.00, NULL),
(75, 37, 7, 20, 150.00, 3000.00, NULL),
(76, 38, 2, 1, 450.00, 450.00, '1st Copy'),
(77, 39, 7, 1, 150.00, 150.00, NULL),
(78, 40, 3, 1, 100.00, 100.00, NULL),
(79, 41, 8, 1, 150.00, 150.00, NULL),
(80, 42, 7, 1, 150.00, 150.00, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `system_logs`
--

DROP TABLE IF EXISTS `system_logs`;
CREATE TABLE IF NOT EXISTS `system_logs` (
  `id` int NOT NULL AUTO_INCREMENT,
  `action` varchar(255) NOT NULL,
  `performed_by` varchar(100) NOT NULL,
  `performed_by_id` int DEFAULT NULL,
  `performed_by_role` enum('admin','superadmin','cashier') DEFAULT NULL,
  `target` varchar(100) DEFAULT NULL,
  `details` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=163 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `system_logs`
--

INSERT INTO `system_logs` (`id`, `action`, `performed_by`, `performed_by_id`, `performed_by_role`, `target`, `details`, `created_at`) VALUES
(2, 'Exported requests data (CSV)', 'Super Administrator', NULL, NULL, NULL, NULL, '2026-03-12 10:39:17'),
(4, 'Added new admin account', 'Super Administrator', NULL, NULL, 'raveradmin@gmail.com', NULL, '2026-03-12 11:51:58'),
(5, 'Set admin status to Inactive', 'Super Administrator', NULL, NULL, 'Admin ID 3', NULL, '2026-03-12 11:52:04'),
(6, 'Set admin status to Active', 'Super Administrator', NULL, NULL, 'Admin ID 3', NULL, '2026-03-12 11:52:06'),
(7, 'Set admin status to Inactive', 'Super Administrator', NULL, NULL, 'Admin ID 3', NULL, '2026-03-12 11:52:07'),
(8, 'Set admin status to Active', 'Super Administrator', NULL, NULL, 'Admin ID 3', NULL, '2026-03-12 11:52:08'),
(9, 'Set document ID 2 to Inactive', 'Super Administrator', NULL, NULL, 'Doc ID 2', NULL, '2026-03-12 11:52:24'),
(10, 'Set document ID 2 to Active', 'Super Administrator', NULL, NULL, 'Doc ID 2', NULL, '2026-03-12 11:52:28'),
(11, 'Deleted announcement ID 1', 'Super Administrator', NULL, NULL, NULL, NULL, '2026-03-12 11:53:12'),
(12, 'Exported requests data (CSV)', 'Super Administrator', NULL, NULL, NULL, NULL, '2026-03-12 11:53:18'),
(13, 'Exported students data (CSV)', 'Super Administrator', NULL, NULL, NULL, NULL, '2026-03-12 11:53:52'),
(14, 'Exported students data (CSV)', 'Super Administrator', NULL, NULL, NULL, NULL, '2026-03-12 11:54:09'),
(15, 'Exported revenue data (CSV)', 'Super Administrator', NULL, NULL, NULL, NULL, '2026-03-12 11:54:21'),
(16, 'Updated system settings', 'Super Administrator', NULL, NULL, NULL, NULL, '2026-03-12 11:55:15'),
(17, 'Deleted announcement ID 2', 'Super Administrator', NULL, NULL, NULL, NULL, '2026-03-12 12:23:27'),
(18, 'Set admin status to Inactive', 'Super Administrator', NULL, NULL, 'Admin ID 3', NULL, '2026-03-12 12:49:56'),
(19, 'Reset admin password', 'Super Administrator', NULL, NULL, 'Admin ID 3', NULL, '2026-03-12 12:51:05'),
(20, 'Set admin status to Active', 'Super Administrator', NULL, NULL, 'Admin ID 3', NULL, '2026-03-12 12:51:08'),
(21, 'Set admin status to Inactive', 'Super Administrator', NULL, NULL, 'Admin ID 3', NULL, '2026-03-12 12:51:34'),
(22, 'Set admin status to Active', 'Super Administrator', NULL, NULL, 'Admin ID 3', NULL, '2026-03-14 04:32:20'),
(23, 'Set admin status to Inactive', 'Super Administrator', NULL, NULL, 'Admin ID 3', NULL, '2026-03-14 04:32:23'),
(24, 'Set admin status to Active', 'Super Administrator', NULL, NULL, 'Admin ID 3', NULL, '2026-03-14 04:32:53'),
(25, 'Set admin status to Inactive', 'Super Administrator', NULL, NULL, 'Admin ID 3', NULL, '2026-03-14 04:32:58'),
(26, 'Set admin status to Active', 'Super Administrator', NULL, NULL, 'Admin ID 3', NULL, '2026-03-17 07:32:27'),
(27, 'Set document ID 2 to Inactive', 'Super Administrator', NULL, NULL, 'Doc ID 2', NULL, '2026-03-17 07:48:12'),
(28, 'Set document ID 2 to Active', 'Super Administrator', NULL, NULL, 'Doc ID 2', NULL, '2026-03-17 07:48:13'),
(29, 'Posted announcement: aaaa', 'Super Administrator', NULL, NULL, 'aaaa', NULL, '2026-03-17 07:49:21'),
(30, 'Deleted announcement ID 3', 'Super Administrator', NULL, NULL, NULL, NULL, '2026-03-17 07:49:22'),
(31, 'Exported requests data (CSV)', 'Super Administrator', NULL, NULL, NULL, NULL, '2026-03-18 02:55:41'),
(32, 'Posted announcement: Online Registration', 'Super Administrator', NULL, NULL, 'Online Registration', NULL, '2026-06-06 09:24:16'),
(33, 'Exported revenue data (CSV)', 'Super Administrator', NULL, NULL, NULL, NULL, '2026-08-31 07:17:45'),
(34, 'Approved student account', 'raver', 3, 'admin', 'User ID 5', NULL, '2026-08-31 08:56:25'),
(35, 'Exported requests data (CSV)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-08-31 09:21:15'),
(36, 'Exported requests data (CSV)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-08-31 10:13:23'),
(37, 'Updated system settings', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-08-31 10:18:00'),
(38, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-08-31 11:22:14'),
(39, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-08-31 11:23:08'),
(40, 'Uploaded PDF header image', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-08-31 11:40:31'),
(41, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-08-31 11:40:41'),
(42, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-03 02:54:57'),
(43, 'Uploaded PDF export template (png)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-03 03:02:52'),
(44, 'Exported requests data (CSV)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-03 03:02:55'),
(45, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-03 03:03:11'),
(46, 'Uploaded PDF export template (png)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-03 03:08:44'),
(47, 'Set admin status to Inactive', 'Super Administrator', 1, 'superadmin', 'Admin ID 3', NULL, '2026-09-03 03:10:21'),
(48, 'Set admin status to Active', 'Super Administrator', 1, 'superadmin', 'Admin ID 3', NULL, '2026-09-03 03:10:25'),
(49, 'Uploaded PDF export template (png)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-03 07:37:38'),
(50, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-03 07:37:42'),
(51, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-03 07:49:12'),
(52, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-03 07:49:34'),
(53, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-03 08:05:22'),
(54, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-03 08:05:45'),
(55, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-03 08:10:36'),
(56, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-03 08:12:19'),
(57, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-03 08:13:58'),
(58, 'Updated system settings', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-09 10:37:27'),
(59, 'Updated system settings', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-09 11:05:46'),
(60, 'Uploaded PDF export template (png)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-11 01:18:08'),
(61, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-11 01:18:20'),
(62, 'Uploaded PDF export template (png)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-11 01:18:37'),
(63, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-11 01:18:48'),
(64, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-11 01:20:20'),
(65, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-11 01:21:22'),
(66, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-11 01:21:43'),
(67, 'Approved student account', 'raver', 3, 'admin', 'User ID 10', NULL, '2026-09-19 04:07:16'),
(68, 'Approved student account', 'raver', 3, 'admin', 'User ID 10', NULL, '2026-09-19 04:07:23'),
(69, 'Rejected student account', 'raver', 3, 'admin', 'User ID 10', NULL, '2026-09-19 04:07:28'),
(70, 'Approved student account', 'raver', 3, 'admin', 'User ID 10', NULL, '2026-09-19 04:07:34'),
(71, 'Exported requests data (CSV)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-19 04:13:42'),
(72, 'Exported requests data (CSV)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-19 04:14:03'),
(73, 'Set admin status to Inactive', 'Super Administrator', 1, 'superadmin', 'Admin ID 3', NULL, '2026-09-19 04:16:25'),
(74, 'Set admin status to Inactive', 'Super Administrator', 1, 'superadmin', 'Admin ID 2', NULL, '2026-09-23 08:56:44'),
(75, 'Set document ID 3 to Active', 'Super Administrator', 1, 'superadmin', 'Doc ID 3', NULL, '2026-09-23 10:59:34'),
(76, 'Set document ID 14 to Active', 'Super Administrator', 1, 'superadmin', 'Doc ID 14', NULL, '2026-09-23 10:59:38'),
(77, 'Updated system settings', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-09-23 11:41:24'),
(78, 'Approved student account', 'Super Administrator', 1, 'superadmin', 'User ID 11', NULL, '2026-09-23 12:03:51'),
(79, 'Reset admin password', 'Super Administrator', 1, 'superadmin', 'Admin ID 2', NULL, '2026-09-23 12:05:23'),
(80, 'Set admin status to Active', 'Super Administrator', 1, 'superadmin', 'Admin ID 2', NULL, '2026-09-23 12:06:18'),
(81, 'Set admin status to Active', 'Super Administrator', 1, 'superadmin', 'Admin ID 3', NULL, '2026-09-23 12:06:20'),
(82, 'Updated system settings', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-10-18 10:13:19'),
(83, 'Updated system settings', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-10-18 10:13:46'),
(84, 'Exported requests data (Excel)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-10-19 05:52:52'),
(85, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-10-19 05:52:59'),
(86, 'Exported requests data (Excel)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-10-19 05:53:29'),
(87, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-10-19 05:53:34'),
(88, 'Updated system settings [Legal / Policy Pages]', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-10-19 07:30:41'),
(89, 'Exported requests data (Excel)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-10-19 09:05:05'),
(90, 'Set document ID 18 to Inactive', 'Super Administrator', 1, 'superadmin', 'Doc ID 18', NULL, '2026-10-19 09:22:26'),
(91, 'Set document ID 18 to Active', 'Super Administrator', 1, 'superadmin', 'Doc ID 18', NULL, '2026-10-19 09:22:30'),
(92, 'Set document ID 2 to Inactive', 'Super Administrator', 1, 'superadmin', 'Doc ID 2', NULL, '2026-10-19 09:22:31'),
(93, 'Set document ID 2 to Active', 'Super Administrator', 1, 'superadmin', 'Doc ID 2', NULL, '2026-10-19 13:03:34'),
(94, 'Set document ID 2 to Inactive', 'Super Administrator', 1, 'superadmin', 'Doc ID 2', NULL, '2026-10-19 13:03:37'),
(95, 'Deactivated student account', 'Super Administrator', 1, 'superadmin', 'User ID 11', NULL, '2026-10-21 02:26:32'),
(96, 'Approved student account', 'Super Administrator', 1, 'superadmin', 'User ID 11', NULL, '2026-10-21 02:26:58'),
(97, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-11-04 05:39:41'),
(98, 'Exported requests data (Excel)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-11-04 05:39:49'),
(99, 'Exported students data (Excel)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-11-04 05:39:49'),
(100, 'Exported students data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-11-04 05:39:52'),
(101, 'Updated system settings [Landing Page Content]', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-11-22 15:35:24'),
(102, 'Deactivated student account', 'Super Administrator', 1, 'superadmin', 'User ID 2', NULL, '2026-11-22 15:38:05'),
(103, 'Reactivated student account', 'Super Administrator', 1, 'superadmin', 'User ID 2', NULL, '2026-11-22 15:38:11'),
(104, 'Updated system settings [Email Notifications]', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-11-26 09:57:36'),
(105, 'Updated system settings [Notification Recipients]', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-11-26 09:57:38'),
(106, 'Updated system settings [Notification Recipients]', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-11-26 09:57:41'),
(107, 'Deactivated student account', 'Super Administrator', 1, 'superadmin', 'User ID 2', NULL, '2026-11-28 07:56:18'),
(108, 'Set document ID 2 to Active', 'Super Administrator', 1, 'superadmin', 'Doc ID 2', NULL, '2026-11-30 13:27:01'),
(109, 'Updated system settings [Payment Information]', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-12-01 07:51:19'),
(110, 'Set document ID 2 to Inactive', 'Super Administrator', 1, 'superadmin', 'Doc ID 2', NULL, '2026-12-05 07:52:10'),
(111, 'Set document ID 2 to Active', 'Super Administrator', 1, 'superadmin', 'Doc ID 2', NULL, '2026-12-05 07:52:11'),
(112, 'Updated feedback settings [General]', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-12-05 07:57:21'),
(113, 'Updated feedback settings [General]', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-12-05 07:57:25'),
(114, 'Updated request 20260919-0002 to Ready for Pickup', 'Registrar Admin', NULL, 'admin', '20260919-0002', NULL, '2026-12-10 10:46:54'),
(115, 'Added new cashier account', 'Super Administrator', NULL, 'superadmin', 'jotarodiostar@pup.edu.ph', NULL, '2026-12-10 11:08:59'),
(116, 'Updated request 20261207-0002 to Being Processed', 'Super Administrator', NULL, 'superadmin', '20261207-0002', NULL, '2026-12-10 11:22:07'),
(117, 'Updated request 20261207-0002 to Ready for Pickup', 'Super Administrator', NULL, 'superadmin', '20261207-0002', NULL, '2026-12-10 11:22:11'),
(118, 'Updated request 20261207-0002 to Claimed', 'Super Administrator', NULL, 'superadmin', '20261207-0002', NULL, '2026-12-10 11:22:13'),
(119, 'Cashier rejected payment for request 20261112-0001', 'Raver Bondoc', NULL, 'cashier', '20261112-0001', NULL, '2026-12-10 11:39:49'),
(120, 'Cashier rejected payment for request 20260831-0005', 'Raver Bondoc', NULL, 'cashier', '20260831-0005', NULL, '2026-12-10 11:39:52'),
(121, 'Cashier rejected payment for request 20260831-0005', 'Raver Bondoc', NULL, 'cashier', '20260831-0005', NULL, '2026-12-10 11:39:57'),
(122, 'Cashier verified payment for request 20260831-0005', 'Raver Bondoc', NULL, 'cashier', '20260831-0005', NULL, '2026-12-10 11:40:00'),
(123, 'Cashier verified payment for request 20260923-0001', 'Raver Bondoc', NULL, 'cashier', '20260923-0001', NULL, '2026-12-10 11:40:04'),
(124, 'Cashier verified payment for request 20261019-0001', 'Raver Bondoc', NULL, 'cashier', '20261019-0001', NULL, '2026-12-10 11:40:07'),
(125, 'Cashier verified payment for request 20261109-0001', 'Raver Bondoc', NULL, 'cashier', '20261109-0001', NULL, '2026-12-10 11:40:08'),
(126, 'Cashier verified payment for request 20261112-0001', 'Raver Bondoc', NULL, 'cashier', '20261112-0001', NULL, '2026-12-10 11:40:11'),
(127, 'Cashier verified payment for request 20261210-0002', 'Raver Bondoc', NULL, 'cashier', '20261210-0002', NULL, '2026-12-10 11:44:05'),
(128, 'Updated request 20261210-0002 to Being Processed', 'Super Administrator', NULL, 'superadmin', '20261210-0002', NULL, '2026-12-10 11:44:21'),
(129, 'Updated request 20261210-0002 to Ready for Pickup', 'Super Administrator', NULL, 'superadmin', '20261210-0002', NULL, '2026-12-10 11:44:32'),
(130, 'Updated request 20261210-0002 to Claimed', 'Super Administrator', NULL, 'superadmin', '20261210-0002', NULL, '2026-12-10 11:44:34'),
(131, 'Cashier rejected payment for request 20261210-0003', 'Raver Bondoc', NULL, 'cashier', '20261210-0003', NULL, '2026-12-10 11:56:38'),
(132, 'Cashier rejected payment for request 20261210-0003', 'Raver Bondoc', NULL, 'cashier', '20261210-0003', NULL, '2026-12-10 11:56:42'),
(133, 'Cashier rejected payment for request 20261210-0004', 'Raver Bondoc', NULL, 'cashier', '20261210-0004', NULL, '2026-12-10 11:59:11'),
(134, 'Updated request 20261201-0002 to Claimed', 'Super Administrator', NULL, 'superadmin', '20261201-0002', NULL, '2026-12-14 02:31:06'),
(135, 'Updated staff account status to Inactive', 'Super Administrator', NULL, 'superadmin', NULL, NULL, '2026-12-14 02:31:11'),
(136, 'Updated staff account status to Active', 'Super Administrator', NULL, 'superadmin', NULL, NULL, '2026-12-14 02:31:13'),
(137, 'Updated staff account status to Inactive', 'Super Administrator', NULL, 'superadmin', NULL, NULL, '2026-12-14 02:31:13'),
(138, 'Updated staff account status to Active', 'Super Administrator', NULL, 'superadmin', NULL, NULL, '2026-12-14 02:31:14'),
(139, 'Updated staff account status to Inactive', 'Super Administrator', NULL, 'superadmin', NULL, NULL, '2026-12-14 02:31:15'),
(140, 'Updated staff account status to Active', 'Super Administrator', NULL, 'superadmin', NULL, NULL, '2026-12-14 02:31:16'),
(141, 'Updated staff account status to Inactive', 'Super Administrator', NULL, 'superadmin', NULL, NULL, '2026-12-14 02:31:16'),
(142, 'Updated staff account status to Inactive', 'Super Administrator', NULL, 'superadmin', NULL, NULL, '2026-12-14 02:31:17'),
(143, 'Updated staff account status to Active', 'Super Administrator', NULL, 'superadmin', NULL, NULL, '2026-12-14 02:31:17'),
(144, 'Updated staff account status to Active', 'Super Administrator', NULL, 'superadmin', NULL, NULL, '2026-12-14 02:31:19'),
(145, 'Updated staff account status to Inactive', 'Super Administrator', NULL, 'superadmin', NULL, NULL, '2026-12-14 02:39:43'),
(146, 'Updated staff account status to Active', 'Super Administrator', NULL, 'superadmin', NULL, NULL, '2026-12-14 02:39:49'),
(147, 'Deactivated student account', 'Registrar Admin', 2, 'admin', 'User ID 3', NULL, '2026-12-14 02:45:43'),
(148, 'Updated request 20261210-0005 to Being Processed', 'Registrar Admin', NULL, 'admin', '20261210-0005', NULL, '2026-12-14 02:46:36'),
(149, 'Cashier verified payment for request 20261210-0004', 'Raver Bondoc', NULL, 'cashier', '20261210-0004', NULL, '2026-12-14 03:10:28'),
(150, 'Updated system settings [Landing Page Content]', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-12-14 03:28:24'),
(151, 'Exported requests data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-12-14 04:53:08'),
(152, 'Exported students data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-12-14 04:53:13'),
(153, 'Exported Analytics Report (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-12-14 08:29:46'),
(154, 'Updated system settings [Landing Page Content]', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-12-14 09:52:05'),
(155, 'Updated request 20261210-0005 to Ready for Pickup', 'Super Administrator', NULL, 'superadmin', '20261210-0005', NULL, '2026-12-14 09:54:19'),
(156, 'Deactivated student account', 'Super Administrator', 1, 'superadmin', 'User ID 4', NULL, '2026-12-14 10:18:18'),
(157, 'Reactivated student account', 'Super Administrator', 1, 'superadmin', 'User ID 4', NULL, '2026-12-14 11:30:30'),
(158, 'Deleted student account', 'Super Administrator', 1, 'superadmin', 'User ID 2', NULL, '2026-12-14 11:30:37'),
(159, 'Deleted student account', 'Super Administrator', 1, 'superadmin', 'User ID 3', NULL, '2026-12-14 11:30:40'),
(160, 'Exported students data (PDF)', 'Super Administrator', 1, 'superadmin', NULL, NULL, '2026-12-14 11:32:45'),
(161, 'Updated request 20261210-0004 to Being Processed', 'Registrar Admin', NULL, 'admin', '20261210-0004', '{\"old_status\":\"Submitted\",\"new_status\":\"Being Processed\",\"admin_notes\":\"\"}', '2026-12-14 12:10:49'),
(162, 'Cashier verified payment for request 20261210-0003', 'Raver Bondoc', NULL, 'cashier', '20261210-0003', NULL, '2026-12-14 12:11:07');

-- --------------------------------------------------------

--
-- Table structure for table `system_settings`
--

DROP TABLE IF EXISTS `system_settings`;
CREATE TABLE IF NOT EXISTS `system_settings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text NOT NULL,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB AUTO_INCREMENT=42 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `system_settings`
--

INSERT INTO `system_settings` (`id`, `setting_key`, `setting_value`, `updated_at`) VALUES
(1, 'school_year', '2025-2026', '2026-03-12 11:55:15'),
(2, 'office_hours', 'Monday to Friday, 8:00 AM - 5:00 PM', '2026-03-12 10:26:23'),
(3, 'office_contact', '(049) 123-4567', '2026-03-12 10:26:23'),
(4, 'office_email', 'registrar.binan@pup.edu.ph', '2026-03-12 10:26:23'),
(5, 'processing_notice', 'Processing time may vary depending on the volume of requests.', '2026-03-12 10:26:23'),
(6, 'bank_name', 'Land Bank of the Philippines', '2026-03-12 10:26:23'),
(7, 'bank_account_name', 'PUP Biñan Campus', '2026-03-12 10:26:23'),
(8, 'bank_account_number', '1234-5678-90', '2026-03-12 10:26:23'),
(9, 'maintenance_mode', '0', '2026-03-12 10:26:23'),
(10, 'pdf_header_image', 'pdf_header_1789089517.png', '2026-09-11 01:18:37'),
(18, 'smtp_from_name', 'PUP e-DocuServe', '2026-08-31 10:14:02'),
(19, 'smtp_from_email', 'raverwayne123@gmail.com', '2026-09-23 11:41:24'),
(20, 'pdf_footer_image', 'pdf_footer_1788421058.png', '2026-09-03 07:37:38'),
(21, 'landing_tagline', 'Request, Pay, Submit the Requirements, Monitor, and Claim.', '2026-12-14 03:28:24'),
(22, 'landing_advisory_title', 'Advisory to Our Clients', '2026-10-18 10:13:46'),
(23, 'landing_advisory_body', 'As part of our monitoring and evaluation, and to improve the quality of our system and services, all requests in the PUP e-DocuServe with incomplete and invalid requirements shall be automatically deleted after 90 days of noncompliance. Please be advised that the deletion from the system may be done without prior notice or approval from the requesting client.\r\n\r\nPlease be guided accordingly.', '2026-10-18 10:13:19'),
(24, 'landing_howto_title', 'How to Submit Your Document Request', '2026-10-18 10:13:46'),
(25, 'landing_howto_steps', 'Register and complete your profile.\r\nClick New Request and select your documents.\r\nChoose your payment method (Direct Payment at the Cashier, GCash, or Bank Deposit), then upload your proof of payment and your stamped official receipt.\r\nMonitor your request status through email notifications and your dashboard.\r\nClaim your documents at the Registrar\'s Office.', '2026-12-14 09:52:05'),
(26, 'landing_instructions_steps', 'Register and verify your email. Once the Registrar approves your account, you can log in.\r\nGo to New Request, select your documents, choose a payment method (Direct Payment, GCash, or Bank Deposit), and confirm your order.\r\nPay using your chosen method. For GCash or Bank Deposit, go to the Cashier\'s Office with your proof of payment to receive a stamped official receipt.\r\nUpload your proof of payment (GCash screenshot or bank deposit slip) in the Requests tab.\r\nUpload your stamped official receipt to complete your payment submission.\r\nThe Registrar will verify your payment. You will be notified by email at each status update.\r\nOnce your documents are ready, you will receive a Ready for Pickup email notification.\r\nVisit the Registrar\'s Office with a valid ID and your control number to claim your documents.', '2026-12-14 09:52:05'),
(27, 'landing_instructions_note', 'Requests with incomplete or invalid requirements will be automatically deleted after 90 days of noncompliance.', '2026-10-18 09:58:46'),
(29, 'terms_of_use', 'By using PUP e-DocuServe, you agree to use this system solely for legitimate document requests as a student of Polytechnic University of the Philippines - Binan Campus. Misuse of the system, submission of false information, or unauthorized access may result in disciplinary action.', '2026-10-18 16:09:21'),
(30, 'privacy_statement', 'PUP e-DocuServe collects personal information solely for the purpose of processing document requests. Your information is kept confidential and is not shared with third parties. Data is stored securely and accessed only by authorized Registrar staff.', '2026-10-18 16:09:21'),
(31, 'gcash_number', '09000000000', '2026-12-01 07:51:19'),
(32, 'gcash_qr_path', '', '2026-11-05 17:51:06'),
(33, 'notification_recipients', '', '2026-11-05 17:51:06'),
(34, 'notify_on_new_request', '0', '2026-11-26 09:57:41'),
(35, 'last_stale_purge', '2026-12-14', '2026-12-14 02:30:23'),
(36, 'form_header_image', 'pup_letterhead_from_docx.png', '2026-11-30 13:06:24'),
(37, 'form_footer_image', 'pup_letterhead_footer.png', '2026-11-30 13:06:24'),
(38, 'form_title', 'Registrar\'s Office Request Form', '2026-11-30 13:06:24'),
(39, 'form_privacy_notice', 'We respect and value your rights as a data subject, under the Data Privacy Act (DPA), PUP Biñan Campus is committed to protecting the personal data you provide in accordance with the requirements of the DPA and its IRR. In this regard, PUP implement reasonable and appropriate security measures to maintain the confidentiality, integrity and availability of your personal data.', '2026-11-30 13:06:24'),
(40, 'term_list', '1st Term,2nd Term', '2026-11-30 13:06:24'),
(41, 'feedback_mode', 'automatic', '2026-12-05 07:57:25');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
CREATE TABLE IF NOT EXISTS `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `student_number` varchar(20) DEFAULT NULL,
  `last_name` varchar(100) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `suffix` varchar(20) DEFAULT NULL,
  `email` varchar(150) NOT NULL,
  `password` varchar(255) NOT NULL,
  `reset_token` varchar(64) DEFAULT NULL,
  `reset_token_expires` datetime DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `address` text,
  `mobile_number` varchar(20) DEFAULT NULL,
  `phone_number` varchar(20) DEFAULT NULL,
  `course` varchar(150) DEFAULT NULL,
  `year_admitted` year DEFAULT NULL,
  `date_of_graduation` year DEFAULT NULL,
  `admitted_as` enum('New Freshman','Transferee','Cross Enrollee') DEFAULT 'New Freshman',
  `program_status` enum('Undergraduate','Graduate') DEFAULT 'Undergraduate',
  `high_school` varchar(200) DEFAULT NULL,
  `hs_year_grad` year DEFAULT NULL,
  `elementary` varchar(200) DEFAULT NULL,
  `elem_year_grad` year DEFAULT NULL,
  `profile_photo` varchar(255) DEFAULT NULL,
  `verification_status` enum('Pending Verification','Active','Rejected','Deactivated','Deleted') NOT NULL DEFAULT 'Pending Verification',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `student_number` (`student_number`),
  KEY `idx_verification_status` (`verification_status`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `student_number`, `last_name`, `first_name`, `middle_name`, `suffix`, `email`, `password`, `reset_token`, `reset_token_expires`, `date_of_birth`, `address`, `mobile_number`, `phone_number`, `course`, `year_admitted`, `date_of_graduation`, `admitted_as`, `program_status`, `high_school`, `hs_year_grad`, `elementary`, `elem_year_grad`, `profile_photo`, `verification_status`, `created_at`, `updated_at`) VALUES
(1, '2023-00061-BN-0', 'Bondoc', 'Raver Wayne', 'n.a', NULL, 'raverwayne123@gmail.com', '$2y$10$2FpuOFlwCrsm9MIh1InTtuZFKOXMqi5kdUzBAyyhoCU2BXwSOuB.K', NULL, NULL, '2005-10-10', 'B19 L12 Lotus St/ Brgy. San Francisco(Halang) Binan, Laguna 4024', '09089236412', 'N/A', 'BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY', '2023', '2026', 'New Freshman', 'Undergraduate', 'Pacita Complex Senior High School', '2022', 'Rosario Complex Elementary School', '2017', 'user_1_1773313298.png', 'Active', '2026-03-12 05:25:03', '2026-11-28 13:39:45'),
(2, '2023-00060-BN-0', 'Timbas', 'Althea', NULL, NULL, 'althea123@gmail.com', '$2y$10$skhZteHmn6dWuvovPHLITumrvgk8VwHsX08W7KtloAsxvgBvceLcW', NULL, NULL, '2004-12-12', 'B6 L7 Brainrot St. Brgy. Langkiwa Binan, Laguna 4024', '123456789', 'N/A', 'BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY', '2023', NULL, 'New Freshman', 'Undergraduate', 'di ko alam', '2022', 'di ko alam', '2017', NULL, 'Deleted', '2026-03-17 12:59:00', '2026-12-14 11:30:37'),
(3, '2023-00059-BN-0', 'Bautista', 'Steffanie', 'Pangilinan', NULL, 'steffanie123@gmail.com', '$2y$10$2xDccV8AHrpbcj9VUuY2eexUhBGjapzji.jKbhQzn2Bi.3Y5UDfKi', NULL, NULL, '2004-12-08', 'B0 L8 haha St. Brgy. Langkiwa Binan, Laguna 4024', '123456789', 'N/A', 'BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY', '2023', NULL, 'New Freshman', 'Undergraduate', 'Lyceum De Sto. Tomas De Aquinas', '2022', 'San Vincent Elementary School', '2017', 'user_3_1773752795.jpg', 'Deleted', '2026-03-17 13:04:24', '2026-12-14 11:30:40'),
(4, '2023-00001-BN-0', 'Bondoc', 'Raver Wayne', NULL, NULL, 'ravertest123@gmail.com', '$2y$10$x/A7W5tr1R2PxU6vtvYxSui5sbdDjDx2vGXvOpBN3UW4KP5ffaFOS', NULL, NULL, '2005-10-10', 'adadadadadaddadaadd', '123456', 'N/A', 'BACHELOR OF SCIENCE IN COMPUTER ENGINEERING', '2022', NULL, 'New Freshman', 'Undergraduate', 'Lyceum De Sto. Tomas De Aquinas', '2021', 'di ko alam', '2013', NULL, 'Active', '2026-06-19 11:38:38', '2026-12-14 11:30:30'),
(10, '2023-00067-BN-0', 'Bondoc', 'Raver Wayne', 'n/a', NULL, 'raverwayne12345@gmail.com', '$2y$10$21CuU1j/ulcGkJpsvJlc0OEVbCH6PlyM5bMUwWTVVf6NohaOQFwNC', NULL, NULL, '2026-09-19', 'AAAAAAAAAAAAAAAA', '09089236412', NULL, 'BACHELOR OF ELEMENTARY EDUCATION', '2011', NULL, 'New Freshman', 'Graduate', 'adadadad', '2011', 'dadadad', '2010', NULL, 'Active', '2026-09-19 03:51:04', '2026-09-19 04:07:34'),
(11, '2023-00068-BN-0', 'Bondocaaaaaaaa', 'Raveraaaaa', 'n/a', NULL, 'krazyjojo000@gmail.com', '$2y$10$LIi75Y9naYOj8FAeuFWHfeGSrz9ssN6xBfpv/Pd3gDevWhoRjgL2C', NULL, NULL, '2005-10-23', 'Barangay Zapote, Biñan, Laguna', '09089236412', NULL, 'DIPLOMA IN INFORMATION TECHNOLOGY', '2022', '2026', 'New Freshman', 'Undergraduate', 'adadadad', '2008', 'dadadad', '2008', NULL, 'Active', '2026-09-23 12:02:16', '2026-11-30 13:25:58');

--
-- Constraints for dumped tables
--

--
-- Constraints for table `feedback`
--
ALTER TABLE `feedback`
  ADD CONSTRAINT `fk_fb_request` FOREIGN KEY (`request_id`) REFERENCES `requests` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `feedback_answers`
--
ALTER TABLE `feedback_answers`
  ADD CONSTRAINT `fk_fa_feedback` FOREIGN KEY (`feedback_id`) REFERENCES `feedback` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_fa_question` FOREIGN KEY (`question_id`) REFERENCES `feedback_questions` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `requests`
--
ALTER TABLE `requests`
  ADD CONSTRAINT `fk_requests_admin` FOREIGN KEY (`processed_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_requests_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `request_history`
--
ALTER TABLE `request_history`
  ADD CONSTRAINT `fk_history_request` FOREIGN KEY (`request_id`) REFERENCES `requests` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `request_items`
--
ALTER TABLE `request_items`
  ADD CONSTRAINT `fk_items_document` FOREIGN KEY (`document_id`) REFERENCES `documents` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_items_request` FOREIGN KEY (`request_id`) REFERENCES `requests` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

-- --------------------------------------------------------

--
-- Table structure for table `account_recovery_requests`
--

CREATE TABLE IF NOT EXISTS `account_recovery_requests` (
  `id` int NOT NULL AUTO_INCREMENT,
  `last_name` varchar(100) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `student_number` varchar(20) DEFAULT NULL,
  `date_of_birth` date NOT NULL,
  `course` varchar(150) DEFAULT NULL,
  `year_admitted` year DEFAULT NULL,
  `contact_email` varchar(150) NOT NULL,
  `concern` text,
  `ip_address` varchar(45) DEFAULT NULL,
  `status` enum('Pending','Resolved','Rejected') DEFAULT 'Pending',
  `resolved_by` varchar(200) DEFAULT NULL,
  `resolved_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_recovery_status` (`status`),
  KEY `idx_recovery_ip_time` (`ip_address`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
