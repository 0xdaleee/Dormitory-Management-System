<?php
session_start();
require_once 'config.php';

function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
if (($_SESSION['role'] ?? '') !== 'Dormitory Admin') {
    header('Location: tenants.php');
    exit;
}

$user_id      = (int) $_SESSION['user_id'];
$account_name = trim((string) ($_SESSION['first_name'] ?? 'Admin'));
$account_role = trim((string) ($_SESSION['role'] ?? 'Dormitory Admin'));

$u_stmt = $conn->prepare('SELECT first_name, last_name, role FROM account_table WHERE user_id = ? LIMIT 1');
$u_stmt->bind_param('i', $user_id);
$u_stmt->execute();
if ($u_row = $u_stmt->get_result()->fetch_assoc()) {
    $full = trim(($u_row['first_name'] ?? '') . ' ' . ($u_row['last_name'] ?? ''));
    if ($full !== '') $account_name = $full;
    if (!empty($u_row['role'])) $account_role = $u_row['role'];
}
$u_stmt->close();

$success_msg = '';
$error_msg   = '';

function syncRoomStatus($conn, $room_id) {
    $stmt = $conn->prepare("
        SELECT r.max_capacity, r.status, COUNT(ra.assignment_id) AS active_count
        FROM rooms r
        LEFT JOIN room_assignments ra ON r.room_id = ra.room_id AND ra.status = 'Active'
        WHERE r.room_id = ?
        GROUP BY r.room_id
    ");
    $stmt->bind_param('i', $room_id);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($res && $res['status'] !== 'Maintenance') {
        $new_status = ($res['active_count'] >= $res['max_capacity']) ? 'Full' : 'Available';
        $upd = $conn->prepare('UPDATE rooms SET status = ? WHERE room_id = ?');
        $upd->bind_param('si', $new_status, $room_id);
        $upd->execute();
        $upd->close();
    }
}

// HANDLE POST ACTIONS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $student_number   = trim($_POST['student_number']);
        $first_name       = trim($_POST['first_name']);
        $middle_name      = trim($_POST['middle_name']);
        $last_name        = trim($_POST['last_name']);
        $course_year      = trim($_POST['course_year']);
        $contact_number   = trim($_POST['contact_number']);
        $guardian_contact = trim($_POST['guardian_contact']);
        $assign_room_id   = (int) ($_POST['room_id'] ?? 0);

        $check = $conn->prepare('SELECT resident_id FROM residents WHERE student_number = ?');
        $check->bind_param('s', $student_number);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $error_msg = "Student Number '$student_number' is already registered.";
        } else {
            $stmt = $conn->prepare('INSERT INTO residents (student_number, first_name, middle_name, last_name, course_year, contact_number, guardian_contact) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $stmt->bind_param('sssssss', $student_number, $first_name, $middle_name, $last_name, $course_year, $contact_number, $guardian_contact);

            if ($stmt->execute()) {
                $new_resident_id = $stmt->insert_id;
                $success_msg     = 'Tenant added successfully!';

                if ($assign_room_id > 0) {
                    $today  = date('Y-m-d');
                    $assign = $conn->prepare("INSERT INTO room_assignments (resident_id, room_id, date_assigned, status) VALUES (?, ?, ?, 'Active')");
                    $assign->bind_param('iis', $new_resident_id, $assign_room_id, $today);
                    if ($assign->execute()) {
                        syncRoomStatus($conn, $assign_room_id);
                        $success_msg = 'Tenant registered and assigned to room!';
                    }
                    $assign->close();
                }
            } else {
                $error_msg = 'Error adding tenant: ' . $conn->error;
            }
            $stmt->close();
        }
        $check->close();
    }

    if ($action === 'edit') {
        $resident_id      = (int) ($_POST['resident_id'] ?? 0);
        $student_number   = trim($_POST['student_number']);
        $first_name       = trim($_POST['first_name']);
        $middle_name      = trim($_POST['middle_name']);
        $last_name        = trim($_POST['last_name']);
        $course_year      = trim($_POST['course_year']);
        $contact_number   = trim($_POST['contact_number']);
        $guardian_contact = trim($_POST['guardian_contact']);

        if ($resident_id > 0) {
            $stmt = $conn->prepare('UPDATE residents SET student_number = ?, first_name = ?, middle_name = ?, last_name = ?, course_year = ?, contact_number = ?, guardian_contact = ? WHERE resident_id = ?');
            $stmt->bind_param('sssssssi', $student_number, $first_name, $middle_name, $last_name, $course_year, $contact_number, $guardian_contact, $resident_id);
            if ($stmt->execute()) {
                $success_msg = 'Tenant profile updated!';
            } else {
                $error_msg = 'Error updating tenant: ' . $conn->error;
            }
            $stmt->close();
        }
    }

    if ($action === 'assign_room') {
        $resident_id   = (int) ($_POST['resident_id'] ?? 0);
        $new_room_id   = (int) ($_POST['room_id'] ?? 0);
        $date_assigned = $_POST['date_assigned'] ?: date('Y-m-d');

        if ($resident_id > 0 && $new_room_id > 0) {
            $old_stmt = $conn->prepare("SELECT assignment_id, room_id FROM room_assignments WHERE resident_id = ? AND status = 'Active'");
            $old_stmt->bind_param('i', $resident_id);
            $old_stmt->execute();
            $old_assign = $old_stmt->get_result()->fetch_assoc();
            $old_stmt->close();

            if ($old_assign) {
                $end_stmt = $conn->prepare("UPDATE room_assignments SET status = 'Vacated', date_vacated = ? WHERE assignment_id = ?");
                $end_stmt->bind_param('si', $date_assigned, $old_assign['assignment_id']);
                $end_stmt->execute();
                $end_stmt->close();
                syncRoomStatus($conn, $old_assign['room_id']);
            }

            $ins = $conn->prepare("INSERT INTO room_assignments (resident_id, room_id, date_assigned, status) VALUES (?, ?, ?, 'Active')");
            $ins->bind_param('iis', $resident_id, $new_room_id, $date_assigned);
            if ($ins->execute()) {
                syncRoomStatus($conn, $new_room_id);
                $success_msg = $old_assign ? 'Tenant transferred to new room!' : 'Tenant assigned to room!';
            } else {
                $error_msg = 'Error assigning room: ' . $conn->error;
            }
            $ins->close();
        }
    }

    if ($action === 'vacate_room') {
        $assignment_id = (int) ($_POST['assignment_id'] ?? 0);
        $room_id       = (int) ($_POST['room_id'] ?? 0);
        $today         = date('Y-m-d');

        if ($assignment_id > 0) {
            $vac = $conn->prepare("UPDATE room_assignments SET status = 'Vacated', date_vacated = ? WHERE assignment_id = ?");
            $vac->bind_param('si', $today, $assignment_id);
            if ($vac->execute()) {
                syncRoomStatus($conn, $room_id);
                $success_msg = 'Tenant checked out. Record saved to stay history.';
            } else {
                $error_msg = 'Error checking out tenant: ' . $conn->error;
            }
            $vac->close();
        }
    }

    if ($action === 'delete') {
        $resident_id = (int) ($_POST['resident_id'] ?? 0);

        if ($resident_id > 0) {
            $check = $conn->prepare("SELECT COUNT(*) FROM room_assignments WHERE resident_id = ? AND status = 'Active'");
            $check->bind_param('i', $resident_id);
            $check->execute();
            $check->bind_result($active_count);
            $check->fetch();
            $check->close();

            if ($active_count > 0) {
                $error_msg = 'Cannot delete tenant while actively assigned to a room. Check them out first.';
            } else {
                $del_hist = $conn->prepare('DELETE FROM room_assignments WHERE resident_id = ?');
                $del_hist->bind_param('i', $resident_id);
                $del_hist->execute();
                $del_hist->close();

                $del = $conn->prepare('DELETE FROM residents WHERE resident_id = ?');
                $del->bind_param('i', $resident_id);
                if ($del->execute()) {
                    $success_msg = 'Tenant deleted permanently.';
                } else {
                    $error_msg = 'Error deleting tenant: ' . $conn->error;
                }
                $del->close();
            }
        }
    }
}

