<?php
session_start();

require_once "../config.php";

/* =========================
   AUTHENTICATION
========================= */

if (!isset($_SESSION["delivery_person_id"])) {
    header("Location: login.php");
    exit;
}

$deliveryPersonId = (int) $_SESSION["delivery_person_id"];
$deliveryPersonName = $_SESSION["delivery_person_name"] ?? "Delivery Person";

$error = "";
$success = "";

/* =========================
   CSRF TOKEN
========================= */

if (empty($_SESSION["delivery_csrf"])) {
    $_SESSION["delivery_csrf"] = bin2hex(random_bytes(32));
}

/* =========================
   UPDATE DELIVERY STATUS
========================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["delivery_csrf"], $token)) {

        $error = "Ombi halijathibitishwa. Tafadhali jaribu tena.";

    } else {

        $deliveryId = filter_input(INPUT_POST, "delivery_id", FILTER_VALIDATE_INT);
        $newStatus = $_POST["delivery_status"] ?? "";

        $allowedStatuses = [
            "accepted",
            "picked_up",
            "on_the_way",
            "delivered"
        ];

        if (!$deliveryId || !in_array($newStatus, $allowedStatuses, true)) {

            $error = "Taarifa za delivery si sahihi.";

        } else {

            try {

                $conn->beginTransaction();

                $stmt = $conn->prepare("
                    SELECT
                        d.id,
                        d.delivery_status,
                        d.order_id,
                        o.payment_status,
                        o.order_number,
                        o.customer_phone
                    FROM deliveries d
                    INNER JOIN orders o ON o.id = d.order_id
                    WHERE d.id = ?
                      AND d.delivery_person_id = ?
                    FOR UPDATE
                ");

                $stmt->execute([
                    $deliveryId,
                    $deliveryPersonId
                ]);

                $delivery = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$delivery) {
                    throw new Exception("Delivery haijapatikana kwenye akaunti yako.");
                }

                $currentStatus = $delivery["delivery_status"];

                $transitions = [
                    "assigned" => ["accepted"],
                    "accepted" => ["picked_up"],
                    "picked_up" => ["on_the_way"],
                    "on_the_way" => ["delivered"]
                ];

                if (!in_array($newStatus, $transitions[$currentStatus] ?? [], true)) {
                    throw new Exception("Huwezi kubadilisha delivery kutoka hatua hii.");
                }

                if (
                    $newStatus === "delivered" &&
                    $delivery["payment_status"] !== "paid"
                ) {
                    throw new Exception(
                        "Malipo bado hayajathibitishwa. Wasiliana na Admin."
                    );
                }

                /* =========================
                   UPDATE DELIVERY
                ========================= */

                $update = $conn->prepare("
                    UPDATE deliveries
                    SET
                        delivery_status = ?,

                        started_at = CASE
                            WHEN ? = 'picked_up' AND started_at IS NULL
                            THEN NOW()
                            ELSE started_at
                        END,

                        delivered_at = CASE
                            WHEN ? = 'delivered'
                            THEN NOW()
                            ELSE delivered_at
                        END

                    WHERE id = ?
                      AND delivery_person_id = ?
                ");

                $update->execute([
                    $newStatus,
                    $newStatus,
                    $newStatus,
                    $deliveryId,
                    $deliveryPersonId
                ]);

                /* =========================
                   UPDATE ORDER STATUS
                ========================= */

                $orderStatus = null;

                if ($newStatus === "accepted") {
                    $orderStatus = "confirmed";
                } elseif (
                    $newStatus === "picked_up" ||
                    $newStatus === "on_the_way"
                ) {
                    $orderStatus = "out_for_delivery";
                } elseif ($newStatus === "delivered") {
                    $orderStatus = "delivered";
                }

                if ($orderStatus !== null) {

                    $orderUpdate = $conn->prepare("
                        UPDATE orders
                        SET order_status = ?
                        WHERE id = ?
                    ");

                    $orderUpdate->execute([
                        $orderStatus,
                        $delivery["order_id"]
                    ]);
                }

                /* =========================
                   CREATE CUSTOMER NOTIFICATION
                ========================= */

                $notificationType = "";
                $messageSw = "";
                $messageEn = "";

                $orderNumber = $delivery["order_number"];
                $customerPhone = $delivery["customer_phone"];

                if ($newStatus === "accepted") {

                    $notificationType = "order_confirmed";

                    $messageSw = "Habari! Oda yako #{$orderNumber} imekubaliwa na inaandaliwa. Asante kwa kuagiza Trice Kitchen.";

                    $messageEn = "Good news! Your order #{$orderNumber} has been accepted and is being prepared. Thank you for ordering from Trice Kitchen.";

                } elseif ($newStatus === "picked_up") {

                    $notificationType = "order_picked_up";

                    $messageSw = "Oda yako #{$orderNumber} imechukuliwa na delivery person kwa ajili ya kuletwa kwako.";

                    $messageEn = "Your order #{$orderNumber} has been picked up by the delivery person and is being brought to you.";

                } elseif ($newStatus === "on_the_way") {

                    $notificationType = "order_on_the_way";

                    $messageSw = "Oda yako #{$orderNumber} ipo njiani kuelekea ulipo. Tafadhali jiandae kuipokea.";

                    $messageEn = "Your order #{$orderNumber} is on the way to your location. Please get ready to receive it.";

                } elseif ($newStatus === "delivered") {

                    $notificationType = "order_delivered";

                    $messageSw = "Oda yako #{$orderNumber} imefikishwa kikamilifu. Asante kwa kutumia Trice Kitchen! Karibu tena.";

                    $messageEn = "Your order #{$orderNumber} has been delivered successfully. Thank you for using Trice Kitchen!";

                }

                if ($notificationType !== "") {

                    $notification = $conn->prepare("
                        INSERT INTO notifications (
                            order_id,
                            customer_phone,
                            message_sw,
                            message_en,
                            notification_type,
                            status
                        ) VALUES (?, ?, ?, ?, ?, 'pending')
                    ");

                    $notification->execute([
                        $delivery["order_id"],
                        $customerPhone,
                        $messageSw,
                        $messageEn,
                        $notificationType
                    ]);
                }

                /* =========================
                   COMMIT TRANSACTION
                ========================= */

                $conn->commit();

                $success = "Delivery status imebadilishwa kikamilifu.";

            } catch (Throwable $e) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                $error = $e instanceof PDOException
                    ? "Kuna tatizo kwenye database. Jaribu tena."
                    : $e->getMessage();
            }
        }
    }
}

