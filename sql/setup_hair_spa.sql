-- Insert Hair Spa Service
INSERT INTO services (id, name) VALUES (2, 'Hair Spa') ON DUPLICATE KEY UPDATE name='Hair Spa';

-- Clear existing Hair Spa data to prevent duplication on multiple runs
DELETE FROM sub_services WHERE service_id = 2;

-- Insert Hair Spa Sub Services
INSERT INTO sub_services (id, service_id, name, image_path) VALUES
(10, 2, 'Deep Conditioning', 'assets/images/pexels-leeloothefirst-4677846.jpg'),
(11, 2, 'Keratin Smoothing', 'assets/images/hair treatments.jpg'),
(12, 2, 'Scalp Ritual', 'assets/images/pexels-rdne-7755473.jpg'),
(13, 2, 'Hot Oil Spa', 'assets/images/pexels-element5-973403.jpg');

-- Insert Hair Spa Service Items
-- Deep Conditioning Items
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(10, 'Moisture Repair', 'Restores moisture to dry, damaged hair', 'assets/images/pexels-shvetsa-5760836.jpg'),
(10, 'Protein Rebuild', 'Strengthens weak and brittle hair strands', 'assets/images/a21c4b_25bb780f5e9142e4b6cdc3ea4eadbb2c~mv2.png'),
(10, 'Color-Safe Rescue', 'Hydrates while protecting color vibrancy', 'assets/images/hai coloring.jpg'),
(10, 'Luxury Hydration', 'Premium treatment using rare botanical oils', 'assets/images/images.jpg');

-- Keratin Smoothing Items
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(11, 'Brazilian Blowout', 'Frizz-free smoothing for all hair types', 'assets/images/blowout.jpg'),
(11, 'Express Keratin', 'A quick frizz-reducing treatment', 'assets/images/pexels-n-voitkevich-8467966.jpg'),
(11, 'Sleek & Shine', 'Focuses on intense glossy finish', 'assets/images/silk press.jpg'),
(11, 'Organic Smoothing', 'Chemical-free gentle smoothing', 'assets/images/womens cut.jpg');

-- Scalp Ritual Items
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(12, 'Detox Scrub', 'Exfoliates buildup from the scalp', 'assets/images/pexels-element5-973403.jpg'),
(12, 'Cooling Tea Tree', 'Soothes irritated or itchy scalp with mint', 'assets/images/pexels-tima-miroshnichenko-6763618.jpg'),
(12, 'Growth Stimulator', 'Massage technique focusing on blood flow', 'assets/images/pexels-rdne-7755473.jpg'),
(12, 'Dandruff Defense', 'Targeted treatment for flake-free scalp', 'assets/images/hair extensions.jpg');

-- Hot Oil Spa Items
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(13, 'Classic Coconut Oil', 'Traditional deep nourishing warm oil wrap', 'assets/images/pexels-leeloothefirst-4677846.jpg'),
(13, 'Argan Oil Infusion', 'Liquid gold treatment for profound softness', 'assets/images/hair treatments.jpg'),
(13, 'Jojoba & Almond', 'Lightweight hydration ideal for fine hair', 'assets/images/pexels-cottonbro-4056458.jpg'),
(13, 'Lavender Dream', 'Relaxing hot oil therapy with aromatherapy', 'assets/images/pexels-shvetsa-5760836.jpg');
