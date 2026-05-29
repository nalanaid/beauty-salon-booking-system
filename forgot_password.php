<?php
session_start();
require_once 'db.php';

if (isset($_SESSION['user_id'])) {
	$redirect = (($_SESSION['role'] ?? '') === 'admin') ? 'admin_dashboard.php' : 'dashboard.php';
	header('Location: ' . $redirect);
	exit;
}

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$email = trim((string)($_POST['email'] ?? ''));

	if ($email === '') {
		$message = 'Please enter your email address.';
		$message_type = 'error';
	} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
		$message = 'Please enter a valid email address.';
		$message_type = 'error';
	} else {
		$stmt = $pdo->prepare('SELECT id, first_name FROM users WHERE email = ?');
		$stmt->execute([$email]);
		$user = $stmt->fetch();

		if ($user) {
			/* Delete any existing tokens for this email */
			$pdo->prepare('DELETE FROM password_resets WHERE email = ?')->execute([$email]);

			/* Generate a secure token */
			$token = bin2hex(random_bytes(32));
			$expires_at = date('Y-m-d H:i:s', strtotime('+1 hour'));

			$pdo->prepare('INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)')
				->execute([$email, $token, $expires_at]);

			/* Build reset link */
			$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
			$host = $_SERVER['HTTP_HOST'];
			$reset_link = $protocol . '://' . $host . '/Integ/reset_password.php?token=' . $token;

			/* Send email */
			$subject = 'Lumiere Studio – Password Reset';
			$body  = "Hello {$user['first_name']},\r\n\r\n";
			$body .= "We received a request to reset the password for your Lumiere Studio account.\r\n\r\n";
			$body .= "Click the link below to reset your password (valid for 1 hour):\r\n";
			$body .= $reset_link . "\r\n\r\n";
			$body .= "If you did not request this, you can safely ignore this email.\r\n\r\n";
			$body .= "— Lumiere Studio Team";

			$headers  = "From: no-reply@lumiere.local\r\n";
			$headers .= "Reply-To: no-reply@lumiere.local\r\n";
			$headers .= "X-Mailer: PHP/" . phpversion();

			/* Send email (silenced for local environment warnings) */
			@mail($email, $subject, $body, $headers);
		}

		/* Always show success to avoid user enumeration */
		$message = 'If an account with that email exists, a password reset link has been sent. Check your inbox (and spam folder).';
		$message_type = 'success';
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Forgot Password - Lumiere Studio</title>
	<link rel="stylesheet" href="assets/css/style.css?v=<?php echo filemtime('assets/css/style.css'); ?>">
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
	<style>
		.hero-content {
			padding-top: 60px !important;
			align-items: center;
			justify-content: center;
		}

		.forgot-card {
			animation: fadeSlideUp 0.6s ease-out both;
		}

		@keyframes fadeSlideUp {
			from { opacity: 0; transform: translateY(30px); }
			to   { opacity: 1; transform: translateY(0); }
		}

		.forgot-card .card-icon {
			text-align: center;
			margin-bottom: 10px;
		}

		.forgot-card .card-icon i {
			font-size: 40px;
			color: var(--primary-color);
			opacity: 0.85;
		}

		.forgot-card h2 { margin-bottom: 8px; }

		.forgot-card .card-subtitle {
			text-align: center;
			font-size: 13px;
			color: rgba(255,255,255,0.6);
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
			color: rgba(255,255,255,0.5);
			font-size: 14px;
			pointer-events: none;
			transition: color 0.3s;
		}

		.input-wrapper input { padding-left: 44px !important; }

		.input-wrapper:focus-within i.field-icon { color: var(--primary-color); }

		.form-message {
			margin-bottom: 20px;
			padding: 12px 16px;
			border-radius: 10px;
			font-size: 13px;
			display: flex;
			align-items: flex-start;
			gap: 10px;
		}

		.form-message.error {
			background: rgba(198,81,76,0.15);
			border: 1px solid rgba(198,81,76,0.3);
			color: #ffd4d2;
			animation: shake 0.4s ease-in-out;
		}

		.form-message.error i { color: #ff8a85; }

		.form-message.success {
			background: rgba(45, 38, 30, 0.65);
			border: 1px solid rgba(216, 195, 165, 0.4);
			color: #efe0c8;
			backdrop-filter: blur(10px);
			box-shadow: 0 8px 32px rgba(0, 0, 0, 0.2);
		}

		.form-message.success i { color: #d8c3a5; }

		@keyframes shake {
			0%,100% { transform: translateX(0); }
			20% { transform: translateX(-4px); }
			40% { transform: translateX(4px); }
			60% { transform: translateX(-3px); }
			80% { transform: translateX(3px); }
		}

		.forgot-card .btn-primary {
			width: 100%;
			padding: 14px 30px;
			font-size: 15px;
			background: linear-gradient(135deg,rgba(216,195,165,0.5),rgba(216,195,165,0.25));
			border: 1px solid rgba(216,195,165,0.3);
			letter-spacing: 0.5px;
			transition: all 0.3s ease;
		}

		.forgot-card .btn-primary:hover {
			background: linear-gradient(135deg,rgba(216,195,165,0.65),rgba(216,195,165,0.4));
			border-color: rgba(216,195,165,0.5);
			transform: translateY(-2px);
			box-shadow: 0 8px 25px rgba(0,0,0,0.3);
		}

		.forgot-card .btn-primary:active { transform: translateY(0); }

		.form-footer {
			text-align: center;
			font-size: 13px;
			color: rgba(255,255,255,0.6);
			margin-top: 24px;
		}

		.form-footer a {
			color: var(--primary-color);
			text-decoration: none;
			font-weight: 500;
			transition: color 0.3s;
		}

		.form-footer a:hover { color: #fff; text-decoration: underline; }

		.forgot-card .form-group input {
			border: 1px solid rgba(255,255,255,0.08);
			background: rgba(255,255,255,0.08);
			transition: all 0.3s ease;
		}

		.forgot-card .form-group input:focus {
			background: rgba(255,255,255,0.12);
			border: 1px solid rgba(216,195,165,0.4);
			box-shadow: 0 0 0 3px rgba(216,195,165,0.08);
		}

		@media (max-width: 576px) {
			.forgot-card { padding: 35px 25px !important; }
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

			<div class="glass-card forgot-card">
				<div class="card-icon">
					<i class="fa-solid fa-key"></i>
				</div>
				<h2>Forgot Password</h2>
				<p class="card-subtitle">Enter your email and we'll send you a reset link</p>

				<?php if ($message): ?>
					<div class="form-message <?php echo $message_type; ?>">
						<i class="fa-solid <?php echo $message_type === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>"></i>
						<span><?php echo htmlspecialchars($message); ?></span>
					</div>
				<?php endif; ?>

				<?php if ($message_type !== 'success'): ?>
				<form method="POST" autocomplete="on">
					<div class="form-group">
						<label for="email">Email Address</label>
						<div class="input-wrapper">
							<i class="fa-solid fa-envelope field-icon"></i>
							<input id="email" name="email" type="email" placeholder="you@example.com" required
								value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
						</div>
					</div>
					<div class="form-actions">
						<button type="submit" class="btn-primary">
							<i class="fa-solid fa-paper-plane"></i>&nbsp; Send Reset Link
						</button>
					</div>
				</form>
				<?php endif; ?>

				<div class="form-footer">
					Remembered your password? <a href="index.php">Sign in</a>
				</div>
			</div>
		</div>
	</div>
</body>
</html>