/* =========================
   GET DELIVERY ORDERS
========================= */

$stmt = $conn->prepare("
    SELECT
        d.id AS delivery_id,
        d.delivery_status,
        d.delivery_method,
        d.started_at,
        d.delivered_at,

        o.id AS order_id,
        o.order_number,
        o.customer_name,
        o.customer_phone,
        o.service_type,
        o.delivery_address,
        o.customer_latitude,
        o.customer_longitude,
        o.total_amount,
        o.payment_status,
        o.order_status,
        o.special_instructions,
        o.created_at

    FROM deliveries d

    INNER JOIN orders o
        ON o.id = d.order_id

    WHERE d.delivery_person_id = ?

    ORDER BY
        CASE
            WHEN d.delivery_status = 'assigned' THEN 1
            WHEN d.delivery_status = 'accepted' THEN 2
            WHEN d.delivery_status = 'picked_up' THEN 3
            WHEN d.delivery_status = 'on_the_way' THEN 4
            ELSE 5
        END,

        d.id DESC
");

$stmt->execute([$deliveryPersonId]);

$deliveries = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   STATISTICS
========================= */

$totalDeliveries = count($deliveries);
$completedDeliveries = 0;
$pendingDeliveries = 0;
$activeDeliveries = 0;

foreach ($deliveries as $delivery) {

    if ($delivery["delivery_status"] === "delivered") {

        $completedDeliveries++;

    } elseif ($delivery["delivery_status"] === "assigned") {

        $pendingDeliveries++;

    } elseif (
        in_array(
            $delivery["delivery_status"],
            ["accepted", "picked_up", "on_the_way"],
            true
        )
    ) {

        $activeDeliveries++;
    }
}

/* =========================
   HELPER FUNCTIONS
========================= */

function h($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

function statusLabel($status) {

    $labels = [
        "assigned" => "Imepangiwa",
        "accepted" => "Imekubaliwa",
        "picked_up" => "Imechukuliwa",
        "on_the_way" => "Ipo njiani",
        "delivered" => "Imefikishwa",
        "cancelled" => "Imefutwa"
    ];

    return $labels[$status] ?? $status;
}

?>

<!DOCTYPE html>
<html lang="sw">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Delivery Dashboard | Trice Kitchen</title>

<link
    rel="stylesheet"
    href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
/>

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
    padding: 25px;
}

.container {
    max-width: 1200px;
    margin: auto;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 30px;
}

.logo {
    color: #ff9f1c;
    font-size: 25px;
    font-weight: bold;
}

.logout {
    background: #e63946;
    color: white;
    padding: 10px 17px;
    border-radius: 7px;
    text-decoration: none;
}

.welcome {
    margin-bottom: 25px;
}

.welcome h1 {
    margin-bottom: 8px;
}

.welcome p {
    color: #aab6c8;
}

.stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 18px;
    margin-bottom: 35px;
}

