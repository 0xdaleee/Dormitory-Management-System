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
    $action = $_POST['action'] ?? '';

    if ($action === 'create_bill') {
        $resident_id   = (int) ($_POST['resident_id'] ?? 0);
        $billing_month = trim($_POST['billing_month']);
        $amount_due    = (float) ($_POST['amount_due'] ?? 0);

        if ($resident_id > 0 && $billing_month !== '') {
            // If amount_due was left blank, auto-fetch the tenant's assigned room monthly_rate
            if ($amount_due <= 0) {
                $rate_stmt = $conn->prepare("
                    SELECT rm.monthly_rate FROM room_assignments ra
                    JOIN rooms rm ON ra.room_id = rm.room_id
                    WHERE ra.resident_id = ? AND ra.status = 'Active' LIMIT 1
                ");
                $rate_stmt->bind_param('i', $resident_id);
                $rate_stmt->execute();
                if ($r_row = $rate_stmt->get_result()->fetch_assoc()) {
                    $amount_due = (float) $r_row['monthly_rate'];
                }
                $rate_stmt->close();
            }

            if ($amount_due <= 0) {
                $error_msg = 'Please enter a valid Amount Due.';
            } else {
                $chk = $conn->prepare('SELECT payment_id FROM payments WHERE resident_id = ? AND billing_month = ?');
                $chk->bind_param('is', $resident_id, $billing_month);
                $chk->execute();
                $chk->store_result();

                if ($chk->num_rows > 0) {
                    $error_msg = "A bill for '$billing_month' already exists for this tenant.";
                } else {
                    $ins = $conn->prepare("INSERT INTO payments (resident_id, billing_month, amount_due, amount_paid, status) VALUES (?, ?, ?, 0.00, 'Unpaid')");
                    $ins->bind_param('isd', $resident_id, $billing_month, $amount_due);
                    if ($ins->execute()) {
                        $success_msg = "Bill for $billing_month created successfully!";
                    } else {
                        $error_msg = 'Error creating bill: ' . $conn->error;
                    }
                    $ins->close();
                }
                $chk->close();
            }
        }
    }

    if ($action === 'bulk_generate') {
        $billing_month = trim($_POST['billing_month']);

        if ($billing_month !== '') {
            $active_sql = "SELECT ra.resident_id, rm.monthly_rate
                           FROM room_assignments ra
                           JOIN rooms rm ON ra.room_id = rm.room_id
                           WHERE ra.status = 'Active'";
            $res     = $conn->query($active_sql);
            $created = 0;
            $skipped = 0;

            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $rid  = (int) $row['resident_id'];
                    $rate = (float) $row['monthly_rate'];

                    $chk = $conn->prepare('SELECT payment_id FROM payments WHERE resident_id = ? AND billing_month = ?');
                    $chk->bind_param('is', $rid, $billing_month);
                    $chk->execute();
                    $chk->store_result();

                    if ($chk->num_rows === 0) {
                        $ins = $conn->prepare("INSERT INTO payments (resident_id, billing_month, amount_due, amount_paid, status) VALUES (?, ?, ?, 0.00, 'Unpaid')");
                        $ins->bind_param('isd', $rid, $billing_month, $rate);
                        $ins->execute();
                        $ins->close();
                        $created++;
                    } else {
                        $skipped++;
                    }
                    $chk->close();
                }
            }
            $success_msg = "Generated $created bill(s) for $billing_month." . ($skipped > 0 ? " ($skipped already billed and skipped.)" : '');
        }
    }

    if ($action === 'record_payment') {
        $payment_id   = (int) ($_POST['payment_id'] ?? 0);
        $amount_due   = (float) $_POST['amount_due'];
        $amount_paid  = (float) $_POST['amount_paid'];
        $payment_date = $_POST['payment_date'] ?: date('Y-m-d');

        if ($payment_id > 0) {
            if ($amount_paid <= 0) {
                $status       = 'Unpaid';
                $payment_date = null;
            } elseif ($amount_paid >= $amount_due) {
                $status = 'Paid';
            } else {
                $status = 'Partial';
            }

            $upd = $conn->prepare('UPDATE payments SET amount_paid = ?, payment_date = ?, status = ? WHERE payment_id = ?');
            $upd->bind_param('dssi', $amount_paid, $payment_date, $status, $payment_id);
            if ($upd->execute()) {
                $success_msg = "Payment record updated ($status)!";
            } else {
                $error_msg = 'Error updating payment: ' . $conn->error;
            }
            $upd->close();
        }
    }

    if ($action === 'delete_bill') {
        $payment_id = (int) ($_POST['payment_id'] ?? 0);
        if ($payment_id > 0) {
            $del = $conn->prepare('DELETE FROM payments WHERE payment_id = ?');
            $del->bind_param('i', $payment_id);
            if ($del->execute()) {
                $success_msg = 'Billing record deleted.';
            }
            $del->close();
        }
    }
}

