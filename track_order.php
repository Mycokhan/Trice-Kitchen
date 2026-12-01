<?php
session_start();
require_once "config.php";

/* =====================================================
   SECURITY HEADERS
===================================================== */
header("X-Content-Type-Options: nosniff");
header("Referrer-Policy: strict-origin-when-cross-origin");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

/* =====================================================
   HELPERS
===================================================== */
function h($value)
{
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function jsonResponse($data, $status = 200)
{
    http_response_code($status);
    header("Content-Type: application/json; charset=UTF-8");
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function orderStatusLabel($status)
{
    $labels = [
        "pending" => "Inasubiri kuthibitishwa",
        "confirmed" => "Imethibitishwa",
        "preparing" => "Inaandaliwa",
        "ready" => "Iko tayari",
        "out_for_delivery" => "Ipo njiani",
        "delivered" => "Imefikishwa",
        "cancelled" => "Imefutwa"
    ];

    return $labels[$status] ?? $status;
}

if (empty($_SESSION["track_csrf"])) {
    $_SESSION["track_csrf"] = bin2hex(random_bytes(32));
}

/* =====================================================
   STOP TRACKING
   This only clears the selected tracking order. It does
   not log the customer out or clear the shopping cart.
===================================================== */
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    ($_POST["action"] ?? "") === "stop_tracking"
) {
    $token = $_POST["csrf_token"] ?? "";

    if (
        empty($_SESSION["track_csrf"]) ||
        !hash_equals($_SESSION["track_csrf"], $token)
    ) {
        http_response_code(403);
        exit("Security verification failed.");
    }

    unset($_SESSION["tracking_order_id"]);
    $_SESSION["track_csrf"] = bin2hex(random_bytes(32));

    header("Location: track_order.php");
    exit;
}

/* =====================================================
   LIVE TRACKING API
===================================================== */
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    ($_POST["action"] ?? "") === "live_location"
) {
    $token = $_SERVER["HTTP_X_CSRF_TOKEN"] ?? "";

    if (
        empty($_SESSION["track_csrf"]) ||
        !hash_equals($_SESSION["track_csrf"], $token)
    ) {
        jsonResponse([
            "success" => false,
            "message" => "Security verification failed."
        ], 403);
    }

    $orderId = (int)($_SESSION["tracking_order_id"] ?? 0);

    if ($orderId <= 0) {
        jsonResponse([
            "success" => false,
            "message" => "Tafadhali chagua oda unayotaka kufuatilia."
        ], 401);
    }

    try {
        $stmt = $conn->prepare("
            SELECT
                o.id,
                o.order_number,
                o.customer_name,
                o.customer_phone,
                o.service_type,
                o.delivery_address,
                o.customer_latitude,
                o.customer_longitude,
                o.order_status,
                o.payment_status,
                d.id AS delivery_id,
                d.delivery_status,
                d.delivery_person_id,
                dp.fullname AS driver_name,
                dp.phone AS driver_phone
            FROM orders o
            LEFT JOIN deliveries d ON d.order_id = o.id
            LEFT JOIN delivery_personnel dp
                ON dp.id = d.delivery_person_id
            WHERE o.id = ?
            LIMIT 1
        ");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            unset($_SESSION["tracking_order_id"]);
            jsonResponse([
                "success" => false,
                "message" => "Oda haijapatikana."
            ], 404);
        }

        /* Get the latest GPS point shared by the assigned driver. */
        $driverLocation = null;

        if (
            !empty($order["delivery_id"]) &&
            in_array(
                $order["delivery_status"],
                ["picked_up", "on_the_way", "delivered"],
                true
            )
        ) {
            $locationStmt = $conn->prepare("
                SELECT latitude, longitude, recorded_at
                FROM delivery_tracking
                WHERE delivery_id = ?
                ORDER BY id DESC
                LIMIT 1
            ");
            $locationStmt->execute([$order["delivery_id"]]);
            $location = $locationStmt->fetch(PDO::FETCH_ASSOC);

            if ($location) {
                $driverLocation = [
                    "latitude" => (float)$location["latitude"],
                    "longitude" => (float)$location["longitude"],
                    "recorded_at" => $location["recorded_at"]
                ];
            }
        }

        $destination = null;

        if (
            $order["customer_latitude"] !== null &&
            $order["customer_longitude"] !== null &&
            $order["customer_latitude"] !== "" &&
            $order["customer_longitude"] !== ""
        ) {
            $destination = [
                "latitude" => (float)$order["customer_latitude"],
                "longitude" => (float)$order["customer_longitude"]
            ];
        }

        /* Fetch the latest customer-facing notifications for this order. */
        $notificationStmt = $conn->prepare("
            SELECT id, message_sw, message_en, notification_type, created_at
            FROM notifications
            WHERE order_id = ?
              AND status IN ('pending', 'sent')
            ORDER BY id DESC
            LIMIT 10
        ");
        $notificationStmt->execute([$orderId]);
        $notifications = $notificationStmt->fetchAll(PDO::FETCH_ASSOC);

        jsonResponse([
            "success" => true,
            "notifications" => $notifications,
            "order" => [
                "order_number" => $order["order_number"],
                "customer_name" => $order["customer_name"],
                "service_type" => $order["service_type"],
                "delivery_address" => $order["delivery_address"],
                "order_status" => $order["order_status"],
                "payment_status" => $order["payment_status"],
                "delivery_status" => $order["delivery_status"]
            ],
            "destination" => $destination,
            "driver" => [
                "name" => $order["driver_name"] ?: null,
                "phone" => $order["driver_phone"] ?: null,
                "location" => $driverLocation
            ]
        ]);
    } catch (PDOException $e) {
        error_log("Customer tracking error: " . $e->getMessage());
        jsonResponse([
            "success" => false,
            "message" => "Imeshindikana kupata taarifa za oda kwa sasa."
        ], 500);
    }
}

/* =====================================================
   MANUAL ORDER VERIFICATION
   Customers arriving from checkout.php already have
   tracking_order_id in their session and skip this form.
===================================================== */
$error = "";

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    !isset($_POST["action"])
) {
    $token = $_POST["csrf_token"] ?? "";

    if (
        empty($_SESSION["track_csrf"]) ||
        !hash_equals($_SESSION["track_csrf"], $token)
    ) {
        $error = "Ombi halijathibitishwa. Tafadhali jaribu tena.";
    } else {
        $orderNumber = trim($_POST["order_number"] ?? "");
        $phone = trim($_POST["phone"] ?? "");

        if ($orderNumber === "" || $phone === "") {
            $error = "Tafadhali jaza Order Number na namba ya simu.";
        } else {
            try {
                $stmt = $conn->prepare("
                    SELECT id
                    FROM orders
                    WHERE order_number = ?
                      AND customer_phone = ?
                    LIMIT 1
                ");
                $stmt->execute([$orderNumber, $phone]);
                $order = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($order) {
                    session_regenerate_id(true);
                    $_SESSION["tracking_order_id"] = (int)$order["id"];
                    $_SESSION["track_csrf"] = bin2hex(random_bytes(32));

                    header("Location: track_order.php");
                    exit;
                } else {
                    $error = "Order Number au namba ya simu si sahihi.";
                }
            } catch (PDOException $e) {
                error_log("Order verification error: " . $e->getMessage());
                $error = "Kuna tatizo kwenye database. Jaribu tena.";
            }
        }
    }
}

/* =====================================================
   LOAD SELECTED ORDER FOR THE PAGE
===================================================== */
$trackedOrder = null;

if (!empty($_SESSION["tracking_order_id"])) {
    try {
        $stmt = $conn->prepare("
            SELECT
                order_number,
                customer_name,
                customer_phone,
                service_type,
                delivery_address,
                order_status,
                payment_status,
                customer_latitude,
                customer_longitude
            FROM orders
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([(int)$_SESSION["tracking_order_id"]]);
        $trackedOrder = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$trackedOrder) {
            unset($_SESSION["tracking_order_id"]);
        }
    } catch (PDOException $e) {
        error_log("Tracked order error: " . $e->getMessage());
        $trackedOrder = null;
        $error = "Imeshindikana kufungua taarifa za oda.";
    }
}
?>
<!DOCTYPE html>
<html lang="sw">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Fuatilia Oda | Trice Kitchen</title>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">

<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
    font-family: Arial, sans-serif;
}

body {
    background: #101827;
    color: #fff;
    min-height: 100vh;
}

.container {
    max-width: 1100px;
    margin: auto;
    padding: 25px;
}

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 35px;
}

