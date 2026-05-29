<?php
session_start();
require_once 'db.php';
require_once 'image_helper.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? 'customer') !== 'admin') {
    header("Location: index.php");
    exit;
}

$success_message = '';
$error_message = '';

// Ensure main categories can store image paths even on older schemas.
try {
    $services_image_check = $pdo->query("SHOW COLUMNS FROM services LIKE 'image_path'");
    $services_has_image = (bool) $services_image_check->fetch();
    if (!$services_has_image) {
        $pdo->exec("ALTER TABLE services ADD COLUMN image_path VARCHAR(255) NULL AFTER name");
        $services_has_image = true;
    }
} catch (Throwable $e) {
    $services_has_image = false;
}

function resizeAndSaveImage($source_tmp_path, $source_mime, $target_fs_path, $target_width, $target_height, $ext) {
    if (!function_exists('imagecreatetruecolor')) {
        return false;
    }

    $image_data = file_get_contents($source_tmp_path);
    if ($image_data === false) {
        return false;
    }

    $source = @imagecreatefromstring($image_data);
    if (!$source) {
        return false;
    }

    $src_w = imagesx($source);
    $src_h = imagesy($source);
    if ($src_w <= 0 || $src_h <= 0) {
        imagedestroy($source);
        return false;
    }

    $src_ratio = $src_w / $src_h;
    $target_ratio = $target_width / $target_height;

    if ($src_ratio > $target_ratio) {
        $crop_h = $src_h;
        $crop_w = (int) round($src_h * $target_ratio);
        $src_x = (int) floor(($src_w - $crop_w) / 2);
        $src_y = 0;
    } else {
        $crop_w = $src_w;
        $crop_h = (int) round($src_w / $target_ratio);
        $src_x = 0;
        $src_y = (int) floor(($src_h - $crop_h) / 2);
    }

    $dest = imagecreatetruecolor($target_width, $target_height);
    imagecopyresampled($dest, $source, 0, 0, $src_x, $src_y, $target_width, $target_height, $crop_w, $crop_h);

    $saved = false;
    if ($ext === 'png') {
        $saved = imagepng($dest, $target_fs_path, 6);
    } elseif ($ext === 'webp' && function_exists('imagewebp')) {
        $saved = imagewebp($dest, $target_fs_path, 82);
    } else {
        $saved = imagejpeg($dest, $target_fs_path, 88);
    }

    imagedestroy($source);
    imagedestroy($dest);

    return $saved;
}

function formatPrice($val) {
    if ($val === null || $val === '') return null;
    $raw = trim((string)$val);
    $hasPlus = substr($raw, -1) === '+';
    $num = $hasPlus ? substr($raw, 0, -1) : $raw;
    if (!is_numeric($num) || (float)$num < 0) return null;
    return '₱' . number_format((float)$num, 0) . ($hasPlus ? '+' : '');
}
function formatPriceMax($val) { return formatPrice($val); }

function handleImageUpload($field_name, $existing_path = '', $target_width = null, $target_height = null, $prefix = 'svc') {
    if (!isset($_FILES[$field_name]) || !is_array($_FILES[$field_name]) || $_FILES[$field_name]['error'] === UPLOAD_ERR_NO_FILE) {
        return $existing_path;
    }

    if ($_FILES[$field_name]['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Image upload failed. Please try again.');
    }

    $tmp_path = $_FILES[$field_name]['tmp_name'];
    $original_name = $_FILES[$field_name]['name'] ?? 'upload';
    $ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
    $allowed_ext = ['jpg', 'jpeg', 'png', 'webp'];

    if (!in_array($ext, $allowed_ext, true)) {
        throw new RuntimeException('Only JPG, JPEG, PNG, and WEBP images are allowed.');
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $tmp_path);
    finfo_close($finfo);
    $allowed_mime = ['image/jpeg', 'image/png', 'image/webp'];

    if (!in_array($mime, $allowed_mime, true)) {
        throw new RuntimeException('Invalid image file uploaded.');
    }

    $upload_dir_fs = __DIR__ . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($upload_dir_fs) && !mkdir($upload_dir_fs, 0777, true) && !is_dir($upload_dir_fs)) {
        throw new RuntimeException('Could not create upload directory.');
    }

    $new_file = $prefix . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $target_fs = $upload_dir_fs . DIRECTORY_SEPARATOR . $new_file;

    $saved = false;
    if (is_int($target_width) && is_int($target_height) && $target_width > 0 && $target_height > 0) {
        $saved = resizeAndSaveImage($tmp_path, $mime, $target_fs, $target_width, $target_height, $ext);
    }

    if (!$saved) {
        if (!move_uploaded_file($tmp_path, $target_fs)) {
            throw new RuntimeException('Could not save uploaded image.');
        }
    }

    return 'assets/images/uploads/' . $new_file;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $is_ajax = !empty($_POST['ajax']);
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'update_reservation_settings') {
            $fee = trim($_POST['reservation_fee'] ?? '0');
            $b_name = trim($_POST['bank_name'] ?? '');
            $b_acc_name = trim($_POST['bank_account_name'] ?? '');
            $b_acc_num = trim($_POST['bank_account_number'] ?? '');
            
            $stmt = $pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = ?");
            $stmt->execute([$fee, 'reservation_fee']);
            $stmt->execute([$b_name, 'bank_name']);
            $stmt->execute([$b_acc_name, 'bank_account_name']);
            $stmt->execute([$b_acc_num, 'bank_account_number']);
            
            $success_message = "Reservation settings updated successfully.";
            if ($is_ajax) { echo json_encode(['success'=>true,'message'=>$success_message]); exit; }
        }
        
        // --- SERVICES ---
        if ($action === 'add_service') {
            $name = trim($_POST['name']);
            $manual_image_path = trim($_POST['image_path'] ?? '');
            $image_path = handleImageUpload('service_image_file', $manual_image_path, 500, 640, 'svc_main');

            if ($services_has_image) {
                $stmt = $pdo->prepare("INSERT INTO services (name, image_path) VALUES (?, ?)");
                $stmt->execute([$name, $image_path !== '' ? $image_path : null]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO services (name) VALUES (?)");
                $stmt->execute([$name]);
            }
            $new_id = (int)$pdo->lastInsertId();
            $success_message = "Main service added successfully.";
            if ($is_ajax) { echo json_encode(['success'=>true,'message'=>$success_message,'id'=>$new_id,'name'=>$name,'image_path'=>$image_path]); exit; }
        } elseif ($action === 'edit_service') {
            $id = (int)$_POST['id'];
            $name = trim($_POST['name']);
            $existing_image_path = trim($_POST['existing_image_path'] ?? '');
            $remove_image = isset($_POST['remove_image']) && $_POST['remove_image'] === '1';

            if ($remove_image) {
                $image_path = '';
            } else {
                $image_path = handleImageUpload('service_image_file', $existing_image_path, 500, 640, 'svc_main');
            }

            if ($services_has_image) {
                $stmt = $pdo->prepare("UPDATE services SET name = ?, image_path = ? WHERE id = ?");
                $stmt->execute([$name, $image_path !== '' ? $image_path : null, $id]);
            } else {
                $stmt = $pdo->prepare("UPDATE services SET name = ? WHERE id = ?");
                $stmt->execute([$name, $id]);
            }
            $success_message = "Main service updated.";
            if ($is_ajax) { echo json_encode(['success'=>true,'message'=>$success_message,'id'=>$id,'name'=>$name,'image_path'=>$image_path]); exit; }
        } elseif ($action === 'delete_service') {
            $id = (int)$_POST['id'];
            $stmt = $pdo->prepare("DELETE FROM services WHERE id = ?");
            $stmt->execute([$id]);
            $success_message = "Main service deleted.";
            if ($is_ajax) { echo json_encode(['success'=>true,'message'=>$success_message]); exit; }
        }
        
        // --- SUB-SERVICES ---
        elseif ($action === 'add_sub_service') {
            $service_id = (int)$_POST['service_id'];
            $name = trim($_POST['name']);
            $image_path = handleImageUpload('sub_image_file', '', 500, 500, 'svc_sub');
            if ($image_path === '') {
                $image_path = 'assets/images/default.png';
            }
            $stmt = $pdo->prepare("INSERT INTO sub_services (service_id, name, image_path) VALUES (?, ?, ?)");
            $stmt->execute([$service_id, $name, $image_path]);
            $new_id = (int)$pdo->lastInsertId();
            $success_message = "Sub-service added.";
            if ($is_ajax) { echo json_encode(['success'=>true,'message'=>$success_message,'id'=>$new_id,'name'=>$name,'image_path'=>$image_path,'service_id'=>$service_id]); exit; }
        } elseif ($action === 'edit_sub_service') {
            $id = (int)$_POST['id'];
            $service_id = (int)$_POST['service_id'];
            $name = trim($_POST['name']);
            $existing_image_path = trim($_POST['existing_image_path'] ?? '');
            $remove_sub_image = ($_POST['remove_sub_image'] ?? '0') === '1';
            if ($remove_sub_image) {
                $image_path = 'assets/images/default.png';
            } else {
                $image_path = handleImageUpload('sub_image_file', $existing_image_path, 500, 500, 'svc_sub');
                if ($image_path === '') { $image_path = 'assets/images/default.png'; }
            }
            $stmt = $pdo->prepare("UPDATE sub_services SET service_id = ?, name = ?, image_path = ? WHERE id = ?");
            $stmt->execute([$service_id, $name, $image_path, $id]);
            $success_message = "Sub-service updated.";
            if ($is_ajax) { echo json_encode(['success'=>true,'message'=>$success_message,'id'=>$id,'name'=>$name,'image_path'=>$image_path,'service_id'=>$service_id]); exit; }
        } elseif ($action === 'delete_sub_service') {
            $id = (int)$_POST['id'];
            $stmt = $pdo->prepare("DELETE FROM sub_services WHERE id = ?");
            $stmt->execute([$id]);
            $success_message = "Sub-service deleted.";
            if ($is_ajax) { echo json_encode(['success'=>true,'message'=>$success_message]); exit; }
        }

        // --- SERVICE ITEMS ---
        elseif ($action === 'add_item') {
            $sub_service_id = (int)$_POST['sub_service_id'];
            $name = trim($_POST['name']);
            $description = trim($_POST['description']);
            $price = trim($_POST['price']);
            $price_max = trim($_POST['price_max'] ?? '');
            $duration = trim($_POST['duration_minutes']);
            $resource_type_id = !empty($_POST['resource_type_id']) ? (int)$_POST['resource_type_id'] : null;
            $image_path = handleImageUpload('item_image_file', '', 400, 300, 'svc_item');
            if ($image_path === '') {
                $image_path = 'assets/images/default.png';
            }
            $stmt = $pdo->prepare("INSERT INTO service_items (sub_service_id, name, description, price, price_max, duration_minutes, image_path, resource_type_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$sub_service_id, $name, $description, $price, $price_max !== '' ? $price_max : null, $duration, $image_path, $resource_type_id]);
            $new_id = (int)$pdo->lastInsertId();
            $success_message = "Service item added.";
            if ($is_ajax) { echo json_encode(['success'=>true,'message'=>$success_message,'id'=>$new_id,'name'=>$name,'description'=>$description,'price'=>$price,'price_max'=>$price_max,'duration'=>$duration,'image_path'=>$image_path,'sub_service_id'=>$sub_service_id,'resource_type_id'=>$resource_type_id]); exit; }
        } elseif ($action === 'edit_item') {
            $id = (int)$_POST['id'];
            $sub_service_id = (int)$_POST['sub_service_id'];
            $name = trim($_POST['name']);
            $description = trim($_POST['description']);
            $price = trim($_POST['price']);
            $duration = trim($_POST['duration_minutes']);
            $price_max = trim($_POST['price_max'] ?? '');
            $resource_type_id = !empty($_POST['resource_type_id']) ? (int)$_POST['resource_type_id'] : null;
            $existing_image_path = trim($_POST['existing_image_path'] ?? '');
            $remove_item_image = ($_POST['remove_item_image'] ?? '0') === '1';
            if ($remove_item_image) {
                $image_path = 'assets/images/default.png';
            } else {
                $image_path = handleImageUpload('item_image_file', $existing_image_path, 400, 300, 'svc_item');
                if ($image_path === '') { $image_path = 'assets/images/default.png'; }
            }
            $stmt = $pdo->prepare("UPDATE service_items SET sub_service_id = ?, name = ?, description = ?, price = ?, price_max = ?, duration_minutes = ?, image_path = ?, resource_type_id = ? WHERE id = ?");
            $stmt->execute([$sub_service_id, $name, $description, $price, $price_max !== '' ? $price_max : null, $duration, $image_path, $resource_type_id, $id]);
            $success_message = "Service item updated.";
            if ($is_ajax) { echo json_encode(['success'=>true,'message'=>$success_message,'id'=>$id,'name'=>$name,'description'=>$description,'price'=>$price,'price_max'=>$price_max,'duration'=>$duration,'image_path'=>$image_path,'sub_service_id'=>$sub_service_id,'resource_type_id'=>$resource_type_id]); exit; }
        } elseif ($action === 'delete_item') {
            $id = (int)$_POST['id'];
            $stmt = $pdo->prepare("DELETE FROM service_items WHERE id = ?");
            $stmt->execute([$id]);
            $success_message = "Service item deleted.";
            if ($is_ajax) { echo json_encode(['success'=>true,'message'=>$success_message]); exit; }
        }
    } catch (Throwable $e) {
        $error_message = "Error: " . $e->getMessage();
        if ($is_ajax) { echo json_encode(['success'=>false,'message'=>$error_message]); exit; }
    }
}

