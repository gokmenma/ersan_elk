SET @firma_id := 1;
SET @yeni_baslangic := DATE_FORMAT(CURDATE() + INTERVAL 1 DAY, '%Y-%m-%d');

START TRANSACTION;

UPDATE settings
SET set_value = @yeni_baslangic
WHERE set_name IN ('aparat_otomatik_kirma_baslangic', 'aparat_otomatik_kesme_acma_baslangic')
  AND user_id IS NULL
  AND (firma_id = @firma_id OR firma_id IS NULL);

UPDATE aparat_transfer
SET durum = 'iptal', red_nedeni = 'Aparat bakiyeleri sıfırlandı.'
WHERE firma_id = @firma_id AND durum = 'beklemede';

UPDATE aparat_sayim
SET durum = 'iptal'
WHERE firma_id = @firma_id AND durum = 'acik';

DELETE FROM aparat_otomatik_kirma WHERE firma_id = @firma_id;
DELETE FROM aparat_hareket WHERE firma_id = @firma_id;
DELETE FROM aparat_stok WHERE firma_id = @firma_id;

COMMIT;
