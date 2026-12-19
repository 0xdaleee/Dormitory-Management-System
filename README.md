READ THIS BEFORE PROCEED

DORMITORY ROOM MANAGEMENT SYSTEM

3 ways that will change what will lead you from better dev learn from larpr :>

- always add a comment, what is the changes or kung ano nadagdag
- always add pull before you start so you get the updated file
- always push after your work and a comment in commit, kung ano ang mga nadagdag

Roomly — Dormitory Management System

A web-based Dormitory Room, Tenant, and Billing Management System built with PHP, MySQL, HTML, and CSS. Designed for a dormitory owner (Dormitory Admin) to manage fixed room inventories, student boarder assignments, monthly rent billing, and account approvals, while providing student residents (Tenants) with a secure self-service portal.

Features & Role Separation


1. Authentication & Security (login.php, register.php, logout.php)

• Public Tenant Registration: Public sign-ups are restricted strictly to the Tenants role and default to a Pending approval status—preventing unauthorized users from registering as a Dormitory Admin.
• Approval Gate & Role Routing: login.php blocks Pending accounts until verified by the Dormitory Admin, then routes users automatically based on their role (Dormitory Admin → dashboard.php, Tenants → tenants.php).
• Server-Side Role Guards: Every page validates $_SESSION['role'] at load time so tenants cannot access administrative pages and admins remain separated from the tenant portal.

2. Dormitory Admin Control Panel

• Dashboard Overview (dashboard.php): Displays live KPIs (active tenants, occupied vs. available/maintenance rooms, and current month income) alongside recent payment transactions.
• Room Inventory Management (rooms.php): Monitors a fixed inventory of 30 rooms with real-time occupancy counts (current / max), search and status filters (Vacant, Partially Occupied, Full, Maintenance), rate/capacity editing, and safe deletion checks.
• Tenant Directory & Room Assignments (manage_tenant.php): Handles adding student residents, assigning or transferring rooms, checking out departing tenants, and tracking complete stay histories (Active vs. Previous tenants).
• Bills & Rent Payments (payments.php): Supports bulk-generating monthly rent bills for all active tenants, creating individual bills, viewing tenant-submitted payment references, and recording Paid, Partial, or Unpaid statuses.
• Account Approvals & Linking (accounts.php): Allows the Dormitory Admin to approve Pending tenant registrations and link each user login (account_table.user_id) to their corresponding resident profile (residents.user_id).

3. Student Tenant Portal (tenants.php)

• Personal Overview & Room Details: Read-only view of assigned room number, room type, monthly rent rate, move-in date, and current roommates.
• Bills & Payment Submission: Displays current bill breakdowns, complete payment history, and a payment submission form (GCash, Bank Transfer, Cash with reference number) for Admin verification.
• Profile Management: Allows tenants to view their official student details and update their personal contact and guardian emergency numbers.

Tech Stack

• Frontend: HTML5, CSS3 (Plus Jakarta Sans, unified assets/style.css layout)
• Backend: PHP 8.x (MySQLi prepared statements & session-based access control)
• Database: MySQL / MariaDB (dorm_db)
• Local Server: XAMPP (Apache + MySQL)

Local Setup Instructions (XAMPP)

1. Clone or Download the Repository:
Place the project folder inside your XAMPP htdocs directory:text
C:\xampp\htdocs\Dormitory-Management-System\
Use code with caution.
2. Start XAMPP Services:
Open the XAMPP Control Panel and start Apache and MySQL.
3. Import the Database:
	• Open phpMyAdmin at http://localhost/phpmyadmin.
	• Create a new database named dorm_db.
	• Select dorm_db, open the Import tab, choose dorm_db.sql from the root of this repository, and click Import / Go.
4. Verify Database Configuration (config.php):
Ensure config.php matches your local MySQL credentials (default XAMPP settings):php
$host = "localhost";
$user = "root";
$pass = "";
$db   = "dorm_db";
Use code with caution.
5. Run the Application:
Open your browser and go to:text
http://localhost/Dormitory-Management-System/login.php
Use code with caution.

Database Schema (dorm_db)

• account_table — Stores login credentials, roles (Dormitory Admin, Tenants), and approval status (Pending, Approved).
• rooms — Stores room numbers, types, maximum bed capacities, monthly rates, and operational status (Available, Full, Maintenance).
• residents — Stores student profiles, student numbers, course/year, emergency contacts, and linked user_id.
• room_assignments — Tracks active stays, room transfers, and vacated history (Active, Vacated).
• payments — Tracks monthly rent bills, amounts paid, payment dates, methods, reference numbers, and status (Paid, Partial, Unpaid, For Verification).

Default Test Accounts:

    Role	                                Username	                    Password	                               Access
Dormitory Admin                             Landlord                        12345678	               Full Admin Control Panel (dashboard.php)
Tenant (Approved & Linked)                  goodjob	                        pogi12345         	        Student Tenant Portal (tenants.php)