$active_tenants = [];
$t_sql          = "SELECT res.resident_id, res.student_number, res.first_name, res.last_name, rm.room_number, rm.monthly_rate
                   FROM room_assignments ra
                   JOIN residents res ON ra.resident_id = res.resident_id
                   JOIN rooms rm ON ra.room_id = rm.room_id
                   WHERE ra.status = 'Active'
                   ORDER BY res.last_name ASC";
$t_res = $conn->query($t_sql);
if ($t_res) {
    while ($t = $t_res->fetch_assoc()) {
        $active_tenants[] = $t;
    }
}

$search        = trim($_GET['search'] ?? '');
$status_filter = $_GET['status'] ?? 'All';
$view_action   = $_GET['action'] ?? '';
$pay_id        = (int) ($_GET['pay_id'] ?? 0);
$target_pay    = null;

$p_sql = "SELECT p.*, res.student_number, res.first_name, res.last_name, rm.room_number
          FROM payments p
          JOIN residents res ON p.resident_id = res.resident_id
          LEFT JOIN room_assignments ra ON res.resident_id = ra.resident_id AND ra.status = 'Active'
          LEFT JOIN rooms rm ON ra.room_id = rm.room_id
          ORDER BY p.payment_id DESC";
$p_res = $conn->query($p_sql);

$total_collected   = 0.00;
$total_unpaid_bal  = 0.00;
$paid_count        = 0;
$unpaid_count      = 0;
$filtered_payments = [];

if ($p_res) {
    while ($row = $p_res->fetch_assoc()) {
        $due  = (float) $row['amount_due'];
        $paid = (float) $row['amount_paid'];
        $total_collected += $paid;

        if ($row['status'] === 'Paid') {
            $paid_count++;
        } else {
            $unpaid_count++;
            $total_unpaid_bal += max(0, $due - $paid);
        }

        $full_name        = trim($row['first_name'] . ' ' . $row['last_name']);
        $row['full_name'] = $full_name;

        if ($pay_id > 0 && (int) $row['payment_id'] === $pay_id) {
            $target_pay = $row;
        }

        $matches_search = ($search === '') ||
                          (stripos($full_name, $search) !== false) ||
                          (stripos($row['student_number'], $search) !== false) ||
                          (stripos($row['billing_month'], $search) !== false) ||
                          (stripos($row['room_number'] ?? '', $search) !== false);

        $matches_status = ($status_filter === 'All') || ($row['status'] === $status_filter);

        if ($matches_search && $matches_status) {
            $filtered_payments[] = $row;
        }
    }
}

