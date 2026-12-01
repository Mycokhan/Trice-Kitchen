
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
   CSRF TOKEN
========================= */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$message = "";
$error = "";

$activeStatuses = [
    'assigned',
    'accepted',
    'picked_up',
    'on_the_way'
];

/* =========================
   HANDLE DELIVERY ACTIONS
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrfToken, $submittedToken)) {

        $error = "Invalid security token. Refresh the page.";

    } else {

        $action = $_POST['action'] ?? '';
        $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);

        try {

            if (!$orderId) {
                throw new Exception("Invalid order selected.");
            }

            $conn->beginTransaction();

            /* =========================
               ASSIGN DELIVERY
            ========================= */

            if ($action === 'assign') {

                $deliveryMethod = $_POST['delivery_method'] ?? '';

                $personId = filter_input(
                    INPUT_POST,
                    'delivery_person_id',
                    FILTER_VALIDATE_INT
                );

                if (!in_array($deliveryMethod, ['admin', 'delivery_person'], true)) {
                    throw new Exception("Invalid delivery method.");
                }

                // Lock the order.
                $stmt = $conn->prepare("
                    SELECT id, service_type, order_status
                    FROM orders
                    WHERE id = ?
                    FOR UPDATE
                ");

                $stmt->execute([$orderId]);
                $order = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$order || $order['service_type'] !== 'delivery') {
                    throw new Exception("This is not a valid delivery order.");
                }

                if ($order['order_status'] === 'cancelled') {
                    throw new Exception("Cancelled orders cannot be assigned.");
                }

                // Lock existing delivery record.
                $stmt = $conn->prepare("
                    SELECT id, delivery_person_id, delivery_method, delivery_status
                    FROM deliveries
                    WHERE order_id = ?
                    FOR UPDATE
                ");

                $stmt->execute([$orderId]);
                $existingDelivery = $stmt->fetch(PDO::FETCH_ASSOC);

                $existingStatus = $existingDelivery
                    ? $existingDelivery['delivery_status']
                    : 'pending';

                /*
                 * Do not reassign deliveries that have already
                 * been accepted or started.
                 */
                if (
                    $existingDelivery &&
                    in_array(
                        $existingStatus,
                        ['accepted', 'picked_up', 'on_the_way'],
                        true
                    )
                ) {
                    throw new Exception(
                        "This delivery is already in progress. Reassignment is not allowed."
                    );
                }

                if ($deliveryMethod === 'delivery_person') {

                    if (!$personId) {
                        throw new Exception("Please select a delivery person.");
                    }

                    /*
                     * Lock the selected driver.
                     * This prevents simultaneous assignments
                     * to the same driver.
                     */
                    $stmt = $conn->prepare("
                        SELECT id, fullname
                        FROM delivery_personnel
                        WHERE id = ?
                        AND status = 'active'
                        FOR UPDATE
                    ");

                    $stmt->execute([$personId]);
                    $person = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$person) {
                        throw new Exception(
                            "Selected delivery person is inactive or unavailable."
                        );
                    }

                    /*
                     * Check whether this driver has another
                     * active delivery.
                     *
                     * Exclude the current order so that the
                     * same assignment can be safely retained.
                     */
                    $stmt = $conn->prepare("
                        SELECT
                            d.id,
                            o.order_number,
                            d.delivery_status
                        FROM deliveries d
                        INNER JOIN orders o ON o.id = d.order_id
                        WHERE d.delivery_person_id = ?
                        AND d.order_id != ?
                        AND d.delivery_status IN (
                            'assigned',
                            'accepted',
                            'picked_up',
                            'on_the_way'
                        )
                        LIMIT 1
                    ");

                    $stmt->execute([$personId, $orderId]);
                    $busyDelivery = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($busyDelivery) {

                        throw new Exception(
                            $person['fullname'] .
                            " is currently BUSY with order " .
                            $busyDelivery['order_number'] .
                            ". Please select an available delivery person."
                        );

                    }

                } else {

                    // Admin handles the delivery personally.
                    $personId = null;

                }

                /*
                 * If the current delivery is already assigned
                 * to this same driver, do not reset its status.
                 */
                $sameAssignment = (
                    $existingDelivery &&
                    $existingDelivery['delivery_method'] === $deliveryMethod &&
                    (int)$existingDelivery['delivery_person_id'] === (int)$personId
                );

                if ($sameAssignment) {

                    $message = "This delivery is already assigned to the selected person.";

                } elseif ($existingDelivery) {

                    $stmt = $conn->prepare("
                        UPDATE deliveries
                        SET delivery_person_id = ?,
                            delivery_method = ?,
                            delivery_status = 'assigned'
                        WHERE order_id = ?
                    ");

                    $stmt->execute([
                        $personId,
                        $deliveryMethod,
                        $orderId
                    ]);

                    $message = "Delivery successfully reassigned.";

                } else {

                    $stmt = $conn->prepare("
                        INSERT INTO deliveries (
                            order_id,
                            delivery_person_id,
                            delivery_method,
                            delivery_status
                        )
                        VALUES (?, ?, ?, 'assigned')
                    ");

                    $stmt->execute([
                        $orderId,
                        $personId,
                        $deliveryMethod
                    ]);

                    $message = "Delivery successfully assigned.";

                }

                // Update order status.
                $stmt = $conn->prepare("
                    UPDATE orders
                    SET order_status = 'ready'
                    WHERE id = ?
                ");

                $stmt->execute([$orderId]);

            }

            /* =========================
               UPDATE DELIVERY STATUS
            ========================= */

            elseif ($action === 'update_status') {

                $newStatus = $_POST['delivery_status'] ?? '';

                $allowedStatuses = [
                    'accepted',
                    'picked_up',
                    'on_the_way',
                    'delivered',
                    'cancelled'
                ];

                if (!in_array($newStatus, $allowedStatuses, true)) {
                    throw new Exception("Invalid delivery status.");
                }

                $stmt = $conn->prepare("
                    SELECT
                        d.id,
                        d.delivery_status,
                        o.service_type,
                        o.order_status,
                        o.payment_status
                    FROM deliveries d
                    INNER JOIN orders o ON o.id = d.order_id
                    WHERE d.order_id = ?
                    FOR UPDATE
                ");

                $stmt->execute([$orderId]);
                $delivery = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$delivery || $delivery['service_type'] !== 'delivery') {
                    throw new Exception("Delivery record not found.");
                }

                if (in_array($delivery['delivery_status'], ['delivered', 'cancelled'], true)) {
                    throw new Exception("This delivery has already been closed.");
                }

                if ($delivery['order_status'] === 'cancelled' && $newStatus !== 'cancelled') {
                    throw new Exception("Cancelled orders cannot be delivered.");
                }

                if (in_array($newStatus, ['picked_up', 'on_the_way', 'delivered'], true)) {

                    $stmt = $conn->prepare("
                        SELECT COUNT(*)
                        FROM payments
                        WHERE order_id = ?
                        AND payment_status = 'verified'
                    ");

                    $stmt->execute([$orderId]);

                    if ((int)$stmt->fetchColumn() < 1) {

                        if ($newStatus === 'delivered') {
                            throw new Exception(
                                "Payment must be verified before completing delivery."
                            );
                        }

                        throw new Exception(
                            "Payment must be verified before dispatching this order."
                        );

                    }

                }

                if ($newStatus === 'cancelled') {

                    $stmt = $conn->prepare("
                        UPDATE deliveries
                        SET delivery_status = 'cancelled'
                        WHERE order_id = ?
                    ");

                    $stmt->execute([$orderId]);

                    $stmt = $conn->prepare("
                        UPDATE orders
                        SET order_status = 'cancelled'
                        WHERE id = ?
                    ");

                    $stmt->execute([$orderId]);

                } else {

                    $stmt = $conn->prepare("
                        UPDATE deliveries
                        SET delivery_status = ?,
                            started_at = CASE
                                WHEN ? IN ('picked_up', 'on_the_way')
                                THEN COALESCE(started_at, NOW())
                                ELSE started_at
                            END,
                            delivered_at = CASE
                                WHEN ? = 'delivered'
                                THEN NOW()
                                ELSE delivered_at
                            END
                        WHERE order_id = ?
                    ");

                    $stmt->execute([
                        $newStatus,
                        $newStatus,
                        $newStatus,
                        $orderId
                    ]);

                    // Synchronize order status.
                    $orderStatus = match ($newStatus) {
                        'accepted' => 'confirmed',
                        'picked_up', 'on_the_way' => 'out_for_delivery',
                        'delivered' => 'delivered',
                        default => 'ready'
                    };

                    $stmt = $conn->prepare("
                        UPDATE orders
                        SET order_status = ?
                        WHERE id = ?
                    ");

                    $stmt->execute([
                        $orderStatus,
                        $orderId
                    ]);

                }

                $message = "Delivery status successfully updated.";

            } else {

                throw new Exception("Unknown action.");

            }

            $conn->commit();

        } catch (Throwable $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            error_log("Delivery management error: " . $e->getMessage());

            $error = $e->getMessage();

        }

    }

}

/* =========================
   STATISTICS AND DATA
========================= */

$deliveries = [];
$personnel = [];

$totalDeliveries = 0;
$pendingDeliveries = 0;
$onTheWay = 0;
$completedDeliveries = 0;

try {

    $totalDeliveries = $conn->query("
        SELECT COUNT(*)
        FROM orders
        WHERE service_type = 'delivery'
        AND order_status != 'cancelled'
    ")->fetchColumn();

    $pendingDeliveries = $conn->query("
        SELECT COUNT(*)
        FROM orders o
        LEFT JOIN deliveries d ON d.order_id = o.id
        WHERE o.service_type = 'delivery'
        AND o.order_status != 'cancelled'
        AND (
            d.id IS NULL
            OR d.delivery_status IN ('pending', 'assigned')
        )
    ")->fetchColumn();

    $onTheWay = $conn->query("
        SELECT COUNT(*)
        FROM deliveries
        WHERE delivery_status IN ('picked_up', 'on_the_way')
    ")->fetchColumn();

    $completedDeliveries = $conn->query("
        SELECT COUNT(*)
        FROM deliveries
        WHERE delivery_status = 'delivered'
    ")->fetchColumn();


    /* =========================
       DELIVERY PERSONNEL
       AVAILABILITY
    ========================= */

    $stmt = $conn->query("
        SELECT
            dp.id,
            dp.fullname,
            dp.phone,
            dp.status,

            (
                SELECT COUNT(*)
                FROM deliveries d
                WHERE d.delivery_person_id = dp.id
                AND d.delivery_status IN (
                    'assigned',
                    'accepted',
                    'picked_up',
                    'on_the_way'
                )
            ) AS active_deliveries

        FROM delivery_personnel dp

        WHERE dp.status = 'active'

        ORDER BY dp.fullname ASC
    ");

    $personnel = $stmt->fetchAll(PDO::FETCH_ASSOC);


    /* =========================
       DELIVERY ORDERS
    ========================= */

    $stmt = $conn->query("
        SELECT
            o.id AS order_id,
            o.order_number,
            o.customer_name,
            o.customer_phone,
            o.delivery_address,
            o.total_amount,
            o.payment_status,
            o.order_status,
            o.created_at,

            d.id AS delivery_id,
            d.delivery_person_id,
            d.delivery_method,
            d.delivery_status,

            dp.fullname AS delivery_person_name,
            dp.phone AS delivery_person_phone

        FROM orders o

        LEFT JOIN deliveries d
            ON d.order_id = o.id

        LEFT JOIN delivery_personnel dp
            ON dp.id = d.delivery_person_id

        WHERE o.service_type = 'delivery'
        AND o.order_status != 'cancelled'

        ORDER BY o.created_at DESC
    ");

    $deliveries = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log("Delivery loading error: " . $e->getMessage());

    $error = "Unable to load delivery information.";

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Delivery Management | Trice Kitchen</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #10141f;
    color: white;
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

/* MAIN */

.main {
    flex: 1;
    min-width: 0;
    padding: 30px;
}

.topbar {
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

/* ALERTS */

.alert {
    padding: 14px;
    border-radius: 7px;
    margin-bottom: 20px;
    font-size: 14px;
}

.success {
    background: #16452e;
    color: #8af0b5;
}

.error {
    background: #54252b;
    color: #ffb5bb;
}

/* STATS */

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    background: #171e2b;
    border: 1px solid #273246;
    padding: 22px;
    border-radius: 12px;
}

.stat-card p {
    color: #9ba7b9;
    font-size: 13px;
    margin-bottom: 12px;
}

.stat-card h2 {
    font-size: 27px;
    color: #ff9d24;
}

/* CONTENT */

.content-card {
    background: #171e2b;
    border: 1px solid #273246;
    padding: 22px;
    border-radius: 12px;
    margin-bottom: 25px;
}

.section-title {
    font-size: 19px;
    margin-bottom: 20px;
}

/* TABLE */

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 1050px;
    border-collapse: collapse;
}

th {
    text-align: left;
    color: #9ba7b9;
    font-size: 12px;
    padding: 14px 12px;
    border-bottom: 1px solid #344158;
}

td {
    padding: 15px 12px;
    border-bottom: 1px solid #273246;
    font-size: 13px;
    vertical-align: top;
}

tr:hover td {
    background: #1d2738;
}

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    white-space: nowrap;
}

.pending {
    background: #59431a;
    color: #ffd477;
}

.assigned {
    background: #263c58;
    color: #9bcaff;
}

.accepted {
    background: #31416a;
    color: #b9c8ff;
}

.picked_up,
.on_the_way {
    background: #593c20;
    color: #ffbd79;
}

.delivered,
.available {
    background: #16452e;
    color: #76e3a5;
}

.cancelled {
    background: #54252b;
    color: #ff9da6;
}

.busy {
    background: #593c20;
    color: #ffbd79;
}

/* ASSIGNMENT FORM */

.assignment-form {
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 155px;
}

.assignment-form select {
    background: #101827;
    border: 1px solid #344158;
    padding: 9px;
    border-radius: 6px;
    color: white;
    width: 100%;
}

.assignment-form select:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.assignment-form button {
    background: #ff8c00;
    color: white;
    border: none;
    padding: 9px;
    border-radius: 6px;
    cursor: pointer;
    font-weight: bold;
}

.assignment-form button:hover {
    background: #e67e00;
}

/* STATUS FORM */

.status-form {
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 140px;
}

.status-form select {
    background: #101827;
    border: 1px solid #344158;
    padding: 9px;
    border-radius: 6px;
    color: white;
}

.status-form button {
    background: #16834b;
    color: white;
    border: none;
    padding: 9px;
    border-radius: 6px;
    cursor: pointer;
}

.small {
    color: #8994a6;
    font-size: 12px;
    line-height: 1.6;
}

.empty {
    text-align: center;
    padding: 35px;
    color: #8994a6;
}

@media(max-width: 1100px) {

    .stats {
        grid-template-columns: repeat(2, 1fr);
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
        padding: 10px;
        margin-right: 4px;
    }

    .main {
        padding: 18px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .topbar h1 {
        font-size: 23px;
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
        <a href="customers.php">Customers</a>
        <a href="payments.php">Payments</a>
        <a href="delivery.php" class="active">Delivery</a>
        <a href="reports.php">Reports</a>
        <a href="settings.php">Settings</a>
        <a href="logout.php">Logout</a>

    </aside>


    <!-- MAIN CONTENT -->

    <main class="main">

        <div class="topbar">

            <h1>Delivery Management</h1>

            <p>
                Assign delivery personnel and monitor customer deliveries.
            </p>

        </div>


        <?php if ($message): ?>

            <div class="alert success">
                <?= htmlspecialchars($message) ?>
            </div>

        <?php endif; ?>


        <?php if ($error): ?>

            <div class="alert error">
                <?= htmlspecialchars($error) ?>
            </div>

        <?php endif; ?>


        <!-- STATISTICS -->

        <div class="stats">

            <div class="stat-card">
                <p>Total Delivery Orders</p>
                <h2><?= number_format((int)$totalDeliveries) ?></h2>
            </div>

            <div class="stat-card">
                <p>Pending Assignments</p>
                <h2><?= number_format((int)$pendingDeliveries) ?></h2>
            </div>

            <div class="stat-card">
                <p>On The Way</p>
                <h2><?= number_format((int)$onTheWay) ?></h2>
            </div>

            <div class="stat-card">
                <p>Completed Deliveries</p>
                <h2><?= number_format((int)$completedDeliveries) ?></h2>
            </div>

        </div>


        <!-- DELIVERY PERSONNEL -->

        <div class="content-card">

            <h2 class="section-title">Delivery Personnel Availability</h2>

            <?php if (empty($personnel)): ?>

                <p class="small">
                    No active delivery personnel found.
                    You can still assign deliveries to the admin.
                </p>

            <?php else: ?>

                <div class="table-wrapper">

                    <table style="min-width: 650px;">

                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Phone Number</th>
                                <th>Availability</th>
                                <th>Active Deliveries</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($personnel as $person): ?>

                            <?php
                            $isBusy = (int)$person['active_deliveries'] > 0;
                            ?>

                            <tr>

                                <td>
                                    <?= htmlspecialchars($person['fullname']) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($person['phone']) ?>
                                </td>

                                <td>

                                    <?php if ($isBusy): ?>

                                        <span class="status busy">
                                            Busy
                                        </span>

                                    <?php else: ?>

                                        <span class="status available">
                                            Available
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>
                                    <?= (int)$person['active_deliveries'] ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </div>


        <!-- DELIVERY ORDERS -->

        <div class="content-card">

            <h2 class="section-title">Delivery Orders</h2>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>Order Number</th>
                            <th>Customer</th>
                            <th>Delivery Address</th>
                            <th>Total</th>
                            <th>Payment</th>
                            <th>Assigned To</th>
                            <th>Delivery Status</th>
                            <th>Assign Delivery</th>
                            <th>Update Status</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if (empty($deliveries)): ?>

                        <tr>
                            <td colspan="9" class="empty">
                                No delivery orders found.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($deliveries as $delivery): ?>

                            <?php
                            $currentStatus = $delivery['delivery_status'] ?: 'pending';

                            $assignmentLocked = in_array(
                                $currentStatus,
                                ['accepted', 'picked_up', 'on_the_way', 'delivered', 'cancelled'],
                                true
                            );
                            ?>

                            <tr>

                                <td>
                                    <?= htmlspecialchars($delivery['order_number']) ?>
                                </td>

                                <td>

                                    <strong>
                                        <?= htmlspecialchars($delivery['customer_name']) ?>
                                    </strong>

                                    <br>

                                    <span class="small">
                                        <?= htmlspecialchars($delivery['customer_phone']) ?>
                                    </span>

                                </td>

                                <td>
                                    <?= htmlspecialchars($delivery['delivery_address'] ?: 'Not provided') ?>
                                </td>

                                <td>
                                    TSHS <?= number_format((float)$delivery['total_amount'], 0) ?>
                                </td>

                                <td>

                                    <span class="status <?= $delivery['payment_status'] === 'paid' ? 'delivered' : 'pending' ?>">
                                        <?= htmlspecialchars(ucfirst($delivery['payment_status'])) ?>
                                    </span>

                                </td>

                                <td>

                                    <?php if ($delivery['delivery_method'] === 'admin'): ?>

                                        Admin

                                    <?php elseif ($delivery['delivery_person_name']): ?>

                                        <?= htmlspecialchars($delivery['delivery_person_name']) ?>

                                        <br>

                                        <span class="small">
                                            <?= htmlspecialchars($delivery['delivery_person_phone']) ?>
                                        </span>

                                    <?php else: ?>

                                        <span class="small">Not assigned</span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <span class="status <?= htmlspecialchars($currentStatus) ?>">
                                        <?= htmlspecialchars(ucwords(str_replace('_', ' ', $currentStatus))) ?>
                                    </span>

                                </td>

                                <td>

                                    <?php if (!$assignmentLocked): ?>

                                        <form method="POST" class="assignment-form">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($csrfToken) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="order_id"
                                                value="<?= (int)$delivery['order_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="assign"
                                            >

                                            <select
                                                name="delivery_method"
                                                class="delivery-method"
                                                required
                                            >

                                                <option value="delivery_person">
                                                    Delivery Person
                                                </option>

                                                <option value="admin">
                                                    Admin
                                                </option>

                                            </select>

                                            <select
                                                name="delivery_person_id"
                                                class="person-select"
                                            >

                                                <option value="">
                                                    Select Person
                                                </option>

                                                <?php foreach ($personnel as $person): ?>

                                                    <?php
                                                    $personIsBusy = (int)$person['active_deliveries'] > 0;

                                                    $isCurrentPerson = (
                                                        (int)$delivery['delivery_person_id'] === (int)$person['id']
                                                    );

                                                    $disableOption = $personIsBusy && !$isCurrentPerson;
                                                    ?>

                                                    <option
                                                        value="<?= (int)$person['id'] ?>"
                                                        <?= $isCurrentPerson ? 'selected' : '' ?>
                                                        <?= $disableOption ? 'disabled' : '' ?>
                                                    >

                                                        <?= htmlspecialchars($person['fullname']) ?>

                                                        <?php if ($personIsBusy): ?>
                                                            (Busy)
                                                        <?php else: ?>
                                                            (Available)
                                                        <?php endif; ?>

                                                    </option>

                                                <?php endforeach; ?>

                                            </select>

                                            <button type="submit">
                                                Assign
                                            </button>

                                        </form>

                                    <?php elseif (in_array($currentStatus, ['delivered', 'cancelled'], true)): ?>

                                        <span class="small">
                                            Closed
                                        </span>

                                    <?php else: ?>

                                        <span class="small">
                                            Assignment locked.<br>
                                            Delivery already accepted or started.
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <?php if ($delivery['delivery_id'] && !in_array($currentStatus, ['delivered', 'cancelled'], true)): ?>

                                        <form method="POST" class="status-form">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($csrfToken) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="order_id"
                                                value="<?= (int)$delivery['order_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="update_status"
                                            >

                                            <?php
                                            $nextStatuses = [
                                                'accepted' => 'Accepted',
                                                'picked_up' => 'Picked Up',
                                                'on_the_way' => 'On The Way',
                                                'delivered' => 'Delivered',
                                                'cancelled' => 'Cancelled'
                                            ];
                                            ?>

                                            <select name="delivery_status" required>

                                                <?php foreach ($nextStatuses as $value => $label): ?>

                                                    <option value="<?= $value ?>">
                                                        <?= $label ?>
                                                    </option>

                                                <?php endforeach; ?>

                                            </select>

                                            <button type="submit">
                                                Update
                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <span class="small">
                                            Assign delivery first.
                                        </span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </main>

</div>


<script>

/* =========================
   DELIVERY METHOD SELECTOR
========================= */

document.querySelectorAll('.assignment-form').forEach(form => {

    const methodSelect = form.querySelector('.delivery-method');
    const personSelect = form.querySelector('.person-select');

    function updatePersonSelect() {

        if (methodSelect.value === 'admin') {

            personSelect.disabled = true;
            personSelect.required = false;

        } else {

            personSelect.disabled = false;
            personSelect.required = true;

        }

    }

    methodSelect.addEventListener('change', updatePersonSelect);

    updatePersonSelect();

});

</script>

</body>
</html>
