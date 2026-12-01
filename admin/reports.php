<?php
session_start();

require_once "../config.php";

/* =========================
   ADMIN AUTHENTICATION
========================= */

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

/* =========================
   HELPER FUNCTIONS
========================= */

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* =========================
   DATE FILTER
========================= */

$today = date('Y-m-d');

$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? $today;

$datePattern = '/^\d{4}-\d{2}-\d{2}$/';

if (
    !preg_match($datePattern, $startDate) ||
    !preg_match($datePattern, $endDate) ||
    strtotime($startDate) === false ||
    strtotime($endDate) === false ||
    $startDate > $endDate
) {
    $startDate = date('Y-m-01');
    $endDate = $today;
}

$startDateTime = $startDate . " 00:00:00";
$endDateTime = date('Y-m-d', strtotime($endDate . ' +1 day')) . " 00:00:00";

/* =========================
   SUMMARY STATISTICS
========================= */

$summaryQuery = $conn->prepare("
    SELECT
        COUNT(*) AS total_orders,

        COALESCE(SUM(
            CASE
                WHEN payment_status = 'paid'
                THEN total_amount
                ELSE 0
            END
        ), 0) AS total_revenue,

        COALESCE(SUM(
            CASE
                WHEN payment_status = 'paid'
                THEN 1
                ELSE 0
            END
        ), 0) AS paid_orders,

        COALESCE(SUM(
            CASE
                WHEN payment_status = 'pending'
                THEN 1
                ELSE 0
            END
        ), 0) AS pending_payments,

        COALESCE(SUM(
            CASE
                WHEN order_status = 'pending'
                THEN 1
                ELSE 0
            END
        ), 0) AS pending_orders

    FROM orders

    WHERE created_at >= ?
    AND created_at < ?
");

$summaryQuery->execute([$startDateTime, $endDateTime]);

$summary = $summaryQuery->fetch(PDO::FETCH_ASSOC);

$totalOrders = (int)$summary['total_orders'];
$totalRevenue = (float)$summary['total_revenue'];
$paidOrders = (int)$summary['paid_orders'];
$pendingPayments = (int)$summary['pending_payments'];
$pendingOrders = (int)$summary['pending_orders'];

$averageOrder = $paidOrders > 0
    ? $totalRevenue / $paidOrders
    : 0;

/* =========================
   DAILY SALES
========================= */

$dailyQuery = $conn->prepare("
    SELECT
        DATE(created_at) AS sale_date,

        COUNT(*) AS total_orders,

        COALESCE(SUM(
            CASE
                WHEN payment_status = 'paid'
                THEN total_amount
                ELSE 0
            END
        ), 0) AS revenue

    FROM orders

    WHERE created_at >= ?
    AND created_at < ?

    GROUP BY DATE(created_at)

    ORDER BY sale_date ASC
");

$dailyQuery->execute([$startDateTime, $endDateTime]);

$dailySales = $dailyQuery->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   BEST SELLING FOODS
========================= */

$foodQuery = $conn->prepare("
    SELECT
        oi.food_name,

        SUM(oi.quantity) AS total_quantity,

        SUM(oi.subtotal) AS total_sales

    FROM order_items oi

    INNER JOIN orders o
        ON oi.order_id = o.id

    WHERE o.created_at >= ?
    AND o.created_at < ?
    AND o.payment_status = 'paid'

    GROUP BY oi.food_name

    ORDER BY total_quantity DESC

    LIMIT 10
");

$foodQuery->execute([$startDateTime, $endDateTime]);

$bestFoods = $foodQuery->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   ORDER STATUS REPORT
========================= */

$statusQuery = $conn->prepare("
    SELECT
        order_status,
        COUNT(*) AS total

    FROM orders

    WHERE created_at >= ?
    AND created_at < ?

    GROUP BY order_status
");

$statusQuery->execute([$startDateTime, $endDateTime]);

$statusRows = $statusQuery->fetchAll(PDO::FETCH_ASSOC);

$orderStatuses = [
    'pending' => 0,
    'confirmed' => 0,
    'preparing' => 0,
    'ready' => 0,
    'out_for_delivery' => 0,
    'delivered' => 0,
    'cancelled' => 0
];

foreach ($statusRows as $row) {
    $orderStatuses[$row['order_status']] = (int)$row['total'];
}

/* =========================
   PAYMENT METHODS
========================= */

$paymentQuery = $conn->prepare("
    SELECT
        p.payment_method,
        COUNT(*) AS total_transactions,
        SUM(p.amount) AS total_amount

    FROM payments p

    INNER JOIN orders o
        ON p.order_id = o.id

    WHERE o.created_at >= ?
    AND o.created_at < ?
    AND p.payment_status = 'verified'

    GROUP BY p.payment_method

    ORDER BY total_amount DESC
");

$paymentQuery->execute([$startDateTime, $endDateTime]);

$paymentMethods = $paymentQuery->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   CSV EXPORT
========================= */

if (isset($_GET['export']) && $_GET['export'] === 'csv') {

    $csvQuery = $conn->prepare("
        SELECT
            order_number,
            customer_name,
            customer_phone,
            service_type,
            total_amount,
            payment_status,
            order_status,
            created_at

        FROM orders

        WHERE created_at >= ?
        AND created_at < ?

        ORDER BY created_at DESC
    ");

    $csvQuery->execute([$startDateTime, $endDateTime]);

    $csvOrders = $csvQuery->fetchAll(PDO::FETCH_ASSOC);

    header('Content-Type: text/csv; charset=utf-8');

    header(
        'Content-Disposition: attachment; filename=trice-kitchen-report-' .
        $startDate . '-to-' . $endDate . '.csv'
    );

    $output = fopen('php://output', 'w');

    // Excel UTF-8 support
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        'Order Number',
        'Customer Name',
        'Phone',
        'Service Type',
        'Total Amount',
        'Payment Status',
        'Order Status',
        'Date'
    ]);

    foreach ($csvOrders as $order) {
        fputcsv($output, [
            $order['order_number'],
            $order['customer_name'],
            $order['customer_phone'],
            $order['service_type'],
            $order['total_amount'],
            $order['payment_status'],
            $order['order_status'],
            $order['created_at']
        ]);
    }

    fclose($output);
    exit;
}

/* =========================
   FORMAT HELPERS
========================= */

function money($amount) {
    return 'TSHS ' . number_format((float)$amount, 0);
}

function statusLabel($status) {
    return ucwords(str_replace('_', ' ', $status));
}

$maxRevenue = 0;

foreach ($dailySales as $day) {
    $maxRevenue = max($maxRevenue, (float)$day['revenue']);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Reports | Trice Kitchen Admin</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f4f6fa;
    color: #263238;
}

.sidebar {
    width: 250px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    background: #18212f;
    padding: 25px 15px;
    overflow-y: auto;
}

.logo {
    color: #ff6b35;
    font-size: 23px;
    font-weight: bold;
    margin-bottom: 35px;
    padding-left: 12px;
}

.sidebar a {
    display: block;
    padding: 13px 15px;
    margin-bottom: 6px;
    border-radius: 7px;
    color: #cbd5e1;
    text-decoration: none;
    font-size: 14px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #ff6b35;
    color: white;
}

.main {
    margin-left: 250px;
    padding: 30px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 25px;
    gap: 15px;
}

.topbar h1 {
    font-size: 27px;
}

.admin-label {
    background: white;
    padding: 12px 18px;
    border-radius: 8px;
    font-size: 14px;
}

.filter-card,
.card {
    background: white;
    padding: 23px;
    border-radius: 12px;
    margin-bottom: 22px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.04);
}

.filter-form {
    display: flex;
    align-items: end;
    gap: 15px;
    flex-wrap: wrap;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

label {
    font-size: 13px;
    font-weight: bold;
}

input {
    padding: 11px;
    border: 1px solid #dce2ea;
    border-radius: 7px;
}

button,
.export-btn {
    border: none;
    background: #ff6b35;
    color: white;
    padding: 12px 18px;
    border-radius: 7px;
    cursor: pointer;
    text-decoration: none;
    font-size: 13px;
    font-weight: bold;
}

button:hover,
.export-btn:hover {
    background: #e95724;
}

.export-btn {
    background: #16834a;
}

.export-btn:hover {
    background: #106638;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 22px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.04);
}

.stat-card p {
    color: #718096;
    font-size: 13px;
    margin-bottom: 12px;
}

.stat-card h2 {
    font-size: 23px;
    color: #18212f;
}

.stat-card small {
    color: #718096;
    font-size: 11px;
}

.card h2 {
    font-size: 19px;
    margin-bottom: 20px;
}

.two-columns {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 22px;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 500px;
}

th,
td {
    padding: 14px 12px;
    text-align: left;
    border-bottom: 1px solid #edf0f5;
    font-size: 13px;
}

th {
    color: #718096;
    background: #f8fafc;
}

.table-wrapper {
    overflow-x: auto;
}

.bar-row {
    margin-bottom: 18px;
}

.bar-info {
    display: flex;
    justify-content: space-between;
    font-size: 13px;
    margin-bottom: 7px;
    gap: 10px;
}

.bar-background {
    height: 10px;
    background: #edf0f5;
    border-radius: 10px;
    overflow: hidden;
}

.bar-fill {
    height: 100%;
    background: #ff6b35;
    border-radius: 10px;
}

.status-item {
    display: flex;
    justify-content: space-between;
    padding: 13px 0;
    border-bottom: 1px solid #edf0f5;
    font-size: 13px;
}

.status-count {
    font-weight: bold;
    color: #ff6b35;
}

.empty {
    text-align: center;
    color: #718096;
    padding: 25px;
    font-size: 14px;
}
/* =========================
   ORIGINAL TRICE KITCHEN THEME
========================= */

body {
    background: #101827;
    color: #b8c4d6;
}

.sidebar {
    background: #172235;
}

.logo {
    color: #ff9f1c;
}

.sidebar a {
    color: #b8c4d6;
}

.sidebar a:hover,
.sidebar a.active {
    background: #ff9f1c;
    color: #101827;
}

.main {
    background: #101827;
}

.topbar h1 {
    color: #ffffff;
}

.admin-label,
.card,
.filter-card,
.stat-card {
    background: #1b2638;
    color: #b8c4d6;
    border: 1px solid #29374d;
}

.stat-card h2,
.card h2 {
    color: #ffffff;
}

.stat-card p,
.stat-card small {
    color: #aab5c5;
}

label {
    color: #d3dbe7;
}

input,
textarea {
    background: #101827;
    color: #ffffff;
    border: 1px solid #34445c;
}

input:focus,
textarea:focus {
    border-color: #ff9f1c;
}

button,
.save-btn {
    background: #ff9f1c;
    color: #101827;
}

button:hover,
.save-btn:hover {
    background: #ffb347;
}

.export-btn {
    background: #ff9f1c;
    color: #101827;
}

.export-btn:hover {
    background: #ffb347;
}

table th {
    background: #172235;
    color: #aab5c5;
    border-color: #29374d;
}

table td {
    color: #d3dbe7;
    border-color: #29374d;
}

.bar-background {
    background: #34445c;
}

.bar-fill {
    background: #ff9f1c;
}

.status-item {
    border-color: #29374d;
    color: #d3dbe7;
}

.status-count {
    color: #ff9f1c;
}

.empty {
    color: #aab5c5;
}

.alert.success {
    background: #173d32;
    color: #86efac;
}

.alert.danger {
    background: #44252b;
    color: #fca5a5;
}

@media(max-width: 1100px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .two-columns {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 650px) {
    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    .main {
        margin-left: 0;
        padding: 15px;
    }

    .stats-grid {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .stat-card {
        padding: 15px;
    }

    .stat-card h2 {
        font-size: 18px;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }
}

</style>

</head>

<body>

<!-- SIDEBAR -->

<aside class="sidebar">

    <div class="logo">🍽 Trice Kitchen</div>

    <a href="index.php">Dashboard</a>
    <a href="foods.php">Foods</a>
    <a href="categories.php">Categories</a>
    <a href="daily_menu.php">Daily Menu</a>
    <a href="orders.php">Orders</a>
    <a href="customers.php">Customers</a>
    <a href="payments.php">Payments</a>
    <a href="delivery.php">Delivery</a>
    <a href="reports.php" class="active">Reports</a>
    <a href="settings.php">Settings</a>
    <a href="logout.php">Logout</a>

</aside>


<!-- MAIN -->

<main class="main">

    <div class="topbar">

        <h1>Business Reports</h1>

        <div class="admin-label">
            Administrator
        </div>

    </div>


    <!-- DATE FILTER -->

    <section class="filter-card">

        <form method="GET" class="filter-form">

            <div class="form-group">

                <label>Start Date</label>

                <input
                    type="date"
                    name="start_date"
                    value="<?= e($startDate) ?>"
                    required
                >

            </div>


            <div class="form-group">

                <label>End Date</label>

                <input
                    type="date"
                    name="end_date"
                    value="<?= e($endDate) ?>"
                    required
                >

            </div>


            <button type="submit">
                Apply Filter
            </button>


            <a
                href="reports.php?start_date=<?= e($startDate) ?>&end_date=<?= e($endDate) ?>&export=csv"
                class="export-btn"
            >
                ↓ Export CSV
            </a>

        </form>

    </section>


    <!-- STATISTICS -->

    <section class="stats-grid">

        <div class="stat-card">

            <p>Total Revenue</p>

            <h2><?= money($totalRevenue) ?></h2>

            <small>From verified paid orders</small>

        </div>


        <div class="stat-card">

            <p>Total Orders</p>

            <h2><?= number_format($totalOrders) ?></h2>

            <small>All orders in selected period</small>

        </div>


        <div class="stat-card">

            <p>Paid Orders</p>

            <h2><?= number_format($paidOrders) ?></h2>

            <small>Successfully paid orders</small>

        </div>


        <div class="stat-card">

            <p>Average Paid Order</p>

            <h2><?= money($averageOrder) ?></h2>

            <small>Average revenue per paid order</small>

        </div>


        <div class="stat-card">

            <p>Pending Orders</p>

            <h2><?= number_format($pendingOrders) ?></h2>

            <small>Waiting for processing</small>

        </div>


        <div class="stat-card">

            <p>Pending Payments</p>

            <h2><?= number_format($pendingPayments) ?></h2>

            <small>Waiting for payment verification</small>

        </div>

    </section>


    <!-- DAILY SALES -->

    <section class="card">

        <h2>📊 Daily Sales</h2>

        <?php if (empty($dailySales)): ?>

            <div class="empty">
                No sales data found for this period.
            </div>

        <?php else: ?>

            <?php foreach ($dailySales as $day): ?>

                <?php
                $revenue = (float)$day['revenue'];

                $percentage = $maxRevenue > 0
                    ? ($revenue / $maxRevenue) * 100
                    : 0;
                ?>

                <div class="bar-row">

                    <div class="bar-info">

                        <span><?= e($day['sale_date']) ?></span>

                        <strong><?= money($revenue) ?></strong>

                    </div>

                    <div class="bar-background">

                        <div
                            class="bar-fill"
                            style="width: <?= $percentage ?>%;"
                        ></div>

                    </div>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>


    <div class="two-columns">

        <!-- BEST FOODS -->

        <section class="card">

            <h2>🏆 Best Selling Foods</h2>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>Food</th>
                            <th>Quantity</th>
                            <th>Sales</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (empty($bestFoods)): ?>

                            <tr>
                                <td colspan="3" class="empty">
                                    No paid food sales found.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($bestFoods as $food): ?>

                                <tr>

                                    <td><?= e($food['food_name']) ?></td>

                                    <td><?= number_format($food['total_quantity']) ?></td>

                                    <td><?= money($food['total_sales']) ?></td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>


        <!-- ORDER STATUS -->

        <section class="card">

            <h2>📦 Order Status Report</h2>

            <?php foreach ($orderStatuses as $status => $count): ?>

                <div class="status-item">

                    <span><?= e(statusLabel($status)) ?></span>

                    <span class="status-count">
                        <?= number_format($count) ?>
                    </span>

                </div>

            <?php endforeach; ?>

        </section>

    </div>


    <!-- PAYMENT METHODS -->

    <section class="card">

        <h2>💳 Verified Payment Methods</h2>

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>
                        <th>Payment Method</th>
                        <th>Transactions</th>
                        <th>Total Amount</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if (empty($paymentMethods)): ?>

                        <tr>

                            <td colspan="3" class="empty">
                                No verified payments found.
                            </td>

                        </tr>

                    <?php else: ?>

                        <?php foreach ($paymentMethods as $payment): ?>

                            <tr>

                                <td>
                                    <?= e(statusLabel($payment['payment_method'])) ?>
                                </td>

                                <td>
                                    <?= number_format($payment['total_transactions']) ?>
                                </td>

                                <td>
                                    <?= money($payment['total_amount']) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

</body>

</html>