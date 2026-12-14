<?php
session_start();
require_once 'config.php';



$success_msg = '';
$error_msg = '';

// 2. HANDLE CONTACT INFO UPDATE (Tenant can only edit their own contact & guardian contact)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_contact') {
    $contact_number = trim($_POST['contact_number']);
    $guardian_contact = trim($_POST['guardian_contact']);

    $upd = $conn->prepare("UPDATE residents SET contact_number = ?, guardian_contact = ? WHERE user_id = ?");
    $upd->bind_param("ssi", $contact_number, $guardian_contact, $user_id);

    if ($upd->execute()) {
        $success_msg = "Your contact information has been updated.";
    } else {
        $error_msg = "Error updating contact details: " . $conn->error;
    }
    $upd->close();
}

// 3. FETCH TENANT PROFILE + ACTIVE ROOM ASSIGNMENT
$sql = "SELECT 
            res.*,
            ra.assignment_id,
            ra.date_assigned,
            rm.room_id,
            rm.room_number,
            rm.room_type,
            rm.monthly_rate,
            rm.max_capacity
        FROM residents res
        LEFT JOIN room_assignments ra 
            ON res.resident_id = ra.resident_id AND ra.status = 'Active'
        LEFT JOIN rooms rm 
            ON ra.room_id = rm.room_id
        WHERE res.user_id = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$tenant = $result->fetch_assoc();
$stmt->close();

