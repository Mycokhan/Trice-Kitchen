<?php
session_start();
require_once __DIR__ . "/../config.php";
if (!isset($_SESSION['admin_id'])) { header("Location: login.php"); exit; }

function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrfToken = $_SESSION['csrf_token'];
$message = '';
$messageType = 'success';

$selectedDate = $_GET['date'] ?? date('Y-m-d');
$dateObject = DateTime::createFromFormat('Y-m-d', $selectedDate);
if (!$dateObject || $dateObject->format('Y-m-d') !== $selectedDate) $selectedDate = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST['csrf_token']) || !hash_equals($csrfToken, $_POST['csrf_token'])) {
        $message = "Invalid request. Please refresh the page."; $messageType = 'error';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'add_menu') {
            $foodId = (int)($_POST['food_id'] ?? 0);
            $menuDate = $_POST['menu_date'] ?? '';
            $mealTime = $_POST['meal_time'] ?? '';
            $validMeals = ['breakfast','lunch','dinner'];
            $dateCheck = DateTime::createFromFormat('Y-m-d', $menuDate);
            if ($foodId <= 0 || !$dateCheck || $dateCheck->format('Y-m-d') !== $menuDate || !in_array($mealTime,$validMeals,true)) {
                $message = "Please provide valid menu information."; $messageType = 'error';
            } else {
                try {
                    $stmt = $conn->prepare("SELECT id FROM foods WHERE id=? AND status='available'");
                    $stmt->execute([$foodId]);
                    if (!$stmt->fetch()) throw new Exception("Selected food is unavailable or does not exist.");
                    $stmt = $conn->prepare("INSERT INTO daily_menus (food_id,menu_date,meal_time) VALUES (?,?,?)");
                    $stmt->execute([$foodId,$menuDate,$mealTime]);
                    $message = "Food successfully added to the daily menu!";
                    $selectedDate = $menuDate;
                } catch (PDOException $ex) {
                    error_log("Daily menu error: ".$ex->getMessage());
                    $message = $ex->getCode()==='23000' ? "This food is already in this meal menu for the selected date." : "Unable to add food. Please try again.";
                    $messageType = 'error';
                } catch (Exception $ex) { $message=$ex->getMessage(); $messageType='error'; }
            }
        } elseif ($action === 'remove_menu') {
            $menuId = (int)($_POST['menu_id'] ?? 0);
            if ($menuId <= 0) { $message="Invalid menu item."; $messageType='error'; }
            else {
                try {
                    $stmt=$conn->prepare("DELETE FROM daily_menus WHERE id=?");
                    $stmt->execute([$menuId]);
                    $message="Food removed from daily menu successfully!";
                } catch(PDOException $ex) {
                    error_log("Daily menu delete error: ".$ex->getMessage());
                    $message="Unable to remove food from daily menu."; $messageType='error';
                }
            }
        }
    }
}

