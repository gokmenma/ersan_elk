-- Bordro dönemi ödeme belgeleri (dekont, banka listesi vb.)
-- Yeni yetki oluşturulmaz; API aksiyonları mevcut "bordro/list" yetkisine bağlanır.
-- Tekrar çalıştırılabilir.

CREATE TABLE IF NOT EXISTS `bordro_odeme_belgeleri` (
  `id` int NOT NULL AUTO_INCREMENT,
  `firma_id` int NOT NULL,
  `donem_id` int NOT NULL,
  `belge_turu` enum('dekont','banka_listesi','diger') NOT NULL DEFAULT 'dekont',
  `odeme_tarihi` date DEFAULT NULL,
  `aciklama` varchar(255) DEFAULT NULL,
  `dosya_adi` varchar(255) NOT NULL,
  `dosya_yolu` varchar(255) NOT NULL,
  `mime_tipi` varchar(120) NOT NULL,
  `dosya_boyutu` int unsigned NOT NULL DEFAULT 0,
  `dosya_hash` char(64) NOT NULL,
  `yukleyen_kullanici_id` int NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  `silen_kullanici_id` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bordro_odeme_belge_donem` (`firma_id`, `donem_id`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permission_policies
    (scope, resource, action, http_method, access_mode, permission_id, superadmin_only, authenticated_only, is_active)
SELECT 'api', 'bordro/api', d.action, 'POST', d.access_mode, p.id, 0, 0, 1
FROM permissions p
CROSS JOIN (
    SELECT 'odeme-belge-listele' AS action, 'read' AS access_mode
    UNION ALL SELECT 'odeme-belge-yukle', 'write'
    UNION ALL SELECT 'odeme-belge-sil', 'write'
) AS d
WHERE p.permission_key = 'bordro/list' AND p.is_active = 1
ON DUPLICATE KEY UPDATE
    access_mode = VALUES(access_mode),
    permission_id = VALUES(permission_id),
    superadmin_only = 0,
    authenticated_only = 0,
    is_active = 1;
