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

/* =========================
   HANDLE FORM ACTIONS
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrfToken, $submittedToken)) {

        $error = "Invalid security token. Please refresh the page.";

    } else {

        $action = $_POST['action'] ?? '';

        try {

            /* =========================
               ADD DELIVERY PERSONNEL
            ========================= */

            if ($action === 'add') {

                $fullname = trim($_POST['fullname'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                $username = trim($_POST['username'] ?? '');
                $password = $_POST['password'] ?? '';

                if (
                    $fullname === '' ||
                    $phone === '' ||
                    $username === '' ||
                    $password === ''
                ) {
                    throw new Exception("Please fill in all fields.");
                }

                if (strlen($fullname) < 3) {
                    throw new Exception("Full name must contain at least 3 characters.");
                }

                if (!preg_match('/^[a-zA-Z0-9_.-]{3,30}$/', $username)) {
                    throw new Exception(
                        "Username must be 3-30 characters and may contain letters, numbers, dots, underscores or hyphens."
                    );
                }

                if (strlen($password) < 8) {
                    throw new Exception("Password must contain at least 8 characters.");
                }

                if (!preg_match('/^[0-9+\-\s]{7,20}$/', $phone)) {
                    throw new Exception("Please enter a valid phone number.");
                }

                // Check duplicate username or phone.
                $stmt = $conn->prepare("
                    SELECT id
                    FROM delivery_personnel
                    WHERE username = ? OR phone = ?
                    LIMIT 1
                ");

                $stmt->execute([$username, $phone]);

                if ($stmt->fetch()) {
                    throw new Exception(
                        "Username or phone number already exists."
                    );
                }

                // Securely hash the password.
                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                // Create delivery personnel account.
                $stmt = $conn->prepare("
                    INSERT INTO delivery_personnel (
                        fullname,
                        phone,
                        username,
                        password,
                        status
                    )
                    VALUES (?, ?, ?, ?, 'active')
                ");

                $stmt->execute([
                    $fullname,
                    $phone,
                    $username,
                    $hashedPassword
                ]);

                $_SESSION['personnel_message'] =
                    "Delivery personnel successfully registered.";

                header("Location: delivery_personnel.php");
                exit;
            }

            /* =========================
               CHANGE PERSONNEL STATUS
            ========================= */

            elseif ($action === 'toggle_status') {

                $personId = filter_input(
                    INPUT_POST,
                    'person_id',
                    FILTER_VALIDATE_INT
                );

                if (!$personId) {
                    throw new Exception("Invalid delivery personnel selected.");
                }

                $stmt = $conn->prepare("
                    SELECT id, status
                    FROM delivery_personnel
                    WHERE id = ?
                ");

                $stmt->execute([$personId]);

                $person = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$person) {
                    throw new Exception("Delivery personnel not found.");
                }

                $newStatus = (
                    $person['status'] === 'active'
                ) ? 'inactive' : 'active';

                // Do not deactivate a driver with an active delivery.
                if ($newStatus === 'inactive') {

                    $stmt = $conn->prepare("
                        SELECT COUNT(*)
                        FROM deliveries
                        WHERE delivery_person_id = ?
                        AND delivery_status IN (
                            'assigned',
                            'accepted',
                            'picked_up',
                            'on_the_way'
                        )
                    ");

                    $stmt->execute([$personId]);

                    if ((int)$stmt->fetchColumn() > 0) {
                        throw new Exception(
                            "This driver has an active delivery. Complete or close the delivery before deactivating."
                        );
                    }
                }

                $stmt = $conn->prepare("
                    UPDATE delivery_personnel
                    SET status = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $newStatus,
                    $personId
                ]);

                $_SESSION['personnel_message'] =
                    "Delivery personnel status successfully updated.";

                header("Location: delivery_personnel.php");
                exit;
            }

            else {
                throw new Exception("Invalid action.");
            }

        } catch (PDOException $e) {

            error_log("Delivery personnel database error: " . $e->getMessage());

            if ($e->getCode() === '23000') {
                $error = "Username or phone number already exists.";
            } else {
                $error = "A database error occurred. Please try again.";
            }

        } catch (Throwable $e) {

            $error = $e->getMessage();

        }
    }
}

/* =========================
   SESSION MESSAGES
========================= */

if (!empty($_SESSION['personnel_message'])) {
    $message = $_SESSION['personnel_message'];
    unset($_SESSION['personnel_message']);
}

/* =========================
   FETCH STATISTICS
========================= */

$totalPersonnel = 0;
$activePersonnel = 0;
$inactivePersonnel = 0;
$busyPersonnel = 0;

$personnel = [];

try {

    $totalPersonnel = (int)$conn->query("
        SELECT COUNT(*)
        FROM delivery_personnel
    ")->fetchColumn();

    $activePersonnel = (int)$conn->query("
        SELECT COUNT(*)
        FROM delivery_personnel
        WHERE status = 'active'
    ")->fetchColumn();

    $inactivePersonnel = (int)$conn->query("
        SELECT COUNT(*)
        FROM delivery_personnel
        WHERE status = 'inactive'
    ")->fetchColumn();

    $busyPersonnel = (int)$conn->query("
        SELECT COUNT(DISTINCT delivery_person_id)
        FROM deliveries
        WHERE delivery_person_id IS NOT NULL
        AND delivery_status IN (
            'assigned',
            'accepted',
            'picked_up',
            'on_the_way'
        )
    ")->fetchColumn();

    /* =========================
       FETCH PERSONNEL LIST
    ========================= */

    $stmt = $conn->query("
        SELECT
            dp.id,
            dp.fullname,
            dp.phone,
            dp.username,
            dp.status,
            dp.created_at,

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

        ORDER BY dp.created_at DESC
    ");

    $personnel = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log("Personnel loading error: " . $e->getMessage());

    $error = "Unable to load delivery personnel information.";
}

function personnel_e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Delivery Personnel | Trice Kitchen</title>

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

.sidebar a.logout {
    color: #ff7777;
    margin-top: 20px;
}

/* MAIN CONTENT */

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

/* STATISTICS */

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

/* CONTENT CARD */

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

/* FORM */

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.form-group label {
    color: #c2ccda;
    font-size: 13px;
}

.form-group input {
    background: #101827;
    border: 1px solid #344158;
    padding: 13px;
    border-radius: 7px;
    color: white;
    outline: none;
    width: 100%;
}

.form-group input:focus {
    border-color: #ff9f1c;
}

.form-help {
    color: #8994a6;
    font-size: 11px;
}

.full-width {
    grid-column: 1 / -1;
}

.add-btn {
    background: #ff8c00;
    color: white;
    border: none;
    padding: 13px 20px;
    border-radius: 7px;
    cursor: pointer;
    font-weight: bold;
    font-size: 14px;
}

.add-btn:hover {
    background: #e67e00;
}

/* TABLE */

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 850px;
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
    vertical-align: middle;
}

tr:hover td {
    background: #1d2738;
}

/* STATUS */

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
}

.active-status {
    background: #16452e;
    color: #76e3a5;
}

.inactive-status {
    background: #54252b;
    color: #ff9da6;
}

.busy {
    background: #593c20;
    color: #ffbd79;
}

/* BUTTONS */

.action-btn {
    border: none;
    padding: 8px 12px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 12px;
    font-weight: bold;
}

.deactivate-btn {
    background: #54252b;
    color: #ffb5bb;
}

.activate-btn {
    background: #16452e;
    color: #8af0b5;
}

.action-btn:hover {
    opacity: .8;
}

.small {
    color: #8994a6;
    font-size: 12px;
}

.empty {
    text-align: center;
    padding: 35px;
    color: #8994a6;
}

/* RESPONSIVE */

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

    .form-grid {
        grid-template-columns: 1fr;
    }

    .full-width {
        grid-column: auto;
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
        <a href="delivery.php">Delivery</a>
        <a href="delivery_personnel.php" class="active">Delivery Personnel</a>
        <a href="reports.php">Reports</a>
        <a href="settings.php">Settings</a>
        <a href="logout.php" class="logout">Logout</a>

    </aside>


    <!-- MAIN CONTENT -->

    <main class="main">

        <div class="topbar">

            <h1>Delivery Personnel</h1>

            <p>
                Register and manage Trice Kitchen delivery personnel.
            </p>

        </div>


        <?php if ($message): ?>

            <div class="alert success">
                <?= personnel_e($message) ?>
            </div>

        <?php endif; ?>


        <?php if ($error): ?>

            <div class="alert error">
                <?= personnel_e($error) ?>
            </div>

        <?php endif; ?>


        <!-- STATISTICS -->

        <div class="stats">

            <div class="stat-card">
                <p>Total Personnel</p>
                <h2><?= number_format($totalPersonnel) ?></h2>
            </div>

            <div class="stat-card">
                <p>Active Personnel</p>
                <h2><?= number_format($activePersonnel) ?></h2>
            </div>

            <div class="stat-card">
                <p>Inactive Personnel</p>
                <h2><?= number_format($inactivePersonnel) ?></h2>
            </div>

            <div class="stat-card">
                <p>Busy Personnel</p>
                <h2><?= number_format($busyPersonnel) ?></h2>
            </div>

        </div>


        <!-- ADD PERSONNEL FORM -->

        <div class="content-card">

            <h2 class="section-title">Register New Delivery Person</h2>

            <form method="POST">

                <input type="hidden" name="csrf_token"
                       value="<?= personnel_e($csrfToken) ?>">

                <input type="hidden" name="action" value="add">

                <div class="form-grid">

                    <div class="form-group">

                        <label>Full Name</label>

                        <input
                            type="text"
                            name="fullname"
                            placeholder="Enter full name"
                            minlength="3"
                            maxlength="150"
                            required
                        >

                    </div>


                    <div class="form-group">

                        <label>Phone Number</label>

                        <input
                            type="tel"
                            name="phone"
                            placeholder="e.g. 07XXXXXXXX"
                            maxlength="20"
                            required
                        >

                    </div>


                    <div class="form-group">

                        <label>Username</label>

                        <input
                            type="text"
                            name="username"
                            placeholder="Create username"
                            minlength="3"
                            maxlength="30"
                            pattern="[a-zA-Z0-9_.-]+"
                            required
                        >

                        <span class="form-help">
                            Username will be used when logging into the delivery dashboard.
                        </span>

                    </div>


                    <div class="form-group">

                        <label>Password</label>

                        <input
                            type="password"
                            name="password"
                            placeholder="Create password"
                            minlength="8"
                            required
                        >

                        <span class="form-help">
                            Password must contain at least 8 characters.
                        </span>

                    </div>


                    <div class="form-group full-width">

                        <button type="submit" class="add-btn">
                            + Register Delivery Person
                        </button>

                    </div>

                </div>

            </form>

        </div>


        <!-- PERSONNEL LIST -->

        <div class="content-card">

            <h2 class="section-title">Registered Delivery Personnel</h2>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>#</th>
                            <th>Full Name</th>
                            <th>Phone Number</th>
                            <th>Username</th>
                            <th>Availability</th>
                            <th>Status</th>
                            <th>Date Registered</th>
                            <th>Action</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if (empty($personnel)): ?>

                        <tr>
                            <td colspan="8" class="empty">
                                No delivery personnel registered yet.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($personnel as $index => $person): ?>

                            <tr>

                                <td><?= $index + 1 ?></td>

                                <td>
                                    <strong>
                                        <?= personnel_e($person['fullname']) ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= personnel_e($person['phone']) ?>
                                </td>

                                <td>
                                    <?= personnel_e($person['username']) ?>
                                </td>

                                <td>

                                    <?php if ((int)$person['active_deliveries'] > 0): ?>

                                        <span class="status busy">
                                            Busy
                                        </span>

                                    <?php else: ?>

                                        <span class="status active-status">
                                            Available
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <?php if ($person['status'] === 'active'): ?>

                                        <span class="status active-status">
                                            Active
                                        </span>

                                    <?php else: ?>

                                        <span class="status inactive-status">
                                            Inactive
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>
                                    <?= date(
                                        'd M Y',
                                        strtotime($person['created_at'])
                                    ) ?>
                                </td>

                                <td>

                                    <form method="POST"
                                          onsubmit="return confirm('Are you sure you want to change this personnel status?');">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= personnel_e($csrfToken) ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="toggle_status">

                                        <input type="hidden"
                                               name="person_id"
                                               value="<?= (int)$person['id'] ?>">

                                        <?php if ($person['status'] === 'active'): ?>

                                            <button type="submit"
                                                    class="action-btn deactivate-btn">
                                                Deactivate
                                            </button>

                                        <?php else: ?>

                                            <button type="submit"
                                                    class="action-btn activate-btn">
                                                Activate
                                            </button>

                                        <?php endif; ?>

                                    </form>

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

</body>
</html>