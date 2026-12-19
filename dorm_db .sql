-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 19, 2026 at 03:55 PM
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
-- Database: `dorm_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `account_table`
--

CREATE TABLE `account_table` (
  `user_id` int(11) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) NOT NULL,
  `role` varchar(100) NOT NULL,
  `username` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `status` enum('Pending','Approved') NOT NULL DEFAULT 'Pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `account_table`
--

INSERT INTO `account_table` (`user_id`, `first_name`, `middle_name`, `last_name`, `role`, `username`, `password`, `status`) VALUES
(2, 'Michael', 'Mangulad', 'Guillermo', 'Dormitory Admin', 'Landlord', '12345678', 'Approved'),
(3, 'Taloza', 'Gen', 'Mark', 'Tenants', 'goodjob', 'pogi12345', 'Approved');

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `payment_id` int(11) NOT NULL,
  `resident_id` int(11) NOT NULL,
  `billing_month` varchar(50) NOT NULL,
  `amount_due` decimal(10,2) NOT NULL,
  `amount_paid` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_date` date DEFAULT NULL,
  `status` enum('Paid','Partial','Unpaid','For Verification') NOT NULL DEFAULT 'Unpaid',
  `payment_method` varchar(100) DEFAULT NULL,
  `reference_number` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`payment_id`, `resident_id`, `billing_month`, `amount_due`, `amount_paid`, `payment_date`, `status`, `payment_method`, `reference_number`) VALUES
