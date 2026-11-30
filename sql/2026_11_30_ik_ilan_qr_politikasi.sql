SET @ik_ilan_perm = (SELECT id FROM permissions WHERE permission_key = 'ik_ilan_yonetimi' AND is_active = 1 LIMIT 1);

INSERT INTO permission_policies
    (scope, resource, action, http_method, access_mode, permission_id, superadmin_only, authenticated_only, is_active, created_at, updated_at)
SELECT 'api', 'ik-ise-alim/api', 'ilan-qr', '*', 'read', @ik_ilan_perm, 0, 0, 1, NOW(), NOW()
FROM DUAL
WHERE @ik_ilan_perm IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM permission_policies pp
      WHERE pp.scope = 'api' AND pp.resource = 'ik-ise-alim/api' AND pp.action = 'ilan-qr' AND pp.http_method = '*'
  );
