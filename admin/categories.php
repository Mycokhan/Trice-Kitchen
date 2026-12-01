<?php
session_start();
require_once "../config.php";

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

$message = "";
$messageType = "success";

// Add category
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['add_category'])) {

    $nameSw = trim($_POST['name_sw'] ?? '');
    $nameEn = trim($_POST['name_en'] ?? '');
    $descriptionSw = trim($_POST['description_sw'] ?? '');
    $descriptionEn = trim($_POST['description_en'] ?? '');

    if ($nameSw === "" || $nameEn === "") {
        $message = "Please enter category names in both languages.";
        $messageType = "error";
    } else {
        try {
            $stmt = $conn->prepare("
                INSERT INTO categories
                (name_sw, name_en, description_sw, description_en, status)
                VALUES (?, ?, ?, ?, 'active')
            ");

            $stmt->execute([
                $nameSw,
                $nameEn,
                $descriptionSw,
                $descriptionEn
            ]);

            $message = "Category added successfully!";

        } catch (PDOException $e) {
            error_log($e->getMessage());
            $message = "Failed to add category.";
            $messageType = "error";
        }
    }
}

// Change category status
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['toggle_status'])) {

    $categoryId = (int)($_POST['category_id'] ?? 0);

    if ($categoryId > 0) {
        $stmt = $conn->prepare("
            UPDATE categories
            SET status = IF(status = 'active', 'inactive', 'active')
            WHERE id = ?
        ");

        $stmt->execute([$categoryId]);

        $message = "Category status updated successfully!";
    }
}

// Get all categories
$categories = $conn->query("
    SELECT *
    FROM categories
    ORDER BY id DESC
")->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Categories | Trice Kitchen Admin</title>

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
    padding: 25px 15px;
    overflow-y: auto;
}

.logo {
    color: #ff9f1c;
    font-size: 23px;
    font-weight: bold;
    margin-bottom: 35px;
    padding: 10px;
}

.sidebar a {
    display: block;
    padding: 14px;
    color: #b8c4d6;
    text-decoration: none;
    border-radius: 7px;
    margin-bottom: 8px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #ff9f1c;
    color: #101827;
}

.logout {
    margin-top: 30px;
    color: #ff7777 !important;
}

.main {
    margin-left: 250px;
    padding: 30px;
}

.header {
    margin-bottom: 30px;
}

.header h1 {
    margin-bottom: 8px;
}

.header p {
    color: #aab5c5;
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
textarea:focus {
    border-color: #ff9f1c;
}

textarea {
    resize: vertical;
    min-height: 85px;
}

button {
    border: none;
    cursor: pointer;
    border-radius: 6px;
    font-weight: bold;
}

.add-btn {
    background: #ff9f1c;
    color: #101827;
    padding: 13px 22px;
    margin-top: 20px;
}

.add-btn:hover {
    background: #ffb347;
}

.message {
    padding: 13px;
    border-radius: 7px;
    margin-bottom: 20px;
}

.success {
    background: #163c2b;
    color: #7dffae;
}

.error {
    background: #49252b;
    color: #ff9999;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th, td {
    padding: 15px;
    border-bottom: 1px solid #34445c;
    text-align: left;
}

th {
    color: #ff9f1c;
}

.status {
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 12px;
}

.active-status {
    background: #164b32;
    color: #75ffad;
}

.inactive-status {
    background: #49252b;
    color: #ff9999;
}

.toggle-btn {
    padding: 8px 12px;
    background: #34445c;
    color: white;
}

.table-wrapper {
    overflow-x: auto;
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

    .form-grid {
        grid-template-columns: 1fr;
    }
}

</style>

</head>

<body>

<aside class="sidebar">

    <div class="logo">TRICE KITCHEN</div>

    <a href="index.php">Dashboard</a>
    <a href="foods.php">Foods</a>
    <a href="categories.php" class="active">Categories</a>
    <a href="daily_menu.php">Daily Menu</a>
    <a href="orders.php">Orders</a>
    <a href="customers.php">Customers</a>
    <a href="payments.php">Payments</a>
    <a href="delivery.php">Delivery</a>
    <a href="#" aria-disabled="true" onclick="return false;"
       title="This page has not been created yet"
       style="opacity:.45;cursor:not-allowed">Reports (Soon)</a>
    <a href="#" aria-disabled="true" onclick="return false;"
       title="This page has not been created yet"
       style="opacity:.45;cursor:not-allowed">Settings (Soon)</a>

    <a href="logout.php" class="logout">Logout</a>

</aside>

<main class="main">

    <div class="header">
        <h1>Food Categories</h1>
        <p>Manage your food categories in Kiswahili and English.</p>
    </div>

    <?php if ($message !== ""): ?>
        <div class="message <?= $messageType ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <section class="form-box">

        <h2>Add New Category</h2>

        <form method="POST">

            <div class="form-grid">

                <div class="form-group">
                    <label>Category Name (Kiswahili) *</label>
                    <input type="text" name="name_sw" required
                           placeholder="Mfano: Vinywaji">
                </div>

                <div class="form-group">
                    <label>Category Name (English) *</label>
                    <input type="text" name="name_en" required
                           placeholder="Example: Drinks">
                </div>

                <div class="form-group">
                    <label>Description (Kiswahili)</label>
                    <textarea name="description_sw"
                              placeholder="Maelezo ya category"></textarea>
                </div>

                <div class="form-group">
                    <label>Description (English)</label>
                    <textarea name="description_en"
                              placeholder="Category description"></textarea>
                </div>

            </div>

            <button type="submit" name="add_category" class="add-btn">
                + Add Category
            </button>

        </form>

    </section>

    <section class="table-box">

        <h2>All Categories (<?= count($categories) ?>)</h2>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Kiswahili</th>
                        <th>English</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (count($categories) > 0): ?>

                    <?php foreach ($categories as $category): ?>

                        <tr>

                            <td><?= (int)$category['id'] ?></td>

                            <td><?= htmlspecialchars($category['name_sw']) ?></td>

                            <td><?= htmlspecialchars($category['name_en']) ?></td>

                            <td>
                                <span class="status <?= $category['status'] === 'active' ? 'active-status' : 'inactive-status' ?>">
                                    <?= htmlspecialchars(ucfirst($category['status'])) ?>
                                </span>
                            </td>

                            <td>
                                <form method="POST">
                                    <input type="hidden" name="category_id"
                                           value="<?= (int)$category['id'] ?>">

                                    <button type="submit" name="toggle_status"
                                            class="toggle-btn">
                                        <?= $category['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                                    </button>
                                </form>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5" style="text-align:center;">
                            No categories found. Add your first category above.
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