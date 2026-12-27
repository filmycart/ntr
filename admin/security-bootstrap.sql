-- Run after schema, migration and seed. Run only as an authorized DB administrator.
-- Review the selected account BEFORE running the transaction. ID 2 is the account
-- in the supplied dump; change this value if your intended administrator differs.
SET @bootstrap_login_id = 2;
SELECT id,name,email FROM admin_user WHERE id=@bootstrap_login_id;
-- Execute the following only after verifying the account above.
START TRANSACTION;
INSERT INTO admin_users(login_id,display_name,email,status)
SELECT id,COALESCE(NULLIF(TRIM(name),''),'Super Admin'),email,1
FROM admin_user WHERE id=@bootstrap_login_id AND email IS NOT NULL AND email<>''
AND NOT EXISTS (SELECT 1 FROM admin_users u WHERE u.login_id=admin_user.id);
UPDATE admin_users SET status=1 WHERE login_id=@bootstrap_login_id;
UPDATE roles SET status=1 WHERE code='super_admin';
INSERT INTO admin_user_roles(admin_user_id,role_id)
SELECT u.id,r.id FROM admin_users u JOIN roles r ON r.code='super_admin'
WHERE u.login_id=@bootstrap_login_id
ON DUPLICATE KEY UPDATE role_id=admin_user_roles.role_id;
COMMIT;
SELECT u.id,u.login_id,u.display_name,u.status,r.code AS role_code
FROM admin_users u JOIN admin_user_roles ur ON ur.admin_user_id=u.id
JOIN roles r ON r.id=ur.role_id WHERE u.login_id=@bootstrap_login_id;
