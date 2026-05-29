-- Insert Grooming Service
INSERT INTO services (id, name) VALUES (4, 'Grooming') ON DUPLICATE KEY UPDATE name='Grooming';

-- Clear existing Grooming data to prevent duplication on multiple runs
DELETE FROM sub_services WHERE service_id = 4;

-- Insert Grooming Sub Services (Women Only)
INSERT INTO sub_services (id, service_id, name, image_path) VALUES
(30, 4, 'Eyebrow Styling', 'assets/images/pexels-element5-973403.jpg'),
(31, 4, 'Waxing Services', 'assets/images/pexels-cottonbro-6635922.jpg'),
(32, 4, 'Dermaplaning', 'assets/images/pexels-shvetsa-5760836.jpg'),
(33, 4, 'Lash Enhancements', 'assets/images/pexels-cottonbro-3992874.jpg');

-- Insert Grooming Service Items
-- Eyebrow Styling Items
INSERT INTO service_items (sub_service_id, name, description, image_path, price, duration_minutes) VALUES 
(30, 'Eyebrow Threading', 'Precise shaping using gentle threading techniques', 'assets/images/pexels-element5-973403.jpg', 250.00, 20),
(30, 'Eyebrow Tinting', 'Semi-permanent dye to enhance color and shape', 'assets/images/pexels-cottonbro-3992874.jpg', 300.00, 30),
(30, 'Eyebrow Lamination', 'Perms the brow hairs to provide a fuller, uniform shape', 'assets/images/hair extensions.jpg', 1200.00, 60),
(30, 'Complete Brow Makeover', 'Threading, tinting, and lamination all in one package', 'assets/images/pexels-tima-miroshnichenko-6763618.jpg', 1600.00, 90);

-- Waxing Services Items
INSERT INTO service_items (sub_service_id, name, description, image_path, price, duration_minutes) VALUES 
(31, 'Full Face Wax', 'Gentle hard wax removal for all facial hair', 'assets/images/pexels-cottonbro-6635922.jpg', 600.00, 30),
(31, 'Underarm Wax', 'Quick and smooth underarm hair removal', 'assets/images/pexels-rdne-7755473.jpg', 400.00, 15),
(31, 'Half/Full Leg Waxing', 'Long-lasting smooth skin for the legs', 'assets/images/womens cut.jpg', 800.00, 45),
(31, 'Bikini / Brazilian Wax', 'Safe and hygienic intimate waxing services', 'assets/images/a21c4b_25bb780f5e9142e4b6cdc3ea4eadbb2c~mv2.png', 1000.00, 45);

-- Dermaplaning Items
INSERT INTO service_items (sub_service_id, name, description, image_path, price, duration_minutes) VALUES 
(32, 'Basic Dermaplaning', 'Exfoliates dead skin and removes peach fuzz', 'assets/images/pexels-shvetsa-5760836.jpg', 1500.00, 45),
(32, 'Dermaplaning + Peel', 'Enhanced exfoliation paired with a light chemical peel', 'assets/images/pexels-leeloothefirst-4677846.jpg', 2200.00, 60),
(32, 'Dermaplaning + Mask', 'Soothing mask application after thorough dermaplaning', 'assets/images/images.jpg', 1800.00, 60),
(32, 'Ultimate Glow Planing', 'Combined with serums for a radiant, glass-skin finish', 'assets/images/blowout.jpg', 2800.00, 75);

-- Lash Enhancements Items
INSERT INTO service_items (sub_service_id, name, description, image_path, price, duration_minutes) VALUES 
(33, 'Classic Lash Extension', 'One-to-one lash application for a natural enhancement', 'assets/images/pexels-cottonbro-3992874.jpg', 1800.00, 90),
(33, 'Volume Lash Extension', 'Multiple lightweight lashes for a dramatic, full look', 'assets/images/hair treatments.jpg', 2500.00, 120),
(33, 'Lash Lift & Tint', 'Curls and darkens natural lashes without extensions', 'assets/images/pexels-element5-973403.jpg', 1200.00, 60),
(33, 'Lash Removal & Care', 'Safe extension removal followed by a nourishing serum', 'assets/images/hai coloring.jpg', 500.00, 30);
