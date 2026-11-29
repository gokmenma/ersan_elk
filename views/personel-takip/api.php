<?php
/**
 * Personel Takip API
 * Yönetici tarafı için API endpoint'leri
 */

header('Content-Type: application/json; charset=utf-8');

session_start();

require_once dirname(dirname(__DIR__)) . '/Autoloader.php';

use App\Model\PersonelHareketleriModel;
use App\Model\PersonelModel;
use App\Model\PersonelCalismaSaatleriModel;
use App\Model\AracModel;
use App\Model\AracHareketleriModel;
use App\Model\SettingsModel;
use App\Model\PermissionPolicyModel;
use App\Service\Gate;
use App\Helper\Security;
use App\Helper\Date;

// Response helper
function response($success, $data = null, $message = '')
{
    if (ob_get_length()) ob_clean();
    echo json_encode([
        'success' => $success,
        'data' => $data,
        'message' => $message
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$permissionPolicy = new PermissionPolicyModel();
if ($permissionPolicy->isReady()) {
    Gate::authorizeApiPolicy('personel-takip/api', (string) $action);
} elseif (!Gate::allows('personel-takip/list')) {
    response(false, null, 'Personel takip işlemleri için yetkiniz bulunmamaktadır.');
}

try {
    $HareketModel = new PersonelHareketleriModel();
    $PersonelModel = new PersonelModel();

    $db = (new \App\Core\Db())->db;
    $SettingsModel = new SettingsModel();

    // Departman Mesailerini Al
    $deptMesaileriJson = $SettingsModel->getSettings('personel_takip_departman_mesaileri');
    $deptMesaileri = $deptMesaileriJson ? json_decode($deptMesaileriJson, true) : [];

    function getDeptMesai($dept, $deptMesaileri) {
        if (!empty($dept) && isset($deptMesaileri[$dept])) {
            return $deptMesaileri[$dept];
        }
        return '08:30';
    }

    switch ($action) {

        // Özet istatistikler
        case 'getOzet':
            $firma_id = $_SESSION['firma_id'] ?? null;
            $departman = $_POST['departman'] ?? null;
            
            if ($is_restricted) {
                $departman = $restricted_dept;
            }
            
            $gun = date('Y-m-d');
            $tarih_post = DateTime::createFromFormat('d.m.Y', trim($_POST['tarih'] ?? ''));
            if ($tarih_post && $tarih_post->format('Y-m-d') <= $gun) {
                $gun = $tarih_post->format('Y-m-d');
            }
            $bugun_mu = $gun === date('Y-m-d');

            $ozet = $HareketModel->getSahaGunOzeti($firma_id, $gun, $departman);
            response(true, $ozet);
            break;

        // Tüm personel durumları (tablo için)
        case 'getPersonelDurumlari':
            $firma_id = $_SESSION['firma_id'] ?? null;
            $departman = $_POST['departman'] ?? null;
            
            if ($is_restricted) {
                $departman = $restricted_dept;
            }
            
            $tarih_sorgu = date('Y-m-d');
            $tarih_post = DateTime::createFromFormat('d.m.Y', trim($_POST['tarih'] ?? ''));
            if ($tarih_post && $tarih_post->format('Y-m-d') <= date('Y-m-d')) {
                $tarih_sorgu = $tarih_post->format('Y-m-d');
            }

            $personeller = $HareketModel->getTumPersonelDurumu($firma_id, $tarih_sorgu, $departman);
            $calismaSaatleri = (new PersonelCalismaSaatleriModel())->getAllMap();

            $data = [];
            foreach ($personeller as $p) {
                $durum_badge = '';
                switch ($p->durum) {
                    case 'aktif':
                        $durum_badge = '<span class="badge bg-success">Görevde</span>';
                        break;
                    case 'bitti':
                        $durum_badge = '<span class="badge bg-primary">Tamamladı</span>';
                        break;
                    case 'izinli':
                        $durum_badge = '<span class="badge bg-info">İzinli</span>';
                        break;
                    case 'molada':
                        $durum_badge = '<span class="badge bg-warning">' . htmlspecialchars($p->durum_text, ENT_QUOTES, 'UTF-8') . '</span>';
                        break;
                    default:
                        $durum_badge = '<span class="badge bg-secondary">Başlamadı</span>';
                }

                $foto = $p->foto
                    ? '<img src="' . htmlspecialchars($p->foto) . '" class="rounded-circle" width="32" height="32" style="object-fit:cover;">'
                    : '<div class="avatar-xs"><span class="avatar-title rounded-circle bg-soft-primary text-primary">' . mb_substr($p->adi_soyadi, 0, 1) . '</span></div>';

                $cs = $calismaSaatleri[(int) $p->personel_id] ?? null;
                $planBaslama = $cs && $cs->gorev_baslama ? substr($cs->gorev_baslama, 0, 5) : '-';
                $planBitis = $cs && $cs->gorev_bitis ? substr($cs->gorev_bitis, 0, 5) : '-';
                $yemekPlan = $cs && $cs->yemek_baslangic && $cs->yemek_bitis ? substr($cs->yemek_baslangic, 0, 5) . ' - ' . substr($cs->yemek_bitis, 0, 5) : '-';
                $netPlan = $cs && $cs->net_calisma_dk !== null ? PersonelCalismaSaatleriModel::dkMetin((int) $cs->net_calisma_dk) : '-';

                $baslama_saat = $p->son_baslama ? date('H:i', strtotime($p->son_baslama)) : '-';
                $bitis_saat = $p->son_bitis ? date('H:i', strtotime($p->son_bitis)) : '-';

                // Harita linki
                $konum_link = '';
                if ($p->son_enlem && $p->son_boylam) {
                    $konum_link = '<a href="https://www.google.com/maps?q=' . $p->son_enlem . ',' . $p->son_boylam . '" target="_blank" class="btn btn-subtle-info table-action-btn" title="Haritada Göster"><i class="bx bx-map"></i></a>';
                }

                $data[] = [
                    'id' => Security::encrypt($p->personel_id),
                    'foto' => $foto,
                    'adi_soyadi' => htmlspecialchars($p->adi_soyadi),
                    'departman' => htmlspecialchars($p->departman ?? '-'),
                    'durum' => $durum_badge,
                    'baslama' => $baslama_saat,
                    'bitis' => $bitis_saat,
                    'plan_baslama' => $planBaslama,
                    'plan_bitis' => $planBitis,
                    'yemek' => $yemekPlan,
                    'net_sure' => $netPlan,
                    'konum' => $konum_link,
                    'islemler' => '<div class="action-btn-group d-flex justify-content-center gap-1 flex-nowrap"><button class="btn btn-subtle-primary table-action-btn btn-detay" data-id="' . Security::encrypt($p->personel_id) . '" title="Geçmiş"><i class="bx bx-history"></i></button>' . (\App\Service\Gate::allows('personel_takip_deparmana_gore_ise_baslama_belirleme') ? '<button class="btn btn-subtle-warning table-action-btn btn-calisma-saati" data-id="' . Security::encrypt($p->personel_id) . '" title="Çalışma Saatleri"><i class="bx bx-time-five"></i></button>' : '') . '</div>'
                ];
            }

            response(true, $data);
            break;

        // Personel hareket geçmişi
        case 'getHareketGecmisi':
            $personel_id = isset($_POST['personel_id']) ? Security::decrypt($_POST['personel_id']) : 0;
            $baslangic = !empty($_POST['baslangic']) ? Date::dttoeng($_POST['baslangic']) : date('Y-m-d', strtotime('-7 days'));
            $bitis = !empty($_POST['bitis']) ? Date::dttoeng($_POST['bitis']) : date('Y-m-d');
            if (empty($baslangic)) $baslangic = date('Y-m-d', strtotime('-7 days'));
            if (empty($bitis)) $bitis = date('Y-m-d');

            if (!$personel_id) {
                response(false, null, 'Personel ID gerekli');
            }

            $personel = $PersonelModel->find($personel_id);
            if (!$personel) {
                response(false, null, 'Personel bulunamadı');
            }
            
            $hareketler = $HareketModel->getRapor($personel_id, $baslangic, $bitis);

            $data = [];
            foreach ($hareketler as $h) {
                $tip_badge = $h->islem_tipi === 'BASLA'
                    ? '<span class="badge bg-success">Başladı</span>'
                    : '<span class="badge bg-danger">Bitirdi</span>';

                $konum_link = '<a href="https://www.google.com/maps?q=' . $h->konum_enlem . ',' . $h->konum_boylam . '" target="_blank" class="text-info"><i class="bx bx-map-pin"></i> Haritada Gör</a>';

                $data[] = [
                    'tarih' => date('d.m.Y', strtotime($h->zaman)),
                    'saat' => date('H:i:s', strtotime($h->zaman)),
                    'islem' => $tip_badge,
                    'konum' => $konum_link,
                    'hassasiyet' => $h->konum_hassasiyeti ? round($h->konum_hassasiyeti) . ' m' : '-',
                    'cihaz' => '<span class="text-muted small" title="' . htmlspecialchars($h->cihaz_bilgisi ?? '') . '">' . mb_substr($h->cihaz_bilgisi ?? '-', 0, 30) . '...</span>'
                ];
            }

            response(true, [
                'personel' => [
                    'adi_soyadi' => $personel->adi_soyadi,
                    'foto' => $personel->foto
                ],
                'hareketler' => $data
            ]);
            break;

        // Tarih aralığı raporu
        case 'getRapor':
            $baslangic = !empty($_POST['baslangic']) ? Date::dttoeng($_POST['baslangic']) : date('Y-m-d', strtotime('-30 days'));
            $bitis = !empty($_POST['bitis']) ? Date::dttoeng($_POST['bitis']) : date('Y-m-d');
            if (empty($baslangic)) $baslangic = date('Y-m-d', strtotime('-30 days'));
            if (empty($bitis)) $bitis = date('Y-m-d');
            $firma_id = $_SESSION['firma_id'] ?? null;
            
            $hareketler = $HareketModel->getRapor(null, $baslangic, $bitis, $firma_id);

            $data = [];
            foreach ($hareketler as $h) {
                $tip_badge = $h->islem_tipi === 'BASLA'
                    ? '<span class="badge bg-success">Başladı</span>'
                    : '<span class="badge bg-danger">Bitirdi</span>';

                $data[] = [
                    'personel' => htmlspecialchars($h->adi_soyadi),
                    'tarih' => date('d.m.Y', strtotime($h->zaman)),
                    'saat' => date('H:i:s', strtotime($h->zaman)),
                    'islem' => $tip_badge,
                    'enlem' => $h->konum_enlem,
                    'boylam' => $h->konum_boylam
                ];
            }

            response(true, $data);
            break;

        // Harita verileri
        case 'getHaritaVerileri':
            $firma_id = $_SESSION['firma_id'] ?? null;
            $tumPersoneller = $_POST['tumPersoneller'] ?? '0';
            $viewType = $_POST['viewType'] ?? 'gorev'; // gorev veya anlik
            $departman = $_POST['departman'] ?? null;
            
            if ($is_restricted) {
                $departman = $restricted_dept;
            }

            $personeller = $HareketModel->getTumPersonelDurumu($firma_id, null, $departman);

            $markers = [];
            foreach ($personeller as $p) {
                $lat = null;
                $lng = null;
                $zaman = null;

                if ($viewType === 'anlik') {
                    // Anlık konum tablosundan son başarılı yanıtı al
                    $stmt = $db->prepare("SELECT enlem, boylam, yanit_zamani FROM personel_konum_istekleri WHERE personel_id = :pid AND durum = 'TAMAMLANDI' ORDER BY yanit_zamani DESC LIMIT 1");
                    $stmt->execute([':pid' => $p->personel_id]);
                    $anlik = $stmt->fetch(PDO::FETCH_OBJ);
                    if ($anlik) {
                        $lat = $anlik->enlem;
                        $lng = $anlik->boylam;
                        $zaman = $anlik->yanit_zamani;
                    }
                } else {
                    // Görev konumları (giriş-çıkış)
                    $lat = $p->son_enlem;
                    $lng = $p->son_boylam;
                    $zaman = $p->son_baslama;
                }

                if ($tumPersoneller === '1' || ($lat && $lng)) {
                    $markers[] = [
                        'id' => $p->personel_id,
                        'adi_soyadi' => $p->adi_soyadi,
                        'lat' => $lat ? (float) $lat : null,
                        'lng' => $lng ? (float) $lng : null,
                        'durum' => $p->durum,
                        'durum_text' => $p->durum_text,
                        'foto' => $p->foto,
                        'son_zaman' => $zaman
                    ];
                }
            }

            response(true, $markers);
            break;

        case 'istekTumKonum':
            $firma_id = $_SESSION['firma_id'] ?? null;

            // Saha takibi olan ve silinmemiş tüm personelleri al
            $query = "SELECT id FROM personel WHERE silinme_tarihi IS NULL AND aktif_mi = 1 AND saha_takibi = 1 AND (disardan_sigortali = 0 OR FIND_IN_SET('takip', gorunum_modulleri))";
            $params = [];
            if ($firma_id) {
                $query .= " AND firma_id = :firma_id";
                $params[':firma_id'] = $firma_id;
            }
            $stmt = $db->prepare($query);
            
            $stmt = $db->prepare($query);
            $stmt->execute($params);
            $personeller = $stmt->fetchAll(PDO::FETCH_OBJ);

            $eklenen = 0;
            $zaten_var = 0;

            foreach ($personeller as $p) {
                // Bekleyen işlem var mı kontrol et (son 2 dk)
                $stmtCheck = $db->prepare("SELECT id FROM personel_konum_istekleri WHERE personel_id = :pid AND durum = 'BEKLIYOR' AND istek_zamani > DATE_SUB(NOW(), INTERVAL 2 MINUTE)");
                $stmtCheck->execute([':pid' => $p->id]);
                if ($stmtCheck->fetch()) {
                    $zaten_var++;
                    continue;
                }

                $stmtInsert = $db->prepare("INSERT INTO personel_konum_istekleri (personel_id, durum) VALUES (:pid, 'BEKLIYOR')");
                if ($stmtInsert->execute([':pid' => $p->id])) {
                    $eklenen++;
                }
            }

            response(true, ['eklenen' => $eklenen, 'zaten_var' => $zaten_var], "$eklenen personelden konum talep edildi. $zaten_var personel için zaten bekleyen talep vardı.");
            break;

        case 'istekKonum':
            $personel_id = $_POST['personel_id'] ?? null;
            if (!$personel_id) {
                response(false, null, 'Personel seçilmedi');
            }

            // Bekleyen işlem var mı kontrol et (tekrar tekrar istememek için son 2 dk)
            $stmt = $db->prepare("SELECT id FROM personel_konum_istekleri WHERE personel_id = :pid AND durum = 'BEKLIYOR' AND istek_zamani > DATE_SUB(NOW(), INTERVAL 2 MINUTE)");
            $stmt->execute([':pid' => $personel_id]);
            if ($stmt->fetch()) {
                response(false, null, 'Bu personel için zaten bekleyen bir konum isteği var.');
            }
            
            $stmt = $db->prepare("INSERT INTO personel_konum_istekleri (personel_id, durum) VALUES (:pid, 'BEKLIYOR')");

            $stmt = $db->prepare("INSERT INTO personel_konum_istekleri (personel_id, durum) VALUES (:pid, 'BEKLIYOR')");
            if ($stmt->execute([':pid' => $personel_id])) {
                response(true, null, 'Konum talebi personele iletildi. Cihaz konumu aldığında harita güncellenecektir.');
            } else {
                response(false, null, 'Talep oluşturulamadı.');
            }
            break;

        // Çalışma süreleri raporu
        case 'getCalismaRaporu':
            $baslangic = !empty($_POST['baslangic']) ? Date::dttoeng($_POST['baslangic']) : date('Y-m-d', strtotime('-7 days'));
            $bitis = !empty($_POST['bitis']) ? Date::dttoeng($_POST['bitis']) : date('Y-m-d');
            if (empty($baslangic)) $baslangic = date('Y-m-d', strtotime('-7 days'));
            if (empty($bitis)) $bitis = date('Y-m-d');
            $firma_id = $_SESSION['firma_id'] ?? null;
            $departman = $_POST['departman'] ?? null;
            
            if ($is_restricted) {
                $departman = $restricted_dept;
            }

            // Tüm sahada takip edilen aktif personelleri al
            $query = "SELECT id, adi_soyadi FROM personel WHERE silinme_tarihi IS NULL AND aktif_mi = 1 AND saha_takibi = 1 AND (disardan_sigortali = 0 OR FIND_IN_SET('takip', gorunum_modulleri))";
            $params = [];
            if ($firma_id) {
                $query .= " AND firma_id = :firma_id";
                $params[':firma_id'] = $firma_id;
            }
            if (!empty($departman)) {
                $query .= " AND departman = :departman";
                $params[':departman'] = $departman;
            }
            $stmt = $db->prepare($query);
            $stmt->execute($params);
            $personeller = $stmt->fetchAll(PDO::FETCH_OBJ);

            $data = [];
            foreach ($personeller as $personel) {
                // Bu personelin tarih aralığındaki hareketlerini al
                $hareketler = $HareketModel->getRapor($personel->id, $baslangic, $bitis);

                if (empty($hareketler))
                    continue;

                // Günlük gruplandırma
                $gunler = [];
                $toplam_dakika = 0;
                $baslama_saatleri = [];
                $bitis_saatleri = [];
                $gec_kalma_sayisi = 0;

                foreach ($hareketler as $h) {
                    $timestamp = strtotime($h->zaman);
                    $tarih = date('Y-m-d', $timestamp);
                    $saat = date('H:i', $timestamp);
                    $saat_sn = date('H:i:s', $timestamp); // Ortalama için

                    if (!isset($gunler[$tarih])) {
                        $gunler[$tarih] = ['basla' => null, 'bitir' => null];
                    }

                    if ($h->islem_tipi === 'BASLA') {
                        if (!$gunler[$tarih]['basla'] || $saat < $gunler[$tarih]['basla']) {
                            $gunler[$tarih]['basla'] = $saat;
                        }
                        $baslama_saatleri[] = strtotime('1970-01-01 ' . ($saat_sn ?? '00:00:00'));

                        // Geç kalma kontrolü
                        $limit_saat = getDeptMesai($personel->departman ?? '', $deptMesaileri);
                        if ($saat > $limit_saat) {
                            $gec_kalma_sayisi++;
                        }
                    } else {
                        if (!$gunler[$tarih]['bitir'] || $saat > $gunler[$tarih]['bitir']) {
                            $gunler[$tarih]['bitir'] = $saat;
                        }
                        $bitis_saatleri[] = strtotime('1970-01-01 ' . ($saat_sn ?? '00:00:00'));
                    }
                }

                // Toplam çalışma süresini hesapla
                foreach ($gunler as $gun) {
                    if ($gun['basla'] && $gun['bitir']) {
                        $start = strtotime($gun['basla'] ?? '');
                        $end = strtotime($gun['bitir'] ?? '');
                        if ($end > $start) {
                            $toplam_dakika += ($end - $start) / 60;
                        }
                    }
                }

                // Ortalama saatleri hesapla
                $ort_baslama = count($baslama_saatleri) > 0
                    ? date('H:i', array_sum($baslama_saatleri) / count($baslama_saatleri))
                    : '-';
                $ort_bitis = count($bitis_saatleri) > 0
                    ? date('H:i', array_sum($bitis_saatleri) / count($bitis_saatleri))
                    : '-';

                $data[] = [
                    'personel_id' => $personel->id,
                    'adi_soyadi' => $personel->adi_soyadi,
                    'toplam_gun' => count($gunler),
                    'toplam_saat' => round($toplam_dakika / 60, 1),
                    'ort_baslama' => $ort_baslama,
                    'ort_bitis' => $ort_bitis,
                    'gec_kalma' => $gec_kalma_sayisi
                ];
            }

            // Toplam saate göre sırala (azalan)
            usort($data, function ($a, $b) {
                if ($a['toplam_saat'] == $b['toplam_saat'])
                    return 0;
                return ($b['toplam_saat'] > $a['toplam_saat']) ? 1 : -1;
            });

            response(true, $data);
            break;

        // Geç kalanları getir
        case 'getGecKalanlar':
            $limit_saat_param = $_POST['limit_saat'] ?? null;
            $tarih_req = $_POST['tarih'] ?? date('Y-m-d');
            $firma_id = $_SESSION['firma_id'] ?? null;
            $departman = $_POST['departman'] ?? null;
            
            if ($is_restricted) {
                $departman = $restricted_dept;
            }

            $personeller = $HareketModel->getTumPersonelDurumu($firma_id, $tarih_req, $departman);

            // Gecikme açıklamalarını getir
            $stmt_aciklama = $db->prepare("SELECT a.*, u1.adi_soyadi as ekleyen_ad, u2.adi_soyadi as guncelleyen_ad 
                                         FROM personel_takip_aciklamalar a 
                                         LEFT JOIN users u1 ON a.ekleyen_kullanici_id = u1.id 
                                         LEFT JOIN users u2 ON a.guncelleyen_kullanici_id = u2.id 
                                         WHERE a.tarih = :tarih");
            $stmt_aciklama->execute([':tarih' => $tarih_req]);
            $aciklamalar = [];
            while ($row = $stmt_aciklama->fetch(PDO::FETCH_ASSOC)) {
                $aciklamalar[$row['personel_id']] = $row;
            }

            $gec_kalanlar = [];
            $gun = $tarih_req;

            try {
                // Limit zamanını güvenli oluştur
                $limit_time = new DateTime($gun . ' ' . $limit_saat);
            } catch (Exception $e) {
                // Hatalı format gelirse varsayılanı kullan
                $limit_time = new DateTime($gun . ' 08:30');
                $limit_saat = '08:30';
            }

            $izinliler = [];
            $stmt_izin = $db->prepare("SELECT pi.personel_id FROM personel_izinleri pi LEFT JOIN tanimlamalar t ON t.id = pi.izin_tipi_id WHERE pi.baslangic_tarihi <= :gun AND pi.bitis_tarihi >= :gun AND pi.onay_durumu = 'Onaylandı' AND pi.silinme_tarihi IS NULL AND (t.kisa_kod IS NULL OR (t.kisa_kod NOT IN ('X', 'x') AND (t.normal_mesai_sayilir IS NULL OR t.normal_mesai_sayilir = 0)))");
            $stmt_izin->execute([':gun' => $gun]);
            while ($row = $stmt_izin->fetch(PDO::FETCH_ASSOC)) {
                $izinliler[] = $row['personel_id'];
            }

            foreach ($personeller as $p) {
                if (in_array($p->personel_id, $izinliler)) {
                    continue;
                }

                $limit_saat = $limit_saat_param ?: getDeptMesai($p->departman, $deptMesaileri);
                try {
                    // Limit zamanını güvenli oluştur
                    $limit_time = new DateTime($gun . ' ' . $limit_saat);
                } catch (Exception $e) {
                    // Hatalı format gelirse varsayılanı kullan
                    $limit_time = new DateTime($gun . ' 08:30');
                    $limit_saat = '08:30';
                }

                $gec_kaldi = false;
                $baslama_saati = '-';
                $gecikme_dk = 0;
                $gecikme_text = '';
                $durum_text = '';

                // Geçerli bir başlama zamanı var mı?
                $has_valid_start = !empty($p->son_baslama) && $p->son_baslama !== '0000-00-00 00:00:00';

                if ($has_valid_start) {
                    try {
                        $baslama_dt = new DateTime($p->son_baslama);
                        $baslama_saat_str = $baslama_dt->format('H:i');
                        $baslama_saati = $baslama_saat_str;

                        // Sadece bugün başlayanları kontrol et
                        if ($baslama_dt->format('Y-m-d') === $gun) {
                            if ($baslama_saat_str > $limit_saat) {
                                $gec_kaldi = true;

                                // Gecikme süresini hesapla
                                $fark = $baslama_dt->getTimestamp() - $limit_time->getTimestamp();
                                $gecikme_dk = max(0, floor($fark / 60));

                                if ($gecikme_dk >= 60) {
                                    $gecikme_text = floor($gecikme_dk / 60) . ' sa ' . ($gecikme_dk % 60) . ' dk';
                                } else {
                                    $gecikme_text = $gecikme_dk . ' dk';
                                }

                                $durum_text = '<span class="badge bg-warning">Geç Başladı</span>';
                            }
                        }
                    } catch (Exception $e) {
                        // Hatalı tarih formatı, yok say
                    }
                } else {
                    // Hiç başlamamış veya geçersiz veri
                    $now = new DateTime();
                    if ($now > $limit_time) {
                        $gec_kaldi = true;
                        $baslama_saati = 'Başlamadı';

                        $fark = $now->getTimestamp() - $limit_time->getTimestamp();
                        $gecikme_dk = max(0, floor($fark / 60));

                        if ($gecikme_dk >= 60) {
                            $gecikme_text = floor($gecikme_dk / 60) . ' sa ' . (round($gecikme_dk) % 60) . ' dk';
                        } else {
                            $gecikme_text = $gecikme_dk . ' dk';
                        }

                        $durum_text = '<span class="badge bg-danger">Başlamadı</span>';
                    }
                }

                if ($gec_kaldi) {
                    $aciklama_bilgi = $aciklamalar[$p->personel_id] ?? null;
                    $gec_kalanlar[] = [
                        'personel_id' => $p->personel_id,
                        'adi_soyadi' => $p->adi_soyadi,
                        'departman' => $p->departman,
                        'baslama_saati' => $baslama_saati,
                        'gecikme' => $gecikme_text,
                        'gecikme_dk' => $gecikme_dk,
                        'durum' => $durum_text,
                        'aciklama' => $aciklama_bilgi ? $aciklama_bilgi['aciklama'] : '',
                        'limit_saat' => $limit_saat,
                        'ekleyen_ad' => $aciklama_bilgi ? $aciklama_bilgi['ekleyen_ad'] : '',
                        'guncelleyen_ad' => $aciklama_bilgi ? $aciklama_bilgi['guncelleyen_ad'] : '',
                        'guncellenme_tarihi' => $aciklama_bilgi ? date('d.m.Y H:i', strtotime($aciklama_bilgi['guncellenme_tarihi'])) : ''
                    ];
                }
            }

            // Gecikme süresine göre sayısal sırala (azalan)
            usort($gec_kalanlar, function ($a, $b) {
                return $b['gecikme_dk'] <=> $a['gecikme_dk'];
            });

            response(true, $gec_kalanlar);
            break;

        case 'saveGecikmeAciklama':
            $personel_id = $_POST['personel_id'] ?? null;
            $tarih = $_POST['tarih'] ?? null;
            $aciklama = $_POST['aciklama'] ?? '';
            $user_id = $_SESSION['user_id'] ?? $_SESSION['id'] ?? null;

            if (!$personel_id || !$tarih) {
                response(false, null, 'Parametreler eksik');
            }

            // Mevcut kayıt var mı kontrol et
            $stmt = $db->prepare("SELECT id FROM personel_takip_aciklamalar WHERE personel_id = :pid AND tarih = :tarih");
            $stmt->execute([':pid' => $personel_id, ':tarih' => $tarih]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                $sql = "UPDATE personel_takip_aciklamalar SET aciklama = :aciklama, guncelleyen_kullanici_id = :uid, guncellenme_tarihi = NOW() WHERE id = :id";
                $stmt = $db->prepare($sql);
                $res = $stmt->execute([':aciklama' => $aciklama, ':uid' => $user_id, ':id' => $existing['id']]);
            } else {
                $sql = "INSERT INTO personel_takip_aciklamalar (personel_id, tarih, aciklama, ekleyen_kullanici_id, guncelleyen_kullanici_id) VALUES (:pid, :tarih, :aciklama, :uid, :uid)";
                $stmt = $db->prepare($sql);
                $res = $stmt->execute([':pid' => $personel_id, ':tarih' => $tarih, ':aciklama' => $aciklama, ':uid' => $user_id]);
            }

            if ($res) {
                response(true, null, 'Açıklama başarıyla kaydedildi');
            } else {
                response(false, null, 'Kayıt sırasında hata oluştu');
            }
            break;

        case 'getGecikmeGecmisi':
            $personel_id = $_POST['personel_id'] ?? null;
            if (!$personel_id) {
                response(false, null, 'Parametre eksik');
            }

            $sql = "SELECT a.*, u1.adi_soyadi as ekleyen_ad 
                    FROM personel_takip_aciklamalar a 
                    LEFT JOIN users u1 ON a.guncelleyen_kullanici_id = u1.id 
                    WHERE a.personel_id = :pid 
                    ORDER BY a.tarih DESC LIMIT 10";
            $stmt = $db->prepare($sql);
            $stmt->execute([':pid' => $personel_id]);
            $history = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach($history as &$h) {
                $h['tarih_format'] = date('d.m.Y', strtotime($h['tarih']));
                $h['guncellenme_format'] = date('d.m.Y H:i', strtotime($h['guncellenme_tarihi']));
            }

            response(true, $history);
            break;

        case 'getHomeStatsDetail':
            $type = $_POST['type'] ?? 'saha';
            $firma_id = $_SESSION['firma_id'] ?? null;
            $bugun = date('Y-m-d');
            $data = [];

            if ($type === 'izinli') {
                $sql = "SELECT p.id, p.adi_soyadi, p.resim_yolu as foto, p.departman, p.gorev, p.cep_telefonu,
                               pi.baslangic_tarihi, pi.bitis_tarihi
                        FROM personel_izinleri pi
                        JOIN personel p ON pi.personel_id = p.id
                        WHERE pi.baslangic_tarihi <= :bugun AND pi.bitis_tarihi >= :bugun 
                        AND pi.onay_durumu = 'Onaylandı' AND p.firma_id = :firma_id AND pi.silinme_tarihi IS NULL";
                
                $homeParams = [':bugun' => $bugun, ':firma_id' => $firma_id];
                $homeParams = [':bugun' => $bugun, ':firma_id' => $firma_id];
                
                $sql .= " ORDER BY p.adi_soyadi ASC";
                $stmt = $db->prepare($sql);
                $stmt->execute($homeParams);
                $data = $stmt->fetchAll(PDO::FETCH_OBJ);
            } elseif ($type === 'gec_kalan') {
                // getGecKalanlar logic
                $personeller = $HareketModel->getTumPersonelDurumu($firma_id, $bugun, null);
                $now = new DateTime();

                $izinliler = [];
                $stmt_izin = $db->prepare("SELECT pi.personel_id FROM personel_izinleri pi LEFT JOIN tanimlamalar t ON t.id = pi.izin_tipi_id WHERE pi.baslangic_tarihi <= :gun AND pi.bitis_tarihi >= :gun AND pi.onay_durumu = 'Onaylandı' AND pi.silinme_tarihi IS NULL AND (t.kisa_kod IS NULL OR (t.kisa_kod NOT IN ('X', 'x') AND (t.normal_mesai_sayilir IS NULL OR t.normal_mesai_sayilir = 0)))");
                $stmt_izin->execute([':gun' => $bugun]);
                while ($row = $stmt_izin->fetch(PDO::FETCH_ASSOC)) {
                    $izinliler[] = $row['personel_id'];
                }

                foreach ($personeller as $p) {
                    if (in_array($p->personel_id, $izinliler)) {
                        continue;
                    }

                    $limit_saat = getDeptMesai($p->departman, $deptMesaileri);
                    try {
                        $limit_time = new DateTime($bugun . ' ' . $limit_saat);
                    } catch (Exception $e) {
                        $limit_time = new DateTime($bugun . ' 08:30');
                    }

                    $gec_kaldi = false;
                    $has_valid_start = !empty($p->son_baslama) && $p->son_baslama !== '0000-00-00 00:00:00';
                    if ($has_valid_start) {
                        try {
                            $baslama_dt = new DateTime($p->son_baslama);
                            if ($baslama_dt->format('Y-m-d') === $bugun && $baslama_dt->format('H:i') > $limit_saat) {
                                $gec_kaldi = true;
                            }
                        } catch (Exception $e) {}
                    } else {
                        if ($now > $limit_time) $gec_kaldi = true;
                    }

                    if ($gec_kaldi) {
                        $p->gorev = $p->departman;
                        $data[] = $p;
                    }
                }
            } else {
                // 'saha' - Aktif ama izinli değil
                $sql = "SELECT p.id, p.adi_soyadi, p.resim_yolu as foto, p.departman, p.gorev, p.cep_telefonu
                        FROM personel p
                        WHERE p.aktif_mi = 1 AND p.silinme_tarihi IS NULL AND p.firma_id = :firma_id";
                
                $homeParams2 = [':bugun' => $bugun, ':firma_id' => $firma_id];
                $homeParams2 = [':bugun' => $bugun, ':firma_id' => $firma_id];
                
                $sql .= " AND p.id NOT IN (
                            SELECT pi.personel_id FROM personel_izinleri pi
                            LEFT JOIN tanimlamalar t ON t.id = pi.izin_tipi_id
                            WHERE pi.baslangic_tarihi <= :bugun AND pi.bitis_tarihi >= :bugun 
                            AND pi.onay_durumu = 'Onaylandı' AND pi.silinme_tarihi IS NULL
                            AND (t.kisa_kod IS NULL OR (t.kisa_kod NOT IN ('X', 'x') AND (t.normal_mesai_sayilir IS NULL OR t.normal_mesai_sayilir = 0)))
                        )
                        ORDER BY p.adi_soyadi ASC";
                $stmt = $db->prepare($sql);
                $stmt->execute($homeParams2);
                $data = $stmt->fetchAll(PDO::FETCH_OBJ);
            }

            foreach($data as &$item) {
                if (isset($item->personel_id) && !isset($item->id)) $item->id = $item->personel_id;
                $item->id_enc = Security::encrypt($item->id);
            }

            response(true, $data);
            break;

        case 'getHomeAracStatsDetail':
            $type = $_POST['type'] ?? 'saha';
            $AracModel = new AracModel();
            $data = [];

            if ($type === 'servis') {
                $data = $AracModel->getServistekiAraclar();
                foreach($data as &$v) $v->durum_text = 'Serviste';
            } elseif ($type === 'bosta') {
                $data = $AracModel->getBostaAraclar();
                foreach($data as &$v) $v->durum_text = 'Boşta (Zimmetsiz)';
            } else {
                // saha - Zimmetli olup serviste olmayanlar
                $all_zimmetli = $AracModel->getZimmetliAraclar();
                foreach ($all_zimmetli as $v) {
                    if (!$v->serviste_mi) {
                        $v->durum_text = 'Saha Görevinde';
                        $data[] = $v;
                    }
                }
            }

            foreach($data as &$item) {
                // Marka model birleştirme
                $item->adi_soyadi = $item->plaka; // Başlık olarak plaka
                $item->detay = ($item->marka ? $item->marka . ' ' : '') . ($item->model ?? '');
                $item->sub_detay = $item->zimmetli_personel_adi ?? $item->durum_text;
                $item->id_enc = Security::encrypt($item->id);
            }

            response(true, $data);
            break;

        case 'getDashboardAnaliz':
            $firma_id = $_SESSION['firma_id'] ?? null;
            $baslangic_raw = $_POST['baslangic'] ?? $_GET['baslangic'] ?? '';
            $bitis_raw = $_POST['bitis'] ?? $_GET['bitis'] ?? '';
            $baslangic = !empty($baslangic_raw) ? Date::dttoeng($baslangic_raw) : date('Y-m-d', strtotime('-7 days'));
            $bitis = !empty($bitis_raw) ? Date::dttoeng($bitis_raw) : date('Y-m-d');
            if (empty($baslangic)) $baslangic = date('Y-m-d', strtotime('-7 days'));
            if (empty($bitis)) $bitis = date('Y-m-d');

            $departman = !empty($_POST['departman']) ? $_POST['departman'] : (!empty($_GET['departman']) ? $_GET['departman'] : null);
            
            if ($is_restricted) {
                $departman = $restricted_dept;
            }

            $personel_id_param = $_POST['personel_id'] ?? $_GET['personel_id'] ?? null;
            $selected_personel_id = null;
            if (!empty($personel_id_param) && $personel_id_param !== 'all') {
                $selected_personel_id = is_numeric($personel_id_param) ? (int)$personel_id_param : (int)Security::decrypt($personel_id_param);
            }

            // 1. Personel Listesini Çek
            $sqlPersonel = "SELECT id, adi_soyadi, departman, gorev, cep_telefonu, resim_yolu, personel_resim_yolu 
                            FROM personel 
                            WHERE silinme_tarihi IS NULL 
                              AND aktif_mi = 1 
                              AND (saha_takibi = 1 OR disardan_sigortali = 0 OR FIND_IN_SET('takip', gorunum_modulleri))";
            $paramsPersonel = [];
            if ($firma_id) {
                $sqlPersonel .= " AND firma_id = :firma_id";
                $paramsPersonel[':firma_id'] = $firma_id;
            }
            if ($departman) {
                $sqlPersonel .= " AND departman = :departman";
                $paramsPersonel[':departman'] = $departman;
            }
            if ($selected_personel_id) {
                $sqlPersonel .= " AND id = :pid";
                $paramsPersonel[':pid'] = $selected_personel_id;
            }
            $sqlPersonel .= " ORDER BY adi_soyadi ASC";

            $stmtP = $db->prepare($sqlPersonel);
            $stmtP->execute($paramsPersonel);
            $personelList = $stmtP->fetchAll(PDO::FETCH_ASSOC);

            $rootPath = dirname(dirname(__DIR__));
            $personelMap = [];
            $personelIds = [];
            foreach ($personelList as $p) {
                $pId = (int)$p['id'];
                $personelIds[] = $pId;
                $rawFoto = !empty($p['resim_yolu']) ? $p['resim_yolu'] : '';
                $fotoUrl = 'assets/images/users/user-dummy-img.jpg';
                if (!empty($rawFoto) && file_exists($rootPath . '/' . $rawFoto)) {
                    $fotoUrl = $rawFoto;
                }
                $personelMap[$pId] = [
                    'id' => $pId,
                    'id_enc' => Security::encrypt($pId),
                    'adi_soyadi' => $p['adi_soyadi'],
                    'departman' => $p['departman'] ?: 'Genel',
                    'gorev' => $p['gorev'] ?: '-',
                    'cep_telefonu' => $p['cep_telefonu'] ?: '-',
                    'foto' => $fotoUrl,
                    'calistigi_gunler' => [],
                    'toplam_dakika' => 0,
                    'zamaninda_sayisi' => 0,
                    'gec_sayisi' => 0,
                    'toplam_gecikme_dk' => 0,
                    'baslama_saatleri' => [],
                    'bitis_saatleri' => []
                ];
            }

            // 2. Hareket Kayıtlarını Çek
            $sqlHareket = "SELECT ph.personel_id, ph.islem_tipi, ph.zaman, ph.konum_enlem, ph.konum_boylam, ph.konum_hassasiyeti, ph.cihaz_bilgisi
                           FROM personel_hareketleri ph
                           WHERE ph.silinme_tarihi IS NULL
                             AND ph.zaman >= :baslangic_dt AND ph.zaman <= :bitis_dt";
            $paramsHareket = [
                ':baslangic_dt' => $baslangic . ' 00:00:00',
                ':bitis_dt' => $bitis . ' 23:59:59'
            ];
            if ($firma_id) {
                $sqlHareket .= " AND ph.firma_id = :firma_id";
                $paramsHareket[':firma_id'] = $firma_id;
            }
            $sqlHareket .= " ORDER BY ph.personel_id ASC, ph.zaman ASC";

            $stmtH = $db->prepare($sqlHareket);
            $stmtH->execute($paramsHareket);
            $hareketler = $stmtH->fetchAll(PDO::FETCH_ASSOC);

            // 3. İzinleri Çek
            $sqlIzin = "SELECT pi.personel_id, pi.baslangic_tarihi, pi.bitis_tarihi 
                        FROM personel_izinleri pi 
                        LEFT JOIN tanimlamalar t ON t.id = pi.izin_tipi_id 
                        WHERE pi.silinme_tarihi IS NULL 
                          AND pi.onay_durumu = 'Onaylandı' 
                          AND pi.baslangic_tarihi <= :bitis_date 
                          AND pi.bitis_tarihi >= :baslangic_date
                          AND (t.kisa_kod IS NULL OR (t.kisa_kod NOT IN ('X', 'x') AND (t.normal_mesai_sayilir IS NULL OR t.normal_mesai_sayilir = 0)))";
            $stmtIzin = $db->prepare($sqlIzin);
            $stmtIzin->execute([
                ':baslangic_date' => $baslangic,
                ':bitis_date' => $bitis
            ]);
            $izinList = $stmtIzin->fetchAll(PDO::FETCH_ASSOC);
            $izinGunleri = []; // [personel_id => [Y-m-d => true]]
            foreach ($izinList as $iz) {
                $pId = (int)$iz['personel_id'];
                $cur = strtotime($iz['baslangic_tarihi']);
                $end = strtotime($iz['bitis_tarihi']);
                while ($cur <= $end) {
                    $dStr = date('Y-m-d', $cur);
                    if ($dStr >= $baslangic && $dStr <= $bitis) {
                        $izinGunleri[$pId][$dStr] = true;
                    }
                    $cur = strtotime('+1 day', $cur);
                }
            }

            // 4. Günlük Hareketleri Grupla: [personel_id => [Y-m-d => [ 'hareketler' => [...], 'basla' => ..., 'bitir' => ... ]]]
            $personelGunlukData = [];
            foreach ($hareketler as $h) {
                $pId = (int)$h['personel_id'];
                if (!isset($personelMap[$pId])) continue; // Filtre dışı personeller

                $gun = date('Y-m-d', strtotime($h['zaman']));
                if (!isset($personelGunlukData[$pId][$gun])) {
                    $personelGunlukData[$pId][$gun] = [
                        'hareketler' => [],
                        'ilk_basla' => null,
                        'son_bitir' => null,
                        'ilk_konum' => null,
                        'son_konum' => null
                    ];
                }
                $personelGunlukData[$pId][$gun]['hareketler'][] = $h;
                if ($h['islem_tipi'] === 'BASLA' && !$personelGunlukData[$pId][$gun]['ilk_basla']) {
                    $personelGunlukData[$pId][$gun]['ilk_basla'] = $h['zaman'];
                    $personelGunlukData[$pId][$gun]['ilk_konum'] = ['lat' => $h['konum_enlem'], 'lng' => $h['konum_boylam']];
                }
                if ($h['islem_tipi'] === 'BITIR') {
                    $personelGunlukData[$pId][$gun]['son_bitir'] = $h['zaman'];
                    $personelGunlukData[$pId][$gun]['son_konum'] = ['lat' => $h['konum_enlem'], 'lng' => $h['konum_boylam']];
                }
            }

            // 5. Tarih Listesi Oluştur (Seri)
            $trAylar = ['01'=>'Oca', '02'=>'Şub', '03'=>'Mar', '04'=>'Nis', '05'=>'May', '06'=>'Haz', '07'=>'Tem', '08'=>'Ağu', '09'=>'Eyl', '10'=>'Eki', '11'=>'Kas', '12'=>'Ara'];
            $trGunler = ['1'=>'Pzt', '2'=>'Sal', '3'=>'Çar', '4'=>'Per', '5'=>'Cum', '6'=>'Cmt', '7'=>'Paz'];

            $gunler = [];
            $curDate = strtotime($baslangic);
            $endDate = strtotime($bitis);
            while ($curDate <= $endDate) {
                $dStr = date('Y-m-d', $curDate);
                $dAy = date('m', $curDate);
                $dGun = date('d', $curDate);
                $dN = date('N', $curDate);
                $gunler[$dStr] = [
                    'tarih' => $dStr,
                    'label' => $dGun . ' ' . ($trAylar[$dAy] ?? '') . ' ' . ($trGunler[$dN] ?? ''),
                    'toplam_dakika' => 0,
                    'calisan_kisi_sayisi' => 0,
                    'zamaninda_sayisi' => 0,
                    'gec_sayisi' => 0
                ];
                $curDate = strtotime('+1 day', $curDate);
            }

            // Saat Dağılım Kovaları
            $saatKovalari = [
                '07:30 Öncesi' => 0,
                '07:30 - 08:00' => 0,
                '08:00 - 08:30' => 0,
                '08:30 - 09:00' => 0,
                '09:00 Sonrası' => 0
            ];

            // Bireysel Analiz için günlük liste
            $bireyselGunlukKayitlar = [];

            // 6. Hesaplamaları Gerçekleştir
            $toplamGenelDakika = 0;
            $toplamGecikmeDakika = 0;
            $toplamZamanindaBaslama = 0;
            $toplamGecBaslama = 0;
            $toplamIzinliGun = 0;
            $aktifPersonelSet = [];

            foreach ($personelMap as $pId => &$pInfo) {
                $deptMesai = getDeptMesai($pInfo['departman'], $deptMesaileri);
                
                foreach ($gunler as $dStr => $gInfo) {
                    $isIzinli = isset($izinGunleri[$pId][$dStr]);
                    if ($isIzinli) {
                        $toplamIzinliGun++;
                    }

                    if (isset($personelGunlukData[$pId][$dStr])) {
                        $gData = $personelGunlukData[$pId][$dStr];
                        $hareketList = $gData['hareketler'];

                        // Günlük çalışma süresini hesapla (BASLA - BITIR çiftleri veya ilk-son)
                        $gunlukDk = 0;
                        $lastBasla = null;

                        foreach ($hareketList as $hk) {
                            if ($hk['islem_tipi'] === 'BASLA') {
                                $lastBasla = strtotime($hk['zaman']);
                            } elseif ($hk['islem_tipi'] === 'BITIR' && $lastBasla !== null) {
                                $bitisTs = strtotime($hk['zaman']);
                                if ($bitisTs > $lastBasla) {
                                    $gunlukDk += ($bitisTs - $lastBasla) / 60;
                                }
                                $lastBasla = null;
                            }
                        }

                        // Eğer gün bugün ise ve hala mesaide ise (son BASLA açık kalmışsa)
                        if ($lastBasla !== null && $dStr === date('Y-m-d')) {
                            $nowTs = time();
                            if ($nowTs > $lastBasla) {
                                $farkDk = ($nowTs - $lastBasla) / 60;
                                if ($farkDk > 0 && $farkDk < 840) { // Max 14 saat sınırı
                                    $gunlukDk += $farkDk;
                                }
                            }
                        }

                        // Eğer çiftler bulunamadı ama ilk_basla ve son_bitir varsa
                        if ($gunlukDk <= 0 && $gData['ilk_basla'] && $gData['son_bitir']) {
                            $fark = strtotime($gData['son_bitir']) - strtotime($gData['ilk_basla']);
                            if ($fark > 0) {
                                $gunlukDk = $fark / 60;
                            }
                        }

                        // Minimum 1 dakika varsa çalıştığı gün say
                        if ($gData['ilk_basla']) {
                            $aktifPersonelSet[$pId] = true;
                            $pInfo['calistigi_gunler'][] = $dStr;
                            $pInfo['toplam_dakika'] += $gunlukDk;
                            $toplamGenelDakika += $gunlukDk;

                            $gunler[$dStr]['toplam_dakika'] += $gunlukDk;
                            $gunler[$dStr]['calisan_kisi_sayisi']++;

                            // Başlama saati ve gecikme kontrolü
                            $baslamaDt = new DateTime($gData['ilk_basla']);
                            $baslamaSaatStr = $baslamaDt->format('H:i');
                            $baslamaHms = $baslamaDt->format('H:i:s');
                            $pInfo['baslama_saatleri'][] = strtotime('1970-01-01 ' . $baslamaHms);

                            if ($gData['son_bitir']) {
                                $bitisHms = date('H:i:s', strtotime($gData['son_bitir']));
                                $pInfo['bitis_saatleri'][] = strtotime('1970-01-01 ' . $bitisHms);
                            }

                            // Saat Dilimi Kovası
                            if ($baslamaSaatStr < '07:30') {
                                $saatKovalari['07:30 Öncesi']++;
                            } elseif ($baslamaSaatStr <= '08:00') {
                                $saatKovalari['07:30 - 08:00']++;
                            } elseif ($baslamaSaatStr <= '08:30') {
                                $saatKovalari['08:00 - 08:30']++;
                            } elseif ($baslamaSaatStr <= '09:00') {
                                $saatKovalari['08:30 - 09:00']++;
                            } else {
                                $saatKovalari['09:00 Sonrası']++;
                            }

                            $gecikmeDk = 0;
                            $isLate = false;
                            if (!$isIzinli) {
                                if ($baslamaSaatStr > $deptMesai) {
                                    $isLate = true;
                                    $pInfo['gec_sayisi']++;
                                    $toplamGecBaslama++;
                                    $gunler[$dStr]['gec_sayisi']++;

                                    $limitTs = strtotime($dStr . ' ' . $deptMesai);
                                    $startTs = $baslamaDt->getTimestamp();
                                    $gecikmeDk = max(0, round(($startTs - $limitTs) / 60));
                                    $pInfo['toplam_gecikme_dk'] += $gecikmeDk;
                                    $toplamGecikmeDakika += $gecikmeDk;
                                } else {
                                    $pInfo['zamaninda_sayisi']++;
                                    $toplamZamanindaBaslama++;
                                    $gunler[$dStr]['zamaninda_sayisi']++;
                                }
                            }

                            // Bireysel Analiz Kaydı
                            if ($selected_personel_id && $pId === $selected_personel_id) {
                                $durumBadge = '<span class="badge bg-success-subtle text-success border border-success">Zamanında</span>';
                                $gecikmeText = '-';
                                if ($isLate) {
                                    $durumBadge = '<span class="badge bg-warning-subtle text-warning border border-warning">Geç Başladı</span>';
                                    $gecikmeText = $gecikmeDk >= 60 ? (floor($gecikmeDk/60) . ' sa ' . ($gecikmeDk%60) . ' dk') : ($gecikmeDk . ' dk');
                                }
                                $saatCalisma = round($gunlukDk / 60, 2);
                                $bireyselGunlukKayitlar[] = [
                                    'tarih' => date('d.m.Y', strtotime($dStr)),
                                    'gun_adi' => $trGunler[date('N', strtotime($dStr))] ?? '',
                                    'baslama' => $baslamaSaatStr,
                                    'bitis' => $gData['son_bitir'] ? date('H:i', strtotime($gData['son_bitir'])) : ($dStr === date('Y-m-d') ? '<span class="badge bg-info">Devam Ediyor</span>' : '-'),
                                    'calisma_saati' => $saatCalisma . ' sa',
                                    'durum' => $durumBadge,
                                    'gecikme' => $gecikmeText,
                                    'ilk_konum' => $gData['ilk_konum'],
                                    'son_konum' => $gData['son_konum']
                                ];
                            }
                        }
                    } elseif ($selected_personel_id && $pId === $selected_personel_id) {
                        // Seçili personel için çalışmadığı/izinli gün kaydı
                        $durumBadge = $isIzinli ? '<span class="badge bg-info-subtle text-info border border-info">İzinli</span>' : '<span class="badge bg-secondary-subtle text-secondary">Kayıt Yok</span>';
                        $bireyselGunlukKayitlar[] = [
                            'tarih' => date('d.m.Y', strtotime($dStr)),
                            'gun_adi' => $trGunler[date('N', strtotime($dStr))] ?? '',
                            'baslama' => '-',
                            'bitis' => '-',
                            'calisma_saati' => '0 sa',
                            'durum' => $durumBadge,
                            'gecikme' => '-',
                            'ilk_konum' => null,
                            'son_konum' => null
                        ];
                    }
                }
            }
            unset($pInfo);

            // 7. Personel Performans Listesi
            $personelPerformansList = [];
            $departmanStats = [];

            foreach ($personelMap as $pId => $p) {
                $calistigiGun = count($p['calistigi_gunler']);
                $toplamSaat = round($p['toplam_dakika'] / 60, 1);
                $ortSaat = $calistigiGun > 0 ? round($toplamSaat / $calistigiGun, 1) : 0;
                
                $toplamGiris = $p['zamaninda_sayisi'] + $p['gec_sayisi'];
                $dakiklikSkor = $toplamGiris > 0 ? round(($p['zamaninda_sayisi'] / $toplamGiris) * 100) : 100;

                // Ortalama Başlama ve Bitiş Saatleri
                $avgBaslama = '-';
                if (!empty($p['baslama_saatleri'])) {
                    $avgBaslamaTs = array_sum($p['baslama_saatleri']) / count($p['baslama_saatleri']);
                    $avgBaslama = date('H:i', (int)$avgBaslamaTs);
                }

                $avgBitis = '-';
                if (!empty($p['bitis_saatleri'])) {
                    $avgBitisTs = array_sum($p['bitis_saatleri']) / count($p['bitis_saatleri']);
                    $avgBitis = date('H:i', (int)$avgBitisTs);
                }

                $item = [
                    'id' => $p['id'],
                    'id_enc' => $p['id_enc'],
                    'adi_soyadi' => $p['adi_soyadi'],
                    'foto' => $p['foto'],
                    'departman' => $p['departman'],
                    'gorev' => $p['gorev'],
                    'cep_telefonu' => $p['cep_telefonu'],
                    'calistigi_gun' => $calistigiGun,
                    'toplam_saat' => $toplamSaat,
                    'ort_saat' => $ortSaat,
                    'zamaninda_sayisi' => $p['zamaninda_sayisi'],
                    'gec_sayisi' => $p['gec_sayisi'],
                    'toplam_gecikme_dk' => $p['toplam_gecikme_dk'],
                    'dakiklik_skor' => $dakiklikSkor,
                    'avg_baslama' => $avgBaslama,
                    'avg_bitis' => $avgBitis
                ];
                $personelPerformansList[] = $item;

                // Departman Gruplama
                $dept = $p['departman'];
                if (!isset($departmanStats[$dept])) {
                    $departmanStats[$dept] = [
                        'departman' => $dept,
                        'toplam_dakika' => 0,
                        'personel_sayisi' => 0,
                        'aktif_calisan_sayisi' => 0,
                        'zamaninda_sayisi' => 0,
                        'gec_sayisi' => 0
                    ];
                }
                $departmanStats[$dept]['personel_sayisi']++;
                $departmanStats[$dept]['toplam_dakika'] += $p['toplam_dakika'];
                $departmanStats[$dept]['zamaninda_sayisi'] += $p['zamaninda_sayisi'];
                $departmanStats[$dept]['gec_sayisi'] += $p['gec_sayisi'];
                if ($calistigiGun > 0) {
                    $departmanStats[$dept]['aktif_calisan_sayisi']++;
                }
            }

            // Departman Listesi Formatı
            $departmanListFormatted = [];
            foreach ($departmanStats as $dept => $dStat) {
                $toplamSaatDept = round($dStat['toplam_dakika'] / 60, 1);
                $ortSaatDept = $dStat['aktif_calisan_sayisi'] > 0 ? round($toplamSaatDept / $dStat['aktif_calisan_sayisi'], 1) : 0;
                $toplamGirisDept = $dStat['zamaninda_sayisi'] + $dStat['gec_sayisi'];
                $dakiklikDept = $toplamGirisDept > 0 ? round(($dStat['zamaninda_sayisi'] / $toplamGirisDept) * 100) : 100;

                $departmanListFormatted[] = [
                    'departman' => $dept,
                    'toplam_saat' => $toplamSaatDept,
                    'ort_saat' => $ortSaatDept,
                    'personel_sayisi' => $dStat['personel_sayisi'],
                    'aktif_calisan_sayisi' => $dStat['aktif_calisan_sayisi'],
                    'dakiklik_skor' => $dakiklikDept
                ];
            }

            // 8. Liderlik Tabloları (Top 5)
            // Top Çalışanlar (Toplam Saate Göre)
            $topCalisanlar = $personelPerformansList;
            usort($topCalisanlar, function($a, $b) {
                return $b['toplam_saat'] <=> $a['toplam_saat'];
            });
            $topCalisanlar = array_slice($topCalisanlar, 0, 5);

            // Top Gecikenler (Geç Başlama Sayısına ve Gecikme Dakikasına Göre)
            $topGecikenler = array_filter($personelPerformansList, function($x) {
                return $x['gec_sayisi'] > 0;
            });
            usort($topGecikenler, function($a, $b) {
                if ($b['gec_sayisi'] === $a['gec_sayisi']) {
                    return $b['toplam_gecikme_dk'] <=> $a['toplam_gecikme_dk'];
                }
                return $b['gec_sayisi'] <=> $a['gec_sayisi'];
            });
            $topGecikenler = array_slice(array_values($topGecikenler), 0, 5);

            // 9. Günlük Trend Serisi Formatı
            $trendCategories = [];
            $trendSeriesSaat = [];
            $trendSeriesKisi = [];
            $trendSeriesGec = [];
            foreach ($gunler as $g) {
                $trendCategories[] = $g['label'];
                $trendSeriesSaat[] = round($g['toplam_dakika'] / 60, 1);
                $trendSeriesKisi[] = $g['calisan_kisi_sayisi'];
                $trendSeriesGec[] = $g['gec_sayisi'];
            }

            // 10. Genel KPI Kartları
            $toplamSaatGenel = round($toplamGenelDakika / 60, 1);
            $toplamGunSayisi = max(1, count($gunler));
            $gunlukOrtalamaSaatGenel = round($toplamSaatGenel / $toplamGunSayisi, 1);
            $toplamGirisGenel = $toplamZamanindaBaslama + $toplamGecBaslama;
            $genelDakiklikOrani = $toplamGirisGenel > 0 ? round(($toplamZamanindaBaslama / $toplamGirisGenel) * 100) : 100;
            $toplamTakipPersonel = count($personelMap);
            $aktifCalisanSayisiGenel = count($aktifPersonelSet);
            $katilimOraniGenel = $toplamTakipPersonel > 0 ? round(($aktifCalisanSayisiGenel / $toplamTakipPersonel) * 100) : 0;

            $responsePayload = [
                'kpi' => [
                    'toplam_saat' => $toplamSaatGenel,
                    'gunluk_ort_saat' => $gunlukOrtalamaSaatGenel,
                    'zamaninda_oran' => $genelDakiklikOrani,
                    'gec_kalan_sayisi' => $toplamGecBaslama,
                    'toplam_gecikme_dk' => $toplamGecikmeDakika,
                    'toplam_takip_personel' => $toplamTakipPersonel,
                    'aktif_calisan_sayisi' => $aktifCalisanSayisiGenel,
                    'katilim_orani' => $katilimOraniGenel,
                    'toplam_izin_gun' => $toplamIzinliGun
                ],
                'trend' => [
                    'categories' => $trendCategories,
                    'saat_serisi' => $trendSeriesSaat,
                    'kisi_serisi' => $trendSeriesKisi,
                    'gec_serisi' => $trendSeriesGec
                ],
                'saat_dagilimi' => $saatKovalari,
                'durum_dagilimi' => [
                    'zamaninda' => $toplamZamanindaBaslama,
                    'gec' => $toplamGecBaslama,
                    'izinli' => $toplamIzinliGun
                ],
                'departman_analiz' => $departmanListFormatted,
                'top_calisanlar' => $topCalisanlar,
                'top_gecikenler' => $topGecikenler,
                'personel_performans' => $personelPerformansList,
                'is_single_personel' => (bool)$selected_personel_id,
                'bireysel_kayitlar' => $bireyselGunlukKayitlar
            ];

            response(true, $responsePayload);
            break;

        case 'getDepartmanMesaileri':
            // Yetki kontrolü
            if (!\App\Service\Gate::allows("personel_takip_deparmana_gore_ise_baslama_belirleme")) {
                response(false, null, 'Yetkiniz bulunmuyor');
            }

            $stmt = $db->prepare("SELECT DISTINCT departman FROM personel WHERE silinme_tarihi IS NULL AND departman IS NOT NULL AND departman != '' ORDER BY departman ASC");
            $stmt->execute();
            $departmanlar = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $result = [];
            foreach ($departmanlar as $dept) {
                $result[] = [
                    'departman' => $dept,
                    'mesai_saati' => $deptMesaileri[$dept] ?? '08:30'
                ];
            }

            response(true, $result);
            break;

        case 'saveDepartmanMesaileri':
            // Yetki kontrolü
            if (!\App\Service\Gate::allows("personel_takip_deparmana_gore_ise_baslama_belirleme")) {
                response(false, null, 'Yetkiniz bulunmuyor');
            }

            $settings = $_POST['settings'] ?? [];
            if (!is_array($settings)) {
                $settings = json_decode($settings, true);
            }

            if ($SettingsModel->upsertSetting('personel_takip_departman_mesaileri', json_encode($settings))) {
                response(true, null, 'Ayarlar başarıyla kaydedildi');
            } else {
                response(false, null, 'Kaydedilirken bir hata oluştu');
            }
            break;

        case 'getPersonelCalismaSaatleri':
            if (!\App\Service\Gate::allows("personel_takip_deparmana_gore_ise_baslama_belirleme")) {
                response(false, null, 'Yetkiniz bulunmuyor');
            }
            $pid = (int) Security::decrypt($_POST['id'] ?? $_GET['id'] ?? '');
            if ($pid <= 0) {
                response(false, null, 'Geçersiz personel.');
            }
            $cm = new PersonelCalismaSaatleriModel();
            $kayit = $cm->getByPersonel($pid);
            $alanlar = ['gorev_baslama', 'gorev_bitis', 'yemek_baslangic', 'yemek_bitis', 'mola1_baslangic', 'mola1_bitis', 'mola2_baslangic', 'mola2_bitis'];
            $out = ['diger_dusulecek_dk' => $kayit ? (int) $kayit->diger_dusulecek_dk : 0];
            foreach ($alanlar as $a) {
                $out[$a] = $kayit && $kayit->$a ? substr($kayit->$a, 0, 5) : '';
            }
            response(true, $out);
            break;

        case 'savePersonelCalismaSaatleri':
            if (!\App\Service\Gate::allows("personel_takip_deparmana_gore_ise_baslama_belirleme")) {
                response(false, null, 'Yetkiniz bulunmuyor');
            }
            $pid = (int) Security::decrypt($_POST['id'] ?? '');
            if ($pid <= 0) {
                response(false, null, 'Geçersiz personel.');
            }
            $hesap = (new PersonelCalismaSaatleriModel())->saveForPersonel($pid, $_POST);
            response(true, [
                'net' => PersonelCalismaSaatleriModel::dkMetin($hesap['net'])
            ], 'Çalışma saatleri kaydedildi. Net çalışma: ' . PersonelCalismaSaatleriModel::dkMetin($hesap['net']));
            break;

        case 'exportCalismaRaporu':
            $firma_id = $_SESSION['firma_id'] ?? null;
            $baslangic_raw = $_POST['baslangic'] ?? $_GET['baslangic'] ?? '';
            $bitis_raw = $_POST['bitis'] ?? $_GET['bitis'] ?? '';
            $baslangic = !empty($baslangic_raw) ? Date::dttoeng($baslangic_raw) : date('Y-m-d', strtotime('-7 days'));
            $bitis = !empty($bitis_raw) ? Date::dttoeng($bitis_raw) : date('Y-m-d');
            if (empty($baslangic)) $baslangic = date('Y-m-d', strtotime('-7 days'));
            if (empty($bitis)) $bitis = date('Y-m-d');

            $departman = !empty($_POST['departman']) ? $_POST['departman'] : (!empty($_GET['departman']) ? $_GET['departman'] : null);
            if ($is_restricted) {
                $departman = $restricted_dept;
            }

            // Personel Listesini Çek
            $sqlPersonel = "SELECT id, adi_soyadi, departman, gorev, cep_telefonu 
                            FROM personel 
                            WHERE silinme_tarihi IS NULL 
                              AND aktif_mi = 1 
                              AND (saha_takibi = 1 OR disardan_sigortali = 0 OR FIND_IN_SET('takip', gorunum_modulleri))";
            $paramsPersonel = [];
            if ($firma_id) {
                $sqlPersonel .= " AND firma_id = :firma_id";
                $paramsPersonel[':firma_id'] = $firma_id;
            }
            if ($departman) {
                $sqlPersonel .= " AND departman = :departman";
                $paramsPersonel[':departman'] = $departman;
            }
            $sqlPersonel .= " ORDER BY adi_soyadi ASC";

            $stmtP = $db->prepare($sqlPersonel);
            $stmtP->execute($paramsPersonel);
            $personelList = $stmtP->fetchAll(PDO::FETCH_ASSOC);

            $personelMap = [];
            foreach ($personelList as $p) {
                $pId = (int)$p['id'];
                $personelMap[$pId] = [
                    'id' => $pId,
                    'adi_soyadi' => $p['adi_soyadi'],
                    'departman' => $p['departman'] ?: 'Genel',
                    'gorev' => $p['gorev'] ?: '-',
                    'cep_telefonu' => $p['cep_telefonu'] ?: '-',
                    'calistigi_gunler' => [],
                    'toplam_dakika' => 0,
                    'zamaninda_sayisi' => 0,
                    'gec_sayisi' => 0,
                    'toplam_gecikme_dk' => 0,
                    'baslama_saatleri' => [],
                    'bitis_saatleri' => []
                ];
            }

            // Hareket Kayıtlarını Çek
            $sqlHareket = "SELECT ph.personel_id, ph.islem_tipi, ph.zaman
                           FROM personel_hareketleri ph
                           WHERE ph.silinme_tarihi IS NULL
                             AND ph.zaman >= :baslangic_dt AND ph.zaman <= :bitis_dt";
            $paramsHareket = [
                ':baslangic_dt' => $baslangic . ' 00:00:00',
                ':bitis_dt' => $bitis . ' 23:59:59'
            ];
            if ($firma_id) {
                $sqlHareket .= " AND ph.firma_id = :firma_id";
                $paramsHareket[':firma_id'] = $firma_id;
            }
            $sqlHareket .= " ORDER BY ph.personel_id ASC, ph.zaman ASC";

            $stmtH = $db->prepare($sqlHareket);
            $stmtH->execute($paramsHareket);
            $hareketler = $stmtH->fetchAll(PDO::FETCH_ASSOC);

            // İzinleri Çek
            $sqlIzin = "SELECT pi.personel_id, pi.baslangic_tarihi, pi.bitis_tarihi 
                        FROM personel_izinleri pi 
                        LEFT JOIN tanimlamalar t ON t.id = pi.izin_tipi_id 
                        WHERE pi.silinme_tarihi IS NULL 
                          AND pi.onay_durumu = 'Onaylandı' 
                          AND pi.baslangic_tarihi <= :bitis_date 
                          AND pi.bitis_tarihi >= :baslangic_date
                          AND (t.kisa_kod IS NULL OR (t.kisa_kod NOT IN ('X', 'x') AND (t.normal_mesai_sayilir IS NULL OR t.normal_mesai_sayilir = 0)))";
            $stmtIzin = $db->prepare($sqlIzin);
            $stmtIzin->execute([
                ':baslangic_date' => $baslangic,
                ':bitis_date' => $bitis
            ]);
            $izinList = $stmtIzin->fetchAll(PDO::FETCH_ASSOC);
            $izinGunleri = [];
            foreach ($izinList as $iz) {
                $pId = (int)$iz['personel_id'];
                $cur = strtotime($iz['baslangic_tarihi']);
                $end = strtotime($iz['bitis_tarihi']);
                while ($cur <= $end) {
                    $dStr = date('Y-m-d', $cur);
                    if ($dStr >= $baslangic && $dStr <= $bitis) {
                        $izinGunleri[$pId][$dStr] = true;
                    }
                    $cur = strtotime('+1 day', $cur);
                }
            }

            $personelGunlukData = [];
            foreach ($hareketler as $h) {
                $pId = (int)$h['personel_id'];
                if (!isset($personelMap[$pId])) continue;

                $gun = date('Y-m-d', strtotime($h['zaman']));
                if (!isset($personelGunlukData[$pId][$gun])) {
                    $personelGunlukData[$pId][$gun] = [
                        'hareketler' => [],
                        'ilk_basla' => null,
                        'son_bitir' => null
                    ];
                }
                $personelGunlukData[$pId][$gun]['hareketler'][] = $h;
                if ($h['islem_tipi'] === 'BASLA' && !$personelGunlukData[$pId][$gun]['ilk_basla']) {
                    $personelGunlukData[$pId][$gun]['ilk_basla'] = $h['zaman'];
                }
                if ($h['islem_tipi'] === 'BITIR') {
                    $personelGunlukData[$pId][$gun]['son_bitir'] = $h['zaman'];
                }
            }

            $gunler = [];
            $curDate = strtotime($baslangic);
            $endDate = strtotime($bitis);
            while ($curDate <= $endDate) {
                $gunler[] = date('Y-m-d', $curDate);
                $curDate = strtotime('+1 day', $curDate);
            }

            foreach ($personelMap as $pId => &$pInfo) {
                $deptMesai = getDeptMesai($pInfo['departman'], $deptMesaileri);
                
                foreach ($gunler as $dStr) {
                    $isIzinli = isset($izinGunleri[$pId][$dStr]);

                    if (isset($personelGunlukData[$pId][$dStr])) {
                        $gData = $personelGunlukData[$pId][$dStr];
                        $hareketList = $gData['hareketler'];

                        $gunlukDk = 0;
                        $lastBasla = null;

                        foreach ($hareketList as $hk) {
                            if ($hk['islem_tipi'] === 'BASLA') {
                                $lastBasla = strtotime($hk['zaman']);
                            } elseif ($hk['islem_tipi'] === 'BITIR' && $lastBasla !== null) {
                                $bitisTs = strtotime($hk['zaman']);
                                if ($bitisTs > $lastBasla) {
                                    $gunlukDk += ($bitisTs - $lastBasla) / 60;
                                }
                                $lastBasla = null;
                            }
                        }

                        if ($lastBasla !== null && $dStr === date('Y-m-d')) {
                            $nowTs = time();
                            if ($nowTs > $lastBasla) {
                                $farkDk = ($nowTs - $lastBasla) / 60;
                                if ($farkDk > 0 && $farkDk < 840) {
                                    $gunlukDk += $farkDk;
                                }
                            }
                        }

                        if ($gunlukDk <= 0 && $gData['ilk_basla'] && $gData['son_bitir']) {
                            $fark = strtotime($gData['son_bitir']) - strtotime($gData['ilk_basla']);
                            if ($fark > 0) {
                                $gunlukDk = $fark / 60;
                            }
                        }

                        if ($gData['ilk_basla']) {
                            $pInfo['calistigi_gunler'][] = $dStr;
                            $pInfo['toplam_dakika'] += $gunlukDk;

                            $baslamaDt = new DateTime($gData['ilk_basla']);
                            $baslamaSaatStr = $baslamaDt->format('H:i');
                            $baslamaHms = $baslamaDt->format('H:i:s');
                            $pInfo['baslama_saatleri'][] = strtotime('1970-01-01 ' . $baslamaHms);

                            if ($gData['son_bitir']) {
                                $bitisHms = date('H:i:s', strtotime($gData['son_bitir']));
                                $pInfo['bitis_saatleri'][] = strtotime('1970-01-01 ' . $bitisHms);
                            }

                            if (!$isIzinli) {
                                if ($baslamaSaatStr > $deptMesai) {
                                    $pInfo['gec_sayisi']++;
                                    $limitTs = strtotime($dStr . ' ' . $deptMesai);
                                    $startTs = $baslamaDt->getTimestamp();
                                    $gecikmeDk = max(0, round(($startTs - $limitTs) / 60));
                                    $pInfo['toplam_gecikme_dk'] += $gecikmeDk;
                                } else {
                                    $pInfo['zamaninda_sayisi']++;
                                }
                            }
                        }
                    }
                }
            }
            unset($pInfo);

            // Spreadsheet oluştur
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Çalışma Analizi');

            $sheet->mergeCells('A1:M1');
            $sheet->setCellValue('A1', 'PERSONEL ÇALIŞMA VE PERFORMANS RAPORU (' . date('d.m.Y', strtotime($baslangic)) . ' - ' . date('d.m.Y', strtotime($bitis)) . ')');
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $sheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

            $headers = [
                'Personel Adı Soyadı',
                'Departman',
                'Görev',
                'Cep Telefonu',
                'Çalışılan Gün',
                'Toplam Mesai (Saat)',
                'Ortalama Mesai (Saat)',
                'Zamanında Başlama',
                'Geç Başlama',
                'Toplam Gecikme (Dk)',
                'Dakiklik Skoru',
                'Ort. Giriş Saati',
                'Ort. Çıkış Saati'
            ];

            $col = 'A';
            foreach ($headers as $h) {
                $sheet->setCellValue($col . '3', $h);
                $col++;
            }

            $sheet->getStyle('A3:M3')->getFont()->setBold(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color(\PhpOffice\PhpSpreadsheet\Style\Color::COLOR_WHITE));
            $sheet->getStyle('A3:M3')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FF2A3042');
            $sheet->getStyle('A3:M3')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

            $rowIdx = 4;
            foreach ($personelMap as $p) {
                $calistigiGun = count($p['calistigi_gunler']);
                $toplamSaat = round($p['toplam_dakika'] / 60, 1);
                $ortSaat = $calistigiGun > 0 ? round($toplamSaat / $calistigiGun, 1) : 0;
                $toplamGiris = $p['zamaninda_sayisi'] + $p['gec_sayisi'];
                $dakiklikSkor = $toplamGiris > 0 ? round(($p['zamaninda_sayisi'] / $toplamGiris) * 100) : 100;

                $avgBaslama = '-';
                if (!empty($p['baslama_saatleri'])) {
                    $avgBaslama = date('H:i', (int)(array_sum($p['baslama_saatleri']) / count($p['baslama_saatleri'])));
                }

                $avgBitis = '-';
                if (!empty($p['bitis_saatleri'])) {
                    $avgBitis = date('H:i', (int)(array_sum($p['bitis_saatleri']) / count($p['bitis_saatleri'])));
                }

                $sheet->setCellValue('A' . $rowIdx, $p['adi_soyadi']);
                $sheet->setCellValue('B' . $rowIdx, $p['departman']);
                $sheet->setCellValue('C' . $rowIdx, $p['gorev']);
                $sheet->setCellValue('D' . $rowIdx, $p['cep_telefonu']);
                $sheet->setCellValue('E' . $rowIdx, $calistigiGun);
                $sheet->setCellValue('F' . $rowIdx, $toplamSaat);
                $sheet->setCellValue('G' . $rowIdx, $ortSaat);
                $sheet->setCellValue('H' . $rowIdx, $p['zamaninda_sayisi']);
                $sheet->setCellValue('I' . $rowIdx, $p['gec_sayisi']);
                $sheet->setCellValue('J' . $rowIdx, $p['toplam_gecikme_dk']);
                $sheet->setCellValue('K' . $rowIdx, '%' . $dakiklikSkor);
                $sheet->setCellValue('L' . $rowIdx, $avgBaslama);
                $sheet->setCellValue('M' . $rowIdx, $avgBitis);

                $rowIdx++;
            }

            foreach (range('A', 'M') as $colLetter) {
                $sheet->getColumnDimension($colLetter)->setAutoSize(true);
            }

            if (ob_get_length()) ob_clean();
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="Personel_Calisma_Raporu_' . date('Ymd_His') . '.xlsx"');
            header('Cache-Control: max-age=0');

            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');
            exit;

        default:
            response(false, null, 'Geçersiz işlem');
    }

} catch (Exception $e) {
    response(false, null, 'Bir hata oluştu: ' . $e->getMessage());
}
