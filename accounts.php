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

// HANDLE POST ACTIONS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action         = $_POST['action'] ?? '';
    $target_user_id = (int) ($_POST['user_id'] ?? 0);

    if ($action === 'approve' && $target_user_id > 0) {
        $resident_id = (int) ($_POST['resident_id'] ?? 0);
        $upd         = $conn->prepare("UPDATE account_table SET status = 'Approved' WHERE user_id = ?");
        $upd->bind_param('i', $target_user_id);

        if ($upd->execute()) {
            $success_msg = 'Tenant account approved!';
            if ($resident_id > 0) {
                $clear = $conn->prepare('UPDATE residents SET user_id = NULL WHERE user_id = ?');
                $clear->bind_param('i', $target_user_id);
                $clear->execute();
                $clear->close();

                $link = $conn->prepare('UPDATE residents SET user_id = ? WHERE resident_id = ?');
                $link->bind_param('ii', $target_user_id, $resident_id);
                if ($link->execute()) {
                    $success_msg = 'Account approved and linked to student resident profile!';
                }
                $link->close();
            }
        } else {
            $error_msg = 'Error approving account: ' . $conn->error;
        }
        $upd->close();
    }

    if ($action === 'suspend' && $target_user_id > 0) {
        if ($target_user_id === $user_id) {
            $error_msg = 'You cannot suspend your own Dormitory Admin account.';
        } else {
            $upd = $conn->prepare("UPDATE account_table SET status = 'Pending' WHERE user_id = ?");
            $upd->bind_param('i', $target_user_id);
            if ($upd->execute()) {
                $success_msg = 'Account set back to Pending.';
            }
            $upd->close();
        }
    }

    if ($action === 'delete' && $target_user_id > 0) {
        if ($target_user_id === $user_id) {
            $error_msg = 'You cannot delete your own Dormitory Admin account.';
        } else {
            $unlink = $conn->prepare('UPDATE residents SET user_id = NULL WHERE user_id = ?');
            $unlink->bind_param('i', $target_user_id);
            $unlink->execute();
            $unlink->close();

            $del = $conn->prepare('DELETE FROM account_table WHERE user_id = ?');
            $del->bind_param('i', $target_user_id);
            if ($del->execute()) {
                $success_msg = 'User account deleted permanently.';
            } else {
                $error_msg = 'Error deleting account: ' . $conn->error;
            }
            $del->close();
        }
    }
}

// FETCH RESIDENTS FOR LINKING DROPDOWN
$residents_list = [];
$r_res          = $conn->query('SELECT resident_id, user_id, student_number, first_name, last_name, course_year FROM residents ORDER BY last_name ASC');
if ($r_res) {
    while ($r = $r_res->fetch_assoc()) {
        $residents_list[] = $r;
    }
}

// FETCH ALL ACCOUNTS
$search        = trim($_GET['search'] ?? '');
$status_filter = $_GET['status'] ?? 'All';
$link_user_id  = (int) ($_GET['link_user'] ?? 0);
$target_acc    = null;

$a_sql = "SELECT a.user_id, a.first_name, a.middle_name, a.last_name, a.role, a.username, a.status,
                 res.resident_id AS linked_resident_id, res.student_number
          FROM account_table a
          LEFT JOIN residents res ON a.user_id = res.user_id
          ORDER BY FIELD(a.status, 'Pending', 'Approved'), a.user_id DESC";
$a_res = $conn->query($a_sql);

$total_accounts    = 0;
$pending_count     = 0;
$approved_count    = 0;
$filtered_accounts = [];

if ($a_res) {
    while ($row = $a_res->fetch_assoc()) {
        $total_accounts++;
        if ($row['status'] === 'Pending') $pending_count++;
        else $approved_count++;

        $full_name        = trim($row['first_name'] . ' ' . ($row['middle_name'] ?? '') . ' ' . $row['last_name']);
        $row['full_name'] = $full_name;

        if ($link_user_id > 0 && (int) $row['user_id'] === $link_user_id) {
            $target_acc = $row;
        }

        $matches_search = ($search === '') ||
                          (stripos($full_name, $search) !== false) ||
                          (stripos($row['username'], $search) !== false) ||
                          (stripos($row['student_number'] ?? '', $search) !== false);

        $matches_status = ($status_filter === 'All') || ($row['status'] === $status_filter);

        if ($matches_search && $matches_status) {
            $filtered_accounts[] = $row;
        }
    }
}

