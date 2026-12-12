ALTER TABLE `personel_izinleri`
    ADD COLUMN IF NOT EXISTS `rapor_belgesi_yolu` VARCHAR(255) NULL DEFAULT NULL AFTER `aciklama`;