$nav_items = [
    ['label' => 'Dashboard', 'href' => 'dashboard.php',     'active' => false],
    ['label' => 'Rooms',     'href' => 'rooms.php',         'active' => false],
    ['label' => 'Tenants',   'href' => 'manage_tenant.php', 'active' => false],
    ['label' => 'Payments',  'href' => 'payments.php',      'active' => true],
    ['label' => 'Accounts',  'href' => 'accounts.php',      'active' => false],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payments - Roomly</title>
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
                    <h1>Bills &amp; Payments</h1>
                    <p>Generate monthly rent bills and record tenant payments.</p>
                </div>
                <div style="display:flex; gap:0.65rem; flex-wrap:wrap;">
                    <a href="payments.php?action=bulk" class="btn-outline-action">Generate Monthly Bills</a>
                    <a href="payments.php?action=single" class="btn-primary-action">+ Add Single Bill</a>
                </div>
            </header>

            <?php if ($success_msg !== ''): ?><div class="alert-success"><?= e($success_msg) ?></div><?php endif; ?>
            <?php if ($error_msg !== ''): ?><div class="alert alert-error"><?= e($error_msg) ?></div><?php endif; ?>

            <!-- Pure PHP Inline Form 1: Bulk Generate Bills -->
            <?php if ($view_action === 'bulk'): ?>
                <section class="transactions-card" style="margin-bottom: 1.5rem; padding: 1.5rem;">
                    <div class="transactions-header" style="padding: 0 0 1rem 0; border-bottom: 1px solid #e5e7eb; margin-bottom: 1rem;">
                        <h2>Generate Monthly Bills (All Active Tenants)</h2>
                        <a href="payments.php" class="btn-sm">Cancel</a>
                    </div>
                    <form method="POST" action="payments.php">
                        <input type="hidden" name="action" value="bulk_generate">
                        <p style="font-size:0.86rem; color:#6b7280; margin-bottom:1rem;">Creates an unpaid rent bill for all active tenants based on their room's monthly rate.</p>
                        <div class="form-group">
                            <label>Billing Month / Period *</label>
                            <input type="text" name="billing_month" value="<?= date('F Y') ?>" required>
                        </div>
                        <button type="submit" class="btn-primary-action" style="border:none; cursor:pointer;">Generate Bills</button>
                    </form>
                </section>
            <?php endif; ?>

            <!-- Pure PHP Inline Form 2: Add Single Bill -->
            <?php if ($view_action === 'single'): ?>
                <section class="transactions-card" style="margin-bottom: 1.5rem; padding: 1.5rem;">
                    <div class="transactions-header" style="padding: 0 0 1rem 0; border-bottom: 1px solid #e5e7eb; margin-bottom: 1rem;">
                        <h2>Create Single Rent Bill</h2>
                        <a href="payments.php" class="btn-sm">Cancel</a>
                    </div>
                    <form method="POST" action="payments.php">
                        <input type="hidden" name="action" value="create_bill">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Select Active Tenant *</label>
                                <select name="resident_id" required>
                                    <option value="">-- Choose Tenant --</option>
                                    <?php foreach ($active_tenants as $at): ?>
                                        <option value="<?= (int) $at['resident_id'] ?>">
                                            <?= e($at['last_name'] . ', ' . $at['first_name']) ?> (Room <?= e($at['room_number']) ?> - ₱<?= number_format((float) $at['monthly_rate'], 2) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Billing Month *</label>
                                <input type="text" name="billing_month" value="<?= date('F Y') ?>" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Amount Due (₱) — Leave blank to auto-use room's monthly rate</label>
                            <input type="number" step="0.01" name="amount_due" placeholder="Auto-filled from room rate if empty">
                        </div>
                        <button type="submit" class="btn-primary-action" style="border:none; cursor:pointer;">Create Bill</button>
                    </form>
                </section>
            <?php endif; ?>

            <!-- Pure PHP Inline Form 3: Record Payment -->
            <?php if ($target_pay): ?>
                <section class="transactions-card" style="margin-bottom: 1.5rem; padding: 1.5rem;">
                    <div class="transactions-header" style="padding: 0 0 1rem 0; border-bottom: 1px solid #e5e7eb; margin-bottom: 1rem;">
                        <h2>Record Payment: <?= e($target_pay['full_name']) ?> (<?= e($target_pay['billing_month']) ?>)</h2>
                        <a href="payments.php" class="btn-sm">Cancel</a>
                    </div>
                    <form method="POST" action="payments.php">
                        <input type="hidden" name="action" value="record_payment">
                        <input type="hidden" name="payment_id" value="<?= (int) $target_pay['payment_id'] ?>">
                        <input type="hidden" name="amount_due" value="<?= (float) $target_pay['amount_due'] ?>">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Total Rent Due</label>
                                <input type="text" value="₱<?= number_format((float) $target_pay['amount_due'], 2) ?>" disabled style="background:#f9fafb; font-weight:700;">
                            </div>
                            <div class="form-group">
                                <label>Total Amount Paid (₱) *</label>
                                <input type="number" step="0.01" name="amount_paid" value="<?= (float) $target_pay['amount_paid'] > 0 ? (float) $target_pay['amount_paid'] : (float) $target_pay['amount_due'] ?>" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Payment Date *</label>
                            <input type="date" name="payment_date" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <button type="submit" class="btn-primary-action" style="border:none; cursor:pointer;">Save Payment</button>
                    </form>
                </section>
            <?php endif; ?>

            <section class="kpi-grid">
                <article class="kpi-card">
                    <p class="kpi-label">Total Collected</p>
                    <p class="kpi-value">₱<?= number_format($total_collected, 2) ?></p>
                    <p class="kpi-sub">All recorded payments</p>
                </article>
                <article class="kpi-card">
                    <p class="kpi-label">Outstanding Balance</p>
                    <p class="kpi-value">₱<?= number_format($total_unpaid_bal, 2) ?></p>
                    <p class="kpi-sub">Remaining unpaid rent</p>
                </article>
                <article class="kpi-card">
                    <p class="kpi-label">Bills Summary</p>
                    <p class="kpi-value"><?= $paid_count ?> / <?= $paid_count + $unpaid_count ?></p>
                    <p class="kpi-sub"><?= $paid_count ?> Paid · <?= $unpaid_count ?> Unpaid/Pending</p>
                </article>
            </section>

            <form method="GET" class="filter-bar">
                <input type="text" name="search" class="search-input" placeholder="Search by Tenant Name, Student #, Room #, or Billing Month..." value="<?= e($search) ?>">
                <select name="status" class="status-select">
                    <option value="All" <?= $status_filter === 'All' ? 'selected' : '' ?>>All Payment Statuses</option>
                    <option value="For Verification" <?= $status_filter === 'For Verification' ? 'selected' : '' ?>>For Verification</option>
                    <option value="Paid" <?= $status_filter === 'Paid' ? 'selected' : '' ?>>Paid</option>
                    <option value="Partial" <?= $status_filter === 'Partial' ? 'selected' : '' ?>>Partial</option>
                    <option value="Unpaid" <?= $status_filter === 'Unpaid' ? 'selected' : '' ?>>Unpaid</option>
                </select>
                <button type="submit" class="btn-primary-action" style="border:none; cursor:pointer;">Search</button>
                <?php if ($search !== '' || $status_filter !== 'All'): ?>
                    <a href="payments.php" class="btn-outline-action">Reset</a>
                <?php endif; ?>
            </form>

            <section class="transactions-card">
                <div class="transactions-header">
                    <h2>Billing &amp; Payment Records (<?= count($filtered_payments) ?>)</h2>
                </div>
                <div class="transactions-table-wrap">
                    <table class="transactions-table">
                        <thead>
                            <tr>
                                <th>Tenant</th>
                                <th>Room</th>
                                <th>Billing Month</th>
                                <th>Amount Due</th>
                                <th>Amount Paid</th>
                                <th>Reference</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($filtered_payments)): ?>
                                <tr><td colspan="8" class="transactions-empty">No billing records found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($filtered_payments as $p): ?>
                                    <?php
                                        $badge = match($p['status']) {
                                            'Paid' => 'status-badge--paid',
                                            'Partial', 'For Verification' => 'status-badge--unpaid',
                                            default => 'status-badge--overdue',
                                        };
                                    ?>
                                    <tr>
                                        <th>
                                            <?= e($p['full_name']) ?>
                                            <div style="font-size:0.76rem; color:#6b7280; font-weight:400;"><?= e($p['student_number']) ?></div>
                                        </th>
                                        <td><?= !empty($p['room_number']) ? 'Room ' . e($p['room_number']) : '—' ?></td>
                                        <td><?= e($p['billing_month']) ?></td>
                                        <td>₱<?= number_format((float)$p['amount_due'], 2) ?></td>
                                        <td>₱<?= number_format((float)$p['amount_paid'], 2) ?></td>
                                        <td>
                                            <?php if (!empty($p['reference_number'])): ?>
                                                <div><?= e($p['payment_method'] ?? '') ?></div>
                                                <small style="color:#6b7280;"><?= e($p['reference_number']) ?></small>
                                            <?php else: ?>
                                                <span style="color:#9ca3af;">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="status-badge <?= e($badge) ?>"><?= e($p['status']) ?></span></td>
                                        <td>
                                            <div class="actions-cell">
                                                <a href="payments.php?pay_id=<?= (int) $p['payment_id'] ?>" class="btn-sm btn-sm-dark">Record Payment</a>
                                                <form method="POST" style="display:inline;">
                                                    <input type="hidden" name="action" value="delete_bill">
                                                    <input type="hidden" name="payment_id" value="<?= (int) $p['payment_id'] ?>">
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
