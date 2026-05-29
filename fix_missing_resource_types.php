<?php
/**
 * Fix records with missing resource_type_id by mapping from service_type
 */

require_once 'db.php';

echo "=== Fixing missing resource_type_id values ===\n\n";

// Map service_type text to resource_type_id
$typeMap = [
    'Salon Chair' => 1,      // salon_chair
    'Nail Station' => 2,    // nail_station  
    'Therapy Bed' => 3,     // therapy_bed
    'Makeup Station' => 4,  // makeup_station
    'Laser Room' => 5,      // laser_room
];

// Find records with service_type but missing resource_type_id
$stmt = $pdo->query("SELECT id, name, service_type FROM service_items WHERE resource_type_id IS NULL OR resource_type_id = 0");
$toFix = $stmt->fetchAll();

echo "Found " . count($toFix) . " records to fix:\n";

$fixed = 0;
foreach ($toFix as $row) {
    $serviceType = trim($row['service_type']);
    $rtId = $typeMap[$serviceType] ?? null;
    
    if ($rtId) {
        $upd = $pdo->prepare("UPDATE service_items SET resource_type_id = ? WHERE id = ?");
        $upd->execute([$rtId, $row['id']]);
        echo "  ✓ Fixed ID {$row['id']}: {$row['name']} -> resource_type_id = $rtId (from '$serviceType')\n";
        $fixed++;
    } else {
        echo "  ⚠ Could not map ID {$row['id']}: {$row['name']} (service_type: '$serviceType')\n";
    }
}

echo "\nFixed $fixed records.\n";

// Show any remaining unmapped records
$remaining = $pdo->query("SELECT COUNT(*) FROM service_items WHERE resource_type_id IS NULL OR resource_type_id = 0")->fetchColumn();
if ($remaining > 0) {
    echo "\n⚠ $remaining records still need manual attention:\n";
    $stmt = $pdo->query("SELECT id, name, service_type FROM service_items WHERE resource_type_id IS NULL OR resource_type_id = 0");
    while ($row = $stmt->fetch()) {
        echo "  - ID {$row['id']}: {$row['name']} (service_type: {$row['service_type']})\n";
    }
} else {
    echo "\n✅ All records now have resource_type_id populated!\n";
    echo "You can now safely run: php migrate_drop_service_type.php\n";
}
