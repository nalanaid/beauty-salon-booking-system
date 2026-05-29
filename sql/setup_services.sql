CREATE TABLE IF NOT EXISTS services (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL
);

CREATE TABLE IF NOT EXISTS sub_services (
    id INT AUTO_INCREMENT PRIMARY KEY,
    service_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
);

INSERT INTO services (id, name) VALUES (1, 'Hair Styling') ON DUPLICATE KEY UPDATE name='Hair Styling';

DELETE FROM sub_services WHERE service_id = 1;

INSERT INTO sub_services (service_id, name, image_path) VALUES
(1, 'Cuts & Styling', 'assets/images/cuts and styling.jpg'),
(1, 'Coloring', 'assets/images/hai coloring.jpg'),
(1, 'Treatments', 'assets/images/hair treatments.jpg'),
(1, 'Extensions', 'assets/images/hair extensions.jpg');
