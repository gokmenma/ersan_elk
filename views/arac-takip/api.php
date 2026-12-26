<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__, 2) . '/Autoloader.php';

use App\Model\AracModel;
use App\Model\AracPoliceModel;
use App\Model\AracRuhsatPaylasimModel;
use App\Model\AracZimmetModel;
use App\Model\AracZimmetFotoModel;
use App\Model\AracYakitModel;
use App\Model\AracKmModel;
use App\Model\AracServisModel;
use App\Model\AracKmBildirimModel;
use App\Model\AracDashboardModel;
use App\Model\SystemLogModel;
use App\Model\AracIslemLogModel;
use App\Model\ZimmetDevirModel;
use App\Model\PermissionPolicyModel;
use App\Service\DosyaYonetimiService;
use App\Service\Gate;

use App\Helper\Security;
use App\Helper\Date;

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] == 'POST' || (isset($_GET['action']) && in_array($_GET['action'], ['get-arac-puantaj-table', 'get-arac-ozel-puantaj', 'arac-performans', 'arac-excel-aktar', 'km-excel-aktar', 'get-arac-analiz', 'arac-karsilastirma', 'get-km-onay-yapmayanlar', 'get-yakit-personelleri', 'get-mobile-km-onaylari', 'get-dashboard-stats', 'zimmet-form-yazdir']))) {
    $action = $_POST['action'] ?? $_GET['action'] ?? '';

    if (!is_string($action) || trim($action) === '') {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Araç takip API aksiyonu belirtilmedi.']);
        exit;
    }

    $permissionPolicy = new PermissionPolicyModel();
    if ($permissionPolicy->isReady()) {
        Gate::authorizeApiPolicy('arac-takip/api', $action);
    } elseif (!Gate::allowsAny([
        'arac_takip_yonetim', 'arac_takip_puantaj', 'arac_performans',
        'arac_km_onaylari', 'ai_is_ajani_arac_takip',
    ])) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Bu araç takip işlemi için yetkiniz bulunmamaktadır.']);
        exit;
    }

    $Arac = new AracModel();
    $Police = new AracPoliceModel();
    $Zimmet = new AracZimmetModel();
    $ZimmetFoto = new AracZimmetFotoModel();
    $Yakit = new AracYakitModel();
    $Km = new AracKmModel();
    $Servis = new AracServisModel();
    $KmBildirim = new AracKmBildirimModel();
    $AracLog = new AracIslemLogModel();
    $ZimmetDevir = new ZimmetDevirModel();

    $devirTarihCoz = function ($deger, bool $saatli = true) {
        $deger = trim((string) $deger);
        if ($deger === '') {
            return null;
        }
        foreach (['d.m.Y H:i', 'd.m.Y H:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s', 'Y-m-d\\TH:i', 'd.m.Y', 'Y-m-d'] as $format) {
            $dt = \DateTime::createFromFormat('!' . $format, $deger);
            if ($dt && $dt->format($format) === $deger) {
                return $saatli ? $dt->format('Y-m-d H:i:s') : $dt->format('Y-m-d');
            }
        }
        throw new Exception('Geçersiz tarih formatı: ' . htmlspecialchars($deger, ENT_QUOTES, 'UTF-8'));
    };

    $aracZimmetGetir = function (int $zimmetId) use ($Zimmet) {
        $zimmet = $zimmetId > 0 ? $Zimmet->find($zimmetId) : null;
        if (!$zimmet || (int) $zimmet->firma_id !== (int) ($_SESSION['firma_id'] ?? 0) || !empty($zimmet->silinme_tarihi)) {
            throw new Exception('Zimmet kaydı bulunamadı veya bu işlem için yetkiniz yok.');
        }
        return $zimmet;
    };

    // Zimmet teslim/iade fotoğraflarını şifreleyerek diske yazan ve meta bilgisini kaydeden yardımcı
    $zimmetFotoIsle = function ($zimmetId, $fileKey, $tur) use ($ZimmetFoto) {
        if (empty($_FILES[$fileKey]) || !is_array($_FILES[$fileKey]['name'])) {
            return 0;
        }

        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'application/pdf'];
        $maxSize = 8 * 1024 * 1024;
        $yukleyenId = $_SESSION['user_id'] ?? null;
        $dir = dirname(__DIR__, 2) . '/files/arac_zimmet_foto/' . $zimmetId . '/';
        $kaydedilen = 0;

        $names = $_FILES[$fileKey]['name'];
        foreach ($names as $i => $orijinalAd) {
            if (($_FILES[$fileKey]['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                continue;
            }

            $tmpName = $_FILES[$fileKey]['tmp_name'][$i];
            $boyut = $_FILES[$fileKey]['size'][$i];

            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $tmpName);
            finfo_close($finfo);

            if (!in_array($mimeType, $allowedTypes)) {
                throw new Exception('Desteklenmeyen dosya türü. Sadece JPG, PNG, WEBP, PDF yüklenebilir.');
            }
            if ($boyut > $maxSize) {
                throw new Exception('Her dosya en fazla 8MB olabilir.');
            }

            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }

            $binaryData = file_get_contents($tmpName);
            if ($binaryData === false) {
                throw new Exception('Dosya okunamadı.');
            }

            $yeniDosyaAdi = bin2hex(random_bytes(16)) . '.enc';
            if (file_put_contents($dir . $yeniDosyaAdi, Security::encryptFile($binaryData)) === false) {
                throw new Exception('Şifreli dosya kaydedilemedi.');
            }

            $ZimmetFoto->addFoto($zimmetId, $tur, $yeniDosyaAdi, $orijinalAd, $mimeType, $boyut, $yukleyenId);
            $kaydedilen++;
        }

        return $kaydedilen;
    };

    try {
        switch ($action) {
            // =============================================
            // ARAÇ DASHBOARD İSTATİSTİKLERİ
            // =============================================
            case 'get-dashboard-stats':
                $baslangic = $_POST['baslangic_tarihi'] ?? $_GET['baslangic_tarihi'] ?? null;
                $bitis = $_POST['bitis_tarihi'] ?? $_GET['bitis_tarihi'] ?? null;
                $departman = $_POST['departman'] ?? $_GET['departman'] ?? null;
                $yil = (int)($_POST['yil'] ?? $_GET['yil'] ?? date('Y'));

                $dashModel = new AracDashboardModel();
                $kpi = $dashModel->getKpiStats($baslangic, $bitis, $departman);
                $trends = $dashModel->getMonthlyTrends($yil, $departman);
                $deptDist = $dashModel->getDepartmentDistribution($baslangic, $bitis);
                $vTypes = $dashModel->getVehicleTypesDistribution();
                $topKm = $dashModel->getTopVehiclesByKm($baslangic, $bitis, 5, $departman);
                $topFuel = $dashModel->getTopVehiclesByFuel($baslangic, $bitis, 5, $departman);
                $expiringDocs = $dashModel->getExpiringDocuments($departman);
                $recentServices = $dashModel->getRecentServices(5, $departman);
                $recentFuel = $dashModel->getRecentFuelLogs(5, $departman);
                $departmanlar = $dashModel->getDepartmanlar();

                echo json_encode([
                    'status' => 'success',
                    'data' => [
                        'kpi' => $kpi,
                        'trends' => $trends,
                        'dept_distribution' => $deptDist,
                        'vehicle_types' => $vTypes,
                        'top_km' => $topKm,
                        'top_fuel' => $topFuel,
                        'expiring_docs' => $expiringDocs,
                        'recent_services' => $recentServices,
                        'recent_fuel' => $recentFuel,
                        'departmanlar' => $departmanlar
                    ]
                ], JSON_UNESCAPED_UNICODE);
                exit;

            // =============================================
            // YAPAY ZEKA İŞ AJANI
            // =============================================
            case 'ai_agent_query':
                if (!\App\Service\Gate::allows('ai_is_ajani_arac_takip')) {
                    throw new Exception("Bu işlemi gerçekleştirmek için 'Araç Takip Yapay Zeka İş Ajanı' yetkiniz bulunmamaktadır.");
                }

                $prompt = trim($_POST['prompt'] ?? '');
                $firmaId = (int)($_SESSION['firma_id'] ?? 0);
                $userId = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);

                if ($firmaId <= 0 || $userId <= 0) {
                    throw new Exception("Geçersiz oturum.");
                }

                $aiService = new \App\Service\AiAgentService();
                $result = $aiService->processQuery($firmaId, $userId, 'arac-takip', $prompt);

                echo json_encode($result, JSON_UNESCAPED_UNICODE);
                exit;

            // =============================================
            // ARAÇ İŞLEMLERİ
            // =============================================
            case 'arac-kaydet':
                $data = $_POST;
                $arac_id = isset($data['id']) ? intval($data['id']) : 0;

                // Plaka kontrolü
                $plaka = strtoupper(trim($data['plaka'] ?? ''));
                if (empty($plaka)) {
                    throw new Exception("Plaka zorunludur.");
                }

                $plakaDegisti = true;
                if ($arac_id > 0) {
                    $kayitliArac = $Arac->getById($arac_id);
                    if ($kayitliArac) {
                        $plakaNormalize = fn($p) => preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $p, 'UTF-8'));
                        $plakaDegisti = $plakaNormalize($kayitliArac->plaka) !== $plakaNormalize($plaka);
                    }
                }

                $mevcutArac = $plakaDegisti ? $Arac->plakaKontrol($plaka, $arac_id, true) : false;
                $mevcutPasifAracGuncelleniyor = false;
                if ($mevcutArac) {
                    if (
                        $arac_id === 0
                        && (!empty($mevcutArac->silinme_tarihi) || (int) $mevcutArac->aktif_mi === 0)
                    ) {
                        // Plaka firma bazında benzersizdir. Aktif listede görünmeyen pasif
                        // veya soft-delete kaydı yeni satır açmak yerine form verileriyle güncelle.
                        $arac_id = (int) $mevcutArac->id;
                        $data['id'] = $arac_id;
                        $data['silinme_tarihi'] = null;
                        $mevcutPasifAracGuncelleniyor = true;
                    } else {
                        throw new Exception("Bu plaka ($plaka) zaten kayıtlı başka bir araca ait.");
                    }
                }

                // Veriyi hazırla
                unset($data['action'], $data['olusturan_kullanici_id'], $data['guncelleyen_kullanici_id']);
                $data['plaka'] = $plaka;
                $data['firma_id'] = $_SESSION['firma_id'];
                $eskiArac = $arac_id > 0 ? $Arac->getById($arac_id) : null;
                if ($arac_id > 0 && !$eskiArac) {
                    throw new Exception("Araç bulunamadı.");
                }
                if ($arac_id > 0) {
                    $data['guncelleyen_kullanici_id'] = $_SESSION['user_id'] ?? null;
                } else {
                    $data['olusturan_kullanici_id'] = $_SESSION['user_id'] ?? null;
                }

                // Tarih formatları
                if (!empty($data['muayene_bitis_tarihi'])) {
                    $data['muayene_bitis_tarihi'] = Date::Ymd($data['muayene_bitis_tarihi']);
                }
                if (!empty($data['sigorta_bitis_tarihi'])) {
                    $data['sigorta_bitis_tarihi'] = Date::Ymd($data['sigorta_bitis_tarihi']);
                }
                if (!empty($data['kasko_bitis_tarihi'])) {
                    $data['kasko_bitis_tarihi'] = Date::Ymd($data['kasko_bitis_tarihi']);
                }

                // İkame araç flag'ini mülkiyet durumuna göre ayarla
                $data['ikame_mi'] = ($data['mulkiyet'] === 'İkame Araç') ? 1 : 0;

                // Boş değerleri null yap
                foreach ($data as $key => $value) {
                    if ($value === '') {
                        $data[$key] = null;
                    }
                }

                // Güncel KM başlangıç KM'den küçük olamaz
                if (isset($data['baslangic_km']) && isset($data['guncel_km'])) {
                    if (intval($data['guncel_km']) < intval($data['baslangic_km'])) {
                        $data['guncel_km'] = $data['baslangic_km'];
                    }
                }

                $kayitliAracId = (int) Security::decrypt($Arac->saveWithAttr($data));

                $SystemLog = new SystemLogModel();
                if ($eskiArac) {
                    $farklar = $AracLog->farklariBul($eskiArac, $data);
                    $islemTuru = $mevcutPasifAracGuncelleniyor ? 'Yeniden Aktifleştirme' : 'Güncelleme';
                    $ozet = $farklar
                        ? count($farklar) . ' alan değiştirildi: ' . implode(', ', array_column($farklar, 'alan'))
                        : 'Kayıt kaydedildi, alan değişikliği yok.';
                    $AracLog->ekle($kayitliAracId, $islemTuru, $ozet, $farklar);
                    $SystemLog->logAction($_SESSION['user_id'] ?? 0, 'Araç Güncelleme', "{$plaka} plakalı araç güncellendi. {$ozet}", SystemLogModel::LEVEL_INFO);
                } else {
                    $AracLog->ekle($kayitliAracId, 'Ekleme', "{$plaka} plakalı araç sisteme eklendi.");
                    $SystemLog->logAction($_SESSION['user_id'] ?? 0, 'Araç Ekleme', "{$plaka} plakalı araç eklendi (Araç ID: {$kayitliAracId}).", SystemLogModel::LEVEL_IMPORTANT);
                }

                $message = $mevcutPasifAracGuncelleniyor
                    ? ((int) ($data['aktif_mi'] ?? 0) === 1
                        ? "Mevcut pasif araç yeniden aktifleştirilerek güncellendi."
                        : "Mevcut pasif araç bilgileri güncellendi.")
                    : ($arac_id > 0 ? "Araç başarıyla güncellendi." : "Araç başarıyla kaydedildi.");
                echo json_encode(['status' => 'success', 'message' => $message, 'data' => ['id' => $kayitliAracId]]);
                break;

            case 'arac-sil':
                $id = intval($_POST['id'] ?? 0);
                $aciklama = trim($_POST['aciklama'] ?? '');
                if ($id <= 0) {
                    throw new Exception("Geçersiz araç ID.");
                }

                if (empty($aciklama)) {
                    throw new Exception("Silme işlemi için açıklama girmek zorunludur.");
                }

                // Silmeden önce araç bilgisini al
                $silinecekArac = $Arac->getById($id);
                if (!$silinecekArac) {
                    throw new Exception("Araç bulunamadı.");
                }

                $pdo = $Arac->getDb();
                $kullaniciId = $_SESSION['user_id'] ?? null;

                $bagimliKayitlar = $Arac->getDeleteDependencyCounts($id);

                $yakitSayisi = (int) ($bagimliKayitlar->yakit_sayisi ?? 0);
                $kmSayisi = (int) ($bagimliKayitlar->km_sayisi ?? 0);
                if ($yakitSayisi > 0 || $kmSayisi > 0) {
                    $engeller = [];
                    if ($yakitSayisi > 0) {
                        $engeller[] = "{$yakitSayisi} yakıt kaydı";
                    }
                    if ($kmSayisi > 0) {
                        $engeller[] = "{$kmSayisi} KM kaydı";
                    }
                    (new SystemLogModel())->logAction(
                        (int) ($kullaniciId ?? 0),
                        'Araç Silme Engellendi',
                        implode("\n", [
                            'Araç ID: ' . $id,
                            'Plaka: ' . ($silinecekArac->plaka ?? 'Bilinmiyor'),
                            'Engel: ' . implode(' ve ', $engeller),
                            'Talep eden kullanıcı ID: ' . (int) ($kullaniciId ?? 0),
                            'IP: ' . ($_SERVER['REMOTE_ADDR'] ?? '-'),
                            'Açıklama: ' . $aciklama,
                        ]),
                        SystemLogModel::LEVEL_IMPORTANT
                    );
                    throw new Exception(
                        ($silinecekArac->plaka ?? 'Bu araç') . ' silinemez; araca ait ' . implode(' ve ', $engeller) . ' bulunuyor.'
                    );
                }

                try {
                    $pdo->beginTransaction();

                    // 1. silen_kullanici sütunu olan tablolar
                    $tablesWithUser = [
                        'arac_zimmetleri',
                        'arac_yakit_kayitlari',
                        'arac_km_kayitlari',
                        'arac_servis_kayitlari',
                        'arac_sigorta_kayitlari',
                        'arac_bakim_kayitlari'
                    ];

                    foreach ($tablesWithUser as $table) {
                        $stmt = $pdo->prepare("UPDATE {$table} SET silinme_tarihi = NOW(), silen_kullanici = ? WHERE arac_id = ? AND silinme_tarihi IS NULL");
                        $stmt->execute([$kullaniciId, $id]);
                    }

                    // 2. En son ana tabloyu sil (araclar tablosunda silen_kullanici yok)
                    $stmtArac = $pdo->prepare("UPDATE araclar SET silinme_tarihi = NOW() WHERE id = ? AND silinme_tarihi IS NULL");
                    $stmtArac->execute([$id]);

                    // Ayrıntılı silme logunu aynı transaction içinde kaydet.
                    $SystemLog = new SystemLogModel();
                    $userId = $_SESSION['user_id'] ?? 0;
                    $plaka = $silinecekArac->plaka ?? 'Bilinmiyor';
                    $logDetayi = implode("\n", [
                        "Araç ID: {$id}",
                        "Plaka: {$plaka}",
                        'Marka/Model: ' . trim(($silinecekArac->marka ?? '-') . ' ' . ($silinecekArac->model ?? '')),
                        'Mülkiyet: ' . ($silinecekArac->mulkiyet ?? '-'),
                        'Departman: ' . ($silinecekArac->departmani ?? '-'),
                        'Aktif: ' . ((int) ($silinecekArac->aktif_mi ?? 0) === 1 ? 'Evet' : 'Hayır'),
                        'İkame: ' . ((int) ($silinecekArac->ikame_mi ?? 0) === 1 ? 'Evet' : 'Hayır'),
                        'Bağlı kayıtlar: zimmet=' . (int) ($bagimliKayitlar->zimmet_sayisi ?? 0)
                            . ', servis=' . (int) ($bagimliKayitlar->servis_sayisi ?? 0)
                            . ', sigorta=' . (int) ($bagimliKayitlar->sigorta_sayisi ?? 0)
                            . ', bakım=' . (int) ($bagimliKayitlar->bakim_sayisi ?? 0)
                            . ", yakıt={$yakitSayisi}, KM={$kmSayisi}",
                        'Silen kullanıcı ID: ' . (int) $userId,
                        'IP: ' . ($_SERVER['REMOTE_ADDR'] ?? '-'),
                        'Açıklama: ' . $aciklama,
                    ]);
                    $SystemLog->logAction($userId, 'Araç Silme', $logDetayi, SystemLogModel::LEVEL_IMPORTANT);
                    $AracLog->ekle($id, 'Silme', 'Araç silindi. Açıklama: ' . $aciklama);

                    $pdo->commit();

                    echo json_encode(['status' => 'success', 'message' => 'Araç başarıyla silindi.']);

                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw new Exception("Araç silinirken bir hata oluştu: " . $e->getMessage());
                }
                break;

            case 'arac-detay':
                $id = intval($_POST['id'] ?? 0);
                $arac = $Arac->getById($id);
                if ($arac) {
                    $arac->muayene_bitis_tarihi = Date::dmY($arac->muayene_bitis_tarihi);
                    $arac->sigorta_bitis_tarihi = Date::dmY($arac->sigorta_bitis_tarihi);
                    $arac->kasko_bitis_tarihi = Date::dmY($arac->kasko_bitis_tarihi);
                    $arac->ruhsat_var = !empty($arac->ruhsat_dosya_adi);
                    $arac->ruhsat_gorsel_id = Security::encrypt($arac->id);
                }

                echo json_encode(['status' => 'success', 'data' => $arac]);
                break;

            case 'arac-islem-gecmisi':
                $aracId = intval($_POST['arac_id'] ?? 0);
                $aracKayit = $aracId > 0 ? $Arac->getById($aracId) : null;
                if (!$aracKayit) {
                    throw new Exception("Araç bulunamadı.");
                }

                $kayitBilgisi = $Arac->getKayitBilgileri([$aracId])[$aracId] ?? null;
                $loglar = array_map(function ($log) {
                    return [
                        'islem_turu' => $log->islem_turu,
                        'aciklama' => $log->aciklama,
                        'degisiklikler' => $log->degisiklikler ? (json_decode($log->degisiklikler, true) ?: []) : [],
                        'kullanici' => $log->kullanici_adi ?: 'Bilinmiyor',
                        'ip' => $log->ip_adresi,
                        'tarih' => date('d.m.Y H:i', strtotime($log->created_at)),
                    ];
                }, $AracLog->aracGecmisi($aracId, (int) $_SESSION['firma_id']));

                echo json_encode([
                    'status' => 'success',
                    'data' => [
                        'plaka' => $aracKayit->plaka,
                        'olusturan' => $kayitBilgisi->olusturan_kullanici_adi ?? null,
                        'olusturma_tarihi' => !empty($aracKayit->olusturma_tarihi) ? date('d.m.Y H:i', strtotime($aracKayit->olusturma_tarihi)) : null,
                        'guncelleyen' => $kayitBilgisi->guncelleyen_kullanici_adi ?? null,
                        'guncelleme_tarihi' => !empty($aracKayit->guncelleme_tarihi) ? date('d.m.Y H:i', strtotime($aracKayit->guncelleme_tarihi)) : null,
                        'loglar' => $loglar,
                    ],
                ], JSON_UNESCAPED_UNICODE);
                break;

            case 'arac-ruhsat-yukle':
                $aracId = intval($_POST['arac_id'] ?? 0);
                if ($aracId <= 0) {
                    throw new Exception("Geçersiz araç. Lütfen önce aracı kaydedin.");
                }

                $mevcutArac = $Arac->getRuhsatSahibiArac($aracId);
                if (!$mevcutArac) {
                    throw new Exception("Araç bulunamadı veya bu işlem için yetkiniz yok.");
                }

                if (!isset($_FILES['ruhsat_dosyasi']) || $_FILES['ruhsat_dosyasi']['error'] !== UPLOAD_ERR_OK) {
                    $uploadErrors = [
                        UPLOAD_ERR_INI_SIZE => 'Dosya boyutu sunucu limitini aşıyor.',
                        UPLOAD_ERR_FORM_SIZE => 'Dosya boyutu form limitini aşıyor.',
                        UPLOAD_ERR_PARTIAL => 'Dosya kısmen yüklendi.',
                        UPLOAD_ERR_NO_FILE => 'Dosya seçilmedi.',
                        UPLOAD_ERR_NO_TMP_DIR => 'Geçici klasör bulunamadı.',
                        UPLOAD_ERR_CANT_WRITE => 'Dosya yazılamadı.',
                        UPLOAD_ERR_EXTENSION => 'Dosya uzantısı engellendi.'
                    ];
                    $errorCode = $_FILES['ruhsat_dosyasi']['error'] ?? UPLOAD_ERR_NO_FILE;
                    throw new Exception($uploadErrors[$errorCode] ?? 'Dosya yükleme hatası.');
                }

                $file = $_FILES['ruhsat_dosyasi'];

                $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'application/pdf'];
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mimeType = finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);

                if (!in_array($mimeType, $allowedTypes)) {
                    throw new Exception('Bu dosya türü desteklenmiyor. Desteklenen türler: JPG, PNG, WEBP, PDF.');
                }

                $maxSize = 8 * 1024 * 1024;
                if ($file['size'] > $maxSize) {
                    throw new Exception('Dosya boyutu 8MB\'ı geçemez.');
                }

                $ruhsatDir = dirname(__DIR__, 2) . '/files/arac_ruhsat/' . $aracId . '/';
                if (!is_dir($ruhsatDir)) {
                    mkdir($ruhsatDir, 0755, true);
                }

                $binaryData = file_get_contents($file['tmp_name']);
                if ($binaryData === false) {
                    throw new Exception('Dosya okunamadı.');
                }

                $sifreliVeri = Security::encryptFile($binaryData);
                $yeniDosyaAdi = bin2hex(random_bytes(16)) . '.enc';
                $hedefYol = $ruhsatDir . $yeniDosyaAdi;

                if (file_put_contents($hedefYol, $sifreliVeri) === false) {
                    throw new Exception('Şifreli dosya kaydedilemedi.');
                }

                // Eski ruhsat dosyasını temizle
                if (!empty($mevcutArac->ruhsat_dosya_adi)) {
                    $eskiYol = $ruhsatDir . $mevcutArac->ruhsat_dosya_adi;
                    if (is_file($eskiYol)) {
                        unlink($eskiYol);
                    }
                }

                $yukleyenId = $_SESSION['user_id'] ?? null;
                $Arac->updateRuhsatBilgisi($aracId, $yeniDosyaAdi, $file['name'], $mimeType, $file['size'], $yukleyenId);

                $SystemLog = new SystemLogModel();
                $SystemLog->logAction($yukleyenId ?? 0, 'Araç Ruhsat Yükleme', "{$mevcutArac->plaka} plakalı araç için ruhsat görseli yüklendi.", SystemLogModel::LEVEL_IMPORTANT);
                $AracLog->ekle($aracId, 'Ruhsat Yükleme', 'Ruhsat görseli yüklendi: ' . $file['name']);

                echo json_encode([
                    'status' => 'success',
                    'message' => 'Ruhsat görseli şifrelenerek kaydedildi.',
                    'data' => [
                        'ruhsat_orijinal_ad' => $file['name'],
                        'ruhsat_mime_tipi' => $mimeType,
                        'ruhsat_boyutu' => $file['size'],
                        'ruhsat_gorsel_id' => Security::encrypt($aracId)
                    ]
                ]);
                break;

            case 'arac-ruhsat-sil':
                $aracId = intval($_POST['arac_id'] ?? 0);
                if ($aracId <= 0) {
                    throw new Exception("Geçersiz araç.");
                }

                $mevcutArac = $Arac->getRuhsatSahibiArac($aracId);
                if (!$mevcutArac) {
                    throw new Exception("Araç bulunamadı veya bu işlem için yetkiniz yok.");
                }

                if (empty($mevcutArac->ruhsat_dosya_adi)) {
                    throw new Exception("Kayıtlı bir ruhsat görseli bulunamadı.");
                }

                $ruhsatYolu = dirname(__DIR__, 2) . '/files/arac_ruhsat/' . $aracId . '/' . $mevcutArac->ruhsat_dosya_adi;
                if (is_file($ruhsatYolu)) {
                    unlink($ruhsatYolu);
                }

                $Arac->clearRuhsatBilgisi($aracId);

                $kullaniciId = $_SESSION['user_id'] ?? 0;
                $SystemLog = new SystemLogModel();
                $SystemLog->logAction($kullaniciId, 'Araç Ruhsat Silme', "{$mevcutArac->plaka} plakalı araca ait ruhsat görseli silindi.", SystemLogModel::LEVEL_IMPORTANT);
                $AracLog->ekle($aracId, 'Ruhsat Silme', 'Ruhsat görseli silindi.');

                echo json_encode(['status' => 'success', 'message' => 'Ruhsat görseli silindi.']);
                break;

            case 'arac-ruhsat-paylas':
                $aracId = (int) Security::decrypt((string) ($_POST['id'] ?? ''));
                $mevcutArac = $aracId > 0 ? $Arac->getRuhsatSahibiArac($aracId) : null;
                if (!$mevcutArac || empty($mevcutArac->ruhsat_dosya_adi)) {
                    throw new Exception("Kayıtlı bir ruhsat görseli bulunamadı.");
                }

                $kullaniciId = (int) ($_SESSION['user_id'] ?? 0);
                try {
                    $paylasim = (new AracRuhsatPaylasimModel())->olustur((int) $mevcutArac->firma_id, $aracId, $mevcutArac->ruhsat_dosya_adi, $kullaniciId);
                } catch (\Throwable $e) {
                    error_log('Ruhsat paylaşım bağlantısı oluşturulamadı: ' . $e->getMessage());
                    throw new Exception("Paylaşım bağlantısı oluşturulamadı.");
                }

                $bitis = date('d.m.Y H:i', strtotime($paylasim['bitis_tarihi']));
                (new SystemLogModel())->logAction($kullaniciId, 'Araç Ruhsat Paylaşma', "{$mevcutArac->plaka} plakalı araç için ruhsat paylaşım bağlantısı #{$paylasim['id']} oluşturuldu. Son geçerlilik: {$bitis}", SystemLogModel::LEVEL_IMPORTANT);

                echo json_encode([
                    'status' => 'success',
                    'data' => [
                        'id' => Security::encrypt($paylasim['id']),
                        'url' => DosyaYonetimiService::paylasimUrl($paylasim['token'], 'ruhsat-paylas.php'),
                        'plaka' => $mevcutArac->plaka,
                        'bitis' => $bitis,
                    ],
                ], JSON_UNESCAPED_UNICODE);
                break;

            case 'arac-ruhsat-paylasim-iptal':
                $paylasimId = (int) Security::decrypt((string) ($_POST['id'] ?? ''));
                try {
                    $iptal = $paylasimId > 0 ? (new AracRuhsatPaylasimModel())->iptalEt($paylasimId, (int) $_SESSION['firma_id']) : null;
                } catch (\Throwable $e) {
                    error_log('Ruhsat paylaşım bağlantısı iptal edilemedi: ' . $e->getMessage());
                    throw new Exception("Bağlantı iptal edilemedi.");
                }
                if (!$iptal) {
                    throw new Exception("Paylaşım bağlantısı bulunamadı.");
                }

                (new SystemLogModel())->logAction((int) ($_SESSION['user_id'] ?? 0), 'Araç Ruhsat Paylaşım İptali', "{$iptal->plaka} plakalı aracın ruhsat paylaşım bağlantısı #{$iptal->id} iptal edildi.", SystemLogModel::LEVEL_IMPORTANT);

                echo json_encode(['status' => 'success', 'message' => 'Bağlantı iptal edildi.'], JSON_UNESCAPED_UNICODE);
                break;

            case 'arac-police-listele':
                $aracId = intval($_POST['arac_id'] ?? 0);
                if ($aracId <= 0 || !$Arac->getRuhsatSahibiArac($aracId)) {
                    throw new Exception("Araç bulunamadı veya bu işlem için yetkiniz yok.");
                }

                $data = array_map(function ($p) {
                    return [
                        'id' => Security::encrypt($p->id),
                        'police_turu' => $p->police_turu,
                        'sirket_adi' => $p->sirket_adi,
                        'police_no' => $p->police_no,
                        'baslangic_tarihi' => $p->baslangic_tarihi ? Date::dmY($p->baslangic_tarihi) : null,
                        'bitis_tarihi' => $p->bitis_tarihi ? Date::dmY($p->bitis_tarihi) : null,
                        'gecerli' => $p->bitis_tarihi ? $p->bitis_tarihi >= date('Y-m-d') : null,
                        'prim_tutari' => $p->prim_tutari,
                        'dosya_var' => !empty($p->dosya_adi),
                        'orijinal_ad' => $p->orijinal_ad,
                        'is_pdf' => $p->mime_tipi === 'application/pdf',
                        'boyutu' => $p->boyutu,
                    ];
                }, $Police->getByArac($aracId));

                echo json_encode(['status' => 'success', 'data' => $data], JSON_UNESCAPED_UNICODE);
                break;

            case 'arac-police-kaydet':
                $aracId = intval($_POST['arac_id'] ?? 0);
                $mevcutArac = $aracId > 0 ? $Arac->getRuhsatSahibiArac($aracId) : null;
                if (!$mevcutArac) {
                    throw new Exception("Araç bulunamadı. Poliçe eklemek için önce aracı kaydedin.");
                }

                $tur = $_POST['police_turu'] ?? '';
                if (!in_array($tur, AracPoliceModel::TURLER, true)) {
                    throw new Exception("Geçersiz poliçe türü.");
                }

                $tarihCoz = function ($deger) {
                    $deger = trim((string) $deger);
                    if ($deger === '') {
                        return null;
                    }
                    $dt = \DateTime::createFromFormat('d.m.Y', $deger);
                    if (!$dt || $dt->format('d.m.Y') !== $deger) {
                        throw new Exception("Tarih formatı geçersiz: $deger");
                    }
                    return $dt->format('Y-m-d');
                };

                $baslangic = $tarihCoz($_POST['baslangic_tarihi'] ?? '');
                $bitis = $tarihCoz($_POST['bitis_tarihi'] ?? '');
                if (!$bitis) {
                    throw new Exception("Belge bitiş tarihi zorunludur.");
                }
                if ($baslangic && $baslangic > $bitis) {
                    throw new Exception("Başlangıç tarihi bitiş tarihinden sonra olamaz.");
                }

                $prim = trim((string) ($_POST['prim_tutari'] ?? ''));
                if ($prim !== '') {
                    $prim = str_replace(['.', ','], ['', '.'], $prim);
                    if (!is_numeric($prim) || $prim < 0) {
                        throw new Exception("Prim tutarı geçersiz.");
                    }
                    $prim = round((float) $prim, 2);
                } else {
                    $prim = null;
                }

                $dosyaAdi = $orijinalAd = $mimeType = $boyut = null;
                $dosyaYolu = null;
                if (isset($_FILES['police_dosyasi']) && $_FILES['police_dosyasi']['error'] !== UPLOAD_ERR_NO_FILE) {
                    $file = $_FILES['police_dosyasi'];
                    if ($file['error'] !== UPLOAD_ERR_OK) {
                        throw new Exception('Dosya yüklenemedi. Dosya boyutunu kontrol edin.');
                    }

                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $mimeType = finfo_file($finfo, $file['tmp_name']);
                    finfo_close($finfo);
                    if (!in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)) {
                        throw new Exception('Bu dosya türü desteklenmiyor. Desteklenen türler: JPG, PNG, WEBP, PDF.');
                    }
                    if ($file['size'] > 8 * 1024 * 1024) {
                        throw new Exception('Dosya boyutu 8MB\'ı geçemez.');
                    }

                    $binaryData = file_get_contents($file['tmp_name']);
                    if ($binaryData === false) {
                        throw new Exception('Dosya okunamadı.');
                    }

                    $policeDir = dirname(__DIR__, 2) . '/files/arac_police/' . $aracId . '/';
                    if (!is_dir($policeDir)) {
                        mkdir($policeDir, 0755, true);
                    }
                    $dosyaAdi = bin2hex(random_bytes(16)) . '.enc';
                    $dosyaYolu = $policeDir . $dosyaAdi;
                    if (file_put_contents($dosyaYolu, Security::encryptFile($binaryData)) === false) {
                        throw new Exception('Şifreli dosya kaydedilemedi.');
                    }
                    $orijinalAd = mb_substr($file['name'], 0, 255);
                    $boyut = $file['size'];
                }

                $yukleyenId = $_SESSION['user_id'] ?? null;
                try {
                    $policeId = $Police->addPolice($aracId, [
                        'police_turu' => $tur,
                        'sirket_adi' => trim($_POST['sirket_adi'] ?? '') ?: null,
                        'police_no' => trim($_POST['police_no'] ?? '') ?: null,
                        'baslangic_tarihi' => $baslangic,
                        'bitis_tarihi' => $bitis,
                        'prim_tutari' => $prim,
                        'dosya_adi' => $dosyaAdi,
                        'orijinal_ad' => $orijinalAd,
                        'mime_tipi' => $mimeType,
                        'boyutu' => $boyut,
                        'yukleyen_id' => $yukleyenId,
                    ]);
                } catch (\Throwable $e) {
                    if ($dosyaYolu && is_file($dosyaYolu)) {
                        unlink($dosyaYolu);
                    }
                    throw $e;
                }

                $enGec = $Police->enGecBitis($aracId, $tur);
                $guncelTarih = null;
                if ($enGec) {
                    $Arac->updateEvrakBitis($aracId, $tur, $enGec);
                    $guncelTarih = Date::dmY($enGec);
                }

                $turAdi = AracPoliceModel::TUR_ADLARI[$tur];
                $SystemLog = new SystemLogModel();
                $SystemLog->logAction($yukleyenId ?? 0, "Araç $turAdi Poliçesi Ekleme", "{$mevcutArac->plaka} plakalı araca $turAdi poliçesi eklendi (Bitiş: " . Date::dmY($bitis) . ").", SystemLogModel::LEVEL_IMPORTANT);
                $AracLog->ekle($aracId, "$turAdi Poliçesi Ekleme", "$turAdi poliçesi eklendi. Bitiş: " . Date::dmY($bitis));

                echo json_encode([
                    'status' => 'success',
                    'message' => "$turAdi poliçesi kaydedildi.",
                    'data' => ['police_turu' => $tur, 'bitis_tarihi' => $guncelTarih]
                ]);
                break;

            case 'arac-police-sil':
                $policeId = $_POST['id'] ?? '';
                if (!is_numeric($policeId)) {
                    $policeId = Security::decrypt($policeId);
                }
                $police = is_numeric($policeId) ? $Police->getById((int) $policeId) : null;
                if (!$police) {
                    throw new Exception("Poliçe bulunamadı.");
                }

                $Police->policeSil((int) $police->id);

                $yeniBitis = $Police->enGecBitis((int) $police->arac_id, $police->police_turu);
                if ($yeniBitis) {
                    $Arac->updateEvrakBitis((int) $police->arac_id, $police->police_turu, $yeniBitis);
                }

                $turAdi = AracPoliceModel::TUR_ADLARI[$police->police_turu] ?? 'Sigorta';
                $kullaniciId = $_SESSION['user_id'] ?? 0;
                $SystemLog = new SystemLogModel();
                $SystemLog->logAction($kullaniciId, "Araç $turAdi Poliçesi Silme", "Araç (#{$police->arac_id}) $turAdi poliçesi silindi.", SystemLogModel::LEVEL_IMPORTANT);
                $AracLog->ekle((int) $police->arac_id, "$turAdi Poliçesi Silme", "$turAdi poliçesi silindi. Poliçe no: " . ($police->police_no ?: '-'));

                echo json_encode(['status' => 'success', 'message' => 'Poliçe silindi.', 'data' => ['bitis_tarihi' => $yeniBitis ? Date::dmY($yeniBitis) : null, 'police_turu' => $police->police_turu]]);
                break;

            case 'arac-listesi':
                $araclar = $Arac->getForSelect($_POST['search'] ?? '');
                echo json_encode(['results' => $araclar]);
                break;

            case 'arac-excel-aktar':
                require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
                
                $filter = $_GET['filter'] ?? null;

                if ($filter === 'muayene') {
                    $araclar = $Arac->getMuayeneBitenler();
                } elseif ($filter === 'muayene_yaklasan') {
                    $araclar = $Arac->getMuayeneYaklasanlar(30);
                } elseif ($filter === 'sigorta') {
                    $araclar = $Arac->getSigortaBitenler();
                } elseif ($filter === 'sigorta_yaklasan') {
                    $araclar = $Arac->getSigortaYaklasanlar(30);
                } elseif ($filter === 'kasko') {
                    $araclar = $Arac->getKaskoBitenler();
                } elseif ($filter === 'kasko_yaklasan') {
                    $araclar = $Arac->getKaskoYaklasanlar(30);
                } elseif ($filter === 'zimmetli') {
                    $araclar = $Arac->getZimmetliAraclar();
                } elseif ($filter === 'bosta') {
                    $araclar = $Arac->getBostaAraclar();
                } elseif ($filter === 'serviste') {
                    $araclar = $Arac->getServistekiAraclar();
                } elseif ($filter === 'ikame') {
                    $araclar = $Arac->getIkameAraclar();
                } else {
                    $araclar = $Arac->all();
                }

                $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
                $sheet = $spreadsheet->getActiveSheet();
                $sheet->setTitle('Araç Listesi');

                $headerStyle = [
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '556EE6']],
                    'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, 'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER],
                    'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]
                ];

                $headers = [
                    'A' => 'SIRA', 'B' => 'TİP', 'C' => 'PLAKA', 'D' => 'MARKA', 'E' => 'MODEL', 
                    'F' => 'DEPARTMAN', 'G' => 'MÜLKİYET', 'H' => 'ZİMMETLİ PERSONEL', 'I' => 'DURUM', 
                    'J' => 'YAKIT', 'K' => 'GÜNCEL KM', 'L' => 'MUAYENE BİTİŞ', 'M' => 'SİGORTA BİTİŞ', 'N' => 'KASKO BİTİŞ'
                ];

                foreach ($headers as $col => $title) {
                    $sheet->setCellValue($col . '1', $title);
                    $sheet->getColumnDimension($col)->setAutoSize(true);
                }
                
                $sheet->getStyle('A1:N1')->applyFromArray($headerStyle);
                $sheet->getRowDimension(1)->setRowHeight(25);

                $row = 2;
                $i = 1;
                
                $tipLabels = [
                    'binek' => 'Binek', 'kamyonet' => 'Kamyonet', 'kamyon' => 'Kamyon',
                    'minibus' => 'Minibüs', 'otobus' => 'Otobüs', 'motosiklet' => 'Motosiklet',
                    'diger' => 'Diğer', 'ikame' => 'İkame'
                ];

                $yakitLabels = [
                    'benzin' => 'Benzin', 'dizel' => 'Dizel', 'lpg' => 'LPG',
                    'elektrik' => 'Elektrik', 'hibrit' => 'Hibrit'
                ];

                foreach ($araclar as $arac) {
                    $sheet->setCellValue('A' . $row, $i++);
                    $sheet->setCellValue('B' . $row, $tipLabels[$arac->arac_tipi] ?? '-');
                    $sheet->setCellValue('C' . $row, $arac->plaka);
                    $sheet->setCellValue('D' . $row, $arac->marka ?? '-');
                    $sheet->setCellValue('E' . $row, $arac->model ?? '-');
                    $sheet->setCellValue('F' . $row, $arac->departmani ?: '-');
                    $sheet->setCellValue('G' . $row, $arac->mulkiyet ?: '-');
                    $sheet->setCellValue('H' . $row, $arac->zimmetli_personel_adi ?: 'Boşta');
                    
                    if ($arac->serviste_mi) {
                        $durum = 'Serviste';
                    } else {
                        $durum = $arac->aktif_mi ? 'Aktif' : 'Pasif';
                    }
                    $sheet->setCellValue('I' . $row, $durum);
                    
                    $sheet->setCellValue('J' . $row, $yakitLabels[$arac->yakit_tipi] ?? '-');
                    $sheet->setCellValue('K' . $row, $arac->guncel_km ?? 0);
                    $sheet->getStyle('K' . $row)->getNumberFormat()->setFormatCode('#,##0');
                    
                    $sheet->setCellValue('L' . $row, $arac->muayene_bitis_tarihi ? date('d.m.Y', strtotime($arac->muayene_bitis_tarihi)) : '-');
                    $sheet->setCellValue('M' . $row, $arac->sigorta_bitis_tarihi ? date('d.m.Y', strtotime($arac->sigorta_bitis_tarihi)) : '-');
                    $sheet->setCellValue('N' . $row, $arac->kasko_bitis_tarihi ? date('d.m.Y', strtotime($arac->kasko_bitis_tarihi)) : '-');
                    
                    $row++;
                }

                $sheet->getStyle('A2:N' . ($row - 1))->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]],
                    'alignment' => ['vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER]
                ]);

                $filename = 'Arac_Listesi_' . date('Ymd_His') . '.xlsx';
                
                // Clear any previous output that might corrupt the Excel file
                if (ob_get_length()) ob_clean();
                
                header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                header('Content-Disposition: attachment;filename="' . $filename . '"');
                header('Cache-Control: max-age=0');
                
                $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
                $writer->save('php://output');
                exit;

            // =============================================
            // ZİMMET İŞLEMLERİ
            // =============================================
            case 'zimmet-ver':
                $arac_id = intval($_POST['arac_id'] ?? 0);
                $personel_id = intval($_POST['personel_id'] ?? 0);
                $zimmet_tarihi = $_POST['zimmet_tarihi'] ?? date('Y-m-d');
                $teslim_km = intval($_POST['teslim_km'] ?? 0);
                $notlar = $_POST['notlar'] ?? null;

                if ($arac_id <= 0 || $personel_id <= 0) {
                    throw new Exception("Araç ve personel seçimi zorunludur.");
                }

                // Araç aktif zimmet kontrolü
                $aktifZimmetArac = $Zimmet->getAktifZimmetByArac($arac_id);
                if ($aktifZimmetArac) {
                    $personelIsim = $aktifZimmetArac->personel_adi ?? 'Bilinmeyen Personel';
                    throw new Exception("Bu araç zaten {$personelIsim} adlı personele zimmetli. Önce iade alınmalı.");
                }

                $data = [
                    'firma_id' => $_SESSION['firma_id'] ?? 0,
                    'arac_id' => $arac_id,
                    'personel_id' => $personel_id,
                    'zimmet_tarihi' => Date::Ymd($zimmet_tarihi),
                    'teslim_km' => $teslim_km,
                    'notlar' => $notlar,
                    'durum' => 'aktif',
                    'olusturan_kullanici_id' => $_SESSION['user_id'] ?? null
                ];

                // firma_id hala 0 ise veya boşsa bir şekilde session'dan tekrar almayı dene veya hata ver
                if (empty($data['firma_id'])) {
                    $data['firma_id'] = $_SESSION['firma_id'] ?? 0;
                }

                $encZimmetId = $Zimmet->saveWithAttr($data);
                $yeniZimmetId = (int) Security::decrypt($encZimmetId);

                // Araç KM güncelle
                if ($teslim_km > 0) {
                    $Arac->updateKm($arac_id, $teslim_km);
                }

                // Teslim fotoğraflarını şifreleyerek kaydet
                $fotoSayisi = 0;
                if ($yeniZimmetId > 0) {
                    $fotoSayisi = $zimmetFotoIsle($yeniZimmetId, 'teslim_fotograflari', 'teslim');
                }

                $zimmetPersonelAdi = $Zimmet->getAktifZimmetByArac($arac_id)->personel_adi ?? ('Personel #' . $personel_id);
                $AracLog->ekle($arac_id, 'Zimmet Verme', "{$zimmetPersonelAdi} adlı personele zimmetlendi. Tarih: " . date('d.m.Y', strtotime($data['zimmet_tarihi'])) . ", Teslim KM: {$teslim_km}");
                (new SystemLogModel())->logAction($_SESSION['user_id'] ?? 0, 'Araç Zimmet Verme', "Araç ID: {$arac_id}, {$zimmetPersonelAdi} adlı personele zimmetlendi (Zimmet ID: {$yeniZimmetId}).", SystemLogModel::LEVEL_INFO);

                $mesaj = 'Araç başarıyla zimmetlendi.';
                if ($fotoSayisi > 0) {
                    $mesaj .= " {$fotoSayisi} teslim fotoğrafı şifreli olarak kaydedildi.";
                }

                echo json_encode(['status' => 'success', 'message' => $mesaj]);
                break;

            case 'zimmet-iade':
                $zimmet_id = intval($_POST['zimmet_id'] ?? 0);
                $iade_km = intval($_POST['iade_km'] ?? 0);
                $iade_tarihi = $_POST['iade_tarihi'] ?? date('Y-m-d');
                $notlar = $_POST['notlar'] ?? null;

                if ($zimmet_id <= 0) {
                    throw new Exception("Geçersiz zimmet ID.");
                }

                $iade_tarihi = Date::Ymd($iade_tarihi);

                // Firma bazlı yetki kontrolü
                $zimmetSahiplik = $Zimmet->find($zimmet_id);
                if (!$zimmetSahiplik || (int) $zimmetSahiplik->firma_id !== (int) ($_SESSION['firma_id'] ?? 0)) {
                    throw new Exception("Zimmet bulunamadı veya bu işlem için yetkiniz yok.");
                }

                // Zimmet iade işlemini yap
                $Zimmet->iadeEt($zimmet_id, $iade_km, $notlar, $iade_tarihi);

                $kapatilanDevir = $ZimmetDevir->aktifDevirleriKapat(
                    ZimmetDevirModel::TUR_ARAC,
                    $zimmet_id,
                    $iade_tarihi . ' ' . date('H:i:s'),
                    $iade_km > 0 ? $iade_km : null,
                    'Asıl zimmetin iadesi ile kapatıldı.'
                );

                // İade fotoğraflarını şifreleyerek kaydet
                $iadeFotoSayisi = $zimmetFotoIsle($zimmet_id, 'iade_fotograflari', 'iade');

                // Araç KM güncelle ve Mülkiyet Kontrolü
                $zimmetBilgi = $Zimmet->find($zimmet_id);
                if ($zimmetBilgi) {
                    if ($iade_km > 0) {
                        $Arac->updateKm($zimmetBilgi->arac_id, $iade_km);
                    }

                    // Eğer mülkiyet durumu 'Personel Aracı' ise aracı pasif yap
                    $aracData = $Arac->find($zimmetBilgi->arac_id);
                    if ($aracData && $aracData->mulkiyet === 'Personel Aracı') {
                        $Arac->saveWithAttr([
                            'id' => $aracData->id,
                            'aktif_mi' => 0
                        ]);
                    }
                }

                if ($zimmetBilgi) {
                    $AracLog->ekle((int) $zimmetBilgi->arac_id, 'Zimmet İade', "Zimmet (#{$zimmet_id}) iade alındı. Tarih: " . date('d.m.Y', strtotime($iade_tarihi)) . ", İade KM: {$iade_km}");
                    if ($kapatilanDevir > 0) {
                        $AracLog->ekle((int) $zimmetBilgi->arac_id, 'Geçici Teslim Kapatma', "Zimmet (#{$zimmet_id}) iadesi ile aktif geçici teslim kaydı kapatıldı.");
                    }
                    (new SystemLogModel())->logAction($_SESSION['user_id'] ?? 0, 'Araç Zimmet İade', "Araç ID: {$zimmetBilgi->arac_id}, zimmet (#{$zimmet_id}) iade alındı.", SystemLogModel::LEVEL_INFO);
                }

                $iadeMesaj = 'Araç iadesi başarıyla tamamlandı.';
                if ($iadeFotoSayisi > 0) {
                    $iadeMesaj .= " {$iadeFotoSayisi} iade fotoğrafı şifreli olarak kaydedildi.";
                }

                echo json_encode(['status' => 'success', 'message' => $iadeMesaj]);
                break;

            case 'zimmet-foto-listele':
                $zimmet_id = intval($_POST['zimmet_id'] ?? 0);
                if ($zimmet_id <= 0) {
                    throw new Exception("Geçersiz zimmet ID.");
                }

                $fotolar = $ZimmetFoto->getByZimmet($zimmet_id);
                $ZimmetFoto->gruplaFotolar($fotolar);
                $data = [];
                foreach ($fotolar as $foto) {
                    $data[] = [
                        'id' => Security::encrypt($foto->id),
                        'grup' => $foto->grup,
                        'foto_turu' => $foto->foto_turu,
                        'orijinal_ad' => $foto->orijinal_ad,
                        'mime_tipi' => $foto->mime_tipi,
                        'boyutu' => $foto->boyutu,
                        'is_pdf' => ($foto->mime_tipi === 'application/pdf')
                    ];
                }

                echo json_encode(['status' => 'success', 'data' => $data]);
                break;

            case 'zimmet-foto-sil':
                $fotoId = $_POST['id'] ?? '';
                if (!is_numeric($fotoId)) {
                    $fotoId = Security::decrypt($fotoId);
                }
                $fotoId = (int) $fotoId;
                if ($fotoId <= 0) {
                    throw new Exception("Geçersiz fotoğraf ID.");
                }

                $foto = $ZimmetFoto->getById($fotoId);
                if (!$foto) {
                    throw new Exception("Fotoğraf bulunamadı veya bu işlem için yetkiniz yok.");
                }

                $fotoYolu = dirname(__DIR__, 2) . '/files/arac_zimmet_foto/' . $foto->zimmet_id . '/' . $foto->dosya_adi;
                if (is_file($fotoYolu)) {
                    unlink($fotoYolu);
                }

                $ZimmetFoto->softDeleteFoto($fotoId);

                $SystemLog = new SystemLogModel();
                $SystemLog->logAction($_SESSION['user_id'] ?? 0, 'Zimmet Fotoğraf Silme', "Zimmet (#{$foto->zimmet_id}) için bir {$foto->foto_turu} fotoğrafı silindi.", SystemLogModel::LEVEL_IMPORTANT);

                echo json_encode(['status' => 'success', 'message' => 'Fotoğraf silindi.']);
                break;

            case 'zimmet-listesi':
                $zimmetler = $Zimmet->all();
                $aktifDevirler = $ZimmetDevir->getAktifDevirHaritasi(ZimmetDevirModel::TUR_ARAC);
                $bekleyenTalepler = $ZimmetDevir->getBekleyenTalepHaritasi(ZimmetDevirModel::TUR_ARAC);
                foreach ($zimmetler as $z) {
                    $bekleyen = $z->durum === 'aktif' ? ($bekleyenTalepler[(int) $z->id] ?? null) : null;
                    $z->bekleyen_talep_alan_adi = $bekleyen->alan_personel_adi ?? null;
                    $devir = $z->durum === 'aktif' ? ($aktifDevirler[(int) $z->id] ?? null) : null;
                    $z->gecici_devir_id = $devir ? (int) $devir->id : null;
                    $z->gecici_devir_alan_adi = $devir->alan_personel_adi ?? null;
                    $z->gecici_devir_teslim_tarihi = $devir ? date('d.m.Y H:i', strtotime($devir->teslim_tarihi)) : null;
                    $z->gecici_devir_planlanan_iade = ($devir && $devir->planlanan_iade_tarihi) ? Date::dmY($devir->planlanan_iade_tarihi) : null;
                    $z->gecici_devir_teslim_km = $devir->teslim_sayac ?? null;
                    $z->kullanan_personel_id = $devir ? (int) $devir->alan_personel_id : (int) $z->personel_id;
                }
                echo json_encode(['status' => 'success', 'data' => $zimmetler]);
                break;

            case 'zimmet-gecmisi':
                $arac_id = intval($_POST['arac_id'] ?? 0);
                if ($arac_id <= 0) {
                    throw new Exception("Araç ID geçersiz.");
                }
                $gecmis = $Zimmet->getByArac($arac_id);
                // Tarihi formatlayalim
                foreach($gecmis as $g) {
                    $g->zimmet_tarihi_fmt = Date::dmY($g->zimmet_tarihi);
                    $g->iade_tarihi_fmt = $g->iade_tarihi ? Date::dmY($g->iade_tarihi) : '-';
                    $g->olusturma_tarihi_fmt = isset($g->olusturma_tarihi) ? date('d.m.Y H:i', strtotime($g->olusturma_tarihi)) : '-';
                    
                    $fotolar = $ZimmetFoto->getByZimmet($g->id);
                    $g->foto_gruplari = $ZimmetFoto->gruplaFotolar($fotolar);
                    $g->fotolar = [];
                    foreach ($fotolar as $foto) {
                        $g->fotolar[] = [
                            'id' => Security::encrypt($foto->id),
                            'grup' => $foto->grup,
                            'foto_turu' => $foto->foto_turu,
                            'orijinal_ad' => $foto->orijinal_ad,
                            'mime_tipi' => $foto->mime_tipi,
                            'is_pdf' => ($foto->mime_tipi === 'application/pdf')
                        ];
                    }
                    $g->foto_sayisi = count($g->fotolar);
                }
                echo json_encode(['status' => 'success', 'data' => $gecmis]);
                break;

            case 'arac-zimmet-detay-get':
                $zimmet_id = intval($_POST['zimmet_id'] ?? 0);
                if ($zimmet_id <= 0) {
                    throw new Exception("Geçersiz zimmet ID.");
                }

                $zimmet = $Zimmet->find($zimmet_id);
                if (!$zimmet || (int) $zimmet->firma_id !== (int) ($_SESSION['firma_id'] ?? 0)) {
                    throw new Exception("Zimmet kaydı bulunamadı veya yetkiniz yok.");
                }

                $arac = $Arac->find($zimmet->arac_id);
                $personelModel = new \App\Model\PersonelModel();
                $personel = $personelModel->find($zimmet->personel_id);
                $fotolar = $ZimmetFoto->getByZimmet($zimmet_id);

                $fotoList = [];
                foreach ($fotolar as $foto) {
                    $fotoList[] = [
                        'id' => Security::encrypt($foto->id),
                        'raw_id' => $foto->id,
                        'foto_turu' => $foto->foto_turu,
                        'orijinal_ad' => $foto->orijinal_ad,
                        'mime_tipi' => $foto->mime_tipi,
                        'is_pdf' => ($foto->mime_tipi === 'application/pdf')
                    ];
                }

                echo json_encode([
                    'status' => 'success',
                    'data' => [
                        'zimmet' => $zimmet,
                        'plaka' => $arac->plaka ?? '-',
                        'personel_adi' => $personel->adi_soyadi ?? '-',
                        'zimmet_tarihi_fmt' => Date::dmY($zimmet->zimmet_tarihi),
                        'iade_tarihi_fmt' => $zimmet->iade_tarihi ? Date::dmY($zimmet->iade_tarihi) : '',
                        'durum_badge' => ($zimmet->durum === 'aktif') ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-secondary">İade Edildi</span>',
                        'is_iade' => ($zimmet->durum !== 'aktif') ? 1 : 0,
                        'fotolar' => $fotoList
                    ]
                ]);
                break;

            case 'arac-zimmet-guncelle':
                $zimmet_id = intval($_POST['zimmet_id'] ?? 0);
                if ($zimmet_id <= 0) {
                    throw new Exception("Geçersiz zimmet ID.");
                }

                $zimmet = $Zimmet->find($zimmet_id);
                if (!$zimmet || (int) $zimmet->firma_id !== (int) ($_SESSION['firma_id'] ?? 0)) {
                    throw new Exception("Zimmet kaydı bulunamadı veya yetkiniz yok.");
                }

                $zimmet_tarihi = $_POST['zimmet_tarihi'] ?? '';
                $teslim_km = !empty($_POST['teslim_km']) ? intval($_POST['teslim_km']) : null;
                $iade_tarihi = !empty($_POST['iade_tarihi']) ? Date::Ymd($_POST['iade_tarihi']) : null;
                $iade_km = !empty($_POST['iade_km']) ? intval($_POST['iade_km']) : null;
                $notlar = trim($_POST['notlar'] ?? '');

                $dbModel = new \App\Model\Model('arac_zimmetleri');
                $db = $dbModel->getDb();
                $updateSql = $db->prepare("
                    UPDATE arac_zimmetleri
                    SET zimmet_tarihi = :zimmet_tarihi,
                        teslim_km = :teslim_km,
                        iade_tarihi = :iade_tarihi,
                        iade_km = :iade_km,
                        notlar = :notlar,
                        guncelleme_tarihi = NOW()
                    WHERE id = :id AND firma_id = :firma_id
                ");
                $updateSql->execute([
                    'zimmet_tarihi' => Date::Ymd($zimmet_tarihi),
                    'teslim_km' => $teslim_km,
                    'iade_tarihi' => $iade_tarihi,
                    'iade_km' => $iade_km,
                    'notlar' => $notlar,
                    'id' => $zimmet_id,
                    'firma_id' => $_SESSION['firma_id']
                ]);

                $fotoMesaj = "";
                if (isset($_FILES['teslim_fotograflari']) && !empty($_FILES['teslim_fotograflari']['name'][0])) {
                    $tSayisi = $zimmetFotoIsle($zimmet_id, 'teslim_fotograflari', 'teslim');
                    if ($tSayisi > 0) {
                        $fotoMesaj .= " {$tSayisi} adet teslim fotoğrafı yüklendi.";
                    }
                }

                if (isset($_FILES['iade_fotograflari']) && !empty($_FILES['iade_fotograflari']['name'][0])) {
                    $iSayisi = $zimmetFotoIsle($zimmet_id, 'iade_fotograflari', 'iade');
                    if ($iSayisi > 0) {
                        $fotoMesaj .= " {$iSayisi} adet iade fotoğrafı yüklendi.";
                    }
                }

                $SystemLog = new SystemLogModel();
                $SystemLog->logAction($_SESSION['user_id'] ?? 0, 'Araç Zimmet Güncelleme', "Araç zimmet (#{$zimmet_id}) bilgileri güncellendi." . $fotoMesaj, SystemLogModel::LEVEL_IMPORTANT);

                echo json_encode(['status' => 'success', 'message' => 'Araç zimmet kaydı başarıyla güncellendi.' . $fotoMesaj]);
                break;

            case 'zimmet-gecici-devir':
                $zimmet = $aracZimmetGetir(intval($_POST['gecici_zimmet_id'] ?? 0));
                if ($zimmet->durum !== 'aktif') {
                    throw new Exception('Yalnızca aktif zimmetler geçici olarak teslim edilebilir.');
                }

                $alanPersonelId = intval($_POST['alan_personel_id'] ?? 0);
                $teslimTarihi = $devirTarihCoz($_POST['gecici_teslim_tarihi'] ?? '') ?? date('Y-m-d H:i:s');
                $planlananIade = $devirTarihCoz($_POST['gecici_planlanan_iade'] ?? '', false);
                $teslimKm = intval($_POST['gecici_teslim_km'] ?? 0);
                $aciklama = trim((string) ($_POST['gecici_aciklama'] ?? '')) ?: null;

                $aktifDevir = $ZimmetDevir->getAktifDevir(ZimmetDevirModel::TUR_ARAC, (int) $zimmet->id);
                $verenPersonelId = $aktifDevir ? (int) $aktifDevir->alan_personel_id : (int) $zimmet->personel_id;

                if ($alanPersonelId <= 0) {
                    throw new Exception('Teslim alacak personeli seçiniz.');
                }
                if ($alanPersonelId === $verenPersonelId) {
                    throw new Exception('Araç zaten seçilen personelde.');
                }
                if ($alanPersonelId === (int) $zimmet->personel_id) {
                    throw new Exception('Araç asıl zimmet sahibine dönüyorsa "Geçici Teslimi Geri Al" işlemini kullanınız.');
                }

                $alanPersonel = (new \App\Model\PersonelModel())->find($alanPersonelId);
                if (!$alanPersonel || (int) $alanPersonel->firma_id !== (int) ($_SESSION['firma_id'] ?? 0) || !empty($alanPersonel->silinme_tarihi)) {
                    throw new Exception('Teslim alacak personel bulunamadı.');
                }

                if (strtotime($teslimTarihi) < strtotime($zimmet->zimmet_tarihi)) {
                    throw new Exception('Teslim tarihi, asıl zimmet tarihinden önce olamaz.');
                }
                if ($planlananIade !== null && strtotime($planlananIade) < strtotime(date('Y-m-d', strtotime($teslimTarihi)))) {
                    throw new Exception('Planlanan iade tarihi, teslim tarihinden önce olamaz.');
                }

                $zincirNotu = $aktifDevir ? "{$alanPersonel->adi_soyadi} adlı personele devredildi." : null;

                $yeniDevirId = $ZimmetDevir->geciciDevirOlustur([
                    'zimmet_turu' => ZimmetDevirModel::TUR_ARAC,
                    'kaynak_zimmet_id' => (int) $zimmet->id,
                    'nesne_id' => (int) $zimmet->arac_id,
                    'veren_personel_id' => $verenPersonelId,
                    'alan_personel_id' => $alanPersonelId,
                    'teslim_tarihi' => $teslimTarihi,
                    'planlanan_iade_tarihi' => $planlananIade,
                    'teslim_sayac' => $teslimKm > 0 ? $teslimKm : null,
                    'aciklama' => $aciklama,
                ], $zincirNotu);

                if ($teslimKm > 0) {
                    $Arac->updateKm((int) $zimmet->arac_id, $teslimKm);
                }

                $verenAdi = $aktifDevir->alan_personel_adi ?? ((new \App\Model\PersonelModel())->find($verenPersonelId)->adi_soyadi ?? ('Personel #' . $verenPersonelId));
                $logMetni = "{$verenAdi} → {$alanPersonel->adi_soyadi} geçici teslim (Devir #{$yeniDevirId}, Zimmet #{$zimmet->id}). Tarih: " . date('d.m.Y H:i', strtotime($teslimTarihi)) . ($teslimKm > 0 ? ", KM: {$teslimKm}" : '');
                $AracLog->ekle((int) $zimmet->arac_id, 'Geçici Teslim', $logMetni);
                (new SystemLogModel())->logAction($_SESSION['user_id'] ?? 0, 'Araç Geçici Teslim', "Araç ID: {$zimmet->arac_id}, " . $logMetni, SystemLogModel::LEVEL_INFO);

                echo json_encode(['status' => 'success', 'message' => "Araç geçici olarak {$alanPersonel->adi_soyadi} adlı personele teslim edildi. Asıl zimmet kaydı değişmedi."]);
                break;

            case 'zimmet-gecici-devir-iade':
                $devirId = intval($_POST['gecici_devir_id'] ?? 0);
                $devir = $devirId > 0 ? $ZimmetDevir->getById($devirId) : null;
                if (!$devir || $devir->zimmet_turu !== ZimmetDevirModel::TUR_ARAC) {
                    throw new Exception('Geçici teslim kaydı bulunamadı veya bu işlem için yetkiniz yok.');
                }
                if ($devir->durum !== 'aktif') {
                    throw new Exception('Bu geçici teslim kaydı zaten kapatılmış.');
                }
                $zimmet = $aracZimmetGetir((int) $devir->kaynak_zimmet_id);

                $iadeTarihi = $devirTarihCoz($_POST['gecici_iade_tarihi'] ?? '') ?? date('Y-m-d H:i:s');
                $iadeKm = intval($_POST['gecici_iade_km'] ?? 0);
                $iadeNotu = trim((string) ($_POST['gecici_iade_notu'] ?? '')) ?: null;

                if (strtotime($iadeTarihi) < strtotime($devir->teslim_tarihi)) {
                    throw new Exception('Geri alma tarihi, teslim tarihinden önce olamaz.');
                }
                if ($iadeKm > 0 && $devir->teslim_sayac !== null && $iadeKm < (int) $devir->teslim_sayac) {
                    throw new Exception('Geri alma KM\'si, teslim KM\'sinden (' . (int) $devir->teslim_sayac . ') küçük olamaz.');
                }

                if (!$ZimmetDevir->iadeAl($devirId, $iadeTarihi, $iadeKm > 0 ? $iadeKm : null, $iadeNotu)) {
                    throw new Exception('Geçici teslim kaydı güncellenemedi. Listeyi yenileyip tekrar deneyin.');
                }

                if ($iadeKm > 0) {
                    $Arac->updateKm((int) $zimmet->arac_id, $iadeKm);
                }

                $asilSahip = $Zimmet->getAktifZimmetByArac((int) $zimmet->arac_id)->personel_adi ?? 'asıl zimmet sahibi';
                $logMetni = "{$devir->alan_personel_adi} → {$asilSahip} geçici teslim geri alındı (Devir #{$devirId}, Zimmet #{$zimmet->id}). Tarih: " . date('d.m.Y H:i', strtotime($iadeTarihi)) . ($iadeKm > 0 ? ", KM: {$iadeKm}" : '');
                $AracLog->ekle((int) $zimmet->arac_id, 'Geçici Teslim İade', $logMetni);
                (new SystemLogModel())->logAction($_SESSION['user_id'] ?? 0, 'Araç Geçici Teslim İade', "Araç ID: {$zimmet->arac_id}, " . $logMetni, SystemLogModel::LEVEL_INFO);

                echo json_encode(['status' => 'success', 'message' => "Araç {$asilSahip} adlı asıl zimmet sahibine geri alındı."]);
                break;

            case 'zimmet-gecici-devir-iptal':
                $devirId = intval($_POST['devir_id'] ?? 0);
                $devir = $devirId > 0 ? $ZimmetDevir->getById($devirId) : null;
                if (!$devir || $devir->zimmet_turu !== ZimmetDevirModel::TUR_ARAC) {
                    throw new Exception('Geçici teslim kaydı bulunamadı veya bu işlem için yetkiniz yok.');
                }
                if (!in_array($devir->durum, ['aktif', 'beklemede'], true)) {
                    throw new Exception('Yalnızca aktif veya onay bekleyen geçici teslim kayıtları iptal edilebilir.');
                }
                $zimmet = $aracZimmetGetir((int) $devir->kaynak_zimmet_id);
                $iptalNotu = trim((string) ($_POST['iptal_notu'] ?? ''));
                if ($iptalNotu === '') {
                    throw new Exception('İptal gerekçesi zorunludur.');
                }

                $iptalBasarili = $devir->durum === 'beklemede'
                    ? $ZimmetDevir->talepYoneticiIptal($devirId, 'Yönetici iptali: ' . $iptalNotu)
                    : $ZimmetDevir->iptalEt($devirId, 'İptal: ' . $iptalNotu);
                if (!$iptalBasarili) {
                    throw new Exception('Geçici teslim kaydı iptal edilemedi.');
                }

                $logMetni = ($devir->durum === 'beklemede' ? 'Geçici teslim talebi' : 'Geçici teslim kaydı') . " iptal edildi (Devir #{$devirId}, {$devir->veren_personel_adi} → {$devir->alan_personel_adi}). Gerekçe: {$iptalNotu}";
                $AracLog->ekle((int) $zimmet->arac_id, 'Geçici Teslim İptal', $logMetni);
                (new SystemLogModel())->logAction($_SESSION['user_id'] ?? 0, 'Araç Geçici Teslim İptal', "Araç ID: {$zimmet->arac_id}, " . $logMetni, SystemLogModel::LEVEL_IMPORTANT);

                echo json_encode(['status' => 'success', 'message' => 'Geçici teslim kaydı iptal edildi.']);
                break;

            case 'zimmet-gecici-teslim-listesi':
                $durumFiltre = (string) ($_POST['durum'] ?? '');
                if (!in_array($durumFiltre, ['', 'beklemede', 'aktif', 'iade_edildi', 'tamamlandi', 'reddedildi', 'iptal'], true)) {
                    $durumFiltre = '';
                }
                $tarihFmt = static fn($t) => $t ? date('d.m.Y H:i', strtotime($t)) : null;
                $satirlar = [];
                foreach ($ZimmetDevir->listele(ZimmetDevirModel::TUR_ARAC, $durumFiltre) as $h) {
                    $satirlar[] = [
                        'id' => (int) $h->id,
                        'zimmet_id' => (int) $h->kaynak_zimmet_id,
                        'plaka' => $h->nesne_adi,
                        'marka_model' => $h->nesne_detay,
                        'asil_personel_adi' => $h->asil_personel_adi,
                        'veren_personel_adi' => $h->veren_personel_adi,
                        'alan_personel_adi' => $h->alan_personel_adi,
                        'kaynak' => $h->kaynak,
                        'talep_tarihi' => $tarihFmt($h->talep_tarihi),
                        'teslim_tarihi' => $h->durum === 'beklemede' || $h->durum === 'reddedildi' ? null : $tarihFmt($h->teslim_tarihi),
                        'planlanan_iade_tarihi' => $h->planlanan_iade_tarihi ? Date::dmY($h->planlanan_iade_tarihi) : null,
                        'iade_tarihi' => $tarihFmt($h->iade_tarihi),
                        'teslim_km' => $h->teslim_sayac,
                        'iade_km' => $h->iade_sayac,
                        'durum' => $h->durum,
                        'aciklama' => $h->aciklama,
                        'iade_notu' => $h->iade_notu,
                        'red_nedeni' => $h->red_nedeni,
                        'olusturan' => $h->olusturan_kullanici_adi,
                    ];
                }
                echo json_encode([
                    'status' => 'success',
                    'data' => $satirlar,
                    'ozet' => $ZimmetDevir->ozet(ZimmetDevirModel::TUR_ARAC),
                ]);
                break;

            case 'zimmet-devir-gecmisi':
                $zimmet = $aracZimmetGetir(intval($_POST['zimmet_id'] ?? 0));
                $hareketler = [];
                foreach ($ZimmetDevir->getByZimmet(ZimmetDevirModel::TUR_ARAC, (int) $zimmet->id) as $h) {
                    $hareketler[] = [
                        'id' => (int) $h->id,
                        'devir_turu' => $h->devir_turu,
                        'veren_personel_adi' => $h->veren_personel_adi ?? '-',
                        'alan_personel_adi' => $h->alan_personel_adi ?? '-',
                        'teslim_tarihi' => date('d.m.Y H:i', strtotime($h->teslim_tarihi)),
                        'planlanan_iade_tarihi' => $h->planlanan_iade_tarihi ? Date::dmY($h->planlanan_iade_tarihi) : null,
                        'iade_tarihi' => $h->iade_tarihi ? date('d.m.Y H:i', strtotime($h->iade_tarihi)) : null,
                        'teslim_km' => $h->teslim_sayac,
                        'iade_km' => $h->iade_sayac,
                        'durum' => $h->durum,
                        'aciklama' => $h->aciklama,
                        'iade_notu' => $h->iade_notu,
                        'red_nedeni' => $h->red_nedeni,
                        'kaynak' => $h->kaynak,
                        'olusturan' => $h->olusturan_kullanici_adi ?: ($h->kaynak === 'pwa' ? 'Personel (PWA)' : null),
                        'olusturma_tarihi' => date('d.m.Y H:i', strtotime($h->olusturma_tarihi)),
                        'iade_alan' => $h->iade_alan_kullanici_adi,
                    ];
                }

                $arac = $Arac->find((int) $zimmet->arac_id);
                $asilPersonel = (new \App\Model\PersonelModel())->find((int) $zimmet->personel_id);

                echo json_encode([
                    'status' => 'success',
                    'data' => [
                        'plaka' => $arac->plaka ?? '-',
                        'asil_personel_adi' => $asilPersonel->adi_soyadi ?? '-',
                        'zimmet_tarihi' => Date::dmY($zimmet->zimmet_tarihi),
                        'zimmet_durum' => $zimmet->durum,
                        'hareketler' => $hareketler,
                    ],
                ]);
                break;

            case 'zimmet-form-yazdir':
                $zimmet_id = intval($_GET['zimmet_id'] ?? 0);
                if ($zimmet_id <= 0) {
                    throw new Exception("Geçersiz zimmet ID.");
                }

                $zimmet = $Zimmet->find($zimmet_id);
                if (!$zimmet || (int) $zimmet->firma_id !== (int) ($_SESSION['firma_id'] ?? 0)) {
                    throw new Exception("Zimmet kaydı bulunamadı veya yetkiniz yok.");
                }

                $arac = $Arac->find($zimmet->arac_id);
                $personel = (new \App\Model\PersonelModel())->find($zimmet->personel_id);
                if (!$arac || !$personel) {
                    throw new Exception("Araç veya personel bulunamadı.");
                }

                $rawTc = (string) ($personel->tc_kimlik_no ?? '');
                $tcNo = $rawTc;
                if ($rawTc !== '' && !ctype_digit($rawTc)) {
                    $dec = Security::decrypt($rawTc);
                    $tcNo = ($dec && $dec !== '0') ? (string) $dec : '';
                }

                $e = function ($v) {
                    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
                };
                $zimmetTarihi = date('d.m.Y');
                $kullaniciAdi = '';
                if (!empty($_SESSION['user_id'])) {
                    $stmtKullanici = (new \App\Model\Model())->db->prepare("SELECT COALESCE(NULLIF(adi_soyadi, ''), user_name) FROM users WHERE id = ?");
                    $stmtKullanici->execute([(int) $_SESSION['user_id']]);
                    $kullaniciAdi = (string) $stmtKullanici->fetchColumn();
                }
                if ($kullaniciAdi === '') {
                    $kullaniciAdi = (string) ($_SESSION['user_name'] ?? '');
                }
                $km = ($zimmet->teslim_km !== null && $zimmet->teslim_km !== '') ? number_format((int) $zimmet->teslim_km, 0, ',', '.') : '';
                $yakitlar = ['benzin' => 'Benzin', 'dizel' => 'Dizel', 'lpg' => 'LPG', 'elektrik' => 'Elektrik', 'hibrit' => 'Hibrit'];
                $yakit = $yakitlar[$arac->yakit_tipi ?? ''] ?? '';

                (new SystemLogModel())->logAction(
                    $_SESSION['user_id'] ?? 0,
                    'Zimmet Formu Yazdırma',
                    "{$arac->plaka} plakalı araç için zimmet formu yazdırıldı (Zimmet ID: {$zimmet_id}).",
                    SystemLogModel::LEVEL_INFO
                );
                $AracLog->ekle((int) $arac->id, 'Zimmet Formu', "Zimmet formu yazdırıldı. Personel: {$personel->adi_soyadi}");

                header('Content-Type: text/html; charset=utf-8');
                ob_start();
                ?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="utf-8">
<title>Araç Teslim Zimmet Formu - <?php echo $e($arac->plaka); ?></title>
<style>
    @page { size: A4; margin: 18mm 20mm; }
    body { font-family: "Segoe UI", Arial, sans-serif; font-size: 13px; color: #000; line-height: 1.45; margin: 0; }
    .sayfa { max-width: 760px; margin: 0 auto; padding: 20px; }
    h1 { text-align: center; font-size: 18px; margin: 0 0 18px; }
    h2 { text-align: center; font-size: 14px; margin: 22px 0 10px; }
    h3 { font-size: 13px; text-decoration: underline; margin: 22px 0 8px; }
    .kurum { text-align: center; font-weight: 700; margin-bottom: 20px; }
    table.bilgi { border-collapse: collapse; margin-bottom: 4px; }
    table.bilgi td { padding: 2px 6px 2px 0; vertical-align: top; }
    table.bilgi td:first-child { font-weight: 700; width: 130px; }
    p.metin { text-align: justify; margin: 14px 0; }
    ol { padding-left: 22px; text-align: justify; }
    ol li { margin-bottom: 3px; }
    table.imza { width: 100%; margin-top: 60px; text-align: center; border-collapse: collapse; }
    table.imza td { width: 50%; padding-top: 4px; }
    .yazdir-bar { text-align: center; padding: 10px; background: #f1f3f5; }
    @media print { .yazdir-bar { display: none; } .sayfa { padding: 0; } }
</style>
</head>
<body>
<div class="yazdir-bar"><button onclick="window.print()">Yazdır</button></div>
<div class="sayfa">
    <h1>ARAÇ TESLİM ZİMMET FORMU</h1>
    <div class="kurum">ZİMMETİ VEREN KURUM : ERSAN ELEKTRİK İNŞAAT TAAH.TİC.LTD.ŞTİ.</div>
    <table class="bilgi">
        <tr><td>ZİMMETLİ KİŞİ</td><td>: <?php echo $e($personel->adi_soyadi); ?></td></tr>
        <tr><td>T.C</td><td>: <?php echo $e($tcNo); ?></td></tr>
    </table>
    <p class="metin">Kiralayan ve KIRACI arasında aşağıda belirtilen şart ve hükümler çerçevesinde bir Araç Zimmet Sözleşmesi (Bundan böyle sözleşme) akdedilmiş olup, taraflar işbu hükümlere uymayı peşinen ve gayri kabili rücu kabul, beyan ve taahhüt ederler.</p>
    <h2>ŞART VE HÜKÜMLER</h2>
    <ol>
        <li>Araç, Kullanıcıya sağlam ve temiz teslim edilmiş olup, teslim tarihinde aynı durumda teslim edilecektir.</li>
        <li>Araç adına tahakkuk edecek tüm cezalar, kullanıcı tarafından ödenir.</li>
        <li>Kullanıcı dışında, aracı kimse kullanamaz.</li>
        <li>Araç stepne ve avadanlıkları ile teslim edilmiştir.</li>
        <li>Herhangi bir kaza sonucu kaskonun karşılamadığı durumlarda (Alkollü kullanım, ehliyetsiz kullanım vs.) oluşabilecek tüm masraflardan kullanıcı sorumludur.</li>
        <li>Araç içerisinde sigara içmek yasaktır. Döşeme yanıkları oluşması durumunda sorumluluk kullanıcıya aittir.</li>
    </ol>
    <h3>TESLİM EDİLEN ARAÇ</h3>
    <table class="bilgi">
        <tr><td>Plaka No</td><td>: <?php echo $e($arac->plaka); ?></td></tr>
        <tr><td>Markası</td><td>: <?php echo $e($arac->marka); ?></td></tr>
        <tr><td>Modeli</td><td>: <?php echo $e($arac->model); ?></td></tr>
        <tr><td>Yakıt Tipi</td><td>: <?php echo $e($yakit); ?></td></tr>
        <tr><td>KM</td><td>: <?php echo $e($km); ?></td></tr>
        <tr><td>Teslim Tarihi</td><td>: <?php echo $e($zimmetTarihi); ?></td></tr>
    </table>
    <table class="imza">
        <tr><td>TESLİM EDEN</td><td>TESLİM ALAN</td></tr>
        <tr><td><?php echo $e($kullaniciAdi); ?></td><td><?php echo $e($personel->adi_soyadi); ?></td></tr>
        <tr><td>&nbsp;</td><td>&nbsp;</td></tr>
        <tr><td>Tarih / İmza</td><td>Tarih / İmza</td></tr>
    </table>
</div>
<script>window.addEventListener('load', function () { window.print(); });</script>
</body>
</html>
                <?php
                echo ob_get_clean();
                exit;

            case 'zimmet-gecmisi-excel':
                $arac_id = intval($_GET['arac_id'] ?? 0);
                if ($arac_id <= 0) throw new Exception("Geçersiz araç ID.");

                $arac = $Arac->getById($arac_id);
                if (!$arac) throw new Exception("Araç bulunamadı.");

                $gecmis = $Zimmet->getByArac($arac_id);

                $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
                $sheet = $spreadsheet->getActiveSheet();
                $sheet->setTitle('Zimmet Geçmişi');

                // Header
                $headers = ['#', 'Personel', 'Zimmet Tarihi', 'İade Tarihi', 'Teslim KM', 'İade KM', 'İşlem Yapan', 'Kayıt Tarihi', 'Durum'];
                foreach ($headers as $i => $h) {
                    $sheet->setCellValueByColumnAndRow($i + 1, 1, $h);
                }

                // Style header
                $sheet->getStyle('A1:I1')->getFont()->setBold(true);
                $sheet->getStyle('A1:I1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFE0E0E0');

                // Data
                $row = 2;
                foreach ($gecmis as $index => $z) {
                    $sheet->setCellValue('A' . $row, $index + 1);
                    $sheet->setCellValue('B' . $row, $z->personel_adi);
                    $sheet->setCellValue('C' . $row, Date::dmY($z->zimmet_tarihi));
                    $sheet->setCellValue('D' . $row, $z->iade_tarihi ? Date::dmY($z->iade_tarihi) : '-');
                    $sheet->setCellValue('E' . $row, $z->teslim_km);
                    $sheet->setCellValue('F' . $row, $z->iade_km ?: '-');
                    $sheet->setCellValue('G' . $row, $z->olusturan_kullanici_adi ?: '-');
                    $sheet->setCellValue('H' . $row, $z->olusturma_tarihi ? date('d.m.Y H:i', strtotime($z->olusturma_tarihi)) : '-');
                    $sheet->setCellValue('I' . $row, $z->durum == 'aktif' ? 'Aktif' : 'İade Edildi');
                    $row++;
                }

                // Column width
                foreach (range('A', 'I') as $col) {
                    $sheet->getColumnDimension($col)->setAutoSize(true);
                }

                $filename = 'Zimmet_Gecmisi_' . str_replace(' ', '_', $arac->plaka) . '_' . date('Ymd_His') . '.xlsx';
                header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                header('Content-Disposition: attachment;filename="' . $filename . '"');
                header('Cache-Control: max-age=0');

                $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
                $writer->save('php://output');
                exit;

            // =============================================
            // YAKIT KAYDI İŞLEMLERİ
            // =============================================
            case 'yakit-kaydet':
                $data = $_POST;
                $yakit_id = isset($data['id']) ? intval($data['id']) : 0;
                $arac_id = intval($data['arac_id'] ?? 0);

                if ($arac_id <= 0) {
                    throw new Exception("Araç seçimi zorunludur.");
                }

                unset($data['action']);
                $data['firma_id'] = $_SESSION['firma_id'];
                $data['tarih'] = Date::Ymd($data['tarih'] ?? date('Y-m-d'));
                $data['olusturan_kullanici_id'] = $_SESSION['user_id'] ?? null;

                // Önceki KM değerini al
                if ($yakit_id == 0) {
                    $oncekiKm = $Yakit->getOncekiKm($arac_id);
                    $data['onceki_km'] = $oncekiKm;
                }

                // Hesaplama mantığı
                $miktar = floatval($data['yakit_miktari'] ?? 0);
                $birim = floatval($data['birim_fiyat'] ?? 0);
                $iskontoOran = floatval($data['iskonto'] ?? 0); // Yüzde olarak kabul ediyoruz
                
                if ($miktar > 0 && $birim > 0) {
                    $brut = $miktar * $birim;
                    $net = $brut * (1 - ($iskontoOran / 100));
                    
                    if (empty($data['brut_tutar'])) $data['brut_tutar'] = round($brut, 2);
                    if (empty($data['toplam_tutar'])) $data['toplam_tutar'] = round($net, 2);
                } elseif (!empty($data['toplam_tutar']) && $miktar > 0 && empty($data['birim_fiyat'])) {
                    // Sadece Net ve Miktar varsa Birim Fiyat (Brüt üzerinden) hesapla
                    $toplam = floatval($data['toplam_tutar']);
                    $netBirim = $toplam / $miktar;
                    $data['birim_fiyat'] = round($netBirim / (1 - ($iskontoOran / 100)), 2);
                    $data['brut_tutar'] = round($data['birim_fiyat'] * $miktar, 2);
                }

                // Boş değerleri null yap
                foreach ($data as $key => $value) {
                    if ($value === '') {
                        $data[$key] = null;
                    }
                }

                $Yakit->saveWithAttr($data);

                // Araç KM güncelle
                if (!empty($data['km'])) {
                    $Arac->updateKm($arac_id, $data['km']);
                }

                $message = $yakit_id > 0 ? "Yakıt kaydı güncellendi." : "Yakıt kaydı eklendi.";
                echo json_encode(['status' => 'success', 'message' => $message]);
                break;

            case 'yakit-sil':
                $id = intval($_POST['id'] ?? 0);
                $aciklama = trim($_POST['aciklama'] ?? '');
                if ($id <= 0) {
                    throw new Exception("Geçersiz yakıt kaydı ID.");
                }

                if (empty($aciklama)) {
                    throw new Exception("Silme işlemi için açıklama girmek zorunludur.");
                }

                // Silmeden önce yakıt kaydı bilgisini al
                $silinecekYakit = $Yakit->find($id);
                $Yakit->softDelete($id);

                // Logla
                $SystemLog = new SystemLogModel();
                $userId = $_SESSION['user_id'] ?? 0;
                $yakitTarih = $silinecekYakit->tarih ?? '';
                $SystemLog->logAction($userId, 'Yakıt Kaydı Silme', "ID: {$id}, Tarih: {$yakitTarih} yakıt kaydı silindi.\nAçıklama: {$aciklama}", SystemLogModel::LEVEL_IMPORTANT);

                echo json_encode(['status' => 'success', 'message' => 'Yakıt kaydı silindi.']);
                break;

            case 'yakit-toplu-sil':
                $ids = $_POST['ids'] ?? [];
                $aciklama = trim($_POST['aciklama'] ?? '');

                if (empty($ids) || !is_array($ids)) {
                    throw new Exception("Lütfen silinecek yakıt kayıtlarını seçin.");
                }

                if (empty($aciklama)) {
                    throw new Exception("Silme işlemi için açıklama girmek zorunludur.");
                }

                $deletedCount = 0;
                $SystemLog = new SystemLogModel();
                $userId = $_SESSION['user_id'] ?? 0;

                foreach ($ids as $sId) {
                    $sId = intval($sId);
                    if ($sId > 0) {
                        $silinecek = $Yakit->find($sId);
                        if ($silinecek && ($silinecek->firma_id ?? 0) == ($_SESSION['firma_id'] ?? 0)) {
                            $Yakit->softDelete($sId);
                            $yTarih = $silinecek->tarih ?? '';
                            $SystemLog->logAction($userId, 'Yakıt Kaydı Silme (Toplu)', "ID: {$sId}, Tarih: {$yTarih} yakıt kaydı toplu olarak silindi.\nAçıklama: {$aciklama}", SystemLogModel::LEVEL_IMPORTANT);
                            $deletedCount++;
                        }
                    }
                }

                if ($deletedCount === 0) {
                    throw new Exception("Silinecek uygun kayıt bulunamadı.");
                }

                echo json_encode([
                    'status' => 'success',
                    'message' => "Seçilen {$deletedCount} adet yakıt kaydı başarıyla silindi."
                ]);
                break;

            case 'yakit-listesi':

                $arac_id = isset($_POST['arac_id']) && $_POST['arac_id'] !== '' ? intval($_POST['arac_id']) : null;
                $departman = isset($_POST['departman']) && $_POST['departman'] !== '' ? $_POST['departman'] : null;
                $personel_id = isset($_POST['personel_id']) && $_POST['personel_id'] !== '' ? intval($_POST['personel_id']) : null;

                $baslangic = null;
                if (!empty($_POST['baslangic'])) {
                    $d = DateTime::createFromFormat('d.m.Y', $_POST['baslangic']);
                    if ($d)
                        $baslangic = $d->format('Y-m-d');
                }
                $bitis = null;
                if (!empty($_POST['bitis'])) {
                    $d = DateTime::createFromFormat('d.m.Y', $_POST['bitis']);
                    if ($d)
                        $bitis = $d->format('Y-m-d');
                }

                if ($baslangic || $bitis) {
                    // Eğer sadece biri seçildiyse diğerini varsayılan yap
                    if (!$baslangic)
                        $baslangic = date('Y-m-01');
                    if (!$bitis)
                        $bitis = date('Y-m-t');

                    $kayitlar = $Yakit->getByDateRange($baslangic, $bitis, $arac_id, $departman, $personel_id);
                    $stats = $Yakit->getStats(null, null, $baslangic, $bitis, $arac_id, $departman, $personel_id);
                } elseif ($arac_id) {
                    $kayitlar = $Yakit->getByArac($arac_id, null, $departman);
                    $stats = $Yakit->getStats(null, null, null, null, $arac_id, $departman, $personel_id);
                } elseif ($departman || $personel_id) {
                    $kayitlar = $Yakit->getByDateRange(date('Y-m-01'), date('Y-m-t'), $arac_id, $departman, $personel_id);
                    $stats = $Yakit->getStats(date('Y'), date('m'), null, null, null, $departman, $personel_id);
                } else {
                    $kayitlar = $Yakit->all();
                    $stats = $Yakit->getStats(date('Y'), date('m')); // Varsayılan aylık
                }

                echo json_encode(['status' => 'success', 'data' => $kayitlar, 'stats' => $stats]);
                break;

            case 'get-unique-values':
                $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
                $degerler = $Arac->listeBenzersizDegerler((string) ($_POST['column'] ?? ''), $_POST['filter'] ?? null, $firmaId);
                echo json_encode(['status' => 'success', 'data' => $degerler]);
                break;

            case 'arac-ajax-list':
                try {
                    require_once __DIR__ . '/arac-satir-render.php';
                    $res = $Arac->ajaxList($_POST, (int) ($_SESSION['firma_id'] ?? 0));
                    $satirlar = [];
                    foreach ($res['data'] as $i => $arac) {
                        $satirlar[] = aracListeSatiriOlustur($arac, $res['baslangic'] + $i + 1);
                    }
                    $res['data'] = $satirlar;
                    unset($res['baslangic']);
                    echo json_encode($res, JSON_UNESCAPED_UNICODE);
                } catch (\Throwable $e) {
                    error_log('arac-ajax-list: ' . $e->getMessage());
                    echo json_encode(['draw' => (int) ($_POST['draw'] ?? 0), 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => [], 'error' => 'Liste yüklenemedi.'], JSON_UNESCAPED_UNICODE);
                }
                break;

            case 'get-yakit-personelleri':
                $departman = $_GET['departman'] ?? null;
                $personeller = $Yakit->getYakitPersonelleri($departman);
                echo json_encode(['status' => 'success', 'data' => $personeller]);
                break;

            case 'yakit-detay':
                $id = intval($_POST['id'] ?? 0);
                $kayit = $Yakit->getDetay($id);
                if (!$kayit) {
                    $kayit = $Yakit->find($id);
                }

                if (!$kayit) {
                    throw new Exception("Yakıt kaydı bulunamadı.");
                }

                /**tarihi çevir */
                $kayit->tarih_ham = $kayit->tarih;
                $kayit->tarih = Date::dmY($kayit->tarih);

                echo json_encode(['status' => 'success', 'data' => $kayit]);
                break;

            // =============================================
            // KM KAYDI İŞLEMLERİ
            // =============================================
            case 'km-kaydet':
                $data = $_POST;
                $km_id_raw = $data['id'] ?? '';
                $km_id = intval(is_numeric($km_id_raw) ? $km_id_raw : Security::decrypt($km_id_raw));
                $arac_id_raw = $data['arac_id'] ?? '';
                $arac_id = intval(is_numeric($arac_id_raw) ? $arac_id_raw : Security::decrypt($arac_id_raw));

                if ($arac_id <= 0) {
                    throw new Exception("Araç seçimi zorunludur.");
                }

                $baslangic_km = intval($data['baslangic_km'] ?? 0);
                $bitis_km = intval($data['bitis_km'] ?? 0);

                if ($bitis_km > 0 && $bitis_km < $baslangic_km) {
                    throw new Exception("Bitiş KM, başlangıç KM'den küçük olamaz.");
                }

                $tarih = Date::Ymd($data['tarih'] ?? date('Y-m-d'));

                // Aynı tarihte kayıt var mı kontrolü
                // Eğer yeni ekliyorsak (km_id <= 0), silinmişleri de kontrol etmeliyiz ki DB unique constraint hatası vermesin
                if ($km_id <= 0) {
                    $mevcutKayit = $Km->kayitVarMi($arac_id, $tarih, null, true);
                    if ($mevcutKayit) {
                        // Eğer kayıt varsa ve silinmişse, bu kaydı tekrar canlandıracağız (re-use ID)
                        if ($mevcutKayit->silinme_tarihi !== null) {
                            $km_id = $mevcutKayit->id;
                            $data['id'] = $km_id;
                            $data['silinme_tarihi'] = null; // Silinme tarihini temizle
                        } else {
                            // Eğer silinmemiş bir kayıt varsa hata ver
                            throw new Exception("Bu araç için bu tarihte zaten KM kaydı bulunmaktadır.");
                        }
                    }
                } else {
                    // Düzenleme modundaysak, sadece başka bir kayıtta aynı tarih var mı kontrol et (silinmişleri görmeyebiliriz)
                    $mevcutKayit = $Km->kayitVarMi($arac_id, $tarih, $km_id);
                    if ($mevcutKayit) {
                        throw new Exception("Bu araç için bu tarihte zaten KM kaydı bulunmaktadır.");
                    }
                }

                unset($data['action']);
                $data['firma_id'] = $_SESSION['firma_id'];
                $data['tarih'] = $tarih;
                $data['olusturan_kullanici_id'] = $_SESSION['user_id'] ?? null;

                // Boş değerleri null yap
                foreach ($data as $key => $value) {
                    if ($value === '') {
                        $data[$key] = null;
                    }
                }

                // Yapılan KM hesapla (Eğer gönderilmemişse veya hatalıysa)
                $b = intval($data['baslangic_km'] ?? 0);
                $e = intval($data['bitis_km'] ?? 0);
                $data['yapilan_km'] = ($e > 0 && $b > 0 && $e > $b) ? ($e - $b) : 0;

                $Km->saveWithAttr($data);

                // Araç güncel KM güncelle
                if ($e > 0) {
                    $Arac->updateKm($arac_id, $e);
                }

                $message = $km_id > 0 ? "KM kaydı güncellendi." : "KM kaydı eklendi.";
                echo json_encode(['status' => 'success', 'message' => $message]);
                break;

            case 'km-sil':
                $idRaw = $_POST['id'] ?? '';
                $id = intval(is_numeric($idRaw) ? $idRaw : Security::decrypt($idRaw));
                $aciklama = trim($_POST['aciklama'] ?? '');
                if ($id <= 0) {
                    throw new Exception("Geçersiz KM kaydı ID.");
                }

                if (empty($aciklama)) {
                    throw new Exception("Silme işlemi için açıklama girmek zorunludur.");
                }

                // Silmeden önce kaydın bilgilerini al
                $silinecekKayit = $Km->find($id);
                if (!$silinecekKayit) {
                    throw new Exception("KM kaydı bulunamadı.");
                }

                $silinecekAracId = $silinecekKayit->arac_id;
                $silinecekTarih = $silinecekKayit->tarih;
                $silinecekBitisKm = intval($silinecekKayit->bitis_km);

                // Önce soft delete yap
                $Km->softDelete($id);

                // Silinen kaydın ardından gelen sonraki kaydı bul
                $sonrakiKayit = $Km->getSonrakiKayit($silinecekAracId, $silinecekTarih);

                if ($sonrakiKayit) {
                    // Silinen kaydın öncesindeki kaydı bul
                    $oncekiKayit = $Km->getOncekiKayit($silinecekAracId, $silinecekTarih, $id);

                    if ($oncekiKayit && intval($oncekiKayit->bitis_km) > 0) {
                        // Önceki kaydın bitiş KM'sini sonraki kaydın başlangıcı yap
                        $yeniBaslangic = intval($oncekiKayit->bitis_km);
                    } else {
                        // Önceki kayıt yoksa araç tablosundaki başlangıç KM'yi kullan
                        $aracBilgi = $Arac->getById($silinecekAracId);
                        $yeniBaslangic = intval($aracBilgi->baslangic_km ?? 0);
                    }

                    // Sonraki kaydın başlangıç KM'sini ve yapılan KM'sini güncelle
                    $Km->zincirlemeGuncelle($sonrakiKayit->id, $yeniBaslangic);
                }

                // Araç güncel KM'yi güncelle (silme sonrası kalan en son bitiş KM)
                $enSonBitisKm = $Km->getEnSonBitisKm($silinecekAracId);
                if ($enSonBitisKm > 0) {
                    $Arac->updateKm($silinecekAracId, $enSonBitisKm);
                }

                echo json_encode(['status' => 'success', 'message' => 'KM kaydı silindi ve zincir güncellendi.']);

                // Logla
                $SystemLog = new SystemLogModel();
                $userId = $_SESSION['user_id'] ?? 0;
                $SystemLog->logAction($userId, 'KM Kaydı Silme', "Araç ID: {$silinecekAracId}, Tarih: {$silinecekTarih}, Bitiş KM: {$silinecekBitisKm} KM kaydı silindi.\nAçıklama: {$aciklama}", SystemLogModel::LEVEL_IMPORTANT);

                break;


            case 'km-listesi':
                $arac_id = isset($_POST['arac_id']) && $_POST['arac_id'] !== '' ? intval($_POST['arac_id']) : null;
                $departman = isset($_POST['departman']) && $_POST['departman'] !== '' ? $_POST['departman'] : null;
                $baslangic = null;
                if (!empty($_POST['baslangic'])) {
                    $d = DateTime::createFromFormat('d.m.Y', $_POST['baslangic']);
                    if ($d)
                        $baslangic = $d->format('Y-m-d');
                }
                $bitis = null;
                if (!empty($_POST['bitis'])) {
                    $d = DateTime::createFromFormat('d.m.Y', $_POST['bitis']);
                    if ($d)
                        $bitis = $d->format('Y-m-d');
                }

                if ($baslangic || $bitis) {
                    // Eğer sadece biri seçildiyse diğerini varsayılan yap
                    if (!$baslangic)
                        $baslangic = date('Y-m-01');
                    if (!$bitis)
                        $bitis = date('Y-m-t');

                    $kayitlar = $Km->getByDateRange($baslangic, $bitis, $arac_id, $departman);
                    $stats = $Km->getStats(null, null, $baslangic, $bitis, $arac_id, $departman);
                } elseif ($arac_id) {
                    $kayitlar = $Km->getByArac($arac_id, null, $departman);
                    $stats = $Km->getStats(null, null, null, null, $arac_id, $departman);
                } elseif ($departman) {
                    $kayitlar = $Km->all($departman);
                    $stats = $Km->getStats(date('Y'), date('m'), null, null, null, $departman); // Varsayılan aylık
                } else {
                    $kayitlar = $Km->all();
                    $stats = $Km->getStats(date('Y'), date('m')); // Varsayılan aylık
                }

                echo json_encode(['status' => 'success', 'data' => $kayitlar, 'stats' => $stats]);
                break;

            case 'km-detay':
                $idRaw = $_POST['id'] ?? '';
                $id = intval(is_numeric($idRaw) ? $idRaw : Security::decrypt($idRaw));
                $kayit = $Km->find($id);
                /**tarihi çevir */
                $kayit->tarih = Date::dmY($kayit->tarih);

                if (!$kayit) {
                    throw new Exception("KM kaydı bulunamadı.");
                }

                echo json_encode(['status' => 'success', 'data' => $kayit]);
                break;

            case 'km-excel-aktar':
                require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

                $arac_id = isset($_GET['arac_id']) && $_GET['arac_id'] !== '' ? intval($_GET['arac_id']) : null;
                $departman = isset($_GET['departman']) && $_GET['departman'] !== '' ? trim($_GET['departman']) : null;
                $baslangic = null;
                if (!empty($_GET['baslangic'])) {
                    $d = DateTime::createFromFormat('d.m.Y', $_GET['baslangic']);
                    if ($d) {
                        $baslangic = $d->format('Y-m-d');
                    } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['baslangic'])) {
                        $baslangic = $_GET['baslangic'];
                    }
                }
                $bitis = null;
                if (!empty($_GET['bitis'])) {
                    $d = DateTime::createFromFormat('d.m.Y', $_GET['bitis']);
                    if ($d) {
                        $bitis = $d->format('Y-m-d');
                    } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['bitis'])) {
                        $bitis = $_GET['bitis'];
                    }
                }

                if ($baslangic || $bitis) {
                    if (!$baslangic) $baslangic = date('Y-m-01');
                    if (!$bitis) $bitis = date('Y-m-t');
                    $kayitlar = $Km->getByDateRange($baslangic, $bitis, $arac_id, $departman);
                } elseif ($arac_id) {
                    $kayitlar = $Km->getByArac($arac_id, null, $departman);
                } elseif ($departman) {
                    $kayitlar = $Km->all($departman);
                } else {
                    $kayitlar = $Km->all();
                }

                $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
                $sheet = $spreadsheet->getActiveSheet();
                $sheet->setTitle('KM Kayıtları');

                $headerStyle = [
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
                    'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '556EE6']],
                    'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER, 'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER],
                    'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => '4050B5']]]
                ];

                $headers = [
                    'A' => 'SIRA',
                    'B' => 'PLAKA',
                    'C' => 'MARKA / MODEL',
                    'D' => 'DEPARTMAN',
                    'E' => 'ZİMMETLİ PERSONEL',
                    'F' => 'TARİH',
                    'G' => 'BAŞLANGIÇ KM',
                    'H' => 'SABAH BİLDİREN',
                    'I' => 'BİTİŞ KM',
                    'J' => 'AKŞAM BİLDİREN',
                    'K' => 'YAPILAN KM',
                    'L' => 'KAYDEDEN',
                    'M' => 'KAYIT TARİHİ'
                ];

                foreach ($headers as $col => $title) {
                    $sheet->setCellValue($col . '1', $title);
                    $sheet->getColumnDimension($col)->setAutoSize(true);
                }

                $sheet->getStyle('A1:M1')->applyFromArray($headerStyle);
                $sheet->getRowDimension(1)->setRowHeight(26);

                $row = 2;
                $i = 1;

                foreach ($kayitlar as $k) {
                    $yapilanKm = (float)($k->yapilan_km ?? 0);
                    if ($yapilanKm < 0) $yapilanKm = 0;

                    $sheet->setCellValue('A' . $row, $i++);
                    $sheet->setCellValue('B' . $row, $k->plaka ?? '-');
                    $markaModel = trim(($k->marka ?? '') . ' ' . ($k->model ?? ''));
                    $sheet->setCellValue('C' . $row, $markaModel ?: '-');
                    $sheet->setCellValue('D' . $row, $k->departmani ?: '-');
                    $sheet->setCellValue('E' . $row, $k->zimmetli_personel ?: 'Boşta');
                    $sheet->setCellValue('F' . $row, !empty($k->tarih) ? date('d.m.Y', strtotime($k->tarih)) : '-');

                    $sheet->setCellValue('G' . $row, (int)($k->baslangic_km ?? 0));
                    $sheet->getStyle('G' . $row)->getNumberFormat()->setFormatCode('#,##0');

                    $sheet->setCellValue('H' . $row, $k->sabah_personel ?: '-');

                    $sheet->setCellValue('I' . $row, (int)($k->bitis_km ?? 0));
                    $sheet->getStyle('I' . $row)->getNumberFormat()->setFormatCode('#,##0');

                    $sheet->setCellValue('J' . $row, $k->aksam_personel ?: '-');

                    $sheet->setCellValue('K' . $row, $yapilanKm);
                    $sheet->getStyle('K' . $row)->getNumberFormat()->setFormatCode('#,##0');

                    $sheet->setCellValue('L' . $row, $k->olusturan_kullanici_adi ?: '-');
                    $sheet->setCellValue('M' . $row, !empty($k->olusturma_tarihi) ? date('d.m.Y H:i', strtotime($k->olusturma_tarihi)) : '-');

                    $sheet->getRowDimension($row)->setRowHeight(20);
                    $row++;
                }

                $lastDataRow = $row - 1;

                if ($lastDataRow >= 2) {
                    // Veri hücrelerinin hizalaması ve kenarlıkları
                    $sheet->getStyle('A2:M' . $lastDataRow)->applyFromArray([
                        'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'E0E0E0']]],
                        'alignment' => ['vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER]
                    ]);
                    $sheet->getStyle('A2:A' . $lastDataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle('B2:B' . $lastDataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle('F2:F' . $lastDataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle('M2:M' . $lastDataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle('G2:G' . $lastDataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle('I2:I' . $lastDataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle('K2:K' . $lastDataRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);

                    // Toplam Satırı
                    $sheet->mergeCells('A' . $row . ':J' . $row);
                    $sheet->setCellValue('A' . $row, 'TOPLAM YAPILAN KM');
                    $sheet->setCellValue('K' . $row, '=SUM(K2:K' . $lastDataRow . ')');
                    $sheet->getStyle('K' . $row)->getNumberFormat()->setFormatCode('#,##0');
                    $sheet->setCellValue('L' . $row, '');
                    $sheet->setCellValue('M' . $row, '');

                    $totalRowStyle = [
                        'font' => ['bold' => true, 'color' => ['rgb' => '1E293B']],
                        'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F1F5F9']],
                        'alignment' => ['vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER],
                        'borders' => [
                            'top' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_MEDIUM, 'color' => ['rgb' => '556EE6']],
                            'bottom' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_DOUBLE, 'color' => ['rgb' => '556EE6']],
                            'allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]
                        ]
                    ];
                    $sheet->getStyle('A' . $row . ':M' . $row)->applyFromArray($totalRowStyle);
                    $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle('K' . $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
                    $sheet->getRowDimension($row)->setRowHeight(24);
                }

                // Logla
                $SystemLog = new SystemLogModel();
                $userId = $_SESSION['user_id'] ?? 0;
                $SystemLog->logAction($userId, 'KM Kayıtları Excel İndirme', "KM kayıtları listesi Excel olarak dışa aktarıldı. (Kayıt sayısı: " . count($kayitlar) . ")", SystemLogModel::LEVEL_INFO);

                $filename = 'KM_Kayitlari_' . date('Ymd_His') . '.xlsx';

                if (ob_get_length()) ob_clean();

                header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                header('Content-Disposition: attachment;filename="' . $filename . '"');
                header('Cache-Control: max-age=0');

                $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
                $writer->save('php://output');
                exit;

            case 'km-excel-yukle':
                require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

                if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== 0) {
                    throw new Exception("Dosya yüklenemedi. Lütfen tekrar deneyin.");
                }

                $ext = strtolower(pathinfo($_FILES['excel_file']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['xlsx', 'xls'])) {
                    throw new Exception("Sadece .xlsx ve .xls dosyaları kabul edilmektedir.");
                }

                $inputFileName = $_FILES['excel_file']['tmp_name'];
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($inputFileName);
                $excelSheet = $spreadsheet->getActiveSheet();
                $rows = $excelSheet->toArray(null, true, false);

                if (count($rows) < 2) {
                    throw new Exception("Excel dosyası boş veya sadece başlık satırı içeriyor.");
                }

                $success = 0;
                $skip = 0;
                $errors = [];
                $unmatchedPlates = [];

                // Header mapping logic
                $headers = array_map(function ($h) {
                    $h = trim($h ?? '');
                    $h = str_replace(['İ', 'I', 'Ğ', 'Ü', 'Ş', 'Ö', 'Ç'], ['i', 'i', 'g', 'u', 's', 'o', 'c'], $h);
                    return mb_strtolower($h, 'UTF-8');
                }, $rows[0]);

                $columnMap = [
                    'plaka' => ['plaka', 'araç plakası', 'arac plakasi', 'araç', 'plakası', 'plaka no', 'arac'],
                    'tarih' => ['tarih', 'gün', 'km tarihi', 'tarih (gg.aa.yyyy)', 'tarihi'],
                    'baslangic_km' => ['başlangıç km', 'baslangic km', 'ilk km', 'başlangıç', 'baslangic', 'ilk'],
                    'bitis_km' => ['bitiş km', 'bitis km', 'son km', 'bitiş', 'bitis', 'son', 'bitis km.'],
                    'notlar' => ['not', 'notlar', 'açıklama', 'notları', 'notu']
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

                // Gerekli kolonlar var mı kontrol et
                $requiredCols = ['plaka', 'tarih', 'bitis_km'];
                $missingCols = [];
                foreach ($requiredCols as $req) {
                    if (!isset($colIndices[$req])) $missingCols[] = $columnMap[$req][0];
                }

                if (!empty($missingCols)) {
                    throw new Exception("Excel dosyasında gerekli sütunlar bulunamadı: " . implode(', ', $missingCols) . ". Lütfen başlık isimlerini kontrol edin (Plaka, Tarih, Bitiş KM).");
                }

                // Fallback for notlar if missing
                if (!isset($colIndices['notlar'])) $colIndices['notlar'] = -1;
                if (!isset($colIndices['baslangic_km'])) $colIndices['baslangic_km'] = -1;

                $normalize = function($p) {
                    $p = mb_strtoupper((string) $p, 'UTF-8');
                    $p = str_replace(
                        ['İ', 'I', 'Ğ', 'Ü', 'Ş', 'Ö', 'Ç'],
                        ['I', 'I', 'G', 'U', 'S', 'O', 'C'],
                        $p
                    );
                    $p = preg_replace('/[^A-Z0-9]/', '', $p);
                    return ltrim($p, '0');
                };

                // Tüm araçları plaka => id map'i oluştur
                $pdo = $Arac->getDb();
                $stmtAraclar = $pdo->prepare(
                    "SELECT id, plaka FROM araclar WHERE firma_id = :firma_id AND aktif_mi = 1 AND silinme_tarihi IS NULL"
                );
                $stmtAraclar->execute(['firma_id' => $_SESSION['firma_id']]);
                $aracMap = [];
                foreach ($stmtAraclar->fetchAll(\PDO::FETCH_OBJ) as $a) {
                    $normalized = $normalize($a->plaka);
                    $aracMap[$normalized] = $a->id;
                }

                $firma_id = $_SESSION['firma_id'] ?? 0;
                if (!$firma_id) {
                    throw new Exception("Oturum süresi dolmuş veya firma bilgisi bulunamadı. Lütfen tekrar giriş yapın.");
                }

                $rowNum = 0;
                $debugDate = "";
                for ($i = 1; $i < count($rows); $i++) {
                    $row = $rows[$i];
                    $rowNum = $i + 1;

                    $plaka = trim($row[$colIndices['plaka']] ?? '');
                    $tarihRaw = trim($row[$colIndices['tarih']] ?? '');
                    $bitisKmRaw = trim($row[$colIndices['bitis_km']] ?? '');

                    if (empty($plaka) && empty($bitisKmRaw)) {
                        continue;
                    }
                    if (empty($plaka)) {
                        $errors[] = "Satır $rowNum: Plaka eksik.";
                        continue;
                    }

                    // KM değerini temizle ve parse et (Ondalık varsa yuvarla)
                    $cleanNum = function($val) {
                        if (empty($val)) return 0;
                        // Binlik ayırıcıları temizle (Türkçe formatında . binliktir)
                        $val = str_replace([' ', '.'], '', $val);
                        // Ondalık ayırıcıyı nokta yap (Türkçe formatında , ondalıktır)
                        $val = str_replace(',', '.', $val);
                        return (int) round(floatval($val));
                    };

                    $eVal = $cleanNum($bitisKmRaw);
                    if (empty($bitisKmRaw) || $eVal <= 0) {
                        $skip++;
                        continue;
                    }

                    $plakaNorm = $normalize($plaka);
                    if (!isset($aracMap[$plakaNorm])) {
                        if (!in_array($plaka, $unmatchedPlates)) {
                            $unmatchedPlates[] = $plaka;
                        }
                        continue;
                    }
                    $arac_id_id_yukle = $aracMap[$plakaNorm];

                    // Tarihi dönüştür (Kullanıcının isteği üzerine Date::Ymd kullanıldı)
                    $tarih = Date::convertExcelDate($row[$colIndices['tarih']]) ?? Date::Ymd($tarihRaw);
                    if (!$tarih) {
                        $errors[] = "Satır $rowNum ($plaka): Geçersiz tarih '$tarihRaw'.";
                        continue;
                    }

                    // İlk satırın tarihini debug için sakla
                    if ($debugDate === "") $debugDate = "Excel: $tarihRaw -> Sistem: $tarih";

                    // Başlangıç KM
                    $bVal = 0;
                    if ($colIndices['baslangic_km'] !== -1) {
                        $bVal = $cleanNum($row[$colIndices['baslangic_km']] ?? '');
                    }

                    // Eğer başlangıç KM yoksa sistemden önceki kaydı bulmaya çalış
                    if ($bVal <= 0) {
                        $onceki = $Km->getOncekiKayit($arac_id_id_yukle, $tarih);
                        if ($onceki) {
                            $bVal = (int) $onceki->bitis_km;
                        }
                    }

                    if ($bVal > 0 && $eVal < $bVal) {
                        $errors[] = "Satır $rowNum ($plaka, $tarih): Bitiş KM ({$eVal}) başlangıçtan ({$bVal}) küçük.";
                        continue;
                    }

                    $mevcutKayit = $Km->kayitVarMi($arac_id_id_yukle, $tarih, null, true);
                    $saveData = [
                        'firma_id' => $firma_id,
                        'arac_id' => $arac_id_id_yukle,
                        'tarih' => Date::Ymd($tarih),
                        'baslangic_km' => $bVal,
                        'bitis_km' => $eVal,
                        'yapilan_km' => ($eVal > 0 && $bVal > 0 && $eVal > $bVal) ? ($eVal - $bVal) : 0,
                        'olusturan_kullanici_id' => $_SESSION['user_id'] ?? null,
                        'silinme_tarihi' => null
                    ];
                    
                    if ($colIndices['notlar'] !== -1 && !empty($row[$colIndices['notlar']])) {
                        $saveData['aciklama'] = trim($row[$colIndices['notlar']]);
                    }

                    if ($mevcutKayit) {
                        $saveData['id'] = $mevcutKayit->id;
                    }
                    $Km->saveWithAttr($saveData);
                    if ($eVal > 0) {
                        $Arac->updateKm($arac_id_id_yukle, $eVal);
                    }
                    $success++;
                }

                if ($success === 0 && empty($errors) && empty($unmatchedPlates)) {
                    $message = "Yüklenecek veri bulunamadı.";
                    if ($skip > 0) $message .= " ($skip satır 'Bitiş KM' eksik olduğu için atlandı)";
                    echo json_encode(['status' => 'error', 'message' => $message]);
                    exit;
                }

                // KM Excel yükleme logla
                $SystemLog = new SystemLogModel();
                $userId = $_SESSION['user_id'] ?? 0;
                $SystemLog->logAction($userId, 'KM Excel Yükleme', "Excel'den {$success} adet KM kaydı yüklendi, {$skip} atlandı. Debug: $debugDate", SystemLogModel::LEVEL_IMPORTANT);
                
                echo json_encode([
                    'status' => 'success', 
                    'success' => $success, 
                    'skip' => $skip, 
                    'errors' => $errors, 
                    'unmatchedPlates' => $unmatchedPlates,
                    'debugDate' => $debugDate
                ]);
                exit;
                if ($success === 0) {
                    $message = "Yüklenecek veri bulunamadı.";
                    if ($skip > 0) $message .= " ($skip satır atlandı. Lütfen Bitiş KM sütununu kontrol edin)";
                }

                echo json_encode([
                    'status' => 'success',
                    'success' => $success,
                    'skip' => $skip,
                    'errors' => $errors,
                    'unmatchedPlates' => $unmatchedPlates,
                    'message' => $message
                ]);
                break;

            case 'km-kaydet-inline':
                $data = $_POST;
                $arac_id_raw = $data['arac_id'] ?? '';
                $arac_id = intval(is_numeric($arac_id_raw) ? $arac_id_raw : Security::decrypt($arac_id_raw));
                $km_id_raw = $data['id'] ?? '';
                $km_id = intval(is_numeric($km_id_raw) ? $km_id_raw : Security::decrypt($km_id_raw));

                // Tarih formatını dd.mm.yyyy -> Y-m-d dönüştür
                $inputTarih = $data['tarih'] ?? '';
                if (strpos($inputTarih, '.') !== false) {
                    $parts = explode('.', $inputTarih);
                    if (count($parts) === 3) {
                        $inputTarih = $parts[2] . '-' . $parts[1] . '-' . $parts[0];
                    }
                }
                $tarih = date('Y-m-d', strtotime($inputTarih));

                $baslangic_km = !empty($data['baslangic_km']) ? intval($data['baslangic_km']) : 0;
                $bitis_km = !empty($data['bitis_km']) ? intval($data['bitis_km']) : 0;

                if ($bitis_km > 0 && $bitis_km < $baslangic_km) {
                    throw new Exception("Bitiş KM, başlangıç KM'den küçük olamaz.");
                }

                if ($arac_id <= 0) {
                    throw new Exception("Araç seçimi zorunludur.");
                }
                
                // ID yoksa tarihten bulmayı dene
                if ($km_id <= 0) {
                    $mevcutKayit = $Km->kayitVarMi($arac_id, $tarih, null, true);
                    if ($mevcutKayit) {
                        $km_id = $mevcutKayit->id;
                    }
                }

                // Kayıt yoksa ve bitiş KM de girilmemişse => yeni kayıt oluşturma
                // Sadece görsel zincir güncellemesi için başarılı dön
                if ($km_id <= 0 && $bitis_km <= 0) {
                    echo json_encode([
                        'status' => 'success',
                        'message' => 'Kayıt gerekmedi (bitiş KM girilmemiş).',
                        'yapilan' => 0,
                        'id' => null
                    ]);
                    break;
                }

                $yapilan_km_response = ($bitis_km > 0 && $baslangic_km > 0 && $bitis_km > $baslangic_km) ? ($bitis_km - $baslangic_km) : 0;
                if ($baslangic_km == 0 || $bitis_km == 0) {
                    $yapilan_km_response = 0;
                }

                $saveData = [
                    'firma_id' => $_SESSION['firma_id'],
                    'arac_id' => $arac_id,
                    'tarih' => $tarih,
                    'baslangic_km' => $baslangic_km,
                    'bitis_km' => $bitis_km,
                    'olusturan_kullanici_id' => $_SESSION['user_id'] ?? null,
                    'silinme_tarihi' => null // Geri yükleme ihtimaline karşı
                ];

                if ($km_id > 0) {
                    $saveData['id'] = $km_id;
                }

                $resultId = $Km->saveWithAttr($saveData);

                // saveWithAttr insert'de şifreli ID döner, update'de null döner
                // Her durumda düz (numeric) ID döndür
                if ($km_id > 0) {
                    // Update ise zaten elimizde var
                    $numericId = $km_id;
                } else {
                    // Insert ise decrypt et
                    $numericId = intval(Security::decrypt($resultId));
                }

                // Araç güncel KM güncelle
                if ($bitis_km > 0) {
                    $Arac->updateKm($arac_id, $bitis_km);
                }

                echo json_encode(['status' => 'success', 'message' => 'KM güncellendi.', 'yapilan' => $yapilan_km_response, 'id' => $numericId]);
                break;

            // =============================================
            // RAPORLAR
            // =============================================
            case 'aylik-rapor':
                $arac_id = isset($_POST['arac_id']) && $_POST['arac_id'] !== '' ? intval($_POST['arac_id']) : null;

                $baslangic = null;
                if (!empty($_POST['baslangic'])) {
                    $d = DateTime::createFromFormat('d.m.Y', $_POST['baslangic']);
                    if ($d)
                        $baslangic = $d->format('Y-m-d');
                }
                $bitis = null;
                if (!empty($_POST['bitis'])) {
                    $d = DateTime::createFromFormat('d.m.Y', $_POST['bitis']);
                    if ($d)
                        $bitis = $d->format('Y-m-d');
                }

                if (!$baslangic)
                    $baslangic = date('Y-m-01');
                if (!$bitis)
                    $bitis = date('Y-m-t');

                $yakitOzet = $Yakit->getRangeOzet($baslangic, $bitis, $arac_id);
                $kmOzet = $Km->getRangeOzet($baslangic, $bitis, $arac_id);
                $genelYakitStats = $Yakit->getStats(null, null, $baslangic, $bitis, $arac_id);
                $genelKmStats = $Km->getStats(null, null, $baslangic, $bitis, $arac_id);

                echo json_encode([
                    'status' => 'success',
                    'data' => [
                        'yakit_ozet' => $yakitOzet,
                        'km_ozet' => $kmOzet,
                        'genel_yakit' => $genelYakitStats,
                        'genel_km' => $genelKmStats
                    ]
                ]);
                break;

            case 'gunluk-rapor':
                $tarih = $_POST['tarih'] ?? date('Y-m-d');
                $arac_id = isset($_POST['arac_id']) && $_POST['arac_id'] !== '' ? intval($_POST['arac_id']) : null;

                $yakitOzet = $Yakit->getGunlukOzet($tarih, $arac_id);
                $kmOzet = $Km->getGunlukOzet($tarih, $arac_id);

                echo json_encode([
                    'status' => 'success',
                    'data' => [
                        'yakit_ozet' => $yakitOzet,
                        'km_ozet' => $kmOzet
                    ]
                ]);
                break;

            case 'yillik-rapor':
                $yil = intval($_POST['yil'] ?? date('Y'));

                $yakitRapor = $Yakit->getYillikRapor($yil);

                echo json_encode([
                    'status' => 'success',
                    'data' => $yakitRapor
                ]);
                break;

            // =============================================
            // EXCEL YÜKLEME
            // =============================================
            case 'yakit-excel-yukle':
                $vendorAutoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
                if (file_exists($vendorAutoload)) {
                    require_once $vendorAutoload;
                } else {
                    throw new Exception("Excel kütüphanesi bulunamadı.");
                }

                if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] != 0) {
                    throw new Exception("Dosya yüklenemedi.");
                }

                $inputFileName = $_FILES['excel_file']['tmp_name'];
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($inputFileName);
                $sheet = $spreadsheet->getActiveSheet();
                $rows = $sheet->toArray(null, true, false);

                if (count($rows) < 2) {
                    throw new Exception("Excel dosyası boş veya sadece başlık satırı içeriyor.");
                }

                // Başlıkları al
                $headers = array_map(function ($h) {
                    $h = trim($h ?? '');
                    // Normalize for comparison: lower case and handle Turkish chars
                    $h = str_replace(['İ', 'I', 'Ğ', 'Ü', 'Ş', 'Ö', 'Ç'], ['i', 'i', 'g', 'u', 's', 'o', 'c'], $h);
                    return mb_strtolower($h, 'UTF-8');
                }, $rows[0]);

                // Sütun eşleştirme
                $columnMap = [
                    'external_id' => ['id', 'ıd', 'satış id', 'satis id', 'satıs ıd', 'islem numarasi', 'işlem numarası', 'fis no', 'fiş no'],
                    'plaka' => ['plaka', 'araç plakası', 'arac plakasi'],
                    'tarih' => ['tarih', 'yakıt tarihi', 'yakit tarihi'],
                    'km' => ['km', 'kilometre', 'güncel km', 'guncel km'],
                    'yakit_miktari' => ['litre', 'yakıt miktarı', 'yakit miktari', 'miktar'],
                    'birim_fiyat' => ['birim fiyat', 'litre fiyatı', 'litre fiyati', 'fiyat', 'birim fiyatı'],
                    'toplam_tutar' => ['tutar', 'toplam tutar', 'toplam', 'ödenen', 'net tutar'],
                    'brut_tutar' => ['brüt tutar', 'brut tutar'],
                    'iskonto' => ['iskonto', 'indirim'],
                    'iskonto_tipi' => ['iskonto tipi', 'indirim tipi'],
                    'istasyon' => ['istasyon', 'akaryakıt istasyonu', 'benzin istasyonu'],
                    'fatura_no' => ['fatura no', 'fatura numarası', 'fiş no', 'fatura numarası'],
                    'fatura_tarihi' => ['fatura tarihi'],
                    'cihaz_numarasi' => ['cihaz numarası', 'cihaz numarasi'],
                    'kart_numarasi' => ['kart numarası', 'kart numarasi'],
                    'notlar' => ['not', 'notlar', 'açıklama']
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

                if (!isset($colIndices['plaka'])) {
                    throw new Exception("'Plaka' sütunu bulunamadı.");
                }
                if (!isset($colIndices['yakit_miktari']) && !isset($colIndices['toplam_tutar']) && !isset($colIndices['brut_tutar'])) {
                    throw new Exception("Yakıt miktarı (Litre/Miktar) veya tutar sütunu bulunamadı. Lütfen yakıt satış Excel'ini yükleyin.");
                }

                $addedCount = 0;
                $updatedCount = 0;
                $errorDetails = [];
                $addedDetails = [];
                $updatedDetails = [];
                $otomatikEklenenAraclar = [];
                $pdo = $Arac->getDb();

                $cleanNum = function ($val) {
                    if ($val === null || $val === '')
                        return 0.0;
                    $val = (string)$val;
                    $val = str_replace(['TL', ' ', '%', '₺', 'L'], '', $val);
                    
                    // Detect thousand separator and decimal separator
                    if (strpos($val, ',') !== false && strpos($val, '.') !== false) {
                        if (strrpos($val, ',') > strrpos($val, '.')) {
                            // Turkish format: 1.234,56
                            $val = str_replace('.', '', $val);
                            $val = str_replace(',', '.', $val);
                        } else {
                            // US format: 1,234.56
                            $val = str_replace(',', '', $val);
                        }
                    } elseif (strpos($val, ',') !== false) {
                        // Check if comma is decimal (common in TR: 5,50) or thousand (common in US if no decimals: 1,000)
                        if (strlen(substr($val, strpos($val, ',') + 1)) == 3) {
                            // Likely thousand separator: 1,000
                            $val = str_replace(',', '', $val);
                        } else {
                            // Likely decimal separator: 5,50
                            $val = str_replace(',', '.', $val);
                        }
                    }
                    
                    return (float) $val;
                };

                for ($i = 1; $i < count($rows); $i++) {
                    $row = $rows[$i];
                    $rowNum = $i + 1;

                    $plaka = strtoupper(trim($row[$colIndices['plaka']] ?? ''));

                    // Bazı Excel kaynakları iki haneli il kodunu 001, 034 gibi
                    // üç haneli gönderiyor. Yalnızca baştaki bu fazladan sıfırı
                    // kaldır; plakanın diğer rakamlarına dokunma.
                    $plaka = preg_replace('/^0(?=\d{2}(?:\D|$))/', '', $plaka);
                    if (empty($plaka))
                        continue;

                    $satirSonucu = null;
                    $satirDetayi = '';
                    $yeniAracEklendi = false;

                    try {
                        $newData = [
                            'firma_id' => $_SESSION['firma_id'],
                            'olusturan_kullanici_id' => $_SESSION['user_id'] ?? null
                        ];

                        // Tarih
                        if (isset($colIndices['tarih'])) {
                            $newData['tarih'] = Date::convertExcelDate($row[$colIndices['tarih']]) ?? date('Y-m-d');
                        } else {
                            $newData['tarih'] = date('Y-m-d');
                        }

                        // Sayısal alanlar
                        foreach (['km', 'yakit_miktari', 'birim_fiyat', 'toplam_tutar', 'brut_tutar', 'iskonto'] as $field) {
                            if (isset($colIndices[$field])) {
                                $newData[$field] = $cleanNum($row[$colIndices[$field]]);
                            }
                        }

                        // Metinsel alanlar
                        foreach (['istasyon', 'fatura_no', 'notlar', 'cihaz_numarasi', 'kart_numarasi', 'external_id'] as $field) {
                            if (isset($colIndices[$field])) {
                                $newData[$field] = trim($row[$colIndices[$field]] ?? '');
                            }
                        }

                        // Fatura Tarihi
                        if (isset($colIndices['fatura_tarihi'])) {
                            $newData['fatura_tarihi'] = Date::convertExcelDate($row[$colIndices['fatura_tarihi']]);
                        }

                        // Hesaplamaları yap
                        $quantity = floatval($newData['yakit_miktari'] ?? 0);
                        $price = floatval($newData['birim_fiyat'] ?? 0);
                        $discountPct = floatval($newData['iskonto'] ?? 0);
                        
                        // Birim fiyat yoksa tutar/miktar üzerinden bul
                        if ($price <= 0 && $quantity > 0 && !empty($newData['toplam_tutar'])) {
                            $price = floatval($newData['toplam_tutar']) / $quantity;
                            $newData['birim_fiyat'] = round($price, 2);
                        }

                        // Brüt ve Net hesapla
                        if ($quantity > 0 && $price > 0) {
                            $brut = $quantity * $price;
                            if (empty($newData['brut_tutar'])) $newData['brut_tutar'] = round($brut, 2);
                            
                            if (empty($newData['toplam_tutar'])) {
                                $net = $brut * (1 - ($discountPct / 100));
                                $newData['toplam_tutar'] = round($net, 2);
                            }
                        }

                        if (floatval($newData['yakit_miktari'] ?? 0) <= 0 && floatval($newData['toplam_tutar'] ?? 0) <= 0 && floatval($newData['brut_tutar'] ?? 0) <= 0) {
                            throw new Exception("Yakıt miktarı ve tutarı boş; satır yakıt kaydı olarak işlenmedi, araç eklenmedi.");
                        }
                        foreach (['km', 'yakit_miktari', 'toplam_tutar'] as $zorunluSayi) {
                            if (!isset($newData[$zorunluSayi])) {
                                $newData[$zorunluSayi] = 0;
                            }
                        }

                        if (!empty($newData['external_id'])) {
                            $stmtExt = $Yakit->getDb()->prepare("SELECT firma_id FROM arac_yakit_kayitlari WHERE external_id = ? LIMIT 1");
                            $stmtExt->execute([$newData['external_id']]);
                            $extFirmaId = $stmtExt->fetchColumn();
                            if ($extFirmaId !== false && (int) $extFirmaId !== (int) $_SESSION['firma_id']) {
                                throw new Exception("Fiş ({$newData['external_id']}) başka bir firmada kayıtlı; satır atlandı.");
                            }
                        }

                        $pdo->beginTransaction();

                        $mevcutArac = $Arac->plakaKontrol($plaka, null, true);
                        if (!$mevcutArac) {
                            $aracId = (int) Security::decrypt($Arac->saveWithAttr([
                                'firma_id' => $_SESSION['firma_id'],
                                'plaka' => $plaka,
                                'aktif_mi' => 1,
                                'olusturan_kullanici_id' => $_SESSION['user_id'] ?? null
                            ]));
                            if ($aracId <= 0) {
                                throw new Exception("Araç eklenemedi.");
                            }
                            $yeniAracEklendi = true;
                            $AracLog->ekle($aracId, 'Yakıt Excel ile Ekleme', "{$plaka} plakalı araç yakıt Excel yüklemesinde sistemde bulunamadığı için otomatik eklendi (Satır {$rowNum}).");
                        } else {
                            $aracId = (int) $mevcutArac->id;
                            if (!empty($mevcutArac->silinme_tarihi)) {
                                $AracLog->ekle($aracId, 'Yakıt Excel ile Geri Getirme', "Silinmiş araç yakıt Excel yüklemesi ile geri getirildi (Satır {$rowNum}).");
                            }
                            $stmtRestore = $pdo->prepare("UPDATE araclar SET silinme_tarihi = NULL, aktif_mi = 1 WHERE id = ?");
                            $stmtRestore->execute([$aracId]);
                        }
                        $newData['arac_id'] = $aracId;

                        // Önceki KM
                        $oncekiKm = $Yakit->getOncekiKm($aracId);
                        $newData['onceki_km'] = $oncekiKm;

                        // UPSERT mantığı
                        if (!empty($newData['external_id'])) {
                            $sql = "INSERT INTO arac_yakit_kayitlari (
                                        firma_id, arac_id, tarih, km, yakit_miktari, birim_fiyat, 
                                        toplam_tutar, istasyon, fatura_no, external_id, 
                                        cihaz_numarasi, kart_numarasi, brut_tutar, fatura_tarihi,
                                        iskonto, yakit_tipi, olusturan_kullanici_id
                                    ) VALUES (
                                        :firma_id, :arac_id, :tarih, :km, :yakit_miktari, :birim_fiyat, 
                                        :toplam_tutar, :istasyon, :fatura_no, :external_id, 
                                        :cihaz_numarasi, :kart_numarasi, :brut_tutar, :fatura_tarihi,
                                        :iskonto, 'dizel', :olusturan_kullanici_id
                                    ) ON DUPLICATE KEY UPDATE 
                                        arac_id = VALUES(arac_id),
                                        tarih = VALUES(tarih),
                                        km = VALUES(km),
                                        yakit_miktari = VALUES(yakit_miktari),
                                        birim_fiyat = VALUES(birim_fiyat),
                                        toplam_tutar = VALUES(toplam_tutar),
                                        istasyon = VALUES(istasyon),
                                        fatura_no = VALUES(fatura_no),
                                        cihaz_numarasi = VALUES(cihaz_numarasi),
                                        kart_numarasi = VALUES(kart_numarasi),
                                        brut_tutar = VALUES(brut_tutar),
                                        fatura_tarihi = VALUES(fatura_tarihi),
                                        iskonto = VALUES(iskonto),
                                        silinme_tarihi = NULL,
                                        guncelleme_tarihi = NOW()";

                            $stmt = $Yakit->getDb()->prepare($sql);
                            $stmt->execute([
                                ':firma_id' => $newData['firma_id'],
                                ':arac_id' => $newData['arac_id'],
                                ':tarih' => $newData['tarih'],
                                ':km' => $newData['km'] ?? 0,
                                ':yakit_miktari' => $newData['yakit_miktari'] ?? 0,
                                ':birim_fiyat' => $newData['birim_fiyat'] ?? 0,
                                ':toplam_tutar' => $newData['toplam_tutar'] ?? 0,
                                ':istasyon' => $newData['istasyon'] ?? null,
                                ':fatura_no' => $newData['fatura_no'] ?? null,
                                ':external_id' => $newData['external_id'],
                                ':cihaz_numarasi' => $newData['cihaz_numarasi'] ?? null,
                                ':kart_numarasi' => $newData['kart_numarasi'] ?? null,
                                ':brut_tutar' => $newData['brut_tutar'] ?? null,
                                ':fatura_tarihi' => $newData['fatura_tarihi'] ?? null,
                                ':iskonto' => $newData['iskonto'] ?? 0,
                                ':olusturan_kullanici_id' => $newData['olusturan_kullanici_id']
                            ]);

                            $satirSonucu = $stmt->rowCount() == 1 ? 'eklendi' : 'guncellendi';
                            $satirDetayi = "Satır $rowNum (Plaka: $plaka, Fiş: " . ($newData['external_id'] ?? '-') . ")";
                        } else {
                            $checkSql = "SELECT id FROM arac_yakit_kayitlari 
                                          WHERE arac_id = ? AND tarih = ? AND silinme_tarihi IS NULL";
                            $checkParams = [$aracId, $newData['tarih']];

                            // Eğer istasyon veya tutar varsa, onları da kontrole dahil et ki 
                            // aynı gün farklı alımlar ezilmesin (eğer Satış ID yoksa)
                            if (!empty($newData['istasyon'])) {
                                $checkSql .= " AND istasyon = ?";
                                $checkParams[] = $newData['istasyon'];
                            }
                            if (!empty($newData['toplam_tutar'])) {
                                $checkSql .= " AND toplam_tutar = ?";
                                $checkParams[] = $newData['toplam_tutar'];
                            }

                            $checkSql .= " LIMIT 1";
                            $mevcutKayit = $Yakit->getDb()->prepare($checkSql);
                            $mevcutKayit->execute($checkParams);
                            $var_mi = $mevcutKayit->fetch(\PDO::FETCH_OBJ);

                            if ($var_mi) {
                                $newData['id'] = $var_mi->id;
                                $Yakit->saveWithAttr($newData);
                                $satirSonucu = 'guncellendi';
                                $satirDetayi = "Güncellendi: Satır $rowNum (Plaka: $plaka, Tarih: " . $newData['tarih'] . ")";
                            } else {
                                $Yakit->saveWithAttr($newData);
                                $satirSonucu = 'eklendi';
                                $satirDetayi = "Eklendi: Satır $rowNum (Plaka: $plaka, Tarih: " . $newData['tarih'] . ")";
                            }
                        }

                        // Araç KM güncelle
                        if (!empty($newData['km'])) {
                            $Arac->updateKm($aracId, $newData['km']);
                        }

                        $pdo->commit();

                        if ($satirSonucu === 'eklendi') {
                            $addedCount++;
                            $addedDetails[] = $satirDetayi;
                        } else {
                            $updatedCount++;
                            $updatedDetails[] = $satirDetayi;
                        }
                        if ($yeniAracEklendi) {
                            $otomatikEklenenAraclar[$plaka] = true;
                        }

                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        error_log("Yakıt Excel satır $rowNum ($plaka) hata: " . $e->getMessage());
                        $errorDetails[] = "Satır $rowNum ($plaka): " . ($e instanceof PDOException ? 'Kayıt veritabanına yazılamadı, satır atlandı.' : $e->getMessage());
                    }
                }

                $responseMessage = "İşlem tamamlandı. Eklenen: $addedCount, Güncellenen: $updatedCount";
                if ($policeCount > 0) {
                    $responseMessage .= ", Poliçe: $policeCount";
                }
                if ($otomatikEklenenAraclar) {
                    $responseMessage .= ", Yeni araç: " . count($otomatikEklenenAraclar) . " (" . implode(', ', array_keys($otomatikEklenenAraclar)) . ")";
                }
                if (count($errorDetails) > 0) {
                    $responseMessage .= ", Hatalı: " . count($errorDetails);
                }

                // Yakıt Excel yükleme logla
                $SystemLog = new SystemLogModel();
                $userId = $_SESSION['user_id'] ?? 0;
                $SystemLog->logAction($userId, 'Yakıt Excel Yükleme', "Excel'den {$addedCount} adet yakıt kaydı eklendi, {$updatedCount} adet güncellendi, " . count($errorDetails) . " satır hatalı." . ($otomatikEklenenAraclar ? " Otomatik eklenen araçlar: " . implode(', ', array_keys($otomatikEklenenAraclar)) : ''), SystemLogModel::LEVEL_IMPORTANT);

                echo json_encode([
                    'status' => 'success',
                    'message' => $responseMessage,
                    'errors' => $errorDetails,
                    'addedDetails' => $addedDetails,
                    'updatedDetails' => $updatedDetails
                ]);
                break;

            case 'arac-excel-yukle':
                $vendorAutoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
                if (file_exists($vendorAutoload)) {
                    require_once $vendorAutoload;
                } else {
                    throw new Exception("Excel kütüphanesi bulunamadı.");
                }

                if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] != 0) {
                    throw new Exception("Dosya yüklenemedi.");
                }

                $inputFileName = $_FILES['excel_file']['tmp_name'];
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($inputFileName);
                $sheet = $spreadsheet->getActiveSheet();
                $rows = $sheet->toArray(null, true, false);

                if (count($rows) < 2) {
                    throw new Exception("Excel dosyası boş veya sadece başlık satırı içeriyor.");
                }

                // Başlıkları al
                $headers = array_map(function ($h) {
                    $h = str_replace(['İ', 'I', 'Ğ', 'Ü', 'Ş', 'Ö', 'Ç'], ['i', 'ı', 'ğ', 'ü', 'ş', 'ö', 'ç'], $h ?? '');
                    return mb_strtolower(trim($h), 'UTF-8');
                }, $rows[0]);

                // Sütun eşleştirme
                $columnMap = [
                    'plaka' => ['plaka', 'araç plakası', 'arac plakasi'],
                    'marka' => ['marka'],
                    'model' => ['model'],
                    'model_yili' => ['model yılı', 'model yili', 'yıl', 'yil'],
                    'renk' => ['renk'],
                    'arac_tipi' => ['araç tipi', 'arac tipi', 'tip'],
                    'yakit_tipi' => ['yakıt tipi', 'yakit tipi', 'yakıt'],
                    'guncel_km' => ['güncel km', 'guncel km', 'km', 'kilometre'],
                    'muayene_bitis_tarihi' => ['muayene bitiş', 'muayene bitis', 'muayene bitiş tarihi', 'muayene bitis tarihi', 'muayene tarihi', 'muayene'],
                    'sigorta_bitis_tarihi' => ['sigorta bitiş', 'sigorta bitis', 'sigorta bitiş tarihi', 'sigorta bitis tarihi', 'sigorta'],
                    'kasko_bitis_tarihi' => ['kasko bitiş', 'kasko bitis', 'kasko bitiş tarihi', 'kasko bitis tarihi', 'kasko'],
                    'mulkiyet' => ['mülkiyet', 'mulkiyet', 'mülkiyet durumu', 'mulkiyet durumu'],
                    'notlar' => ['not', 'notlar', 'açıklama']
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

                if (!isset($colIndices['plaka'])) {
                    throw new Exception("'Plaka' sütunu bulunamadı.");
                }

                $policeMap = [];
                foreach (['sigorta', 'kasko'] as $policeTuru) {
                    $policeMap[$policeTuru] = [
                        'sirket_adi' => [$policeTuru . ' şirketi', $policeTuru . ' sirketi', $policeTuru . ' şirket', $policeTuru . ' sirket'],
                        'police_no' => [$policeTuru . ' poliçe no', $policeTuru . ' police no', $policeTuru . ' poliçe numarası', $policeTuru . ' police numarasi'],
                        'baslangic_tarihi' => [$policeTuru . ' başlangıç', $policeTuru . ' baslangic', $policeTuru . ' başlangıç tarihi', $policeTuru . ' baslangic tarihi'],
                        'prim_tutari' => [$policeTuru . ' prim', $policeTuru . ' prim tutarı', $policeTuru . ' prim tutari'],
                    ];
                }
                $policeIndices = [];
                foreach ($policeMap as $policeTuru => $alanlar) {
                    foreach ($alanlar as $alan => $adlar) {
                        foreach ($adlar as $ad) {
                            $index = array_search($ad, $headers);
                            if ($index !== false) {
                                $policeIndices[$policeTuru][$alan] = $index;
                                break;
                            }
                        }
                    }
                }

                $addedCount = 0;
                $updatedCount = 0;
                $policeCount = 0;
                $errorDetails = [];

                for ($i = 1; $i < count($rows); $i++) {
                    $row = $rows[$i];
                    $rowNum = $i + 1;

                    $plaka = strtoupper(trim($row[$colIndices['plaka']] ?? ''));
                    if (empty($plaka))
                        continue;

                    try {
                        // Mevcut aracı kontrol et (silinenler dahil)
                        $mevcutArac = $Arac->plakaKontrol($plaka, null, true);

                        $newData = [
                            'firma_id' => $_SESSION['firma_id'],
                            'plaka' => $plaka,
                            'aktif_mi' => 1,
                            'silinme_tarihi' => null // Geri getir veya sıfırla
                        ];

                        if ($mevcutArac) {
                            $newData['id'] = $mevcutArac->id;
                        }

                        // Diğer alanlar
                        foreach ($columnMap as $dbCol => $names) {
                            if ($dbCol === 'plaka')
                                continue;
                            if (isset($colIndices[$dbCol])) {
                                $val = trim($row[$colIndices[$dbCol]] ?? '');

                                // Tarih alanları
                                if (in_array($dbCol, ['muayene_bitis_tarihi', 'sigorta_bitis_tarihi', 'kasko_bitis_tarihi'])) {
                                    $val = Date::convertExcelDate($val);
                                }

                                // Sayısal alanlar
                                if (in_array($dbCol, ['guncel_km', 'model_yili'])) {
                                    $val = preg_replace('/[^0-9]/', '', $val);
                                }

                                // Tip eşleştirmeleri
                                if ($dbCol === 'arac_tipi') {
                                    $val = mb_strtolower($val, 'UTF-8');
                                    $tipMap = [
                                        'binek' => 'binek',
                                        'kamyonet' => 'kamyonet',
                                        'kamyon' => 'kamyon',
                                        'minibüs' => 'minibus',
                                        'minibus' => 'minibus',
                                        'otobüs' => 'otobus',
                                        'otobus' => 'otobus',
                                        'motosiklet' => 'motosiklet',
                                        'diğer' => 'diger',
                                        'diger' => 'diger'
                                    ];
                                    $val = $tipMap[$val] ?? 'binek';
                                }

                                if ($dbCol === 'yakit_tipi') {
                                    $val = mb_strtolower($val, 'UTF-8');
                                    $yakitMap = [
                                        'dizel' => 'dizel',
                                        'motorin' => 'dizel',
                                        'benzin' => 'benzin',
                                        'lpg' => 'lpg',
                                        'elektrik' => 'elektrik',
                                        'hibrit' => 'hibrit'
                                    ];
                                    $val = $yakitMap[$val] ?? 'dizel';
                                }

                                if ($val !== '') {
                                    $newData[$dbCol] = $val;
                                }
                            }
                        }

                        // Eğer yeni araçsa baslangic_km = guncel_km yapalım
                        if (!$mevcutArac && isset($newData['guncel_km'])) {
                            $newData['baslangic_km'] = $newData['guncel_km'];
                        }

                        $excelEskiArac = $mevcutArac ? $Arac->getById($mevcutArac->id) : null;
                        if ($mevcutArac) {
                            $newData['guncelleyen_kullanici_id'] = $_SESSION['user_id'] ?? null;
                        } else {
                            $newData['olusturan_kullanici_id'] = $_SESSION['user_id'] ?? null;
                        }
                        $excelAracId = (int) Security::decrypt($Arac->saveWithAttr($newData));

                        foreach ($policeIndices as $policeTuru => $alanIndisleri) {
                            $bitisKolonu = $policeTuru . '_bitis_tarihi';
                            $policeBitis = $newData[$bitisKolonu] ?? null;
                            if (!$policeBitis) {
                                continue;
                            }

                            $policeAlanlari = [];
                            foreach ($alanIndisleri as $alan => $index) {
                                $deger = trim((string) ($row[$index] ?? ''));
                                if ($deger === '') {
                                    $policeAlanlari[$alan] = null;
                                    continue;
                                }
                                if ($alan === 'baslangic_tarihi') {
                                    $deger = Date::convertExcelDate($deger) ?: null;
                                } elseif ($alan === 'prim_tutari') {
                                    if (!is_numeric($deger)) {
                                        $deger = str_replace(['.', ','], ['', '.'], preg_replace('/[^0-9.,]/', '', $deger));
                                    }
                                    $deger = is_numeric($deger) ? round((float) $deger, 2) : null;
                                } else {
                                    $deger = mb_substr($deger, 0, $alan === 'police_no' ? 100 : 150);
                                }
                                $policeAlanlari[$alan] = $deger;
                            }

                            if (!array_filter($policeAlanlari, fn($v) => $v !== null)) {
                                continue;
                            }
                            if ($Police->eslesenVarMi($excelAracId, $policeTuru, $policeBitis, $policeAlanlari['police_no'] ?? null)) {
                                continue;
                            }

                            $Police->addPolice($excelAracId, [
                                'police_turu' => $policeTuru,
                                'sirket_adi' => $policeAlanlari['sirket_adi'] ?? null,
                                'police_no' => $policeAlanlari['police_no'] ?? null,
                                'baslangic_tarihi' => $policeAlanlari['baslangic_tarihi'] ?? null,
                                'bitis_tarihi' => $policeBitis,
                                'prim_tutari' => $policeAlanlari['prim_tutari'] ?? null,
                                'dosya_adi' => null,
                                'orijinal_ad' => null,
                                'mime_tipi' => null,
                                'boyutu' => null,
                                'yukleyen_id' => $_SESSION['user_id'] ?? null,
                            ]);
                            $enGecBitis = $Police->enGecBitis($excelAracId, $policeTuru);
                            if ($enGecBitis) {
                                $Arac->updateEvrakBitis($excelAracId, $policeTuru, $enGecBitis);
                            }
                            $AracLog->ekle($excelAracId, ($policeTuru === 'kasko' ? 'Kasko' : 'Sigorta') . ' Poliçesi Ekleme', 'Excel ile poliçe eklendi. Bitiş: ' . Date::dmY($policeBitis));
                            $policeCount++;
                        }

                        if ($mevcutArac) {
                            $excelFarklar = $AracLog->farklariBul($excelEskiArac ?: $mevcutArac, $newData);
                            $AracLog->ekle($excelAracId, 'Excel Güncelleme', $excelFarklar
                                ? "Excel ile " . count($excelFarklar) . ' alan güncellendi: ' . implode(', ', array_column($excelFarklar, 'alan'))
                                : 'Excel ile işlendi, alan değişikliği yok.', $excelFarklar);
                            $updatedCount++;
                        } else {
                            $AracLog->ekle($excelAracId, 'Excel Ekleme', "{$plaka} plakalı araç Excel ile eklendi.");
                            $addedCount++;
                        }

                    } catch (Exception $e) {
                        $errorDetails[] = "Satır $rowNum ($plaka): " . $e->getMessage();
                    }
                }

                $responseMessage = "İşlem tamamlandı. Eklenen: $addedCount, Güncellenen: $updatedCount";
                if (count($errorDetails) > 0) {
                    $responseMessage .= ", Hatalı: " . count($errorDetails);
                }

                // Araç Excel yükleme logla
                $SystemLog = new SystemLogModel();
                $userId = $_SESSION['user_id'] ?? 0;
                $SystemLog->logAction($userId, 'Araç Excel Yükleme', "Excel'den {$addedCount} adet araç eklendi, {$updatedCount} adet güncellendi, {$policeCount} adet poliçe eklendi.", SystemLogModel::LEVEL_IMPORTANT);

                echo json_encode([
                    'status' => 'success',
                    'message' => $responseMessage,
                    'errors' => $errorDetails
                ]);
                break;

            // =============================================
            // SERVİS KAYDI İŞLEMLERİ
            // =============================================
            case 'servis-kaydet':
                $data = $_POST;
                $servis_id = isset($data['id']) ? intval($data['id']) : 0;
                $arac_id = intval($data['arac_id'] ?? 0);

                if ($arac_id <= 0) {
                    throw new Exception("Araç seçimi zorunludur.");
                }

                unset($data['action']);
                $data['firma_id'] = $_SESSION['firma_id'];
                if (!empty($data['servis_tarihi'])) {
                    $data['servis_tarihi'] = Date::dttoeng($data['servis_tarihi']);
                } else {
                    $data['servis_tarihi'] = date('Y-m-d'); // Default to today if empty
                }
                
                if (!empty($data['iade_tarihi'])) {
                    $data['iade_tarihi'] = Date::dttoeng($data['iade_tarihi']);
                } else {
                    $data['iade_tarihi'] = null;
                }

                if (!empty($data['ikame_alis_tarihi'])) {
                    $data['ikame_alis_tarihi'] = Date::dttoeng($data['ikame_alis_tarihi']);
                }
                if (!empty($data['ikame_iade_tarihi'])) {
                    $data['ikame_iade_tarihi'] = Date::dttoeng($data['ikame_iade_tarihi']);
                }
                $data['olusturan_kullanici_id'] = $_SESSION['user_id'] ?? null;

                // İkame araç bilgileri - servis tarafından verilen araç
                $ikame_arac_id = !empty($data['ikame_arac_id']) ? intval($data['ikame_arac_id']) : null;
                $ikame_plaka = trim($data['ikame_plaka'] ?? '');

                // İkame plaka girildiyse yeni araç kaydı oluştur veya mevcut ikame aracı bul
                if (!empty($ikame_plaka) && !$ikame_arac_id) {
                    // Aynı plaka ile daha önce ikame araç kaydedilmiş mi kontrol et
                    $mevcutIkame = $Arac->getDb()->prepare("SELECT id FROM araclar WHERE plaka = :plaka AND firma_id = :firma_id AND silinme_tarihi IS NULL LIMIT 1");
                    $mevcutIkame->execute(['plaka' => $ikame_plaka, 'firma_id' => $_SESSION['firma_id']]);
                    $mevcutIkameRow = $mevcutIkame->fetch(PDO::FETCH_OBJ);

                    if ($mevcutIkameRow) {
                        $ikame_arac_id = $mevcutIkameRow->id;
                        // Mevcut kaydı güncelle - aracı tekrar aktif hale getir (aktif_mi = 1)
                        $updateStmt = $Arac->getDb()->prepare("UPDATE araclar SET ikame_mi = 1, aktif_mi = 1, arac_tipi = 'ikame', mulkiyet = 'İkame Araç', marka = :marka, model = :model WHERE id = :id");
                        $updateStmt->execute([
                            'marka' => $data['ikame_marka'] ?? null,
                            'model' => $data['ikame_model'] ?? null,
                            'id' => $ikame_arac_id
                        ]);
                    } else {
                        // Yeni ikame araç kaydı oluştur
                        $ikameAracData = [
                            'firma_id' => $_SESSION['firma_id'],
                            'plaka' => $ikame_plaka,
                            'marka' => $data['ikame_marka'] ?? null,
                            'model' => $data['ikame_model'] ?? null,
                            'arac_tipi' => 'ikame',
                            'mulkiyet' => 'İkame Araç',
                            'aktif_mi' => 1,
                            'ikame_mi' => 1,
                            'baslangic_km' => $data['ikame_teslim_km'] ?? 0,
                            'guncel_km' => $data['ikame_teslim_km'] ?? 0
                        ];
                        $encryptedId = $Arac->saveWithAttr($ikameAracData);
                        $ikame_arac_id = Security::decrypt($encryptedId);
                    }
                }
                $data['ikame_arac_id'] = $ikame_arac_id;

                // Boş değerleri null yap
                foreach ($data as $key => $value) {
                    if ($value === '') {
                        $data[$key] = null;
                    }
                }

                // Servis çıkışı yapılıyorsa (iade_tarihi set) ve ikame araç varsa → otomatik iade
                $isServisCikisi = !empty($data['iade_tarihi']);
                $oncekiServis = $servis_id > 0 ? $Servis->find($servis_id) : null;
                $oncekiIadeTarihi = $oncekiServis ? $oncekiServis->iade_tarihi : null;
                $yeniServisCikisi = $isServisCikisi && empty($oncekiIadeTarihi); // İlk kez çıkış yapılıyorsa

                if ($isServisCikisi && !empty($data['ikame_plaka']) && empty($data['ikame_iade_km'])) {
                    throw new Exception("İkame araç kullanıldıysa, iade KM bilgisi zorunludur.");
                }

                $savedEncryptedId = $Servis->saveWithAttr($data);
                $target_servis_id = $servis_id > 0 ? $servis_id : \App\Helper\Security::decrypt($savedEncryptedId);

                // Araç KM güncelle (eğer çıkış KM girildiyse)
                if (!empty($data['cikis_km'])) {
                    $Arac->updateKm($arac_id, $data['cikis_km']);
                } elseif (!empty($data['giris_km'])) {
                    $Arac->updateKm($arac_id, $data['giris_km']);
                }

                // === İKAME ARAÇ OTOMATİK ZİMMET / İADE ===
                $ikameMessages = [];
                
                if ($servis_id == 0 && $ikame_arac_id) {
                    // YENİ SERVİS KAYDI: Araç personelin zimmetindeyse, ikame aracı personele zimmetle
                    $aktifZimmet = $Zimmet->getAktifZimmetByArac($arac_id);
                    if ($aktifZimmet) {
                        $personel_id = $aktifZimmet->personel_id;
                        
                        // İkame aracın boşta olduğunu kontrol et
                        $ikameZimmet = $Zimmet->getAktifZimmetByArac($ikame_arac_id);
                        if (!$ikameZimmet) {
                            // İkame aracı personele zimmetle
                            $zimmetData = [
                                'firma_id' => $_SESSION['firma_id'],
                                'arac_id' => $ikame_arac_id,
                                'personel_id' => $personel_id,
                                'zimmet_tarihi' => $data['servis_tarihi'],
                                'teslim_km' => $data['ikame_teslim_km'] ?? null,
                                'notlar' => 'İkame araç olarak otomatik zimmetlendi (Servis: ' . ($data['ikame_plaka'] ?? '') . ' → ' . ($aktifZimmet->personel_adi ?? '') . ')',
                                'durum' => 'aktif',
                                'olusturan_kullanici_id' => $_SESSION['user_id'] ?? null
                            ];
                            $Zimmet->saveWithAttr($zimmetData);
                            $ikameMessages[] = 'İkame araç personele zimmetlendi.';
                        }
                    }
                }

                if ($yeniServisCikisi && $ikame_arac_id) {
                    // SERVİS ÇIKIŞI: İkame aracı iade et ve asıl aracı tekrar personele zimmetle
                    
                    // 1. İkame aracın aktif zimmetini iade et
                    $ikameAktifZimmet = $Zimmet->getAktifZimmetByArac($ikame_arac_id);
                    if ($ikameAktifZimmet) {
                        $personel_id_iade = $ikameAktifZimmet->personel_id;
                        $Zimmet->iadeEt($ikameAktifZimmet->id, $data['ikame_iade_km'] ?? null, 'Servis çıkışı sonrası ikame araç otomatik iade edildi.');
                        $ikameMessages[] = 'İkame araç iade edildi.';

                        // 2. İkame araç KM güncelle
                        if (!empty($data['ikame_iade_km'])) {
                            $Arac->updateKm($ikame_arac_id, $data['ikame_iade_km']);
                        }

                        // 3. Asıl aracı personele geri zimmetle. Personelin başka aktif
                        // araçları olabilir; burada yalnızca asıl aracın boşta olması gerekir.
                        $asilAracMevcutZimmet = $Zimmet->getAktifZimmetByArac($arac_id);
                        if (!$asilAracMevcutZimmet) {
                            $geriZimmetData = [
                                'firma_id' => $_SESSION['firma_id'],
                                'arac_id' => $arac_id,
                                'personel_id' => $personel_id_iade,
                                'zimmet_tarihi' => $data['iade_tarihi'],
                                'teslim_km' => $data['cikis_km'] ?? null,
                                'notlar' => 'Servis çıkışı sonrası asıl araç geri zimmetlendi.',
                                'durum' => 'aktif',
                                'olusturan_kullanici_id' => $_SESSION['user_id'] ?? null
                            ];
                            $Zimmet->saveWithAttr($geriZimmetData);
                            $ikameMessages[] = 'Asıl araç personele geri zimmetlendi.';
                        }
                    }
                    
                    // İkame iade tarihini güncelle ve aracı pasife çek
                    if ($target_servis_id > 0) {
                        $pdo = $Arac->getDb();
                        $ikame_iade_tarihi_val = !empty($data['ikame_iade_tarihi']) ? $data['ikame_iade_tarihi'] : date('Y-m-d');
                        $stmt = $pdo->prepare("UPDATE arac_servis_kayitlari SET ikame_iade_tarihi = ? WHERE id = ? AND firma_id = ?");
                        $stmt->execute([$ikame_iade_tarihi_val, $target_servis_id, $_SESSION['firma_id']]);

                        // İkame aracı pasife çek (Artık listede görünmemeli)
                        $stmtPasif = $pdo->prepare("UPDATE araclar SET aktif_mi = 0 WHERE id = ? AND firma_id = ?");
                        $stmtPasif->execute([$ikame_arac_id, $_SESSION['firma_id']]);
                    }
                }

                $message = $servis_id > 0 ? "Servis kaydı güncellendi." : "Servis kaydı eklendi.";
                if (!empty($ikameMessages)) {
                    $message .= ' ' . implode(' ', $ikameMessages);
                }
                echo json_encode(['status' => 'success', 'message' => $message]);
                break;

            case 'servis-sil':
                $id = intval($_POST['id'] ?? 0);
                $aciklama = trim($_POST['aciklama'] ?? '');
                if ($id <= 0) {
                    throw new Exception("Geçersiz servis kaydı ID.");
                }

                if (empty($aciklama)) {
                    throw new Exception("Silme işlemi için açıklama girmek zorunludur.");
                }

                // Silmeden önce servis bilgisini al
                $silinecekServis = $Servis->find($id);
                $Servis->softDelete($id);

                // Logla
                $SystemLog = new SystemLogModel();
                $userId = $_SESSION['user_id'] ?? 0;
                $servisTarih = $silinecekServis->tarih ?? '';
                $SystemLog->logAction($userId, 'Servis Kaydı Silme', "ID: {$id}, Tarih: {$servisTarih} servis kaydı silindi.\nAçıklama: {$aciklama}", SystemLogModel::LEVEL_IMPORTANT);

                echo json_encode(['status' => 'success', 'message' => 'Servis kaydı silindi.']);
                break;

            case 'servis-listesi':
                $arac_id = isset($_POST['arac_id']) && $_POST['arac_id'] !== '' ? intval($_POST['arac_id']) : null;
                $baslangic = null;
                if (!empty($_POST['baslangic'])) {
                    $d = DateTime::createFromFormat('d.m.Y', $_POST['baslangic']);
                    if ($d)
                        $baslangic = $d->format('Y-m-d');
                }
                $bitis = null;
                if (!empty($_POST['bitis'])) {
                    $d = DateTime::createFromFormat('d.m.Y', $_POST['bitis']);
                    if ($d)
                        $bitis = $d->format('Y-m-d');
                }

                if ($baslangic || $bitis) {
                    // Eğer sadece biri seçildiyse diğerini varsayılan yap
                    if (!$baslangic)
                        $baslangic = date('Y-m-01');
                    if (!$bitis)
                        $bitis = date('Y-m-t');

                    $kayitlar = $Servis->getByDateRange($baslangic, $bitis, $arac_id);
                    $stats = $Servis->getStats(null, null, $baslangic, $bitis, $arac_id);
                } elseif ($arac_id) {
                    $kayitlar = $Servis->getByArac($arac_id);
                    $stats = $Servis->getStats(null, null, null, null, $arac_id);
                } else {
                    $kayitlar = $Servis->all();
                    $stats = $Servis->getStats(date('Y'), date('m')); // Varsayılan aylık stats
                }

                echo json_encode(['status' => 'success', 'data' => $kayitlar, 'stats' => $stats]);
                break;

            case 'servis-detay':
                $id = intval($_POST['id'] ?? 0);
                $kayit = $Servis->find($id);

                if (!$kayit) {
                    throw new Exception("Servis kaydı bulunamadı.");
                }

                if ($kayit->servis_tarihi)
                    $kayit->servis_tarihi = Date::dmY($kayit->servis_tarihi);
                if ($kayit->iade_tarihi)
                    $kayit->iade_tarihi = Date::dmY($kayit->iade_tarihi);
                if ($kayit->ikame_alis_tarihi)
                    $kayit->ikame_alis_tarihi = Date::dmY($kayit->ikame_alis_tarihi);
                if ($kayit->ikame_iade_tarihi)
                    $kayit->ikame_iade_tarihi = Date::dmY($kayit->ikame_iade_tarihi);

                echo json_encode(['status' => 'success', 'data' => $kayit]);
                break;

            case 'get-arac-puantaj-table':
                $yil = intval($_GET['year'] ?? date('Y'));
                $ay = str_pad($_GET['month'] ?? date('m'), 2, '0', STR_PAD_LEFT);
                $arac_id = isset($_GET['arac_id']) && $_GET['arac_id'] !== '' ? intval($_GET['arac_id']) : null;

                $puantajData = $Km->getMonthlyPuantaj($yil, $ay, $arac_id);
                $gunSayisi = date('t', strtotime("$yil-$ay-01"));

                ob_start();
                ?>
                <div class="table-responsive" style="max-height: 70vh;">
                    <table class="table table-bordered table-sm table-hover align-middle mb-0" id="puantajTable">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th class="text-center sticky-col-1 fw-bold">SIRA</th>
                                <th class="sticky-col-2 fw-bold">PLAKA</th>
                                <th class="sticky-col-3 fw-bold">MARKA / MODEL</th>
                                <?php for ($i = 1; $i <= $gunSayisi; $i++):
                                    $isSunday = date('N', strtotime("$yil-$ay-$i")) == 7;
                                    ?>
                                    <th class="text-center <?= $isSunday ? 'weekend-header' : '' ?>" colspan="3"><?= $i ?></th>
                                <?php endfor; ?>
                                <th class="text-center bg-primary text-white">AYLIK TOPLAM</th>
                            </tr>
                            <tr>
                                <th class="sticky-col-1 bg-light p-1">
                                    <input type="text" class="form-control form-control-xs table-filter text-center" data-col="0"
                                        placeholder="SIF">
                                </th>
                                <th class="sticky-col-2 bg-light p-1">
                                    <input type="text" class="form-control form-control-xs table-filter" data-col="1"
                                        placeholder="PLAKA">
                                </th>
                                <th class="sticky-col-3 bg-light p-1">
                                    <input type="text" class="form-control form-control-xs table-filter" data-col="2" placeholder="ARA">
                                </th>
                                <?php for ($i = 1; $i <= $gunSayisi; $i++):
                                    $isSunday = date('N', strtotime("$yil-$ay-$i")) == 7;
                                    ?>
                                    <th class="text-center km-col km-start-col d-none <?= $isSunday ? 'weekend-header' : '' ?>"
                                        style="font-size: 9px;">Bas.</th>
                                    <th class="text-center km-col km-end-col d-none <?= $isSunday ? 'weekend-header' : '' ?>"
                                        style="font-size: 9px;">Bit.</th>
                                    <th class="text-center km-total-col <?= $isSunday ? 'weekend-header' : '' ?>" style="font-size: 9px;">KM
                                    </th>
                                <?php endfor; ?>
                                <th class="bg-primary bg-opacity-10"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($puantajData)): ?>
                                <tr>
                                    <td colspan="<?= ($gunSayisi * 3) + 4 ?>" class="text-center py-4 text-muted">Arama kriterlerine uygun
                                        araç kaydı bulunamadı.</td>
                                </tr>
                            <?php else: ?>
                                <?php $sira = 1;
                                foreach ($puantajData as $arac_id => $row):
                                    $aylikToplam = 0;
                                    ?>
                                    <tr>
                                        <td class="text-center sticky-col-1 bg-white"><?= $sira++ ?></td>
                                        <td class="fw-bold sticky-col-2 text-primary cursor-pointer btn-arac-detay bg-white"
                                            data-id="<?= Security::encrypt($arac_id) ?>"><?= $row['info']['plaka'] ?></td>
                                        <td class="sticky-col-3 bg-white text-truncate" style="max-width: 15rem;">
                                            <?= ($row['info']['marka'] ?? '-') . ' ' . ($row['info']['model'] ?? '') ?>
                                        </td>
                                        <?php for ($i = 1; $i <= $gunSayisi; $i++):
                                            $gunData = $row['gunler'][$i] ?? null;
                                            $yapilan = $gunData ? (float) $gunData['yapilan'] : 0;
                                            if ($yapilan < 0) $yapilan = 0; // Bitiş KM yoksa negatif gelebilir, 0 sayalım
                                            $aylikToplam += $yapilan;
                                            $isSunday = date('N', strtotime("$yil-$ay-$i")) == 7;
                                            $cellClass = $isSunday ? 'weekend-cell' : '';

                                            $tooltip = '';
                                            if ($gunData && (!empty($gunData['created_at']) || !empty($gunData['giren_kullanici']))) {
                                                $tarihStr = !empty($gunData['created_at']) ? date('d.m.Y H:i', strtotime($gunData['created_at'])) : '-';
                                                $kisiStr = !empty($gunData['giren_kullanici']) ? htmlspecialchars($gunData['giren_kullanici'], ENT_QUOTES, 'UTF-8') : '-';
                                                $tooltip = 'data-bs-toggle="tooltip" data-bs-html="true" data-bs-placement="top" title="<div class=\'text-center\'><span class=\'fw-bold\'>' . $kisiStr . '</span><br><small class=\'opacity-75\'>' . $tarihStr . '</small></div>"';
                                            }
                                            
                                            $baslangicIsZero = $gunData && isset($gunData['baslangic']) && (float)$gunData['baslangic'] == 0;
                                            $bitisIsZero = $gunData && isset($gunData['bitis']) && (float)$gunData['bitis'] == 0;
                                            ?>
                                            <td class="text-center km-col km-start-col d-none bg-light <?= $cellClass ?> km-ctx-target <?= $baslangicIsZero ? 'km-cell-zero' : '' ?>"
                                                data-arac-id="<?= Security::encrypt($arac_id) ?>" 
                                                data-km-id="<?= $gunData && isset($gunData['id']) ? Security::encrypt($gunData['id']) : '' ?>"
                                                data-day="<?= $i ?>" data-type="baslangic"
                                                <?= $tooltip ?>>
                                                <?= $gunData ? number_format($gunData['baslangic'], 0, ',', '.') : '-' ?>
                                            </td>
                                            <td class="text-center km-col km-end-col d-none bg-light <?= $cellClass ?> km-ctx-target <?= $bitisIsZero ? 'km-cell-zero' : '' ?>"
                                                data-arac-id="<?= Security::encrypt($arac_id) ?>" 
                                                data-km-id="<?= $gunData && isset($gunData['id']) ? Security::encrypt($gunData['id']) : '' ?>"
                                                data-day="<?= $i ?>" data-type="bitis" <?= $tooltip ?>>
                                                <?= $gunData ? number_format($gunData['bitis'], 0, ',', '.') : '-' ?>
                                            </td>
                                            <td class="text-center km-total-col fw-bold <?= $yapilan > 0 ? 'text-dark' : 'text-muted opacity-50' ?> <?= $cellClass ?> km-ctx-target"
                                                data-arac-id="<?= Security::encrypt($arac_id) ?>" 
                                                data-km-id="<?= $gunData && isset($gunData['id']) ? Security::encrypt($gunData['id']) : '' ?>"
                                                data-day="<?= $i ?>" data-type="yapilan"
                                                <?= $tooltip ?>>
                                                <?= $yapilan > 0 ? number_format($yapilan, 0, ',', '.') : '-' ?>
                                            </td>
                                        <?php endfor; ?>
                                        <td class="text-center bg-light-blue fw-800 text-primary"
                                            data-arac-id="<?= Security::encrypt($arac_id) ?>" data-type="row-total">
                                            <?= number_format($aylikToplam, 0, ',', '.') ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot class="sticky-footer">
                            <tr class="fw-bold">
                                <td class="sticky-col-1 bg-light"></td>
                                <td colspan="2" class="text-center sticky-footer-label-span bg-light border-end-2">GÜNLÜK TOPLAMLAR</td>
                                <?php
                                $genelAyToplam = 0;
                                for ($i = 1; $i <= $gunSayisi; $i++):
                                    $gunlukBaslangic = 0;
                                    $gunlukBitis = 0;
                                    $gunlukToplam = 0;
                                    if (!empty($puantajData)) {
                                        foreach ($puantajData as $row) {
                                            $gd = $row['gunler'][$i] ?? null;
                                            if ($gd) {
                                                $yapVal = (float) ($gd['yapilan'] ?? 0);
                                                $gunlukBaslangic += (float) ($gd['baslangic'] ?? 0);
                                                $gunlukBitis += (float) ($gd['bitis'] ?? 0);
                                                $gunlukToplam += ($yapVal > 0 ? $yapVal : 0);
                                            }
                                        }
                                    }
                                    $genelAyToplam += $gunlukToplam;
                                    ?>
                                    <td class="text-center km-col km-start-col d-none" data-day="<?= $i ?>" data-type="col-baslangic">
                                        <?= $gunlukBaslangic > 0 ? number_format($gunlukBaslangic, 0, ',', '.') : '-' ?>
                                    </td>
                                    <td class="text-center km-col km-end-col d-none" data-day="<?= $i ?>" data-type="col-bitis">
                                        <?= $gunlukBitis > 0 ? number_format($gunlukBitis, 0, ',', '.') : '-' ?>
                                    </td>
                                    <td class="text-center km-total-col text-dark" data-day="<?= $i ?>" data-type="col-yapilan">
                                        <?= $gunlukToplam > 0 ? number_format($gunlukToplam, 0, ',', '.') : '-' ?>
                                    </td>
                                <?php endfor; ?>
                                <td class="text-center text-primary fw-bold fs-6" id="puantajGrandTotal">
                                    <?= number_format($genelAyToplam, 0, ',', '.') ?>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <style>
                    #puantajTable {
                        border-collapse: separate !important;
                        border-spacing: 0 !important;
                        width: 100% !important;
                        font-size: 11px;
                        border: 1px solid #dee2e6;
                    }

                    #puantajTable.table-bordered> :not(caption)>*>* {
                        border-width: 1px !important;
                    }

                    .table-responsive {
                        max-height: calc(100vh - 350px) !important;
                        overflow: auto !important;
                        border-radius: 8px;
                        box-shadow: 0 0 10px rgba(0, 0, 0, 0.05);
                    }

                    /* Sticky Header & Footer */
                    #puantajTable thead th {
                        background: #f1f3f7 !important;
                        z-index: 30;
                        vertical-align: middle;
                        text-align: center;
                        white-space: nowrap;
                        color: #495057;
                        border: 1px solid #dee2e6 !important;
                    }

                    .sticky-footer {
                        position: sticky !important;
                        bottom: 0 !important;
                        z-index: 40 !important;
                    }

                    .sticky-footer td {
                        background: #f8f9fa !important;
                        border-top: 2px solid #adb5bd !important;
                        border-bottom: 0 !important;
                        position: sticky !important;
                        bottom: 0 !important;
                        z-index: 41 !important;
                        height: 40px;
                        vertical-align: middle;
                    }

                    /* Sticky Columns */
                    .sticky-col-1,
                    .sticky-col-2,
                    .sticky-col-3 {
                        position: sticky !important;
                        z-index: 25 !important;
                        border-right: 1px solid #dee2e6 !important;
                    }

                    .sticky-col-1 {
                        left: 0;
                        min-width: 40px;
                        width: 40px;
                    }

                    .sticky-col-2 {
                        left: 40px;
                        min-width: 100px;
                        width: 100px;
                    }

                    .sticky-col-3 {
                        left: 140px;
                        min-width: 160px;
                        width: 160px;
                        border-right: 2px solid #adb5bd !important;
                    }

                    .sticky-footer-label-span {
                        position: sticky !important;
                        left: 40px !important;
                        z-index: 45 !important;
                        background: #f8f9fa !important;
                    }

                    .bg-light-blue {
                        background-color: #f0f7ff !important;
                    }

                    [data-bs-theme="dark"] .bg-light-blue {
                        background-color: #2b394e !important;
                    }

                    .sticky-footer .sticky-col-3 {
                        z-index: 45 !important;
                        bottom: 0 !important;
                    }

                    /* Filtrations */
                    .form-control-xs {
                        height: 24px;
                        padding: 2px 5px;
                        font-size: 10px;
                        border-radius: 4px;
                        border: 1px solid #ced4da;
                        background-color: #fff;
                    }

                    .form-control-xs:focus {
                        border-color: #0d6efd;
                        box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.15);
                    }

                    /* Weekend Highlighting */
                    .weekend-header {
                        background-color: #fff5f5 !important;
                        color: #dc3545 !important;
                    }

                    .weekend-cell {
                        background-color: #fffafa !important;
                    }

                    /* Helper Classes */
                    .fw-800 {
                        font-weight: 800;
                    }

                    .border-end-2 {
                        border-right: 2px solid #adb5bd !important;
                    }

                    [data-bs-theme="dark"] #puantajTable thead th {
                        background: #2e3548 !important;
                        color: #ced4da;
                    }

                    [data-bs-theme="dark"] .sticky-col-1,
                    [data-bs-theme="dark"] .sticky-col-2,
                    [data-bs-theme="dark"] .sticky-col-3,
                    [data-bs-theme="dark"] .bg-white {
                        background: #2a3042 !important;
                    }

                    [data-bs-theme="dark"] .bg-light {
                        background: #32394e !important;
                    }

                    [data-bs-theme="dark"] .sticky-footer td {
                        background: #2e3548 !important;
                        border-top-color: #495057 !important;
                    }

                    [data-bs-theme="dark"] .weekend-header {
                        background-color: #3d2b2b !important;
                    }

                    [data-bs-theme="dark"] .weekend-cell {
                        background-color: #352626 !important;
                    }
                    .km-cell-zero {
                        background-color: rgba(220, 53, 69, 0.15) !important;
                        color: #dc3545 !important;
                        font-weight: bold !important;
                    }
                </style>
                <?php
                $html = ob_get_clean();
                header('Content-Type: text/html');
                die($html);
                break;

            case 'get-arac-ozel-puantaj':
                $yil = intval($_GET['year'] ?? date('Y'));
                $ay = str_pad($_GET['month'] ?? date('m'), 2, '0', STR_PAD_LEFT);
                $arac_id = intval(Security::decrypt($_GET['id'] ?? '0'));

                if ($arac_id <= 0) {
                    throw new Exception("Geçersiz araç ID.");
                }

                $data = $Km->getSingleVehicleMonthlyPuantaj($yil, $ay, $arac_id);
                if (!$data) {
                    throw new Exception("Araç bilgisi bulunamadı.");
                }

                $monthName = Date::monthName($ay);

                ob_start();
                ?>
                <div id="printableArea">
                    <div class="alert alert-soft-info d-flex align-items-center mb-3 no-print" role="alert">
                        <i class="bx bxs-info-circle fs-4 me-2"></i>
                        <div>
                            <strong>İpucu:</strong> Tablodaki hücrelere <strong>tıklayarak</strong> Excel gibi veri girişi
                            yapabilirsiniz. Ok tuşları ve Enter ile hücreler arası geçiş yapabilirsiniz.
                        </div>
                    </div>
                    <div class="report-header">
                        <div class="report-title"><?= $yil ?>                 <?= $monthName ?> Ayı Araç Puantaj Cetveli</div>
                        <div class="report-info-grid">
                            <div class="info-item">
                                <span class="info-label">PLAKA:</span>
                                <span class="info-value"><?= htmlspecialchars($data['info']->plaka) ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">ŞOFÖR:</span>
                                <span
                                    class="info-value"><?= htmlspecialchars($data['info']->sofor_adi ?? 'Zimmetli Personel Yok') ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">ARAÇ:</span>
                                <span
                                    class="info-value"><?= htmlspecialchars(($data['info']->marka ?? '') . ' ' . ($data['info']->model ?? '')) ?></span>
                            </div>
                        </div>
                    </div>

                    <table class="report-table">
                        <thead>
                            <tr>
                                <th style="width: 60px;">TARİH</th>
                                <th>BAŞLANGIÇ KM</th>
                                <th>BİTİŞ KM</th>
                                <th>TOPLAM KM</th>
                                <th style="width: 100px;">İMZA</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $genelToplam = 0;
                            // Başlangıç KM'sini belirle: İlk kayıttan önceki en son bitiş veya aracın baslangic_km'si
                            $lastBitis = (float) ($data['info']->baslangic_km ?? 0);

                            // Ay içindeki her gün için dön
                            for ($i = 1; $i <= $data['gunSayisi']; $i++) {
                                $gunData = $data['gunler'][$i] ?? null;

                                // Eğer o gün kayıt varsa ve başlangıç null değilse
                                if ($gunData && $gunData['baslangic'] !== null) {
                                    $baslangicGoster = (float) $gunData['baslangic'];
                                } else {
                                    // Kayıt yoksa bir önceki günün bitişini göster
                                    $baslangicGoster = $lastBitis;
                                }

                                $bitisGoster = $gunData ? (float) $gunData['bitis'] : 0;
                                $yapilan = $gunData ? (float) $gunData['yapilan'] : 0;
                                $genelToplam += $yapilan;

                                // Eğer o gün için bitiş girilmişse, bir sonraki günün başlangıcı için sakla
                                if ($bitisGoster > 0) {
                                    $lastBitis = $bitisGoster;
                                }

                                $tarih = str_pad($i, 2, '0', STR_PAD_LEFT) . '.' . $ay . '.' . $yil;

                                $tooltip = '';
                                if ($gunData && (!empty($gunData['created_at']) || !empty($gunData['giren_kullanici']))) {
                                    $tarihStr = !empty($gunData['created_at']) ? date('d.m.Y H:i', strtotime($gunData['created_at'])) : '-';
                                    $kisiStr = !empty($gunData['giren_kullanici']) ? htmlspecialchars($gunData['giren_kullanici'], ENT_QUOTES, 'UTF-8') : '-';
                                    $tooltip = 'data-bs-toggle="tooltip" data-bs-html="true" data-bs-placement="top" title="<div class=\'text-center\'><span class=\'fw-bold\'>' . $kisiStr . '</span><br><small class=\'opacity-75\'>' . $tarihStr . '</small></div>"';
                                }

                                $baslangicIsZero = $gunData && isset($gunData['baslangic']) && (float)$gunData['baslangic'] == 0 && $gunData['baslangic'] !== null;
                                $bitisIsZero = $gunData && isset($gunData['bitis']) && (float)$gunData['bitis'] == 0 && $gunData['bitis'] !== null;
                                ?>
                                <tr class="km-quick-row" data-date="<?= $tarih ?>" data-arac-id="<?= $arac_id ?>"
                                    data-arac-encrypt="<?= Security::encrypt($arac_id) ?>" data-day="<?= $i ?>"
                                    data-id="<?= $gunData['id'] ?? '' ?>" <?= $tooltip ?>>
                                    <td class="text-center fw-bold"><?= $tarih ?></td>
                                    <td class="text-center km-editable <?= $baslangicIsZero ? 'km-cell-zero' : '' ?>" data-type="baslangic" data-day="<?= $i ?>" contenteditable="true">
                                        <?= ($gunData && $gunData['baslangic'] !== null && (float)$gunData['baslangic'] == 0) ? '0' : ($baslangicGoster > 0 ? (int) $baslangicGoster : '') ?>
                                    </td>
                                    <td class="text-center km-editable <?= $bitisIsZero ? 'km-cell-zero' : '' ?>" data-type="bitis" data-day="<?= $i ?>" contenteditable="true">
                                        <?= ($gunData && $gunData['bitis'] !== null && (float)$gunData['bitis'] == 0) ? '0' : ($bitisGoster > 0 ? (int) $bitisGoster : '') ?>
                                    </td>
                                    <td class="text-center fw-bold yapilan-km <?= $yapilan > 0 ? 'text-primary' : '' ?>"
                                        data-day="<?= $i ?>">
                                        <?= $yapilan > 0 ? number_format($yapilan, 0, ',', '.') : '-' ?>
                                    </td>
                                    <td></td>
                                </tr>
                                <?php
                            }
                            ?>
                        </tbody>
                        <tfoot>
                            <tr class="fw-bold bg-light">
                                <td colspan="3" class="text-end">GENEL TOPLAM:</td>
                                <td class="text-center text-primary" style="font-size: 14px;">
                                    <?= number_format($genelToplam, 0, ',', '.') ?> KM
                                </td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <?php $prefix = isset($_GET['full_print']) ? '' : 'views/arac-takip/'; ?>
                <div class="text-end mt-3 no-print">
                    <button type="button" class="btn btn-secondary me-2" data-bs-dismiss="modal">Kapat</button>
                    <a href="<?= $prefix ?>export-cetvel.php?id=<?= $_GET['id'] ?>&year=<?= $yil ?>&month=<?= $ay ?>"
                        class="btn btn-success me-2">
                        <i class="mdi mdi-file-excel me-1"></i> Excel'e Aktar
                    </a>
                    <button type="button" class="btn btn-primary"
                        onclick="window.open('<?= $prefix ?>api.php?action=get-arac-ozel-puantaj&id=<?= $_GET['id'] ?>&year=<?= $yil ?>&month=<?= $ay ?>&full_print=1', '_blank')">
                        <i class="mdi mdi-printer me-1"></i> Yazdır
                    </button>
                </div>
                <?php if (isset($_GET['full_print'])): ?>
                    <script>
                        window.onload = function () {
                            setTimeout(() => {
                                window.print();
                                window.onafterprint = function () { window.close(); }
                            }, 500);
                        }
                    </script>
                <?php endif; ?>
                <style>
                    /* Modal/Screen Styles */
                    .report-header {
                        margin-bottom: 20px;
                        border-bottom: 2px solid #333;
                        padding-bottom: 10px;
                    }

                    .report-title {
                        font-size: 20px;
                        font-weight: 800;
                        text-align: center;
                        margin-bottom: 15px;
                        text-transform: uppercase;
                        color: #1a1a1a;
                    }

                    .report-info-grid {
                        display: grid;
                        grid-template-columns: repeat(3, 1fr);
                        gap: 10px;
                    }

                    .info-item {
                        background: #f8f9fa;
                        border: 1px solid #dee2e6;
                        padding: 8px 12px;
                        border-radius: 4px;
                        display: flex;
                        flex-direction: column;
                    }

                    .info-label {
                        font-size: 10px;
                        font-weight: 700;
                        color: #6c757d;
                        margin-bottom: 2px;
                    }

                    .info-value {
                        font-size: 14px;
                        font-weight: 700;
                        color: #333;
                    }

                    .report-table {
                        width: 100%;
                        border-collapse: collapse;
                        margin-top: 10px;
                        border: 1px solid #333;
                    }

                    .report-table th {
                        background: #333;
                        color: #fff;
                        padding: 8px;
                        font-size: 12px;
                        text-align: center;
                        border: 1px solid #333;
                    }

                    .km-editable {
                        cursor: cell;
                        transition: background-color 0.2s;
                    }

                    .km-editable:hover {
                        background-color: #fff8e1 !important;
                    }

                    .bg-soft-danger {
                        background-color: #f8d7da !important;
                    }

                    .km-cell-zero {
                        background-color: rgba(220, 53, 69, 0.15) !important;
                        color: #dc3545 !important;
                        font-weight: bold !important;
                    }

                    .km-editable:focus {
                        background-color: #fff !important;
                        outline: 2px solid #556ee6 !important;
                        outline-offset: -2px;
                        z-index: 10;
                        box-shadow: 0 0 10px rgba(85, 110, 230, 0.3) !important;
                    }

                    .km-editable:empty::before {
                        content: '-';
                        color: #ccc;
                    }

                    .bg-soft-success {
                        background-color: #d4edda !important;
                    }

                    .bg-soft-warning {
                        background-color: #fff3cd !important;
                    }

                    .bg-soft-danger {
                        background-color: #f8d7da !important;
                    }

                    .report-table td {
                        padding: 5px 8px;
                        border: 1px solid #333;
                        font-size: 12px;
                        height: 24px;
                    }

                    .report-table .text-primary {
                        color: #0062cc !important;
                    }

                    @media print {
                        @page {
                            size: A4 portrait;
                            margin: 10mm !important;
                        }

                        body {
                            background: #fff !important;
                        }

                        .container,
                        .container-fluid {
                            width: 100% !important;
                            max-width: none !important;
                            padding: 0 !important;
                            margin: 0 !important;
                        }

                        .report-header {
                            border-bottom: 3px solid #000 !important;
                        }

                        .info-item {
                            border: 2px solid #000 !important;
                            background: #fff !important;
                            -webkit-print-color-adjust: exact;
                            print-color-adjust: exact;
                        }

                        .report-table {
                            border: 2px solid #000 !important;
                        }

                        .report-table th,
                        .report-table td {
                            border: 1px solid #000 !important;
                        }

                        .no-print {
                            display: none !important;
                        }
                    }
                </style>
                <?php
                $html = ob_get_clean();
                if (isset($_GET['full_print'])) {
                    header('Content-Type: text/html; charset=UTF-8');
                    ?>
                    <!DOCTYPE html>
                    <html lang="tr">

                    <head>
                        <meta charset="UTF-8">
                        <title><?= $yil ?>                     <?= $monthName ?> Araç Puantaj Cetveli</title>
                        <link href="../../assets/css/bootstrap.min.css" rel="stylesheet" type="text/css" />
                        <style>
                            body {
                                background: #fff !important;
                            }

                            @media print {
                                body {
                                    background: #fff !important;
                                }

                                .no-print {
                                    display: none !important;
                                }
                            }
                        </style>
                    </head>

                    <body class="bg-white">
                        <div class="container py-4">
                            <?= $html ?>
                        </div>
                    </body>

                    </html>
                    <?php
                    exit;
                }
                header('Content-Type: text/html; charset=UTF-8');
                die($html);
                break;

            // =============================================
            // ARAÇ PERFORMANS RAPORU
            // =============================================
            case 'arac-performans':
                $baslangic = $_GET['baslangic'] ?? null;
                $bitis = $_GET['bitis'] ?? null;

                if (!$baslangic)
                    $baslangic = date('Y-m-01');
                if (!$bitis)
                    $bitis = date('Y-m-t');

                // Yakıt özeti (araç bazlı)
                $yakitOzet = $Yakit->getRangeOzet($baslangic, $bitis);
                // KM özeti (araç bazlı)
                $kmOzet = $Km->getRangeOzet($baslangic, $bitis);
                // Servis kayıtları
                $servisKayitlar = $Servis->getByDateRange($baslangic, $bitis);

                // Aktif zimmetleri (sürücüleri) al
                $aktifZimmetler = $Zimmet->getAktifZimmetler();
                $surucuMap = [];
                foreach ($aktifZimmetler as $z) {
                    $surucuMap[$z->arac_id] = $z->personel_adi;
                }

                // Servis verilerini araç bazlı grupla
                $servisMap = [];
                foreach ($servisKayitlar as $sk) {
                    $aid = $sk->arac_id;
                    if (!isset($servisMap[$aid])) {
                        $servisMap[$aid] = ['sayi' => 0, 'maliyet' => 0, 'plaka' => $sk->plaka, 'marka' => $sk->marka, 'model' => $sk->model];
                    }
                    $servisMap[$aid]['sayi']++;
                    $servisMap[$aid]['maliyet'] += floatval($sk->tutar ?? 0);
                }

                // Araçları birleştir
                $aracPerformans = [];
                $aracIdSet = [];

                // Yakıt verilerinden
                foreach ($yakitOzet as $y) {
                    $aracIdSet[$y->arac_id] = true;
                    if (!isset($aracPerformans[$y->arac_id])) {
                        $aracPerformans[$y->arac_id] = [
                            'arac_id' => $y->arac_id,
                            'plaka' => $y->plaka,
                            'marka' => $y->marka,
                            'model' => $y->model,
                            'toplam_litre' => 0,
                            'yakit_maliyet' => 0,
                            'toplam_km' => 0,
                            'servis_sayisi' => 0,
                            'servis_maliyet' => 0,
                            'surucu' => $surucuMap[$y->arac_id] ?? null
                        ];
                    }
                    $aracPerformans[$y->arac_id]['toplam_litre'] = floatval($y->toplam_litre);
                    $aracPerformans[$y->arac_id]['yakit_maliyet'] = floatval($y->toplam_tutar);
                }

                // KM verilerinden
                foreach ($kmOzet as $k) {
                    $aracIdSet[$k->arac_id] = true;
                    if (!isset($aracPerformans[$k->arac_id])) {
                        $aracPerformans[$k->arac_id] = [
                            'arac_id' => $k->arac_id,
                            'plaka' => $k->plaka,
                            'marka' => $k->marka,
                            'model' => $k->model,
                            'toplam_litre' => 0,
                            'yakit_maliyet' => 0,
                            'toplam_km' => 0,
                            'servis_sayisi' => 0,
                            'servis_maliyet' => 0,
                            'surucu' => $surucuMap[$k->arac_id] ?? null
                        ];
                    }
                    $aracPerformans[$k->arac_id]['toplam_km'] = floatval($k->toplam_km);
                }

                // Servis verilerinden
                foreach ($servisMap as $aid => $s) {
                    if (!isset($aracPerformans[$aid])) {
                        $aracPerformans[$aid] = [
                            'arac_id' => $aid,
                            'plaka' => $s['plaka'],
                            'marka' => $s['marka'],
                            'model' => $s['model'],
                            'toplam_litre' => 0,
                            'yakit_maliyet' => 0,
                            'toplam_km' => 0,
                            'servis_sayisi' => 0,
                            'servis_maliyet' => 0,
                            'surucu' => $surucuMap[$aid] ?? null
                        ];
                    }
                    $aracPerformans[$aid]['servis_sayisi'] = $s['sayi'];
                    $aracPerformans[$aid]['servis_maliyet'] = $s['maliyet'];
                }

                $aracList = array_values($aracPerformans);

                // Aylık trend verileri (yakıt bazlı)
                $trendSql = "SELECT 
                        DATE_FORMAT(y.tarih, '%Y-%m') as ay,
                        COALESCE(SUM(y.yakit_miktari), 0) as toplam_litre,
                        COALESCE(SUM(y.toplam_tutar), 0) as toplam_tutar
                    FROM arac_yakit_kayitlari y
                    WHERE y.firma_id = :firma_id
                    AND y.silinme_tarihi IS NULL
                    AND y.tarih BETWEEN :baslangic AND :bitis
                    GROUP BY DATE_FORMAT(y.tarih, '%Y-%m')
                    ORDER BY ay ASC";
                $trendStmt = $Yakit->getDb()->prepare($trendSql);
                $trendStmt->execute([
                    'firma_id' => $_SESSION['firma_id'],
                    'baslangic' => $baslangic,
                    'bitis' => $bitis
                ]);
                $aylikTrend = $trendStmt->fetchAll(PDO::FETCH_OBJ);

                // KM aylık trend
                $kmTrendSql = "SELECT 
                        DATE_FORMAT(k.tarih, '%Y-%m') as ay,
                        COALESCE(SUM(k.yapilan_km), 0) as toplam_km
                    FROM arac_km_kayitlari k
                    WHERE k.firma_id = :firma_id
                    AND k.silinme_tarihi IS NULL
                    AND k.tarih BETWEEN :baslangic AND :bitis
                    GROUP BY DATE_FORMAT(k.tarih, '%Y-%m')
                    ORDER BY ay ASC";
                $kmTrendStmt = $Km->getDb()->prepare($kmTrendSql);
                $kmTrendStmt->execute([
                    'firma_id' => $_SESSION['firma_id'],
                    'baslangic' => $baslangic,
                    'bitis' => $bitis
                ]);
                $kmAylikTrend = $kmTrendStmt->fetchAll(PDO::FETCH_OBJ);

                // Özet bilgiler
                $toplamLitre = array_sum(array_column($aracList, 'toplam_litre'));
                $toplamYakitMaliyet = array_sum(array_column($aracList, 'yakit_maliyet'));
                $toplamKm = array_sum(array_column($aracList, 'toplam_km'));
                $toplamServisMaliyet = array_sum(array_column($aracList, 'servis_maliyet'));
                $toplamServisSayisi = array_sum(array_column($aracList, 'servis_sayisi'));
                $aracSayisi = count($aracList);

                // En çok/az sıralamaları
                $enCokYakit = null;
                $enAzYakit = null;
                $enCokKm = null;
                $enAzKm = null;
                $enCokServis = null;

                $yakitArr = array_filter($aracList, fn($a) => $a['toplam_litre'] > 0);
                if (!empty($yakitArr)) {
                    usort($yakitArr, fn($a, $b) => $b['toplam_litre'] <=> $a['toplam_litre']);
                    $enCokYakit = $yakitArr[0];
                    $enAzYakit = end($yakitArr);
                }

                $kmArr = array_filter($aracList, fn($a) => $a['toplam_km'] > 0);
                if (!empty($kmArr)) {
                    usort($kmArr, fn($a, $b) => $b['toplam_km'] <=> $a['toplam_km']);
                    $enCokKm = $kmArr[0];
                    $enAzKm = end($kmArr);
                }

                $servisArr = array_filter($aracList, fn($a) => $a['servis_sayisi'] > 0);
                if (!empty($servisArr)) {
                    usort($servisArr, fn($a, $b) => $b['servis_sayisi'] <=> $a['servis_sayisi']);
                    $enCokServis = $servisArr[0];
                }

                echo json_encode([
                    'status' => 'success',
                    'araclar' => $aracList,
                    'yakit_trend' => $aylikTrend,
                    'km_trend' => $kmAylikTrend,
                    'summary' => [
                        'toplam_litre' => $toplamLitre,
                        'toplam_yakit_maliyet' => $toplamYakitMaliyet,
                        'toplam_km' => $toplamKm,
                        'toplam_servis_maliyet' => $toplamServisMaliyet,
                        'toplam_servis_sayisi' => $toplamServisSayisi,
                        'arac_sayisi' => $aracSayisi,
                        'toplam_maliyet' => $toplamYakitMaliyet + $toplamServisMaliyet,
                        'en_cok_yakit' => $enCokYakit,
                        'en_az_yakit' => $enAzYakit,
                        'en_cok_km' => $enCokKm,
                        'en_az_km' => $enAzKm,
                        'en_cok_servis' => $enCokServis
                    ],
                    'baslangic' => $baslangic,
                    'bitis' => $bitis
                ]);
                break;

            case 'get-arac-analiz':
                $arac_id = intval($_GET['arac_id'] ?? 0);
                $baslangic = $_GET['baslangic'] ?? date('Y-m-01');
                $bitis = $_GET['bitis'] ?? date('Y-m-t');

                if ($arac_id <= 0) throw new Exception("Araç seçimi zorunludur.");

                // Seçilen dönem verileri
                $yakitData = $Yakit->getByDateRange($baslangic, $bitis, $arac_id);
                $kmData = $Km->getByDateRange($baslangic, $bitis, $arac_id);
                $servisData = $Servis->getByDateRange($baslangic, $bitis, $arac_id);

                // Bir önceki dönem (Kıyaslama için)
                $diff = (strtotime($bitis) - strtotime($baslangic)) + 86400;
                $prev_baslangic = date('Y-m-d', strtotime($baslangic) - $diff);
                $prev_bitis = date('Y-m-d', strtotime($baslangic) - 86400);

                $prevYakit = $Yakit->getStats(null, null, $prev_baslangic, $prev_bitis, $arac_id);
                $prevKm = $Km->getStats(null, null, $prev_baslangic, $prev_bitis, $arac_id);

                $currentYakitVal = array_sum(array_column($yakitData, 'yakit_miktari'));
                $currentKmVal = array_sum(array_column($kmData, 'yapilan_km'));

                echo json_encode([
                    'status' => 'success',
                    'current' => [
                        'yakit' => floatval($currentYakitVal),
                        'km' => floatval($currentKmVal),
                        'yakit_maliyet' => floatval(array_sum(array_column($yakitData, 'toplam_tutar'))),
                        'servis_maliyet' => floatval(array_sum(array_column($servisData, 'tutar'))),
                        'servis_sayisi' => count($servisData)
                    ],
                    'prev' => [
                        'yakit' => floatval($prevYakit ? $prevYakit->toplam_litre : 0),
                        'km' => floatval($prevKm ? $prevKm->toplam_km : 0)
                    ],
                    'charts' => [
                        'yakit' => $yakitData,
                        'km' => $kmData
                    ]
                ]);
                break;


            case 'arac-karsilastirma':
                $donemler = $_POST['donemler'] ?? []; // ['2026/01', '2026/02']
                $arac_id = isset($_POST['arac_id']) ? intval($_POST['arac_id']) : 0;
                $baslangic = $_POST['baslangic'] ?? null;
                $bitis = $_POST['bitis'] ?? null;

                $periods = [];
                if (!empty($donemler) && is_array($donemler)) {
                    foreach ($donemler as $d) {
                        $p = str_replace(['/', '-'], '', (string)$d);
                        if (strlen($p) == 6) {
                            $periods[] = $p;
                        }
                    }
                } elseif ($baslangic && $bitis) {
                    $start = new DateTime(substr($baslangic, 0, 4) . '-' . substr($baslangic, 4, 2) . '-01');
                    $end = new DateTime(substr($bitis, 0, 4) . '-' . substr($bitis, 4, 2) . '-01');
                    
                    while ($start <= $end) {
                        $periods[] = $start->format('Ym');
                        $start->modify('+1 month');
                    }
                }

                if (empty($periods)) {
                    for ($i = 3; $i >= 1; $i--) {
                        $periods[] = date('Ym', strtotime("-$i months"));
                    }
                }

                sort($periods);

                if ($arac_id > 0) {
                    $arac_data = $Arac->getById($arac_id);
                    $aracListesi = $arac_data ? [$arac_data] : [];
                } else {
                    $aracListesi = $Arac->all();
                }

                if (!$aracListesi) {
                    $aracListesi = [];
                }
                
                $karsilastirmaData = [];
                foreach ($aracListesi as $arac) {
                    $karsilastirmaData[$arac->id] = [
                        'id' => $arac->id,
                        'plaka' => $arac->plaka,
                        'marka' => $arac->marka,
                        'model' => $arac->model,
                        'departman' => $arac->departmani ?? '',
                        'donemler' => []
                    ];
                }

                $summary = [
                    'toplam_arac' => count($aracListesi),
                    'toplam_donem' => count($periods),
                    'donemler' => []
                ];

                foreach ($periods as $p) {
                    $y = (int)substr($p, 0, 4);
                    $m = (int)substr($p, 4, 2);
                    
                    $yakitOzet = $Yakit->getAylikOzet($y, $m);
                    $kmOzet = $Km->getAylikOzet($y, $m);
                    
                    $yakitMap = [];
                    if ($yakitOzet) {
                        foreach ($yakitOzet as $y_row) { $yakitMap[$y_row->arac_id] = $y_row; }
                    }
                    
                    $kmMap = [];
                    if ($kmOzet) {
                        foreach ($kmOzet as $k_row) { $kmMap[$k_row->arac_id] = $k_row; }
                    }
                    
                    $donemLitre = 0;
                    $donemTutar = 0;
                    $donemKm = 0;

                    foreach ($karsilastirmaData as $aid => &$adata) {
                        $y_data = $yakitMap[$aid] ?? null;
                        $k_data = $kmMap[$aid] ?? null;
                        
                        $litre = $y_data ? floatval($y_data->toplam_litre) : 0;
                        $tutar = $y_data ? floatval($y_data->toplam_tutar) : 0;
                        $km = $k_data ? floatval($k_data->toplam_km) : 0;
                        
                        $adata['donemler'][$p] = [
                            'litre' => $litre,
                            'tutar' => $tutar,
                            'km' => $km,
                            'ortalama' => ($km > 0) ? round(($litre / $km) * 100, 2) : 0
                        ];

                        $donemLitre += $litre;
                        $donemTutar += $tutar;
                        $donemKm += $km;
                    }

                    $summary['donemler'][$p] = [
                        'donem' => $y . '/' . str_pad($m, 2, '0', STR_PAD_LEFT),
                        'toplam_litre' => $donemLitre,
                        'toplam_tutar' => $donemTutar,
                        'toplam_km' => $donemKm,
                        'ortalama' => ($donemKm > 0) ? round(($donemLitre / $donemKm) * 100, 2) : 0
                    ];
                }

                echo json_encode([
                    'status' => 'success',
                    'debug' => [
                        'periods_count' => count($periods),
                        'arac_count' => count($aracListesi)
                    ],
                    'periods' => $periods,
                    'data' => array_values($karsilastirmaData),
                    'summary' => $summary
                ]);
                break;

            case 'get-km-onay-yapmayanlar':
                $yesterday = date('Y-m-d', strtotime('-1 day'));
                $today = date('Y-m-d');
                $now = date('H:i');

                $list = [];

                // 1. Yesterday Sabah
                $res = $KmBildirim->getUnreported($yesterday, 'sabah');
                foreach ($res as $r) {
                    $r->gecikme_turu = 'Dün Sabah';
                    $r->hedef_tarih = $yesterday;
                    $r->hedef_tur = 'sabah';
                    $list[] = $r;
                }

                // 2. Yesterday Akşam
                $res = $KmBildirim->getUnreported($yesterday, 'aksam');
                foreach ($res as $r) {
                    $r->gecikme_turu = 'Dün Akşam';
                    $r->hedef_tarih = $yesterday;
                    $r->hedef_tur = 'aksam';
                    $list[] = $r;
                }

                // 3. Today Sabah (if after 08:00)
                if ($now >= '08:00') {
                    $res = $KmBildirim->getUnreported($today, 'sabah');
                    foreach ($res as $r) {
                        $r->gecikme_turu = 'Bugün Sabah';
                        $r->hedef_tarih = $today;
                        $r->hedef_tur = 'sabah';
                        $list[] = $r;
                    }
                }

                // 4. Today Akşam (if after 17:00)
                if ($now >= '17:00') {
                    $res = $KmBildirim->getUnreported($today, 'aksam');
                    foreach ($res as $r) {
                        $r->gecikme_turu = 'Bugün Akşam';
                        $r->hedef_tarih = $today;
                        $r->hedef_tur = 'aksam';
                        $list[] = $r;
                    }
                }

                $aksamEksikSayilari = $KmBildirim->getEveningMissingCounts(30);
                foreach ($list as $item) {
                    $item->son_30_gun_aksam_eksik = $aksamEksikSayilari[(int) $item->personel_id] ?? 0;
                }

                echo json_encode(['status' => 'success', 'data' => $list]);
                break;

            case 'send-km-bildirim-hatirlatma':
                $personel_id = intval($_POST['personel_id'] ?? 0);
                $tarih = $_POST['tarih'] ?? '';
                $tur = $_POST['tur'] ?? '';

                if (!$personel_id)
                    throw new Exception("Personel ID geçersiz.");

                $turFmt = $tur === 'sabah' ? 'Sabah' : 'Akşam';
                $tarihFmt = date('d.m.Y', strtotime($tarih));
                $message = "{$tarihFmt} tarihli {$turFmt} bildirimini yapmadınız, Lütfen yapınız.";

                // Bildirim gönder
                $Bildirim = new \App\Model\BildirimModel();
                
                // Personelin bağlı olduğu kullanıcıyı bul
                $pdo = $Arac->getDb();
                $stmt = $pdo->prepare("SELECT id FROM users WHERE personel_id = ? AND durum = 'Aktif'");
                $stmt->execute([$personel_id]);
                $userIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

                foreach ($userIds as $uid) {
                    $Bildirim->createNotification(
                        $uid,
                        'KM Bildirim Hatırlatması',
                        $message,
                        'views/personel-pwa/index.php?page=ana-sayfa',
                        'bell',
                        'warning',
                        \App\Model\UserNotificationPreferenceModel::TYPE_KM
                    );

                    // Push
                    try {
                        $push = new \App\Service\PushNotificationService();
                        $push->sendToUser($uid, [
                            'title' => 'KM Bildirim Hatırlatması',
                            'body' => $message,
                            'url' => 'index_pwa.php' 
                        ], true, \App\Model\UserNotificationPreferenceModel::TYPE_KM);
                    } catch (\Exception $e) {
                        // Log but ignore
                    }
                }

                echo json_encode(['status' => 'success', 'message' => 'Hatırlatma başarıyla gönderildi.']);
                break;

            case 'onayli-km-guncelle':
                if (!\App\Service\Gate::allows('onaylikm_duzenle')) {
                    throw new Exception("Bu işlemi yapmaya yetkiniz yoktur.");
                }

                $id = intval($_POST['id'] ?? 0);
                $newKm = intval($_POST['km'] ?? 0);
                $arac_id = intval($_POST['arac_id'] ?? 0);
                $newTarih = trim($_POST['tarih'] ?? '');
                $newTur = trim($_POST['tur'] ?? '');

                if ($id <= 0) throw new Exception("Geçersiz bildirim ID.");
                if ($newKm < 0) throw new Exception("KM değeri negatif olamaz.");
                if (empty($newTarih)) throw new Exception("Tarih alanı zorunludur.");
                if ($newTur !== 'sabah' && $newTur !== 'aksam') throw new Exception("Geçersiz tür.");

                $bildirim = $KmBildirim->find($id);
                if (!$bildirim) throw new Exception("Bildirim bulunamadı.");

                $eskiTarih = $bildirim->tarih;
                $eskiTur = $bildirim->tur;

                // Mükerrer kontrolü
                if ($KmBildirim->checkDuplicate($arac_id, $newTarih, $newTur, $id)) {
                    throw new Exception("Seçtiğiniz tarihte ({$newTarih}) ve türde ({$newTur}) bu araç için zaten aktif bir kayıt mevcuttur.");
                }

                $inputAciklama = trim($_POST['aciklama'] ?? '');
                $finalAciklama = $inputAciklama !== '' ? $inputAciklama : $bildirim->aciklama;

                // 1. Bildirimi Güncelle
                $KmBildirim->saveWithAttr([
                    'id' => $id,
                    'tarih' => $newTarih,
                    'tur' => $newTur,
                    'onaylanan_km' => $newKm,
                    'aciklama' => $finalAciklama,
                    'durum' => 'onaylandi',
                    'onaylayan_id' => $_SESSION['user_id'] ?? null,
                    'onay_tarihi' => date('Y-m-d H:i:s'),
                    'guncelleme_tarihi' => date('Y-m-d H:i:s')
                ]);

                // 2. KM Kayıtlarını Güncelle
                if ($eskiTarih !== $newTarih || $eskiTur !== $newTur) {
                    // Eski tarihteki kaydı bul ve eski türün KM değerini sıfırla veya kaydı tamamen sil (eğer her iki tür de boşaldıysa)
                    $eskiKmKaydi = $Km->kayitVarMi($arac_id, $eskiTarih, null, true);
                    if ($eskiKmKaydi) {
                        if ($eskiTur === 'sabah') {
                            $yeniBaslangic = 0;
                            $yeniBitis = $eskiKmKaydi->bitis_km;
                        } else {
                            $yeniBaslangic = $eskiKmKaydi->baslangic_km;
                            $yeniBitis = 0;
                        }

                        if ($yeniBaslangic == 0 && $yeniBitis == 0) {
                            $Km->delete($eskiKmKaydi->id);
                        } else {
                            $yapilan_km = ($yeniBitis > $yeniBaslangic && $yeniBaslangic > 0) ? ($yeniBitis - $yeniBaslangic) : 0;
                            $Km->saveWithAttr([
                                'id' => $eskiKmKaydi->id,
                                'baslangic_km' => $yeniBaslangic,
                                'bitis_km' => $yeniBitis
                            ]);
                        }
                    }
                }

                // Yeni tarihte ve türde KM kaydı oluştur veya güncelle
                $yeniKmKaydi = $Km->kayitVarMi($arac_id, $newTarih, null, true);
                if ($yeniKmKaydi) {
                    if ($newTur === 'sabah') {
                        $baslangic_km = $newKm;
                        $bitis_km = $yeniKmKaydi->bitis_km;
                    } else {
                        $baslangic_km = $yeniKmKaydi->baslangic_km;
                        $bitis_km = $newKm;
                    }

                    $yapilan_km = ($bitis_km > $baslangic_km && $baslangic_km > 0) ? ($bitis_km - $baslangic_km) : 0;

                    $Km->saveWithAttr([
                        'id' => $yeniKmKaydi->id,
                        'baslangic_km' => $baslangic_km,
                        'bitis_km' => $bitis_km,
                        'aciklama' => $finalAciklama
                    ]);
                } else {
                    // Yeni kayıt oluştur
                    if ($newTur === 'sabah') {
                        $baslangic_km = $newKm;
                        $bitis_km = 0;
                    } else {
                        $baslangic_km = 0;
                        $bitis_km = $newKm;
                    }

                    $yapilan_km = ($bitis_km > $baslangic_km && $baslangic_km > 0) ? ($bitis_km - $baslangic_km) : 0;

                    $Km->saveWithAttr([
                        'firma_id' => $_SESSION['firma_id'],
                        'arac_id' => $arac_id,
                        'tarih' => $newTarih,
                        'baslangic_km' => $baslangic_km,
                        'bitis_km' => $bitis_km,
                        'aciklama' => $finalAciklama,
                        'olusturan_kullanici_id' => $_SESSION['user_id']
                    ]);
                }

                // 3. Aracın güncel KM değerini güncelle
                $Arac->updateKm($arac_id, $newKm);

                $SystemLog = new \App\Model\SystemLogModel();
                $SystemLog->logAction($_SESSION['user_id'] ?? null, 'KM Bildirim Düzenleme', "KM Bildirim ID: {$id}, Araç ID: {$arac_id}, Yeni KM: {$newKm} olarak güncellendi.", \App\Model\SystemLogModel::LEVEL_IMPORTANT);

                echo json_encode(['status' => 'success', 'message' => 'Onaylı KM kaydı ve sistem kayıtları başarıyla güncellendi.']);
                break;

            case 'get-km-onay-list-server-side':
                $status = $_POST['status'] ?? 'beklemede';
                if (!in_array($status, ['beklemede', 'onaylandi', 'reddedildi'])) {
                    throw new Exception("Geçersiz durum.");
                }

                $res = $KmBildirim->getServerSideReports($status, $_POST);
                
                $data = [];
                $userId = $_SESSION['user_id'] ?? null;
                $hasEditPermission = \App\Service\Gate::allows('onaylikm_duzenle');

                foreach ($res['data'] as $report) {
                    $nested = [];
                    $nested['id'] = $report->id;
                    $nested['tarih'] = date('d.m.Y', strtotime($report->tarih));
                    $nested['olusturma_tarihi'] = date('d.m.Y H:i', strtotime($report->olusturma_tarihi));
                    $nested['tur'] = $report->tur === 'sabah' 
                        ? '<span class="badge bg-soft-warning text-warning"><i class="bx bx-sun me-1"></i> Sabah</span>'
                        : '<span class="badge bg-soft-info text-info"><i class="bx bx-moon me-1"></i> Akşam</span>';
                    
                    // Personel formatting
                    $personelResim = $report->personel_resim ? \App\Helper\Helper::base_url($report->personel_resim) : 'assets/images/users/avatar-blank.png';
                    $nested['personel'] = '
                        <div class="d-flex align-items-center">
                            <img src="' . $personelResim . '" class="avatar-xs rounded-circle me-2" alt="avatar" style="object-fit: cover;">
                            <div class="flex-grow-1">
                                <h6 class="font-size-14 mb-0 fw-bold text-dark">' . htmlspecialchars($report->personel_adi) . '</h6>
                            </div>
                        </div>';

                    // Arac formatting
                    $nested['arac'] = '
                        <div>
                            <span class="badge bg-light text-dark font-size-12 border border-secondary border-opacity-25 px-2 py-1 mb-1">' . htmlspecialchars($report->plaka) . '</span>
                            <small class="d-block text-muted">' . htmlspecialchars($report->marka . ' ' . $report->model) . '</small>
                        </div>';

                    // KM columns
                    $baslangic_km = floatval($report->sabah_km);
                    $bitis_km_val = floatval($report->bitis_km);
                    $today_km_text = '';
                    if ($report->tur === 'aksam') {
                        if ($baslangic_km > 0) {
                            $today_km_text = '<br><small class="text-muted">(' . number_format($bitis_km_val - $baslangic_km, 0, ',', '.') . ' KM Bugün)</small>';
                        } else {
                            $today_km_text = '<br><small class="text-danger">(0 KM Bugün)</small>';
                        }
                    }
                    $nested['bitis_km'] = number_format($report->bitis_km, 0, ',', '.') . ' KM' . $today_km_text;

                    $nested['onaylanan_km'] = '';
                    if ($status === 'onaylandi') {
                        $onaylanan_km_val = floatval($report->onaylanan_km ?: $report->bitis_km);
                        $today_onay_km_text = '';
                        if ($report->tur === 'aksam') {
                            if ($baslangic_km > 0) {
                                $today_onay_km_text = '<br><small class="text-muted">(' . number_format($onaylanan_km_val - $baslangic_km, 0, ',', '.') . ' KM Bugün)</small>';
                            } else {
                                $today_onay_km_text = '<br><small class="text-danger">(0 KM Bugün)</small>';
                            }
                        }
                        $nested['onaylanan_km'] = number_format($onaylanan_km_val, 0, ',', '.') . ' KM' . $today_onay_km_text;
                    }
                    
                    $aciklamaHtml = htmlspecialchars($report->aciklama ?: '-');
                    if ($status === 'beklemede' && !empty($report->ai_onaylanmama_nedeni)) {
                        $aiNeden = (string) $report->ai_onaylanmama_nedeni;
                        $aciklamaHtml .= '
                            <div class="mt-1">
                                <button type="button" class="btn p-0 border-0 bg-transparent w-100 text-start btn-km-ai-reason"
                                    data-ai-reason="' . htmlspecialchars($aiNeden, ENT_QUOTES, 'UTF-8') . '"
                                    data-plaka="' . htmlspecialchars((string) $report->plaka, ENT_QUOTES, 'UTF-8') . '"
                                    title="Yapay zekâ kararının ayrıntısını göster">
                                <span class="badge bg-soft-warning text-dark border border-warning-subtle text-wrap text-start w-100 p-2" style="font-size: 0.75rem; font-weight: 500; line-height: 1.35; white-space: normal; cursor: pointer;">
                                    <i class="bx bx-bot text-warning me-1 fs-6 align-middle"></i>
                                    <strong class="text-dark">YZ Onaylamadı:</strong> ' . htmlspecialchars($aiNeden, ENT_QUOTES, 'UTF-8') . '
                                    <i class="bx bx-info-circle ms-1 align-middle"></i>
                                </span>
                                </button>
                            </div>';
                    }
                    $nested['aciklama'] = $aciklamaHtml;
                    
                    // Resim button
                    $resimBtn = '-';
                    if ($report->resim_yolu) {
                        $resimBtn = '
                            <button type="button" class="btn btn-sm btn-soft-info btn-view-km-img" 
                                    data-img="views/arac-takip/km-foto.php?id=' . (int) $report->id . '"
                                    data-plaka="' . htmlspecialchars($report->plaka) . '"
                                    data-date="' . date('d.m.Y', strtotime($report->tarih)) . '"
                                    data-tur="' . ucfirst($report->tur) . '">
                                <i class="bx bx-image-alt"></i>
                            </button>';
                    }
                    $nested['resim'] = $resimBtn;

                    // Actions formatting based on status
                    if ($status === 'beklemede') {
                        $nested['islem'] = '
                            <div class="btn-group">
                                <button type="button" class="btn btn-sm btn-success btn-km-onayla" 
                                        data-id="' . $report->id . '" 
                                        data-arac-id="' . $report->arac_id . '"
                                        data-km="' . $report->bitis_km . '"
                                        data-plaka="' . htmlspecialchars($report->plaka) . '"
                                        data-tur="' . $report->tur . '"
                                        data-tarih="' . $report->tarih . '">
                                    <i class="bx bx-check"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-warning btn-km-duzelt-onayla text-white" 
                                        data-id="' . $report->id . '" 
                                        data-arac-id="' . $report->arac_id . '"
                                        data-km="' . $report->bitis_km . '"
                                        data-plaka="' . htmlspecialchars($report->plaka) . '"
                                        data-personel="' . htmlspecialchars($report->personel_adi) . '"
                                        data-tur="' . $report->tur . '"
                                        data-tarih="' . $report->tarih . '"
                                        title="Düzelt ve Onayla">
                                    <i class="bx bx-edit-alt"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-danger btn-km-reddet" data-id="' . $report->id . '">
                                    <i class="bx bx-x"></i>
                                </button>
                            </div>';
                    } else if ($status === 'onaylandi') {
                        $actionHtml = '<div class="d-flex justify-content-center gap-1">';
                        if ($report->resim_yolu) {
                            $actionHtml .= '
                                <button type="button" class="btn btn-sm btn-soft-info btn-view-km-img" 
                                        data-img="views/arac-takip/km-foto.php?id=' . (int) $report->id . '"
                                        data-plaka="' . htmlspecialchars($report->plaka) . '"
                                        data-date="' . date('d.m.Y', strtotime($report->tarih)) . '"
                                        data-tur="' . ucfirst($report->tur) . '">
                                    <i class="bx bx-image-alt"></i>
                                </button>';
                        }
                        if ($hasEditPermission) {
                            $actionHtml .= '
                                <button type="button" class="btn btn-sm btn-soft-warning btn-edit-approved-km" 
                                        data-id="' . $report->id . '"
                                        data-arac-id="' . $report->arac_id . '"
                                        data-plaka="' . htmlspecialchars($report->plaka) . '"
                                        data-date="' . date('d.m.Y', strtotime($report->tarih)) . '"
                                        data-date-raw="' . $report->tarih . '"
                                        data-tur="' . $report->tur . '"
                                        data-km="' . ($report->onaylanan_km ?: $report->bitis_km) . '"
                                        data-aciklama="' . htmlspecialchars($report->aciklama ?: '') . '">
                                    <i class="bx bx-edit"></i>
                                </button>';
                        }
                        $actionHtml .= '</div>';
                        $nested['islem'] = $actionHtml;
                    } else if ($status === 'reddedildi') {
                        $actionHtml = '<div class="d-flex justify-content-center gap-1">';
                        if ($report->resim_yolu) {
                            $actionHtml .= '
                                <button type="button" class="btn btn-sm btn-soft-info btn-view-km-img" 
                                        data-img="views/arac-takip/km-foto.php?id=' . (int) $report->id . '"
                                        data-plaka="' . htmlspecialchars($report->plaka) . '"
                                        data-date="' . date('d.m.Y', strtotime($report->tarih)) . '"
                                        data-tur="' . ucfirst($report->tur) . '">
                                    <i class="bx bx-image-alt"></i>
                                </button>';
                        }
                        if ($hasEditPermission) {
                            $actionHtml .= '
                                <button type="button" class="btn btn-sm btn-soft-warning btn-edit-approved-km" 
                                        data-id="' . $report->id . '"
                                        data-arac-id="' . $report->arac_id . '"
                                        data-plaka="' . htmlspecialchars($report->plaka) . '"
                                        data-date="' . date('d.m.Y', strtotime($report->tarih)) . '"
                                        data-date-raw="' . $report->tarih . '"
                                        data-tur="' . $report->tur . '"
                                        data-km="' . ($report->onaylanan_km ?: $report->bitis_km) . '"
                                        data-aciklama="' . htmlspecialchars($report->aciklama ?: '') . '">
                                    <i class="bx bx-edit"></i>
                                </button>';
                        }
                        $actionHtml .= '</div>';
                        $nested['islem'] = $actionHtml;
                    }

                    // Extra fields for Rejected tab
                    if ($status === 'reddedildi') {
                        $nested['red_nedeni'] = '
                            <span class="text-danger">' . htmlspecialchars($report->red_nedeni ?: 'Neden belirtilmedi') . '</span>
                            <small class="d-block text-muted mt-1">Reddeden: ' . htmlspecialchars($report->onaylayan_adi ?: '') . '</small>';
                    }

                    // Extra fields for Approved tab
                    if ($status === 'onaylandi') {
                        $onaylayanHtml = !empty($report->ai_onay_mi)
                            ? '<span class="badge bg-soft-primary text-primary"><i class="bx bx-bot me-1"></i>Yapay Zekâ Otomatik Onay</span>'
                            : '<span class="d-block">' . htmlspecialchars($report->onaylayan_adi ?: '-') . '</span>';
                        $nested['onaylayan_tarih'] = '
                            ' . $onaylayanHtml . '
                            <small class="text-muted">' . ($report->onay_tarihi ? date('d.m.Y H:i', strtotime($report->onay_tarihi)) : '-') . '</small>';
                    }

                    // Extra checkbox for Pending tab
                    if ($status === 'beklemede') {
                        $nested['checkbox'] = '
                            <div class="form-check font-size-16">
                                <input class="form-check-input km-checkbox" type="checkbox" data-id="' . $report->id . '" data-tur="' . $report->tur . '" data-tarih="' . $report->tarih . '">
                                <label class="form-check-label"></label>
                            </div>';
                    }

                    $data[] = $nested;
                }

                echo json_encode([
                    "draw" => intval($res['draw']),
                    "recordsTotal" => intval($res['recordsTotal']),
                    "recordsFiltered" => intval($res['recordsFiltered']),
                    "data" => $data
                ]);
                break;

            case 'get-mobile-km-onaylari':
                $status = $_POST['status'] ?? $_GET['show'] ?? $_POST['show'] ?? 'pending';
                $page = (int)($_POST['page'] ?? $_GET['page'] ?? 1);
                $perPage = (int)($_POST['perPage'] ?? $_GET['perPage'] ?? 15);
                $search = trim($_POST['search'] ?? $_GET['search'] ?? '');

                $counts = $KmBildirim->getReportCounts();
                $result = $KmBildirim->getMobilePaginatedReports($status, $page, $perPage, $search);

                echo json_encode([
                    'status' => 'success',
                    'counts' => $counts,
                    'pagination' => [
                        'page' => $result['page'],
                        'perPage' => $result['perPage'],
                        'total' => $result['total'],
                        'totalPages' => $result['totalPages']
                    ],
                    'reports' => $result['data']
                ]);
                break;

            case 'get-km-image-cleanup-count':
                $dateRange = $_POST['date_range'] ?? '';
                $startDate = '';
                $endDate = '';

                if (!empty($dateRange)) {
                    $separator = '';
                    if (strpos($dateRange, ' - ') !== false) {
                        $separator = ' - ';
                    } else if (strpos($dateRange, ' to ') !== false) {
                        $separator = ' to ';
                    }

                    if (!empty($separator)) {
                        $parts = explode($separator, $dateRange);
                        $startParts = explode('.', trim($parts[0]));
                        if (count($startParts) === 3) {
                            $startDate = $startParts[2] . '-' . $startParts[1] . '-' . $startParts[0];
                        }
                        $endParts = explode('.', trim($parts[1]));
                        if (count($endParts) === 3) {
                            $endDate = $endParts[2] . '-' . $endParts[1] . '-' . $endParts[0];
                        }
                    } else {
                        $parts = explode('.', trim($dateRange));
                        if (count($parts) === 3) {
                            $startDate = $parts[2] . '-' . $parts[1] . '-' . $parts[0];
                            $endDate = $startDate;
                        }
                    }
                }

                $dbObj = new \App\Core\Db();
                $db = $dbObj->getConnection();
                
                $sql = "SELECT COUNT(*) FROM arac_km_bildirimleri WHERE resim_yolu IS NOT NULL AND resim_yolu != '' AND silinme_tarihi IS NULL";
                $params = [];
                if (!empty($startDate) && !empty($endDate)) {
                    $sql .= " AND tarih BETWEEN :start AND :end";
                    $params['start'] = $startDate;
                    $params['end'] = $endDate;
                } else {
                    echo json_encode(['status' => 'success', 'count' => 0]);
                    break;
                }
                
                $stmt = $db->prepare($sql);
                $stmt->execute($params);
                $count = intval($stmt->fetchColumn());
                
                echo json_encode(['status' => 'success', 'count' => $count]);
                break;

            case 'start-km-image-cleanup':
                $dateRange = $_POST['date_range'] ?? '';
                $startDate = '';
                $endDate = '';

                if (!empty($dateRange)) {
                    $separator = '';
                    if (strpos($dateRange, ' - ') !== false) {
                        $separator = ' - ';
                    } else if (strpos($dateRange, ' to ') !== false) {
                        $separator = ' to ';
                    }

                    if (!empty($separator)) {
                        $parts = explode($separator, $dateRange);
                        $startParts = explode('.', trim($parts[0]));
                        if (count($startParts) === 3) {
                            $startDate = $startParts[2] . '-' . $startParts[1] . '-' . $startParts[0];
                        }
                        $endParts = explode('.', trim($parts[1]));
                        if (count($endParts) === 3) {
                            $endDate = $endParts[2] . '-' . $endParts[1] . '-' . $endParts[0];
                        }
                    } else {
                        $parts = explode('.', trim($dateRange));
                        if (count($parts) === 3) {
                            $startDate = $parts[2] . '-' . $parts[1] . '-' . $parts[0];
                            $endDate = $startDate;
                        }
                    }
                }

                $dbObj = new \App\Core\Db();
                $db = $dbObj->getConnection();

                $sql = "
                    SELECT akb.id, akb.resim_yolu, a.plaka 
                    FROM arac_km_bildirimleri akb
                    INNER JOIN araclar a ON akb.arac_id = a.id
                    WHERE akb.resim_yolu IS NOT NULL 
                      AND akb.resim_yolu != ''
                      AND akb.silinme_tarihi IS NULL
                ";
                $params = [];
                if (!empty($startDate) && !empty($endDate)) {
                    $sql .= " AND akb.tarih BETWEEN :start AND :end";
                    $params['start'] = $startDate;
                    $params['end'] = $endDate;
                } else {
                    echo json_encode(['status' => 'error', 'message' => 'Geçersiz tarih aralığı.']);
                    break;
                }

                $stmt = $db->prepare($sql);
                $stmt->execute($params);
                $records = $stmt->fetchAll(PDO::FETCH_OBJ);

                $archiveDir = dirname(dirname(__DIR__)) . '/uploads/temp_archive';
                $zipPath = dirname(dirname(__DIR__)) . '/uploads/km_resimleri_arsiv.zip';
                $zipUrl = 'uploads/km_resimleri_arsiv.zip';

                if (!is_dir($archiveDir)) {
                    mkdir($archiveDir, 0755, true);
                }

                $copiedCount = 0;
                $filesToDelete = [];
                $recordIdsToUpdate = [];

                foreach ($records as $r) {
                    $sourceFile = dirname(dirname(__DIR__)) . '/' . $r->resim_yolu;
                    if (file_exists($sourceFile) && is_file($sourceFile)) {
                        $plakaDirName = preg_replace('/[^A-Za-z0-9]/', '_', $r->plaka);
                        $targetSubdir = $archiveDir . '/' . $plakaDirName;
                        if (!is_dir($targetSubdir)) {
                            mkdir($targetSubdir, 0755, true);
                        }
                        
                        $filename = basename($r->resim_yolu);
                        $targetFile = $targetSubdir . '/' . $filename;
                        
                        if (copy($sourceFile, $targetFile)) {
                            $copiedCount++;
                            $filesToDelete[] = $sourceFile;
                            $recordIdsToUpdate[] = $r->id;
                        }
                    } else {
                        $recordIdsToUpdate[] = $r->id;
                    }
                }

                if ($copiedCount > 0) {
                    $zip = new ZipArchive();
                    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
                        $files = new RecursiveIteratorIterator(
                            new RecursiveDirectoryIterator($archiveDir),
                            RecursiveIteratorIterator::LEAVES_ONLY
                        );

                        foreach ($files as $name => $file) {
                            if (!$file->isDir()) {
                                $filePath = $file->getRealPath();
                                $relativePath = substr($filePath, strlen($archiveDir) + 1);
                                $zip->addFile($filePath, $relativePath);
                            }
                        }
                        $zip->close();

                        // ZIP created. Delete original files.
                        foreach ($filesToDelete as $f) {
                            if (file_exists($f)) {
                                unlink($f);
                            }
                        }

                        // Update database records
                        if (!empty($recordIdsToUpdate)) {
                            $placeholders = implode(',', array_fill(0, count($recordIdsToUpdate), '?'));
                            $stmtUpdate = $db->prepare("UPDATE arac_km_bildirimleri SET resim_yolu = NULL WHERE id IN ($placeholders)");
                            $stmtUpdate->execute($recordIdsToUpdate);
                        }

                        // Clean up temp archive directory
                        if (is_dir($archiveDir)) {
                            $it = new RecursiveIteratorIterator(
                                new RecursiveDirectoryIterator($archiveDir, RecursiveDirectoryIterator::SKIP_DOTS),
                                RecursiveIteratorIterator::CHILD_FIRST
                            );
                            foreach($it as $file) {
                                if ($file->isDir()){
                                    rmdir($file->getRealPath());
                                } else {
                                    unlink($file->getRealPath());
                                }
                            }
                            rmdir($archiveDir);
                        }

                        echo json_encode(['status' => 'success', 'copied_count' => $copiedCount, 'zip_url' => $zipUrl]);
                    } else {
                        echo json_encode(['status' => 'error', 'message' => 'ZIP dosyası oluşturulurken bir hata oluştu.']);
                    }
                } else {
                    echo json_encode(['status' => 'error', 'message' => 'Arşivlenecek resim dosyası bulunamadı veya resimler zaten silinmiş.']);
                }
                break;

            case 'delete-km-archive-zip':
                $zipPath = dirname(dirname(__DIR__)) . '/uploads/km_resimleri_arsiv.zip';
                if (file_exists($zipPath)) {
                    unlink($zipPath);
                }
                echo json_encode(['status' => 'success']);
                break;

            case 'km-ai-kontrol-onayla':
                $ids = $_POST['ids'] ?? [];
                if (!is_array($ids) || empty($ids)) {
                    throw new Exception('Yapay zekâ ile kontrol edilecek kayıt seçilmedi.');
                }

                $aiKontrol = new \App\Service\KmBildirimAiKontrolService();
                $sonuc = $aiKontrol->kontrolEtVeOnayla($ids, $_SESSION['user_id'] ?? null);
                echo json_encode([
                    'status' => 'success',
                    'message' => "{$sonuc['onaylanan']} kayıt otomatik onaylandı; {$sonuc['manuel']} kayıt manuel kontrolde bırakıldı.",
                    'data' => $sonuc,
                ], JSON_UNESCAPED_UNICODE);
                break;

            case 'km-onay-ver':
                $id = intval($_POST['id'] ?? 0);
                if ($id <= 0) throw new Exception("Geçersiz bildirim ID.");

                $bildirim = $KmBildirim->find($id);
                if (!$bildirim) throw new Exception("Bildirim bulunamadı.");

                if ($bildirim->durum !== 'beklemede') {
                    $statusText = $bildirim->durum === 'onaylandi' ? 'onaylanmış' : 'reddedilmiş';
                    throw new Exception("Bu bildirim daha önce zaten {$statusText}. Sayfa yenileniyor...");
                }

                $tarih = $bildirim->tarih;
                $arac_id = $bildirim->arac_id;
                $deger_km = $bildirim->bitis_km; // Bu alan bildirilen degeri tutuyor
                $tur = $bildirim->tur;

                // Mevcut kaydı bul
                $mevcutKmKaydi = $Km->kayitVarMi($arac_id, $tarih, null, true);
                
                if ($tur === 'sabah') {
                    // SABAH (BAŞLANGIÇ) BİLDİRİMİ
                    $baslangic_km = $deger_km;
                    $bitis_km = $mevcutKmKaydi ? $mevcutKmKaydi->bitis_km : 0;
                } else {
                    // AKŞAM (BİTİŞ) BİLDİRİMİ
                    if ($mevcutKmKaydi) {
                        $baslangic_km = $mevcutKmKaydi->baslangic_km;
                    } else {
                        // Önceki kaydın bitiş KM'sini al
                        $sql = $Km->getDb()->prepare("SELECT bitis_km FROM arac_km_kayitlari WHERE arac_id = ? AND tarih <= ? AND silinme_tarihi IS NULL ORDER BY tarih DESC, id DESC LIMIT 1");
                        $sql->execute([$arac_id, $tarih]);
                        $baslangic_km = $sql->fetchColumn() ?: 0;
                    }
                    $bitis_km = $deger_km;
                }

                $saveData = [
                    'firma_id' => $bildirim->firma_id,
                    'arac_id' => $arac_id,
                    'tarih' => $tarih,
                    'baslangic_km' => $baslangic_km,
                    'bitis_km' => $bitis_km,
                    'aciklama' => $bildirim->aciklama,
                    'olusturan_kullanici_id' => $_SESSION['user_id'] ?? null,
                    'silinme_tarihi' => null
                ];

                if ($mevcutKmKaydi) {
                    $saveData['id'] = $mevcutKmKaydi->id;
                }

                $Km->saveWithAttr($saveData);

                // 2. Araç Tablosunu Güncelle (Yalnızca bitiş KM'si bildirilmişse veya sabah bildirimi araç KM'sinden büyükse)
                $Arac->updateKm($arac_id, $deger_km);

                // 3. Bildirimi Onayla
                $KmBildirim->saveWithAttr([
                    'id' => $id,
                    'durum' => 'onaylandi',
                    'onaylanan_km' => $deger_km,
                    'onaylayan_id' => $_SESSION['user_id'] ?? null,
                    'ai_onay_mi' => 0,
                    'onay_tarihi' => date('Y-m-d H:i:s')
                ]);

                $SystemLog = new \App\Model\SystemLogModel();
                $SystemLog->logAction($_SESSION['user_id'] ?? null, 'KM Bildirim Onay', "KM Bildirim ID: {$id}, Araç ID: {$arac_id}, KM: {$deger_km} onaylandı.", \App\Model\SystemLogModel::LEVEL_INFO);

                echo json_encode(['status' => 'success', 'message' => 'KM bildirimi onaylandı ve sisteme işlendi.']);
                break;

            case 'km-onay-duzelt-onayla':
                $id = intval($_POST['id'] ?? 0);
                $newKm = intval($_POST['km'] ?? 0);
                
                if ($id <= 0) throw new Exception("Geçersiz bildirim ID.");
                if ($newKm < 0) throw new Exception("KM değeri negatif olamaz.");

                $bildirim = $KmBildirim->find($id);
                if (!$bildirim) throw new Exception("Bildirim bulunamadı.");

                if ($bildirim->durum !== 'beklemede') {
                    $statusText = $bildirim->durum === 'onaylandi' ? 'onaylanmış' : 'reddedilmiş';
                    throw new Exception("Bu bildirim daha önce zaten {$statusText}. Sayfa yenileniyor...");
                }

                $tarih = $bildirim->tarih;
                $arac_id = $bildirim->arac_id;
                $tur = $bildirim->tur;

                // Mevcut kaydı bul
                $mevcutKmKaydi = $Km->kayitVarMi($arac_id, $tarih, null, true);
                
                if ($tur === 'sabah') {
                    // SABAH (BAŞLANGIÇ) BİLDİRİMİ
                    $baslangic_km = $newKm;
                    $bitis_km = $mevcutKmKaydi ? $mevcutKmKaydi->bitis_km : 0;
                } else {
                    // AKŞAM (BİTİŞ) BİLDİRİMİ
                    if ($mevcutKmKaydi) {
                        $baslangic_km = $mevcutKmKaydi->baslangic_km;
                    } else {
                        // Önceki kaydın bitiş KM'sini al
                        $sql = $Km->getDb()->prepare("SELECT bitis_km FROM arac_km_kayitlari WHERE arac_id = ? AND tarih <= ? AND silinme_tarihi IS NULL ORDER BY tarih DESC, id DESC LIMIT 1");
                        $sql->execute([$arac_id, $tarih]);
                        $baslangic_km = $sql->fetchColumn() ?: 0;
                    }
                    $bitis_km = $newKm;
                }

                $inputAciklama = trim($_POST['aciklama'] ?? '');
                $finalAciklama = $inputAciklama !== '' ? $inputAciklama : $bildirim->aciklama;

                $saveData = [
                    'firma_id' => $bildirim->firma_id,
                    'arac_id' => $arac_id,
                    'tarih' => $tarih,
                    'baslangic_km' => $baslangic_km,
                    'bitis_km' => $bitis_km,
                    'aciklama' => $finalAciklama,
                    'olusturan_kullanici_id' => $_SESSION['user_id'] ?? null,
                    'silinme_tarihi' => null
                ];

                if ($mevcutKmKaydi) {
                    $saveData['id'] = $mevcutKmKaydi->id;
                }

                $Km->saveWithAttr($saveData);

                // 2. Araç Tablosunu Güncelle
                $Arac->updateKm($arac_id, $newKm);

                // 3. Bildirimi Düzelt & Onayla
                $KmBildirim->saveWithAttr([
                    'id' => $id,
                    'durum' => 'onaylandi',
                    'onaylanan_km' => $newKm,
                    'aciklama' => $finalAciklama,
                    'onaylayan_id' => $_SESSION['user_id'] ?? null,
                    'ai_onay_mi' => 0,
                    'onay_tarihi' => date('Y-m-d H:i:s')
                ]);

                $SystemLog = new \App\Model\SystemLogModel();
                $SystemLog->logAction($_SESSION['user_id'] ?? null, 'KM Bildirim Düzelt ve Onay', "KM Bildirim ID: {$id}, Araç ID: {$arac_id}, Bildirilen: {$bildirim->bitis_km}, Düzeltilen/Onaylanan: {$newKm} olarak onaylandı.", \App\Model\SystemLogModel::LEVEL_INFO);

                echo json_encode(['status' => 'success', 'message' => 'KM bildirimi düzeltilerek onaylandı ve sisteme işlendi.']);
                break;

            case 'km-onay-reddet':
                $id = intval($_POST['id'] ?? 0);
                $neden = trim($_POST['red_nedeni'] ?? '');
                
                if ($id <= 0) throw new Exception("Geçersiz bildirim ID.");

                $bildirim = $KmBildirim->find($id);
                if (!$bildirim) throw new Exception("Bildirim bulunamadı.");

                if ($bildirim->durum !== 'beklemede') {
                    $statusText = $bildirim->durum === 'onaylandi' ? 'onaylanmış' : 'reddedilmiş';
                    throw new Exception("Bu bildirim daha önce zaten {$statusText}. Sayfa yenileniyor...");
                }

                $KmBildirim->saveWithAttr([
                    'id' => $id,
                    'durum' => 'reddedildi',
                    'red_nedeni' => $neden,
                    'onaylayan_id' => $_SESSION['user_id'] ?? null,
                    'onay_tarihi' => date('Y-m-d H:i:s')
                ]);

                $SystemLog = new \App\Model\SystemLogModel();
                $SystemLog->logAction($_SESSION['user_id'] ?? null, 'KM Bildirim Red', "KM Bildirim ID: {$id}, Red Nedeni: {$neden} reddedildi.", \App\Model\SystemLogModel::LEVEL_INFO);

                echo json_encode(['status' => 'success', 'message' => 'KM bildirimi reddedildi.']);
                break;

            case 'km-onay-toplu-onayla':
                $ids = $_POST['ids'] ?? [];
                if (empty($ids) || !is_array($ids)) {
                    throw new Exception("Seçili bildirim bulunamadı.");
                }

                $successCount = 0;
                $errorCount = 0;
                $userId = $_SESSION['user_id'] ?? null;
                $now = date('Y-m-d H:i:s');

                foreach ($ids as $id) {
                    try {
                        $bildirim = $KmBildirim->find($id);
                        if (!$bildirim || $bildirim->durum !== 'beklemede') continue;

                        $tarih = $bildirim->tarih;
                        $arac_id = $bildirim->arac_id;
                        $deger_km = $bildirim->bitis_km;
                        $tur = $bildirim->tur;

                        // Mevcut kaydı bul
                        $mevcutKmKaydi = $Km->kayitVarMi($arac_id, $tarih, null, true);
                        
                        if ($tur === 'sabah') {
                            $baslangic_km = $deger_km;
                            $bitis_km = $mevcutKmKaydi ? $mevcutKmKaydi->bitis_km : 0;
                        } else {
                            if ($mevcutKmKaydi) {
                                $baslangic_km = $mevcutKmKaydi->baslangic_km;
                            } else {
                                $sql = $Km->getDb()->prepare("SELECT bitis_km FROM arac_km_kayitlari WHERE arac_id = ? AND tarih <= ? AND silinme_tarihi IS NULL ORDER BY tarih DESC, id DESC LIMIT 1");
                                $sql->execute([$arac_id, $tarih]);
                                $baslangic_km = $sql->fetchColumn() ?: 0;
                            }
                            $bitis_km = $deger_km;
                        }

                        $saveData = [
                            'firma_id' => $bildirim->firma_id,
                            'arac_id' => $arac_id,
                            'tarih' => $tarih,
                            'baslangic_km' => $baslangic_km,
                            'bitis_km' => $bitis_km,
                            'aciklama' => $bildirim->aciklama,
                            'olusturan_kullanici_id' => $userId,
                            'silinme_tarihi' => null
                        ];

                        if ($mevcutKmKaydi) {
                            $saveData['id'] = $mevcutKmKaydi->id;
                        }

                        $Km->saveWithAttr($saveData);
                        $Arac->updateKm($arac_id, $deger_km);

                        $KmBildirim->saveWithAttr([
                            'id' => $id,
                            'durum' => 'onaylandi',
                            'onaylanan_km' => $deger_km,
                            'onaylayan_id' => $userId,
                            'ai_onay_mi' => 0,
                            'onay_tarihi' => $now
                        ]);

                        $successCount++;
                    } catch (Exception $e) {
                        $errorCount++;
                    }
                }

                $SystemLog = new \App\Model\SystemLogModel();
                $SystemLog->logAction($userId, 'Toplu KM Bildirim Onay', "{$successCount} adet KM bildirimi toplu olarak onaylandı. Hatalı: {$errorCount}.", \App\Model\SystemLogModel::LEVEL_IMPORTANT);

                echo json_encode([
                    'status' => 'success', 
                    'message' => "{$successCount} adet bildirim başarıyla onaylandı." . ($errorCount > 0 ? " {$errorCount} adet bildirimde hata oluştu." : "")
                ]);
                break;

            default:
                throw new Exception("Geçersiz işlem.");
        }

    } catch (Exception $e) {
        if (isset($_GET['action']) && $_GET['action'] == 'get-arac-puantaj-table') {
            die('<div class="alert alert-danger">' . $e->getMessage() . '</div>');
        }
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
}
?>