(1, 1, 'December 2026', 4500.00, 4500.00, '2026-12-19', 'Paid', NULL, NULL),
(2, 2, 'December 2026', 4500.00, 4500.00, '2026-12-04', 'Paid', 'GCash', 'GC-90482174'),
(3, 3, 'December 2026', 2500.00, 2500.00, '2026-12-05', 'Paid', 'Cash', 'OR-1042'),
(4, 4, 'December 2026', 2500.00, 1500.00, '2026-12-10', 'Partial', 'GCash', 'GC-90519920'),
(5, 5, 'December 2026', 3500.00, 0.00, NULL, 'Unpaid', NULL, NULL),
(6, 6, 'December 2026', 3500.00, 3500.00, '2026-12-03', 'Paid', 'Bank Transfer', 'BDO-774129'),
(7, 7, 'December 2026', 2500.00, 0.00, NULL, 'Unpaid', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `residents`
--

CREATE TABLE `residents` (
  `resident_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `student_number` varchar(30) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) NOT NULL,
  `course_year` varchar(50) NOT NULL,
  `contact_number` varchar(20) NOT NULL,
  `guardian_contact` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `residents`
--

INSERT INTO `residents` (`resident_id`, `user_id`, `student_number`, `first_name`, `middle_name`, `last_name`, `course_year`, `contact_number`, `guardian_contact`) VALUES
(1, 3, '2030234', 'Gen', 'Mark', 'Tahimiklang', 'BSCpE-2', '09605161337', '09363991591'),
(2, NULL, '2024-10101', 'Maria', 'Santos', 'Reyes', 'BSIT - 2nd Year', '09171234501', '09181234501'),
(4, NULL, '2024-10103', 'Angela', 'Mae', 'Villanueva', 'BSN - 1st Year', '09171234503', '09181234503'),
(6, NULL, '2024-10105', ' Camille', 'Joy', 'Fernandez', 'BSA - 2nd Year', '09171234505', '09181234505'),
(7, NULL, '2024-10106', 'Joshua', 'Miguel', 'Soriano', 'BSIT - 1st Year', '09171234506', '09181234506'),
(8, NULL, '2023-20201', 'Kristine', 'Anne', 'Mendoza', 'BSED - 4th Year', '09171234507', '09181234507'),
(9, NULL, '2023-20202', 'Christian', 'Lloyd', 'Ramos', 'BSBA - 3rd Year', '09171234508', '09181234508');

-- --------------------------------------------------------

--
-- Table structure for table `rooms`
--

CREATE TABLE `rooms` (
  `room_id` int(11) NOT NULL,
  `room_number` varchar(20) NOT NULL,
  `room_type` varchar(50) NOT NULL,
  `max_capacity` int(11) NOT NULL,
  `monthly_rate` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` enum('Available','Full','Maintenance') NOT NULL DEFAULT 'Available'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rooms`
--

INSERT INTO `rooms` (`room_id`, `room_number`, `room_type`, `max_capacity`, `monthly_rate`, `status`) VALUES
(1, '101', 'Single Room', 1, 4500.00, 'Full'),
(2, '102', '4-Bed Dorm', 4, 2500.00, 'Available'),
(3, '103', '4-Bed Dorm', 4, 2500.00, 'Available'),
(4, '201', 'Double Room', 2, 3500.00, 'Available'),
(5, '202', 'Double Room', 2, 3500.00, 'Maintenance'),
(7, '104', 'Single Room', 1, 4500.00, 'Full'),
(8, '105', 'Double Room', 2, 3500.00, 'Available'),
(9, '203', '4-Bed Dorm', 4, 2500.00, 'Available'),
(10, '204', '4-Bed Dorm', 4, 2500.00, 'Available'),
(11, '205', '6-Bed Dorm', 6, 2000.00, 'Available'),
(12, '301', 'Single Room', 1, 4800.00, 'Available'),
(13, '302', 'Double Room', 2, 3800.00, 'Available'),
(14, '303', 'Double Room', 2, 3800.00, 'Available'),
(15, '304', '4-Bed Dorm', 4, 2600.00, 'Available'),
(16, '305', '6-Bed Dorm', 6, 2000.00, 'Maintenance');

-- --------------------------------------------------------

--
-- Table structure for table `room_assignments`
--

CREATE TABLE `room_assignments` (
  `assignment_id` int(11) NOT NULL,
  `resident_id` int(11) NOT NULL,
  `room_id` int(11) NOT NULL,
  `date_assigned` date NOT NULL,
  `date_vacated` date DEFAULT NULL,
  `status` enum('Active','Vacated') NOT NULL DEFAULT 'Active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `room_assignments`
--

INSERT INTO `room_assignments` (`assignment_id`, `resident_id`, `room_id`, `date_assigned`, `date_vacated`, `status`) VALUES
(1, 1, 1, '2026-12-19', NULL, 'Active'),
(2, 2, 7, '2026-08-15', NULL, 'Active'),
(4, 4, 2, '2026-09-01', NULL, 'Active'),
(6, 6, 4, '2026-08-22', NULL, 'Active'),
(7, 7, 3, '2026-10-05', NULL, 'Active'),
(8, 8, 8, '2025-08-10', '2026-05-30', 'Vacated'),
(9, 9, 9, '2025-09-01', '2026-06-15', 'Vacated');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `account_table`
--
ALTER TABLE `account_table`
  ADD PRIMARY KEY (`user_id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`payment_id`),
  ADD KEY `resident_id` (`resident_id`);

--
-- Indexes for table `residents`
--
ALTER TABLE `residents`
  ADD PRIMARY KEY (`resident_id`),
  ADD UNIQUE KEY `student_number` (`student_number`),
  ADD KEY `fk_resident_user` (`user_id`);

--
-- Indexes for table `rooms`
--
ALTER TABLE `rooms`
  ADD PRIMARY KEY (`room_id`),
  ADD UNIQUE KEY `room_number` (`room_number`);

--
-- Indexes for table `room_assignments`
--
ALTER TABLE `room_assignments`
  ADD PRIMARY KEY (`assignment_id`),
  ADD KEY `fk_assign_resident` (`resident_id`),
  ADD KEY `fk_assign_room` (`room_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `account_table`
--
ALTER TABLE `account_table`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `payment_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `residents`
--
ALTER TABLE `residents`
  MODIFY `resident_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `rooms`
--
ALTER TABLE `rooms`
  MODIFY `room_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `room_assignments`
--
ALTER TABLE `room_assignments`
  MODIFY `assignment_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `residents`
--
ALTER TABLE `residents`
  ADD CONSTRAINT `fk_resident_user` FOREIGN KEY (`user_id`) REFERENCES `account_table` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `room_assignments`
--
ALTER TABLE `room_assignments`
  ADD CONSTRAINT `fk_assign_resident` FOREIGN KEY (`resident_id`) REFERENCES `residents` (`resident_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_assign_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`room_id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