$avail_rooms = [];
$rooms_sql   = "SELECT r.room_id, r.room_number, r.room_type, r.max_capacity, r.monthly_rate, COUNT(ra.assignment_id) AS occupied
                FROM rooms r
                LEFT JOIN room_assignments ra ON r.room_id = ra.room_id AND ra.status = 'Active'
                WHERE r.status != 'Maintenance'
                GROUP BY r.room_id
                HAVING occupied < r.max_capacity
                ORDER BY r.room_number ASC";
$r_res = $conn->query($rooms_sql);
if ($r_res) {
    while ($r = $r_res->fetch_assoc()) {
        $avail_rooms[] = $r;
    }
}

$stay_histories = [];
$hist_sql       = 'SELECT ra.resident_id, ra.date_assigned, ra.date_vacated, ra.status, rm.room_number, rm.room_type, rm.monthly_rate
                   FROM room_assignments ra
                   JOIN rooms rm ON ra.room_id = rm.room_id
                   ORDER BY ra.date_assigned DESC, ra.assignment_id DESC';
$h_res = $conn->query($hist_sql);
if ($h_res) {
    while ($h = $h_res->fetch_assoc()) {
        $stay_histories[$h['resident_id']][] = $h;
    }
}

$search      = trim($_GET['search'] ?? '');
$filter      = $_GET['filter'] ?? 'All';
$view_action = $_GET['action'] ?? '';
$history_id  = (int) ($_GET['history_id'] ?? 0);
$assign_id   = (int) ($_GET['assign_id'] ?? 0);
$edit_id     = (int) ($_GET['edit_id'] ?? 0);

