<?php
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once 'config.php';

// Optional: Uncomment once login session variable is finalized
// if (!isset($_SESSION['user_id'])) {
//     header("Location: login.php");
//     exit();
// }

$success_msg = '';
$error_msg = '';

// 1. HANDLE POST ACTIONS (EDIT & DELETE)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $room_id = (int)($_POST['room_id'] ?? 0);

    // EDIT ROOM
    if ($action === 'edit' && $room_id > 0) {
        $room_type = trim($_POST['room_type']);
        $max_capacity = (int)$_POST['max_capacity'];
        $monthly_rate = (float)$_POST['monthly_rate'];
        $status = $_POST['status']; // 'Available', 'Full', or 'Maintenance'

        // Check active tenants before updating
        $stmt = $conn->prepare("SELECT COUNT(*) FROM room_assignments WHERE room_id = ? AND status = 'Active'");
        $stmt->bind_param("i", $room_id);
        $stmt->execute();
        $stmt->bind_result($active_tenants);
        $stmt->fetch();
        $stmt->close();

        if ($max_capacity < 1) {
            $error_msg = "Max capacity must be at least 1.";
        } elseif ($max_capacity < $active_tenants) {
            $error_msg = "Cannot reduce capacity to $max_capacity because $active_tenants active tenant(s) are currently assigned.";
        } elseif ($status === 'Maintenance' && $active_tenants > 0) {
            $error_msg = "Cannot set room to Maintenance while $active_tenants active tenant(s) are still assigned.";
        } else {
            // Auto-adjust status to 'Full' if active tenants equal max capacity
            if ($status !== 'Maintenance' && $active_tenants >= $max_capacity) {
                $status = 'Full';
            } elseif ($status === 'Full' && $active_tenants < $max_capacity) {
                $status = 'Available';
            }

            $update = $conn->prepare("UPDATE rooms SET room_type = ?, max_capacity = ?, monthly_rate = ?, status = ? WHERE room_id = ?");
            $update->bind_param("sidsi", $room_type, $max_capacity, $monthly_rate, $status, $room_id);
            
            if ($update->execute()) {
                $success_msg = "Room updated successfully!";
            } else {
                $error_msg = "Error updating room: " . $conn->error;
            }
            $update->close();
        }
    }

    // DELETE ROOM
    if ($action === 'delete' && $room_id > 0) {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM room_assignments WHERE room_id = ?");
        $stmt->bind_param("i", $room_id);
        $stmt->execute();
        $stmt->bind_result($assignment_count);
        $stmt->fetch();
        $stmt->close();

        if ($assignment_count > 0) {
            $error_msg = "Cannot delete this room because it has active or past tenant assignment records.";
        } else {
            $del = $conn->prepare("DELETE FROM rooms WHERE room_id = ?");
            $del->bind_param("i", $room_id);
            if ($del->execute()) {
                $success_msg = "Room deleted permanently.";
            } else {
                $error_msg = "Error deleting room: " . $conn->error;
            }
            $del->close();
        }
    }
}

// 2. FETCH ROOMS WITH LIVE OCCUPANCY COUNT
$search = trim($_GET['search'] ?? '');
$status_filter = $_GET['status'] ?? 'All';
$search_param = "%" . $search . "%";

$sql = "SELECT 
            r.room_id,
            r.room_number,
            r.room_type,
            r.max_capacity,
            r.monthly_rate,
            r.status AS db_status,
            COUNT(ra.assignment_id) AS current_tenants
        FROM rooms r
        LEFT JOIN room_assignments ra 
            ON r.room_id = ra.room_id AND ra.status = 'Active'
        WHERE r.room_number LIKE ? OR r.room_type LIKE ?
        GROUP BY r.room_id
        ORDER BY r.room_number ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $search_param, $search_param);
$stmt->execute();
$result = $stmt->get_result();

$available_count = 0;
$occupied_count = 0;
$maintenance_count = 0;
$total_rooms = 0;
$filtered_rooms = [];

