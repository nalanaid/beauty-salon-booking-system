<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

// Admins should not use the customer account/profile page.
if (($_SESSION['role'] ?? '') === 'admin') {
    header('Location: admin_settings.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$success_msg = "";
$error_msg = "";

// AJAX JSON handler – return early before any HTML output
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['ajax'])) {
    header('Content-Type: application/json');
    $resp = ['success' => false, 'message' => 'Unknown error.'];

    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name  = trim($_POST['last_name'] ?? '');
        $phone      = trim($_POST['phone'] ?? '');
        $bio        = trim($_POST['bio'] ?? '');
        $stmt = $pdo->prepare("UPDATE users SET first_name=?, last_name=?, phone=?, bio=? WHERE id=?");
        if ($stmt->execute([$first_name, $last_name, $phone, $bio, $user_id])) {
            $_SESSION['name'] = $first_name . ' ' . $last_name;
            $resp = ['success' => true, 'message' => 'Profile updated successfully!', 'name' => htmlspecialchars($first_name . ' ' . $last_name)];
        } else {
            $resp['message'] = 'Something went wrong. Please try again.';
        }
    } elseif ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        $stmt = $pdo->prepare("SELECT password FROM users WHERE id=?");
        $stmt->execute([$user_id]);
        $u = $stmt->fetch();
        if (!password_verify($current, $u['password'])) {
            $resp['message'] = 'Current password is incorrect.';
        } elseif ($new !== $confirm) {
            $resp['message'] = 'New passwords do not match.';
        } elseif (strlen($new) < 6) {
            $resp['message'] = 'Password must be at least 6 characters.';
        } else {
            $pdo->prepare("UPDATE users SET password=? WHERE id=?")->execute([password_hash($new, PASSWORD_DEFAULT), $user_id]);
            $resp = ['success' => true, 'message' => 'Password changed successfully!'];
        }
    } elseif ($action === 'cancel_appointment') {
        $appt_id = (int)($_POST['appointment_id'] ?? 0);
        $stmt = $pdo->prepare("UPDATE appointments SET status='Cancelled' WHERE id=? AND user_id=? AND status != 'Cancelled'");
        if ($stmt->execute([$appt_id, $user_id]) && $stmt->rowCount() > 0) {
            $resp = ['success' => true, 'message' => 'Appointment cancelled successfully.'];
        } else {
            $resp['message'] = 'Could not cancel this appointment. It may have already been cancelled.';
        }
    } elseif ($action === 'reschedule_appointment') {
        $appt_id  = (int)($_POST['appointment_id'] ?? 0);
        $new_date = $_POST['new_date'] ?? '';
        $new_time = $_POST['new_time'] ?? '';
        if ($appt_id && $new_date && $new_time) {
            $stmt = $pdo->prepare("UPDATE appointments SET appointment_date=?, appointment_time=? WHERE id=? AND user_id=? AND status != 'Cancelled'");
            if ($stmt->execute([$new_date, $new_time, $appt_id, $user_id]) && $stmt->rowCount() > 0) {
                $label = date('F j, Y', strtotime($new_date)) . ' at ' . date('g:i A', strtotime($new_time));
                $resp  = ['success' => true, 'message' => 'Appointment rescheduled to ' . $label . '.'];
            } else {
                $resp['message'] = 'Could not reschedule. The appointment may have been cancelled.';
            }
        } else {
            $resp['message'] = 'Please select both a new date and a time.';
        }
    }

    echo json_encode($resp);
    exit;
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    $first_name = trim($_POST['first_name']);
    $last_name  = trim($_POST['last_name']);
    $phone      = trim($_POST['phone']);
    $bio        = trim($_POST['bio']);

    $stmt = $pdo->prepare("UPDATE users SET first_name=?, last_name=?, phone=?, bio=? WHERE id=?");
    if ($stmt->execute([$first_name, $last_name, $phone, $bio, $user_id])) {
        $_SESSION['name'] = $first_name . ' ' . $last_name;
        $success_msg = "Profile updated successfully!";
    } else {
        $error_msg = "Something went wrong. Please try again.";
    }
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'change_password') {
    $current  = $_POST['current_password'];
    $new      = $_POST['new_password'];
    $confirm  = $_POST['confirm_password'];

    $stmt = $pdo->prepare("SELECT password FROM users WHERE id=?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();

    if (!password_verify($current, $user['password'])) {
        $error_msg = "Current password is incorrect.";
    } elseif ($new !== $confirm) {
        $error_msg = "New passwords do not match.";
    } elseif (strlen($new) < 6) {
        $error_msg = "Password must be at least 6 characters.";
    } else {
        $hashed = password_hash($new, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET password=? WHERE id=?");
        $stmt->execute([$hashed, $user_id]);
        $success_msg = "Password changed successfully!";
    }
}

// Handle appointment cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cancel_appointment') {
    $appt_id = (int)$_POST['appointment_id'];
    // Only allow cancelling own pending appointments
    $stmt = $pdo->prepare("UPDATE appointments SET status='Cancelled' WHERE id=? AND user_id=? AND status='Pending'");
    if ($stmt->execute([$appt_id, $user_id]) && $stmt->rowCount() > 0) {
        $success_msg = "Appointment cancelled successfully.";
    } else {
        $error_msg = "Could not cancel this appointment. It may have already been processed.";
    }
}

// Handle appointment reschedule
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reschedule_appointment') {
    $appt_id   = (int)$_POST['appointment_id'];
    $new_date  = $_POST['new_date'];
    $new_time  = $_POST['new_time'];
    if ($appt_id && $new_date && $new_time) {
        $stmt = $pdo->prepare("UPDATE appointments SET appointment_date=?, appointment_time=? WHERE id=? AND user_id=? AND status='Pending'");
        if ($stmt->execute([$new_date, $new_time, $appt_id, $user_id]) && $stmt->rowCount() > 0) {
            $success_msg = "Appointment rescheduled to " . date('F j, Y', strtotime($new_date)) . " at " . date('g:i A', strtotime($new_time)) . ".";
        } else {
            $error_msg = "Could not reschedule. The appointment may have already been processed.";
        }
    } else {
        $error_msg = "Please select both a new date and a time.";
    }
}