.logo {
    color: #ff9f1c;
    font-size: 25px;
    font-weight: bold;
    text-decoration: none;
}

.home-link {
    color: #fff;
    text-decoration: none;
    background: #29384e;
    padding: 10px 16px;
    border-radius: 7px;
}

.intro {
    margin-bottom: 25px;
}

.intro h1 {
    margin-bottom: 10px;
    font-size: 30px;
}

.intro p {
    color: #aab6c8;
    line-height: 1.6;
}

.card {
    background: #1b2638;
    border: 1px solid #29384e;
    padding: 25px;
    border-radius: 13px;
    margin-bottom: 22px;
}

.card h2 {
    margin-bottom: 18px;
    font-size: 20px;
}

.form-group {
    margin-bottom: 18px;
}

label {
    display: block;
    margin-bottom: 8px;
    color: #d5deeb;
    font-size: 14px;
}

input {
    width: 100%;
    padding: 14px;
    border-radius: 8px;
    border: 1px solid #34445f;
    background: #101827;
    color: #fff;
    outline: none;
    font-size: 15px;
}

input:focus {
    border-color: #ff9f1c;
}

.primary-btn {
    width: 100%;
    padding: 14px;
    border: none;
    border-radius: 8px;
    background: #ff9f1c;
    color: #111;
    font-weight: bold;
    cursor: pointer;
    font-size: 15px;
}

