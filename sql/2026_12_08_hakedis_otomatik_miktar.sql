CREATE TABLE IF NOT EXISTS hakedis_kalem_kaynaklari (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kalem_id INT NOT NULL,
    kaynak ENUM('endeks_okuma','yapilan_isler','sayac_degisim','kacak_kontrol') NOT NULL,
    secim_modu ENUM('secilenler','secilenler_haric') NOT NULL DEFAULT 'secilenler',
    degerler TEXT NOT NULL,
    oran DECIMAL(5,2) NOT NULL DEFAULT 100.00,
    olusturma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    silinme_tarihi DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_hakedis_kalem_kaynak (kalem_id, silinme_tarihi)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE hakedis_miktarlari
    ADD COLUMN IF NOT EXISTS otomatik_miktar DECIMAL(15,2) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS elle_duzenlendi TINYINT(1) NOT NULL DEFAULT 0;

UPDATE hakedis_miktarlari
SET elle_duzenlendi = 1
WHERE miktar <> 0 AND otomatik_miktar IS NULL AND elle_duzenlendi = 0;

INSERT INTO hakedis_kalem_kaynaklari (kalem_id, kaynak, secim_modu, degerler, oran)
SELECT k.id, v.kaynak, v.secim_modu, v.degerler, v.oran
FROM hakedis_kalemleri k
INNER JOIN (
    SELECT 'KASKİ-01' AS poz_no, 'endeks_okuma' AS kaynak, 'secilenler_haric' AS secim_modu, '["EVDE YOK"]' AS degerler, 100 AS oran
    UNION ALL SELECT 'KASKİ-02', 'endeks_okuma', 'secilenler', '["EVDE YOK"]', 100
    UNION ALL SELECT 'KASKİ-03', 'yapilan_isler', 'secilenler', '["Mühür Takıldı"]', 100
    UNION ALL SELECT 'KASKİ-04', 'sayac_degisim', 'secilenler_haric', '["Sayaç Yeri Hazır Değil","Sayaç Kontrol (Ücretsiz)","Ulaşılamadı","Tesisat Uygun Değil","Vana Arızalı","Sayaç çapı Uygun Değil","DN 20 190 MM SAYAÇ ÜCRETİ- ELDEN TESLİM","DN 20 110MM SAYAÇ ÜCRETİ"]', 100
    UNION ALL SELECT 'KASKİ-05', 'yapilan_isler', 'secilenler', '["Ödeme Yaptırıldı","APARATLA KESİM YAPILDI.","Sayaç Kullanıma açıldı","MÜHÜR VE CONTA"]', 100
    UNION ALL SELECT 'KASKİ-05', 'yapilan_isler', 'secilenler', '["APARAT KIRMA ÜCRETİ"]', 80
    UNION ALL SELECT 'KASKİ-07', 'kacak_kontrol', 'secilenler_haric', '[]', 100
) v ON v.poz_no = k.poz_no COLLATE utf8mb4_unicode_ci
WHERE k.silinme_tarihi IS NULL
  AND NOT EXISTS (SELECT 1 FROM hakedis_kalem_kaynaklari x WHERE x.kalem_id = k.id);
