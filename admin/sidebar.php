<?php
// Shared navigation for all Trice Kitchen admin pages.
$currentPage = basename($_SERVER['PHP_SELF']);

$menuItems = [
    'Dashboard' => 'index.php',
    'Foods' => 'foods.php',
    'Categories' => 'categories.php',
    'Daily Menu' => 'daily_menu.php',
    'Orders' => 'orders.php',
    'Customers' => 'customers.php',
    'Payments' => 'payments.php',
    'Payment Settings' => 'payment_settings.php',
    'Delivery' => 'delivery.php',
    'Delivery Personnel' => 'delivery_personnel.php',
    'Reports' => 'reports.php',
    'Settings' => 'settings.php'
];

if (!function_exists('admin_e')) {
    function admin_e($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}
?>

<style>
.admin-sidebar {
    width:260px;
    height:100vh;
    background:#172235;
    position:fixed;
    left:0;
    top:0;
    padding:25px 15px;
    overflow-y:auto;
    z-index:1000;
    transition:transform .3s ease;
    border-right:1px solid #29374d;
}

.admin-sidebar .admin-logo {
    color:#ff9f1c;
    font-size:23px;
    font-weight:bold;
    padding:10px;
    margin-bottom:30px;
    white-space:nowrap;
}

.admin-sidebar nav {
    display:flex;
    flex-direction:column;
    gap:5px;
}

.admin-sidebar a {
    display:block;
    text-decoration:none;
    color:#b8c4d6;
    padding:14px;
    border-radius:8px;
    transition:.2s ease;
    font-size:15px;
}

.admin-sidebar a:hover {
    background:#26364e;
    color:white;
}

.admin-sidebar a.active {
    background:#ff9f1c;
    color:#101827;
    font-weight:bold;
}

.admin-sidebar a.admin-logout {
    color:#ff7777;
    margin-top:25px;
}

.admin-sidebar a.admin-logout:hover {
    background:#3a2630;
}

.admin-menu-toggle {
    display:none;
    background:#ff9f1c;
    color:#101827;
    border:0;
    padding:10px 15px;
    border-radius:7px;
    font-size:17px;
    font-weight:bold;
    cursor:pointer;
    margin-bottom:18px;
}

.admin-sidebar-overlay {
    display:none;
}

@media(max-width:750px) {

    .admin-sidebar {
        width:270px;
        transform:translateX(-100%);
    }

    .admin-sidebar.show {
        transform:translateX(0);
    }

    .admin-menu-toggle {
        display:inline-block;
    }

    .admin-sidebar-overlay.show {
        display:block;
        position:fixed;
        inset:0;
        background:rgba(0,0,0,.55);
        z-index:999;
    }
}
</style>

<div class="admin-sidebar-overlay"
     id="adminSidebarOverlay"
     onclick="closeAdminSidebar()"></div>

<aside class="admin-sidebar" id="adminSidebar">

    <div class="admin-logo">TRICE KITCHEN</div>

    <nav>

        <?php foreach ($menuItems as $label => $file): ?>

            <?php $exists = is_file(__DIR__ . DIRECTORY_SEPARATOR . $file); ?>

            <?php if ($exists): ?>

                <a href="<?= admin_e($file) ?>"
                   class="<?= $currentPage === $file ? 'active' : '' ?>">

                    <?= admin_e($label) ?>

                </a>

            <?php else: ?>

                <a href="#"
                   aria-disabled="true"
                   onclick="return false;"
                   title="This page has not been created yet"
                   style="opacity:.45;cursor:not-allowed">

                    <?= admin_e($label) ?> (Soon)

                </a>

            <?php endif; ?>

        <?php endforeach; ?>

        <a href="logout.php" class="admin-logout">
            Logout
        </a>

    </nav>

</aside>

<script>
function toggleAdminSidebar() {
    document.getElementById('adminSidebar')?.classList.toggle('show');
    document.getElementById('adminSidebarOverlay')?.classList.toggle('show');
}

function closeAdminSidebar() {
    document.getElementById('adminSidebar')?.classList.remove('show');
    document.getElementById('adminSidebarOverlay')?.classList.remove('show');
}

document.querySelectorAll('.admin-sidebar a').forEach(function(link) {
    link.addEventListener('click', closeAdminSidebar);
});
</script>