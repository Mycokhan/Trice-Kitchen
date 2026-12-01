<?php

session_start();

require_once "../config.php";

/* =========================
   JSON RESPONSE
========================= */

header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store, no-cache, must-revalidate");

/* =========================
   AUTHENTICATION
========================= */

if (!isset($_SESSION["delivery_person_id"])) {

    http_response_code(401);

    echo json_encode([
        "success" => false,
        "message" => "Hujaingia kwenye akaunti."
    ]);

    exit;
}

$deliveryPersonId = (int) $_SESSION["delivery_person_id"];

/* =========================
   REQUEST METHOD
========================= */

if ($_SERVER["REQUEST_METHOD"] !== "POST") {

    http_response_code(405);

    echo json_encode([
        "success" => false,
        "message" => "Method not allowed."
    ]);

    exit;
}

/* =========================
   CSRF VALIDATION
========================= */

$token = $_SERVER["HTTP_X_CSRF_TOKEN"] ?? "";

if (
    empty($_SESSION["delivery_csrf"]) ||
    !hash_equals($_SESSION["delivery_csrf"], $token)
) {

    http_response_code(403);

    echo json_encode([
        "success" => false,
        "message" => "Invalid security token."
    ]);

    exit;
}

/* =========================
   READ JSON DATA
========================= */

$data = json_decode(
    file_get_contents("php://input"),
    true
);

if (!is_array($data)) {

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" => "Taarifa hazijasomeka."
    ]);

    exit;
}

/* =========================
   VALIDATE COORDINATES
========================= */

$deliveryId = filter_var(
    $data["delivery_id"] ?? null,
    FILTER_VALIDATE_INT
);

$latitude = filter_var(
    $data["latitude"] ?? null,
    FILTER_VALIDATE_FLOAT
);

$longitude = filter_var(
    $data["longitude"] ?? null,
    FILTER_VALIDATE_FLOAT
);

$accuracy = filter_var(
    $data["accuracy"] ?? null,
    FILTER_VALIDATE_FLOAT
);

if (
    !$deliveryId ||
    $latitude === false ||
    $longitude === false ||
    $latitude < -90 ||
    $latitude > 90 ||
    $longitude < -180 ||
    $longitude > 180
) {

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" => "GPS coordinates si sahihi."
    ]);

    exit;
}

/* =========================
   VERIFY DELIVERY OWNERSHIP
========================= */

try {

    $stmt = $conn->prepare("
        SELECT
            id,
            delivery_status

        FROM deliveries

        WHERE id = ?
          AND delivery_person_id = ?
          AND delivery_status IN ('picked_up', 'on_the_way')

        LIMIT 1
    ");

    $stmt->execute([
        $deliveryId,
        $deliveryPersonId
    ]);

    $delivery = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$delivery) {

        http_response_code(403);

        echo json_encode([
            "success" => false,
            "message" => "Huwezi kushare location ya delivery hii."
        ]);

        exit;
    }

    /* =========================
       SAVE GPS LOCATION
    ========================= */

    $insert = $conn->prepare("
        INSERT INTO delivery_tracking
            (
                delivery_id,
                latitude,
                longitude,
                recorded_at
            )

        VALUES (?, ?, ?, NOW())
    ");

    $insert->execute([
        $deliveryId,
        $latitude,
        $longitude
    ]);

    /* =========================
       SUCCESS RESPONSE
    ========================= */

    echo json_encode([

        "success" => true,

        "message" => "Location imehifadhiwa.",

        "data" => [

            "delivery_id" => $deliveryId,

            "latitude" => (float)$latitude,

            "longitude" => (float)$longitude,

            "accuracy" => $accuracy !== false
                ? (float)$accuracy
                : null,

            "recorded_at" => date("Y-m-d H:i:s"),

            "delivery_status" => $delivery["delivery_status"]

        ]

    ]);

} catch (PDOException $e) {

    error_log("Delivery GPS Error: " . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Imeshindikana kuhifadhi location."
    ]);
}

exit;