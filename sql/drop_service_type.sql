-- Migration: Remove redundant service_type column
-- This column is replaced by resource_type_id foreign key

-- First, show what will be affected (dry run info)
SELECT 
    'Records with resource_type_id populated' as check_type,
    COUNT(*) as count,
    'Should equal total records' as note
FROM service_items 
WHERE resource_type_id IS NOT NULL AND resource_type_id > 0;

-- Show records missing resource_type_id (if any)
SELECT 
    'Records MISSING resource_type_id' as check_type,
    COUNT(*) as count,
    'These need to be fixed before dropping service_type' as note
FROM service_items 
WHERE resource_type_id IS NULL OR resource_type_id = 0;

-- If the above shows 0 missing records, proceed with the drop:
-- ALTER TABLE service_items DROP COLUMN service_type;

-- To actually execute the drop, uncomment the line above or run:
-- ALTER TABLE service_items DROP COLUMN IF EXISTS service_type;
