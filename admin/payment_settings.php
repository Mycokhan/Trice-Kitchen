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
   SECURITY
========================= */

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$message = "";
$error = "";

/* =========================
   PAYMENT METHODS
========================= */

$paymentMethods = [
    'mpesa' => [
        'name' => 'M-Pesa',
        'number_key' => 'mpesa_lipa_number',
        'account_key' => 'mpesa_account_name',
        'color' => '#e60000'
    ],

    'mixx' => [
        'name' => 'Mixx by Yas',
        'number_key' => 'mixx_lipa_number',
        'account_key' => 'mixx_account_name',
        'color' => '#7b2cbf'
    ],

    'airtel_money' => [
        'name' => 'Airtel Money',
        'number_key' => 'airtel_lipa_number',
        'account_key' => 'airtel_account_name',
        'color' => '#e31e24'
    ],

    'halopesa' => [
        'name' => 'HaloPesa',
        'number_key' => 'halopesa_lipa_number',
        'account_key' => 'halopesa_account_name',
        'color' => '#f28c00'
    ]
];

/* =========================
   DEFAULT VALUES
========================= */

$settings = [];

foreach ($paymentMethods as $method) {
    $settings[$method['number_key']] = "";
    $settings[$method['account_key']] = "";
}

/* =========================
   SAVE PAYMENT SETTINGS
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($csrfToken, $_POST['csrf_token'])
    ) {
        $error = "Invalid security token. Please refresh the page.";

    } else {

        try {

            $conn->beginTransaction();

            $stmt = $conn->prepare("
                INSERT INTO settings (setting_key, setting_value)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE
                    setting_value = VALUES(setting_value),
                    updated_at = NOW()
            ");

            foreach ($paymentMethods as $method) {

                $number = trim($_POST[$method['number_key']] ?? '');
                $accountName = trim($_POST[$method['account_key']] ?? '');

                if (strlen($number) > 100) {
                    throw new Exception(
                        "Lipa Namba ya " . $method['name'] . " ni ndefu sana."
                    );
                }

                if (strlen($accountName) > 150) {
                    throw new Exception(
                        "Jina la akaunti ya " . $method['name'] . " ni refu sana."
                    );
                }

                $stmt->execute([
                    $method['number_key'],
                    $number
                ]);

                $stmt->execute([
                    $method['account_key'],
                    $accountName
                ]);
            }

            $conn->commit();

            $message = "Payment settings zimehifadhiwa kikamilifu.";

        } catch (Throwable $ex) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            error_log("Payment settings error: " . $ex->getMessage());

            $error = $ex->getMessage();
        }
    }
}

/* =========================
   LOAD SETTINGS
========================= */

try {

    $stmt = $conn->query("
        SELECT setting_key, setting_value
        FROM settings
        WHERE setting_key IN (
            'mpesa_lipa_number',
            'mpesa_account_name',
            'mixx_lipa_number',
            'mixx_account_name',
            'airtel_lipa_number',
            'airtel_account_name',
            'halopesa_lipa_number',
            'halopesa_account_name'
        )
    ");

    $savedSettings = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($savedSettings as $row) {
        $settings[$row['setting_key']] = $row['setting_value'] ?? "";
    }

} catch (PDOException $ex) {

    error_log("Load payment settings error: " . $ex->getMessage());

    $error = "Imeshindikana kusoma taarifa za malipo kutoka database.";
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Payment Settings | Trice Kitchen Admin</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #10141f;
    color: #ffffff;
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
    margin-bottom: 28px;
}

.topbar h1 {
    font-size: 27px;
}

.topbar p {
    color: #8994a6;
    margin-top: 8px;
    font-size: 14px;
    line-height: 1.6;
}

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

.info-box {
    background: #172235;
    border: 1px solid #344158;
    padding: 17px;
    border-radius: 10px;
    margin-bottom: 25px;
    color: #c5cfdd;
    font-size: 13px;
    line-height: 1.7;
}

.payment-card {
    background: #171e2b;
    border: 1px solid #273246;
    border-radius: 12px;
    padding: 23px;
    margin-bottom: 20px;
}

.card-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 22px;
}

.card-header h2 {
    font-size: 19px;
}

.network-badge {
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
    background: #263246;
    color: #ffffff;
}

.form-group {
    margin-bottom: 18px;
}

.form-group label {
    display: block;
    margin-bottom: 9px;
    font-size: 13px;
    color: #c4cedc;
    font-weight: bold;
}

.form-group input {
    width: 100%;
    padding: 13px 14px;
    border: 1px solid #344158;
    border-radius: 7px;
    background: #101827;
    color: #ffffff;
    outline: none;
    font-size: 14px;
}

.form-group input:focus {
    border-color: #ff9f1c;
}

.form-group input::placeholder {
    color: #718096;
}

.help-text {
    color: #8994a6;
    font-size: 11px;
    margin-top: 7px;
}

.save-btn {
    background: #ff9f1c;
    color: #101827;
    border: none;
    padding: 14px 25px;
    border-radius: 7px;
    font-weight: bold;
    font-size: 14px;
    cursor: pointer;
}

.save-btn:hover {
    background: #ffb347;
}

@media(max-width: 750px) {

    .main {
        margin-left: 0;
        padding: 18px;
    }

    .menu-toggle {
        display: inline-block;
    }

    .card-header {
        align-items: flex-start;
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

        <h1>Payment Settings</h1>

        <p>
            Manage mobile money payment numbers and account names
            used by Trice Kitchen customers.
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

    <div class="info-box">

        <strong>Important:</strong>

        Enter the correct Lipa Namba and account/business name
        for each mobile money network.

        Leave a field empty if you do not want to configure
        that payment network yet.

        Customers will use these details when paying for their orders.

    </div>

    <form method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e($csrfToken) ?>"
        >

        <?php foreach ($paymentMethods as $key => $method): ?>

            <div class="payment-card">

                <div class="card-header">

                    <h2>
                        <?= e($method['name']) ?>
                    </h2>

                    <span class="network-badge">
                        MOBILE MONEY
                    </span>

                </div>

                <div class="form-group">

                    <label>
                        <?= e($method['name']) ?> Lipa Namba
                    </label>

                    <input
                        type="text"
                        name="<?= e($method['number_key']) ?>"
                        value="<?= e($settings[$method['number_key']]) ?>"
                        placeholder="Enter Lipa Namba"
                        maxlength="100"
                        autocomplete="off"
                    >

                    <p class="help-text">
                        Enter the business payment number customers
                        will use to make payments.
                    </p>

                </div>

                <div class="form-group">

                    <label>
                        Account / Business Name
                    </label>

                    <input
                        type="text"
                        name="<?= e($method['account_key']) ?>"
                        value="<?= e($settings[$method['account_key']]) ?>"
                        placeholder="Enter registered account name"
                        maxlength="150"
                        autocomplete="off"
                    >

                    <p class="help-text">
                        This is the name customers should see when
                        confirming the payment recipient.
                    </p>

                </div>

            </div>

        <?php endforeach; ?>

        <button type="submit" class="save-btn">
            Save Payment Settings
        </button>

    </form>

</main>

</body>

</html>