<?php
session_start();

require_once __DIR__ . "/config.php";

/* =========================
   HELPERS
========================= */

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$language = $_SESSION['language'] ?? 'sw';

if (!in_array($language, ['sw', 'en'], true)) {
    $language = 'sw';
}

/* =========================
   TRANSLATIONS
========================= */

$messages = [

    'sw' => [
        'title' => 'Kamilisha Malipo',
        'instructions' => 'Maelekezo ya Malipo',
        'network' => 'Mtandao',
        'account' => 'Jina la Akaunti',
        'number' => 'Lipa Namba',
        'amount' => 'Kiasi cha Kulipa',
        'reference' => 'Kumbukumbu ya Muamala',
        'reference_help' => 'Ingiza Transaction ID uliyopewa kwenye SMS baada ya kufanya malipo.',
        'submit' => 'Wasilisha Muamala',

        'pending' => 'Malipo yako yanasubiri kuthibitishwa na msimamizi.',
        'success' => 'Transaction ID imepokelewa kikamilifu.',
        'verified' => 'Malipo yako yamehakikishwa kikamilifu. Asante kwa kutumia Trice Kitchen!',
        'rejected' => 'Malipo yako yamekataliwa. Tafadhali wasiliana na Trice Kitchen kwa msaada.',

        'error' => 'Kumetokea tatizo. Tafadhali jaribu tena.',
        'order' => 'Namba ya Oda',

        'cash' => 'Umechagua kulipa kwa Cash. Tafadhali lipia oda yako kwa utaratibu utakaokuelekezwa na mhudumu.',

        'missing' => 'Taarifa za malipo hazijakamilika. Tafadhali wasiliana na Trice Kitchen.',
        'already' => 'Transaction ID ya oda hii tayari imewasilishwa au malipo yameshakamilika.',
        'invalid' => 'Tafadhali ingiza Transaction ID sahihi.',
        'used' => 'Transaction ID hii tayari imetumika.',

        'home' => 'Rudi Mwanzo',
        'track' => 'Fuatilia Oda Yangu',

        'step1' => 'Fungua huduma ya Mobile Money kwenye simu yako.',
        'step2' => 'Chagua kulipa kwa Lipa Namba.',
        'step3' => 'Ingiza namba iliyoonyeshwa hapo juu.',
        'step4' => 'Hakikisha jina la mpokeaji na kiasi ni sahihi.',
        'step5' => 'Kamilisha malipo na subiri SMS ya muamala.',

        'verified_title' => 'Malipo Yamehakikishwa!',
        'rejected_title' => 'Malipo Yamekataliwa!',
        'pending_title' => 'Malipo Yanasubiri',
    ],

    'en' => [
        'title' => 'Complete Payment',
        'instructions' => 'Payment Instructions',
        'network' => 'Network',
        'account' => 'Account Name',
        'number' => 'Lipa Number',
        'amount' => 'Amount to Pay',
        'reference' => 'Transaction Reference',
        'reference_help' => 'Enter the Transaction ID received by SMS after making payment.',
        'submit' => 'Submit Transaction',

        'pending' => 'Your payment is awaiting administrator verification.',
        'success' => 'Transaction ID submitted successfully.',
        'verified' => 'Your payment has been successfully verified. Thank you for using Trice Kitchen!',
        'rejected' => 'Your payment has been rejected. Please contact Trice Kitchen for assistance.',

        'error' => 'Something went wrong. Please try again.',
        'order' => 'Order Number',

        'cash' => 'You selected Cash payment. Please pay for your order as instructed by our staff.',

        'missing' => 'Payment information is incomplete. Please contact Trice Kitchen.',
        'already' => 'A Transaction ID has already been submitted for this order or payment is already completed.',
        'invalid' => 'Please enter a valid Transaction ID.',
        'used' => 'This Transaction ID has already been used.',

        'home' => 'Back Home',
        'track' => 'Track My Order',

        'step1' => 'Open Mobile Money on your phone.',
        'step2' => 'Choose the Lipa Number payment option.',
        'step3' => 'Enter the number displayed above.',
        'step4' => 'Confirm that the recipient name and amount are correct.',
        'step5' => 'Complete the payment and wait for the transaction SMS.',

        'verified_title' => 'Payment Verified!',
        'rejected_title' => 'Payment Rejected!',
        'pending_title' => 'Payment Pending',
    ]

];

