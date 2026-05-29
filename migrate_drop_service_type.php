<?php
/**
 * Safe migration to drop service_type column from service_items
 * Only runs if all records have resource_type_id populated
 */

require_once 'db.php';

echo "=== Safe Migration: Drop service_type column ===\n\n";

// Step 1: Check total records
$total = $pdo->query("SELECT COUNT(*) FROM service_items")->fetchColumn();
echo "Total service_items records: $total\n";

// Step 2: Check records with resource_type_id populated
$with_rt = $pdo->query("SELECT COUNT(*) FROM service_items WHERE resource_type_id IS NOT NULL AND resource_type_id > 0")->fetchColumn();
echo "Records with resource_type_id: $with_rt\n";

// Step 3: Check records missing resource_type_id
$missing = $pdo->query("SELECT COUNT(*) FROM service_items WHERE resource_type_id IS NULL OR resource_type_id = 0")->fetchColumn();
echo "Records MISSING resource_type_id: $missing\n\n";

if ($missing > 0) {
    echo "❌ MIGRATION BLOCKED\n";
    echo "Some records are missing resource_type_id. Fix these first:\n";
    $stmt = $pdo->query("SELECT id, name, service_type, resource_type_id FROM service_items WHERE resource_type_id IS NULL OR resource_type_id = 0 LIMIT 10");
    while ($row = $stmt->fetch()) {
        echo "  - ID {$row['id']}: {$row['name']} (service_type: {$row['service_type']}, resource_type_id: {$row['resource_type_id']})\n";
    }
    exit(1);
}

// Step 4: Check if service_type column exists
$columns = $pdo->query("SHOW COLUMNS FROM service_items LIKE 'service_type'")->fetchAll();
if (empty($columns)) {
    echo "ℹ️ Column 'service_type' does not exist. Nothing to do.\n";
    exit(0);
}

// Step 5: Safe to drop
echo "✅ All records have resource_type_id populated.\n";
echo "Dropping service_type column...\n";

try {
    $pdo->exec("ALTER TABLE service_items DROP COLUMN service_type");
    echo "✅ SUCCESS: service_type column dropped.\n";
} catch (PDOException $e) {
    echo "❌ ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
