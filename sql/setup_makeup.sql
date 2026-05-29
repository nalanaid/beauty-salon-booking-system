-- Insert Makeup Service
INSERT INTO services (id, name) VALUES (5, 'Makeup') ON DUPLICATE KEY UPDATE name='Makeup';

-- Clear existing Makeup data to prevent duplication on multiple runs
DELETE FROM sub_services WHERE service_id = 5;

-- Insert Makeup Sub Services
INSERT INTO sub_services (id, service_id, name, image_path) VALUES
(40, 5, 'Everyday Glam', 'assets/images/pexels-cottonbro-3992874.jpg'),
(41, 5, 'Evening / Event', 'assets/images/pexels-shvetsa-5760836.jpg'),
(42, 5, 'Bridal Preview', 'assets/images/pexels-element5-973403.jpg'),
(43, 5, 'Creative Makeup', 'assets/images/pexels-tima-miroshnichenko-6763618.jpg');

-- Insert Makeup Service Items
-- Everyday Glam
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(40, 'Natural No-Makeup Look', 'Enhances features while looking fresh and bare', 'assets/images/pexels-leeloothefirst-4677846.jpg'),
(40, 'Soft Glam', 'Subtle, glowing makeup suitable for any daytime event', 'assets/images/pexels-cottonbro-3992874.jpg'),
(40, 'Work & Professional', 'Clean, sharp makeup designed to last all day', 'assets/images/womens cut.jpg'),
(40, 'Quick Touch-up', 'Express 20-minute flawless base and lip', 'assets/images/images.jpg');

-- Evening / Event
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(41, 'Smokey Eye Special', 'Dramatic, intense eyes with a neutral lip', 'assets/images/pexels-shvetsa-5760836.jpg'),
(41, 'Full Glam Outing', 'Full coverage, contour, and highlight for the night', 'assets/images/blowout.jpg'),
(41, 'Prom/Formal Makeup', 'Elegant and age-appropriate radiant styling', 'assets/images/pexels-rdne-7755473.jpg'),
(41, 'Red Carpet Ready', 'Flawless, flash-photography optimized makeup', 'assets/images/a21c4b_25bb780f5e9142e4b6cdc3ea4eadbb2c~mv2.png');

-- Bridal Preview
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(42, 'Classic Bridesmaid', 'Cohesive theme makeup for the bridal party', 'assets/images/pexels-element5-973403.jpg'),
(42, 'Bridal Consultation', 'In-depth review and preliminary skin prep', 'assets/images/hair treatments.jpg'),
(42, 'Mother of the Bride', 'Anti-aging focused, sophisticated and soft styling', 'assets/images/hai coloring.jpg'),
(42, 'Full Bridal Trial', 'Complete trial run of the final wedding day look', 'assets/images/pexels-cottonbro-6635922.jpg');

-- Creative Makeup
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(43, 'High Fashion Look', 'Avant-garde styling for unique personal events', 'assets/images/pexels-tima-miroshnichenko-6763618.jpg'),
(43, 'Costume / Theatrical', 'Distinct base makeup and structuring for costumes', 'assets/images/pexels-n-voitkevich-8467966.jpg'),
(43, 'Graphic Liners', 'Colorful, bold, and precisely drawn graphic eye looks', 'assets/images/pexels-rdne-7755473.jpg'),
(43, 'Photoshoot Ready', 'Heavy-duty matte or dewy makeup for studio light', 'assets/images/mens cut.jpg');
