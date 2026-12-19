-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 19, 2026 at 07:19 PM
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
(2, 2, 'December 2026', 4500.00, 4500.00, '2026-12-04', 'Paid', 'GCash', 'GC-90482174'),
(3, 3, 'December 2026', 2500.00, 2500.00, '2026-12-05', 'Paid', 'Cash', 'OR-1042'),
(4, 4, 'December 2026', 2500.00, 1500.00, '2026-12-10', 'Partial', 'GCash', 'GC-90519920'),
(5, 5, 'December 2026', 3500.00, 0.00, NULL, 'Unpaid', NULL, NULL),
(6, 6, 'December 2026', 3500.00, 3500.00, '2026-12-03', 'Paid', 'Bank Transfer', 'BDO-774129'),
(11, 1, 'January 2026', 4500.00, 4500.00, '2026-12-19', 'Paid', 'GCash', '23180318238012831'),
(14, 11, 'December 2026', 2500.00, 2000.00, '2026-12-19', 'Partial', 'GCash', '23180318238012831');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`payment_id`),
  ADD KEY `resident_id` (`resident_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `payment_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
