-- Demirbaş Servis Kayıtları performans indeksleri (tekrar çalıştırılabilir)

ALTER TABLE `demirbas_servis_kayitlari`
    ADD INDEX IF NOT EXISTS `idx_dsk_firma_silinme_tarih`
        (`firma_id`, `silinme_tarihi`, `servis_tarihi`),
    ADD INDEX IF NOT EXISTS `idx_dsk_demirbas_iade_silinme`
        (`demirbas_id`, `iade_tarihi`, `silinme_tarihi`);

ANALYZE TABLE `demirbas_servis_kayitlari`;
