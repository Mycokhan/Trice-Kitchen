<?php

session_start();

require_once "config.php";

/* =========================
   HELPERS
========================= */

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* =========================
   LANGUAGE
========================= */

$language = $_SESSION['language'] ?? 'sw';

$text = [

    'sw' => [
        'title' => 'Kamilisha Oda',
        'customer' => 'Taarifa za Mteja',
        'fullname' => 'Jina Kamili',
        'phone' => 'Namba ya Simu',
        'service' => 'Aina ya Huduma',
        'delivery' => 'Delivery',
        'pickup' => 'Kujichukulia (Pickup)',
        'address' => 'Eneo la Kufikishiwa Chakula',
        'instructions' => 'Maelekezo ya Ziada (Hiari)',
        'payment' => 'Njia ya Malipo',
        'mpesa' => 'M-Pesa',
        'mixx' => 'Mixx by Yas',
        'airtel' => 'Airtel Money',
        'halo' => 'HaloPesa',
        'cash' => 'Cash',
        'summary' => 'Muhtasari wa Oda',
        'subtotal' => 'Jumla ya Chakula',
        'delivery_fee' => 'Gharama ya Delivery',
        'total' => 'Jumla Kuu',
        'submit' => 'Tuma Oda',
        'empty' => 'Cart yako haina chakula.',
        'back' => 'Rudi kwenye Cart',
        'success' => 'Oda yako imepokelewa!',
        'order_no' => 'Namba ya Oda',
        'pending' => 'Oda yako inasubiri kuthibitishwa.',
        'error' => 'Kumetokea tatizo. Tafadhali jaribu tena.',
        'home' => 'Rudi Mwanzo',
        'track_order' => '📍 Fuatilia Oda Yangu',
        'payment_info' => 'Baada ya kutuma oda, utaelekezwa kwenye ukurasa wa malipo ili upate taarifa za Lipa Namba na kuthibitisha muamala wako.',
        'invalid_csrf' => 'Ombi halijakubalika. Tafadhali refresh ukurasa.',
        'invalid_name' => 'Tafadhali weka jina sahihi.',
        'invalid_phone' => 'Namba ya simu si sahihi.',
        'invalid_service' => 'Chagua aina sahihi ya huduma.',
        'missing_address' => 'Tafadhali weka eneo la kufikishiwa chakula.',
        'invalid_payment' => 'Chagua njia sahihi ya malipo.',
        'empty_cart' => 'Cart yako haina chakula.',
        'invalid_location' => 'Tafadhali pata GPS location yako kabla ya kutuma oda ya delivery.',
        'location_required' => 'Unatakiwa kupata GPS location yako kwanza.',
        'get_location' => '📍 Pata Location Yangu',
        'getting_location' => 'Inatafuta location yako...',
        'location_success' => 'Location imepatikana kikamilifu!',
        'location_error' => 'Imeshindikana kupata location. Hakikisha GPS imewashwa na umeruhusu browser kutumia location yako.',
        'location_help' => 'Bonyeza kitufe hapa chini ili tupate location yako kwa ajili ya delivery.',
        'invalid_food' => 'Taarifa za chakula si sahihi.',
        'unavailable_food' => 'Kuna chakula ambacho hakipatikani tena.'
    ],

    'en' => [
        'title' => 'Complete Your Order',
        'customer' => 'Customer Information',
        'fullname' => 'Full Name',
        'phone' => 'Phone Number',
        'service' => 'Service Type',
        'delivery' => 'Delivery',
        'pickup' => 'Pickup',
        'address' => 'Delivery Address',
        'instructions' => 'Additional Instructions (Optional)',
        'payment' => 'Payment Method',
        'mpesa' => 'M-Pesa',
        'mixx' => 'Mixx by Yas',
        'airtel' => 'Airtel Money',
        'halo' => 'HaloPesa',
        'cash' => 'Cash',
        'summary' => 'Order Summary',
        'subtotal' => 'Food Subtotal',
        'delivery_fee' => 'Delivery Fee',
        'total' => 'Grand Total',
        'submit' => 'Place Order',
        'empty' => 'Your cart is empty.',
        'back' => 'Back to Cart',
        'success' => 'Your order has been received!',
        'order_no' => 'Order Number',
        'pending' => 'Your order is awaiting confirmation.',
        'error' => 'Something went wrong. Please try again.',
        'home' => 'Back Home',
        'track_order' => '📍 Track My Order',
        'payment_info' => 'After placing your order, you will be redirected to the payment page to view the Lipa Namba and submit your transaction reference.',
        'invalid_csrf' => 'Invalid request. Please refresh the page.',
        'invalid_name' => 'Please enter a valid name.',
        'invalid_phone' => 'Invalid phone number.',
        'invalid_service' => 'Please select a valid service type.',
        'missing_address' => 'Please enter your delivery address.',
        'invalid_payment' => 'Please select a valid payment method.',
        'empty_cart' => 'Your cart is empty.',
        'invalid_location' => 'Please get your GPS location before placing a delivery order.',
        'location_required' => 'You must get your GPS location first.',
        'get_location' => '📍 Get My Location',
        'getting_location' => 'Getting your location...',
        'location_success' => 'Your location was obtained successfully!',
        'location_error' => 'Unable to get your location. Make sure GPS is enabled and allow your browser to access your location.',
        'location_help' => 'Click the button below to get your location for delivery.',
        'invalid_food' => 'Invalid food information.',
        'unavailable_food' => 'One or more food items are no longer available.'
    ]

];

