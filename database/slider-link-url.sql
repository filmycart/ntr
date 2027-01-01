-- Run once before using the slider link field.
-- Safe to run again when link_url already exists.
SET @slider_link_sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `slider` ADD COLUMN `link_url` VARCHAR(500) NULL',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'slider'
      AND COLUMN_NAME = 'link_url'
);
PREPARE slider_link_stmt FROM @slider_link_sql;
EXECUTE slider_link_stmt;
DEALLOCATE PREPARE slider_link_stmt;
