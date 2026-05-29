<?php
session_start();
require_once 'db.php';
require_once 'image_helper.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}
if (($_SESSION['role'] ?? 'customer') !== 'customer') {
    header("Location: admin_dashboard.php");
    exit;
}

$booking_message = "";

// Fetch reservation settings
$settings_raw = $pdo->query("SELECT setting_key, setting_value FROM settings")->fetchAll();
$settings = [];
foreach ($settings_raw as $s) {
    $settings[$s['setting_key']] = $s['setting_value'];
}
$reservation_fee = floatval($settings['reservation_fee'] ?? 100);
$bank_name = $settings['bank_name'] ?? 'BDO Unibank';
$bank_acc_name = $settings['bank_account_name'] ?? 'Lumière Studio Inc.';
$bank_acc_num = $settings['bank_account_number'] ?? '1234-5678-9012';

// ── Handle POST (form submission) ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['service_item_ids'])) {
    $item_ids = array_values(array_filter(array_map('intval', (array)$_POST['service_item_ids'])));
    
    // Support either multiple dates/times per item ID or a single global date/time
    $dates = $_POST['appointment_dates'] ?? [];
    $times = $_POST['appointment_times'] ?? [];
    $global_date = $_POST['appointment_date'] ?? '';
    $global_time = $_POST['appointment_time'] ?? '';
    $global_end  = !empty($_POST['appointment_time_end']) ? $_POST['appointment_time_end'] : null;
    $user_id  = $_SESSION['user_id'];
    
    $ref_num = isset($_POST['reference_number']) ? trim($_POST['reference_number']) : null;
    $pay_method = isset($_POST['payment_method_selected']) ? trim($_POST['payment_method_selected']) : null;

    if (empty($item_ids)) {
        $booking_message = "<div class='alert alert-error'>Please select at least one service.</div>";
    } else {
        // Enforce backend validation: verify all items have schedules and no same time-slots are duplicated
        $submitted_slots = [];
        $has_error = false;
        foreach ($item_ids as $item_id) {
            $item_date = $dates[$item_id] ?? $global_date;
            $item_time = $times[$item_id] ?? $global_time;
            if (empty($item_date) || empty($item_time)) {
                $booking_message = "<div class='alert alert-error'>Please select a schedule for all services.</div>";
                $has_error = true;
                break;
            }
            $slot_key = $item_date . '@' . $item_time;
            if (in_array($slot_key, $submitted_slots)) {
                $booking_message = "<div class='alert alert-error'>Conflict: Two services cannot be booked in the exact same time slot.</div>";
                $has_error = true;
                break;
            }
            $submitted_slots[] = $slot_key;
        }

        if (!$has_error) {
            // Fetch durations of items to calculate accurate end_times
            $placeholders = implode(',', array_fill(0, count($item_ids), '?'));
            $item_details_stmt = $pdo->prepare("SELECT id, duration_minutes FROM service_items WHERE id IN ($placeholders)");
            $item_details_stmt->execute($item_ids);
            $item_details = $item_details_stmt->fetchAll();
            $durations = [];
            foreach ($item_details as $detail) {
                $durations[$detail['id']] = (int)$detail['duration_minutes'];
            }

            $stmt = $pdo->prepare("INSERT INTO appointments (user_id, service_item_id, appointment_date, appointment_time, appointment_time_end, status, reference_number, reservation_fee_paid, payment_method) VALUES (?, ?, ?, ?, ?, 'accepted', ?, ?, ?)");
            $all_ok = true;
            foreach ($item_ids as $item_id) {
                $item_date = $dates[$item_id] ?? $global_date;
                $item_time = $times[$item_id] ?? $global_time;
                
                // Calculate accurate end time
                $item_duration = $durations[$item_id] ?? 30;
                $start_mins = (int)date('H', strtotime($item_time)) * 60 + (int)date('i', strtotime($item_time));
                $end_mins = $start_mins + $item_duration;
                $end_h = floor($end_mins / 60);
                $end_m = $end_mins % 60;
                $item_end = sprintf('%02d:%02d', $end_h, $end_m);

                if (!$stmt->execute([$user_id, $item_id, $item_date, $item_time, $item_end, $ref_num, $reservation_fee, $pay_method])) {
                    $all_ok = false;
                }
            }
            if ($all_ok) {
                // Clear the cart from session and redirect cleanly
                $count = count($item_ids);
                $_SESSION['booking_success'] = $count . " appointment" . ($count > 1 ? 's' : '') . " booked successfully!";
                header("Location: dashboard.php");
                exit;
            } else {
                $booking_message = "<div class='alert alert-error'>Some appointments could not be booked. Please try again.</div>";
            }
        }
    }
}

// ── Parse item IDs from GET or POST ──────────────────────────────────────────
$raw_ids = [];
if (!empty($_POST['service_item_ids'])) {
    $raw_ids = array_values(array_filter(array_map('intval', (array)$_POST['service_item_ids'])));
} elseif (!empty($_GET['items'])) {
    $raw_ids = array_values(array_filter(array_map('intval', explode(',', $_GET['items']))));
}

if (empty($raw_ids)) {
    header("Location: dashboard.php");
    exit;
}

// ── Fetch item details from DB ────────────────────────────────────────────────
$placeholders = implode(',', array_fill(0, count($raw_ids), '?'));
$stmt = $pdo->prepare("
    SELECT si.id, si.name, si.description, si.price, si.price_max, si.duration_minutes, si.image_path, si.sub_service_id,
           ss.name AS sub_service_name, sv.name AS service_name
    FROM service_items si
    JOIN sub_services ss ON si.sub_service_id = ss.id
    JOIN services sv ON ss.service_id = sv.id
    WHERE si.id IN ($placeholders)
");
$stmt->execute($raw_ids);
$items = $stmt->fetchAll();

if (empty($items)) {
    header("Location: dashboard.php");
    exit;
}

$total_price_min = array_sum(array_column($items, 'price'));
$total_price_max = 0;
$total_has_plus  = false;
foreach ($items as $_i) {
    $pmx = $_i['price_max'] ?? null;
    $pmxP = substr($pmx??'',-1)==='+'; if($pmxP) $total_has_plus=true;
    $pmxN = $pmxP?substr($pmx,0,-1):$pmx;
    $total_price_max += (is_numeric($pmxN)&&(float)$pmxN>0)?(float)$pmxN:(float)($_i['price']??0);
}
$total_duration  = array_sum(array_column($items, 'duration_minutes'));
$hero_bg        = "assets/images/banner%20image.png";

// ── Fetch blocked dates, slot overrides, and active appointments for customer calendar ──
$blocked_dates_for_customer = [];
try {
    $bd = $pdo->query('SELECT blocked_date FROM blocked_dates');
    $blocked_dates_for_customer = array_column($bd->fetchAll(), 'blocked_date');
} catch (Throwable $e) {}
$js_blocked_customer = json_encode($blocked_dates_for_customer, JSON_HEX_TAG);

// Fetch custom 30-min slot overrides
$time_slot_status_list = [];
try {
    $tss = $pdo->query('SELECT slot_date, slot_time, status FROM time_slot_status');
    foreach ($tss->fetchAll() as $row) {
        $time_slot_status_list[$row['slot_date']][$row['slot_time']] = $row['status'];
    }
} catch (Throwable $e) {}
$js_time_slot_status = json_encode($time_slot_status_list, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);

// Fetch active non-denied appointments WITH item id for per-slot capacity
$appointments_list = [];
try {
    $appts_q = $pdo->query('SELECT a.appointment_date, a.appointment_time, a.appointment_time_end,
                                   a.service_item_id, si.duration_minutes
                            FROM appointments a
                            JOIN service_items si ON a.service_item_id = si.id
                            WHERE a.status != "Denied"');
    foreach ($appts_q->fetchAll() as $row) {
        $appointments_list[$row['appointment_date']][] = $row;
    }
} catch (Throwable $e) {}
$js_appointments_data = json_encode($appointments_list, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);

// Fetch slot capacities per service item (default 2)
$slot_capacities = [];
$js_slot_capacities = json_encode($slot_capacities, JSON_HEX_TAG);

// Default capacity if not in table
$DEFAULT_CAPACITY = 2;
$js_default_capacity = $DEFAULT_CAPACITY;

// Fetch admin slot blocks (per service item, per date+time)
$slot_blocks_list = [];
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS slot_blocks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        service_item_id INT NOT NULL,
        block_date DATE NOT NULL,
        block_time VARCHAR(5) NOT NULL,
        reason VARCHAR(255) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_block (service_item_id, block_date, block_time),
        FOREIGN KEY (service_item_id) REFERENCES service_items(id) ON DELETE CASCADE
    )");
    $blk_q = $pdo->query('SELECT service_item_id, block_date, block_time FROM slot_blocks');
    foreach ($blk_q->fetchAll() as $row) {
        $slot_blocks_list[$row['block_date']][$row['service_item_id']][] = $row['block_time'];
    }
} catch (Throwable $e) {}
$js_slot_blocks = json_encode($slot_blocks_list, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);