function t($key) {
    global $messages, $language;
    return $messages[$language][$key] ?? $key;
}

/* =========================
   VERIFY ORDER SESSION
========================= */

$orderNumber = $_SESSION['last_order_number'] ?? '';

if ($orderNumber === '') {
    header("Location: index.php");
    exit;
}

try {

    $stmt = $conn->prepare("
        SELECT
            o.id,
            o.order_number,
            o.customer_name,
            o.total_amount,
            o.payment_status,

            p.id AS payment_id,
            p.payment_method,
            p.payment_status AS record_status,
            p.transaction_reference

        FROM orders o

        INNER JOIN payments p
            ON p.order_id = o.id

        WHERE o.order_number = ?

        LIMIT 1
    ");

    $stmt->execute([$orderNumber]);

    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        die(e(t('missing')));
    }

} catch (PDOException $ex) {

    error_log("Payment instruction error: " . $ex->getMessage());

    die(e(t('error')));
}

/* =========================
   LOAD PAYMENT SETTINGS
========================= */

$networkSettings = [

    'mpesa' => [
        'name' => 'M-Pesa',
        'number_key' => 'mpesa_lipa_number',
        'account_key' => 'mpesa_account_name'
    ],

    'mixx' => [
        'name' => 'Mixx by Yas',
        'number_key' => 'mixx_lipa_number',
        'account_key' => 'mixx_account_name'
    ],

    'airtel_money' => [
        'name' => 'Airtel Money',
        'number_key' => 'airtel_lipa_number',
        'account_key' => 'airtel_account_name'
    ],

    'halopesa' => [
        'name' => 'HaloPesa',
        'number_key' => 'halopesa_lipa_number',
        'account_key' => 'halopesa_account_name'
    ]

];

$paymentMethod = $order['payment_method'];

$network = $networkSettings[$paymentMethod] ?? null;

$paymentNumber = '';
$accountName = '';

if ($network) {

    try {

        $stmt = $conn->prepare("
            SELECT setting_key, setting_value
            FROM settings
            WHERE setting_key IN (?, ?)
        ");

        $stmt->execute([
            $network['number_key'],
            $network['account_key']
        ]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $setting) {

            if ($setting['setting_key'] === $network['number_key']) {
                $paymentNumber = trim($setting['setting_value'] ?? '');
            }

            if ($setting['setting_key'] === $network['account_key']) {
                $accountName = trim($setting['setting_value'] ?? '');
            }
        }

    } catch (PDOException $ex) {

        error_log("Payment settings error: " . $ex->getMessage());

        die(e(t('error')));
    }
}

/* =========================
   CSRF
========================= */

if (empty($_SESSION['payment_reference_csrf'])) {
    $_SESSION['payment_reference_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['payment_reference_csrf'];

$error = '';
$success = '';

/* =========================
   SUBMIT TRANSACTION ID
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals($csrfToken, $token)) {

        $error = t('error');

    } elseif (!$network || $paymentNumber === '' || $accountName === '') {

        $error = t('missing');

    } elseif ($order['record_status'] !== 'pending') {

        $error = t('already');

    } elseif (!empty($order['transaction_reference'])) {

        $error = t('already');

    } else {

        $reference = strtoupper(trim($_POST['transaction_reference'] ?? ''));

        if (
            $reference === '' ||
            strlen($reference) > 150 ||
            !preg_match('/^[A-Z0-9\-]+$/', $reference)
        ) {

            $error = t('invalid');

        } else {

            try {

                $conn->beginTransaction();

                /* Lock payment record */

                $lock = $conn->prepare("
                    SELECT
                        id,
                        payment_status,
                        transaction_reference
                    FROM payments
                    WHERE id = ?
                    FOR UPDATE
                ");

                $lock->execute([$order['payment_id']]);

                $currentPayment = $lock->fetch(PDO::FETCH_ASSOC);

                if (
                    !$currentPayment ||
                    $currentPayment['payment_status'] !== 'pending' ||
                    !empty($currentPayment['transaction_reference'])
                ) {

                    throw new Exception(t('already'));
                }

                /* Save Transaction ID */

                $update = $conn->prepare("
                    UPDATE payments
                    SET transaction_reference = ?
                    WHERE id = ?
                    AND payment_status = 'pending'
                    AND (
                        transaction_reference IS NULL
                        OR transaction_reference = ''
                    )
                ");

                $update->execute([
                    $reference,
                    $order['payment_id']
                ]);

                if ($update->rowCount() !== 1) {
                    throw new Exception(t('already'));
                }

                $conn->commit();

                $order['transaction_reference'] = $reference;

                $success = t('success');

            } catch (PDOException $ex) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                if ($ex->getCode() === '23000') {

                    $error = t('used');

                } else {

                    error_log("Transaction reference error: " . $ex->getMessage());

                    $error = t('error');
                }

            } catch (Throwable $ex) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                $error = $ex->getMessage();
            }
        }
    }
}

