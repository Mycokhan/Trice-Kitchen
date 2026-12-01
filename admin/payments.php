<?php
session_start();

require_once __DIR__ . "/../config.php";

/* =========================
   ADMIN AUTHENTICATION
========================= */

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

/* =========================
   HELPERS
========================= */

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function paymentStatusClass($status) {
    return match ($status) {
        'verified' => 'verified',
        'pending' => 'pending',
        'failed', 'rejected' => 'rejected',
        'refunded' => 'refunded',
        default => ''
    };
}

function paymentMethodName($method) {
    return match ($method) {
        'mpesa' => 'M-Pesa',
        'mixx' => 'Mixx by Yas',
        'airtel_money' => 'Airtel Money',
        'halopesa' => 'HaloPesa',
        'gateway' => 'Online Gateway',
        'cash' => 'Cash',
        default => ucfirst(str_replace('_', ' ', $method))
    };
}

/* =========================
   CSRF TOKEN
========================= */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$message = '';
$error = '';

/* =========================
   PROCESS PAYMENT
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($csrfToken, $token)
    ) {

        $error = "Invalid security token. Please refresh the page.";

    } else {

        $paymentId = filter_input(
            INPUT_POST,
            'payment_id',
            FILTER_VALIDATE_INT
        );

        $action = $_POST['action'] ?? '';

        if (
            !$paymentId ||
            !in_array($action, ['verify', 'reject'], true)
        ) {

            $error = "Invalid payment request.";

        } else {

            try {

                $conn->beginTransaction();

                /* Lock payment record */

                $stmt = $conn->prepare("
                    SELECT
                        id,
                        order_id,
                        payment_status,
                        payment_method,
                        transaction_reference
                    FROM payments
                    WHERE id = ?
                    FOR UPDATE
                ");

                $stmt->execute([$paymentId]);

                $payment = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$payment) {
                    throw new Exception("Payment record not found.");
                }

                if ($payment['payment_status'] !== 'pending') {
                    throw new Exception(
                        "This payment has already been processed."
                    );
                }

                /* =========================
                   VERIFY PAYMENT
                ========================= */

                if ($action === 'verify') {

                    /*
                     * Mobile money payments must have
                     * a Transaction ID before verification.
                     */

                    if (
                        $payment['payment_method'] !== 'cash' &&
                        empty($payment['transaction_reference'])
                    ) {

                        throw new Exception(
                            "This customer has not submitted a Transaction ID yet."
                        );
                    }

                    /*
                     * Admin must physically confirm
                     * cash receipt before verifying Cash.
                     */

                    $stmt = $conn->prepare("
                        UPDATE payments
                        SET
                            payment_status = 'verified',
                            paid_at = NOW()
                        WHERE id = ?
                          AND payment_status = 'pending'
                    ");

                    $stmt->execute([$paymentId]);

                    if ($stmt->rowCount() !== 1) {
                        throw new Exception(
                            "Payment could not be verified."
                        );
                    }

                    /* Update order payment status */

                    $stmt = $conn->prepare("
                        UPDATE orders
                        SET payment_status = 'paid'
                        WHERE id = ?
                    ");

                    $stmt->execute([$payment['order_id']]);

                    if ($payment['payment_method'] === 'cash') {

                        $message = "Cash receipt confirmed. Payment successfully marked as paid.";

                    } else {

                        $message = "Payment successfully verified. Order payment status updated to PAID.";
                    }

                }

                /* =========================
                   REJECT PAYMENT
                ========================= */

                elseif ($action === 'reject') {

                    $stmt = $conn->prepare("
                        UPDATE payments
                        SET payment_status = 'rejected'
                        WHERE id = ?
                          AND payment_status = 'pending'
                    ");

                    $stmt->execute([$paymentId]);

                    if ($stmt->rowCount() !== 1) {
                        throw new Exception(
                            "Payment could not be rejected."
                        );
                    }

                    $message = "Payment has been rejected.";
                }

                $conn->commit();

                /* Refresh CSRF token */

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                $csrfToken = $_SESSION['csrf_token'];

            } catch (Throwable $ex) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                error_log(
                    "Payment processing error: " . $ex->getMessage()
                );

                $error = $ex->getMessage();
            }
        }
    }
}