.primary-btn:hover {
    background: #f08d00;
}

.message {
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.error {
    background: #49252b;
    color: #ffb6bd;
}

.order-details {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 17px;
}

.detail {
    background: #101827;
    padding: 15px;
    border-radius: 9px;
    min-width: 0;
}

.detail span {
    display: block;
    color: #9eacc0;
    font-size: 12px;
    margin-bottom: 8px;
}

.detail strong {
    font-size: 15px;
    overflow-wrap: anywhere;
}

.status {
    color: #ffb13b;
}

.driver-card {
    border-left: 4px solid #16a34a;
}

.call-driver {
    display: inline-block;
    background: #16a34a;
    color: #fff;
    text-decoration: none;
    padding: 13px 20px;
    border-radius: 8px;
    margin-top: 18px;
    font-weight: bold;
}

.call-driver:hover {
    background: #15803d;
}

#map {
    width: 100%;
    height: 450px;
    border-radius: 12px;
    background: #29384e;
    z-index: 1;
}

.map-legend {
    display: flex;
    flex-wrap: wrap;
    gap: 20px;
    margin-top: 15px;
    color: #c3cede;
    font-size: 13px;
}

.legend-item {
    display: flex;
    align-items: center;
    gap: 7px;
}

.legend-dot {
    width: 12px;
    height: 12px;
    border-radius: 50%;
}

.driver-dot {
    background: #2563eb;
}

.customer-dot {
    background: #16a34a;
}

.tracking-message {
    padding: 15px;
    background: #101827;
    border-radius: 8px;
    color: #b9c7d9;
    margin-top: 15px;
    line-height: 1.6;
}

.live-indicator {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: #86efac;
    font-size: 13px;
    margin-bottom: 15px;
}

.live-indicator::before {
    content: "";
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: #22c55e;
    display: inline-block;
    box-shadow: 0 0 8px #22c55e;
}

.notification-list {
    display: grid;
    gap: 10px;
}

.notification-item {
    background: #101827;
    border: 1px solid #34445f;
    border-left: 4px solid #ff9f1c;
    border-radius: 8px;
    padding: 13px 15px;
}

.notification-item p {
    color: #e8eef7;
    line-height: 1.55;
    overflow-wrap: anywhere;
}

.notification-item small {
    display: block;
    color: #8fa0b7;
    margin-top: 7px;
    font-size: 12px;
}

.notification-empty {
    color: #aab6c8;
    line-height: 1.6;
}

.progress-list {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
    gap: 12px;
}

.progress-step {
    background: #101827;
    padding: 14px 10px;
    border-radius: 9px;
    border: 1px solid #34445f;
    text-align: center;
    color: #8492a7;
    font-size: 13px;
}

.progress-step .step-icon {
    display: block;
    font-size: 22px;
    margin-bottom: 8px;
}

.progress-step.completed {
    border-color: #16a34a;
    color: #86efac;
}

.progress-step.current {
    border-color: #ff9f1c;
    color: #ffb13b;
}

.stop-btn {
    display: block;
    width: 100%;
    text-align: center;
    color: #fff;
    background: #e63946;
    padding: 14px 16px;
    border: none;
    border-radius: 7px;
    margin-top: 18px;
    font-size: 14px;
    font-weight: bold;
    cursor: pointer;
}