.stat-card {
    background: #1b2638;
    padding: 22px;
    border-radius: 12px;
    border: 1px solid #29384e;
}

.stat-card h3 {
    color: #aab6c8;
    font-size: 14px;
    margin-bottom: 12px;
}

.stat-card strong {
    font-size: 29px;
    color: #ff9f1c;
}

.section-title {
    margin-bottom: 18px;
}

.delivery-card {
    background: #1b2638;
    border: 1px solid #29384e;
    border-radius: 12px;
    padding: 22px;
    margin-bottom: 20px;
}

.delivery-header {
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 18px;
}

.order-number {
    color: #ffb13b;
    font-weight: bold;
}

.badge {
    background: #34445f;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 12px;
}

.delivery-info {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 18px;
    margin-bottom: 20px;
}

.info-item {
    color: #aab6c8;
    font-size: 13px;
    line-height: 1.7;
}

.info-item strong {
    color: #fff;
    display: block;
    font-size: 15px;
}

.actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

button {
    border: none;
    border-radius: 7px;
    padding: 11px 17px;
    background: #ff9f1c;
    color: #111;
    font-weight: bold;
    cursor: pointer;
}

button:hover {
    background: #f08d00;
}

button:disabled {
    opacity: .7;
    cursor: wait;
}

.call-btn {
    display: inline-block;
    text-decoration: none;
    color: white;
    background: #16834b;
    padding: 11px 17px;
    border-radius: 7px;
    font-size: 13px;
}

.call-btn:hover {
    background: #116b3c;
}

.gps-button {
    background: #2563eb;
    color: white;
}

.gps-button:hover {
    background: #1d4ed8;
}

.gps-button.gps-active {
    background: #16834b;
}

.gps-status {
    display: block;
    width: 100%;
    color: #9bffc8;
    font-size: 13px;
    margin-top: 10px;
}

