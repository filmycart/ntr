-- ONE-TIME migration for the uploaded existing schema. Back up first.
-- If the following query returns duplicates, resolve them before the ALTER.
SELECT LOWER(TRIM(email)) AS email_key, COUNT(*) AS total
FROM admin_user WHERE email IS NOT NULL GROUP BY LOWER(TRIM(email)) HAVING COUNT(*) > 1;
-- Existing hashes are preserved; NULL email values remain allowed for legacy accounts.
ALTER TABLE admin_user
    MODIFY password VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
    ADD UNIQUE KEY uq_admin_user_email (email);
