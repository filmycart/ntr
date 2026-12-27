-- Minimal catalog and user fixture for an EMPTY, disposable test database.
CREATE TABLE `user` (id BIGINT UNSIGNED PRIMARY KEY, name VARCHAR(100), email VARCHAR(254), password VARCHAR(255), mobile_number VARCHAR(30)) ENGINE=InnoDB;
CREATE TABLE product (id BIGINT UNSIGNED PRIMARY KEY, name VARCHAR(255), status TINYINT, weight DECIMAL(12,2)) ENGINE=InnoDB;
CREATE TABLE product_variants (id BIGINT UNSIGNED PRIMARY KEY, product_id BIGINT UNSIGNED, sku VARCHAR(100), price DECIMAL(12,2), sale_price DECIMAL(12,2), stock INT UNSIGNED, status TINYINT) ENGINE=InnoDB;
CREATE TABLE product_images (id BIGINT UNSIGNED PRIMARY KEY, product_id BIGINT UNSIGNED, image VARCHAR(255), is_primary TINYINT) ENGINE=InnoDB;
CREATE TABLE variant_attribute_values (variant_id BIGINT UNSIGNED, attribute_id BIGINT UNSIGNED, attribute_value_id BIGINT UNSIGNED) ENGINE=InnoDB;
CREATE TABLE attributes (id BIGINT UNSIGNED PRIMARY KEY, name VARCHAR(100)) ENGINE=InnoDB;
CREATE TABLE attribute_values (id BIGINT UNSIGNED PRIMARY KEY, attribute_id BIGINT UNSIGNED, value VARCHAR(100)) ENGINE=InnoDB;
INSERT INTO `user` VALUES (1,'Test User','test@example.com','pass','9876543210');
INSERT INTO product VALUES (1,'Rice',1,1.25);
INSERT INTO product_variants VALUES (1,1,'RICE-1',100.00,90.00,10,1);
INSERT INTO shipping_methods (name,code,status) VALUES ('Standard','standard',1);
INSERT INTO shipping_zones (name,country_code,status) VALUES ('India','IN',1);
INSERT INTO shipping_rates (shipping_method_id,shipping_zone_id,min_weight,rate,status) VALUES (1,1,0,20,1);
INSERT INTO payment_methods (name,code,provider,mode,min_amount,status) VALUES ('Cash on delivery','cod','cod','offline',0,1);
INSERT INTO coupons (code,discount_type,discount_value,min_order_amount,start_date,end_date,status,usage_limit) VALUES ('SAVE10','percentage',10,0,'2020-01-01','2099-12-31',1,5);
INSERT INTO tax_classes (name,status) VALUES ('Test tax',1);
INSERT INTO tax_rates (tax_class_id,country_code,tax_name,rate,status) VALUES (1,'IN','Test tax',5,1);
