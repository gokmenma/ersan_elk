ALTER TABLE personel_karsilama_mesajlari
    ADD COLUMN IF NOT EXISTS basvuru_id INT NULL AFTER personel_id,
    ADD COLUMN IF NOT EXISTS iban_sifreli TEXT NULL AFTER iban_girildi_tarihi;

ALTER TABLE personel_karsilama_mesajlari
    ADD KEY IF NOT EXISTS idx_karsilama_basvuru (firma_id, basvuru_id, is_active);

ALTER TABLE personel_karsilama_yuklemeleri
    ADD COLUMN IF NOT EXISTS dosya_adi VARCHAR(64) NULL AFTER evrak_id,
    ADD COLUMN IF NOT EXISTS evrak_turu VARCHAR(50) NULL AFTER dosya_adi;

SET @ik_basvuru_perm = (SELECT id FROM permissions WHERE permission_key = 'ik_basvuru_listesi' AND is_active = 1 LIMIT 1);

INSERT INTO permission_policies
    (scope, resource, action, http_method, access_mode, permission_id, superadmin_only, authenticated_only, is_active, created_at, updated_at)
SELECT 'api', 'ik-ise-alim/api', 'basvuru-evrak', '*', 'read', @ik_basvuru_perm, 0, 0, 1, NOW(), NOW()
FROM DUAL
WHERE @ik_basvuru_perm IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM permission_policies pp
      WHERE pp.scope = 'api' AND pp.resource = 'ik-ise-alim/api' AND pp.action = 'basvuru-evrak' AND pp.http_method = '*'
  );
