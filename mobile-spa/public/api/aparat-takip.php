<?php

declare(strict_types=1);

use App\Helper\Security;
use App\Model\AparatHareketModel;
use App\Model\AparatSayimModel;
use App\Model\AparatStokModel;
use App\Model\AparatTipiModel;
use App\Model\AparatTransferModel;
use App\Model\KesmeAcmaIslemModel;
use App\Model\PermissionPolicyModel;
use App\Service\AparatStokService;
use App\Service\Gate;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
require_once dirname(__DIR__, 3) . '/Autoloader.php';
date_default_timezone_set('Europe/Istanbul');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function aparatMobilYanit(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function aparatMobilEkipId(string $sifreli): int
{
    try {
        $deger = Security::decrypt($sifreli);
        return is_numeric($deger) ? (int) $deger : 0;
    } catch (Throwable) {
        return 0;
    }
}

if (empty($_SESSION['user_id']) || empty($_SESSION['user'])) {
    aparatMobilYanit(['success' => false, 'message' => 'Oturumunuz sona ermiş.'], 401);
}
if ((int) ($_SESSION['firma_id'] ?? 0) <= 0) {
    aparatMobilYanit(['success' => false, 'message' => 'Geçerli bir firma seçilmemiş.'], 400);
}

$superAdmin = Gate::isSuperAdmin();
if (!Gate::allows('aparat_takip') && !$superAdmin) {
    aparatMobilYanit(['success' => false, 'message' => 'Aparat takip yetkiniz bulunmuyor.'], 403);
}

$action = (string) ($_GET['action'] ?? 'overview');
if ((new PermissionPolicyModel())->isReady()) {
    Gate::authorizeApiPolicy('mobile-spa/aparat-takip', $action);
}

$depoYetkisi = Gate::allows('aparat_depo') || $superAdmin;
$gelismisYetkisi = Gate::allows('aparat_gelismis') || $superAdmin;
$tanimYetkisi = $gelismisYetkisi && (Gate::allows('aparat_tanim') || $superAdmin);
$sekmeGerekliYetki = [
    'islemler' => $gelismisYetkisi,
    'hareketler' => $gelismisYetkisi,
    'transferler' => $gelismisYetkisi,
    'sayimlar' => $gelismisYetkisi,
    'sayim_detay' => $gelismisYetkisi,
    'raporlar' => $gelismisYetkisi,
    'tanimlar' => $tanimYetkisi,
];
if (isset($sekmeGerekliYetki[$action]) && !$sekmeGerekliYetki[$action]) {
    aparatMobilYanit(['success' => false, 'message' => 'Bu bölüm için yetkiniz bulunmuyor.'], 403);
}
$method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$userId = (int) $_SESSION['user_id'];

if ($method === 'POST') {
    $gelen = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $bilinen = (string) ($_SESSION['csrf_token'] ?? '');
    if ($gelen === '' || $bilinen === '' || !hash_equals($bilinen, $gelen)) {
        aparatMobilYanit(['success' => false, 'message' => 'Güvenlik doğrulamasının süresi doldu. Lütfen sayfayı yenileyin.'], 419);
    }
}

session_write_close();

$Stok = new AparatStokModel();
$Hareket = new AparatHareketModel();

try {
    if ($method === 'GET' && $action === 'overview') {
        try {
            (new AparatStokService())->otomatikKirmaSenkronize((int) $_SESSION['firma_id']);
        } catch (Throwable $e) {
            error_log('Aparat otomatik kırma senkronu: ' . $e->getMessage());
        }
        $matris = $Stok->matris();
        $kritik = $Stok->kritikStoklar();
        $uyeler = $Stok->ekipUyeHaritasi();

        $kritikHarita = [];
        foreach ($kritik['ekipler'] as $k) {
            foreach ($k['eksikler'] as $e) {
                $kritikHarita[$k['ekip_id']][$e['aparat_tip_id']] = $e['seviye'];
            }
        }
        $depoKritik = [];
        foreach ($kritik['depo'] as $e) {
            $depoKritik[$e['aparat_tip_id']] = $e['seviye'];
        }

        $tipler = [];
        foreach ($matris['tipler'] as $t) {
            if ((int) $t['is_active'] !== 1) {
                continue;
            }
            $tipler[] = [
                'id' => (int) $t['id'],
                'name' => (string) $t['ad'],
                'code' => (string) $t['kod'],
                'depot_limit' => (int) $t['depo_kritik_stok'],
                'team_limit' => (int) $t['ekip_kritik_stok'],
            ];
        }
        $aktifTipIds = array_column($tipler, 'id');

        $ozet = ['depot' => 0, 'teams' => 0, 'field' => 0, 'scrap' => 0, 'lost' => 0, 'critical' => (int) $kritik['toplam']];
        $depo = ['counts' => [], 'critical' => []];
        $havuzlar = ['scrap' => ['counts' => []], 'lost' => ['counts' => []]];
        $ekipler = [];

        foreach ($matris['satirlar'] as $satir) {
            $adetler = [];
            foreach ($aktifTipIds as $tipId) {
                $adetler[(string) $tipId] = (int) ($satir['adetler'][$tipId] ?? 0);
            }

            if ($satir['sahip_tipi'] === 'depo') {
                $ozet['depot'] = (int) $satir['toplam'];
                $depo['counts'] = $adetler;
                foreach ($depoKritik as $tipId => $seviye) {
                    $depo['critical'][(string) $tipId] = $seviye;
                }
                continue;
            }
            if ($satir['sahip_tipi'] === 'hurda' || $satir['sahip_tipi'] === 'kayip') {
                $anahtar = $satir['sahip_tipi'] === 'hurda' ? 'scrap' : 'lost';
                $ozet[$anahtar] = (int) $satir['toplam'];
                $havuzlar[$anahtar]['counts'] = $adetler;
                continue;
            }
            if ($satir['sahip_tipi'] === 'saha') {
                $ozet['field'] = (int) $satir['toplam'];
                continue;
            }
            if ($satir['sahip_tipi'] !== 'ekip' && $satir['sahip_tipi'] !== 'personel') {
                continue;
            }

            $sahipAnahtar = (int) $satir['sahip_anahtar'];
            $ozet['teams'] += (int) $satir['toplam'];
            $ekipKritik = [];
            foreach ($kritikHarita[$sahipAnahtar] ?? [] as $tipId => $seviye) {
                $ekipKritik[(string) $tipId] = $seviye;
            }

            $ekipler[] = [
                'id' => Security::encrypt((string) $sahipAnahtar),
                'name' => (string) $satir['uyeler'] !== '' ? (string) $satir['uyeler'] : 'Personel atanmamış',
                'code' => (string) $satir['ekip_kodu'],
                'region' => (string) ($satir['bolge'] ?? ''),
                'staffed' => (string) $satir['uyeler'] !== '',
                'total' => (int) $satir['toplam'],
                'counts' => $adetler,
                'critical' => $ekipKritik,
            ];
        }

        $etiketler = ['depo_giris' => 'Depoya Giriş', 'depo_cikis' => 'Ekibe Verildi', 'depo_iade' => 'İade Alındı', 'depo_iade_hurda' => 'Bozuk İade'];
        $hareketler = [];
        $depoHareketleri = $Hareket->sonDepoHareketleri(10);
        $depoPersonelAdlari = $Stok->personelAdlari(array_column($depoHareketleri, 'personel_id'));
        foreach ($depoHareketleri as $h) {
            $ekipId = (int) ($h['ekip_id'] ?? 0);
            $tekUye = $ekipId > 0 ? $Stok->tarihliTekUye($ekipId, (string) $h['tarih']) : null;
            $hareketler[] = [
                'type' => (string) $h['gorunen_tip'],
                'label' => $etiketler[$h['gorunen_tip']],
                'apparatus' => (string) $h['aparat_adi'],
                'quantity' => abs((int) $h['adet']),
                'team' => $tekUye !== null
                    ? (string) $tekUye['adi_soyadi']
                    : ($ekipId > 0 ? (string) (($uyeler[$ekipId] ?? '') !== '' ? $uyeler[$ekipId] : $h['ekip_adi']) : (string) ($depoPersonelAdlari[(int) ($h['personel_id'] ?? 0)] ?? '')),
                'user' => (string) ($h['kullanici_adi'] ?? ''),
                'note' => (string) ($h['aciklama'] ?? ''),
                'date' => (string) $h['tarih'],
            ];
        }

        aparatMobilYanit([
            'success' => true,
            'summary' => $ozet,
            'types' => $tipler,
            'depot' => $depo,
            'pools' => $havuzlar,
            'teams' => $ekipler,
            'movements' => $hareketler,
            'can_move' => $depoYetkisi,
            'tabs' => array_merge(
                ['stok'],
                $gelismisYetkisi ? ['islemler', 'hareketler', 'transferler', 'sayim', 'raporlar'] : [],
                $tanimYetkisi ? ['tanimlar'] : []
            ),
        ]);
    }

    if ($method === 'GET' && isset($sekmeGerekliYetki[$action])) {
        $bugun = date('Y-m-d');
        $tarihAl = static function (string $anahtar, string $varsayilan): string {
            $deger = trim((string) ($_GET[$anahtar] ?? ''));
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $deger) === 1 ? $deger : $varsayilan;
        };
        $baslangic = $tarihAl('start', date('Y-m-01'));
        $bitis = $tarihAl('end', $bugun);
        $uyeler = $Stok->ekipUyeHaritasi();
        $ekipKodlari = [];
        foreach ($Stok->ekipler(false) as $e) {
            $ekipKodlari[(int) $e['id']] = (string) $e['tur_adi'];
        }
        $ekipAdi = static function (int $id) use ($uyeler, $ekipKodlari): string {
            $kod = $ekipKodlari[$id] ?? ($id > 0 ? 'Ekip #' . $id : '');
            return ($uyeler[$id] ?? '') !== '' ? $uyeler[$id] . ' (' . $kod . ')' : $kod;
        };

        if ($action === 'islemler') {
            $durum = (string) ($_GET['durum'] ?? 'aktif');
            $tip = (string) ($_GET['islem_tipi'] ?? '');
            $Islem = new KesmeAcmaIslemModel();
            $filtre = [
                'baslangic' => $baslangic,
                'bitis' => $bitis,
                'islem_tipi' => in_array($tip, ['kesme', 'acma'], true) ? $tip : '',
                'durum' => $durum === 'tum' ? '' : 'aktif',
                'abone_no' => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 40),
            ];
            $satirlar = [];
            foreach ($Islem->listele($filtre, 200) as $i) {
                $ekipId = (int) ($i['ekip_id'] ?? 0);
                $satirlar[] = [
                    'id' => (int) $i['id'],
                    'date' => (string) $i['tarih'],
                    'type' => (string) $i['islem_tipi'],
                    'team' => $ekipAdi($ekipId),
                    'person' => (string) ($i['personel_adi'] ?? ''),
                    'subscriber' => (string) ($i['abone_no'] ?? ''),
                    'meter' => (string) ($i['sayac_no'] ?? ''),
                    'apparatus' => (string) ($i['aparat_adi'] ?? ''),
                    'quantity' => (int) $i['adet'],
                    'status' => (string) ($i['durum'] ?? ''),
                    'photos' => (int) ($i['foto_sayisi'] ?? 0),
                ];
            }
            aparatMobilYanit(['success' => true, 'items' => $satirlar, 'total' => $Islem->sayisi($filtre), 'start' => $baslangic, 'end' => $bitis]);
        }

        if ($action === 'hareketler') {
            $hamOlaylar = $Hareket->olaylar(['baslangic' => $baslangic, 'bitis' => $bitis], 400);
            $personelAdlari = [];
            $personelIdleri = [];
            foreach ($hamOlaylar as &$ham) {
                foreach (['kaynak', 'hedef'] as $yon) {
                    $taraf = $ham[$yon];
                    if ($taraf !== null && $taraf['tip'] === 'ekip' && (int) $taraf['id'] > 0) {
                        $uye = $Stok->tarihliTekUye((int) $taraf['id'], (string) $ham['tarih']);
                        if ($uye !== null) {
                            $personelAdlari[$uye['id']] = $uye['adi_soyadi'];
                            $ham[$yon] = ['tip' => 'personel', 'id' => $uye['id']];
                        }
                    } elseif ($taraf !== null && $taraf['tip'] === 'personel') {
                        $personelIdleri[] = (int) $taraf['id'];
                    }
                }
            }
            unset($ham);
            $personelAdlari += $Stok->personelAdlari($personelIdleri);

            $tarafAdi = static function (?array $taraf, string $tip) use ($ekipAdi, $personelAdlari): string {
                if ($taraf === null) {
                    return match ($tip) {
                        'depo_giris' => 'Satın alma',
                        'acilis' => 'Açılış stoğu',
                        default => '—',
                    };
                }
                return match ($taraf['tip']) {
                    'ekip' => $ekipAdi((int) $taraf['id']),
                    'personel' => $personelAdlari[(int) $taraf['id']] ?? ('Personel #' . (int) $taraf['id']),
                    'depo' => 'Depo',
                    'saha' => 'Abonede takılı',
                    'hurda' => 'Hurda',
                    'kayip' => 'Kayıp',
                    default => (string) $taraf['tip'],
                };
            };
            $adlar = [
                'kesme' => 'Kesme', 'acma' => 'Açma', 'transfer' => 'Ekipler Arası Transfer',
                'depo_giris' => 'Depoya Giriş', 'depo_cikis' => 'Ekibe Verildi', 'depo_iade' => 'İade Alındı',
                'hurda' => 'Hurdaya Ayrıldı', 'kayip' => 'Kayıp', 'sayim_duzeltme' => 'Sayım Düzeltmesi', 'acilis' => 'Açılış Stoğu',
            ];
            $satirlar = [];
            foreach ($hamOlaylar as $o) {
                if ($o['referans_tipi'] === 'personel_devir' && $o['kaynak'] == $o['hedef']) {
                    continue;
                }
                $satirlar[] = [
                    'id' => (int) $o['id'],
                    'date' => (string) $o['tarih'],
                    'type' => (string) $o['hareket_tipi'],
                    'label' => $adlar[$o['hareket_tipi']] ?? (string) $o['hareket_tipi'],
                    'from' => $tarafAdi($o['kaynak'], (string) $o['hareket_tipi']),
                    'to' => $tarafAdi($o['hedef'], (string) $o['hareket_tipi']),
                    'apparatus' => (string) ($o['aparat_adi'] ?? ''),
                    'quantity' => (int) $o['adet'],
                    'user' => (string) ($o['kullanici_adi'] ?? ''),
                    'note' => (string) ($o['aciklama'] ?? ''),
                    'cancelled' => (int) ($o['iptal_mi'] ?? 0) === 1,
                ];
            }
            aparatMobilYanit(['success' => true, 'items' => $satirlar, 'start' => $baslangic, 'end' => $bitis]);
        }

        if ($action === 'transferler') {
            $durum = (string) ($_GET['durum'] ?? '');
            $satirlar = [];
            foreach ((new AparatTransferModel())->listele([
                'durum' => in_array($durum, ['beklemede', 'onaylandi', 'reddedildi'], true) ? $durum : '',
            ], 150) as $t) {
                $satirlar[] = [
                    'id' => (int) $t['id'],
                    'date' => (string) ($t['tarih'] ?? ''),
                    'from' => $ekipAdi((int) $t['veren_ekip_id']),
                    'to' => $ekipAdi((int) $t['alan_ekip_id']),
                    'apparatus' => (string) ($t['aparat_adi'] ?? ''),
                    'quantity' => (int) $t['adet'],
                    'status' => (string) $t['durum'],
                    'creator' => (string) ($t['olusturan_adi'] ?? ''),
                    'approver' => (string) ($t['onaylayan_adi'] ?? ''),
                ];
            }
            aparatMobilYanit(['success' => true, 'items' => $satirlar]);
        }

        if ($action === 'sayimlar') {
            $satirlar = [];
            foreach ((new AparatSayimModel())->listele(30) as $sy) {
                $satirlar[] = [
                    'id' => Security::encrypt((string) $sy['id']),
                    'title' => (string) ($sy['baslik'] ?? ('Sayım #' . $sy['id'])),
                    'status' => (string) ($sy['durum'] ?? ''),
                    'date' => (string) ($sy['baslangic_tarihi'] ?? ''),
                    'starter' => (string) ($sy['baslatan_adi'] ?? ''),
                    'rows' => (int) $sy['satir_sayisi'],
                    'entered' => (int) $sy['girilen_sayisi'],
                    'teams' => (int) $sy['ekip_sayisi'],
                ];
            }
            aparatMobilYanit(['success' => true, 'items' => $satirlar]);
        }

        if ($action === 'sayim_detay') {
            $sayimId = aparatMobilEkipId((string) ($_GET['id'] ?? ''));
            $sayim = $sayimId > 0 ? (new AparatSayimModel())->getir($sayimId) : null;
            if (!$sayim) {
                aparatMobilYanit(['success' => false, 'message' => 'Sayım bulunamadı.'], 404);
            }
            $satirlar = [];
            foreach ((new AparatSayimModel())->detaylar($sayimId) as $d) {
                $sayilan = $d['sayilan_adet'] ?? null;
                $satirlar[] = [
                    'team' => (int) $d['ekip_id'] > 0 ? $ekipAdi((int) $d['ekip_id']) : (string) ($d['ekip_adi'] ?? ''),
                    'apparatus' => (string) ($d['aparat_adi'] ?? ''),
                    'system' => (int) ($d['sistem_adet'] ?? 0),
                    'counted' => $sayilan === null ? null : (int) $sayilan,
                ];
            }
            aparatMobilYanit(['success' => true, 'items' => $satirlar]);
        }

        if ($action === 'raporlar') {
            $Islem = new KesmeAcmaIslemModel();
            $sahada = [];
            foreach (array_slice($Stok->sahadaTakililar(null, 0), 0, 200) as $r) {
                $sahada[] = [
                    'date' => (string) $r['tarih'],
                    'days' => (int) $r['gun_sayisi'],
                    'subscriber' => (string) ($r['abone_no'] ?? ''),
                    'meter' => (string) ($r['sayac_no'] ?? ''),
                    'place' => trim(((string) ($r['ilce'] ?? '')) . ' ' . ((string) ($r['mahalle'] ?? ''))),
                    'apparatus' => (string) ($r['aparat_adi'] ?? ''),
                    'quantity' => (int) $r['adet'],
                    'team' => (string) ($r['ekip_adi'] ?? ''),
                ];
            }
            $donemsel = [];
            foreach ($Islem->donemselOzet($baslangic, $bitis) as $r) {
                $donemsel[] = [
                    'type' => (string) $r['islem_tipi'],
                    'apparatus' => (string) ($r['aparat_adi'] ?? ''),
                    'records' => (int) $r['kayit_sayisi'],
                    'quantity' => (int) $r['aparat_adedi'],
                    'damaged' => (int) $r['hasarli'],
                    'lost' => (int) $r['kayip'],
                ];
            }
            aparatMobilYanit(['success' => true, 'field' => $sahada, 'period' => $donemsel, 'start' => $baslangic, 'end' => $bitis]);
        }

        if ($action === 'tanimlar') {
            $satirlar = [];
            foreach ((new AparatTipiModel())->listele(false) as $t) {
                $satirlar[] = [
                    'id' => (int) $t['id'],
                    'name' => (string) $t['ad'],
                    'code' => (string) $t['kod'],
                    'active' => (int) $t['is_active'] === 1,
                    'depot_limit' => (int) ($t['depo_kritik_stok'] ?? 0),
                    'team_limit' => (int) ($t['ekip_kritik_stok'] ?? 0),
                ];
            }
            aparatMobilYanit(['success' => true, 'items' => $satirlar]);
        }
    }

    if ($method === 'POST' && $action === 'move') {
        if (!$depoYetkisi) {
            aparatMobilYanit(['success' => false, 'message' => 'Depo işlemi yetkiniz bulunmuyor.'], 403);
        }

        $veri = json_decode((string) file_get_contents('php://input'), true);
        $veri = is_array($veri) ? $veri : [];

        $tur = (string) ($veri['type'] ?? '');
        if (!in_array($tur, ['depo_giris', 'depo_cikis', 'depo_iade', 'depo_iade_hurda'], true)) {
            aparatMobilYanit(['success' => false, 'message' => 'Geçersiz işlem türü.'], 422);
        }

        $ekipId = $tur === 'depo_giris' ? 0 : aparatMobilEkipId((string) ($veri['team_id'] ?? ''));
        if ($tur !== 'depo_giris' && $ekipId === 0) {
            aparatMobilYanit(['success' => false, 'message' => 'Personel veya ekip seçmelisiniz.'], 422);
        }

        $sonuc = (new AparatStokService())->havuzHareketi($tur, [
            'aparat_tip_id' => (int) ($veri['type_id'] ?? 0),
            'adet' => (int) ($veri['quantity'] ?? 0),
            'ekip_id' => max(0, $ekipId),
            'personel_id' => max(0, -$ekipId),
            'aciklama' => mb_substr(trim((string) ($veri['note'] ?? '')), 0, 255),
        ], $userId);

        aparatMobilYanit([
            'success' => true,
            'message' => $sonuc['negatif'] ? 'Kaydedildi. Dikkat: stok eksiye düştü.' : 'Kaydedildi.',
        ]);
    }

    aparatMobilYanit(['success' => false, 'message' => 'Geçersiz istek.'], 400);
} catch (Throwable $e) {
    error_log('Mobil aparat takip API hatası [' . $action . ']: ' . $e->getMessage());
    $mesaj = get_class($e) === Exception::class && $e->getMessage() !== '' ? $e->getMessage() : 'İşlem sırasında bir hata oluştu.';
    aparatMobilYanit(['success' => false, 'message' => $mesaj], 422);
}
