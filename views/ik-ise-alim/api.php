<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once dirname(__DIR__, 2) . '/Autoloader.php';

use App\Helper\Security;
use App\Model\IkBasvuruModel;
use App\Model\IkAdayBildirimModel;
use App\Model\IkIlanModel;
use App\Model\IkMulakatModel;
use App\Model\PersonelKarsilamaModel;
use App\Model\PermissionPolicyModel;
use App\Model\SystemLogModel;
use App\Service\Gate;
use App\Service\IkAdayBildirimService;
use App\Service\IkBasvuruAiService;
use App\Service\IkBasvuruDonusturService;
use App\Service\IkBasvuruFormu;
use App\Service\IkIlanQrService;

$action = (string) ($_POST['action'] ?? $_GET['action'] ?? '');

$ikActions = [
    'dashboard-data' => 'ik_ise_alim_dashboard',
    'ilan-ajax-list' => 'ik_ilan_yonetimi',
    'ilan-getir' => 'ik_ilan_yonetimi',
    'ilan-kaydet' => 'ik_ilan_yonetimi',
    'ilan-durum' => 'ik_ilan_yonetimi',
    'ilan-sil' => 'ik_ilan_yonetimi',
    'ilan-link' => 'ik_ilan_yonetimi',
    'ilan-qr' => 'ik_ilan_yonetimi',
    'basvuru-ajax-list' => 'ik_basvuru_listesi',
    'basvuru-getir' => 'ik_basvuru_listesi',
    'basvuru-durum' => 'ik_basvuru_listesi',
    'basvuru-not' => 'ik_basvuru_listesi',
    'basvuru-ai-yeniden' => 'ik_basvuru_listesi',
    'basvuru-cv' => 'ik_basvuru_listesi',
    'basvuru-evrak' => 'ik_basvuru_listesi',
    'basvuru-foto' => 'ik_basvuru_listesi',
    'basvuru-sil' => 'ik_basvuru_listesi',
    'mulakat-kaydet' => 'ik_basvuru_mulakat',
    'mulakat-sil' => 'ik_basvuru_mulakat',
    'aday-bildirim-hazirla' => 'ik_basvuru_aday_bildirim',
    'aday-bildirim-gonder' => 'ik_basvuru_aday_bildirim',
    'personele-donustur' => 'ik_basvuru_personele_donustur',
];

$cevap = static function (array $veri, int $kod = 200): void {
    http_response_code($kod);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($veri, JSON_UNESCAPED_UNICODE);
    exit;
};

