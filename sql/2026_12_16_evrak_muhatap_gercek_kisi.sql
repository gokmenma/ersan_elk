START TRANSACTION;

SET @col_tipi = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'evrak_takip' AND COLUMN_NAME = 'muhatap_tipi');
SET @sql_tipi = IF(@col_tipi = 0, 'ALTER TABLE evrak_takip ADD COLUMN muhatap_tipi ENUM(''kurum'',''gercek_kisi'') NOT NULL DEFAULT ''kurum'' AFTER kurum_adi', 'SELECT 1');
PREPARE stmt_tipi FROM @sql_tipi; EXECUTE stmt_tipi; DEALLOCATE PREPARE stmt_tipi;

SET @col_tc = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'evrak_takip' AND COLUMN_NAME = 'muhatap_tc');
SET @sql_tc = IF(@col_tc = 0, 'ALTER TABLE evrak_takip ADD COLUMN muhatap_tc VARCHAR(255) DEFAULT NULL AFTER muhatap_tipi', 'SELECT 1');
PREPARE stmt_tc FROM @sql_tc; EXECUTE stmt_tc; DEALLOCATE PREPARE stmt_tc;

SET @col_pid = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'evrak_takip' AND COLUMN_NAME = 'muhatap_personel_id');
SET @sql_pid = IF(@col_pid = 0, 'ALTER TABLE evrak_takip ADD COLUMN muhatap_personel_id INT DEFAULT NULL AFTER muhatap_tc', 'SELECT 1');
PREPARE stmt_pid FROM @sql_pid; EXECUTE stmt_pid; DEALLOCATE PREPARE stmt_pid;

INSERT INTO permission_policies
    (scope, resource, action, http_method, access_mode, permission_id, superadmin_only, authenticated_only, is_active)
SELECT 'api', 'evrak-takip/api', 'evrak-muhatap-personel-bilgi', '*', 'read', p.id, 0, 0, 1
FROM permissions p
WHERE p.is_active = 1 AND p.permission_key = 'evrak-takip/list'
ON DUPLICATE KEY UPDATE
    access_mode = VALUES(access_mode),
    permission_id = VALUES(permission_id),
    superadmin_only = 0,
    authenticated_only = 0,
    is_active = 1;

INSERT INTO evrak_icerik_sablonlari (firma_id, adi, icerik)
SELECT f.id, 'Yazılı Savunmaya Davet ve İhtar Yazısı',
'<p><strong>MUHATAP ÇALIŞAN :</strong> {{muhatap_adi}}<br><strong>T.C. KİMLİK NO :</strong> {{muhatap_tc}}<br><strong>GÖREVİ :</strong> {{muhatap_gorev}}<br><strong>TEBLİĞ TARİHİ :</strong> {{tarih}}</p><p><strong>KONU :</strong> Savunma İstemi</p><p>İşyerimizde sürdürmekte olduğunuz göreviniz kapsamında; [olay tarihi] tarihinde, saat [saat] sularında [İşçiye isnat edilen somut fiil, kural ihlali veya sözleşmeye aykırı davranış açık ve net biçimde yazılacaktır] şeklinde gerçekleşen fiiliniz [varsa ilgili tutanak tarih/sayısı] tespit edilmiştir.</p><p>Söz konusu fiil ve davranışınız, aramızdaki iş sözleşmesi hükümleri, işyeri iç yönetmeliği/disiplin talimatları ve 4857 sayılı İş Kanunu’nun ilgili maddeleri kapsamında iş akdi ve işyeri düzeni ihlali niteliğindedir.</p><p>Bu kapsamda, bahse konu eyleminize ve olay hakkındaki iddialara ilişkin olarak, 4857 sayılı İş Kanunu’nun 19. maddesi gereğince yazılı savunmanızı hazırlayarak, işbu yazının tarafınıza tebliğ edildiği tarihten itibaren 3 (üç) iş günü içinde ilgili Departmana / Şirket Yetkilisine teslim etmeniz gerekmektedir.</p><p>Belirtilen yasal ve makul süre içerisinde yazılı savunmanızı sunmamanız veya savunma vermekten kaçınmanız halinde, savunma hakkınızdan feragat etmiş sayılacağınız, dosyanızdaki mevcut bilgi, tutanak ve deliller doğrultusunda hakkınızda gerekli disiplin, idari ve hukuki işlemlerin tesis edileceği ihtaren ve tebligatla bildirilir.</p><p><br></p><p><strong>TEBLİĞ VE TEBELLÜĞ ŞERHİ</strong></p><p>İşbu “Yazılı Savunmaya Davet ve İhtar Yazısı”nı elden, eksiksiz ve tebliğ tarihi itibarıyla teslim aldım.</p><p>TEBELLÜĞ EDEN (ÇALIŞAN)<br>Adı Soyadı : {{muhatap_adi}}<br>İmza :<br>Tarih : …. / ….. / ……<br>Saat :</p>'
FROM firmalar f
WHERE NOT EXISTS (
    SELECT 1 FROM evrak_icerik_sablonlari s
    WHERE s.firma_id = f.id AND s.adi = 'Yazılı Savunmaya Davet ve İhtar Yazısı' AND s.deleted_at IS NULL
);

COMMIT;
