ALTER TABLE `endeks_okuma`
    ADD INDEX IF NOT EXISTS `idx_eo_ana_sayfa_ozet` (`firma_id`, `silinme_tarihi`, `tarih`, `personel_id`, `ekip_kodu_id`, `okunan_abone_sayisi`, `sayac_durum`),
    ADD INDEX IF NOT EXISTS `idx_endeks_okuma_firma_created` (`firma_id`, `created_at`);

ALTER TABLE `yapilan_isler`
    ADD INDEX IF NOT EXISTS `idx_yi_ana_sayfa_ozet` (`firma_id`, `silinme_tarihi`, `tarih`, `is_emri_sonucu_id`, `sonuclanmis`),
    ADD INDEX IF NOT EXISTS `idx_yapilan_isler_firma_created` (`firma_id`, `created_at`);

ALTER TABLE `sayac_degisim`
    ADD INDEX IF NOT EXISTS `idx_sd_ana_sayfa_ozet` (`firma_id`, `silinme_tarihi`, `tarih`, `islem_id`),
    ADD INDEX IF NOT EXISTS `idx_sayac_degisim_firma_created` (`firma_id`, `created_at`);

ALTER TABLE `system_logs`
    ADD INDEX IF NOT EXISTS `idx_system_logs_action_created` (`action_type`, `created_at`);

ALTER TABLE `personel_giris_loglari`
    ADD INDEX IF NOT EXISTS `idx_pg_giris_tarihi` (`giris_tarihi`);

ANALYZE TABLE `endeks_okuma`, `yapilan_isler`, `sayac_degisim`;
