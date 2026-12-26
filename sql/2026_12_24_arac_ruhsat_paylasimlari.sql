CREATE TABLE IF NOT EXISTS arac_ruhsat_paylasimlari (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    firma_id INT NOT NULL,
    arac_id INT NOT NULL,
    ruhsat_dosya_adi VARCHAR(255) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    bitis_tarihi DATETIME NOT NULL,
    goruntulenme_sayisi INT UNSIGNED NOT NULL DEFAULT 0,
    olusturan_id INT NULL,
    iptal_tarihi DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_arp_token (token_hash),
    KEY idx_arp_arac (firma_id, arac_id, iptal_tarihi)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permission_policies (
    scope, resource, action, http_method, access_mode,
    permission_id, superadmin_only, authenticated_only, is_active, created_at, updated_at
)
SELECT 'api', 'arac-takip/api', a.action, '*', 'write',
       p.id, 0, 0, 1, NOW(), NOW()
FROM permissions p
INNER JOIN (
    SELECT 'arac-ruhsat-paylas' AS action
    UNION ALL SELECT 'arac-ruhsat-paylasim-iptal'
) a
WHERE p.permission_key = 'arac_takip_yonetim'
AND NOT EXISTS (
    SELECT 1 FROM permission_policies pp
    WHERE pp.scope = 'api'
    AND pp.resource = 'arac-takip/api'
    AND pp.action = a.action
);
