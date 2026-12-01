<?php
session_start();
require_once __DIR__ . "/../config.php";

/* =====================================
   ADMIN AUTHENTICATION
===================================== */

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

/* =====================================
   CSRF TOKEN
===================================== */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$message = "";
$messageType = "success";

/* =====================================
   IMAGE DIRECTORY
===================================== */

$uploadDirectory = __DIR__ . "/../uploads/foods/";

$imageDirectory = "../uploads/foods/";

if (!is_dir($uploadDirectory)) {
    if (!mkdir($uploadDirectory, 0755, true)) {
        die("Unable to create uploads/foods directory.");
    }
}

/* =====================================
   HELPER: UPLOAD FOOD IMAGE
===================================== */

function uploadFoodImage($file, $uploadDirectory)
{
    if (!isset($file) || !isset($file['error'])) {
        return null;
    }

    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {

        $errors = [
            UPLOAD_ERR_INI_SIZE => "Image exceeds the PHP upload_max_filesize limit.",
            UPLOAD_ERR_FORM_SIZE => "Image exceeds the form upload limit.",
            UPLOAD_ERR_PARTIAL => "Image was only partially uploaded.",
            UPLOAD_ERR_NO_TMP_DIR => "PHP temporary upload directory is missing.",
            UPLOAD_ERR_CANT_WRITE => "PHP could not write the uploaded image.",
            UPLOAD_ERR_EXTENSION => "A PHP extension stopped the image upload."
        ];

        throw new Exception(
            $errors[$file['error']] ?? "Unknown image upload error."
        );
    }

    if ($file['size'] > 3 * 1024 * 1024) {
        throw new Exception("Image must not exceed 3MB.");
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        throw new Exception("Invalid uploaded image.");
    }

    if (!extension_loaded('fileinfo')) {
        throw new Exception("PHP Fileinfo extension is not enabled.");
    }

    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);

    if (!isset($allowedTypes[$mimeType])) {
        throw new Exception("Only JPG, PNG and WEBP images are allowed.");
    }

    if (getimagesize($file['tmp_name']) === false) {
        throw new Exception("The selected file is not a valid image.");
    }

    if (!is_dir($uploadDirectory) || !is_writable($uploadDirectory)) {
        throw new Exception("The uploads/foods folder is not writable.");
    }

    $extension = $allowedTypes[$mimeType];

    $fileName = bin2hex(random_bytes(16)) . "." . $extension;

    $destination = $uploadDirectory . $fileName;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new Exception("Unable to move image into uploads/foods folder.");
    }

    return $fileName;
}

/* =====================================
   HELPER: DELETE FOOD IMAGE
===================================== */

function deleteFoodImage($image, $uploadDirectory)
{
    if (empty($image)) {
        return;
    }

    $fileName = basename($image);

    $path = $uploadDirectory . $fileName;

    if (is_file($path)) {
        unlink($path);
    }
}

/* =====================================
   VERIFY CSRF
===================================== */

function verifyFoodCsrf($token)
{
    return isset($_SESSION['csrf_token']) &&
        is_string($token) &&
        hash_equals($_SESSION['csrf_token'], $token);
}

