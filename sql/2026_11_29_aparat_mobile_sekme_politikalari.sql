INSERT INTO permission_policies (scope, resource, action, http_method, access_mode, permission_id, superadmin_only, authenticated_only, is_active)
SELECT 'api', 'mobile-spa/aparat-takip', 'islemler', 'GET', 'read', p.id, 0, 0, 1
FROM permissions p WHERE p.permission_key = 'aparat_gelismis' AND p.is_active = 1
ON DUPLICATE KEY UPDATE access_mode = VALUES(access_mode), permission_id = VALUES(permission_id), superadmin_only = 0, authenticated_only = 0, is_active = 1;

INSERT INTO permission_policies (scope, resource, action, http_method, access_mode, permission_id, superadmin_only, authenticated_only, is_active)
SELECT 'api', 'mobile-spa/aparat-takip', 'hareketler', 'GET', 'read', p.id, 0, 0, 1
FROM permissions p WHERE p.permission_key = 'aparat_gelismis' AND p.is_active = 1
ON DUPLICATE KEY UPDATE access_mode = VALUES(access_mode), permission_id = VALUES(permission_id), superadmin_only = 0, authenticated_only = 0, is_active = 1;

INSERT INTO permission_policies (scope, resource, action, http_method, access_mode, permission_id, superadmin_only, authenticated_only, is_active)
SELECT 'api', 'mobile-spa/aparat-takip', 'transferler', 'GET', 'read', p.id, 0, 0, 1
FROM permissions p WHERE p.permission_key = 'aparat_gelismis' AND p.is_active = 1
ON DUPLICATE KEY UPDATE access_mode = VALUES(access_mode), permission_id = VALUES(permission_id), superadmin_only = 0, authenticated_only = 0, is_active = 1;

INSERT INTO permission_policies (scope, resource, action, http_method, access_mode, permission_id, superadmin_only, authenticated_only, is_active)
SELECT 'api', 'mobile-spa/aparat-takip', 'sayimlar', 'GET', 'read', p.id, 0, 0, 1
FROM permissions p WHERE p.permission_key = 'aparat_gelismis' AND p.is_active = 1
ON DUPLICATE KEY UPDATE access_mode = VALUES(access_mode), permission_id = VALUES(permission_id), superadmin_only = 0, authenticated_only = 0, is_active = 1;

INSERT INTO permission_policies (scope, resource, action, http_method, access_mode, permission_id, superadmin_only, authenticated_only, is_active)
SELECT 'api', 'mobile-spa/aparat-takip', 'sayim_detay', 'GET', 'read', p.id, 0, 0, 1
FROM permissions p WHERE p.permission_key = 'aparat_gelismis' AND p.is_active = 1
ON DUPLICATE KEY UPDATE access_mode = VALUES(access_mode), permission_id = VALUES(permission_id), superadmin_only = 0, authenticated_only = 0, is_active = 1;

INSERT INTO permission_policies (scope, resource, action, http_method, access_mode, permission_id, superadmin_only, authenticated_only, is_active)
SELECT 'api', 'mobile-spa/aparat-takip', 'raporlar', 'GET', 'read', p.id, 0, 0, 1
FROM permissions p WHERE p.permission_key = 'aparat_gelismis' AND p.is_active = 1
ON DUPLICATE KEY UPDATE access_mode = VALUES(access_mode), permission_id = VALUES(permission_id), superadmin_only = 0, authenticated_only = 0, is_active = 1;

INSERT INTO permission_policies (scope, resource, action, http_method, access_mode, permission_id, superadmin_only, authenticated_only, is_active)
SELECT 'api', 'mobile-spa/aparat-takip', 'tanimlar', 'GET', 'read', p.id, 0, 0, 1
FROM permissions p WHERE p.permission_key = 'aparat_tanim' AND p.is_active = 1
ON DUPLICATE KEY UPDATE access_mode = VALUES(access_mode), permission_id = VALUES(permission_id), superadmin_only = 0, authenticated_only = 0, is_active = 1;
