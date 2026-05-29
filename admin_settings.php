<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare('SELECT id, first_name, last_name, role, password FROM users WHERE id = ?');
$stmt->execute([$_SESSION['user_id']]);
$current_user = $stmt->fetch();

if (!$current_user) {
    session_unset();
    session_destroy();
    header('Location: index.php');
    exit;
}

$role = strtolower($current_user['role'] ?? 'customer');
if ($role !== 'admin') {
    header('Location: dashboard.php');
    exit;
}

$_SESSION['name'] = trim(($current_user['first_name'] ?? '') . ' ' . ($current_user['last_name'] ?? ''));
$_SESSION['role'] = 'admin';

$success_message = '';
$error_message = '';

// AJAX JSON handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['ajax'])) {
    header('Content-Type: application/json');
    $resp = ['success' => false, 'message' => 'Unknown error.'];
    $current_password = (string)($_POST['current_password'] ?? '');
    $new_password     = (string)($_POST['new_password'] ?? '');
    $confirm_password = (string)($_POST['confirm_password'] ?? '');
    if ($new_password !== $confirm_password) {
        $resp['message'] = 'New passwords do not match.';
    } elseif (strlen($new_password) < 6) {
        $resp['message'] = 'New password must be at least 6 characters.';
    } elseif (!password_verify($current_password, $current_user['password'] ?? '')) {
        $resp['message'] = 'Current password is incorrect.';
    } else {
        $hashed = password_hash($new_password, PASSWORD_DEFAULT);
        $update = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
        if ($update->execute([$hashed, $current_user['id']])) {
            $resp = ['success' => true, 'message' => 'Password updated successfully.'];
        } else {
            $resp['message'] = 'Unable to update password. Please try again.';
        }
    }
    echo json_encode($resp);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_password') {
    $current_password = (string)($_POST['current_password'] ?? '');
    $new_password = (string)($_POST['new_password'] ?? '');
    $confirm_password = (string)($_POST['confirm_password'] ?? '');

    if ($new_password !== $confirm_password) {
        $error_message = 'New passwords do not match.';
    } elseif (strlen($new_password) < 6) {
        $error_message = 'New password must be at least 6 characters.';
    } elseif (!password_verify($current_password, $current_user['password'] ?? '')) {
        $error_message = 'Current password is incorrect.';
    } else {
        $hashed = password_hash($new_password, PASSWORD_DEFAULT);
        $update = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
        if ($update->execute([$hashed, $current_user['id']])) {
            $success_message = 'Password updated successfully.';
        } else {
            $error_message = 'Unable to update password. Please try again.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_default_business_hours') {
    $start_time = $_POST['business_hours_start'] ?? '';
    $end_time = $_POST['business_hours_end'] ?? '';
    
    if (preg_match('/^\d{2}:\d{2}$/', $start_time) && preg_match('/^\d{2}:\d{2}$/', $end_time)) {
        $stmt = $pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = ?");
        $stmt->execute([$start_time, 'business_hours_start']);
        $stmt->execute([$end_time, 'business_hours_end']);
        $success_message = 'Default business hours updated successfully.';
    } else {
        $error_message = 'Invalid time format. Please use HH:MM format.';
    }
}

// Fetch all settings
$settings_raw = $pdo->query("SELECT setting_key, setting_value FROM settings")->fetchAll();
$settings = [];
foreach ($settings_raw as $s) {
    $settings[$s['setting_key']] = $s['setting_value'];
}
$business_hours_start = $settings['business_hours_start'] ?? '10:00';
$business_hours_end = $settings['business_hours_end'] ?? '22:00';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Settings - LUMIÈRE STUDIO</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo filemtime('assets/css/style.css'); ?>">
    <link rel="stylesheet" href="assets/css/dashboard.css?v=5">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .settings-wrap {
            max-width: 1100px;
            margin: 0 auto;
            padding: 40px 4% 80px;
        }

        .settings-card {
            background: rgba(255, 255, 255, 0.55);
            border: 1px solid rgba(85, 78, 73, 0.12);
            border-radius: 18px;
            padding: 26px;
            box-shadow: 0 10px 24px rgba(85, 78, 73, 0.08);
        }

        .settings-head h2 {
            margin: 0;
            color: #4f4641;
            font-size: 22px;
        }

        .settings-head p {
            margin-top: 8px;
            color: #776b64;
            font-size: 13px;
        }

        .settings-form {
            margin-top: 18px;
            display: grid;
            gap: 14px;
            max-width: 520px;
        }

        .settings-form label {
            display: block;
            font-weight: 600;
            font-size: 13px;
            color: #5c524c;
            margin-bottom: 6px;
        }

        .settings-form input {
            width: 100%;
            padding: 12px 14px;
            border-radius: 12px;
            border: 1px solid rgba(85, 78, 73, 0.18);
            background: rgba(255, 255, 255, 0.85);
            color: #4f4641;
            outline: none;
        }

        .settings-actions {
            display: flex;
            gap: 10px;
            margin-top: 10px;
        }

        .settings-btn {
            border: none;
            border-radius: 999px;
            padding: 10px 14px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: transform 0.2s ease, opacity 0.2s ease;
        }

        .settings-btn:hover {
            transform: translateY(-1px);
            opacity: 0.95;
        }

        .settings-btn.primary {
            background: #736b66;
            color: #fff;
        }

        .settings-btn.secondary {
            background: rgba(255, 255, 255, 0.75);
            color: #554e49;
            border: 1px solid rgba(85, 78, 73, 0.18);
        }

        .settings-note {
            margin-top: 12px;
            color: #776b64;
            font-size: 12px;
        }

        @media (max-width: 700px) {
            .settings-card { padding: 20px; }
            .settings-form { max-width: 100%; }
        }
    </style>
</head>
<body class="admin-page" style="background-color: #d1cbc7;">
    <div class="dash-hero admin-hero" style="height: 250px;">
        <header>
            <div class="logo">
                <img src="assets/images/logo.png" alt="Lumiere Studio">
            </div>
            <nav>
                <ul class="nav-links">
                    <li><a href="admin_dashboard.php"><i class="fa-solid fa-chart-line"></i> Dashboard</a></li>
                    <li><a href="admin_services.php"><i class="fa-solid fa-scissors"></i> Service Editor</a></li>
                    <li><a href="admin_dashboard.php#all-appointments"><i class="fa-solid fa-calendar-check"></i> All Appointments</a></li>
                    <li><a href="admin_dashboard.php#registered-users"><i class="fa-solid fa-users"></i> Registered Users</a></li>
                    <li><a href="admin_dashboard.php#calendarPanel"><i class="fa-solid fa-calendar-days"></i> Appointment Calendar</a></li>
                    <li><a href="admin_settings.php"><i class="fa-solid fa-gear"></i> Settings</a></li>
                    <li><a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Log Out</a></li>
                </ul>
            </nav>
        </header>

        <div class="dash-hero-content" style="padding-top: 100px;">
            <div class="hero-text">
                <h1 style="font-size: 36px;">Admin <span class="script-font" style="font-size: 48px;">settings</span></h1>
            </div>
        </div>
    </div>

    <div class="settings-wrap">
        <?php if (!empty($success_message)): ?>
            <div style="background: rgba(139, 168, 147, 0.15); border-left: 4px solid #8ba893; color: #405c48; padding: 12px 18px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; font-size: 14px; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-circle-check"></i> <?php echo htmlspecialchars($success_message); ?>
            </div>
        <?php endif; ?>
        <?php if (!empty($error_message)): ?>
            <div style="background: rgba(198, 81, 76, 0.12); border-left: 4px solid #c6514c; color: #a6423f; padding: 12px 18px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; font-size: 14px; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-circle-exclamation"></i> <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>

        <div class="settings-card">
            <div class="settings-head">
                <h2>Change Password</h2>
                <p>Admins can only update their password here.</p>
            </div>

            <form class="settings-form" method="POST" action="admin_settings.php" autocomplete="off">
                <input type="hidden" name="action" value="change_password">

                <div>
                    <label for="current_password">Current Password</label>
                    <input id="current_password" name="current_password" type="password" required autocomplete="current-password">
                </div>

                <div>
                    <label for="new_password">New Password</label>
                    <input id="new_password" name="new_password" type="password" required minlength="6" autocomplete="new-password">
                </div>

                <div>
                    <label for="confirm_password">Confirm New Password</label>
                    <input id="confirm_password" name="confirm_password" type="password" required minlength="6" autocomplete="new-password">
                </div>

                <div class="settings-actions">
                    <button class="settings-btn primary" type="submit">Update Password</button>
                    <button class="settings-btn secondary" type="reset">Reset</button>
                </div>

                <div class="settings-note">Tip: Use at least 6 characters.</div>
            </form>
        </div>

        <div class="settings-card" style="margin-top: 24px;">
            <div class="settings-head">
                <h2>Default Business Hours</h2>
                <p>Configure the default opening and closing hours for the standard timeline schedule.</p>
            </div>

            <form class="settings-form" method="POST" action="admin_settings.php" autocomplete="off" style="max-width: 100%;">
                <input type="hidden" name="action" value="update_default_business_hours">

                <div style="display: flex; gap: 20px; flex-wrap: wrap; margin-bottom: 20px;">
                    <div style="flex: 1; min-width: 200px;">
                        <label for="business_hours_start">Default Opening Time</label>
                        <input id="business_hours_start" name="business_hours_start" type="time" value="<?php echo htmlspecialchars($business_hours_start); ?>" required style="width: 100%; padding: 10px; border-radius: 8px; border: 1px solid rgba(85,78,73,0.18); font-family: inherit;">
                    </div>

                    <div style="flex: 1; min-width: 200px;">
                        <label for="business_hours_end">Default Closing Time</label>
                        <input id="business_hours_end" name="business_hours_end" type="time" value="<?php echo htmlspecialchars($business_hours_end); ?>" required style="width: 100%; padding: 10px; border-radius: 8px; border: 1px solid rgba(85,78,73,0.18); font-family: inherit;">
                    </div>
                </div>

                <div class="settings-actions">
                    <button class="settings-btn primary" type="submit" style="background: #554e49; color: #efe0c8; font-weight: 700; border-radius: 20px; border: none; padding: 10px 24px; cursor: pointer; transition: all 0.2s ease;">Save Schedule Settings</button>
                </div>
            </form>
        </div>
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

    <script>
        (function () {
            var nav = document.getElementById('adminNav');
            if (!nav) return;
            nav.querySelectorAll('a').forEach(function (link) {
                link.addEventListener('click', function () {
                    nav.removeAttribute('open');
                });
            });
        })();
    </script>
    <script src="assets/js/script.js"></script>
    <script src="assets/js/toast.js"></script>
    <script>
        (function () {
            var form = document.querySelector('.settings-form');
            if (!form) return;
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var data = new FormData(form);
                data.set('ajax', '1');
                fetch('admin_settings.php', { method: 'POST', body: data })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        showToast(res.message, res.success ? 'success' : 'error');
                        if (res.success) form.reset();
                    })
                    .catch(function () { showToast('Network error. Please try again.', 'error'); });
            });
        })();
    </script>
</body>
</html>
