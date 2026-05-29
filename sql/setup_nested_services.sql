CREATE TABLE IF NOT EXISTS service_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sub_service_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    image_path VARCHAR(255) NOT NULL,
    FOREIGN KEY (sub_service_id) REFERENCES sub_services(id) ON DELETE CASCADE
);

DELETE FROM service_items;

INSERT INTO service_items (sub_service_id, name, description, image_path)
SELECT id, 'Women''s Cut', 'A custom cut designed for your hair texture and lifestyle', 'assets/images/womens cut.jpg'
FROM sub_services WHERE name = 'Cuts & Styling' LIMIT 1;

INSERT INTO service_items (sub_service_id, name, description, image_path)
SELECT id, 'Men''s Cut', 'A custom cut designed for your hair texture and lifestyle', 'assets/images/mens cut.jpg'
FROM sub_services WHERE name = 'Cuts & Styling' LIMIT 1;

INSERT INTO service_items (sub_service_id, name, description, image_path)
SELECT id, 'Blowout', 'A custom cut designed for your hair texture and lifestyle', 'assets/images/blowout.jpg'
FROM sub_services WHERE name = 'Cuts & Styling' LIMIT 1;

INSERT INTO service_items (sub_service_id, name, description, image_path)
SELECT id, 'Silk Press', 'A custom cut designed for your hair texture and lifestyle', 'assets/images/silk press.jpg'
FROM sub_services WHERE name = 'Cuts & Styling' LIMIT 1;
