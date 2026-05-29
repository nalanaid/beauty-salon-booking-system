-- Create resource_types table to define different resource types (salon chairs, nail stations, beds, etc.)
CREATE TABLE IF NOT EXISTS resource_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE,
    description VARCHAR(255),
    total_count INT NOT NULL DEFAULT 1,
    color VARCHAR(7) DEFAULT '#736b66',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Insert default resource types
INSERT INTO resource_types (name, description, total_count, color) VALUES
('salon_chair', 'Salon Chair - for haircuts, styling, coloring services', 3, '#8B7355'),
('nail_station', 'Nail Station - for manicure, pedicure, nail art services', 2, '#D4A5A5'),
('therapy_bed', 'Therapy Bed - for massage, facials, body treatments', 2, '#9CAF88'),
('makeup_station', 'Makeup Station - for makeup services', 1, '#D8B4E2'),
('laser_room', 'Laser Room - for laser hair removal services', 1, '#A8D8EA')
ON DUPLICATE KEY UPDATE name = name;

-- Add resource_type_id to service_items table
ALTER TABLE service_items 
ADD COLUMN IF NOT EXISTS resource_type_id INT NULL,
ADD CONSTRAINT IF NOT EXISTS fk_resource_type 
    FOREIGN KEY (resource_type_id) 
    REFERENCES resource_types(id) 
    ON DELETE SET NULL;

-- Create index for faster queries
CREATE INDEX IF NOT EXISTS idx_service_items_resource_type 
ON service_items(resource_type_id);

-- Create resource_type_slots table to track admin blocks per resource type
CREATE TABLE IF NOT EXISTS resource_type_blocks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    resource_type_id INT NOT NULL,
    block_date DATE NOT NULL,
    block_time VARCHAR(5) NOT NULL,
    reason VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_resource_block (resource_type_id, block_date, block_time),
    FOREIGN KEY (resource_type_id) REFERENCES resource_types(id) ON DELETE CASCADE
);
