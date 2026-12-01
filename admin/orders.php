<?php
session_start();
require_once __DIR__ . "/../config.php";
if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit; }

function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function money($v){return "TSHS ".number_format((float)$v);}
function statusLabel($v){return ucwords(str_replace('_',' ',$v));}

if(empty($_SESSION['csrf_token'])) $_SESSION['csrf_token']=bin2hex(random_bytes(32));
$csrfToken=$_SESSION['csrf_token']; $message=''; $messageType='success';
$orderStatuses=['pending'=>'Pending','confirmed'=>'Confirmed','preparing'=>'Preparing','ready'=>'Ready','out_for_delivery'=>'Out for Delivery','delivered'=>'Delivered','cancelled'=>'Cancelled'];

if($_SERVER['REQUEST_METHOD']==='POST'){
    if(empty($_POST['csrf_token'])||!hash_equals($csrfToken,$_POST['csrf_token'])){$message="Invalid request. Please refresh the page.";$messageType='error';}
    elseif(($_POST['action']??'')==='update_status'){
        $orderId=(int)($_POST['order_id']??0);$newStatus=$_POST['order_status']??'';
        if($orderId<=0||!isset($orderStatuses[$newStatus])){$message="Invalid order information.";$messageType='error';}
        else{
            try{
                $stmt=$conn->prepare("SELECT id,service_type FROM orders WHERE id=?");$stmt->execute([$orderId]);$order=$stmt->fetch(PDO::FETCH_ASSOC);
                if(!$order)throw new Exception("Order not found.");
                if($order['service_type']==='pickup'&&$newStatus==='out_for_delivery')throw new Exception("Pickup orders cannot be marked as out for delivery.");
                if($newStatus==='delivered'){
                    $stmt=$conn->prepare("SELECT COUNT(*) FROM payments WHERE order_id=? AND payment_status='verified'");$stmt->execute([$orderId]);
                    if((int)$stmt->fetchColumn()<1)throw new Exception("Confirm the payment before marking this order as delivered.");
                }
                $stmt=$conn->prepare("UPDATE orders SET order_status=? WHERE id=?");$stmt->execute([$newStatus,$orderId]);
                $message="Order status updated successfully!";
            }catch(Throwable $ex){error_log("Order update: ".$ex->getMessage());$message=$ex->getMessage();$messageType='error';}
        }
    }
}

$search=trim($_GET['search']??'');$statusFilter=$_GET['status']??'';
$sql="SELECT o.*,c.fullname AS registered_customer_name,c.phone AS registered_customer_phone FROM orders o LEFT JOIN customers c ON o.customer_id=c.id WHERE 1=1";
$params=[];
if($search!==''){$sql.=" AND (o.order_number LIKE ? OR o.customer_name LIKE ? OR o.customer_phone LIKE ?)";$term="%".$search."%";array_push($params,$term,$term,$term);}
if(isset($orderStatuses[$statusFilter])){$sql.=" AND o.order_status=?";$params[]=$statusFilter;}
$sql.=" ORDER BY o.created_at DESC";
$stmt=$conn->prepare($sql);$stmt->execute($params);$orders=$stmt->fetchAll(PDO::FETCH_ASSOC);

$totalOrders=(int)$conn->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$pendingOrders=(int)$conn->query("SELECT COUNT(*) FROM orders WHERE order_status='pending'")->fetchColumn();
$preparingOrders=(int)$conn->query("SELECT COUNT(*) FROM orders WHERE order_status='preparing'")->fetchColumn();
$completedOrders=(int)$conn->query("SELECT COUNT(*) FROM orders WHERE order_status='delivered'")->fetchColumn();

