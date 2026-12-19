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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action  = $_POST['action'] ?? '';
    $room_id = (int) ($_POST['room_id'] ?? 0);

    if ($action === 'edit' && $room_id > 0) {
        $room_type    = trim($_POST['room_type']);
        $max_capacity = (int) $_POST['max_capacity'];
        $monthly_rate = (float) $_POST['monthly_rate'];
        $status       = $_POST['status'];

        $stmt = $conn->prepare("SELECT COUNT(*) FROM room_assignments WHERE room_id = ? AND status = 'Active'");
        $stmt->bind_param('i', $room_id);
        $stmt->execute();
        $stmt->bind_result($active_tenants);
        $stmt->fetch();
        $stmt->close();

        if ($max_capacity < 1) {
            $error_msg = 'Max capacity must be at least 1.';
        } elseif ($max_capacity < $active_tenants) {
            $error_msg = "Cannot reduce capacity to $max_capacity because $active_tenants active tenant(s) are currently assigned.";
        } elseif ($status === 'Maintenance' && $active_tenants > 0) {
            $error_msg = "Cannot set room to Maintenance while $active_tenants active tenant(s) are still assigned.";
        } else {
            if ($status !== 'Maintenance' && $active_tenants >= $max_capacity) {
                $status = 'Full';
            } elseif ($status === 'Full' && $active_tenants < $max_capacity) {
                $status = 'Available';
            }

            $update = $conn->prepare('UPDATE rooms SET room_type = ?, max_capacity = ?, monthly_rate = ?, status = ? WHERE room_id = ?');
            $update->bind_param('sidsi', $room_type, $max_capacity, $monthly_rate, $status, $room_id);
            if ($update->execute()) {
                $success_msg = 'Room updated successfully!';
            } else {
                $error_msg = 'Error updating room: ' . $conn->error;
            }
            $update->close();
        }
    }

    if ($action === 'delete' && $room_id > 0) {
        $stmt = $conn->prepare('SELECT COUNT(*) FROM room_assignments WHERE room_id = ?');
        $stmt->bind_param('i', $room_id);
        $stmt->execute();
        $stmt->bind_result($assignment_count);
        $stmt->fetch();
        $stmt->close();

        if ($assignment_count > 0) {
            $error_msg = 'Cannot delete this room because it has active or past tenant assignment records.';
        } else {
            $del = $conn->prepare('DELETE FROM rooms WHERE room_id = ?');
            $del->bind_param('i', $room_id);
            if ($del->execute()) {
                $success_msg = 'Room deleted permanently.';
            } else {
                $error_msg = 'Error deleting room: ' . $conn->error;
            }
            $del->close();
        }
    }
}

$search        = trim($_GET['search'] ?? '');
$status_filter = $_GET['status'] ?? 'All';
$edit_id       = (int) ($_GET['edit_id'] ?? 0);
$target_room   = null;

$sql = "SELECT r.room_id, r.room_number, r.room_type, r.max_capacity, r.monthly_rate, r.status AS db_status,
               COUNT(ra.assignment_id) AS current_tenants
        FROM rooms r
        LEFT JOIN room_assignments ra ON r.room_id = ra.room_id AND ra.status = 'Active'
        GROUP BY r.room_id
        ORDER BY r.room_number ASC";
$result = $conn->query($sql);

$available_count   = 0;
$occupied_count    = 0;
$maintenance_count = 0;
$total_rooms       = 0;
$filtered_rooms    = [];

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $total_rooms++;
        if ($row['db_status'] === 'Maintenance') {
            $display_status = 'Maintenance';
            $maintenance_count++;
        } elseif ($row['current_tenants'] >= $row['max_capacity']) {
            $display_status = 'Full';
            $occupied_count++;
        } elseif ($row['current_tenants'] > 0) {
            $display_status = 'Partially Occupied';
            $available_count++;
        } else {
            $display_status = 'Vacant';
            $available_count++;
        }

        $row['display_status'] = $display_status;

        if ($edit_id > 0 && (int) $row['room_id'] === $edit_id) {
            $target_room = $row;
        }

        $matches_search = ($search === '') || (stripos($row['room_number'], $search) !== false) || (stripos($row['room_type'], $search) !== false);
        $matches_status = ($status_filter === 'All') || ($display_status === $status_filter);

        if ($matches_search && $matches_status) {
            $filtered_rooms[] = $row;
        }
    }
}

