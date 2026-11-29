-- İcra Daireleri API yeni liste ve ozet aksiyonları için permission_policies kayıtları
INSERT INTO permission_policies (scope, resource, action, http_method, access_mode, permission_id, superadmin_only, authenticated_only, is_active)
SELECT 'api', 'tanimlamalar/icra-daireleri/api', actions.action, '*', 'read', p.id, 0, 0, 1
FROM permissions p
CROSS JOIN (
    SELECT 'liste' AS action
    UNION ALL SELECT 'ozet'
) AS actions
WHERE (p.permission_key = 'tanimlamalar/icra-daireleri/list' OR p.auth_name = 'tanimlamalar/icra-daireleri/list')
  AND NOT EXISTS (
      SELECT 1
      FROM permission_policies pp
      WHERE pp.resource = 'tanimlamalar/icra-daireleri/api'
        AND pp.action = actions.action
  );
