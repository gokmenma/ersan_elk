<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__, 2) . '/Autoloader.php';

use App\Helper\Security;
use App\Model\PermissionPolicyModel;
use App\Model\PersonelTutanakModel;
use App\Model\SystemLogModel;
use App\Service\Gate;

header('Content-Type: application/json; charset=utf-8');

$cevap = static function (array $veri, int $kod = 200): void {
    http_response_code($kod);
    echo json_encode($veri, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};

if (empty($_SESSION['loggedin']) || empty($_SESSION['firma_id']) || (empty($_SESSION['user_id']) && empty($_SESSION['id']))) {
    $cevap(['status' => 'error', 'message' => 'Oturum gerekli.'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $cevap(['status' => 'error', 'message' => 'Geçersiz istek.'], 405);
}

$kullaniciId = (int) ($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);
$action = (string) ($_POST['action'] ?? '');

if ((new PermissionPolicyModel())->isReady()) {
    Gate::authorizeApiPolicy('evrak-takip/tutanak-api', $action);
} elseif (!Gate::allows('evrak-takip/tutanaklar')) {
    $cevap(['status' => 'error', 'message' => 'Bu işlem için yetkiniz yok.'], 403);
}

$cozId = static fn($deger): int => (int) Security::decrypt((string) $deger);
$tarih = static function ($deger): ?string {
    $deger = trim((string) $deger);
    if ($deger === '') {
        return null;
    }
    foreach (['Y-m-d', 'd.m.Y'] as $bicim) {
        $d = \DateTimeImmutable::createFromFormat('!' . $bicim, $deger);
        if ($d && $d->format($bicim) === $deger) {
            return $d->format('Y-m-d');
        }
    }
    return null;
};
$saat = static function ($deger): ?string {
    $deger = trim((string) $deger);
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $deger) ? substr($deger, 0, 5) . ':00' : null;
};
$metin = static fn($deger, int $uzunluk): ?string => ($v = trim((string) $deger)) === '' ? null : mb_substr($v, 0, $uzunluk);

$Model = new PersonelTutanakModel();
$Log = new SystemLogModel();

try {
    switch ($action) {
        case 'tutanak-listele':
            $liste = $Model->ajaxList($_POST);
            $satirlar = [];
            $sira = (int) ($_POST['start'] ?? 0);
            foreach ($liste['rows'] as $r) {
                $tur = PersonelTutanakModel::TURLER[$r->tutanak_turu];
                $satirlar[] = [
                    'sira' => ++$sira,
                    'id' => Security::encrypt($r->id),
                    'personel_id' => Security::encrypt($r->personel_id),
                    'tarih' => $r->duzenleme_tarihi,
                    'saat' => $r->duzenleme_saati ? substr($r->duzenleme_saati, 0, 5) : '',
                    'personel_adi' => $r->personel_adi,
                    'tur' => $r->tutanak_turu,
                    'tur_etiket' => $tur['kisa'],
                    'tur_renk' => $tur['renk'],
                    'konu' => $r->konu,
                    'evrak_no' => $r->evrak_no,
                    'savunma_son_tarihi' => $r->savunma_son_tarihi,
                    'dosya_var' => !empty($r->imzali_dosya_yolu),
                    'dosya_url' => !empty($r->imzali_dosya_yolu) ? 'views/evrak-takip/tutanak-yazdir.php?dosya=1&id=' . Security::encrypt($r->id) : '',
                    'yazdir_url' => 'views/evrak-takip/tutanak-yazdir.php?id=' . Security::encrypt($r->id),
                ];
            }
            $cevap([
                'status' => 'success',
                'draw' => (int) ($_POST['draw'] ?? 0),
                'recordsTotal' => $liste['recordsTotal'],
                'recordsFiltered' => $liste['recordsFiltered'],
                'data' => $satirlar,
                'summary' => $Model->summary(),
            ]);

        case 'tutanak-bagli-listele':
            $personelId = $cozId($_POST['personel_id'] ?? '');
            if ($personelId <= 0 || !$Model->personelFirmaDogrula($personelId)) {
                $cevap(['status' => 'success', 'data' => []]);
            }
            $secenekler = [];
            foreach ($Model->getOlayTespitOptions($personelId) as $r) {
                $secenekler[] = ['id' => Security::encrypt($r->id), 'text' => date('d.m.Y', strtotime($r->duzenleme_tarihi)) . ' - ' . $r->konu];
            }
            $cevap(['status' => 'success', 'data' => $secenekler]);

        case 'tutanak-detay':
            $kayit = $Model->findForFirm($cozId($_POST['id'] ?? ''));
            if (!$kayit) {
                $cevap(['status' => 'error', 'message' => 'Tutanak bulunamadı.'], 404);
            }
            $kayit->id = Security::encrypt($kayit->id);
            $kayit->personel_id = Security::encrypt($kayit->personel_id);
            $kayit->ust_tutanak_id = $kayit->ust_tutanak_id ? Security::encrypt($kayit->ust_tutanak_id) : '';
            unset($kayit->firma_id, $kayit->evrak_takip_id, $kayit->imzali_dosya_yolu);
            $cevap(['status' => 'success', 'data' => $kayit]);

        case 'tutanak-kaydet':
            $id = $cozId($_POST['id'] ?? '');
            $mevcut = $id > 0 ? $Model->findForFirm($id) : null;
            if ($id > 0 && !$mevcut) {
                $cevap(['status' => 'error', 'message' => 'Tutanak bulunamadı.'], 404);
            }
            if ($mevcut && !empty($mevcut->imzali_dosya_yolu)) {
                $cevap(['status' => 'error', 'message' => 'İmzalı nüshası yüklenmiş tutanak düzenlenemez.'], 422);
            }

            $personelId = $cozId($_POST['personel_id'] ?? '');
            $personel = $personelId > 0 ? $Model->personelFirmaDogrula($personelId) : null;
            if (!$personel) {
                $cevap(['status' => 'error', 'message' => 'Geçerli bir personel seçiniz.'], 422);
            }

            $turu = (string) ($_POST['tutanak_turu'] ?? '');
            if (!isset(PersonelTutanakModel::TURLER[$turu])) {
                $cevap(['status' => 'error', 'message' => 'Tutanak türü geçersiz.'], 422);
            }

            $duzenleme = $tarih($_POST['duzenleme_tarihi'] ?? '');
            if ($duzenleme === null) {
                $cevap(['status' => 'error', 'message' => 'Düzenleme tarihi zorunludur.'], 422);
            }

            $olayAciklamasi = $metin($_POST['olay_aciklamasi'] ?? '', 5000);
            if ($olayAciklamasi === null && in_array($turu, ['olay_tespit', 'savunma_istemi'], true)) {
                $cevap(['status' => 'error', 'message' => 'Olay / isnat edilen fiil açıklaması zorunludur.'], 422);
            }

            $ustId = $cozId($_POST['ust_tutanak_id'] ?? '');
            $ust = null;
            if ($ustId > 0) {
                $ust = $Model->findForFirm($ustId);
                if (!$ust || (int) $ust->personel_id !== $personelId || ($id > 0 && $ustId === $id)) {
                    $cevap(['status' => 'error', 'message' => 'Bağlı tutanak seçimi geçersiz.'], 422);
                }
            }

            $sure = max(1, min(30, (int) ($_POST['savunma_suresi_gun'] ?? 3)));
            $teblig = $tarih($_POST['teblig_tarihi'] ?? '');
            $sonTarih = null;
            if ($turu === 'savunma_istemi') {
                if ($teblig === null) {
                    $cevap(['status' => 'error', 'message' => 'Savunma istemi için tebliğ tarihi zorunludur.'], 422);
                }
                $sonTarih = PersonelTutanakModel::isGunuEkle($teblig, $sure);
            } elseif ($turu === 'savunma_imtina' && $ust && $ust->tutanak_turu === 'savunma_istemi') {
                $sonTarih = $ust->savunma_son_tarihi;
                $teblig = $teblig ?? $ust->teblig_tarihi;
                $sure = (int) $ust->savunma_suresi_gun;
            } elseif (in_array($turu, ['tebellug_imtina', 'savunma_imtina'], true) && $teblig !== null) {
                $sonTarih = PersonelTutanakModel::isGunuEkle($teblig, $sure);
            }

            $konu = $metin($_POST['konu'] ?? '', 255);
            if ($konu === null) {
                $konu = $olayAciklamasi !== null ? mb_substr(preg_replace('/\s+/u', ' ', $olayAciklamasi), 0, 120) : PersonelTutanakModel::TURLER[$turu]['etiket'];
            }

            $veri = [
                'personel_id' => $personelId,
                'tutanak_turu' => $turu,
                'ust_tutanak_id' => $ust ? $ustId : null,
                'duzenleme_tarihi' => $duzenleme,
                'duzenleme_saati' => $saat($_POST['duzenleme_saati'] ?? ''),
                'duzenleme_yeri' => $metin($_POST['duzenleme_yeri'] ?? '', 255),
                'olay_tarihi' => $tarih($_POST['olay_tarihi'] ?? ''),
                'olay_saati' => $saat($_POST['olay_saati'] ?? ''),
                'konu' => $konu,
                'olay_aciklamasi' => $olayAciklamasi,
                'zarar_etki' => $metin($_POST['zarar_etki'] ?? '', 3000),
                'savunma_suresi_gun' => $sure,
                'teblig_tarihi' => $teblig,
                'teblig_saati' => $saat($_POST['teblig_saati'] ?? ''),
                'savunma_son_tarihi' => $sonTarih,
                'imza_imtina' => !empty($_POST['imza_imtina']) ? 1 : 0,
                'duzenleyen_ad' => $metin($_POST['duzenleyen_ad'] ?? '', 150),
                'duzenleyen_unvan' => $metin($_POST['duzenleyen_unvan'] ?? '', 150),
                'sorumlu_ad' => $metin($_POST['sorumlu_ad'] ?? '', 150),
                'sorumlu_unvan' => $metin($_POST['sorumlu_unvan'] ?? '', 150),
                'tanik1_ad' => $metin($_POST['tanik1_ad'] ?? '', 150),
                'tanik1_tc' => $metin($_POST['tanik1_tc'] ?? '', 20),
                'tanik1_gorev' => $metin($_POST['tanik1_gorev'] ?? '', 150),
                'tanik2_ad' => $metin($_POST['tanik2_ad'] ?? '', 150),
                'tanik2_tc' => $metin($_POST['tanik2_tc'] ?? '', 20),
                'tanik2_gorev' => $metin($_POST['tanik2_gorev'] ?? '', 150),
            ];

            $yeniId = $Model->kaydet($id, $veri, $kullaniciId);
            $kayit = $Model->findForFirm($yeniId);
            $evrakId = $Model->evrakTakipKaydi($kayit, $kullaniciId);

            $Log->logAction(
                $kullaniciId,
                $id > 0 ? 'Personel Tutanağı Güncelleme' : 'Personel Tutanağı Oluşturma',
                'Personel: ' . $personel->adi_soyadi . ' | Tür: ' . PersonelTutanakModel::TURLER[$turu]['etiket'] . ' | Tutanak ID: ' . $yeniId . ' | Evrak ID: ' . $evrakId,
                SystemLogModel::LEVEL_INFO
            );
            $cevap(['status' => 'success', 'message' => $id > 0 ? 'Tutanak güncellendi.' : 'Tutanak oluşturuldu ve evrak takipte taslak olarak kaydedildi. İmzalı nüsha yüklenince evrak numarası verilir.', 'id' => Security::encrypt($yeniId)]);

        case 'tutanak-sil':
            $silinen = $Model->sil($cozId($_POST['id'] ?? ''));
            if (!$silinen) {
                $cevap(['status' => 'error', 'message' => 'Tutanak bulunamadı.'], 404);
            }
            $Log->logAction(
                $kullaniciId,
                'Personel Tutanağı Silme',
                'Personel: ' . $silinen->personel_adi . ' | Tür: ' . PersonelTutanakModel::TURLER[$silinen->tutanak_turu]['etiket'] . ' | Tutanak ID: ' . (int) $silinen->id,
                SystemLogModel::LEVEL_WARNING
            );
            $cevap(['status' => 'success', 'message' => 'Tutanak silindi.']);

        case 'tutanak-dosya-yukle':
            $id = $cozId($_POST['id'] ?? '');
            $kayit = $Model->findForFirm($id);
            if (!$kayit) {
                $cevap(['status' => 'error', 'message' => 'Tutanak bulunamadı.'], 404);
            }
            $dosya = $_FILES['dosya'] ?? null;
            if (!$dosya || $dosya['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($dosya['tmp_name']) || $dosya['size'] <= 0 || $dosya['size'] > 10 * 1024 * 1024) {
                $cevap(['status' => 'error', 'message' => 'Dosya yüklenemedi veya 10 MB sınırını aşıyor.'], 422);
            }
            $mimeUzanti = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($dosya['tmp_name']);
            if (!isset($mimeUzanti[$mime])) {
                $cevap(['status' => 'error', 'message' => 'Yalnızca PDF, JPG, PNG ve WEBP dosyaları yüklenebilir.'], 422);
            }
            $klasor = dirname(__DIR__, 2) . '/uploads/evrak-takip/tutanak/';
            if (!is_dir($klasor) && !mkdir($klasor, 0775, true) && !is_dir($klasor)) {
                throw new RuntimeException('Tutanak klasörü oluşturulamadı.');
            }
            $saklanan = 'tutanak_' . $id . '_' . bin2hex(random_bytes(8)) . '.' . $mimeUzanti[$mime];
            if (!move_uploaded_file($dosya['tmp_name'], $klasor . $saklanan)) {
                throw new RuntimeException('Dosya kaydedilemedi.');
            }
            $evrakId = $Model->dosyaKaydet($id, 'uploads/evrak-takip/tutanak/' . $saklanan, mb_substr(basename((string) $dosya['name']), 0, 255), $kullaniciId);
            $Log->logAction($kullaniciId, 'Personel Tutanağı İmzalı Dosya', 'Personel: ' . $kayit->personel_adi . ' | Tutanak ID: ' . $id . ' | Evrak ID: ' . $evrakId, SystemLogModel::LEVEL_INFO);
            $cevap(['status' => 'success', 'message' => 'İmzalı tutanak yüklendi ve evrak takibe gelen evrak olarak kaydedildi.']);

        default:
            $cevap(['status' => 'error', 'message' => 'Geçersiz işlem.'], 400);
    }
} catch (\Throwable $e) {
    error_log('tutanak-api [' . $action . ']: ' . $e->getMessage());
    $cevap(['status' => 'error', 'message' => 'İşlem sırasında bir hata oluştu.'], 500);
}