// IDs of the items being booked this session (needed for per-item slot check)
$js_booking_item_ids = json_encode(array_values($raw_ids), JSON_HEX_TAG);

// ── RESOURCE TYPES DATA ─────────────────────────────────────────────────────
// Fetch resource types with their total counts
$resource_types = [];
$resource_type_items = []; // Map of item_id => resource_type_id
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS resource_types (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(50) NOT NULL UNIQUE,
        description VARCHAR(255),
        total_count INT NOT NULL DEFAULT 1,
        color VARCHAR(7) DEFAULT '#736b66',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");
    
    $pdo->exec("CREATE TABLE IF NOT EXISTS resource_type_blocks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        resource_type_id INT NOT NULL,
        block_date DATE NOT NULL,
        block_time VARCHAR(5) NOT NULL,
        reason VARCHAR(255) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_resource_block (resource_type_id, block_date, block_time),
        FOREIGN KEY (resource_type_id) REFERENCES resource_types(id) ON DELETE CASCADE
    )");
    
    // Fetch resource types
    $rt_q = $pdo->query('SELECT id, name, description, total_count, color FROM resource_types');
    foreach ($rt_q->fetchAll() as $row) {
        $resource_types[(int)$row['id']] = $row;
    }
    
    // Fetch which items belong to which resource types
    $item_rt_q = $pdo->query('SELECT id, resource_type_id FROM service_items WHERE resource_type_id IS NOT NULL');
    foreach ($item_rt_q->fetchAll() as $row) {
        $resource_type_items[(int)$row['id']] = (int)$row['resource_type_id'];
    }
} catch (Throwable $e) {}
$js_resource_types = json_encode($resource_types, JSON_HEX_TAG);
$js_resource_type_items = json_encode($resource_type_items, JSON_HEX_TAG);

