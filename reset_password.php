<?php
session_start();
require_once 'db.php';

if (isset($_SESSION['user_id'])) {
	$redirect = (($_SESSION['role'] ?? '') === 'admin') ? 'admin_dashboard.php' : 'dashboard.php';
	header('Location: ' . $redirect);
	exit;
}

$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$message = '';
$message_type = '';
$valid_token = false;
$token_email = '';

/* Validate token */
if ($token !== '') {
	$stmt = $pdo->prepare('SELECT email, expires_at FROM password_resets WHERE token = ?');
	$stmt->execute([$token]);
	$row = $stmt->fetch();

	if ($row && strtotime($row['expires_at']) > time()) {
		$valid_token = true;
		$token_email = $row['email'];
	} else {
		$message = 'This password reset link is invalid or has expired. Please request a new one.';
		$message_type = 'error';
	}
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid_token) {
	$new_password    = (string)($_POST['new_password'] ?? '');
	$confirm_password = (string)($_POST['confirm_password'] ?? '');

	if (strlen($new_password) < 8) {
		$message = 'Password must be at least 8 characters.';
		$message_type = 'error';
	} elseif ($new_password !== $confirm_password) {
		$message = 'Passwords do not match.';
		$message_type = 'error';
	} else {
		$hashed = password_hash($new_password, PASSWORD_BCRYPT);

		$pdo->prepare('UPDATE users SET password = ? WHERE email = ?')
			->execute([$hashed, $token_email]);

		$pdo->prepare('DELETE FROM password_resets WHERE email = ?')
			->execute([$token_email]);

		$message = 'Your password has been reset successfully. You can now sign in.';
		$message_type = 'success';
		$valid_token = false;
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Reset Password - Lumiere Studio</title>
	<link rel="stylesheet" href="assets/css/style.css?v=<?php echo filemtime('assets/css/style.css'); ?>">
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
	<style>
		.hero-content {
			padding-top: 60px !important;
			align-items: center;
			justify-content: center;
		}

		.reset-card {
			animation: fadeSlideUp 0.6s ease-out both;
		}

		@keyframes fadeSlideUp {
			from { opacity: 0; transform: translateY(30px); }
			to   { opacity: 1; transform: translateY(0); }
		}

		.reset-card .card-icon {
			text-align: center;
			margin-bottom: 10px;
		}

		.reset-card .card-icon i {
			font-size: 40px;
			color: var(--primary-color);
			opacity: 0.85;
		}

		.reset-card h2 { margin-bottom: 8px; }

		.reset-card .card-subtitle {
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

		.input-wrapper .toggle-password {
			position: absolute;
			right: 16px;
			top: 50%;
			transform: translateY(-50%);
			color: rgba(255,255,255,0.5);
			font-size: 14px;
			cursor: pointer;
			transition: color 0.3s;
			background: none;
			border: none;
			padding: 4px;
		}

		.input-wrapper .toggle-password:hover { color: var(--primary-color); }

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

		.password-strength {
			margin-top: 6px;
			font-size: 12px;
			color: rgba(255,255,255,0.5);
		}

		.strength-bar {
			height: 4px;
			border-radius: 2px;
			background: rgba(255,255,255,0.1);
			margin-top: 6px;
			overflow: hidden;
		}

		.strength-fill {
			height: 100%;
			border-radius: 2px;
			width: 0%;
			transition: width 0.3s ease, background 0.3s ease;
		}

		.reset-card .btn-primary {
			width: 100%;
			padding: 14px 30px;
			font-size: 15px;
			background: linear-gradient(135deg,rgba(216,195,165,0.5),rgba(216,195,165,0.25));
			border: 1px solid rgba(216,195,165,0.3);
			letter-spacing: 0.5px;
			transition: all 0.3s ease;
		}

		.reset-card .btn-primary:hover {
			background: linear-gradient(135deg,rgba(216,195,165,0.65),rgba(216,195,165,0.4));
			border-color: rgba(216,195,165,0.5);
			transform: translateY(-2px);
			box-shadow: 0 8px 25px rgba(0,0,0,0.3);
		}

		.reset-card .btn-primary:active { transform: translateY(0); }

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

		.reset-card .form-group input {
			border: 1px solid rgba(255,255,255,0.08);
			background: rgba(255,255,255,0.08);
			transition: all 0.3s ease;
		}

		.reset-card .form-group input:focus {
			background: rgba(255,255,255,0.12);
			border: 1px solid rgba(216,195,165,0.4);
			box-shadow: 0 0 0 3px rgba(216,195,165,0.08);
		}

		@media (max-width: 576px) {
			.reset-card { padding: 35px 25px !important; }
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

			<div class="glass-card reset-card">
				<div class="card-icon">
					<i class="fa-solid fa-lock-open"></i>
				</div>
				<h2>Reset Password</h2>
				<p class="card-subtitle">Choose a strong new password for your account</p>

				<?php if ($message): ?>
					<div class="form-message <?php echo $message_type; ?>">
						<i class="fa-solid <?php echo $message_type === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>"></i>
						<span><?php echo htmlspecialchars($message); ?></span>
					</div>
				<?php endif; ?>

				<?php if ($valid_token): ?>
				<form method="POST" id="resetForm" autocomplete="off">
					<input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">

					<div class="form-group">
						<label for="new_password">New Password</label>
						<div class="input-wrapper">
							<i class="fa-solid fa-lock field-icon"></i>
							<input id="new_password" name="new_password" type="password"
								placeholder="At least 8 characters" required minlength="8">
							<button type="button" class="toggle-password" data-target="new_password" aria-label="Toggle" tabindex="-1">
								<i class="fa-solid fa-eye"></i>
							</button>
						</div>
						<div class="password-strength">
							<div class="strength-bar"><div class="strength-fill" id="strengthFill"></div></div>
							<span id="strengthLabel"></span>
						</div>
					</div>

					<div class="form-group">
						<label for="confirm_password">Confirm Password</label>
						<div class="input-wrapper">
							<i class="fa-solid fa-lock field-icon"></i>
							<input id="confirm_password" name="confirm_password" type="password"
								placeholder="Repeat your new password" required>
							<button type="button" class="toggle-password" data-target="confirm_password" aria-label="Toggle" tabindex="-1">
								<i class="fa-solid fa-eye"></i>
							</button>
						</div>
					</div>

					<div class="form-actions">
						<button type="submit" class="btn-primary">
							<i class="fa-solid fa-floppy-disk"></i>&nbsp; Save New Password
						</button>
					</div>
				</form>

				<?php elseif ($message_type === 'error'): ?>
					<div class="form-footer" style="margin-top:0;">
						<a href="forgot_password.php">Request a new reset link</a>
					</div>
				<?php endif; ?>

				<?php if ($message_type === 'success'): ?>
					<div class="form-footer" style="margin-top:0;">
						<a href="index.php"><i class="fa-solid fa-arrow-right-to-bracket"></i> Go to Sign In</a>
					</div>
				<?php else: ?>
				<div class="form-footer">
					<a href="index.php">Back to Sign In</a>
				</div>
				<?php endif; ?>
			</div>
		</div>
	</div>

	<script>
		/* Toggle password visibility */
		document.querySelectorAll('.toggle-password').forEach(function(btn) {
			btn.addEventListener('click', function() {
				var targetId = this.getAttribute('data-target');
				var input = document.getElementById(targetId);
				var icon = this.querySelector('i');
				if (input.type === 'password') {
					input.type = 'text';
					icon.classList.replace('fa-eye', 'fa-eye-slash');
				} else {
					input.type = 'password';
					icon.classList.replace('fa-eye-slash', 'fa-eye');
				}
			});
		});

		/* Password strength meter */
		var pwInput = document.getElementById('new_password');
		if (pwInput) {
			pwInput.addEventListener('input', function() {
				var val = this.value;
				var score = 0;
				if (val.length >= 8)  score++;
				if (val.length >= 12) score++;
				if (/[A-Z]/.test(val)) score++;
				if (/[0-9]/.test(val)) score++;
				if (/[^A-Za-z0-9]/.test(val)) score++;

				var fill   = document.getElementById('strengthFill');
				var label  = document.getElementById('strengthLabel');
				var colors = ['#ff5555','#ff8c42','#f0c040','#72e0a0','#3ec97e'];
				var labels = ['Very weak','Weak','Fair','Strong','Very strong'];

				fill.style.width  = (score * 20) + '%';
				fill.style.background = colors[score - 1] || 'transparent';
				label.textContent = val.length > 0 ? labels[score - 1] || '' : '';
				label.style.color = colors[score - 1] || 'rgba(255,255,255,0.5)';
			});
		}
	</script>
</body>
</html>
