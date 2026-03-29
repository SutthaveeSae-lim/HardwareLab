-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Oct 08, 2025 at 04:43 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `student_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `borrow_requests`
--

CREATE TABLE `borrow_requests` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL DEFAULT 1,
  `equipment_id` int(11) DEFAULT NULL,
  `borrow_amount` int(11) DEFAULT 1,
  `borrow_date` date DEFAULT NULL,
  `return_date` date DEFAULT NULL,
  `return_at` datetime DEFAULT NULL,
  `status` enum('pending','approved','rejected','returned','cancelled') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `remarks` text DEFAULT NULL,
  `notification_read` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Dumping data for table `borrow_requests`
--

INSERT INTO `borrow_requests` (`id`, `user_id`, `equipment_id`, `borrow_amount`, `borrow_date`, `return_date`, `status`, `created_at`, `updated_at`, `remarks`, `notification_read`) VALUES
(1, 1, NULL, 1, NULL, NULL, 'rejected', '2025-08-27 16:54:16', '2025-09-03 08:49:46', '', 0),
(2, 1, NULL, 1, NULL, NULL, 'rejected', '2025-09-03 05:18:29', '2025-09-03 05:18:38', '', 0),
(3, 4, 39, 1, '2025-09-03', '2025-09-10', 'cancelled', '2025-09-03 05:24:31', '2025-09-08 13:18:58', 'ขอยืมสำหรับการนำเสนอโครงงาน', 0),
(4, 3, 39, 1, NULL, NULL, 'cancelled', '2025-09-03 08:57:58', '2025-09-17 13:09:00', NULL, 1),
(5, 3, 39, 2, NULL, NULL, 'cancelled', '2025-09-03 08:59:40', '2025-09-17 13:09:00', NULL, 1),
(6, 3, 49, 1, NULL, NULL, 'cancelled', '2025-09-03 09:52:45', '2025-09-17 13:09:00', NULL, 1),
(7, 4, 48, 1, NULL, NULL, 'cancelled', '2025-09-08 13:18:41', '2025-09-08 13:18:55', NULL, 0),
(8, 3, 49, 1, NULL, NULL, 'cancelled', '2025-09-08 13:36:17', '2025-09-17 13:09:00', NULL, 1),
(9, 3, 49, 1, NULL, NULL, 'cancelled', '2025-09-09 06:52:00', '2025-09-17 13:09:00', NULL, 1),
(10, 3, 49, 1, NULL, NULL, 'approved', '2025-09-09 07:02:51', '2025-09-17 13:09:00', NULL, 1),
(11, 3, 48, 1, NULL, NULL, 'returned', '2025-09-09 08:09:14', '2025-09-17 13:09:00', NULL, 1),
(12, 3, 49, 1, NULL, NULL, 'approved', '2025-09-09 08:35:20', '2025-09-17 13:09:00', NULL, 1),
(14, 1, 1, 1, NULL, NULL, 'approved', '2025-09-10 11:34:15', '2025-09-10 12:04:15', NULL, 0),
(15, 6, 45, 1, NULL, NULL, 'approved', '2025-09-17 12:39:15', '2025-09-17 12:39:15', NULL, 0),
(16, 3, 49, 1, NULL, NULL, 'approved', '2025-09-17 12:56:04', '2025-09-17 13:09:00', NULL, 1),
(17, 3, 49, 1, NULL, NULL, 'approved', '2025-09-17 13:05:49', '2025-09-17 13:09:00', NULL, 1),
(18, 4, 49, 1, NULL, NULL, 'pending', '2025-09-17 13:09:41', '2025-09-17 13:09:41', NULL, 0),
(19, 4, 49, 2, NULL, NULL, 'pending', '2025-09-17 13:13:48', '2025-09-17 13:13:48', NULL, 0),
(20, 3, 49, 1, NULL, NULL, 'cancelled', '2025-09-24 09:55:45', '2025-10-05 13:52:09', NULL, 1),
(21, 9, 50, 1, NULL, NULL, 'cancelled', '2025-10-05 13:41:47', '2025-10-05 13:45:54', NULL, 0),
(22, 3, 49, 1, NULL, NULL, 'returned', '2025-10-05 13:48:34', '2025-10-05 13:52:09', NULL, 1);

-- --------------------------------------------------------

--
-- Table structure for table `borrow_request_details`
--

CREATE TABLE `borrow_request_details` (
  `id` int(11) NOT NULL,
  `request_id` int(11) NOT NULL,
  `equipment_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `cart`