/* =====================================
   HANDLE FORM SUBMISSIONS
===================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyFoodCsrf($_POST['csrf_token'] ?? '')) {

        $message = "Invalid request. Please refresh the page.";
        $messageType = "error";

    } else {

        $action = $_POST['action'] ?? '';

        /* =================================
           ADD OR UPDATE FOOD
        ================================= */

        if ($action === 'save_food') {

            $foodId = (int)($_POST['food_id'] ?? 0);

            $categoryId = (int)($_POST['category_id'] ?? 0);

            $nameSw = trim($_POST['name_sw'] ?? '');
            $nameEn = trim($_POST['name_en'] ?? '');

            $descriptionSw = trim($_POST['description_sw'] ?? '');
            $descriptionEn = trim($_POST['description_en'] ?? '');

            $price = $_POST['price'] ?? '';

            $newImage = null;

            try {

                if (
                    $categoryId <= 0 ||
                    $nameSw === '' ||
                    $nameEn === '' ||
                    !is_numeric($price) ||
                    (float)$price <= 0
                ) {
                    throw new Exception("Please fill in all required fields correctly.");
                }

                if ((float)$price > 9999999999) {
                    throw new Exception("The entered price is too large.");
                }

                // Verify active category
                $stmt = $conn->prepare("
                    SELECT id
                    FROM categories
                    WHERE id = ?
                    AND status = 'active'
                ");

                $stmt->execute([$categoryId]);

                if (!$stmt->fetch()) {
                    throw new Exception("Please select an active category.");
                }

                /* =========================
                   UPDATE EXISTING FOOD
                ========================= */

                if ($foodId > 0) {

                    $stmt = $conn->prepare("
                        SELECT *
                        FROM foods
                        WHERE id = ?
                    ");

                    $stmt->execute([$foodId]);

                    $existingFood = $stmt->fetch();

                    if (!$existingFood) {
                        throw new Exception("Food not found.");
                    }

                    // Upload new image if selected
                    $newImage = uploadFoodImage(
                        $_FILES['image'] ?? null,
                        $uploadDirectory
                    );

                    $image = $newImage ?: $existingFood['image'];

                    $stmt = $conn->prepare("
                        UPDATE foods SET
                            category_id = ?,
                            name_sw = ?,
                            name_en = ?,
                            description_sw = ?,
                            description_en = ?,
                            price = ?,
                            image = ?
                        WHERE id = ?
                    ");

                    $stmt->execute([
                        $categoryId,
                        $nameSw,
                        $nameEn,
                        $descriptionSw,
                        $descriptionEn,
                        $price,
                        $image,
                        $foodId
                    ]);

                    // Delete old image after successful update
                    if ($newImage && !empty($existingFood['image'])) {
                        deleteFoodImage(
                            $existingFood['image'],
                            $uploadDirectory
                        );
                    }

                    $newImage = null;

                    $message = "Food updated successfully!";

                }

                /* =========================
                   ADD NEW FOOD
                ========================= */

                else {

                    $newImage = uploadFoodImage(
                        $_FILES['image'] ?? null,
                        $uploadDirectory
                    );

                    $stmt = $conn->prepare("
                        INSERT INTO foods (
                            category_id,
                            name_sw,
                            name_en,
                            description_sw,
                            description_en,
                            price,
                            image,
                            status
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?, 'available')
                    ");

                    $stmt->execute([
                        $categoryId,
                        $nameSw,
                        $nameEn,
                        $descriptionSw,
                        $descriptionEn,
                        $price,
                        $newImage
                    ]);

                    $newImage = null;

                    $message = "Food added successfully!";
                }

            } catch (Throwable $e) {

                // Remove newly uploaded image if saving failed
                if ($newImage) {
                    deleteFoodImage($newImage, $uploadDirectory);
                }

                error_log("Trice Kitchen Food Error: " . $e->getMessage());

                // Temporary diagnostic message
                $message = "ERROR: " . $e->getMessage();

                $messageType = "error";
            }
        }

        /* =================================
           CHANGE FOOD AVAILABILITY
        ================================= */

        elseif ($action === 'toggle_status') {

            try {

                $foodId = (int)($_POST['food_id'] ?? 0);

                if ($foodId <= 0) {
                    throw new Exception("Invalid food selected.");
                }

                $stmt = $conn->prepare("
                    UPDATE foods
                    SET status = IF(
                        status = 'available',
                        'unavailable',
                        'available'
                    )
                    WHERE id = ?
                ");

                $stmt->execute([$foodId]);

                $message = "Food availability updated successfully!";

            } catch (Throwable $e) {

                error_log("Food Status Error: " . $e->getMessage());

                $message = "ERROR: " . $e->getMessage();
                $messageType = "error";
            }
        }

        /* =================================
           DELETE FOOD
        ================================= */

        elseif ($action === 'delete_food') {

            try {

                $foodId = (int)($_POST['food_id'] ?? 0);

                if ($foodId <= 0) {
                    throw new Exception("Invalid food selected.");
                }

                $stmt = $conn->prepare("
                    SELECT image
                    FROM foods
                    WHERE id = ?
                ");

                $stmt->execute([$foodId]);

                $food = $stmt->fetch();

                if (!$food) {
                    throw new Exception("Food not found.");
                }

                $stmt = $conn->prepare("
                    DELETE FROM foods
                    WHERE id = ?
                ");

                $stmt->execute([$foodId]);

                deleteFoodImage(
                    $food['image'],
                    $uploadDirectory
                );

                $message = "Food deleted successfully!";

            } catch (Throwable $e) {

                error_log("Food Delete Error: " . $e->getMessage());

                $message = "ERROR: " . $e->getMessage();

                $messageType = "error";
            }
        }
    }
}

/* =====================================
   FETCH CATEGORIES
===================================== */

$categories = $conn->query("
    SELECT *
    FROM categories
    WHERE status = 'active'
    ORDER BY name_sw ASC
")->fetchAll();

/* =====================================
   FETCH FOOD FOR EDITING
===================================== */

$editFood = null;

if (isset($_GET['edit'])) {

    $editId = (int)$_GET['edit'];

    $stmt = $conn->prepare("
        SELECT *
        FROM foods
        WHERE id = ?
    ");

    $stmt->execute([$editId]);

    $editFood = $stmt->fetch();
}

/* =====================================
   FETCH ALL FOODS
===================================== */

$foods = $conn->query("
    SELECT
        foods.*,
        categories.name_sw AS category_name

    FROM foods

    LEFT JOIN categories
        ON foods.category_id = categories.id

    ORDER BY foods.id DESC
")->fetchAll();

$totalFoods = count($foods);

$availableFoods = 0;

foreach ($foods as $food) {

    if ($food['status'] === 'available') {
        $availableFoods++;
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Food Management | Trice Kitchen</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #101827;
    color: white;
}

.sidebar {
    width: 250px;
    height: 100vh;
    background: #172235;
    position: fixed;
    left: 0;
    top: 0;
    padding: 25px 15px;
    overflow-y: auto;
}

.logo {
    color: #ff9f1c;
    font-size: 23px;
    font-weight: bold;
    padding: 10px;
    margin-bottom: 35px;
}

.sidebar a {
    display: block;
    text-decoration: none;
    color: #b8c4d6;
    padding: 14px;
    border-radius: 7px;
    margin-bottom: 8px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #ff9f1c;
    color: #101827;
}

.logout {
    color: #ff7777 !important;
    margin-top: 30px;
}

.main {
    margin-left: 250px;
    padding: 30px;
}

.header {
    margin-bottom: 25px;
}

.header h1 {
    margin-bottom: 8px;
}

.header p {
    color: #aab5c5;
}

.stats {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    background: #1b2638;
    border: 1px solid #29374d;
    padding: 20px;
    border-radius: 12px;
}

.stat-card p {
    color: #aab5c5;
    margin-bottom: 10px;
}

.stat-card h2 {
    color: #ff9f1c;
    font-size: 28px;
}

.form-box,
.table-box {
    background: #1b2638;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 25px;
    border: 1px solid #29374d;
}

.form-box h2,
.table-box h2 {
    margin-bottom: 20px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
}

input,
select,
textarea {
    width: 100%;
    padding: 13px;
    background: #101827;
    border: 1px solid #34445c;
    color: white;
    border-radius: 7px;
    outline: none;
}

input:focus,
select:focus,
textarea:focus {
    border-color: #ff9f1c;
}

textarea {
    resize: vertical;
    min-height: 85px;
}

select option {
    background: #101827;
}

.btn {
    padding: 11px 17px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-weight: bold;
    text-decoration: none;
    display: inline-block;
}

.primary-btn {
    background: #ff9f1c;
    color: #101827;
    margin-top: 20px;
}

.cancel-btn {
    background: #34445c;
    color: white;
    margin-top: 20px;
    margin-left: 8px;
}

.edit-btn {
    background: #235b91;
    color: white;
}

.toggle-btn {
    background: #34445c;
    color: white;
}

.delete-btn {
    background: #9b3030;
    color: white;
}

.message {
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
    overflow-wrap: anywhere;
}

.success {
    background: #163c2b;
    color: #7dffae;
}

.error {
    background: #49252b;
    color: #ff9999;
}

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

th,
td {
    padding: 14px;
    border-bottom: 1px solid #34445c;
    text-align: left;
}

th {
    color: #ff9f1c;
}

td {
    color: #d3dbe7;
}

.food-image {
    width: 65px;
    height: 55px;
    object-fit: cover;
    border-radius: 7px;
    background: #101827;
}

.no-image {
    width: 65px;
    height: 55px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #34445c;
    border-radius: 7px;
    color: #aab5c5;
    font-size: 11px;
}

.status {
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 12px;
}

.available {
    background: #164b32;
    color: #75ffad;
}

.unavailable {
    background: #49252b;
    color: #ff9999;
}

.actions {
    display: flex;
    gap: 7px;
    flex-wrap: wrap;
}

.empty {
    text-align: center;
    padding: 25px;
    color: #aab5c5;
}

@media(max-width: 750px) {

    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    .main {
        margin-left: 0;
        padding: 18px;
    }

    .form-grid,
    .stats {
        grid-template-columns: 1fr;
    }
}

</style>

</head>

<body>

<aside class="sidebar">

    <div class="logo">TRICE KITCHEN</div>

    <a href="index.php">Dashboard</a>

    <a href="foods.php" class="active">Foods</a>

    <a href="categories.php">Categories</a>

    <a href="daily_menu.php">Daily Menu</a>

    <a href="orders.php">Orders</a>

    <a href="customers.php">Customers</a>

    <a href="payments.php">Payments</a>

    <a href="delivery.php">Delivery</a>

    <a href="reports.php">Reports</a>

    <a href="settings.php">Settings</a>

    <a href="logout.php" class="logout">Logout</a>

</aside>

<main class="main">

    <div class="header">

        <h1>Food Management</h1>

        <p>Add, edit and manage foods available at Trice Kitchen.</p>

    </div>

    <?php if ($message !== ''): ?>

        <div class="message <?= $messageType ?>">

            <?= htmlspecialchars($message) ?>

        </div>

    <?php endif; ?>

    <div class="stats">

        <div class="stat-card">

            <p>Total Foods</p>

            <h2><?= $totalFoods ?></h2>

        </div>

        <div class="stat-card">

            <p>Available Foods</p>

            <h2><?= $availableFoods ?></h2>

        </div>

    </div>

    <section class="form-box">

        <h2>
            <?= $editFood ? 'Edit Food' : 'Add New Food' ?>
        </h2>

        <?php if (count($categories) === 0): ?>

            <p class="empty">

                You need to create an active category before adding food.

                <br><br>

                <a href="categories.php" style="color:#ff9f1c;">
                    Create Category
                </a>

            </p>

        <?php else: ?>

            <form method="POST" enctype="multipart/form-data">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($csrfToken) ?>"
                >

                <input type="hidden" name="action" value="save_food">

                <input
                    type="hidden"
                    name="food_id"
                    value="<?= (int)($editFood['id'] ?? 0) ?>"
                >

                <div class="form-grid">

                    <div class="form-group">

                        <label>Food Name (Kiswahili) *</label>

                        <input
                            type="text"
                            name="name_sw"
                            required
                            value="<?= htmlspecialchars($editFood['name_sw'] ?? '') ?>"
                            placeholder="Mfano: Wali Nyama"
                        >

                    </div>

                    <div class="form-group">

                        <label>Food Name (English) *</label>

                        <input
                            type="text"
                            name="name_en"
                            required
                            value="<?= htmlspecialchars($editFood['name_en'] ?? '') ?>"
                            placeholder="Example: Rice and Meat"
                        >

                    </div>

                    <div class="form-group">

                        <label>Category *</label>

                        <select name="category_id" required>

                            <option value="">Select Category</option>

                            <?php foreach ($categories as $category): ?>

                                <option
                                    value="<?= (int)$category['id'] ?>"
                                    <?= (int)($editFood['category_id'] ?? 0) === (int)$category['id'] ? 'selected' : '' ?>
                                >

                                    <?= htmlspecialchars($category['name_sw']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="form-group">

                        <label>Price (TSHS) *</label>

                        <input
                            type="number"
                            name="price"
                            min="1"
                            step="1"
                            required
                            value="<?= htmlspecialchars((string)($editFood['price'] ?? '')) ?>"
                            placeholder="Mfano: 5000"
                        >

                    </div>

                    <div class="form-group">

                        <label>Description (Kiswahili)</label>

                        <textarea
                            name="description_sw"
                            placeholder="Elezea chakula hiki..."
                        ><?= htmlspecialchars($editFood['description_sw'] ?? '') ?></textarea>

                    </div>

                    <div class="form-group">

                        <label>Description (English)</label>

                        <textarea
                            name="description_en"
                            placeholder="Describe this food..."
                        ><?= htmlspecialchars($editFood['description_en'] ?? '') ?></textarea>

                    </div>

                    <div class="form-group">

                        <label>Food Image (JPG, PNG, WEBP)</label>

                        <input
                            type="file"
                            name="image"
                            accept=".jpg,.jpeg,.png,.webp"
                        >

                        <small style="color:#aab5c5;">
                            Maximum image size: 3MB.
                        </small>

                        <?php if (!empty($editFood['image'])): ?>

                            <p style="margin-top:10px;">
                                Current image:
                            </p>

                            <img
                                src="<?= $imageDirectory . rawurlencode(basename($editFood['image'])) ?>"
                                class="food-image"
                                alt="Current food image"
                            >

                        <?php endif; ?>

                    </div>

                </div>

                <button type="submit" class="btn primary-btn">

                    <?= $editFood ? 'Update Food' : '+ Add Food' ?>

                </button>

                <?php if ($editFood): ?>

                    <a href="foods.php" class="btn cancel-btn">
                        Cancel
                    </a>

                <?php endif; ?>

            </form>

        <?php endif; ?>

    </section>

    <section class="table-box">

        <h2>All Foods (<?= $totalFoods ?>)</h2>

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>

                        <th>Image</th>

                        <th>Food Name</th>

                        <th>Category</th>

                        <th>Price</th>

                        <th>Status</th>

                        <th>Actions</th>

                    </tr>

                </thead>

                <tbody>

                    <?php if ($totalFoods > 0): ?>

                        <?php foreach ($foods as $food): ?>

                            <tr>

                                <td>

                                    <?php if (!empty($food['image'])): ?>

                                        <img
                                            src="<?= $imageDirectory . rawurlencode(basename($food['image'])) ?>"
                                            class="food-image"
                                            alt="<?= htmlspecialchars($food['name_sw']) ?>"
                                        >

                                    <?php else: ?>

                                        <div class="no-image">
                                            No Image
                                        </div>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <?= htmlspecialchars($food['name_sw']) ?>

                                    <br>

                                    <small style="color:#aab5c5;">

                                        <?= htmlspecialchars($food['name_en']) ?>

                                    </small>

                                </td>

                                <td>

                                    <?= htmlspecialchars($food['category_name'] ?? 'Unassigned') ?>

                                </td>

                                <td>

                                    TSHS <?= number_format((float)$food['price']) ?>

                                </td>

                                <td>

                                    <span class="status <?= $food['status'] === 'available' ? 'available' : 'unavailable' ?>">

                                        <?= htmlspecialchars(ucfirst($food['status'])) ?>

                                    </span>

                                </td>

                                <td>

                                    <div class="actions">

                                        <a
                                            href="foods.php?edit=<?= (int)$food['id'] ?>"
                                            class="btn edit-btn"
                                        >
                                            Edit
                                        </a>

                                        <form method="POST">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($csrfToken) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="toggle_status"
                                            >

                                            <input
                                                type="hidden"
                                                name="food_id"
                                                value="<?= (int)$food['id'] ?>"
                                            >

                                            <button type="submit" class="btn toggle-btn">

                                                <?= $food['status'] === 'available' ? 'Unavailable' : 'Available' ?>

                                            </button>

                                        </form>

                                        <form
                                            method="POST"
                                            onsubmit="return confirm('Are you sure you want to delete this food?');"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($csrfToken) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="delete_food"
                                            >

                                            <input
                                                type="hidden"
                                                name="food_id"
                                                value="<?= (int)$food['id'] ?>"
                                            >

                                            <button type="submit" class="btn delete-btn">
                                                Delete
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="6" class="empty">

                                No foods added yet. Add your first food above.

                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

</body>
</html>