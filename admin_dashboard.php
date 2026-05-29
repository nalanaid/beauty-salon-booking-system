<?php

session_start();

require_once 'db.php';



if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? 'customer') !== 'admin') {

    header('Location: index.php');

    exit;

}



$stmt = $pdo->prepare('SELECT id, first_name, last_name, role FROM users WHERE id = ?');

$stmt->execute([$_SESSION['user_id']]);

$current_user = $stmt->fetch();



if (!$current_user || strtolower($current_user['role'] ?? 'customer') !== 'admin') {

    session_unset();

    session_destroy();

    header('Location: index.php');

    exit;

}



$_SESSION['name'] = trim(($current_user['first_name'] ?? '') . ' ' . ($current_user['last_name'] ?? ''));

$_SESSION['role'] = 'admin';



$success_message = '';

$error_message = '';

// Fetch all settings
$settings_q = $pdo->query('SELECT setting_key, setting_value FROM settings');
$settings = [];
foreach ($settings_q->fetchAll() as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}
$business_hours_start = $settings['business_hours_start'] ?? '10:00';
$business_hours_end = $settings['business_hours_end'] ?? '22:00';

// Ensure blocked_dates table exists
$pdo->exec("CREATE TABLE IF NOT EXISTS blocked_dates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    blocked_date DATE NOT NULL UNIQUE,
    reason VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");
// Add reason column if table existed before it was introduced
try { $pdo->exec("ALTER TABLE blocked_dates ADD COLUMN reason VARCHAR(255) DEFAULT NULL"); } catch (Throwable $e) {}

// Ensure time_slot_status table exists
$pdo->exec("CREATE TABLE IF NOT EXISTS time_slot_status (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slot_date DATE NOT NULL,
    slot_time VARCHAR(5) NOT NULL, -- 'HH:MM' (24-hour format)
    status VARCHAR(20) NOT NULL,   -- 'available', 'unavailable', 'closed'
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_date_slot (slot_date, slot_time)
)");

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';
    
    if ($action === 'delete_user') {
        $user_id = (int)($_POST['user_id'] ?? 0);
        if ($user_id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid user ID.']);
        } elseif ($user_id === (int)$_SESSION['user_id']) {
            echo json_encode(['success' => false, 'message' => 'You cannot delete yourself.']);
        } else {
            $chk = $pdo->prepare('SELECT role FROM users WHERE id = ?');
            $chk->execute([$user_id]);
            $u = $chk->fetch();
            if (!$u) {
                echo json_encode(['success' => false, 'message' => 'User not found.']);
            } elseif (strtolower($u['role'] ?? 'customer') === 'admin') {
                echo json_encode(['success' => false, 'message' => 'Cannot delete administrator accounts.']);
            } else {
                // Delete appointments belonging to this user
                $del_app = $pdo->prepare('DELETE FROM appointments WHERE user_id = ?');
                $del_app->execute([$user_id]);
                
                // Delete the user record
                $del = $pdo->prepare('DELETE FROM users WHERE id = ?');
                if ($del->execute([$user_id])) {
                    echo json_encode(['success' => true, 'message' => 'Customer deleted successfully.', 'user_id' => $user_id]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Could not delete user.']);
                }
            }
        }
        exit;
    }
    
    if ($action === 'update_slot_status') {
        $slot_date = $_POST['slot_date'] ?? '';
        $slot_time = $_POST['slot_time'] ?? '';
        $status = $_POST['status'] ?? '';
        
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $slot_date) && preg_match('/^\d{2}:\d{2}$/', $slot_time) && in_array($status, ['available', 'unavailable', 'closed'])) {
            $stmt = $pdo->prepare('INSERT INTO time_slot_status (slot_date, slot_time, status) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status)');
            if ($stmt->execute([$slot_date, $slot_time, $status])) {
                // Sync resource type blocks with slot status
                try {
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
                    
                    if ($status === 'available') {
                        // Remove all resource blocks for this slot
                        $pdo->prepare('DELETE FROM resource_type_blocks WHERE block_date = ? AND block_time = ?')->execute([$slot_date, $slot_time]);
                    } else {
                        // Block all resource types for this slot
                        $rt_q = $pdo->query('SELECT id FROM resource_types');
                        $resource_types = $rt_q->fetchAll();
                        
                        $block_stmt = $pdo->prepare('INSERT INTO resource_type_blocks (resource_type_id, block_date, block_time, reason) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE reason=VALUES(reason)');
                        foreach ($resource_types as $rt) {
                            $block_stmt->execute([$rt['id'], $slot_date, $slot_time, 'Slot marked ' . $status]);
                        }
                    }
                } catch (Throwable $e) {
                    error_log('Resource type block sync failed: ' . $e->getMessage());
                }
                
                echo json_encode([
                    'status' => 'success',
                    'message' => "Slot at " . date("g:i A", strtotime($slot_time)) . " on $slot_date set to " . ucfirst($status) . ". " . ($status === 'available' ? 'All resources unblocked.' : 'All resources blocked.'),
                    'slot_date' => $slot_date,
                    'slot_time' => $slot_time,
                    'slot_status' => $status
                ]);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Failed to update slot status in database.']);
            }
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Invalid slot update parameters.']);
        }
        exit;
    }
    
    if ($action === 'review_appointment') {
        $appointment_id = (int)($_POST['appointment_id'] ?? 0);
        $decision = (string)($_POST['decision'] ?? '');
        $allowed = ['Accepted', 'Denied'];
        if ($appointment_id <= 0 || !in_array($decision, $allowed, true)) {
            echo json_encode(['success' => false, 'message' => 'Invalid appointment action.']);
        } else {
            $upd = $pdo->prepare('UPDATE appointments SET status = ? WHERE id = ?');
            if ($upd->execute([$decision, $appointment_id])) {
                echo json_encode(['success' => true, 'message' => 'Appointment ' . strtolower($decision) . '.', 'decision' => $decision, 'appointment_id' => $appointment_id]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Could not update appointment.']);
            }
        }
        exit;
    }

    if ($action === 'bulk_update_date_status') {
        $slot_date = $_POST['slot_date'] ?? '';
        $status = $_POST['status'] ?? '';
        
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $slot_date) && in_array($status, ['available', 'unavailable', 'closed'])) {
            $pdo->prepare('DELETE FROM time_slot_status WHERE slot_date = ?')->execute([$slot_date]);
            
            // Sync resource type blocks with day status
            try {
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
                
                if ($status === 'available') {
                    // Remove all resource type blocks for this day (make all available)
                    $pdo->prepare('DELETE FROM resource_type_blocks WHERE block_date = ?')->execute([$slot_date]);
                } else {
                    // Block all resource type slots for this day (unavailable/closed)
                    $rt_q = $pdo->query('SELECT id FROM resource_types');
                    $resource_types = $rt_q->fetchAll();
                    
                    $block_stmt = $pdo->prepare('INSERT INTO resource_type_blocks (resource_type_id, block_date, block_time, reason) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE reason=VALUES(reason)');
                    foreach ($resource_types as $rt) {
                        list($sh, $sm) = explode(':', $business_hours_start);
                        list($eh, $em) = explode(':', $business_hours_end);
                        $start_hour = (int)$sh;
                        $end_hour = (int)$eh;
                        
                        for ($h = $start_hour; $h < $end_hour; $h++) {
                            for ($m = 0; $m < 60; $m += 30) {
                                $time_str = sprintf('%02d:%02d', $h, $m);
                                $block_stmt->execute([$rt['id'], $slot_date, $time_str, 'Day marked ' . $status]);
                            }
                        }
                    }
                }
            } catch (Throwable $e) {
                // Log error but don't fail the whole operation
                error_log('Resource type block sync failed: ' . $e->getMessage());
            }
            
            if ($status === 'available') {
                $formatted_start = date("g:i A", strtotime($business_hours_start));
                $formatted_end = date("g:i A", strtotime($business_hours_end));
                echo json_encode([
                    'status' => 'success',
                    'message' => "Date $slot_date reset to standard schedule ($formatted_start to $formatted_end available). All resource slots unblocked.",
                    'slot_date' => $slot_date,
                    'slot_status' => 'available',
                    'bulk' => true
                ]);
            } else {
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare('INSERT INTO time_slot_status (slot_date, slot_time, status) VALUES (?, ?, ?)');
                    for ($h = 0; $h < 24; $h++) {
                        for ($m = 0; $m < 60; $m += 30) {
                            $time_str = sprintf('%02d:%02d', $h, $m);
                            $stmt->execute([$slot_date, $time_str, $status]);
                        }
                    }
                    $pdo->commit();
                    echo json_encode([
                        'status' => 'success',
                        'message' => "Entire day $slot_date marked as " . ($status === 'unavailable' ? 'Unavailable' : 'Closed') . ". All resource slots blocked.",
                        'slot_date' => $slot_date,
                        'slot_status' => $status,
                        'bulk' => true
                    ]);
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    echo json_encode(['status' => 'error', 'message' => 'Failed to update day schedule: ' . $e->getMessage()]);
                }
            }
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Invalid bulk update parameters.']);
        }
        exit;
    }

    // Resource type slot blocking
    if ($action === 'toggle_resource_type_block') {
        $rt_id    = (int)($_POST['rt_id'] ?? 0);
        $blk_date = $_POST['slot_date'] ?? '';
        $blk_time = $_POST['slot_time'] ?? '';
        $reason   = $_POST['reason'] ?? '';
        if ($rt_id <= 0 || !$blk_date || !$blk_time) {
            echo json_encode(['success' => false, 'message' => 'Invalid parameters.']);
        } else {
            try {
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
                $chk = $pdo->prepare('SELECT id FROM resource_type_blocks WHERE resource_type_id=? AND block_date=? AND block_time=?');
                $chk->execute([$rt_id, $blk_date, $blk_time]);
                if ($chk->fetch()) {
                    $pdo->prepare('DELETE FROM resource_type_blocks WHERE resource_type_id=? AND block_date=? AND block_time=?')->execute([$rt_id, $blk_date, $blk_time]);
                    echo json_encode(['success' => true, 'blocked' => false, 'message' => 'Resource type slot unblocked.']);
                } else {
                    $pdo->prepare('INSERT INTO resource_type_blocks (resource_type_id, block_date, block_time, reason) VALUES (?,?,?,?)')->execute([$rt_id, $blk_date, $blk_time, $reason]);
                    echo json_encode(['success' => true, 'blocked' => true, 'message' => 'Resource type slot blocked.']);
                }
            } catch (Throwable $e) {
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
        }
        exit;
    }

    // Update resource type total count
    if ($action === 'set_resource_count') {
        $rt_id   = (int)($_POST['rt_id'] ?? 0);
        $count = (int)($_POST['count'] ?? 1);
        if ($rt_id <= 0 || $count < 1 || $count > 20) {
            echo json_encode(['success' => false, 'message' => 'Invalid count.']);
        } else {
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
                $pdo->prepare('UPDATE resource_types SET total_count=? WHERE id=?')->execute([$count, $rt_id]);
                echo json_encode(['success' => true, 'message' => 'Resource count updated to ' . $count . '.']);
            } catch (Throwable $e) {
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
        }
        exit;
    }
}

// Handle custom 30-min slot updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_slot_status') {
    $slot_date = $_POST['slot_date'] ?? '';
    $slot_time = $_POST['slot_time'] ?? '';
    $status = $_POST['status'] ?? '';
    
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $slot_date) && preg_match('/^\d{2}:\d{2}$/', $slot_time) && in_array($status, ['available', 'unavailable', 'closed'])) {
        $stmt = $pdo->prepare('INSERT INTO time_slot_status (slot_date, slot_time, status) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status)');
        if ($stmt->execute([$slot_date, $slot_time, $status])) {
            $success_message = "Slot at " . date("g:i A", strtotime($slot_time)) . " on $slot_date set to " . ucfirst($status) . ".";
        } else {
            $error_message = "Failed to update slot status.";
        }
    } else {
        $error_message = "Invalid slot update parameters.";
    }
}

