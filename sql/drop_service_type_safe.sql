-- Safe migration to drop service_type column
-- Only proceeds if all records have resource_type_id populated

-- Step 1: Check if any records are missing resource_type_id
SET @missing_count = (SELECT COUNT(*) FROM service_items WHERE resource_type_id IS NULL OR resource_type_id = 0);

-- Step 2: Only proceed if no records are missing resource_type_id
SET @sql = IF(@missing_count = 0, 
    'ALTER TABLE service_items DROP COLUMN IF EXISTS service_type',
    'SELECT "ERROR: Some records are missing resource_type_id. Fix them before dropping service_type." AS message'
);

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