.stop-btn:hover {
    background: #c92e3b;
}

footer {
    text-align: center;
    color: #748197;
    padding: 30px 10px;
    font-size: 13px;
}

@media (max-width: 600px) {
    .container {
        padding: 15px;
    }

    .intro h1 {
        font-size: 25px;
    }

    .card {
        padding: 17px;
    }

    #map {
        height: 350px;
    }

    .progress-list {
        grid-template-columns: repeat(2, 1fr);
    }
}
</style>
</head>

<body>
<div class="container">

    <div class="header">
        <a href="index.php" class="logo">🍽️ Trice Kitchen</a>
        <a href="index.php" class="home-link">← Rudi Home</a>
    </div>

    <div class="intro">
        <h1>📍 Fuatilia Oda Yako</h1>
        <p>Fuatilia maendeleo ya oda yako na uone mahali delivery person alipo kwenye ramani.</p>
    </div>

    <?php if ($error): ?>
        <div class="message error"><?= h($error) ?></div>
    <?php endif; ?>

    <?php if (!$trackedOrder): ?>

        <div class="card">
            <h2>🔍 Tafuta Oda Yako</h2>
            <p style="color:#aab6c8;line-height:1.6;margin-bottom:20px;">
                Tumia Order Number na namba ya simu uliyotumia wakati wa kuagiza.
            </p>

            <form method="POST" action="track_order.php">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION["track_csrf"]) ?>">

                <div class="form-group">
                    <label>Order Number</label>
                    <input type="text" name="order_number" placeholder="Mfano: TK261111050308519" maxlength="100" required>
                </div>

                <div class="form-group">
                    <label>Namba ya Simu</label>
                    <input type="tel" name="phone" placeholder="Ingiza namba uliyotumia kuagiza" maxlength="30" required>
                </div>

                <button type="submit" class="primary-btn">🔍 Tafuta Oda Yangu</button>
            </form>
        </div>

    <?php else: ?>

        <div class="card">
            <h2>📦 Taarifa za Oda</h2>

            <div class="order-details">
                <div class="detail">
                    <span>Order Number</span>
                    <strong><?= h($trackedOrder["order_number"]) ?></strong>
                </div>

                <div class="detail">
                    <span>Jina la Mteja</span>
                    <strong><?= h($trackedOrder["customer_name"]) ?></strong>
                </div>

                <div class="detail">
                    <span>Hali ya Oda</span>
                    <strong class="status" id="order-status"><?= h(orderStatusLabel($trackedOrder["order_status"])) ?></strong>
                </div>

                <div class="detail">
                    <span>Aina ya Huduma</span>
                    <strong><?= h(ucfirst($trackedOrder["service_type"])) ?></strong>
                </div>

                <div class="detail">
                    <span>Hali ya Malipo</span>
                    <strong id="payment-status"><?= h(ucfirst($trackedOrder["payment_status"])) ?></strong>
                </div>

                <div class="detail">
                    <span>Delivery Address</span>
                    <strong><?= h($trackedOrder["delivery_address"] ?: "Haijawekwa") ?></strong>
                </div>
            </div>
        </div>

        <div class="card">
            <h2>🔔 Taarifa za Oda Yako</h2>
            <div id="order-notifications" class="notification-list">
                <p class="notification-empty">Inatafuta taarifa za oda yako...</p>
            </div>
        </div>

        <div class="card">
            <h2>📋 Maendeleo ya Oda Yako</h2>

            <div class="progress-list" id="order-progress">
                <div class="progress-step" data-status="pending"><span class="step-icon">📝</span>Oda Imepokelewa</div>
                <div class="progress-step" data-status="confirmed"><span class="step-icon">✅</span>Imethibitishwa</div>
                <div class="progress-step" data-status="preparing"><span class="step-icon">👨‍🍳</span>Inaandaliwa</div>
                <div class="progress-step" data-status="ready"><span class="step-icon">📦</span>Iko Tayari</div>
                <div class="progress-step" data-status="out_for_delivery"><span class="step-icon">🛵</span>Ipo Njiani</div>
                <div class="progress-step" data-status="delivered"><span class="step-icon">🏠</span>Imefikishwa</div>
            </div>

            <div id="cancelled-message" style="display:none;background:#49252b;color:#ffb6bd;padding:15px;border-radius:8px;margin-top:15px;">
                Oda hii imefutwa.
            </div>
        </div>

        <?php if ($trackedOrder["service_type"] === "delivery"): ?>

            <div class="card driver-card">
                <h2>🛵 Taarifa za Delivery Person</h2>

                <div class="order-details">
                    <div class="detail">
                        <span>Jina la Delivery Person</span>
                        <strong id="driver-name">Inasubiri kupangiwa...</strong>
                    </div>

                    <div class="detail">
                        <span>Namba ya Simu</span>
                        <strong id="driver-phone">Haijapatikana</strong>
                    </div>
                </div>

                <a href="#" id="call-driver" class="call-driver" style="display:none;">📞 Mpigie Delivery Person</a>
            </div>

            <div class="card">
                <div class="live-indicator">LIVE DELIVERY TRACKING</div>
                <h2>🗺️ Ramani ya Delivery</h2>

                <div id="map"></div>

                <div class="map-legend">
                    <div class="legend-item"><span class="legend-dot driver-dot"></span>Delivery Person</div>
                    <div class="legend-item"><span class="legend-dot customer-dot"></span>Eneo lako</div>
                </div>

                <div class="tracking-message" id="tracking-message">
                    Inatafuta taarifa za location...
                </div>

                <div class="order-details" style="margin-top:15px;">
                    <div class="detail">
                        <span>Umbali uliobaki</span>
                        <strong id="remaining-distance">Inasubiri location...</strong>
                    </div>
                    <div class="detail">
                        <span>Muda wa kufika</span>
                        <strong id="remaining-time">Inasubiri location...</strong>
                    </div>
                </div>
            </div>

        <?php else: ?>

            <div class="card">
                <h2>Pickup Order</h2>
                <p style="color:#aab6c8;line-height:1.7;">
                    Oda yako ni ya kujichukulia (Pickup). Ramani ya delivery haitahitajika.
                    Tafadhali fuatilia mabadiliko ya hali ya oda yako.
                </p>
            </div>

        <?php endif; ?>

        <form method="POST" action="track_order.php" onsubmit="return confirm('Una uhakika unataka kuacha kufuatilia oda hii?');">
            <input type="hidden" name="action" value="stop_tracking">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION["track_csrf"]) ?>">
            <button type="submit" class="stop-btn">✖ Acha Kufuatilia Oda / Fuatilia Oda Nyingine</button>
        </form>

    <?php endif; ?>

    <footer>© <?= date("Y") ?> Trice Kitchen. All Rights Reserved.</footer>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<?php if ($trackedOrder && $trackedOrder["service_type"] === "delivery"): ?>