.message {
    padding: 13px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.success {
    background: #164b35;
    color: #9bffc8;
}

.error {
    background: #49252b;
    color: #ffb6bd;
}

.payment-warning {
    color: #ffcf83;
    font-size: 13px;
    margin-top: 12px;
}

.empty {
    background: #1b2638;
    padding: 35px;
    text-align: center;
    border-radius: 12px;
    color: #aab6c8;
}

/* MAP */

.map-section {
    margin-top: 22px;
    margin-bottom: 20px;
    padding: 15px;
    background: #131e2e;
    border-radius: 10px;
    border: 1px solid #34445f;
}

.map-title {
    margin-bottom: 12px;
    color: #ffb13b;
}

.delivery-map {
    height: 320px;
    width: 100%;
    border-radius: 9px;
    z-index: 1;
}

.route-information {
    display: flex;
    flex-wrap: wrap;
    gap: 20px;
    margin-top: 13px;
    color: #d4deeb;
    font-size: 13px;
}

.route-information strong {
    color: #ffb13b;
}

.map-note {
    color: #9caec5;
    font-size: 12px;
    margin-top: 10px;
}

footer {
    text-align: center;
    color: #748197;
    margin-top: 45px;
    font-size: 13px;
}

@media(max-width: 600px) {

    body {
        padding: 15px;
    }

    .delivery-card {
        padding: 16px;
    }

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .stat-card {
        padding: 15px;
    }

    .stat-card strong {
        font-size: 24px;
    }

    .delivery-map {
        height: 280px;
    }
}

</style>

</head>

<body>

<div class="container">

    <div class="topbar">

        <div class="logo">🍽️ Trice Kitchen</div>

        <a href="logout.php" class="logout">Logout</a>

    </div>

    <div class="welcome">

        <h1>Karibu, <?= h($deliveryPersonName) ?> 👋</h1>

        <p>Hapa unaweza kusimamia oda ulizopangiwa.</p>

    </div>

    <?php if ($success): ?>
        <div class="message success"><?= h($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="message error"><?= h($error) ?></div>
    <?php endif; ?>

    <div class="stats">

        <div class="stat-card">
            <h3>Jumla ya Deliveries</h3>
            <strong><?= $totalDeliveries ?></strong>
        </div>

        <div class="stat-card">
            <h3>Zinazosubiri Kukubaliwa</h3>
            <strong><?= $pendingDeliveries ?></strong>
        </div>

        <div class="stat-card">
            <h3>Zinazoendelea</h3>
            <strong><?= $activeDeliveries ?></strong>
        </div>

        <div class="stat-card">
            <h3>Zilizokamilika</h3>
            <strong><?= $completedDeliveries ?></strong>
        </div>

    </div>

    <h2 class="section-title">📦 Oda Zangu za Delivery</h2>

    <?php if (empty($deliveries)): ?>

        <div class="empty">
            <h3>Hakuna oda ulizopangiwa kwa sasa.</h3>
            <p>Oda mpya zikikupangiwa zitaonekana hapa.</p>
        </div>

    <?php else: ?>

        <?php foreach ($deliveries as $delivery): ?>

            <?php
                $deliveryId = (int)$delivery["delivery_id"];

                $hasCoordinates =
                    $delivery["customer_latitude"] !== null &&
                    $delivery["customer_longitude"] !== null &&
                    is_numeric($delivery["customer_latitude"]) &&
                    is_numeric($delivery["customer_longitude"]);

                $canTrack = in_array(
                    $delivery["delivery_status"],
                    ["picked_up", "on_the_way"],
                    true
                );
            ?>

            <div class="delivery-card">

                <div class="delivery-header">

                    <div>
                        <div class="order-number">
                            <?= h($delivery["order_number"]) ?>
                        </div>

                        <small style="color:#aab6c8;">
                            <?= h($delivery["created_at"]) ?>
                        </small>
                    </div>

                    <span class="badge">
                        <?= h(statusLabel($delivery["delivery_status"])) ?>
                    </span>

                </div>

                <div class="delivery-info">

                    <div class="info-item">
                        Mteja
                        <strong><?= h($delivery["customer_name"]) ?></strong>
                    </div>

                    <div class="info-item">
                        Simu ya mteja
                        <strong><?= h($delivery["customer_phone"]) ?></strong>
                    </div>

                    <div class="info-item">
                        Aina ya huduma
                        <strong><?= h(ucfirst($delivery["service_type"])) ?></strong>
                    </div>

                    <div class="info-item">
                        Eneo la delivery
                        <strong><?= h($delivery["delivery_address"] ?: "Haijawekwa") ?></strong>
                    </div>

                    <div class="info-item">
                        Jumla ya malipo
                        <strong>
                            TSHS <?= number_format((float)$delivery["total_amount"], 0) ?>
                        </strong>
                    </div>

                    <div class="info-item">
                        Hali ya malipo
                        <strong><?= h(ucfirst($delivery["payment_status"])) ?></strong>
                    </div>

                </div>

                <?php if ($delivery["special_instructions"]): ?>

                    <p class="info-item" style="margin-bottom:18px;">
                        Maelekezo ya mteja:
                        <strong><?= h($delivery["special_instructions"]) ?></strong>
                    </p>

                <?php endif; ?>

                <!-- DELIVERY MAP -->

                <?php if ($canTrack && $hasCoordinates): ?>

                    <div class="map-section">

                        <h3 class="map-title">🗺️ Ramani ya Delivery</h3>

                        <div
                            id="delivery-map-<?= $deliveryId ?>"
                            class="delivery-map"
                            data-delivery-id="<?= $deliveryId ?>"
                            data-lat="<?= h($delivery["customer_latitude"]) ?>"
                            data-lng="<?= h($delivery["customer_longitude"]) ?>"
                        ></div>

                        <div class="route-information">

                            <div>
                                Umbali:
                                <strong id="distance-<?= $deliveryId ?>">Inasubiri GPS...</strong>
                            </div>

                            <div>
                                Muda wa kufika:
                                <strong id="eta-<?= $deliveryId ?>">Inasubiri GPS...</strong>
                            </div>

                        </div>

                        <p class="map-note">
                            Ruhusu GPS na bonyeza Anza Kushare Location ili ramani ionyeshe ulipo.
                        </p>

                    </div>

                <?php elseif ($canTrack): ?>

                    <div class="message error">
                        Mteja hakuweka GPS location wakati wa kuagiza.
                        Tafadhali wasiliana naye kwa simu.
                    </div>

                <?php endif; ?>

                <div class="actions">

                    <a
                        class="call-btn"
                        href="tel:<?= h($delivery["customer_phone"]) ?>"
                    >
                        📞 Piga Mteja
                    </a>

                    <?php if ($canTrack): ?>

                        <button
                            type="button"
                            class="gps-button"
                            data-delivery-id="<?= $deliveryId ?>"
                            onclick="toggleGPS(this)"
                        >
                            📍 Anza Kushare Location
                        </button>

                        <span
                            class="gps-status"
                            id="gps-status-<?= $deliveryId ?>"
                        ></span>

                    <?php endif; ?>

                    <?php

                    $nextStatus = [
                        "assigned" => "accepted",
                        "accepted" => "picked_up",
                        "picked_up" => "on_the_way",
                        "on_the_way" => "delivered"
                    ];

                    $next = $nextStatus[$delivery["delivery_status"]] ?? null;

                    ?>

                    <?php if ($next): ?>

                        <?php if (
                            $next === "delivered" &&
                            $delivery["payment_status"] !== "paid"
                        ): ?>

                            <span class="payment-warning">
                                Malipo hayajathibitishwa. Wasiliana na Admin.
                            </span>

                        <?php else: ?>

                            <form method="POST">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= h($_SESSION["delivery_csrf"]) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="delivery_id"
                                    value="<?= $deliveryId ?>"
                                >

                                <input
                                    type="hidden"
                                    name="delivery_status"
                                    value="<?= h($next) ?>"
                                >

                                <button type="submit">

                                    <?php

                                    $buttons = [
                                        "accepted" => "✓ Kubali Oda",
                                        "picked_up" => "📦 Nimechukua Oda",
                                        "on_the_way" => "🚴 Nipo Njiani",
                                        "delivered" => "✓ Nimefikisha Oda"
                                    ];

                                    echo $buttons[$next];

                                    ?>

                                </button>

                            </form>

                        <?php endif; ?>

                    <?php else: ?>

                        <span style="color:#76e6a8;font-size:13px;">
                            ✓ Delivery imekamilika
                        </span>

                    <?php endif; ?>

                </div>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

    <footer>
        © <?= date("Y") ?> Trice Kitchen. All Rights Reserved.
    </footer>

</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script>

/* =========================
   MAP VARIABLES
========================= */

const deliveryMaps = {};
const destinationMarkers = {};
const driverMarkers = {};
const routeLines = {};
const routeRequests = {};

function formatDistance(meters) {

    if (meters < 1000) {
        return Math.round(meters) + " m";
    }

    return (meters / 1000).toFixed(2) + " km";
}

function formatDuration(seconds) {

    const minutes = Math.round(seconds / 60);

    if (minutes < 60) {
        return minutes + " dakika";
    }

    const hours = Math.floor(minutes / 60);
    const remainingMinutes = minutes % 60;

    return hours + " saa " + remainingMinutes + " dakika";
}

/* =========================
   INITIALIZE MAPS
========================= */

document.querySelectorAll(".delivery-map").forEach(function(element) {

    const deliveryId = element.dataset.deliveryId;

    const latitude = parseFloat(element.dataset.lat);
    const longitude = parseFloat(element.dataset.lng);

    const destination = [latitude, longitude];

    const map = L.map(element.id).setView(destination, 15);

    L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
        maxZoom: 19,
        attribution: "&copy; OpenStreetMap contributors"
    }).addTo(map);

    destinationMarkers[deliveryId] = L.marker(destination)
        .addTo(map)
        .bindPopup("📍 Eneo la mteja");

    deliveryMaps[deliveryId] = map;

});