$target_history = null;
$target_assign  = null;
$target_edit    = null;

$sql = "SELECT res.*, ra.assignment_id, ra.room_id, ra.date_assigned, rm.room_number, rm.room_type
        FROM residents res
        LEFT JOIN room_assignments ra ON res.resident_id = ra.resident_id AND ra.status = 'Active'
        LEFT JOIN rooms rm ON ra.room_id = rm.room_id
        ORDER BY res.last_name ASC, res.first_name ASC";
$result = $conn->query($sql);

$total_tenants        = 0;
$active_count         = 0;
$previous_count       = 0;
$new_unassigned_count = 0;
$filtered_tenants     = [];

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $total_tenants++;
        $rid            = (int) $row['resident_id'];
        $history        = $stay_histories[$rid] ?? [];
        $is_active      = !empty($row['room_number']);
        $has_past_stays = !$is_active && count($history) > 0;

        if ($is_active) {
            $active_count++;
            $tenant_type = 'Active';
        } elseif ($has_past_stays) {
            $previous_count++;
            $tenant_type = 'Previous';
        } else {
            $new_unassigned_count++;
            $tenant_type = 'Unassigned';
        }

        $row['full_name']   = trim($row['first_name'] . ' ' . ($row['middle_name'] ?? '') . ' ' . $row['last_name']);
        $row['tenant_type'] = $tenant_type;
        $row['history']     = $history;

        if ($history_id === $rid) $target_history = $row;
        if ($assign_id === $rid)  $target_assign  = $row;
        if ($edit_id === $rid)    $target_edit    = $row;

        $matches_search = ($search === '') ||
                          (stripos($row['student_number'], $search) !== false) ||
                          (stripos($row['full_name'], $search) !== false) ||
                          (stripos($row['course_year'], $search) !== false) ||
                          (stripos($row['room_number'] ?? '', $search) !== false);

        $matches_filter = ($filter === 'All') ||
                          ($filter === 'Active' && $tenant_type === 'Active') ||
                          ($filter === 'Previous' && $tenant_type === 'Previous') ||
                          ($filter === 'Unassigned' && $tenant_type === 'Unassigned');

        if ($matches_search && $matches_filter) {
            $filtered_tenants[] = $row;
        }
    }
}

