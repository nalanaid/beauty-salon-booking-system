-- Add price_max column to service_items for price range support
ALTER TABLE service_items
    ADD COLUMN price_max DECIMAL(10,2) NULL DEFAULT NULL AFTER price;
