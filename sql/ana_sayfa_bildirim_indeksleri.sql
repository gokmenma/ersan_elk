SET @db = DATABASE();

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = @db AND table_name = 'system_logs' AND index_name = 'idx_system_logs_action_created') = 0,
    'ALTER TABLE system_logs ADD INDEX idx_system_logs_action_created (action_type, created_at)',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
    (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = @db AND table_name = 'personel_giris_loglari' AND index_name = 'idx_pg_giris_tarihi') = 0,
    'ALTER TABLE personel_giris_loglari ADD INDEX idx_pg_giris_tarihi (giris_tarihi)',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
