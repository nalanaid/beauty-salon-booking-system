-- Update all existing pending appointments to accepted
UPDATE appointments SET status = 'accepted' WHERE status = 'pending';

-- If you want to change the default, you can run this:
-- ALTER TABLE appointments MODIFY status VARCHAR(20) DEFAULT 'accepted';