if (!isset($ikActions[$action])) {
    $cevap(['status' => 'error', 'message' => 'Tanımsız işlem.'], 400);
}
if (!in_array($action, ['basvuru-cv', 'basvuru-foto', 'basvuru-evrak'], true) && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $cevap(['status' => 'error', 'message' => 'Geçersiz istek.'], 405);
}
if (empty($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true || empty($_SESSION['firma_id'])) {
    $cevap(['status' => 'error', 'message' => 'Oturumunuz sona ermiş. Lütfen tekrar giriş yapın.'], 401);
}

if ((new PermissionPolicyModel())->isReady()) {
    Gate::authorizeApiPolicy('ik-ise-alim/api', $action);
} elseif (!Gate::allows($ikActions[$action])) {
    $cevap(['status' => 'error', 'message' => 'Bu işlem için yetkiniz bulunmamaktadır.'], 403);
}

$firmaId = (int) $_SESSION['firma_id'];
$userId = (int) ($_SESSION['user_id'] ?? 0);

$Ilan = new IkIlanModel();
$Basvuru = new IkBasvuruModel();
$Mulakat = new IkMulakatModel();
$AdayBildirim = new IkAdayBildirimModel();
$Log = new SystemLogModel();

$idCoz = static fn(string $alan): int => (int) Security::decrypt((string) ($_POST[$alan] ?? $_GET[$alan] ?? ''));
$metin = static fn(string $alan, int $limit): string => trim(mb_substr(str_replace("\r", '', (string) ($_POST[$alan] ?? '')), 0, $limit, 'UTF-8'));
$jsonAlan = static function ($deger): array {
    $dizi = json_decode((string) $deger, true);
    return is_array($dizi) ? $dizi : [];
};

try {
    switch ($action) {
        case 'dashboard-data':
            $cevap(['status' => 'success'] + $Basvuru->dashboardStats($firmaId, (int) ($_POST['gun'] ?? 30)));

        case 'ilan-ajax-list':
            $cevap($Ilan->ajaxList($_POST, $firmaId) + ['summary' => $Ilan->summary($firmaId)]);

        case 'ilan-getir':
            $ilan = $Ilan->bul($idCoz('id'), $firmaId);
            if (!$ilan) {
                $cevap(['status' => 'error', 'message' => 'İlan bulunamadı.'], 404);
            }
            $sorular = IkIlanModel::sorulariCoz($ilan->sorular);
            $cevap(['status' => 'success', 'data' => [
                'id' => Security::encrypt((int) $ilan->id),
                'baslik' => $ilan->baslik,
                'departman' => $ilan->departman,
                'gorev' => $ilan->gorev,
                'calisma_yeri' => $ilan->calisma_yeri,
                'aciklama' => $ilan->aciklama,
                'aranan_nitelikler' => $ilan->aranan_nitelikler,
                'ai_kriterleri' => $ilan->ai_kriterleri,
                'sorular' => $sorular,
                'form_alanlari' => IkBasvuruFormu::cozumle($ilan->form_alanlari ?? null),
                'durum' => $ilan->durum,
                'gecerlilik_tarihi' => $ilan->gecerlilik_tarihi ? substr((string) $ilan->gecerlilik_tarihi, 0, 10) : '',
            ]]);

        case 'ilan-kaydet':
            $id = ($_POST['id'] ?? '') !== '' ? $idCoz('id') : 0;
            if ($id > 0 && !$Ilan->bul($id, $firmaId)) {
                $cevap(['status' => 'error', 'message' => 'İlan bulunamadı.'], 404);
            }
            $baslik = $metin('baslik', 255);
            if ($baslik === '') {
                $cevap(['status' => 'error', 'message' => 'İlan başlığı zorunludur.']);
            }
            $durum = (string) ($_POST['durum'] ?? 'taslak');
            if (!isset(IkIlanModel::DURUMLAR[$durum])) {
                $durum = 'taslak';
            }
            $gecerlilik = $metin('gecerlilik_tarihi', 10);
            if ($gecerlilik !== '') {
                $d = DateTime::createFromFormat('Y-m-d', $gecerlilik);
                if (!$d || $d->format('Y-m-d') !== $gecerlilik) {
                    $cevap(['status' => 'error', 'message' => 'Geçerlilik tarihi hatalı.']);
                }
                $gecerlilik .= ' 23:59:59';
            }
            $sorular = [];
            foreach ($jsonAlan($_POST['sorular'] ?? '') as $satir) {
                if (!is_array($satir)) {
                    continue;
                }
                $soruMetni = trim(mb_substr(str_replace("\r", '', (string) ($satir['soru'] ?? '')), 0, 300, 'UTF-8'));
                if ($soruMetni === '') {
                    continue;
                }
                $tip = isset(IkIlanModel::SORU_TIPLERI[$satir['tip'] ?? '']) ? (string) $satir['tip'] : 'uzun';
                $secenekler = [];
                if ($tip === 'secenek' || $tip === 'cok') {
                    foreach (array_slice((array) ($satir['secenekler'] ?? []), 0, 20) as $secenek) {
                        $secenek = trim(mb_substr((string) $secenek, 0, 100, 'UTF-8'));
                        if ($secenek !== '' && !in_array($secenek, $secenekler, true)) {
                            $secenekler[] = $secenek;
                        }
                    }
                    if (count($secenekler) < 2) {
                        $cevap(['status' => 'error', 'message' => '"' . $soruMetni . '" sorusu için en az iki seçenek girin.']);
                    }
                }
                $sorular[] = ['soru' => $soruMetni, 'tip' => $tip, 'secenekler' => $secenekler];
            }
            $kayitId = $Ilan->kaydet([
                'id' => $id,
                'baslik' => $baslik,
                'departman' => $metin('departman', 150),
                'gorev' => $metin('gorev', 150),
                'calisma_yeri' => $metin('calisma_yeri', 150),
                'aciklama' => $metin('aciklama', 5000),
                'aranan_nitelikler' => $metin('aranan_nitelikler', 3000),
                'ai_kriterleri' => $metin('ai_kriterleri', 3000),
                'sorular' => $sorular ? json_encode($sorular, JSON_UNESCAPED_UNICODE) : null,
                'form_alanlari' => IkBasvuruFormu::temizle($_POST['form_alanlari'] ?? ''),
                'durum' => $durum,
                'gecerlilik_tarihi' => $gecerlilik,
            ], $firmaId, $userId);
            $Log->logAction($userId, 'İşe Alım İlanı', ($id > 0 ? 'İlan güncellendi: ' : 'İlan oluşturuldu: ') . $baslik . ' (İlan ID: ' . $kayitId . ')', SystemLogModel::LEVEL_IMPORTANT);
            $cevap(['status' => 'success', 'message' => 'İlan kaydedildi.', 'id' => Security::encrypt($kayitId)]);

        case 'ilan-durum':
            $id = $idCoz('id');
            if (!$Ilan->durumGuncelle($id, $firmaId, (string) ($_POST['durum'] ?? ''))) {
                $cevap(['status' => 'error', 'message' => 'Durum güncellenemedi.']);
            }
            $Log->logAction($userId, 'İşe Alım İlanı', 'İlan durumu değişti (İlan ID: ' . $id . ') → ' . (string) $_POST['durum'], SystemLogModel::LEVEL_INFO);
            $cevap(['status' => 'success', 'message' => 'İlan durumu güncellendi.']);

        case 'ilan-sil':
            $id = $idCoz('id');
            if (!$Ilan->softDeleteForFirma($id, $firmaId)) {
                $cevap(['status' => 'error', 'message' => 'İlan silinemedi.']);
            }
            $Log->logAction($userId, 'İşe Alım İlanı', 'İlan silindi (İlan ID: ' . $id . ')', SystemLogModel::LEVEL_IMPORTANT);
            $cevap(['status' => 'success', 'message' => 'İlan silindi.']);

        case 'ilan-link':
            $ilan = $Ilan->bul($idCoz('id'), $firmaId);
            if (!$ilan) {
                $cevap(['status' => 'error', 'message' => 'İlan bulunamadı.'], 404);
            }
            $link = IkIlanModel::linkOlustur($Ilan->tokenGetir($ilan));
            $firmaAdi = $Ilan->firmaAdi($firmaId);
            $mesaj = "Merhaba,\n\n" . ($firmaAdi !== '' ? $firmaAdi . ' olarak ' : '') . '"' . $ilan->baslik . "\" pozisyonu için başvuru alıyoruz.\n"
                . "Aşağıdaki bağlantıdan birkaç dakikada dijital başvuru yapabilirsiniz:\n\n" . $link;
            $Log->logAction($userId, 'İşe Alım İlanı', 'İlan başvuru bağlantısı alındı (İlan ID: ' . (int) $ilan->id . ')', SystemLogModel::LEVEL_INFO);
            $cevap(['status' => 'success', 'data' => [
                'link' => $link,
                'qr_link' => IkIlanModel::siteLinkOlustur($Ilan->tokenGetir($ilan)),
                'mesaj' => $mesaj,
                'yayinda' => $ilan->durum === 'yayinda',
                'qr' => \App\Helper\Helper::generateQrCode($link),
            ]]);

        case 'ilan-qr':
            $ilan = $Ilan->bul($idCoz('id'), $firmaId);
            if (!$ilan) {
                $cevap(['status' => 'error', 'message' => 'İlan bulunamadı.'], 404);
            }
            $link = IkIlanModel::siteLinkOlustur($Ilan->tokenGetir($ilan));
            $png = IkIlanQrService::png($link, IkIlanQrService::logoYolu($Ilan->firmaLogoYolu($firmaId)));
            $Log->logAction($userId, 'İşe Alım İlanı', 'İlan QR kodu oluşturuldu (İlan ID: ' . (int) $ilan->id . ')', SystemLogModel::LEVEL_INFO);
            $cevap(['status' => 'success', 'data' => [
                'qr' => 'data:image/png;base64,' . base64_encode($png),
                'dosya_adi' => IkIlanQrService::dosyaAdi((string) $ilan->baslik),
                'link' => $link,
                'yayinda' => $ilan->durum === 'yayinda',
            ]]);

        case 'basvuru-ajax-list':
            $_POST['ilan_filtre'] = ($_POST['ilan_filtre'] ?? '') !== '' ? $idCoz('ilan_filtre') : 0;
            $cevap($Basvuru->ajaxList($_POST, $firmaId) + ['summary' => $Basvuru->summary($firmaId)]);

        case 'basvuru-getir':
            $b = $Basvuru->bul($idCoz('id'), $firmaId);
            if (!$b) {
                $cevap(['status' => 'error', 'message' => 'Başvuru bulunamadı.'], 404);
            }
            $olaylar = $Basvuru->olaylar((int) $b->id, $firmaId);
            $guncel = $Mulakat->guncelDegerler((int) $b->id, $firmaId);
            $mulakatYetki = Gate::allows('ik_basvuru_mulakat');
            $mulakatlar = [];
            if ($mulakatYetki) {
                foreach ($Mulakat->listele((int) $b->id, $firmaId) as $m) {
                    $mulakatlar[] = [
                        'id' => Security::encrypt((int) $m->id),
                        'mulakat_tarihi' => $m->mulakat_tarihi,
                        'tur' => $m->tur,
                        'sonuc' => $m->sonuc,
                        'genel_puan' => $m->genel_puan,
                        'genel_not' => $m->genel_not,
                        'sorular' => $jsonAlan($m->sorular_cevaplar),
                        'yapan' => $m->yapan,
                    ];
                }
            }
            $bildirimYetki = Gate::allows('ik_basvuru_aday_bildirim');
            $bildirimler = [];
            if ($bildirimYetki) {
                foreach ($AdayBildirim->listele((int) $b->id, $firmaId) as $bl) {
                    $bildirimler[] = ['kanal' => $bl->kanal, 'sablon' => $bl->sablon, 'durum' => $bl->durum, 'created_at' => $bl->created_at, 'kullanici' => $bl->kullanici];
                }
            }
            $karsilamaYetki = Gate::allows('personel_karsilama_mesaji');
            $karsilamaDurum = null;
            $adayEvraklar = [];
            if ($karsilamaYetki) {
                $KarsilamaModel = new PersonelKarsilamaModel();
                $kayitKarsilama = $b->personel_id
                    ? $KarsilamaModel->sonKayit($firmaId, (int) $b->personel_id)
                    : $KarsilamaModel->sonKayitBasvuru($firmaId, (int) $b->id);
                if (!$kayitKarsilama && $b->personel_id) {
                    $kayitKarsilama = $KarsilamaModel->sonKayitBasvuru($firmaId, (int) $b->id);
                }
                if ($kayitKarsilama) {
                    $detay = $KarsilamaModel->sonDurum($firmaId, (int) $b->personel_id) ?: $KarsilamaModel->sonKayitBasvuru($firmaId, (int) $b->id);
                    $karsilamaDurum = [
                        'durum' => $detay->durum,
                        'gonderim_tarihi' => $detay->gonderim_tarihi,
                        'acilma_sayisi' => (int) $detay->acilma_sayisi,
                        'yuklenen_evrak' => count($KarsilamaModel->yuklemeler((int) $kayitKarsilama->id)),
                    ];
                    foreach ($KarsilamaModel->adayDosyalar((int) $kayitKarsilama->id) as $dosya) {
                        $adayEvraklar[] = ['id' => Security::encrypt((int) $dosya->id), 'ad' => $dosya->madde_adi, 'tip' => $dosya->dosya_tipi, 'tarih' => $dosya->created_at];
                    }
                }
            }
            $cevap(['status' => 'success', 'data' => [
                'karsilama_yetki' => $karsilamaYetki,
                'karsilama_durum' => $karsilamaDurum,
                'aday_evraklar' => $adayEvraklar,
                'bildirim_yetki' => $bildirimYetki,
                'bildirimler' => $bildirimler,
                'mulakat_yetki' => $mulakatYetki,
                'mulakatlar' => $mulakatlar,
                'guncel' => $guncel,
                'id' => Security::encrypt((int) $b->id),
                'ad_soyad' => $b->ad_soyad,
                'telefon' => $b->telefon,
                'email' => $b->email,
                'dogum_tarihi' => $b->dogum_tarihi,
                'sehir' => $b->sehir,
                'egitim' => $b->egitim,
                'deneyim_yili' => $b->deneyim_yili,
                'deneyim_ozet' => $b->deneyim_ozet,
                'ehliyet' => $b->ehliyet,
                'maas_beklentisi' => $b->maas_beklentisi,
                'ise_baslama' => $b->ise_baslama,
                'cevaplar' => $jsonAlan($b->cevaplar),
                'cv_var' => !empty($b->cv_dosya),
                'foto_var' => !empty($b->foto_dosya),
                'cv_metin_var' => !empty($b->cv_metin),
                'ilan_baslik' => $b->ilan_baslik,
                'durum' => $b->durum,
                'ai_durum' => $b->ai_durum,
                'ai_puan' => $b->ai_puan,
                'ai_etiket' => $b->ai_etiket,
                'ai_ozet' => $b->ai_ozet,
                'ai_guclu' => $jsonAlan($b->ai_guclu),
                'ai_zayif' => $jsonAlan($b->ai_zayif),
                'ai_riskler' => $jsonAlan($b->ai_riskler),
                'ai_mulakat_sorulari' => $jsonAlan($b->ai_mulakat_sorulari),
                'ai_tarihi' => $b->ai_tarihi,
                'ik_notu' => $b->ik_notu,
                'form_bolumleri' => IkBasvuruFormu::gosterim($b->form_verisi ?? null),
                'personel_id' => $b->personel_id ? Security::encrypt((int) $b->personel_id) : null,
                'created_at' => $b->created_at,
                'olaylar' => $olaylar,
            ]]);

        case 'basvuru-durum':
            $id = $idCoz('id');
            $durum = (string) ($_POST['durum'] ?? '');
            $mevcutBasvuru = $Basvuru->bul($id, $firmaId);
            if (!$mevcutBasvuru) {
                $cevap(['status' => 'error', 'message' => 'Başvuru bulunamadı.'], 404);
            }
            if ($mevcutBasvuru->durum === 'personele_donustu') {
                $cevap(['status' => 'error', 'message' => 'Personele dönüşmüş başvurunun durumu değiştirilemez.']);
            }
            if ($mevcutBasvuru->durum === $durum && isset(IkBasvuruModel::DURUMLAR[$durum])) {
                $cevap(['status' => 'success', 'message' => 'Başvuru zaten bu durumda.', 'degisti' => false]);
            }
            if (!$Basvuru->durumGuncelle($id, $firmaId, $durum)) {
                $cevap(['status' => 'error', 'message' => 'Durum güncellenemedi.']);
            }
            $Basvuru->olayEkle($firmaId, $id, $userId, 'Durum değişti', IkBasvuruModel::DURUMLAR[$durum] ?? $durum);
            $Log->logAction($userId, 'İşe Alım Başvurusu', 'Başvuru durumu değişti (Başvuru ID: ' . $id . ') → ' . $durum, SystemLogModel::LEVEL_INFO);
            $cevap(['status' => 'success', 'message' => 'Durum güncellendi.', 'degisti' => true]);

        case 'basvuru-not':
            $id = $idCoz('id');
            if (!$Basvuru->bul($id, $firmaId)) {
                $cevap(['status' => 'error', 'message' => 'Başvuru bulunamadı.'], 404);
            }
            $Basvuru->notKaydet($id, $firmaId, $metin('ik_notu', 3000));
            $Basvuru->olayEkle($firmaId, $id, $userId, 'İK notu güncellendi');
            $cevap(['status' => 'success', 'message' => 'Not kaydedildi.']);

        case 'basvuru-ai-yeniden':
            $id = $idCoz('id');
            $b = $Basvuru->bul($id, $firmaId);
            if (!$b) {
                $cevap(['status' => 'error', 'message' => 'Başvuru bulunamadı.'], 404);
            }
            $ilan = $Ilan->bul((int) $b->ilan_id, $firmaId);
            if (!$ilan) {
                $cevap(['status' => 'error', 'message' => 'İlan bulunamadı.'], 404);
            }
            set_time_limit(180);
            $b = $Mulakat->guncelUygula($b, $Mulakat->guncelDegerler((int) $b->id, $firmaId));
            try {
                $sonuc = (new IkBasvuruAiService())->degerlendir($ilan, [
                    'sehir' => $b->sehir,
                    'egitim' => $b->egitim,
                    'deneyim_yili' => $b->deneyim_yili,
                    'deneyim_ozet' => $b->deneyim_ozet,
                    'ehliyet' => $b->ehliyet,
                    'maas_beklentisi' => $b->maas_beklentisi,
                    'ise_baslama' => $b->ise_baslama,
                    'cevaplar' => $jsonAlan($b->cevaplar),
                    'cv_metin' => (string) $b->cv_metin,
                ], $firmaId);
            } catch (Throwable $e) {
                error_log('İK AI yeniden değerlendirme hatası: ' . $e->getMessage());
                $Basvuru->aiHataKaydet($id);
                $cevap(['status' => 'error', 'message' => 'Yapay zekâ değerlendirmesi şu anda tamamlanamadı.']);
            }
            $Basvuru->aiSonucKaydet($id, $sonuc);
            $Basvuru->olayEkle($firmaId, $id, $userId, 'Yapay zekâ yeniden değerlendirdi', 'Puan: ' . $sonuc['puan']);
            $Log->logAction($userId, 'İşe Alım Başvurusu', 'Yapay zekâ değerlendirmesi yenilendi (Başvuru ID: ' . $id . ')', SystemLogModel::LEVEL_INFO);
            $cevap(['status' => 'success', 'message' => 'Değerlendirme yenilendi.']);

        case 'basvuru-cv':
            $b = $Basvuru->bul($idCoz('id'), $firmaId);
            if (!$b || empty($b->cv_dosya)) {
                http_response_code(404);
                exit;
            }
            $yol = dirname(__DIR__, 2) . '/uploads/ik_basvuru/' . $firmaId . '/' . basename((string) $b->cv_dosya);
            if (!is_file($yol)) {
                http_response_code(404);
                exit;
            }
            $icerik = Security::decryptFile((string) file_get_contents($yol));
            $Log->logAction($userId, 'İşe Alım Başvurusu', 'Aday CV dosyası görüntülendi (Başvuru ID: ' . (int) $b->id . ')', SystemLogModel::LEVEL_INFO);
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="cv.pdf"');
            header('Content-Length: ' . strlen($icerik));
            header('X-Content-Type-Options: nosniff');
            header("Content-Security-Policy: sandbox");
            header('Cache-Control: private, no-store');
            echo $icerik;
            exit;

        case 'basvuru-evrak':
            if (!Gate::allows('personel_karsilama_mesaji')) {
                http_response_code(403);
                exit;
            }
            $b = $Basvuru->bul($idCoz('id'), $firmaId);
            $dosya = $b ? (new PersonelKarsilamaModel())->adayDosyaBul((int) Security::decrypt((string) ($_GET['dosya'] ?? '')), $firmaId, (int) $b->id) : null;
            $yol = $dosya ? dirname(__DIR__, 2) . '/uploads/ik_basvuru_evrak/' . $firmaId . '/' . (int) $dosya->karsilama_id . '/' . basename((string) $dosya->dosya_adi) : '';
            if (!$dosya || !is_file($yol)) {
                http_response_code(404);
                exit;
            }
            $icerik = Security::decryptFile((string) file_get_contents($yol));
            $Log->logAction($userId, 'İşe Alım Başvurusu', 'Aday evrakı görüntülendi: ' . $dosya->madde_adi . ' (Başvuru ID: ' . (int) $b->id . ')', SystemLogModel::LEVEL_INFO);
            header('Content-Type: ' . (in_array($dosya->dosya_tipi, ['application/pdf', 'image/jpeg', 'image/png'], true) ? $dosya->dosya_tipi : 'application/octet-stream'));
            header('Content-Disposition: inline; filename="evrak"');
            header('Content-Length: ' . strlen($icerik));
            header('X-Content-Type-Options: nosniff');
            header("Content-Security-Policy: sandbox");
            header('Cache-Control: private, no-store');
            echo $icerik;
            exit;

        case 'basvuru-foto':
            $b = $Basvuru->bul($idCoz('id'), $firmaId);
            $yol = $b && !empty($b->foto_dosya) ? dirname(__DIR__, 2) . '/uploads/ik_basvuru/' . $firmaId . '/' . basename((string) $b->foto_dosya) : '';
            if ($yol === '' || !is_file($yol)) {
                http_response_code(404);
                exit;
            }
            $icerik = Security::decryptFile((string) file_get_contents($yol));
            header('Content-Type: image/jpeg');
            header('Content-Length: ' . strlen($icerik));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, max-age=300');
            echo $icerik;
            exit;

        case 'basvuru-sil':
            $id = $idCoz('id');
            if (!$Basvuru->softDeleteForFirma($id, $firmaId)) {
                $cevap(['status' => 'error', 'message' => 'Başvuru silinemedi.']);
            }
            $Log->logAction($userId, 'İşe Alım Başvurusu', 'Başvuru silindi (Başvuru ID: ' . $id . ')', SystemLogModel::LEVEL_IMPORTANT);
            $cevap(['status' => 'success', 'message' => 'Başvuru silindi.']);

        case 'mulakat-kaydet':
            $basvuruId = $idCoz('id');
            $b = $Basvuru->bul($basvuruId, $firmaId);
            if (!$b) {
                $cevap(['status' => 'error', 'message' => 'Başvuru bulunamadı.'], 404);
            }
            if ($b->durum === 'personele_donustu') {
                $cevap(['status' => 'error', 'message' => 'Personele dönüşmüş başvuruda mülakat kaydı eklenemez.']);
            }
            $mulakatId = ($_POST['mulakat_id'] ?? '') !== '' ? $idCoz('mulakat_id') : 0;
            if ($mulakatId > 0) {
                $mevcut = $Mulakat->bul($mulakatId, $firmaId);
                if (!$mevcut || (int) $mevcut->basvuru_id !== $basvuruId) {
                    $cevap(['status' => 'error', 'message' => 'Mülakat kaydı bulunamadı.'], 404);
                }
            }

            $tarih = DateTime::createFromFormat('Y-m-d\TH:i', (string) ($_POST['mulakat_tarihi'] ?? ''));
            if (!$tarih) {
                $cevap(['status' => 'error', 'message' => 'Mülakat tarihi geçersiz.']);
            }
            $tur = (string) ($_POST['tur'] ?? '');
            $sonucDeger = (string) ($_POST['sonuc'] ?? '');
            if (!isset(IkMulakatModel::TURLER[$tur]) || !isset(IkMulakatModel::SONUCLAR[$sonucDeger])) {
                $cevap(['status' => 'error', 'message' => 'Mülakat türü veya sonucu geçersiz.']);
            }
            $puanAl = static function ($deger): ?int {
                $deger = (int) $deger;
                return $deger >= 1 && $deger <= 5 ? $deger : null;
            };

            $sorular = [];
            foreach (array_slice($jsonAlan($_POST['sorular'] ?? ''), 0, 20) as $satir) {
                if (!is_array($satir)) {
                    continue;
                }
                $soru = trim(mb_substr(strip_tags((string) ($satir['soru'] ?? '')), 0, 300, 'UTF-8'));
                $cevapMetni = trim(mb_substr(str_replace("\r", '', strip_tags((string) ($satir['cevap'] ?? ''))), 0, 2000, 'UTF-8'));
                if ($soru === '' || ($cevapMetni === '' && $puanAl($satir['puan'] ?? null) === null)) {
                    continue;
                }
                $sorular[] = ['soru' => $soru, 'cevap' => $cevapMetni, 'puan' => $puanAl($satir['puan'] ?? null)];
            }

            $etkin = $Mulakat->guncelUygula($b, $Mulakat->guncelDegerler($basvuruId, $firmaId));
            $degisiklikler = [];
            $bilgiGirdi = $jsonAlan($_POST['bilgi'] ?? '');
            foreach (IkMulakatModel::DUZELTILEBILIR_ALANLAR as $alan => $etiketAdi) {
                if (!array_key_exists($alan, $bilgiGirdi)) {
                    continue;
                }
                $yeni = trim(mb_substr(str_replace("\r", '', (string) $bilgiGirdi[$alan]), 0, $alan === 'deneyim_ozet' ? 2000 : 150, 'UTF-8'));
                if ($yeni === '') {
                    continue;
                }
                if ($alan === 'deneyim_yili' || $alan === 'maas_beklentisi') {
                    $sayi = str_replace(',', '.', $yeni);
                    if (!is_numeric($sayi) || (float) $sayi < 0 || (float) $sayi > ($alan === 'deneyim_yili' ? 60 : 9999999)) {
                        $cevap(['status' => 'error', 'message' => $etiketAdi . ' alanı geçersiz.']);
                    }
                    $yeni = $alan === 'deneyim_yili' ? number_format((float) $sayi, 1, '.', '') : number_format((float) $sayi, 2, '.', '');
                    $eskiKarsilastir = $etkin->$alan !== null && $etkin->$alan !== '' ? (float) $etkin->$alan : null;
                    if ($eskiKarsilastir !== null && abs($eskiKarsilastir - (float) $yeni) < 0.0001) {
                        continue;
                    }
                } elseif ($yeni === trim((string) $etkin->$alan)) {
                    continue;
                }
                $degisiklikler[$alan] = [$etkin->$alan !== null && $etkin->$alan !== '' ? (string) $etkin->$alan : null, $yeni];
            }

            $db = $Mulakat->getDb();
            $db->beginTransaction();
            try {
                $mulakatId = $Mulakat->kaydet($mulakatId, [
                    'firma_id' => $firmaId,
                    'basvuru_id' => $basvuruId,
                    'mulakat_tarihi' => $tarih->format('Y-m-d H:i:s'),
                    'tur' => $tur,
                    'mulakat_yapan_id' => $userId,
                    'sonuc' => $sonucDeger,
                    'genel_puan' => $puanAl($_POST['genel_puan'] ?? null),
                    'genel_not' => $metin('genel_not', 3000) !== '' ? $metin('genel_not', 3000) : null,
                    'sorular_cevaplar' => json_encode($sorular, JSON_UNESCAPED_UNICODE),
                ]);
                foreach ($degisiklikler as $alan => [$eski, $yeni]) {
                    $Mulakat->guncellemeEkle($firmaId, $basvuruId, $mulakatId, $alan, $eski, $yeni, $userId);
                    $Basvuru->olayEkle($firmaId, $basvuruId, $userId, 'Bilgi düzeltildi', IkMulakatModel::DUZELTILEBILIR_ALANLAR[$alan] . ': ' . ($eski ?? '-') . ' → ' . $yeni);
                }
                $Basvuru->olayEkle($firmaId, $basvuruId, $userId, 'Mülakat kaydedildi', IkMulakatModel::TURLER[$tur] . ' • ' . IkMulakatModel::SONUCLAR[$sonucDeger]);
                if (in_array($b->durum, ['yeni', 'degerlendirildi'], true)) {
                    $Basvuru->durumGuncelle($basvuruId, $firmaId, 'gorusme');
                    $Basvuru->olayEkle($firmaId, $basvuruId, $userId, 'Durum değişti', IkBasvuruModel::DURUMLAR['gorusme']);
                }
                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $e;
            }
            $Log->logAction($userId, 'İşe Alım Başvurusu', 'Mülakat kaydedildi (Başvuru ID: ' . $basvuruId . ', Mülakat ID: ' . $mulakatId . ', düzeltilen alan: ' . count($degisiklikler) . ')', SystemLogModel::LEVEL_INFO);
            $cevap(['status' => 'success', 'message' => 'Mülakat kaydedildi.']);

        case 'mulakat-sil':
            $mulakatId = $idCoz('mulakat_id');
            $m = $Mulakat->bul($mulakatId, $firmaId);
            if (!$m || !$Mulakat->softDeleteForFirma($mulakatId, $firmaId)) {
                $cevap(['status' => 'error', 'message' => 'Mülakat kaydı silinemedi.']);
            }
            $Basvuru->olayEkle($firmaId, (int) $m->basvuru_id, $userId, 'Mülakat kaydı silindi', date('d.m.Y H:i', strtotime((string) $m->mulakat_tarihi)));
            $Log->logAction($userId, 'İşe Alım Başvurusu', 'Mülakat kaydı silindi (Mülakat ID: ' . $mulakatId . ')', SystemLogModel::LEVEL_IMPORTANT);
            $cevap(['status' => 'success', 'message' => 'Mülakat kaydı silindi.']);

        case 'aday-bildirim-hazirla':
            $b = $Basvuru->bul($idCoz('id'), $firmaId);
            if (!$b) {
                $cevap(['status' => 'error', 'message' => 'Başvuru bulunamadı.'], 404);
            }
            $sablon = (string) ($_POST['sablon'] ?? '');
            if (!isset(IkAdayBildirimService::SABLONLAR[$sablon])) {
                $cevap(['status' => 'error', 'message' => 'Şablon geçersiz.']);
            }
            $mulakatTarihi = null;
            if ($sablon === 'gorusme' && Gate::allows('ik_basvuru_mulakat')) {
                foreach ($Mulakat->listele((int) $b->id, $firmaId) as $m) {
                    if (strtotime((string) $m->mulakat_tarihi) > time()) {
                        $mulakatTarihi = (string) $m->mulakat_tarihi;
                        break;
                    }
                }
            }
            [$konu, $mesaj] = IkAdayBildirimService::hazirla($sablon, (string) $b->ad_soyad, (string) $b->ilan_baslik, (string) $Ilan->firmaAdi($firmaId), $mulakatTarihi);
            $cevap(['status' => 'success', 'konu' => $konu, 'mesaj' => $mesaj]);

        case 'aday-bildirim-gonder':
            $basvuruId = $idCoz('id');
            $b = $Basvuru->bul($basvuruId, $firmaId);
            if (!$b) {
                $cevap(['status' => 'error', 'message' => 'Başvuru bulunamadı.'], 404);
            }
            $kanal = (string) ($_POST['kanal'] ?? '');
            $sablon = (string) ($_POST['sablon'] ?? '');
            if (!in_array($kanal, ['eposta', 'whatsapp'], true) || !isset(IkAdayBildirimService::SABLONLAR[$sablon])) {
                $cevap(['status' => 'error', 'message' => 'Kanal veya şablon geçersiz.']);
            }
            $konu = $metin('konu', 190);
            $mesaj = $metin('mesaj', 3000);
            if ($mesaj === '' || ($kanal === 'eposta' && $konu === '')) {
                $cevap(['status' => 'error', 'message' => 'Konu ve mesaj boş olamaz.']);
            }
            $kayit = ['firma_id' => $firmaId, 'basvuru_id' => $basvuruId, 'kanal' => $kanal, 'sablon' => $sablon, 'konu' => $konu !== '' ? $konu : null, 'mesaj' => $mesaj, 'kullanici_id' => $userId];

            if ($kanal === 'eposta') {
                $alici = trim((string) $b->email);
                if ($alici === '' || !filter_var($alici, FILTER_VALIDATE_EMAIL)) {
                    $cevap(['status' => 'error', 'message' => 'Adayın geçerli bir e-posta adresi yok.']);
                }
                $basarili = false;
                try {
                    $basarili = IkAdayBildirimService::epostaGonder($alici, $konu, $mesaj, $firmaId);
                } catch (Throwable $e) {
                    error_log('İK aday e-postası gönderilemedi: ' . $e->getMessage());
                }
                $AdayBildirim->ekle($kayit + ['alici' => $alici, 'durum' => $basarili ? 'gonderildi' : 'hata']);
                if (!$basarili) {
                    $Log->logAction($userId, 'İşe Alım Başvurusu', 'Adaya e-posta gönderilemedi (Başvuru ID: ' . $basvuruId . ')', SystemLogModel::LEVEL_WARNING);
                    $cevap(['status' => 'error', 'message' => 'E-posta gönderilemedi. Lütfen daha sonra tekrar deneyin.']);
                }
                $Basvuru->olayEkle($firmaId, $basvuruId, $userId, 'Adaya e-posta gönderildi', IkAdayBildirimService::SABLONLAR[$sablon]);
                $Log->logAction($userId, 'İşe Alım Başvurusu', 'Adaya e-posta ile karar bildirildi (Başvuru ID: ' . $basvuruId . ', şablon: ' . $sablon . ')', SystemLogModel::LEVEL_IMPORTANT);
                $cevap(['status' => 'success', 'message' => 'E-posta gönderildi.']);
            }

            $AdayBildirim->ekle($kayit + ['alici' => (string) $b->telefon, 'durum' => 'whatsapp_acildi']);
            $Basvuru->olayEkle($firmaId, $basvuruId, $userId, 'Adaya WhatsApp mesajı hazırlandı', IkAdayBildirimService::SABLONLAR[$sablon]);
            $Log->logAction($userId, 'İşe Alım Başvurusu', 'Adaya WhatsApp ile karar bildirimi açıldı (Başvuru ID: ' . $basvuruId . ', şablon: ' . $sablon . ')', SystemLogModel::LEVEL_IMPORTANT);
            $cevap(['status' => 'success', 'message' => 'WhatsApp mesajı kaydedildi.']);

        case 'personele-donustur':
            $b = $Basvuru->bul($idCoz('id'), $firmaId);
            if (!$b) {
                $cevap(['status' => 'error', 'message' => 'Başvuru bulunamadı.'], 404);
            }
            $b = $Mulakat->guncelUygula($b, $Mulakat->guncelDegerler((int) $b->id, $firmaId));
            try {
                $sonuc = (new IkBasvuruDonusturService())->donustur(
                    $b,
                    preg_replace('/\D/', '', (string) ($_POST['tc_kimlik_no'] ?? '')),
                    $metin('ise_giris_tarihi', 10),
                    $firmaId,
                    $userId
                );
            } catch (DomainException $e) {
                $cevap(['status' => 'error', 'message' => $e->getMessage()]);
            }
            try {
                (new \App\Service\KarsilamaAdayAktarService())->aktar($firmaId, (int) $b->id, (int) Security::decrypt((string) $sonuc['personel_enc_id']));
            } catch (Throwable $e) {
                error_log('Karşılama aday evrak aktarımı hatası: ' . $e->getMessage());
            }
            $cevap(['status' => 'success', 'message' => 'Aday personel olarak eklendi.', 'personel_id' => $sonuc['personel_enc_id']]);
    }
} catch (Throwable $e) {
    error_log('ik-ise-alim/api.php [' . $action . '] hatası: ' . $e->getMessage());
    $cevap(['status' => 'error', 'message' => 'İşlem sırasında bir hata oluştu.'], 500);
}