/* =========================
   SEARCH AND FILTERS
========================= */

$search = trim($_GET['search'] ?? '');

$statusFilter = $_GET['status'] ?? '';

$allowedStatuses = [
    'pending',
    'verified',
    'failed',
    'rejected',
    'refunded'
];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

/* =========================
   STATISTICS
========================= */

$totalPayments = 0;
$pendingPayments = 0;
$verifiedPayments = 0;
$totalRevenue = 0;

$payments = [];

try {

    $totalPayments = (int)$conn->query("
        SELECT COUNT(*)
        FROM payments
    ")->fetchColumn();

    $pendingPayments = (int)$conn->query("
        SELECT COUNT(*)
        FROM payments
        WHERE payment_status = 'pending'
    ")->fetchColumn();

    $verifiedPayments = (int)$conn->query("
        SELECT COUNT(*)
        FROM payments
        WHERE payment_status = 'verified'
    ")->fetchColumn();

    $totalRevenue = (float)$conn->query("
        SELECT COALESCE(SUM(amount), 0)
        FROM payments
        WHERE payment_status = 'verified'
    ")->fetchColumn();

    /* =========================
       LOAD PAYMENTS
    ========================= */

    $sql = "
        SELECT
            p.*,
            o.order_number,
            o.customer_name,
            o.customer_phone,
            o.order_status,
            o.payment_status AS order_payment_status

        FROM payments p

        INNER JOIN orders o
            ON o.id = p.order_id

        WHERE 1=1
    ";

    $params = [];

    if ($search !== '') {

        $sql .= "
            AND (
                o.order_number LIKE ?
                OR o.customer_name LIKE ?
                OR o.customer_phone LIKE ?
                OR p.transaction_reference LIKE ?
            )
        ";

        $term = "%" . $search . "%";

        array_push(
            $params,
            $term,
            $term,
            $term,
            $term
        );
    }

    if ($statusFilter !== '') {

        $sql .= " AND p.payment_status = ? ";

        $params[] = $statusFilter;
    }

    $sql .= " ORDER BY p.created_at DESC";

    $stmt = $conn->prepare($sql);

    $stmt->execute($params);

    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {

    error_log(
        "Payments page error: " . $ex->getMessage()
    );

    $error = "Unable to load payment information. Check the PHP error log.";
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Payments | Trice Kitchen Admin</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #10141f;
    color: #fff;
}

.main {
    margin-left: 260px;
    padding: 30px;
    min-width: 0;
}

.menu-toggle {
    display: none;
    background: #ff9f1c;
    color: #101827;
    border: 0;
    padding: 10px 15px;
    border-radius: 7px;
    font-weight: bold;
    margin-bottom: 18px;
    cursor: pointer;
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

/* STATISTICS */

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card,
.content-card {
    background: #171e2b;
    border: 1px solid #273246;
    border-radius: 12px;
    padding: 22px;
}

.stat-card p {
    color: #9ba7b9;
    font-size: 13px;
    margin-bottom: 12px;
}

.stat-card h2 {
    font-size: 24px;
    color: #ff9d24;
    overflow-wrap: anywhere;
}

.section-title {
    font-size: 19px;
    margin-bottom: 20px;
}

/* ALERTS */

.alert {
    padding: 14px;
    border-radius: 7px;
    margin-bottom: 20px;
    font-size: 14px;
    line-height: 1.6;
}

.success {
    background: #16452e;
    color: #8af0b5;
}

.error {
    background: #54252b;
    color: #ffb5bb;
}

/* FILTERS */

.filters {
    display: flex;
    gap: 10px;
    margin-bottom: 22px;
}

.filters input,
.filters select {
    padding: 12px;
    border: 1px solid #344158;
    border-radius: 7px;
    background: #101827;
    color: #fff;
    min-width: 0;
}

.filters input {
    flex: 1;
}

.filters button {
    background: #ff8c00;
    border: 0;
    color: #fff;
    padding: 12px 20px;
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
    min-width: 1100px;
}

th {
    text-align: left;
    color: #9ba7b9;
    font-size: 12px;
    padding: 14px 12px;
    border-bottom: 1px solid #344158;
    white-space: nowrap;
}

td {
    padding: 15px 12px;
    border-bottom: 1px solid #273246;
    font-size: 13px;
    vertical-align: middle;
}

/* STATUS */

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    white-space: nowrap;
}

.verified {
    background: #16452e;
    color: #76e3a5;
}

.pending {
    background: #59431a;
    color: #ffd477;
}

.rejected {
    background: #54252b;
    color: #ff9da6;
}

.refunded {
    background: #263c58;
    color: #9bcaff;
}

/* TRANSACTION REFERENCE */

.reference-box {
    display: inline-block;
    background: #25344a;
    border: 1px solid #405574;
    color: #9bcaff;
    padding: 8px 10px;
    border-radius: 6px;
    font-weight: bold;
    letter-spacing: .5px;
    max-width: 190px;
    overflow-wrap: anywhere;
}

.no-reference {
    color: #8994a6;
    font-style: italic;
}

/* ACTION BUTTONS */

.action-form {
    display: flex;
    gap: 6px;
}

.action-form button {
    border: 0;
    padding: 8px 10px;
    border-radius: 5px;
    cursor: pointer;
    font-size: 11px;
    font-weight: bold;
}

.verify-btn {
    background: #16834b;
    color: #fff;
}

.reject-btn {
    background: #b52c3b;
    color: #fff;
}

.verify-btn:hover {
    background: #0f693b;
}

.reject-btn:hover {
    background: #8e1f2d;
}

.empty {
    text-align: center;
    padding: 35px;
    color: #8994a6;
}

.muted {
    color: #8994a6;
}

@media(max-width: 1100px) {

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

}

@media(max-width: 750px) {

    .main {
        margin-left: 0;
        padding: 18px;
    }

    .menu-toggle {
        display: inline-block;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .filters {
        flex-direction: column;
    }

}

</style>

</head>

<body>

<?php require_once __DIR__ . "/sidebar.php"; ?>

<main class="main">

    <button
        class="menu-toggle"
        type="button"
        onclick="toggleAdminSidebar()"
    >
        ☰ Menu
    </button>

    <div class="topbar">

        <h1>Payments Management</h1>

        <p>
            Monitor, verify and manage customer payments.
        </p>

    </div>

    <?php if ($message): ?>

        <div class="alert success">
            <?= e($message) ?>
        </div>

    <?php endif; ?>

    <?php if ($error): ?>

        <div class="alert error">
            <?= e($error) ?>
        </div>

    <?php endif; ?>

    <!-- STATISTICS -->

    <div class="stats">

        <div class="stat-card">

            <p>Total Payment Records</p>

            <h2>
                <?= number_format($totalPayments) ?>
            </h2>

        </div>

        <div class="stat-card">

            <p>Pending Payments</p>

            <h2>
                <?= number_format($pendingPayments) ?>
            </h2>

        </div>

        <div class="stat-card">

            <p>Verified Payments</p>

            <h2>
                <?= number_format($verifiedPayments) ?>
            </h2>

        </div>

        <div class="stat-card">

            <p>Confirmed Revenue</p>

            <h2>
                TSHS <?= number_format($totalRevenue, 0) ?>
            </h2>

        </div>

    </div>

    <!-- ALL PAYMENTS -->

    <div class="content-card">

        <h2 class="section-title">
            All Payments
        </h2>

        <!-- SEARCH AND FILTER -->

        <form method="GET" class="filters">

            <input
                type="text"
                name="search"
                placeholder="Search order, customer, phone or reference..."
                value="<?= e($search) ?>"
            >

            <select name="status">

                <option value="">
                    All Payment Statuses
                </option>

                <?php foreach ($allowedStatuses as $status): ?>

                    <option
                        value="<?= e($status) ?>"
                        <?= $statusFilter === $status ? 'selected' : '' ?>
                    >
                        <?= e(ucfirst($status)) ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <button type="submit">
                Filter
            </button>

        </form>

        <!-- PAYMENTS TABLE -->

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>

                        <th>Order Number</th>
                        <th>Customer</th>
                        <th>Phone</th>
                        <th>Payment Method</th>
                        <th>Amount</th>
                        <th>Transaction ID</th>
                        <th>Payment Status</th>
                        <th>Proof</th>
                        <th>Date</th>
                        <th>Action</th>

                    </tr>

                </thead>

                <tbody>

                    <?php if (!$payments): ?>

                        <tr>

                            <td colspan="10" class="empty">
                                No payment records found.
                            </td>

                        </tr>

                    <?php else: ?>

                        <?php foreach ($payments as $p): ?>

                            <tr>

                                <td>
                                    <?= e($p['order_number']) ?>
                                </td>

                                <td>
                                    <?= e($p['customer_name']) ?>
                                </td>

                                <td>
                                    <?= e($p['customer_phone']) ?>
                                </td>

                                <td>
                                    <?= e(paymentMethodName($p['payment_method'])) ?>
                                </td>

                                <td>
                                    TSHS <?= number_format((float)$p['amount'], 0) ?>
                                </td>

                                <!-- TRANSACTION ID -->

                                <td>

                                    <?php if (!empty($p['transaction_reference'])): ?>

                                        <span class="reference-box">
                                            <?= e($p['transaction_reference']) ?>
                                        </span>

                                    <?php else: ?>

                                        <span class="no-reference">
                                            Not submitted
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <!-- PAYMENT STATUS -->

                                <td>

                                    <span class="status <?= e(paymentStatusClass($p['payment_status'])) ?>">

                                        <?= e(ucfirst($p['payment_status'])) ?>

                                    </span>

                                </td>

                                <!-- PAYMENT PROOF -->

                                <td>

                                    <?php if (!empty($p['payment_proof'])): ?>

                                        <?= e(basename($p['payment_proof'])) ?>

                                    <?php else: ?>

                                        <span class="muted">
                                            No proof
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <!-- DATE -->

                                <td>

                                    <?= e(date(
                                        'd M Y H:i',
                                        strtotime($p['created_at'])
                                    )) ?>

                                </td>

                                <!-- ACTIONS -->

                                <td>

                                    <?php if ($p['payment_status'] === 'pending'): ?>

                                        <form
                                            method="POST"
                                            class="action-form"
                                            onsubmit="return confirmPaymentAction(this)"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($csrfToken) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="payment_id"
                                                value="<?= (int)$p['id'] ?>"
                                            >

                                            <button
                                                class="verify-btn"
                                                type="submit"
                                                name="action"
                                                value="verify"
                                            >
                                                Verify
                                            </button>

                                            <button
                                                class="reject-btn"
                                                type="submit"
                                                name="action"
                                                value="reject"
                                            >
                                                Reject
                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <span class="muted">
                                            Processed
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

<script>

function confirmPaymentAction(form) {

    const action = form.querySelector(
        'button[type="submit"]:focus'
    );

    const value = action ? action.value : '';

    if (value === 'verify') {

        return confirm(
            'Have you confirmed that this payment has actually been received?'
        );

    }

    if (value === 'reject') {

        return confirm(
            'Are you sure you want to reject this payment?'
        );

    }

    return true;
}

</script>

</body>
</html>