$nav_items = [
    ['label' => 'Dashboard', 'href' => 'dashboard.php',     'active' => false],
    ['label' => 'Rooms',     'href' => 'rooms.php',         'active' => false],
    ['label' => 'Tenants',   'href' => 'manage_tenant.php', 'active' => false],
    ['label' => 'Payments',  'href' => 'payments.php',      'active' => false],
    ['label' => 'Accounts',  'href' => 'accounts.php',      'active' => true],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accounts - Roomly</title>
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
                    <h1>Account Approvals &amp; Linking</h1>
                    <p>Approve newly registered tenant accounts and link them to their student resident profile.</p>
                </div>
            </header>

            <?php if ($success_msg !== ''): ?><div class="alert-success"><?= e($success_msg) ?></div><?php endif; ?>
            <?php if ($error_msg !== ''): ?><div class="alert alert-error"><?= e($error_msg) ?></div><?php endif; ?>

            <!-- Pure PHP Inline Approve & Link Form (Appears when clicking "Approve & Link") -->
            <?php if ($target_acc): ?>
                <section class="transactions-card" style="margin-bottom: 1.5rem; padding: 1.5rem;">
                    <div class="transactions-header" style="padding: 0 0 1rem 0; border-bottom: 1px solid #e5e7eb; margin-bottom: 1rem;">
                        <h2>Approve &amp; Link: <?= e($target_acc['full_name']) ?></h2>
                        <a href="accounts.php" class="btn-sm">Cancel</a>
                    </div>
                    <form method="POST" action="accounts.php">
                        <input type="hidden" name="action" value="approve">
                        <input type="hidden" name="user_id" value="<?= (int) $target_acc['user_id'] ?>">
                        <div class="form-group">
                            <label>Link to Student Resident Profile</label>
                            <select name="resident_id">
                                <option value="0">-- Approve Only (Link Profile Later) --</option>
                                <?php foreach ($residents_list as $res): ?>
                                    <option value="<?= (int) $res['resident_id'] ?>" <?= ((int) ($target_acc['linked_resident_id'] ?? 0) === (int) $res['resident_id']) ? 'selected' : '' ?>>
                                        <?= e($res['student_number'] . ' — ' . $res['last_name'] . ', ' . $res['first_name'] . ' (' . $res['course_year'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" class="btn-primary-action" style="border:none; cursor:pointer;">Confirm Approval</button>
                    </form>
                </section>
            <?php endif; ?>

            <section class="kpi-grid">
                <article class="kpi-card">
                    <p class="kpi-label">Pending Approvals</p>
                    <p class="kpi-value"><?= $pending_count ?></p>
                    <p class="kpi-sub">Awaiting Admin verification</p>
                </article>
                <article class="kpi-card">
                    <p class="kpi-label">Approved Accounts</p>
                    <p class="kpi-value"><?= $approved_count ?></p>
                    <p class="kpi-sub">Active login access</p>
                </article>
                <article class="kpi-card">
                    <p class="kpi-label">Total Accounts</p>
                    <p class="kpi-value"><?= $total_accounts ?></p>
                    <p class="kpi-sub">Registered users</p>
                </article>
            </section>

            <form method="GET" class="filter-bar">
                <input type="text" name="search" class="search-input" placeholder="Search by Name, Username, or Student #..." value="<?= e($search) ?>">
                <select name="status" class="status-select">
                    <option value="All" <?= $status_filter === 'All' ? 'selected' : '' ?>>All Statuses</option>
                    <option value="Pending" <?= $status_filter === 'Pending' ? 'selected' : '' ?>>Pending Approval</option>
                    <option value="Approved" <?= $status_filter === 'Approved' ? 'selected' : '' ?>>Approved</option>
                </select>
                <button type="submit" class="btn-primary-action" style="border:none; cursor:pointer;">Search</button>
                <?php if ($search !== '' || $status_filter !== 'All'): ?>
                    <a href="accounts.php" class="btn-outline-action">Reset</a>
                <?php endif; ?>
            </form>

            <section class="transactions-card">
                <div class="transactions-header">
                    <h2>Registered Accounts (<?= count($filtered_accounts) ?>)</h2>
                </div>
                <div class="transactions-table-wrap">
                    <table class="transactions-table">
                        <thead>
                            <tr>
                                <th>Full Name</th>
                                <th>Username</th>
                                <th>Role</th>
                                <th>Linked Student Profile</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($filtered_accounts)): ?>
                                <tr><td colspan="6" class="transactions-empty">No user accounts found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($filtered_accounts as $acc): ?>
                                    <tr>
                                        <th><?= e($acc['full_name']) ?></th>
                                        <td><?= e($acc['username']) ?></td>
                                        <td><?= e($acc['role']) ?></td>
                                        <td>
                                            <?php if ($acc['role'] === 'Dormitory Admin'): ?>
                                                <span style="color:#9ca3af;">N/A (Admin)</span>
                                            <?php elseif (!empty($acc['student_number'])): ?>
                                                <strong><?= e($acc['student_number']) ?></strong>
                                            <?php else: ?>
                                                <span style="color:#d97706; font-size:0.82rem;">Not linked yet</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="status-badge <?= $acc['status'] === 'Approved' ? 'status-badge--paid' : 'status-badge--unpaid' ?>">
                                                <?= e($acc['status']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="actions-cell">
                                                <?php if ($acc['role'] !== 'Dormitory Admin'): ?>
                                                    <a href="accounts.php?link_user=<?= (int) $acc['user_id'] ?>" class="btn-sm btn-sm-dark">
                                                        <?= $acc['status'] === 'Pending' ? 'Approve & Link' : 'Update Link' ?>
                                                    </a>
                                                    <?php if ($acc['status'] === 'Approved'): ?>
                                                        <form method="POST" style="display:inline;">
                                                            <input type="hidden" name="action" value="suspend">
                                                            <input type="hidden" name="user_id" value="<?= (int) $acc['user_id'] ?>">
                                                            <button type="submit" class="btn-sm">Set Pending</button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <form method="POST" style="display:inline;">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="user_id" value="<?= (int) $acc['user_id'] ?>">
                                                        <button type="submit" class="btn-sm btn-sm-del">Delete</button>
                                                    </form>
                                                <?php else: ?>
                                                    <span style="color:#9ca3af; font-size:0.82rem;">System Owner</span>
                                                <?php endif; ?>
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
