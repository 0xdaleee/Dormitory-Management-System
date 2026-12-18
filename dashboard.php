<?php
session_start();
require_once 'config.php';

function e(?string $value): string
{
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
$account_name = trim((string) ($_SESSION['first_name'] ?? 'User'));
$account_role = trim((string) ($_SESSION['role'] ?? 'Account'));

$total_tenants     = 0;
$total_rooms       = 0;
$occupied_rooms    = 0;
$available_rooms   = 0;
$maintenance_rooms = 0;
$total_income      = 0.0;
$transactions      = [];
$db_error          = '';

try {
    $user_stmt = $conn->prepare(
        'SELECT first_name, last_name, role FROM account_table WHERE user_id = ? LIMIT 1'
    );
    $user_stmt->bind_param('i', $user_id);
    $user_stmt->execute();
    $user_row = $user_stmt->get_result()->fetch_assoc();
    $user_stmt->close();

    if ($user_row) {
        $full_name = trim(
            ($user_row['first_name'] ?? '') . ' ' . ($user_row['last_name'] ?? '')
        );
        if ($full_name !== '') {
            $account_name = $full_name;
        }
        if (!empty($user_row['role'])) {
            $account_role = (string) $user_row['role'];
        }
    }

    $tenant_res = $conn->query(
        "SELECT COUNT(DISTINCT resident_id) AS total_tenants
         FROM room_assignments
         WHERE status = 'Active'"
    );
    $tenant_row    = $tenant_res->fetch_assoc();
    $total_tenants = (int) ($tenant_row['total_tenants'] ?? 0);

    $rooms_sql = "SELECT
                      COUNT(*) AS total_rooms,
                      COALESCE(SUM(CASE WHEN COALESCE(occ.active_tenants, 0) > 0 THEN 1 ELSE 0 END), 0) AS occupied_rooms,
                      COALESCE(SUM(CASE WHEN r.status = 'Maintenance' AND COALESCE(occ.active_tenants, 0) = 0 THEN 1 ELSE 0 END), 0) AS maintenance_rooms,
                      COALESCE(SUM(CASE WHEN r.status <> 'Maintenance' AND COALESCE(occ.active_tenants, 0) = 0 THEN 1 ELSE 0 END), 0) AS available_rooms
                  FROM rooms r
                  LEFT JOIN (
                      SELECT room_id, COUNT(*) AS active_tenants
                      FROM room_assignments
                      WHERE status = 'Active'
                      GROUP BY room_id
                  ) occ ON r.room_id = occ.room_id";
    $rooms_res         = $conn->query($rooms_sql);
    $rooms_row         = $rooms_res->fetch_assoc();
    $total_rooms       = (int) ($rooms_row['total_rooms'] ?? 0);
    $occupied_rooms    = (int) ($rooms_row['occupied_rooms'] ?? 0);
    $available_rooms   = (int) ($rooms_row['available_rooms'] ?? 0);
    $maintenance_rooms = (int) ($rooms_row['maintenance_rooms'] ?? 0);

} catch (mysqli_sql_exception $e) {
    $db_error = 'Unable to load some dashboard records right now. Please try again.';
}

$occupied_room_word = $occupied_rooms === 1 ? 'room' : 'rooms';
$rooms_sub_parts    = [
    number_format($occupied_rooms) . ' Occupied',
    number_format($available_rooms) . ' Available',
];
if ($maintenance_rooms > 0) {
    $rooms_sub_parts[] = number_format($maintenance_rooms) . ' Maintenance';
}
$rooms_sub_text      = implode('  ·  ', $rooms_sub_parts);
$current_month_label = date('F Y');
$income_decimals     = fmod($total_income, 1.0) !== 0.0 ? 2 : 0;
$income_formatted    = '₱' . number_format($total_income, $income_decimals);

$nav_items = [
    ['label' => 'Dashboard', 'href' => 'dashboard.php', 'active' => true],
    ['label' => 'Rooms',     'href' => 'rooms.php',     'active' => false],
    ['label' => 'Tenants',   'href' => 'tenants.php',   'active' => false],
    ['label' => 'Payments',  'href' => 'payments.php',  'active' => false],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Roomly</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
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
                                <a
                                    href="<?= e($item['href']) ?>"
                                    class="sidebar-nav-link"
                                    <?= $item['active'] ? 'aria-current="page"' : '' ?>
                                >
                                    <img
                                        src="<?= e($dot_src) ?>"
                                        alt=""
                                        width="7"
                                        height="7"
                                        class="sidebar-nav-dot"
                                        aria-hidden="true"
                                    >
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
                    <h1>Dashboard</h1>
                    <p>Overview of your rooms, active tenants, and monthly income.</p>
                </div>
                <a href="payments.php" class="btn-primary-action">+ Record payment</a>
            </header>

            <?php if ($db_error !== ''): ?>
                <div class="alert alert-error" role="alert"><?= e($db_error) ?></div>
            <?php endif; ?>

            <section class="kpi-grid" aria-label="Dashboard summary">
                <article class="kpi-card">
                    <p class="kpi-label">Total Tenants</p>
                    <p class="kpi-value"><?= e(number_format($total_tenants)) ?></p>
                    <p class="kpi-sub">Active across <?= e(number_format($occupied_rooms)) ?> <?= e($occupied_room_word) ?></p>
                </article>

                <article class="kpi-card">
                    <p class="kpi-label">Rooms</p>
                    <p class="kpi-value"><?= e(number_format($occupied_rooms)) ?> / <?= e(number_format($total_rooms)) ?></p>
                    <p class="kpi-sub"><?= e($rooms_sub_text) ?></p>
                </article>

                <article class="kpi-card">
                    <p class="kpi-label">Total Income</p>
                    <p class="kpi-value"><?= e($income_formatted) ?></p>
                    <p class="kpi-sub">Collected in <?= e($current_month_label) ?></p>
                </article>
            </section>

            <section class="transactions-card" aria-labelledby="transactions-heading">
                <div class="transactions-header">
                    <h2 id="transactions-heading">Recent Transactions</h2>
                    <a href="payments.php" class="transactions-link">View all payments</a>
                </div>

                <div
                    class="transactions-table-wrap"
                    tabindex="0"
                    role="region"
                    aria-labelledby="transactions-heading"
                >
                    <table class="transactions-table">
                        <colgroup>
                            <col class="col-room">
                            <col class="col-tenant">
                            <col class="col-contact">
                            <col class="col-total">
                            <col class="col-date">
                            <col class="col-status">
                        </colgroup>
                        <thead>
                            <tr>
                                <th scope="col">Room</th>
                                <th scope="col">Tenant</th>
                                <th scope="col">Contact</th>
                                <th scope="col">Total Bill</th>
                                <th scope="col">Date Paid</th>
                                <th scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($transactions)): ?>
                                <tr class="transactions-empty-row">
                                    <td colspan="6" class="transactions-empty">
                                        No transactions yet. Payment records will appear here once the payments table is connected.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($transactions as $tx): ?>
                                    <?php
                                    $status       = (string) ($tx['status'] ?? 'Unpaid');
                                    $status_class = match (strtolower($status)) {
                                        'paid'    => 'status-badge--paid',
                                        'overdue' => 'status-badge--overdue',
                                        default   => 'status-badge--unpaid',
                                    };
                                    $amount_val      = (float) ($tx['total_bill'] ?? 0);
                                    $amount_decimals = fmod($amount_val, 1.0) !== 0.0 ? 2 : 0;
                                    ?>
                                    <tr>
                                        <th scope="row" data-label="Room"><?= e((string) ($tx['room_number'] ?? '—')) ?></th>
                                        <td class="cell-tenant" data-label="Tenant"><?= e((string) ($tx['tenant_name'] ?? '—')) ?></td>
                                        <td class="cell-contact" data-label="Contact"><?= e((string) ($tx['contact_number'] ?? '—')) ?></td>
                                        <td class="cell-total" data-label="Total Bill">₱<?= e(number_format($amount_val, $amount_decimals)) ?></td>
                                        <td class="cell-date" data-label="Date Paid"><?= e((string) ($tx['date_label'] ?? '—')) ?></td>
                                        <td class="cell-status" data-label="Status">
                                            <span class="status-badge <?= e($status_class) ?>"><?= e($status) ?></span>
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
