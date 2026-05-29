<?php
session_start();
require_once 'db.php';
require_once 'image_helper.php';

if (!isset($_SESSION['user_id'])) {
	header('Location: index.php');
	exit;
}

if (($_SESSION['role'] ?? '') === 'admin') {
	header('Location: admin_dashboard.php');
	exit;
}

$services = [];
$services_has_image = false;

try {
	$image_check = $pdo->query("SHOW COLUMNS FROM services LIKE 'image_path'");
	$services_has_image = (bool) $image_check->fetch();
} catch (Throwable $e) {
	$services_has_image = false;
}

if ($services_has_image) {
	$stmt = $pdo->query('SELECT id, name, image_path FROM services ORDER BY name ASC');
} else {
	$stmt = $pdo->query('SELECT id, name FROM services ORDER BY name ASC');
}

$services = $stmt->fetchAll();

$display_name = trim((string)($_SESSION['name'] ?? ''));
if ($display_name === '') {
	$display_name = 'Guest';
}

$flash_success = '';
if (!empty($_SESSION['booking_success'])) {
	$flash_success = $_SESSION['booking_success'];
	unset($_SESSION['booking_success']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Dashboard - Lumiere Studio</title>
	<link rel="stylesheet" href="assets/css/style.css?v=<?php echo filemtime('assets/css/style.css'); ?>">
	<link rel="stylesheet" href="assets/css/dashboard.css?v=5">
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Cart Summary Bar */
        .cart-bar {
            position: fixed;
            bottom: 0;
            left: 0;
            width: 100%;
            background: #4a4440;
            color: #fff;
            padding: 16px 8%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            z-index: 1000;
            box-shadow: 0 -4px 15px rgba(0,0,0,0.1);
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
            color: #dfdfdf;
            border: 1px solid rgba(255,255,255,0.3);
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 13px;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-clear-cart:hover { background: rgba(255,255,255,0.1); color: #fff; }

        .btn-proceed {
            background: #d8c3a5;
            color: #3e3833;
            border: none;
            padding: 10px 24px;
            border-radius: 25px;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            transition: background 0.2s;
        }
        .btn-proceed:hover { background: #e8d5b7; }

        @media (max-width: 700px) {
            .cart-bar { flex-direction: column; gap: 14px; text-align: center; padding: 16px 20px; }
            .cart-bar-actions { width: 100%; justify-content: space-between; }
        }
    </style>
</head>
<body style="background-color: #d1cbc7;">
	<div class="dash-hero">
		<header>
			<div class="logo">
				<img src="assets/images/logo.png" alt="Lumiere Studio">
			</div>
			<nav>
				<ul class="nav-links">
					<li><a href="dashboard.php">Home</a></li>
					<li><a href="#home-section">About</a></li>
					<li><a href="#services-section">Services</a></li>
					<li><a href="#faq-contact-section">Contact Us</a></li>
					<li><a href="profile.php">Account</a></li>
				</ul>
			</nav>
		</header>

		<div class="dash-hero-content">
			<div class="hero-text">
				<h1>Welcome back, <span class="script-font"><?php echo htmlspecialchars($display_name); ?></span></h1>
				<p>Discover new rituals, book your next visit, and enjoy the Lumiere experience tailored to you.</p>
			</div>
		</div>
	</div>

	<div class="dashboard-container">
		<?php if ($flash_success): ?>
			<div class="alert alert-success">
				<i class="fas fa-circle-check"></i> <?php echo htmlspecialchars($flash_success); ?>
			</div>
		<?php endif; ?>
		<div class="welcome-bar">
			<div class="user-avatar"></div>
			<div class="welcome-text">
				<h3>Hello, <?php echo htmlspecialchars($display_name); ?>!</h3>
				<p>Your next moment of calm starts here.</p>
			</div>
		</div>

		<section id="home-section">
			<div class="about-intro">
				<div class="about-text">
					<span class="section-eyebrow">OUR STORY</span>
					<h2>Beauty that feels <em>effortless</em></h2>
					<p>
						At Lumiere Studio, we create calm, luxe spaces where your time is respected and your style is honored.
						Every treatment blends artistry with wellness for a refined, personal experience.
					</p>
					<div class="about-badge-row">
						<div class="about-badge">
							<span class="num">12+</span>
							<span class="label">Years</span>
						</div>
						<div class="about-badge">
							<span class="num">8K+</span>
							<span class="label">Clients</span>
						</div>
						<div class="about-badge">
							<span class="num">40+</span>
							<span class="label">Artists</span>
						</div>
					</div>
				</div>
				<div class="about-image-collage">
					<img class="tall" src="assets/images/pexels-cottonbro-3992874.jpg" alt="Studio ambience">
					<img src="assets/images/pexels-cottonbro-4056458.jpg" alt="Hair styling">
					<img src="assets/images/pexels-n-voitkevich-8467966.jpg" alt="Spa ritual">
				</div>
			</div>

			<div class="pillars-row">
				<div class="pillar-card">
					<div class="pillar-icon"><i class="fa-solid fa-scissors"></i></div>
					<h4>Expert Artistry</h4>
					<p>Personalized looks crafted by seasoned stylists who listen first.</p>
				</div>
				<div class="pillar-card">
					<div class="pillar-icon"><i class="fa-solid fa-leaf"></i></div>
					<h4>Premium Products</h4>
					<p>Salon-grade care with gentle, nourishing formulas.</p>
				</div>
				<div class="pillar-card">
					<div class="pillar-icon"><i class="fa-solid fa-spa"></i></div>
					<h4>Sanctuary Ambience</h4>
					<p>Soft lighting, calming scents, and a refined atmosphere.</p>
				</div>
				<div class="pillar-card">
					<div class="pillar-icon"><i class="fa-solid fa-calendar-check"></i></div>
					<h4>Effortless Booking</h4>
					<p>Simple online scheduling with flexible times.</p>
				</div>
			</div>
		</section>

		<section class="services-section" id="services-section">
			<h2>Book an Appointment</h2>
			<div class="carousel-container">
				<div class="carousel">
					<?php if (!empty($services)): ?>
						<?php foreach ($services as $service): ?>
							<?php
								$image = getServiceImage(
									$services_has_image ? ($service['image_path'] ?? '') : '',
									$service['name'],
									500, 640
								);
							?>
							<a class="service-card" href="service.php?id=<?php echo (int)$service['id']; ?>">
								<img src="<?php echo $image; ?>" alt="<?php echo htmlspecialchars($service['name']); ?>">
								<div class="card-label"><?php echo htmlspecialchars($service['name']); ?></div>
							</a>
						<?php endforeach; ?>
					<?php else: ?>
						<p style="color:#fff; position:relative; z-index:2;">No services available yet.</p>
					<?php endif; ?>
				</div>
			</div>
		</section>

		<hr class="section-divider">

		<section id="faq-contact-section">
			<div class="faq-contact-grid">
				<div>
					<h2 class="faq-heading">Questions? <em>We are here</em></h2>
					<p class="faq-subtext">Explore our most asked questions or reach out for personalized support.</p>
					<div class="faq-list">
						<div class="faq-item">
							<button class="faq-question" type="button" onclick="toggleFaq(this)">
								How do I reschedule my appointment?
								<span class="faq-icon">+</span>
							</button>
							<div class="faq-answer"><p>Go to your account page and select Reschedule on any pending booking.</p></div>
						</div>
						<div class="faq-item">
							<button class="faq-question" type="button" onclick="toggleFaq(this)">
								What is your cancellation policy?
								<span class="faq-icon">+</span>
							</button>
							<div class="faq-answer"><p>Cancel at least 24 hours in advance to avoid late fees.</p></div>
						</div>
						<div class="faq-item">
							<button class="faq-question" type="button" onclick="toggleFaq(this)">
								Do you accept walk-ins?
								<span class="faq-icon">+</span>
							</button>
							<div class="faq-answer"><p>Walk-ins are welcome when availability allows, but booking ahead is best.</p></div>
						</div>
					</div>
				</div>
				<div>
					<form class="contact-form" onsubmit="submitContactForm(event)">
						<div class="contact-form-group">
							<input type="text" placeholder="Your name" required>
						</div>
						<div class="contact-form-group">
							<input type="email" placeholder="Email address" required>
						</div>
						<div class="contact-form-group">
							<textarea rows="4" placeholder="How can we help?" required></textarea>
						</div>
						<button type="submit" class="contact-submit-btn">Send Message</button>
						<div id="contact-success" class="contact-success-msg" style="display:none;">
							<i class="fa-solid fa-circle-check"></i> Message sent. We will get back to you soon.
						</div>
					</form>
					<div class="contact-info-row">
						<div class="contact-info-item"><i class="fa-solid fa-location-dot"></i> 120 Lumiere Ave, Makati City</div>
						<div class="contact-info-item"><i class="fa-solid fa-phone"></i> +63 917 000 1234</div>
						<div class="contact-info-item"><i class="fa-solid fa-clock"></i> Mon - Sat, 9:00 AM - 8:00 PM</div>
					</div>
				</div>
			</div>
		</section>
	</div>

	<footer>
		<div class="footer-logo">
			<img src="assets/images/logo.png" alt="Lumiere Studio">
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

	<script src="assets/js/toast.js"></script>
	<script src="assets/js/script.js"></script>
	<script>
        const CART_KEY = 'lumiere_cart';

        function loadCart() {
            try { return JSON.parse(sessionStorage.getItem(CART_KEY)) || {}; }
            catch(e) { return {}; }
        }

        function saveCart(c) {
            sessionStorage.setItem(CART_KEY, JSON.stringify(c));
        }

        function updateCartBar() {
            const cart = loadCart();
            const ids = Object.keys(cart);
            const cartBar = document.getElementById('cart-bar');
            const countLabel = document.getElementById('cart-count-label');
            const summaryLabel = document.getElementById('cart-summary-label');

            if (ids.length === 0) {
                cartBar.classList.remove('visible');
                return;
            }

            cartBar.classList.add('visible');
            let totalPrice = 0;
            let totalDuration = 0;
            
            ids.forEach(id => {
                totalPrice += cart[id].price || 0;
                totalDuration += cart[id].duration || 0;
            });

            countLabel.textContent  = ids.length + ' service' + (ids.length > 1 ? 's' : '') + ' selected';
            summaryLabel.textContent = '~' + totalDuration + ' min total';
        }

        function clearCart() {
            saveCart({});
            updateCartBar();
        }

        function proceedToBooking() {
            const cart = loadCart();
            const ids = Object.keys(cart);
            if (ids.length === 0) return;
            window.location.href = 'checkout.php?items=' + ids.join(',');
        }

        document.addEventListener('DOMContentLoaded', function() {
            updateCartBar();
        });
    </script>
	<?php if ($flash_success): ?>
	<script>
        clearCart();
    </script>
	<?php endif; ?>
</body>
</html>