$foods = $conn->query("SELECT id,name_sw,name_en,price FROM foods WHERE status='available' ORDER BY name_sw ASC")->fetchAll(PDO::FETCH_ASSOC);
$stmt=$conn->prepare("SELECT dm.id AS menu_id,dm.menu_date,dm.meal_time,f.id AS food_id,f.name_sw,f.name_en,f.price,f.image,f.status,c.name_sw AS category_name
FROM daily_menus dm INNER JOIN foods f ON dm.food_id=f.id LEFT JOIN categories c ON f.category_id=c.id
WHERE dm.menu_date=? ORDER BY FIELD(dm.meal_time,'breakfast','lunch','dinner'),f.name_sw ASC");
$stmt->execute([$selectedDate]); $dailyMenus=$stmt->fetchAll(PDO::FETCH_ASSOC);
$counts=['breakfast'=>0,'lunch'=>0,'dinner'=>0];
foreach($dailyMenus as $menu) if(isset($counts[$menu['meal_time']])) $counts[$menu['meal_time']]++;
$mealLabels=['breakfast'=>'Breakfast','lunch'=>'Lunch','dinner'=>'Dinner'];
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Daily Menu | Trice Kitchen</title>
<style>
*{margin:0;padding:0;box-sizing:border-box;font-family:Arial,sans-serif}body{background:#101827;color:#fff}
.main{margin-left:260px;padding:30px}.menu-toggle{display:none;background:#ff9f1c;color:#101827;border:0;padding:10px 15px;border-radius:7px;font-weight:bold;margin-bottom:18px}
.header{margin-bottom:25px}.header p{color:#aab5c5;margin-top:8px}.message{padding:14px;border-radius:7px;margin-bottom:20px}.success{background:#163c2b;color:#7dffae}.error{background:#49252b;color:#ff9999}
.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:15px;margin-bottom:25px}.stat-card,.box{background:#1b2638;border:1px solid #29374d;padding:22px;border-radius:12px}
.stat-card p{color:#aab5c5;margin-bottom:10px}.stat-card h2{color:#ff9f1c;font-size:26px}.box{margin-bottom:25px}.box h2{margin-bottom:20px}
.form-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:18px}.form-group label{display:block;margin-bottom:8px}
input,select{width:100%;padding:13px;background:#101827;border:1px solid #34445c;color:#fff;border-radius:7px;outline:none}
.btn{padding:12px 18px;border:0;border-radius:7px;cursor:pointer;font-weight:bold;text-decoration:none;display:inline-block}
.primary-btn{background:#ff9f1c;color:#101827;margin-top:18px}.delete-btn{background:#9b3030;color:#fff}
.date-filter{display:flex;align-items:end;gap:12px;margin-bottom:20px;flex-wrap:wrap}.date-filter .form-group{min-width:220px}
.menu-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:18px}.menu-card{background:#101827;border:1px solid #34445c;border-radius:10px;overflow:hidden}
.menu-card img{width:100%;height:150px;object-fit:cover}.no-image{height:150px;display:flex;align-items:center;justify-content:center;background:#29374d;color:#aab5c5}
.menu-info{padding:16px}.menu-info h3{margin:8px 0}.menu-info p{color:#aab5c5;font-size:13px;margin-bottom:8px}.price{color:#ff9f1c!important;font-size:16px!important;font-weight:bold}
.meal-badge{display:inline-block;padding:6px 10px;background:#34445c;color:#ffcf8b;border-radius:20px;font-size:12px}
.empty{color:#aab5c5;text-align:center;padding:30px;background:#101827;border-radius:8px}.remove-form{margin-top:12px}
@media(max-width:1000px){.stats{grid-template-columns:repeat(2,1fr)}.form-grid{grid-template-columns:1fr}}
@media(max-width:750px){.main{margin-left:0;padding:18px}.menu-toggle{display:inline-block}.stats{grid-template-columns:1fr 1fr}}
@media(max-width:480px){.stats{grid-template-columns:1fr}}
</style></head><body>
<?php require_once __DIR__ . "/sidebar.php"; ?>
<main class="main">
<button class="menu-toggle" type="button" onclick="toggleAdminSidebar()">☰ Menu</button>
<div class="header"><h1>Daily Menu Management</h1><p>Manage breakfast, lunch and dinner menus for each day.</p></div>
<?php if($message!==''): ?><div class="message <?= e($messageType) ?>"><?= e($message) ?></div><?php endif; ?>
<div class="stats">
<div class="stat-card"><p>Total Menu Items</p><h2><?= count($dailyMenus) ?></h2></div>
<div class="stat-card"><p>Breakfast</p><h2><?= $counts['breakfast'] ?></h2></div>
<div class="stat-card"><p>Lunch</p><h2><?= $counts['lunch'] ?></h2></div>
<div class="stat-card"><p>Dinner</p><h2><?= $counts['dinner'] ?></h2></div>
</div>
<section class="box"><h2>+ Add Food to Daily Menu</h2>
<?php if(!$foods): ?><div class="empty">No available foods found.<br><br><a href="foods.php" style="color:#ff9f1c">Add Foods First</a></div>
<?php else: ?><form method="POST">
<input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="add_menu">
<div class="form-grid">
<div class="form-group"><label>Select Food *</label><select name="food_id" required><option value="">Choose Food</option>
<?php foreach($foods as $food): ?><option value="<?= (int)$food['id'] ?>"><?= e($food['name_sw']) ?> - TSHS <?= number_format((float)$food['price']) ?></option><?php endforeach; ?>
</select></div>
<div class="form-group"><label>Select Date *</label><input type="date" name="menu_date" value="<?= e($selectedDate) ?>" required></div>
<div class="form-group"><label>Meal Time *</label><select name="meal_time" required><option value="">Choose Meal</option><option value="breakfast">Breakfast</option><option value="lunch">Lunch</option><option value="dinner">Dinner</option></select></div>
</div><button class="btn primary-btn" type="submit">Add to Daily Menu</button></form><?php endif; ?>
</section>
<section class="box"><h2>View Daily Menu</h2>
<form method="GET" class="date-filter"><div class="form-group"><label>Select Date</label><input type="date" name="date" value="<?= e($selectedDate) ?>" required></div>
<button class="btn primary-btn" type="submit">View Menu</button><a class="btn" href="daily_menu.php" style="background:#34445c;color:#fff">Today</a></form>
<p style="color:#aab5c5;margin-bottom:20px">Showing menu for: <strong style="color:#ff9f1c"><?= e(date('d M Y',strtotime($selectedDate))) ?></strong></p>
<?php if(!$dailyMenus): ?><div class="empty">No foods have been added to this day's menu yet.</div>
<?php else: ?><div class="menu-grid"><?php foreach($dailyMenus as $menu): ?><div class="menu-card">
<?php if(!empty($menu['image'])): ?><img src="../uploads/foods/<?= rawurlencode(basename($menu['image'])) ?>" alt="<?= e($menu['name_sw']) ?>"><?php else: ?><div class="no-image">No Food Image</div><?php endif; ?>
<div class="menu-info"><span class="meal-badge"><?= e($mealLabels[$menu['meal_time']]??ucfirst($menu['meal_time'])) ?></span>
<h3><?= e($menu['name_sw']) ?></h3><p><?= e($menu['name_en']) ?></p><p>Category: <?= e($menu['category_name']??'Unassigned') ?></p>
<p class="price">TSHS <?= number_format((float)$menu['price']) ?></p>
<?php if($menu['status']!=='available'): ?><p style="color:#ff9999">Currently unavailable</p><?php endif; ?>
<form method="POST" class="remove-form" onsubmit="return confirm('Remove this food from the daily menu?')">
<input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="remove_menu"><input type="hidden" name="menu_id" value="<?= (int)$menu['menu_id'] ?>">
<button class="btn delete-btn" type="submit">Remove from Menu</button></form></div></div><?php endforeach; ?></div><?php endif; ?>
</section></main></body></html>