<script>
"use strict";

const csrfToken = <?= json_encode($_SESSION["track_csrf"]) ?>;

let map = null;
let driverMarker = null;
let customerMarker = null;
let routeLine = null;
let destination = null;
let lastRouteRequest = 0;
let refreshTimer = null;
let trackingStopped = false;

const trackingMessage = document.getElementById("tracking-message");
const orderStatusElement = document.getElementById("order-status");
const paymentStatusElement = document.getElementById("payment-status");
const distanceElement = document.getElementById("remaining-distance");
const timeElement = document.getElementById("remaining-time");

/* Create the map. It will initially be centered on the customer's saved GPS point. */
function initializeMap() {
    map = L.map("map").setView([-6.3690, 34.8888], 6);

    L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
        maxZoom: 19,
        attribution: "&copy; OpenStreetMap contributors"
    }).addTo(map);
}

function createMarkerIcon(emoji, background) {
    return L.divIcon({
        className: "",
        html: `<div style="
            background:${background};
            width:40px;
            height:40px;
            border-radius:50%;
            border:3px solid white;
            display:flex;
            align-items:center;
            justify-content:center;
            font-size:20px;
            box-shadow:0 2px 10px #0008;
        ">${emoji}</div>`,
        iconSize: [40, 40],
        iconAnchor: [20, 20]
    });
}

const driverIcon = createMarkerIcon("🛵", "#2563eb");
const customerIcon = createMarkerIcon("🏠", "#16a34a");

function validCoordinates(lat, lng) {
    return Number.isFinite(lat) &&
        Number.isFinite(lng) &&
        lat >= -90 && lat <= 90 &&
        lng >= -180 && lng <= 180;
}

