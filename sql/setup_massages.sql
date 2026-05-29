-- Insert Massages Service
INSERT INTO services (id, name) VALUES (7, 'Massages') ON DUPLICATE KEY UPDATE name='Massages';

-- Clear existing Massages data to prevent duplication on multiple runs
DELETE FROM sub_services WHERE service_id = 7;

-- Insert Massages Sub Services
INSERT INTO sub_services (id, service_id, name, image_path) VALUES
(60, 7, 'Swedish Massage', 'assets/images/pexels-rdne-7755473.jpg'),
(61, 7, 'Deep Tissue', 'assets/images/pexels-element5-973403.jpg'),
(62, 7, 'Hot Stone Massage', 'assets/images/pexels-cottonbro-6635922.jpg'),
(63, 7, 'Aromatherapy', 'assets/images/pexels-shvetsa-5760836.jpg');

-- Insert Massages Service Items
-- Swedish Massage
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(60, '60 Min Swedish', 'Classic full-body relaxation massage', 'assets/images/pexels-rdne-7755473.jpg'),
(60, '90 Min Swedish', 'Extended relaxation with deep calming strokes', 'assets/images/a21c4b_25bb780f5e9142e4b6cdc3ea4eadbb2c~mv2.png'),
(60, 'Couples Swedish', 'Shared relaxation experience in a private room', 'assets/images/blowout.jpg'),
(60, 'Express Swedish', '30-minute quick tension relief session', 'assets/images/pexels-tima-miroshnichenko-6763618.jpg');

-- Deep Tissue
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(61, 'Targeted Relief', 'Focuses entirely on specific problem areas', 'assets/images/pexels-element5-973403.jpg'),
(61, '60 Min Deep Tissue', 'Intense pressure to relieve chronic muscle knots', 'assets/images/mens cut.jpg'),
(61, 'Sports Massage', 'Incorporates stretching and deep pressure for athletes', 'assets/images/pexels-cottonbro-3992874.jpg'),
(61, 'Full Body Intensive', '90 minutes of thorough, deep structural relief', 'assets/images/images.jpg');

-- Hot Stone Massage
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(62, 'Warm Basalt Stones', 'Melts away tension using therapeutic heated stones', 'assets/images/pexels-cottonbro-6635922.jpg'),
(62, '60 Min Hot Stone', 'Full body massage combined with restorative heat', 'assets/images/womens cut.jpg'),
(62, '90 Min Ultimate Stone', 'Extended luxury session for maximum pain relief', 'assets/images/pexels-leeloothefirst-4677846.jpg'),
(62, 'Back & Shoulder Stone', 'Focused heat therapy tailored to the upper body', 'assets/images/hair treatments.jpg');

-- Aromatherapy
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(63, 'Lavender Relaxation', 'Calming oils to reduce stress and improve sleep', 'assets/images/pexels-shvetsa-5760836.jpg'),
(63, 'Eucalyptus Relief', 'Clearing and refreshing oils to soothe the senses', 'assets/images/pexels-n-voitkevich-8467966.jpg'),
(63, 'Citrus Energizing', 'Uplifting essential blends to revitalize the body', 'assets/images/hai coloring.jpg'),
(63, 'Custom Essential Blend', 'Personalized oil selection crafted just for you', 'assets/images/hair extensions.jpg');
