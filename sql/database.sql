CREATE DATABASE IF NOT EXISTS lumiere_studio;
USE lumiere_studio;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('customer','admin') NOT NULL DEFAULT 'customer',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO users (first_name, last_name, email, password, role)
VALUES ('System', 'Admin', 'admin@lumiere.local', '$2y$12$hxK9hxg8dzI71LF1tS22c.sjSXv22T3zMfaWENCb/jkIigr5BD5.2', 'admin')
ON DUPLICATE KEY UPDATE role = 'admin';
