<?php
// Prevent browser caching and disable back-forward cache (bfcache)
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: Thu, 01 Jan 1970 00:00:00 GMT");

$host = '127.0.0.1';
$db   = 'lumiere_studio';
$user = 'root'; // Change if your MySQL user is different
$pass = '';     // Change if your MySQL password is not empty

$dsn = "mysql:host=$host;dbname=$db;charset=utf8mb4";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (\PDOException $e) {
    // If database does not exist, we should inform the user
    if ($e->getCode() == 1049) {
        die("Database 'lumiere_studio' does not exist. Please run the sql/database.sql script in MySQL Workbench or phpMyAdmin.");
    } else {
         throw new \PDOException($e->getMessage(), (int)$e->getCode());
    }
}

// Dynamically ensure settings table and default values exist
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        setting_key VARCHAR(50) PRIMARY KEY,
        setting_value VARCHAR(255) NOT NULL
    )");
    
    // Seed default settings
    $default_settings = [
        'reservation_fee' => '100',
        'bank_name' => 'BDO Unibank',
        'bank_account_name' => 'Lumière Studio Inc.',
        'bank_account_number' => '1234-5678-9012',
        'business_hours_start' => '10:00',
        'business_hours_end' => '22:00'
    ];
    
    $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM settings WHERE setting_key = ?");
    $insert_stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)");
    foreach ($default_settings as $k => $v) {
        $check_stmt->execute([$k]);
        if ($check_stmt->fetchColumn() == 0) {
            $insert_stmt->execute([$k, $v]);
        }
    }
    
    // Dynamically ensure users.phone column exists
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN phone VARCHAR(20) NULL AFTER email");
    } catch (\Throwable $e) {}

    // Dynamically ensure appointments table columns exist
    try {
        $pdo->exec("ALTER TABLE appointments ADD COLUMN reference_number VARCHAR(100) NULL");
    } catch (\Throwable $e) {}
    try {
        $pdo->exec("ALTER TABLE appointments ADD COLUMN reservation_fee_paid DECIMAL(10,2) NOT NULL DEFAULT 0.00");
    } catch (\Throwable $e) {}
    try {
        $pdo->exec("ALTER TABLE appointments ADD COLUMN payment_method VARCHAR(50) NULL");
    } catch (\Throwable $e) {}
    
    // Dynamically ensure password_resets table exists
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(255) NOT NULL,
            token VARCHAR(64) NOT NULL UNIQUE,
            expires_at DATETIME NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_token (token),
            INDEX idx_email (email)
        )");
    } catch (\Throwable $e) {}
} catch (\Throwable $e) {
    // Fail silently or log error
}
?>
