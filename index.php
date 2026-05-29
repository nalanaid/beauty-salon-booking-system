<?php
session_start();
require_once 'db.php';

if (isset($_SESSION['user_id'])) {
	// If the user navigates back to index.php (the login page), destroy the session to force log in
	session_unset();
	session_destroy();
	// Restart session to store error/success messages
	session_start();
}

$error_message = '';
$success_message = '';
if (!empty($_SESSION['register_success'])) {
	$success_message = $_SESSION['register_success'];
	unset($_SESSION['register_success']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
	$is_ajax = !empty($_POST['ajax']);
	$email    = trim((string)($_POST['email'] ?? ''));
	$password = (string)($_POST['password'] ?? '');

	if ($email === '' || $password === '') {
		$error_message = 'Please enter both email and password.';
	} else {
		$stmt = $pdo->prepare('SELECT id, first_name, last_name, password, role FROM users WHERE email = ?');
		$stmt->execute([$email]);
		$user = $stmt->fetch();

		if (!$user || !password_verify($password, $user['password'])) {
			$error_message = 'Invalid email or password.';
		} else {
			$_SESSION['user_id'] = (int)$user['id'];
			$_SESSION['role']    = $user['role'] ?? 'customer';
			$_SESSION['name']    = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
			$redirect = (($_SESSION['role'] ?? '') === 'admin') ? 'admin_dashboard.php' : 'dashboard.php';
			if ($is_ajax) {
				header('Content-Type: application/json');
				echo json_encode(['success' => true, 'redirect' => $redirect]);
				exit;
			}
			header('Location: ' . $redirect);
			exit;
		}
	}

	if ($is_ajax) {
		header('Content-Type: application/json');
		echo json_encode(['success' => false, 'message' => $error_message]);
		exit;
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Sign In - Lumiere Studio</title>
	<link rel="stylesheet" href="assets/css/style.css?v=<?php echo filemtime('assets/css/style.css'); ?>">
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
	<style>
		/* Center content vertically without header */
		.hero-content {
			padding-top: 60px !important;
			align-items: center;
			justify-content: center;
		}

		/* Login Page Enhancements */
		.login-card {
			animation: fadeSlideUp 0.6s ease-out both;
		}

		@keyframes fadeSlideUp {
			from {
				opacity: 0;
				transform: translateY(30px);
			}
			to {
				opacity: 1;
				transform: translateY(0);
			}
		}

		.login-card .card-icon {
			text-align: center;
			margin-bottom: 10px;
		}

		.login-card .card-icon i {
			font-size: 40px;
			color: var(--primary-color);
			opacity: 0.85;
		}

		.login-card h2 {
			margin-bottom: 8px;
		}

		.login-card .card-subtitle {
			text-align: center;
			font-size: 13px;
			color: rgba(255, 255, 255, 0.6);
			margin-bottom: 28px;
			font-weight: 300;
		}

		.input-wrapper {
			position: relative;
		}

		.input-wrapper i.field-icon {
			position: absolute;
			left: 16px;
			top: 50%;
			transform: translateY(-50%);
			color: rgba(255, 255, 255, 0.5);
			font-size: 14px;
			pointer-events: none;
			transition: color 0.3s;
		}

		.input-wrapper input {
			padding-left: 44px !important;
		}

		.input-wrapper:focus-within i.field-icon {
			color: var(--primary-color);
		}

		.input-wrapper .toggle-password {
			position: absolute;
			right: 16px;
			top: 50%;
			transform: translateY(-50%);
			color: rgba(255, 255, 255, 0.5);
			font-size: 14px;
			cursor: pointer;
			transition: color 0.3s;
			background: none;
			border: none;
			padding: 4px;
		}

		.input-wrapper .toggle-password:hover {
			color: var(--primary-color);
		}

		/* Toast notifications */
		.toast-container {
			position: fixed;
			bottom: 28px;
			right: 28px;
			z-index: 9999;
			display: flex;
			flex-direction: column;
			gap: 12px;
			align-items: flex-end;
		}

		.toast {
			display: flex;
			align-items: center;
			gap: 12px;
			padding: 14px 20px;
			border-radius: 12px;
			font-size: 14px;
			max-width: 360px;
			box-shadow: 0 8px 32px rgba(0, 0, 0, 0.45);
			backdrop-filter: blur(12px);
			-webkit-backdrop-filter: blur(12px);
			opacity: 0;
			transform: translateY(16px);
			animation: toastIn 0.4s ease forwards;
		}

		.toast.hide {
			animation: toastOut 0.4s ease forwards;
		}

		@keyframes toastIn {
			from { opacity: 0; transform: translateY(16px); }
			to   { opacity: 1; transform: translateY(0); }
		}

		@keyframes toastOut {
			from { opacity: 1; transform: translateY(0); }
			to   { opacity: 0; transform: translateY(16px); }
		}

		.toast.success {
			background: rgba(45, 38, 30, 0.92);
			border: 1px solid rgba(216, 195, 165, 0.4);
			color: #efe0c8;
		}

		.toast.success .toast-icon { color: #d8c3a5; font-size: 18px; }

		.toast.error {
			background: rgba(45, 30, 28, 0.92);
			border: 1px solid rgba(198, 140, 120, 0.4);
			color: #f0d4c8;
		}

		.toast.error .toast-icon { color: #e8a898; font-size: 18px; }

		.toast-close {
			margin-left: auto;
			background: none;
			border: none;
			color: inherit;
			opacity: 0.5;
			cursor: pointer;
			padding: 0 0 0 8px;
			font-size: 16px;
			line-height: 1;
			transition: opacity 0.2s;
		}

		.toast-close:hover { opacity: 1; }

		.login-card .btn-primary {
			width: 100%;
			padding: 14px 30px;
			font-size: 15px;
			background: linear-gradient(135deg, rgba(216, 195, 165, 0.5), rgba(216, 195, 165, 0.25));
			border: 1px solid rgba(216, 195, 165, 0.3);
			letter-spacing: 0.5px;
			transition: all 0.3s ease;
		}

		.login-card .btn-primary:hover {
			background: linear-gradient(135deg, rgba(216, 195, 165, 0.65), rgba(216, 195, 165, 0.4));
			border-color: rgba(216, 195, 165, 0.5);
			transform: translateY(-2px);
			box-shadow: 0 8px 25px rgba(0, 0, 0, 0.3);
		}

		.login-card .btn-primary:active {
			transform: translateY(0);
		}

		.form-divider {
			display: flex;
			align-items: center;
			margin: 24px 0;
			gap: 12px;
		}

		.form-divider::before,
		.form-divider::after {
			content: '';
			flex: 1;
			height: 1px;
			background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.15), transparent);
		}

		.form-divider span {
			font-size: 11px;
			color: rgba(255, 255, 255, 0.4);
			text-transform: uppercase;
			letter-spacing: 1px;
		}

		.form-footer {
			text-align: center;
			font-size: 13px;
			color: rgba(255, 255, 255, 0.6);
		}

		.form-footer a {
			color: var(--primary-color);
			text-decoration: none;
			font-weight: 500;
			transition: color 0.3s;
		}

		.form-footer a:hover {
			color: #fff;
			text-decoration: underline;
		}

		/* Focus ring for inputs */
		.login-card .form-group input:focus {
			background: rgba(255, 255, 255, 0.12);
			border: 1px solid rgba(216, 195, 165, 0.4);
			box-shadow: 0 0 0 3px rgba(216, 195, 165, 0.08);
		}

		.login-card .form-group input {
			border: 1px solid rgba(255, 255, 255, 0.08);
			background: rgba(255, 255, 255, 0.08);
			transition: all 0.3s ease;
		}

		.forgot-link {
			font-size: 12px;
			color: rgba(216, 195, 165, 0.75);
			text-decoration: none;
			font-weight: 400;
			transition: color 0.3s;
		}

		.forgot-link:hover {
			color: var(--primary-color);
			text-decoration: underline;
		}

		/* Responsive tweaks */
		@media (max-width: 576px) {
			.login-card {
				padding: 35px 25px !important;
			}
		}
	</style>
</head>
<body>
	<div class="hero-section">
		<div class="hero-content">
			<div class="hero-text">
				<h1><span class="script-font">Lumiere Studio</span></h1>
				<p>Premium beauty services, zero stress. Book your next transformation in seconds and join the community of trendsetters who trust us with their looks.</p>
			</div>

			<div class="glass-card login-card">
				<div class="card-icon">
					<i class="fa-solid fa-spa"></i>
				</div>
				<h2>Sign In</h2>
				<p class="card-subtitle">Welcome back — enter your credentials below</p>


				<form method="POST" autocomplete="on" id="login-form">
					<input type="hidden" name="action" value="login">
					<div class="form-group">
						<label for="email">Email Address</label>
						<div class="input-wrapper">
							<i class="fa-solid fa-envelope field-icon"></i>
							<input id="email" name="email" type="email" placeholder="you@example.com" required
								value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
						</div>
					</div>
					<div class="form-group">
						<label for="password" style="display:flex;justify-content:space-between;align-items:center;">Password <a href="forgot_password.php" class="forgot-link">Forgot password?</a></label>
						<div class="input-wrapper">
							<i class="fa-solid fa-lock field-icon"></i>
							<input id="password" name="password" type="password" placeholder="Enter your password" required>
							<button type="button" class="toggle-password" aria-label="Toggle password visibility" tabindex="-1">
								<i class="fa-solid fa-eye"></i>
							</button>
						</div>
					</div>
					<div class="form-actions">
						<button type="submit" class="btn-primary">
							<i class="fa-solid fa-arrow-right-to-bracket"></i>&nbsp; Sign In
						</button>
					</div>
				</form>

				<div class="form-divider">
					<span>or</span>
				</div>

				<div class="form-footer">
					Don't have an account? <a href="register.php">Create one now</a>
				</div>
			</div>
		</div>
	</div>

	<?php if ($success_message || $error_message): ?>
	<div class="toast-container" id="toastContainer">
		<?php if ($success_message): ?>
		<div class="toast success" role="alert">
			<i class="fa-solid fa-circle-check toast-icon"></i>
			<span><?php echo htmlspecialchars($success_message); ?></span>
			<button class="toast-close" aria-label="Dismiss">&times;</button>
		</div>
		<?php endif; ?>
		<?php if ($error_message): ?>
		<div class="toast error" role="alert">
			<i class="fa-solid fa-circle-exclamation toast-icon"></i>
			<span><?php echo htmlspecialchars($error_message); ?></span>
			<button class="toast-close" aria-label="Dismiss">&times;</button>
		</div>
		<?php endif; ?>
	</div>
	<?php endif; ?>

	<script>
		// Toast dismiss + auto-hide
		function dismissToast(toast) {
			toast.classList.add('hide');
			toast.addEventListener('animationend', function() { toast.remove(); }, { once: true });
		}

		function showLoginToast(message, type) {
			var container = document.getElementById('toastContainer');
			if (!container) {
				container = document.createElement('div');
				container.className = 'toast-container';
				container.id = 'toastContainer';
				document.body.appendChild(container);
			}
			var icon = type === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation';
			var toast = document.createElement('div');
			toast.className = 'toast ' + type;
			toast.setAttribute('role', 'alert');
			toast.innerHTML = '<i class="fa-solid ' + icon + ' toast-icon"></i><span>' + message + '</span><button class="toast-close" aria-label="Dismiss">&times;</button>';
			toast.querySelector('.toast-close').addEventListener('click', function() { dismissToast(toast); });
			container.appendChild(toast);
			setTimeout(function() { dismissToast(toast); }, 4500);
		}

		document.querySelectorAll('.toast').forEach(function(toast) {
			toast.querySelector('.toast-close').addEventListener('click', function() {
				dismissToast(toast);
			});
			setTimeout(function() { dismissToast(toast); }, 4500);
		});

		// AJAX login — no page refresh on error
		document.getElementById('login-form').addEventListener('submit', function(e) {
			e.preventDefault();
			var btn = this.querySelector('button[type="submit"]');
			var fd  = new FormData(this);
			fd.set('ajax', '1');
			btn.disabled = true;
			fetch('index.php', { method: 'POST', body: fd })
				.then(function(r) { return r.json(); })
				.then(function(res) {
					btn.disabled = false;
					if (res.success) {
						window.location.href = res.redirect;
					} else {
						showLoginToast(res.message, 'error');
					}
				})
				.catch(function() {
					btn.disabled = false;
					showLoginToast('Network error. Please try again.', 'error');
				});
		});

		// Toggle password visibility
		document.querySelector('.toggle-password').addEventListener('click', function() {
			const input = document.getElementById('password');
			const icon = this.querySelector('i');
			if (input.type === 'password') {
				input.type = 'text';
				icon.classList.replace('fa-eye', 'fa-eye-slash');
			} else {
				input.type = 'password';
				icon.classList.replace('fa-eye-slash', 'fa-eye');
			}
		});
	</script>
</body>
</html>
