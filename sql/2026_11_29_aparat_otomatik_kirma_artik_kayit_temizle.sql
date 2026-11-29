SELECT k.islem, COUNT(*) AS artik_kayit, SUM(k.islenen_adet) AS islenen, MIN(k.tarih) AS ilk_tarih, MAX(k.tarih) AS son_tarih
FROM aparat_otomatik_kirma k
WHERE NOT EXISTS (
    SELECT 1 FROM aparat_hareket h
    WHERE h.firma_id = k.firma_id
      AND h.referans_id = k.id
      AND h.referans_tipi IN ('otomatik_kirma', 'online_kesme', 'online_acma')
      AND h.iptal_mi = 0
)
GROUP BY k.islem;

DELETE k FROM aparat_otomatik_kirma k
WHERE NOT EXISTS (
    SELECT 1 FROM aparat_hareket h
    WHERE h.firma_id = k.firma_id
      AND h.referans_id = k.id
      AND h.referans_tipi IN ('otomatik_kirma', 'online_kesme', 'online_acma')
      AND h.iptal_mi = 0
);