/* Show customer's destination even before the driver starts sharing GPS. */
function showDestination(data) {
    if (!data) {
        trackingMessage.textContent = "GPS ya eneo lako haikupatikana kwenye oda hii.";
        return;
    }

    const lat = Number(data.latitude);
    const lng = Number(data.longitude);

    if (!validCoordinates(lat, lng)) return;

    destination = [lat, lng];

    if (!customerMarker) {
        customerMarker = L.marker(destination, {icon: customerIcon})
            .addTo(map)
            .bindPopup("🏠 Eneo lako la kupokea oda");
        map.setView(destination, 15);
    } else {
        customerMarker.setLatLng(destination);
    }
}

function updateDriverInformation(driver) {
    const nameElement = document.getElementById("driver-name");
    const phoneElement = document.getElementById("driver-phone");
    const callButton = document.getElementById("call-driver");

    if (!driver || !driver.name) {
        nameElement.textContent = "Bado hajapangiwa";
    } else {
        nameElement.textContent = driver.name;
    }

    if (driver && driver.phone) {
        phoneElement.textContent = driver.phone;

        /* Keep only characters accepted in a telephone link. */
        const safePhone = String(driver.phone).replace(/[^\d+]/g, "");
        callButton.href = "tel:" + safePhone;
        callButton.style.display = "inline-block";
    } else {
        phoneElement.textContent = "Haijapatikana";
        callButton.style.display = "none";
        callButton.removeAttribute("href");
    }
}

function renderOrderNotifications(items) {
    const container = document.getElementById("order-notifications");
    if (!container) return;

    container.replaceChildren();

    if (!Array.isArray(items) || items.length === 0) {
        const empty = document.createElement("p");
        empty.className = "notification-empty";
        empty.textContent = "Bado hakuna taarifa mpya za oda hii.";
        container.appendChild(empty);
        return;
    }

    items.forEach(item => {
        const wrapper = document.createElement("div");
        wrapper.className = "notification-item";

        const message = document.createElement("p");
        message.textContent = item.message_sw || item.message_en || "Taarifa mpya ya oda.";

        const date = document.createElement("small");
        date.textContent = item.created_at
            ? new Date(String(item.created_at).replace(" ", "T")).toLocaleString()
            : "";

        wrapper.appendChild(message);
        wrapper.appendChild(date);
        container.appendChild(wrapper);
    });
}

function updateOrderProgress(status) {
    const steps = [
        "pending",
        "confirmed",
        "preparing",
        "ready",
        "out_for_delivery",
        "delivered"
    ];

    const currentIndex = steps.indexOf(status);
    const progressSteps = document.querySelectorAll(".progress-step");
    const cancelledMessage = document.getElementById("cancelled-message");

    cancelledMessage.style.display = status === "cancelled" ? "block" : "none";

    progressSteps.forEach((step, index) => {
        step.classList.remove("completed", "current");

        if (status === "cancelled" || currentIndex < 0) return;

        if (index < currentIndex) {
            step.classList.add("completed");
        } else if (index === currentIndex) {
            step.classList.add("current");
        }
    });
}

function getOrderStatusLabel(status) {
    const labels = {
        pending: "Inasubiri kuthibitishwa",
        confirmed: "Imethibitishwa",
        preparing: "Inaandaliwa",
        ready: "Iko tayari",
        out_for_delivery: "Ipo njiani",
        delivered: "Imefikishwa",
        cancelled: "Imefutwa"
    };

    return labels[status] || status;
}

/* Straight-line fallback used only if the road-routing service is unavailable. */
function showApproximateDistance(driverPosition) {
    if (!destination || !driverPosition) return;

    const earthRadius = 6371000;
    const toRadians = value => value * Math.PI / 180;

    const lat1 = toRadians(driverPosition.latitude);
    const lat2 = toRadians(destination[0]);
    const deltaLat = toRadians(destination[0] - driverPosition.latitude);
    const deltaLng = toRadians(destination[1] - driverPosition.longitude);

    const a = Math.sin(deltaLat / 2) ** 2 +
        Math.cos(lat1) * Math.cos(lat2) *
        Math.sin(deltaLng / 2) ** 2;

    const distance = earthRadius * 2 *
        Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));

    distanceElement.textContent =
        distance >= 1000
            ? (distance / 1000).toFixed(2) + " km (mstari wa moja kwa moja)"
            : Math.round(distance) + " m (mstari wa moja kwa moja)";

    /* This is only a rough estimate, not a guaranteed arrival time. */
    const estimatedMinutes = Math.ceil((distance / 1000) / 25 * 60);
    timeElement.textContent = estimatedMinutes + " min (makadirio)";
}