while ($row = $result->fetch_assoc()) {
    $total_rooms++;

    // Determine effective display status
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

    if ($status_filter === 'All' || $display_status === $status_filter) {
        $filtered_rooms[] = $row;
    }
}
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dormitory Rooms Management</title>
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
            max-width: 1150px;
            margin: 0 auto;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }

        .page-header h1 {
            font-size: 1.75rem;
            color: #1e293b;
        }

        .btn-back {
            text-decoration: none;
            background-color: #e2e8f0;
            color: #334155;
            padding: 0.5rem 1rem;
            border-radius: 6px;
            font-weight: 500;
            transition: background 0.2s;
        }

        .btn-back:hover { background-color: #cbd5e1; }

        /* Alerts */
        .alert {
            padding: 0.9rem 1.25rem;
            border-radius: 8px;
            margin-bottom: 1.25rem;
            font-weight: 500;
        }
        .alert-success { background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; }
        .alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }

        /* Summary Cards */
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1.25rem;
            margin-bottom: 1.75rem;
        }

        .card {
            background: #ffffff;
            padding: 1.25rem 1.5rem;
            border-radius: 10px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.05);
            border-left: 5px solid #3b82f6;
        }

        .card.available { border-left-color: #10b981; }
        .card.occupied { border-left-color: #ef4444; }
        .card.maintenance { border-left-color: #f59e0b; }

        .card-title {
            font-size: 0.875rem;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 0.5rem;
        }

        .card-value {
            font-size: 2rem;
            font-weight: 700;
            color: #0f172a;
        }

        /* Search & Filter Bar */
        .filter-bar {
            display: flex;
            gap: 0.75rem;
            margin-bottom: 1.25rem;
            flex-wrap: wrap;
        }

        .search-input, .status-select {
            padding: 0.65rem 1rem;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 0.95rem;
            background: #fff;
        }

        .search-input {
            flex: 1;
            min-width: 240px;
        }

        .btn-filter {
            background-color: #2563eb;
            color: #fff;
            border: none;
            padding: 0.65rem 1.25rem;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 500;
        }

        .btn-filter:hover { background-color: #1d4ed8; }

        /* Data Table */
        .table-wrapper {
            background: #ffffff;
            border-radius: 10px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.05);
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
        }

        thead {
            background-color: #1e293b;
            color: #ffffff;
        }

        th, td {
            padding: 1rem 1.25rem;
            border-bottom: 1px solid #e2e8f0;
        }

        tbody tr:hover { background-color: #f8fafc; }

        /* Status Badges */
        .badge {
            display: inline-block;
            padding: 0.3rem 0.75rem;
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .badge-vacant { background: #d1fae5; color: #065f46; }
        .badge-partial { background: #dbeafe; color: #1e40af; }
        .badge-full { background: #fee2e2; color: #991b1b; }
        .badge-maintenance { background: #fef3c7; color: #92400e; }

        /* Action Buttons */
        .actions {
            display: flex;
            gap: 0.5rem;
        }

        .btn-edit, .btn-delete {
            padding: 0.4rem 0.8rem;
            border: none;
            border-radius: 5px;
            font-size: 0.85rem;
            cursor: pointer;
            font-weight: 500;
        }

        .btn-edit { background-color: #e0f2fe; color: #0369a1; }
        .btn-edit:hover { background-color: #bae6fd; }

        .btn-delete { background-color: #fee2e2; color: #b91c1c; }
        .btn-delete:hover { background-color: #fecaca; }

        /* Modal Styles */
        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.5);
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }

        .modal-overlay.active { display: flex; }

        .modal-box {
            background: #fff;
            width: 100%;
            max-width: 450px;
            border-radius: 10px;
            padding: 1.5rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.25rem;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 0.75rem;
        }

        .close-btn {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #64748b;
        }

        .form-group { margin-bottom: 1rem; }

        .form-group label {
            display: block;
            font-size: 0.9rem;
            font-weight: 600;
            margin-bottom: 0.4rem;
            color: #334155;
        }

        .form-group input, .form-group select {
            width: 100%;
            padding: 0.6rem;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
        }

        .modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 0.75rem;
            margin-top: 1.5rem;
        }

        .btn-save {
            background-color: #2563eb;
            color: #fff;
            border: none;
            padding: 0.6rem 1.25rem;
            border-radius: 6px;
            cursor: pointer;
        }
    </style>
</head>
<body>

<div class="container">
    <div class="page-header">
        <h1>Dormitory Rooms</h1>
        <a href="dashboard.php" class="btn-back">&larr; Back to Dashboard</a>
    </div>

    <?php if ($success_msg): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success_msg) ?></div>
    <?php endif; ?>

    <?php if ($error_msg): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error_msg) ?></div>
    <?php endif; ?>

    <!-- Summary Cards -->
    <div class="summary-grid">
        <div class="card available">
            <div class="card-title">Available Rooms</div>
            <div class="card-value"><?= $available_count ?></div>
        </div>
        <div class="card occupied">
            <div class="card-title">Full / Occupied</div>
            <div class="card-value"><?= $occupied_count ?></div>
        </div>
        <div class="card maintenance">
            <div class="card-title">Under Maintenance</div>
            <div class="card-value"><?= $maintenance_count ?></div>
        </div>
        <div class="card">
            <div class="card-title">Total Rooms</div>
            <div class="card-value"><?= $total_rooms ?></div>
        </div>
    </div>

    <!-- Search & Filter Bar -->
    <form method="GET" class="filter-bar">
        <input type="text" name="search" class="search-input" placeholder="Search by Room Number or Room Type..." value="<?= htmlspecialchars($search) ?>">
        <select name="status" class="status-select">
            <option value="All" <?= $status_filter === 'All' ? 'selected' : '' ?>>All Statuses</option>
            <option value="Vacant" <?= $status_filter === 'Vacant' ? 'selected' : '' ?>>Vacant</option>
            <option value="Partially Occupied" <?= $status_filter === 'Partially Occupied' ? 'selected' : '' ?>>Partially Occupied</option>
            <option value="Full" <?= $status_filter === 'Full' ? 'selected' : '' ?>>Full</option>
            <option value="Maintenance" <?= $status_filter === 'Maintenance' ? 'selected' : '' ?>>Maintenance</option>
        </select>
        <button type="submit" class="btn-filter">Search</button>
        <?php if ($search !== '' || $status_filter !== 'All'): ?>
            <a href="rooms.php" class="btn-back" style="display:flex;align-items:center;">Reset</a>
        <?php endif; ?>
    </form>

    <!-- Rooms Table -->
    <div class="table-wrapper">
        <table>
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
                    <tr>
                        <td colspan="6" style="text-align:center; padding: 2rem; color: #64748b;">
                            No rooms found. Make sure rooms are added in phpMyAdmin.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($filtered_rooms as $room): ?>
                        <?php
                            $badge_class = match($room['display_status']) {
                                'Vacant' => 'badge-vacant',
                                'Partially Occupied' => 'badge-partial',
                                'Full' => 'badge-full',
                                'Maintenance' => 'badge-maintenance',
                                default => 'badge-vacant'
                            };
                        ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($room['room_number']) ?></strong></td>
                            <td><?= htmlspecialchars($room['room_type']) ?></td>
                            <td><?= $room['current_tenants'] ?> / <?= $room['max_capacity'] ?></td>
                            <td>₱<?= number_format($room['monthly_rate'], 2) ?></td>
                            <td><span class="badge <?= $badge_class ?>"><?= $room['display_status'] ?></span></td>
                            <td class="actions">
                                <button type="button" class="btn-edit" 
                                    onclick="openEditModal(
                                        <?= $room['room_id'] ?>, 
                                        '<?= htmlspecialchars($room['room_number'], ENT_QUOTES) ?>', 
                                        '<?= htmlspecialchars($room['room_type'], ENT_QUOTES) ?>', 
                                        <?= $room['max_capacity'] ?>, 
                                        '<?= $room['monthly_rate'] ?>', 
                                        '<?= $room['db_status'] ?>'
                                    )">Edit</button>

                                <form method="POST" style="display:inline;" onsubmit="return confirm('Delete Room <?= htmlspecialchars($room['room_number'], ENT_QUOTES) ?> permanently?');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="room_id" value="<?= $room['room_id'] ?>">
                                    <button type="submit" class="btn-delete">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Edit Room Modal -->
<div class="modal-overlay" id="editModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 id="modalTitle">Edit Room</h3>
            <button type="button" class="close-btn" onclick="closeEditModal()">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="room_id" id="editRoomId">

            <div class="form-group">
                <label>Room Type</label>
                <input type="text" name="room_type" id="editRoomType" required>
            </div>
            <div class="form-group">
                <label>Max Tenants (Capacity)</label>
                <input type="number" name="max_capacity" id="editCapacity" min="1" required>
            </div>
            <div class="form-group">
                <label>Monthly Rate (₱)</label>
                <input type="number" step="0.01" name="monthly_rate" id="editRate" required>
            </div>
            <div class="form-group">
                <label>Operational Status</label>
                <select name="status" id="editStatus">
                    <option value="Available">Available</option>
                    <option value="Maintenance">Maintenance</option>
                </select>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn-back" onclick="closeEditModal()">Cancel</button>
                <button type="submit" class="btn-save">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openEditModal(id, roomNum, type, capacity, rate, status) {
        document.getElementById('modalTitle').innerText = 'Edit Room ' + roomNum;
        document.getElementById('editRoomId').value = id;
        document.getElementById('editRoomType').value = type;
        document.getElementById('editCapacity').value = capacity;
        document.getElementById('editRate').value = rate;
        document.getElementById('editStatus').value = (status === 'Maintenance') ? 'Maintenance' : 'Available';
        document.getElementById('editModal').classList.add('active');
    }

    function closeEditModal() {
        document.getElementById('editModal').classList.remove('active');
    }
</script>

</body>
</html>
