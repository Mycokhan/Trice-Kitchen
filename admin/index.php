<?php
session_start();
require_once __DIR__ . "/../config.php";

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$adminName = $_SESSION['admin_name'] ?? 'Administrator';
$dashboardError = '';

try {
    $totalFoods = (int)$conn->query("SELECT COUNT(*) FROM foods")->fetchColumn();
    $totalOrders = (int)$conn->query("SELECT COUNT(*) FROM orders")->fetchColumn();
    $totalCustomers = (int)$conn->query("SELECT COUNT(*) FROM customers")->fetchColumn();
    $pendingOrders = (int)$conn->query("SELECT COUNT(*) FROM orders WHERE order_status='pending'")->fetchColumn();

    $recentOrders = $conn->query("
        SELECT * FROM orders ORDER BY created_at DESC LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
    error_log("Dashboard error: " . $ex->getMessage());
    $totalFoods = $totalOrders = $totalCustomers = $pendingOrders = 0;
    $recentOrders = [];
    $dashboardError = "Unable to load dashboard information. Please check the database.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard | Trice Kitchen</title>
<style>
*{margin:0;padding:0;box-sizing:border-box;font-family:Arial,sans-serif}
body{background:#101827;color:#fff;min-height:100vh}
.main{margin-left:260px;padding:30px;min-height:100vh}
.menu-toggle{display:none;background:#ff9f1c;color:#101827;border:0;padding:11px 16px;border-radius:7px;font-size:17px;font-weight:bold;cursor:pointer;margin-bottom:20px}
.topbar{display:flex;justify-content:space-between;align-items:center;gap:15px;margin-bottom:30px;flex-wrap:wrap}
.topbar h1{font-size:28px}.welcome{color:#aab5c5;margin-top:8px;line-height:1.5}
.admin-name{background:#1b2638;padding:12px 18px;border-radius:8px;border:1px solid #34445c}
.error-message{background:#54252b;color:#ffb8b8;border:1px solid #8b3b45;padding:15px;border-radius:8px;margin-bottom:20px}
.cards{display:grid;grid-template-columns:repeat(4,1fr);gap:18px;margin-bottom:35px}
.card{background:#1b2638;padding:25px;border-radius:12px;border:1px solid #29374d;transition:.2s}
.card:hover{transform:translateY(-3px);border-color:#ff9f1c}
.card p{color:#aab5c5;margin-bottom:15px}.card h2{font-size:30px;color:#ff9f1c}
.section{background:#1b2638;padding:25px;border-radius:12px;overflow-x:auto;border:1px solid #29374d}
.section h2{margin-bottom:20px}
table{width:100%;border-collapse:collapse;min-width:700px}
th,td{padding:14px;text-align:left;border-bottom:1px solid #34445c}
th{color:#ff9f1c}td{color:#d3dbe7}
.empty{color:#aab5c5;text-align:center;padding:25px}
.view-btn{display:inline-block;background:#286090;color:#fff;padding:9px 14px;border-radius:6px;text-decoration:none;font-size:13px}
.view-btn:hover{background:#1d4f7a}
.status{display:inline-block;padding:6px 10px;border-radius:20px;background:#34445c;font-size:12px;text-transform:capitalize}
@media(max-width:1100px){.cards{grid-template-columns:repeat(2,1fr)}}
@media(max-width:750px){.main{margin-left:0;padding:20px}.menu-toggle{display:inline-block}.cards{grid-template-columns:repeat(2,1fr)}.topbar{align-items:flex-start}}
@media(max-width:480px){.cards{grid-template-columns:1fr}.topbar h1{font-size:24px}.main{padding:15px}.section{padding:18px}}
</style>
</head>
<body>
<?php require_once __DIR__ . "/sidebar.php"; ?>
<main class="main">
    <button class="menu-toggle" type="button" onclick="toggleAdminSidebar()">☰ Menu</button>
    <div class="topbar">
        <div><h1>Dashboard</h1><p class="welcome">Welcome back, <?= e($adminName) ?>! Manage your kitchen from here.</p></div>
        <div class="admin-name">Administrator</div>
    </div>
    <?php if ($dashboardError): ?><div class="error-message"><?= e($dashboardError) ?></div><?php endif; ?>
    <div class="cards">
        <div class="card"><p>Total Foods</p><h2><?= $totalFoods ?></h2></div>
        <div class="card"><p>Total Orders</p><h2><?= $totalOrders ?></h2></div>
        <div class="card"><p>Total Customers</p><h2><?= $totalCustomers ?></h2></div>
        <div class="card"><p>Pending Orders</p><h2><?= $pendingOrders ?></h2></div>
    </div>
    <div class="section">
        <h2>Recent Orders</h2>
        <?php if ($recentOrders): ?>
        <table><thead><tr><th>Order Number</th><th>Customer</th><th>Phone</th><th>Total Amount</th><th>Status</th><th>Date</th><th>Action</th></tr></thead>
        <tbody><?php foreach ($recentOrders as $order): ?><tr>
            <td><?= e($order['order_number']) ?></td><td><?= e($order['customer_name']) ?></td>
            <td><?= e($order['customer_phone']) ?></td><td>TSHS <?= number_format((float)$order['total_amount']) ?></td>
            <td><span class="status"><?= e($order['order_status']) ?></span></td><td><?= e($order['created_at']) ?></td>
            <td><a class="view-btn" href="orders.php?view=<?= (int)$order['id'] ?>">View Details</a></td>
        </tr><?php endforeach; ?></tbody></table>
        <?php else: ?><div class="empty">No orders available yet.</div><?php endif; ?>
    </div>
</main>
</body>
</html>
