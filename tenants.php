<?php
session_start();
require_once 'config.php';

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function format_peso(float $amount): string
{
    $decimals = fmod($amount, 1.0) !== 0.0 ? 2 : 0;
    return '₱' . number_format($amount, $decimals);
}

function status_badge_class(string $status): string
{
    return match (strtolower($status)) {
        'paid'    => 'status-badge--paid',
        'active'  => 'status-badge--active',
        'unpaid'  => 'status-badge--unpaid',
        'overdue' => 'status-badge--overdue',
        default   => 'status-badge--neutral',
    };
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if (($_SESSION['role'] ?? '') === 'Dormitory Admin') {
    header('Location: dashboard.php');
    exit;
}

$user_id       = (int) $_SESSION['user_id'];
$allowed_views = ['dashboard', 'room', 'bills', 'profile'];
$requested     = (string) ($_GET['view'] ?? 'dashboard');
$view          = in_array($requested, $allowed_views, true) ? $requested : 'dashboard';

$success_msg = '';
$error_msg   = '';
$db_error    = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_contact') {
    $view             = 'profile';
    $contact_number   = trim($_POST['contact_number'] ?? '');
    $guardian_contact = trim($_POST['guardian_contact'] ?? '');

    if ($contact_number === '' || $guardian_contact === '') {
        $error_msg = 'Please enter both your contact number and guardian contact.';
    } elseif (strlen($contact_number) > 20 || strlen($guardian_contact) > 20) {
        $error_msg = 'Contact numbers must be 20 characters or fewer.';
    } else {
        $chk = null;
        $upd = null;
        try {
            $chk = $conn->prepare('SELECT resident_id FROM residents WHERE user_id = ? LIMIT 1');
            $chk->bind_param('i', $user_id);
            $chk->execute();
            $exists = $chk->get_result()->fetch_assoc();

            if (!$exists) {
                $error_msg = 'Your resident profile has not been linked yet. Please contact the Dormitory Admin first.';
            } else {
                $upd = $conn->prepare(
                    'UPDATE residents SET contact_number = ?, guardian_contact = ? WHERE user_id = ?'
                );
                $upd->bind_param('ssi', $contact_number, $guardian_contact, $user_id);
                $upd->execute();
                $success_msg = 'Your contact information has been updated.';
            }
        } catch (mysqli_sql_exception $e) {
            $error_msg = 'Error updating contact details. Please try again.';
        } finally {
            $chk?->close();
            $upd?->close();
        }
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_payment') {
    $view             = 'bills';
    $payment_id       = (int) ($_POST['payment_id'] ?? 0);
    $amount_paid      = (float) ($_POST['amount_paid'] ?? 0);
    $payment_method   = trim((string) ($_POST['payment_method'] ?? ''));
    $reference_number = trim((string) ($_POST['reference_number'] ?? ''));

    if ($payment_id <= 0 || $amount_paid <= 0 || $payment_method === '' || $reference_number === '') {
        $error_msg = 'Please complete all payment fields before submitting.';
    } else {
        $chk_res = null;
        $upd_pay = null;
        try {
            $chk_res = $conn->prepare('SELECT resident_id FROM residents WHERE user_id = ? LIMIT 1');
            $chk_res->bind_param('i', $user_id);
            $chk_res->execute();
            $res_row = $chk_res->get_result()->fetch_assoc();

            if (!$res_row) {
                $error_msg = 'Your resident profile is not linked yet.';
            } else {
                $resident_id = (int) $res_row['resident_id'];
                $upd_pay = $conn->prepare(
                    "UPDATE payments
                     SET status = 'For Verification',
                         amount_paid = ?,
                         payment_method = ?,
                         reference_number = ?,
                         payment_date = CURDATE()
                     WHERE payment_id = ? AND resident_id = ?"
                );
                $upd_pay->bind_param('dssii', $amount_paid, $payment_method, $reference_number, $payment_id, $resident_id);
                $upd_pay->execute();
                $success_msg = 'Payment submitted! Waiting for admin verification.';
            }
        } catch (mysqli_sql_exception $e) {
            $error_msg = 'Error submitting payment. Please try again.';
        } finally {
            $chk_res?->close();
            $upd_pay?->close();
        }
    }
}

$account_first = trim((string) ($_SESSION['first_name'] ?? 'Resident'));
$account_name  = $account_first;
$account_role  = trim((string) ($_SESSION['role'] ?? 'Tenants'));
$account_uname = '';
$tenant        = null;
$roommates     = [];
$landlord_name = 'Dormitory Admin';

try {
    $acc_stmt = $conn->prepare(
        'SELECT first_name, middle_name, last_name, role, username FROM account_table WHERE user_id = ? LIMIT 1'
    );
    $acc_stmt->bind_param('i', $user_id);
    $acc_stmt->execute();
    $acc_row = $acc_stmt->get_result()->fetch_assoc();
    $acc_stmt->close();

    if ($acc_row) {
        if (!empty($acc_row['first_name'])) {
            $account_first = (string) $acc_row['first_name'];
        }
        $acc_full = trim(($acc_row['first_name'] ?? '') . ' ' . ($acc_row['last_name'] ?? ''));
        if ($acc_full !== '') {
            $account_name = $acc_full;
        }
        if (!empty($acc_row['role'])) {
            $account_role = (string) $acc_row['role'];
        }
        $account_uname = (string) ($acc_row['username'] ?? '');
    }

    $profile_sql = "SELECT
                        res.resident_id,
                        res.user_id,
                        res.student_number,
                        res.first_name,
                        res.middle_name,
                        res.last_name,
                        res.course_year,
                        res.contact_number,
                        res.guardian_contact,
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
    $stmt = $conn->prepare($profile_sql);
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $tenant = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($tenant && !empty($tenant['room_id'])) {
        $roommates_sql = "SELECT res.first_name, res.last_name, res.course_year
                          FROM room_assignments ra
                          JOIN residents res ON ra.resident_id = res.resident_id
                          WHERE ra.room_id = ? AND ra.status = 'Active' AND res.resident_id != ?
                          ORDER BY res.last_name ASC, res.first_name ASC";
        $rm_stmt = $conn->prepare($roommates_sql);
        $room_id = (int) $tenant['room_id'];
        $res_id  = (int) $tenant['resident_id'];
        $rm_stmt->bind_param('ii', $room_id, $res_id);
        $rm_stmt->execute();
        $roommates = $rm_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $rm_stmt->close();
    }

    $admin_res = $conn->query(
        "SELECT first_name, last_name
         FROM account_table
         WHERE role = 'Dormitory Admin'
         ORDER BY user_id ASC
         LIMIT 1"
    );
    $admin_row = $admin_res->fetch_assoc();
    if ($admin_row) {
        $admin_full = trim(($admin_row['first_name'] ?? '') . ' ' . ($admin_row['last_name'] ?? ''));
        if ($admin_full !== '') {
            $landlord_name = $admin_full;
        }
    }
} catch (mysqli_sql_exception $e) {
    $db_error = 'Unable to load some account details right now. Please try again.';
}

$is_admin_preview = $account_role === 'Dormitory Admin';
$has_room         = $tenant && !empty($tenant['room_id']);
$has_rate         = $has_room && $tenant['monthly_rate'] !== null && $tenant['monthly_rate'] !== '';

$first_name   = $tenant && !empty($tenant['first_name']) ? (string) $tenant['first_name'] : $account_first;
$sidebar_name = $account_name;
$full_name    = $account_name;
$move_in_date = null;

if ($tenant) {
    $short_name = trim(($tenant['first_name'] ?? '') . ' ' . ($tenant['last_name'] ?? ''));
    if ($short_name !== '') {
        $sidebar_name = $short_name;
    }
    $name_parts = array_filter(
        [$tenant['first_name'] ?? '', $tenant['middle_name'] ?? '', $tenant['last_name'] ?? ''],
        static fn(string $part): bool => trim($part) !== ''
    );
    if (!empty($name_parts)) {
        $full_name = implode(' ', $name_parts);
    }
    if (!empty($tenant['date_assigned'])) {
        $timestamp    = strtotime((string) $tenant['date_assigned']);
        $move_in_date = $timestamp !== false ? date('M d, Y', $timestamp) : null;
    }
}

$sidebar_role_label = $account_role === 'Tenants' ? 'Tenant Account' : $account_role;
$roommate_count     = count($roommates);
$roommate_names     = array_map(
    static fn(array $mate): string => trim(($mate['first_name'] ?? '') . ' ' . ($mate['last_name'] ?? '')),
    $roommates
);
$roommate_label = $roommate_count > 1 ? 'Roommates' : 'Roommate';
if (!$has_room) {
    $roommate_summary = '—';
    $sharing_text     = 'Pending room placement';
} elseif ($roommate_count === 0) {
    $roommate_summary = 'None';
    $sharing_text     = $tenant['room_type'] . '  ·  No roommates';
} elseif ($roommate_count === 1) {
    $roommate_summary = $roommate_names[0];
    $sharing_text     = $tenant['room_type'] . '  ·  Shared with 1 tenant';
} else {
    $roommate_summary = implode(', ', $roommate_names);
    $sharing_text     = $tenant['room_type'] . '  ·  Shared with ' . $roommate_count . ' tenants';
}

$current_month_label = date('F Y');
$has_bill_record     = false;
$rent_amount         = $has_rate ? (float) $tenant['monthly_rate'] : 0.0;
$water_amount        = 0.0;
$electric_amount     = 0.0;
$total_due           = $rent_amount;
$bill_status         = $has_rate ? 'Pending' : 'No bill';
$bill_sub            = $has_rate ? ($current_month_label . '  ·  Base rent only') : ($current_month_label . '  ·  No active bill');

$last_payment    = null;
$payment_history = [];

if ($tenant) {
    $res_id   = (int) $tenant['resident_id'];
    $pay_stmt = $conn->prepare(
        "SELECT payment_id, billing_month, amount_due, amount_paid, payment_date, status
         FROM payments
         WHERE resident_id = ?
         ORDER BY payment_id DESC"
    );
    $pay_stmt->bind_param('i', $res_id);
    $pay_stmt->execute();
    $pay_rows = $pay_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $pay_stmt->close();

    foreach ($pay_rows as $idx => $p) {
        $due     = (float) $p['amount_due'];
        $paid    = (float) $p['amount_paid'];
        $pstatus = (string) $p['status'];

        if ($idx === 0) {
            $has_bill_record = true;
            $rent_amount     = $due;
            $total_due       = max(0.0, $due - $paid);
           $bill_status = ($pstatus === 'For Verification') ? 'To be verified' : $pstatus;

            $bill_sub        = $p['billing_month'] . '  ·  ' . ($pstatus === 'Paid' ? 'Settled' : 'Balance due');
        }

        if ($last_payment === null && $paid > 0) {
            $last_payment = [
                'amount'     => $paid,
                'date_label' => !empty($p['payment_date']) ? date('M d, Y', strtotime($p['payment_date'])) : 'Recorded',
                'method'     => $p['billing_month'],
            ];
        }

        $payment_history[] = [
            'month'           => $p['billing_month'],
            'rent'            => $due,
            'water'           => 0.0,
            'electric'        => 0.0,
            'total'           => $due,
            'payment_details' => $paid > 0
                ? ('Paid ' . format_peso($paid) . (!empty($p['payment_date']) ? ' on ' . date('M d, Y', strtotime($p['payment_date'])) : ''))
                : 'Not paid yet',
           'status'          => ($pstatus === 'For Verification') ? 'To be verified' : $pstatus,

        ];
    }
}

if ($total_due > 0 || $rent_amount > 0) {
    $rent_pct     = 100;
    $water_pct    = 0;
    $electric_pct = 0;
} else {
    $rent_pct     = 0;
    $water_pct    = 0;
    $electric_pct = 0;
}


$nav_items = [
    ['id' => 'dashboard', 'label' => 'Dashboard', 'href' => 'tenants.php'],
    ['id' => 'room',      'label' => 'My Room',   'href' => 'tenants.php?view=room'],
    ['id' => 'bills',     'label' => 'My Bills',  'href' => 'tenants.php?view=bills'],
    ['id' => 'profile',   'label' => 'Profile',   'href' => 'tenants.php?view=profile'],
];

$page_meta = match ($view) {
    'room'    => [
        'title'    => 'My Room - Roomly',
        'heading'  => 'My Room',
        'subtitle' => 'Room assignment, roommates, dormitory reminders, and landlord contact.',
    ],
    'bills'   => [
        'title'    => 'My Bills - Roomly',
        'heading'  => 'My Bills',
        'subtitle' => 'Monthly bill breakdown, payment instructions, and payment history.',
    ],
    'profile' => [
        'title'    => 'Profile - Roomly',
        'heading'  => 'Profile',
        'subtitle' => 'Your student details and editable emergency contact information.',
    ],
    default   => [
        'title'    => 'Dashboard - Roomly',
        'heading'  => 'Dashboard',
        'subtitle' => 'Welcome back, ' . $first_name . '. Overview of your room, monthly bill, and payment history.',
    ],
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($page_meta['title']) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="dashboard-page tenant-dashboard-page">
    <div class="dashboard-shell">
        <aside class="dashboard-sidebar" aria-label="Sidebar">
            <div class="dashboard-sidebar-top">
                <a href="tenants.php" class="sidebar-brand-link">
                    <div class="brand">
                        <div class="logo-mark" aria-hidden="true"></div>
                        <span class="brand-name">Roomly</span>
                    </div>
                </a>

                <nav class="sidebar-nav" aria-label="Primary">
                    <ul class="sidebar-nav-list">
                        <?php foreach ($nav_items as $item): ?>
                            <?php
                            $is_active = $item['id'] === $view;
                            $dot_src   = $is_active ? 'assets/icons/nav-dot-active.svg' : 'assets/icons/nav-dot-inactive.svg';
                            ?>
                            <li>
                                <a
                                    href="<?= e($item['href']) ?>"
                                    class="sidebar-nav-link"
                                    <?= $is_active ? 'aria-current="page"' : '' ?>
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
                    <span class="sidebar-account-name"><?= e($sidebar_name) ?></span>
                    <span class="sidebar-account-role"><?= e($sidebar_role_label) ?></span>
                </div>
                <a href="logout.php" class="btn-sidebar-logout">Log out</a>
            </div>
        </aside>

        <main class="dashboard-main">
            <header class="dashboard-header">
                <div class="dashboard-title-block">
                    <h1><?= e($page_meta['heading']) ?></h1>
                    <p><?= e($page_meta['subtitle']) ?></p>
                </div>

                <?php if ($view === 'dashboard' || $view === 'bills'): ?>
                    <div class="dashboard-header-actions">
                        <a href="tenants.php?view=bills" class="btn-secondary-action"><?= e($current_month_label) ?></a>
                        <a href="tenants.php?view=bills#submit-payment" class="btn-primary-action">Submit payment</a>
                    </div>
                <?php endif; ?>
            </header>

            <?php if ($is_admin_preview): ?>
                <div class="tenant-notice tenant-notice--info" role="status">
                    <span>Previewing the Tenant Dashboard as <strong>Dormitory Admin</strong>.</span>
                    <a href="dashboard.php" class="btn-outline-sm">Back to Admin</a>
                </div>
            <?php endif; ?>

            <?php if ($db_error !== ''): ?>
                <div class="tenant-notice tenant-notice--error" role="alert"><?= e($db_error) ?></div>
            <?php endif; ?>

            <?php if ($success_msg !== ''): ?>
                <div class="tenant-notice tenant-notice--success" role="status"><?= e($success_msg) ?></div>
            <?php endif; ?>

            <?php if ($error_msg !== ''): ?>
                <div class="tenant-notice tenant-notice--error" role="alert"><?= e($error_msg) ?></div>
            <?php endif; ?>

            <?php if (!$tenant && !$is_admin_preview): ?>
                <div class="tenant-notice tenant-notice--warning" role="status">
                    <span><strong>Profile Pending:</strong> Your account is active, but your resident record has not been linked yet. Contact <?= e($landlord_name) ?> to complete your check-in.</span>
                </div>
            <?php endif; ?>

            <?php if ($view === 'dashboard'): ?>
                <section class="kpi-grid" aria-label="Tenant summary">
                    <article class="kpi-card">
                        <div class="kpi-header-row">
                            <p class="kpi-label">Current Bill</p>
                            <span class="status-badge <?= e(status_badge_class($bill_status)) ?>"><?= e($bill_status) ?></span>
                        </div>
                        <p class="kpi-value"><?= e(format_peso($total_due)) ?></p>
                        <p class="kpi-sub"><?= e($bill_sub) ?></p>
                    </article>

                    <article class="kpi-card">
                        <div class="kpi-header-row">
                            <p class="kpi-label">My Room</p>
                            <?php if ($has_room): ?>
                                <span class="status-badge status-badge--active">Active</span>
                            <?php else: ?>
                                <span class="status-badge status-badge--neutral">Pending</span>
                            <?php endif; ?>
                        </div>
                        <p class="kpi-value"><?= $has_room ? 'Room ' . e((string) $tenant['room_number']) : 'Unassigned' ?></p>
                        <p class="kpi-sub"><?= e($sharing_text) ?></p>
                    </article>

                    <article class="kpi-card">
                        <div class="kpi-header-row">
                            <p class="kpi-label">Last Payment</p>
                        </div>
                        <?php if ($last_payment !== null): ?>
                            <p class="kpi-value"><?= e(format_peso((float) $last_payment['amount'])) ?></p>
                            <p class="kpi-sub">Paid <?= e($last_payment['date_label']) ?>  ·  <?= e($last_payment['method']) ?></p>
                        <?php else: ?>
                            <p class="kpi-value">—</p>
                            <p class="kpi-sub">No payments recorded yet</p>
                        <?php endif; ?>
                    </article>
                </section>

                <div class="tenant-details-grid">
                    <section class="detail-card" aria-labelledby="bill-breakdown-heading">
                        <div class="detail-card-header">
                            <h2 id="bill-breakdown-heading">Current Bill Breakdown</h2>
                            <span class="detail-card-meta"><?= e($current_month_label) ?></span>
                        </div>

                        <div class="detail-card-body detail-card-body--bill">
                            <div class="breakdown-bar-wrap">
                                <div class="breakdown-track" aria-hidden="true">
                                    <?php if ($total_due > 0): ?>
                                        <?php if ($rent_amount > 0): ?>
                                            <div class="breakdown-segment breakdown-segment--rent" style="flex-grow: <?= e((string) $rent_pct) ?>;"></div>
                                        <?php endif; ?>
                                        <?php if ($water_amount > 0): ?>
                                            <div class="breakdown-segment breakdown-segment--water" style="flex-grow: <?= e((string) $water_pct) ?>;"></div>
                                        <?php endif; ?>
                                        <?php if ($electric_amount > 0): ?>
                                            <div class="breakdown-segment breakdown-segment--electric" style="flex-grow: <?= e((string) $electric_pct) ?>;"></div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <div class="breakdown-segment breakdown-segment--empty"></div>
                                    <?php endif; ?>
                                </div>

                                <ul class="breakdown-legend">
                                    <li class="breakdown-legend-item">
                                        <img src="assets/icons/legend-dot-rent.svg" alt="" width="6" height="6" class="breakdown-legend-dot" aria-hidden="true">
                                        <span>Rent <?= e((string) $rent_pct) ?>%</span>
                                    </li>
                                    <li class="breakdown-legend-item">
                                        <img src="assets/icons/legend-dot-water.svg" alt="" width="6" height="6" class="breakdown-legend-dot" aria-hidden="true">
                                        <span>Water <?= e((string) $water_pct) ?>%</span>
                                    </li>
                                    <li class="breakdown-legend-item">
                                        <img src="assets/icons/legend-dot-electric.svg" alt="" width="6" height="6" class="breakdown-legend-dot" aria-hidden="true">
                                        <span>Electricity <?= e((string) $electric_pct) ?>%</span>
                                    </li>
                                </ul>
                            </div>

                            <dl class="detail-list">
                                <div class="detail-row">
                                    <dt>Monthly rent</dt>
                                    <dd><?= $has_rate ? e(format_peso($rent_amount)) : '—' ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Water bill</dt>
                                    <dd><?= $water_amount > 0 ? e(format_peso($water_amount)) : '—' ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Electricity bill</dt>
                                    <dd><?= $electric_amount > 0 ? e(format_peso($electric_amount)) : '—' ?></dd>
                                </div>
                            </dl>
                        </div>

                        <div class="detail-card-footer">
                            <div class="detail-footer-text">
                                <span class="detail-footer-label">Total amount due</span>
                                <span class="detail-footer-sub">Pay via GCash, Bank Transfer, or Cash</span>
                            </div>
                            <span class="detail-footer-amount"><?= e(format_peso($total_due)) ?></span>
                        </div>
                    </section>

                    <section class="detail-card" aria-labelledby="room-tenancy-heading">
                        <div class="detail-card-header">
                            <h2 id="room-tenancy-heading">Room &amp; Tenancy</h2>
                            <span class="detail-card-meta"><?= $has_room ? 'Room ' . e((string) $tenant['room_number']) : 'Unassigned' ?></span>
                        </div>

                        <div class="detail-card-body">
                            <dl class="detail-list">
                                <div class="detail-row">
                                    <dt>Room type</dt>
                                    <dd><?= $has_room ? e((string) $tenant['room_type']) : '—' ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Move-in date</dt>
                                    <dd><?= $move_in_date !== null ? e($move_in_date) : '—' ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt><?= e($roommate_label) ?></dt>
                                    <dd><?= e($roommate_summary) ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Landlord</dt>
                                    <dd><?= e($landlord_name) ?></dd>
                                </div>
                            </dl>
                        </div>

                        <div class="detail-card-footer">
                            <div class="detail-footer-text">
                                <span class="detail-footer-label">Questions about your stay?</span>
                                <span class="detail-footer-sub">Reach out to <?= e($landlord_name) ?></span>
                            </div>
                            <a href="tenants.php?view=room#landlord" class="btn-outline-sm">Contact</a>
                        </div>
                    </section>
                </div>

                <section class="transactions-card" aria-labelledby="payment-history-heading">
                    <div class="transactions-header">
                        <h2 id="payment-history-heading">Payment History</h2>
                        <a href="tenants.php?view=bills" class="transactions-link">View all bills</a>
                    </div>

                    <div
                        class="transactions-table-wrap"
                        tabindex="0"
                        role="region"
                        aria-labelledby="payment-history-heading"
                    >
                        <table class="transactions-table payment-history-table">
                            <colgroup>
                                <col class="col-month">
                                <col class="col-rent">
                                <col class="col-water">
                                <col class="col-electric">
                                <col class="col-total">
                                <col class="col-payment">
                                <col class="col-status">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th scope="col">Billing Month</th>
                                    <th scope="col">Rent</th>
                                    <th scope="col">Water</th>
                                    <th scope="col">Electric</th>
                                    <th scope="col">Total Bill</th>
                                    <th scope="col">Payment Details</th>
                                    <th scope="col">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($payment_history)): ?>
                                    <tr class="transactions-empty-row">
                                        <td colspan="7" class="transactions-empty">
                                            No payment history yet. Your monthly bills and payment records will appear here once billing is connected.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($payment_history as $row): ?>
                                        <?php $row_status = (string) ($row['status'] ?? 'Unpaid'); ?>
                                        <tr>
                                            <th scope="row" data-label="Billing Month"><?= e((string) ($row['month'] ?? '—')) ?></th>
                                            <td class="cell-muted" data-label="Rent"><?= e(format_peso((float) ($row['rent'] ?? 0))) ?></td>
                                            <td class="cell-muted" data-label="Water"><?= e(format_peso((float) ($row['water'] ?? 0))) ?></td>
                                            <td class="cell-muted" data-label="Electric"><?= e(format_peso((float) ($row['electric'] ?? 0))) ?></td>
                                            <td class="cell-total" data-label="Total Bill"><?= e(format_peso((float) ($row['total'] ?? 0))) ?></td>
                                            <td class="cell-muted" data-label="Payment Details"><?= e((string) ($row['payment_details'] ?? 'Not paid yet')) ?></td>
                                            <td class="cell-status" data-label="Status">
                                                <span class="status-badge <?= e(status_badge_class($row_status)) ?>"><?= e($row_status) ?></span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

            <?php elseif ($view === 'room'): ?>
                <div class="tenant-subview-grid">
                    <section class="detail-card" aria-labelledby="room-details-heading">
                        <div class="detail-card-header">
                            <h2 id="room-details-heading">Room Assignment</h2>
                            <?php if ($has_room): ?>
                                <span class="status-badge status-badge--active">Active</span>
                            <?php else: ?>
                                <span class="status-badge status-badge--neutral">Pending</span>
                            <?php endif; ?>
                        </div>
                        <div class="detail-card-body">
                            <dl class="detail-list">
                                <div class="detail-row">
                                    <dt>Room number</dt>
                                    <dd><?= $has_room ? 'Room ' . e((string) $tenant['room_number']) : 'Unassigned' ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Room type</dt>
                                    <dd><?= $has_room ? e((string) $tenant['room_type']) : '—' ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Capacity</dt>
                                    <dd><?= $has_room ? e((string) ((int) $tenant['max_capacity']) . ' beds') : '—' ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Monthly rate</dt>
                                    <dd><?= $has_rate ? e(format_peso($rent_amount)) : '—' ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Move-in date</dt>
                                    <dd><?= $move_in_date !== null ? e($move_in_date) : '—' ?></dd>
                                </div>
                            </dl>
                        </div>
                    </section>

                    <section class="detail-card" aria-labelledby="roommates-heading">
                        <div class="detail-card-header">
                            <h2 id="roommates-heading">My Roommates</h2>
                            <span class="detail-card-meta"><?= e((string) $roommate_count) ?></span>
                        </div>
                        <div class="detail-card-body detail-card-body--padded">
                            <?php if (!$has_room): ?>
                                <p class="tenant-empty-copy">You are not currently assigned to a room.</p>
                            <?php elseif (empty($roommates)): ?>
                                <p class="tenant-empty-copy">No other tenants are currently assigned to Room <?= e((string) $tenant['room_number']) ?>.</p>
                            <?php else: ?>
                                <ul class="tenant-list">
                                    <?php foreach ($roommates as $mate): ?>
                                        <li class="tenant-list-item">
                                            <strong><?= e(trim($mate['first_name'] . ' ' . $mate['last_name'])) ?></strong>
                                            <span class="tenant-list-meta"><?= e((string) $mate['course_year']) ?></span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </section>

                    <section class="detail-card" aria-labelledby="reminders-heading">
                        <div class="detail-card-header">
                            <h2 id="reminders-heading">Dormitory Reminders</h2>
                        </div>
                        <div class="detail-card-body detail-card-body--padded">
                            <ul class="tenant-rules-list">
                                <li>Dormitory curfew is strictly observed at <strong>10:00 PM</strong>.</li>
                                <li>Visitors are only permitted in the common lobby area.</li>
                                <li>Please report any room maintenance issues to the dorm admin immediately.</li>
                                <li>Monthly rent is due every <strong>5th day</strong> of the month.</li>
                            </ul>
                        </div>
                    </section>

                    <section class="detail-card" id="landlord" aria-labelledby="landlord-heading">
                        <div class="detail-card-header">
                            <h2 id="landlord-heading">Landlord Contact</h2>
                        </div>
                        <div class="detail-card-body detail-card-body--padded">
                            <dl class="detail-list">
                                <div class="detail-row">
                                    <dt>Name</dt>
                                    <dd><?= e($landlord_name) ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Role</dt>
                                    <dd>Dormitory Admin</dd>
                                </div>
                            </dl>
                            <p class="tenant-empty-copy">Visit the dormitory office or coordinate directly with your Dormitory Admin for check-in, maintenance, or billing concerns.</p>
                        </div>
                    </section>
                </div>

            <?php elseif ($view === 'bills'): ?>
                <div class="tenant-details-grid">
                    <section class="detail-card" aria-labelledby="bills-breakdown-heading">
                        <div class="detail-card-header">
                            <h2 id="bills-breakdown-heading">Current Bill Breakdown</h2>
                            <span class="detail-card-meta"><?= e($current_month_label) ?></span>
                        </div>
                        <div class="detail-card-body detail-card-body--bill">
                            <dl class="detail-list">
                                <div class="detail-row">
                                    <dt>Monthly rent</dt>
                                    <dd><?= $has_rate ? e(format_peso($rent_amount)) : '—' ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Water bill</dt>
                                    <dd><?= $water_amount > 0 ? e(format_peso($water_amount)) : '—' ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Electricity bill</dt>
                                    <dd><?= $electric_amount > 0 ? e(format_peso($electric_amount)) : '—' ?></dd>
                                </div>
                            </dl>
                        </div>
                        <div class="detail-card-footer">
                            <div class="detail-footer-text">
                                <span class="detail-footer-label">Total amount due</span>
                                <span class="detail-footer-sub">Pay via GCash, Bank Transfer, or Cash</span>
                            </div>
                            <span class="detail-footer-amount"><?= e(format_peso($total_due)) ?></span>
                        </div>
                    </section>
                <section class="detail-card" id="submit-payment" aria-labelledby="submit-payment-heading">
                    <div class="detail-card-header">
                        <h2 id="submit-payment-heading">Submit Payment</h2>
                        <span class="status-badge <?= e(status_badge_class($bill_status)) ?>"><?= e($bill_status) ?></span>
                    </div>
                    <div class="detail-card-body detail-card-body--padded">
                        <?php
                        $unpaid_bills = array_filter($pay_rows ?? [], static fn($b) => in_array($b['status'], ['Unpaid', 'Partial'], true));
                        ?>
                        <?php if (empty($unpaid_bills)): ?>
                            <p class="tenant-empty-copy">You have no unpaid bills right now. If you already submitted a payment, please wait for <?= e($landlord_name) ?> to verify it.</p>
                        <?php else: ?>
                            <form action="tenants.php?view=bills" method="POST" class="tenant-profile-form">
                                <input type="hidden" name="action" value="submit_payment">

                                <div class="form-group">
                                    <label for="payment_id">Select Bill to Pay</label>
                                    <select id="payment_id" name="payment_id" required style="width:100%; padding:0.6rem; border:1px solid #d1d5db; border-radius:8px;">
                                        <?php foreach ($unpaid_bills as $ub): ?>
                                            <?php $rem = max(0, (float)$ub['amount_due'] - (float)$ub['amount_paid']); ?>
                                            <option value="<?= (int)$ub['payment_id'] ?>">
                                                <?= e($ub['billing_month']) ?> — Balance: <?= e(format_peso($rem)) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="amount_paid">Amount Paid (₱)</label>
                                    <input type="number" step="0.01" id="amount_paid" name="amount_paid" value="<?= e((string)$total_due) ?>" required>
                                </div>

                                <div class="form-group">
                                    <label for="payment_method">Payment Method</label>
                                    <select id="payment_method" name="payment_method" required style="width:100%; padding:0.6rem; border:1px solid #d1d5db; border-radius:8px;">
                                        <option value="GCash">GCash</option>
                                        <option value="Bank Transfer">Bank Transfer</option>
                                        <option value="Cash">Cash (Handed to Admin)</option>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="reference_number">Reference / Receipt Number</label>
                                    <input type="text" id="reference_number" name="reference_number" placeholder="e.g., GCash Ref #123456789" required>
                                </div>

                                <button type="submit" class="btn-primary-action">Submit Payment for Verification</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </section>

                </div>

                <section class="transactions-card" aria-labelledby="bills-history-heading">
                    <div class="transactions-header">
                        <h2 id="bills-history-heading">Payment History</h2>
                        <span class="detail-card-meta"><?= e((string) count($payment_history)) ?> records</span>
                    </div>
                    <div class="transactions-table-wrap" tabindex="0" role="region" aria-labelledby="bills-history-heading">
                        <table class="transactions-table payment-history-table">
                            <colgroup>
                                <col class="col-month">
                                <col class="col-rent">
                                <col class="col-water">
                                <col class="col-electric">
                                <col class="col-total">
                                <col class="col-payment">
                                <col class="col-status">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th scope="col">Billing Month</th>
                                    <th scope="col">Rent</th>
                                    <th scope="col">Water</th>
                                    <th scope="col">Electric</th>
                                    <th scope="col">Total Bill</th>
                                    <th scope="col">Payment Details</th>
                                    <th scope="col">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($payment_history)): ?>
                                    <tr class="transactions-empty-row">
                                        <td colspan="7" class="transactions-empty">
                                            No payment history yet. Your monthly bills and payment records will appear here once billing is connected.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($payment_history as $row): ?>
                                        <?php $row_status = (string) ($row['status'] ?? 'Unpaid'); ?>
                                        <tr>
                                            <th scope="row" data-label="Billing Month"><?= e((string) ($row['month'] ?? '—')) ?></th>
                                            <td class="cell-muted" data-label="Rent"><?= e(format_peso((float) ($row['rent'] ?? 0))) ?></td>
                                            <td class="cell-muted" data-label="Water"><?= e(format_peso((float) ($row['water'] ?? 0))) ?></td>
                                            <td class="cell-muted" data-label="Electric"><?= e(format_peso((float) ($row['electric'] ?? 0))) ?></td>
                                            <td class="cell-total" data-label="Total Bill"><?= e(format_peso((float) ($row['total'] ?? 0))) ?></td>
                                            <td class="cell-muted" data-label="Payment Details"><?= e((string) ($row['payment_details'] ?? 'Not paid yet')) ?></td>
                                            <td class="cell-status" data-label="Status">
                                                <span class="status-badge <?= e(status_badge_class($row_status)) ?>"><?= e($row_status) ?></span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

            <?php elseif ($view === 'profile'): ?>
                <div class="tenant-subview-grid">
                    <section class="detail-card" aria-labelledby="profile-heading">
                        <div class="detail-card-header">
                            <h2 id="profile-heading">My Student Profile</h2>
                        </div>
                        <div class="detail-card-body">
                            <dl class="detail-list">
                                <div class="detail-row">
                                    <dt>Full Name</dt>
                                    <dd><?= e($full_name) ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Username</dt>
                                    <dd><?= $account_uname !== '' ? e($account_uname) : '—' ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Student Number</dt>
                                    <dd><?= $tenant ? e((string) $tenant['student_number']) : '—' ?></dd>
                                </div>
                                <div class="detail-row">
                                    <dt>Course &amp; Year</dt>
                                    <dd><?= $tenant ? e((string) $tenant['course_year']) : '—' ?></dd>
                                </div>
                            </dl>
                        </div>
                    </section>

                    <section class="detail-card" aria-labelledby="contact-heading">
                        <div class="detail-card-header">
                            <h2 id="contact-heading">Contact Information</h2>
                        </div>
                        <div class="detail-card-body detail-card-body--padded">
                            <?php if (!$tenant): ?>
                                <p class="tenant-empty-copy">Contact details can be updated once your account is linked to a resident record by <?= e($landlord_name) ?>.</p>
                            <?php else: ?>
                                <form action="tenants.php?view=profile" method="POST" class="tenant-profile-form">
                                    <input type="hidden" name="action" value="update_contact">

                                    <div class="form-group">
                                        <label for="contact_number">My Contact Number</label>
                                        <input
                                            type="tel"
                                            id="contact_number"
                                            name="contact_number"
                                            value="<?= e((string) $tenant['contact_number']) ?>"
                                            maxlength="20"
                                            autocomplete="tel"
                                            required
                                        >
                                    </div>

                                    <div class="form-group">
                                        <label for="guardian_contact">Guardian / Emergency Contact</label>
                                        <input
                                            type="tel"
                                            id="guardian_contact"
                                            name="guardian_contact"
                                            value="<?= e((string) ($tenant['guardian_contact'] ?? '')) ?>"
                                            maxlength="20"
                                            autocomplete="tel"
                                            required
                                        >
                                    </div>

                                    <button type="submit" class="btn-primary-action">Update Contact Info</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </section>
                </div>
            <?php endif; ?>
        </main>
    </div>
</body>
</html>
