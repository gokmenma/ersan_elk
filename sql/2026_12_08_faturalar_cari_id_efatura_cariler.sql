CREATE TABLE IF NOT EXISTS faturalar_cari_id_yedek (
    fatura_id INT NOT NULL PRIMARY KEY,
    eski_cari_id INT NOT NULL,
    yedek_tarihi DATETIME NOT NULL
);

INSERT IGNORE INTO faturalar_cari_id_yedek (fatura_id, eski_cari_id, yedek_tarihi)
SELECT f.id, f.cari_id, NOW()
FROM faturalar f
WHERE f.cari_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM efatura_cariler c
      WHERE c.id = f.cari_id
        AND c.firm_id = f.firm_id
        AND (c.vkn_tckn = f.alici_vkn_tckn OR COALESCE(f.alici_vkn_tckn, '') = '')
  );

UPDATE faturalar f
JOIN faturalar_cari_id_yedek y ON y.fatura_id = f.id AND y.eski_cari_id = f.cari_id
SET f.cari_id = (
    SELECT c.id FROM efatura_cariler c
    WHERE c.firm_id = f.firm_id
      AND c.vkn_tckn = f.alici_vkn_tckn
      AND c.is_active = 1
      AND c.deleted_at IS NULL
    ORDER BY c.id
    LIMIT 1
)
WHERE NOT EXISTS (
    SELECT 1 FROM efatura_cariler c2
    WHERE c2.id = f.cari_id
      AND c2.firm_id = f.firm_id
      AND (c2.vkn_tckn = f.alici_vkn_tckn OR COALESCE(f.alici_vkn_tckn, '') = '')
);
