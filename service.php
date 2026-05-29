<?php
session_start();
require_once 'db.php';
require_once 'image_helper.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

// If admin, send to admin dashboard (or keep allowed, but customer workflow)
if (($_SESSION['role'] ?? 'customer') !== 'customer') {
    header("Location: admin_dashboard.php");
    exit;
}

$service_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$stmt = $pdo->prepare("SELECT * FROM services WHERE id = ?");
$stmt->execute([$service_id]);
$current_service = $stmt->fetch();

if (!$current_service) {
    header("Location: dashboard.php");
    exit;
}


// Fetch subcategories
$stmt = $pdo->prepare("
    SELECT id, name, image_path 
    FROM sub_services
    WHERE service_id = ?
");
$stmt->execute([$service_id]);
$sub_services = $stmt->fetchAll();

// Fetch nested items
$stmt = $pdo->prepare("
    SELECT si.id as item_id, si.sub_service_id, si.name, si.description, si.price, si.price_max, si.duration_minutes, si.image_path, ss.name as sub_service_name
    FROM service_items si
    JOIN sub_services ss ON si.sub_service_id = ss.id
    WHERE ss.service_id = ?
");
$stmt->execute([$service_id]);
$nested_items_raw = $stmt->fetchAll();

$nested_items = [];
foreach ($nested_items_raw as $row) {
    if (!isset($nested_items[$row['sub_service_id']])) {
        $nested_items[$row['sub_service_id']] = [
            'sub_service_name' => $row['sub_service_name'],
            'items' => []
        ];
    }
    $nested_items[$row['sub_service_id']]['items'][] = $row;
}

$hero_bg = "assets/images/banner%20image.png";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">      
    <title><?php echo htmlspecialchars($current_service['name']); ?> - LUMIÈRE STUDIO</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo filemtime('assets/css/style.css'); ?>">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .hero-banner-small {
            position: relative;
            height: 170px;
            background: url('<?php echo $hero_bg; ?>') center/cover no-repeat;
            background-attachment: fixed;
            display: flex;
            flex-direction: column;
        }
        .hero-banner-small::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0, 0, 0, 0.3);
        }

        .main-container {
            background-color: #d1cbc7;
            padding: 40px 8%;
            min-height: 60vh;
        }

        /* Choice Banner Styles */
        .choice-banner {
            background-color: #554e49;
            border-radius: 12px;
            padding: 20px 30px;
            display: flex;
            align-items: center;
            gap: 20px;
            margin: 0 auto 50px auto;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            max-width: 1100px;
        }

        .back-circle {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background-color: #e0d9d5;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            color: #554e49;
            font-size: 24px;
            transition: background 0.3s;
            flex-shrink: 0;
        }

        .back-circle:hover {
            background-color: #fff;
        }

        .choice-text {
            display: flex;
            flex-direction: column;
        }

        .choice-text h3 {
            color: #fff;
            font-size: 18px;
            font-weight: 500;
            margin-bottom: 5px;
        }

        .choice-text p {
            color: #dfdfdf;
            font-size: 14px;
        }

        .search-container {
            margin-left: auto;
            position: relative;
            width: 100%;
            max-width: 350px;
        }

        .search-container input {
            width: 100%;
            padding: 12px 20px;
            padding-right: 40px;
            border-radius: 25px;
            border: none;
            background-color: #e0d9d5;
            color: #4a4440;
            font-family: inherit;
            outline: none;
            font-size: 14px;
        }

        .search-container input::placeholder {
            color: #7a7470;
        }

        .search-container i {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #8a8480;
        }

        .sub-services-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 30px;
            justify-content: center;
            max-width: 1100px;
            margin: 0 auto;
        }

        .sub-card {
            background: #e0d9d5;
            border-radius: 12px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.05);
            border: 1px solid rgba(0, 0, 0, 0.15);
            text-decoration: none;
            color: inherit;
            transition: transform 0.3s ease;
            height: 100%;
        }

        .sub-card:hover {
            transform: translateY(-5px);
        }

        .sub-card img {
            width: 100%;
            height: 250px;
            object-fit: cover;
            filter: brightness(0.65) contrast(0.75) saturate(0.5);
            transition: filter 0.3s ease;
        }

        .sub-card:hover img {
            filter: brightness(0.75) contrast(0.85) saturate(0.6);
        }

        .sub-card-label {
            padding: 25px 15px;
            text-align: center;
            font-size: 18px;
            font-weight: 600;
            color: #4a4440;
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* Expanded Section Styles */
        .expanded-section {
            max-width: 1100px;
            margin: 0 auto;
            text-align: left;
            max-height: 0;
            opacity: 0;
            overflow: hidden;
            visibility: hidden;
            transition: max-height 0.6s ease-in-out, opacity 0.5s ease-in-out, margin 0.6s ease-in-out, visibility 0.6s;
        }

        .expanded-section.active {
            max-height: 2500px;
            opacity: 1;
            margin-top: 50px;
            visibility: visible;
        }

        .expanded-header h2 {
            font-family: var(--font-heading);
            font-size: 32px;
            color: #4a4440;
            margin-bottom: 5px;
            font-weight: 600;
        }
        
        .expanded-header .price-note {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            color: #a08c7a;
            background: #fdf6f0;
            border: 1px solid #e8d8cc;
            border-radius: 6px;
            padding: 6px 12px;
            margin-top: -16px;
            margin-bottom: 24px;
        }
        .expanded-header p {
            color: #7a7470;
            font-size: 14px;
            margin-bottom: 30px;
        }
        
        .item-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 30px;
            justify-content: center;
        }

        .item-card {
            background: #fff;
            border-radius: 12px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            box-shadow: 0 6px 15px rgba(0, 0, 0, 0.08);
            border: 2px solid transparent;
            cursor: pointer;
            transition: transform 0.3s ease, border-color 0.2s ease, box-shadow 0.2s ease;
            position: relative;
        }

        .item-card:hover {
            transform: translateY(-5px);
        }

        .item-card.selected {
            border-color: #736b66;
            box-shadow: 0 6px 20px rgba(115, 107, 102, 0.35);
        }

        .item-card .selection-check {
            position: absolute;
            top: 10px;
            right: 10px;
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: #736b66;
            color: #fff;
            display: none;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            z-index: 2;
            box-shadow: 0 2px 6px rgba(0,0,0,0.25);
        }

        .item-card.selected .selection-check {
            display: flex;
        }

        /* Cart Summary Bar */
        .cart-bar {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: #554e49;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 14px 8%;
            z-index: 1000;
            box-shadow: 0 -4px 20px rgba(0,0,0,0.25);
            transform: translateY(100%);
            transition: transform 0.35s ease;
        }

        .cart-bar.visible {
            transform: translateY(0);
        }

        .cart-bar-info {
            display: flex;
            flex-direction: column;
            gap: 3px;
        }

        .cart-bar-info .cart-count {
            font-size: 13px;
            color: #dfdfdf;
        }

        .cart-bar-info .cart-summary {
            font-size: 15px;
            font-weight: 600;
        }

        .cart-bar-actions {
            display: flex;
            gap: 12px;
            align-items: center;
        }

        .btn-clear-cart {
            background: transparent;
            border: 1px solid rgba(255,255,255,0.45);
            color: #fff;
            padding: 9px 22px;
            border-radius: 25px;
            cursor: pointer;
            font-size: 13px;
            font-family: inherit;
            transition: background 0.2s;
        }

        .btn-clear-cart:hover {
            background: rgba(255,255,255,0.1);
        }

        .btn-proceed {
            background: #e0d9d5;
            color: #4a4440;
            border: none;
            padding: 10px 28px;
            border-radius: 25px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            font-family: inherit;
            transition: background 0.2s;
        }

        .btn-proceed:hover {
            background: #fff;
        }

        .item-card img {
            width: 100%;
            height: 250px;
            object-fit: cover;
            filter: brightness(0.8) contrast(0.9) saturate(0.8);
            transition: filter 0.3s ease;
        }

        .item-card:hover img {
            filter: brightness(0.9) contrast(1) saturate(0.9);
        }

        .item-info {
            padding: 25px 20px;
            text-align: center;
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .item-info h4 {
            font-size: 17px;
            font-weight: 600;
            color: #4a4440;
            margin-bottom: 8px;
        }

        .item-meta {
            display: flex;
            justify-content: center;
            gap: 12px;
            margin-bottom: 10px;
        }

        .item-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 12px;
            font-weight: 500;
            padding: 4px 10px;
            border-radius: 20px;
        }

        .item-badge.price {
            background: #eeebe8;
            color: #6a6460;
        }

        .item-badge.duration {
            background: #eeebe8;
            color: #6a6460;
        }

        .item-info p {
            font-size: 11px;
            color: #5a5450;
            line-height: 1.5;
        }

        @media (max-width: 1200px) {
            .sub-services-grid, .item-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .choice-banner {
                flex-direction: column;
                align-items: flex-start;
                text-align: center;
            }
            .search-container {
                margin-left: 0;
            }
            .sub-services-grid, .item-grid {
                grid-template-columns: 1fr;
            }
            .back-circle {
                align-self: flex-start;
            }
        }
    </style>