// Handle bulk date status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bulk_update_date_status') {
    $slot_date = $_POST['slot_date'] ?? '';
    $status = $_POST['status'] ?? '';
    
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $slot_date) && in_array($status, ['available', 'unavailable', 'closed'])) {
        // Delete existing overrides for this day
        $pdo->prepare('DELETE FROM time_slot_status WHERE slot_date = ?')->execute([$slot_date]);
        
        if ($status === 'available') {
            // 'available' means restore default settings
            $formatted_start = date("g:i A", strtotime($business_hours_start));
            $formatted_end = date("g:i A", strtotime($business_hours_end));
            $success_message = "Date $slot_date reset to standard schedule ($formatted_start to $formatted_end available).";
        } else {
            // We need to insert exceptions for all 48 slots of the day
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare('INSERT INTO time_slot_status (slot_date, slot_time, status) VALUES (?, ?, ?)');
                for ($h = 0; $h < 24; $h++) {
                    for ($m = 0; $m < 60; $m += 30) {
                        $time_str = sprintf('%02d:%02d', $h, $m);
                        $stmt->execute([$slot_date, $time_str, $status]);
                    }
                }
                $pdo->commit();
                $success_message = "Entire day $slot_date marked as " . ($status === 'unavailable' ? 'Unavailable' : 'Closed') . ".";
            } catch (Throwable $e) {
                $pdo->rollBack();
                $error_message = "Failed to update entire day schedule: " . $e->getMessage();
            }
        }
    } else {
        $error_message = "Invalid bulk update parameters.";
    }
}

// Handle toggle blocked date
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_blocked_date') {
    $toggle_date = $_POST['blocked_date'] ?? '';
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $toggle_date)) {
        $exists = $pdo->prepare('SELECT id FROM blocked_dates WHERE blocked_date = ?');
        $exists->execute([$toggle_date]);
        if ($exists->fetch()) {
            $pdo->prepare('DELETE FROM blocked_dates WHERE blocked_date = ?')->execute([$toggle_date]);
            $success_message = 'Date unblocked: ' . $toggle_date;
        } else {
            $reason = trim($_POST['reason'] ?? 'Fully booked');
            $pdo->prepare('INSERT INTO blocked_dates (blocked_date, reason) VALUES (?, ?)')->execute([$toggle_date, $reason]);
            $success_message = 'Date marked as unavailable: ' . $toggle_date;
        }
    } else {
        $error_message = 'Invalid date.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'review_appointment') {

    $appointment_id = (int)($_POST['appointment_id'] ?? 0);

    $decision = (string)($_POST['decision'] ?? '');

    $allowed_decisions = ['Accepted', 'Denied'];



    if ($appointment_id <= 0 || !in_array($decision, $allowed_decisions, true)) {

        $error_message = 'Invalid appointment action.';

    } else {

        $update = $pdo->prepare('UPDATE appointments SET status = ? WHERE id = ?');

        if ($update->execute([$decision, $appointment_id])) {

            $success_message = 'Appointment updated.';

        } else {

            $error_message = 'Could not update appointment.';

        }

    }

}



$appointments = [];

$stats = [
    'total' => 0,
    'accepted' => 0,
    'denied' => 0,
];



try {

    $query = $pdo->query(

        'SELECT a.id, a.appointment_date, a.appointment_time, a.appointment_time_end, a.status, '

        . 'u.first_name, u.last_name, '

        . 's.name AS service_name, ss.name AS sub_service_name, si.name AS service_item_name, si.duration_minutes '

        . 'FROM appointments a '

        . 'JOIN users u ON u.id = a.user_id '

        . 'JOIN service_items si ON si.id = a.service_item_id '

        . 'JOIN sub_services ss ON ss.id = si.sub_service_id '

        . 'JOIN services s ON s.id = ss.service_id '

        . 'ORDER BY a.appointment_date DESC, a.appointment_time DESC'

    );

    $appointments = $query->fetchAll();



    foreach ($appointments as $appointment) {

        $stats['total']++;

        $status = strtolower($appointment['status'] ?? 'accepted');

        if ($status === 'accepted') {
            $stats['accepted']++;
        } elseif ($status === 'denied') {
            $stats['denied']++;
        }

    }

} catch (Throwable $e) {

    $error_message = 'Unable to load appointments right now.';

}

// Build appointment map keyed by date for calendar
$appt_by_date = [];
foreach ($appointments as $appt) {
    if (strtolower($appt['status'] ?? '') === 'accepted') {
        $d = $appt['appointment_date'] ?? '';
        if ($d) $appt_by_date[$d][] = $appt;
    }
}

// Fetch blocked dates
$blocked_dates_list = [];
try {
    $bd = $pdo->query('SELECT blocked_date, reason FROM blocked_dates ORDER BY blocked_date ASC');
    foreach ($bd->fetchAll() as $row) {
        $blocked_dates_list[$row['blocked_date']] = $row['reason'];
    }
} catch (Throwable $e) {}

// Fetch custom 30-min slot exception statuses
$time_slot_status_list = [];
try {
    $tss = $pdo->query('SELECT slot_date, slot_time, status FROM time_slot_status');
    foreach ($tss->fetchAll() as $row) {
        $time_slot_status_list[$row['slot_date']][$row['slot_time']] = $row['status'];
    }
} catch (Throwable $e) {}

// Fetch registered users
$registered_users = [];
try {
    $uq = $pdo->query('SELECT id, first_name, last_name, email, role, created_at FROM users ORDER BY created_at DESC');
    $registered_users = $uq->fetchAll();
} catch (Throwable $e) {}

// Slot manager data
$all_service_items = [];
try {
    $si_q = $pdo->query('
        SELECT si.id, si.name, ss.name AS sub_name, sv.name AS svc_name,
               2 AS capacity
        FROM service_items si
        JOIN sub_services ss ON si.sub_service_id = ss.id
        JOIN services sv ON ss.service_id = sv.id
        ORDER BY sv.name, ss.name, si.name
    ');
    $all_service_items = $si_q->fetchAll();
} catch (Throwable $e) {}

// Booking counts per item per date per 30-min slot (non-denied)
$booking_counts = []; // [date][item_id][HH:MM] = count
try {
    $bc_q = $pdo->query('
        SELECT a.appointment_date, a.service_item_id, a.appointment_time, COUNT(*) AS cnt
        FROM appointments a
        WHERE a.status != "Denied"
        GROUP BY a.appointment_date, a.service_item_id, a.appointment_time
    ');
    foreach ($bc_q->fetchAll() as $row) {
        $booking_counts[$row['appointment_date']][$row['service_item_id']][$row['appointment_time']] = (int)$row['cnt'];
    }
} catch (Throwable $e) {}

// Existing slot blocks
$admin_slot_blocks = []; // [date][item_id][HH:MM] = true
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
        $admin_slot_blocks[$row['block_date']][$row['service_item_id']][$row['block_time']] = true;
    }
} catch (Throwable $e) {}

// ── RESOURCE TYPES DATA ─────────────────────────────────────────────────────
$resource_types = [];
$resource_type_blocks = [];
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
    $rt_q = $pdo->query('SELECT id, name, description, total_count, color FROM resource_types ORDER BY name ASC');
    $resource_types = $rt_q->fetchAll();
    
    // Insert default resource types if none exist
    if (empty($resource_types)) {
        $pdo->exec("INSERT INTO resource_types (name, description, total_count, color) VALUES
            ('salon_chair', 'Salon Chair - for haircuts, styling, coloring', 3, '#8B7355'),
            ('nail_station', 'Nail Station - for manicure, pedicure, nail art', 2, '#D4A5A5'),
            ('therapy_bed', 'Therapy Bed - for massage, facials, body treatments', 2, '#9CAF88'),
            ('makeup_station', 'Makeup Station - for makeup services', 1, '#D8B4E2'),
            ('laser_room', 'Laser Room - for laser hair removal', 1, '#A8D8EA')");
        $rt_q = $pdo->query('SELECT id, name, description, total_count, color FROM resource_types ORDER BY name ASC');
        $resource_types = $rt_q->fetchAll();
    }
    
    // Fetch resource type blocks
    $resource_type_blocks = [];
    $rtb_q = $pdo->query('SELECT resource_type_id, block_date, block_time FROM resource_type_blocks ORDER BY block_date, block_time');
    foreach ($rtb_q->fetchAll() as $row) {
        $resource_type_blocks[$row['block_date']][(int)$row['resource_type_id']][$row['block_time']] = true;
    }
} catch (Throwable $e) {}

$js_resource_types    = json_encode($resource_types, JSON_HEX_TAG);
$js_resource_type_blocks = json_encode($resource_type_blocks, JSON_HEX_TAG);



