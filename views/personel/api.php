<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__, 2) . '/Autoloader.php';


use App\Model\PersonelModel;
use App\Helper\Security;
use App\Helper\Helper;
use App\Helper\Date;
use App\Helper\Validator;
use App\Model\TanimlamalarModel;
use App\Model\SystemLogModel;
use App\Model\PersonelEvrakModel;
use App\Service\ImageUploadService;
use App\Service\Gate;
use App\Model\PermissionPolicyModel;
use App\Model\PersonelKarsilamaModel;




$Tanimlamalar = new TanimlamalarModel();


if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    $Personel = new PersonelModel();
    $SystemLog = new SystemLogModel();
    $userId = $_SESSION['user_id'] ?? 0;
    $firma_id = $_SESSION['firma_id'] ?? 0;

    // Oturum kontrolü: firma_id yoksa hiçbir işlem yapma
    if (empty($firma_id)) {
        echo json_encode(['status' => 'error', 'message' => 'Oturumunuz sona ermiş. Lütfen sayfayı yenileyip tekrar giriş yapın.']);
        exit;
    }

    $permissionPolicy = new PermissionPolicyModel();
    if ($permissionPolicy->isReady()) {
        Gate::authorizeApiPolicy('personel/api', (string) $action);
    }

    if ($action == 'personel-kaydet') {
        $personelTransactionStarted = false;
        $aiTasinanDosyalar = [];
        try {

            if (!Gate::allows('personel_duzenle')) {
                throw new Exception('Bu işlem için personel düzenleme yetkiniz bulunmamaktadır.');
            }

            // Form verilerini al
            $data = $_POST;
            $personel_id = $data['personel_id'];

            // AI analizinden arşivlenmesi seçilen evrakları personel kaydından ayrı hazırla.
            $aiEvraklar = [];
            $aiDosyalar = $_FILES['ai_evrak_dosyalari'] ?? null;
            $aiTurler = is_array($data['ai_evrak_turleri'] ?? null) ? $data['ai_evrak_turleri'] : [];
            $aiAdlar = is_array($data['ai_evrak_adlari'] ?? null) ? $data['ai_evrak_adlari'] : [];
            unset($data['ai_evrak_turleri'], $data['ai_evrak_adlari']);

            if ($aiDosyalar && is_array($aiDosyalar['name'] ?? null)) {
                $aiCsrf = (string) ($data['ai_evrak_csrf'] ?? '');
                unset($data['ai_evrak_csrf']);
                if (empty($_SESSION['csrf_token']) || $aiCsrf === '' || !hash_equals((string) $_SESSION['csrf_token'], $aiCsrf)) {
                    throw new Exception('Evrak güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyiniz.');
                }
                $forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
                $httpsAktif = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $forwardedProto === 'https';
                $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
                $yerelIstek = str_starts_with($host, 'localhost') || str_starts_with($host, '127.0.0.1') || str_starts_with($host, '[::1]');
                $httpsZorunlu = filter_var($_ENV['OCR_REQUIRE_HTTPS'] ?? false, FILTER_VALIDATE_BOOL);
                if ($httpsZorunlu && !$httpsAktif && !$yerelIstek) {
                    throw new Exception('Evraklar yalnızca güvenli HTTPS bağlantısı üzerinden kaydedilebilir.');
                }
                if (count($aiDosyalar['name']) > 6) {
                    throw new Exception('Tek seferde en fazla 6 işe giriş evrakı kaydedilebilir.');
                }
                $izinliTurler = array_keys(Helper::EVRAK_TURLERI);
                $mimeUzantilari = [
                    'application/pdf' => 'pdf',
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    'image/heic' => 'heic',
                    'image/heif' => 'heif',
                ];
                $toplamBoyut = 0;
                foreach ($aiDosyalar['name'] as $index => $orijinalAd) {
                    if (($aiDosyalar['error'][$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                        throw new Exception('İşe giriş evraklarından biri yüklenemedi.');
                    }
                    $boyut = (int) ($aiDosyalar['size'][$index] ?? 0);
                    $toplamBoyut += $boyut;
                    if ($boyut < 1 || $boyut > 10 * 1024 * 1024 || $toplamBoyut > 30 * 1024 * 1024) {
                        throw new Exception('İşe giriş evrakları belge başına 10 MB, toplamda 30 MB sınırını geçemez.');
                    }
                    $geciciYol = (string) ($aiDosyalar['tmp_name'][$index] ?? '');
                    if (!is_uploaded_file($geciciYol)) {
                        throw new Exception('İşe giriş evrakı doğrulanamadı.');
                    }
                    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($geciciYol);
                    if (!isset($mimeUzantilari[$mime])) {
                        throw new Exception('İşe giriş evrakları yalnızca PDF, JPG, PNG, WEBP veya HEIC olabilir.');
                    }
                    $evrakTuru = (string) ($aiTurler[$index] ?? 'diger');
                    if (!in_array($evrakTuru, $izinliTurler, true)) {
                        $evrakTuru = 'diger';
                    }
                    $evrakAdi = trim((string) ($aiAdlar[$index] ?? ''));
                    $aiEvraklar[] = [
                        'tmp_name' => $geciciYol,
                        'orijinal_dosya_adi' => mb_substr(basename((string) $orijinalAd), 0, 255, 'UTF-8'),
                        'dosya_boyutu' => $boyut,
                        'dosya_tipi' => $mime,
                        'uzanti' => $mimeUzantilari[$mime],
                        'evrak_turu' => $evrakTuru,
                        'evrak_adi' => mb_substr($evrakAdi !== '' ? $evrakAdi : (Helper::EVRAK_TURLERI[$evrakTuru] ?? 'Personel Evrakı'), 0, 255, 'UTF-8'),
                    ];
                }
            }

            // Evrak dizinini personel kaydından önce doğrula; dosya sistemi hatası yarım kayıt oluşturmamalı.
            if ($aiEvraklar !== []) {
                $evrakAnaDizini = dirname(__DIR__, 2) . '/uploads/personel_evraklar/';
                if (!is_dir($evrakAnaDizini) && !mkdir($evrakAnaDizini, 0733, true) && !is_dir($evrakAnaDizini)) {
                    throw new Exception('İşe giriş evrakları klasörü oluşturulamadı. Personel kaydı başlatılmadı.');
                }
                if (!is_writable($evrakAnaDizini)) {
                    throw new Exception('İşe giriş evrakları klasörüne yazma yetkisi yok. Personel kaydı başlatılmadı.');
                }
            }

            /**Personelin yaşı 15'ten küçük olmamalı */
            if (!empty($data['dogum_tarihi'])) {
                $dogumTarihi = DateTime::createFromFormat('d.m.Y', $data['dogum_tarihi']);
                if ($dogumTarihi) {
                    $bugun = new DateTime();
                    $yas = $bugun->diff($dogumTarihi)->y;
                    if ($yas < 15) {
                        throw new Exception("Personel yaşı 15'ten küçük olamaz (Mevcut yaş: $yas).");
                    }
                }
            }

            // Dosya Yükleme İşlemi
            if (isset($_FILES['resim_yolu'])) {
                if ($_FILES['resim_yolu']['error'] == 0) {
                    $baseDir = dirname(__DIR__, 2);
                    $uploadDir = $baseDir . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'users' . DIRECTORY_SEPARATOR;
                    $storedImage = (new ImageUploadService())->store(
                        $_FILES['resim_yolu'],
                        $uploadDir,
                        'personel',
                        800,
                        82,
                        10 * 1024 * 1024
                    );
                    $data['resim_yolu'] = 'assets/images/users/' . $storedImage['filename'];
                } elseif ($_FILES['resim_yolu']['error'] != 4) { // 4 = Dosya seçilmedi hatası (bunu yoksay)
                    throw new Exception("Dosya yükleme hatası. Hata Kodu: " . $_FILES['resim_yolu']['error']);
                }
            }

            // İşten Ayrılış Belgesi Yükleme İşlemi
            if (isset($_FILES['isten_ayrilis_belge_yolu'])) {
                if ($_FILES['isten_ayrilis_belge_yolu']['error'] == 0) {
                    $allowedBelgeMimes = ['application/pdf', 'image/jpeg', 'image/png'];
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $detectedBelgeMime = $finfo->file($_FILES['isten_ayrilis_belge_yolu']['tmp_name']);
                    if (!in_array($detectedBelgeMime, $allowedBelgeMimes)) {
                        throw new Exception("Geçersiz belge türü. Sadece PDF, JPEG veya PNG yüklenebilir.");
                    }

                    $baseDir = dirname(__DIR__, 2);
                    $uploadDir = $baseDir . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'belgeler' . DIRECTORY_SEPARATOR . 'personel_ayrilis' . DIRECTORY_SEPARATOR;

                    if (!file_exists($uploadDir)) {
                        if (!mkdir($uploadDir, 0777, true)) {
                            throw new Exception("Klasör oluşturulamadı: " . $uploadDir);
                        }
                    }

                    $belgeMimeToExt = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
                    $fileExtension = $belgeMimeToExt[$detectedBelgeMime];
                    $fileName = uniqid('ayrilis_') . '.' . $fileExtension;
                    $uploadPath = $uploadDir . $fileName;

                    if (move_uploaded_file($_FILES['isten_ayrilis_belge_yolu']['tmp_name'], $uploadPath)) {
                        $data['isten_ayrilis_belge_yolu'] = 'assets/belgeler/personel_ayrilis/' . $fileName;
                        
                        // Eski belge varsa sil
                        if ($personel_id > 0) {
                            $oldPersonelInfo = $Personel->find($personel_id);
                            if ($oldPersonelInfo && !empty($oldPersonelInfo->isten_ayrilis_belge_yolu)) {
                                $oldFilePath = $baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldPersonelInfo->isten_ayrilis_belge_yolu);
                                if (file_exists($oldFilePath)) {
                                    @unlink($oldFilePath);
                                }
                            }
                        }
                    } else {
                        $error = error_get_last();
                        throw new Exception("Ayrılış belgesi yüklenemedi. Hedef: " . $uploadPath . " Hata: " . ($error['message'] ?? 'Bilinmeyen hata'));
                    }
                } elseif ($_FILES['isten_ayrilis_belge_yolu']['error'] != 4) {
                    throw new Exception("Ayrılış belgesi yükleme hatası. Hata Kodu: " . $_FILES['isten_ayrilis_belge_yolu']['error']);
                }
            }

            // İşten çıkış tarihi silinmişse veya boşsa eski belgeyi sil
            $isten_cikis = trim($data['isten_cikis_tarihi'] ?? '');
            if (($isten_cikis === '' || $isten_cikis === '0000-00-00') && $personel_id > 0) {
                $oldPersonelInfo = $Personel->find($personel_id);
                if ($oldPersonelInfo && !empty($oldPersonelInfo->isten_ayrilis_belge_yolu)) {
                    $baseDir = dirname(__DIR__, 2);
                    $oldFilePath = $baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldPersonelInfo->isten_ayrilis_belge_yolu);
                    if (file_exists($oldFilePath)) {
                        @unlink($oldFilePath);
                    }
                }
                $data['isten_ayrilis_belge_yolu'] = null; // Veritabanından temizlemek null gönderelim
            }

            // TC Kimlik No doğrulaması
            $tcKimlik = $data['tc_kimlik_no'] ?? '';
            // Yeni kayıtta önce mükerrer personeli kontrol et. Daha önce hatalı formatla
            // kaydedilmiş bir T.C. numarası da mevcut personel olarak bildirilmelidir.
            if ((int) $personel_id < 1 && $tcKimlik !== '') {
                $ayniTcKayitlari = $Personel->findByTc($tcKimlik);
                if ($ayniTcKayitlari !== []) {
                    $kayitliPersonelAdi = trim((string) ($ayniTcKayitlari[0]->adi_soyadi ?? ''));
                    $mesaj = $kayitliPersonelAdi !== ''
                        ? "{$kayitliPersonelAdi} isimli personel bu T.C. kimlik numarasıyla zaten kayıtlıdır."
                        : 'Bu personel, aynı T.C. kimlik numarasıyla zaten kayıtlıdır.';
                    throw new Exception($mesaj . ' Lütfen Personel Listesi üzerinden mevcut kaydı açınız.');
                }
            }

            if (!empty($tcKimlik) && !Validator::tcKimlik($tcKimlik)) {
                // Eski kayıtta T.C. numarası farklı/bozuk tutulmuşsa aynı personeli ad-soyad üzerinden bildir.
                if ((int) $personel_id < 1) {
                    $adiSoyadiKontrol = trim((string) ($data['adi_soyadi'] ?? ''));
                    $ayniIsimliPersonel = $adiSoyadiKontrol !== '' ? $Personel->findByAdiSoyadi($adiSoyadiKontrol) : null;
                    if ($ayniIsimliPersonel) {
                        throw new Exception(
                            trim((string) ($ayniIsimliPersonel->adi_soyadi ?? $adiSoyadiKontrol))
                            . ' isimli personel zaten kayıtlıdır. Lütfen Personel Listesi üzerinden mevcut kaydı açınız.'
                        );
                    }
                }
                throw new Exception('Geçersiz TC Kimlik No. Lütfen kontrol ediniz.');
            }

            // IBAN doğrulaması
            $ibanLabels = [
                'iban_numarasi' => 'Maaş IBAN',
                'ek_odeme_iban_numarasi' => 'Ek Ödeme IBAN'
            ];
            foreach (['iban_numarasi', 'ek_odeme_iban_numarasi'] as $ibanField) {
                $ibanVal = $data[$ibanField] ?? '';
                if (!empty($ibanVal)) {
                    $cleanIban = strtoupper(preg_replace('/\s+/', '', (string)$ibanVal));
                    $label = $ibanLabels[$ibanField] ?? $ibanField;
                    if (strlen($cleanIban) > 26) {
                        echo json_encode(['status' => 'error', 'message' => "'$label' alanı 26 karakterden uzun olamaz."]);
                        exit;
                    }
                    if (!Validator::iban($cleanIban)) {
                        echo json_encode(['status' => 'error', 'message' => "'$label' alanı geçersiz bir IBAN değeri içeriyor. Lütfen kontrol ediniz."]);
                        exit;
                    }
                    $data[$ibanField] = $cleanIban;
                }
            }

            // Action alanını veritabanına kaydetmemek için çıkar
            unset($data['action']);
            unset($data['personel_id']);
            $data["id"] = $personel_id;
            $data["firma_id"] = $_SESSION['firma_id'];


            // Boş string değerleri null yap
            foreach ($data as $key => $value) {
                if ($value === '' && $key != "sifre") {
                    $data[$key] = null;
                }
                /** tarih ise formatını değiştir */
                if (strpos($key, 'tarih') !== false) {
                    $data[$key] = Date::Ymd($value);
                }

                // şifreyi hash ile kaydet (sadece boş değilse)
                if ($key == 'sifre' && !empty($value)) {
                    $data[$key] = password_hash($value, PASSWORD_DEFAULT);
                } else if ($key == 'sifre' && empty($value)) {
                    unset($data['sifre']);
                }
            }

            /** Atlanacak Alanlar (ReadOnly / Geçmiş Tablosundan Yönetilen Alanlar) */
            // Kullanıcı arayüzden readonly özelliğini kaldırıp gönderse bile arka planda kabul etmiyoruz
            $atlanacak_alanlar = [
                'departman_gosterim',
                'departman',
                'gorev_gosterim',
                'gorev',
                'maas_durumu_gosterim',
                'maas_durumu',
                'maas_tutari_gosterim',
                'maas_tutari',
                'gunluk_ucret'
            ];
            foreach ($atlanacak_alanlar as $alan) {
                if (array_key_exists($alan, $data)) {
                    unset($data[$alan]);
                }
            }

            // Geri kalan validasyon ve dönüşümler
            foreach ($data as $key => $value) {
                /**Parasal tutarlar için money formatını kaldır */
                // NOT: maas_durumu alanı 'maas' içerdiği için para dönüşümüne giriyor, onu hariç tut
                if ($key !== 'maas_durumu' && (strpos($key, 'tutar') !== false || strpos($key, 'ucret') !== false || strpos($key, 'maas') !== false || strpos($key, 'sodexo') !== false || strpos($key, 'matrah') !== false)) {
                    $data[$key] = Helper::formattedMoneyToNumber($value);
                }

                // Evet/Hayır -> 1/0 dönüşümü (tinyint alanlar için)
                if (in_array($key, ['bes_kesintisi_varmi', 'aktif_mi', 'disardan_sigortali', 'yemek_yardimi_aliyor', 'es_yardimi_aliyor', 'yemek_yardimi_dahil', 'es_yardimi_dahil', 'puantaj_hakedis_dahil'])) {
                    if (mb_strtolower($value, 'UTF-8') == 'evet' || $value === '1' || $value === 1) {
                        $data[$key] = 1;
                    } elseif (mb_strtolower($value, 'UTF-8') == 'hayır' || mb_strtolower($value, 'UTF-8') == 'hayir' || $value === '0' || $value === 0) {
                        $data[$key] = 0;
                    }
                }
            }

            // İşten çıkış tarihi doluysa aktif_mi = 0 (Pasif), değilse 1 (Aktif)
            if (!empty($data['isten_cikis_tarihi']) && $data['isten_cikis_tarihi'] != '0000-00-00') {
                $data['aktif_mi'] = 0;
                $data['ekip_no'] = null;
                $data['ekip_bolge'] = null;
            } else {
                $data['aktif_mi'] = 1;
            }

            // Dışarıdan Sigortalı durumunu SGK Yapılan Firma'ya göre belirle
            if (isset($data['sgk_yapilan_firma'])) {
                $FirmaModel = new \App\Model\FirmaModel();
                $firma_adi = $FirmaModel->find($_SESSION['firma_id'])->firma_adi ?? '';
                if ($data['sgk_yapilan_firma'] === 'Dışarıdan Sigortalı') {
                    $data['disardan_sigortali'] = 1;
                    if (!isset($data['gorunum_modulleri'])) {
                        $data['gorunum_modulleri'] = [];
                    } elseif (!is_array($data['gorunum_modulleri'])) {
                        $data['gorunum_modulleri'] = explode(',', $data['gorunum_modulleri']);
                    }
                    if (!in_array('bordro', $data['gorunum_modulleri']))
                        $data['gorunum_modulleri'][] = 'bordro';
                    if (!in_array('personel', $data['gorunum_modulleri']))
                        $data['gorunum_modulleri'][] = 'personel';
                } else {
                    $data['disardan_sigortali'] = 0;
                    $data['gorunum_modulleri'] = null;
                }
            }

            // Yeni kayıt için calisilan_firma ve calisilan_proje varsayılan değerleri
            if (!isset($data['calisilan_firma'])) {
                $data['calisilan_firma'] = null;
            }
            if (!isset($data['calisilan_proje'])) {
                $data['calisilan_proje'] = null;
            }

            // Dizileri virgülle ayrılmış stringe çevir (Örn: departman)
            foreach ($data as $key => $value) {
                if (is_array($value)) {
                    $data[$key] = implode(',', $value);
                }
            }

            // İşe giriş tarihi kontrolü (Mevcut ekip atamaları varsa)
            if ($personel_id > 0 && !empty($data['ise_giris_tarihi'])) {
                $earliestCalismaDate = $Personel->getEarliestCalismaGecmisiDate($personel_id);
                $compareDate = !empty($earliestCalismaDate) ? $earliestCalismaDate : $data['ise_giris_tarihi'];

                $earliestEkipDate = $Personel->getEarliestEkipAssignmentDate($personel_id);
                if ($earliestEkipDate && $compareDate > Date::Ymd($earliestEkipDate)) {
                    $formattedEarliest = Date::dmY($earliestEkipDate);
                    throw new Exception("İşe giriş tarihi, personelin mevcut ekip atamalarının en eskisi olan {$formattedEarliest} tarihinden sonra olamaz. Öncelikle ekip geçmişindeki tarihleri düzeltmelisiniz.");
                }
            }

            //echo json_encode($data); exit();

            // Ekip kodu kontrolü - Aynı ekip kodunda aktif personel var mı?
            $ekip_no = $data['ekip_no'] ?? null;
            $aktif_mi = $data['aktif_mi'] ?? 1;

            // Eğer ekip kodu varsa ve personel aktif olarak kaydediliyorsa kontrol et
            if (!empty($ekip_no) && $aktif_mi == 1) {
                $exclude_id = ($personel_id > 0) ? $personel_id : null;
                $mevcutPersonel = $Personel->getAktifPersonelByEkipNo($ekip_no, $exclude_id);

                if ($mevcutPersonel) {
                    throw new Exception("Bu ekip kodunda ({$ekip_no}) zaten aktif bir personel bulunmaktadır: {$mevcutPersonel->adi_soyadi}. Aynı ekip kodunda birden fazla aktif personel olamaz.");
                }
            }

            // Güncelleme ise eski verileri al (Log için)
            $oldData = null;
            if ($personel_id > 0) {
                $oldData = $Personel->find($personel_id);
            }

            $Personel->getDb()->beginTransaction();
            $personelTransactionStarted = true;

            $res = $Personel->saveWithAttr($data);
            $currentPid = ($personel_id > 0) ? $personel_id : Security::decrypt($res);

            $kaydedilenAiEvrakSayisi = 0;
            if ($aiEvraklar !== []) {
                $evrakDizini = dirname(__DIR__, 2) . '/uploads/personel_evraklar/' . $currentPid . '/';
                if (!is_dir($evrakDizini) && !mkdir($evrakDizini, 0733, true) && !is_dir($evrakDizini)) {
                    throw new Exception('Personel kaydedildi ancak evrak klasörü oluşturulamadı.');
                }
                $EvrakModel = new PersonelEvrakModel();
                foreach ($aiEvraklar as $evrak) {
                    $dosyaAdi = bin2hex(random_bytes(16)) . '.enc';
                    $hedefYol = $evrakDizini . $dosyaAdi;
                    $hamDosya = file_get_contents($evrak['tmp_name']);
                    @unlink($evrak['tmp_name']);
                    if ($hamDosya === false || file_put_contents($hedefYol, Security::encryptFile($hamDosya), LOCK_EX) === false) {
                        throw new Exception('İşe giriş evraklarından biri arşivlenemedi. Personel kaydı geri alındı.');
                    }
                    $aiTasinanDosyalar[] = $hedefYol;
                    try {
                        $EvrakModel->saveWithAttr([
                            'id' => 0,
                            'personel_id' => $currentPid,
                            'evrak_adi' => $evrak['evrak_adi'],
                            'evrak_turu' => $evrak['evrak_turu'],
                            'dosya_adi' => $dosyaAdi,
                            'orijinal_dosya_adi' => $evrak['orijinal_dosya_adi'],
                            'dosya_boyutu' => $evrak['dosya_boyutu'],
                            'dosya_tipi' => $evrak['dosya_tipi'],
                            'aciklama' => 'Yerel OCR ile belge okuma sırasında işe giriş evraklarına eklendi.',
                            'yukleyen_id' => $userId,
                            'aktif' => 1,
                        ]);
                        $kaydedilenAiEvrakSayisi++;
                    } catch (Throwable $e) {
                        @unlink($hedefYol);
                        throw $e;
                    }
                }
            }

            $warningMessage = "";

            // İşten çıkış tarihi varsa aktif ekip atamalarını ve görev geçmişini kapat
            if (!empty($data['isten_cikis_tarihi']) && $data['isten_cikis_tarihi'] != '0000-00-00') {
                $Personel->closeActiveEkipAssignments($currentPid, $data['isten_cikis_tarihi']);
                $Personel->closeActiveGorevGecmisi($currentPid, $data['isten_cikis_tarihi']);

                // Personeli işten çıkış yaparken eğer users tablosundaki adı soyadı ile eşleşen personeli otomatik olarak pasif yap
                $UserModel = new \App\Model\UserModel();
                $personelInfo = $Personel->find($currentPid);
                if ($personelInfo && !empty($personelInfo->adi_soyadi)) {
                    $matchingUsers = $UserModel->where('adi_soyadi', $personelInfo->adi_soyadi);
                    foreach ($matchingUsers as $mUser) {
                        $UserModel->saveWithAttr([
                            'id' => $mUser->id,
                            'durum' => 'Pasif'
                        ]);
                    }
                }
                
                // Araç zimmet kontrolü (Kendi aracı / Personel aracı durumu)
                $AracZimmetModel = new \App\Model\AracZimmetModel();
                $AracModel = new \App\Model\AracModel();
                $aktifZimmetler = $AracZimmetModel->getByPersonel($currentPid);
                
                foreach ($aktifZimmetler as $zimmet) {
                    $aracKullanim = mb_strtolower($data['arac_kullanim'] ?? '', 'UTF-8');
                    $aracDetay = $AracModel->find($zimmet->arac_id);
                    $mulkiyet = mb_strtolower($aracDetay->mulkiyet ?? '', 'UTF-8');
                    
                    if (strpos($aracKullanim, 'kendi') !== false || strpos($mulkiyet, 'kendi') !== false || strpos($mulkiyet, 'personel') !== false) {
                        // Zimmeti İade Al
                        $AracZimmetModel->iadeEt($zimmet->id, $aracDetay->guncel_km, 'Personel işten ayrılış - Otomatik iade');
                        // Aracı Pasife Çek
                        $AracModel->saveWithAttr(['id' => $zimmet->arac_id, 'aktif_mi' => 0]);
                        
                        $warningMessage .= "<div class='alert alert-warning mt-3 mb-0' style='font-size: 13px;'>";
                        $warningMessage .= "<strong><i class='bx bx-info-circle me-1'></i> Araç Bilgisi:</strong><br>";
                        $warningMessage .= "Personelin üzerindeki kendi aracı (<b>{$aracDetay->plaka}</b>) zimmetten düşüldü ve araç pasife alındı.";
                        $warningMessage .= "</div>";
                    }
                }
            }

            if (empty($data['isten_cikis_tarihi']) || $data['isten_cikis_tarihi'] == '0000-00-00') {
                $bugun = date('Y-m-d');
                $aktifGorev = $Personel->getAktifGorevGecmisi($currentPid);

                // Eğer aktif görev bulunamadıysa VEYA aktif görev bugün/geçmişte bitmişse (Devam eden açık bir kaydı yoksa)
                if (!$aktifGorev || (!empty($aktifGorev->bitis_tarihi) && $aktifGorev->bitis_tarihi <= $bugun)) {
                    $warningMessage .= "<div class='alert alert-danger mt-3 mb-0' style='font-size: 13px;'>";
                    $warningMessage .= "<strong><i class='bx bx-error me-1'></i> Görev Bilgisi:</strong><br>";
                    $warningMessage .= "Personelin Aktif Görev (Maaş Tipi) kaydı bulunmamaktadır. Lütfen ekleyiniz!";
                    $warningMessage .= "</div>";
                }
            }

            if ($personel_id > 0) {
                // Güncelleme Logu
                $changes = [];
                if ($oldData) {
                    foreach ($data as $key => $value) {
                        // Bazı alanları loglamaya gerek yok veya özel karşılaştırma lazım
                        if (in_array($key, ['id', 'personel_id', 'action', 'firma_id', 'guncelleme_tarihi', 'sifre', 'kaski_sifre'], true))
                            continue;

                        $oldValue = $oldData->$key ?? null;
                        $newValue = $value;

                        // Normalizasyon
                        $normOld = $oldValue;
                        $normNew = $newValue;

                        // Tarih normalizasyonu (tireleri kaldır ve 0000-00-00 kontrolü yap)
                        if (strpos($key, 'tarih') !== false) {
                            $normOld = str_replace('-', '', strval($oldValue));
                            $normNew = str_replace('-', '', strval($newValue));
                            if ($normOld === '00000000' || empty($normOld))
                                $normOld = '';
                            if ($normNew === '00000000' || empty($normNew))
                                $normNew = '';
                        }

                        // Sayısal normalizasyon (float karşılaştırması)
                        if (is_numeric($normOld) && is_numeric($normNew)) {
                            if (abs(floatval($normOld) - floatval($normNew)) < 0.00001) {
                                $normOld = $normNew; // Eşit kabul et
                            }
                        }

                        if (strval($normOld) !== strval($normNew)) {
                            $displayOld = ($oldValue === null || $oldValue === '' || $oldValue === '0000-00-00') ? 'Boş' : $oldValue;
                            $displayNew = ($newValue === null || $newValue === '' || $newValue === '0000-00-00') ? 'Boş' : $newValue;

                            if (strpos($key, 'tarih') !== false) {
                                $displayOld = ($normOld !== '') ? Date::dmY($oldValue) : 'Boş';
                                $displayNew = ($normNew !== '') ? Date::dmY($newValue) : 'Boş';
                            } elseif (in_array($key, ['iban_numarasi', 'ek_odeme_iban_numarasi', 'tc_kimlik_no'], true)) {
                                // Hassas değerleri logda açık biçimde saklama; yalnızca değiştiğini belirt.
                                $displayOld = $displayOld === 'Boş' ? 'Boş' : 'Kayıtlı değer';
                                $displayNew = $displayNew === 'Boş' ? 'Boş' : 'Yeni değer';
                            } elseif (is_numeric($normOld) && is_numeric($normNew)) {
                                // Tutar veya ücret ise formatla, değilse (id vb) olduğu gibi bırak
                                if (strpos($key, 'tutar') !== false || strpos($key, 'ucret') !== false || strpos($key, 'maas') !== false || strpos($key, 'matrah') !== false) {
                                    $displayOld = number_format(floatval($oldValue), 2, ',', '.') . ' ₺';
                                    $displayNew = number_format(floatval($newValue), 2, ',', '.') . ' ₺';
                                }
                            }

                            $changes[] = "$key: $displayOld -> $displayNew";
                        }
                    }
                }
                $changesStr = !empty($changes) ? implode(', ', $changes) : 'Değişiklik yok';
                $adiSoyadi = $data['adi_soyadi'] ?? ($oldData->adi_soyadi ?? '');
                $SystemLog->logAction($userId, 'Personel Güncelleme', "$adiSoyadi (ID: $personel_id) isimli personelin verileri güncellendi (Güncellenen veriler: { $changesStr })", SystemLogModel::LEVEL_IMPORTANT);

                $message = "Personel başarıyla güncellendi.";
            } else {
                // Yeni Kayıt Logu
                $adiSoyadi = $data['adi_soyadi'] ?? '';
                $SystemLog->logAction($userId, 'Personel Kayıt', "Yeni personel eklendi: $adiSoyadi", SystemLogModel::LEVEL_IMPORTANT);

                $message = "Personel başarıyla kaydedildi.";
            }

            if (!empty($warningMessage)) {
                $message .= $warningMessage;
            }

            if ($kaydedilenAiEvrakSayisi > 0) {
                $message .= " {$kaydedilenAiEvrakSayisi} işe giriş evrakı personelin Evraklar bölümüne kaydedildi.";
            }

            $Personel->getDb()->commit();
            $personelTransactionStarted = false;

            echo json_encode([
                'status' => 'success',
                'message' => $message,
                'id' => Security::encrypt($currentPid),
                'is_update' => ($personel_id > 0),
                'karsilama_yetki' => ($personel_id <= 0) && Gate::allows('personel_karsilama_mesaji')
            ]);

        } catch (Throwable $e) {
            if ($personelTransactionStarted && $Personel->getDb()->inTransaction()) {
                $Personel->getDb()->rollBack();
            }
            foreach ($aiTasinanDosyalar as $tasinanDosya) {
                if (is_file($tasinanDosya)) {
                    @unlink($tasinanDosya);
                }
            }
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif (in_array($action, ['karsilama-mesaji-hazirla', 'karsilama-mesaji-durum', 'karsilama-sablon-getir', 'karsilama-sablon-kaydet'], true)) {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $Karsilama = new PersonelKarsilamaModel();
            $izinGerekli = in_array($action, ['karsilama-sablon-getir', 'karsilama-sablon-kaydet'], true) ? 'personel_karsilama_sablon' : 'personel_karsilama_mesaji';
            if (!Gate::allows($izinGerekli)) {
                echo json_encode(['status' => 'error', 'message' => 'Bu işlem için yetkiniz bulunmamaktadır.']);
                exit;
            }

            if ($action === 'karsilama-sablon-getir') {
                echo json_encode(['status' => 'success', 'data' => (($_POST['varsayilan'] ?? '') === '1') ? PersonelKarsilamaModel::varsayilanSablon() : $Karsilama->getSablon((int) $firma_id)]);
                exit;
            }

            if ($action === 'karsilama-sablon-kaydet') {
                $sablon = [];
                foreach (['mesaj_metni' => 2000, 'sayfa_baslik' => 255, 'evraklar' => 4000, 'banka_adimi' => 1000, 'kase_bilgisi' => 1000] as $alan => $limit) {
                    $sablon[$alan] = trim(mb_substr(str_replace("\r", '', (string) ($_POST[$alan] ?? '')), 0, $limit, 'UTF-8'));
                }
                if ($sablon['mesaj_metni'] === '' || $sablon['sayfa_baslik'] === '' || $sablon['evraklar'] === '') {
                    echo json_encode(['status' => 'error', 'message' => 'Mesaj metni, sayfa başlığı ve evrak listesi boş bırakılamaz.']);
                    exit;
                }
                $Karsilama->saveSablon((int) $firma_id, $sablon, (int) $userId);
                $SystemLog->logAction($userId, 'Karşılama Şablonu', 'Personel karşılama mesajı şablonu güncellendi.', SystemLogModel::LEVEL_IMPORTANT);
                echo json_encode(['status' => 'success', 'message' => 'Şablon kaydedildi.']);
                exit;
            }

            if ($action === 'karsilama-mesaji-hazirla') {
                $basvuruId = 0;
                $basvuruKaydi = null;
                if (($_POST['basvuru_id'] ?? '') !== '') {
                    if (!Gate::allows('ik_basvuru_listesi')) {
                        echo json_encode(['status' => 'error', 'message' => 'Bu işlem için yetkiniz bulunmamaktadır.']);
                        exit;
                    }
                    $basvuruId = (int) Security::decrypt((string) $_POST['basvuru_id']);
                    $basvuruKaydi = $basvuruId > 0 ? (new \App\Model\IkBasvuruModel())->bul($basvuruId, (int) $firma_id) : null;
                    if (!$basvuruKaydi) {
                        echo json_encode(['status' => 'error', 'message' => 'Başvuru bulunamadı.']);
                        exit;
                    }
                }

                if ($basvuruKaydi && empty($basvuruKaydi->personel_id)) {
                    $pid = 0;
                    $personelKaydi = (object) ['adi_soyadi' => $basvuruKaydi->ad_soyad, 'cep_telefonu' => $basvuruKaydi->telefon, 'firma_id' => (int) $firma_id];
                } else {
                    $pid = $basvuruKaydi ? (int) $basvuruKaydi->personel_id : (int) Security::decrypt((string) ($_POST['personel_id'] ?? ''));
                    $personelKaydi = $pid > 0 ? $Personel->find($pid) : null;
                    if (!$personelKaydi || (int) $personelKaydi->firma_id !== (int) $firma_id) {
                        echo json_encode(['status' => 'error', 'message' => 'Personel bulunamadı.']);
                        exit;
                    }
                }

                $hazir = $Karsilama->hazirla((int) $firma_id, $pid, (int) $userId, $pid === 0 ? $basvuruId : null);
                $httpsAktif = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
                $appBase = trim((string) ($_ENV['APP_BASE'] ?? ''), " \t\n\r\0\x0B\"'");
                if ($appBase !== '') {
                    $kok = 'https://' . $appBase;
                } else {
                    $host = preg_replace('/[^A-Za-z0-9.:-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
                    $altDizin = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '', 3)), '/');
                    $kok = ($httpsAktif ? 'https://' : 'http://') . $host . $altDizin;
                }
                $link = rtrim($kok, '/') . '/karsilama.php?t=' . $hazir['token'];

                $sablon = $Karsilama->getSablon((int) $firma_id);
                $adSoyad = (string) $personelKaydi->adi_soyadi;
                $mesaj = PersonelKarsilamaModel::mesajOlustur($sablon['mesaj_metni'], $adSoyad, $Karsilama->firmaAdi((int) $firma_id), $link);

                echo json_encode(['status' => 'success', 'data' => [
                    'kayit_id' => Security::encrypt((int) $hazir['kayit']->id),
                    'adi_soyadi' => $adSoyad,
                    'telefon' => (string) ($personelKaydi->cep_telefonu ?? ''),
                    'mesaj' => $mesaj,
                    'link' => $link,
                    'durum' => $hazir['kayit']->durum,
                    'gonderim_tarihi' => $hazir['kayit']->gonderim_tarihi,
                    'sablon_yetki' => Gate::allows('personel_karsilama_sablon'),
                ]]);
                exit;
            }

            $kayitId = (int) Security::decrypt((string) ($_POST['kayit_id'] ?? ''));
            $durum = (string) ($_POST['durum'] ?? '');
            $telefon = PersonelKarsilamaModel::telefonNormalize((string) ($_POST['telefon'] ?? ''));
            $kayit = $kayitId > 0 ? $Karsilama->findForFirma($kayitId, (int) $firma_id) : null;
            if (!$kayit || !$Karsilama->durumGuncelle($kayitId, (int) $firma_id, $durum, $telefon)) {
                echo json_encode(['status' => 'error', 'message' => 'Kayıt güncellenemedi.']);
                exit;
            }
            $Karsilama->basvuruOlay(
                $kayit,
                (int) $userId,
                $durum === 'gonderildi' ? 'Evrak formu gönderildi' : 'Evrak formu sonraya bırakıldı',
                $durum === 'gonderildi' ? 'WhatsApp ile' . ($telefon !== '' ? ' (+' . $telefon . ')' : '') . ' gönderildi.' : 'Gönderim ertelendi.'
            );
            $hedef = (int) $kayit->personel_id > 0 ? $Personel->find((int) $kayit->personel_id) : null;
            $SystemLog->logAction($userId, 'Karşılama Mesajı', ($durum === 'gonderildi' ? 'Karşılama mesajı WhatsApp ile gönderildi: ' : 'Karşılama mesajı sonraya bırakıldı: ') . ($hedef->adi_soyadi ?? 'Aday') . ' (' . ((int) $kayit->personel_id > 0 ? 'ID: ' . (int) $kayit->personel_id : 'Başvuru ID: ' . (int) $kayit->basvuru_id) . ')', SystemLogModel::LEVEL_IMPORTANT);
            echo json_encode(['status' => 'success']);
        } catch (Throwable $e) {
            error_log('personel/api karsilama hatası: ' . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => 'İşlem sırasında bir hata oluştu.']);
        }
    } elseif ($action == 'personel-sil') {
        try {
            if (!Gate::allows('personel_duzenle')) {
                throw new Exception('Bu işlemi gerçekleştirmek için yetkiniz bulunmamaktadır.');
            }

            $id = Security::decrypt($_POST['id']);
            if (!$id) {
                throw new Exception('Geçersiz personel kaydı.');
            }

            $stmt = $Personel->getDb()->prepare(
                'SELECT adi_soyadi FROM personel WHERE id = ? AND firma_id = ? AND silinme_tarihi IS NULL'
            );
            $stmt->execute([$id, $firma_id]);
            $personel = $stmt->fetch(PDO::FETCH_OBJ);
            if (!$personel) {
                throw new Exception('Personel bulunamadı veya bu kayıt üzerinde işlem yetkiniz yok.');
            }

            $adiSoyadi = $personel->adi_soyadi ?? 'Bilinmeyen';
            if (!$Personel->softDeleteForCompany((int) $id, (int) $firma_id)) {
                throw new Exception('Personel silinemedi. Kayıt daha önce silinmiş olabilir.');
            }

            $SystemLog->logAction($userId, 'Personel Silme', "$adiSoyadi (ID: $id) isimli personel silindi.", SystemLogModel::LEVEL_IMPORTANT);
            echo json_encode(['status' => 'success', 'message' => 'Personel başarıyla silindi.']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'bordro-detay') {
        header('Content-Type: application/json; charset=utf-8');
        try {
            if (!Gate::allows('personel_detay') && !Gate::allows('personel_duzenle')) {
                throw new Exception('Bu işlem için yetkiniz bulunmamaktadır.');
            }
            $bordroId = (int) Security::decrypt((string) ($_POST['bordro_id'] ?? ''));
            $personelId = (int) ($_POST['personel_id'] ?? 0);
            $BordroPersonel = new \App\Model\BordroPersonelModel();
            $BordroDonem = new \App\Model\BordroDonemModel();
            $BordroParametre = new \App\Model\BordroParametreModel();
            $kayit = $bordroId > 0 ? $BordroPersonel->find($bordroId) : null;
            if (!$kayit || $personelId <= 0 || (int) $kayit->personel_id !== $personelId) {
                throw new Exception('Geçersiz kayıt.');
            }
            if (empty($BordroPersonel->getPersonellerByDonem($kayit->donem_id, [$kayit->id]))) {
                throw new Exception('Kayıt bulunamadı.');
            }
            $_POST['id'] = $bordroId;
            require dirname(__DIR__) . '/bordro/partials/detay-api.php';
            $SystemLog->logAction($userId, 'Bordro Detay Görüntüleme', "Personel detayından bordro detayı görüntülendi (Personel ID: $personelId, Bordro ID: $bordroId).", SystemLogModel::LEVEL_INFO);
        } catch (Throwable $e) {
            error_log('Personel bordro detayı: ' . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => 'Bordro detayı getirilemedi. Bordro hesaplanmamış olabilir.'], JSON_UNESCAPED_UNICODE);
        }
    } elseif ($action == 'manual-gelir-ekle') {
        try {
            $data = $_POST;
            $PersonelEkOdemelerModel = new \App\Model\PersonelEkOdemelerModel();

            $saveData = [
                'personel_id' => $data['personel_id'],
                'donem_id' => $data['donem_id'],
                'tur' => $data['tur'] ?? 'diger',
                'aciklama' => $data['aciklama'],
                'tutar' => Helper::formattedMoneyToNumber($data['tutar']),
                'durum' => $data['durum'] ?? 'onaylandi',
                'tekrar_tipi' => 'tek_sefer',
                'aktif' => 1,
                'created_at' => date('Y-m-d H:i:s')
            ];

            $PersonelEkOdemelerModel->saveWithAttr($saveData);

            $personel = $Personel->find($data['personel_id']);
            $adiSoyadi = $personel->adi_soyadi ?? 'Bilinmeyen';
            $tutar = number_format($saveData['tutar'], 2, ',', '.') . ' ₺';
            $SystemLog->logAction($userId, 'Ek Ödeme Ekleme', "$adiSoyadi isimli personele $tutar tutarında ek ödeme eklendi ({$saveData['aciklama']})", SystemLogModel::LEVEL_IMPORTANT);

            echo json_encode(['status' => 'success', 'message' => 'Gelir başarıyla eklendi.']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'manual-kesinti-ekle') {
        try {
            $data = $_POST;
            $PersonelKesintileriModel = new \App\Model\PersonelKesintileriModel();

            $saveData = [
                'personel_id' => $data['personel_id'],
                'donem_id' => $data['donem_id'],
                'tur' => $data['tur'] ?? 'diger',
                'aciklama' => $data['aciklama'],
                'tutar' => Helper::formattedMoneyToNumber($data['tutar']),
                'durum' => $data['durum'] ?? 'onaylandi',
                'tekrar_tipi' => 'tek_sefer',
                'aktif' => 1,
                'olusturma_tarihi' => date('Y-m-d H:i:s')
            ];

            $PersonelKesintileriModel->saveWithAttr($saveData);

            $personel = $Personel->find($data['personel_id']);
            $adiSoyadi = $personel->adi_soyadi ?? 'Bilinmeyen';
            $tutar = number_format($saveData['tutar'], 2, ',', '.') . ' ₺';
            $SystemLog->logAction($userId, 'Kesinti Ekleme', "$adiSoyadi isimli personelden $tutar tutarında kesinti tanımlandı ({$saveData['aciklama']})", SystemLogModel::LEVEL_IMPORTANT);

            echo json_encode(['status' => 'success', 'message' => 'Kesinti başarıyla eklendi.']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'kesinti-onayla') {
        // Kesinti onaylama
        try {
            $kesinti_id = intval($_POST['kesinti_id'] ?? 0);

            // Debug log
            error_log("Kesinti Onayla - Gelen ID: " . ($_POST['kesinti_id'] ?? 'BOŞ') . " - intval: " . $kesinti_id);

            if (!$kesinti_id) {
                throw new Exception("Kesinti ID gerekli.");
            }

            $PersonelKesintileriModel = new \App\Model\PersonelKesintileriModel();
            $result = $PersonelKesintileriModel->updateKesinti($kesinti_id, [
                'durum' => 'onaylandi',
                'onaylayan_id' => $_SESSION['user_id'] ?? null,
                'onay_tarihi' => date('Y-m-d H:i:s')
            ]);

            error_log("Kesinti Onayla - Update sonucu: " . ($result ? 'true' : 'false'));

            echo json_encode(['status' => 'success', 'message' => 'Kesinti onaylandı.']);
        } catch (Exception $e) {
            error_log("Kesinti Onayla - Hata: " . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'kesinti-reddet') {
        // Kesinti reddetme
        try {
            $kesinti_id = intval($_POST['kesinti_id'] ?? 0);
            if (!$kesinti_id) {
                throw new Exception("Kesinti ID gerekli.");
            }

            $PersonelKesintileriModel = new \App\Model\PersonelKesintileriModel();
            $PersonelKesintileriModel->updateKesinti($kesinti_id, [
                'durum' => 'reddedildi',
                'onaylayan_id' => $_SESSION['user_id'] ?? null,
                'onay_tarihi' => date('Y-m-d H:i:s')
            ]);

            echo json_encode(['status' => 'success', 'message' => 'Kesinti reddedildi.']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'kesinti-sil') {
        // Kesinti silme
        try {
            $kesinti_id = intval($_POST['kesinti_id'] ?? 0);
            if (!$kesinti_id) {
                throw new Exception("Kesinti ID gerekli.");
            }

            $PersonelKesintileriModel = new \App\Model\PersonelKesintileriModel();
            $PersonelKesintileriModel->updateKesinti($kesinti_id, [
                'silinme_tarihi' => date('Y-m-d H:i:s')
            ]);

            echo json_encode(['status' => 'success', 'message' => 'Kesinti silindi.']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'kesinti-sonlandir') {
        // Sürekli kesinti sonlandırma
        try {
            $kesinti_id = intval($_POST['kesinti_id'] ?? 0);
            if (!$kesinti_id) {
                throw new Exception("Kesinti ID gerekli.");
            }

            $PersonelKesintileriModel = new \App\Model\PersonelKesintileriModel();
            $PersonelKesintileriModel->sonlandirSurekliKesinti($kesinti_id);

            echo json_encode(['status' => 'success', 'message' => 'Kesinti sonlandırıldı.']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'get-details') {
        try {
            $id = Security::decrypt($_POST['id']) ?? 0;
            $personel = $Personel->find($id);

            if ($personel) {
                // Resim yolu kontrolü (Sadece yönetici resmi, yoksa dummy)
                $rootPath = dirname(__DIR__, 2) . '/';
                $finalResim = 'assets/images/users/user-dummy-img.jpg';
                
                if (!empty($personel->resim_yolu) && file_exists($rootPath . $personel->resim_yolu)) {
                    $finalResim = $personel->resim_yolu;
                }
                
                $personel->resim_yolu = $finalResim;
                echo json_encode(['status' => 'success', 'data' => $personel]);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Personel bulunamadı.']);
            }
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'excel-upload') {
        try {
            if (!Gate::allows('personel_duzenle')) {
                throw new Exception('Bu işlem için personel düzenleme yetkiniz bulunmamaktadır.');
            }
            // Composer Autoloader'ı dahil et
            $vendorAutoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
            if (file_exists($vendorAutoload)) {
                require_once $vendorAutoload;
            } else {
                throw new Exception("Excel kütüphanesi (vendor/autoload.php) bulunamadı.");
            }

            if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] != 0) {
                throw new Exception("Dosya yüklenemedi veya dosya seçilmedi.");
            }

            $inputFileName = $_FILES['excel_file']['tmp_name'];

            // PhpSpreadsheet kontrolü
            if (!class_exists('\PhpOffice\PhpSpreadsheet\IOFactory')) {
                throw new Exception("PhpSpreadsheet kütüphanesi yüklü değil.");
            }

            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($inputFileName);
            $sheet = $spreadsheet->getActiveSheet();
            // Formatlamayı kapatarak ham verileri al (Tarihler sayısal gelir)
            $rows = $sheet->toArray(null, true, false);

            if (count($rows) < 2) {
                throw new Exception("Excel dosyası boş veya sadece başlık satırı içeriyor.");
            }

            // Başlıkları al (1. satır) ve temizle
            $headers = array_map(function ($h) {
                // Türkçe karakter düzeltmesi ve küçük harfe çevirme
                $h = str_replace(['İ', 'I', 'Ğ', 'Ü', 'Ş', 'Ö', 'Ç'], ['i', 'ı', 'ğ', 'ü', 'ş', 'ö', 'ç'], $h ?? '');
                return mb_strtolower(trim($h), 'UTF-8');
            }, $rows[0]);

            // Sütun eşleştirme haritası
            $columnMap = [
                'firma_id' => ['firma', 'firma adı', 'firma adi'],
                'tc_kimlik_no' => ['tc', 'tc kimlik', 'tc kimlik no', 'tckn', 'tc no', 'kimlik no', 'tc kimlik numarası'],
                'adi_soyadi' => ['ad soyad', 'adi soyadi', 'ad', 'isim', 'personel adı', 'ad ve soyad', 'adı soyadı'],
                'anne_adi' => ['anne adı', 'anne adi'],
                'baba_adi' => ['baba adı', 'baba adi'],
                'dogum_tarihi' => ['doğum tarihi', 'dogum tarihi', 'dt', 'doğum tarihi (gg.aa.yyyy)'],
                'dogum_yeri_il' => ['doğum yeri il', 'dogum yeri il', 'doğum yeri (il)', 'dogum yeri (il)'],
                'dogum_yeri_ilce' => ['doğum yeri ilçe', 'dogum yeri ilce', 'doğum yeri (ilçe)', 'dogum yeri (ilce)'],
                'adres' => ['adres'],
                'cinsiyet' => ['cinsiyet'],
                'medeni_durum' => ['medeni durum'],
                'esi_calisiyor_mu' => ['eşi çalışıyor mu', 'esi calisiyor mu', 'eşi çalışıyor mu?', 'esi calisiyor mu?'],
                'seyahat_engeli' => ['seyahat engeli'],
                'ehliyet_sinifi' => ['ehliyet sınıfı', 'ehliyet sinifi'],
                'kan_grubu' => ['kan grubu'],
                'cep_telefonu' => ['telefon', 'cep telefonu', 'gsm', 'mobil', 'cep'],
                'sifre' => ['program şifresi', 'program sifresi', 'program şifre', 'program sifre', 'şifre', 'sifre', 'password'],
                'kaski_kullanici_adi' => ['kaski kullanıcı adı', 'kaski kullanici adi', 'kaski kullanıcı', 'kaski kullanici', 'kaski k.adı'],
                'kaski_sifre' => ['kaski şifre', 'kaski sifre', 'kaski şifresi', 'kaski sifresi', 'kaski password'],
                'cep_telefonu_2' => ['2. cep telefonu', 'telefon 2'],
                'email_adresi' => ['email', 'e-posta', 'mail', 'eposta', 'e-posta adresi'],
                'ayakkabi_numarasi' => ['ayakkabı no', 'ayakkabi no'],
                'ust_beden_no' => ['üst beden no', 'ust beden no'],
                'alt_beden_no' => ['alt beden no'],
                'referans_adi_soyadi' => ['referans adı soyadı', 'referans adi soyadi'],
                'referans_telefonu' => ['referans telefonu'],
                'referans_firma' => ['referans firma'],
                'acil_kisi_adi_soyadi' => ['acil durum kişisi', 'acil kisi adi soyadi'],
                'acil_kisi_yakinlik' => ['acil durum yakınlık', 'acil kisi yakinlik'],
                'acil_kisi_telefonu' => ['acil durum telefonu', 'acil kisi telefonu'],
                'aktif_mi' => ['aktif mi', 'durum', 'aktif mi?'],
                'ise_giris_tarihi' => ['işe giriş tarihi', 'ise giris tarihi'],
                'isten_cikis_tarihi' => ['işten çıkış tarihi', 'isten cikis tarihi'],
                'sgk_no' => ['sgk no'],
                'sgk_yapilan_firma' => ['sgk yapılan firma', 'sgk yapilan firma'],
                'disardan_sigortali' => ['dışarıdan sigortalı mı?', 'disardan sigortali mi?', 'dışarıdan sigortalı', 'disardan sigortali'],
                'personel_sinifi' => ['personel sınıfı', 'personel sinifi'],
                'saha_takibi' => ['saha takibi'],
                'departman' => ['departman', 'birim', 'bölüm'],
                'gorev' => ['görev', 'unvan', 'pozisyon'],
                'ekip_bolge' => ['ekip bölge', 'ekip bolge', 'bölge', 'bolge', 'bölge adı', 'bolge adi'],
                'ekip_no' => ['takım', 'takim', 'ekip no', 'ekip_no', 'ekip kodu', 'ekip kod'],
                'ekip_sefi_mi' => ['ekip şefi mi?', 'ekip sefi mi?', 'ekip şefi', 'ekip sefi'],
                'banka' => ['banka', 'banka adı', 'banka adi'],
                'iban_numarasi' => ['iban numarası', 'iban no', 'iban', 'iban numarasi', 'ıban numarası', 'ıban no', 'ıban', 'ıban numarasi'],
                'maas_durumu' => ['maaş durumu', 'maas durumu', 'maaş tipi', 'maas tipi'],
                'maas_tutari' => ['maaş tutarı', 'maas tutari', 'maaş'],
                'sodexo' => ['sodexo ödemesi tutarı', 'sodexo odemesi tutari', 'sodexo'],
                'sodexo_kart_no' => ['sodexo kart no', 'sodexo kart numarası', 'sodexo kart', 'kart no', 'kart numarası'],
                'gunluk_ucret' => ['günlük ücret', 'gunluk ucret'],
                'bes_kesintisi_varmi' => ['bes kesintisi var mı?', 'bes kesintisi var mi?', 'bes kesintisi', 'bes'],
                'arac_kullanim' => ['araç kullanım', 'arac kullanim', 'araç', 'arac']
            ];

            $colIndices = [];
            foreach ($columnMap as $dbCol => $possibleNames) {
                foreach ($possibleNames as $name) {
                    $index = array_search($name, $headers);
                    if ($index !== false) {
                        $colIndices[$dbCol] = $index;
                        break;
                    }
                }
            }

            if (!isset($colIndices['tc_kimlik_no'])) {
                throw new Exception("Zorunlu olan 'TC Kimlik No' sütunu Excel dosyasında bulunamadı. Lütfen sütun başlıklarını kontrol edin.");
            }

            // Firma ID'si için lookup hazırlığı (Firma Adı -> ID)
            $FirmaModel = new \App\Model\FirmaModel();
            $firmalar = $FirmaModel->option(); // id, firma_adi
            $firmaMap = [];
            $aktifFirmaSgkAdi = '';
            foreach ($firmalar as $f) {
                if ((int) $f->id !== (int) $firma_id) {
                    continue;
                }
                // Türkçe karakter uyumlu küçük harfe çevirme
                $key = $f->firma_adi;
                $key = str_replace(['İ', 'I', 'Ğ', 'Ü', 'Ş', 'Ö', 'Ç'], ['i', 'ı', 'ğ', 'ü', 'ş', 'ö', 'ç'], $key);
                $key = mb_strtolower($key, 'UTF-8');
                $firmaMap[trim($key)] = $f->id;
                $aktifFirmaSgkAdi = (string) $f->firma_adi;
            }

            // Varsayılan Firma (Session'dan)
            $defaultFirmaId = $_SESSION['firma_id'] ?? $_SESSION['firma_id'] ?? null;

            $addedCount = 0;
            $updatedCount = 0;
            $skippedCount = 0;
            $errorDetails = [];

            $pdo = $Personel->getDb();
            $pdo->beginTransaction();

            // Verileri işle (2. satırdan başla)
            for ($i = 1; $i < count($rows); $i++) {
                $row = $rows[$i];
                $rowNum = $i + 1;

                // Boş satır kontrolü (TC yoksa atla)
                $tcIndex = $colIndices['tc_kimlik_no'];
                $tcNo = isset($row[$tcIndex]) ? trim($row[$tcIndex]) : '';

                // İsim bilgisini al (Hata raporunda kullanmak için)
                $nameIndex = $colIndices['adi_soyadi'] ?? -1;
                $name = ($nameIndex >= 0 && isset($row[$nameIndex])) ? trim($row[$nameIndex]) : 'Bilinmeyen İsim';

                if (empty($tcNo))
                    continue;

                // TC Kimlik kontrolü (Veritabanında var mı?)
                $existing = $Personel->findByTc($tcNo);
                $isUpdate = false;
                $existingId = null;

                // Eğer kayıt varsa güncelleme moduna geç
                if (!empty($existing) && count($existing) > 0) {
                    $isUpdate = true;
                    $existingId = $existing[0]->id;
                }

                // Yeni kayıt verilerini hazırla
                $newData = [];
                $newData['tc_kimlik_no'] = $tcNo;
                $invalidFirma = false;

                if ($isUpdate) {
                    $newData['id'] = $existingId;
                }

                foreach ($colIndices as $dbCol => $index) {
                    if ($dbCol == 'tc_kimlik_no')
                        continue;

                    $val = isset($row[$index]) ? trim($row[$index]) : null;

                    // Boş gelen veriyi veritabanına gönderme (mevcut veriyi temizlememesi için)
                    if ($val === '' || $val === null) {
                        continue;
                    }

                    // Tarih düzeltme
                    if (in_array($dbCol, ['dogum_tarihi', 'ise_giris_tarihi', 'isten_cikis_tarihi']) && !empty($val)) {
                        $val = Date::convertExcelDate($val);
                    }

                    // Firma ID Dönüşümü
                    if ($dbCol == 'firma_id') {
                        if (!empty($val)) {
                            $searchVal = str_replace(['İ', 'I', 'Ğ', 'Ü', 'Ş', 'Ö', 'Ç'], ['i', 'ı', 'ğ', 'ü', 'ş', 'ö', 'ç'], $val);
                            $searchVal = mb_strtolower($searchVal, 'UTF-8');
                            $searchVal = trim($searchVal);

                            if (isset($firmaMap[$searchVal])) {
                                $val = $firmaMap[$searchVal];
                            } else {
                                $invalidFirma = true;
                                $val = null;
                            }
                        }
                    }

                    /**Şifreyi hash ile kaydet */
                    if ($dbCol == 'sifre') {
                        if (!empty($val)) {
                            $val = password_hash($val, PASSWORD_DEFAULT);
                        }
                    }

                    // Para formatı düzeltme
                    if (in_array($dbCol, ['maas_tutari', 'gunluk_ucret']) && !empty($val)) {
                        $val = Helper::formattedMoneyToNumber($val);
                    }

                    // Evet/Hayır -> 1/0 dönüşümü (tinyint alanlar için)
                    if (in_array($dbCol, ['bes_kesintisi_varmi', 'aktif_mi', 'disardan_sigortali', 'saha_takibi', 'ekip_sefi_mi'])) {
                        if (mb_strtolower($val, 'UTF-8') == 'evet' || $val === '1' || $val === 1) {
                            $val = 1;
                        } elseif (mb_strtolower($val, 'UTF-8') == 'hayır' || mb_strtolower($val, 'UTF-8') == 'hayir' || $val === '0' || $val === 0) {
                            $val = 0;
                        }
                    }

                    $newData[$dbCol] = $val;
                }

                if (isset($newData['arac_kullanim'])) {
                    $newData['arac_kullanim'] = PersonelModel::sanitizeAracKullanim($newData['arac_kullanim']);
                }

                // Firma ID Kontrolü ve Varsayılan Atama (Sadece yeni kayıtlarda boş ise varsayılan ata)
                if (!$isUpdate && empty($newData['firma_id'])) {
                    if ($defaultFirmaId) {
                        $newData['firma_id'] = $defaultFirmaId;
                    }
                }

                // Varsayılan değerler (Sadece yeni kayıtlarda)
                // İşten çıkış tarihi doluysa aktif_mi = 0 (Pasif), değilse 1 (Aktif)
                if (!empty($newData['isten_cikis_tarihi']) && $newData['isten_cikis_tarihi'] != '0000-00-00') {
                    $newData['aktif_mi'] = 0;
                } elseif (!$isUpdate && !isset($newData['aktif_mi'])) {
                    $newData['aktif_mi'] = 1;
                }

                if ($invalidFirma) {
                    $errorDetails[] = "Satır $rowNum ($name): Firma değeri geçersiz. Şablondaki açılır listeden seçim yapın.";
                    continue;
                }

                if (isset($newData['firma_id']) && (int) $newData['firma_id'] !== (int) $firma_id) {
                    $errorDetails[] = "Satır $rowNum ($name): Oturum firmanız dışında bir firma seçilemez.";
                    continue;
                }
                if (!empty($newData['sgk_yapilan_firma'])) {
                    $sgkKey = mb_strtolower(trim((string) $newData['sgk_yapilan_firma']), 'UTF-8');
                    $izinliSgk = array_map(
                        fn($deger) => mb_strtolower(trim($deger), 'UTF-8'),
                        array_filter([$aktifFirmaSgkAdi, 'İŞKUR', 'Dışarıdan Sigortalı'])
                    );
                    if (!in_array($sgkKey, $izinliSgk, true)) {
                        $errorDetails[] = "Satır $rowNum ($name): SGK Yapılan Firma değeri geçersiz. Şablondaki açılır listeden seçim yapın.";
                        continue;
                    }
                }

                // İşe giriş tarihi kontrolü (Güncelleme ise ve mevcut ekip atamaları varsa)
                if ($isUpdate && !empty($newData['ise_giris_tarihi'])) {
                    $earliestCalismaDate = $Personel->getEarliestCalismaGecmisiDate($existingId);
                    $compareDate = !empty($earliestCalismaDate) ? $earliestCalismaDate : $newData['ise_giris_tarihi'];

                    $earliestEkipDate = $Personel->getEarliestEkipAssignmentDate($existingId);
                    if ($earliestEkipDate && $compareDate > Date::Ymd($earliestEkipDate)) {
                        $formattedEarliest = Date::dmY($earliestEkipDate);
                        $errorDetails[] = "Satır $rowNum ($name): İşe giriş tarihi ({$newData['ise_giris_tarihi']}), mevcut ekip atamalarından ({$formattedEarliest}) daha sonra olamaz.";
                        continue;
                    }
                }

                // Ekip kodu işlemleri
                $ekipKodString = $newData['ekip_no'] ?? null;
                if (!empty($ekipKodString)) {
                    // Tanımlamalarda bu ekip kodu var mı?
                    $ekipKodRecord = $Tanimlamalar->getEkipKodId($ekipKodString);

                    if ($ekipKodRecord) {
                        $ekipId = $ekipKodRecord->id;
                    } else {
                        $errorDetails[] = "Satır $rowNum ($name): Takım '$ekipKodString' tanımlı değil. Şablondaki açılır listeden seçim yapın.";
                        continue;
                    }

                    // Personel verisine ID'yi ata
                    $newData['ekip_no'] = $ekipId;

                    // Personel aktif mi? (Takım kontrolü için lazım)
                    $isNowAktif = false;
                    if (isset($newData['aktif_mi'])) {
                        $isNowAktif = ($newData['aktif_mi'] == 1);
                    } elseif ($isUpdate) {
                        $isNowAktif = ($existing[0]->aktif_mi == 1);
                    } else {
                        $isNowAktif = true; // Yeni kayıtta belirtilmemişse varsayılan aktiftir
                    }

                    // Bu ekip ID'sine sahip başka aktif personel var mı?
                    if ($isNowAktif) {
                        // Güncelleme ise mevcut ID'yi hariç tutarak kontrol et
                        $mevcutPersonel = $Personel->getAktifPersonelByEkipNo($ekipId, $existingId);
                        if ($mevcutPersonel) {
                            $skippedCount++;
                            $errorDetails[] = "Satır $rowNum ($name): Bu ekip kodunda ({$ekipKodString}) zaten aktif bir personel bulunmaktadır: {$mevcutPersonel->adi_soyadi}";
                            continue;
                        }
                    }
                }





                try {
                    $calismaData = array_intersect_key($newData, array_flip([
                        'ise_giris_tarihi', 'isten_cikis_tarihi', 'personel_sinifi', 'saha_takibi',
                        'arac_kullanim', 'sgk_yapilan_firma', 'disardan_sigortali'
                    ]));
                    $gorevData = array_intersect_key($newData, array_flip(['departman', 'gorev', 'maas_durumu', 'maas_tutari']));
                    $ekipIdForHistory = isset($newData['ekip_no']) ? (int) $newData['ekip_no'] : null;
                    $ekipSefiMi = (int) ($newData['ekip_sefi_mi'] ?? 0);
                    unset($newData['ekip_sefi_mi']);

                    $PersonelNew = new PersonelModel();
                    $res = $PersonelNew->saveWithAttr($newData);
                    $currentPid = $isUpdate ? $existingId : (int) Security::decrypt($res);
                    $baslangicTarihi = $calismaData['ise_giris_tarihi'] ?? date('Y-m-d');

                    if (!empty($calismaData['ise_giris_tarihi'])) {
                        $PersonelNew->upsertExcelCalismaGecmisi($currentPid, $calismaData);
                    }
                    if ($gorevData !== []) {
                        $gorevData['baslangic_tarihi'] = $baslangicTarihi;
                        $PersonelNew->upsertExcelGorevGecmisi($currentPid, $gorevData);
                    }
                    if ($ekipIdForHistory) {
                        $PersonelNew->upsertExcelEkipAtamasi($currentPid, $ekipIdForHistory, $baslangicTarihi, $ekipSefiMi);
                    }

                    // İşten çıkış tarihi varsa aktif ekip atamalarını kapat
                    if (!empty($newData['isten_cikis_tarihi']) && $newData['isten_cikis_tarihi'] != '0000-00-00') {
                        $PersonelNew->closeActiveEkipAssignments($currentPid, $newData['isten_cikis_tarihi']);
                    }

                    if ($isUpdate) {
                        $updatedCount++;
                    } else {
                        $addedCount++;
                    }
                } catch (Exception $e) {
                    $errorDetails[] = "Satır $rowNum ($name): Kayıt " . ($isUpdate ? "güncellenirken" : "eklenirken") . " hata oluştu.";
                    error_log("Excel import satır $rowNum hatası: " . $e->getMessage());
                }
            }

            if (!empty($errorDetails)) {
                $pdo->rollBack();
                echo json_encode([
                    'status' => 'error',
                    'message' => "İşlem hatalar nedeniyle geri alındı. Hiçbir kayıt kaydedilmedi.",
                    'errors' => $errorDetails
                ]);
            } else {
                $pdo->commit();
                $responseMessage = "İşlem tamamlandı.\nBaşarıyla Eklenen: $addedCount\nBaşarıyla Güncellenen: $updatedCount";
                $SystemLog->logAction($userId, 'Personel Excel Yükleme', "Excel'den {$addedCount} personel eklendi, {$updatedCount} güncellendi.", SystemLogModel::LEVEL_IMPORTANT);
                echo json_encode([
                    'status' => 'success',
                    'message' => $responseMessage,
                    'errors' => []
                ]);
            }

        } catch (Exception $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Excel import hatası: ' . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'update-login-info') {
        try {
            $personel_id = $_POST['personel_id'] ?? 0;
            $sifre = $_POST['sifre'] ?? '';
            $sifre_confirm = $_POST['sifre_confirm'] ?? '';

            if (empty($sifre) || empty($sifre_confirm)) {
                throw new Exception("Şifre alanları boş bırakılamaz.");
            }

            if ($sifre !== $sifre_confirm) {
                throw new Exception("Şifreler eşleşmiyor.");
            }

            if (strlen($sifre) < 6) {
                throw new Exception("Şifre en az 6 karakter olmalıdır.");
            }

            $personel = $Personel->find($personel_id);
            if (!$personel) {
                throw new Exception("Personel bulunamadı.");
            }

            $hashed_password = password_hash($sifre, PASSWORD_DEFAULT);

            // Personel tablosunu güncelle
            $updateData = [
                'id' => $personel->id,
                'sifre' => $hashed_password
            ];

            $Personel->saveWithAttr($updateData);
            $message = "Personel giriş şifresi başarıyla güncellendi.";

            echo json_encode(['status' => 'success', 'message' => $message]);

        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'get-ekip-kodlari-by-bolge') {
        try {
            $bolge = $_POST['bolge'] ?? '';
            $personel_id = $_POST['personel_id'] ?? 0;

            $PersonelModel = new PersonelModel();
            $personel = $personel_id > 0 ? $PersonelModel->find($personel_id) : null;
            $mevcutEkipNo = $personel->ekip_no ?? null;

            $Tanimlamalar = new TanimlamalarModel();
            $ekip_kodlari = $Tanimlamalar->getMusaitEkipKodlariByBolge($bolge, $mevcutEkipNo);

            echo json_encode(['status' => 'success', 'data' => $ekip_kodlari]);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'get-unique-values') {
        try {
            $column = $_POST['column'] ?? '';
            $values = $Personel->getUniqueValues($column, $_POST);
            echo json_encode(['status' => 'success', 'data' => $values]);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'personel-list') {
        try {
            $result = $Personel->getDataTable($_POST);

            // Verileri formatla (ID şifreleme, tarih formatlama vb.)
            $formattedData = [];
            foreach ($result['data'] as $row) {
                $enc_id = Security::encrypt($row->id);

                $dataRow = (array) $row;
                $dataRow['id'] = $enc_id;

                // Format specific fields
                $rootPath = dirname(__DIR__, 2) . '/';
                $listResim = 'assets/images/users/user-dummy-img.jpg';
                if (!empty($row->resim_yolu) && file_exists($rootPath . $row->resim_yolu)) {
                    $listResim = $row->resim_yolu;
                }
                $dataRow['resim_yolu'] = $listResim;

                $dataRow['ise_giris_tarihi'] = (!empty($row->ise_giris_tarihi) && $row->ise_giris_tarihi != '0000-00-00') ? Date::dmY($row->ise_giris_tarihi) : '';
                $dataRow['isten_cikis_tarihi'] = (!empty($row->isten_cikis_tarihi) && $row->isten_cikis_tarihi != '0000-00-00') ? Date::dmY($row->isten_cikis_tarihi) : '';
                $dataRow['dogum_tarihi'] = (!empty($row->dogum_tarihi) && $row->dogum_tarihi != '0000-00-00') ? Date::dmY($row->dogum_tarihi) : '';
                $dataRow['ekip_adi'] = $row->ekip_adi ?? 'YOK';
                $dataRow['ekip_bolge'] = $row->ekip_bolge ?? '---';

                $formattedData[] = $dataRow;
            }

            $result['data'] = $formattedData;
            
            // Sayıları da ekle
            $sayilar = $Personel->personelSayilari('personel');
            $result['counts'] = [
                'aktif' => intval($sayilar->aktif_personel ?? 0),
                'pasif' => intval($sayilar->pasif_personel ?? 0),
                'toplam' => intval($sayilar->toplam_personel ?? 0),
                'bildirim_acik' => intval($sayilar->bildirim_acik ?? 0)
            ];
            
            echo json_encode($result);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'puantaj-manuel-kaydet') {
        try {
            $data = $_POST;
            $PuantajModel = new \App\Model\PuantajModel();

            $saveData = [
                'firma_id' => $_SESSION['firma_id'],
                'personel_id' => $data['personel_id'],
                'ekip_kodu' => $data['ekip_kodu'],
                'tarih' => Date::Ymd($data['tarih']),
                'is_emri_tipi' => $data['is_emri_tipi'],
                'is_emri_sonucu' => $data['is_emri_sonucu'],
                'sonuclanmis' => $data['sonuclanmis'],
                'acik_olanlar' => $data['acik_olanlar'],
                'aciklama' => ($data['aciklama'] ? $data['aciklama'] . ' (manuel giriş yapıldı)' : 'manuel giriş yapıldı'),
                'islem_id' => md5(date('Y-m-d H:i:s') . '|' . $data['personel_id'] . '|' . uniqid())
            ];

            $PuantajModel->saveWithAttr($saveData);
            echo json_encode(['status' => 'success', 'message' => 'İş kaydı başarıyla eklendi.']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'ekip-gecmisi-ekle') {
        try {
            $data = $_POST;
            $Personel = new PersonelModel();

            $saveData = [
                'personel_id' => $data['personel_id'],
                'ekip_kodu_id' => $data['ekip_kodu_id'],
                'baslangic_tarihi' => Date::Ymd($data['baslangic_tarihi'], 'Y-m-d'),
                'bitis_tarihi' => !empty($data['bitis_tarihi']) ? Date::Ymd($data['bitis_tarihi'], 'Y-m-d') : null,
                'firma_id' => $_SESSION['firma_id'],
                'ekip_sefi_mi' => $data['ekip_sefi_mi'] ?? 0
            ];

            // Personelin işe giriş tarihini kontrol et
            $personelInfo = $Personel->find($saveData['personel_id']);
            if ($personelInfo && !empty($personelInfo->ise_giris_tarihi) && $personelInfo->ise_giris_tarihi != '0000-00-00') {
                if ($saveData['baslangic_tarihi'] < $personelInfo->ise_giris_tarihi) {
                    $formattedIseGiris = Date::dmY($personelInfo->ise_giris_tarihi);
                    throw new Exception("Ekip başlangıç tarihi, personelin işe giriş tarihinden ({$formattedIseGiris}) önce olamaz.");
                }
            }

            // Tarih Çakışması Kontrolü (Bireysel)
            if ($Personel->hasEkipOverlap($saveData['personel_id'], $saveData['ekip_kodu_id'], $saveData['baslangic_tarihi'], $saveData['bitis_tarihi'])) {
                throw new Exception("Seçilen tarih aralığı bu personel için mevcut bir ekip atamasıyla çakışıyor. Lütfen tarihleri kontrol edin.");
            }

            // Tarih Çakışması Kontrolü (Global - Ekip Kodu Başkasında mı?)
            $cakisanPersonel = $Personel->isEkipKoduAvailable($saveData['ekip_kodu_id'], $saveData['baslangic_tarihi'], $saveData['bitis_tarihi']);
            if ($cakisanPersonel) {
                throw new Exception("Seçilen tarih aralığında bu ekip kodu zaten '{$cakisanPersonel->adi_soyadi}' isimli personele tanımlıdır. Aynı tarihte bir ekip kodu birden fazla personele tanımlanamaz.");
            }

            $Personel->addEkipGecmisi($saveData);
            echo json_encode(['status' => 'success', 'message' => 'Ekip geçmişi başarıyla eklendi.']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'ekip-gecmisi-sil') {
        try {
            $id = $_POST['id'];
            $force = isset($_POST['force']) && $_POST['force'] == 1;
            $Personel = new PersonelModel();

            // Kaydı getir
            $gecmis = $Personel->getSingleEkipGecmisi($id);
            if (!$gecmis) {
                throw new Exception("Kayıt bulunamadı.");
            }

            // Bağlı görevleri kontrol et
            if (!$force && $Personel->hasRelatedTasks($gecmis->personel_id, $gecmis->ekip_kodu_id)) {
                echo json_encode([
                    'status' => 'confirm', 
                    'message' => "Bu ekip atamasına ait çalışma kayıtları (Yapılan İşler, Endeks Okuma vb.) bulunmaktadır. Silmeniz durumunda bu kayıtlar da silinecektir. Devam etmek istiyor musunuz?"
                ]);
                exit;
            }

            if ($force) {
                $Personel->softDeleteRelatedTasks($gecmis->personel_id, $gecmis->ekip_kodu_id);
            }

            $Personel->deleteEkipGecmisi($id);
            echo json_encode(['status' => 'success', 'message' => 'Ekip geçmişi kaydı silindi.']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'get-musait-ekipler') {
        try {
            $ekipler = $Tanimlamalar->getMusaitEkipKodlari();
            echo json_encode(['status' => 'success', 'data' => $ekipler]);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'get-ekip-gecmisi') {
        try {
            $personel_id = $_POST['personel_id'] ?? 0;
            $gecmis = $Personel->getEkipGecmisi($personel_id);
            echo json_encode(['status' => 'success', 'data' => $gecmis]);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'ekip-gecmisi-get') {
        try {
            $id = $_POST['id'];
            $data = $Personel->getSingleEkipGecmisi($id);
            if ($data) {
                // Tarihleri d.m.Y formatına çevir
                $data->baslangic_tarihi = Date::dmY($data->baslangic_tarihi);
                if ($data->bitis_tarihi) {
                    $data->bitis_tarihi = Date::dmY($data->bitis_tarihi);
                }
                echo json_encode(['status' => 'success', 'data' => $data]);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Kayıt bulunamadı.']);
            }
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'ekip-gecmisi-guncelle') {
        try {
            $data = $_POST;
            $saveData = [
                'id' => $data['id'],
                'ekip_kodu_id' => $data['ekip_kodu_id'],
                'baslangic_tarihi' => Date::Ymd($data['baslangic_tarihi'], 'Y-m-d'),
                'bitis_tarihi' => !empty($data['bitis_tarihi']) ? Date::Ymd($data['bitis_tarihi'], 'Y-m-d') : null,
                'ekip_sefi_mi' => $data['ekip_sefi_mi'] ?? 0
            ];

            // Mevcut kaydı bul (personel_id için)
            $oldGecmis = $Personel->getSingleEkipGecmisi($saveData['id']);
            if (!$oldGecmis) {
                throw new Exception("Kayıt bulunamadı.");
            }

            // Personelin işe giriş tarihini kontrol et
            $personelInfo = $Personel->find($oldGecmis->personel_id);
            if ($personelInfo && !empty($personelInfo->ise_giris_tarihi) && $personelInfo->ise_giris_tarihi != '0000-00-00') {
                if ($saveData['baslangic_tarihi'] < $personelInfo->ise_giris_tarihi) {
                    $formattedIseGiris = Date::dmY($personelInfo->ise_giris_tarihi);
                    throw new Exception("Ekip başlangıç tarihi, personelin işe giriş tarihinden ({$formattedIseGiris}) önce olamaz.");
                }
            }

            // Tarih Çakışması Kontrolü (Bireysel)
            if ($Personel->hasEkipOverlap($oldGecmis->personel_id, $saveData['ekip_kodu_id'], $saveData['baslangic_tarihi'], $saveData['bitis_tarihi'], $saveData['id'])) {
                throw new Exception("Seçilen tarih aralığı bu personel için mevcut bir ekip atamasıyla çakışıyor. Lütfen tarihleri kontrol edin.");
            }

            // Tarih Çakışması Kontrolü (Global - Ekip Kodu Başkasında mı?)
            $cakisanPersonel = $Personel->isEkipKoduAvailable($saveData['ekip_kodu_id'], $saveData['baslangic_tarihi'], $saveData['bitis_tarihi'], $saveData['id']);
            if ($cakisanPersonel) {
                throw new Exception("Seçilen tarih aralığında bu ekip kodu zaten '{$cakisanPersonel->adi_soyadi}' isimli personele tanımlıdır. Aynı tarihte bir ekip kodu birden fazla personele tanımlanamaz.");
            }

            $Personel->updateEkipGecmisi($saveData);
            echo json_encode(['status' => 'success', 'message' => 'Ekip geçmişi başarıyla güncellendi.']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'get-gorev-gecmisi') {
        try {
            $personel_id = $_POST['personel_id'] ?? 0;
            $gecmis = $Personel->getGorevGecmisi($personel_id);
            echo json_encode(['status' => 'success', 'data' => $gecmis]);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'get-aktif-gorev') {
        try {
            $personel_id = $_POST['personel_id'] ?? 0;
            $aktifKayit = $Personel->getAktifGorevGecmisi($personel_id);
            if ($aktifKayit) {
                echo json_encode(['status' => 'success', 'data' => $aktifKayit]);
            } else {
                // Kayıt yoksa personel tablosundan mevcut verileri dön
                $p = $Personel->find($personel_id);
                if ($p) {
                    echo json_encode([
                        'status' => 'success',
                        'data' => [
                            'departman' => $p->departman,
                            'gorev' => $p->gorev,
                            'maas_durumu' => $p->maas_durumu,
                            'maas_tutari' => $p->maas_tutari
                        ]
                    ]);
                } else {
                    echo json_encode(['status' => 'error', 'message' => 'Personel bulunamadı.']);
                }
            }
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'gorev-gecmisi-ekle') {
        try {
            $data = $_POST;

            // Departman array ise virgülle ayır
            if (isset($data['departman']) && is_array($data['departman'])) {
                $data['departman'] = implode(',', $data['departman']);
            }

            $saveData = [
                'personel_id' => $data['personel_id'],
                'departman' => $data['departman'] ?? null,
                'gorev' => $data['gorev'] ?? null,
                'maas_durumu' => $data['maas_durumu'],
                'maas_tutari' => Helper::formattedMoneyToNumber($data['maas_tutari']),
                'baslangic_tarihi' => Date::Ymd($data['gorev_baslangic'] ?? $data['baslangic_tarihi'] ?? '', 'Y-m-d'),
                'bitis_tarihi' => !empty($data['gorev_bitis']) ? Date::Ymd($data['gorev_bitis'], 'Y-m-d') : (!empty($data['bitis_tarihi']) ? Date::Ymd($data['bitis_tarihi'], 'Y-m-d') : null),
                'aciklama' => $data['aciklama'] ?? null
            ];

            $Personel->addGorevMaasDegisikligi($saveData);

            echo json_encode(['status' => 'success', 'message' => 'Maaş değişikliği başarıyla kaydedildi. Önceki dönem yeni başlangıç tarihinden bir gün önce otomatik kapatıldı.']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'gorev-gecmisi-get') {
        try {
            $id = $_POST['id'];
            $data = $Personel->getSingleGorevGecmisi($id);
            if ($data) {
                $data->baslangic_tarihi = Date::dmY($data->baslangic_tarihi);
                if ($data->bitis_tarihi) {
                    $data->bitis_tarihi = Date::dmY($data->bitis_tarihi);
                }
                echo json_encode(['status' => 'success', 'data' => $data]);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Kayıt bulunamadı.']);
            }
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'gorev-gecmisi-guncelle') {
        try {
            $data = $_POST;

            // Departman array ise virgülle ayır
            if (isset($data['departman']) && is_array($data['departman'])) {
                $data['departman'] = implode(',', $data['departman']);
            }

            $saveData = [
                'id' => $data['id'],
                'departman' => $data['departman'] ?? null,
                'gorev' => $data['gorev'] ?? null,
                'maas_durumu' => $data['maas_durumu'],
                'maas_tutari' => Helper::formattedMoneyToNumber($data['maas_tutari']),
                'baslangic_tarihi' => Date::Ymd($data['gorev_baslangic'] ?? $data['baslangic_tarihi'] ?? '', 'Y-m-d'),
                'bitis_tarihi' => !empty($data['gorev_bitis']) ? Date::Ymd($data['gorev_bitis'], 'Y-m-d') : (!empty($data['bitis_tarihi']) ? Date::Ymd($data['bitis_tarihi'], 'Y-m-d') : null),
                'aciklama' => $data['aciklama'] ?? null
            ];

            // Aktif görev kontrolü (Güncellenen kayıt aktif hale geliyorsa)
            $personel_id = $data['personel_id'] ?? 0;
            if ($personel_id <= 0) {
                $gecmisKayit = $Personel->getSingleGorevGecmisi($saveData['id']);
                $personel_id = $gecmisKayit->personel_id ?? 0;
            }

            if ($personel_id > 0) {
                $bugun = date('Y-m-d');
                $isNewlyActive = ($saveData['baslangic_tarihi'] <= $bugun && ($saveData['bitis_tarihi'] === null || $saveData['bitis_tarihi'] >= $bugun));

                if ($isNewlyActive) {
                    $aktifGorev = $Personel->getAktifGorevGecmisi($personel_id);
                    if ($aktifGorev && $aktifGorev->id != $saveData['id']) {
                        throw new Exception("Personelin zaten aktif bir görev geçmişi bulunmaktadır. Bu kaydı aktif hale getirmek için önce diğer aktif kaydı sonlandırmalısınız.");
                    }
                }
            }

            $gapAddedMessage = "";
            if ($personel_id > 0) {
                $stmt = $Personel->db->prepare("SELECT * FROM personel_gorev_gecmisi WHERE personel_id = ? AND bitis_tarihi IS NOT NULL AND bitis_tarihi < ? AND id != ? ORDER BY bitis_tarihi DESC LIMIT 1");
                $stmt->execute([$personel_id, $saveData['baslangic_tarihi'], $saveData['id']]);
                $latestRecord = $stmt->fetch(\PDO::FETCH_OBJ);

                if ($latestRecord && !empty($latestRecord->bitis_tarihi)) {
                    $startGap = date('Y-m-d', strtotime($latestRecord->bitis_tarihi . ' +1 day'));
                    $endGap = date('Y-m-d', strtotime($saveData['baslangic_tarihi'] . ' -1 day'));
                    if ($startGap <= $endGap) {
                        $stmtCheckIzin = $Personel->db->prepare("SELECT COUNT(*) FROM personel_izinleri WHERE personel_id = ? AND baslangic_tarihi = ? AND bitis_tarihi = ? AND silinme_tarihi IS NULL");
                        $stmtCheckIzin->execute([$personel_id, $startGap, $endGap]);
                        if ($stmtCheckIzin->fetchColumn() == 0) {
                            $stmtUZ = $Personel->db->prepare("SELECT id, tur_adi FROM tanimlamalar WHERE grup = 'izin_turu' AND kisa_kod = 'UZ' AND silinme_tarihi IS NULL LIMIT 1");
                            $stmtUZ->execute();
                            $uzLeave = $stmtUZ->fetch(\PDO::FETCH_OBJ);
                            if (!$uzLeave) {
                                $stmtUZ = $Personel->db->prepare("SELECT id, tur_adi FROM tanimlamalar WHERE grup = 'izin_turu' AND tur_adi LIKE '%Çalışılmayan Gün%' AND silinme_tarihi IS NULL LIMIT 1");
                                $stmtUZ->execute();
                                $uzLeave = $stmtUZ->fetch(\PDO::FETCH_OBJ);
                            }
                            if ($uzLeave) {
                                $toplamGun = (int) round((strtotime($endGap) - strtotime($startGap)) / 86400) + 1;
                                $stmtInsertIzin = $Personel->db->prepare("
                                    INSERT INTO personel_izinleri (personel_id, izin_tipi_id, baslangic_tarihi, bitis_tarihi, toplam_gun, onay_durumu, talep_tarihi, olusturma_tarihi)
                                    VALUES (?, ?, ?, ?, ?, 'Onaylandı', NOW(), NOW())
                                ");
                                $stmtInsertIzin->execute([
                                    $personel_id,
                                    $uzLeave->id,
                                    $startGap,
                                    $endGap,
                                    $toplamGun
                                ]);
                                $gapAddedMessage = " Önceki ücret türü bitiş tarihi ile yeni ücret türü başlangıç tarihi arasında boşluk olan tarihler için (" . Date::dmY($startGap) . " - " . Date::dmY($endGap) . ") '{$uzLeave->tur_adi}' izni eklenmiştir.";
                            }
                        }
                    }
                }
            }

            $Personel->updateGorevGecmisi($saveData);

            // Personel tablosunu aktif kayıtla senkronize et
            $personel_id = $Personel->getSingleGorevGecmisi($data['id'])->personel_id ?? 0;
            if ($personel_id > 0) {
                $Personel->syncPersonelFromGorevGecmisi($personel_id);
            }

            echo json_encode(['status' => 'success', 'message' => 'Görev geçmişi başarıyla güncellendi.' . $gapAddedMessage]);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        } elseif ($action == 'get-ozel-is-turu-ucretleri') {
        try {
            $personel_id = intval($_POST['personel_id'] ?? 0);
            $ucretler = $Personel->getOzelIsTuruUcretleri($personel_id);
            foreach ($ucretler as $u) {
                $u->ucret_formatted = Helper::formattedMoney($u->ucret ?? 0);
                $u->aracli_ucret_formatted = Helper::formattedMoney($u->aracli_ucret ?? 0);
                $u->baslangic_formatted = $u->gecerlilik_baslangic ? Date::dmY($u->gecerlilik_baslangic) : '-';
                $u->bitis_formatted = $u->gecerlilik_bitis ? Date::dmY($u->gecerlilik_bitis) : 'Süresiz';
            }
            echo json_encode(['status' => 'success', 'data' => $ucretler]);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'ozel-is-turu-ucreti-ekle') {
        try {
            $data = $_POST;
            $data['ucret'] = Helper::formattedMoneyToNumber($data['ucret'] ?? 0);
            $data['aracli_ucret'] = Helper::formattedMoneyToNumber($data['aracli_ucret'] ?? 0);
            if (!empty($data['gecerlilik_baslangic'])) {
                $data['gecerlilik_baslangic'] = Date::Ymd($data['gecerlilik_baslangic']);
            }
            if (!empty($data['gecerlilik_bitis'])) {
                $data['gecerlilik_bitis'] = Date::Ymd($data['gecerlilik_bitis']);
            }
            $Personel->addOzelIsTuruUcreti($data);
            echo json_encode(['status' => 'success', 'message' => 'Özel iş türü ücreti başarıyla kaydedildi.']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'ozel-is-turu-ucreti-getir') {
        try {
            $id = intval($_POST['id'] ?? 0);
            $kayit = $Personel->getOzelIsTuruUcretiById($id);
            if (!$kayit) {
                throw new Exception('Kayıt bulunamadı.');
            }
            $kayit->ucret = Helper::formattedMoney($kayit->ucret ?? 0);
            $kayit->aracli_ucret = Helper::formattedMoney($kayit->aracli_ucret ?? 0);
            $kayit->gecerlilik_baslangic = $kayit->gecerlilik_baslangic ? Date::dmY($kayit->gecerlilik_baslangic) : '';
            $kayit->gecerlilik_bitis = $kayit->gecerlilik_bitis ? Date::dmY($kayit->gecerlilik_bitis) : '';
            echo json_encode(['status' => 'success', 'data' => $kayit]);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'ozel-is-turu-ucreti-guncelle') {
        try {
            $id = intval($_POST['id'] ?? 0);
            $data = $_POST;
            $data['ucret'] = Helper::formattedMoneyToNumber($data['ucret'] ?? 0);
            $data['aracli_ucret'] = Helper::formattedMoneyToNumber($data['aracli_ucret'] ?? 0);
            if (!empty($data['gecerlilik_baslangic'])) {
                $data['gecerlilik_baslangic'] = Date::Ymd($data['gecerlilik_baslangic']);
            } else {
                $data['gecerlilik_baslangic'] = null;
            }
            if (!empty($data['gecerlilik_bitis'])) {
                $data['gecerlilik_bitis'] = Date::Ymd($data['gecerlilik_bitis']);
            } else {
                $data['gecerlilik_bitis'] = null;
            }
            $Personel->updateOzelIsTuruUcreti($id, $data);
            echo json_encode(['status' => 'success', 'message' => 'Özel iş türü ücreti güncellendi.']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'ozel-is-turu-ucreti-sil') {
        try {
            $id = intval($_POST['id'] ?? 0);
            $Personel->deleteOzelIsTuruUcreti($id);
            echo json_encode(['status' => 'success', 'message' => 'Özel iş türü ücreti silindi.']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }

} elseif ($action == 'gorev-gecmisi-sil') {
        try {
            $id = $_POST['id'];
            // Silinmeden önce personel_id'yi al
            $gecmisKayit = $Personel->getSingleGorevGecmisi($id);
            $personel_id = $gecmisKayit->personel_id ?? 0;

            $Personel->deleteGorevGecmisi($id);

            // Personel tablosunu aktif kayıtla senkronize et
            if ($personel_id > 0) {
                $Personel->syncPersonelFromGorevGecmisi($personel_id);
            }

            echo json_encode(['status' => 'success', 'message' => 'Görev geçmişi kaydı silindi.']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'get-calisma-gecmisi') {
        try {
            $personel_id = $_POST['personel_id'] ?? 0;
            $gecmis = $Personel->getCalismaGecmisi($personel_id);
            // Format dates for display
            foreach ($gecmis as $item) {
                $item->ise_giris_tarihi = Date::dmY($item->ise_giris_tarihi);
                if ($item->isten_cikis_tarihi) {
                    $item->isten_cikis_tarihi = Date::dmY($item->isten_cikis_tarihi);
                }
            }
            echo json_encode(['status' => 'success', 'data' => $gecmis]);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'calisma-gecmisi-ekle') {
        try {
            $data = $_POST;
            
            // Dışarıdan Sigortalı modül izinleri
            if ($data['sgk_yapilan_firma'] === 'Dışarıdan Sigortalı') {
                $data['disardan_sigortali'] = 1;
                $modules = $data['gorunum_modulleri'] ?? [];
                if (!in_array('bordro', $modules)) $modules[] = 'bordro';
                if (!in_array('personel', $modules)) $modules[] = 'personel';
                $data['gorunum_modulleri'] = implode(',', $modules);
            } else {
                $data['disardan_sigortali'] = 0;
                $data['gorunum_modulleri'] = null;
            }

            $ise_giris_tarihi = Date::Ymd($data['ise_giris_tarihi'] ?? '', 'Y-m-d');
            $isten_cikis_tarihi = !empty($data['isten_cikis_tarihi']) ? Date::Ymd($data['isten_cikis_tarihi'], 'Y-m-d') : null;

            // Eğer yeni eklenen kaydın çıkış tarihi yoksa (ucu açıksa) ve mevcut ucu açık bir kayıt varsa engelleyelim
            if (empty($isten_cikis_tarihi)) {
                $sqlCheck = "SELECT COUNT(*) FROM personel_calisma_gecmisi WHERE personel_id = ? AND (isten_cikis_tarihi IS NULL OR isten_cikis_tarihi = '0000-00-00')";
                $stmtCheck = $Personel->getDb()->prepare($sqlCheck);
                $stmtCheck->execute([$data['personel_id']]);
                if ($stmtCheck->fetchColumn() > 0) {
                    throw new Exception("Personelin halihazırda ucu açık (devam eden) bir çalışma dönemi bulunmaktadır. Yeni bir çalışma dönemi eklemeden önce mevcut aktif döneme işten çıkış tarihi tanımlamalısınız.");
                }
            }

            // Tarih Çakışması Kontrolü
            if ($Personel->hasCalismaOverlap($data['personel_id'], $ise_giris_tarihi, $isten_cikis_tarihi)) {
                // Devam eden ucu açık bir dönem var mı kontrol edelim
                $sqlCheck = "SELECT ise_giris_tarihi FROM personel_calisma_gecmisi WHERE personel_id = ? AND (isten_cikis_tarihi IS NULL OR isten_cikis_tarihi = '0000-00-00') LIMIT 1";
                $stmtCheck = $Personel->getDb()->prepare($sqlCheck);
                $stmtCheck->execute([$data['personel_id']]);
                $ongoing = $stmtCheck->fetch(PDO::FETCH_OBJ);
                
                if ($ongoing) {
                    throw new Exception("Personelin halihazırda ucu açık (devam eden) bir çalışma dönemi bulunmaktadır. Yeni bir çalışma dönemi ekleyebilmek için mevcut aktif dönemi düzenleyerek işten çıkış tarihi tanımlamalısınız.");
                }
                throw new Exception("Seçilen tarih aralığı bu personel için mevcut bir çalışma bilgileri kaydıyla çakışıyor. Lütfen tarihleri kontrol edin.");
            }

            $documentPath = null;
            if (isset($_FILES['isten_ayrilis_belge_yolu']) && $_FILES['isten_ayrilis_belge_yolu']['error'] == 0) {
                $baseDir = dirname(__DIR__, 2);
                $uploadDir = $baseDir . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'belgeler' . DIRECTORY_SEPARATOR . 'personel_ayrilis' . DIRECTORY_SEPARATOR;
                if (!file_exists($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $fileExtension = pathinfo($_FILES['isten_ayrilis_belge_yolu']['name'], PATHINFO_EXTENSION);
                $fileName = uniqid('ayrilis_') . '.' . $fileExtension;
                if (move_uploaded_file($_FILES['isten_ayrilis_belge_yolu']['tmp_name'], $uploadDir . $fileName)) {
                    $documentPath = 'assets/belgeler/personel_ayrilis/' . $fileName;
                }
            }

            $saveData = [
                'personel_id' => $data['personel_id'],
                'ise_giris_tarihi' => $ise_giris_tarihi,
                'isten_cikis_tarihi' => $isten_cikis_tarihi,
                'personel_sinifi' => $data['personel_sinifi'] ?? 'Beyaz Yaka',
                'saha_takibi' => $data['saha_takibi'] ?? '0',
                'arac_kullanim' => PersonelModel::sanitizeAracKullanim($data['arac_kullanim'] ?? 'Yok'),
                'sgk_yapilan_firma' => $data['sgk_yapilan_firma'] ?? 'Yok',
                'disardan_sigortali' => $data['disardan_sigortali'],
                'gorunum_modulleri' => $data['gorunum_modulleri'],
                'isten_ayrilis_nedeni' => !empty($data['isten_ayrilis_nedeni']) ? $data['isten_ayrilis_nedeni'] : null,
                'isten_ayrilis_belge_yolu' => $documentPath
            ];

            $salaryStatus = $Personel->addCalismaDonemiWithPreviousSalary(
                $saveData,
                !empty($data['onceki_maasla_devam'])
            );

            $message = 'Çalışma bilgileri geçmişi başarıyla eklendi.';
            if ($salaryStatus === 'copied') {
                $message .= ' Önceki görev ve maaş bilgileriyle yeni maaş dönemi oluşturuldu.';
            } elseif ($salaryStatus === 'no_previous') {
                $message .= ' Kopyalanabilecek önceki maaş kaydı bulunamadı; Maaş Değişikliği Tanımla bölümünden maaş bilgisi ekleyin.';
            }
            echo json_encode(['status' => 'success', 'message' => $message]);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'calisma-gecmisi-get') {
        try {
            $id = $_POST['id'];
            $data = $Personel->getSingleCalismaGecmisi($id);
            if ($data) {
                $data->ise_giris_tarihi = Date::dmY($data->ise_giris_tarihi);
                if ($data->isten_cikis_tarihi) {
                    $data->isten_cikis_tarihi = Date::dmY($data->isten_cikis_tarihi);
                }
                echo json_encode(['status' => 'success', 'data' => $data]);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Kayıt bulunamadı.']);
            }
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'calisma-gecmisi-guncelle') {
        try {
            $data = $_POST;

            // Dışarıdan Sigortalı modül izinleri
            if ($data['sgk_yapilan_firma'] === 'Dışarıdan Sigortalı') {
                $data['disardan_sigortali'] = 1;
                $modules = $data['gorunum_modulleri'] ?? [];
                if (!in_array('bordro', $modules)) $modules[] = 'bordro';
                if (!in_array('personel', $modules)) $modules[] = 'personel';
                $data['gorunum_modulleri'] = implode(',', $modules);
            } else {
                $data['disardan_sigortali'] = 0;
                $data['gorunum_modulleri'] = null;
            }

            $ise_giris_tarihi = Date::Ymd($data['ise_giris_tarihi'] ?? '', 'Y-m-d');
            $isten_cikis_tarihi = !empty($data['isten_cikis_tarihi']) ? Date::Ymd($data['isten_cikis_tarihi'], 'Y-m-d') : null;

            // Mevcut kaydı bul (personel_id için)
            $oldGecmis = $Personel->getSingleCalismaGecmisi($data['id']);
            if (!$oldGecmis) {
                throw new Exception("Kayıt bulunamadı.");
            }

            // Eğer çıkış tarihi boşaltılıyorsa (ucu açık yapılıyorsa) ve başka bir ucu açık kayıt varsa engelleyelim
            if (empty($isten_cikis_tarihi)) {
                $sqlCheck = "SELECT COUNT(*) FROM personel_calisma_gecmisi WHERE personel_id = ? AND id != ? AND (isten_cikis_tarihi IS NULL OR isten_cikis_tarihi = '0000-00-00')";
                $stmtCheck = $Personel->getDb()->prepare($sqlCheck);
                $stmtCheck->execute([$oldGecmis->personel_id, $data['id']]);
                if ($stmtCheck->fetchColumn() > 0) {
                    throw new Exception("Personelin halihazırda ucu açık (devam eden) başka bir çalışma dönemi bulunmaktadır. Bu dönemi ucu açık yapabilmek için diğer aktif dönemi sonlandırmalısınız.");
                }
            }

            // Tarih Çakışması Kontrolü
            if ($Personel->hasCalismaOverlap($oldGecmis->personel_id, $ise_giris_tarihi, $isten_cikis_tarihi, $data['id'])) {
                // Devam eden ucu açık başka bir dönem var mı kontrol edelim
                $sqlCheck = "SELECT ise_giris_tarihi FROM personel_calisma_gecmisi WHERE personel_id = ? AND id != ? AND (isten_cikis_tarihi IS NULL OR isten_cikis_tarihi = '0000-00-00') LIMIT 1";
                $stmtCheck = $Personel->getDb()->prepare($sqlCheck);
                $stmtCheck->execute([$oldGecmis->personel_id, $data['id']]);
                $ongoing = $stmtCheck->fetch(PDO::FETCH_OBJ);
                
                if ($ongoing) {
                    throw new Exception("Personelin ucu açık (devam eden) başka bir çalışma dönemi bulunmaktadır. Çakışmayı gidermek için o döneme işten çıkış tarihi tanımlamalı veya bu kaydın tarihlerini düzenlemelisiniz.");
                }
                throw new Exception("Seçilen tarih aralığı bu personel için mevcut bir çalışma bilgileri kaydıyla çakışıyor. Lütfen tarihleri kontrol edin.");
            }

            $documentPath = $oldGecmis->isten_ayrilis_belge_yolu;
            if (isset($_FILES['isten_ayrilis_belge_yolu']) && $_FILES['isten_ayrilis_belge_yolu']['error'] == 0) {
                $baseDir = dirname(__DIR__, 2);
                $uploadDir = $baseDir . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'belgeler' . DIRECTORY_SEPARATOR . 'personel_ayrilis' . DIRECTORY_SEPARATOR;
                if (!file_exists($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $fileExtension = pathinfo($_FILES['isten_ayrilis_belge_yolu']['name'], PATHINFO_EXTENSION);
                $fileName = uniqid('ayrilis_') . '.' . $fileExtension;
                if (move_uploaded_file($_FILES['isten_ayrilis_belge_yolu']['tmp_name'], $uploadDir . $fileName)) {
                    $documentPath = 'assets/belgeler/personel_ayrilis/' . $fileName;
                    // Eski belge varsa sil
                    if ($oldGecmis->isten_ayrilis_belge_yolu) {
                        $oldFilePath = $baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldGecmis->isten_ayrilis_belge_yolu);
                        if (file_exists($oldFilePath)) {
                            @unlink($oldFilePath);
                        }
                    }
                }
            }

            $saveData = [
                'id' => $data['id'],
                'ise_giris_tarihi' => $ise_giris_tarihi,
                'isten_cikis_tarihi' => $isten_cikis_tarihi,
                'personel_sinifi' => $data['personel_sinifi'] ?? 'Beyaz Yaka',
                'saha_takibi' => $data['saha_takibi'] ?? '0',
                'arac_kullanim' => PersonelModel::sanitizeAracKullanim($data['arac_kullanim'] ?? 'Yok'),
                'sgk_yapilan_firma' => $data['sgk_yapilan_firma'] ?? 'Yok',
                'disardan_sigortali' => $data['disardan_sigortali'],
                'gorunum_modulleri' => $data['gorunum_modulleri'],
                'isten_ayrilis_nedeni' => !empty($data['isten_ayrilis_nedeni']) ? $data['isten_ayrilis_nedeni'] : null,
                'isten_ayrilis_belge_yolu' => $documentPath
            ];

            $Personel->updateCalismaDonemiAndCloseSalary(
                $saveData,
                (int) $oldGecmis->personel_id,
                $oldGecmis->isten_cikis_tarihi ?: null
            );

            $message = 'Çalışma bilgileri geçmişi başarıyla güncellendi.';
            if (!empty($isten_cikis_tarihi)) {
                $message .= ' İlgili maaş dönemi de aynı tarihte kapatıldı.';
            }
            echo json_encode(['status' => 'success', 'message' => $message]);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } elseif ($action == 'calisma-gecmisi-sil') {
        try {
            $id = $_POST['id'];
            // Silinmeden önce personel_id ve belgeyi al
            $gecmisKayit = $Personel->getSingleCalismaGecmisi($id);
            if (!$gecmisKayit) {
                throw new Exception("Kayıt bulunamadı.");
            }
            $personel_id = $gecmisKayit->personel_id;

            $Personel->deleteCalismaGecmisi($id);

            // Belgeyi sil
            if ($gecmisKayit->isten_ayrilis_belge_yolu) {
                $baseDir = dirname(__DIR__, 2);
                $oldFilePath = $baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $gecmisKayit->isten_ayrilis_belge_yolu);
                if (file_exists($oldFilePath)) {
                    @unlink($oldFilePath);
                }
            }

            $Personel->syncPersonelFromCalismaGecmisi($personel_id);

            echo json_encode(['status' => 'success', 'message' => 'Çalışma bilgileri geçmişi kaydı silindi.']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Geçersiz işlem.']);
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'GET') {
    $action = $_GET['action'] ?? '';
    $Personel = new PersonelModel();

    $permissionPolicy = new PermissionPolicyModel();
    if ($permissionPolicy->isReady()) {
        Gate::authorizeApiPolicy('personel/api', (string) $action);
    }

    if ($action == 'export-puantaj') {
        try {
            $id = $_GET['id'] ?? 0;
            $type = $_GET['type'] ?? 'puantaj';
            $startDate = $_GET['start_date'] ?? '';
            $endDate = $_GET['end_date'] ?? '';

            $personel = $Personel->find($id);
            if (!$personel) {
                throw new Exception("Personel bulunamadı.");
            }

            $vendorAutoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
            if (file_exists($vendorAutoload)) {
                require_once $vendorAutoload;
            } else {
                throw new Exception("Excel kütüphanesi bulunamadı.");
            }

            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();

            if ($type === 'okuma') {
                $EndeksOkuma = new \App\Model\EndeksOkumaModel();
                $records = $EndeksOkuma->getFiltered($startDate, $endDate, $id);

                $headers = ['Bölgesi', 'Personel Adı', 'Sarfiyat', 'Ort. Sarfiyat', 'Tahakkuk', 'Ort. Tahakkuk', 'Okunan Gün', 'Okunan Abone', 'Ort. Abone', 'Perf. (%)', 'Tarih'];
                $col = 'A';
                foreach ($headers as $header) {
                    $sheet->setCellValue($col . '1', $header);
                    $col++;
                }

                $row = 2;
                foreach ($records as $r) {
                    $sheet->setCellValue('A' . $row, $r->bolge);
                    $sheet->setCellValue('B' . $row, $r->personel_adi ?: $r->kullanici_adi);
                    $sheet->setCellValue('C' . $row, $r->sarfiyat);
                    $sheet->setCellValue('D' . $row, $r->ort_sarfiyat_gunluk);
                    $sheet->setCellValue('E' . $row, $r->tahakkuk);
                    $sheet->setCellValue('F' . $row, $r->ort_tahakkuk_gunluk);
                    $sheet->setCellValue('G' . $row, $r->okunan_gun_sayisi);
                    $sheet->setCellValue('H' . $row, $r->okunan_abone_sayisi);
                    $sheet->setCellValue('I' . $row, $r->ort_okunan_abone_sayisi_gunluk);
                    $sheet->setCellValue('J' . $row, $r->okuma_performansi);
                    $sheet->setCellValue('K' . $row, $r->tarih);
                    $row++;
                }
            } else {
                $Puantaj = new \App\Model\PuantajModel();
                $records = $Puantaj->getFiltered($startDate, $endDate, $id, '', '');

                $headers = ['Tarih', 'İş Tipi', 'İş Emri Sonucu', 'Sonuçlanan', 'Açık Olanlar', 'Açıklama'];
                $col = 'A';
                foreach ($headers as $header) {
                    $sheet->setCellValue($col . '1', $header);
                    $col++;
                }

                $row = 2;
                foreach ($records as $r) {
                    $sheet->setCellValue('A' . $row, $r->tarih);
                    $sheet->setCellValue('B' . $row, $r->is_emri_tipi ?? '-');
                    $sheet->setCellValue('C' . $row, $r->is_emri_sonucu ?? '-');
                    $sheet->setCellValue('D' . $row, $r->sonuclanmis ?? '0');
                    $sheet->setCellValue('E' . $row, $r->acik_olanlar ?? '0');
                    $sheet->setCellValue('F' . $row, $r->aciklama ?? '-');
                    $row++;
                }
            }

            // Basit slugify (Helper::slugify yoksa)
            $slugify = function ($text) {
                $find = ['İ', 'ı', 'ğ', 'Ğ', 'ü', 'Ü', 'ş', 'Ş', 'ö', 'Ö', 'ç', 'Ç'];
                $replace = ['i', 'i', 'g', 'g', 'u', 'u', 's', 's', 'o', 'o', 'c', 'c'];
                $text = str_replace($find, $replace, $text);
                $text = preg_replace('/[^a-zA-Z0-9]/', '_', $text);
                return strtolower($text);
            };

            $fileName = "Puantaj_" . $slugify($personel->adi_soyadi) . "_" . date('Ymd') . ".xlsx";

            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="' . $fileName . '"');
            header('Cache-Control: max-age=0');

            $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx');
            $writer->save('php://output');
            exit;

        } catch (Exception $e) {
            die($e->getMessage());
        }
    }
}
?>
