-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Mar 11, 2026 at 09:23 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `ssr_kpi`
--

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `departments`
--

INSERT INTO `departments` (`id`, `name`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'การเงินและบัญชี', 1, '2026-02-10 10:57:42', '2026-02-10 10:57:42'),
(2, 'IT', 1, '2026-02-11 10:57:56', '2026-02-12 14:12:40'),
(3, 'RM', 1, '2026-02-11 10:59:28', '2026-02-11 10:59:28'),
(5, 'AHB', 1, '2026-03-02 09:35:29', '2026-03-02 09:35:29'),
(7, 'PCT / CT', 1, '2026-03-11 14:49:24', '2026-03-11 14:49:24'),
(8, 'ENV', 1, '2026-03-11 14:49:32', '2026-03-11 14:49:32'),
(9, 'CRCC', 1, '2026-03-11 14:49:39', '2026-03-11 14:49:39'),
(10, 'PTC', 1, '2026-03-11 14:49:44', '2026-03-11 14:49:44'),
(11, 'ICC', 1, '2026-03-11 14:49:52', '2026-03-11 14:49:52'),
(12, 'IM', 1, '2026-03-11 14:49:59', '2026-03-11 14:49:59'),
(13, 'HRD', 1, '2026-03-11 14:50:10', '2026-03-11 14:50:10'),
(14, 'องค์กรแพทย์', 1, '2026-03-11 14:50:17', '2026-03-11 14:50:17'),
(15, 'องค์กรพยาบาล', 1, '2026-03-11 14:50:23', '2026-03-11 14:50:23'),
(16, 'DSC', 1, '2026-03-11 14:50:28', '2026-03-11 14:50:28'),
(17, 'CT จิตเวชสารเสพติด', 1, '2026-03-11 14:50:34', '2026-03-11 14:50:34'),
(18, 'ยุทธศาสตร์และแผนงาน', 1, '2026-03-11 14:50:42', '2026-03-11 14:50:42');

-- --------------------------------------------------------

--
-- Table structure for table `kpis`
--