/* =========================
   CHECK PAYMENT STATUS
========================= */

$referenceSubmitted = !empty($order['transaction_reference']);

$paymentStatus = $order['record_status'];

?>

<!DOCTYPE html>
<html lang="<?= e($language) ?>">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= e(t('title')) ?> | Trice Kitchen</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #f7f8fa;
    color: #222;
}

header {
    background: white;
    padding: 20px 7%;
    box-shadow: 0 2px 10px #0000000d;
}

.logo {
    color: #e85d04;
    font-size: 24px;
    font-weight: bold;
}

.container {
    max-width: 650px;
    margin: 40px auto;
    padding: 0 20px;
}

.card {
    background: white;
    padding: 27px;
    border-radius: 14px;
    box-shadow: 0 3px 15px #00000009;
    margin-bottom: 20px;
}

h1 {
    margin-bottom: 10px;
    font-size: 25px;
}

.subtitle {
    color: #777;
    font-size: 14px;
    line-height: 1.6;
    margin-bottom: 25px;
}

.order-number {
    background: #fff4eb;
    color: #bd4b00;
    padding: 13px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.detail {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 14px 0;
    border-bottom: 1px solid #eee;
    font-size: 14px;
}

.detail span {
    color: #666;
}

.detail strong {
    text-align: right;
    overflow-wrap: anywhere;
}

.amount {
    font-size: 22px;
    color: #e85d04;
}

.notice {
    background: #fff8e7;
    color: #795500;
    padding: 15px;
    border-radius: 8px;
    font-size: 13px;
    line-height: 1.8;
    margin-top: 20px;
}

.success {
    background: #e7f8ed;
    color: #16713a;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
    font-size: 14px;
    line-height: 1.7;
    border-left: 4px solid #16803c;
}

.error {
    background: #ffe5e5;
    color: #b42318;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
    font-size: 14px;
    line-height: 1.7;
    border-left: 4px solid #b42318;
}

.status-icon {
    font-size: 20px;
    margin-bottom: 7px;
    display: block;
}

label {
    display: block;
    font-weight: bold;
    font-size: 14px;
    margin-bottom: 9px;
}

input {
    width: 100%;
    padding: 14px;
    border: 1px solid #ddd;
    border-radius: 8px;
    font-size: 16px;
    outline: none;
}

input:focus {
    border-color: #e85d04;
}

.help {
    font-size: 12px;
    color: #777;
    line-height: 1.6;
    margin-top: 9px;
}

button {
    width: 100%;
    padding: 15px;
    background: #e85d04;
    color: white;
    border: none;
    border-radius: 8px;
    font-size: 15px;
    font-weight: bold;
    cursor: pointer;
    margin-top: 18px;
}

button:hover {
    background: #c94d00;
}

.links {
    display: flex;
    flex-direction: column;
    gap: 12px;
    margin-top: 20px;
}

.links a {
    display: block;
    text-align: center;
    padding: 13px;
    background: #16803c;
    color: white;
    text-decoration: none;
    border-radius: 8px;
    font-weight: bold;
}

.links a.home {
    background: #263238;
}

@media(max-width: 500px) {

    .card {
        padding: 20px;
    }

    .detail {
        flex-direction: column;
        gap: 6px;
    }

    .detail strong {
        text-align: left;
    }

}

</style>

</head>

<body>

<header>

    <div class="logo">🍴 Trice Kitchen</div>

</header>

<div class="container">

    <div class="card">

        <h1><?= e(t('title')) ?></h1>

        <p class="subtitle">
            <?= e(t('instructions')) ?>
        </p>

        <!-- ORDER NUMBER -->

        <div class="order-number">

            <strong><?= e(t('order')) ?>:</strong>

            <?= e($order['order_number']) ?>

        </div>

        <!-- AMOUNT -->

        <div class="detail">

            <span><?= e(t('amount')) ?></span>

            <strong class="amount">
                TSHS <?= number_format((float)$order['total_amount'], 0) ?>
            </strong>

        </div>

        <?php if ($paymentMethod === 'cash'): ?>

            <!-- CASH PAYMENT -->

            <div class="notice">
                <?= e(t('cash')) ?>
            </div>

        <?php elseif ($network): ?>

            <?php if ($paymentNumber === '' || $accountName === ''): ?>

                <!-- PAYMENT SETTINGS MISSING -->

                <div class="error">
                    <?= e(t('missing')) ?>
                </div>

            <?php else: ?>

                <!-- PAYMENT DETAILS -->

                <div class="detail">

                    <span><?= e(t('network')) ?></span>

                    <strong><?= e($network['name']) ?></strong>

                </div>

                <div class="detail">

                    <span><?= e(t('account')) ?></span>

                    <strong><?= e($accountName) ?></strong>

                </div>

                <div class="detail">

                    <span><?= e(t('number')) ?></span>

                    <strong><?= e($paymentNumber) ?></strong>

                </div>

                <!-- PAYMENT INSTRUCTIONS -->

                <div class="notice">

                    1. <?= e(t('step1')) ?><br>

                    2. <?= e(t('step2')) ?><br>

                    3. <?= e(t('step3')) ?><br>

                    4. <?= e(t('step4')) ?><br>

                    5. <?= e(t('step5')) ?>

                </div>

                <!-- VERIFIED PAYMENT -->

                <?php if ($paymentStatus === 'verified'): ?>

                    <div class="success">

                        <span class="status-icon">✓</span>

                        <strong><?= e(t('verified_title')) ?></strong>

                        <br><br>

                        <?= e(t('verified')) ?>

                    </div>

                    <?php if ($referenceSubmitted): ?>

                        <div class="detail">

                            <span><?= e(t('reference')) ?></span>

                            <strong>
                                <?= e($order['transaction_reference']) ?>
                            </strong>

                        </div>

                    <?php endif; ?>

                <!-- REJECTED PAYMENT -->

                <?php elseif ($paymentStatus === 'rejected'): ?>

                    <div class="error">

                        <span class="status-icon">✕</span>

                        <strong><?= e(t('rejected_title')) ?></strong>

                        <br><br>

                        <?= e(t('rejected')) ?>

                    </div>

                    <?php if ($referenceSubmitted): ?>

                        <div class="detail">

                            <span><?= e(t('reference')) ?></span>

                            <strong>
                                <?= e($order['transaction_reference']) ?>
                            </strong>

                        </div>

                    <?php endif; ?>

                <!-- PENDING PAYMENT WITH REFERENCE -->

                <?php elseif ($referenceSubmitted): ?>

                    <?php if ($success): ?>

                        <div class="success">
                            <?= e($success) ?>
                        </div>

                    <?php endif; ?>

                    <div class="notice">

                        <strong><?= e(t('pending_title')) ?></strong>

                        <br><br>

                        <?= e(t('pending')) ?>

                    </div>

                    <div class="detail">

                        <span><?= e(t('reference')) ?></span>

                        <strong>
                            <?= e($order['transaction_reference']) ?>
                        </strong>

                    </div>

                <!-- TRANSACTION FORM -->

                <?php else: ?>

                    <?php if ($error): ?>

                        <div class="error">
                            <?= e($error) ?>
                        </div>

                    <?php endif; ?>

                    <form method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($csrfToken) ?>"
                        >

                        <label for="transaction_reference">

                            <?= e(t('reference')) ?>

                        </label>

                        <input
                            type="text"
                            name="transaction_reference"
                            id="transaction_reference"
                            maxlength="150"
                            placeholder="Mfano: QAB12345678"
                            autocomplete="off"
                            required
                        >

                        <p class="help">

                            <?= e(t('reference_help')) ?>

                        </p>

                        <button type="submit">

                            <?= e(t('submit')) ?>

                        </button>

                    </form>

                <?php endif; ?>

            <?php endif; ?>

        <?php else: ?>

            <!-- UNKNOWN PAYMENT METHOD -->

            <div class="error">
                <?= e(t('missing')) ?>
            </div>

        <?php endif; ?>

        <!-- NAVIGATION LINKS -->

        <div class="links">

            <a href="track_order.php">
                📍 <?= e(t('track')) ?>
            </a>

            <a href="index.php" class="home">
                <?= e(t('home')) ?>
            </a>

        </div>

    </div>

</div>

</body>
</html>