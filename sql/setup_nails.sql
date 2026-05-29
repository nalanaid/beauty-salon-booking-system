-- Insert Nails Service
INSERT INTO services (id, name) VALUES (6, 'Nails') ON DUPLICATE KEY UPDATE name='Nails';

-- Clear existing Nails data to prevent duplication on multiple runs
DELETE FROM sub_services WHERE service_id = 6;

-- Insert Nails Sub Services
INSERT INTO sub_services (id, service_id, name, image_path) VALUES
(50, 6, 'Classic Manicure', 'assets/images/pexels-cottonbro-6635922.jpg'),
(51, 6, 'Luxury Pedicure', 'assets/images/pexels-rdne-7755473.jpg'),
(52, 6, 'Gel & Shellac', 'assets/images/pexels-shvetsa-5760836.jpg'),
(53, 6, 'Art & Extensions', 'assets/images/a21c4b_25bb780f5e9142e4b6cdc3ea4eadbb2c~mv2.png');

-- Insert Nails Service Items
-- Classic Manicure
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(50, 'Express Mani', 'Quick file, shape, and fresh polish application', 'assets/images/pexels-cottonbro-6635922.jpg'),
(50, 'Signature Manicure', 'Full cuticle care, massage, and polish', 'assets/images/pexels-shvetsa-5760836.jpg'),
(50, 'Paraffin Mani', 'Includes warm therapeutic paraffin wax dip', 'assets/images/a21c4b_25bb780f5e9142e4b6cdc3ea4eadbb2c~mv2.png'),
(50, 'Hot Stone Mani', 'Relaxing hand massage using heated stones', 'assets/images/pexels-tima-miroshnichenko-6763618.jpg');

-- Luxury Pedicure
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(51, 'Express Pedi', 'Quick soak, clip, and fresh polish for toes', 'assets/images/pexels-element5-973403.jpg'),
(51, 'Spa Pedicure', 'Extended massage and deep exfoliation scrub', 'assets/images/pexels-rdne-7755473.jpg'),
(51, 'Callus Treatment', 'Intensive focus on softening rough heels', 'assets/images/blowout.jpg'),
(51, 'Jelly Pedicure', 'Fun, dense jelly soak for ultimate hydration', 'assets/images/pexels-leeloothefirst-4677846.jpg');

-- Gel & Shellac
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(52, 'Gel Manicure', 'Long-lasting, no-chip UV gel polish', 'assets/images/pexels-shvetsa-5760836.jpg'),
(52, 'Gel Pedicure', 'Durable, glossy finish for your toes', 'assets/images/hai coloring.jpg'),
(52, 'Shellac Polish', 'Hybrid polish combining gel durability with ease', 'assets/images/womens cut.jpg'),
(52, 'Safe Removal & Care', 'Gentle gel removal and cuticle oil treatment', 'assets/images/images.jpg');

-- Art & Extensions
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(53, 'Acrylic Extensions', 'Classic durable extensions with custom length', 'assets/images/pexels-n-voitkevich-8467966.jpg'),
(53, 'Dip Powder Set', 'Odor-free, long-wearing colored powder system', 'assets/images/hair extensions.jpg'),
(53, 'Hard Gel Builder', 'Flexible but strong extensions sculpted with gel', 'assets/images/pexels-cottonbro-3992874.jpg'),
(53, 'Custom Nail Art', 'Detailed hand-drawn designs and rhinestones', 'assets/images/a21c4b_25bb780f5e9142e4b6cdc3ea4eadbb2c~mv2.png');
