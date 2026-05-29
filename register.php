<?php
session_start();
require_once 'db.php';

if (isset($_SESSION['user_id'])) {
	$redirect = (($_SESSION['role'] ?? '') === 'admin') ? 'admin_dashboard.php' : 'dashboard.php';
	header('Location: ' . $redirect);
	exit;
}

$error_message = '';
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'register') {
	$first_name = trim((string)($_POST['first_name'] ?? ''));
	$last_name = trim((string)($_POST['last_name'] ?? ''));
	$email = trim((string)($_POST['email'] ?? ''));
	$phone = trim((string)($_POST['phone'] ?? ''));
	$password = (string)($_POST['password'] ?? '');
	$confirm = (string)($_POST['confirm_password'] ?? '');

	if ($first_name === '' || $last_name === '' || $email === '' || $phone === '' || $password === '' || $confirm === '') {
		$error_message = 'Please fill out all fields.';
	} elseif (!preg_match('/^[0-9\+\-\s\(\)]{7,20}$/', $phone)) {
		$error_message = 'Please enter a valid phone number.';
	} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
		$error_message = 'Please enter a valid email address.';
	} elseif (strlen($password) < 6) {
		$error_message = 'Password must be at least 6 characters.';
	} elseif ($password !== $confirm) {
		$error_message = 'Passwords do not match.';
	} else {
		$check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
		$check->execute([$email]);
		if ($check->fetch()) {
			$error_message = 'That email is already registered.';
		} else {
			$hashed = password_hash($password, PASSWORD_DEFAULT);
			$insert = $pdo->prepare('INSERT INTO users (first_name, last_name, email, phone, password, role) VALUES (?, ?, ?, ?, ?, ?)');
			if ($insert->execute([$first_name, $last_name, $email, $phone, $hashed, 'customer'])) {
				$_SESSION['register_success'] = 'Account created successfully! Please sign in.';
				header('Location: index.php');
				exit;
			}

			$error_message = 'Unable to create account. Please try again.';
		}
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Create Account - Lumiere Studio</title>
	<link rel="stylesheet" href="assets/css/style.css?v=<?php echo filemtime('assets/css/style.css'); ?>">
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
	<style>
		/* Center content vertically without header */
		.hero-content {
			padding-top: 60px !important;
			align-items: center;
			justify-content: center;
		}

		/* Register Card Enhancements */
		.register-card {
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

		.register-card .card-icon {
			text-align: center;
			margin-bottom: 10px;
		}

		.register-card .card-icon i {
			font-size: 40px;
			color: var(--primary-color);
			opacity: 0.85;
		}

		.register-card h2 {
			margin-bottom: 8px;
		}

		.register-card .card-subtitle {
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

		.form-message {
			margin-bottom: 20px;
			padding: 12px 16px;
			border-radius: 10px;
			background: rgba(198, 81, 76, 0.15);
			border: 1px solid rgba(198, 81, 76, 0.3);
			color: #ffd4d2;
			font-size: 13px;
			display: flex;
			align-items: center;
			gap: 10px;
			animation: shake 0.4s ease-in-out;
		}

		@keyframes shake {
			0%, 100% { transform: translateX(0); }
			20% { transform: translateX(-4px); }
			40% { transform: translateX(4px); }
			60% { transform: translateX(-3px); }
			80% { transform: translateX(3px); }
		}

		.form-message i {
			font-size: 16px;
			color: #ff8a85;
		}

		.register-card .btn-primary {
			width: 100%;
			padding: 14px 30px;
			font-size: 15px;
			background: linear-gradient(135deg, rgba(216, 195, 165, 0.5), rgba(216, 195, 165, 0.25));
			border: 1px solid rgba(216, 195, 165, 0.3);
			letter-spacing: 0.5px;
			transition: all 0.3s ease;
		}

		.register-card .btn-primary:hover {
			background: linear-gradient(135deg, rgba(216, 195, 165, 0.65), rgba(216, 195, 165, 0.4));
			border-color: rgba(216, 195, 165, 0.5);
			transform: translateY(-2px);
			box-shadow: 0 8px 25px rgba(0, 0, 0, 0.3);
		}

		.register-card .btn-primary:active {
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
		.register-card .form-group input:focus {
			background: rgba(255, 255, 255, 0.12);
			border: 1px solid rgba(216, 195, 165, 0.4);
			box-shadow: 0 0 0 3px rgba(216, 195, 165, 0.08);
		}

		.register-card .form-group input {
			border: 1px solid rgba(255, 255, 255, 0.08);
			background: rgba(255, 255, 255, 0.08);
			transition: all 0.3s ease;
		}

		/* Name fields side by side */
		.name-row {
			display: flex;
			gap: 15px;
		}

		.name-row .form-group {
			flex: 1;
		}

		/* Responsive tweaks */
		@media (max-width: 576px) {
			.register-card {
				padding: 35px 25px !important;
			}

			.name-row {
				flex-direction: column;
				gap: 0;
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

			<div class="glass-card register-card">
				<div class="card-icon">
					<i class="fa-solid fa-user-plus"></i>
				</div>
				<h2>Create Account</h2>
				<p class="card-subtitle">Join us — it only takes a moment</p>

				<?php if ($error_message): ?>
					<div class="form-message">
						<i class="fa-solid fa-circle-exclamation"></i>
						<span><?php echo htmlspecialchars($error_message); ?></span>
					</div>
				<?php endif; ?>

				<form method="POST" autocomplete="on">
					<input type="hidden" name="action" value="register">
					<div class="name-row">
						<div class="form-group">
							<label for="first_name">First Name</label>
							<div class="input-wrapper">
								<i class="fa-solid fa-user field-icon"></i>
								<input id="first_name" name="first_name" type="text" placeholder="First name" required
									value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>">
							</div>
						</div>
						<div class="form-group">
							<label for="last_name">Last Name</label>
							<div class="input-wrapper">
								<i class="fa-solid fa-user field-icon"></i>
								<input id="last_name" name="last_name" type="text" placeholder="Last name" required
									value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>">
							</div>
						</div>
					</div>
					<div class="form-group">
						<label for="email">Email Address</label>
						<div class="input-wrapper">
							<i class="fa-solid fa-envelope field-icon"></i>
							<input id="email" name="email" type="email" placeholder="you@example.com" required
								value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
						</div>
					</div>
					<div class="form-group">
						<label for="phone">Phone Number</label>
						<div class="input-wrapper">
							<i class="fa-solid fa-phone field-icon"></i>
							<input id="phone" name="phone" type="tel" placeholder="+63 912 345 6789" required
								value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
						</div>
					</div>
					<div class="form-group">
						<label for="password">Password</label>
						<div class="input-wrapper">
							<i class="fa-solid fa-lock field-icon"></i>
							<input id="password" name="password" type="password" placeholder="At least 6 characters" required>
							<button type="button" class="toggle-password" data-target="password" aria-label="Toggle password visibility" tabindex="-1">
								<i class="fa-solid fa-eye"></i>
							</button>
						</div>
					</div>
					<div class="form-group">
						<label for="confirm_password">Confirm Password</label>
						<div class="input-wrapper">
							<i class="fa-solid fa-lock field-icon"></i>
							<input id="confirm_password" name="confirm_password" type="password" placeholder="Repeat password" required>
							<button type="button" class="toggle-password" data-target="confirm_password" aria-label="Toggle password visibility" tabindex="-1">
								<i class="fa-solid fa-eye"></i>
							</button>
						</div>
					</div>
					<div class="form-actions">
						<button type="submit" class="btn-primary">
							<i class="fa-solid fa-user-plus"></i>&nbsp; Create Account
						</button>
					</div>
				</form>

				<div class="form-divider">
					<span>or</span>
				</div>

				<div class="form-footer">
					Already have an account? <a href="index.php">Sign in</a>
				</div>
			</div>
		</div>
	</div>

	<script src="assets/js/toast.js"></script>
	<script src="assets/js/script.js"></script>
	<script>
		// Toggle password visibility
		document.querySelectorAll('.toggle-password').forEach(function(btn) {
			btn.addEventListener('click', function() {
				const input = document.getElementById(this.dataset.target);
				const icon = this.querySelector('i');
				if (input.type === 'password') {
					input.type = 'text';
					icon.classList.replace('fa-eye', 'fa-eye-slash');
				} else {
					input.type = 'password';
					icon.classList.replace('fa-eye-slash', 'fa-eye');
				}
			});
		});
	</script>
</body>
</html>