</head>
<body style="background-color: #3e3833;">

    <div class="hero-banner-small">
        <header>
            <div class="logo">
                <a href="dashboard.php">
                    <img src="assets/images/logo.png" alt="Lumière Studio">
                </a>
            </div>
            <nav>
                <ul class="nav-links">
                    <li><a href="dashboard.php">Home</a></li>
                    <li><a href="dashboard.php#home-section">About</a></li>
                    <li><a href="dashboard.php#services-section" style="color: var(--primary-color);">Services</a></li>
                    <li><a href="dashboard.php#faq-contact-section">Contact Us</a></li>
                    <li><a href="profile.php">Account</a></li>
                </ul>
            </nav>
        </header>
    </div>

    <div class="main-container">

        <div class="choice-banner">
            <a href="dashboard.php" class="back-circle">
                <i class="fas fa-arrow-left"></i>
            </a>
            <div class="choice-text">
                <h3>Great choice!</h3>
                <p>What kind of <?php echo strtolower(htmlspecialchars($current_service['name'])); ?> are you feeling today?</p>
            </div>
            <div class="search-container">
                <input type="text" placeholder="Type something to search...">
                <i class="fas fa-search"></i>
            </div>
        </div>

        <?php if(empty($sub_services)): ?>
            <p style="text-align:center; color:#554e49;">No sub-services are available for this category yet.</p>
        <?php else: ?>
            <div class="sub-services-grid">
                <?php foreach ($sub_services as $sub): ?>
                    <?php 
                        $img = getServiceImage($sub['image_path'] ?? '', $sub['name']); 
                    ?>
                    <a href="javascript:void(0);" class="sub-card" onclick="toggleExpanded(<?php echo $sub['id']; ?>)">
                        <img src="<?php echo $img; ?>" alt="<?php echo htmlspecialchars($sub['name']); ?>">
                        <div class="sub-card-label"><?php echo htmlspecialchars($sub['name']); ?></div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php foreach ($nested_items as $sub_id => $data): ?>
            <div id="expanded-<?php echo $sub_id; ?>" class="expanded-section">
                <div class="expanded-header">
                    <h2><?php echo htmlspecialchars($data['sub_service_name']); ?></h2>
                    <p>Select the specific service you'd like to book.</p>
                    <p class="price-note"><i class="fa-solid fa-circle-info"></i> Prices may vary depending on hair length, thickness, and complexity of the service.</p>
                </div>
                
                <?php if(empty($data['items'])): ?>
                    <p style="color:#7a7470; margin-top:20px;">No exact items currently available under this sub-category.</p>
                <?php else: ?>
                    <div class="item-grid">
                        <?php foreach ($data['items'] as $item): ?>
                            <?php 
                                $hero_item_img = getServiceImage($item['image_path'] ?? '', $item['name']);
                            ?>
                            <div class="item-card" onclick="toggleItem(<?php echo $item['item_id']; ?>, <?php echo htmlspecialchars(json_encode($item['price'] ?? '0'), ENT_QUOTES); ?>, <?php echo htmlspecialchars(json_encode($item['price_max'] ?? ''), ENT_QUOTES); ?>, <?php echo (int)$item['duration_minutes']; ?>, <?php echo htmlspecialchars(json_encode($item['name']), ENT_QUOTES); ?>)" id="item-card-<?php echo $item['item_id']; ?>">
                                <span class="selection-check"><i class="fas fa-check"></i></span>
                                <img src="<?php echo $hero_item_img; ?>" alt="<?php echo htmlspecialchars($item['name']); ?>">
                                <div class="item-info">
                                    <h4><?php echo htmlspecialchars($item['name']); ?></h4>
                                    <div class="item-meta">
                                        <span class="item-badge price"><i class="fa-solid fa-tag"></i> <?php
                                                $pr=$item['price']??'0'; $prP=substr($pr,-1)==='+'; $prN=(float)($prP?substr($pr,0,-1):$pr);
                                                $pm=$item['price_max']??null; $pmP=substr($pm??'',-1)==='+'; $pmN=$pmP?substr($pm,0,-1):$pm;
                                                $minStr='₱'.number_format($prN,0).($prP?'+':'');
                                                echo ($pm&&is_numeric($pmN)&&(float)$pmN>0)?$minStr.' – ₱'.number_format((float)$pmN,0).($pmP?'+':''):$minStr;
                                            ?></span>    
                                        <span class="item-badge duration"><i class="fa-regular fa-clock"></i> ~<?php echo htmlspecialchars($item['duration_minutes']); ?> min</span>  
                                    </div>
                                    <p><?php echo htmlspecialchars($item['description']); ?></p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <!-- Cart Bar -->
        <div id="cart-bar" class="cart-bar">
            <div class="cart-bar-info">
                <span class="cart-count" id="cart-count-label">0 services selected</span>
                <span class="cart-summary" id="cart-summary-label"></span>
            </div>
            <div class="cart-bar-actions">
                <button type="button" class="btn-clear-cart" onclick="clearCart()">Clear all</button>
                <button type="button" class="btn-proceed" onclick="proceedToBooking()">Book Selected &rarr;</button>
            </div>
        </div>

    </div>

    <footer>
        <div class="footer-logo">
            <img src="assets/images/logo.png" alt="Lumière Studio">
        </div>
        <div class="footer-links">
            <div class="footer-column">
                <a href="#">Return Policy</a>
                <a href="#">Cookie Policy</a>
                <a href="#">Privacy Policy</a>
            </div>
            <div class="footer-column">
                <a href="#">Return Policy</a>
                <a href="#">Cookie Policy</a>
                <a href="#">Privacy Policy</a>
            </div>
            <div class="footer-column">
                <a href="#">Return Policy</a>
                <a href="#">Cookie Policy</a>
                <a href="#">Privacy Policy</a>
            </div>
        </div>
        <div class="footer-social">
            <a href="#"><i class="fab fa-facebook-f"></i></a>
            <a href="#"><i class="fab fa-instagram"></i></a>
            <a href="#"><i class="fab fa-youtube"></i></a>
        </div>
    </footer>

    <script>
        // ── Persistent cross-page cart (sessionStorage) ──────────────────────
        const CART_KEY = 'lumiere_cart';

        function loadCart() {
            try { return JSON.parse(sessionStorage.getItem(CART_KEY)) || {}; }
            catch(e) { return {}; }
        }

        function saveCart(c) {
            sessionStorage.setItem(CART_KEY, JSON.stringify(c));
        }

        function toggleItem(itemId, priceMin, priceMax, duration, name) {
            const cart = loadCart();
            itemId = String(itemId);
            if (cart[itemId]) {
                delete cart[itemId];
                document.getElementById('item-card-' + itemId).classList.remove('selected');
            } else {
                cart[itemId] = { price: priceMin, priceMax: priceMax || '', duration, name };
                document.getElementById('item-card-' + itemId).classList.add('selected');
            }
            saveCart(cart);
            updateCartBar(cart);
        }

        function updateCartBar(cart) {
            cart = cart || loadCart();
            const ids = Object.keys(cart);
            const cartBar = document.getElementById('cart-bar');
            const countLabel = document.getElementById('cart-count-label');
            const summaryLabel = document.getElementById('cart-summary-label');

            if (ids.length === 0) {
                cartBar.classList.remove('visible');
                return;
            }

            cartBar.classList.add('visible');
            const totalMin      = ids.reduce((s, id) => { const r=String(cart[id].price||''); return s + (parseFloat(r.replace('+',''))||0); }, 0);
            const anyMinPlus    = ids.some(id => String(cart[id].price||'').slice(-1)==='+');
            const totalDuration = ids.reduce((s, id) => s + cart[id].duration, 0);
            // Build max total respecting + suffix
            let hasPlus = false;
            let totalMaxNum = 0;
            ids.forEach(id => {
                const raw = String(cart[id].priceMax || '');
                if (raw.slice(-1) === '+') hasPlus = true;
                const n = parseFloat(raw) || cart[id].price || 0;
                totalMaxNum += n;
            });
            const hasRange = totalMaxNum > totalMin || hasPlus || anyMinPlus;
            const fmtMin = totalMin.toLocaleString();
            const fmtMax = totalMaxNum.toLocaleString();
            countLabel.textContent   = ids.length + ' service' + (ids.length > 1 ? 's' : '') + ' selected';
            summaryLabel.textContent = '~' + totalDuration + ' min total';
        }

        function clearCart() {
            const cart = loadCart();
            Object.keys(cart).forEach(id => {
                const card = document.getElementById('item-card-' + id);
                if (card) card.classList.remove('selected');
            });
            saveCart({});
            updateCartBar({});
        }

        function proceedToBooking() {
            const cart = loadCart();
            const ids = Object.keys(cart);
            if (ids.length === 0) return;
            window.location.href = 'checkout.php?items=' + ids.join(',');
        }

        function restoreSelectionUI() {
            const cart = loadCart();
            Object.keys(cart).forEach(id => {
                const card = document.getElementById('item-card-' + id);
                if (card) card.classList.add('selected');
            });
            updateCartBar(cart);
        }

        function toggleExpanded(id) {
            var target = document.getElementById('expanded-' + id);
            if (!target) return;
            var isCurrentlyActive = target.classList.contains('active');

            if (isCurrentlyActive) {
                target.classList.remove('active');
            } else {
                target.classList.add('active');
                setTimeout(function() {
                    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, 150);
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            restoreSelectionUI();
        });
    </script>
</body>
</html>