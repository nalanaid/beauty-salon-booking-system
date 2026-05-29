-- Area slot capacity: how many concurrent bookings each service item allows
-- Run this once against the lumiere_studio database.
USE lumiere_studio;

CREATE TABLE IF NOT EXISTS service_area_slots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    service_item_id INT NOT NULL UNIQUE,
    capacity INT NOT NULL DEFAULT 2,
    FOREIGN KEY (service_item_id) REFERENCES service_items(id) ON DELETE CASCADE
);

-- Admin-managed slot blocks per service item + date + time
CREATE TABLE IF NOT EXISTS slot_blocks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    service_item_id INT NOT NULL,
    block_date DATE NOT NULL,
    block_time VARCHAR(5) NOT NULL,   -- HH:MM 24-hr
    reason VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_block (service_item_id, block_date, block_time),
    FOREIGN KEY (service_item_id) REFERENCES service_items(id) ON DELETE CASCADE
);
