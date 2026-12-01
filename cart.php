<?php
session_start();
require_once "config.php";

$lang = $_SESSION['language'] ?? 'sw';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function t($sw, $en) {
    global $lang;
    return $lang === 'en' ? $en : $sw;
}

/* =========================
   SAVE CART TO PHP SESSION
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $cartData = json_decode($_POST['cart_json'] ?? '[]', true);

    if (!is_array($cartData)) {
        die("Invalid cart data.");
    }

    $cart = [];

    try {

        $stmt = $conn->prepare("
            SELECT id, name_sw, name_en, price, image, status
            FROM foods
            WHERE id = ?
            LIMIT 1
        ");

        foreach ($cartData as $item) {

            $foodId = filter_var($item['id'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT);

            if (!$foodId || !$quantity || $quantity < 1 || $quantity > 100) {
                continue;
            }

            $stmt->execute([$foodId]);
            $food = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$food || $food['status'] !== 'available') {
                continue;
            }

            $cart[$foodId] = [
                'id' => (int)$food['id'],
                'name' => $lang === 'en'
                    ? ($food['name_en'] ?: $food['name_sw'])
                    : ($food['name_sw'] ?: $food['name_en']),
                'price' => (float)$food['price'],
                'image' => $food['image'],
                'quantity' => $quantity
            ];
        }

        $_SESSION['cart'] = $cart;

        header("Location: checkout.php");
        exit;

    } catch (PDOException $e) {

        error_log($e->getMessage());
        die("Unable to process your cart. Please try again.");
    }
}

?>

<!DOCTYPE html>
<html lang="<?= e($lang) ?>">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= t('Kikapu Changu', 'My Cart') ?> | Trice Kitchen</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #faf9f6;
    color: #333;
}

.navbar {
    background: white;
    padding: 18px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 2px 10px rgba(0,0,0,.06);
}

.logo {
    color: #151515;
    font-size: 24px;
    font-weight: bold;
    text-decoration: none;
}

.logo span {
    color: #ff8c00;
}

.back-link {
    color: #ff8c00;
    text-decoration: none;
    font-size: 14px;
    font-weight: bold;
}

.container {
    max-width: 1100px;
    width: 90%;
    margin: 45px auto;
}

h1 {
    margin-bottom: 10px;
    font-size: 30px;
}

.subtitle {
    color: #777;
    margin-bottom: 30px;
    font-size: 14px;
}

.cart-layout {
    display: grid;
    grid-template-columns: 1fr 330px;
    gap: 25px;
    align-items: start;
}

.cart-items,
.summary {
    background: white;
    border: 1px solid #eee;
    border-radius: 12px;
    padding: 22px;
}

.cart-item {
    display: grid;
    grid-template-columns: 95px 1fr auto;
    gap: 16px;
    align-items: center;
    padding: 17px 0;
    border-bottom: 1px solid #eee;
}

.cart-item:last-child {
    border-bottom: none;
}

.food-image {
    width: 95px;
    height: 85px;
    object-fit: cover;
    border-radius: 9px;
    background: #eee;
}

.food-name {
    font-size: 16px;
    margin-bottom: 8px;
}

.food-price {
    color: #e87900;
    font-weight: bold;
    font-size: 14px;
}

.quantity-controls {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 12px;
}

.quantity-controls button {
    width: 29px;
    height: 29px;
    border: none;
    background: #f1f1f1;
    border-radius: 5px;
    cursor: pointer;
    font-size: 17px;
}

.quantity {
    font-weight: bold;
}

.remove-btn {
    border: none;
    background: none;
    color: #dc3545;
    cursor: pointer;
    font-size: 12px;
    margin-top: 10px;
}

.item-total {
    font-weight: bold;
    white-space: nowrap;
}

.summary h2 {
    font-size: 19px;
    margin-bottom: 20px;
}

.summary-row {
    display: flex;
    justify-content: space-between;
    margin-bottom: 17px;
    color: #777;
    font-size: 14px;
}

.summary-total {
    border-top: 1px solid #eee;
    padding-top: 18px;
    color: #222;
    font-weight: bold;
    font-size: 17px;
}

.checkout-btn {
    display: block;
    width: 100%;
    background: #ff8c00;
    color: white;
    border: none;
    padding: 15px;
    border-radius: 7px;
    font-size: 14px;
    font-weight: bold;
    cursor: pointer;
    margin-top: 22px;
}

.checkout-btn:hover {
    background: #e87900;
}

.continue-link {
    display: block;
    text-align: center;
    color: #ff8c00;
    margin-top: 16px;
    font-size: 13px;
    text-decoration: none;
}

.empty-cart {
    text-align: center;
    padding: 65px 20px;
    background: white;
    border-radius: 12px;
}

.empty-cart .icon {
    font-size: 55px;
    margin-bottom: 18px;
}

.empty-cart p {
    color: #777;
    margin: 12px 0 22px;
}

.shop-btn {
    display: inline-block;
    background: #ff8c00;
    color: white;
    padding: 13px 22px;
    border-radius: 7px;
    text-decoration: none;
    font-weight: bold;
    font-size: 13px;
}

.footer {
    text-align: center;
    padding: 25px;
    color: #888;
    font-size: 12px;
    margin-top: 60px;
}

@media(max-width: 800px) {

    .cart-layout {
        grid-template-columns: 1fr;
    }

}

@media(max-width: 500px) {

    .container {
        width: 94%;
        margin: 30px auto;
    }

    .cart-item {
        grid-template-columns: 75px 1fr;
        gap: 12px;
    }

    .food-image {
        width: 75px;
        height: 75px;
    }

    .item-total {
        grid-column: 2;
    }

}

</style>

</head>

<body>

<header class="navbar">

    <a href="index.php" class="logo">
        🍽 Trice<span>Kitchen</span>
    </a>

    <a href="index.php" class="back-link">
        ← <?= t('Endelea Kununua', 'Continue Shopping') ?>
    </a>

</header>


<main class="container">

    <h1><?= t('Kikapu Changu', 'My Shopping Cart') ?></h1>

    <p class="subtitle">
        <?= t(
            'Kagua vyakula ulivyochagua kabla ya kuendelea.',
            'Review your selected food items before continuing.'
        ) ?>
    </p>


    <div id="cartContent"></div>

</main>


<footer class="footer">
    © <?= date('Y') ?> Trice Kitchen. All Rights Reserved.
</footer>


<script>

const lang = <?= json_encode($lang) ?>;

const translations = {
    empty: lang === 'en'
        ? 'Your shopping cart is empty.'
        : 'Kikapu chako hakina chakula.',

    emptyDescription: lang === 'en'
        ? 'Add your favourite food to get started.'
        : 'Ongeza chakula unachokipenda ili kuendelea.',

    shop: lang === 'en'
        ? 'Explore Menu'
        : 'Angalia Menu',

    subtotal: lang === 'en' ? 'Subtotal' : 'Jumla ya bidhaa',

    total: lang === 'en' ? 'Total' : 'Jumla',

    checkout: lang === 'en' ? 'Proceed to Checkout' : 'Endelea Kwenye Malipo',

    remove: lang === 'en' ? 'Remove' : 'Ondoa',

    items: lang === 'en' ? 'Items' : 'Idadi ya bidhaa'
};

function getCart() {
    try {
        const cart = JSON.parse(localStorage.getItem('trice_cart') || '[]');
        return Array.isArray(cart) ? cart : [];
    } catch (error) {
        return [];
    }
}

function saveCart(cart) {
    localStorage.setItem('trice_cart', JSON.stringify(cart));
}

function formatMoney(amount) {
    return 'TSHS ' + Number(amount).toLocaleString('en-US', {
        maximumFractionDigits: 0
    });
}

function renderCart() {

    const cart = getCart();
    const container = document.getElementById('cartContent');

    if (cart.length === 0) {

        container.innerHTML = `
            <div class="empty-cart">
                <div class="icon">🛒</div>
                <h2>${translations.empty}</h2>
                <p>${translations.emptyDescription}</p>
                <a href="index.php#menu" class="shop-btn">
                    ${translations.shop}
                </a>
            </div>
        `;

        return;
    }

    let subtotal = 0;
    let totalItems = 0;

    let itemsHTML = '';

    cart.forEach((item, index) => {

        const quantity = Math.max(1, Number(item.quantity) || 1);
        const price = Number(item.price) || 0;
        const itemTotal = price * quantity;

        subtotal += itemTotal;
        totalItems += quantity;

        itemsHTML += `
            <div class="cart-item">

                <img
                    src="${escapeHTML(item.image || '')}"
                    class="food-image"
                    alt=""
                >

                <div>

                    <h3 class="food-name">
                        ${escapeHTML(item.name)}
                    </h3>

                    <p class="food-price">
                        ${formatMoney(price)}
                    </p>

                    <div class="quantity-controls">

                        <button onclick="changeQuantity(${index}, -1)">−</button>

                        <span class="quantity">${quantity}</span>

                        <button onclick="changeQuantity(${index}, 1)">+</button>

                    </div>

                    <button
                        class="remove-btn"
                        onclick="removeItem(${index})"
                    >
                        ${translations.remove}
                    </button>

                </div>

                <div class="item-total">
                    ${formatMoney(itemTotal)}
                </div>

            </div>
        `;
    });

    container.innerHTML = `

        <div class="cart-layout">

            <div class="cart-items">
                ${itemsHTML}
            </div>

            <div class="summary">

                <h2>${lang === 'en' ? 'Order Summary' : 'Muhtasari wa Oda'}</h2>

                <div class="summary-row">
                    <span>${translations.items}</span>
                    <span>${totalItems}</span>
                </div>

                <div class="summary-row">
                    <span>${translations.subtotal}</span>
                    <span>${formatMoney(subtotal)}</span>
                </div>

                <div class="summary-row summary-total">
                    <span>${translations.total}</span>
                    <span>${formatMoney(subtotal)}</span>
                </div>

                <form method="POST" id="checkoutForm">

                    <input
                        type="hidden"
                        name="cart_json"
                        id="cartJson"
                    >

                    <button type="submit" class="checkout-btn">
                        ${translations.checkout} →
                    </button>

                </form>

                <a href="index.php#menu" class="continue-link">
                    ← ${lang === 'en' ? 'Continue Shopping' : 'Endelea Kununua'}
                </a>

            </div>

        </div>
    `;

    document.getElementById('checkoutForm').addEventListener('submit', function(event) {

        const currentCart = getCart();

        if (currentCart.length === 0) {
            event.preventDefault();
            return;
        }

        document.getElementById('cartJson').value = JSON.stringify(
            currentCart.map(item => ({
                id: item.id,
                quantity: item.quantity
            }))
        );

    });

}

function changeQuantity(index, change) {

    let cart = getCart();

    if (!cart[index]) return;

    cart[index].quantity = Number(cart[index].quantity) + change;

    if (cart[index].quantity <= 0) {
        cart.splice(index, 1);
    }

    saveCart(cart);
    renderCart();
}

function removeItem(index) {

    let cart = getCart();

    cart.splice(index, 1);

    saveCart(cart);
    renderCart();
}

function escapeHTML(value) {

    return String(value).replace(/[&<>"']/g, function(character) {

        return {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[character];

    });

}

renderCart();

</script>

</body>
</html>