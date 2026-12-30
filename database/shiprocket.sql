-- MySQL 8. Back up the database before importing.
-- One Shiprocket forward shipment per local order.
CREATE TABLE IF NOT EXISTS shiprocket_shipments (
  order_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  channel_reference VARCHAR(50) NOT NULL,
  remote_order_id BIGINT UNSIGNED NULL,
  remote_shipment_id BIGINT UNSIGNED NULL,
  awb VARCHAR(150) NULL,
  courier VARCHAR(150) NULL,
  courier_id BIGINT UNSIGNED NULL,
  state VARCHAR(32) NOT NULL DEFAULT 'create_pending',
  tracking_status VARCHAR(150) NULL,
  tracking_checked_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sr_reference (channel_reference),
  UNIQUE KEY uq_sr_remote_order (remote_order_id),
  UNIQUE KEY uq_sr_remote_shipment (remote_shipment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
