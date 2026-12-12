-- Demirbaş / Sayaç Deposu performans indeksleri
-- Bizim Depo listesi, sayaç özetleri ve zimmet modalı sayaç araması için.
-- Tekrar çalıştırılabilir (MariaDB IF NOT EXISTS desteği).

ALTER TABLE `demirbas`
    ADD INDEX IF NOT EXISTS `idx_demirbas_sayac_depo_kapsayan`
        (`firma_id`, `kategori_id`, `silinme_tarihi`, `lokasyon`, `durum`, `kalan_miktar`, `demirbas_adi`);

ALTER TABLE `demirbas_hareketler`
    ADD INDEX IF NOT EXISTS `idx_dh_demirbas_silinme_tip_miktar`
        (`demirbas_id`, `silinme_tarihi`, `hareket_tipi`, `personel_id`, `miktar`);

ANALYZE TABLE `demirbas`, `demirbas_hareketler`;
