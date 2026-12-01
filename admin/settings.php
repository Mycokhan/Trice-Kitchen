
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
   HELPER FUNCTIONS
========================= */

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function getSetting($conn, $key, $default = '') {
    $stmt = $conn->prepare(
        "SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1"
    );

    $stmt->execute([$key]);

    $value = $stmt->fetchColumn();

    return $value !== false ? $value : $default;
}

/* =========================
   DEFAULT SETTINGS
========================= */

$defaults = [
    'business_name' => 'Trice Kitchen',
    'business_phone' => '',
    'whatsapp_number' => '',
    'business_email' => '',
    'business_address' => '',

    'delivery_fee' => '0',
    'free_delivery_minimum' => '0',

    'opening_hours' => 'Every day: 08:00 AM - 10:00 PM',

    'about_sw' => 'Karibu Trice Kitchen. Tunakuletea chakula kitamu na huduma bora.',
    'about_en' => 'Welcome to Trice Kitchen. We serve delicious food with excellent service.',

    // M-PESA SETTINGS
    'mpesa_lipa_number' => '',
    'mpesa_account_name' => ''
];

/* =========================
   CSRF TOKEN
========================= */

if (empty($_SESSION['settings_csrf'])) {
    $_SESSION['settings_csrf'] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

/* =========================
   SAVE SETTINGS
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['settings_csrf'], $token)) {

        $error = "Security verification failed. Please refresh the page.";

    } else {

        $newSettings = [

            'business_name' => trim($_POST['business_name'] ?? ''),
            'business_phone' => trim($_POST['business_phone'] ?? ''),
            'whatsapp_number' => trim($_POST['whatsapp_number'] ?? ''),
            'business_email' => trim($_POST['business_email'] ?? ''),
            'business_address' => trim($_POST['business_address'] ?? ''),

            'delivery_fee' => trim($_POST['delivery_fee'] ?? '0'),
            'free_delivery_minimum' => trim($_POST['free_delivery_minimum'] ?? '0'),

            'opening_hours' => trim($_POST['opening_hours'] ?? ''),

            'about_sw' => trim($_POST['about_sw'] ?? ''),
            'about_en' => trim($_POST['about_en'] ?? ''),

            // M-PESA SETTINGS
            'mpesa_lipa_number' => trim($_POST['mpesa_lipa_number'] ?? ''),
            'mpesa_account_name' => trim($_POST['mpesa_account_name'] ?? '')
        ];

        if ($newSettings['business_name'] === '') {

            $error = "Business name is required.";

        } elseif (
            !filter_var($newSettings['business_email'], FILTER_VALIDATE_EMAIL)
            && $newSettings['business_email'] !== ''
        ) {

            $error = "Please enter a valid email address.";

        } elseif (
            !is_numeric($newSettings['delivery_fee']) ||
            !is_numeric($newSettings['free_delivery_minimum']) ||
            (float)$newSettings['delivery_fee'] < 0 ||
            (float)$newSettings['free_delivery_minimum'] < 0
        ) {

            $error = "Delivery fees must be valid non-negative numbers.";

        } elseif (
            $newSettings['mpesa_lipa_number'] !== '' &&
            !preg_match('/^[0-9+\-\s]{5,25}$/', $newSettings['mpesa_lipa_number'])
        ) {

            $error = "Please enter a valid M-Pesa Lipa Number.";

        } else {

            try {

                $conn->beginTransaction();

                $stmt = $conn->prepare("
                    INSERT INTO settings (setting_key, setting_value)
                    VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE
                        setting_value = VALUES(setting_value),
                        updated_at = CURRENT_TIMESTAMP
                ");

                foreach ($newSettings as $key => $value) {
                    $stmt->execute([$key, $value]);
                }

                $conn->commit();

                $message = "Settings saved successfully!";

                // Refresh CSRF token after successful submission.
                $_SESSION['settings_csrf'] = bin2hex(random_bytes(32));

            } catch (PDOException $e) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                error_log("Trice Kitchen Settings Error: " . $e->getMessage());

                $error = "Unable to save settings. Please try again.";
            }
        }
    }
}

/* =========================
   LOAD CURRENT SETTINGS
========================= */

$settings = [];

foreach ($defaults as $key => $default) {
    $settings[$key] = getSetting($conn, $key, $default);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Settings | Trice Kitchen Admin</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #101827;
    color: #b8c4d6;
}

/* =========================
   SIDEBAR
========================= */

.sidebar {
    width: 250px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    background: #172235;
    color: white;
    padding: 25px 15px;
    overflow-y: auto;
}

.logo {
    font-size: 23px;
    font-weight: bold;
    color: #ff9f1c;
    margin-bottom: 35px;
    padding-left: 12px;
}

.sidebar a {
    display: block;
    color: #b8c4d6;
    text-decoration: none;
    padding: 13px 15px;
    border-radius: 7px;
    margin-bottom: 6px;
    font-size: 14px;
    transition: 0.2s;
}

.sidebar a:hover,
.sidebar a.active {
    background: #ff9f1c;
    color: #101827;
}

/* =========================
   MAIN CONTENT
========================= */

.main {
    margin-left: 250px;
    padding: 30px;
    background: #101827;
    min-height: 100vh;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    gap: 15px;
}

.topbar h1 {
    font-size: 27px;
    color: #ffffff;
}

.admin-label {
    background: #1b2638;
    color: #b8c4d6;
    padding: 12px 18px;
    border-radius: 8px;
    font-size: 14px;
    border: 1px solid #29374d;
}

/* =========================
   CARDS
========================= */

.card {
    background: #1b2638;
    color: #b8c4d6;
    border: 1px solid #29374d;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 22px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.04);
}

.card h2 {
    font-size: 19px;
    color: #ffffff;
    margin-bottom: 8px;
}

.card-description {
    color: #aab5c5;
    font-size: 13px;
    margin-bottom: 22px;
    line-height: 1.6;
}

/* =========================
   FORM
========================= */

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
}