--

CREATE TABLE `cart` (
  `id` int(11) NOT NULL,
  `equipment_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `borrow_amount` int(11) NOT NULL DEFAULT 1,
  `return_date` date DEFAULT NULL,
  `return_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `credit_transactions`
--

CREATE TABLE `credit_transactions` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `request_id` int(11) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `description` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `credit_transactions`
--

INSERT INTO `credit_transactions` (`id`, `user_id`, `request_id`, `amount`, `description`, `created_at`) VALUES
(1, 3, 8, 20.00, 'คืนเครดิตจากการยกเลิกคำขอยืม IC74148 จำนวน 1 ชิ้น', '2025-09-09 03:59:36'),
(2, 3, 9, -20.00, 'หักเครดิตสำหรับส่งคำขอยืมอุปกรณ์ 1 รายการ', '2025-09-09 06:52:00'),
(3, 3, 9, 20.00, 'คืนเครดิตจากการยกเลิกคำขอยืม IC74148 จำนวน 1 ชิ้น', '2025-09-09 07:02:44'),
(4, 3, 10, -20.00, 'หักเครดิตสำหรับส่งคำขอยืมอุปกรณ์ 1 รายการ', '2025-09-09 07:02:51'),
(5, 3, 11, -100.50, 'หักเครดิตสำหรับส่งคำขอยืมอุปกรณ์ 1 รายการ', '2025-09-09 08:09:14'),
(6, 3, 12, -20.00, 'หักเครดิตสำหรับส่งคำขอยืมอุปกรณ์ 1 รายการ', '2025-09-09 08:35:20'),
(7, 3, 11, 100.50, 'คืนเครดิตจากการคืนอุปกรณ์ Test Equipment จำนวน 1 ชิ้น', '2025-09-17 12:53:02'),
(8, 3, 16, -20.00, 'หักเครดิตสำหรับส่งคำขอยืมอุปกรณ์ 1 รายการ', '2025-09-17 12:56:04'),
(9, 3, 17, -20.00, 'หักเครดิตสำหรับส่งคำขอยืมอุปกรณ์ 1 รายการ', '2025-09-17 13:05:49'),
(10, 4, 18, -20.00, 'หักเครดิตสำหรับส่งคำขอยืมอุปกรณ์ 1 รายการ', '2025-09-17 13:09:41'),
(11, 4, 19, -40.00, 'หักเครดิตสำหรับส่งคำขอยืมอุปกรณ์ 1 รายการ', '2025-09-17 13:13:48'),
(12, 3, 20, -20.00, 'หักเครดิตสำหรับส่งคำขอยืมอุปกรณ์ 1 รายการ', '2025-09-24 09:55:45'),
(13, 4, NULL, 100.00, 'เพิ่มเครดิต จำนวน 100 - เหตุผล: ?????????', '2025-09-24 11:12:59'),
(14, 9, 21, -94.50, 'หักเครดิตสำหรับส่งคำขอยืมอุปกรณ์ 1 รายการ', '2025-10-05 13:41:47'),
(15, 9, 21, 94.50, 'คืนเครดิตจากการยกเลิกคำขอยืม ADC0804 จำนวน 1 ชิ้น', '2025-10-05 13:45:54'),
(16, 3, 22, -20.00, 'หักเครดิตสำหรับส่งคำขอยืมอุปกรณ์ 1 รายการ', '2025-10-05 13:48:34'),
(17, 3, 20, 20.00, 'คืนเครดิตจากการยกเลิกคำขอยืม IC74148 จำนวน 1 ชิ้น', '2025-10-05 13:49:08'),
(18, 3, 22, 20.00, 'คืนเครดิตจากการคืนอุปกรณ์ IC74148 จำนวน 1 ชิ้น', '2025-10-05 13:50:04'),
(19, 3, NULL, 1000.00, 'เพิ่มเครดิต จำนวน 1000 - เหตุผล: นำไปใช้ทำProject', '2025-10-05 13:51:43');

-- --------------------------------------------------------

--
-- Table structure for table `equipment`
--

CREATE TABLE `equipment` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `name_en` varchar(255) DEFAULT NULL,
  `type` varchar(100) NOT NULL DEFAULT '',
  `asset_kind` varchar(20) NOT NULL DEFAULT 'วัสดุ',
  `fixed_return_at` datetime DEFAULT NULL,
  `price` decimal(10,2) DEFAULT 0.00,
  `image` varchar(255) NOT NULL,
  `total_amount` int(11) NOT NULL DEFAULT 0,
  `borrowed_amount` int(11) NOT NULL DEFAULT 0,
  `remaining_amount` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_listed` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Dumping data for table `equipment`
--

INSERT INTO `equipment` (`id`, `name`, `type`, `price`, `image`, `total_amount`, `borrowed_amount`, `remaining_amount`, `created_at`, `is_listed`) VALUES
(45, 'Arduino Uno R3', 'BOARD', 850.00, '', 10, 2, 8, '2025-09-03 09:31:46', 0),
(46, 'Raspberry Pi 4', 'BOARD', 2500.00, '', 5, 1, 4, '2025-09-03 09:31:46', 0),
(47, 'Digital Multimeter', 'Digital Multimeter', 1200.00, '', 3, 0, 3, '2025-09-03 09:31:46', 0),
(48, 'Test Equipment', 'BOARD', 100.50, 'test.jpg', 5, 0, 5, '2025-09-03 09:36:56', 0),
(49, 'IC74148', 'IC MICROCONTROLLER', 20.00, 'eq_68b80cb360745_IC74148.jpg', 10, 0, 10, '2025-09-03 09:38:59', 0),
(50, 'ADC0804', 'A/D,/D/A', 94.50, 'eq_68d3db4c36bc5_ADC0804.jpg', 30, 26, 4, '2025-09-24 11:51:40', 0);

-- --------------------------------------------------------

--
-- Table structure for table `sso_login_logs`
--

CREATE TABLE `sso_login_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `sso_id` varchar(255) DEFAULT NULL,
  `login_method` varchar(20) DEFAULT 'sso',
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `success` tinyint(1) DEFAULT 1,
  `error_message` text DEFAULT NULL,
  `login_time` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sso_tokens`
--

CREATE TABLE `sso_tokens` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `access_token` text DEFAULT NULL,
  `refresh_token` text DEFAULT NULL,
  `token_type` varchar(20) DEFAULT 'Bearer',
  `expires_at` timestamp NULL DEFAULT NULL,
  `scope` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) NOT NULL,
  `student_id` varchar(10) DEFAULT NULL,
  `first_name` varchar(50) DEFAULT NULL,
  `last_name` varchar(50) DEFAULT NULL,
  `phone` varchar(15) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `role` enum('student','admin') DEFAULT 'student',
  `credit` decimal(10,2) DEFAULT 2500.00,
  `sso_id` varchar(255) DEFAULT NULL,
  `sso_provider` varchar(50) DEFAULT 'psu',
  `last_sso_login` timestamp NULL DEFAULT NULL,
  `sso_created_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `email`, `student_id`, `first_name`, `last_name`, `phone`, `address`, `role`, `credit`, `sso_id`, `sso_provider`, `last_sso_login`, `sso_created_at`) VALUES