async function updateRoute(driverPosition) {
    if (!destination || !driverPosition) return;

    const now = Date.now();
    if (lastRouteRequest && now - lastRouteRequest < 20000) return;
    lastRouteRequest = now;

    const start = driverPosition.longitude + "," + driverPosition.latitude;
    const end = destination[1] + "," + destination[0];

    const url =
        "https://router.project-osrm.org/route/v1/driving/" +
        start + ";" + end +
        "?overview=full&geometries=geojson";

    try {
        const response = await fetch(url);

        if (!response.ok) throw new Error("Route service error");

        const result = await response.json();

        if (result.code !== "Ok" || !result.routes || !result.routes.length) {
            throw new Error("Route haijapatikana");
        }

        const route = result.routes[0];
        const distance = route.distance;
        const minutes = Math.ceil(route.duration / 60);

        distanceElement.textContent =
            distance >= 1000
                ? (distance / 1000).toFixed(2) + " km"
                : Math.round(distance) + " m";

        timeElement.textContent =
            minutes < 1 ? "Chini ya dakika 1" : minutes + " dakika";

        const routePoints = route.geometry.coordinates.map(point => [
            point[1],
            point[0]
        ]);

        if (routeLine) map.removeLayer(routeLine);

        routeLine = L.polyline(routePoints, {
            color: "#ff9f1c",
            weight: 5,
            opacity: 0.85
        }).addTo(map);

        const bounds = L.latLngBounds(routePoints);

        if (customerMarker) bounds.extend(customerMarker.getLatLng());
        if (driverMarker) bounds.extend(driverMarker.getLatLng());

        map.fitBounds(bounds, {
            padding: [40, 40],
            maxZoom: 16
        });

        trackingMessage.textContent =
            "🟢 Location ya delivery person inapatikana. Njia na muda ni makadirio kulingana na barabara.";

    } catch (error) {
        console.warn("Route error:", error);
        showApproximateDistance(driverPosition);
        trackingMessage.textContent =
            "Location ya dereva inapatikana. Huduma ya njia za barabara haipatikani kwa sasa; umbali unaoonekana ni wa makadirio.";
    }
}

async function updateDriverLocation(data) {
    if (!data) {
        trackingMessage.textContent =
            "Dereva amepangiwa, lakini bado hajaanza kushare location. Ramani inaonyesha eneo lako.";
        return;
    }

    const lat = Number(data.latitude);
    const lng = Number(data.longitude);

    if (!validCoordinates(lat, lng)) return;

    const position = [lat, lng];

    if (!driverMarker) {
        driverMarker = L.marker(position, {icon: driverIcon})
            .addTo(map)
            .bindPopup("🛵 Delivery Person");
    } else {
        driverMarker.setLatLng(position);
    }

    const recordedAt = data.recorded_at
        ? new Date(String(data.recorded_at).replace(" ", "T")).toLocaleString()
        : "Haijulikani";

    trackingMessage.textContent =
        "🟢 Location ya delivery person inapatikana. Ilisasishwa: " + recordedAt;

    await updateRoute({
        latitude: lat,
        longitude: lng
    });
}

async function refreshTracking() {
    if (trackingStopped) return;

    try {
        const response = await fetch("track_order.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded",
                "X-CSRF-TOKEN": csrfToken
            },
            body: "action=live_location",
            cache: "no-store"
        });

        const responseText = await response.text();
        let result;

        try {
            result = JSON.parse(responseText);
        } catch (parseError) {
            throw new Error("Server haijarudisha JSON sahihi.");
        }

        if (!response.ok || !result.success) {
            trackingMessage.textContent =
                result.message || "Imeshindikana kupata taarifa za oda.";
            return;
        }

        orderStatusElement.textContent =
            getOrderStatusLabel(result.order.order_status);

        paymentStatusElement.textContent =
            result.order.payment_status;

        updateOrderProgress(result.order.order_status);
        renderOrderNotifications(result.notifications || []);
        showDestination(result.destination);
        updateDriverInformation(result.driver);

        if (
            result.order.delivery_status === "delivered" ||
            result.order.order_status === "delivered"
        ) {
            trackingMessage.textContent =
                "✓ Oda yako imefikishwa. Asante kwa kutumia Trice Kitchen!";

            distanceElement.textContent = "Imefika";
            timeElement.textContent = "Imekamilika";
            trackingStopped = true;

            if (refreshTimer) clearInterval(refreshTimer);
            return;
        }

        if (result.order.order_status === "cancelled") {
            trackingMessage.textContent =
                "Oda hii imefutwa. Tafadhali wasiliana na Trice Kitchen.";

            trackingStopped = true;
            if (refreshTimer) clearInterval(refreshTimer);
            return;
        }

        await updateDriverLocation(result.driver.location);

    } catch (error) {
        console.error("Tracking error:", error);
        trackingMessage.textContent =
            "Tatizo la internet. Tunajaribu kuunganisha tena...";
    }
}