.form-group {
    margin-bottom: 5px;
}

.form-group.full {
    grid-column: 1 / -1;
}

label {
    display: block;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 8px;
    color: #d3dbe7;
}

input,
textarea {
    width: 100%;
    padding: 12px;
    background: #101827;
    color: #ffffff;
    border: 1px solid #34445c;
    border-radius: 7px;
    font-size: 14px;
    outline: none;
    font-family: inherit;
}

input:focus,
textarea:focus {
    border-color: #ff9f1c;
}

textarea {
    min-height: 100px;
    resize: vertical;
}

.note {
    font-size: 12px;
    color: #aab5c5;
    margin-top: 6px;
    line-height: 1.5;
}

/* =========================
   M-PESA SECTION
========================= */

.mpesa-card {
    border-left: 4px solid #ff9f1c;
}

.mpesa-info {
    background: #172235;
    border: 1px solid #34445c;
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 20px;
    font-size: 13px;
    color: #b8c4d6;
    line-height: 1.6;
}

.mpesa-badge {
    display: inline-block;
    background: #173d32;
    color: #86efac;
    padding: 5px 10px;
    border-radius: 5px;
    font-size: 12px;
    margin-bottom: 15px;
}

/* =========================
   BUTTONS
========================= */

.save-btn {
    background: #ff9f1c;
    color: #101827;
    border: none;
    padding: 14px 25px;
    border-radius: 7px;
    cursor: pointer;
    font-size: 14px;
    font-weight: bold;
}

.save-btn:hover {
    background: #ffb347;
}

/* =========================
   ALERTS
========================= */

.alert {
    padding: 14px 18px;
    border-radius: 7px;
    margin-bottom: 20px;
    font-size: 14px;
}

.alert.success {
    background: #173d32;
    color: #86efac;
}

.alert.danger {
    background: #44252b;
    color: #fca5a5;
}

/* =========================
   RESPONSIVE
========================= */

@media(max-width: 900px) {

    .sidebar {
        width: 200px;
    }

    .main {
        margin-left: 200px;
        padding: 20px;
    }

}