(3, 'KQ108', '$2y$10$8K.j2jl9OHvCJyWG3UVuW.4lyTo1AtBgkI/WTzgp9CESUu5/z18Ha', 'tewze123@hotmail.com', '6210110325', 'วัชรินทร์', 'หลักเมือง', '0646699672', NULL, 'admin', 3440.00, NULL, 'psu', NULL, NULL),
(4, 'OatDae', '$2y$10$IuLzmDuJXbDA0pnrDoHqu.9ztmSX9SxRSaTyU3cbrnB1ezAvX45gm', 'raimong.554466@gmail.com', '6710521709', 'ณัฐวัตร', 'ชูเกลี้ยง', '0948019559', NULL, 'student', 2540.00, NULL, 'psu', NULL, NULL),
(5, 'admin', '$2y$10$9Q7NO5sqiqnNpGu641ksTufp2fJ.CZPucCU/mcEs4fIln3qmH98q6', 'admin@example.com', NULL, 'Admin', 'System', NULL, NULL, 'admin', 2500.00, NULL, 'psu', NULL, NULL),
(6, 'testuser', '$2y$10$4Nml/RCa.0u/Vmdgy2.R1ePzQW4GNzq7M4er5NdyKKlXf3H0XKjwm', 'test@example.com', NULL, 'ทดสอบ', 'ผู้ใช้', '0812345678', NULL, '', 2500.00, NULL, 'psu', NULL, NULL),
(9, '6210110379', '', '6210110379@email.psu.ac.th', NULL, 'Sutthavee', 'Sae-Lim', NULL, NULL, '', 2500.00, '1441e04d13fee5115c22944adbe67cf54a48d38e52bb6f1d7b1bf9ca27359187', 'psu', '2025-10-05 13:47:08', '2025-10-01 11:04:16'),
(10, 'test.user@psu.ac.th', '', 'test.user@psu.ac.th', '6510000001', 'Test', 'User', NULL, NULL, '', 2500.00, 'test_sso_id_12345', 'psu', '2025-10-01 11:06:09', '2025-10-01 11:06:09');