/* Start tracking and refresh the information every five seconds. */
initializeMap();
refreshTracking();

refreshTimer = setInterval(refreshTracking, 5000);

/* Leaflet sometimes needs a size refresh after the page has rendered. */
setTimeout(() => {
    if (map) map.invalidateSize();
}, 500);
</script>
<?php endif; ?>

<?php if ($trackedOrder && $trackedOrder["service_type"] !== "delivery"): ?>
<script>
"use strict";
const pickupTrackCsrf = <?= json_encode($_SESSION["track_csrf"]) ?>;
const pickupNotifications = document.getElementById("order-notifications");
const pickupStatus = document.getElementById("order-status");
const pickupPayment = document.getElementById("payment-status");
const pickupProgress = document.getElementById("order-progress");
let pickupPollingStopped = false;

function renderPickupNotifications(items) {
    if (!pickupNotifications) return;
    pickupNotifications.replaceChildren();

    if (!Array.isArray(items) || items.length === 0) {
        const empty = document.createElement("p");
        empty.className = "notification-empty";
        empty.textContent = "Bado hakuna taarifa mpya za oda hii.";
        pickupNotifications.appendChild(empty);
        return;
    }

    items.forEach(item => {
        const box = document.createElement("div");
        box.className = "notification-item";
        const message = document.createElement("p");
        message.textContent = item.message_sw || item.message_en || "Taarifa mpya ya oda.";
        const date = document.createElement("small");
        date.textContent = item.created_at
            ? new Date(String(item.created_at).replace(" ", "T")).toLocaleString()
            : "";
        box.append(message, date);
        pickupNotifications.appendChild(box);
    });
}

async function refreshPickupTracking() {
    if (pickupPollingStopped) return;

    try {
        const response = await fetch("track_order.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded",
                "X-CSRF-TOKEN": pickupTrackCsrf
            },
            body: "action=live_location",
            cache: "no-store"
        });
        const result = await response.json();

        if (!response.ok || !result.success) return;

        if (pickupStatus) {
            const labels = {
                pending: "Inasubiri kuthibitishwa",
                confirmed: "Imethibitishwa",
                preparing: "Inaandaliwa",
                ready: "Iko tayari",
                out_for_delivery: "Ipo njiani",
                delivered: "Imefikishwa",
                cancelled: "Imefutwa"
            };
            pickupStatus.textContent = labels[result.order.order_status] || result.order.order_status;
        }
        if (pickupPayment) pickupPayment.textContent = result.order.payment_status;
        renderPickupNotifications(result.notifications || []);

        const status = result.order.order_status;
        const steps = ["pending", "confirmed", "preparing", "ready", "out_for_delivery", "delivered"];
        const currentIndex = steps.indexOf(status);
        document.querySelectorAll(".progress-step").forEach((step, index) => {
            step.classList.remove("completed", "current");
            if (currentIndex >= 0 && index < currentIndex) step.classList.add("completed");
            if (currentIndex >= 0 && index === currentIndex) step.classList.add("current");
        });

        const cancelled = document.getElementById("cancelled-message");
        if (cancelled) cancelled.style.display = status === "cancelled" ? "block" : "none";

        if (status === "delivered" || status === "cancelled") {
            pickupPollingStopped = true;
            clearInterval(pickupRefreshTimer);
        }
    } catch (error) {
        console.error("Pickup tracking refresh error:", error);
    }
}

refreshPickupTracking();
const pickupRefreshTimer = setInterval(refreshPickupTracking, 5000);
</script>
<?php endif; ?>

</body>
</html>