/* =========================
   DRAW ROAD ROUTE
========================= */

async function updateRoute(deliveryId, driverPosition) {

    if (routeRequests[deliveryId]) {
        return;
    }

    const element = document.getElementById(
        "delivery-map-" + deliveryId
    );

    if (!element) return;

    const destinationLat = parseFloat(element.dataset.lat);
    const destinationLng = parseFloat(element.dataset.lng);

    const driverLat = driverPosition.latitude;
    const driverLng = driverPosition.longitude;

    const url =
        "https://router.project-osrm.org/route/v1/driving/" +
        driverLng + "," + driverLat + ";" +
        destinationLng + "," + destinationLat +
        "?overview=full&geometries=geojson";

    routeRequests[deliveryId] = true;

    try {

        const response = await fetch(url);
        const data = await response.json();

        if (!data.routes || !data.routes.length) {
            return;
        }

        const route = data.routes[0];

        const coordinates = route.geometry.coordinates.map(function(point) {
            return [point[1], point[0]];
        });

        if (routeLines[deliveryId]) {
            routeLines[deliveryId].setLatLngs(coordinates);
        } else {
            routeLines[deliveryId] = L.polyline(coordinates, {
                color: "#ff9f1c",
                weight: 5,
                opacity: 0.85
            }).addTo(deliveryMaps[deliveryId]);
        }

        document.getElementById("distance-" + deliveryId).textContent =
            formatDistance(route.distance);

        document.getElementById("eta-" + deliveryId).textContent =
            formatDuration(route.duration);

    } catch (error) {

        console.error("Route error:", error);

    } finally {

        routeRequests[deliveryId] = false;
    }
}