// Fetch current user data
$stmt = $pdo->prepare("SELECT * FROM users WHERE id=?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// Fetch all user appointments
$stmt = $pdo->prepare("
    SELECT a.id, a.appointment_date, a.appointment_time, a.status,
           si.name as service_name, si.price,
           s.name as category
    FROM appointments a
    JOIN service_items si ON a.service_item_id = si.id
    JOIN sub_services ss ON si.sub_service_id = ss.id
    JOIN services s ON ss.service_id = s.id
    WHERE a.user_id = ?
    ORDER BY a.appointment_date DESC
");
$stmt->execute([$user_id]);
$appointments = $stmt->fetchAll();

$initials = strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1));
$member_since = date('F Y', strtotime($user['created_at']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - LUMIÈRE STUDIO</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo filemtime('assets/css/style.css'); ?>">
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background-color: #d1cbc7; }

        .profile-hero {
            position: relative;
            height: 200px;
            background: url('assets/images/banner%20image.png') center/cover no-repeat;
            background-attachment: fixed;
        }
        .profile-hero::before {
            content: '';
            position: absolute;
            inset: 0;
            background: rgba(0,0,0,0.3);
        }

        .profile-container {
            max-width: 1100px;
            margin: 0 auto;
            padding: 40px 4% 80px;
        }

        /* Avatar card */
        .profile-card {
            background: #fff;
            border-radius: 16px;
            padding: 40px;
            display: flex;
            align-items: center;
            gap: 36px;
            margin-bottom: 36px;
            box-shadow: 0 4px 16px rgba(0,0,0,0.06);
            border: 1px solid rgba(0,0,0,0.07);
        }

        .avatar-circle {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: #554e49;
            color: #fff;
            font-family: var(--font-heading);
            font-size: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            letter-spacing: 2px;
        }

        .profile-name-block h1 {
            font-family: var(--font-heading);
            font-size: 28px;
            color: #3e3530;
            font-weight: 600;
            margin-bottom: 6px;
        }

        .profile-name-block p {
            font-size: 14px;
            color: #8a7a70;
        }

        .profile-meta {
            display: flex;
            gap: 28px;
            margin-top: 14px;
            flex-wrap: wrap;
        }

        .profile-meta span {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: #6a6460;
        }

        .profile-meta i { color: #9c8b7e; font-size: 14px; }

        .profile-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 28px;
        }

        .profile-section {
            background: #fff;
            border-radius: 16px;
            padding: 32px;
            box-shadow: 0 4px 16px rgba(0,0,0,0.05);
            border: 1px solid rgba(0,0,0,0.07);
        }

        .profile-section h3 {
            font-family: var(--font-heading);
            font-size: 20px;
            color: #3e3530;
            font-weight: 600;
            margin-bottom: 24px;
            padding-bottom: 14px;
            border-bottom: 1px solid #eeebe8;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .profile-section h3 i {
            font-size: 16px;
            color: #9c8b7e;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: #9c8b7e;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin-bottom: 8px;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 12px 16px;
            border-radius: 10px;
            border: 1px solid rgba(0,0,0,0.1);
            font-family: var(--font-body);
            font-size: 14px;
            color: #3e3530;
            background: #faf9f8;
            outline: none;
            transition: border-color 0.3s;
            resize: none;
            box-sizing: border-box;
        }

        .form-group input:focus,
        .form-group textarea:focus {
            border-color: #9c8b7e;
            background: #fff;
        }

        .form-group input::placeholder,
        .form-group textarea::placeholder {
            color: #c0b8b2;
        }

        .save-btn {
            padding: 12px 30px;
            background: #554e49;
            color: #fff;
            border: none;
            border-radius: 30px;
            font-family: var(--font-body);
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: background 0.3s, transform 0.2s;
            margin-top: 8px;
        }

        .save-btn:hover {
            background: #3e3530;
            transform: translateY(-1px);
        }

        /* Appointments table */
        .appt-table {
            width: 100%;
            border-collapse: collapse;
        }

        .appt-table th {
            text-align: left;
            font-size: 11px;
            font-weight: 600;
            color: #9c8b7e;
            letter-spacing: 1px;
            text-transform: uppercase;
            padding-bottom: 12px;
            border-bottom: 1px solid #eeebe8;
        }

        .appt-table td {
            font-size: 13px;
            color: #5a5450;
            padding: 14px 0;
            border-bottom: 1px solid #f5f3f1;
            vertical-align: middle;
        }

        .appt-table tr:last-child td { border-bottom: none; }

        .status-badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            background: #eeebe8;
            color: #6a6460;
        }

        .no-appt {
            text-align: center;
            color: #b0a8a2;
            font-size: 14px;
            padding: 24px 0;
        }

        .alert {
            padding: 14px 20px;
            border-radius: 10px;
            font-size: 14px;
            margin-bottom: 24px;
        }

        .alert-success { background: #edf5ee; color: #4a6b50; border: 1px solid #c6dec8; }
        .alert-error   { background: #f5eeed; color: #7a4040; border: 1px solid #ddc6c6; }

        .logout-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 22px;
            background: transparent;
            color: #9c8b7e;
            border: 1px solid #d0c8c2;
            border-radius: 30px;
            font-family: var(--font-body);
            font-size: 13px;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            margin-left: auto;
        }

        .logout-btn:hover {
            background: #554e49;
            color: #fff;
            border-color: #554e49;
        }

        /* Status badge variants */
        .status-badge.pending   { background: #f0ebe7; color: #7a6050; }
        .status-badge.cancelled { background: #f5f0ef; color: #a07060; text-decoration: line-through; }
        .status-badge.confirmed,
        .status-badge.accepted { background: #edf5ee; color: #4a6b50; }
        .status-badge.denied { background: #f5eeed; color: #7a4040; }
        .status-badge.completed { background: #eeebe8; color: #6a6460; }

        /* Cancel button in table */
        .btn-cancel-appt {
            background: none;
            border: 1px solid #d0c8c2;
            color: #9c8b7e;
            font-size: 12px;
            padding: 5px 14px;
            border-radius: 20px;
            cursor: pointer;
            font-family: var(--font-body);
            transition: all 0.2s;
            white-space: nowrap;
        }
        .btn-cancel-appt:hover {
            background: #554e49;
            color: #fff;
            border-color: #554e49;
        }

        .btn-reschedule-appt {
            background: none;
            border: 1px solid #d0c8c2;
            color: #9c8b7e;
            font-size: 12px;
            padding: 5px 14px;
            border-radius: 20px;
            cursor: pointer;
            font-family: var(--font-body);
            transition: all 0.2s;
            white-space: nowrap;
            margin-right: 6px;
        }
        .btn-reschedule-appt:hover {
            background: #9c8b7e;
            color: #fff;
            border-color: #9c8b7e;
        }

        /* Full-width appointments section */
        .appt-section {
            background: #fff;
            border-radius: 16px;
            padding: 32px;
            box-shadow: 0 4px 16px rgba(0,0,0,0.05);
            border: 1px solid rgba(0,0,0,0.07);
            margin-top: 28px;
        }

        .appt-section h3 {
            font-family: var(--font-heading);
            font-size: 20px;
            color: #3e3530;
            font-weight: 600;
            margin-bottom: 24px;
            padding-bottom: 14px;
            border-bottom: 1px solid #eeebe8;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .appt-section h3 i { font-size: 16px; color: #9c8b7e; }

        /* Cancellation modal */
        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.45);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        .modal-overlay.active { display: flex; }

        .modal-box {
            background: #fff;
            border-radius: 16px;
            padding: 40px;
            max-width: 420px;
            width: 90%;
            text-align: center;
            box-shadow: 0 20px 60px rgba(0,0,0,0.2);
        }

        .modal-box .modal-icon {
            font-size: 40px;
            color: #9c8b7e;
            margin-bottom: 16px;
        }

        .modal-box h4 {
            font-family: var(--font-heading);
            font-size: 22px;
            color: #3e3530;
            margin-bottom: 10px;
        }

        .modal-box p {
            font-size: 14px;
            color: #8a7a70;
            margin-bottom: 28px;
            line-height: 1.7;
        }

        .modal-actions {
            display: flex;
            gap: 14px;
            justify-content: center;
        }

        .modal-keep {
            padding: 12px 28px;
            background: #eeebe8;
            color: #554e49;
            border: none;
            border-radius: 30px;
            font-family: var(--font-body);
            font-size: 14px;
            cursor: pointer;
            transition: background 0.2s;
        }
        .modal-keep:hover { background: #dedad6; }

        .modal-confirm {
            padding: 12px 28px;
            background: #554e49;
            color: #fff;
            border: none;
            border-radius: 30px;
            font-family: var(--font-body);
            font-size: 14px;
            cursor: pointer;
            transition: background 0.2s;
        }
        .modal-confirm:hover { background: #3e3530; }

        @media (max-width: 900px) {
            .profile-grid { grid-template-columns: 1fr; }
            .form-row { grid-template-columns: 1fr; }
            .profile-card { flex-direction: column; text-align: center; }
            .profile-meta { justify-content: center; }
        }
    </style>
</head>
<body>

    <div class="profile-hero">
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
                    <li><a href="dashboard.php#services-section">Services</a></li>
                    <li><a href="dashboard.php#faq-contact-section">Contact Us</a></li>
                    <li><a href="profile.php" style="color: var(--primary-color);">Account</a></li>
                </ul>
            </nav>
        </header>
    </div>

    <div class="profile-container">


        <!-- Profile Header Card -->
        <div class="profile-card">
            <div class="avatar-circle"><?php echo htmlspecialchars($initials); ?></div>
            <div class="profile-name-block">
                <h1><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></h1>
                <p>Member since <?php echo $member_since; ?></p>
                <div class="profile-meta">
                    <span><i class="fa-solid fa-envelope"></i> <?php echo htmlspecialchars($user['email']); ?></span>
                    <?php if ($user['phone']): ?>
                        <span><i class="fa-solid fa-phone"></i> <?php echo htmlspecialchars($user['phone']); ?></span>
                    <?php endif; ?>
                    <?php if ($user['bio']): ?>
                        <span><i class="fa-solid fa-quote-left"></i> <?php echo htmlspecialchars($user['bio']); ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <a href="logout.php" class="logout-btn"><i class="fa-solid fa-right-from-bracket"></i> Log Out</a>
        </div>

        <div class="profile-grid">

            <!-- Edit Profile -->
            <div class="profile-section">
                <h3><i class="fa-solid fa-user-pen"></i> Edit Profile</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="update_profile">
                    <div class="form-row">
                        <div class="form-group">
                            <label>First Name</label>
                            <input type="text" name="first_name" value="<?php echo htmlspecialchars($user['first_name']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Last Name</label>
                            <input type="text" name="last_name" value="<?php echo htmlspecialchars($user['last_name']); ?>" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Email Address</label>
                        <input type="email" value="<?php echo htmlspecialchars($user['email']); ?>" disabled style="opacity: 0.6; cursor: not-allowed;">
                    </div>
                    <div class="form-group">
                        <label>Phone Number</label>
                        <input type="text" name="phone" placeholder="+63 912 345 6789" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label>Short Bio</label>
                        <textarea name="bio" rows="3" placeholder="Tell us a little about yourself..."><?php echo htmlspecialchars($user['bio'] ?? ''); ?></textarea>
                    </div>
                    <button type="submit" class="save-btn"><i class="fa-solid fa-floppy-disk"></i> &nbsp;Save Changes</button>
                </form>
            </div>

            <!-- Change Password -->
            <div class="profile-section">
                <h3><i class="fa-solid fa-lock"></i> Change Password</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="change_password">
                    <div class="form-group">
                        <label>Current Password</label>
                        <input type="password" name="current_password" placeholder="Enter current password" required>
                    </div>
                    <div class="form-group">
                        <label>New Password</label>
                        <input type="password" name="new_password" placeholder="At least 6 characters" required>
                    </div>
                    <div class="form-group">
                        <label>Confirm New Password</label>
                        <input type="password" name="confirm_password" placeholder="Repeat new password" required>
                    </div>
                    <button type="submit" class="save-btn"><i class="fa-solid fa-key"></i> &nbsp;Update Password</button>
                </form>


            </div>

        </div>

        <!-- Cancellation Modal -->
        <div class="modal-overlay" id="cancelModal">
            <div class="modal-box">
                <div class="modal-icon"><i class="fa-regular fa-calendar-xmark"></i></div>
                <h4>Cancel Appointment?</h4>
                <p>Are you sure you want to cancel this appointment?<br>This action cannot be undone.</p>
                <div class="modal-actions">
                    <button class="modal-keep" onclick="closeModal()">Keep It</button>
                    <form method="POST" id="cancelForm">
                        <input type="hidden" name="action" value="cancel_appointment">
                        <input type="hidden" name="appointment_id" id="modal_appt_id" value="">
                        <button type="submit" class="modal-confirm">Yes, Cancel</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Reschedule Modal -->
        <div class="modal-overlay" id="rescheduleModal">
            <div class="modal-box" style="max-width: 560px;">
                <div class="modal-icon"><i class="fa-regular fa-calendar-days"></i></div>
                <h4>Reschedule Appointment</h4>
                <p>Pick a new date and time for your appointment.</p>
                <form method="POST" id="rescheduleForm">
                    <input type="hidden" name="action" value="reschedule_appointment">
                    <input type="hidden" name="appointment_id" id="reschedule_appt_id" value="">
                    <input type="hidden" name="new_date" id="reschedule_date_val" value="">

                    <!-- Mini Calendar -->
                    <div style="background:#faf9f8; border-radius:12px; padding:20px; margin-bottom:16px; border:1px solid #eeebe8;">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px; font-weight:600; color:#3e3530;">
                            <span id="reschedule-month-year"></span>
                            <div>
                                <button type="button" onclick="changeRescheduleMonth(-1)" style="background:none;border:none;cursor:pointer;color:#9c8b7e;font-size:16px; padding:0 8px;">&#8249;</button>
                                <button type="button" onclick="changeRescheduleMonth(1)"  style="background:none;border:none;cursor:pointer;color:#9c8b7e;font-size:16px; padding:0 8px;">&#8250;</button>
                            </div>
                        </div>
                        <div style="display:grid; grid-template-columns:repeat(7,1fr); text-align:center; gap:6px; color:#bbb; font-size:12px; margin-bottom:8px;">
                            <div>S</div><div>M</div><div>T</div><div>W</div><div>T</div><div>F</div><div>S</div>
                        </div>
                        <div id="reschedule-cal-days" style="display:grid; grid-template-columns:repeat(7,1fr); text-align:center; gap:6px;"></div>
                    </div>

                    <!-- Time picker -->
                    <div style="text-align:left; margin-bottom:20px;">
                        <label style="font-size:12px; font-weight:600; color:#9c8b7e; letter-spacing:1px; text-transform:uppercase; display:block; margin-bottom:8px;">Select Time</label>
                        <input type="time" name="new_time" required style="width:100%; padding:12px 16px; border-radius:10px; border:1px solid rgba(0,0,0,0.1); font-family:inherit; font-size:14px; color:#3e3530; background:#faf9f8; outline:none; box-sizing:border-box;">
                    </div>

                    <div class="modal-actions">
                        <button type="button" class="modal-keep" onclick="closeRescheduleModal()">Go Back</button>
                        <button type="submit" class="modal-confirm"><i class="fa-solid fa-check"></i> &nbsp;Confirm Reschedule</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- All Appointments -->
        <div class="appt-section">
            <h3><i class="fa-solid fa-calendar-days"></i> My Appointments</h3>
            <?php if (empty($appointments)): ?>
                <p class="no-appt"><i class="fa-regular fa-calendar-xmark"></i><br>You have no appointments yet.<br>Browse our services to book your first one!</p>
            <?php else: ?>
                <table class="appt-table">
                    <thead>
                        <tr>
                            <th>Service</th>
                            <th>Category</th>
                            <th>Date &amp; Time</th>
                            <th>Price</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($appointments as $appt): ?>
                            <?php $statusClass = strtolower($appt['status']); ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($appt['service_name']); ?></strong></td>
                                <td style="color:#9c8b7e; font-size:12px;"><?php echo htmlspecialchars($appt['category']); ?></td>
                                <td>
                                    <?php echo date('M j, Y', strtotime($appt['appointment_date'])); ?><br>
                                    <span style="font-size:11px; color:#9c8b7e;"><?php echo date('g:i A', strtotime($appt['appointment_time'])); ?></span>
                                </td>
                                <td style="font-weight:500;">&#8369;<?php echo number_format($appt['price'], 0); ?></td>
                                <td><span class="status-badge <?php echo $statusClass; ?>"><?php echo htmlspecialchars($appt['status']); ?></span></td>
                                <td>
                                    <?php if ($appt['status'] === 'Pending'): ?>
                                        <button class="btn-reschedule-appt" onclick="openRescheduleModal(<?php echo $appt['id']; ?>)">
                                            <i class="fa-solid fa-calendar-pen"></i> Reschedule
                                        </button>
                                        <button class="btn-cancel-appt" onclick="openModal(<?php echo $appt['id']; ?>)">
                                            <i class="fa-solid fa-xmark"></i> Cancel
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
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

    <script src="assets/js/script.js"></script>
    <script src="assets/js/toast.js"></script>
    <script>
        /* ---- Generic AJAX form helper ---- */
        function ajaxForm(form, onSuccess) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var data = new FormData(form);
                data.set('ajax', '1');
                fetch('profile.php', { method: 'POST', body: data })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        showToast(res.message, res.success ? 'success' : 'error');
                        if (res.success && typeof onSuccess === 'function') onSuccess(res);
                    })
                    .catch(function () { showToast('Network error. Please try again.', 'error'); });
            });
        }

        /* ---- Edit Profile ---- */
        ajaxForm(document.querySelector('form input[value="update_profile"]').closest('form'), function (res) {
            if (res.name) {
                document.querySelector('.profile-name-block h1').textContent = res.name;
            }
        });

        /* ---- Change Password ---- */
        ajaxForm(document.querySelector('form input[value="change_password"]').closest('form'), function () {
            document.querySelector('form input[value="change_password"]').closest('form').reset();
        });

        /* ---- Cancel Modal ---- */
        function openModal(apptId) {
            document.getElementById('modal_appt_id').value = apptId;
            document.getElementById('cancelModal').classList.add('active');
        }
        function closeModal() {
            document.getElementById('cancelModal').classList.remove('active');
        }
        document.getElementById('cancelModal').addEventListener('click', function(e) {
            if (e.target === this) closeModal();
        });

        /* Cancel form – AJAX */
        document.getElementById('cancelForm').addEventListener('submit', function (e) {
            e.preventDefault();
            var apptId = document.getElementById('modal_appt_id').value;
            var data = new FormData();
            data.set('ajax', '1');
            data.set('action', 'cancel_appointment');
            data.set('appointment_id', apptId);
            closeModal();
            fetch('profile.php', { method: 'POST', body: data })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    showToast(res.message, res.success ? 'success' : 'error');
                    if (res.success) {
                        var rows = document.querySelectorAll('tbody tr');
                        rows.forEach(function (row) {
                            var btn = row.querySelector('.btn-cancel-appt');
                            if (btn && btn.getAttribute('onclick') && btn.getAttribute('onclick').includes('(' + apptId + ')')) {
                                var badge = row.querySelector('.status-badge');
                                if (badge) { badge.textContent = 'Cancelled'; badge.className = 'status-badge cancelled'; }
                                row.querySelector('.btn-reschedule-appt') && row.querySelector('.btn-reschedule-appt').remove();
                                btn.remove();
                            }
                        });
                    }
                })
                .catch(function () { showToast('Network error. Please try again.', 'error'); });
        });

        /* ---- Reschedule Modal & Calendar ---- */
        let rescheduleCurrentDate = new Date();

        function openRescheduleModal(apptId) {
            document.getElementById('reschedule_appt_id').value = apptId;
            document.getElementById('reschedule_date_val').value = '';
            renderRescheduleCalendar();
            document.getElementById('rescheduleModal').classList.add('active');
        }
        function closeRescheduleModal() {
            document.getElementById('rescheduleModal').classList.remove('active');
        }
        document.getElementById('rescheduleModal').addEventListener('click', function(e) {
            if (e.target === this) closeRescheduleModal();
        });

        function renderRescheduleCalendar() {
            const grid = document.getElementById('reschedule-cal-days');
            const label = document.getElementById('reschedule-month-year');
            grid.innerHTML = '';

            const year  = rescheduleCurrentDate.getFullYear();
            const month = rescheduleCurrentDate.getMonth();
            const monthNames = ["January","February","March","April","May","June","July","August","September","October","November","December"];
            label.textContent = monthNames[month] + ' ' + year;

            const firstDay     = new Date(year, month, 1).getDay();
            const daysInMonth  = new Date(year, month + 1, 0).getDate();
            const today        = new Date(); today.setHours(0,0,0,0);

            for (let i = 0; i < firstDay; i++) grid.innerHTML += '<div></div>';

            for (let d = 1; d <= daysInMonth; d++) {
                const thisDay = new Date(year, month, d);
                const dateStr = year + '-' + String(month+1).padStart(2,'0') + '-' + String(d).padStart(2,'0');
                const isPast  = thisDay < today;
                const div = document.createElement('div');
                div.textContent = d;
                div.style.cssText = 'padding:8px 0; border-radius:20px; font-size:13px; cursor:' + (isPast ? 'not-allowed' : 'pointer') + '; color:' + (isPast ? '#ccc' : '#3e3530') + '; transition:background 0.2s;';
                if (!isPast) {
                    div.onclick = function() {
                        document.querySelectorAll('#reschedule-cal-days div').forEach(el => el.style.background = '');
                        div.style.background = '#736b66';
                        div.style.color = '#fff';
                        document.getElementById('reschedule_date_val').value = dateStr;
                    };
                    div.onmouseover = function() { if (document.getElementById('reschedule_date_val').value !== dateStr) div.style.background = '#f0ebe7'; };
                    div.onmouseout  = function() { if (document.getElementById('reschedule_date_val').value !== dateStr) div.style.background = ''; };
                }
                grid.appendChild(div);
            }
        }

        function changeRescheduleMonth(dir) {
            rescheduleCurrentDate.setMonth(rescheduleCurrentDate.getMonth() + dir);
            renderRescheduleCalendar();
        }

        /* Reschedule form – AJAX */
        document.getElementById('rescheduleForm').addEventListener('submit', function (e) {
            e.preventDefault();
            if (!document.getElementById('reschedule_date_val').value) {
                showToast('Please select a date before confirming.', 'error');
                return;
            }
            var apptId  = document.getElementById('reschedule_appt_id').value;
            var newDate = document.getElementById('reschedule_date_val').value;
            var newTime = document.querySelector('#rescheduleForm [name="new_time"]').value;
            var data = new FormData();
            data.set('ajax', '1');
            data.set('action', 'reschedule_appointment');
            data.set('appointment_id', apptId);
            data.set('new_date', newDate);
            data.set('new_time', newTime);
            closeRescheduleModal();
            fetch('profile.php', { method: 'POST', body: data })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    showToast(res.message, res.success ? 'success' : 'error');
                    if (res.success) {
                        var rows = document.querySelectorAll('tbody tr');
                        rows.forEach(function (row) {
                            var btn = row.querySelector('.btn-reschedule-appt');
                            if (btn && btn.getAttribute('onclick') && btn.getAttribute('onclick').includes('(' + apptId + ')')) {
                                var cells = row.querySelectorAll('td');
                                if (cells[2]) {
                                    var d = new Date(newDate + 'T00:00:00');
                                    var t = new Date('1970-01-01T' + newTime);
                                    var months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
                                    var dateStr = months[d.getMonth()] + ' ' + d.getDate() + ', ' + d.getFullYear();
                                    var hours = t.getHours(); var mins = t.getMinutes();
                                    var ampm = hours >= 12 ? 'PM' : 'AM'; hours = hours % 12 || 12;
                                    var timeStr = hours + ':' + String(mins).padStart(2,'0') + ' ' + ampm;
                                    cells[2].innerHTML = dateStr + '<br><span style="font-size:11px;color:#9c8b7e;">' + timeStr + '</span>';
                                }
                            }
                        });
                    }
                })
                .catch(function () { showToast('Network error. Please try again.', 'error'); });
        });
    </script>
</body>
</html>
