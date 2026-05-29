<?php
require 'db.php';

echo "=== DEBUG RESOURCE TYPE BLOCKS ===\n\n";

// Fetch resource type blocks exactly as admin_dashboard.php does
$resource_type_blocks = [];
$rtb_q = $pdo->query('SELECT resource_type_id, block_date, block_time FROM resource_type_blocks ORDER BY block_date, block_time');
$rows = $rtb_q->fetchAll();

echo "Total blocks in database: " . count($rows) . "\n\n";

foreach ($rows as $row) {
    $resource_type_blocks[$row['block_date']][(int)$row['resource_type_id']][$row['block_time']] = true;
}

echo "Blocks by Date:\n";
foreach ($resource_type_blocks as $date => $resources) {
    echo "\n📅 $date:\n";
    foreach ($resources as $rt_id => $times) {
        echo "   Resource ID $rt_id: " . implode(', ', array_keys($times)) . "\n";
    }
}

echo "\n\n=== JSON OUTPUT (what JS receives) ===\n";
$js_output = json_encode($resource_type_blocks, JSON_PRETTY_PRINT);
echo $js_output;