function t($key) {
    global $text, $language;
    return $text[$language][$key] ?? $key;
}

/* =========================
   CSRF TOKEN
========================= */

if (empty($_SESSION['checkout_csrf'])) {
    $_SESSION['checkout_csrf'] = bin2hex(random_bytes(32));
}

/* =========================
   SUCCESS ORDER
========================= */

$successOrder = null;

if (isset($_GET['success'])) {

    $requestedOrder = trim($_GET['success']);
    $sessionOrder = $_SESSION['last_order_number'] ?? '';

    if (
        $requestedOrder !== '' &&
        $sessionOrder !== '' &&
        hash_equals($sessionOrder, $requestedOrder)
    ) {

        try {

            $stmt = $conn->prepare("
                SELECT
                    order_number,
                    customer_name,
                    total_amount,
                    payment_status,
                    order_status
                FROM orders
                WHERE order_number = ?
                LIMIT 1
            ");

            $stmt->execute([$requestedOrder]);
            $successOrder = $stmt->fetch(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            error_log($e->getMessage());
        }

    }

}

/* =========================
   ERROR
========================= */

$error = '';

/* =========================
   PROCESS CHECKOUT
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* VERIFY CSRF */

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals(
            $_SESSION['checkout_csrf'],
            $_POST['csrf_token']
        )
    ) {

        $error = t('invalid_csrf');

    } else {

        /* CUSTOMER DETAILS */

        $fullname = trim($_POST['fullname'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $serviceType = $_POST['service_type'] ?? '';
        $address = trim($_POST['delivery_address'] ?? '');

        $instructions = trim(
            $_POST['special_instructions'] ?? ''
        );

        $paymentMethod = $_POST['payment_method'] ?? '';

        /* GPS COORDINATES */

        $latitudeInput = $_POST['customer_latitude'] ?? '';
        $longitudeInput = $_POST['customer_longitude'] ?? '';

        $latitude = null;
        $longitude = null;

        /*
         * Delivery requires valid GPS coordinates.
         */

        if ($serviceType === 'delivery') {

            if (
                $latitudeInput === '' ||
                $longitudeInput === '' ||
                !is_numeric($latitudeInput) ||
                !is_numeric($longitudeInput)
            ) {

                $error = t('invalid_location');

            } else {

                $latitude = (float)$latitudeInput;
                $longitude = (float)$longitudeInput;

                if (
                    $latitude < -90 ||
                    $latitude > 90 ||
                    $longitude < -180 ||
                    $longitude > 180
                ) {

                    $error = t('invalid_location');

                }

            }

        }

        /* ALLOWED VALUES */

        $allowedServices = [
            'delivery',
            'pickup'
        ];

        $allowedPayments = [
            'mpesa',
            'mixx',
            'airtel_money',
            'halopesa',
            'cash'
        ];

        /* VALIDATION */

        if ($error !== '') {

            // GPS validation error already exists.

        } elseif (
            $fullname === '' ||
            mb_strlen($fullname) > 150
        ) {

            $error = t('invalid_name');

        } elseif (
            !preg_match('/^[0-9+\-\s]{9,20}$/', $phone)
        ) {

            $error = t('invalid_phone');

        } elseif (
            !in_array($serviceType, $allowedServices, true)
        ) {

            $error = t('invalid_service');

        } elseif (
            $serviceType === 'delivery' &&
            $address === ''
        ) {

            $error = t('missing_address');

        } elseif (
            !in_array($paymentMethod, $allowedPayments, true)
        ) {

            $error = t('invalid_payment');

        } elseif (
            empty($_SESSION['cart']) ||
            !is_array($_SESSION['cart'])
        ) {

            $error = t('empty_cart');

        } else {

            try {

                /* START DATABASE TRANSACTION */

                $conn->beginTransaction();

                /* VERIFY FOOD AND PRICES */

                $subtotal = 0;
                $orderItems = [];

                foreach ($_SESSION['cart'] as $item) {

                    $foodId = (int)($item['id'] ?? 0);
                    $quantity = (int)($item['quantity'] ?? 0);

                    if (
                        $foodId < 1 ||
                        $quantity < 1 ||
                        $quantity > 100
                    ) {

                        throw new Exception(
                            'Invalid food information.'
                        );

                    }

                    $foodStmt = $conn->prepare("
                        SELECT
                            id,
                            name_sw,
                            name_en,
                            price,
                            status
                        FROM foods
                        WHERE id = ?
                        LIMIT 1
                    ");

                    $foodStmt->execute([$foodId]);

                    $food = $foodStmt->fetch(PDO::FETCH_ASSOC);

                    if (
                        !$food ||
                        $food['status'] !== 'available'
                    ) {

                        throw new Exception(
                            'Food is unavailable.'
                        );

                    }

                    $unitPrice = (float)$food['price'];

                    if ($unitPrice < 0) {
                        throw new Exception('Invalid food price.');
                    }

                    $itemSubtotal = $unitPrice * $quantity;
                    $subtotal += $itemSubtotal;

                    $foodName = $language === 'en'
                        ? ($food['name_en'] ?: $food['name_sw'])
                        : ($food['name_sw'] ?: $food['name_en']);

                    $orderItems[] = [
                        'food_id' => $food['id'],
                        'food_name' => $foodName,
                        'quantity' => $quantity,
                        'unit_price' => $unitPrice,
                        'subtotal' => $itemSubtotal
                    ];

                }

                /* DELIVERY FEE */

                $deliveryFee = 0;
                $discount = 0;

                $totalAmount = $subtotal + $deliveryFee - $discount;

                /* FIND OR CREATE CUSTOMER */

                $customerStmt = $conn->prepare("
                    SELECT id
                    FROM customers
                    WHERE phone = ?
                    LIMIT 1
                ");

                $customerStmt->execute([$phone]);

                $customer = $customerStmt->fetch(PDO::FETCH_ASSOC);

                if ($customer) {

                    $customerId = $customer['id'];

                    $updateCustomer = $conn->prepare("
                        UPDATE customers
                        SET fullname = ?
                        WHERE id = ?
                    ");

                    $updateCustomer->execute([
                        $fullname,
                        $customerId
                    ]);

                } else {

                    $insertCustomer = $conn->prepare("
                        INSERT INTO customers (
                            fullname,
                            phone
                        )
                        VALUES (?, ?)
                    ");

                    $insertCustomer->execute([
                        $fullname,
                        $phone
                    ]);

                    $customerId = $conn->lastInsertId();

                }

                /* GENERATE ORDER NUMBER */

                $orderNumber = 'TK' .
                    date('ymdHis') .
                    random_int(100, 999);

                /* CREATE ORDER */

                $orderStmt = $conn->prepare("
                    INSERT INTO orders (
                        order_number,
                        customer_id,
                        customer_name,
                        customer_phone,
                        service_type,
                        delivery_address,
                        customer_latitude,
                        customer_longitude,
                        subtotal,
                        delivery_fee,
                        discount,
                        total_amount,
                        payment_status,
                        order_status,
                        special_instructions
                    )
                    VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                        'pending',
                        'pending',
                        ?
                    )
                ");

                $orderStmt->execute([

                    $orderNumber,
                    $customerId,
                    $fullname,
                    $phone,
                    $serviceType,

                    $serviceType === 'delivery'
                        ? $address
                        : null,

                    $latitude,
                    $longitude,

                    $subtotal,
                    $deliveryFee,
                    $discount,
                    $totalAmount,
                    $instructions

                ]);

                $orderId = $conn->lastInsertId();

                /* SAVE ORDER ITEMS */

                $itemStmt = $conn->prepare("
                    INSERT INTO order_items (
                        order_id,
                        food_id,
                        food_name,
                        quantity,
                        unit_price,
                        subtotal
                    )
                    VALUES (?, ?, ?, ?, ?, ?)
                ");

                foreach ($orderItems as $item) {

                    $itemStmt->execute([
                        $orderId,
                        $item['food_id'],
                        $item['food_name'],
                        $item['quantity'],
                        $item['unit_price'],
                        $item['subtotal']
                    ]);

                }

                /* CREATE PENDING PAYMENT */

                $paymentStmt = $conn->prepare("
                    INSERT INTO payments (
                        order_id,
                        payment_method,
                        amount,
                        payment_status
                    )
                    VALUES (?, ?, ?, 'pending')
                ");

                $paymentStmt->execute([
                    $orderId,
                    $paymentMethod,
                    $totalAmount
                ]);

                /* COMMIT TRANSACTION */

                $conn->commit();

                $_SESSION['last_order_number'] = $orderNumber;

                // Ruhusu mteja kufuatilia oda hii bila kuandika Order Number/phone tena.
                $_SESSION['tracking_order_id'] = (int)$orderId;

                unset($_SESSION['cart']);

                $_SESSION['checkout_csrf'] = bin2hex(
                    random_bytes(32)
                );

                /*
                 * MTEJA AENDE KWENYE UKURASA WA MALIPO.
                 *
                 * payment_instruction.php itasoma:
                 * - Lipa Number kutoka settings
                 * - Jina la biashara kutoka settings
                 * - Kiasi cha kulipa kutoka orders
                 * - Njia ya malipo kutoka payments
                 *
                 * Mteja ataingiza transaction reference baada ya kulipa.
                 */

                header('Location: payment_instruction.php');
                exit;

            } catch (Throwable $e) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                error_log(
                    'Trice Kitchen Checkout Error: ' .
                    $e->getMessage()
                );

                $error = t('error');

            }

        }

    }

}

/* =========================
   CART SUMMARY
========================= */

$cart = $_SESSION['cart'] ?? [];

$cartSubtotal = 0;

foreach ($cart as $item) {

    $cartSubtotal +=
        ((float)($item['price'] ?? 0)) *
        ((int)($item['quantity'] ?? 0));

}

$cartDeliveryFee = 0;
$cartTotal = $cartSubtotal + $cartDeliveryFee;

/* =========================
   PAYMENT OPTIONS
========================= */

$paymentOptions = [
    'mpesa' => 'mpesa',
    'mixx' => 'mixx',
    'airtel_money' => 'airtel',
    'halopesa' => 'halo',
    'cash' => 'cash'
];

?>

<!DOCTYPE html>
<html lang="<?= e($language) ?>">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= e(t('title')) ?> | Trice Kitchen</title>

<style>

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: Arial, sans-serif;
    background: #f7f8fa;
    color: #222;
}

header {
    background: #fff;
    padding: 20px 7%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 2px 10px #0000000d;
}

.logo {
    color: #e85d04;
    font-size: 25px;
    font-weight: bold;
}

header a {
    color: #333;
    text-decoration: none;
}

.container {
    max-width: 1100px;
    margin: 35px auto;
    padding: 0 20px;
}

h1 {
    margin-bottom: 25px;
}

.checkout-grid {
    display: grid;
    grid-template-columns: 1.5fr 1fr;
    gap: 25px;
}

.card {
    background: white;
    padding: 25px;
    border-radius: 14px;
    box-shadow: 0 3px 15px #00000009;
    margin-bottom: 20px;
}

h2 {
    font-size: 19px;
    margin-bottom: 20px;
}

label {
    display: block;
    font-weight: 600;
    margin-bottom: 8px;
    margin-top: 15px;
}

input,
textarea,
select {
    width: 100%;
    padding: 13px;
    border: 1px solid #ddd;
    border-radius: 8px;
    font-size: 15px;
    outline: none;
}

input:focus,
textarea:focus,
select:focus {
    border-color: #e85d04;
}

.radio-option {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px;
    border: 1px solid #eee;
    border-radius: 8px;
    margin-bottom: 10px;
}

.radio-option input {
    width: auto;
}

.radio-option label {
    margin: 0;
    cursor: pointer;
}

.location-box {
    margin-top: 18px;
    padding: 17px;
    border: 1px solid #f0c7aa;
    background: #fff9f5;
    border-radius: 10px;
}

.location-description {
    font-size: 13px;
    color: #666;
    line-height: 1.6;
    margin-bottom: 12px;
}

.location-btn {
    width: 100%;
    background: #263238;
    color: white;
    border: none;
    padding: 13px;
    border-radius: 8px;
    font-size: 15px;
    font-weight: bold;
    cursor: pointer;
}

.location-btn:hover {
    background: #37474f;
}

.location-btn:disabled {
    opacity: .6;
    cursor: not-allowed;
}

.location-status {
    margin-top: 12px;
    font-size: 13px;
    line-height: 1.6;
    font-weight: 600;
}

.location-status.success {
    color: #16803c;
}

.location-status.failed {
    color: #b42318;
}

.location-status.waiting {
    color: #b36b00;
}

.coordinates {
    display: none;
    margin-top: 10px;
    font-size: 12px;
    color: #555;
    word-break: break-all;
}

.summary-row {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    margin: 15px 0;
}

.total {
    border-top: 1px solid #eee;
    padding-top: 18px;
    font-size: 19px;
    font-weight: bold;
}

.btn {
    width: 100%;
    background: #e85d04;
    color: white;
    border: none;
    padding: 15px;
    border-radius: 9px;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
    margin-top: 15px;
}

.btn:hover {
    background: #c94d00;
}

.btn:disabled {
    opacity: .6;
    cursor: not-allowed;
}

.error {
    background: #ffe5e5;
    color: #b42318;
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.success {
    max-width: 600px;
    margin: 70px auto;
    text-align: center;
}

.success-icon {
    font-size: 55px;
    margin-bottom: 15px;
}

.success h1 {
    color: #16803c;
}

.success p {
    margin: 15px 0;
    line-height: 1.6;
}

.back-link {
    display: inline-block;
    margin-top: 20px;
    background: #e85d04;
    color: white;
    padding: 13px 22px;
    border-radius: 8px;
    text-decoration: none;
}

.track-link {
    background: #16803c;
    display: block;
    margin: 22px auto 0;
    max-width: 340px;
    font-size: 16px;
    font-weight: bold;
}

.track-link:hover {
    background: #116b31;
}

.home-button {
    display: block;
    max-width: 220px;
    margin: 12px auto 0;
}

.empty {
    text-align: center;
    padding: 50px 20px;
}

.payment-info {
    color: #777;
    font-size: 13px;
    margin-top: 12px;
    line-height: 1.6;
}

@media(max-width: 750px) {

    .checkout-grid {
        grid-template-columns: 1fr;
    }

    header {
        padding: 18px 5%;
    }

}

</style>

</head>

<body>

<header>

    <div class="logo">
        🍴 Trice Kitchen
    </div>

    <a href="cart.php">
        ← <?= e(t('back')) ?>
    </a>

</header>

<div class="container">

<?php if ($successOrder): ?>

    <div class="card success">

        <div class="success-icon">✅</div>

        <h1><?= e(t('success')) ?></h1>

        <p>
            <?= e(t('order_no')) ?>:
            <strong>
                <?= e($successOrder['order_number']) ?>
            </strong>
        </p>

        <p><?= e(t('pending')) ?></p>

        <p>
            <?= e(t('total')) ?>:
            <strong>
                TSHS <?= number_format(
                    (float)$successOrder['total_amount']
                ) ?>
            </strong>
        </p>

        <?php if (!empty($_SESSION['tracking_order_id'])): ?>
            <a href="track_order.php" class="back-link track-link">
                <?= e(t('track_order')) ?>
            </a>
        <?php endif; ?>

        <a href="index.php" class="back-link home-button">
            <?= e(t('home')) ?>
        </a>

    </div>

<?php elseif (empty($cart)): ?>

    <div class="card empty">

        <h2><?= e(t('empty')) ?></h2>

        <a href="index.php" class="back-link">
            <?= e(t('home')) ?>
        </a>

    </div>

<?php else: ?>

    <h1><?= e(t('title')) ?></h1>

    <?php if ($error): ?>

        <div class="error">
            <?= e($error) ?>
        </div>

    <?php endif; ?>

    <form
        method="POST"
        action="checkout.php"
        id="checkoutForm"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e($_SESSION['checkout_csrf']) ?>"
        >

        <!-- GPS COORDINATES -->

        <input
            type="hidden"
            name="customer_latitude"
            id="customerLatitude"
            value="<?= e($_POST['customer_latitude'] ?? '') ?>"
        >

        <input
            type="hidden"
            name="customer_longitude"
            id="customerLongitude"
            value="<?= e($_POST['customer_longitude'] ?? '') ?>"
        >

        <div class="checkout-grid">

            <!-- LEFT COLUMN -->

            <div>

                <!-- CUSTOMER INFORMATION -->

                <div class="card">

                    <h2><?= e(t('customer')) ?></h2>

                    <label><?= e(t('fullname')) ?></label>

                    <input
                        type="text"
                        name="fullname"
                        required
                        maxlength="150"
                        value="<?= e($_POST['fullname'] ?? '') ?>"
                    >

                    <label><?= e(t('phone')) ?></label>

                    <input
                        type="tel"
                        name="phone"
                        required
                        maxlength="20"
                        placeholder="07XXXXXXXX"
                        value="<?= e($_POST['phone'] ?? '') ?>"
                    >

                </div>

                <!-- SERVICE TYPE -->

                <div class="card">

                    <h2><?= e(t('service')) ?></h2>

                    <div class="radio-option">

                        <input
                            type="radio"
                            name="service_type"
                            id="delivery"
                            value="delivery"
                            <?= (
                                $_POST['service_type'] ?? 'delivery'
                            ) === 'delivery' ? 'checked' : '' ?>
                        >

                        <label for="delivery">
                            <?= e(t('delivery')) ?>
                        </label>

                    </div>

                    <div class="radio-option">

                        <input
                            type="radio"
                            name="service_type"
                            id="pickup"
                            value="pickup"
                            <?= (
                                $_POST['service_type'] ?? ''
                            ) === 'pickup' ? 'checked' : '' ?>
                        >

                        <label for="pickup">
                            <?= e(t('pickup')) ?>
                        </label>

                    </div>

                    <div id="addressBox">

                        <label><?= e(t('address')) ?></label>

                        <textarea
                            name="delivery_address"
                            id="deliveryAddress"
                            rows="3"
                        ><?= e($_POST['delivery_address'] ?? '') ?></textarea>

                        <!-- GPS LOCATION -->

                        <div class="location-box" id="locationBox">

                            <p class="location-description">
                                <?= e(t('location_help')) ?>
                            </p>

                            <button
                                type="button"
                                class="location-btn"
                                id="getLocationBtn"
                            >
                                <?= e(t('get_location')) ?>
                            </button>

                            <div
                                id="locationStatus"
                                class="location-status"
                                aria-live="polite"
                            ></div>

                            <div
                                id="coordinates"
                                class="coordinates"
                            ></div>

                        </div>

                    </div>

                    <label><?= e(t('instructions')) ?></label>

                    <textarea
                        name="special_instructions"
                        rows="3"
                    ><?= e($_POST['special_instructions'] ?? '') ?></textarea>

                </div>

                <!-- PAYMENT METHOD -->

                <div class="card">

                    <h2><?= e(t('payment')) ?></h2>

                    <?php foreach ($paymentOptions as $value => $label): ?>

                        <div class="radio-option">

                            <input
                                type="radio"
                                name="payment_method"
                                id="<?= e($value) ?>"
                                value="<?= e($value) ?>"
                                <?= (
                                    $_POST['payment_method'] ?? 'cash'
                                ) === $value ? 'checked' : '' ?>
                            >

                            <label for="<?= e($value) ?>">
                                <?= e(t($label)) ?>
                            </label>

                        </div>

                    <?php endforeach; ?>

                    <p class="payment-info">
                        <?= e(t('payment_info')) ?>
                    </p>

                </div>

            </div>

            <!-- RIGHT COLUMN -->

            <div>

                <div class="card">

                    <h2><?= e(t('summary')) ?></h2>

                    <div class="summary-row">

                        <span><?= e(t('subtotal')) ?></span>

                        <strong>
                            TSHS <?= number_format($cartSubtotal) ?>
                        </strong>

                    </div>

                    <div class="summary-row">

                        <span><?= e(t('delivery_fee')) ?></span>

                        <strong>
                            TSHS <?= number_format($cartDeliveryFee) ?>
                        </strong>

                    </div>

                    <div class="summary-row total">

                        <span><?= e(t('total')) ?></span>

                        <strong>
                            TSHS <?= number_format($cartTotal) ?>
                        </strong>

                    </div>

                    <button
                        type="submit"
                        class="btn"
                        id="submitOrder"
                    >
                        <?= e(t('submit')) ?>
                    </button>

                </div>

            </div>

        </div>

    </form>

<?php endif; ?>

</div>

<script>

/* =========================
   DELIVERY ADDRESS
========================= */

const deliveryRadio = document.getElementById('delivery');
const pickupRadio = document.getElementById('pickup');

const addressBox = document.getElementById('addressBox');
const deliveryAddress = document.getElementById('deliveryAddress');

const locationBox = document.getElementById('locationBox');
const getLocationBtn = document.getElementById('getLocationBtn');
const locationStatus = document.getElementById('locationStatus');
const coordinatesBox = document.getElementById('coordinates');

const latitudeInput = document.getElementById('customerLatitude');
const longitudeInput = document.getElementById('customerLongitude');

const checkoutForm = document.getElementById('checkoutForm');
const submitOrder = document.getElementById('submitOrder');

const messages = {
    required: <?= json_encode(t('location_required')) ?>,
    getting: <?= json_encode(t('getting_location')) ?>,
    success: <?= json_encode(t('location_success')) ?>,
    failed: <?= json_encode(t('location_error')) ?>,
    button: <?= json_encode(t('get_location')) ?>,
    processing: <?= json_encode(
        $language === 'en' ? 'Processing...' : 'Inatuma oda...'
    ) ?>
};

let locationObtained = (
    latitudeInput &&
    longitudeInput &&
    latitudeInput.value !== '' &&
    longitudeInput.value !== ''
);

function updateLocationStatus(message, type) {

    if (!locationStatus) {
        return;
    }

    locationStatus.textContent = message;

    locationStatus.className = 'location-status ' + type;

}

function updateAddressField() {

    if (!deliveryRadio || !pickupRadio) {
        return;
    }

    const isDelivery = deliveryRadio.checked;

    addressBox.style.display = isDelivery ? 'block' : 'none';

    deliveryAddress.required = isDelivery;

    if (locationBox) {
        locationBox.style.display = isDelivery ? 'block' : 'none';
    }

    /*
     * Pickup does not require GPS.
     */

    if (!isDelivery) {

        latitudeInput.value = '';
        longitudeInput.value = '';

        locationObtained = false;

        updateLocationStatus('', '');

    } else if (locationObtained) {

        updateLocationStatus(messages.success, 'success');

    }

}

if (deliveryRadio && pickupRadio) {

    deliveryRadio.addEventListener('change', updateAddressField);

    pickupRadio.addEventListener('change', updateAddressField);

    updateAddressField();

}

/* =========================
   GET CUSTOMER GPS LOCATION
========================= */

if (getLocationBtn) {

    getLocationBtn.addEventListener('click', function() {

        if (!navigator.geolocation) {

            updateLocationStatus(
                messages.failed,
                'failed'
            );

            return;

        }

        getLocationBtn.disabled = true;

        getLocationBtn.textContent = messages.getting;

        updateLocationStatus(
            messages.getting,
            'waiting'
        );

        /*
         * Clear old coordinates before requesting
         * a fresh location.
         */

        latitudeInput.value = '';
        longitudeInput.value = '';

        locationObtained = false;

        coordinatesBox.style.display = 'none';

        navigator.geolocation.getCurrentPosition(

            function(position) {

                const latitude = position.coords.latitude;

                const longitude = position.coords.longitude;

                latitudeInput.value = latitude;

                longitudeInput.value = longitude;

                locationObtained = true;

                updateLocationStatus(
                    messages.success,
                    'success'
                );

                coordinatesBox.textContent =
                    'Latitude: ' + latitude +
                    ' | Longitude: ' + longitude;

                coordinatesBox.style.display = 'block';

                getLocationBtn.disabled = false;

                getLocationBtn.textContent = messages.button;

            },

            function(error) {

                console.error('GPS Error:', error);

                locationObtained = false;

                latitudeInput.value = '';
                longitudeInput.value = '';

                let errorMessage = messages.failed;

                if (error.code === error.PERMISSION_DENIED) {
                    errorMessage = messages.failed;
                }

                updateLocationStatus(
                    errorMessage,
                    'failed'
                );

                getLocationBtn.disabled = false;

                getLocationBtn.textContent = messages.button;

            },

            {
                enableHighAccuracy: true,
                timeout: 20000,
                maximumAge: 0
            }

        );

    });

}

/* =========================
   PREVENT INVALID SUBMISSION
========================= */

if (checkoutForm && submitOrder) {

    checkoutForm.addEventListener('submit', function(event) {

        if (deliveryRadio && deliveryRadio.checked) {

            if (
                !locationObtained ||
                latitudeInput.value === '' ||
                longitudeInput.value === ''
            ) {

                event.preventDefault();

                updateLocationStatus(
                    messages.required,
                    'failed'
                );

                if (getLocationBtn) {
                    getLocationBtn.scrollIntoView({
                        behavior: 'smooth',
                        block: 'center'
                    });
                }

                return;

            }

        }

        submitOrder.disabled = true;

        submitOrder.textContent = messages.processing;

    });

}

/* =========================
   CLEAR LOCAL CART AFTER SUCCESS
========================= */

const urlParams = new URLSearchParams(
    window.location.search
);

if (urlParams.has('success')) {

    localStorage.removeItem('trice_cart');

}

</script>

</body>
</html>