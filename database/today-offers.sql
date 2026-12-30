-- Run in the application database before deploying the updated PHP files.
-- Dates are inclusive, in India time. One offer record per variant.
CREATE TABLE IF NOT EXISTS today_offers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    variant_id BIGINT UNSIGNED NOT NULL,
    offer_price DECIMAL(12,2) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    status TINYINT NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_today_offers_variant (variant_id),
    KEY idx_today_offers_schedule (status,start_date,end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Requires the existing permissions table. Assign these to other roles in Roles.
INSERT INTO permissions (code,description) VALUES
('today_offers.view','View Today’s Offers'),
('today_offers.manage','Manage Today’s Offers')
ON DUPLICATE KEY UPDATE code=permissions.code;