function formatAppointmentTime($start, $end) {

    $start = trim((string)$start);

    $end = trim((string)$end);

    if ($start === '') {

        return '-';

    }

    if ($end === '' || $end === $start) {

        return $start;

    }

    return $start . ' - ' . $end;

}

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard - Lumiere Studio</title>

    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo filemtime('assets/css/style.css'); ?>">

    <link rel="stylesheet" href="assets/css/dashboard.css?v=5">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>

        .admin-dashboard {

            padding: 40px 8% 80px;

            background: #d1cbc7;

        }



        .admin-stats {

            display: grid;

            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));

            gap: 16px;

            margin-bottom: 28px;

        }



        .stat-card {

            background: rgba(255, 255, 255, 0.7);

            border-radius: 16px;

            padding: 18px 20px;

            border: 1px solid rgba(85, 78, 73, 0.15);

            box-shadow: 0 10px 24px rgba(85, 78, 73, 0.08);

        }



        .stat-card h4 {

            margin: 0 0 6px;

            color: #554e49;

            font-size: 14px;

            text-transform: uppercase;

            letter-spacing: 1px;

        }



        .stat-card span {

            font-size: 28px;

            color: #3e3530;

            font-weight: 700;

        }



        .table-card {

            background: rgba(255, 255, 255, 0.85);

            border-radius: 18px;

            padding: 22px;

            border: 1px solid rgba(85, 78, 73, 0.15);

            box-shadow: 0 12px 24px rgba(85, 78, 73, 0.08);

        }



        .table-card h2 {

            margin: 0 0 14px;

            color: #4f4641;

        }



        table {

            width: 100%;

            border-collapse: collapse;

        }



        th, td {

            text-align: left;

            padding: 12px 10px;

            border-bottom: 1px solid rgba(85, 78, 73, 0.15);

            font-size: 13px;

            color: #3e3530;

        }



        th {

            font-weight: 700;

            color: #5a514b;

        }



        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            box-shadow: 0 1px 3px rgba(0,0,0,0.02);
        }

        .status-accepted { 
            background: rgba(139, 168, 147, 0.15); 
            color: #405c48; 
        }

        .status-denied { 
            background: rgba(198, 81, 76, 0.12); 
            color: #a6423f; 
        }

        .role-admin {
            background: rgba(85, 78, 73, 0.15) !important;
            color: #554e49 !important;
        }

        .role-customer {
            background: rgba(216, 195, 165, 0.25) !important;
            color: #8c7355 !important;
        }

        .action-row {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn-action {
            border: 1px solid transparent;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            font-family: inherit;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .btn-accept { 
            background: rgba(93, 143, 112, 0.12); 
            border-color: rgba(93, 143, 112, 0.35); 
            color: #5d8f70; 
        }
        .btn-accept:hover {
            background: #5d8f70;
            border-color: #5d8f70;
            color: #fff;
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(93, 143, 112, 0.3);
        }

        .btn-deny { 
            background: rgba(198, 81, 76, 0.08); 
            border-color: rgba(198, 81, 76, 0.3); 
            color: #c6514c; 
        }
        .btn-deny:hover {
            background: #c6514c;
            border-color: #c6514c;
            color: #fff;
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(198, 81, 76, 0.25);
        }

        .btn-delete-user {
            background: transparent;
            border: none;
            color: #c6514c;
            font-size: 14px;
            cursor: pointer;
            padding: 6px;
            border-radius: 50%;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
        }
        .btn-delete-user:hover {
            background: rgba(198, 81, 76, 0.12);
            color: #a6423f;
            transform: scale(1.1);
        }
        .btn-delete-user:disabled {
            opacity: 0.3;
            cursor: not-allowed;
        }

        .inline-form { margin: 0; }



        /* ── Admin Calendar ────────────────────────────── */
        .calendar-panel {
            margin-top: 28px;
            background: rgba(255,255,255,0.72);
            border-radius: 18px;
            padding: 24px 28px;
            border: 1px solid rgba(85,78,73,0.15);
            box-shadow: 0 10px 24px rgba(85,78,73,0.08);
        }

        .calendar-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
        }

        .calendar-header h2 { margin: 0; color: #4f4641; }

        .section-toggle-btn {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            border: 1px solid rgba(85,78,73,0.18);
            background: #f8f5f2;
            color: #736b66;
            font-size: 12px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background 0.2s, transform 0.2s;
            flex-shrink: 0;
        }
        .section-toggle-btn:hover { background: #ede8e3; }
        .section-toggle-btn i { transition: transform 0.3s ease; }

        .calendar-nav-group { display: flex; align-items: center; gap: 10px; }

        .calendar-btn {
            border: none;
            border-radius: 999px;
            padding: 8px 16px;
            background: #736b66;
            color: #fff;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.2s;
        }
        .calendar-btn:hover { background: #5a514b; }
        .calendar-btn.outline {
            background: transparent;
            border: 1px solid #736b66;
            color: #736b66;
        }
        .calendar-btn.outline:hover { background: #f0ece8; }

        #cal-month-label {
            font-weight: 700;
            font-size: 16px;
            color: #4f4641;
            min-width: 160px;
            text-align: center;
        }

        .cal-legend {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            font-size: 12px;
            color: #6a625d;
            margin-bottom: 14px;
        }
        .cal-legend span { display: flex; align-items: center; gap: 5px; }
        .legend-dot {
            width: 10px; height: 10px; border-radius: 50%; display: inline-block;
        }
        .legend-dot.accepted { background: #4da373; }
        .legend-dot.blocked  { background: #c6514c; }

        .admin-cal-grid-header {
            display: grid;
            grid-template-columns: repeat(7,1fr);
            text-align: center;
            font-size: 12px;
            font-weight: 700;
            color: #8a7f7a;
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .admin-cal-grid {
            display: grid;
            grid-template-columns: repeat(7,1fr);
            gap: 6px;
        }

        .cal-cell {
            min-height: 90px;
            border-radius: 10px;
            padding: 8px 8px 6px;
            background: rgba(255,255,255,0.55);
            border: 1px solid rgba(85,78,73,0.1);
            cursor: pointer;
            transition: background 0.2s, border-color 0.2s;
            position: relative;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .cal-cell:hover { background: #f0ece8; border-color: #b0a8a3; }
        .cal-cell.today { border-color: #736b66; border-width: 2px; }
        .cal-cell.blocked-day {
            background: rgba(198,81,76,0.1);
            border-color: rgba(198,81,76,0.4);
        }
        .cal-cell.blocked-day .cal-day-num { color: #c6514c; }
        .cal-cell.empty { background: transparent; border-color: transparent; cursor: default; }
        .cal-cell.empty:hover { background: transparent; }

        .cal-day-num {
            font-size: 13px;
            font-weight: 700;
            color: #4a4440;
            line-height: 1;
        }

        .cal-busy-badge {
            position: absolute;
            top: 6px; right: 7px;
            font-size: 9px;
            font-weight: 700;
            background: #c6514c;
            color: #fff;
            border-radius: 4px;
            padding: 1px 5px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .appt-chip {
            font-size: 10px;
            border-radius: 6px;
            padding: 2px 6px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 100%;
            line-height: 1.5;
        }
        .appt-chip.accepted { background: rgba(77,163,115,0.2);  color: #2b6044; }
        .appt-chip.denied   { background: rgba(198,81,76,0.15);  color: #8a2d2a; }
        .appt-chip.more     { background: #eeebe8; color: #554e49; font-style: italic; }

        /* Day detail panel */
        .day-detail-panel {
            margin-top: 20px;
            background: rgba(255,255,255,0.9);
            border-radius: 14px;
            padding: 24px;
            border: 1px solid rgba(85,78,73,0.15);
            display: none;
            box-shadow: 0 15px 35px rgba(85,78,73,0.1);
        }
        .day-detail-panel.open { display: block; }

        .day-detail-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            border-bottom: 2px solid rgba(85,78,73,0.1);
            padding-bottom: 12px;
            flex-wrap: wrap;
            gap: 12px;
        }
        .day-detail-header h3 { margin: 0; color: #4f4641; font-size: 18px; font-weight: 700; }

        .day-detail-actions { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }

        /* Timeline Table Styling */
        .timeline-container {
            max-height: 500px;
            overflow-y: auto;
            border-radius: 12px;
            border: 1px solid rgba(85, 78, 73, 0.12);
            background: #fff;
            margin-top: 15px;
            box-shadow: 0 4px 20px rgba(85, 78, 73, 0.04);
        }
        .timeline-container::-webkit-scrollbar {
            width: 8px;
        }
        .timeline-container::-webkit-scrollbar-track {
            background: #f8f5f2;
        }
        .timeline-container::-webkit-scrollbar-thumb {
            background: #d8c3a5;
            border-radius: 4px;
        }
        .timeline-container::-webkit-scrollbar-thumb:hover {
            background: #bfa37a;
        }
        .timeline-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }
        .timeline-table th {
            position: sticky;
            top: 0;
            background: #554e49;
            color: #efe0c8;
            padding: 14px 18px;
            font-weight: 700;
            text-align: left;
            z-index: 2;
            letter-spacing: 0.03em;
            border-bottom: 2px solid rgba(216, 195, 165, 0.2);
        }
        .timeline-table td {
            padding: 12px 18px;
            border-bottom: 1px solid rgba(85, 78, 73, 0.06);
            vertical-align: middle;
        }
        .timeline-row {
            transition: all 0.2s ease;
        }
        .timeline-row:hover {
            background: rgba(216, 195, 165, 0.06) !important;
        }

        /* Timeline States & Colors */
        .timeline-row.state-available {
            background: #faf7f2;
        }
        .timeline-row.state-closed {
            background: #f3f0ec;
            color: #8a827c;
        }
        .timeline-row.state-unavailable {
            background: #fbf5f4;
        }
        .timeline-row.state-scheduled {
            background: rgba(139, 168, 147, 0.08) !important;
            border-left: 4px solid #8ba893;
        }

        /* Status Badge */
        .slot-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            box-shadow: 0 1px 3px rgba(0,0,0,0.02);
        }
        .badge-available { background: rgba(216, 195, 165, 0.25); color: #8c7355; }
        .badge-closed { background: rgba(115, 107, 102, 0.15); color: #736b66; }
        .badge-unavailable { background: rgba(198, 81, 76, 0.12); color: #a6423f; }
        .badge-scheduled { background: #8ba893; color: #fff; }

        /* Micro Actions in Timeline */
        .slot-actions {
            display: flex;
            gap: 6px;
        }
        .btn-mini-action {
            border: 1px solid transparent;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-family: inherit;
            transition: all 0.2s ease;
        }
        .btn-mini-available { 
            background: rgba(216, 195, 165, 0.15); 
            border-color: rgba(216, 195, 165, 0.4); 
            color: #8c7355; 
        }
        .btn-mini-available:hover { 
            background: #d8c3a5; 
            border-color: #d8c3a5; 
            color: #fff; 
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(216, 195, 165, 0.4);
        }
        .btn-mini-unavailable { 
            background: rgba(198, 81, 76, 0.08); 
            border-color: rgba(198, 81, 76, 0.3); 
            color: #c6514c; 
        }
        .btn-mini-unavailable:hover { 
            background: #c6514c; 
            border-color: #c6514c; 
            color: #fff; 
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(198, 81, 76, 0.3);
        }
        .btn-mini-closed { 
            background: rgba(115, 107, 102, 0.1); 
            border-color: rgba(115, 107, 102, 0.3); 
            color: #736b66; 
        }
        .btn-mini-closed:hover { 
            background: #736b66; 
            border-color: #736b66; 
            color: #fff; 
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(115, 107, 102, 0.3);
        }

        /* Green highlight for customer schedules on calendar cells */
        .cal-cell.scheduled-day {
            background: rgba(77, 163, 115, 0.12) !important;
            border-color: rgba(77, 163, 115, 0.4) !important;
        }
        .cal-cell.scheduled-day:hover {
            background: rgba(77, 163, 115, 0.2) !important;
        }
        .cal-cell.scheduled-day .cal-day-num {
            color: #2b6044 !important;
        }

        .booking-details-box {
            background: #fff;
            border-radius: 8px;
            padding: 8px 12px;
            border: 1px solid rgba(77, 163, 115, 0.3);
            margin-bottom: 6px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.03);
        }
        .booking-details-box:last-child {
            margin-bottom: 0;
        }
        .booking-client {
            font-weight: 700;
            color: #1e462d;
            font-size: 12px;
        }
        .booking-service {
            color: #4a6a56;
            font-size: 11px;
            margin-top: 2px;
        }

        /* Toast Notification Styling */
        .toast-container {
            position: fixed;
            top: 24px;
            right: 24px;
            z-index: 9999;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .toast {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(85, 78, 73, 0.15);
            box-shadow: 0 10px 30px rgba(85, 78, 73, 0.12);
            color: #3e3530;
            padding: 14px 20px;
            border-radius: 12px;
            font-size: 13px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 250px;
            max-width: 350px;
            transform: translateX(120%);
            transition: transform 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275), opacity 0.3s;
            opacity: 0;
        }
        .toast.show {
            transform: translateX(0);
            opacity: 1;
        }
        .toast-success {
            border-left: 4px solid #4da373;
        }
        .toast-success i {
            color: #4da373;
        }
        .toast-error {
            border-left: 4px solid #c6514c;
        }
        .toast-error i {
            color: #c6514c;
        }

        @media (max-width: 900px) {

            table { display: block; overflow-x: auto; }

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

                <h1 style="font-size: 36px;">Admin <span class="script-font" style="font-size: 48px;">dashboard</span></h1>

            </div>

        </div>

    </div>



    <div class="admin-dashboard">




        <div class="admin-stats">

            <div class="stat-card">

                <h4>Total Appointments</h4>

                <span><?php echo (int)$stats['total']; ?></span>

            </div>

            <div class="stat-card">
                <h4>Accepted</h4>
                <span><?php echo (int)$stats['accepted']; ?></span>

            </div>

            <div class="stat-card">

                <h4>Denied</h4>

                <span><?php echo (int)$stats['denied']; ?></span>

            </div>

            <div class="stat-card">

                <h4>Registered Users</h4>

                <span id="stat-registered-users-count"><?php echo count($registered_users); ?></span>

            </div>

        </div>



        <section class="table-card" id="all-appointments">

            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
                <h2 style="margin:0;">All Appointments</h2>
                <button type="button" class="section-toggle-btn" onclick="toggleSection('all-appointments-body','all-appointments-chevron')" title="Collapse / Expand">
                    <i class="fa-solid fa-chevron-up" id="all-appointments-chevron"></i>
                </button>
            </div>

            <div id="all-appointments-body">
            <table>

                <thead>

                    <tr>

                        <th>ID</th>

                        <th>Client</th>

                        <th>Service</th>

                        <th>Date</th>

                        <th>Time</th>

                        <th>Status</th>

                        <th>Action</th>

                    </tr>

                </thead>

                <tbody>

                    <?php if ($appointments): ?>

                        <?php 
                        $visible_appointments = array_slice($appointments, 0, 5);
                        foreach ($visible_appointments as $appointment): 
                        ?>

                            <?php

                                $client_name = trim(($appointment['first_name'] ?? '') . ' ' . ($appointment['last_name'] ?? ''));

                                $service_label = trim(($appointment['service_name'] ?? '') . ' - ' . ($appointment['sub_service_name'] ?? '') . ' - ' . ($appointment['service_item_name'] ?? ''));

                                $status = strtolower($appointment['status'] ?? 'accepted');
                                $status_class = ($status === 'denied') ? 'status-denied' : 'status-accepted';

                            ?>

                            <tr id="appt-row-<?php echo (int) $appointment['id']; ?>">

                                <td><?php echo (int) $appointment['id']; ?></td>

                                <td><?php echo htmlspecialchars($client_name !== '' ? $client_name : 'Unknown'); ?></td>

                                <td><?php echo htmlspecialchars(trim($service_label, ' -')); ?></td>

                                <td><?php echo htmlspecialchars($appointment['appointment_date'] ?? '-'); ?></td>

                                <td><?php echo htmlspecialchars(formatAppointmentTime($appointment['appointment_time'] ?? '', $appointment['appointment_time_end'] ?? '')); ?></td>

                                <td><span class="status-pill <?php echo $status_class; ?>"><?php echo htmlspecialchars(ucfirst($status)); ?></span></td>

                                <td>

                                    <div class="action-row">
                                        <?php if ($status !== 'denied'): ?>
                                            <form method="POST" class="inline-form">
                                                <input type="hidden" name="action" value="review_appointment">
                                                <input type="hidden" name="appointment_id" value="<?php echo (int) $appointment['id']; ?>">
                                                <input type="hidden" name="decision" value="Denied">
                                                <button type="submit" class="btn-action btn-deny"><i class="fa-solid fa-xmark"></i> Cancel</button>
                                            </form>
                                        <?php else: ?>
                                            <span style="color:#8a8076; font-size:11px; font-style:italic;">-</span>
                                        <?php endif; ?>
                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="7">No appointments yet.</td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>
            </div>

            <?php if (count($appointments) > 5): ?>
                <div style="text-align: center; margin-top: 20px;">
                    <button type="button" class="calendar-btn" id="btn-view-all-appointments" style="padding: 10px 28px; font-size: 13px; border-radius: 30px; cursor: pointer; transition: all 0.2s; background: #554e49; color: #fff; border: none; font-weight: 600;" onclick="openAppointmentsModal()">
                        <i class="fa-solid fa-calendar-check"></i> &nbsp;View All (<?php echo count($appointments); ?>)
                    </button>
                </div>

                <!-- All Appointments Modal -->
                <div id="appointments-modal" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.5); z-index:2000; align-items:center; justify-content:center; backdrop-filter:blur(4px);">
                    <div style="background:#f8f5f2; border-radius:18px; width:90%; max-width:900px; max-height:80vh; overflow:hidden; display:flex; flex-direction:column; box-shadow:0 20px 60px rgba(0,0,0,0.25); border: 1px solid rgba(85,78,73,0.1);">
                        <div style="padding:20px 24px; border-bottom:1px solid rgba(85,78,73,0.15); display:flex; align-items:center; justify-content:space-between;">
                            <h3 style="margin:0; font-size:17px; color:#3e3530; font-weight:700; display:flex; align-items:center; gap:8px;">
                                <i class="fa-solid fa-calendar-check" style="color:#736b66;"></i>
                                All Appointments (<span id="modal-appointments-count"><?php echo count($appointments); ?></span>)
                            </h3>
                            <button onclick="closeAppointmentsModal()" style="background:none; border:none; font-size:20px; color:#736b66; cursor:pointer; width:32px; height:32px; border-radius:50%; display:flex; align-items:center; justify-content:center; transition:background 0.2s;" onmouseover="this.style.background='rgba(0,0,0,0.04)';" onmouseout="this.style.background='transparent';">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </div>
                        <div style="padding:24px; overflow-y:auto; flex:1;">
                            <table style="width:100%; border-collapse:collapse;">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Client</th>
                                        <th>Service</th>
                                        <th>Date</th>
                                        <th>Time</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($appointments as $appointment): ?>
                                        <?php
                                            $client_name = trim(($appointment['first_name'] ?? '') . ' ' . ($appointment['last_name'] ?? ''));
                                            $service_label = trim(($appointment['service_name'] ?? '') . ' - ' . ($appointment['sub_service_name'] ?? '') . ' - ' . ($appointment['service_item_name'] ?? ''));
                                            $status = strtolower($appointment['status'] ?? 'accepted');
                                            $status_class = ($status === 'denied') ? 'status-denied' : 'status-accepted';
                                        ?>
                                        <tr id="modal-appt-row-<?php echo (int) $appointment['id']; ?>">
                                            <td><?php echo (int) $appointment['id']; ?></td>
                                            <td><?php echo htmlspecialchars($client_name !== '' ? $client_name : 'Unknown'); ?></td>
                                            <td><?php echo htmlspecialchars(trim($service_label, ' -')); ?></td>
                                            <td><?php echo htmlspecialchars($appointment['appointment_date'] ?? '-'); ?></td>
                                            <td><?php echo htmlspecialchars(formatAppointmentTime($appointment['appointment_time'] ?? '', $appointment['appointment_time_end'] ?? '')); ?></td>
                                            <td><span class="status-pill <?php echo $status_class; ?>"><?php echo htmlspecialchars(ucfirst($status)); ?></span></td>
                                            <td>
                                                <div class="action-row">
                                                    <?php if ($status !== 'denied'): ?>
                                                        <form method="POST" class="inline-form">
                                                            <input type="hidden" name="action" value="review_appointment">
                                                            <input type="hidden" name="appointment_id" value="<?php echo (int) $appointment['id']; ?>">
                                                            <input type="hidden" name="decision" value="Denied">
                                                            <button type="submit" class="btn-action btn-deny"><i class="fa-solid fa-xmark"></i> Cancel</button>
                                                        </form>
                                                    <?php else: ?>
                                                        <span style="color:#8a8076; font-size:11px; font-style:italic;">-</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <script>
                    function openAppointmentsModal() {
                        document.getElementById('appointments-modal').style.display = 'flex';
                    }
                    function closeAppointmentsModal() {
                        document.getElementById('appointments-modal').style.display = 'none';
                    }
                </script>
            <?php endif; ?>

        </section>



        <section class="table-card" id="registered-users" style="margin-top: 28px;">

            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
                <h2 style="margin:0;">Registered Users</h2>
                <button type="button" class="section-toggle-btn" onclick="toggleSection('registered-users-body','registered-users-chevron')" title="Collapse / Expand">
                    <i class="fa-solid fa-chevron-up" id="registered-users-chevron"></i>
                </button>
            </div>

            <div id="registered-users-body">
            <table>

                <thead>

                    <tr>

                        <th>ID</th>

                        <th>Name</th>

                        <th>Email</th>

                        <th>Role</th>

                        <th>Joined</th>

                        <th>Action</th>

                    </tr>

                </thead>

                <tbody>

                    <?php if ($registered_users): ?>

                        <?php 
                        $visible_users = array_slice($registered_users, 0, 5);
                        foreach ($visible_users as $u): 
                            $full_name  = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
                            $role_label = ucfirst($u['role'] ?? 'customer');
                            $role_color = ($u['role'] ?? '') === 'admin' ? '#554e49' : '#4a4440';
                            $joined     = !empty($u['created_at']) ? date('M j, Y', strtotime($u['created_at'])) : '-';
                        ?>

                            <tr id="user-row-<?php echo (int)$u['id']; ?>">

                                <td><?php echo (int)$u['id']; ?></td>

                                <td><?php echo htmlspecialchars($full_name ?: 'Unknown'); ?></td>

                                <td><?php echo htmlspecialchars($u['email'] ?? '-'); ?></td>

                                <td>
                                    <span class="status-pill <?php echo $role_label === 'Admin' ? 'role-admin' : 'role-customer'; ?>">
                                        <?php echo htmlspecialchars($role_label); ?>
                                    </span>
                                </td>

                                <td><?php echo htmlspecialchars($joined); ?></td>

                                <td>
                                    <?php if (($u['role'] ?? 'customer') === 'customer'): ?>
                                        <button type="button" class="btn-delete-user" onclick="deleteUser(<?php echo (int)$u['id']; ?>, this)" title="Delete Customer">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    <?php else: ?>
                                        <span style="color:#8a8076; font-size:11px; font-style:italic;">-</span>
                                    <?php endif; ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr><td colspan="6">No users found.</td></tr>

                    <?php endif; ?>

                </tbody>

            </table>
            </div>

            <?php if (count($registered_users) > 5): ?>
                <div style="text-align: center; margin-top: 20px;">
                    <button type="button" class="calendar-btn" id="btn-view-all-users" style="padding: 10px 28px; font-size: 13px; border-radius: 30px; cursor: pointer; transition: all 0.2s; background: #554e49; color: #fff; border: none; font-weight: 600;" onclick="openUsersModal()">
                        <i class="fa-solid fa-users"></i> &nbsp;View All (<?php echo count($registered_users); ?>)
                    </button>
                </div>

                <!-- Registered Users Modal -->
                <div id="users-modal" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.5); z-index:2000; align-items:center; justify-content:center; backdrop-filter:blur(4px);">
                    <div style="background:#f8f5f2; border-radius:18px; width:90%; max-width:760px; max-height:80vh; overflow:hidden; display:flex; flex-direction:column; box-shadow:0 20px 60px rgba(0,0,0,0.25); border: 1px solid rgba(85,78,73,0.1);">
                        <div style="padding:20px 24px; border-bottom:1px solid rgba(85,78,73,0.15); display:flex; align-items:center; justify-content:space-between;">
                            <h3 style="margin:0; font-size:17px; color:#3e3530; font-weight:700; display:flex; align-items:center; gap:8px;">
                                <i class="fa-solid fa-users" style="color:#736b66;"></i>
                                Registered Users (<span id="modal-users-count"><?php echo count($registered_users); ?></span>)
                            </h3>
                            <button onclick="closeUsersModal()" style="background:none; border:none; font-size:20px; color:#736b66; cursor:pointer; width:32px; height:32px; border-radius:50%; display:flex; align-items:center; justify-content:center; transition:background 0.2s;" onmouseover="this.style.background='rgba(0,0,0,0.04)';" onmouseout="this.style.background='transparent';">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </div>
                        <div style="padding:24px; overflow-y:auto; flex:1;">
                            <table style="width:100%; border-collapse:collapse;">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Role</th>
                                        <th>Joined</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($registered_users as $u): ?>
                                        <?php
                                            $full_name  = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
                                            $role_label = ucfirst($u['role'] ?? 'customer');
                                            $role_color = ($u['role'] ?? '') === 'admin' ? '#554e49' : '#4a4440';
                                            $joined     = !empty($u['created_at']) ? date('M j, Y', strtotime($u['created_at'])) : '-';
                                        ?>
                                        <tr id="modal-user-row-<?php echo (int)$u['id']; ?>">
                                            <td><?php echo (int)$u['id']; ?></td>
                                            <td><?php echo htmlspecialchars($full_name ?: 'Unknown'); ?></td>
                                            <td><?php echo htmlspecialchars($u['email'] ?? '-'); ?></td>
                                            <td>
                                                <span class="status-pill <?php echo $role_label === 'Admin' ? 'role-admin' : 'role-customer'; ?>">
                                                    <?php echo htmlspecialchars($role_label); ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($joined); ?></td>
                                            <td>
                                                <?php if (($u['role'] ?? 'customer') === 'customer'): ?>
                                                    <button type="button" class="btn-delete-user" onclick="deleteUser(<?php echo (int)$u['id']; ?>, this)" title="Delete Customer">
                                                        <i class="fa-solid fa-trash"></i>
                                                    </button>
                                                <?php else: ?>
                                                    <span style="color:#8a8076; font-size:11px; font-style:italic;">-</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <script>
                    function openUsersModal() {
                        document.getElementById('users-modal').style.display = 'flex';
                    }
                    function closeUsersModal() {
                        document.getElementById('users-modal').style.display = 'none';
                    }
                </script>
            <?php endif; ?>

        </section>

        <section class="calendar-panel" id="calendarPanel">

            <div class="calendar-header">
                <h2>Appointments Calendar</h2>
                <div class="calendar-nav-group">
                    <button type="button" class="calendar-btn outline" onclick="changeAdminMonth(-1)">&#8249;</button>
                    <span id="cal-month-label"></span>
                    <button type="button" class="calendar-btn outline" onclick="changeAdminMonth(1)">&#8250;</button>
                    <button type="button" class="calendar-btn" id="calendarFullscreenBtn" onclick="toggleCalendarFullscreen()">
                        <i class="fa-solid fa-expand"></i>
                    </button>
                    <button type="button" class="section-toggle-btn" onclick="toggleSection('calendar-panel-body','calendar-chevron')" title="Collapse / Expand" style="background:#f0ece8;border-color:rgba(85,78,73,0.25);">
                        <i class="fa-solid fa-chevron-up" id="calendar-chevron"></i>
                    </button>
                </div>
            </div>

            <div id="calendar-panel-body">
            <div class="cal-legend">
                <span><i class="legend-dot accepted"></i> Accepted</span>
                <span><i class="legend-dot blocked"></i> Blocked / Unavailable</span>
            </div>

            <div class="admin-cal-grid-header">
                <div>Sun</div><div>Mon</div><div>Tue</div><div>Wed</div><div>Thu</div><div>Fri</div><div>Sat</div>
            </div>
            <div class="admin-cal-grid" id="admin-cal-grid"></div>

            <!-- Day detail panel -->
            <div class="day-detail-panel" id="day-detail-panel">
                <div class="day-detail-header" style="border-bottom:1px solid rgba(85,78,73,0.12); padding-bottom:16px;">
                    <h3 id="detail-date-label" style="font-family:'Outfit',sans-serif; color:#554e49; font-weight:700; font-size:22px;"></h3>
                    <div class="day-detail-actions">
                        <!-- Bulk action buttons -->
                        <form method="POST" style="display:inline;" onsubmit="handleTimelineFormSubmit(event, 'bulk_update_date_status', document.getElementById('bulk-date-available').value, null, 'available')">
                            <input type="hidden" name="action" value="bulk_update_date_status">
                            <input type="hidden" name="slot_date" id="bulk-date-available" value="">
                            <input type="hidden" name="status" value="available">
                            <button type="submit" class="calendar-btn outline" style="font-size:12px; border-color:#d8c3a5; color:#8c7355; background:rgba(216,195,165,0.08); font-weight:700; border-radius:20px; padding:8px 16px; transition:all 0.2s ease;" onmouseover="this.style.background='#d8c3a5'; this.style.color='#fff';" onmouseout="this.style.background='rgba(216,195,165,0.08)'; this.style.color='#8c7355';">
                                <i class="fa-solid fa-rotate-left" style="margin-right:4px;"></i> Set Default (<?php echo date("g:a", strtotime($business_hours_start)) . "-" . date("g:a", strtotime($business_hours_end)); ?> Available)
                            </button>
                        </form>
                        <form method="POST" style="display:inline;" onsubmit="handleTimelineFormSubmit(event, 'bulk_update_date_status', document.getElementById('bulk-date-closed').value, null, 'closed')">
                            <input type="hidden" name="action" value="bulk_update_date_status">
                            <input type="hidden" name="slot_date" id="bulk-date-closed" value="">
                            <input type="hidden" name="status" value="closed">
                            <button type="submit" class="calendar-btn outline" style="font-size:12px; border-color:#736b66; color:#554e49; background:rgba(115,107,102,0.08); font-weight:700; border-radius:20px; padding:8px 16px; transition:all 0.2s ease;" onmouseover="this.style.background='#736b66'; this.style.color='#fff';" onmouseout="this.style.background='rgba(115,107,102,0.08)'; this.style.color='#554e49';">
                                <i class="fa-solid fa-circle-xmark" style="margin-right:4px;"></i> Close All Day
                            </button>
                        </form>
                        <form method="POST" style="display:inline;" onsubmit="handleTimelineFormSubmit(event, 'bulk_update_date_status', document.getElementById('bulk-date-unavailable').value, null, 'unavailable')">
                            <input type="hidden" name="action" value="bulk_update_date_status">
                            <input type="hidden" name="slot_date" id="bulk-date-unavailable" value="">
                            <input type="hidden" name="status" value="unavailable">
                            <button type="submit" class="calendar-btn outline" style="font-size:12px; border-color:#c6514c; color:#a6423f; background:rgba(198,81,76,0.05); font-weight:700; border-radius:20px; padding:8px 16px; transition:all 0.2s ease;" onmouseover="this.style.background='#c6514c'; this.style.color='#fff';" onmouseout="this.style.background='rgba(198,81,76,0.05)'; this.style.color='#a6423f';">
                                <i class="fa-solid fa-ban" style="margin-right:4px;"></i> Set All Day Unavailable
                            </button>
                        </form>
                        <button type="button" class="calendar-btn" onclick="closeDetailPanel()" style="font-size:12px; background:#554e49; color:#efe0c8; font-weight:700; border-radius:20px; padding:8px 16px; border:none; transition:all 0.2s ease;" onmouseover="this.style.background='#d8c3a5'; this.style.color='#554e49';" onmouseout="this.style.background='#554e49'; this.style.color='#efe0c8';">Close</button>
                    </div>
                </div>
                
                <!-- 24-Hour Timeline Table -->
                <div class="timeline-container">
                    <table class="timeline-table">
                        <thead>
                            <tr>
                                <th style="width: 20%;">Time Slot</th>
                                <th style="width: 15%;">Status</th>
                                <th style="width: 30%;">Scheduled Details</th>
                                <th style="width: 20%;">Resource Slots</th>
                                <th style="width: 15%;">Change Status</th>
                            </tr>
                        </thead>
                        <tbody id="timeline-slots-body">
                            <!-- Slots will be rendered here dynamically via JS -->
                        </tbody>
                    </table>
                </div>

                <!-- Resource Configuration (always visible at bottom) -->
                <div style="margin-top: 28px; padding-top: 20px; border-top: 1px solid rgba(85,78,73,0.12);">
                    <h4 style="margin:0 0 16px 0; font-size:15px; color:#554e49; display:flex; align-items:center; gap:8px; font-family:'Outfit',sans-serif; font-weight:700;">
                        <i class="fa-solid fa-gear" style="color:#bfa37a;"></i>
                        Resource Configuration
                        <span style="font-size:12px; font-weight:400; color:#8a8076;">(manage resource counts)</span>
                    </h4>
                    <div style="background:#faf8f6; border-radius:16px; padding:18px; border:1px solid rgba(216,195,165,0.25);">
                        <div style="display:flex; flex-wrap:wrap; gap:16px;" id="day-resource-config">
                            <?php foreach ($resource_types as $rt): ?>
                                <div style="display:flex; align-items:center; gap:10px; background:#fff; padding:10px 16px; border-radius:14px; border:1px solid rgba(85,78,73,0.08); box-shadow: 0 4px 12px rgba(85,78,73,0.02); transition: all 0.2s ease;" onmouseover="this.style.borderColor='rgba(216,195,165,0.6)';" onmouseout="this.style.borderColor='rgba(85,78,73,0.08)';">
                                    <span style="width:10px; height:10px; border-radius:50%; background:<?php echo htmlspecialchars($rt['color']); ?>; box-shadow: 0 0 0 3px rgba(<?php 
                                        // Convert hex to rgb for a soft glowing border matching the resource's color
                                        list($r, $g, $b) = sscanf($rt['color'], "#%02x%02x%02x");
                                        echo "$r, $g, $b, 0.15";
                                    ?>);"></span>
                                    <span style="font-size:12.5px; font-weight:700; color:#4a4440; font-family:'Outfit',sans-serif;"><?php echo htmlspecialchars($rt['name']); ?></span>
                                    <input type="number" id="day-rt-count-<?php echo $rt['id']; ?>" value="<?php echo (int)$rt['total_count']; ?>" min="1" max="20" 
                                        style="width:50px; padding:5px 8px; border-radius:8px; border:1px solid rgba(216,195,165,0.5); font-family:inherit; font-size:12px; font-weight:700; color:#554e49; text-align:center; outline:none; transition: border-color 0.2s;" onfocus="this.style.borderColor='#bfa37a'">
                                    <button onclick="saveResourceCount(<?php echo $rt['id']; ?>, 'day-')" 
                                        style="padding:6px 14px; border-radius:20px; border:none; background:#554e49; color:#efe0c8; font-size:11px; font-weight:700; cursor:pointer; font-family:inherit; transition: all 0.2s ease;" onmouseover="this.style.background='#d8c3a5'; this.style.color='#554e49'; this.style.transform='translateY(-1px)';" onmouseout="this.style.background='#554e49'; this.style.color='#efe0c8'; this.style.transform='none';">
                                        Save
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

            </div>
        </section>

        <!-- Resource Modal -->
        <div id="resource-modal" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.5); z-index:2000; align-items:center; justify-content:center;">
            <div style="background:#f8f5f2; border-radius:16px; width:90%; max-width:600px; max-height:80vh; overflow:auto; box-shadow:0 20px 60px rgba(0,0,0,0.3);">
                <div style="padding:20px 24px; border-bottom:1px solid rgba(85,78,73,0.15); display:flex; align-items:center; justify-content:space-between;">
                    <h3 style="margin:0; font-size:18px; color:#3e3530;">
                        <i class="fa-solid fa-chair" style="color:#736b66; margin-right:8px;"></i>
                        Configure Resources - <span id="resource-modal-datetime"></span>
                    </h3>
                    <button onclick="closeResourceModal()" style="background:none; border:none; font-size:20px; color:#736b66; cursor:pointer;">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                <div style="padding:24px;">
                    <p style="color:#8a8076; font-size:13px; margin:0 0 20px 0;">
                        Block or unblock individual resources for this time slot. When all resources are blocked, customers cannot book any service using that resource type.
                    </p>
                    <div id="resource-modal-content"></div>
                </div>
            </div>
        </div>

        <!-- Bookings Modal -->
        <div id="bookings-modal" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.5); z-index:2000; align-items:center; justify-content:center; backdrop-filter:blur(4px);">
            <div style="background:#f8f5f2; border-radius:18px; width:90%; max-width:520px; max-height:80vh; overflow:auto; box-shadow:0 20px 60px rgba(0,0,0,0.25); border: 1px solid rgba(85,78,73,0.1);">
                <div style="padding:20px 24px; border-bottom:1px solid rgba(85,78,73,0.15); display:flex; align-items:center; justify-content:space-between;">
                    <h3 style="margin:0; font-size:17px; color:#3e3530; font-weight:700; display:flex; align-items:center; gap:8px;">
                        <i class="fa-solid fa-calendar-check" style="color:#736b66;"></i>
                        Bookings List - <span id="bookings-modal-datetime" style="font-weight:500; color:#776b64;"></span>
                    </h3>
                    <button onclick="closeBookingsModal()" style="background:none; border:none; font-size:20px; color:#736b66; cursor:pointer; width:32px; height:32px; border-radius:50%; display:flex; align-items:center; justify-content:center; transition:background 0.2s;" onmouseover="this.style.background='rgba(0,0,0,0.04)';" onmouseout="this.style.background='transparent';">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                <div style="padding:24px;">
                    <div id="bookings-modal-content" style="display:flex; flex-direction:column; gap:12px;"></div>
                </div>
            </div>
        </div>

        <?php
        // Encode data for JS
        $js_appt_data        = json_encode($appt_by_date, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);
        $js_blocked          = json_encode(array_keys($blocked_dates_list), JSON_HEX_TAG);
        $js_blocked_map      = json_encode($blocked_dates_list, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);
        $js_time_slot_status = json_encode($time_slot_status_list, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);
        ?>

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
        // ── Nav dropdown close on link click ────────────────────────────────
        (function () {
            var nav = document.getElementById('adminNav');
            if (!nav) return;
            nav.querySelectorAll('a').forEach(function (link) {
                link.addEventListener('click', function () { nav.removeAttribute('open'); });
            });
        })();

        // ── Appointment & blocked data from PHP ─────────────────────────────
        const APPT_DATA   = <?php echo $js_appt_data; ?>;
        const BLOCKED_ARR = <?php echo $js_blocked; ?>;
        const BLOCKED_MAP = <?php echo $js_blocked_map; ?>;
        const TIME_SLOT_STATUS = <?php echo $js_time_slot_status; ?>;

        let adminCal = new Date();
        adminCal.setDate(1);

        const MONTH_NAMES = ["January","February","March","April","May","June","July","August","September","October","November","December"];

        function pad(n) { return String(n).padStart(2,'0'); }

        function renderAdminCalendar() {
            const year  = adminCal.getFullYear();
            const month = adminCal.getMonth();
            document.getElementById('cal-month-label').textContent = MONTH_NAMES[month] + ' ' + year;

            const grid     = document.getElementById('admin-cal-grid');
            const firstDay = new Date(year, month, 1).getDay();
            const daysInMonth = new Date(year, month + 1, 0).getDate();
            const todayStr = new Date().toISOString().slice(0,10);

            grid.innerHTML = '';

            for (let i = 0; i < firstDay; i++) {
                const empty = document.createElement('div');
                empty.className = 'cal-cell empty';
                grid.appendChild(empty);
            }

            for (let d = 1; d <= daysInMonth; d++) {
                const dateStr  = year + '-' + pad(month+1) + '-' + pad(d);
                const appts    = APPT_DATA[dateStr] || [];
                const isBlocked = BLOCKED_ARR.includes(dateStr);
                const hasAppts  = appts.length > 0;

                const cell = document.createElement('div');
                cell.className = 'cal-cell' +
                    (dateStr === todayStr ? ' today' : '') +
                    (isBlocked ? ' blocked-day' : '') +
                    (hasAppts ? ' scheduled-day' : '');
                cell.onclick = function() { openDetailPanel(dateStr); };

                // Day number
                const num = document.createElement('div');
                num.className = 'cal-day-num';
                num.textContent = d;
                cell.appendChild(num);

                // Busy badge
                if (isBlocked) {
                    const badge = document.createElement('span');
                    badge.className = 'cal-busy-badge';
                    badge.textContent = 'Busy';
                    cell.appendChild(badge);
                }

                // Appointment chips (max 3, then "+N more")
                const MAX_CHIPS = 3;
                appts.slice(0, MAX_CHIPS).forEach(function(a) {
                    const chip = document.createElement('div');
                    const st   = (a.status || 'accepted').toLowerCase();
                    chip.className = 'appt-chip ' + st;
                    chip.textContent = (a.appointment_time || '') + ' ' + (a.first_name || '') + ' ' + (a.last_name || '');
                    cell.appendChild(chip);
                });

                if (appts.length > MAX_CHIPS) {
                    const more = document.createElement('div');
                    more.className = 'appt-chip more';
                    more.textContent = '+' + (appts.length - MAX_CHIPS) + ' more';
                    cell.appendChild(more);
                }

                grid.appendChild(cell);
            }
        }

        function changeAdminMonth(dir) {
            adminCal.setMonth(adminCal.getMonth() + dir);
            renderAdminCalendar();
            closeDetailPanel();
        }

        // Parse time strings in various formats to minutes since midnight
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

        // Format 24h hours/minutes into clean 12h label
        function formatSlotTimeLabel(h, m) {
            let startHour = h;
            let startAmPm = startHour >= 12 ? 'PM' : 'AM';
            let displayStartHour = startHour % 12 === 0 ? 12 : startHour % 12;
            let startStr = pad(displayStartHour) + ':' + pad(m) + ' ' + startAmPm;
            
            let nextM = m + 30;
            let nextH = h;
            if (nextM >= 60) {
                nextM = 0;
                nextH = (h + 1) % 24;
            }
            let endAmPm = nextH >= 12 ? 'PM' : 'AM';
            let displayEndHour = nextH % 12 === 0 ? 12 : nextH % 12;
            let endStr = pad(displayEndHour) + ':' + pad(nextM) + ' ' + endAmPm;
            
            return startStr + ' - ' + endStr;
        }

        // ── Day detail panel with 24-Hour Timeline ──────────────────────────
        function openDetailPanel(dateStr) {
            const panel = document.getElementById('day-detail-panel');
            const label = document.getElementById('detail-date-label');
            const tbody = document.getElementById('timeline-slots-body');

            // Bulk actions date inputs setup
            document.getElementById('bulk-date-available').value = dateStr;
            document.getElementById('bulk-date-closed').value = dateStr;
            document.getElementById('bulk-date-unavailable').value = dateStr;

            const [y,m,d] = dateStr.split('-');
            label.textContent = MONTH_NAMES[parseInt(m)-1] + ' ' + parseInt(d) + ', ' + y;

            const appts = APPT_DATA[dateStr] || [];
            const overrides = TIME_SLOT_STATUS[dateStr] || {};

            tbody.innerHTML = '';

            // Generate 48 slots (every 30 mins)
            for (let h = 0; h < 24; h++) {
                for (let min = 0; min < 60; min += 30) {
                    const timeStr = pad(h) + ':' + pad(min);
                    const slotStart = h * 60 + min;
                    const slotEnd = slotStart + 30;

                    // 1. Determine base status
                    // Default business hours dynamically configured by admin
                    const defaultStartMins = <?php
                        list($sh, $sm) = explode(':', $business_hours_start);
                        echo ((int)$sh * 60 + (int)$sm);
                    ?>;
                    const defaultEndMins = <?php
                        list($eh, $em) = explode(':', $business_hours_end);
                        echo ((int)$eh * 60 + (int)$em);
                    ?>;
                    let status = (slotStart >= defaultStartMins && slotStart < defaultEndMins) ? 'available' : 'closed';
                    
                    // Apply database status overrides if present
                    if (overrides[timeStr]) {
                        status = overrides[timeStr];
                    }

                    // 2. Check for customer scheduled appointments overlapping this slot
                    const overlappingAppts = appts.filter(function(a) {
                        const apptStart = parseTimeToMinutes(a.appointment_time);
                        const apptDuration = parseInt(a.duration_minutes) || 30;
                        const apptEnd = a.appointment_time_end ? parseTimeToMinutes(a.appointment_time_end) : (apptStart + apptDuration);
                        return slotStart < apptEnd && slotEnd > apptStart;
                    });

                    const isScheduled = overlappingAppts.length > 0;

                    // 3. Render row
                    const tr = document.createElement('tr');
                    tr.className = 'timeline-row ' + (isScheduled ? 'state-scheduled' : 'state-' + status);

                    // Slot column
                    const tdSlot = document.createElement('td');
                    tdSlot.style.fontWeight = '700';
                    tdSlot.style.color = '#554e49';
                    tdSlot.textContent = formatSlotTimeLabel(h, min);
                    tr.appendChild(tdSlot);

                    // Status column
                    const tdStatus = document.createElement('td');
                    let badgeHtml = '';
                    if (isScheduled) {
                        badgeHtml = '<span class="slot-badge badge-scheduled"><i class="fa-solid fa-calendar-check"></i> Booked</span>';
                    } else if (status === 'available') {
                        badgeHtml = '<span class="slot-badge badge-available"><i class="fa-solid fa-circle-check"></i> Available</span>';
                    } else if (status === 'closed') {
                        badgeHtml = '<span class="slot-badge badge-closed"><i class="fa-solid fa-circle-xmark"></i> Closed</span>';
                    } else {
                        badgeHtml = '<span class="slot-badge badge-unavailable"><i class="fa-solid fa-ban"></i> Blocked</span>';
                    }
                    tdStatus.innerHTML = badgeHtml;
                    tr.appendChild(tdStatus);

                    // Scheduled Details column
                    const tdDetails = document.createElement('td');
                    if (isScheduled) {
                        const btnCount = document.createElement('button');
                        btnCount.className = 'bookings-preview-btn';
                        btnCount.style.cssText = 'display:inline-flex; align-items:center; gap:8px; padding:8px 16px; border-radius:20px; border:none; background:#554e49; color:#efe0c8; font-weight:700; font-size:12px; cursor:pointer; font-family:inherit; transition:all 0.2s; box-shadow:0 2px 6px rgba(85,78,73,0.1);';
                        btnCount.onmouseover = function() { btnCount.style.background='#d8c3a5'; btnCount.style.color='#554e49'; btnCount.style.transform='translateY(-1px)'; };
                        btnCount.onmouseout = function() { btnCount.style.background='#554e49'; btnCount.style.color='#efe0c8'; btnCount.style.transform='none'; };
                        btnCount.onclick = function() { openBookingsModal(dateStr, timeStr, slotStart, slotEnd); };
                        
                        btnCount.innerHTML = `<i class="fa-solid fa-calendar-days" style="font-size:13px;"></i> ${overlappingAppts.length} Booking${overlappingAppts.length > 1 ? 's' : ''} (View)`;
                        tdDetails.appendChild(btnCount);
                    } else {
                        if (status === 'available') {
                            tdDetails.innerHTML = '<span style="color:#8a8480; font-style:italic;">No bookings</span>';
                        } else if (status === 'closed') {
                            tdDetails.innerHTML = '<span style="color:#8a8480; font-style:italic;">Closed</span>';
                        } else {
                            tdDetails.innerHTML = '<span style="color:#c6514c; font-style:italic;">Blocked / Unavailable</span>';
                        }
                    }
                    tr.appendChild(tdDetails);

                    // Resource Slots column
                    const tdResources = document.createElement('td');
                    const dayBlocks = RT_BLOCKS[dateStr] || {};
                    let blockedCount = 0;
                    let totalResources = RT_TYPES.length;
                    
                    RT_TYPES.forEach(function(rt) {
                        if (dayBlocks[rt.id] && dayBlocks[rt.id][timeStr]) {
                            blockedCount++;
                        }
                    });
                    
                    const allBlocked = blockedCount === totalResources && totalResources > 0;
                    const someBlocked = blockedCount > 0 && blockedCount < totalResources;
                    
                    let resourceHtml = '<div style="display:inline-flex; align-items:center; gap:8px; cursor:pointer; padding:4px 8px; border-radius:6px; transition:all 0.15s;" onmouseover="this.style.background=\'rgba(216,195,165,0.12)\'" onmouseout="this.style.background=\'none\'" onclick="openResourceModal(\'' + dateStr + '\', \'' + timeStr + '\')" title="Click to configure resources">';
                    if (totalResources === 0) {
                        resourceHtml += '<span style="color:#8a8480; font-size:12px; font-style:italic;">No resources</span>';
                    } else if (allBlocked || status === 'unavailable' || status === 'closed') {
                        resourceHtml += '<span style="color:#c6514c; font-size:12px; font-weight:600;"><i class="fa-solid fa-ban"></i> All Blocked</span>';
                    } else if (someBlocked) {
                        resourceHtml += '<span style="color:#8c7355; font-size:12px; font-weight:600;"><i class="fa-solid fa-circle-exclamation"></i> ' + blockedCount + '/' + totalResources + ' Blocked</span>';
                    } else {
                        resourceHtml += '<span style="color:#5d8f70; font-size:12px; font-weight:600;"><i class="fa-solid fa-circle-check"></i> All Available</span>';
                    }
                    resourceHtml += '<i class="fa-solid fa-gear" style="color:#bfa37a; font-size:11px; margin-left:2px;"></i></div>';
                    tdResources.innerHTML = resourceHtml;
                    tr.appendChild(tdResources);

                    // Actions column
                    const tdActions = document.createElement('td');
                    let actionsHtml = '<div class="slot-actions">';
                    
                    // Show actions only to change to DIFFERENT states
                    if (status !== 'available') {
                        actionsHtml += 
                            `<form method="POST" style="display:inline;" onsubmit="handleTimelineFormSubmit(event, 'update_slot_status', '${dateStr}', '${timeStr}', 'available')">` +
                                `<input type="hidden" name="action" value="update_slot_status">` +
                                `<input type="hidden" name="slot_date" value="${dateStr}">` +
                                `<input type="hidden" name="slot_time" value="${timeStr}">` +
                                `<input type="hidden" name="status" value="available">` +
                                `<button type="submit" class="btn-mini-action btn-mini-available" title="Set Available"><i class="fa-solid fa-check"></i> Available</button>` +
                            `</form>`;
                    }
                    if (status !== 'unavailable') {
                        actionsHtml += 
                            `<form method="POST" style="display:inline;" onsubmit="handleTimelineFormSubmit(event, 'update_slot_status', '${dateStr}', '${timeStr}', 'unavailable')">` +
                                `<input type="hidden" name="action" value="update_slot_status">` +
                                `<input type="hidden" name="slot_date" value="${dateStr}">` +
                                `<input type="hidden" name="slot_time" value="${timeStr}">` +
                                `<input type="hidden" name="status" value="unavailable">` +
                                `<button type="submit" class="btn-mini-action btn-mini-unavailable" title="Set Unavailable"><i class="fa-solid fa-ban"></i> Block</button>` +
                            `</form>`;
                    }
                    if (status !== 'closed') {
                        actionsHtml += 
                            `<form method="POST" style="display:inline;" onsubmit="handleTimelineFormSubmit(event, 'update_slot_status', '${dateStr}', '${timeStr}', 'closed')">` +
                                `<input type="hidden" name="action" value="update_slot_status">` +
                                `<input type="hidden" name="slot_date" value="${dateStr}">` +
                                `<input type="hidden" name="slot_time" value="${timeStr}">` +
                                `<input type="hidden" name="status" value="closed">` +
                                `<button type="submit" class="btn-mini-action btn-mini-closed" title="Set Closed"><i class="fa-solid fa-circle-xmark"></i> Close</button>` +
                            `</form>`;
                    }
                    actionsHtml += '</div>';
                    tdActions.innerHTML = actionsHtml;
                    tr.appendChild(tdActions);

                    tbody.appendChild(tr);
                }
            }

            panel.classList.add('open');
            setTimeout(function() {
                panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }, 100);
        }

        // Dynamic AJAX form interceptor
        async function handleTimelineFormSubmit(event, actionType, dateStr, timeStr, status) {
            event.preventDefault();
            
            // 1. Confirm dialogs for bulk whole-day modifications
            if (actionType === 'bulk_update_date_status') {
                let confirmMsg = '';
                let title = '';
                if (status === 'available') {
                    title = 'Reset Day Schedule';
                    confirmMsg = 'Reset this day to default schedule (<?php echo date("g:i A", strtotime($business_hours_start)) . " - " . date("g:i A", strtotime($business_hours_end)); ?> Available, others Closed)?';
                } else if (status === 'closed') {
                    title = 'Close Entire Day';
                    confirmMsg = 'Mark entire day as Closed?';
                } else if (status === 'unavailable') {
                    title = 'Set Day Unavailable';
                    confirmMsg = 'Mark entire day as Unavailable?';
                }
                
                showConfirm(confirmMsg, title, function() {
                    submitTimelineForm(actionType, dateStr, timeStr, status);
                });
                return;
            }
            
            // 2. Compile FormData
            submitTimelineForm(actionType, dateStr, timeStr, status);
        }
        
        async function submitTimelineForm(actionType, dateStr, timeStr, status) {
            const formData = new FormData();
            formData.append('ajax', '1');
            formData.append('action', actionType);
            formData.append('slot_date', dateStr);
            if (timeStr) {
                formData.append('slot_time', timeStr);
            }
            formData.append('status', status);
            
            try {
                const response = await fetch('admin_dashboard.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();
                
                if (data.status === 'success') {
                    // Update client-side TIME_SLOT_STATUS database mirror
                    if (data.bulk) {
                        if (status === 'available') {
                            delete TIME_SLOT_STATUS[dateStr];
                        } else {
                            TIME_SLOT_STATUS[dateStr] = {};
                            for (let h = 0; h < 24; h++) {
                                for (let m = 0; m < 60; m += 30) {
                                    TIME_SLOT_STATUS[dateStr][pad(h) + ':' + pad(m)] = status;
                                }
                            }
                        }
                        
                        // Sync resource type blocks
                        if (status === 'available') {
                            // Remove all blocks for this day
                            delete RT_BLOCKS[dateStr];
                        } else {
                            // Block all resource types for this day (10am-10pm)
                            if (!RT_BLOCKS[dateStr]) RT_BLOCKS[dateStr] = {};
                            RT_TYPES.forEach(rt => {
                                RT_BLOCKS[dateStr][rt.id] = {};
                                for (let h = 10; h < 22; h++) {
                                    for (let m = 0; m < 60; m += 30) {
                                        RT_BLOCKS[dateStr][rt.id][pad(h) + ':' + pad(m)] = true;
                                    }
                                }
                            });
                        }
                    } else {
                        if (!TIME_SLOT_STATUS[dateStr]) {
                            TIME_SLOT_STATUS[dateStr] = {};
                        }
                        TIME_SLOT_STATUS[dateStr][timeStr] = status;
                        
                        // Sync resource type blocks for individual slot
                        if (!RT_BLOCKS[dateStr]) RT_BLOCKS[dateStr] = {};
                        if (status === 'available') {
                            // Remove all blocks for this slot
                            RT_TYPES.forEach(rt => {
                                if (RT_BLOCKS[dateStr][rt.id]) {
                                    delete RT_BLOCKS[dateStr][rt.id][timeStr];
                                }
                            });
                        } else {
                            // Block all resource types for this slot
                            RT_TYPES.forEach(rt => {
                                if (!RT_BLOCKS[dateStr][rt.id]) RT_BLOCKS[dateStr][rt.id] = {};
                                RT_BLOCKS[dateStr][rt.id][timeStr] = true;
                            });
                        }
                    }
                    
                    // Re-render views instantly with ZERO reload
                    renderAdminCalendar();
                    openDetailPanel(dateStr);
                    
                    showToast(data.message, 'success');
                } else {
                    showToast(data.message || 'An error occurred.', 'error');
                }
            } catch (err) {
                console.error(err);
                showToast('Network error, please try again.', 'error');
            }
        }

        function closeDetailPanel() {
            document.getElementById('day-detail-panel').classList.remove('open');
        }

        // ── Resource Modal Functions ─────────────────────────────────────────
        function openResourceModal(dateStr, timeStr) {
            console.log('Opening resource modal for date:', dateStr, 'time:', timeStr);
            console.log('RT_BLOCKS for this date:', RT_BLOCKS[dateStr]);
            
            const modal = document.getElementById('resource-modal');
            const label = document.getElementById('resource-modal-datetime');
            const content = document.getElementById('resource-modal-content');
            
            label.textContent = dateStr + ' at ' + timeStr;
            content.innerHTML = '';
            
            const dayBlocks = RT_BLOCKS[dateStr] || {};
            
            RT_TYPES.forEach(function(rt) {
                const isBlocked = (dayBlocks[rt.id] && dayBlocks[rt.id][timeStr]) ? true : false;
                
                const row = document.createElement('div');
                row.style.cssText = 'display:flex; align-items:center; justify-content:space-between; padding:14px; background:#fff; border-radius:10px; margin-bottom:10px; border:1px solid rgba(85,78,73,0.1);';
                
                row.innerHTML = 
                    '<div style="display:flex; align-items:center; gap:12px; flex:1; min-width:0;">' +
                        '<span style="width:14px; height:14px; border-radius:50%; background:' + (rt.color || '#736b66') + '; flex-shrink:0;"></span>' +
                        '<div style="display:flex; flex-direction:column; gap:2px; min-width:0;">' +
                            '<div style="font-weight:600; color:#3e3530; font-size:14px; line-height:1.4; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">' + rt.name + '</div>' +
                            '<div style="font-size:12px; color:#8a8076; line-height:1.4;">' + rt.total_count + ' total</div>' +
                        '</div>' +
                    '</div>' +
                    '<button onclick="toggleResourceTypeBlock(' + rt.id + ', \'' + dateStr + '\', \'' + timeStr + '\', this)" ' +
                        'style="padding:8px 16px; border-radius:20px; border:none; font-size:12px; font-weight:700; cursor:pointer; font-family:inherit; flex-shrink:0; margin-left:12px; ' +
                        (isBlocked ? 'background:#c6514c; color:#fff;' : 'background:#4da373; color:#fff;') + '">' +
                        (isBlocked ? '<i class="fa-solid fa-lock"></i> Blocked' : '<i class="fa-solid fa-check"></i> Available') +
                    '</button>';
                
                content.appendChild(row);
            });
            
            modal.style.display = 'flex';
        }
        
        function closeResourceModal() {
            document.getElementById('resource-modal').style.display = 'none';
        }

        window.openBookingsModal = function(dateStr, timeStr, slotStart, slotEnd) {
            const modal = document.getElementById('bookings-modal');
            const label = document.getElementById('bookings-modal-datetime');
            const content = document.getElementById('bookings-modal-content');
            
            // Format 12-hour slot label
            const formattedTime = smFmt12h(parseInt(timeStr.split(':')[0]), parseInt(timeStr.split(':')[1]));
            label.textContent = dateStr + ' at ' + formattedTime;
            content.innerHTML = '';
            
            const appts = APPT_DATA[dateStr] || [];
            const overlapping = appts.filter(function(a) {
                const apptStart = parseTimeToMinutes(a.appointment_time);
                const apptDuration = parseInt(a.duration_minutes) || 30;
                const apptEnd = a.appointment_time_end ? parseTimeToMinutes(a.appointment_time_end) : (apptStart + apptDuration);
                return slotStart < apptEnd && slotEnd > apptStart;
            });
            
            overlapping.forEach(function(a) {
                const detailsBox = document.createElement('div');
                detailsBox.className = 'booking-details-box';
                detailsBox.style.cssText = 'background:#fff; border-radius:12px; padding:16px; border:1px solid rgba(85,78,73,0.12); box-shadow:0 4px 10px rgba(85,78,73,0.04); transition:transform 0.2s; text-align:left;';
                detailsBox.onmouseover = function() { detailsBox.style.transform = 'translateY(-1px)'; };
                detailsBox.onmouseout = function() { detailsBox.style.transform = 'none'; };
                
                const clientName = escHtml((a.first_name || '') + ' ' + (a.last_name || ''));
                const serviceLabel = escHtml([a.service_name, a.sub_service_name, a.service_item_name].filter(Boolean).join(' › '));
                const st = (a.status || 'pending').toLowerCase();
                
                // Capitalize status
                const capStatus = st.charAt(0).toUpperCase() + st.slice(1);
                
                detailsBox.innerHTML = 
                    `<div class="booking-client" style="font-weight:600; color:#3e3530; font-size:14px; margin-bottom:8px; display:flex; align-items:center; justify-content:space-between;">` +
                        `<span style="display:flex; align-items:center; gap:8px;"><i class="fa-solid fa-user" style="color:#736b66; font-size:12px;"></i> ${clientName}</span>` +
                        `<span class="status-pill status-${st}" style="font-size:10px; padding:3px 8px; border-radius:999px; font-weight:700;">${capStatus}</span>` +
                    `</div>` +
                    `<div class="booking-service" style="font-size:12px; color:#776b64; display:flex; align-items:center; gap:8px; line-height:1.4;">` +
                        `<i class="fa-solid fa-spa" style="color:#736b66; font-size:12px;"></i> ${serviceLabel} (${a.duration_minutes}m)` +
                    `</div>`;
                content.appendChild(detailsBox);
            });
            
            modal.style.display = 'flex';
        };
        
        window.closeBookingsModal = function() {
            document.getElementById('bookings-modal').style.display = 'none';
        };
        


        // ── Helpers ─────────────────────────────────────────────────────────
        function escHtml(s) {
            return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
        }
        function ucFirst(s) { return s.charAt(0).toUpperCase() + s.slice(1); }

        // ── Fullscreen ───────────────────────────────────────────────────────
        function toggleCalendarFullscreen() {
            var panel = document.getElementById('calendarPanel');
            if (!panel) return;
            if (document.fullscreenElement === panel) {
                document.exitFullscreen();
            } else if (panel.requestFullscreen) {
                panel.requestFullscreen();
            }
        }

        document.addEventListener('fullscreenchange', function () {
            var btn = document.getElementById('calendarFullscreenBtn');
            if (!btn) return;
            btn.innerHTML = document.fullscreenElement
                ? '<i class="fa-solid fa-compress"></i>'
                : '<i class="fa-solid fa-expand"></i>';
        });

        document.addEventListener('DOMContentLoaded', function() {
            renderAdminCalendar();
        });
    </script>

    <script src="assets/js/script.js"></script>
    <script src="assets/js/toast.js"></script>
    <script>
        /* ══════════════════════════════════════════
           RESOURCE TYPE MANAGER
        ══════════════════════════════════════════ */
        const RT_TYPES    = <?php echo $js_resource_types; ?>;     // [{id, name, description, total_count, color}]
        let   RT_BLOCKS   = <?php echo $js_resource_type_blocks; ?>; // {date:{rt_id:{HH:MM:true}}}

        // Debug: Log RT_BLOCKS structure
        console.log('RT_BLOCKS loaded:', RT_BLOCKS);

        var _sectionState = {};
        function toggleSection(bodyId, chevronId) {
            var body    = document.getElementById(bodyId);
            var chevron = document.getElementById(chevronId);
            if (!body) return;
            var open = _sectionState[bodyId] !== false; // default open
            _sectionState[bodyId] = !open;
            body.style.display      = open ? 'none' : '';
            if (chevron) chevron.style.transform = open ? 'rotate(180deg)' : '';
        }

        function smPad(n) { return String(n).padStart(2,'0'); }
        function smFmt12h(h, m) {
            var ampm = h >= 12 ? 'PM' : 'AM';
            var dh = h % 12 === 0 ? 12 : h % 12;
            return smPad(dh) + ':' + smPad(m) + ' ' + ampm;
        }

        /* ══════════════════════════════════════════
           RESOURCE TYPE MANAGER FUNCTIONS
        ══════════════════════════════════════════ */
        function saveResourceCount(rtId, prefix) {
            prefix = prefix || '';
            var input = document.getElementById(prefix + 'rt-count-' + rtId);
            if (!input) return;
            var count = parseInt(input.value);
            if (isNaN(count) || count < 1 || count > 20) { showToast('Count must be 1–20.', 'error'); return; }
            var fd = new FormData();
            fd.set('ajax','1'); fd.set('action','set_resource_count');
            fd.set('rt_id', rtId); fd.set('count', count);
            fetch('admin_dashboard.php', {method:'POST', body:fd})
                .then(function(r){return r.json();})
                .then(function(res){
                    showToast(res.message, res.success ? 'success' : 'error');
                    if (res.success) {
                        // Update all inputs with this rtId (both day- and main)
                        var allInputs = document.querySelectorAll('[id$="rt-count-' + rtId + '"]');
                        allInputs.forEach(function(inp) { inp.value = count; });
                    }
                }).catch(function(){ showToast('Network error.','error'); });
        }

        function toggleResourceTypeBlock(rtId, dateStr, timeStr, btn) {
            var fd = new FormData();
            fd.set('ajax','1'); fd.set('action','toggle_resource_type_block');
            fd.set('rt_id', rtId); fd.set('slot_date', dateStr); fd.set('slot_time', timeStr);
            btn.disabled = true;
            fetch('admin_dashboard.php', {method:'POST', body:fd})
                .then(function(r){return r.json();})
                .then(function(res){
                    btn.disabled = false;
                    showToast(res.message, res.success ? 'success' : 'error');
                    if (res.success) {
                        if (!RT_BLOCKS[dateStr]) RT_BLOCKS[dateStr] = {};
                        if (!RT_BLOCKS[dateStr][rtId]) RT_BLOCKS[dateStr][rtId] = {};
                        if (res.blocked) {
                            RT_BLOCKS[dateStr][rtId][timeStr] = true;
                        } else {
                            delete RT_BLOCKS[dateStr][rtId][timeStr];
                        }
                        
                        var blocked = res.blocked;
                        // Dynamically update the toggle button's styles and status text cleanly to avoid span overlap on the left!
                        btn.style.background = blocked ? '#c6514c' : '#4da373';
                        btn.style.color      = '#fff';
                        btn.innerHTML        = blocked ? '<i class="fa-solid fa-lock"></i> Blocked' : '<i class="fa-solid fa-check"></i> Available';
                        
                        // Refresh the timeline in the background so the updated state is reflected when closing the modal
                        openDetailPanel(dateStr);
                    }
                }).catch(function(){ btn.disabled=false; showToast('Network error.','error'); });
        }

        /* Intercept review_appointment inline forms */
        document.querySelectorAll('.inline-form').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var data = new FormData(form);
                data.set('ajax', '1');
                fetch('admin_dashboard.php', { method: 'POST', body: data })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        showToast(res.message, res.success ? 'success' : 'error');
                        if (res.success) {
                            var apptId = data.get('appointment_id');
                            var rows = [
                                document.getElementById('appt-row-' + apptId),
                                document.getElementById('modal-appt-row-' + apptId)
                            ].filter(Boolean);
                            
                            if (rows.length === 0) {
                                var row = form.closest('tr');
                                if (row) rows.push(row);
                            }
                            
                            rows.forEach(function(row) {
                                var pill = row.querySelector('.status-pill');
                                if (pill) {
                                    var d = res.decision.toLowerCase();
                                    pill.textContent = res.decision;
                                    pill.className = 'status-pill status-' + d;
                                }
                                var actionCell = row.querySelector('td:last-child');
                                if (actionCell) {
                                    actionCell.innerHTML = '<span style="color:#8a8076; font-size:11px; font-style:italic;">-</span>';
                                }
                            });
                        }
                    })
                    .catch(function () { showToast('Network error. Please try again.', 'error'); });
            });
        });

        window.deleteUser = function(userId, btn) {
            window.customConfirm(
                "Are you sure you want to delete this customer? All their appointments will also be permanently deleted.",
                function() {
                    btn.disabled = true;
                    var fd = new FormData();
                    fd.set('ajax', '1');
                    fd.set('action', 'delete_user');
                    fd.set('user_id', userId);
                    
                    fetch('admin_dashboard.php', { method: 'POST', body: fd })
                        .then(function(r) { return r.json(); })
                        .then(function(res) {
                            btn.disabled = false;
                            if (res.success) {
                                showToast(res.message, 'success');
                                
                                // Remove row from inline table
                                var row = document.getElementById('user-row-' + userId);
                                if (row) {
                                    row.remove();
                                }
                                
                                // Remove row from modal table
                                var modalRow = document.getElementById('modal-user-row-' + userId);
                                if (modalRow) {
                                    modalRow.remove();
                                }
                                
                                // Update registered users counts on stats card and modal headers
                                var statCount = document.getElementById('stat-registered-users-count');
                                if (statCount) {
                                    var current = parseInt(statCount.textContent);
                                    if (!isNaN(current) && current > 0) {
                                        var newCount = current - 1;
                                        statCount.textContent = newCount;
                                        
                                        var modalCount = document.getElementById('modal-users-count');
                                        if (modalCount) {
                                            modalCount.textContent = newCount;
                                        }
                                        
                                        var viewAllBtn = document.getElementById('btn-view-all-users');
                                        if (viewAllBtn) {
                                            viewAllBtn.innerHTML = '<i class="fa-solid fa-users"></i> &nbsp;View All (' + newCount + ')';
                                        }
                                    }
                                }
                            } else {
                                showToast(res.message, 'error');
                            }
                        })
                        .catch(function() {
                            btn.disabled = false;
                            showToast('Network error. Please try again.', 'error');
                        });
                }
            );
        };

        window.customConfirm = function(message, onConfirm) {
            var overlay = document.getElementById('custom-confirm-modal');
            var msgText = document.getElementById('custom-confirm-message');
            var btnOk = document.getElementById('custom-confirm-ok');
            var btnCancel = document.getElementById('custom-confirm-cancel');
            
            if (!overlay || !msgText || !btnOk || !btnCancel) return;
            
            msgText.textContent = message;
            overlay.classList.add('show');
            
            // Re-bind actions (clears previous event listeners safely using cloneNode)
            var newBtnOk = btnOk.cloneNode(true);
            var newBtnCancel = btnCancel.cloneNode(true);
            btnOk.parentNode.replaceChild(newBtnOk, btnOk);
            btnCancel.parentNode.replaceChild(newBtnCancel, btnCancel);
            
            newBtnCancel.addEventListener('click', function() {
                overlay.classList.remove('show');
            });
            
            newBtnOk.addEventListener('click', function() {
                overlay.classList.remove('show');
                if (typeof onConfirm === 'function') {
                    onConfirm();
                }
            });
        };
    </script>

    <!-- Custom Confirmation Alert Modal -->
    <style>
        .confirm-modal-overlay {
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0, 0, 0, 0.45);
            z-index: 99999;
            display: flex;
            align-items: center;
            justify-content: center;
            backdrop-filter: blur(4px);
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.25s ease;
        }
        .confirm-modal-overlay.show {
            opacity: 1;
            pointer-events: auto;
        }
        .confirm-modal-box {
            background: #f8f5f2;
            border-radius: 18px;
            width: 90%;
            max-width: 400px;
            padding: 28px 24px 24px;
            box-shadow: 0 20px 60px rgba(85, 78, 73, 0.25);
            border: 1px solid rgba(85, 78, 73, 0.18);
            text-align: center;
            transform: scale(0.9);
            transition: transform 0.25s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }
        .confirm-modal-overlay.show .confirm-modal-box {
            transform: scale(1);
        }
        .confirm-modal-btn {
            padding: 10px 22px;
            border-radius: 30px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            font-family: inherit;
            transition: all 0.2s ease;
            min-width: 100px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            outline: none;
        }
        .confirm-modal-btn-cancel {
            background: transparent;
            border: 1px solid rgba(115, 107, 102, 0.35);
            color: #736b66;
        }
        .confirm-modal-btn-cancel:hover {
            background: rgba(115, 107, 102, 0.08);
            border-color: rgba(115, 107, 102, 0.5);
            transform: translateY(-1px);
        }
        .confirm-modal-btn-ok {
            background: #c6514c;
            border: none;
            color: #fff;
            box-shadow: 0 4px 12px rgba(198, 81, 76, 0.25);
        }
        .confirm-modal-btn-ok:hover {
            background: #a6423f;
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(198, 81, 76, 0.35);
        }
    </style>

    <div id="custom-confirm-modal" class="confirm-modal-overlay">
        <div class="confirm-modal-box">
            <div style="width: 48px; height: 48px; border-radius: 50%; background: rgba(198, 81, 76, 0.12); color: #c6514c; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px; font-size: 20px;">
                <i class="fa-solid fa-triangle-exclamation"></i>
            </div>
            <h4 style="margin: 0 0 10px; font-size: 16px; color: #3e3530; font-weight: 700; font-family: inherit;">Confirm Action</h4>
            <p id="custom-confirm-message" style="margin: 0 0 24px; font-size: 13px; color: #776b64; line-height: 1.5; font-family: inherit;">Are you sure?</p>
            <div style="display: flex; justify-content: center; gap: 12px;">
                <button id="custom-confirm-cancel" class="confirm-modal-btn confirm-modal-btn-cancel">Cancel</button>
                <button id="custom-confirm-ok" class="confirm-modal-btn confirm-modal-btn-ok">Delete</button>
            </div>
        </div>
    </div>

</body>

</html>