$nav_items = [
    ['label' => 'Dashboard', 'href' => 'dashboard.php',     'active' => false],
    ['label' => 'Rooms',     'href' => 'rooms.php',         'active' => false],
    ['label' => 'Tenants',   'href' => 'manage_tenant.php', 'active' => true],
    ['label' => 'Payments',  'href' => 'payments.php',      'active' => false],
    ['label' => 'Accounts',  'href' => 'accounts.php',      'active' => false],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tenants - Roomly</title>
    <link rel="preconnect" href="https://googleapis.com">
    <link rel="preconnect" href="https://gstatic.com" crossorigin>
    <link href="https://googleapis.com" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="dashboard-page">
    <div class="dashboard-shell">
        <aside class="dashboard-sidebar" aria-label="Sidebar">
            <div class="dashboard-sidebar-top">
                <a href="dashboard.php" class="sidebar-brand-link">
                    <div class="brand">
                        <div class="logo-mark" aria-hidden="true"></div>
                        <span class="brand-name">Roomly</span>
                    </div>
                </a>
                <nav class="sidebar-nav" aria-label="Primary">
                    <ul class="sidebar-nav-list">
                        <?php foreach ($nav_items as $item): ?>
                            <?php $dot_src = $item['active'] ? 'assets/icons/nav-dot-active.svg' : 'assets/icons/nav-dot-inactive.svg'; ?>
                            <li>
                                <a href="<?= e($item['href']) ?>" class="sidebar-nav-link" <?= $item['active'] ? 'aria-current="page"' : '' ?>>
                                    <img src="<?= e($dot_src) ?>" alt="" width="7" height="7" class="sidebar-nav-dot" aria-hidden="true">
                                    <span><?= e($item['label']) ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </nav>
            </div>
            <div class="sidebar-footer">
                <div class="sidebar-account">
                    <span class="sidebar-account-name"><?= e($account_name) ?></span>
                    <span class="sidebar-account-role"><?= e($account_role) ?></span>
                </div>
                <a href="logout.php" class="btn-sidebar-logout">Log out</a>
            </div>
        </aside>

        <main class="dashboard-main">
            <header class="dashboard-header">
                <div class="dashboard-title-block">
                    <h1>Tenants &amp; Room Assignments</h1>
                    <p>Register residents, assign or transfer rooms, and track stay history.</p>
                </div>
                <a href="manage_tenant.php?action=add" class="btn-primary-action">+ Add Tenant</a>
            </header>

            <?php if ($success_msg !== ''): ?><div class="alert-success"><?= e($success_msg) ?></div><?php endif; ?>
            <?php if ($error_msg !== ''): ?><div class="alert alert-error"><?= e($error_msg) ?></div><?php endif; ?>

            <!-- Inline Card 1: Add New Tenant -->
            <?php if ($view_action === 'add'): ?>
                <section class="transactions-card" style="margin-bottom: 1.5rem; padding: 1.5rem;">
                    <div class="transactions-header" style="padding: 0 0 1rem 0; border-bottom: 1px solid #e5e7eb; margin-bottom: 1rem;">
                        <h2>Add New Tenant</h2>
                        <a href="manage_tenant.php" class="btn-sm">Cancel</a>
                    </div>
                    <form method="POST" action="manage_tenant.php">
                        <input type="hidden" name="action" value="add">
                        <div class="form-row">
                            <div class="form-group"><label>Student Number *</label><input type="text" name="student_number" required></div>
                            <div class="form-group"><label>Course &amp; Year *</label><input type="text" name="course_year" placeholder="e.g., BSIT - 2nd Year" required></div>
                        </div>
                        <div class="form-row">
                            <div class="form-group"><label>First Name *</label><input type="text" name="first_name" required></div>
                            <div class="form-group"><label>Middle Name</label><input type="text" name="middle_name"></div>
                        </div>
                        <div class="form-row">
                            <div class="form-group"><label>Last Name *</label><input type="text" name="last_name" required></div>
                            <div class="form-group"><label>Contact Number *</label><input type="text" name="contact_number" required></div>
                        </div>
                        <div class="form-row">
                            <div class="form-group"><label>Guardian Contact *</label><input type="text" name="guardian_contact" required></div>
                            <div class="form-group">
                                <label>Assign to Room (Optional)</label>
                                <select name="room_id">
                                    <option value="0">-- Leave Unassigned --</option>
                                    <?php foreach ($avail_rooms as $rm): ?>
                                        <option value="<?= (int) $rm['room_id'] ?>">
                                            Room <?= e($rm['room_number']) ?> (<?= e($rm['room_type']) ?> - <?= $rm['occupied'] ?>/<?= $rm['max_capacity'] ?> beds)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <button type="submit" class="btn-primary-action" style="border:none; cursor:pointer;">Save Tenant</button>
                    </form>
                </section>
            <?php endif; ?>

            <!-- Inline Card 2: Profile & Stay History -->
            <?php if ($target_history): ?>
                <section class="transactions-card" style="margin-bottom: 1.5rem; padding: 1.5rem;">
                    <div class="transactions-header" style="padding: 0 0 1rem 0; border-bottom: 1px solid #e5e7eb; margin-bottom: 1rem;">
                        <h2>Profile &amp; Stay History: <?= e($target_history['full_name']) ?></h2>
                        <a href="manage_tenant.php" class="btn-sm">Close</a>
                    </div>
                    <div class="profile-grid">
                        <div class="p-item"><small>Student Number</small><strong><?= e($target_history['student_number']) ?></strong></div>
                        <div class="p-item"><small>Status</small><strong><?= e($target_history['tenant_type']) ?> Tenant</strong></div>
                        <div class="p-item"><small>Course &amp; Year</small><strong><?= e($target_history['course_year']) ?></strong></div>
                        <div class="p-item"><small>Contact</small><strong><?= e($target_history['contact_number']) ?></strong></div>
                        <div class="p-item" style="grid-column: span 2;"><small>Guardian Contact</small><strong><?= e($target_history['guardian_contact']) ?></strong></div>
                    </div>
                    <h4 style="margin-bottom:0.75rem; font-size:0.95rem;">Dormitory Room History</h4>
                    <?php if (empty($target_history['history'])): ?>
                        <p style="color:#6b7280; font-size:0.88rem;">No room assignment history recorded yet.</p>
                    <?php else: ?>
                        <?php foreach ($target_history['history'] as $item): ?>
                            <?php $isAct = $item['status'] === 'Active'; ?>
                            <div class="timeline-item <?= $isAct ? '' : 'vacated' ?>">
                                <div style="display:flex; justify-content:space-between;">
                                    <strong>Room <?= e($item['room_number']) ?> (<?= e($item['room_type']) ?>)</strong>
                                    <span style="font-size:0.78rem; font-weight:600;"><?= e($item['status']) ?></span>
                                </div>
                                <div style="font-size:0.82rem; color:#4b5563; margin-top:4px;">
                                    <?= e($item['date_assigned']) ?> to <?= $isAct ? 'Present' : e($item['date_vacated']) ?> &bull; ₱<?= number_format((float) $item['monthly_rate'], 2) ?>/mo
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <!-- Inline Card 3: Assign / Transfer Room -->
            <?php if ($target_assign): ?>
                <section class="transactions-card" style="margin-bottom: 1.5rem; padding: 1.5rem;">
                    <div class="transactions-header" style="padding: 0 0 1rem 0; border-bottom: 1px solid #e5e7eb; margin-bottom: 1rem;">
                        <h2><?= $target_assign['tenant_type'] === 'Active' ? 'Transfer Room:' : 'Assign Room:' ?> <?= e($target_assign['full_name']) ?></h2>
                        <a href="manage_tenant.php" class="btn-sm">Cancel</a>
                    </div>
                    <form method="POST" action="manage_tenant.php">
                        <input type="hidden" name="action" value="assign_room">
                        <input type="hidden" name="resident_id" value="<?= (int) $target_assign['resident_id'] ?>">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Select Available Room *</label>
                                <select name="room_id" required>
                                    <option value="">-- Choose Room --</option>
                                    <?php foreach ($avail_rooms as $rm): ?>
                                        <option value="<?= (int) $rm['room_id'] ?>">
                                            Room <?= e($rm['room_number']) ?> - <?= e($rm['room_type']) ?> (<?= $rm['occupied'] ?>/<?= $rm['max_capacity'] ?> beds) - ₱<?= number_format((float) $rm['monthly_rate'], 2) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Move-In Date *</label>
                                <input type="date" name="date_assigned" value="<?= date('Y-m-d') ?>" required>
                            </div>
                        </div>
                        <button type="submit" class="btn-primary-action" style="border:none; cursor:pointer;">Confirm Assignment</button>
                    </form>
                </section>
            <?php endif; ?>

            <!-- Inline Card 4: Edit Tenant Profile -->
            <?php if ($target_edit): ?>
                <section class="transactions-card" style="margin-bottom: 1.5rem; padding: 1.5rem;">
                    <div class="transactions-header" style="padding: 0 0 1rem 0; border-bottom: 1px solid #e5e7eb; margin-bottom: 1rem;">
                        <h2>Edit Tenant Profile: <?= e($target_edit['full_name']) ?></h2>
                        <a href="manage_tenant.php" class="btn-sm">Cancel</a>
                    </div>
                    <form method="POST" action="manage_tenant.php">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="resident_id" value="<?= (int) $target_edit['resident_id'] ?>">
                        <div class="form-row">
                            <div class="form-group"><label>Student Number *</label><input type="text" name="student_number" value="<?= e($target_edit['student_number']) ?>" required></div>
                            <div class="form-group"><label>Course &amp; Year *</label><input type="text" name="course_year" value="<?= e($target_edit['course_year']) ?>" required></div>
                        </div>
                        <div class="form-row">
                            <div class="form-group"><label>First Name *</label><input type="text" name="first_name" value="<?= e($target_edit['first_name']) ?>" required></div>
                            <div class="form-group"><label>Middle Name</label><input type="text" name="middle_name" value="<?= e($target_edit['middle_name'] ?? '') ?>"></div>
                        </div>
                        <div class="form-row">
                            <div class="form-group"><label>Last Name *</label><input type="text" name="last_name" value="<?= e($target_edit['last_name']) ?>" required></div>
                            <div class="form-group"><label>Contact Number *</label><input type="text" name="contact_number" value="<?= e($target_edit['contact_number']) ?>" required></div>
                        </div>
                        <div class="form-group"><label>Guardian Contact *</label><input type="text" name="guardian_contact" value="<?= e($target_edit['guardian_contact']) ?>" required></div>
                        <button type="submit" class="btn-primary-action" style="border:none; cursor:pointer;">Update Profile</button>
                    </form>
                </section>
            <?php endif; ?>

            <section class="kpi-grid">
                <article class="kpi-card">
                    <p class="kpi-label">Active Tenants</p>
                    <p class="kpi-value"><?= $active_count ?></p>
                    <p class="kpi-sub">Out of <?= $total_tenants ?> registered</p>
                </article>
                <article class="kpi-card">
                    <p class="kpi-label">Previous Tenants</p>
                    <p class="kpi-value"><?= $previous_count ?></p>
                    <p class="kpi-sub">Checked out / vacated</p>
                </article>
                <article class="kpi-card">
                    <p class="kpi-label">Unassigned</p>
                    <p class="kpi-value"><?= $new_unassigned_count ?></p>
                    <p class="kpi-sub">Pending room assignment</p>
                </article>
            </section>

            <form method="GET" class="filter-bar">
                <input type="text" name="search" class="search-input" placeholder="Search by Student #, Name, Course, or Room #..." value="<?= e($search) ?>">
                <select name="filter" class="status-select">
                    <option value="All" <?= $filter === 'All' ? 'selected' : '' ?>>All Tenants</option>
                    <option value="Active" <?= $filter === 'Active' ? 'selected' : '' ?>>Active Only</option>
                    <option value="Previous" <?= $filter === 'Previous' ? 'selected' : '' ?>>Previous Tenants</option>
                    <option value="Unassigned" <?= $filter === 'Unassigned' ? 'selected' : '' ?>>Unassigned</option>
                </select>
                <button type="submit" class="btn-primary-action" style="border:none; cursor:pointer;">Search</button>
                <?php if ($search !== '' || $filter !== 'All'): ?>
                    <a href="manage_tenant.php" class="btn-outline-action">Reset</a>
                <?php endif; ?>
            </form>

                        <section class="transactions-card">
                <div class="transactions-header">
                    <h2>Resident Directory (<?= count($filtered_tenants) ?>)</h2>
                </div>
                <div class="transactions-table-wrap">
                    <table class="transactions-table">
                        <thead>
                            <tr>
                                <th>Tenant</th>
                                <th>Course &amp; Year</th>
                                <th>Contact</th>
                                <th>Status &amp; Room</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($filtered_tenants)): ?>
                                <tr><td colspan="5" class="transactions-empty">No tenants found. Click "+ Add Tenant" to register one.</td></tr>
                            <?php else: ?>
                                <?php foreach ($filtered_tenants as $t): ?>
                                    <tr>
                                        <th>
                                            <?= e($t['full_name']) ?>
                                            <div style="font-size:0.76rem; color:#6b7280; font-weight:400;"><?= e($t['student_number']) ?></div>
                                        </th>
                                        <td><?= e($t['course_year']) ?></td>
                                        <td>
                                            <div><?= e($t['contact_number']) ?></div>
                                            <small style="color:#6b7280;">Guardian: <?= e($t['guardian_contact']) ?></small>
                                        </td>
                                        <td>
                                            <?php if ($t['tenant_type'] === 'Active'): ?>
                                                <span class="status-badge status-badge--paid">Room <?= e($t['room_number']) ?></span>
                                                <div style="font-size:0.76rem; color:#6b7280; margin-top:2px;">Since <?= date('M d, Y', strtotime($t['date_assigned'])) ?></div>
                                            <?php elseif ($t['tenant_type'] === 'Previous'): ?>
                                                <?php $lastStay = $t['history'][0]; ?>
                                                <span class="status-badge status-badge--overdue">Previous</span>
                                                <div style="font-size:0.76rem; color:#6b7280; margin-top:2px;">Last: Room <?= e($lastStay['room_number']) ?></div>
                                            <?php else: ?>
                                                <span class="status-badge status-badge--unpaid">Unassigned</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="actions-cell">
                                                <a href="manage_tenant.php?history_id=<?= (int) $t['resident_id'] ?>" class="btn-sm">History</a>
                                                <a href="manage_tenant.php?assign_id=<?= (int) $t['resident_id'] ?>" class="btn-sm btn-sm-dark">
                                                    <?= $t['tenant_type'] === 'Active' ? 'Transfer' : 'Assign' ?>
                                                </a>
                                                <?php if (!empty($t['assignment_id'])): ?>
                                                    <form method="POST" style="display:inline;">
                                                        <input type="hidden" name="action" value="vacate_room">
                                                        <input type="hidden" name="assignment_id" value="<?= (int) $t['assignment_id'] ?>">
                                                        <input type="hidden" name="room_id" value="<?= (int) $t['room_id'] ?>">
                                                        <button type="submit" class="btn-sm">Vacate</button>
                                                    </form>
                                                <?php endif; ?>
                                                <a href="manage_tenant.php?edit_id=<?= (int) $t['resident_id'] ?>" class="btn-sm">Edit</a>
                                                <form method="POST" style="display:inline;">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="resident_id" value="<?= (int) $t['resident_id'] ?>">
                                                    <button type="submit" class="btn-sm btn-sm-del">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
</body>
</html>
