<?php
session_start();

require_once "config.php";

/* =========================
   LANGUAGE
========================= */

if (isset($_GET['lang'])) {
    $_SESSION['language'] = $_GET['lang'] === 'en' ? 'en' : 'sw';
}

$lang = $_SESSION['language'] ?? 'sw';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function translate($sw, $en) {
    global $lang;
    return $lang === 'en' ? $en : $sw;
}

/* =========================
   LOAD SETTINGS
========================= */

$settings = [];

try {
    $stmt = $conn->query("
        SELECT setting_key, setting_value
        FROM settings
    ");

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $setting) {
        $settings[$setting['setting_key']] = $setting['setting_value'];
    }

} catch (PDOException $e) {
    error_log($e->getMessage());
}

/* WhatsApp number from settings */

$whatsappNumber = preg_replace(
    '/[^0-9]/',
    '',
    $settings['whatsapp_number'] ?? ''
);

/* =========================
   LOAD CATEGORIES
========================= */

$categories = [];

try {

    $stmt = $conn->query("
        SELECT *
        FROM categories
        WHERE status = 'active'
        ORDER BY name_sw ASC
    ");

    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log($e->getMessage());

}

/* =========================
   LOAD AVAILABLE FOODS
========================= */

$foods = [];

try {

    $stmt = $conn->query("
        SELECT
            foods.*,
            categories.name_sw AS category_sw,
            categories.name_en AS category_en
        FROM foods
        LEFT JOIN categories
            ON categories.id = foods.category_id
        WHERE foods.status = 'available'
        ORDER BY foods.created_at DESC
    ");

    $foods = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log($e->getMessage());

}

/* =========================
   LOAD ACTIVE BANNERS
========================= */

$banners = [];

try {

    $stmt = $conn->query("
        SELECT *
        FROM banners
        WHERE status = 'active'
        ORDER BY display_order ASC, id DESC
    ");

    $banners = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log($e->getMessage());

}

/* =========================
   CART COUNT
========================= */

$cartCount = 0;

if (!empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {

    foreach ($_SESSION['cart'] as $item) {

        $cartCount += max(
            0,
            (int)($item['quantity'] ?? 0)
        );

    }

}

?>

<!DOCTYPE html>
<html lang="<?= e($lang) ?>">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Trice Kitchen | Delicious Food, Made With Love</title>

<style>

/* =========================
   GLOBAL
========================= */

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --primary: #ff8c00;
    --primary-dark: #e87900;
    --dark: #151515;
    --dark-light: #222;
    --text: #333;
    --muted: #777;
    --white: #fff;
    --background: #faf9f6;
}

body {
    font-family: Arial, sans-serif;
    background: var(--background);
    color: var(--text);
}

a {
    text-decoration: none;
    color: inherit;
}

button {
    font-family: inherit;
}

/* =========================
   NAVIGATION
========================= */

.navbar {
    background: var(--white);
    padding: 15px 6%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    box-shadow: 0 2px 12px rgba(0,0,0,.06);
    position: sticky;
    top: 0;
    z-index: 1000;
}

.logo {
    font-size: 25px;
    font-weight: bold;
    color: var(--dark);
}

.logo span {
    color: var(--primary);
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 28px;
}

.nav-links a {
    font-size: 14px;
    font-weight: 600;
    transition: .2s;
}

.nav-links a:hover {
    color: var(--primary);
}

.nav-actions {
    display: flex;
    align-items: center;
    gap: 12px;
}

.language-btn {
    border: 1px solid #ddd;
    padding: 8px 12px;
    border-radius: 7px;
    background: white;
    cursor: pointer;
    font-size: 12px;
}

.cart-btn {
    background: var(--primary);
    color: white;
    padding: 10px 16px;
    border-radius: 7px;
    font-weight: bold;
    font-size: 13px;
}

.cart-count {
    background: white;
    color: var(--primary-dark);
    border-radius: 50%;
    padding: 2px 6px;
    margin-left: 4px;
}

.mobile-menu {
    display: none;
    font-size: 25px;
    cursor: pointer;
}

/* =========================
   HERO
========================= */

.hero {
    min-height: 430px;
    background:
        linear-gradient(90deg, rgba(0,0,0,.88), rgba(0,0,0,.25)),
        linear-gradient(135deg, #39200d, #9c4c0a);
    display: flex;
    align-items: center;
    padding: 60px 8%;
    color: white;
    position: relative;
    overflow: hidden;
}

.hero-content {
    max-width: 650px;
    position: relative;
    z-index: 2;
}

.hero-label {
    display: inline-block;
    background: rgba(255,140,0,.2);
    color: #ffbd70;
    padding: 9px 15px;
    border-radius: 30px;
    font-size: 12px;
    margin-bottom: 20px;
}

.hero h1 {
    font-size: clamp(35px, 5vw, 58px);
    line-height: 1.15;
    margin-bottom: 20px;
}

.hero h1 span {
    color: var(--primary);
}

.hero p {
    color: #e2e2e2;
    line-height: 1.8;
    font-size: 16px;
    max-width: 540px;
    margin-bottom: 28px;
}

.hero-btn {
    display: inline-block;
    background: var(--primary);
    color: white;
    padding: 15px 25px;
    border-radius: 7px;
    font-weight: bold;
    transition: .2s;
}

.hero-btn:hover {
    background: var(--primary-dark);
    transform: translateY(-2px);
}

/* BANNER SLIDER */

.banner-slide {
    display: none;
}

.banner-slide.active {
    display: flex;
}

.hero-image {
    position: absolute;
    right: 7%;
    top: 0;
    height: 100%;
    width: 42%;
    object-fit: cover;
    opacity: .65;
    mask-image: linear-gradient(to right, transparent, black);
}

/* =========================
   GENERAL SECTIONS
========================= */

.container {
    width: 88%;
    max-width: 1250px;
    margin: auto;
}

.section {
    padding: 65px 0;
}

.section-heading {
    text-align: center;
    margin-bottom: 35px;
}

.section-heading h2 {
    font-size: 29px;
    color: var(--dark);
    margin-bottom: 10px;
}

.section-heading p {
    color: var(--muted);
    font-size: 14px;
}

/* =========================
   CATEGORIES
========================= */

.category-list {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 35px;
}

.category-btn {
    padding: 11px 21px;
    border: 1px solid #e4e0d9;
    background: white;
    border-radius: 30px;
    cursor: pointer;
    font-size: 13px;
    font-weight: 600;
    transition: .2s;
}

.category-btn:hover,
.category-btn.active {
    background: var(--primary);
    color: white;
    border-color: var(--primary);
}

/* =========================
   FOOD GRID
========================= */

.food-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 22px;
}

.food-card {
    background: white;
    border-radius: 13px;
    overflow: hidden;
    border: 1px solid #eee;
    transition: .25s;
}

.food-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(0,0,0,.08);
}

.food-image {
    height: 185px;
    width: 100%;
    object-fit: cover;
    background: #eee;
}

.food-info {
    padding: 17px;
}

.food-category {
    color: var(--primary-dark);
    font-size: 11px;
    font-weight: bold;
    text-transform: uppercase;
}

.food-info h3 {
    font-size: 17px;
    margin: 9px 0;
}

.food-description {
    font-size: 12px;
    color: var(--muted);
    line-height: 1.6;
    min-height: 38px;
}

.food-bottom {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 17px;
    gap: 8px;
}

.food-price {
    color: var(--primary-dark);
    font-weight: bold;
    font-size: 15px;
}

.add-btn {
    border: none;
    background: var(--dark);
    color: white;
    padding: 10px 13px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 12px;
    font-weight: bold;
}

.add-btn:hover {
    background: var(--primary);
}

.no-food {
    text-align: center;
    color: var(--muted);
    padding: 40px;
    grid-column: 1 / -1;
}

/* =========================
   FEATURES
========================= */

.features {
    background: white;
    padding: 55px 0;
}

.feature-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 25px;
}

.feature {
    text-align: center;
    padding: 25px;
}

.feature-icon {
    font-size: 36px;
    margin-bottom: 15px;
}

.feature h3 {
    font-size: 17px;
    margin-bottom: 10px;
}

.feature p {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.7;
}

/* =========================
   FOOTER
========================= */

.footer {
    background: #171717;
    color: white;
    padding: 45px 6% 20px;
}

.footer-content {
    display: grid;
    grid-template-columns: 2fr 1fr 1fr;
    gap: 35px;
    margin-bottom: 35px;
}

.footer h3 {
    color: var(--primary);
    margin-bottom: 15px;
}

.footer p,
.footer a {
    color: #aaa;
    font-size: 13px;
    line-height: 1.9;
}

.footer a:hover {
    color: white;
}

.footer-bottom {
    border-top: 1px solid #333;
    padding-top: 20px;
    text-align: center;
    color: #888;
    font-size: 12px;
}

/* =========================
   WHATSAPP
========================= */

.whatsapp {
    position: fixed;
    bottom: 22px;
    right: 22px;
    width: 55px;
    height: 55px;
    border-radius: 50%;
    background: #25d366;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 26px;
    box-shadow: 0 4px 15px rgba(0,0,0,.2);
    z-index: 999;
}

/* =========================
   RESPONSIVE
========================= */

@media(max-width: 1000px) {
    .food-grid {
        grid-template-columns: repeat(3, 1fr);
    }
}

@media(max-width: 750px) {

    .navbar {
        padding: 14px 5%;
    }

    .nav-links {
        display: none;
        position: absolute;
        top: 65px;
        left: 0;
        width: 100%;
        background: white;
        padding: 20px;
        flex-direction: column;
        align-items: flex-start;
        box-shadow: 0 8px 15px rgba(0,0,0,.08);
    }

    .nav-links.show {
        display: flex;
    }

    .mobile-menu {
        display: block;
    }

    .food-grid {
        grid-template-columns: repeat(2, 1fr);
        gap: 13px;
    }

    .food-image {
        height: 145px;
    }

    .food-info {
        padding: 12px;
    }

    .food-info h3 {
        font-size: 14px;
    }

    .food-description {
        font-size: 11px;
    }

    .food-price {
        font-size: 13px;
    }

    .add-btn {
        padding: 9px;
        font-size: 10px;
    }

    .feature-grid {
        grid-template-columns: 1fr;
        gap: 5px;
    }

    .footer-content {
        grid-template-columns: 1fr;
    }

    .hero {
        min-height: 390px;
        padding: 45px 6%;
    }

    .hero-image {
        width: 100%;
        right: 0;
        opacity: .25;
    }

}

@media(max-width: 380px) {

    .logo {
        font-size: 20px;
    }

    .cart-btn {
        padding: 9px;
        font-size: 11px;
    }

}

</style>

</head>

<body>

<!-- =========================
     NAVIGATION
========================= -->

<header class="navbar">

    <a href="index.php" class="logo">
        🍽 Trice<span>Kitchen</span>
    </a>

    <nav class="nav-links" id="navLinks">

        <a href="index.php">
            <?= translate('Nyumbani', 'Home') ?>
        </a>

        <a href="#menu">
            <?= translate('Menu', 'Menu') ?>
        </a>

        <a href="#about">
            <?= translate('Kuhusu Sisi', 'About Us') ?>
        </a>

        <a href="#contact">
            <?= translate('Mawasiliano', 'Contact') ?>
        </a>

    </nav>

    <div class="nav-actions">

        <button
            type="button"
            class="language-btn"
            onclick="changeLanguage()"
        >
            <?= $lang === 'sw' ? 'EN' : 'SW' ?>
        </button>

        <a href="cart.php" class="cart-btn">

            🛒 <?= translate('Kikapu', 'Cart') ?>

            <span class="cart-count" id="cartCount">
                <?= $cartCount ?>
            </span>

        </a>

        <div class="mobile-menu" onclick="toggleMenu()">
            ☰
        </div>

    </div>

</header>


<!-- =========================
     HERO BANNERS
========================= -->

<?php if (!empty($banners)): ?>

<section class="hero" id="hero">

    <?php foreach ($banners as $index => $banner): ?>

        <?php

        $bannerImage = $banner['image'] ?? '';

        if (
            $bannerImage &&
            !str_starts_with($bannerImage, 'uploads/')
        ) {
            $bannerImage = 'uploads/banners/' . $bannerImage;
        }

        $bannerTitle = $lang === 'en'
            ? ($banner['title_en'] ?: $banner['title_sw'])
            : ($banner['title_sw'] ?: $banner['title_en']);

        $bannerDescription = $lang === 'en'
            ? ($banner['description_en'] ?: $banner['description_sw'])
            : ($banner['description_sw'] ?: $banner['description_en']);

        ?>

        <div class="hero-content banner-slide <?= $index === 0 ? 'active' : '' ?>">

            <span class="hero-label">

                🍽 <?= translate(
                    'KARIBU TRICE KITCHEN',
                    'WELCOME TO TRICE KITCHEN'
                ) ?>

            </span>

            <h1>
                <?= e($bannerTitle) ?>
            </h1>

            <p>
                <?= e($bannerDescription) ?>
            </p>

            <a href="#menu" class="hero-btn">
                <?= translate('Agiza Sasa', 'Order Now') ?> →
            </a>

            <?php if ($bannerImage): ?>

                <img
                    src="<?= e($bannerImage) ?>"
                    class="hero-image"
                    alt="Trice Kitchen"
                >

            <?php endif; ?>

        </div>

    <?php endforeach; ?>

</section>

<?php else: ?>

<section class="hero">

    <div class="hero-content">

        <span class="hero-label">
            🍽 <?= translate(
                'KARIBU TRICE KITCHEN',
                'WELCOME TO TRICE KITCHEN'
            ) ?>
        </span>

        <h1>

            <?= translate(
                'Chakula Kitamu,',
                'Delicious Food,'
            ) ?>

            <span>
                <?= translate(
                    'Furaha Kila Siku.',
                    'Happiness Every Day.'
                ) ?>
            </span>

        </h1>

        <p>

            <?= translate(
                'Furahia chakula kitamu kilichoandaliwa kwa upendo. Agiza chakula unachokipenda na tukufikishie ulipo.',
                'Enjoy delicious food prepared with love. Order your favourite meal and have it delivered to you.'
            ) ?>

        </p>

        <a href="#menu" class="hero-btn">

            <?= translate('Agiza Sasa', 'Order Now') ?> →

        </a>

    </div>

</section>

<?php endif; ?>


<!-- =========================
     FOOD MENU
========================= -->

<section class="section" id="menu">

    <div class="container">

        <div class="section-heading">

            <h2>
                <?= translate('Menu Yetu', 'Our Menu') ?>
            </h2>

            <p>
                <?= translate(
                    'Chagua chakula unachokipenda.',
                    'Choose your favourite food.'
                ) ?>
            </p>

        </div>


        <!-- CATEGORY FILTER -->

        <div class="category-list">

            <button
                type="button"
                class="category-btn active"
                data-category="all"
            >
                <?= translate('Vyote', 'All') ?>
            </button>

            <?php foreach ($categories as $category): ?>

                <?php

                $categoryName = $lang === 'en'
                    ? ($category['name_en'] ?: $category['name_sw'])
                    : ($category['name_sw'] ?: $category['name_en']);

                ?>

                <button
                    type="button"
                    class="category-btn"
                    data-category="<?= (int)$category['id'] ?>"
                >
                    <?= e($categoryName) ?>
                </button>

            <?php endforeach; ?>

        </div>


        <!-- FOOD CARDS -->

        <div class="food-grid" id="foodGrid">

            <?php if (empty($foods)): ?>

                <div class="no-food">

                    <h3>

                        <?= translate(
                            'Hakuna chakula kilichowekwa kwa sasa.',
                            'No food items available at the moment.'
                        ) ?>

                    </h3>

                    <p>

                        <?= translate(
                            'Tafadhali tembelea tena baadaye.',
                            'Please check again later.'
                        ) ?>

                    </p>

                </div>

            <?php else: ?>

                <?php foreach ($foods as $food): ?>

                    <?php

                    $foodName = $lang === 'en'
                        ? ($food['name_en'] ?: $food['name_sw'])
                        : ($food['name_sw'] ?: $food['name_en']);

                    $foodDescription = $lang === 'en'
                        ? ($food['description_en'] ?: $food['description_sw'])
                        : ($food['description_sw'] ?: $food['description_en']);

                    $categoryName = $lang === 'en'
                        ? ($food['category_en'] ?: $food['category_sw'])
                        : ($food['category_sw'] ?: $food['category_en']);

                    $foodImage = $food['image'] ?? '';

                    if (
                        $foodImage &&
                        !str_starts_with($foodImage, 'uploads/')
                    ) {
                        $foodImage = 'uploads/foods/' . $foodImage;
                    }

                    if (!$foodImage) {
                        $foodImage = 'https://placehold.co/600x400?text=Trice+Kitchen';
                    }

                    ?>

                    <article
                        class="food-card"
                        data-category="<?= (int)$food['category_id'] ?>"
                    >

                        <img
                            src="<?= e($foodImage) ?>"
                            class="food-image"
                            alt="<?= e($foodName) ?>"
                            loading="lazy"
                        >

                        <div class="food-info">

                            <span class="food-category">
                                <?= e($categoryName ?? 'Food') ?>
                            </span>

                            <h3>
                                <?= e($foodName) ?>
                            </h3>

                            <p class="food-description">
                                <?= e($foodDescription) ?>
                            </p>

                            <div class="food-bottom">

                                <span class="food-price">

                                    TSHS <?= number_format(
                                        (float)$food['price'],
                                        0
                                    ) ?>

                                </span>

                                <button
                                    type="button"
                                    class="add-btn"

                                    data-food-id="<?= (int)$food['id'] ?>"

                                    data-food-name="<?= e($foodName) ?>"

                                    data-food-price="<?= (float)$food['price'] ?>"

                                    data-food-image="<?= e($foodImage) ?>"
                                >

                                    + <?= translate('Ongeza', 'Add') ?>

                                </button>

                            </div>

                        </div>

                    </article>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

    </div>

</section>


<!-- =========================
     WHY CHOOSE US
========================= -->

<section class="features" id="about">

    <div class="container">

        <div class="section-heading">

            <h2>
                <?= translate(
                    'Kwa Nini Trice Kitchen?',
                    'Why Trice Kitchen?'
                ) ?>
            </h2>

            <p>
                <?= translate(
                    'Tunajali ladha yako na muda wako.',
                    'We care about your taste and your time.'
                ) ?>
            </p>

        </div>

        <div class="feature-grid">

            <div class="feature">

                <div class="feature-icon">🍲</div>

                <h3>
                    <?= translate(
                        'Chakula Kitamu',
                        'Delicious Food'
                    ) ?>
                </h3>

                <p>
                    <?= translate(
                        'Tunakuandalia chakula safi na kitamu kila siku.',
                        'We prepare fresh and delicious food every day.'
                    ) ?>
                </p>

            </div>

            <div class="feature">

                <div class="feature-icon">🚚</div>

                <h3>
                    <?= translate(
                        'Delivery',
                        'Food Delivery'
                    ) ?>
                </h3>

                <p>
                    <?= translate(
                        'Tunafikisha chakula ulipo au unaweza kuja kuchukua.',
                        'Get your food delivered or choose to pick it up.'
                    ) ?>
                </p>

            </div>

            <div class="feature">

                <div class="feature-icon">❤️</div>

                <h3>
                    <?= translate(
                        'Huduma Bora',
                        'Quality Service'
                    ) ?>
                </h3>

                <p>
                    <?= translate(
                        'Mteja wetu ni muhimu. Tunajitahidi kukupa huduma bora.',
                        'Our customers matter. We strive to provide excellent service.'
                    ) ?>
                </p>

            </div>

        </div>

    </div>

</section>


<!-- =========================
     FOOTER
========================= -->

<footer class="footer" id="contact">

    <div class="footer-content">

        <div>

            <h3>🍽 Trice Kitchen</h3>

            <p>
                <?= translate(
                    'Chakula kitamu, kilichoandaliwa kwa upendo.',
                    'Delicious food, prepared with love.'
                ) ?>
            </p>

        </div>

        <div>

            <h3>
                <?= translate('Kurasa', 'Quick Links') ?>
            </h3>

            <p>
                <a href="index.php">
                    <?= translate('Nyumbani', 'Home') ?>
                </a>
            </p>

            <p>
                <a href="#menu">
                    <?= translate('Menu', 'Menu') ?>
                </a>
            </p>

            <p>
                <a href="#about">
                    <?= translate('Kuhusu Sisi', 'About Us') ?>
                </a>
            </p>

        </div>

        <div>

            <h3>
                <?= translate('Mawasiliano', 'Contact Us') ?>
            </h3>

            <p>
                <?= translate(
                    'Karibu Trice Kitchen.',
                    'Welcome to Trice Kitchen.'
                ) ?>
            </p>

        </div>

    </div>

    <div class="footer-bottom">

        © <?= date('Y') ?> Trice Kitchen. All Rights Reserved.

    </div>

</footer>


<!-- WHATSAPP -->

<?php if (!empty($whatsappNumber)): ?>

<a
    href="https://wa.me/<?= e($whatsappNumber) ?>"
    target="_blank"
    rel="noopener noreferrer"
    class="whatsapp"
    title="WhatsApp"
>
    ☎
</a>

<?php endif; ?>


<script>

/* =========================
   MOBILE MENU
========================= */

function toggleMenu() {

    document
        .getElementById('navLinks')
        .classList.toggle('show');

}


/* =========================
   LANGUAGE
========================= */

function changeLanguage() {

    const current = new URL(window.location.href);

    const lang = current.searchParams.get('lang') || 'sw';

    current.searchParams.set(
        'lang',
        lang === 'sw' ? 'en' : 'sw'
    );

    window.location.href = current.toString();

}


/* =========================
   CATEGORY FILTER
========================= */

const categoryButtons = document.querySelectorAll('.category-btn');

const foodCards = document.querySelectorAll('.food-card');

categoryButtons.forEach(button => {

    button.addEventListener('click', function() {

        categoryButtons.forEach(btn => {
            btn.classList.remove('active');
        });

        this.classList.add('active');

        const selectedCategory = this.dataset.category;

        foodCards.forEach(card => {

            if (
                selectedCategory === 'all' ||
                card.dataset.category === selectedCategory
            ) {

                card.style.display = '';

            } else {

                card.style.display = 'none';

            }

        });

    });

});


/* =========================
   CART
========================= */

function getCart() {

    try {

        const cart = JSON.parse(
            localStorage.getItem('trice_cart') || '[]'
        );

        return Array.isArray(cart) ? cart : [];

    } catch (error) {

        return [];

    }

}


function saveCart(cart) {

    localStorage.setItem(
        'trice_cart',
        JSON.stringify(cart)
    );

}


function updateCartCount() {

    const cart = getCart();

    let total = 0;

    cart.forEach(item => {

        total += Math.max(
            0,
            Number(item.quantity) || 0
        );

    });

    document.getElementById('cartCount').textContent = total;

}


function addToCart(id, name, price, image) {

    let cart = getCart();

    const existing = cart.find(
        item => Number(item.id) === Number(id)
    );

    if (existing) {

        existing.quantity =
            (Number(existing.quantity) || 0) + 1;

    } else {

        cart.push({

            id: Number(id),

            name: name,

            price: Number(price),

            image: image,

            quantity: 1

        });

    }

    saveCart(cart);

    updateCartCount();

    alert(
        name + ' <?= translate(
            "imeongezwa kwenye kikapu!",
            "has been added to your cart!"
        ) ?>'
    );

}


/* FOOD BUTTON EVENTS */

document.querySelectorAll('.add-btn').forEach(button => {

    button.addEventListener('click', function() {

        const id = this.dataset.foodId;

        const name = this.dataset.foodName;

        const price = this.dataset.foodPrice;

        const image = this.dataset.foodImage;

        addToCart(id, name, price, image);

    });

});


/* UPDATE CART COUNT */

updateCartCount();


/* =========================
   BANNER SLIDER
========================= */

const slides = document.querySelectorAll('.banner-slide');

if (slides.length > 1) {

    let currentSlide = 0;

    setInterval(() => {

        slides[currentSlide].classList.remove('active');

        currentSlide = (currentSlide + 1) % slides.length;

        slides[currentSlide].classList.add('active');

    }, 5000);

}

</script>

</body>
</html>