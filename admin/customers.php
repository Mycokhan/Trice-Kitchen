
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
   SEARCH
========================= */

$search = trim($_GET['search'] ?? '');
$customerId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$customers = [];
$customerDetails = null;
$customerOrders = [];

try {

    /* =========================
       CUSTOMER DETAILS
    ========================= */

    if ($customerId) {

        $stmt = $conn->prepare("
            SELECT
                c.id,
                c.fullname,
                c.phone,
                c.created_at,
                COUNT(o.id) AS total_orders,
                COALESCE(
                    SUM(
                        CASE
                            WHEN o.payment_status = 'paid'
                            THEN o.total_amount
                            ELSE 0
                        END
                    ), 0
                ) AS total_spent
            FROM customers c
            LEFT JOIN orders o ON o.customer_id = c.id
            WHERE c.id = ?
            GROUP BY c.id, c.fullname, c.phone, c.created_at
        ");

        $stmt->execute([$customerId]);
        $customerDetails = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($customerDetails) {

            $stmt = $conn->prepare("
                SELECT
                    id,
                    order_number,
                    service_type,
                    total_amount,
                    payment_status,
                    order_status,
                    created_at
                FROM orders
                WHERE customer_id = ?
                ORDER BY created_at DESC
            ");

            $stmt->execute([$customerId]);
            $customerOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }

    /* =========================
       CUSTOMER LIST
    ========================= */

    $sql = "
        SELECT
            c.id,
            c.fullname,
            c.phone,
            c.created_at,
            COUNT(o.id) AS total_orders,
            COALESCE(
                SUM(
                    CASE
                        WHEN o.payment_status = 'paid'
                        THEN o.total_amount
                        ELSE 0
                    END
                ), 0
            ) AS total_spent
        FROM customers c
        LEFT JOIN orders o ON o.customer_id = c.id
    ";

    $params = [];

    if ($search !== '') {
        $sql .= "
            WHERE c.fullname LIKE ?
            OR c.phone LIKE ?
        ";

        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    $sql .= "
        GROUP BY c.id, c.fullname, c.phone, c.created_at
        ORDER BY c.created_at DESC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);

    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       STATISTICS
    ========================= */

    $totalCustomers = $conn->query("
        SELECT COUNT(*) FROM customers
    ")->fetchColumn();

    $totalOrders = $conn->query("
        SELECT COUNT(*) FROM orders
    ")->fetchColumn();

    $activeCustomers = $conn->query("
        SELECT COUNT(DISTINCT customer_id)
        FROM orders
        WHERE customer_id IS NOT NULL
    ")->fetchColumn();

} catch (PDOException $e) {
    error_log("Customers page error: " . $e->getMessage());
    $error = "Imeshindikana kupata taarifa za wateja.";
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Customers | Trice Kitchen Admin</title>

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #10141f;
            color: #ffffff;
        }

        .layout {
            display: flex;
            min-height: 100vh;
        }

        /* SIDEBAR */

        .sidebar {
            width: 240px;
            background: #171e2b;
            padding: 25px 15px;
            flex-shrink: 0;
        }

        .logo {
            font-size: 23px;
            font-weight: bold;
            color: #ff8c00;
            margin-bottom: 35px;
            padding-left: 10px;
        }

        .sidebar a {
            display: block;
            color: #aeb8c8;
            text-decoration: none;
            padding: 13px 15px;
            border-radius: 7px;
            margin-bottom: 7px;
            font-size: 14px;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background: #ff8c00;
            color: white;
        }

        /* MAIN CONTENT */

        .main {
            flex: 1;
            padding: 30px;
            min-width: 0;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 30px;
        }

        .topbar h1 {
            font-size: 27px;
        }

        .topbar p {
            color: #8994a6;
            margin-top: 7px;
            font-size: 14px;
        }

        .back-btn {
            background: #263246;
            color: white;
            padding: 11px 17px;
            text-decoration: none;
            border-radius: 7px;
            font-size: 13px;
        }

        /* STATISTICS */

        .stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: #171e2b;
            padding: 22px;
            border-radius: 12px;
            border: 1px solid #273246;
        }

        .stat-card p {
            color: #9ba7b9;
            font-size: 14px;
            margin-bottom: 12px;
        }

        .stat-card h2 {
            font-size: 27px;
            color: #ff9d24;
        }

        /* CONTENT CARD */

        .content-card {
            background: #171e2b;
            border: 1px solid #273246;
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 25px;
        }

        .section-title {
            font-size: 19px;
            margin-bottom: 20px;
        }

        /* SEARCH */

        .search-form {
            display: flex;
            gap: 10px;
            margin-bottom: 22px;
        }

        .search-form input {
            flex: 1;
            min-width: 0;
            padding: 12px;
            border: 1px solid #344158;
            border-radius: 7px;
            background: #101827;
            color: white;
            outline: none;
        }

        .search-form button {
            padding: 12px 20px;
            background: #ff8c00;
            border: none;
            color: white;
            border-radius: 7px;
            cursor: pointer;
            font-weight: bold;
        }

        /* TABLE */

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        th {
            text-align: left;
            color: #9ba7b9;
            font-size: 13px;
            padding: 14px 12px;
            border-bottom: 1px solid #344158;
        }

        td {
            padding: 15px 12px;
            border-bottom: 1px solid #273246;
            font-size: 14px;
        }

        tr:hover td {
            background: #1d2738;
        }

        .view-btn {
            display: inline-block;
            background: #263c58;
            color: #79baff;
            text-decoration: none;
            padding: 8px 13px;
            border-radius: 6px;
            font-size: 12px;
        }

        .view-btn:hover {
            background: #345477;
        }

        .empty {
            text-align: center;
            padding: 35px;
            color: #8994a6;
        }

        .error {
            background: #4a2025;
            color: #ffb5b5;
            padding: 13px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        /* CUSTOMER DETAILS */

        .customer-info {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
        }

        .info-box {
            background: #101827;
            padding: 16px;
            border-radius: 8px;
        }

        .info-box small {
            display: block;
            color: #8994a6;
            margin-bottom: 8px;
        }

        .info-box strong {
            font-size: 16px;
            overflow-wrap: anywhere;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            background: #263246;
            color: #dbe7f8;
        }

        .status.paid,
        .status.delivered {
            background: #16452e;
            color: #76e3a5;
        }

        .status.pending,
        .status.preparing {
            background: #59431a;
            color: #ffd477;
        }

        .status.failed,
        .status.cancelled {
            background: #54252b;
            color: #ff9da6;
        }

        @media(max-width: 900px) {

            .sidebar {
                width: 190px;
            }

            .stats {
                grid-template-columns: 1fr 1fr;
            }

        }

        @media(max-width: 650px) {

            .layout {
                flex-direction: column;
            }

            .sidebar {
                width: 100%;
            }

            .sidebar a {
                display: inline-block;
                margin-right: 4px;
                padding: 10px;
            }

            .main {
                padding: 18px;
            }

            .stats {
                grid-template-columns: 1fr;
            }

            .customer-info {
                grid-template-columns: 1fr;
            }

            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }

        }

    </style>

</head>

<body>

<div class="layout">

    <!-- SIDEBAR -->

    <aside class="sidebar">

        <div class="logo">🍽 Trice Kitchen</div>

        <a href="index.php">Dashboard</a>

        <a href="foods.php">Foods</a>

        <a href="categories.php">Categories</a>

        <a href="daily_menu.php">Daily Menu</a>

        <a href="orders.php">Orders</a>

        <a href="customers.php" class="active">Customers</a>

        <a href="payments.php">Payments</a>

        <a href="delivery.php">Delivery</a>

        <a href="reports.php">Reports</a>

        <a href="settings.php">Settings</a>

        <a href="logout.php">Logout</a>

    </aside>


    <!-- MAIN -->

    <main class="main">

        <div class="topbar">

            <div>
                <h1>Customers Management</h1>

                <p>Manage and view your Trice Kitchen customers.</p>
            </div>

            <?php if ($customerDetails): ?>

                <a href="customers.php" class="back-btn">
                    ← Back to Customers
                </a>

            <?php endif; ?>

        </div>


        <?php if (isset($error)): ?>

            <div class="error">
                <?= htmlspecialchars($error) ?>
            </div>

        <?php endif; ?>


        <?php if (!$customerId || !$customerDetails): ?>

            <!-- STATISTICS -->

            <div class="stats">

                <div class="stat-card">
                    <p>Total Customers</p>
                    <h2><?= number_format($totalCustomers ?? 0) ?></h2>
                </div>

                <div class="stat-card">
                    <p>Customers With Orders</p>
                    <h2><?= number_format($activeCustomers ?? 0) ?></h2>
                </div>

                <div class="stat-card">
                    <p>Total Orders</p>
                    <h2><?= number_format($totalOrders ?? 0) ?></h2>
                </div>

            </div>


            <!-- CUSTOMER LIST -->

            <div class="content-card">

                <h2 class="section-title">All Customers</h2>

                <form method="GET" class="search-form">

                    <input
                        type="text"
                        name="search"
                        placeholder="Search customer name or phone..."
                        value="<?= htmlspecialchars($search) ?>"
                    >

                    <button type="submit">Search</button>

                </form>


                <div class="table-wrapper">

                    <table>

                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Customer Name</th>
                                <th>Phone Number</th>
                                <th>Total Orders</th>
                                <th>Total Spent</th>
                                <th>Joined</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (empty($customers)): ?>

                            <tr>
                                <td colspan="7" class="empty">
                                    No customers found.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($customers as $index => $customer): ?>

                                <tr>

                                    <td><?= $index + 1 ?></td>

                                    <td>
                                        <?= htmlspecialchars($customer['fullname']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($customer['phone']) ?>
                                    </td>

                                    <td>
                                        <?= number_format($customer['total_orders']) ?>
                                    </td>

                                    <td>
                                        TSHS <?= number_format((float)$customer['total_spent'], 0) ?>
                                    </td>

                                    <td>
                                        <?= date('d M Y', strtotime($customer['created_at'])) ?>
                                    </td>

                                    <td>
                                        <a
                                            href="customers.php?id=<?= (int)$customer['id'] ?>"
                                            class="view-btn"
                                        >
                                            View Details
                                        </a>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>


        <?php else: ?>

            <!-- CUSTOMER DETAILS -->

            <div class="content-card">

                <h2 class="section-title">Customer Information</h2>

                <div class="customer-info">

                    <div class="info-box">
                        <small>Full Name</small>

                        <strong>
                            <?= htmlspecialchars($customerDetails['fullname']) ?>
                        </strong>
                    </div>

                    <div class="info-box">
                        <small>Phone Number</small>

                        <strong>
                            <?= htmlspecialchars($customerDetails['phone']) ?>
                        </strong>
                    </div>

                    <div class="info-box">
                        <small>Total Orders</small>

                        <strong>
                            <?= number_format($customerDetails['total_orders']) ?>
                        </strong>
                    </div>

                    <div class="info-box">
                        <small>Total Amount Spent (Paid Orders)</small>

                        <strong>
                            TSHS <?= number_format((float)$customerDetails['total_spent'], 0) ?>
                        </strong>
                    </div>

                    <div class="info-box">
                        <small>Customer Since</small>

                        <strong>
                            <?= date('d M Y', strtotime($customerDetails['created_at'])) ?>
                        </strong>
                    </div>

                </div>

            </div>


            <!-- ORDER HISTORY -->

            <div class="content-card">

                <h2 class="section-title">Customer Order History</h2>

                <div class="table-wrapper">

                    <table>

                        <thead>
                            <tr>
                                <th>Order Number</th>
                                <th>Service</th>
                                <th>Amount</th>
                                <th>Payment</th>
                                <th>Order Status</th>
                                <th>Date</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (empty($customerOrders)): ?>

                            <tr>
                                <td colspan="6" class="empty">
                                    This customer has no orders yet.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($customerOrders as $order): ?>

                                <tr>

                                    <td>
                                        <?= htmlspecialchars($order['order_number']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars(ucfirst($order['service_type'])) ?>
                                    </td>

                                    <td>
                                        TSHS <?= number_format((float)$order['total_amount'], 0) ?>
                                    </td>

                                    <td>
                                        <span class="status <?= htmlspecialchars($order['payment_status']) ?>">
                                            <?= htmlspecialchars(ucfirst($order['payment_status'])) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="status <?= htmlspecialchars($order['order_status']) ?>">
                                            <?= htmlspecialchars(ucwords(str_replace('_', ' ', $order['order_status']))) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= date('d M Y H:i', strtotime($order['created_at'])) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        <?php endif; ?>

    </main>

</div>

</body>
</html>
