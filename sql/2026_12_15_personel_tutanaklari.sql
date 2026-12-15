START TRANSACTION;

CREATE TABLE IF NOT EXISTS `personel_tutanaklari` (
  `id` int NOT NULL AUTO_INCREMENT,
  `firma_id` int NOT NULL,
  `personel_id` int NOT NULL,
  `tutanak_turu` enum('olay_tespit','savunma_istemi','tebellug_imtina','savunma_imtina') NOT NULL,
  `ust_tutanak_id` int DEFAULT NULL,
  `evrak_takip_id` int DEFAULT NULL,
  `duzenleme_tarihi` date NOT NULL,
  `duzenleme_saati` time DEFAULT NULL,
  `duzenleme_yeri` varchar(255) DEFAULT NULL,
  `olay_tarihi` date DEFAULT NULL,
  `olay_saati` time DEFAULT NULL,
  `konu` varchar(255) NOT NULL,
  `olay_aciklamasi` text,
  `zarar_etki` text,
  `savunma_suresi_gun` tinyint NOT NULL DEFAULT 3,
  `teblig_tarihi` date DEFAULT NULL,
  `teblig_saati` time DEFAULT NULL,
  `savunma_son_tarihi` date DEFAULT NULL,
  `imza_imtina` tinyint(1) NOT NULL DEFAULT 0,
  `duzenleyen_ad` varchar(150) DEFAULT NULL,
  `duzenleyen_unvan` varchar(150) DEFAULT NULL,
  `sorumlu_ad` varchar(150) DEFAULT NULL,
  `sorumlu_unvan` varchar(150) DEFAULT NULL,
  `tanik1_ad` varchar(150) DEFAULT NULL,
  `tanik1_tc` varchar(20) DEFAULT NULL,
  `tanik1_gorev` varchar(150) DEFAULT NULL,
  `tanik2_ad` varchar(150) DEFAULT NULL,
  `tanik2_tc` varchar(20) DEFAULT NULL,
  `tanik2_gorev` varchar(150) DEFAULT NULL,
  `imzali_dosya_yolu` varchar(555) DEFAULT NULL,
  `imzali_dosya_adi` varchar(255) DEFAULT NULL,
  `olusturan_kullanici_id` int DEFAULT NULL,
  `guncelleyen_kullanici_id` int DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_tutanak_firma_personel` (`firma_id`,`personel_id`,`is_active`,`deleted_at`),
  KEY `idx_tutanak_ust` (`ust_tutanak_id`),
  KEY `idx_tutanak_evrak` (`evrak_takip_id`),
  KEY `idx_tutanak_tarih` (`firma_id`,`duzenleme_tarihi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions
    (name, description, auth_name, permission_key, group_name, permission_level, is_required, is_active, superadmin)
VALUES
    ('Personel Tutanakları',
     'Personel hakkında düzenlenen olay tespit, savunma istemi ve imtina tutanaklarını evrak takipte kayıt altına alma ve görüntüleme yetkisi',
     'evrak-takip/tutanaklar', 'evrak-takip/tutanaklar', 'İş Takip', 1, 0, 1, 0)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    description = VALUES(description),
    auth_name = VALUES(auth_name),
    group_name = VALUES(group_name),
    is_active = 1,
    superadmin = 0;

SET @tutanak_permission_id = (
    SELECT id FROM permissions
    WHERE permission_key = 'evrak-takip/tutanaklar' AND is_active = 1
    LIMIT 1
);

INSERT INTO user_role_permissions (role_id, permission_id, created_by)
SELECT roles.id, @tutanak_permission_id, NULL
FROM user_roles roles
WHERE (roles.role_type = 'superadmin' OR roles.superadmin = 1)
  AND @tutanak_permission_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM user_role_permissions existing_grant
      WHERE existing_grant.role_id = roles.id
        AND existing_grant.permission_id = @tutanak_permission_id
  );

SET @evrak_menu_id = (SELECT id FROM menus WHERE menu_link = 'evrak-takip/list' LIMIT 1);
SET @evrak_group_name = (SELECT group_name FROM menus WHERE id = @evrak_menu_id);
SET @evrak_group_order = (SELECT group_order FROM menus WHERE id = @evrak_menu_id);

INSERT INTO menus
    (menu_name, page_description, parent_id, group_name, group_order, menu_link, permission_id, menu_icon, menu_order, is_active, is_menu, is_authorized)
SELECT
    'Personel Tutanakları',
    'Personel hakkında düzenlenen tutanaklar ve savunma süreçleri',
    @evrak_menu_id,
    @evrak_group_name,
    @evrak_group_order,
    'evrak-takip/tutanaklar',
    @tutanak_permission_id,
    'file-text',
    40,
    1, 1, 1
FROM DUAL
WHERE @evrak_menu_id IS NOT NULL
  AND @tutanak_permission_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM menus WHERE menu_link = 'evrak-takip/tutanaklar');

UPDATE menus
SET permission_id = @tutanak_permission_id, is_active = 1, is_menu = 1, is_authorized = 1
WHERE menu_link = 'evrak-takip/tutanaklar' AND @tutanak_permission_id IS NOT NULL;

INSERT INTO permission_policies
    (scope, resource, action, http_method, access_mode, permission_id, superadmin_only, authenticated_only, is_active)
SELECT d.scope, d.resource, d.action, d.http_method, d.access_mode, @tutanak_permission_id, 0, 0, 1
FROM (
    SELECT 'page' AS scope, 'evrak-takip/tutanaklar' AS resource, '' AS action, 'GET' AS http_method, 'read' AS access_mode
    UNION ALL SELECT 'api', 'evrak-takip/tutanak-api', 'tutanak-listele', '*', 'read'
    UNION ALL SELECT 'api', 'evrak-takip/tutanak-api', 'tutanak-detay', '*', 'read'
    UNION ALL SELECT 'api', 'evrak-takip/tutanak-api', 'tutanak-bagli-listele', '*', 'read'
    UNION ALL SELECT 'api', 'evrak-takip/tutanak-api', 'tutanak-kaydet', '*', 'write'
    UNION ALL SELECT 'api', 'evrak-takip/tutanak-api', 'tutanak-sil', '*', 'write'
    UNION ALL SELECT 'api', 'evrak-takip/tutanak-api', 'tutanak-dosya-yukle', '*', 'write'
) AS d
WHERE @tutanak_permission_id IS NOT NULL
ON DUPLICATE KEY UPDATE
    access_mode = VALUES(access_mode),
    permission_id = VALUES(permission_id),
    superadmin_only = 0,
    authenticated_only = 0,
    is_active = 1;

COMMIT;
