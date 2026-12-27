-- MySQL 8. Back up the database before running.
-- Creates missing shipping tables. Existing tables and rates are preserved.
-- Review the example fee and coverage before running in production.
-- All weights are kilograms and all rates are INR.
SET NAMES utf8mb4;
SET @example_rate_inr = 50.00;
SET @example_free_threshold = NULL; -- e.g. 999.00, or NULL for no threshold

CREATE TABLE IF NOT EXISTS shipping_methods (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  code VARCHAR(50) NOT NULL,
  description TEXT NULL,
  status TINYINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shipping_method_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS shipping_zones (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  country_code CHAR(2) NOT NULL,
  state VARCHAR(100) NULL,
  postal_pattern VARCHAR(100) NULL,
  status TINYINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shipping_zone_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- No foreign keys are added here because existing installations may use
-- different ID types. The admin validates references and checkout joins them.
CREATE TABLE IF NOT EXISTS shipping_rates (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  shipping_method_id BIGINT UNSIGNED NOT NULL,
  shipping_zone_id BIGINT UNSIGNED NOT NULL,
  min_weight DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  max_weight DECIMAL(12,2) NULL,
  rate DECIMAL(12,2) NOT NULL,
  free_shipping_threshold DECIMAL(12,2) NULL,
  status TINYINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_shipping_rate_method_zone (shipping_method_id, shipping_zone_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed a separate nationwide example. Restrict the zone to your service area
-- if you do not deliver throughout India. Existing matching records are left
-- unchanged, including disabled records. Run once as a single administrator.
START TRANSACTION;
SET @method_id = (SELECT id FROM shipping_methods WHERE code='nt_standard_in' ORDER BY id LIMIT 1);
INSERT INTO shipping_methods (name,code,description,status)
SELECT 'Standard delivery','nt_standard_in','Standard delivery within India',1
WHERE @method_id IS NULL;
SET @method_id = (SELECT id FROM shipping_methods WHERE code='nt_standard_in' ORDER BY id LIMIT 1);
SET @zone_id = (SELECT id FROM shipping_zones WHERE name='NT India nationwide' ORDER BY id LIMIT 1);
INSERT INTO shipping_zones (name,country_code,state,postal_pattern,status)
SELECT 'NT India nationwide','IN',NULL,NULL,1
WHERE @zone_id IS NULL;
SET @zone_id = (SELECT id FROM shipping_zones WHERE name='NT India nationwide' ORDER BY id LIMIT 1);
SET @rate_id = (SELECT id FROM shipping_rates WHERE shipping_method_id=@method_id AND shipping_zone_id=@zone_id ORDER BY id LIMIT 1);
INSERT INTO shipping_rates (shipping_method_id,shipping_zone_id,min_weight,max_weight,rate,free_shipping_threshold,status)
SELECT @method_id,@zone_id,0.00,NULL,@example_rate_inr,@example_free_threshold,1
WHERE @method_id IS NOT NULL AND @zone_id IS NOT NULL
AND @rate_id IS NULL;
COMMIT;

-- Verify the actual active configuration, including any pre-existing rules.
SELECT r.id,m.name AS method,m.status AS method_status,z.name AS zone,
       z.country_code,z.state,z.postal_pattern,z.status AS zone_status,
       r.min_weight,r.max_weight,r.rate,r.status AS rate_status
FROM shipping_rates r
JOIN shipping_methods m ON m.id=r.shipping_method_id
JOIN shipping_zones z ON z.id=r.shipping_zone_id
ORDER BY m.id,z.id,r.min_weight;