CREATE TABLE `kpis` (
  `id` int(10) UNSIGNED NOT NULL,
  `kpi_name` varchar(255) NOT NULL,
  `unit` varchar(50) NOT NULL,
  `value_type` enum('COUNT','RATE') NOT NULL DEFAULT 'COUNT',
  `tracking_type` enum('REALTIME','MONTHLY','H6','H12') NOT NULL,
  `department_id` int(10) UNSIGNED NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `kpis`
--

INSERT INTO `kpis` (`id`, `kpi_name`, `unit`, `value_type`, `tracking_type`, `department_id`, `is_active`, `created_at`, `updated_at`) VALUES
(22, 'อัตราส่วนเงินสด (Cash ratio)', 'คะแนน', 'COUNT', 'H6', 1, 1, '2026-03-11 14:58:00', '2026-03-11 14:58:00'),
(23, 'ร้อยละความสำเร็จในการจัดทำรายงานการประเมินคุณภาพการบัญชีภาครัฐ (GAQA) ให้มีความถูกต้องและทันเวลาที่กำหนด', 'ร้อยละ', 'RATE', 'H12', 1, 1, '2026-03-11 14:58:41', '2026-03-11 14:58:41'),
(24, 'ร้อยละการเบิกจ่ายเงินงบประมาณรายจ่ายงบดำเนินงานและงบลงทุน', 'ร้อยละ', 'RATE', 'H6', 1, 1, '2026-03-11 14:59:50', '2026-03-11 14:59:50'),
(25, 'ร้อยละของผู้ป่วยจิตเวชยุ่งยากซับซ้อน สามารถใช้ชีวิตใน ชุมชนได้นานเกิน 1 ปี', 'ร้อยละ', 'RATE', 'H6', 5, 1, '2026-03-11 15:00:30', '2026-03-11 15:00:30'),
(26, 'ผู้ป่วยที่ Refer back ได้รับการดูแลต่อเนื่องใน โรงพยาบาลใกล้บ้านตามสิทธิ์', 'ร้อยละ', 'RATE', 'H6', 5, 1, '2026-03-11 15:01:16', '2026-03-11 15:01:16'),
(27, 'ร้อยละความพึงพอใจของผู้ป่วยนอก (ภาพรวม)', 'ร้อยละ', 'RATE', 'MONTHLY', 9, 1, '2026-03-11 15:01:52', '2026-03-11 15:01:52'),
(28, 'ร้อยละความพึงพอใจของผู้ป่วยใน (ภาพรวม)', 'ร้อยละ', 'RATE', 'MONTHLY', 9, 1, '2026-03-11 15:02:34', '2026-03-11 15:02:34'),
(29, 'ร้อยละของผู้ป่วยจิตเวชสารเสพติดที่ได้รับการบำบัดรักษา และได้รับการดูแลต่อเนื่อง ไม่กลับไปเสพซ้ำภายใน 90 วัน', 'ร้อยละ', 'RATE', 'MONTHLY', 17, 1, '2026-03-11 15:03:13', '2026-03-11 15:03:13'),
(30, 'ร้อยละของผู้ป่วยสมองเสื่อมที่มีปัญหาพฤติกรรมและจิตใจ (BPSD)ได้รับการดูแลตามระบบมาตรฐานด้านจิตใจและสังคม และมีผลลัพธ์ที่ดีขึ้น', 'ร้อยละ', 'RATE', 'MONTHLY', 16, 1, '2026-03-11 15:03:50', '2026-03-11 15:03:50'),
(31, 'ร้อยละของเครื่องมือทางคลินิกที่กำหนดให้มีการสอบเทียบค่า มาตรฐาน ผ่านการสอบเทียบตามเกณฑ์ที่กำหนด', 'ร้อยละ', 'RATE', 'H12', 8, 1, '2026-03-11 15:04:24', '2026-03-11 15:04:24'),
(32, 'ร้อยละการพัฒนากำลังคน ความเชี่ยวชาญ สมรรถนะ ทักษะวิชาชีพเพื่อให้องค์กรบรรลุผลสำเร็จ', 'ร้อยละ', 'RATE', 'MONTHLY', 13, 1, '2026-03-11 15:04:56', '2026-03-11 15:04:56'),
(33, 'จำนวนอุบัติการณ์การระบาดของโรคติดเชื้อในโรงพยาบาล', 'ครั้ง', 'COUNT', 'MONTHLY', 11, 1, '2026-03-11 15:05:33', '2026-03-11 15:05:33'),
(34, 'จำนวนอุบัติการณ์การติดเชื้อจากการปฏิบัติงานในบุคลากร', 'ครั้ง', 'COUNT', 'MONTHLY', 11, 1, '2026-03-11 15:06:14', '2026-03-11 15:06:14'),
(35, 'ระดับความสำเร็จในการพัฒนาคุณภาพระบบเทคโนโลยี สารสนเทศตามมาตรฐาน HAIT (Level 1)', 'ร้อยละ', 'RATE', 'H6', 12, 1, '2026-03-11 15:07:06', '2026-03-11 15:07:06'),
(36, 'ร้อยละการตอบสนองด้านข้อมูลสารสนเทศถูกต้อง ครบถ้วน และทันเวลา', 'ร้อยละ', 'RATE', 'MONTHLY', 12, 1, '2026-03-11 15:07:38', '2026-03-11 15:07:38'),
(37, 'ระดับความสำเร็จในการบริหารจัดการภัยคุกคามทางไซเบอร์', 'คะแนน', 'COUNT', 'MONTHLY', 2, 1, '2026-03-11 15:08:23', '2026-03-11 15:08:23'),
(38, 'ระดับความสำเร็จของแผนทรัพยากรบุคคล (HR Plan Success )', 'คะแนน', 'COUNT', 'H6', 15, 1, '2026-03-11 15:09:15', '2026-03-11 15:09:15'),
(39, 'ระดับความสำเร็จในการกำกับดูแลวิชาชีพพยาบาลการพยาบาล', 'คะแนน', 'COUNT', 'H6', 15, 1, '2026-03-11 15:09:46', '2026-03-11 15:09:46'),
(40, 'ร้อยละของการรับกลับเข้าโรงพยาบาลผู้ป่วย 4 กลุ่มโรคสำคัญ ภายใน 28 วัน โดยไม่ได้วางแผน (unplanned re-admission)', 'ร้อยละ', 'RATE', 'MONTHLY', 7, 1, '2026-03-11 15:10:47', '2026-03-11 15:10:47'),
(41, 'จำนวนผู้ป่วยรับส่งต่อ(refer in) ที่เกิดภาวะแทรกซ้อนระดับ รุนแรงหลังรับไว้ภายใน 48 ชั่วโมง', 'ครั้ง', 'COUNT', 'MONTHLY', 7, 1, '2026-03-11 15:11:28', '2026-03-11 15:11:28'),
(42, 'ร้อยละความคลาดเคลื่อนทางยาระดับ E ขึ้นไปได้รับการแก้ไข ภายใน 24 ชั่วโมง หลังได้รับรายงานความเสี่ยง', 'ร้อยละ', 'RATE', 'MONTHLY', 10, 1, '2026-03-11 15:11:56', '2026-03-11 15:11:56'),
(43, 'ร้อยละการเกิดแพ้ยาซ้ำ ระดับ C ขึ้นไปได้รับการแก้ไขภายใน 24 ชั่วโมง หลังได้รับรายงานความเสี่ยง', 'ร้อยละ', 'RATE', 'MONTHLY', 10, 1, '2026-03-11 15:12:27', '2026-03-11 15:12:27'),
(44, 'จำนวนอุบัติการณ์การเกิด Zero Event และ Harm Free Care', 'ครั้ง', 'COUNT', 'REALTIME', 3, 1, '2026-03-11 15:13:02', '2026-03-11 15:13:02'),
(45, 'จำนวนอุบัติการณ์ความเสี่ยงที่มีความรุนแรงระดับปานกลาง ขึ้นไป (E up, 3 up) ที่เกิดอุบัติการณ์ซ้ำ', 'ครั้ง', 'COUNT', 'MONTHLY', 3, 1, '2026-03-11 15:14:08', '2026-03-11 15:14:08'),
(46, 'จำนวนอุบัติการณ์การวินิจฉัยโรคคลาดเคลื่อน (Diagnosis Error) ที่มีความรุนแรงระดับ E ขึ้นไป', 'ครั้ง', 'COUNT', 'MONTHLY', 14, 1, '2026-03-11 15:14:43', '2026-03-11 15:14:43'),
(47, 'ร้อยละของข้อร้องเรียนที่ได้ดำเนินการตามแนวทางที่กำหนด', 'ร้อยละ', 'RATE', 'MONTHLY', 9, 1, '2026-03-11 15:17:04', '2026-03-11 15:17:04');

-- --------------------------------------------------------

--
-- Table structure for table `kpi_due_rules`
--

CREATE TABLE `kpi_due_rules` (
  `id` int(10) UNSIGNED NOT NULL,
  `kpi_id` int(10) UNSIGNED NOT NULL,
  `eval_type` enum('MONTHLY','HALF','FULL') NOT NULL DEFAULT 'MONTHLY',
  `due_day` tinyint(3) UNSIGNED NOT NULL,
  `due_offset` enum('NEXT_PERIOD','END_PERIOD') NOT NULL,
  `alert_before_days` tinyint(3) UNSIGNED NOT NULL DEFAULT 3,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `kpi_due_rules`
--

INSERT INTO `kpi_due_rules` (`id`, `kpi_id`, `eval_type`, `due_day`, `due_offset`, `alert_before_days`, `is_active`, `created_at`) VALUES
(16, 22, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 14:58:00'),
(17, 23, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 14:58:41'),
(18, 24, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 14:59:50'),
(19, 25, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:00:30'),
(20, 26, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:01:16'),
(21, 27, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:01:52'),
(22, 28, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:02:34'),
(23, 29, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:03:13'),
(24, 30, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:03:50'),
(25, 31, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:04:24'),
(26, 32, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:04:56'),
(27, 33, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:05:33'),
(28, 34, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:06:14'),
(29, 35, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:07:06'),
(30, 36, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:07:38'),
(31, 37, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:08:23'),
(32, 38, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:09:15'),
(33, 39, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:09:46'),
(34, 40, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:10:47'),
(35, 41, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:11:28'),
(36, 42, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:11:56'),
(37, 43, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:12:27'),
(38, 45, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:14:08'),
(39, 46, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:14:43'),
(40, 47, 'MONTHLY', 5, 'NEXT_PERIOD', 3, 1, '2026-03-11 15:17:04');

-- --------------------------------------------------------

--
-- Table structure for table `kpi_entries`
--

CREATE TABLE `kpi_entries` (
  `id` int(10) UNSIGNED NOT NULL,
  `kpi_id` int(10) UNSIGNED NOT NULL,
  `period_type` enum('MONTHLY','H6','H12','HALF','FULL') NOT NULL,
  `period_start` date NOT NULL,
  `period_end` date NOT NULL,
  `value` decimal(18,4) DEFAULT NULL,
  `created_by` int(10) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `period_key` varchar(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `kpi_entry_threshold_results`
--

CREATE TABLE `kpi_entry_threshold_results` (
  `id` int(10) UNSIGNED NOT NULL,
  `entry_id` int(10) UNSIGNED NOT NULL,
  `threshold_id` int(10) UNSIGNED NOT NULL,
  `threshold_key` char(36) NOT NULL,
  `is_pass` tinyint(1) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `kpi_entry_values`
--

CREATE TABLE `kpi_entry_values` (
  `id` int(10) UNSIGNED NOT NULL,
  `entry_id` int(10) UNSIGNED NOT NULL,
  `threshold_id` int(10) UNSIGNED NOT NULL,
  `threshold_key` char(36) NOT NULL,
  `value` decimal(18,4) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `kpi_names`
--

CREATE TABLE `kpi_names` (
  `id` int(10) UNSIGNED NOT NULL,
  `kpi_id` int(10) UNSIGNED NOT NULL,
  `fiscal_year_th` int(11) NOT NULL,
  `display_name` varchar(255) NOT NULL,
  `updated_by` int(10) UNSIGNED DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `kpi_realtime_events`
--

CREATE TABLE `kpi_realtime_events` (
  `id` int(10) UNSIGNED NOT NULL,
  `kpi_id` int(10) UNSIGNED NOT NULL,
  `threshold_id` int(10) UNSIGNED DEFAULT NULL,
  `threshold_key` char(36) DEFAULT NULL,
  `event_datetime` datetime NOT NULL,
  `value` decimal(18,4) NOT NULL DEFAULT 1.0000,
  `detail` text DEFAULT NULL,
  `created_by` int(10) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `kpi_realtime_monthly_summary`
--

CREATE TABLE `kpi_realtime_monthly_summary` (
  `kpi_id` int(10) UNSIGNED NOT NULL,
  `threshold_id` int(10) UNSIGNED NOT NULL,
  `threshold_key` char(36) NOT NULL DEFAULT '',
  `month_key` char(7) NOT NULL,
  `sum_value` decimal(18,4) NOT NULL DEFAULT 0.0000,
  `event_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `kpi_thresholds`
--

CREATE TABLE `kpi_thresholds` (
  `id` int(10) UNSIGNED NOT NULL,
  `kpi_id` int(10) UNSIGNED NOT NULL,
  `threshold_key` char(36) NOT NULL,
  `threshold_name` varchar(255) DEFAULT NULL,
  `pass_operator` enum('>','>=','<','<=','=') NOT NULL,
  `half_value` decimal(12,4) DEFAULT NULL,
  `full_value` decimal(12,4) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `kpi_thresholds`
--

INSERT INTO `kpi_thresholds` (`id`, `kpi_id`, `threshold_key`, `threshold_name`, `pass_operator`, `half_value`, `full_value`, `is_active`, `created_at`, `updated_at`) VALUES
(76, 22, '93b9be7e-1142-4b41-9087-98d679013133', 'อัตราส่วนเงินสด (Cash ratio)', '>=', 1.0000, 1.0000, 1, '2026-03-11 14:58:00', '2026-03-11 14:58:00'),
(77, 23, '0a8eab45-2726-40a0-9682-a967a1c74784', 'ร้อยละความสำเร็จ', '>=', NULL, 100.0000, 1, '2026-03-11 14:58:41', '2026-03-11 14:58:41'),
(78, 24, '904f0aa1-7c29-429a-b481-a476a9960d3e', 'ร้อยละการเบิกจ่ายเงินงบประมาณรายจ่ายงบดำเนินงานสำหรับหน่วยงานที่ไม่มีงบลงทุน', '>=', 45.0000, 95.0000, 1, '2026-03-11 14:59:50', '2026-03-11 14:59:50'),
(79, 24, '8aeec6ec-d072-4c7b-ba3e-da174343fcab', 'ร้อยละการเบิกจ่ายเงินงบประมาณรายจ่ายงบดำเนินงานสำหรับหน่วยงานที่มีงบลงทุน', '>=', 45.0000, 95.0000, 1, '2026-03-11 14:59:50', '2026-03-11 14:59:50'),
(80, 24, 'e538d378-fa31-4075-8366-45e8306a3235', 'ร้อยละการเบิกจ่ายเงินงบประมาณงบลงทุน สำหรับหน่วยงานที่มีงบลงทุน', '>=', 35.0000, 80.0000, 1, '2026-03-11 14:59:50', '2026-03-11 14:59:50'),
(81, 25, 'c5e896ff-4067-4554-8d05-ea453588a347', 'เป้าหมาย', '>=', 60.0000, 60.0000, 1, '2026-03-11 15:00:30', '2026-03-11 15:00:30'),
(82, 26, '13f24065-bb59-4cfa-af08-111f3ecd3b0a', 'ร้อยละผู้ป่วยที่ Refer back', '>=', 95.0000, 95.0000, 1, '2026-03-11 15:01:16', '2026-03-11 15:01:16'),
(83, 27, 'ab01403f-fbd2-4593-9d6d-4070d8c29aa0', 'ร้อยละความพึงพอใจของผู้ป่วยนอก', '>=', 90.0000, 90.0000, 1, '2026-03-11 15:01:52', '2026-03-11 15:01:52'),
(84, 28, 'af35b089-e8d4-4f4a-b009-530aa3385d20', 'ร้อยละความพึงพอใจของผู้ป่วยใน', '>=', 90.0000, 90.0000, 1, '2026-03-11 15:02:34', '2026-03-11 15:02:34'),
(85, 29, 'f33898fc-1fb9-4524-9ab5-5e565b474461', 'เป้าหมาย', '>=', 90.0000, 90.0000, 1, '2026-03-11 15:03:13', '2026-03-11 15:03:13'),
(86, 30, '0e5d0df9-5b08-41cf-80c2-a4a4fa778f13', 'เป้าหมาย', '>=', 80.0000, 80.0000, 1, '2026-03-11 15:03:50', '2026-03-11 15:03:50'),
(87, 31, '5a3c24d4-7045-47e6-8165-e9fcffce68c0', 'ค่าเป้าหมาย', '>=', NULL, 91.0000, 1, '2026-03-11 15:04:24', '2026-03-11 15:04:24'),
(88, 32, '5e66beb9-9029-43eb-8158-0e827cd58910', 'ค่าเป้าหมาย', '>=', 80.0000, 80.0000, 1, '2026-03-11 15:04:56', '2026-03-11 15:04:56'),
(89, 33, '7164bdca-eb3f-4923-9244-a91134749dc8', 'ค่าเป้าหมาย', '=', 0.0000, 0.0000, 1, '2026-03-11 15:05:33', '2026-03-11 15:05:33'),
(90, 34, '6e5b83f9-f3e8-498b-aa77-bc9113622b62', 'ค่าเป้าหมาย', '=', 0.0000, 0.0000, 1, '2026-03-11 15:06:14', '2026-03-11 15:06:14'),
(91, 35, '8d8c3769-aa8c-4b54-a4d2-5d333e0edf54', 'เป้าหมาย', '>=', 90.0000, 90.0000, 1, '2026-03-11 15:07:06', '2026-03-11 15:07:06'),
(92, 36, 'ee0e3fe7-cb3e-4e82-b65e-f3f60159d72a', 'ค่าเป้าหมาย', '>=', 90.0000, 90.0000, 1, '2026-03-11 15:07:38', '2026-03-11 15:07:38'),
(93, 37, '1315c1cc-d233-4eb8-baa6-f328c2d53f0d', 'ระดับคะแนน', '=', 5.0000, 5.0000, 1, '2026-03-11 15:08:23', '2026-03-11 15:08:23'),
(94, 38, 'f18de064-3335-4a7e-b84a-ae0197e25d09', 'ระดับคะแนน', '>=', 4.5100, 4.5100, 1, '2026-03-11 15:09:15', '2026-03-11 15:09:15'),
(95, 39, '8823a661-6b4a-4995-8b3a-442fefd76325', 'ระดับคะแนน', '>=', 4.5100, 4.5100, 1, '2026-03-11 15:09:46', '2026-03-11 15:09:46'),
(96, 40, '7f5249fc-1a20-4023-af40-4ba90fc2865e', 'ค่าเป้าหมาย', '<=', 3.0000, 3.0000, 1, '2026-03-11 15:10:47', '2026-03-11 15:10:47'),
(97, 41, '2ddb0e97-bf85-402e-b0df-6b4af6bf4114', 'ค่าเป้าหมาย', '=', 0.0000, 0.0000, 1, '2026-03-11 15:11:28', '2026-03-11 15:11:28'),
(98, 42, '9feba707-0087-4665-b49f-7ab0a853bd91', 'ค่าเป้าหมาย', '>=', 91.0000, 91.0000, 1, '2026-03-11 15:11:56', '2026-03-11 15:11:56'),
(99, 43, 'a7d3ed43-e0e4-402e-be83-fdf8b66f22ca', 'ค่าเป้าหมาย', '>=', 91.0000, 91.0000, 1, '2026-03-11 15:12:27', '2026-03-11 15:21:45'),
(100, 44, '05b1d4df-1fdd-441f-8629-47dc38a860b8', 'จำนวนอุบัติการณ์การเกิด Zero Event', '=', 0.0000, 0.0000, 1, '2026-03-11 15:13:02', '2026-03-11 15:13:43'),
(102, 44, '793ce759-8baa-428f-bcca-a77c492a7dc4', 'จำนวนอุบัติการณ์การเกิด Harm Free Care', '=', 0.0000, 0.0000, 1, '2026-03-11 15:13:43', '2026-03-11 15:13:43'),
(103, 45, 'c3176fd9-cb79-4981-9265-d447d93f60e9', 'ค่าเป้าหมาย', '=', 0.0000, 0.0000, 1, '2026-03-11 15:14:08', '2026-03-11 15:14:08'),
(104, 46, '09ea0279-edb6-400b-81fa-9deb631792c7', 'ค่าเป้าหมาย', '=', 0.0000, 0.0000, 1, '2026-03-11 15:14:43', '2026-03-11 15:14:43'),
(105, 47, 'cea0c85e-cc77-477d-b173-9e97c62b096e', 'ค่าเป้าหมาย', '>=', 90.0000, 90.0000, 1, '2026-03-11 15:17:04', '2026-03-11 15:17:04');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('ADMIN','STAFF') NOT NULL,
  `department_id` int(10) UNSIGNED DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `password_hash`, `role`, `department_id`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'admin', '$2y$10$gT5TB9H48SHH86ZEryzGhujSJwHi/Cud0BAyLYWu/ndfg8zzjKJdy', 'ADMIN', NULL, 1, '2026-02-10 10:56:25', '2026-02-25 08:57:06'),
(6, 'rm_kpi', '$2y$10$X6.nRRA3.IgD/hAPNa2ZKuysKW0p3/CUROBtJxjO3VQXtUhuVpmmC', 'STAFF', 3, 1, '2026-03-11 14:51:25', '2026-03-11 14:51:25'),
(7, 'pctct_kpi', '$2y$10$Y8KkBrk3LCZ35lzyHxUoGu4xacXSvSNYOjnBXvjrzuspHdTxFpAy.', 'STAFF', 7, 1, '2026-03-11 14:51:43', '2026-03-11 14:51:43'),
(8, 'env_kpi', '$2y$10$3BV/VHuZKVhWb/tAG7rgnug0d1LuLDbnhd2PArPnxAMrV86C3m5KC', 'STAFF', 8, 1, '2026-03-11 14:51:59', '2026-03-11 14:51:59'),
(9, 'crcc_kpi', '$2y$10$qzUAy70yZ7PXeFj/ARZKi.bj3H9W5Uslhwqsyfhj2iMOWOrVY/JKW', 'STAFF', 9, 1, '2026-03-11 14:52:17', '2026-03-11 14:52:17'),
(10, 'ptc_kpi', '$2y$10$HeGkK7W3M5GRuNkwDgOFz.rHIARo3AtBB07REyNQZZn9TuzjjKBTW', 'STAFF', 10, 1, '2026-03-11 14:52:36', '2026-03-11 14:52:36'),
(11, 'icc_kpi', '$2y$10$neWvo/RCNRWAdU.Uu2BcZ.FaXmcYvpJQ/WOcdQ8waQKF4ksDWgp72', 'STAFF', 11, 1, '2026-03-11 14:52:57', '2026-03-11 14:52:57'),
(12, 'im_kpi', '$2y$10$4Ao6lwm8LWdSMaChOPY4D.CL0CKIs27B4Yghw1OK0H/4/9uLUOAh6', 'STAFF', 12, 1, '2026-03-11 14:53:11', '2026-03-11 14:53:50'),
(13, 'ahb_kpi', '$2y$10$icnKA./4tH8AXpjH0SkFWObb9I11iTIdXuB2P4KIYKxPLUMZa.exq', 'STAFF', 5, 1, '2026-03-11 14:53:34', '2026-03-11 14:53:34'),
(14, 'hrd_kpi', '$2y$10$Y8GUNboSpDwFRxT5k0XREODB0ADD31VP5o.H9D/vGY5lV4PhVyjB.', 'STAFF', 13, 1, '2026-03-11 14:54:18', '2026-03-11 14:54:18'),
(15, 'mso_kpi', '$2y$10$pB8M8Hlnf/Oqc8gHVUJ7heLNY3b1Mai2y7.wlX5c1/T.lIqdreUHu', 'STAFF', 14, 1, '2026-03-11 14:54:37', '2026-03-11 14:54:37'),
(16, 'nso_kpi', '$2y$10$M7T6L6nKJkd5H5rk4/CRe.a3pg4u8IKJNRvXxi/0IRX3tydPlII4G', 'STAFF', 15, 1, '2026-03-11 14:54:49', '2026-03-11 14:54:49'),
(17, 'dsc_kpi', '$2y$10$mvdbajvSosnn0A.ZC99ABu0ggaeR.hdUUqsV0g5wcUyJkLMUng2n2', 'STAFF', 16, 1, '2026-03-11 14:55:04', '2026-03-11 14:55:04'),
(18, 'ct_kpi', '$2y$10$Pz9acID38y/VNFyRP9xck.PIjSZWGY4vKK7yYHenbh8ylFVaEtlvS', 'STAFF', 17, 1, '2026-03-11 14:55:19', '2026-03-11 14:55:19'),
(19, 'st_kpi', '$2y$10$a0lCE9r0E55bFCy0C/OYEe4mnApKT1/vsMQxBYRrME9KGmmsx3k..', 'STAFF', 18, 1, '2026-03-11 14:55:32', '2026-03-11 14:55:32'),
(20, 'it_kpi', '$2y$10$Y8E7lToTZ0tMzkuAR/jX8eFL8XoFcwRCEEpzwFPyfgcahaHCdtFzy', 'STAFF', 2, 1, '2026-03-11 14:55:45', '2026-03-11 14:55:45'),
(21, 'finance_kpi', '$2y$10$NvZ6hnGe291PtoEkbIAnne7ReaiVS3GJHTnBe95.4yO7rKPXzJTya', 'STAFF', 1, 1, '2026-03-11 14:56:00', '2026-03-11 14:56:00');

--
-- Triggers `users`
--
DELIMITER $$
CREATE TRIGGER `trg_users_staff_department_ins` BEFORE INSERT ON `users` FOR EACH ROW BEGIN
  IF NEW.role = 'STAFF' AND NEW.department_id IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'STAFF must have department_id';
  END IF;

  IF NEW.role = 'ADMIN' THEN
    SET NEW.department_id = NULL;
  END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_users_staff_department_upd` BEFORE UPDATE ON `users` FOR EACH ROW BEGIN
  IF NEW.role = 'STAFF' AND NEW.department_id IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'STAFF must have department_id';
  END IF;

  IF NEW.role = 'ADMIN' THEN
    SET NEW.department_id = NULL;
  END IF;
END
$$
DELIMITER ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_departments_name` (`name`);

--
-- Indexes for table `kpis`
--
ALTER TABLE `kpis`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_kpis_department` (`department_id`),
  ADD KEY `idx_kpis_tracking` (`tracking_type`);

--
-- Indexes for table `kpi_due_rules`
--
ALTER TABLE `kpi_due_rules`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_due_rules_kpi` (`kpi_id`),
  ADD UNIQUE KEY `uq_due_rules_kpi_eval` (`kpi_id`,`eval_type`),
  ADD KEY `idx_due_rules_eval` (`eval_type`);

--
-- Indexes for table `kpi_entries`
--
ALTER TABLE `kpi_entries`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_entries_kpi_period` (`kpi_id`,`period_type`,`period_start`,`period_end`),
  ADD KEY `idx_entries_kpi` (`kpi_id`),
  ADD KEY `idx_entries_period` (`period_type`,`period_start`),
  ADD KEY `idx_entries_creator` (`created_by`);

--
-- Indexes for table `kpi_entry_threshold_results`
--
ALTER TABLE `kpi_entry_threshold_results`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_entry_threshold` (`entry_id`,`threshold_id`),
  ADD KEY `idx_results_entry` (`entry_id`),
  ADD KEY `idx_results_threshold` (`threshold_id`),
  ADD KEY `idx_results_threshold_key` (`threshold_key`);

--
-- Indexes for table `kpi_entry_values`
--
ALTER TABLE `kpi_entry_values`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_entry_threshold_value` (`entry_id`,`threshold_id`),
  ADD KEY `idx_values_entry` (`entry_id`),
  ADD KEY `idx_values_threshold` (`threshold_id`),
  ADD KEY `idx_values_threshold_key` (`threshold_key`);

--
-- Indexes for table `kpi_names`
--
ALTER TABLE `kpi_names`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_kpi_year` (`kpi_id`,`fiscal_year_th`),
  ADD KEY `idx_kpi_id` (`kpi_id`);

--
-- Indexes for table `kpi_realtime_events`
--
ALTER TABLE `kpi_realtime_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_events_kpi_time` (`kpi_id`,`event_datetime`),
  ADD KEY `idx_events_creator` (`created_by`),
  ADD KEY `idx_events_threshold` (`threshold_id`),
  ADD KEY `idx_events_threshold_key` (`kpi_id`,`threshold_key`,`event_datetime`);

--
-- Indexes for table `kpi_realtime_monthly_summary`
--
ALTER TABLE `kpi_realtime_monthly_summary`
  ADD PRIMARY KEY (`kpi_id`,`threshold_id`,`month_key`),
  ADD UNIQUE KEY `uq_summary_kpi_key_month` (`kpi_id`,`threshold_key`,`month_key`),
  ADD KEY `fk_summary_threshold` (`threshold_id`),
  ADD KEY `idx_summary_threshold_key` (`kpi_id`,`threshold_key`,`month_key`);

--
-- Indexes for table `kpi_thresholds`
--
ALTER TABLE `kpi_thresholds`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_kpi_threshold_key` (`kpi_id`,`threshold_key`),
  ADD UNIQUE KEY `uq_kpi_threshold_name` (`kpi_id`,`threshold_name`),
  ADD KEY `idx_thresholds_kpi` (`kpi_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_users_username` (`username`),
  ADD KEY `idx_users_department` (`department_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `kpis`
--
ALTER TABLE `kpis`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=48;

--
-- AUTO_INCREMENT for table `kpi_due_rules`
--
ALTER TABLE `kpi_due_rules`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=41;

--
-- AUTO_INCREMENT for table `kpi_entries`
--
ALTER TABLE `kpi_entries`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=28;

--
-- AUTO_INCREMENT for table `kpi_entry_threshold_results`
--
ALTER TABLE `kpi_entry_threshold_results`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=62;

--
-- AUTO_INCREMENT for table `kpi_entry_values`
--
ALTER TABLE `kpi_entry_values`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=58;

--
-- AUTO_INCREMENT for table `kpi_names`
--
ALTER TABLE `kpi_names`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `kpi_realtime_events`
--
ALTER TABLE `kpi_realtime_events`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=28;

--
-- AUTO_INCREMENT for table `kpi_thresholds`
--
ALTER TABLE `kpi_thresholds`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=107;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `kpis`
--
ALTER TABLE `kpis`
  ADD CONSTRAINT `fk_kpis_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `kpi_due_rules`
--
ALTER TABLE `kpi_due_rules`
  ADD CONSTRAINT `fk_due_rules_kpi` FOREIGN KEY (`kpi_id`) REFERENCES `kpis` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `kpi_entries`
--
ALTER TABLE `kpi_entries`
  ADD CONSTRAINT `fk_entries_kpi` FOREIGN KEY (`kpi_id`) REFERENCES `kpis` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_entries_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `kpi_entry_threshold_results`
--
ALTER TABLE `kpi_entry_threshold_results`
  ADD CONSTRAINT `fk_results_entry` FOREIGN KEY (`entry_id`) REFERENCES `kpi_entries` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_results_threshold` FOREIGN KEY (`threshold_id`) REFERENCES `kpi_thresholds` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `kpi_entry_values`
--
ALTER TABLE `kpi_entry_values`
  ADD CONSTRAINT `fk_values_entry` FOREIGN KEY (`entry_id`) REFERENCES `kpi_entries` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_values_threshold` FOREIGN KEY (`threshold_id`) REFERENCES `kpi_thresholds` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `kpi_names`
--
ALTER TABLE `kpi_names`
  ADD CONSTRAINT `fk_kpi_names_kpi` FOREIGN KEY (`kpi_id`) REFERENCES `kpis` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `kpi_realtime_events`
--
ALTER TABLE `kpi_realtime_events`
  ADD CONSTRAINT `fk_events_kpi` FOREIGN KEY (`kpi_id`) REFERENCES `kpis` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_events_threshold` FOREIGN KEY (`threshold_id`) REFERENCES `kpi_thresholds` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_events_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE;

--
-- Constraints for table `kpi_realtime_monthly_summary`
--
ALTER TABLE `kpi_realtime_monthly_summary`
  ADD CONSTRAINT `fk_summary_kpi` FOREIGN KEY (`kpi_id`) REFERENCES `kpis` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_summary_threshold` FOREIGN KEY (`threshold_id`) REFERENCES `kpi_thresholds` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `kpi_thresholds`
--
ALTER TABLE `kpi_thresholds`
  ADD CONSTRAINT `fk_thresholds_kpi` FOREIGN KEY (`kpi_id`) REFERENCES `kpis` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