$selectedOrder=null;$orderItems=[];$orderPayments=[];
if(isset($_GET['view'])&&(int)$_GET['view']>0){
    $viewId=(int)$_GET['view'];
    $stmt=$conn->prepare("SELECT o.*,c.fullname AS registered_customer_name,c.phone AS registered_customer_phone FROM orders o LEFT JOIN customers c ON o.customer_id=c.id WHERE o.id=?");
    $stmt->execute([$viewId]);$selectedOrder=$stmt->fetch(PDO::FETCH_ASSOC);
    if($selectedOrder){
        $stmt=$conn->prepare("SELECT oi.*,f.image AS food_image FROM order_items oi LEFT JOIN foods f ON oi.food_id=f.id WHERE oi.order_id=?");
        $stmt->execute([$viewId]);$orderItems=$stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt=$conn->prepare("SELECT * FROM payments WHERE order_id=? ORDER BY id DESC");
        $stmt->execute([$viewId]);$orderPayments=$stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Orders Management | Trice Kitchen</title>
<style>
*{margin:0;padding:0;box-sizing:border-box;font-family:Arial,sans-serif}body{background:#101827;color:#fff}.main{margin-left:260px;padding:30px}
.menu-toggle{display:none;background:#ff9f1c;color:#101827;border:0;padding:10px 15px;border-radius:7px;font-weight:bold;margin-bottom:18px}
.header{margin-bottom:25px}.header p{color:#aab5c5;margin-top:8px}.message{padding:14px;border-radius:7px;margin-bottom:20px}.success{background:#163c2b;color:#7dffae}.error{background:#49252b;color:#ff9999}
.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:15px;margin-bottom:25px}.stat-card,.box{background:#1b2638;border:1px solid #29374d;padding:22px;border-radius:12px}
.stat-card p{color:#aab5c5;margin-bottom:10px}.stat-card h2{color:#ff9f1c;font-size:26px}.box{margin-bottom:25px}.box h2{margin-bottom:20px}
.search-form,.status-form{display:flex;gap:12px;flex-wrap:wrap;align-items:end}.form-group{flex:1;min-width:180px}.form-group label{display:block;margin-bottom:8px}
input,select{width:100%;padding:12px;background:#101827;border:1px solid #34445c;color:#fff;border-radius:7px;outline:none}
.btn{padding:11px 16px;border:0;border-radius:6px;cursor:pointer;font-weight:bold;text-decoration:none;display:inline-block}
.primary-btn{background:#ff9f1c;color:#101827}.view-btn{background:#235b91;color:#fff}.back-btn{background:#34445c;color:#fff}
.table-wrapper{overflow-x:auto}table{width:100%;border-collapse:collapse;min-width:950px}th,td{padding:14px;border-bottom:1px solid #34445c;text-align:left;vertical-align:middle}th{color:#ff9f1c;white-space:nowrap}td{color:#d3dbe7}
.status{display:inline-block;padding:6px 10px;border-radius:20px;font-size:12px;white-space:nowrap;background:#34445c}
.pending{background:#493c19;color:#ffdb75}.confirmed{background:#163b58;color:#80c8ff}.preparing{background:#4a2d19;color:#ffb878}.ready{background:#243c53;color:#9fd6ff}.out_for_delivery{background:#34305a;color:#c3b8ff}.delivered{background:#164b32;color:#75ffad}.cancelled{background:#49252b;color:#ff9999}
.empty{color:#aab5c5;text-align:center;padding:30px}.details-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:15px;margin-top:20px}
.detail-item{background:#101827;padding:16px;border-radius:8px;border:1px solid #34445c;overflow-wrap:anywhere}.detail-item small{color:#aab5c5;display:block;margin-bottom:7px}
.order-product{display:flex;align-items:center;gap:12px}.order-product img{width:55px;height:50px;object-fit:cover;border-radius:6px}.no-image{width:55px;height:50px;background:#34445c;border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:10px}
.total-box{text-align:right;color:#ff9f1c;font-size:17px;font-weight:bold;line-height:1.8;margin-top:20px}
@media(max-width:1100px){.stats{grid-template-columns:repeat(2,1fr)}}@media(max-width:750px){.main{margin-left:0;padding:18px}.menu-toggle{display:inline-block}.stats,.details-grid{grid-template-columns:1fr}.search-form{flex-direction:column;align-items:stretch}}
</style></head><body>
<?php require_once __DIR__ . "/sidebar.php"; ?>
<main class="main"><button class="menu-toggle" type="button" onclick="toggleAdminSidebar()">☰ Menu</button>
<div class="header"><h1>Orders Management</h1><p>View, manage and process customer orders.</p></div>
<?php if($message!==''): ?><div class="message <?= e($messageType) ?>"><?= e($message) ?></div><?php endif; ?>
<div class="stats"><div class="stat-card"><p>Total Orders</p><h2><?= $totalOrders ?></h2></div><div class="stat-card"><p>Pending Orders</p><h2><?= $pendingOrders ?></h2></div><div class="stat-card"><p>Preparing Orders</p><h2><?= $preparingOrders ?></h2></div><div class="stat-card"><p>Delivered Orders</p><h2><?= $completedOrders ?></h2></div></div>
<?php if($selectedOrder): ?>
<section class="box"><h2>Order Details</h2><a href="orders.php" class="btn back-btn">← Back to Orders</a>
<div class="details-grid">
<div class="detail-item"><small>Order Number</small><strong><?= e($selectedOrder['order_number']) ?></strong></div>
<div class="detail-item"><small>Customer Name</small><strong><?= e($selectedOrder['customer_name']) ?></strong></div>
<div class="detail-item"><small>Phone Number</small><strong><?= e($selectedOrder['customer_phone']) ?></strong></div>
<div class="detail-item"><small>Service Type</small><strong><?= e(ucfirst($selectedOrder['service_type'])) ?></strong></div>
<div class="detail-item"><small>Delivery Address</small><strong><?= e($selectedOrder['delivery_address']?:'Not applicable') ?></strong></div>
<div class="detail-item"><small>Order Date</small><strong><?= e($selectedOrder['created_at']) ?></strong></div>
<div class="detail-item"><small>Payment Status</small><strong><?= e(ucfirst($selectedOrder['payment_status'])) ?></strong></div>
<div class="detail-item"><small>Order Status</small><strong><?= e(statusLabel($selectedOrder['order_status'])) ?></strong></div>
</div>
<?php if(!empty($selectedOrder['special_instructions'])): ?><div class="detail-item" style="margin-top:15px"><small>Special Instructions</small><?= nl2br(e($selectedOrder['special_instructions'])) ?></div><?php endif; ?>
</section>
<section class="box"><h2>Ordered Foods</h2><div class="table-wrapper"><table><thead><tr><th>Food</th><th>Quantity</th><th>Unit Price</th><th>Subtotal</th></tr></thead><tbody>
<?php if($orderItems): foreach($orderItems as $item): ?><tr><td><div class="order-product"><?php if($item['food_image']): ?><img src="../uploads/foods/<?= rawurlencode(basename($item['food_image'])) ?>" alt="<?= e($item['food_name']) ?>"><?php else: ?><div class="no-image">No Image</div><?php endif; ?><?= e($item['food_name']) ?></div></td><td><?= (int)$item['quantity'] ?></td><td><?= money($item['unit_price']) ?></td><td><?= money($item['subtotal']) ?></td></tr><?php endforeach; else: ?><tr><td colspan="4" class="empty">No order items found.</td></tr><?php endif; ?>
</tbody></table></div><div class="total-box">Subtotal: <?= money($selectedOrder['subtotal']) ?><br>Delivery Fee: <?= money($selectedOrder['delivery_fee']) ?><br>Discount: <?= money($selectedOrder['discount']) ?><br>Total: <?= money($selectedOrder['total_amount']) ?></div></section>
<section class="box"><h2>Payment Information</h2><?php if($orderPayments): ?><div class="table-wrapper"><table><thead><tr><th>Method</th><th>Amount</th><th>Reference</th><th>Status</th><th>Date</th></tr></thead><tbody>
<?php foreach($orderPayments as $p): ?><tr><td><?= e(ucwords(str_replace('_',' ',$p['payment_method']))) ?></td><td><?= money($p['amount']) ?></td><td><?= e($p['transaction_reference']?:'N/A') ?></td><td><?= e(ucfirst($p['payment_status'])) ?></td><td><?= e($p['paid_at']?:$p['created_at']) ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php else: ?><p class="empty">No payment records found for this order.</p><?php endif; ?></section>
<section class="box"><h2>Update Order Status</h2><form method="POST" class="status-form">
<input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="update_status"><input type="hidden" name="order_id" value="<?= (int)$selectedOrder['id'] ?>">
<select name="order_status" required><?php foreach($orderStatuses as $value=>$label): ?><option value="<?= e($value) ?>" <?= $selectedOrder['order_status']===$value?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select>
<button class="btn primary-btn" type="submit">Update Status</button></form></section>
<?php elseif(isset($_GET['view'])): ?><section class="box"><p class="empty">Order not found. <a href="orders.php" style="color:#ff9f1c">Back to orders</a></p></section>
<?php else: ?>
<section class="box"><h2>Search Orders</h2><form method="GET" class="search-form">
<div class="form-group"><label>Search Order / Customer</label><input name="search" value="<?= e($search) ?>" placeholder="Order number, name or phone"></div>
<div class="form-group"><label>Filter by Status</label><select name="status"><option value="">All Orders</option><?php foreach($orderStatuses as $v=>$label): ?><option value="<?= e($v) ?>" <?= $statusFilter===$v?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
<button class="btn primary-btn">Search</button><a href="orders.php" class="btn back-btn">Reset</a></form></section>
<section class="box"><h2>All Orders (<?= count($orders) ?>)</h2><div class="table-wrapper"><table><thead><tr><th>Order Number</th><th>Customer</th><th>Phone</th><th>Service</th><th>Total</th><th>Payment</th><th>Order Status</th><th>Date</th><th>Action</th></tr></thead><tbody>
<?php if($orders): foreach($orders as $o): ?><tr><td><strong><?= e($o['order_number']) ?></strong></td><td><?= e($o['customer_name']) ?></td><td><?= e($o['customer_phone']) ?></td><td><?= e(ucfirst($o['service_type'])) ?></td><td><?= money($o['total_amount']) ?></td><td><span class="status <?= $o['payment_status']==='paid'?'delivered':($o['payment_status']==='failed'?'cancelled':'pending') ?>"><?= e(ucfirst($o['payment_status'])) ?></span></td><td><span class="status <?= e($o['order_status']) ?>"><?= e(statusLabel($o['order_status'])) ?></span></td><td><?= e(date('d M Y H:i',strtotime($o['created_at']))) ?></td><td><a class="btn view-btn" href="orders.php?view=<?= (int)$o['id'] ?>">View Details</a></td></tr><?php endforeach; else: ?><tr><td colspan="9" class="empty">No orders found.</td></tr><?php endif; ?>
</tbody></table></div></section><?php endif; ?>
</main></body></html>