-- --------------------------------------------------------

--
-- Indexes for dumped tables
--

--
-- Indexes for table `borrow_requests`
--
ALTER TABLE `borrow_requests`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `borrow_request_details`
--
ALTER TABLE `borrow_request_details`
  ADD PRIMARY KEY (`id`),
  ADD KEY `request_id` (`request_id`),
  ADD KEY `equipment_id` (`equipment_id`);

--
-- Indexes for table `cart`
--
ALTER TABLE `cart`
  ADD PRIMARY KEY (`id`),
  ADD KEY `equipment_id` (`equipment_id`);

--
-- Indexes for table `credit_transactions`
--
ALTER TABLE `credit_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `request_id` (`request_id`);

--
-- Indexes for table `equipment`
--
ALTER TABLE `equipment`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `sso_login_logs`
--
ALTER TABLE `sso_login_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_sso_logs_user_id` (`user_id`),
  ADD KEY `idx_sso_logs_sso_id` (`sso_id`),
  ADD KEY `idx_sso_logs_login_time` (`login_time`);

--
-- Indexes for table `sso_tokens`
--
ALTER TABLE `sso_tokens`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_sso_tokens_user_id` (`user_id`),
  ADD KEY `idx_sso_tokens_expires_at` (`expires_at`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `student_id` (`student_id`),
  ADD UNIQUE KEY `sso_id` (`sso_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `borrow_requests`
--
ALTER TABLE `borrow_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- AUTO_INCREMENT for table `borrow_request_details`
--
ALTER TABLE `borrow_request_details`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `cart`
--
ALTER TABLE `cart`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=58;

--
-- AUTO_INCREMENT for table `credit_transactions`
--
ALTER TABLE `credit_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT for table `equipment`
--
ALTER TABLE `equipment`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=51;

--
-- AUTO_INCREMENT for table `sso_login_logs`
--
ALTER TABLE `sso_login_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `sso_tokens`
--
ALTER TABLE `sso_tokens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `borrow_request_details`
--
ALTER TABLE `borrow_request_details`
  ADD CONSTRAINT `borrow_request_details_ibfk_1` FOREIGN KEY (`request_id`) REFERENCES `borrow_requests` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `borrow_request_details_ibfk_2` FOREIGN KEY (`equipment_id`) REFERENCES `equipment` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `cart`
--
ALTER TABLE `cart`
  ADD CONSTRAINT `cart_ibfk_1` FOREIGN KEY (`equipment_id`) REFERENCES `equipment` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `credit_transactions`
--
ALTER TABLE `credit_transactions`
  ADD CONSTRAINT `credit_transactions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `credit_transactions_ibfk_2` FOREIGN KEY (`request_id`) REFERENCES `borrow_requests` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `sso_tokens`
--
ALTER TABLE `sso_tokens`
  ADD CONSTRAINT `sso_tokens_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
