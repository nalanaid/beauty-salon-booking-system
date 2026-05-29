-- Insert Facials Service
INSERT INTO services (id, name) VALUES (3, 'Facials') ON DUPLICATE KEY UPDATE name='Facials';

-- Clear existing Facials data to prevent duplication on multiple runs
DELETE FROM sub_services WHERE service_id = 3;

-- Insert Facials Sub Services
INSERT INTO sub_services (id, service_id, name, image_path) VALUES
(20, 3, 'Anti-Aging Facial', 'assets/images/pexels-element5-973403.jpg'),
(21, 3, 'Hydrating Facial', 'assets/images/pexels-shvetsa-5760836.jpg'),
(22, 3, 'Acne Treatment', 'assets/images/pexels-rdne-7755473.jpg'),
(23, 3, 'Brightening Facial', 'assets/images/pexels-cottonbro-3992874.jpg');

-- Insert Facials Service Items
-- Anti-Aging Facial Items
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(20, 'Radio Frequency Lift', 'Non-surgical skin tightening using advanced heat energy', 'assets/images/pexels-element5-973403.jpg'),
(20, 'Collagen Boost Mask', 'Intensive treatment promoting skin elasticity and youth', 'assets/images/pexels-cottonbro-3992874.jpg'),
(20, 'Firming Massage', 'Lifting massage techniques to tone facial muscles', 'assets/images/pexels-rdne-7755473.jpg'),
(20, 'LED Therapy', 'Red light therapy focusing on wrinkle reduction', 'assets/images/pexels-tima-miroshnichenko-6763618.jpg');

-- Hydrating Facial Items
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(21, 'Hyaluronic Deep Quench', 'Maximum moisture absorption for intensely dry skin', 'assets/images/pexels-shvetsa-5760836.jpg'),
(21, 'Aloe Vera Soothing', 'Calms and hydrates sensitive or sun-exposed skin', 'assets/images/a21c4b_25bb780f5e9142e4b6cdc3ea4eadbb2c~mv2.png'),
(21, 'Seaweed Hydration Mask', 'Rich marine minerals for a plump and dewy glow', 'assets/images/pexels-leeloothefirst-4677846.jpg'),
(21, 'Oxygen Infusion', 'Infuses skin with pure oxygen and hydrating serums', 'assets/images/images.jpg');

-- Acne Treatment Items
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(22, 'Salicylic Acid Peel', 'Deep exfoliation targeting congested pores and breakouts', 'assets/images/hair treatments.jpg'),
(22, 'Detoxifying Clay Mask', 'Draws out impurities and absorbs excess oils strongly', 'assets/images/pexels-cottobro-4056458.jpg'),
(22, 'High Frequency Zap', 'Kills acne-causing bacteria instantly with safe currents', 'assets/images/pexels-element5-973403.jpg'),
(22, 'Pore Extraction', 'Professional physical clearing of stubborn blackheads', 'assets/images/pexels-rdne-7755473.jpg');

-- Brightening Facial Items
INSERT INTO service_items (sub_service_id, name, description, image_path) VALUES 
(23, 'Vitamin C Boost', 'Potent antioxidant therapy for an instant luminous gleam', 'assets/images/pexels-cottonbro-3992874.jpg'),
(23, 'Lactic Acid Glow', 'Gentle chemical exfoliant ideal for hyperpigmentation', 'assets/images/pexels-shvetsa-5760836.jpg'),
(23, 'Pearl Powder Mask', 'Traditional luxury treatment leaving a porcelain finish', 'assets/images/a21c4b_25bb780f5e9142e4b6cdc3ea4eadbb2c~mv2.png'),
(23, 'Microdermabrasion', 'Physical removal of dead skin revealing brighter layers', 'assets/images/pexels-tima-miroshnichenko-6763618.jpg');
