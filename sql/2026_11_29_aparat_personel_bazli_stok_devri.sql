ALTER TABLE `aparat_stok`
    MODIFY `sahip_tipi` ENUM('ekip','depo','saha','hurda','kayip','personel') NOT NULL;

ALTER TABLE `aparat_hareket`
    MODIFY `sahip_tipi` ENUM('ekip','depo','saha','hurda','kayip','personel') NOT NULL;

DROP TABLE IF EXISTS `tmp_aparat_personel_devir`;

CREATE TABLE `tmp_aparat_personel_devir` AS
SELECT s.firma_id,
       s.sahip_id AS ekip_id,
       s.aparat_tip_id,
       s.adet,
       MIN(pg.personel_id) AS personel_id
FROM aparat_stok s
INNER JOIN personel_ekip_gecmisi pg
        ON pg.firma_id = s.firma_id
       AND pg.ekip_kodu_id = s.sahip_id
       AND pg.baslangic_tarihi <= CURDATE()
       AND (pg.bitis_tarihi IS NULL OR pg.bitis_tarihi >= CURDATE())
INNER JOIN personel p
        ON p.id = pg.personel_id
       AND p.silinme_tarihi IS NULL
       AND (p.isten_cikis_tarihi IS NULL OR p.isten_cikis_tarihi = '0000-00-00' OR p.isten_cikis_tarihi >= CURDATE())
WHERE s.sahip_tipi = 'ekip'
  AND s.sahip_id > 0
  AND s.adet <> 0
  AND (
        SELECT COUNT(DISTINCT pg2.personel_id)
        FROM personel_ekip_gecmisi pg2
        INNER JOIN personel p2
                ON p2.id = pg2.personel_id
               AND p2.silinme_tarihi IS NULL
               AND (p2.isten_cikis_tarihi IS NULL OR p2.isten_cikis_tarihi = '0000-00-00' OR p2.isten_cikis_tarihi >= CURDATE())
        WHERE pg2.firma_id = s.firma_id
          AND pg2.ekip_kodu_id = s.sahip_id
          AND pg2.baslangic_tarihi <= CURDATE()
          AND (pg2.bitis_tarihi IS NULL OR pg2.bitis_tarihi >= CURDATE())
      ) = 1
GROUP BY s.firma_id, s.sahip_id, s.aparat_tip_id, s.adet;

START TRANSACTION;

SET @devir_zamani = NOW();

INSERT INTO aparat_hareket
    (firma_id, aparat_tip_id, hareket_tipi, sahip_tipi, sahip_id, adet,
     ekip_id, personel_id, referans_tipi, referans_id, aciklama, tarih, kaydeden_id)
SELECT firma_id, aparat_tip_id, 'transfer', sahip_tipi, sahip_id, adet,
       ekip_id, personel_id, 'personel_devir', NULL,
       'Personel bazlı stoğa geçiş: ekip bakiyesi personele devredildi.', @devir_zamani, NULL
FROM (
    SELECT firma_id, ekip_id, personel_id, aparat_tip_id, 1 AS sira,
           'ekip' AS sahip_tipi, ekip_id AS sahip_id, -adet AS adet
    FROM tmp_aparat_personel_devir
    UNION ALL
    SELECT firma_id, ekip_id, personel_id, aparat_tip_id, 2 AS sira,
           'personel' AS sahip_tipi, personel_id AS sahip_id, adet
    FROM tmp_aparat_personel_devir
) d
ORDER BY firma_id, ekip_id, aparat_tip_id, sira;

UPDATE aparat_stok s
INNER JOIN tmp_aparat_personel_devir d
        ON d.firma_id = s.firma_id
       AND d.ekip_id = s.sahip_id
       AND d.aparat_tip_id = s.aparat_tip_id
SET s.adet = s.adet - d.adet
WHERE s.sahip_tipi = 'ekip';

INSERT INTO aparat_stok (firma_id, sahip_tipi, sahip_id, aparat_tip_id, adet)
SELECT t.firma_id, 'personel', t.personel_id, t.aparat_tip_id, t.toplam
FROM (
    SELECT firma_id, personel_id, aparat_tip_id, SUM(adet) AS toplam
    FROM tmp_aparat_personel_devir
    GROUP BY firma_id, personel_id, aparat_tip_id
) t
ON DUPLICATE KEY UPDATE adet = aparat_stok.adet + VALUES(adet);

COMMIT;

DROP TABLE IF EXISTS `tmp_aparat_personel_devir`;
