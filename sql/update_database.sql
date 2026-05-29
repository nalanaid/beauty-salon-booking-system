USE lumiere_studio;

SET @first_name_exists := (
	SELECT COUNT(*)
	FROM INFORMATION_SCHEMA.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE()
	  AND TABLE_NAME = 'users'
	  AND COLUMN_NAME = 'first_name'
);

SET @last_name_exists := (
	SELECT COUNT(*)
	FROM INFORMATION_SCHEMA.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE()
	  AND TABLE_NAME = 'users'
	  AND COLUMN_NAME = 'last_name'
);

SET @legacy_name_exists := (
	SELECT COUNT(*)
	FROM INFORMATION_SCHEMA.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE()
	  AND TABLE_NAME = 'users'
	  AND COLUMN_NAME = 'name'
);

SET @role_column_exists := (
	SELECT COUNT(*)
	FROM INFORMATION_SCHEMA.COLUMNS
	WHERE TABLE_SCHEMA = DATABASE()
	  AND TABLE_NAME = 'users'
	  AND COLUMN_NAME = 'role'
);

SET @add_first_name_sql := IF(
	@first_name_exists = 0,
	"ALTER TABLE users ADD COLUMN first_name VARCHAR(100) NOT NULL DEFAULT '' AFTER id",
	'SELECT 1'
);
PREPARE add_first_name_stmt FROM @add_first_name_sql;
EXECUTE add_first_name_stmt;
DEALLOCATE PREPARE add_first_name_stmt;

SET @add_last_name_sql := IF(
	@last_name_exists = 0,
	"ALTER TABLE users ADD COLUMN last_name VARCHAR(100) NOT NULL DEFAULT '' AFTER first_name",
	'SELECT 1'
);
PREPARE add_last_name_stmt FROM @add_last_name_sql;
EXECUTE add_last_name_stmt;
DEALLOCATE PREPARE add_last_name_stmt;

SET @migrate_name_sql := IF(
	@legacy_name_exists = 1,
	"UPDATE users
	 SET first_name = CASE
			WHEN first_name = '' OR first_name IS NULL THEN SUBSTRING_INDEX(name, ' ', 1)
			ELSE first_name
		 END,
		 last_name = CASE
			WHEN last_name = '' OR last_name IS NULL THEN TRIM(SUBSTRING(name, LENGTH(SUBSTRING_INDEX(name, ' ', 1)) + 1))
			ELSE last_name
		 END
	 WHERE name IS NOT NULL AND name <> ''",
	'SELECT 1'
);
PREPARE migrate_name_stmt FROM @migrate_name_sql;
EXECUTE migrate_name_stmt;
DEALLOCATE PREPARE migrate_name_stmt;

SET @drop_legacy_name_sql := IF(
	@legacy_name_exists = 1,
	'ALTER TABLE users DROP COLUMN name',
	'SELECT 1'
);
PREPARE drop_legacy_name_stmt FROM @drop_legacy_name_sql;
EXECUTE drop_legacy_name_stmt;
DEALLOCATE PREPARE drop_legacy_name_stmt;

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