@media(max-width: 650px) {

    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    .main {
        margin-left: 0;
        padding: 15px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

}

</style>

</head>

<body>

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

    <a href="reports.php">Reports</a>

    <a href="settings.php" class="active">Settings</a>

    <a href="logout.php">Logout</a>

</aside>

<!-- MAIN CONTENT -->

<main class="main">

    <div class="topbar">

        <h1>Business Settings</h1>

        <div class="admin-label">
            Administrator
        </div>

    </div>

    <?php if ($message): ?>

        <div class="alert success">
            <?= e($message) ?>
        </div>

    <?php endif; ?>

    <?php if ($error): ?>

        <div class="alert danger">
            <?= e($error) ?>
        </div>

    <?php endif; ?>

    <form method="POST" action="">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e($_SESSION['settings_csrf']) ?>"
        >

        <!-- BUSINESS INFORMATION -->

        <section class="card">

            <h2>🏪 Business Information</h2>

            <p class="card-description">
                Manage the basic information displayed on your Trice Kitchen website.
            </p>

            <div class="form-grid">

                <div class="form-group">

                    <label>Business Name</label>

                    <input
                        type="text"
                        name="business_name"
                        value="<?= e($settings['business_name']) ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Business Phone</label>

                    <input
                        type="text"
                        name="business_phone"
                        value="<?= e($settings['business_phone']) ?>"
                        placeholder="e.g. 07XXXXXXXX"
                    >

                </div>

                <div class="form-group">

                    <label>WhatsApp Number</label>

                    <input
                        type="text"
                        name="whatsapp_number"
                        value="<?= e($settings['whatsapp_number']) ?>"
                        placeholder="e.g. 2557XXXXXXXX"
                    >

                    <p class="note">
                        Use international format without the + sign.
                    </p>

                </div>

                <div class="form-group">

                    <label>Business Email</label>

                    <input
                        type="email"
                        name="business_email"
                        value="<?= e($settings['business_email']) ?>"
                        placeholder="example@email.com"
                    >

                </div>

                <div class="form-group full">

                    <label>Business Address</label>

                    <input
                        type="text"
                        name="business_address"
                        value="<?= e($settings['business_address']) ?>"
                        placeholder="Enter your business location"
                    >

                </div>

            </div>

        </section>

        <!-- M-PESA SETTINGS -->

        <section class="card mpesa-card">

            <h2>📱 M-Pesa Payment Settings</h2>

            <p class="card-description">
                Set the M-Pesa payment details that customers will see when they select M-Pesa during checkout.
            </p>

            <span class="mpesa-badge">
                M-Pesa Payment Information
            </span>

            <div class="mpesa-info">
                These details will be displayed to customers on the payment instruction page.
                You can change them anytime from this admin settings page.
            </div>

            <div class="form-grid">

                <div class="form-group">

                    <label>M-Pesa Lipa Number</label>

                    <input
                        type="text"
                        name="mpesa_lipa_number"
                        value="<?= e($settings['mpesa_lipa_number']) ?>"
                        placeholder="Enter M-Pesa Lipa Number"
                        maxlength="25"
                    >

                    <p class="note">
                        Enter the business M-Pesa Lipa Number.
                    </p>

                </div>

                <div class="form-group">

                    <label>M-Pesa Account Name</label>

                    <input
                        type="text"
                        name="mpesa_account_name"
                        value="<?= e($settings['mpesa_account_name']) ?>"
                        placeholder="e.g. TRICE KITCHEN"
                        maxlength="150"
                    >

                    <p class="note">
                        This is the name customers should see when making payment.
                    </p>

                </div>

            </div>

        </section>

        <!-- DELIVERY SETTINGS -->

        <section class="card">

            <h2>🚚 Delivery Settings</h2>

            <p class="card-description">
                Configure delivery charges and free delivery conditions.
            </p>

            <div class="form-grid">

                <div class="form-group">

                    <label>Delivery Fee (TSHS)</label>

                    <input
                        type="number"
                        name="delivery_fee"
                        min="0"
                        step="0.01"
                        value="<?= e($settings['delivery_fee']) ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Free Delivery Minimum Order (TSHS)</label>

                    <input
                        type="number"
                        name="free_delivery_minimum"
                        min="0"
                        step="0.01"
                        value="<?= e($settings['free_delivery_minimum']) ?>"
                        required
                    >

                    <p class="note">
                        Enter 0 if you do not offer free delivery.
                    </p>

                </div>

            </div>

        </section>

        <!-- OPERATING HOURS -->

        <section class="card">

            <h2>🕒 Business Hours</h2>

            <p class="card-description">
                Set the hours when customers can order food.
            </p>

            <div class="form-group">

                <label>Opening Hours</label>

                <input
                    type="text"
                    name="opening_hours"
                    value="<?= e($settings['opening_hours']) ?>"
                    placeholder="Every day: 08:00 AM - 10:00 PM"
                >

            </div>

        </section>

        <!-- ABOUT INFORMATION -->

        <section class="card">

            <h2>📝 About Trice Kitchen</h2>

            <p class="card-description">
                Write a short description of your business in both languages.
            </p>

            <div class="form-grid">

                <div class="form-group">

                    <label>About Us (Kiswahili)</label>

                    <textarea name="about_sw"><?= e($settings['about_sw']) ?></textarea>

                </div>

                <div class="form-group">

                    <label>About Us (English)</label>

                    <textarea name="about_en"><?= e($settings['about_en']) ?></textarea>

                </div>

            </div>

        </section>

        <button type="submit" class="save-btn">
            💾 Save Settings
        </button>

    </form>

</main>

</body>

</html>