// 4. FETCH ROOMMATES (If assigned to a room)
$roommates = [];
if ($tenant && !empty($tenant['room_id'])) {
    $rm_sql = "SELECT res.first_name, res.last_name, res.course_year
               FROM room_assignments ra
               JOIN residents res ON ra.resident_id = res.resident_id
               WHERE ra.room_id = ? AND ra.status = 'Active' AND res.user_id != ?";
    $rm_stmt = $conn->prepare($rm_sql);
    $rm_stmt->bind_param("ii", $tenant['room_id'], $user_id);
    $rm_stmt->execute();
    $rm_res = $rm_stmt->get_result();
    while ($mate = $rm_res->fetch_assoc()) {
        $roommates[] = $mate;
    }
    $rm_stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tenant Portal - Dormitory Management</title>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background-color: #f4f6f9;
            color: #333;
            padding: 2rem;
        }

        .container {
            max-width: 1050px;
            margin: 0 auto;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.75rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .page-header h1 {
            font-size: 1.75rem;
            color: #1e293b;
        }

        .page-header p {
            color: #64748b;
            font-size: 0.95rem;
        }

        .btn-logout {
            text-decoration: none;
            background-color: #fee2e2;
            color: #b91c1c;
            padding: 0.55rem 1.1rem;
            border-radius: 6px;
            font-weight: 600;
            transition: background 0.2s;
        }
        .btn-logout:hover { background-color: #fecaca; }

        /* Alerts */
        .alert {
            padding: 0.9rem 1.25rem;
            border-radius: 8px;
            margin-bottom: 1.25rem;
            font-weight: 500;
        }
        .alert-success { background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; }
        .alert-warning { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
        .alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }

        /* Top Summary Cards */
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 1.25rem;
            margin-bottom: 1.75rem;
        }

        .card {
            background: #ffffff;
            padding: 1.35rem 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.05);
            border-left: 5px solid #2563eb;
        }
        .card.rate { border-left-color: #10b981; }
        .card.date { border-left-color: #8b5cf6; }

        .card-title {
            font-size: 0.85rem;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 0.4rem;
        }

        .card-value {
            font-size: 1.65rem;
            font-weight: 700;
            color: #0f172a;
        }

        .card-sub {
            font-size: 0.85rem;
            color: #64748b;
            margin-top: 0.25rem;
        }

        /* Two-Column Content Grid */
        .content-grid {
            display: grid;
            grid-template-columns: 1.2fr 1fr;
            gap: 1.5rem;
        }

        @media (max-width: 800px) {
            .content-grid { grid-template-columns: 1fr; }
        }

        .panel {
            background: #ffffff;
            border-radius: 10px;
            padding: 1.5rem;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.05);
            margin-bottom: 1.5rem;
        }

        .panel h2 {
            font-size: 1.15rem;
            color: #1e293b;
            margin-bottom: 1rem;
            padding-bottom: 0.6rem;
            border-bottom: 1px solid #e2e8f0;
        }

        /* Profile Info List */
        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 0.6rem 0;
            border-bottom: 1px dashed #e2e8f0;
            font-size: 0.95rem;
        }
        .info-label { color: #64748b; font-weight: 500; }
        .info-val { color: #0f172a; font-weight: 600; }

        /* Form Inputs */
        .form-group { margin-top: 1rem; }
        .form-group label {
            display: block;
            font-size: 0.85rem;
            font-weight: 600;
            color: #334155;
            margin-bottom: 0.35rem;
        }
        .form-group input {
            width: 100%;
            padding: 0.6rem;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
        }

        .btn-save {
            margin-top: 1.1rem;
            background-color: #2563eb;
            color: #fff;
            border: none;
            padding: 0.65rem 1.25rem;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            width: 100%;
        }
        .btn-save:hover { background-color: #1d4ed8; }

        /* Roommates & Rules */
        .mate-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.65rem 0.75rem;
            background: #f8fafc;
            border-radius: 6px;
            margin-bottom: 0.5rem;
        }

        .rules-list {
            padding-left: 1.2rem;
            color: #475569;
            font-size: 0.92rem;
            line-height: 1.6;
        }
    </style>
</head>
<body>

<div class="container">
    <div class="page-header">
        <div>
            <h1>Welcome, <?= $tenant ? htmlspecialchars($tenant['first_name']) : 'Resident' ?>!</h1>
            <p>Student Dormitory Portal</p>
        </div>
        <a href="logout.php" class="btn-logout">Logout</a>
    </div>

    <?php if ($success_msg): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success_msg) ?></div>
    <?php endif; ?>

    <?php if ($error_msg): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error_msg) ?></div>
    <?php endif; ?>

    <?php if (!$tenant): ?>
        <!-- Shown if user logged in, but admin hasn't linked their account to a resident profile yet -->
        <div class="alert alert-warning">
            <strong>Profile Pending:</strong> Your account is active, but your student resident record has not been linked yet. Please contact the Dormitory Admin to complete your check-in.
        </div>
    <?php else: ?>

        <!-- Top Summary Cards -->
        <div class="summary-grid">
            <div class="card">
                <div class="card-title">Assigned Room</div>
                <?php if (!empty($tenant['room_number'])): ?>
                    <div class="card-value">Room <?= htmlspecialchars($tenant['room_number']) ?></div>
                    <div class="card-sub"><?= htmlspecialchars($tenant['room_type']) ?> (<?= $tenant['max_capacity'] ?>-Bed Capacity)</div>
                <?php else: ?>
                    <div class="card-value" style="color:#d97706;">Unassigned</div>
                    <div class="card-sub">Pending room placement</div>
                <?php endif; ?>
            </div>

            <div class="card rate">
                <div class="card-title">Monthly Dorm Rate</div>
                <?php if (!empty($tenant['monthly_rate'])): ?>
                    <div class="card-value">₱<?= number_format($tenant['monthly_rate'], 2) ?></div>
                    <div class="card-sub">Per month</div>
                <?php else: ?>
                    <div class="card-value">—</div>
                    <div class="card-sub">No active room rate</div>
                <?php endif; ?>
            </div>

            <div class="card date">
                <div class="card-title">Move-In Date</div>
                <?php if (!empty($tenant['date_assigned'])): ?>
                    <div class="card-value"><?= date('M d, Y', strtotime($tenant['date_assigned'])) ?></div>
                    <div class="card-sub">Status: Active Tenant</div>
                <?php else: ?>
                    <div class="card-value">—</div>
                    <div class="card-sub">Not checked in yet</div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Main Two-Column Content -->
        <div class="content-grid">
            <!-- Left Column: Student Profile & Editable Contact Info -->
            <div class="panel">
                <h2>My Student Profile</h2>
                <div class="info-row">
                    <span class="info-label">Student Number</span>
                    <span class="info-val"><?= htmlspecialchars($tenant['student_number']) ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Full Name</span>
                    <span class="info-val"><?= htmlspecialchars(trim($tenant['first_name'] . ' ' . $tenant['middle_name'] . ' ' . $tenant['last_name'])) ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Course & Year</span>
                    <span class="info-val"><?= htmlspecialchars($tenant['course_year']) ?></span>
                </div>

                <form method="POST">
                    <input type="hidden" name="action" value="update_contact">
                    <div class="form-group">
                        <label>My Contact Number</label>
                        <input type="text" name="contact_number" value="<?= htmlspecialchars($tenant['contact_number']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Guardian / Emergency Contact</label>
                        <input type="text" name="guardian_contact" value="<?= htmlspecialchars($tenant['guardian_contact']) ?>" required>
                    </div>
                    <button type="submit" class="btn-save">Update Contact Info</button>
                </form>
            </div>

            <!-- Right Column: Roommates & Dorm Reminders -->
            <div>
                <div class="panel">
                    <h2>My Roommates</h2>
                    <?php if (empty($tenant['room_id'])): ?>
                        <p style="color:#64748b; font-size:0.92rem;">You are not currently assigned to a room.</p>
                    <?php elseif (empty($roommates)): ?>
                        <p style="color:#64748b; font-size:0.92rem;">No other tenants are currently assigned to Room <?= htmlspecialchars($tenant['room_number']) ?>.</p>
                    <?php else: ?>
                        <?php foreach ($roommates as $mate): ?>
                            <div class="mate-item">
                                <strong><?= htmlspecialchars($mate['first_name'] . ' ' . $mate['last_name']) ?></strong>
                                <span style="font-size:0.85rem; color:#64748b;"><?= htmlspecialchars($mate['course_year']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="panel">
                    <h2>Dormitory Reminders</h2>
                    <ul class="rules-list">
                        <li>Dormitory curfew is strictly observed at <strong>10:00 PM</strong>.</li>
                        <li>Visitors are only permitted in the common lobby area.</li>
                        <li>Please report any room maintenance issues to the dorm admin immediately.</li>
                        <li>Monthly rent is due every <strong>5th day</strong> of the month.</li>
                    </ul>
                </div>
            </div>
        </div>

    <?php endif; ?>
</div>

</body>
</html>