/* =========================
   UPDATE DRIVER MARKER
========================= */

function updateDriverMap(deliveryId, latitude, longitude) {

    const map = deliveryMaps[deliveryId];

    if (!map) return;

    const position = [latitude, longitude];

    if (!driverMarkers[deliveryId]) {

        driverMarkers[deliveryId] = L.marker(position)
            .addTo(map)
            .bindPopup("🚴 Location yako");

    } else {

        driverMarkers[deliveryId].setLatLng(position);
    }

    updateRoute(deliveryId, {
        latitude: latitude,
        longitude: longitude
    });
}

/* =========================
   GPS SHARING
========================= */

let gpsWatchId = null;
let activeGPSButton = null;
let lastSentTime = 0;
let gpsRequestInProgress = false;

const csrfToken = <?= json_encode($_SESSION["delivery_csrf"]) ?>;

function updateGPSButton(button, active, message = "") {

    const deliveryId = button.dataset.deliveryId;

    const statusElement = document.getElementById(
        "gps-status-" + deliveryId
    );

    if (active) {

        button.textContent = "🟢 Location Inashare...";
        button.classList.add("gps-active");

    } else {

        button.textContent = "📍 Anza Kushare Location";
        button.classList.remove("gps-active");
    }

    if (statusElement) {
        statusElement.textContent = message;
    }
}

