-- Creates the shipments table without modifying existing data.
CREATE TABLE IF NOT EXISTS shipments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  shipping_method_id BIGINT UNSIGNED NULL,
  carrier VARCHAR(100) NOT NULL,
  tracking_number VARCHAR(150) NULL,
  status ENUM('pending','dispatched','in_transit','delivered','returned') NOT NULL DEFAULT 'pending',
  shipped_at DATETIME NULL,
  delivered_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_shipments_order (order_id),
  KEY ix_shipments_method (shipping_method_id),
  KEY ix_shipments_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
