UPDATE faturalar f
JOIN efatura_cariler c
  ON c.firm_id = f.firm_id
 AND c.vkn_tckn = f.alici_vkn_tckn
 AND c.is_active = 1
 AND c.deleted_at IS NULL
SET f.alici_il = CASE WHEN COALESCE(f.alici_il, '') = '' THEN NULLIF(TRIM(c.il), '') ELSE f.alici_il END,
    f.alici_ilce = CASE WHEN COALESCE(f.alici_ilce, '') = '' THEN NULLIF(TRIM(c.ilce), '') ELSE f.alici_ilce END,
    f.alici_vergi_dairesi = CASE WHEN COALESCE(f.alici_vergi_dairesi, '') = '' THEN NULLIF(TRIM(c.vergi_dairesi), '') ELSE f.alici_vergi_dairesi END,
    f.updated_at = NOW()
WHERE f.yon = 'GIDEN'
  AND f.entegrator_durum_kodu = 'TASLAK'
  AND f.deleted_at IS NULL
  AND (COALESCE(f.alici_il, '') = '' OR COALESCE(f.alici_ilce, '') = '');