function stopGPS(message = "Umesimamisha kushare location.") {

    if (gpsWatchId !== null) {

        navigator.geolocation.clearWatch(gpsWatchId);
        gpsWatchId = null;
    }

    if (activeGPSButton !== null) {

        updateGPSButton(activeGPSButton, false, message);
        activeGPSButton = null;
    }

    gpsRequestInProgress = false;
}

async function sendLocation(button, position) {

    const latitude = position.coords.latitude;
    const longitude = position.coords.longitude;

    // Update ramani kila GPS inapobadilika.
    updateDriverMap(
        button.dataset.deliveryId,
        latitude,
        longitude
    );

    const now = Date.now();

    // Hifadhi location kila sekunde 10.
    if (now - lastSentTime < 10000 || gpsRequestInProgress) {
        return;
    }

    gpsRequestInProgress = true;

    try {

        const response = await fetch("location.php", {

            method: "POST",

            headers: {
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": csrfToken
            },

            body: JSON.stringify({

                delivery_id: button.dataset.deliveryId,
                latitude: latitude,
                longitude: longitude,
                accuracy: position.coords.accuracy

            })

        });

        const result = await response.json();

        if (!response.ok || !result.success) {

            stopGPS(result.message || "Imeshindikana kutuma location.");

            alert(result.message || "Imeshindikana kutuma location.");

            return;
        }

        lastSentTime = Date.now();

        updateGPSButton(
            button,
            true,
            "GPS inashirikishwa. Accuracy: " +
            Math.round(position.coords.accuracy) +
            " metres."
        );

    } catch (error) {

        console.error("GPS sending error:", error);

        updateGPSButton(
            button,
            true,
            "Tatizo la internet. Inajaribu tena..."
        );

    } finally {

        gpsRequestInProgress = false;
    }
}

function toggleGPS(button) {

    if (activeGPSButton === button && gpsWatchId !== null) {

        stopGPS();

        return;
    }

    if (!navigator.geolocation) {

        alert("Browser yako haiungi mkono GPS.");
        return;
    }

    if (gpsWatchId !== null) {
        stopGPS("GPS imesimamishwa kwa delivery nyingine.");
    }

    activeGPSButton = button;
    lastSentTime = 0;

    updateGPSButton(
        button,
        false,
        "Inatafuta GPS location..."
    );

    button.disabled = true;

    gpsWatchId = navigator.geolocation.watchPosition(

        function(position) {

            button.disabled = false;

            sendLocation(button, position);
        },

        function(error) {

            let message = "Imeshindikana kupata GPS location.";

            if (error.code === error.PERMISSION_DENIED) {
                message = "Ruhusu browser kutumia location.";
            } else if (error.code === error.POSITION_UNAVAILABLE) {
                message = "GPS location haipatikani.";
            } else if (error.code === error.TIMEOUT) {
                message = "Muda wa kutafuta GPS umeisha.";
            }

            stopGPS(message);
            alert(message);
        },

        {
            enableHighAccuracy: true,
            maximumAge: 3000,
            timeout: 20000
        }
    );
}

window.addEventListener("beforeunload", function() {

    if (gpsWatchId !== null) {
        navigator.geolocation.clearWatch(gpsWatchId);
    }

});

</script>

</body>
</html>