$nav_items = [
    ['label' => 'Dashboard', 'href' => 'dashboard.php',     'active' => false],
    ['label' => 'Rooms',     'href' => 'rooms.php',         'active' => true],
    ['label' => 'Tenants',   'href' => 'manage_tenant.php', 'active' => false],
    ['label' => 'Payments',  'href' => 'payments.php',      'active' => false],
    ['label' => 'Accounts',  'href' => 'accounts.php',      'active' => false],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rooms - Roomly</title>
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
                    <h1>Dormitory Rooms</h1>
                    <p>Monitor bed occupancy, adjust monthly rates, and manage room availability.</p>
                </div>
            </header>

            <?php if ($success_msg !== ''): ?><div class="alert-success"><?= e($success_msg) ?></div><?php endif; ?>
            <?php if ($error_msg !== ''): ?><div class="alert alert-error"><?= e($error_msg) ?></div><?php endif; ?>

            <!-- Pure PHP Inline Edit Room Form (Appears when clicking "Edit") -->
            <?php if ($target_room): ?>
                <section class="transactions-card" style="margin-bottom: 1.5rem; padding: 1.5rem;">
                    <div class="transactions-header" style="padding: 0 0 1rem 0; border-bottom: 1px solid #e5e7eb; margin-bottom: 1rem;">
                        <h2>Edit Room <?= e($target_room['room_number']) ?></h2>
                        <a href="rooms.php" class="btn-sm">Cancel</a>
                    </div>
                    <form method="POST" action="rooms.php">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="room_id" value="<?= (int) $target_room['room_id'] ?>">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Room Type</label>
                                <input type="text" name="room_type" value="<?= e($target_room['room_type']) ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Max Tenants (Capacity)</label>
                                <input type="number" name="max_capacity" min="1" value="<?= (int) $target_room['max_capacity'] ?>" required>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Monthly Rate (₱)</label>
                                <input type="number" step="0.01" name="monthly_rate" value="<?= (float) $target_room['monthly_rate'] ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Operational Status</label>
                                <select name="status">
                                    <option value="Available" <?= $target_room['db_status'] !== 'Maintenance' ? 'selected' : '' ?>>Available</option>
                                    <option value="Maintenance" <?= $target_room['db_status'] === 'Maintenance' ? 'selected' : '' ?>>Maintenance</option>
                                </select>
                            </div>
                        </div>
                        <button type="submit" class="btn-primary-action" style="border:none; cursor:pointer;">Save Changes</button>
                    </form>
                </section>
            <?php endif; ?>

            <section class="kpi-grid">
                <article class="kpi-card">
                    <p class="kpi-label">Available Rooms</p>
                    <p class="kpi-value"><?= $available_count ?></p>
                    <p class="kpi-sub">Rooms with open beds</p>
                </article>
                <article class="kpi-card">
                    <p class="kpi-label">Full / Occupied</p>
                    <p class="kpi-value"><?= $occupied_count ?></p>
                    <p class="kpi-sub">At maximum capacity</p>
                </article>
                <article class="kpi-card">
                    <p class="kpi-label">Under Maintenance</p>
                    <p class="kpi-value"><?= $maintenance_count ?></p>
                    <p class="kpi-sub">Out of <?= $total_rooms ?> total rooms</p>
                </article>
            </section>

            <form method="GET" class="filter-bar">
                <input type="text" name="search" class="search-input" placeholder="Search by Room Number or Room Type..." value="<?= e($search) ?>">
                <select name="status" class="status-select">
                    <option value="All" <?= $status_filter === 'All' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="Vacant" <?= $status_filter === 'Vacant' ? 'selected' : '' ?>>Vacant</option>
                    <option value="Partially Occupied" <?= $status_filter === 'Partially Occupied' ? 'selected' : '' ?>>Partially Occupied</option>
                    <option value="Full" <?= $status_filter === 'Full' ? 'selected' : '' ?>>Full</option>
                    <option value="Maintenance" <?= $status_filter === 'Maintenance' ? 'selected' : '' ?>>Maintenance</option>
                </select>
                <button type="submit" class="btn-primary-action" style="border:none; cursor:pointer;">Search</button>
                <?php if ($search !== '' || $status_filter !== 'All'): ?>
                    <a href="rooms.php" class="btn-outline-action">Reset</a>
                <?php endif; ?>
            </form>

            <section class="transactions-card">
                <div class="transactions-header">
                    <h2>Room Inventory (<?= count($filtered_rooms) ?>)</h2>
                </div>
                <div class="transactions-table-wrap">
                    <table class="transactions-table">
                        <thead>
                            <tr>
                                <th>Room #</th>
                                <th>Type</th>
                                <th>Tenants</th>
                                <th>Monthly Rate</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($filtered_rooms)): ?>
                                <tr><td colspan="6" class="transactions-empty">No rooms found matching your filter.</td></tr>
                            <?php else: ?>
                                <?php foreach ($filtered_rooms as $room): ?>
                                    <?php
                                        $badge_class = match($room['display_status']) {
                                            'Vacant', 'Partially Occupied' => 'status-badge--paid',
                                            'Full' => 'status-badge--overdue',
                                            default => 'status-badge--unpaid',
                                        };
                                    ?>
                                    <tr>
                                        <th><?= e($room['room_number']) ?></th>
                                        <td><?= e($room['room_type']) ?></td>
                                        <td><?= $room['current_tenants'] ?> / <?= $room['max_capacity'] ?></td>
                                        <td>₱<?= number_format((float)$room['monthly_rate'], 2) ?></td>
                                        <td><span class="status-badge <?= e($badge_class) ?>"><?= e($room['display_status']) ?></span></td>
                                        <td>
                                            <div class="actions-cell">
                                                <a href="rooms.php?edit_id=<?= (int) $room['room_id'] ?>" class="btn-sm">Edit</a>
                                                <form method="POST" style="display:inline;">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="room_id" value="<?= (int) $room['room_id'] ?>">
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
