-- Run in the application database after slider-link-url.sql if needed.
-- product.id must be BIGINT UNSIGNED and both tables must use InnoDB.
-- Re-running skips the column and foreign key when already present.
SET @slider_product_sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `slider` ADD COLUMN `product_id` BIGINT UNSIGNED NULL',
        'SELECT 1')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'slider' AND COLUMN_NAME = 'product_id'
);
PREPARE slider_product_stmt FROM @slider_product_sql;
EXECUTE slider_product_stmt;
DEALLOCATE PREPARE slider_product_stmt;

SET @slider_fk_sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `slider` ADD CONSTRAINT `fk_slider_product` FOREIGN KEY (`product_id`) REFERENCES `product` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT',
        'SELECT 1')
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'slider'
      AND COLUMN_NAME = 'product_id' AND REFERENCED_TABLE_NAME = 'product'
      AND REFERENCED_COLUMN_NAME = 'id'
);
PREPARE slider_fk_stmt FROM @slider_fk_sql;
EXECUTE slider_fk_stmt;
DEALLOCATE PREPARE slider_fk_stmt;