// Fetch resource type blocks (admin blocked slots per resource type)
$resource_type_blocks = [];
try {
    $rtb_q = $pdo->query('SELECT resource_type_id, block_date, block_time FROM resource_type_blocks');
    foreach ($rtb_q->fetchAll() as $row) {
        $resource_type_blocks[$row['block_date']][(int)$row['resource_type_id']][] = $row['block_time'];
    }
} catch (Throwable $e) {}
$js_resource_type_blocks = json_encode($resource_type_blocks, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Appointment - LUMIÈRE STUDIO</title>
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
            background: rgba(0,0,0,0.3);
        }

        .main-container {
            background-color: #d1cbc7;
            padding: 40px 8%;
            min-height: 60vh;
        }

        .alert {
            max-width: 900px;
            margin: 0 auto 24px auto;
            padding: 15px 20px;
            border-radius: 8px;
            font-size: 14px;
        }
        .alert-error  { color: #721c24; background: #f8d7da; border: 1px solid #f5c6cb; }

        /* Page header */
        .checkout-header {
            max-width: 900px;
            margin: 0 auto 36px auto;
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .back-circle {
            width: 52px;
            height: 52px;
            border-radius: 50%;
            background: #554e49;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            color: #fff;
            font-size: 18px;
            flex-shrink: 0;
            transition: background 0.2s;
        }
        .back-circle:hover { background: #4a4440; }

        .checkout-header-text h2 {
            font-family: var(--font-heading);
            font-size: 30px;
            color: #4a4440;
            font-weight: 600;
        }
        .checkout-header-text p {
            color: #7a7470;
            font-size: 14px;
            margin-top: 4px;
        }

        /* Selected services summary */
        .services-summary {
            max-width: 900px;
            margin: 0 auto 36px auto;
            background: #fff;
            border-radius: 14px;
            padding: 24px 28px;
            box-shadow: 0 4px 14px rgba(0,0,0,0.06);
        }

        .services-summary h3 {
            font-size: 15px;
            font-weight: 600;
            color: #554e49;
            margin-bottom: 16px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
        }

        .service-item-row {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 12px 0;
            border-bottom: 1px solid #f0ece8;
        }
        .service-item-row:last-of-type { border-bottom: none; }

        .service-item-row img {
            width: 58px;
            height: 58px;
            border-radius: 10px;
            object-fit: cover;
            flex-shrink: 0;
            filter: brightness(0.85) saturate(0.8);
        }

        .service-item-info { flex: 1; }
        .service-item-info .name {
            font-size: 15px;
            font-weight: 600;
            color: #4a4440;
        }
        .service-item-info .meta {
            font-size: 12px;
            color: #8a8480;
            margin-top: 3px;
        }

        .service-item-price {
            font-size: 15px;
            font-weight: 600;
            color: #554e49;
            white-space: nowrap;
        }

        .btn-remove-item {
            background: none;
            border: none;
            color: #8a8480;
            cursor: pointer;
            font-size: 16px;
            padding: 8px;
            margin-left: 8px;
            transition: color 0.2s;
        }
        .btn-remove-item:hover {
            color: #c6514c;
        }

        .summary-totals {
            margin-top: 16px;
            padding-top: 16px;
            border-top: 2px solid #e8e4e0;
            display: flex;
            justify-content: flex-end;
            gap: 32px;
        }
        .summary-totals .total-item {
            text-align: right;
        }
        .summary-totals .total-item .label {
            font-size: 12px;
            color: #8a8480;
            display: block;
        }
        .summary-totals .total-item .value {
            font-size: 17px;
            font-weight: 700;
            color: #4a4440;
        }

        /* Booking form card */
        .booking-card {
            max-width: 900px;
            margin: 0 auto 60px auto;
            background: #fff;
            border-radius: 14px;
            padding: 32px 36px;
            box-shadow: 0 4px 14px rgba(0,0,0,0.06);
        }

        .booking-card h3 {
            font-size: 15px;
            font-weight: 600;
            color: #554e49;
            margin-bottom: 24px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
        }

        .booking-content {
            display: flex;
            gap: 40px;
            align-items: flex-start;
        }

        .calendar-card {
            flex: 1;
            background: #f8f5f2;
            border-radius: 12px;
            padding: 24px;
        }

        .calendar-header {
            display: flex;
            justify-content: space-between;
            font-weight: 600;
            color: #4a4440;
            margin-bottom: 18px;
            align-items: center;
        }

        .cal-nav button {
            background: none;
            border: none;
            cursor: pointer;
            color: #7a7470;
            margin-left: 10px;
            font-size: 16px;
        }

        .calendar-grid-header, .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            text-align: center;
            gap: 8px;
        }

        .calendar-grid-header {
            color: #888;
            font-size: 13px;
            margin-bottom: 8px;
        }

        .cal-day {
            padding: 9px 0;
            cursor: pointer;
            border-radius: 20px;
            font-size: 13px;
            color: #4a4440;
            transition: background 0.2s;
        }
        .cal-day:hover { background: #e8e4e0; }
        .cal-day.selected { background: #736b66; color: #fff; }
        .cal-day.past { color: #ccc; pointer-events: none; }
        .cal-day.blocked {
            background: rgba(198,81,76,0.08);
            color: #c6514c;
            pointer-events: none;
            cursor: not-allowed;
            position: relative;
        }
        .cal-blocked-tip {
            display: block;
            font-size: 8px;
            color: #c6514c;
            text-align: center;
            line-height: 1;
            margin-top: 2px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }

        .time-selection {
            flex: 0 0 260px;
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .time-input-group label {
            display: block;
            color: #7a7470;
            margin-bottom: 8px;
            font-size: 13px;
        }

        .time-pill {
            width: 100%;
            padding: 13px 18px;
            border-radius: 30px;
            border: 1px solid #e0dbd6;
            background: #f8f5f2;
            color: #4a4440;
            outline: none;
            font-family: inherit;
            font-size: 14px;
        }
        .time-pill:focus { border-color: #736b66; }

        .booking-actions {
            display: flex;
            justify-content: center;
            gap: 16px;
            margin-top: 36px;
        }

        .btn-cancel {
            padding: 14px 44px;
            border-radius: 30px;
            border: none;
            background: #736b66;
            color: #fff;
            cursor: pointer;
            font-weight: 500;
            font-family: inherit;
            font-size: 14px;
            transition: opacity 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        .btn-cancel:hover { opacity: 0.8; }

        .btn-book {
            padding: 14px 44px;
            border-radius: 30px;
            border: none;
            background: #554e49;
            color: #fff;
            cursor: pointer;
            font-weight: 600;
            font-family: inherit;
            font-size: 14px;
            transition: background 0.2s;
        }
        .btn-book:hover { background: #4a4440; }

        @media (max-width: 768px) {
            .booking-content { flex-direction: column; }
            .time-selection { flex: none; width: 100%; }
            .service-item-row img { width: 44px; height: 44px; }
        }

        .slot-pill-btn {
            background: #f8f5f2;
            border: 1px solid #e0dbd6;
            color: #4a4440;
            padding: 11px 14px;
            border-radius: 20px;
            text-align: center;
            font-size: 13px;
            cursor: pointer;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            font-weight: 700;
            user-select: none;
            box-shadow: 0 2px 4px rgba(85, 78, 73, 0.04);
        }
        .slot-pill-btn:hover {
            background: #e8e4e0;
            border-color: #736b66;
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(85, 78, 73, 0.08);
        }
        .slot-pill-btn.active {
            background: #554e49;
            border-color: #554e49;
            color: #fff;
            box-shadow: 0 4px 10px rgba(85, 78, 73, 0.25);
            transform: translateY(0);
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

        <?php if ($booking_message): ?>
            <?php echo $booking_message; ?>
        <?php endif; ?>

        <div class="checkout-header">
            <a href="javascript:history.back();" class="back-circle">
                <i class="fas fa-arrow-left"></i>
            </a>
            <div class="checkout-header-text">
                <h2>Book Your Appointment</h2>
                <p>Review your selected services and choose a date &amp; time.</p>
            </div>
        </div>

        <!-- Selected services summary -->
        <div class="services-summary">
            <h3>Your Selected Services</h3>

            <?php foreach ($items as $item): ?>
                <?php $img = getServiceImage($item['image_path'] ?? '', $item['name']); ?>
                <div class="service-item-row" id="checkout-item-<?php echo $item['id']; ?>" data-id="<?php echo $item['id']; ?>" data-sub-service-id="<?php echo $item['sub_service_id']; ?>" data-name="<?php echo htmlspecialchars($item['name']); ?>" data-price="<?php echo $item['price']; ?>" data-price-max="<?php echo $item['price_max'] ?? 0; ?>" data-duration="<?php echo $item['duration_minutes']; ?>" onclick="selectActiveItem(<?php echo $item['id']; ?>)" style="cursor: pointer; transition: all 0.2s ease; border: 2px solid transparent;">
                    <img src="<?php echo $img; ?>" alt="<?php echo htmlspecialchars($item['name']); ?>">
                    <div class="service-item-info">
                        <div class="name"><?php echo htmlspecialchars($item['name']); ?></div>
                        <div class="meta">
                            <?php echo htmlspecialchars($item['service_name']); ?> &rsaquo; <?php echo htmlspecialchars($item['sub_service_name']); ?>
                            &nbsp;&bull;&nbsp; ~<?php echo (int)$item['duration_minutes']; ?> min
                        </div>
                        <div class="sched-badge" id="sched-badge-<?php echo $item['id']; ?>" style="font-size: 11px; font-weight: 700; color: #c6514c; margin-top: 6px; display: flex; align-items: center; gap: 4px; transition: all 0.2s;">
                            <i class="fa-solid fa-circle-exclamation"></i> Click to schedule
                        </div>
                    </div>
                    <div class="service-item-price"><?php
                        $ipr=$item['price']??'0';$iprP=substr($ipr,-1)==='+';$iprN=(float)($iprP?substr($ipr,0,-1):$ipr);
                        $imax=$item['price_max']??null;$imP=substr($imax??'',-1)==='+';$imN=$imP?substr($imax,0,-1):$imax;
                        $iminS='&#8369;'.number_format($iprN,0).($iprP?'+':'');
                        echo ($imax&&is_numeric($imN)&&(float)$imN>0)?$iminS.' &ndash; &#8369;'.number_format((float)$imN,0).($imP?'+':''):$iminS;
                    ?></div>
                    <button type="button" class="btn-remove-item" onclick="event.stopPropagation(); removeCheckoutItem(<?php echo $item['id']; ?>)" title="Remove Service">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            <?php endforeach; ?>

            <div class="summary-totals">
                <div class="total-item">
                    <span class="label">Est. Duration</span>
                    <span class="value" id="total-duration" data-value="<?php echo $total_duration; ?>">~<?php echo $total_duration; ?> min</span>
                </div>
                <div class="total-item">
                    <span class="label">Reservation Fee</span>
                    <span class="value" style="color: #8c7355;">&#8369;<?php echo number_format($reservation_fee, 0); ?></span>
                </div>
            </div>
        </div>

        <!-- Booking form -->
        <div class="booking-card">
            <h3 id="scheduler-header">Select Date &amp; Time</h3>
            <form id="checkoutForm" action="checkout.php" method="POST" onsubmit="return validateSchedulerForm(event)">
                <?php foreach ($raw_ids as $id): ?>
                    <input type="hidden" name="service_item_ids[]" value="<?php echo (int)$id; ?>" id="hidden-service-<?php echo (int)$id; ?>">
                <?php endforeach; ?>
                <div id="individual-sched-inputs">
                    <?php foreach ($raw_ids as $id): ?>
                        <input type="hidden" name="appointment_dates[<?php echo $id; ?>]" id="appt-date-<?php echo $id; ?>" value="">
                        <input type="hidden" name="appointment_times[<?php echo $id; ?>]" id="appt-time-<?php echo $id; ?>" value="">
                    <?php endforeach; ?>
                </div>
                <input type="hidden" name="appointment_date" id="appointment_date" value="">
                <input type="hidden" name="appointment_time" id="appointment_time" value="">

                <div class="booking-content">
                    <div class="calendar-card">
                        <div class="calendar-header">
                            <span id="cal-month-year"></span>
                            <div class="cal-nav">
                                <button type="button" onclick="changeMonth(-1)">&lt;</button>
                                <button type="button" onclick="changeMonth(1)">&gt;</button>
                            </div>
                        </div>
                        <div class="calendar-grid-header">
                            <div>S</div><div>M</div><div>T</div><div>W</div><div>T</div><div>F</div><div>S</div>
                        </div>
                        <div class="calendar-grid" id="calendar-days"></div>
                    </div>

                    <div class="time-selection" style="flex: 1; min-width: 250px;">
                        <div class="time-input-group">
                            <label style="display:block; color:#7a7470; margin-bottom:6px; font-size:14px; font-weight:700;">Select Start Time:</label>
                            <p style="color:#c6514c; font-size:12px; margin:0 0 10px 0; font-style:italic;">
                                <i class="fa-solid fa-circle" style="font-size:8px; margin-right:4px; color:#c6514c;"></i>
                                Red times are unavailable (fully booked, blocked, or passed)
                            </p>
                            <input type="hidden" name="appointment_time" id="appointment_time" required>
                            <div id="slots-pills-container" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(105px, 1fr)); gap:10px; max-height:240px; overflow-y:auto; padding-right:5px;">
                                <span style="color:#8a8480; font-style:italic; font-size:13px; grid-column: 1 / -1;">Please select a date on the calendar first.</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="booking-actions">
                    <a href="javascript:history.back();" class="btn-cancel">Back</a>
                    <button type="submit" class="btn-book">Confirm Booking</button>
                </div>
            </form>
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
        let currentDate = new Date();
        const BLOCKED_DAYS = <?php echo $js_blocked_customer; ?>;
        const TIME_SLOT_STATUS = <?php echo $js_time_slot_status; ?>;
        const APPOINTMENTS_DATA    = <?php echo $js_appointments_data; ?>;
        const SLOT_CAPACITIES       = <?php echo $js_slot_capacities; ?>;   // {item_id: capacity}
        const DEFAULT_CAPACITY      = <?php echo $js_default_capacity; ?>;  // 2
        const SLOT_BLOCKS           = <?php echo $js_slot_blocks; ?>;       // {date:{item_id:[times]}}
        const BOOKING_ITEM_IDS      = <?php echo $js_booking_item_ids; ?>;  // items in this cart
        const RESOURCE_TYPES        = <?php echo $js_resource_types; ?>;    // {id: {name, total_count, color}}
        const RESOURCE_TYPE_ITEMS   = <?php echo $js_resource_type_items; ?>; // {item_id: resource_type_id}
        const RESOURCE_TYPE_BLOCKS  = <?php echo $js_resource_type_blocks; ?>; // {date:{resource_type_id:[times]}}
        const CART_KEY = 'lumiere_cart';
        
        let activeItemId = null;
        let itemSchedules = {}; // maps item_id -> { date: dateStr, time: timeStr }
        
        function selectActiveItem(itemId) {
            itemId = String(itemId);
            activeItemId = itemId;
            
            document.querySelectorAll('.service-item-row').forEach(row => {
                row.classList.remove('active-service');
                row.style.borderColor = 'transparent';
                row.style.background = '#fff';
            });
            
            const activeRow = document.getElementById('checkout-item-' + itemId);
            if (activeRow) {
                activeRow.classList.add('active-service');
                activeRow.style.borderColor = '#d8c3a5';
                activeRow.style.background = 'rgba(216, 195, 165, 0.08)';
                
                const header = document.getElementById('scheduler-header');
                header.innerHTML = 'Schedule: <span style="color:#8c7355; font-weight:700;">' + activeRow.dataset.name + '</span>';
            }
            
            // Load saved schedule values
            const sched = itemSchedules[itemId] || { date: '', time: '' };
            document.getElementById('appointment_date').value = sched.date;
            document.getElementById('appointment_time').value = sched.time;
            
            if (sched.date) {
                currentDate = new Date(sched.date + 'T00:00:00');
            }
            renderCalendar();
            
            if (sched.date) {
                renderTimeSlots(sched.date);
            } else {
                const container = document.getElementById('slots-pills-container');
                if (container) {
                    container.innerHTML = '<span style="color:#8a8480; font-style:italic; font-size:13px; grid-column: 1 / -1;">Please select a date on the calendar first.</span>';
                }
            }
        }

        function pad(n) { return String(n).padStart(2,'0'); }

        // Parse time string in HH:MM or HH:MM AM/PM format into minutes since midnight
        function parseTimeToMinutes(timeStr) {
            if (!timeStr) return 0;
            timeStr = timeStr.trim().toUpperCase();
            
            const isPM = timeStr.includes('PM');
            const isAM = timeStr.includes('AM');
            
            const cleanTime = timeStr.replace(/[A-Z\s]/g, '');
            const parts = cleanTime.split(':');
            if (parts.length < 2) return 0;
            
            let hours = parseInt(parts[0], 10);
            let minutes = parseInt(parts[1], 10);
            
            if (isPM && hours < 12) hours += 12;
            if (isAM && hours === 12) hours = 0;
            
            return hours * 60 + minutes;
        }

        // Format hours & minutes to 12-hour format (e.g. 10:30 AM)
        function formatTimeTo12h(h, m) {
            let ampm = h >= 12 ? 'PM' : 'AM';
            let displayH = h % 12 === 0 ? 12 : h % 12;
            return pad(displayH) + ':' + pad(m) + ' ' + ampm;
        }

        // Calculate minutes since midnight for the current system time (local)
        function getCurrentTimeInMinutes() {
            const now = new Date();
            return now.getHours() * 60 + now.getMinutes();
        }

        // Get count of available slots on a specific date (used for calendar greying)
        function getAvailableSlotsCount(dateStr) {
            const overrides = TIME_SLOT_STATUS[dateStr] || {};

            const today = new Date();
            today.setHours(0,0,0,0);
            const isToday = new Date(dateStr + 'T00:00:00').getTime() === today.getTime();
            const currentMins = getCurrentTimeInMinutes();

            let count = 0;

            for (let h = 0; h < 24; h++) {
                for (let min = 0; min < 60; min += 30) {
                    const timeStr = pad(h) + ':' + pad(min);
                    const slotStart = h * 60 + min;
                    const slotEnd   = slotStart + 30;

                    let status = (slotStart >= 600 && slotStart < 1320) ? 'available' : 'closed';
                    if (overrides[timeStr]) status = overrides[timeStr];
                    if (status !== 'available') continue;
                    if (isToday && slotStart <= currentMins) continue;
                    if (isItemBlockedAtSlot(dateStr, timeStr)) continue;
                    if (!allItemsFullAtSlot(dateStr, slotStart, slotEnd)) count++;
                }
            }
            return count;
        }

        // Returns true if a time slot is blocked by admin for ANY of the cart's items
        // OR if the resource type is blocked
        function isItemBlockedAtSlot(dateStr, timeStr) {
            const dateBlocks = SLOT_BLOCKS[dateStr] || {};
            const checkedResourceTypes = new Set();

            for (const itemId of BOOKING_ITEM_IDS) {
                // Check per-item blocks
                const itemBlocks = dateBlocks[String(itemId)] || [];
                if (itemBlocks.includes(timeStr)) return true;

                // Check resource type blocks (only check each resource type once)
                const resourceTypeId = RESOURCE_TYPE_ITEMS[String(itemId)];
                if (resourceTypeId && !checkedResourceTypes.has(resourceTypeId)) {
                    checkedResourceTypes.add(resourceTypeId);
                    if (isResourceTypeBlocked(dateStr, resourceTypeId, timeStr)) return true;
                }
            }
            return false;
        }

        // Count bookings for a specific resource type at a given time slot
        function countResourceTypeBookings(dateStr, resourceTypeId, slotStart, slotEnd) {
            const appts = APPOINTMENTS_DATA[dateStr] || [];
            return appts.filter(function(a) {
                const itemResourceType = RESOURCE_TYPE_ITEMS[String(a.service_item_id)];
                if (itemResourceType !== resourceTypeId) return false;
                const apptStart = parseTimeToMinutes(a.appointment_time);
                const apptDuration = parseInt(a.duration_minutes) || 30;
                const apptEnd = a.appointment_time_end
                    ? parseTimeToMinutes(a.appointment_time_end)
                    : (apptStart + apptDuration);
                return slotStart < apptEnd && slotEnd > apptStart;
            }).length;
        }

        // Check if resource type is at capacity for a given slot
        function isResourceTypeFull(dateStr, resourceTypeId, slotStart, slotEnd) {
            const rt = RESOURCE_TYPES[String(resourceTypeId)];
            if (!rt) return false;
            const totalCount = parseInt(rt.total_count) || 1;
            const booked = countResourceTypeBookings(dateStr, resourceTypeId, slotStart, slotEnd);
            return booked >= totalCount;
        }

        // Check if resource type is blocked by admin at a given slot
        function isResourceTypeBlocked(dateStr, resourceTypeId, timeStr) {
            const dateBlocks = RESOURCE_TYPE_BLOCKS[dateStr] || {};
            const rtBlocks = dateBlocks[String(resourceTypeId)] || [];
            return rtBlocks.includes(timeStr);
        }

        // Returns true if ALL cart items are at capacity at this slot (including resource type checks)
        function allItemsFullAtSlot(dateStr, slotStart, slotEnd) {
            const appts = APPOINTMENTS_DATA[dateStr] || [];
            const checkedResourceTypes = new Set();

            for (const itemId of BOOKING_ITEM_IDS) {
                // First check resource type capacity (if item has a resource type assigned)
                const resourceTypeId = RESOURCE_TYPE_ITEMS[String(itemId)];
                if (resourceTypeId && !checkedResourceTypes.has(resourceTypeId)) {
                    checkedResourceTypes.add(resourceTypeId);
                    if (isResourceTypeFull(dateStr, resourceTypeId, slotStart, slotEnd)) {
                        return true; // Resource type is fully booked
                    }
                }

                // Also check per-item capacity as secondary constraint
                const capacity = SLOT_CAPACITIES[String(itemId)] !== undefined
                    ? SLOT_CAPACITIES[String(itemId)]
                    : DEFAULT_CAPACITY;
                // Count bookings for this item that overlap this slot
                const booked = appts.filter(function(a) {
                    if (String(a.service_item_id) !== String(itemId)) return false;
                    const apptStart = parseTimeToMinutes(a.appointment_time);
                    const apptDuration = parseInt(a.duration_minutes) || 30;
                    const apptEnd = a.appointment_time_end
                        ? parseTimeToMinutes(a.appointment_time_end)
                        : (apptStart + apptDuration);
                    return slotStart < apptEnd && slotEnd > apptStart;
                }).length;
                if (booked < capacity) return false; // at least one item still has space
            }
            return true; // every item in cart is full at this slot
        }

        // Render available 30-min time slot pills for customer selection
        function renderTimeSlots(dateStr) {
            const container = document.getElementById('slots-pills-container');
            const hiddenTimeInput = document.getElementById('appointment_time');
            if (!container) return;

            container.innerHTML = '';
            hiddenTimeInput.value = '';

            const overrides = TIME_SLOT_STATUS[dateStr] || {};

            const today = new Date();
            today.setHours(0,0,0,0);
            const isToday = new Date(dateStr + 'T00:00:00').getTime() === today.getTime();
            const currentMins = getCurrentTimeInMinutes();

            let availableSlots = 0;

            for (let h = 0; h < 24; h++) {
                for (let min = 0; min < 60; min += 30) {
                    const timeStr = pad(h) + ':' + pad(min);
                    const slotStart = h * 60 + min;
                    const slotEnd = slotStart + 30;

                    // 1. Global admin schedule (10 AM – 10 PM available)
                    let status = (slotStart >= 600 && slotStart < 1320) ? 'available' : 'closed';
                    if (overrides[timeStr]) status = overrides[timeStr];

                    // 2. Past slots for today
                    const isPast = isToday && slotStart <= currentMins;

                    // 3. Per-item admin block
                    const isBlocked = isItemBlockedAtSlot(dateStr, timeStr);

                    // 4. Per-item capacity check across all cart items
                    const isFull = allItemsFullAtSlot(dateStr, slotStart, slotEnd);

                    // Determine slot state
                    const isAvailable = status === 'available' && !isPast && !isBlocked && !isFull;

                    if (status === 'closed') continue; // Don't show closed hours at all

                    // Render slot pill
                    const btn = document.createElement('div');
                    
                    const activeSched = activeItemId ? itemSchedules[activeItemId] : null;
                    const isActiveSlot = activeSched && activeSched.date === dateStr && activeSched.time === timeStr;
                    
                    if (isAvailable) {
                        availableSlots++;
                        btn.className = 'slot-pill-btn' + (isActiveSlot ? ' active' : '');
                        btn.textContent = formatTimeTo12h(h, min);
                        btn.onclick = function() {
                            // Enforce conflict checking: no two items can be scheduled at the exact same time slot
                            let hasConflict = false;
                            let conflictingItemName = '';
                            Object.keys(itemSchedules).forEach(otherId => {
                                if (otherId === String(activeItemId)) return;
                                const otherSched = itemSchedules[otherId];
                                if (otherSched.date === dateStr && otherSched.time === timeStr) {
                                    hasConflict = true;
                                    const otherRow = document.getElementById('checkout-item-' + otherId);
                                    if (otherRow) conflictingItemName = otherRow.dataset.name;
                                }
                            });
                            
                            if (hasConflict) {
                                showAlert('Conflict: This time slot is already selected for "' + conflictingItemName + '". Please select a different time slot.', 'Slot Conflict', 'error');
                                return;
                            }
                            
                            document.querySelectorAll('.slot-pill-btn').forEach(el => el.classList.remove('active'));
                            btn.classList.add('active');
                            hiddenTimeInput.value = timeStr;
                            
                            if (activeItemId) {
                                if (!itemSchedules[activeItemId]) itemSchedules[activeItemId] = { date: '', time: '' };
                                itemSchedules[activeItemId].time = timeStr;
                                document.getElementById('appt-time-' + activeItemId).value = timeStr;
                                
                                // Update schedule badge in row HTML
                                const badge = document.getElementById('sched-badge-' + activeItemId);
                                if (badge) {
                                    const parts = dateStr.split('-');
                                    const monthNames = ["Jan","Feb","Mar","Apr","May","Jun","Jul","Aug","Sep","Oct","Nov","Dec"];
                                    const dateLabel = monthNames[parseInt(parts[1])-1] + ' ' + parseInt(parts[2]);
                                    const timeLabel = formatTimeTo12h(h, min);
                                    badge.style.color = '#4da373';
                                    badge.innerHTML = '<i class="fa-solid fa-circle-check"></i> Scheduled: ' + dateLabel + ' at ' + timeLabel;
                                }
                            }
                        };
                    } else {
                        // Unavailable slot - show in red with tooltip
                        btn.className = 'slot-pill-btn unavailable';
                        btn.textContent = formatTimeTo12h(h, min);
                        btn.style.cssText = 'background: rgba(198,81,76,0.14) !important; color: #c6514c !important; border-color: #c6514c !important; opacity: 0.7; cursor: not-allowed;';
                        let reason = '';
                        if (isPast) reason = 'Time has passed';
                        else if (isBlocked) reason = 'Slot blocked';
                        else if (isFull) reason = 'Fully booked';
                        else if (status === 'unavailable') reason = 'Unavailable';
                        btn.title = reason;
                    }
                    container.appendChild(btn);
                }
            }

            if (availableSlots === 0) {
                const msg = document.createElement('span');
                msg.style.cssText = 'color:#c6514c; font-style:italic; font-size:13px; grid-column: 1 / -1;';
                msg.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> No available slots on this day.';
                container.appendChild(msg);
            }
        }

        function renderCalendar() {
            const daysGrid = document.getElementById('calendar-days');
            if (!daysGrid) return;
            daysGrid.innerHTML = '';

            const monthYear  = document.getElementById('cal-month-year');
            const year  = currentDate.getFullYear();
            const month = currentDate.getMonth();
            const monthNames = ["January","February","March","April","May","June","July","August","September","October","November","December"];
            monthYear.textContent = monthNames[month] + " " + year;

            const today      = new Date(); today.setHours(0,0,0,0);
            const firstDay   = new Date(year, month, 1).getDay();
            const daysInMonth = new Date(year, month + 1, 0).getDate();

            for (let i = 0; i < firstDay; i++) {
                daysGrid.innerHTML += '<div></div>';
            }

            for (let i = 1; i <= daysInMonth; i++) {
                const dateStr  = year + '-' + pad(month+1) + '-' + pad(i);
                const thisDay  = new Date(year, month, i);
                
                const isBlockedInTable = BLOCKED_DAYS.includes(dateStr);
                const availableSlots = getAvailableSlotsCount(dateStr);
                const isBlocked = isBlockedInTable || (availableSlots === 0);
                
                const isPast    = thisDay < today;
                const disabled  = isPast || isBlocked;

                const div = document.createElement('div');
                div.className = 'cal-day' + (isPast ? ' past' : '') + (isBlocked ? ' blocked' : '');
                div.textContent = i;
                
                const activeSched = activeItemId ? itemSchedules[activeItemId] : null;
                if (activeSched && activeSched.date === dateStr) {
                    div.classList.add('selected');
                }

                if (isBlocked && !isPast) {
                    const tip = document.createElement('span');
                    tip.className = 'cal-blocked-tip';
                    tip.textContent = 'Unavailable';
                    div.appendChild(tip);
                }

                if (!disabled) {
                    div.onclick = function () {
                        document.querySelectorAll('.cal-day').forEach(el => el.classList.remove('selected'));
                        div.classList.add('selected');
                        
                        if (activeItemId) {
                            if (!itemSchedules[activeItemId]) itemSchedules[activeItemId] = { date: '', time: '' };
                            itemSchedules[activeItemId].date = dateStr;
                            document.getElementById('appt-date-' + activeItemId).value = dateStr;
                        }
                        
                        document.getElementById('appointment_date').value = dateStr;
                        renderTimeSlots(dateStr);
                    };
                }
                daysGrid.appendChild(div);
            }
        }

        function changeMonth(dir) {
            currentDate.setMonth(currentDate.getMonth() + dir);
            renderCalendar();
            
            // Clear slot layout when month changes
            const container = document.getElementById('slots-pills-container');
            if (container) {
                container.innerHTML = '<span style="color:#8a8480; font-style:italic; font-size:13px; grid-column: 1 / -1;">Please select a date on the calendar first.</span>';
            }
            document.getElementById('appointment_date').value = '';
            document.getElementById('appointment_time').value = '';
        }

        function removeCheckoutItem(id) {
            // 1. Remove hidden input
            const hiddenInput = document.getElementById('hidden-service-' + id);
            if (hiddenInput) {
                hiddenInput.remove();
            }

            // 2. Remove the row from UI
            const row = document.getElementById('checkout-item-' + id);
            if (!row) return;

            const price    = parseFloat(row.dataset.price) || 0;
            const priceMax = parseFloat(row.dataset.priceMax) || 0;
            const duration = parseInt(row.dataset.duration) || 0;
            row.remove();

            // 3. Update totals
            const totalDurationEl = document.getElementById('total-duration');
            const totalPriceEl    = document.getElementById('total-price');

            let currentDuration = parseInt(totalDurationEl.dataset.value) || 0;
            let currentMin      = parseFloat(totalPriceEl.dataset.value) || 0;
            let currentMax      = parseFloat(totalPriceEl.dataset.valueMax) || 0;

            currentDuration -= duration;
            currentMin      -= price;
            currentMax      -= priceMax;

            if (currentDuration < 0) currentDuration = 0;
            if (currentMin < 0) currentMin = 0;
            if (currentMax < 0) currentMax = 0;

            totalDurationEl.dataset.value    = currentDuration;
            totalPriceEl.dataset.value       = currentMin;
            totalPriceEl.dataset.valueMax    = currentMax;

            const stillHasPlus = Array.from(document.querySelectorAll('.service-item-row'))
                .some(r => String(r.dataset.priceMax || '').slice(-1) === '+');
            totalDurationEl.innerText = '~' + currentDuration + ' min';
            totalPriceEl.dataset.hasPlus = stillHasPlus ? '1' : '0';
            totalPriceEl.innerHTML = currentMax > currentMin
                ? '&#8369;' + currentMin.toLocaleString('en-US') + ' &ndash; &#8369;' + currentMax.toLocaleString('en-US') + (stillHasPlus ? '+' : '')
                : '&#8369;' + currentMin.toLocaleString('en-US');

            // 4. Update sessionStorage cart & itemSchedules
            try {
                if (itemSchedules[id]) delete itemSchedules[id];
                let cart = JSON.parse(sessionStorage.getItem(CART_KEY)) || {};
                if (cart[id]) {
                    delete cart[id];
                    sessionStorage.setItem(CART_KEY, JSON.stringify(cart));
                }
            } catch (e) {
                console.error("Could not update cart in sessionStorage", e);
            }

            // 5. Update URL if items are in GET parameters
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.has('items')) {
                let itemsArr = urlParams.get('items').split(',').filter(i => parseInt(i) !== id);
                if (itemsArr.length > 0) {
                    urlParams.set('items', itemsArr.join(','));
                    window.history.replaceState({}, '', 'checkout.php?' + urlParams.toString());
                }
            }

            // 6. If no items left, redirect back
            const remainingInputs = document.querySelectorAll('input[name="service_item_ids[]"]');
            if (remainingInputs.length === 0) {
                window.location.href = 'dashboard.php';
            }
        }

        /* Payment Modal controls and form interception */
        const checkForm = document.getElementById('checkoutForm');
        if (checkForm) {
            checkForm.addEventListener('submit', function (e) {
                e.preventDefault();
                
                let allScheduled = true;
                let unscheduledItem = '';
                document.querySelectorAll('.service-item-row').forEach(row => {
                    const itemId = row.dataset.id;
                    const savedDate = document.getElementById('appt-date-' + itemId).value;
                    const savedTime = document.getElementById('appt-time-' + itemId).value;
                    if (!savedDate || !savedTime) {
                        allScheduled = false;
                        unscheduledItem = row.dataset.name;
                    }
                });
                
                if (!allScheduled) {
                    showAlert('Please select a date and time slot for all selected services ("' + unscheduledItem + '" is not scheduled).', 'Incomplete Selection', 'warning');
                    return;
                }
                
                // Show the beautiful modal overlay
                document.getElementById('paymentModalOverlay').style.display = 'flex';
                // Reset to inputs screen
                document.getElementById('gatewayInputsSection').style.display = 'block';
                document.getElementById('gatewaySuccessSection').style.display = 'none';
            });
        }

        window.closePaymentModal = function() {
            document.getElementById('paymentModalOverlay').style.display = 'none';
        };

        window.applyPaymentAndBook = function() {
            const cardName = document.getElementById('cardholder_name').value.trim();
            const cardNum = document.getElementById('card_number').value.replace(/\s+/g, '');
            const cardExpiry = document.getElementById('card_expiry').value.trim();
            const cardCVV = document.getElementById('card_cvv').value.trim();
            
            if (!cardName) {
                showAlert("Please enter the Cardholder Name.", 'Missing Information', 'warning');
                return;
            }
            if (cardNum.length < 16) {
                showAlert("Please enter a valid 16-digit Card Number.", 'Invalid Card', 'error');
                return;
            }
            if (!/^\d{2}\/\d{2}$/.test(cardExpiry)) {
                showAlert("Please enter a valid expiration date (MM/YY).", 'Invalid Expiry', 'error');
                return;
            }
            if (cardCVV.length < 3) {
                showAlert("Please enter a valid 3 or 4-digit CVV/CVC code.", 'Invalid CVV', 'error');
                return;
            }
            
            // Show Simulated Bank payment processing
            const applyBtn = document.getElementById('paySubmitBtn');
            const origHtml = applyBtn.innerHTML;
            applyBtn.disabled = true;
            applyBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Processing...';
            
            setTimeout(() => {
                // Transition to "Bank Payment Accepted!" screen
                document.getElementById('gatewayInputsSection').style.display = 'none';
                document.getElementById('gatewaySuccessSection').style.display = 'flex';
                
                setTimeout(() => {
                    // Generate unique mock reference code
                    const mockRef = 'LUMI-' + Math.random().toString(36).substr(2, 9).toUpperCase();
                    const payMethod = 'Card (Ending in ' + cardNum.slice(-4) + ')';
                    
                    // Inject inputs
                    const payMethodInput = document.createElement('input');
                    payMethodInput.type = 'hidden';
                    payMethodInput.name = 'payment_method_selected';
                    payMethodInput.value = payMethod;
                    checkForm.appendChild(payMethodInput);
                    
                    const refNumInput = document.createElement('input');
                    refNumInput.type = 'hidden';
                    refNumInput.name = 'reference_number';
                    refNumInput.value = mockRef;
                    checkForm.appendChild(refNumInput);
                    
                    checkForm.submit();
                }, 2200); // Duration of success confirmation
            }, 1200); // simulated processing delay
        };

        // Format card number with spaces automatically
        const cardNumInput = document.getElementById('card_number');
        if (cardNumInput) {
            cardNumInput.addEventListener('input', function (e) {
                let val = e.target.value.replace(/\D/g, '');
                let formatted = '';
                for (let i = 0; i < val.length && i < 16; i++) {
                    if (i > 0 && i % 4 === 0) formatted += ' ';
                    formatted += val[i];
                }
                e.target.value = formatted;
            });
        }

        // Format expiration date with slash automatically
        const cardExpiryInput = document.getElementById('card_expiry');
        if (cardExpiryInput) {
            cardExpiryInput.addEventListener('input', function (e) {
                let val = e.target.value.replace(/\D/g, '');
                if (val.length >= 2) {
                    e.target.value = val.substr(0,2) + '/' + val.substr(2,2);
                } else {
                    e.target.value = val;
                }
            });
        }

        document.addEventListener('DOMContentLoaded', function () {
            // Select first service item as active by default
            const firstRow = document.querySelector('.service-item-row');
            if (firstRow) {
                const firstId = firstRow.dataset.id;
                selectActiveItem(firstId);
            } else {
                renderCalendar();
            }
        });
    </script>

    <!-- Elegant Premium Payment Modal Dialog -->
    <div id="paymentModalOverlay" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.6); z-index: 9999; align-items: center; justify-content: center; backdrop-filter: blur(10px); transition: all 0.3s ease;">
        <div style="background: #ffffff; border-radius: 28px; width: 100%; max-width: 460px; box-shadow: 0 35px 70px rgba(0,0,0,0.22); border: 1px solid rgba(85, 78, 73, 0.1); position: relative; overflow: hidden; animation: slideUp 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);">
            
            <!-- Success screen -->
            <div id="gatewaySuccessSection" style="display: none; flex-direction: column; align-items: center; justify-content: center; padding: 48px 32px; text-align: center; background: #ffffff;">
                <div style="width: 72px; height: 72px; border-radius: 50%; background: rgba(79, 119, 89, 0.1); display: flex; align-items: center; justify-content: center; color: #4f7759; font-size: 34px; margin-bottom: 20px; animation: scalePop 0.4s ease-out;">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
                <h3 style="margin: 0; font-size: 22px; color: #3e3530; font-weight: 700; letter-spacing: -0.3px;">Bank Payment Accepted</h3>
                <p style="margin: 8px 0 0 0; color: #9c8b7e; font-size: 14px;">Your reservation payment was processed successfully! Preparing your booking...</p>
                <div style="margin-top: 24px; font-size: 12px; color: #c4b8b0; letter-spacing: 0.5px; text-transform: uppercase;"><i class="fa-solid fa-spinner fa-spin" style="margin-right:6px;"></i> Securing appointment</div>
            </div>

            <!-- Inputs screen -->
            <div id="gatewayInputsSection" style="padding: 32px; display: block;">
                <button type="button" onclick="closePaymentModal()" style="position: absolute; top: 22px; right: 22px; background: transparent; border: none; font-size: 18px; cursor: pointer; color: #c4b8b0; width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; transition: all 0.2s; z-index: 10;"><i class="fa-solid fa-xmark"></i></button>
                
                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 24px;">
                    <div style="width: 48px; height: 48px; border-radius: 12px; background: rgba(85, 78, 73, 0.08); display: flex; align-items: center; justify-content: center; color: #554e49; font-size: 20px;">
                        <i class="fa-solid fa-shield-halved"></i>
                    </div>
                    <div>
                        <h3 style="margin: 0; font-size: 17px; color: #3e3530; font-weight: 700; letter-spacing: -0.3px;">Payment Gateway</h3>
                        <p style="margin: 3px 0 0 0; color: #9c8b7e; font-size: 12px; font-weight: 500;">Secure 256-bit SSL encrypted connection</p>
                    </div>
                </div>
                
                <div style="background: linear-gradient(135deg, #554e49 0%, #3e3833 100%); border-radius: 16px; padding: 18px 24px; color: #ffffff; margin-bottom: 24px; position: relative; overflow: hidden; box-shadow: 0 10px 20px rgba(0,0,0,0.1);">
                    <div style="position: absolute; right: -20px; bottom: -20px; font-size: 100px; color: rgba(255,255,255,0.03); transform: rotate(-15deg); pointer-events: none;"><i class="fa-solid fa-credit-card"></i></div>
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                        <span style="font-size: 11px; text-transform: uppercase; letter-spacing: 1px; color: rgba(255,255,255,0.65); font-weight:600;">LUMIÈRE STUDIO</span>
                        <div style="display:flex; gap:6px; font-size: 16px; color: rgba(255,255,255,0.85);"><i class="fa-brands fa-cc-visa"></i><i class="fa-brands fa-cc-mastercard"></i></div>
                    </div>
                    <div style="font-size: 12px; color: rgba(255,255,255,0.65); margin-bottom: 4px;">Reservation Amount:</div>
                    <div style="font-size: 24px; font-weight: 700; letter-spacing: -0.5px;">&#8369;<?php echo number_format($reservation_fee, 2); ?></div>
                </div>
                
                <div style="display: flex; flex-direction: column; gap: 14px; margin-bottom: 24px;">
                    <div>
                        <label for="cardholder_name" style="display: block; font-size: 11px; font-weight: 700; color: #9c8b7e; text-transform: uppercase; margin-bottom: 6px; letter-spacing: 0.5px;">Cardholder Name</label>
                        <input type="text" id="cardholder_name" placeholder="John Doe" required style="width: 100%; padding: 11px 14px; border-radius: 10px; border: 1px solid rgba(85, 78, 73, 0.18); background: #fff; font-family: inherit; font-size: 14px; outline: none; box-sizing: border-box; transition: all 0.2s;">
                    </div>
                    <div>
                        <label for="card_number" style="display: block; font-size: 11px; font-weight: 700; color: #9c8b7e; text-transform: uppercase; margin-bottom: 6px; letter-spacing: 0.5px;">Card Number</label>
                        <div style="position: relative; display: flex; align-items: center;">
                            <input type="text" id="card_number" maxlength="19" placeholder="4111 2222 3333 4444" required style="width: 100%; padding: 11px 14px 11px 40px; border-radius: 10px; border: 1px solid rgba(85, 78, 73, 0.18); background: #fff; font-family: inherit; font-size: 14px; outline: none; box-sizing: border-box; transition: all 0.2s;">
                            <i class="fa-solid fa-credit-card" style="position: absolute; left: 14px; color: #c4b8b0;"></i>
                        </div>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                        <div>
                            <label for="card_expiry" style="display: block; font-size: 11px; font-weight: 700; color: #9c8b7e; text-transform: uppercase; margin-bottom: 6px; letter-spacing: 0.5px;">Expiration Date</label>
                            <input type="text" id="card_expiry" maxlength="5" placeholder="MM/YY" required style="text-align:center; width: 100%; padding: 11px 14px; border-radius: 10px; border: 1px solid rgba(85, 78, 73, 0.18); background: #fff; font-family: inherit; font-size: 14px; outline: none; box-sizing: border-box; transition: all 0.2s;">
                        </div>
                        <div>
                            <label for="card_cvv" style="display: block; font-size: 11px; font-weight: 700; color: #9c8b7e; text-transform: uppercase; margin-bottom: 6px; letter-spacing: 0.5px;">CVV / CVC</label>
                            <input type="password" id="card_cvv" maxlength="4" placeholder="•••" required style="text-align:center; width: 100%; padding: 11px 14px; border-radius: 10px; border: 1px solid rgba(85, 78, 73, 0.18); background: #fff; font-family: inherit; font-size: 14px; outline: none; box-sizing: border-box; transition: all 0.2s;">
                        </div>
                    </div>
                </div>
                
                <div style="display: grid; grid-template-columns: 1fr 1.5fr; gap: 14px;">
                    <button type="button" onclick="closePaymentModal()" style="padding: 12px; border-radius: 12px; border: 1px solid rgba(85, 78, 73, 0.2); background: #f8f5f2; color: #554e49; font-weight: 600; font-family: inherit; cursor: pointer; transition: all 0.2s;">Cancel</button>
                    <button type="button" id="paySubmitBtn" onclick="applyPaymentAndBook()" style="padding: 12px; border-radius: 12px; border: none; background: #4f7759; color: #fff; font-weight: 600; font-family: inherit; cursor: pointer; transition: all 0.2s; box-shadow: 0 4px 12px rgba(79, 119, 89, 0.15);">Pay Securely</button>
                </div>
            </div>
        </div>
    </div>
    
    <style>
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes scalePop {
            from { transform: scale(0.6); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
        }
    </style>
    <script src="assets/js/toast.js"></script>
</body>
</html>
