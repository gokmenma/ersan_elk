-- Sayaç Deposu: seri numarası stok kontrolü API politikası
-- Yeni yetki oluşturulmaz; mevcut "demirbas/sayac-deposu" sayfa yetkisine bağlanır.
-- Tekrar çalıştırılabilir.

INSERT INTO permission_policies (scope, resource, action, http_method, permission_id, superadmin_only)
SELECT 'api', 'demirbas/api', 'sayac-seri-kontrol', '*', p.id, 0
FROM permissions p
WHERE p.is_active = 1
  AND p.permission_key = 'demirbas/sayac-deposu'
LIMIT 1
ON DUPLICATE KEY UPDATE
    permission_id = VALUES(permission_id),
    superadmin_only = VALUES(superadmin_only),
    is_active = 1;