// Fetch settings for reservation fee and bank details
$settings_raw = $pdo->query("SELECT setting_key, setting_value FROM settings")->fetchAll();
$settings = [];
foreach ($settings_raw as $s) {
    $settings[$s['setting_key']] = $s['setting_value'];
}

// Fetch data for display
$services = $pdo->query("SELECT * FROM services ORDER BY name ASC")->fetchAll();

$sub_services = $pdo->query("
    SELECT ss.*, s.name as service_name 
    FROM sub_services ss 
    JOIN services s ON ss.service_id = s.id 
    ORDER BY s.name ASC, ss.name ASC
")->fetchAll();

$service_items = $pdo->query("
    SELECT si.*, ss.name as sub_service_name, s.name as service_name 
    FROM service_items si 
    JOIN sub_services ss ON si.sub_service_id = ss.id 
    JOIN services s ON ss.service_id = s.id 
    ORDER BY s.name ASC, ss.name ASC, si.name ASC
")->fetchAll();

// ── RESOURCE TYPES ───────────────────────────────────────────────────────────
// Ensure resource_types table exists and fetch resource types
$resource_types = [];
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
    
    // Ensure resource_type_id column exists in service_items
    try {
        $pdo->exec("ALTER TABLE service_items ADD COLUMN IF NOT EXISTS resource_type_id INT NULL");
    } catch (Throwable $e) {}
    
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
} catch (Throwable $e) {
    // Silently fail - resource types are optional
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Services - LUMIÈRE STUDIO</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo filemtime('assets/css/style.css'); ?>">
    <link rel="stylesheet" href="assets/css/dashboard.css?v=6">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js" defer></script>
    <style>
        /* Minimal Modals for Admin CRUD */
        .admin-modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.35);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            backdrop-filter: blur(4px);
        }
        .admin-modal-overlay.active { display: flex; }
        .admin-modal-box {
            background: rgba(255, 255, 255, 0.98);
            border-radius: 20px;
            padding: 28px;
            width: 100%;
            max-width: 420px;
            box-shadow: 0 24px 48px rgba(0,0,0,0.12);
            position: relative;
            border: 1px solid rgba(0,0,0,0.06);
            max-height: 90vh;
            overflow-y: auto;
        }
        .admin-modal-box::-webkit-scrollbar {
            width: 6px;
        }
        .admin-modal-box::-webkit-scrollbar-track {
            background: transparent;
        }
        .admin-modal-box::-webkit-scrollbar-thumb {
            background: #c4b8b0;
            border-radius: 10px;
        }
        .admin-modal-box::-webkit-scrollbar-thumb:hover {
            background: #9c8b7e;
        }
        .admin-modal-box h4 {
            font-size: 18px;
            font-weight: 500;
            color: #3e3530;
            margin: 0 0 24px 0;
            letter-spacing: -0.3px;
        }
        .close-modal {
            position: absolute;
            top: 18px; right: 18px;
            background: transparent;
            border: none;
            font-size: 16px;
            cursor: pointer;
            color: #c4b8b0;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
        }
        .close-modal:hover {
            background: rgba(0,0,0,0.04);
            color: #9c8b7e;
        }

        .admin-form-group { margin-bottom: 18px; }
        .admin-form-group label {
            display: block;
            font-size: 12px;
            font-weight: 500;
            color: #9c8b7e;
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .admin-form-group input, .admin-form-group select, .admin-form-group textarea {
            width: 100%;
            padding: 12px 14px;
            border-radius: 10px;
            border: 1px solid rgba(85, 78, 73, 0.12);
            font-family: inherit;
            font-size: 14px;
            font-weight: 400;
            outline: none;
            background: #fff;
            box-sizing: border-box;
            transition: all 0.2s ease;
        }
        .admin-form-group input:focus, .admin-form-group select:focus, .admin-form-group textarea:focus {
            border-color: rgba(79, 119, 89, 0.4);
            box-shadow: 0 0 0 3px rgba(79, 119, 89, 0.08);
        }
        .admin-form-group input::placeholder {
            color: #c4b8b0;
        }

        .modal-submit-btn {
            width: 100%;
            padding: 14px 24px;
            background: #554e49;
            color: #fff;
            border: none;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s ease;
            margin-top: 8px;
        }
        .modal-submit-btn:hover {
            background: #3e3530;
            transform: translateY(-1px);
        }
        
        .btn-add-new {
            background: #554e49; color: #fff; border: none; padding: 10px 20px;
            border-radius: 30px; cursor: pointer; font-size: 13px; transition: 0.2s;
            margin-bottom: 15px; display: inline-flex; align-items: center; gap: 8px;
        }
        .btn-add-new:hover { background: #3e3530; transform: translateY(-1px); }

        .btn-edit { background: #554e49; }
        .btn-edit:hover { background: #3e3530; }
        .btn-delete { background: #936056; }
        .btn-delete:hover { background: #7f4f46; }
        
        .tab-buttons {
            display: flex; gap: 10px; margin-bottom: 20px; border-bottom: 2px solid #ddd;
        }
        .tab-btn {
            background: none; border: none; padding: 12px 20px; font-weight: 600; font-size: 14px;
            color: #777; cursor: pointer; border-bottom: 3px solid transparent; margin-bottom: -2px;
        }
        .tab-btn.active { color: #3e3530; border-color: #3e3530; }
        
        .tab-content { display: none; }
        .tab-content.active { display: block; }

        .field-help {
            margin-top: 6px;
            font-size: 12px;
            color: #9c8b7e;
        }

        .checkbox-label {
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            font-size: 14px;
            color: #5c524c;
        }

        .checkbox-label input[type="checkbox"] {
            width: 18px;
            height: 18px;
            margin: 0;
            accent-color: #4f7759;
            cursor: pointer;
        }

        .image-preview-box {
            width: 100%;
            max-width: 200px;
            height: 120px;
            border-radius: 10px;
            overflow: hidden;
            background: #f5f3f1;
            border: 1px solid rgba(85, 78, 73, 0.1);
        }

        .image-preview-box img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .image-preview-box {
            position: relative;
            display: inline-block;
        }

        .remove-image-btn {
            position: absolute;
            top: 6px;
            right: 6px;
            width: 26px;
            height: 26px;
            border-radius: 50%;
            background: rgba(30,20,18,0.72);
            border: none;
            color: #fff;
            font-size: 12px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background 0.2s;
            z-index: 2;
        }

        .remove-image-btn:hover {
            background: rgba(180, 60, 40, 0.88);
        }

        .new-image-preview {
            margin-top: 12px;
            width: 100%;
            max-width: 200px;
            height: 120px;
            border-radius: 10px;
            overflow: hidden;
            background: #f5f3f1;
            border: 1px solid rgba(85, 78, 73, 0.1);
        }

        .new-image-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        /* Custom Minimal File Upload */
        .file-upload-wrapper {
            position: relative;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .file-upload-input {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }

        .file-upload-label {
            flex: 1;
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 14px;
            border-radius: 10px;
            border: 1px solid rgba(85, 78, 73, 0.12);
            background: #fff;
            cursor: pointer;
            transition: all 0.2s ease;
            font-size: 14px;
            color: #9c8b7e;
            min-width: 0;
            overflow: hidden;
        }

        .file-text {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            min-width: 0;
            flex: 1;
        }

        .file-upload-label:hover {
            border-color: rgba(79, 119, 89, 0.4);
            background: rgba(79, 119, 89, 0.02);
        }

        .file-upload-label i {
            font-size: 16px;
            color: #9c8b7e;
        }

        .file-upload-label.has-file {
            color: #4f4641;
        }

        .file-upload-label.has-file i {
            color: #4f7759;
        }

        .file-text {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .file-clear-btn {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            border: none;
            background: transparent;
            color: #c4b8b0;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
        }

        .file-clear-btn:hover {
            background: rgba(198, 81, 76, 0.08);
            color: #c6514c;
        }

        /* Hierarchical Accordion Styles */
        .hierarchy-container {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .main-category-card {
            background: #fff;
            border-radius: 16px;
            border: 1px solid rgba(85, 78, 73, 0.12);
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(85, 78, 73, 0.06);
        }

        .main-category-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 20px 24px;
            background: linear-gradient(135deg, #faf9f8 0%, #f5f3f1 100%);
            cursor: pointer;
            transition: background 0.2s ease;
        }

        .main-category-header:hover {
            background: linear-gradient(135deg, #f5f3f1 0%, #ebe8e5 100%);
        }

        .main-category-header.expanded {
            background: linear-gradient(135deg, #f0ece8 0%, #e8e3de 100%);
            border-bottom: 1px solid rgba(85, 78, 73, 0.12);
        }

        .main-category-info {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .main-category-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: rgba(79, 119, 89, 0.08);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #4f7759;
            font-size: 20px;
            flex-shrink: 0;
        }

        .main-category-image {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            overflow: hidden;
            flex-shrink: 0;
            background: #f5f3f1;
            border: 1px solid rgba(85, 78, 73, 0.08);
        }

        .main-category-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .main-category-title {
            font-size: 17px;
            font-weight: 500;
            color: #3e3530;
            margin: 0;
            letter-spacing: -0.2px;
        }

        .main-category-meta {
            font-size: 12px;
            font-weight: 400;
            color: #9c8b7e;
            margin-top: 4px;
        }

        .main-category-actions {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .expand-btn {
            width: 28px;
            height: 28px;
            border-radius: 6px;
            border: none;
            background: transparent;
            color: #9c8b7e;
            cursor: pointer;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
        }

        .expand-btn:hover {
            background: rgba(85, 78, 73, 0.06);
            color: #776b64;
        }

        .expand-btn {
            transition: transform 0.3s ease;
        }

        .expand-btn.rotated {
            transform: rotate(180deg);
        }

        .main-category-content {
            max-height: 0;
            overflow: hidden;
            padding: 0 24px;
            background: #faf9f8;
            transition: max-height 0.35s ease, padding 0.35s ease;
        }

        .main-category-content.expanded {
            max-height: 4000px;
            padding: 20px 24px;
            transition: max-height 0.45s ease, padding 0.35s ease;
        }

        /* Sub-category section */
        .sub-category-section {
            margin-bottom: 16px;
        }

        .sub-category-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 14px 18px;
            background: #fff;
            border-radius: 12px;
            border: 1px solid rgba(85, 78, 73, 0.1);
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .sub-category-header:hover {
            border-color: rgba(85, 78, 73, 0.2);
            box-shadow: 0 2px 8px rgba(85, 78, 73, 0.06);
        }

        .sub-category-header.expanded {
            border-bottom-left-radius: 0;
            border-bottom-right-radius: 0;
            border-bottom-color: transparent;
        }

        .sub-category-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .sub-category-image {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            overflow: hidden;
            flex-shrink: 0;
        }

        .sub-category-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .sub-category-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            background: rgba(115, 107, 102, 0.08);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #736b66;
            font-size: 14px;
        }

        .sub-category-title {
            font-size: 14px;
            font-weight: 500;
            color: #4f4641;
            margin: 0;
            letter-spacing: -0.1px;
        }

        .sub-category-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .sub-category-content {
            max-height: 0;
            overflow: hidden;
            padding: 0 18px;
            background: #fff;
            border: 1px solid rgba(85, 78, 73, 0.1);
            border-top: none;
            border-bottom-left-radius: 12px;
            border-bottom-right-radius: 12px;
            margin-bottom: 12px;
        }

        .sub-category-content {
            transition: max-height 0.3s ease, padding 0.3s ease;
        }

        .sub-category-content.expanded {
            max-height: 3000px;
            padding: 16px 18px;
            transition: max-height 0.4s ease, padding 0.3s ease;
        }

        /* Service items table */
        .service-items-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }

        .service-items-table th {
            text-align: left;
            padding: 10px 12px;
            background: #f5f3f1;
            color: #9c8b7e;
            font-weight: 500;
            font-size: 11px;
            text-transform: none;
            letter-spacing: 0;
        }

        .service-items-table td {
            padding: 12px;
            border-bottom: 1px solid #f0ece8;
            color: #5c524c;
            font-weight: 400;
        }

        .service-items-table tr:last-child td {
            border-bottom: none;
        }

        .item-name {
            font-weight: 500;
            color: #4f4641;
        }

        .item-desc {
            font-size: 12px;
            font-weight: 400;
            color: #9c8b7e;
            max-width: 250px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .price-tag {
            font-weight: 500;
            color: #4f7759;
            font-size: 13px;
        }

        .duration-tag {
            background: #f5f3f1;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 400;
            color: #9c8b7e;
        }

        .btn-small {
            padding: 6px 12px;
            border-radius: 20px;
            border: none;
            font-size: 12px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .btn-small-add {
            background: #554e49;
            color: #fff;
        }

        .btn-small-add:hover {
            background: #3e3530;
        }

        .btn-icon {
            width: 28px;
            height: 28px;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            background: transparent;
        }

        .btn-icon-edit {
            color: #776b64;
        }

        .btn-icon-edit:hover {
            background: rgba(85, 78, 73, 0.08);
            color: #554e49;
        }

        .btn-icon-delete {
            color: #9c8b7e;
        }

        .btn-icon-delete:hover {
            background: rgba(147, 96, 86, 0.08);
            color: #936056;
        }

        .section-title {
            font-size: 13px;
            font-weight: 500;
            color: #9c8b7e;
            margin-bottom: 12px;
            text-transform: none;
            letter-spacing: 0;
        }

        .empty-state {
            text-align: center;
            padding: 32px;
            color: #9c8b7e;
            font-size: 14px;
            font-weight: 400;
        }

        .empty-state i {
            font-size: 32px;
            margin-bottom: 12px;
            display: block;
            opacity: 0.5;
        }

        .add-sub-btn {
            margin-bottom: 16px;
        }

        .no-sub-categories {
            text-align: center;
            padding: 24px;
            color: #9c8b7e;
            font-weight: 400;
            background: #fff;
            border-radius: 12px;
            border: 1px dashed rgba(85, 78, 73, 0.15);
        }

        @media (max-width: 768px) {
            .main-category-header {
                padding: 16px;
            }

            .main-category-title {
                font-size: 16px;
            }

            .service-items-table {
                font-size: 12px;
            }

            .service-items-table th,
            .service-items-table td {
                padding: 8px;
            }

            .item-desc {
                max-width: 150px;
            }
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
    </div>

    <div class="dashboard-container admin-dashboard-container">
        
        <!-- Reservation Fee & Bank Details Settings Card -->
        <div class="admin-panel" style="margin-bottom: 30px; background: rgba(248, 245, 242, 0.85); backdrop-filter: blur(10px); border-radius: 18px; padding: 30px 32px; border: 1px solid rgba(85, 78, 73, 0.1); box-shadow: 0 16px 36px rgba(85, 78, 73, 0.05);">
            <div style="display: flex; align-items: center; gap: 14px; margin-bottom: 24px; border-bottom: 1px solid rgba(85, 78, 73, 0.08); padding-bottom: 18px;">
                <div style="width: 44px; height: 44px; border-radius: 12px; background: rgba(85, 78, 73, 0.08); display: flex; align-items: center; justify-content: center; color: #736b66; font-size: 19px;">
                    <i class="fa-solid fa-credit-card"></i>
                </div>
                <div>
                    <h3 style="margin: 0; color: #3e3530; font-size: 18px; font-weight: 600; letter-spacing: -0.3px;">Reservation & Payment Settings</h3>
                    <p style="margin: 4px 0 0 0; color: #8a7e75; font-size: 13px;">Configure the reservation fee and banking info shown to customers at checkout.</p>
                </div>
            </div>
            
            <form id="reservationSettingsForm" method="POST" action="admin_services.php" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 24px; align-items: end;">
                <input type="hidden" name="action" value="update_reservation_settings">
                
                <div class="admin-form-group" style="margin-bottom: 0;">
                    <label for="setting_reservation_fee" style="font-weight: 600; color: #554e49; font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px; display: block;">Reservation Fee (₱)</label>
                    <input type="number" name="reservation_fee" id="setting_reservation_fee" min="0" step="any" required value="<?php echo htmlspecialchars($settings['reservation_fee'] ?? '100'); ?>" placeholder="e.g. 100" style="width: 100%; padding: 12px 16px; border-radius: 10px; border: 1px solid rgba(85, 78, 73, 0.15); background: #fff; font-family: inherit; font-size: 14px; box-sizing: border-box; transition: all 0.3s ease; outline: none;" onfocus="this.style.borderColor='rgba(216, 195, 165, 0.8)'; this.style.boxShadow='0 0 0 3px rgba(216, 195, 165, 0.15)';" onblur="this.style.borderColor='rgba(85, 78, 73, 0.15)'; this.style.boxShadow='none';">
                </div>
                
                <div class="admin-form-group" style="margin-bottom: 0;">
                    <label for="setting_bank_name" style="font-weight: 600; color: #554e49; font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px; display: block;">Bank / Payment Method</label>
                    <input type="text" name="bank_name" id="setting_bank_name" required value="<?php echo htmlspecialchars($settings['bank_name'] ?? 'BDO Unibank'); ?>" placeholder="e.g. GCash / BDO" style="width: 100%; padding: 12px 16px; border-radius: 10px; border: 1px solid rgba(85, 78, 73, 0.15); background: #fff; font-family: inherit; font-size: 14px; box-sizing: border-box; transition: all 0.3s ease; outline: none;" onfocus="this.style.borderColor='rgba(216, 195, 165, 0.8)'; this.style.boxShadow='0 0 0 3px rgba(216, 195, 165, 0.15)';" onblur="this.style.borderColor='rgba(85, 78, 73, 0.15)'; this.style.boxShadow='none';">
                </div>
                
                <div class="admin-form-group" style="margin-bottom: 0;">
                    <label for="setting_bank_account_name" style="font-weight: 600; color: #554e49; font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px; display: block;">Account Name</label>
                    <input type="text" name="bank_account_name" id="setting_bank_account_name" required value="<?php echo htmlspecialchars($settings['bank_account_name'] ?? 'Lumière Studio'); ?>" placeholder="e.g. Juan Dela Cruz" style="width: 100%; padding: 12px 16px; border-radius: 10px; border: 1px solid rgba(85, 78, 73, 0.15); background: #fff; font-family: inherit; font-size: 14px; box-sizing: border-box; transition: all 0.3s ease; outline: none;" onfocus="this.style.borderColor='rgba(216, 195, 165, 0.8)'; this.style.boxShadow='0 0 0 3px rgba(216, 195, 165, 0.15)';" onblur="this.style.borderColor='rgba(85, 78, 73, 0.15)'; this.style.boxShadow='none';">
                </div>
                
                <div class="admin-form-group" style="margin-bottom: 0;">
                    <label for="setting_bank_account_number" style="font-weight: 600; color: #554e49; font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px; display: block;">Account Number</label>
                    <input type="text" name="bank_account_number" id="setting_bank_account_number" required value="<?php echo htmlspecialchars($settings['bank_account_number'] ?? '1234-5678-9012'); ?>" placeholder="e.g. 0917-123-4567" style="width: 100%; padding: 12px 16px; border-radius: 10px; border: 1px solid rgba(85, 78, 73, 0.15); background: #fff; font-family: inherit; font-size: 14px; box-sizing: border-box; transition: all 0.3s ease; outline: none;" onfocus="this.style.borderColor='rgba(216, 195, 165, 0.8)'; this.style.boxShadow='0 0 0 3px rgba(216, 195, 165, 0.15)';" onblur="this.style.borderColor='rgba(85, 78, 73, 0.15)'; this.style.boxShadow='none';">
                </div>
                
                <div style="grid-column: 1 / -1; display: flex; justify-content: flex-end; margin-top: 12px;">
                    <button type="submit" style="width: auto; padding: 12px 36px; margin-top: 0; display: inline-flex; align-items: center; gap: 8px; border-radius: 30px; font-weight: 600; background: #554e49; color: #fff; border: none; font-size: 14px; cursor: pointer; transition: all 0.2s ease; box-shadow: 0 4px 14px rgba(85, 78, 73, 0.15);" onmouseover="this.style.background='#3e3530'; this.style.transform='translateY(-1px)';" onmouseout="this.style.background='#554e49'; this.style.transform='translateY(0)';">
                        <i class="fa-solid fa-floppy-disk"></i> &nbsp;Save Settings
                    </button>
                </div>
            </form>
        </div>

        <div class="admin-panel">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h3 style="margin: 0; color: #3e3530; font-size: 18px; font-weight: 500; letter-spacing: -0.3px;">Service Hierarchy</h3>
                <button class="btn-add-new" onclick="openServiceModal('', '', '')"><i class="fa-regular fa-plus"></i> Add Main Category</button>
            </div>

            <div class="hierarchy-container">
                <?php if (empty($services)): ?>
                    <div class="empty-state">
                        <i class="fa-regular fa-folder-open" style="opacity: 0.4;"></i>
                        <p>No main categories yet. Add your first category to get started.</p>
                    </div>
                <?php else: ?>
                    <?php
                    // Organize data hierarchically
                    $subServicesByService = [];
                    foreach ($sub_services as $sub) {
                        $subServicesByService[$sub['service_id']][] = $sub;
                    }
                    $itemsBySubService = [];
                    foreach ($service_items as $item) {
                        $itemsBySubService[$item['sub_service_id']][] = $item;
                    }
                    ?>

                    <?php foreach ($services as $service):
                        $serviceSubs = $subServicesByService[$service['id']] ?? [];
                        $subCount = count($serviceSubs);
                    ?>
                        <div class="main-category-card" data-service-id="<?php echo $service['id']; ?>">
                            <!-- Main Category Header -->
                            <div class="main-category-header" onclick="toggleMainCategory(<?php echo $service['id']; ?>)">
                                <div class="main-category-info">
                                    <div class="main-category-image">
                                            <img src="<?php echo getServiceImage($service['image_path'] ?? '', $service['name']); ?>" alt="<?php echo htmlspecialchars($service['name']); ?>">
                                        </div>
                                    <div>
                                        <h4 class="main-category-title"><?php echo htmlspecialchars($service['name']); ?></h4>
                                        <div class="main-category-meta">
                                            <?php echo $subCount; ?> sub-categor<?php echo $subCount === 1 ? 'y' : 'ies'; ?>
                                            <?php
                                            $totalItems = 0;
                                            foreach ($serviceSubs as $sub) {
                                                $totalItems += count($itemsBySubService[$sub['id']] ?? []);
                                            }
                                            echo ' • ' . $totalItems . ' service item' . ($totalItems === 1 ? '' : 's');
                                            ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="main-category-actions">
                                    <button class="btn-icon btn-icon-edit" onclick="event.stopPropagation(); openServiceModal(<?php echo $service['id']; ?>, '<?php echo htmlspecialchars(addslashes($service['name'])); ?>', '<?php echo htmlspecialchars(addslashes($service['image_path'] ?? '')); ?>')">
                                        <i class="fa-regular fa-pen-to-square"></i>
                                    </button>
                                    <button class="btn-icon btn-icon-delete" onclick="event.stopPropagation(); ajaxDelete('delete_service', <?php echo $service['id']; ?>, 'service', 'Delete this category and all its sub-categories and items?')">
                                        <i class="fa-regular fa-trash-can"></i>
                                    </button>
                                    <button class="expand-btn" id="expand-btn-<?php echo $service['id']; ?>">
                                        <i class="fa-solid fa-angle-down"></i>
                                    </button>
                                </div>
                            </div>

                            <!-- Main Category Content (Sub-Categories) -->
                            <div class="main-category-content" id="main-content-<?php echo $service['id']; ?>">
                                <button class="btn-small btn-small-add add-sub-btn" onclick="openSubModal('', <?php echo $service['id']; ?>, '', '', 'add')">
                                    <i class="fa-regular fa-plus"></i> Add Sub-Category
                                </button>

                                <?php if (empty($serviceSubs)): ?>
                                    <div class="no-sub-categories">
                                        <i class="fa-regular fa-folder" style="margin-right: 8px; opacity: 0.5;"></i>
                                        No sub-categories yet. Add one to organize your services.
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($serviceSubs as $sub):
                                        $subItems = $itemsBySubService[$sub['id']] ?? [];
                                        $itemCount = count($subItems);
                                    ?>
                                        <div class="sub-category-section" data-sub-id="<?php echo $sub['id']; ?>">
                                            <!-- Sub-Category Header -->
                                            <div class="sub-category-header" onclick="toggleSubCategory(<?php echo $sub['id']; ?>)">
                                                <div class="sub-category-info">
                                                    <div class="sub-category-image">
                                                            <img src="<?php echo getServiceImage($sub['image_path'] ?? '', $sub['name']); ?>" alt="<?php echo htmlspecialchars($sub['name']); ?>">
                                                        </div>
                                                    <h5 class="sub-category-title"><?php echo htmlspecialchars($sub['name']); ?></h5>
                                                    <span style="font-size: 12px; color: #9c8b7e; margin-left: 8px;">
                                                        (<?php echo $itemCount; ?> item<?php echo $itemCount === 1 ? '' : 's'; ?>)
                                                    </span>
                                                </div>
                                                <div class="sub-category-actions">
                                                    <button class="btn-icon btn-icon-edit" onclick="event.stopPropagation(); openSubModal(<?php echo $sub['id']; ?>, <?php echo $sub['service_id']; ?>, '<?php echo htmlspecialchars(addslashes($sub['name'])); ?>', '<?php echo htmlspecialchars(addslashes($sub['image_path'])); ?>')">
                                                        <i class="fa-regular fa-pen-to-square"></i>
                                                    </button>
                                                    <button class="btn-icon btn-icon-delete" onclick="event.stopPropagation(); ajaxDelete('delete_sub_service', <?php echo $sub['id']; ?>, 'sub', 'Delete this sub-category and all its service items?')">
                                                        <i class="fa-regular fa-trash-can"></i>
                                                    </button>
                                                    <button class="expand-btn" id="sub-expand-btn-<?php echo $sub['id']; ?>">
                                                        <i class="fa-solid fa-angle-down"></i>
                                                    </button>
                                                </div>
                                            </div>

                                            <!-- Sub-Category Content (Service Items) -->
                                            <div class="sub-category-content" id="sub-content-<?php echo $sub['id']; ?>">
                                                <div style="margin-bottom: 12px;">
                                                    <button class="btn-small btn-small-add" onclick="openItemModal('', <?php echo $sub['id']; ?>, '', '', '', '', '', 'add', '')">
                                                        <i class="fa-regular fa-plus"></i> Add Service Item
                                                    </button>
                                                </div>

                                                <?php if (empty($subItems)): ?>
                                                    <div class="empty-state" style="padding: 20px;">
                                                        <p>No service items yet in this sub-category.</p>
                                                    </div>
                                                <?php else: ?>
                                                    <table class="service-items-table">
                                                        <thead>
                                                            <tr>
                                                                <th>Service Name</th>
                                                                <th>Description</th>
                                                                <th>Price</th>
                                                                <th>Duration</th>
                                                                <th style="text-align: right;">Actions</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <?php foreach ($subItems as $item): ?>
                                                                <tr data-item-id="<?php echo $item['id']; ?>">
                                                                    <td class="item-name"><?php echo htmlspecialchars($item['name']); ?></td>
                                                                    <td class="item-desc"><?php echo htmlspecialchars($item['description'] ?? '-'); ?></td>
                                                                    <td class="price-tag"><?php
                                                                        $pminFmt = formatPrice($item['price'] ?? '0');
                                                                        $pmaxFmt = formatPriceMax($item['price_max'] ?? null);
                                                                        echo $pmaxFmt ? $pminFmt.' – '.$pmaxFmt : $pminFmt;
                                                                    ?></td>
                                                                    <td><span class="duration-tag"><?php echo $item['duration_minutes'] ?? '-'; ?> mins</span></td>
                                                                    <td style="text-align: right;">
                                                                        <button class="btn-icon btn-icon-edit" onclick="openItemModal(<?php echo $item['id']; ?>, <?php echo $item['sub_service_id']; ?>, '<?php echo htmlspecialchars(addslashes($item['name'])); ?>', '<?php echo htmlspecialchars(addslashes($item['description'] ?? '')); ?>', '<?php echo $item['price'] ?? ''; ?>', '<?php echo $item['price_max'] ?? ''; ?>', '<?php echo $item['duration_minutes'] ?? ''; ?>', '<?php echo htmlspecialchars(addslashes($item['image_path'] ?? '')); ?>', '<?php echo $item['resource_type_id'] ?? ''; ?>')">
                                                                            <i class="fa-regular fa-pen-to-square"></i>
                                                                        </button>
                                                                        <button class="btn-icon btn-icon-delete" onclick="ajaxDelete('delete_item', <?php echo $item['id']; ?>, 'item', 'Delete this service item?')">
                                                                            <i class="fa-regular fa-trash-can"></i>
                                                                        </button>
                                                                    </td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                        </tbody>
                                                    </table>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Crop Modal -->
    <div class="admin-modal-overlay" id="cropModal" style="z-index:3000;">
        <div class="admin-modal-box" style="max-width:560px;width:95%;">
            <button class="close-modal" onclick="cancelCrop()"><i class="fa-solid fa-xmark"></i></button>
            <h4 style="margin-bottom:16px;">Crop Image</h4>
            <div style="width:100%;max-height:380px;overflow:hidden;border-radius:10px;background:#1a1a1a;">
                <img id="cropSource" src="" alt="Crop" style="max-width:100%;display:block;">
            </div>
            <div style="display:flex;align-items:center;gap:10px;margin-top:16px;flex-wrap:wrap;">
                <span style="font-size:12px;color:#9c8b7e;flex:1;">Drag to reposition &bull; Pinch or scroll to zoom &bull; Drag corners to resize</span>
                <button type="button" onclick="confirmCrop()" style="padding:10px 24px;background:#554e49;color:#fff;border:none;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;" onmouseover="this.style.background='#3e3530'" onmouseout="this.style.background='#554e49'">Use This Crop</button>
                <button type="button" onclick="cancelCrop()" style="padding:10px 18px;background:#f5f3f1;color:#554e49;border:1px solid rgba(85,78,73,0.2);border-radius:10px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;">Cancel</button>
            </div>
        </div>
    </div>

    <!-- modal: service -->
    <div class="admin-modal-overlay" id="serviceModal">
        <div class="admin-modal-box">
            <button class="close-modal" onclick="closeModal('serviceModal')"><i class="fa-solid fa-xmark"></i></button>
            <h4 id="serviceModalTitle">Add Service Category</h4>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" id="serviceAction" value="add_service">
                <input type="hidden" name="id" id="serviceId" value="">
                <input type="hidden" name="existing_image_path" id="serviceExistingImagePath" value="">
                <div class="admin-form-group">
                    <label>Category Name</label>
                    <input type="text" name="name" id="serviceName" required placeholder="e.g. Hair Styling">
                </div>
                <div class="admin-form-group">
                    <label>Category Image</label>
                    <div class="file-upload-wrapper">
                        <input type="file" name="service_image_file" id="serviceImageFile" accept="image/png,image/jpeg,image/webp" class="file-upload-input">
                        <label for="serviceImageFile" class="file-upload-label" id="mainFileLabel">
                            <i class="fa-regular fa-image"></i>
                            <span class="file-text" id="mainFileText">Choose image...</span>
                        </label>
                        <button type="button" class="file-clear-btn" id="clearFileBtn" style="display:none;">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                    <div class="field-help">Choose an image, then crop it to fit.</div>
                    <div id="newImagePreview" class="new-image-preview" style="display:none;">
                        <img id="newImageImg" src="" alt="Preview">
                    </div>
                </div>
                <input type="hidden" name="remove_image" id="removeImage" value="0">
                <div class="admin-form-group" id="currentImagePreview" style="display:none;">
                    <label>Current Image</label>
                    <div class="image-preview-box">
                        <img id="currentImageImg" src="" alt="Current image">
                        <button type="button" class="remove-image-btn" id="removeImageBtn" title="Remove image">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                </div>
                <button type="submit" class="modal-submit-btn">Save Category</button>
            </form>
        </div>
    </div>

    <!-- modal: sub service -->
    <div class="admin-modal-overlay" id="subModal">
        <div class="admin-modal-box">
            <button class="close-modal" onclick="closeModal('subModal')"><i class="fa-solid fa-xmark"></i></button>
            <h4 id="subModalTitle">Add Sub-Category</h4>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" id="subAction" value="add_sub_service">
                <input type="hidden" name="id" id="subId" value="">
                <input type="hidden" name="existing_image_path" id="subExistingImagePath" value="">
                <div class="admin-form-group">
                    <label>Main Parent Category</label>
                    <select name="service_id" id="subParentId" required>
                        <option value="">-- Choose Main Category --</option>
                        <?php foreach($services as $srv): ?>
                            <option value="<?php echo $srv['id']; ?>"><?php echo htmlspecialchars($srv['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="admin-form-group">
                    <label>Sub-Category Name</label>
                    <input type="text" name="name" id="subName" required placeholder="e.g. Cuts & Styling">
                </div>
                <div class="admin-form-group">
                    <label>Card Image</label>
                    <div class="file-upload-wrapper">
                        <input type="file" name="sub_image_file" id="subImageFile" accept="image/png,image/jpeg,image/webp" class="file-upload-input">
                        <label for="subImageFile" class="file-upload-label" id="subFileLabel">
                            <i class="fa-regular fa-image"></i>
                            <span class="file-text" id="subFileText">Choose image...</span>
                        </label>
                        <button type="button" class="file-clear-btn" id="subClearFileBtn" style="display:none;">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                    <div class="field-help">Choose an image, then crop it to fit.</div>
                    <div id="subImagePreview" class="new-image-preview" style="display:none;">
                        <img id="subImageImg" src="" alt="Preview">
                    </div>
                </div>
                <input type="hidden" name="remove_sub_image" id="removeSubImage" value="0">
                <div class="admin-form-group" id="subCurrentImagePreview" style="display:none;">
                    <label>Current Image</label>
                    <div class="image-preview-box">
                        <img id="subCurrentImageImg" src="" alt="Current image">
                        <button type="button" class="remove-image-btn" id="removeSubImageBtn" title="Remove image">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                </div>
                <button type="submit" class="modal-submit-btn">Save Sub-Category</button>
            </form>
        </div>
    </div>

    <!-- modal: service item -->
    <div class="admin-modal-overlay" id="itemModal">
        <div class="admin-modal-box">
            <button class="close-modal" onclick="closeModal('itemModal')"><i class="fa-solid fa-xmark"></i></button>
            <h4 id="itemModalTitle">Add Service Offering (Item)</h4>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" id="itemAction" value="add_item">
                <input type="hidden" name="id" id="itemId" value="">
                <input type="hidden" name="existing_image_path" id="itemExistingImagePath" value="">
                <div class="admin-form-group">
                    <label>Parent Sub-Category</label>
                    <select name="sub_service_id" id="itemParentId" required>
                        <option value="">-- Choose Sub-Category --</option>
                        <?php foreach($sub_services as $sub): ?>
                            <option value="<?php echo $sub['id']; ?>"><?php echo htmlspecialchars($sub['service_name'] . ' -> ' . $sub['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="admin-form-group">
                    <label>Item Name</label>
                    <input type="text" name="name" id="itemName" required placeholder="e.g. Women's Cut">
                </div>
                <div class="admin-form-group">
                    <label>Description</label>
                    <textarea name="description" id="itemDesc" rows="3" placeholder="Explain the service..."></textarea>
                </div>
                <div style="display:flex; gap:10px;">
                    <div class="admin-form-group" style="flex:1;">
                        <label>Min Price (PHP)</label>
                        <input type="text" name="price" id="itemPrice" placeholder="e.g. 300 or 500+">
                    </div>
                    <div class="admin-form-group" style="flex:1;">
                        <label>Max Price (PHP)</label>
                        <input type="text" name="price_max" id="itemPriceMax" placeholder="e.g. 500 or 1000+">
                    </div>
                </div>
                <div class="admin-form-group">
                    <label>Duration (Mins)</label>
                    <input type="number" name="duration_minutes" id="itemDur" placeholder="60">
                </div>
                <div class="admin-form-group">
                    <label>Resource Type <small style="color:#8a8480;font-weight:400;">(Optional - for managing salon resources)</small></label>
                    <select name="resource_type_id" id="itemResourceType">
                        <option value="">-- None (no resource tracking) --</option>
                        <?php foreach($resource_types as $rt): ?>
                            <option value="<?php echo $rt['id']; ?>"><?php echo htmlspecialchars($rt['name']); ?> (<?php echo $rt['total_count']; ?> available)</option>
                        <?php endforeach; ?>
                    </select>
                    <div class="field-help">Assign to track resource availability (e.g., Salon Chairs, Nail Stations)</div>
                </div>
                <div class="admin-form-group">
                    <label>Service Image</label>
                    <div class="file-upload-wrapper">
                        <input type="file" name="item_image_file" id="itemImageFile" accept="image/png,image/jpeg,image/webp" class="file-upload-input">
                        <label for="itemImageFile" class="file-upload-label" id="itemFileLabel">
                            <i class="fa-regular fa-image"></i>
                            <span class="file-text" id="itemFileText">Choose image...</span>
                        </label>
                        <button type="button" class="file-clear-btn" id="itemClearFileBtn" style="display:none;">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                    <div class="field-help">Choose an image, then crop it to fit.</div>
                    <div id="itemImagePreview" class="new-image-preview" style="display:none;">
                        <img id="itemImageImg" src="" alt="Preview">
                    </div>
                </div>
                <input type="hidden" name="remove_item_image" id="removeItemImage" value="0">
                <div class="admin-form-group" id="itemCurrentImagePreview" style="display:none;">
                    <label>Current Image</label>
                    <div class="image-preview-box">
                        <img id="itemCurrentImageImg" src="" alt="Current image">
                        <button type="button" class="remove-image-btn" id="removeItemImageBtn" title="Remove image">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                </div>
                <button type="submit" class="modal-submit-btn">Save Service Offering</button>
            </form>
        </div>
    </div>


    <script>
        // Accordion toggle functions
        function toggleMainCategory(serviceId) {
            const content = document.getElementById('main-content-' + serviceId);
            const btn = document.getElementById('expand-btn-' + serviceId);
            const header = btn.closest('.main-category-header');

            if (content.classList.contains('expanded')) {
                content.classList.remove('expanded');
                btn.classList.remove('rotated');
                header.classList.remove('expanded');
            } else {
                content.classList.add('expanded');
                btn.classList.add('rotated');
                header.classList.add('expanded');
            }
        }

        function toggleSubCategory(subId) {
            const content = document.getElementById('sub-content-' + subId);
            const btn = document.getElementById('sub-expand-btn-' + subId);
            const header = btn.closest('.sub-category-header');

            if (content.classList.contains('expanded')) {
                content.classList.remove('expanded');
                btn.classList.remove('rotated');
                header.classList.remove('expanded');
            } else {
                content.classList.add('expanded');
                btn.classList.add('rotated');
                header.classList.add('expanded');
            }
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('active');
        }

        // Allow closing modal by clicking outside the box
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('admin-modal-overlay')) {
                e.target.classList.remove('active');
                if (e.target.id === 'cropModal') {
                    cancelCrop();
                }
            }
        });

        function openServiceModal(id, name, imagePath) {
            document.getElementById('serviceAction').value = id ? 'edit_service' : 'add_service';
            document.getElementById('serviceModalTitle').innerText = id ? 'Edit Main Category' : 'Add Main Category';
            document.getElementById('serviceId').value = id || '';
            document.getElementById('serviceName').value = name || '';
            document.getElementById('serviceExistingImagePath').value = imagePath || '';
            document.getElementById('removeImage').value = '0';
            resetFileUpload();

            const previewBox = document.getElementById('currentImagePreview');
            const previewImg = document.getElementById('currentImageImg');

            var hasImg = id && imagePath && imagePath.indexOf('default.png') === -1;
            previewBox.style.display = hasImg ? 'block' : 'none';
            previewImg.src = hasImg ? imagePath : '';

            document.getElementById('serviceModal').classList.add('active');
        }

        /* ═══════════ CROPPER ═══════════ */
        var _cropperInstance  = null;
        var _cropTargetInput  = null; // the file <input> we're cropping for
        var _cropFileName     = '';
        var _cropFileType     = 'image/jpeg';

        // Config per input id
        // service-card: 250px wide × 320px tall  → 25:32
        // sub-card img: full-width × 250px tall  → ~1:1 (square)
        // item image:   no fixed container       → 4:3
        var _cropCfg = {
            'serviceImageFile': { preview: 'newImagePreview',  img: 'newImageImg',  label: 'mainFileLabel', text: 'mainFileText',  clear: 'clearFileBtn',   reset: resetFileUpload,    ratio: 25/32 },
            'subImageFile':     { preview: 'subImagePreview',  img: 'subImageImg',  label: 'subFileLabel',  text: 'subFileText',   clear: 'subClearFileBtn', reset: resetSubFileUpload, ratio: 1     },
            'itemImageFile':    { preview: 'itemImagePreview', img: 'itemImageImg', label: 'itemFileLabel', text: 'itemFileText',  clear: 'itemClearFileBtn',reset: resetItemFileUpload,ratio: 4/3  },
        };

        function openCropModal(file, inputEl) {
            _cropTargetInput = inputEl;
            _cropFileName    = file.name;
            _cropFileType    = file.type || 'image/jpeg';
            var reader = new FileReader();
            reader.onload = function(ev) {
                var src = document.getElementById('cropSource');
                src.src = ev.target.result;
                document.getElementById('cropModal').classList.add('active');
                // Destroy previous instance
                if (_cropperInstance) { _cropperInstance.destroy(); _cropperInstance = null; }
                var cfg = _cropCfg[inputEl.id] || {};
                _cropperInstance = new Cropper(src, {
                    aspectRatio: cfg.ratio || NaN,
                    viewMode: 1,
                    dragMode: 'move',
                    autoCropArea: 0.85,
                    restore: false,
                    guides: true,
                    center: true,
                    highlight: false,
                    cropBoxMovable: true,
                    cropBoxResizable: true,
                    toggleDragModeOnDblclick: false,
                });
            };
            reader.readAsDataURL(file);
        }

        function confirmCrop() {
            if (!_cropperInstance || !_cropTargetInput) return;
            var canvas = _cropperInstance.getCroppedCanvas({ maxWidth: 1600, maxHeight: 1600, imageSmoothingQuality: 'high' });
            canvas.toBlob(function(blob) {
                // Inject blob back into file input via DataTransfer
                var dt   = new DataTransfer();
                var ext  = _cropFileType === 'image/png' ? 'png' : (_cropFileType === 'image/webp' ? 'webp' : 'jpg');
                var name = _cropFileName.replace(/\.[^.]+$/, '') + '_cropped.' + ext;
                dt.items.add(new File([blob], name, { type: _cropFileType }));
                _cropTargetInput.files = dt.files;

                // Show preview
                var cfg = _cropCfg[_cropTargetInput.id] || {};
                var previewEl = document.getElementById(cfg.preview);
                var imgEl     = document.getElementById(cfg.img);
                var labelEl   = document.getElementById(cfg.label);
                var textEl    = document.getElementById(cfg.text);
                var clearEl   = document.getElementById(cfg.clear);
                var url = URL.createObjectURL(blob);
                if (imgEl)     { imgEl.src = url; }
                if (previewEl) { previewEl.style.display = 'block'; }
                if (textEl)    { textEl.textContent = name; }
                if (labelEl)   { labelEl.classList.add('has-file'); }
                if (clearEl)   { clearEl.style.display = 'flex'; }

                closeCropModal();
            }, _cropFileType, 0.92);
        }

        function cancelCrop() {
            closeCropModal();
            // Reset the file input so no file is selected
            if (_cropTargetInput) {
                var cfg = _cropCfg[_cropTargetInput.id];
                if (cfg && typeof cfg.reset === 'function') cfg.reset();
            }
        }

        function closeCropModal() {
            document.getElementById('cropModal').classList.remove('active');
            if (_cropperInstance) { _cropperInstance.destroy(); _cropperInstance = null; }
            _cropTargetInput = null;
        }

        // Attach change → open crop modal for all three inputs
        ['serviceImageFile', 'subImageFile', 'itemImageFile'].forEach(function(inputId) {
            document.getElementById(inputId).addEventListener('change', function(e) {
                var file = e.target.files[0];
                if (file) {
                    openCropModal(file, this);
                }
                // Reset input value so re-selecting same file re-triggers change
                this.value = '';
            });
        });

        function resetFileUpload() {
            document.getElementById('serviceImageFile').value = '';
            document.getElementById('newImagePreview').style.display = 'none';
            document.getElementById('newImageImg').src = '';
            document.getElementById('mainFileText').textContent = 'Choose image...';
            document.getElementById('mainFileLabel').classList.remove('has-file');
            document.getElementById('clearFileBtn').style.display = 'none';
        }

        function resetSubFileUpload() {
            document.getElementById('subImageFile').value = '';
            document.getElementById('subImagePreview').style.display = 'none';
            document.getElementById('subImageImg').src = '';
            document.getElementById('subFileText').textContent = 'Choose image...';
            document.getElementById('subFileLabel').classList.remove('has-file');
            document.getElementById('subClearFileBtn').style.display = 'none';
        }

        function resetItemFileUpload() {
            document.getElementById('itemImageFile').value = '';
            document.getElementById('itemImagePreview').style.display = 'none';
            document.getElementById('itemImageImg').src = '';
            document.getElementById('itemFileText').textContent = 'Choose image...';
            document.getElementById('itemFileLabel').classList.remove('has-file');
            document.getElementById('itemClearFileBtn').style.display = 'none';
        }

        document.getElementById('clearFileBtn').addEventListener('click',    resetFileUpload);
        document.getElementById('subClearFileBtn').addEventListener('click', resetSubFileUpload);
        document.getElementById('itemClearFileBtn').addEventListener('click', resetItemFileUpload);

        document.getElementById('removeImageBtn').addEventListener('click', function() {
            document.getElementById('removeImage').value = '1';
            document.getElementById('currentImagePreview').style.display = 'none';
            document.getElementById('currentImageImg').src = '';
        });

        document.getElementById('removeSubImageBtn').addEventListener('click', function() {
            document.getElementById('removeSubImage').value = '1';
            document.getElementById('subCurrentImagePreview').style.display = 'none';
            document.getElementById('subCurrentImageImg').src = '';
        });

        document.getElementById('removeItemImageBtn').addEventListener('click', function() {
            document.getElementById('removeItemImage').value = '1';
            document.getElementById('itemCurrentImagePreview').style.display = 'none';
            document.getElementById('itemCurrentImageImg').src = '';
        });

        function openSubModal(id, parentId, name, image, mode) {
            document.getElementById('subAction').value = id ? 'edit_sub_service' : 'add_sub_service';
            document.getElementById('subModalTitle').innerText = id ? 'Edit Sub-Category' : 'Add Sub-Category';
            document.getElementById('subId').value = id || '';
            document.getElementById('subParentId').value = parentId || '';
            document.getElementById('subName').value = name || '';
            document.getElementById('subExistingImagePath').value = image || '';
            document.getElementById('removeSubImage').value = '0';
            resetSubFileUpload();
            var subCurPrev = document.getElementById('subCurrentImagePreview');
            var subCurImg  = document.getElementById('subCurrentImageImg');
            var hasSubImg = id && image && image.indexOf('default.png') === -1;
            subCurPrev.style.display = hasSubImg ? 'block' : 'none';
            subCurImg.src = hasSubImg ? image : '';
            document.getElementById('subModal').classList.add('active');
        }

        function openItemModal(id, subId, name, desc, price, priceMax, dur, image, resourceTypeId) {
            document.getElementById('itemAction').value = id ? 'edit_item' : 'add_item';
            document.getElementById('itemModalTitle').innerText = id ? 'Edit Service Offering' : 'Add Service Offering';
            document.getElementById('itemId').value = id || '';
            document.getElementById('itemParentId').value = subId || '';
            document.getElementById('itemName').value = name || '';
            document.getElementById('itemDesc').value = desc || '';
            document.getElementById('itemPrice').value = price || '';
            document.getElementById('itemPriceMax').value = priceMax || '';
            document.getElementById('itemDur').value = dur || '';
            document.getElementById('itemResourceType').value = resourceTypeId || '';
            document.getElementById('itemExistingImagePath').value = image || '';
            document.getElementById('removeItemImage').value = '0';
            resetItemFileUpload();
            var itemCurPrev = document.getElementById('itemCurrentImagePreview');
            var itemCurImg  = document.getElementById('itemCurrentImageImg');
            var hasItemImg = id && image && image.indexOf('default.png') === -1;
            itemCurPrev.style.display = hasItemImg ? 'block' : 'none';
            itemCurImg.src = hasItemImg ? image : '';
            document.getElementById('itemModal').classList.add('active');
        }
    </script>
    <script src="assets/js/toast.js?v=<?php echo filemtime('assets/js/toast.js'); ?>"></script>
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

        /* ---- AJAX for all admin_services forms ---- */
        function ajaxServiceForm(form, onSuccess) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var data = new FormData(form);
                data.set('ajax', '1');
                fetch('admin_services.php', { method: 'POST', body: data })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        showToast(res.message, res.success ? 'success' : 'error');
                        if (res.success && typeof onSuccess === 'function') onSuccess(res);
                    })
                    .catch(function () { showToast('Network error. Please try again.', 'error'); });
            });
        }

        /* ---- AJAX delete ---- */
        function ajaxDelete(action, id, type, confirmMsg) {
            var doDelete = function() {
                var data = new FormData();
                data.set('action', action);
                data.set('id', id);
                data.set('ajax', '1');
                fetch('admin_services.php', { method: 'POST', body: data })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        showToast(res.message, res.success ? 'success' : 'error');
                        if (!res.success) return;
                        if (type === 'service') {
                            var card = document.querySelector('.main-category-card[data-service-id="' + id + '"]');
                            if (card) { card.style.transition = 'opacity 0.3s'; card.style.opacity = '0'; setTimeout(function () { card.remove(); }, 300); }
                            /* Remove from #subParentId */
                            var spOpt = document.querySelector('#subParentId option[value="' + id + '"]');
                            if (spOpt) spOpt.remove();
                        } else if (type === 'sub') {
                            var sec = document.querySelector('.sub-category-section[data-sub-id="' + id + '"]');
                            if (sec) {
                                var serviceId = sec.closest('.main-category-card') ? sec.closest('.main-category-card').dataset.serviceId : null;
                                sec.style.transition = 'opacity 0.3s'; sec.style.opacity = '0';
                                setTimeout(function () { sec.remove(); if (serviceId) _refreshMainMeta(serviceId); }, 300);
                            }
                            /* Remove from #itemParentId */
                            var ipOpt = document.querySelector('#itemParentId option[value="' + id + '"]');
                            if (ipOpt) ipOpt.remove();
                        } else if (type === 'item') {
                            var row = document.querySelector('tr[data-item-id="' + id + '"]');
                            if (row) {
                                var subId = null;
                                var subSec = row.closest('.sub-category-section');
                                if (subSec) subId = subSec.dataset.subId;
                                row.style.transition = 'opacity 0.3s'; row.style.opacity = '0';
                                setTimeout(function () {
                                    var tbody = row.parentNode;
                                    row.remove();
                                    if (tbody && tbody.rows.length === 0) {
                                        var table = tbody.closest('table');
                                        if (table) { var emptyDiv = document.createElement('div'); emptyDiv.className = 'empty-state'; emptyDiv.style.padding = '20px'; emptyDiv.innerHTML = '<p>No service items yet in this sub-category.</p>'; table.replaceWith(emptyDiv); }
                                    }
                                    if (subId) { _refreshSubMeta(subId); var svcCard = document.querySelector('.sub-category-section[data-sub-id="' + subId + '"]'); if (svcCard) { var mc = svcCard.closest('.main-category-card'); if (mc) _refreshMainMeta(mc.dataset.serviceId); } }
                                }, 300);
                            }
                        }
                    })
                    .catch(function () { showToast('Network error. Please try again.', 'error'); });
            };

            if (typeof showConfirmDelete === 'function') {
                showConfirmDelete(confirmMsg, doDelete);
            } else if (confirm(confirmMsg)) {
                doDelete();
            }
        }

        /* ---- DOM patch helpers ---- */
        function patchServiceCard(res) {
            var card = document.querySelector('.main-category-card[data-service-id="' + res.id + '"]');
            if (!card) return;
            var info = card.querySelector('.main-category-info');
            /* Update image — always show image (real or placeholder) */
            var imgBox  = info.querySelector('.main-category-image');
            var imgSrc = res.image_path || ('assets/placeholder.php?name=' + encodeURIComponent(res.name) + '&w=500&h=640');
            if (!imgBox) {
                imgBox = document.createElement('div');
                imgBox.className = 'main-category-image';
                imgBox.innerHTML = '<img src="' + imgSrc + '" alt="">';
                info.prepend(imgBox);
            } else {
                imgBox.querySelector('img').src = imgSrc;
                imgBox.querySelector('img').alt = res.name;
            }
            /* Update title */
            var titleEl = card.querySelector('.main-category-title');
            if (titleEl) titleEl.textContent = res.name;
            /* Update edit button onclick */
            var editBtn = card.querySelector('.btn-icon-edit');
            if (editBtn) editBtn.setAttribute('onclick',
                "event.stopPropagation(); openServiceModal(" + res.id + ", '" +
                res.name.replace(/'/g, "\\'") + "', '" + (res.image_path || '').replace(/'/g, "\\'") + "')");
            /* Keep #subParentId option text in sync */
            var spOpt2 = document.querySelector('#subParentId option[value="' + res.id + '"]');
            if (spOpt2) spOpt2.textContent = res.name;
        }

        function patchSubCard(res) {
            var sec = document.querySelector('.sub-category-section[data-sub-id="' + res.id + '"]');
            if (!sec) return;
            var info = sec.querySelector('.sub-category-info');
            /* Update image — always show image (real or placeholder) */
            var imgBox = info.querySelector('.sub-category-image');
            var imgSrc = (res.image_path && res.image_path.indexOf('default.png') === -1)
                ? res.image_path
                : ('assets/placeholder.php?name=' + encodeURIComponent(res.name) + '&w=500&h=640');
            if (!imgBox) {
                imgBox = document.createElement('div');
                imgBox.className = 'sub-category-image';
                imgBox.innerHTML = '<img src="' + imgSrc + '" alt="">';
                info.prepend(imgBox);
            } else {
                imgBox.querySelector('img').src = imgSrc;
                imgBox.querySelector('img').alt = res.name;
            }
            /* Update title */
            var titleEl = sec.querySelector('.sub-category-title');
            if (titleEl) titleEl.textContent = res.name;
            /* Update edit button onclick */
            var editBtn = sec.querySelector('.sub-category-actions .btn-icon-edit');
            if (editBtn) editBtn.setAttribute('onclick',
                "event.stopPropagation(); openSubModal(" + res.id + ", " + res.service_id + ", '" +
                res.name.replace(/'/g, "\\'") + "', '" + (res.image_path || '').replace(/'/g, "\\'") + "')");
            /* Keep #itemParentId option text in sync */
            var ipOpt2 = document.querySelector('#itemParentId option[value="' + res.id + '"]');
            if (ipOpt2) {
                var pCard2 = document.querySelector('.main-category-card[data-service-id="' + res.service_id + '"]');
                var pName2 = pCard2 ? (pCard2.querySelector('.main-category-title') || {}).textContent || '' : '';
                ipOpt2.textContent = (pName2 ? pName2 + ' -> ' : '') + res.name;
            }
        }

        function _priceLabel(priceMin, priceMax) {
            var rawMin = String(priceMin || '').trim();
            var minPlus = rawMin.slice(-1) === '+';
            var minNum  = parseFloat(minPlus ? rawMin.slice(0, -1) : rawMin) || 0;
            var minFmt  = Math.round(minNum).toLocaleString();

            if (priceMax && String(priceMax).trim() !== '' && String(priceMax).trim() !== '0') {
                var rawMax  = String(priceMax).trim();
                var maxPlus = rawMax.slice(-1) === '+';
                var maxNum  = parseFloat(maxPlus ? rawMax.slice(0, -1) : rawMax);
                if (!isNaN(maxNum) && maxNum > 0) {
                    var maxFmt = Math.round(maxNum).toLocaleString();
                    return '\u20b1' + minFmt + (minPlus ? '+' : '') + ' \u2013 \u20b1' + maxFmt + (maxPlus ? '+' : '');
                }
            }
            return '\u20b1' + minFmt + (minPlus ? '+' : '');
        }

        function patchItemRow(res) {
            var row = document.querySelector('tr[data-item-id="' + res.id + '"]');
            if (!row) return;
            var nameEl = row.querySelector('.item-name');
            var descEl = row.querySelector('.item-desc');
            var priceEl = row.querySelector('.price-tag');
            var durEl   = row.querySelector('.duration-tag');
            if (nameEl)  nameEl.textContent  = res.name;
            if (descEl)  descEl.textContent  = res.description || '-';
            if (priceEl) priceEl.textContent = _priceLabel(res.price, res.price_max);
            if (durEl)   durEl.textContent   = (res.duration || '-') + ' mins';
            /* Update edit button onclick */
            var editBtn = row.querySelector('.btn-icon-edit');
            if (editBtn) editBtn.setAttribute('onclick',
                "openItemModal(" + res.id + ", " + res.sub_service_id + ", '" +
                res.name.replace(/'/g, "\\'") + "', '" + (res.description || '').replace(/'/g, "\\'") + "', '" +
                (res.price || '') + "', '" + (res.price_max || '') + "', '" + (res.duration || '') + "', '" +
                (res.image_path || '').replace(/'/g, "\\'") + "', '" + (res.resource_type_id || '') + "')");
        }

        /* ---- DOM insert helpers ---- */
        function _imgOrIcon(imagePath, imgClass, iconClass, iconTag, name) {
            var isDefault = !imagePath || imagePath.indexOf('default.png') !== -1;
            var src = isDefault
                ? ('assets/placeholder.php?name=' + encodeURIComponent(name || 'Service') + '&w=500&h=640')
                : imagePath;
            return '<div class="' + imgClass + '"><img src="' + src + '" alt=""></div>';
        }

        function insertServiceCard(res) {
            var container = document.querySelector('.hierarchy-container');
            if (!container) return;
            /* Remove empty-state message if present */
            var empty = container.querySelector('.empty-state');
            if (empty) empty.remove();

            var imgHtml = _imgOrIcon(res.image_path, 'main-category-image', 'main-category-icon', 'fa-regular fa-folder-open', res.name);
            var escapedName = res.name.replace(/'/g, "\\'");
            var escapedImg  = (res.image_path || '').replace(/'/g, "\\'");

            var card = document.createElement('div');
            card.className = 'main-category-card';
            card.setAttribute('data-service-id', res.id);
            card.innerHTML =
                '<div class="main-category-header" onclick="toggleMainCategory(' + res.id + ')">' +
                    '<div class="main-category-info">' +
                        imgHtml +
                        '<div>' +
                            '<h4 class="main-category-title">' + res.name + '</h4>' +
                            '<div class="main-category-meta">0 sub-categories &bull; 0 service items</div>' +
                        '</div>' +
                    '</div>' +
                    '<div class="main-category-actions">' +
                        '<button class="btn-icon btn-icon-edit" onclick="event.stopPropagation(); openServiceModal(' + res.id + ', \'' + escapedName + '\', \'' + escapedImg + '\')">' +
                            '<i class="fa-regular fa-pen-to-square"></i>' +
                        '</button>' +
                        '<button class="btn-icon btn-icon-delete" onclick="event.stopPropagation(); ajaxDelete(\'delete_service\', ' + res.id + ', \'service\', \'Delete this category and all its sub-categories and items?\');"><i class="fa-regular fa-trash-can"></i></button>' +
                        '<button class="expand-btn" id="expand-btn-' + res.id + '"><i class="fa-solid fa-angle-down"></i></button>' +
                    '</div>' +
                '</div>' +
                '<div class="main-category-content" id="main-content-' + res.id + '">' +
                    '<button class="btn-small btn-small-add add-sub-btn" onclick="openSubModal(\'\', ' + res.id + ', \'\', \'\', \'add\')">' +
                        '<i class="fa-regular fa-plus"></i> Add Sub-Category' +
                    '</button>' +
                    '<div class="no-sub-categories"><i class="fa-regular fa-folder" style="margin-right:8px;opacity:0.5;"></i>No sub-categories yet. Add one to organize your services.</div>' +
                '</div>';
            container.appendChild(card);
            /* Keep #subParentId in sync */
            var subParentSel = document.getElementById('subParentId');
            if (subParentSel) {
                var opt = document.createElement('option');
                opt.value = res.id;
                opt.textContent = res.name;
                opt.setAttribute('data-service-id', res.id);
                subParentSel.appendChild(opt);
            }
        }

        function insertSubCard(res) {
            var card = document.querySelector('.main-category-card[data-service-id="' + res.service_id + '"]');
            if (!card) return;
            var content = card.querySelector('.main-category-content');
            if (!content) return;
            /* Remove "no sub-categories" placeholder */
            var noSub = content.querySelector('.no-sub-categories');
            if (noSub) noSub.remove();

            var imgHtml = _imgOrIcon(res.image_path, 'sub-category-image', 'sub-category-icon', 'fa-regular fa-folder', res.name);
            var escapedName = res.name.replace(/'/g, "\\'");
            var escapedImg  = (res.image_path || '').replace(/'/g, "\\'");

            var sec = document.createElement('div');
            sec.className = 'sub-category-section';
            sec.setAttribute('data-sub-id', res.id);
            sec.innerHTML =
                '<div class="sub-category-header" onclick="toggleSubCategory(' + res.id + ')">' +
                    '<div class="sub-category-info">' +
                        imgHtml +
                        '<h5 class="sub-category-title">' + res.name + '</h5>' +
                        '<span style="font-size:12px;color:#9c8b7e;margin-left:8px;">(0 items)</span>' +
                    '</div>' +
                    '<div class="sub-category-actions">' +
                        '<button class="btn-icon btn-icon-edit" onclick="event.stopPropagation(); openSubModal(' + res.id + ', ' + res.service_id + ', \'' + escapedName + '\', \'' + escapedImg + '\')">' +
                            '<i class="fa-regular fa-pen-to-square"></i>' +
                        '</button>' +
                        '<button class="btn-icon btn-icon-delete" onclick="event.stopPropagation(); ajaxDelete(\'delete_sub_service\', ' + res.id + ', \'sub\', \'Delete this sub-category and all its service items?\');"><i class="fa-regular fa-trash-can"></i></button>' +
                        '<button class="expand-btn" id="sub-expand-btn-' + res.id + '"><i class="fa-solid fa-angle-down"></i></button>' +
                    '</div>' +
                '</div>' +
                '<div class="sub-category-content" id="sub-content-' + res.id + '">' +
                    '<div style="margin-bottom:12px;">' +
                        '<button class="btn-small btn-small-add" onclick="openItemModal(\'\', ' + res.id + ', \'\', \'\', \'\', \'\', \'\', \'add\')">' +
                            '<i class="fa-regular fa-plus"></i> Add Service Item' +
                        '</button>' +
                    '</div>' +
                    '<div class="empty-state" style="padding:20px;"><p>No service items yet in this sub-category.</p></div>' +
                '</div>';
            content.appendChild(sec);
            /* Update meta count on parent card */
            _refreshMainMeta(res.service_id);
            /* Keep #itemParentId in sync */
            var itemParentSel = document.getElementById('itemParentId');
            if (itemParentSel) {
                var parentName = '';
                var parentCard = document.querySelector('.main-category-card[data-service-id="' + res.service_id + '"]');
                if (parentCard) { var t = parentCard.querySelector('.main-category-title'); if (t) parentName = t.textContent; }
                var opt = document.createElement('option');
                opt.value = res.id;
                opt.textContent = (parentName ? parentName + ' -> ' : '') + res.name;
                opt.setAttribute('data-sub-id', res.id);
                itemParentSel.appendChild(opt);
            }
        }

        function insertItemRow(res) {
            var subContent = document.getElementById('sub-content-' + res.sub_service_id);
            if (!subContent) return;
            /* Remove empty-state if present */
            var empty = subContent.querySelector('.empty-state');
            if (empty) empty.remove();

            /* Create table if it doesn't exist yet */
            var tbody = subContent.querySelector('tbody');
            if (!tbody) {
                var tbl = document.createElement('table');
                tbl.className = 'service-items-table';
                tbl.innerHTML =
                    '<thead><tr>' +
                        '<th>Service Name</th><th>Description</th><th>Price</th><th>Duration</th>' +
                        '<th style="text-align:right;">Actions</th>' +
                    '</tr></thead><tbody></tbody>';
                subContent.appendChild(tbl);
                tbody = tbl.querySelector('tbody');
            }

            var escapedName = res.name.replace(/'/g, "\\'");
            var escapedDesc = (res.description || '').replace(/'/g, "\\'");
            var escapedImg  = (res.image_path || '').replace(/'/g, "\\'");

            var tr = document.createElement('tr');
            tr.setAttribute('data-item-id', res.id);
            tr.innerHTML =
                '<td class="item-name">' + res.name + '</td>' +
                '<td class="item-desc">' + (res.description || '-') + '</td>' +
                '<td class="price-tag">' + _priceLabel(res.price, res.price_max) + '</td>' +
                '<td><span class="duration-tag">' + (res.duration || '-') + ' mins</span></td>' +
                '<td style="text-align:right;">' +
                    '<button class="btn-icon btn-icon-edit" onclick="openItemModal(' + res.id + ', ' + res.sub_service_id + ', \'' + escapedName + '\', \'' + escapedDesc + '\', \'' + (res.price || '') + '\', \'' + (res.price_max || '') + '\', \'' + (res.duration || '') + '\', \'' + escapedImg + '\', \'' + (res.resource_type_id || '') + '\')">' +
                        '<i class="fa-regular fa-pen-to-square"></i>' +
                    '</button>' +
                    '<button class="btn-icon btn-icon-delete" onclick="ajaxDelete(\'delete_item\', ' + res.id + ', \'item\', \'Delete this service item?\');"><i class="fa-regular fa-trash-can"></i></button>' +
                '</td>';
            tbody.appendChild(tr);
            /* Update item count badge on sub-category header */
            _refreshSubMeta(res.sub_service_id);
        }

        function _refreshMainMeta(serviceId) {
            var card = document.querySelector('.main-category-card[data-service-id="' + serviceId + '"]');
            if (!card) return;
            var subCount  = card.querySelectorAll('.sub-category-section').length;
            var itemCount = card.querySelectorAll('tr[data-item-id]').length;
            var meta = card.querySelector('.main-category-meta');
            if (meta) meta.textContent = subCount + ' sub-categor' + (subCount === 1 ? 'y' : 'ies') + ' \u2022 ' + itemCount + ' service item' + (itemCount === 1 ? '' : 's');
        }

        function _refreshSubMeta(subId) {
            var sec = document.querySelector('.sub-category-section[data-sub-id="' + subId + '"]');
            if (!sec) return;
            var count = sec.querySelectorAll('tr[data-item-id]').length;
            var badge = sec.querySelector('.sub-category-info span');
            if (badge) badge.textContent = '(' + count + ' item' + (count === 1 ? '' : 's') + ')';
            /* Also refresh parent main meta */
            var card = sec.closest('.main-category-card');
            if (card) _refreshMainMeta(card.getAttribute('data-service-id'));
        }


        /* Modal forms (add/edit service, sub-service, item) */
        document.querySelectorAll('.admin-modal-overlay form').forEach(function (form) {
            ajaxServiceForm(form, function (res) {
                var action = (form.querySelector('[name="action"]') || {}).value || '';
                if (action === 'edit_service') {
                    patchServiceCard(res);
                } else if (action === 'edit_sub_service') {
                    patchSubCard(res);
                } else if (action === 'edit_item') {
                    patchItemRow(res);
                } else if (action === 'add_service') {
                    insertServiceCard(res);
                } else if (action === 'add_sub_service') {
                    insertSubCard(res);
                } else if (action === 'add_item') {
                    insertItemRow(res);
                }
            });
        });

        /* Delete forms (inline) */
        document.querySelectorAll('form[onsubmit*="confirm"]').forEach(function (form) {
            var origOnsubmit = form.getAttribute('onsubmit');
            form.removeAttribute('onsubmit');
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var msg = (origOnsubmit || '').match(/confirm\('([^']+)'\)/);
                var confirmMsg = msg ? msg[1] : 'Are you sure you want to delete this?';
                if (!window.confirm(confirmMsg)) return;
                var data = new FormData(form);
                data.set('ajax', '1');
                fetch('admin_services.php', { method: 'POST', body: data })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        showToast(res.message, res.success ? 'success' : 'error');
                        if (res.success) {
                            /* Remove the closest card/row */
                            var card = form.closest('.service-card, .sub-card, .item-card, tr, li');
                            if (card) {
                                card.style.transition = 'opacity 0.3s';
                                card.style.opacity = '0';
                                setTimeout(function () { card.remove(); }, 300);
                            }
                        }
                    })
                    .catch(function () { showToast('Network error. Please try again.', 'error'); });
            });
        });

        /* Reservation Settings Form AJAX */
        var resForm = document.getElementById('reservationSettingsForm');
        if (resForm) {
            resForm.addEventListener('submit', function (e) {
                e.preventDefault();
                var btn = resForm.querySelector('button[type="submit"]');
                var origText = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving...';
                
                var data = new FormData(resForm);
                data.set('ajax', '1');
                
                fetch('admin_services.php', { method: 'POST', body: data })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        showToast(res.message, res.success ? 'success' : 'error');
                    })
                    .catch(function () {
                        showToast('Network error. Please try again.', 'error');
                    })
                    .finally(function() {
                        btn.disabled = false;
                        btn.innerHTML = origText;
                    });
            });
        }
    </script>

</body>
</html>