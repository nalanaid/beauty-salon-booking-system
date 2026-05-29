USE lumiere_studio;

SET @role_column_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'role'
);

SET @add_role_sql := IF(
    @role_column_exists = 0,
    "ALTER TABLE users ADD COLUMN role ENUM('customer','admin') NOT NULL DEFAULT 'customer' AFTER password",
    'SELECT 1'
);

PREPARE add_role_stmt FROM @add_role_sql;
EXECUTE add_role_stmt;
DEALLOCATE PREPARE add_role_stmt;

INSERT INTO users (first_name, last_name, email, password, role)
VALUES ('System', 'Admin', 'admin@lumiere.local', '$2y$12$hxK9hxg8dzI71LF1tS22c.sjSXv22T3zMfaWENCb/jkIigr5BD5.2', 'admin')
ON DUPLICATE KEY UPDATE role = 'admin';
