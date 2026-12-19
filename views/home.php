<?php

require_once dirname(__DIR__, 1) . '/Autoloader.php';
require_once __DIR__ . '/home/render_widgets.php';

use App\Helper\Security;
use App\Model\PersonelModel;
use App\Model\PersonelIzinleriModel;
use App\Model\SystemLogModel;
use App\Service\Gate;
use App\Helper\Helper;
use App\Model\PermissionsModel;
use App\Model\NobetModel;
use App\Model\PersonelHareketleriModel;
use App\Model\GorevModel;
use App\Service\RequestPerformanceProfiler;

if (Gate::allows("ana_sayfa")) {

    $personelModel = new PersonelModel();
    $izinModel = new PersonelIzinleriModel();
    $systemLogModel = new SystemLogModel();
    $nobetModel = new NobetModel();
    $hareketModel = new PersonelHareketleriModel();
    $gorevModel = new GorevModel();

    $puantajModel = new \App\Model\PuantajModel();
    $endeksModel = new \App\Model\EndeksOkumaModel();
    $sayacService = new \App\Service\SayacDegisimService();
    $ihbarModel = new \App\Model\IhbarModel();

    $dailyWorkStats = $puantajModel->getDailyStats();
    $monthlyWorkStats = $puantajModel->getMonthlyStats();
    $dailyReadingTur = $endeksModel->getOkumaTurStats(date('Y-m-d'), date('Y-m-d'));
    $monthlyReadingTur = $endeksModel->getOkumaTurStats();
    $sayacDailyStats = $sayacService->getDailyStats();
    $sayacMonthlyStats = $sayacService->getMonthlyStats();
    $kacakDailyTotal = $puantajModel->getKacakDailyStats();
    $kacakMonthlyTotal = $puantajModel->getKacakMonthlyStats();
    $ihbarDailyTotal = $ihbarModel->getDailyStats();
    $ihbarMonthlyTotal = $ihbarModel->getMonthlyStats();

    $measureDb = static function (string $segment, callable $callback, int $dbCount = 1) {
        return RequestPerformanceProfiler::measure($segment, $callback, $dbCount);
    };

    $bugun = date('Y-m-d');
    
    // DB'den ayarları çek (Cookie'den önce kontrol et)
    $settingsModel = new \App\Model\SettingsModel();
    $userId = $_SESSION['user_id'] ?? 0;
    $firmaId = $_SESSION['firma_id'] ?? 0;

    $dbSettingsJson = $settingsModel->getSettingByUser('dashboard_settings', $userId, $firmaId);
    $dbOrderJson = $settingsModel->getSettingByUser('dashboard_order', $userId, $firmaId);
    $dbFreeLayout = $settingsModel->getSettingByUser('switch_free_layout', $userId, $firmaId);

    if ($dbSettingsJson) {
        $saved_settings = json_decode($dbSettingsJson, true) ?: [];
        $_COOKIE['dashboard_settings'] = $dbSettingsJson;
    } else {
        $saved_settings = isset($_COOKIE['dashboard_settings']) ? json_decode($_COOKIE['dashboard_settings'], true) : [];
    }

    if ($dbOrderJson) {
        $render_order = json_decode($dbOrderJson, true) ?: [];
        $_COOKIE['dashboard_order'] = $dbOrderJson; // Mevcut istekte de geçerli olsun
    } else {
        $render_order = isset($_COOKIE['dashboard_order']) ? json_decode($_COOKIE['dashboard_order'], true) : [];
    }

    $dashboard_is_free = false;
    $_COOKIE['switch_free_layout'] = 'false';

    // Operasyonel istatistikler ve son güncelleme bilgileri
    $last_update_endeks = $last_update_isler = $last_update_sayac = null;
    $last_user_endeks = $last_user_isler = $last_user_sayac = null;

    $firmaId = $_SESSION['firma_id'] ?? 0;
    $cache_key = "home_last_update_cache_" . $firmaId;

    if (isset($_SESSION[$cache_key]) && $_SESSION[$cache_key]['expires'] > time()) {
        $cached = $_SESSION[$cache_key];
        $last_update_endeks = $cached['last_update_endeks'];
        $last_update_isler = $cached['last_update_isler'];
        $last_update_sayac = $cached['last_update_sayac'];
        $last_user_endeks = $cached['last_user_endeks'];
        $last_user_isler = $cached['last_user_isler'];
        $last_user_sayac = $cached['last_user_sayac'];
    } else {
        try {
            $db = $personelModel->getDb();

            // Combined Last Log User Lookup
            $stmtLogs = $db->prepare("SELECT u.adi_soyadi, l.action_type, l.user_id FROM system_logs l LEFT JOIN users u ON l.user_id = u.id WHERE l.firma_id = ? AND l.created_at >= CURDATE() AND (l.action_type LIKE 'Online%' OR l.action_type LIKE 'Cron%') ORDER BY l.created_at DESC");
            $stmtLogs->execute([$firmaId]);
            $allLogs = $stmtLogs->fetchAll(PDO::FETCH_ASSOC);

            $findUser = function($types) use ($allLogs) {
                foreach($allLogs as $log) {
                    if (in_array($log['action_type'], $types) || stripos($log['action_type'], 'Cron') !== false) {
                        if ($log['user_id'] == 0 || stripos($log['action_type'], 'Cron') !== false) return 'Cron';
                        return $log['adi_soyadi'] ?: 'Sistem';
                    }
                }
                return null;
            };

            $last_user_isler = $findUser(['Online Kesme/Açma Sorgulama', 'Online Puantaj Sorgulama']);
            $last_user_endeks = $findUser(['Online Endeks Okuma Sorgulama', 'Online İcmal (Endeks Okuma) Sorgulama']);
            $last_user_sayac = $findUser(['Online Sayaç Değişim Sorgulama']);

            $updates = $measureDb('home.stmtUpdates', function() use ($db, $firmaId) {
                $stmtUpdates = $db->prepare("SELECT
                    (SELECT MAX(created_at) FROM endeks_okuma WHERE firma_id = :firma_id AND created_at >= CURDATE()) AS last_update_endeks,
                    (SELECT MAX(created_at) FROM yapilan_isler WHERE firma_id = :firma_id AND created_at >= CURDATE()) AS last_update_isler,
                    (SELECT MAX(created_at) FROM sayac_degisim WHERE firma_id = :firma_id AND created_at >= CURDATE()) AS last_update_sayac");
                $stmtUpdates->execute([':firma_id' => $firmaId]);
                return $stmtUpdates->fetch(PDO::FETCH_OBJ);
            }, 1);
            if ($updates) {
                $last_update_endeks = $updates->last_update_endeks;
                $last_update_isler = $updates->last_update_isler;
                $last_update_sayac = $updates->last_update_sayac;
            }

            $_SESSION[$cache_key] = [
                'expires' => time() + 1800,
                'last_update_endeks' => $last_update_endeks,
                'last_update_isler' => $last_update_isler,
                'last_update_sayac' => $last_update_sayac,
                'last_user_endeks' => $last_user_endeks,
                'last_user_isler' => $last_user_isler,
                'last_user_sayac' => $last_user_sayac,
            ];
        } catch (\Exception $e) { /* silent */ }
    }


    if (!function_exists('getWidthControl')) {
        function getWidthControl()
        {
            return '
            <div class="dropdown ms-1 d-inline-block">
                <button class="btn btn-link btn-sm p-0 text-muted" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Boyutları Ayarla">
                    <i class="bx bx-expand-alt"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0" style="min-width: 200px; z-index: 1060;">
                    <li><h6 class="dropdown-header fw-bold text-primary">Genişlik Ayarla</h6></li>
                    <li><a class="dropdown-item btn-resize-width" data-width="col-md-2" href="javascript:void(0);">col-2 (1/6)</a></li>
                    <li><a class="dropdown-item btn-resize-width" data-width="col-md-3" href="javascript:void(0);">col-3 (1/4)</a></li>
                    <li><a class="dropdown-item btn-resize-width" data-width="col-md-4" href="javascript:void(0);">col-4 (1/3)</a></li>
                    <li><a class="dropdown-item btn-resize-width" data-width="col-md-5" href="javascript:void(0);">col-5</a></li>
                    <li><a class="dropdown-item btn-resize-width" data-width="col-md-6" href="javascript:void(0);">col-6 (1/2)</a></li>
                    <li><a class="dropdown-item btn-resize-width" data-width="col-md-7" href="javascript:void(0);">col-7</a></li>
                    <li><a class="dropdown-item btn-resize-width" data-width="col-md-8" href="javascript:void(0);">col-8 (2/3)</a></li>
                    <li><a class="dropdown-item btn-resize-width" data-width="col-md-9" href="javascript:void(0);">col-9 (3/4)</a></li>
                    <li><a class="dropdown-item btn-resize-width" data-width="col-md-10" href="javascript:void(0);">col-10</a></li>
                    <li><a class="dropdown-item btn-resize-width" data-width="col-md-11" href="javascript:void(0);">col-11</a></li>
                    <li><a class="dropdown-item btn-resize-width" data-width="col-md-12" href="javascript:void(0);">col-12 (Tam)</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><h6 class="dropdown-header fw-bold text-success">Yükseklik Ayarla</h6></li>
                    <li><a class="dropdown-item btn-resize-height" data-height="300px" href="javascript:void(0);">Kısa (300px)</a></li>
                    <li><a class="dropdown-item btn-resize-height" data-height="400px" href="javascript:void(0);">Orta (400px)</a></li>
                    <li><a class="dropdown-item btn-resize-height" data-height="500px" href="javascript:void(0);">Uzun (500px)</a></li>
                    <li><a class="dropdown-item btn-resize-height" data-height="600px" href="javascript:void(0);">X-Uzun (600px)</a></li>
                    <li><a class="dropdown-item btn-resize-height" data-height="800px" href="javascript:void(0);">Maksimum (800px)</a></li>
                    <li><a class="dropdown-item btn-resize-height" data-height="auto" href="javascript:void(0);">Otomatik (Auto)</a></li>
                </ul>
            </div>';
        }
    }

    // Sistem Logları
    // $recent_logs = $systemLogModel->getRecentLogs(10);


    // $istatistik = $personelModel->personelSayilari('personel'); // Lazy load edilecek

    //Helper::dd($istatistik);

    // Personel Sayıları
// $personel_sayisi = count($personelModel->where('aktif_mi', 1));
// $pasif_personel_sayisi = count(
//     $personelModel->where('isten_cikis_tarihi', null, 'IS NOT')
// );
// $aktif_personel_sayisi = count(
//     $personelModel->where('isten_cikis_tarihi', null, 'IS')
// );
// $toplam_personel_sayisi = count($personelModel->all());

    // Bekleyen Talepler
    $avans_count = 0;
    $avanslar = [];
    $izin_count = 0;
    $izinler = [];
    $talep_count = 0;
    $talepler = [];
    $nobet_degisim_count = 0;
    $nobet_degisimler = [];
    $nobet_mazeret_count = 0;
    $nobet_mazeretler = [];
    $nobet_talep_count = 0;
    $nobet_talepleri = [];
    $personel_talep_sayisi = 0;
    $all_requests = [];
    $recent_requests = [];
    $personel_map = [];
    $active_leaves = [];

    // Chart değişkenleri (Placeholder values for now)
    $months = ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
    $totals = [10, 15, 20, 25, 30, 35, 40, 45, 50, 55, 60, 65];
    $toplam_gelir = 50000;
    $toplam_gider = 30000;
    $toplam_bakiye = 20000;

    // Araç Verilerini ve Duyuruları Çek (Cache'li)
    $cache_key_slider = "home_slider_notifications_cache_" . $firmaId;
    if (isset($_SESSION[$cache_key_slider]) && $_SESSION[$cache_key_slider]['expires'] > time()) {
        $slider_notifications = $_SESSION[$cache_key_slider]['slider_notifications'];
        $today = date('Y-m-d');
        $duyurular = array_values(array_filter(
            $_SESSION[$cache_key_slider]['duyurular'],
            static function (array $duyuru) use ($today): bool {
                return empty($duyuru['etkinlik_tarihi'])
                    || substr($duyuru['etkinlik_tarihi'], 0, 10) >= $today;
            }
        ));
    } else {
        // Araç Verilerini Çek (Dashboard Hatırlatıcı için)
        $aracModelHome = new \App\Model\AracModel();
        $expiredCounts = $aracModelHome->getAracEvrakStats();
        $aracNotifText = "";
        $hasExpired = false;

        if ($expiredCounts) {
            $parts = [];
            if ($expiredCounts->muayene_biten > 0) {
                $parts[] = '<a href="index.php?p=arac-takip/list&filter=muayene" class="text-white fw-bold" style="text-decoration:underline">' . $expiredCounts->muayene_biten . ' muayene</a>';
                $hasExpired = true;
            }
            if ($expiredCounts->sigorta_biten > 0) {
                $parts[] = '<a href="index.php?p=arac-takip/list&filter=sigorta" class="text-white fw-bold" style="text-decoration:underline">' . $expiredCounts->sigorta_biten . ' sigorta</a>';
                $hasExpired = true;
            }
            if ($expiredCounts->kasko_biten > 0) {
                $parts[] = '<a href="index.php?p=arac-takip/list&filter=kasko" class="text-white fw-bold" style="text-decoration:underline">' . $expiredCounts->kasko_biten . ' kasko</a>';
                $hasExpired = true;
            }

            if (!empty($parts)) {
                $aracNotifText = implode(', ', $parts) . ' süresi dolan araçlar bulunmaktadır.';
            }
        }

        if (!$aracNotifText) {
            $aracNotifText = "Tüm araçların evrakları (Muayene, Sigorta, Kasko) günceldir.";
        }

        // Slider Duyuruları
        $slider_notifications = [];

        // Sabit araç hatırlatması da bir slider elemanı olsun (Eğer gösterilecekse)
        if ($hasExpired || $aracNotifText !== "Tüm araçların evrakları (Muayene, Sigorta, Kasko) günceldir.") {
            $slider_notifications[] = [
                'id' => 0,
                'title' => $hasExpired ? 'Araç Evrak Hatırlatması' : 'Araçlar Güncel',
                'description' => $aracNotifText,
                'icon' => $hasExpired ? 'bx-error-circle' : 'bx-check-shield',
                'gradient' => $hasExpired ? 'linear-gradient(135deg, #7f1d1d 0%, #ef4444 100%)' : 'linear-gradient(135deg, #1e293b 0%, #2563eb 100%)',
                'link_action' => '',
                'link_class' => ''
            ];
        }

        try {
            $db = $personelModel->getDb();

            $duyuruSql = "SELECT id, baslik, icerik, resim, hedef_sayfa, tarih, etkinlik_tarihi 
                          FROM duyurular 
                          WHERE silinme_tarihi IS NULL 
                          AND ana_sayfada_goster = 1
                          AND firma_id = :firma_id
                          AND durum = 'Yayında'
                          AND (etkinlik_tarihi IS NULL OR DATE(etkinlik_tarihi) >= :today)
                          ORDER BY id DESC LIMIT 5";
            $stmt = $db->prepare($duyuruSql);
            $measureDb('home.duyuru_list', fn() => $stmt->execute([
                ':firma_id' => $_SESSION['firma_id'],
                ':today' => date('Y-m-d')
            ]));
            $duyurular = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Exception $de) {
            $duyurular = [];
        }

        $_SESSION[$cache_key_slider] = [
            'expires' => time() + 300,
            'slider_notifications' => $slider_notifications,
            'duyurular' => $duyurular
        ];
    }

    $gradients = [
        'linear-gradient(135deg, #0f172a 0%, #10b981 100%)',
        'linear-gradient(135deg, #0f172a 0%, #8b5cf6 100%)',
        'linear-gradient(135deg, #1e293b 0%, #f59e0b 100%)',
        'linear-gradient(135deg, #0f172a 0%, #ec4899 100%)',
        'linear-gradient(135deg, #1e1b4b 0%, #3b82f6 100%)'
    ];

    foreach ($duyurular as $idx => $d) {
        $icon = 'bx-bell';
        if (strpos(strtolower($d['baslik']), 'toplantı') !== false) {
            $icon = 'bx-group';
        }

        $grad = $gradients[$idx % count($gradients)];
        $bgStyle = $d['resim'] ? "linear-gradient(to right, rgba(0,0,0,0.8), rgba(0,0,0,0.3)), url('{$d['resim']}')" : $grad;

        // Ensure background renders correctly without overriding gradient rules entirely
        $bgStyle = $d['resim'] ? $bgStyle . " center/cover no-repeat" : $grad;

        $desc = mb_strimwidth(strip_tags($d['icerik']), 0, 150, "...");
        if ($d['etkinlik_tarihi']) {
            $desc .= '<br><small class="text-warning fw-bold mt-1 d-inline-block"><i class="bx bx-time-five"></i> Son Tarih: ' . date('d.m.Y', strtotime($d['etkinlik_tarihi'])) . '</small>';
        }

        $hasLink = !empty($d['hedef_sayfa']);
        $linkClass = 'cursor-pointer';

        $duyuruJsonData = json_encode([
            'id' => $d['id'],
            'baslik' => $d['baslik'],
            'icerik' => $d['icerik'],
            'resim' => $d['resim'],
            'tarih' => date('d.m.Y', strtotime($d['tarih'])),
            'etkinlik_tarihi' => $d['etkinlik_tarihi'] ? date('d.m.Y', strtotime($d['etkinlik_tarihi'])) : null,
            'hedef_sayfa' => $d['hedef_sayfa']
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT);

        if ($hasLink) {
            $onClick = "onclick=\"window.location.href='" . htmlspecialchars($d['hedef_sayfa'], ENT_QUOTES, 'UTF-8') . "'\"";
        } else {
            $onClick = "onclick=\"openHomeDuyuruModal(this)\" data-duyuru='" . htmlspecialchars($duyuruJsonData, ENT_QUOTES, 'UTF-8') . "'";
        }

        $slider_notifications[] = [
            'id' => $d['id'],
            'title' => $d['baslik'],
            'description' => $desc,
            'icon' => $icon,
            'gradient' => $bgStyle,
            'link_action' => $onClick,
            'link_class' => $linkClass
        ];
    }

    if (\App\Service\Gate::allows("personel_listesi")) {
        try {
            $bugunAy = (int) date('n');
            $bugunGun = (int) date('j');
            $bugunDogumlar = array_values(array_filter(
                (new \App\Model\DogumGunuBildirimModel())->getTumDogumGunleri((int) $firmaId),
                static fn(array $k): bool => $k['ay'] === $bugunAy && $k['gun'] === $bugunGun
            ));
            if (!empty($bugunDogumlar)) {
                $isimler = array_map(
                    static fn(array $k): string => htmlspecialchars($k['ad'], ENT_QUOTES, 'UTF-8'),
                    array_slice($bugunDogumlar, 0, 3)
                );
                $digerSayisi = count($bugunDogumlar) - count($isimler);
                $dogumAciklama = '<strong>' . implode(', ', $isimler) . '</strong>' . ($digerSayisi > 0 ? ' ve ' . $digerSayisi . ' kişi daha' : '') . ' için mutlu yıllar dileriz.';
                array_unshift($slider_notifications, [
                    'id' => 0,
                    'title' => '🎂 Bugün ' . count($bugunDogumlar) . ' kişinin doğum günü',
                    'description' => $dogumAciklama,
                    'icon' => 'bx-cake',
                    'gradient' => 'linear-gradient(135deg, #5b21b6 0%, #a78bfa 100%)',
                    'link_action' => "onclick=\"window.location.href='index.php?p=personel/list'\"",
                    'link_class' => 'cursor-pointer'
                ]);
            }
        } catch (\Throwable $e) {
            error_log('Doğum günü slaytı hatası: ' . $e->getMessage());
        }
    }

    // Widget İçeriklerini Tanımla
    $widgets = [];



    if (!empty($slider_notifications)) {
        ob_start(); ?>
        <section class="dash-slider" id="widget-ana-slider" aria-label="Haberler ve duyurular">
            <div id="dashboardCarousel" class="carousel slide animate-card bordro-summary-card h-100" data-bs-ride="carousel" data-bs-interval="6000" data-bs-pause="hover" data-bs-touch="true"
                style="--delay: 0s;">
                <div class="carousel-indicators<?php echo count($slider_notifications) < 2 ? ' d-none' : ''; ?>" style="margin-bottom: 0.5rem;">
                    <?php foreach ($slider_notifications as $index => $notif): ?>
                        <button type="button" data-bs-target="#dashboardCarousel" data-bs-slide-to="<?php echo $index; ?>"
                            class="<?php echo $index === 0 ? 'active' : ''; ?>"
                            aria-current="<?php echo $index === 0 ? 'true' : 'false'; ?>"
                            aria-label="Slide <?php echo $index + 1; ?>"
                            style="width: 8px; height: 8px; border-radius: 50%;"></button>
                    <?php endforeach; ?>
                </div>
                <div class="carousel-inner shadow-sm rounded-3 overflow-hidden border-0 h-100">
                    <?php foreach ($slider_notifications as $index => $notif): ?>
                        <div class="carousel-item h-100 <?php echo $index === 0 ? 'active' : ''; ?>">
                            <div class="carousel-content p-4 px-5 d-flex align-items-center <?= $notif['link_class'] ?> h-100"
                                <?= $notif['link_action'] ?>
                                style="background: <?php echo $notif['gradient']; ?>; position: relative; overflow: hidden;">
                                <div class="circles" style="opacity: 0.12;">
                                    <div></div>
                                    <div></div>
                                    <div></div>
                                    <div></div>
                                </div>
                                <div class="flex-grow-1 position-relative" style="z-index: 2; padding-right: 25px;">
                                    <h5 class="text-white fw-bold mb-3"
                                        style="font-family: 'Outfit', sans-serif; letter-spacing: -0.01em; font-size: 1.1rem;">
                                        <?php echo $notif['title']; ?>
                                    </h5>
                                    <p class="text-white-50 mb-0"
                                        style="max-width: 580px; line-height: 1.5; opacity: 0.8; font-size: 0.95rem;">
                                        <?php echo $notif['description']; ?>
                                    </p>
                                </div>
                                <div class="flex-shrink-0 ms-auto d-none d-md-block opacity-20 position-relative"
                                    style="z-index: 1;">
                                    <i class='bx <?php echo $notif['icon']; ?>' style="font-size: 90px; color: white;"></i>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button class="carousel-control-prev<?php echo count($slider_notifications) < 2 ? ' d-none' : ''; ?>" type="button" data-bs-target="#dashboardCarousel" data-bs-slide="prev"
                    style="width: 4%;">
                    <span class="carousel-control-prev-icon" aria-hidden="true" style="width: 1.2rem; height: 1.2rem;"></span>
                    <span class="visually-hidden">Previous</span>
                </button>
                <button class="carousel-control-next<?php echo count($slider_notifications) < 2 ? ' d-none' : ''; ?>" type="button" data-bs-target="#dashboardCarousel" data-bs-slide="next"
                    style="width: 4%;">
                    <span class="carousel-control-next-icon" aria-hidden="true" style="width: 1.2rem; height: 1.2rem;"></span>
                    <span class="visually-hidden">Next</span>
                </button>
            </div>
        </section>
        <?php $dashSliderHtml = ob_get_clean();
    }

    if (\App\Service\Gate::allowsAny(['personel_listesi', 'arac_takip_yonetim'])) {
        $widgets['widget-personel-arac-ozet'] = renderSkeleton('widget-personel-arac-ozet', getWidgetWidth('widget-personel-arac-ozet', 'col-12'), '300px');
    }


    ob_start(); ?>
    <?php $widgets['widget-row-break'] = ob_get_clean();

    $fmtLastUpdate = static fn($dt): string => $dt ? date('d.m.Y H:i', strtotime((string) $dt)) : '-';
    $canOpsReports = Gate::allows('puantaj/raporlar');
    $canOpsKacak = Gate::allows('kacak_islemleri');
    $canOpsIhbar = Gate::allows('ihbar/list');
    $opsTiles = [];
    if ($canOpsReports) {
        $opsTiles[] = ['key' => 'reading', 'stat' => 'endeks_normal', 'label' => 'Normal Okuma', 'icon' => 'bx-tachometer', 'href' => 'index.php?p=puantaj/raporlar&tab=okuma', 'daily' => $dailyReadingTur['normal'], 'monthly' => $monthlyReadingTur['normal'], 'last' => $fmtLastUpdate($last_update_endeks), 'last_user' => $last_user_endeks ?: '-', 'update_key' => 'endeks'];
        $opsTiles[] = ['key' => 'reading_kiyas', 'stat' => 'endeks_kiyas', 'label' => 'Kıyas Okuma', 'icon' => 'bx-home-circle', 'href' => 'index.php?p=puantaj/raporlar&tab=okuma', 'daily' => $dailyReadingTur['kiyas'], 'monthly' => $monthlyReadingTur['kiyas'], 'last' => $fmtLastUpdate($last_update_endeks), 'last_user' => $last_user_endeks ?: '-', 'update_key' => 'endeks'];
        $opsTiles[] = ['key' => 'cut_open', 'stat' => 'kesme_acma', 'label' => 'Kesme / Açma', 'icon' => 'bx-cut', 'href' => 'index.php?p=puantaj/raporlar&tab=kesme', 'daily' => (int) ($dailyWorkStats->kesme_acma ?? 0), 'monthly' => (int) ($monthlyWorkStats->kesme_acma ?? 0), 'last' => $fmtLastUpdate($last_update_isler), 'last_user' => $last_user_isler ?: '-', 'update_key' => 'isler'];
        $opsTiles[] = ['key' => 'meter_change', 'stat' => 'sayac_degisimi', 'label' => 'Sayaç Değişimi', 'icon' => 'bx-refresh', 'href' => 'index.php?p=puantaj/raporlar&tab=sokme_takma', 'daily' => (int) round((float) ($sayacDailyStats->sayac_degisimi ?? 0)), 'monthly' => (int) round((float) ($sayacMonthlyStats->sayac_degisimi ?? 0)), 'last' => $fmtLastUpdate($last_update_sayac), 'last_user' => $last_user_sayac ?: '-', 'update_key' => 'sayac'];
        $opsTiles[] = ['key' => 'sealing', 'stat' => 'muhurleme', 'label' => 'Mühürleme', 'icon' => 'bx-shield', 'href' => 'index.php?p=puantaj/raporlar&tab=muhurleme', 'daily' => (int) ($dailyWorkStats->muhurleme ?? 0), 'monthly' => (int) ($monthlyWorkStats->muhurleme ?? 0), 'last' => $fmtLastUpdate($last_update_isler), 'last_user' => $last_user_isler ?: '-', 'update_key' => 'isler'];
    }
    if ($canOpsKacak) {
        $opsTiles[] = ['key' => 'illegal', 'stat' => 'kacak', 'sub_stat' => 'kacak_onaylanan', 'sub_label' => 'Onaylanan', 'label' => 'Kaçak Kontrol', 'icon' => 'bx-error-circle', 'href' => 'index.php?p=kacak/list&tab=pane-ekip-ozet', 'daily' => (int) ($kacakDailyTotal->toplam ?? 0), 'monthly' => (int) ($kacakMonthlyTotal->toplam ?? 0), 'sub_daily' => (int) ($kacakDailyTotal->onaylanan ?? 0), 'sub_monthly' => (int) ($kacakMonthlyTotal->onaylanan ?? 0)];
    }
    if ($canOpsIhbar) {
        $opsTiles[] = ['key' => 'notice', 'stat' => 'ihbar', 'sub_stat' => 'ihbar_olumlu', 'sub_label' => 'Olumlu', 'label' => 'İhbar', 'icon' => 'bx-bell', 'href' => 'index.php?p=ihbar/list', 'daily' => (int) ($ihbarDailyTotal->toplam ?? 0), 'monthly' => (int) ($ihbarMonthlyTotal->toplam ?? 0), 'sub_daily' => (int) ($ihbarDailyTotal->olumlu ?? 0), 'sub_monthly' => (int) ($ihbarMonthlyTotal->olumlu ?? 0)];
    }
    $opsEsc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

    if ($opsTiles !== []) {
    $opsDailyTotal = array_sum(array_column($opsTiles, 'daily'));
    ob_start(); ?>
    <div class="<?php echo getWidgetWidthClass('widget-is-operasyonlari', 'col-12'); ?> widget-item kpi-widget" id="widget-is-operasyonlari" style="<?php echo getWidgetStyle('widget-is-operasyonlari'); ?>">
        <div class="card border-0 h-100 stat-card ops-card">
            <div class="card-body d-flex flex-column">
                <div class="ops-head">
                    <div>
                        <span class="dash-kpi-label">İş Operasyonları · <span class="ops-total-period">Bugün</span></span>
                        <div class="dash-kpi-value"><span class="ops-total-num"><?php echo number_format($opsDailyTotal, 0, ',', '.'); ?></span><span class="dash-kpi-unit">adet</span></div>
                    </div>
                    <div class="ops-head-actions">
                        <div class="ops-mode-toggle" role="group" aria-label="Operasyon dönemi">
                            <button type="button" class="ops-mode-btn is-active" data-mode="daily" aria-pressed="true">Gün</button>
                            <button type="button" class="ops-mode-btn" data-mode="monthly" aria-pressed="false">Ay</button>
                            <?php if ($canOpsReports || $canOpsKacak): ?>
                                <button type="button" class="ops-mode-btn" data-mode="contract" aria-pressed="false" title="Sözleşme dönemi toplamı, kalan ve gerçekleşme oranı">Dönem</button>
                            <?php endif; ?>
                        </div>
                        <?php if ($canOpsReports): ?>
                            <button type="button" class="ops-sync-all" title="Tüm günlük operasyonları online sorgula (API)" aria-label="Tüm günlük operasyonları online sorgula">
                                <i class="bx bx-refresh"></i><span>Tümünü Sorgula</span>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="ops-contract-note">Bugün yapılan işlerin dağılımı</div>
                <div class="ops-bar" role="img" aria-label="Operasyon dağılımı">
                    <?php foreach ($opsTiles as $tile): ?>
                        <span class="ops-bar-seg ops-c--<?php echo $opsEsc($tile['key']); ?>" data-key="<?php echo $opsEsc($tile['key']); ?>" style="width: <?php echo $opsDailyTotal > 0 ? round($tile['daily'] / $opsDailyTotal * 100, 2) : 0; ?>%;" title="<?php echo $opsEsc($tile['label']); ?>"></span>
                    <?php endforeach; ?>
                    <span class="ops-bar-track d-none"><span class="ops-bar-contract" style="width: 0%;"></span></span>
                </div>
                <div class="ops-items">
                    <?php foreach ($opsTiles as $tile): ?>
                        <a class="ops-item ops-c--<?php echo $opsEsc($tile['key']); ?>" href="<?php echo $opsEsc($tile['href']); ?>" data-key="<?php echo $opsEsc($tile['key']); ?>" data-stat="<?php echo $opsEsc($tile['stat']); ?>">
                            <div class="dash-kpi-header">
                                <div class="min-w-0" style="min-width:0;">
                                    <span class="dash-kpi-label"><?php echo $opsEsc($tile['label']); ?></span>
                                    <div class="dash-kpi-value"><span class="ops-num" data-daily="<?php echo (int) $tile['daily']; ?>" data-monthly="<?php echo (int) $tile['monthly']; ?>"><?php echo number_format((int) $tile['daily'], 0, ',', '.'); ?></span></div>
                                </div>
                                <div class="dash-kpi-icon"><i class="bx <?php echo $opsEsc($tile['icon']); ?>"></i></div>
                            </div>
                            <div class="ops-contract d-none">
                                <span class="ops-mini-progress"><span class="ops-mini-fill"></span></span>
                            </div>
                            <div class="dash-kpi-footer">
                                <?php if (isset($tile['sub_stat'])): ?>
                                    <span class="dash-kpi-note ops-sub" data-sub-stat="<?php echo $opsEsc($tile['sub_stat']); ?>"><i class="bx bx-check-circle"></i> <?php echo $opsEsc($tile['sub_label']); ?>: <b class="ops-sub-num" data-daily="<?php echo (int) $tile['sub_daily']; ?>" data-monthly="<?php echo (int) $tile['sub_monthly']; ?>"><?php echo number_format((int) $tile['sub_daily'], 0, ',', '.'); ?></b></span>
                                <?php elseif (isset($tile['update_key'])): ?>
                                    <span class="dash-kpi-note ops-last" data-update-key="<?php echo $opsEsc($tile['update_key']); ?>" title="Son güncelleme / yapan"><i class="bx bx-time-five"></i> <span class="last-update-value"><?php echo $opsEsc($tile['last']); ?></span> · <span class="last-update-user-value"><?php echo $opsEsc($tile['last_user']); ?></span></span>
                                <?php else: ?>
                                    <span class="dash-kpi-note"></span>
                                <?php endif; ?>
                                <span class="dash-kpi-note ops-contract-text d-none"></span>
                                <span class="dash-badge-soft ops-rate d-none"></span>
                                <i class="bx bx-right-arrow-alt ops-go" aria-hidden="true"></i>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <?php $widgets['widget-is-operasyonlari'] = ob_get_clean();
    }

        ob_start(); ?>
        <div class="<?php echo getWidgetWidthClass('widget-endeks-karsilastirma', 'col-12'); ?> widget-item"
            id="widget-endeks-karsilastirma" style="<?php echo getWidgetStyle('widget-endeks-karsilastirma'); ?>">
            <div class="card summary-card"
                style="background: linear-gradient(145deg, rgba(255,255,255,0.98), rgba(248,250,252,0.99)); border: 1px solid rgba(226,232,240,0.8); border-radius: 12px; box-shadow: 0 4px 15px -3px rgba(0,0,0,0.05), 0 2px 5px -2px rgba(0,0,0,0.02);">
                <div class="card-header align-items-center d-flex flex-wrap gap-2"
                    style="border-bottom: 1px solid rgba(226,232,240,0.6);">
                    <h5 class="card-title mb-0 d-flex align-items-center gap-2" style="font-family: 'Outfit', sans-serif;">
                        <i class='bx bx-grid-vertical drag-handle' style="cursor: move;"></i>
                        <i class='bx bx-git-compare' style="color: #6366f1;"></i>
                        Endeks Okuma Karşılaştırması
                    </h5>
                    <div class="d-flex align-items-center gap-2 ms-auto">
                        <span id="endeksCompGunBadge" class="badge bg-primary-subtle text-primary d-none"
                            style="font-size: 11px; font-weight: 600; border-radius: 6px; padding: 5px 10px; border: 1px solid rgba(99,102,241,0.2);">
                            <i class="bx bx-calendar-event me-1"></i>Ayın 1'i - <span id="endeksCompGunNo"></span>'ı arası
                        </span>
                        <div class="btn-group btn-group-sm" role="group" id="endeksCompViewToggle">
                            <button type="button" class="btn btn-outline-primary btn-sm active fw-semibold" data-view="bolge"
                                style="font-size: 11px;">
                                <i class="bx bx-map-alt me-1"></i>Bölge
                            </button>
                            <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" data-view="personel"
                                style="font-size: 11px;">
                                <i class="bx bx-user me-1"></i>Personel
                            </button>
                        </div>
                        <?php echo getWidthControl(); ?>
                    </div>
                </div>
                <div class="card-body p-0"
                    style="min-height: <?php echo getWidgetHeight('widget-endeks-karsilastirma', 'auto'); ?>;">
                    <div id="endeksCompLoading" class="p-3">
                        <div class="dashboard-skeleton-table">
                            <div class="skeleton-line w-35 mb-3"></div>
                            <div class="skeleton-line w-100 mb-2"></div>
                            <div class="skeleton-line w-100 mb-2"></div>
                            <div class="skeleton-line w-90 mb-2"></div>
                            <div class="skeleton-line w-95"></div>
                        </div>
                    </div>
                    <div id="endeksCompContent" style="display: none;">
                        <!-- Bölge bazlı görünüm -->
                        <div id="endeksCompBolge"></div>
                        <!-- Personel bazlı görünüm -->
                        <div id="endeksCompPersonel" style="display: none;"></div>
                    </div>
                    <div id="endeksCompEmpty" style="display: none;" class="text-center py-5">
                        <i class="bx bx-bar-chart-alt-2" style="font-size: 48px; opacity: 0.2; color: #94a3b8;"></i>
                        <p class="text-muted mt-2 mb-0">Karşılaştırma verisi bulunamadı.</p>
                    </div>
                </div>
            </div>
        </div>
    <?php
    $widgets['widget-endeks-karsilastirma'] = ob_get_clean();

    ob_start(); ?>
        <div class="<?php echo getWidgetWidthClass('widget-kesme-karsilastirma', 'col-12'); ?> widget-item"
            id="widget-kesme-karsilastirma" style="<?php echo getWidgetStyle('widget-kesme-karsilastirma'); ?>">
            <div class="card summary-card comparison-dashboard-card">
                <div class="card-header align-items-center d-flex flex-wrap gap-2">
                    <h5 class="card-title mb-0 d-flex align-items-center gap-2"><i class="bx bx-grid-vertical drag-handle"></i><i class="bx bx-power-off text-danger"></i>Kesme/Açma Karşılaştırması</h5>
                    <div class="d-flex align-items-center gap-2 ms-auto flex-wrap">
                        <span id="kesmeCompGunBadge" class="badge bg-danger-subtle text-danger d-none"><i class="bx bx-calendar-event me-1"></i>Ayın 1'i - <span id="kesmeCompGunNo"></span>'ı arası</span>
                        <div class="btn-group btn-group-sm" id="kesmeCompTypeToggle" role="group" aria-label="Sonuç Türü">
                            <button type="button" class="btn btn-outline-secondary" data-type="all">Tümü</button>
                            <button type="button" class="btn btn-outline-success active" data-type="olumlu"><i class="bx bx-check-circle me-1"></i>Olumlu</button>
                            <button type="button" class="btn btn-outline-danger" data-type="olumsuz"><i class="bx bx-x-circle me-1"></i>Olumsuz</button>
                        </div>
                        <div class="btn-group btn-group-sm" id="kesmeCompViewToggle">
                            <button type="button" class="btn btn-outline-danger active" data-view="bolge"><i class="bx bx-map-alt me-1"></i>Bölge</button>
                            <button type="button" class="btn btn-outline-danger" data-view="personel"><i class="bx bx-user me-1"></i>Personel</button>
                        </div>
                        <?php echo getWidthControl(); ?>
                    </div>
                </div>
                <div class="card-body p-0" style="min-height:<?php echo getWidgetHeight('widget-kesme-karsilastirma', 'auto'); ?>;">
                    <div id="kesmeCompLoading" class="p-3"><div class="dashboard-skeleton-table"><div class="skeleton-line w-35 mb-3"></div><div class="skeleton-line w-100 mb-2"></div><div class="skeleton-line w-100 mb-2"></div><div class="skeleton-line w-90"></div></div></div>
                    <div id="kesmeCompContent" style="display:none"><div id="kesmeCompBolge"></div><div id="kesmeCompPersonel" style="display:none"></div></div>
                    <div id="kesmeCompEmpty" class="text-center py-5" style="display:none"><i class="bx bx-power-off text-muted" style="font-size:45px;opacity:.25"></i><p class="text-muted mt-2 mb-0">Karşılaştırma verisi bulunamadı.</p></div>
                </div>
            </div>
        </div>
    <?php $widgets['widget-kesme-karsilastirma'] = ob_get_clean();

    if (\App\Service\Gate::allows("gorevler")) {
        $widgets['widget-yaklasan-gorevler'] = renderSkeleton('widget-yaklasan-gorevler', getWidgetWidth('widget-yaklasan-gorevler', 'col-md-6'), '260px');
    }

    if (\App\Service\Gate::allows("gorev_bildirim_log_kayitlari")) {
        $widgets['widget-bildirimler'] = renderSkeleton('widget-bildirimler', getWidgetWidth('widget-bildirimler', 'col-12'), '400px');
    }

    if (\App\Service\Gate::allows("talepler")) {
        $widgets['widget-talepler'] = renderSkeleton('widget-talepler', getWidgetWidth('widget-talepler', 'col-md-6'), '300px');
    }

    if (Gate::allows("ana_sayfa_izinli_personel_karti") || $izinModel->getRestrictedDept() !== null) {
        $widgets['widget-izindekiler'] = renderSkeleton('widget-izindekiler', getWidgetWidth('widget-izindekiler', 'col-md-6'), '300px');
    }

    if (Gate::allows('aparat_takip')) {
        $widgets['widget-aparat-kritik'] = renderSkeleton('widget-aparat-kritik', getWidgetWidth('widget-aparat-kritik', 'col-md-6'), '300px');
    }


        //ob_start(); ?>
        <!-- <div class="col-md-4 widget-item" id="widget-istatistikler">
        <div class="card ">
            <div class="card-header">
                <h5><i class='bx bx-grid-vertical drag-handle me-1'></i> Genel Özet</h5>
            </div>
            <div class="card-body">
                <div id="chart3"></div>
            </div>
        </div>
    </div> -->
        <?php //$widgets['widget-istatistikler'] = ob_get_clean();

            foreach (array_keys($widgets) as $widgetKey) {
                if (!homeWidgetAllowed((string) $widgetKey)) {
                    unset($widgets[$widgetKey]);
                }
            }
        
            // Sıralamayı DB öncelikli, çerez yedekli akıştan kullan
            $render_order = !empty($render_order) ? $render_order : array_keys($widgets);

            $legacyOpsWidgets = ['widget-gunluk-endeks-okuma', 'widget-gunluk-kesme-acma', 'widget-gunluk-sayac-degisimi', 'widget-gunluk-muhurleme', 'widget-kacak-sayisi', 'widget-ihbar-sayisi'];
            if (!in_array('widget-is-operasyonlari', $render_order, true)) {
                foreach ($render_order as $orderIndex => $orderId) {
                    if (in_array($orderId, $legacyOpsWidgets, true)) {
                        $render_order[$orderIndex] = 'widget-is-operasyonlari';
                        break;
                    }
                }
            }
            $render_order = array_values(array_diff($render_order, $legacyOpsWidgets));

            $render_order = array_values(array_diff($render_order, ['widget-ana-slider', 'widget-takvim-alarmlar', 'widget-gorev-evrak-takvimi', 'widget-dogum-gunleri', 'widget-talep-nobet-ozet', 'widget-personel-ozet', 'widget-arac-ozet']));
            ?>

        <div class="container-fluid">

            <?php
            if (Gate::allows('evrak-takip/list')) {
                $uetsOkunmamis = (new \App\Model\EvrakSevkModel())->unreadUets((int) $firmaId, (int) $userId, 5);
                if ($uetsOkunmamis['count'] > 0): ?>
                    <div class="alert alert-danger border-danger shadow-sm d-flex flex-wrap align-items-start gap-3 mb-3" role="alert" id="uetsOkunmamisUyari">
                        <div class="flex-shrink-0 rounded-3 bg-danger text-white d-flex align-items-center justify-content-center" style="width:44px;height:44px;"><i class="bx bx-envelope fs-4"></i></div>
                        <div class="flex-grow-1">
                            <h6 class="fw-bold mb-1">Okunmamış UETS Tebligatı: <?= (int) $uetsOkunmamis['count']; ?></h6>
                            <ul class="mb-2 ps-3 font-size-13">
                                <?php foreach ($uetsOkunmamis['items'] as $uetsItem): ?>
                                    <li><strong><?= htmlspecialchars((string) $uetsItem->kurum_adi, ENT_QUOTES, 'UTF-8'); ?></strong> — <?= htmlspecialchars(mb_substr((string) $uetsItem->konu, 0, 90), ENT_QUOTES, 'UTF-8'); ?> <span class="text-muted">(<?= htmlspecialchars(date('d.m.Y', strtotime((string) $uetsItem->tarih)), ENT_QUOTES, 'UTF-8'); ?>)</span></li>
                                <?php endforeach; ?>
                            </ul>
                            <a href="index?p=evrak-takip/list" class="btn btn-sm btn-danger">Evrak Takip'e Git</a>
                        </div>
                    </div>
                <?php endif;
            }
            ?>

            <style id="dashboard-skeleton-critical">
                #dashboard-page-content.dashboard-content-pending { height: 0; overflow: hidden; visibility: hidden; }
                /* Widget visibility */
                .widget-hidden {
                    display: none !important;
                }

                /* Widget collapsed state */
                #dashboard-widgets .widget-collapsed .card > *:not(.mac-title-bar) {
                    display: none !important;
                }
                #dashboard-widgets .widget-collapsed {
                    height: 40px !important;
                    min-height: 40px !important;
                    overflow: hidden !important;
                }
                #dashboard-widgets .widget-collapsed .card,
                #dashboard-widgets .widget-collapsed .carousel {
                    height: 40px !important;
                    min-height: 40px !important;
                    overflow: hidden !important;
                }

                /* Free layout */
                #dashboard-widgets.free-layout-active {
                    position: relative !important;
                    min-height: 1000px;
                }

                /* Resizable widget */
                #dashboard-widgets .resizable-widget {
                    position: relative;
                    overflow: visible !important;
                    resize: none !important;
                    margin-bottom: 0;
                    min-width: 180px;
                    min-height: 120px;
                }
                #dashboard-widgets .resizable-widget .card {
                    height: 100% !important;
                    position: relative !important;
                    z-index: 1;
                }
                #dashboard-widgets .dashboard-resizing {
                    user-select: none !important;
                }

                /* Resize grips */
                #dashboard-widgets .dashboard-resize-grip {
                    position: absolute !important;
                    right: -7px !important;
                    bottom: -7px !important;
                    width: 26px !important;
                    height: 26px !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    background: #2563eb !important;
                    border: 3px solid #fff !important;
                    border-radius: 50% !important;
                    cursor: nwse-resize !important;
                    z-index: 2147483000 !important;
                    pointer-events: auto !important;
                    touch-action: none !important;
                    box-shadow: 0 6px 18px rgba(37, 99, 235, 0.45) !important;
                }
                #dashboard-widgets .dashboard-resize-grip::after {
                    content: "" !important;
                    width: 8px !important;
                    height: 8px !important;
                    border-right: 2px solid #fff !important;
                    border-bottom: 2px solid #fff !important;
                    display: block !important;
                }
            </style>
            <link rel="stylesheet" href="assets/css/home-dashboard.css?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/css/home-dashboard.css'); ?>">

            <?php
            $skeletonItems = [];
            foreach ($render_order as $skeletonId) {
                if (!isset($widgets[$skeletonId]) || !preg_match('/<div\b[^>]*>/', (string) $widgets[$skeletonId], $skTag)) {
                    continue;
                }
                $skSaved = is_array($saved_settings[$skeletonId] ?? null) ? $saved_settings[$skeletonId] : [];
                $skClass = preg_match('/class="([^"]*)"/', $skTag[0], $skC) ? $skC[1] : '';
                $skStyle = preg_match('/style="([^"]*)"/', $skTag[0], $skS) ? $skS[1] : '';
                if (str_contains($skClass, 'widget-hidden') || preg_match('/display\s*:\s*none/i', $skStyle) || ($skSaved['hidden'] ?? '') === 'true') {
                    continue;
                }
                $skCols = array_values(array_filter(preg_split('/\s+/', $skClass) ?: [], static fn($c) => preg_match('/^col(-[a-z]+)?(-\d+)?$/', $c)));
                $skProps = [];
                $skHeight = 0;
                foreach (explode(';', $skStyle) as $skDecl) {
                    if (preg_match('/^\s*(width|height|min-height|position|left|top)\s*:\s*([^;]+?)\s*$/i', $skDecl, $skP)) {
                        $skProps[strtolower($skP[1])] = preg_replace('/\s*!important/i', '', $skP[2]);
                        if (in_array(strtolower($skP[1]), ['height', 'min-height'], true) && preg_match('/^(\d+(?:\.\d+)?)px$/', trim($skProps[strtolower($skP[1])]), $skPx)) {
                            $skHeight = max($skHeight, (int) $skPx[1]);
                        }
                    }
                }
                $skItem = ['id' => $skeletonId, 'class' => $skCols ? implode(' ', $skCols) : 'col-12', 'style' => '', 'height' => 0];
                if ($dashboard_is_free) {
                    if (!isset($skProps['height']) && !isset($skProps['min-height'])) {
                        $skProps['min-height'] = '180px';
                    }
                    $skItem['style'] = implode('; ', array_map(static fn($k, $v) => $k . ': ' . $v, array_keys($skProps), $skProps));
                } else {
                    $skGridCols = (int) ($skSaved['gridCols'] ?? 0);
                    if ($skGridCols >= 1 && $skGridCols <= 12) {
                        $skItem['class'] = 'col-md-' . $skGridCols . ' col-xl-' . $skGridCols;
                    }
                    $skGridHeight = (int) ($skSaved['gridHeight'] ?? 0);
                    $skDefaultHeights = ["widget-personel-arac-ozet" => 300, "widget-ana-slider" => 304, "widget-is-operasyonlari" => 408, "widget-dogum-gunleri" => 280, "widget-talepler" => 360, "widget-izindekiler" => 360, "widget-aparat-kritik" => 300, "widget-yaklasan-gorevler" => 260, "widget-endeks-karsilastirma" => 220, "widget-kesme-karsilastirma" => 220];
                    $skH = $skGridHeight >= 120 ? $skGridHeight : ($skDefaultHeights[$skeletonId] ?? ($skHeight > 0 ? $skHeight : 180));
                    $skStyleParts = ['grid-row-end: span ' . (int) ceil(($skH + 12) / 8)];
                    $skGridX = (int) ($skSaved['gridX'] ?? 0);
                    $skGridY = (int) ($skSaved['gridY'] ?? 0);
                    if ($skGridX >= 1 && $skGridX <= 12 && $skGridY >= 1) {
                        $skStyleParts[] = '--gx: ' . $skGridX;
                        $skStyleParts[] = '--gy: ' . $skGridY;
                        $skItem['grid'] = [$skGridX, $skGridY];
                    }
                    $skCols12 = 12;
                    if ($skGridCols >= 1 && $skGridCols <= 12) {
                        $skCols12 = $skGridCols;
                    } elseif (preg_match('/col-(?:xl-|lg-|md-)?(\d+)/', $skItem['class'], $skColM)) {
                        $skCols12 = min(12, max(1, (int) $skColM[1]));
                    }
                    $skStyleParts[] = '--c: ' . $skCols12;
                    $skItem['style'] = implode('; ', $skStyleParts);
                }
                $skeletonItems[] = $skItem;
            }
            $skeletonEsc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
            ?>
            <style id="dashboard-skeleton-grid">
                #dashboard-page-skeleton .skeleton-widgets-grid { margin-left: -12px; margin-right: -12px; display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); grid-auto-rows: 8px; grid-auto-flow: row dense; align-items: stretch; }
                #dashboard-page-skeleton .skeleton-widgets-grid > .skeleton-widget { grid-column: span 12; min-width: 0; padding: 0 12px; box-sizing: border-box; }
                @media (min-width: 768px) {
                    #dashboard-page-skeleton .skeleton-widgets-grid > .skeleton-widget { grid-column: span var(--c, 12); }
                    #dashboard-page-skeleton .skeleton-widgets-grid > .skeleton-widget[data-grid-x] { grid-column: var(--gx) / span var(--c, 12); grid-row-start: var(--gy); }
                }
            </style>
            <div id="dashboard-page-skeleton" class="dashboard-page-skeleton" aria-hidden="true">
                <div class="skeleton-card" style="min-height: 110px; margin-bottom: 24px;">
                    <div class="skeleton-line w-35"></div>
                    <div class="skeleton-line w-60"></div>
                </div>
                <div class="<?php echo $dashboard_is_free ? 'd-block' : 'skeleton-widgets-grid'; ?>" style="position: relative; min-height: 800px;">
                    <?php foreach ($skeletonItems as $skeletonItem): ?>
                        <div class="skeleton-widget <?php echo $skeletonEsc($dashboard_is_free ? $skeletonItem['class'] : ''); ?>"<?php echo isset($skeletonItem['grid']) ? ' data-grid-x="' . (int) $skeletonItem['grid'][0] . '"' : ''; ?> style="<?php echo $skeletonEsc($skeletonItem['style']); ?>">
                            <div class="skeleton-card" style="height: calc(100% - 24px); min-height: 0;">
                                <div class="skeleton-line w-50"></div>
                                <div class="skeleton-line w-90"></div>
                                <div class="skeleton-line w-70"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php
            echo str_repeat(' ', 4096);
            if (function_exists('ob_flush')) {
                @ob_flush();
            }
            if (function_exists('flush')) {
                @flush();
            }
            ?>

            <div id="dashboard-page-content" class="dashboard-content-pending">

                <?php
                $maintitle = 'Ana Sayfa';
                $title = '';
                $heroAylar = [1 => 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
                $heroGunler = [1 => 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar'];
                $heroTarih = date('j') . ' ' . $heroAylar[(int) date('n')] . ' ' . date('Y') . ', ' . $heroGunler[(int) date('N')];
                $heroSaat = (int) date('G');
                $heroSelam = $heroSaat < 6 ? 'İyi geceler' : ($heroSaat < 12 ? 'Günaydın' : ($heroSaat < 18 ? 'İyi günler' : 'İyi akşamlar'));
                $heroAdSoyad = trim((string) ($_SESSION['user']->adi_soyadi ?? ''));
                $heroAdParcalari = $heroAdSoyad !== '' ? preg_split('/\s+/u', $heroAdSoyad) : [];
                $heroAd = count($heroAdParcalari) > 1 ? implode(' ', array_slice($heroAdParcalari, 0, -1)) : ($heroAdParcalari[0] ?? '');
                $heroAksiyonlar = [];
                if (Gate::allows('personel_listesi')) {
                    $heroAksiyonlar[] = ['href' => 'index.php?p=personel/list', 'icon' => 'bx-group', 'label' => 'Personel', 'tone' => 'blue'];
                }
                if (Gate::allows('puantaj/raporlar')) {
                    $heroAksiyonlar[] = ['href' => 'index.php?p=puantaj/raporlar', 'icon' => 'bx-bar-chart-alt-2', 'label' => 'İş Raporları', 'tone' => 'emerald'];
                }
                if (Gate::allows('arac_takip_yonetim')) {
                    $heroAksiyonlar[] = ['href' => 'index.php?p=arac-takip/list', 'icon' => 'bx-car', 'label' => 'Araç Takip', 'tone' => 'purple'];
                }
                if (Gate::allows('talepler')) {
                    $heroAksiyonlar[] = ['href' => 'index.php?p=talepler/list', 'icon' => 'bx-message-square-detail', 'label' => 'Talepler', 'tone' => 'amber'];
                }
                if (Gate::allows('nobet/list')) {
                    $heroAksiyonlar[] = ['href' => 'index.php?p=nobet/list', 'icon' => 'bx-calendar-star', 'label' => 'Nöbetler', 'tone' => 'cyan'];
                }
                $heroEsc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
                ?>
                <?php echo $dashSliderHtml ?? ''; ?>
                <section class="dash-hero" aria-label="Karşılama">
                    <div class="dash-hero-main">
                        <div class="dash-hero-chips">
                            <span class="dash-hero-chip"><i class="bx bx-calendar"></i> <?php echo $heroEsc($heroTarih); ?></span>
                    <div class="d-flex gap-2 dashboard-settings-toolbar" id="dashboard-settings-toolbar">
                        <div class="dropdown">
                            <button class="btn btn-soft-secondary btn-sm dropdown-toggle d-flex align-items-center" type="button"
                                data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" style="font-weight: 600; padding: 6px 16px; border-radius: 8px;">
                                <i class="bx bx-cog me-2 fs-5"></i> Dashboard Ayarları
                            </button>
                            <ul class="dropdown-menu dropdown-menu-start shadow-lg border-0 py-2"
                                style="min-width: 560px; z-index: 1060; border-radius: 12px;">
                                <li class="px-3 py-2">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <h6 class="dropdown-header px-0 mb-0 fw-bold text-primary">YERLEŞİM AYARLARI</h6>
                                        <button type="button" class="btn btn-link btn-sm text-danger p-0 fw-bold" id="btn-reset-dashboard" style="text-decoration: none; font-size: 11px;">
                                            <i class="bx bx-reset me-1"></i> SIFIRLA
                                        </button>
                                    </div>
                                </li>
                                <li class="px-3 mb-2">
                                    <input type="checkbox" id="switch-free-layout" class="d-none" tabindex="-1" aria-hidden="true">
                                    <div class="small text-muted" style="font-size: 11px; line-height: 1.3;">Kartların ana sayfadaki gerçek konumu küçük harita olarak gösterilir; sürükleyip bırakarak yer değiştirin. Boyutlandırma kartın köşesinden yapılır.</div>
                                </li>
                                <li><hr class="dropdown-divider"></li>
                                <li class="px-3 py-1">
                                    <h6 class="dropdown-header px-0 mb-1 fw-bold text-primary">ANA SAYFA HARİTASI · KARTLARI SÜRÜKLEYEREK YER DEĞİŞTİRİN</h6>
                                </li>
                                <li class="px-3 pb-2"><div class="dash-mini-wrap" id="dash-mini-map"></div></li>
                                <li class="px-3 py-1">
                                    <h6 class="dropdown-header px-0 mb-1 fw-bold text-primary">KARTLAR · GÖRÜNÜRLÜK</h6>
                                </li>
                                <div class="dash-card-table-wrap" id="dash-card-settings-list">
<table class="dash-card-table">
<thead><tr><th>Kart Görünürlüğü</th></tr></thead>
<tbody>
<tr data-widget="widget-ana-slider"><td><label class="dash-card-name"><input type="checkbox" class="form-check-input widget-toggle" data-widget="widget-ana-slider" checked><span>Haberler ve Duyurular</span></label></td></tr>
<tr data-widget="widget-personel-arac-ozet"><td><label class="dash-card-name"><input type="checkbox" class="form-check-input widget-toggle" data-widget="widget-personel-arac-ozet" checked><span>Personel ve Araç Durumu</span></label></td></tr>
<tr data-widget="widget-bildirimler"><td><label class="dash-card-name"><input type="checkbox" class="form-check-input widget-toggle" data-widget="widget-bildirimler" checked><span>Görev ve Bildirimler</span></label></td></tr>
<tr data-widget="widget-talepler"><td><label class="dash-card-name"><input type="checkbox" class="form-check-input widget-toggle" data-widget="widget-talepler" checked><span>Talep Yönetimi</span></label></td></tr>
<?php if (Gate::allows("ana_sayfa_izinli_personel_karti") || $izinModel->getRestrictedDept() !== null): ?>
<tr data-widget="widget-izindekiler"><td><label class="dash-card-name"><input type="checkbox" class="form-check-input widget-toggle" data-widget="widget-izindekiler" checked><span>İzinde Olan Personeller</span></label></td></tr>
<?php endif; ?>
<?php if (Gate::allows('aparat_takip')): ?>
<tr data-widget="widget-aparat-kritik"><td><label class="dash-card-name"><input type="checkbox" class="form-check-input widget-toggle" data-widget="widget-aparat-kritik" checked><span>Aparat Kritik Stok</span></label></td></tr>
<?php endif; ?>
<tr data-widget="widget-is-operasyonlari"><td><label class="dash-card-name"><input type="checkbox" class="form-check-input widget-toggle" data-widget="widget-is-operasyonlari" checked><span>İş Operasyonları</span></label></td></tr>
<?php if (Gate::allows("gorevler")): ?>
<tr data-widget="widget-yaklasan-gorevler"><td><label class="dash-card-name"><input type="checkbox" class="form-check-input widget-toggle" data-widget="widget-yaklasan-gorevler" checked><span>Yaklaşan Görevler</span></label></td></tr>
<?php endif; ?>
<tr data-widget="widget-endeks-karsilastirma"><td><label class="dash-card-name"><input type="checkbox" class="form-check-input widget-toggle" data-widget="widget-endeks-karsilastirma" checked><span>Endeks Karşılaştırma</span></label></td></tr>
<tr data-widget="widget-kesme-karsilastirma"><td><label class="dash-card-name"><input type="checkbox" class="form-check-input widget-toggle" data-widget="widget-kesme-karsilastirma" checked><span>Kesme/Açma Karşılaştırma</span></label></td></tr>
</tbody>
</table>
</div>
                            </ul>
                        </div>
                    </div>
                        </div>
                        <h1 class="dash-hero-title"><?php echo $heroEsc($heroSelam . ($heroAd !== '' ? ', ' . $heroAd : '')); ?> <span class="dash-hero-wave" aria-hidden="true">👋</span></h1>
                        <p class="dash-hero-sub">Operasyon, personel ve araç süreçlerinize bugünkü genel bakış.</p>
                    </div>
                    <?php if ($heroAksiyonlar !== []): ?>
                        <nav class="dash-hero-actions" aria-label="Hızlı işlemler">
                            <?php foreach ($heroAksiyonlar as $aksiyon): ?>
                                <a href="<?php echo $heroEsc($aksiyon['href']); ?>" class="dash-hero-action tone-<?php echo $heroEsc($aksiyon['tone']); ?>">
                                    <span class="dash-hero-action-icon"><i class="bx <?php echo $heroEsc($aksiyon['icon']); ?>"></i></span>
                                    <span class="dash-hero-action-label"><?php echo $heroEsc($aksiyon['label']); ?></span>
                                </a>
                            <?php endforeach; ?>
                        </nav>
                    <?php endif; ?>
                    <div class="dash-hero-cal" id="heroCalendarHost" aria-label="Görev ve evrak takvimi">
                        <?php
                        try {
                            echo renderWidget('widget-hero-takvim', [
                                'takvim_alarmlar' => homeHeroTakvimAlarmlari((int) $firmaId, (int) $userId, (int) date('Y'), (int) date('n')),
                                'secili_yil' => (int) date('Y'),
                                'secili_ay' => (int) date('n'),
                            ]);
                        } catch (\Throwable $e) {
                            error_log('Hero takvim hatası: ' . $e->getMessage());
                        }
                        ?>
                    </div>
                </section>

                <style>
                    .dashboard-settings-toolbar {
                        position: relative;
                        z-index: 5;
                    }

                    .quick-fav-inner > .dashboard-settings-toolbar {
                        position: relative;
                        top: auto;
                        right: auto;
                        z-index: 2;
                        flex-shrink: 0;
                        margin-left: auto;
                    }

                    .quick-fav-inner:has(> .dashboard-settings-toolbar) {
                        overflow: visible;
                    }

                    .dashboard-settings-toolbar > .dropdown > .btn {
                        height: 30px;
                        padding: 4px 12px !important;
                        border-color: var(--bs-border-color);
                        background: var(--bs-card-bg, #ffffff);
                        color: var(--bs-body-color);
                        backdrop-filter: blur(8px);
                    }

                    .dashboard-settings-toolbar > .dropdown > .btn:hover,
                    .dashboard-settings-toolbar > .dropdown > .btn:focus,
                    .dashboard-settings-toolbar > .dropdown > .btn.show {
                        border-color: rgba(139, 164, 255, .65);
                        background: rgba(51, 65, 85, .92);
                        color: #ffffff;
                    }

                    [data-bs-theme="dark"] .dashboard-settings-toolbar > .dropdown > .btn {
                        border-color: rgba(139, 164, 255, .34);
                        background: rgba(30, 41, 59, .72);
                        color: #cbd5e1;
                    }

                    @media (max-width: 767.98px) {
                        .dashboard-settings-toolbar {
                            right: 10px;
                        }

                        .dashboard-settings-toolbar > .dropdown > .btn {
                            width: 34px;
                            padding: 4px !important;
                            overflow: hidden;
                            white-space: nowrap;
                            color: transparent;
                        }

                        .dashboard-settings-toolbar > .dropdown > .btn i {
                            margin: 0 !important;
                            color: #ffffff;
                        }
                    }
                </style>

                <script>
                    (() => {
                        const favoritesInner = document.querySelector('#quick-favorites-bar .quick-fav-inner');
                        const dashboardToolbar = document.getElementById('dashboard-settings-toolbar');

                        if (favoritesInner && dashboardToolbar && !dashboardToolbar.closest('.dash-hero')) {
                            favoritesInner.appendChild(dashboardToolbar);
                        }
                    })();
                </script>

                <div class="<?php echo $dashboard_is_free ? 'd-block free-layout-active' : 'row'; ?>" id="dashboard-widgets" style="position: relative; min-height: 800px;">
                    <?php
                    foreach ($render_order as $widget_id) {
                        if (isset($widgets[$widget_id])) {
                            echo $widgets[$widget_id];
                            unset($widgets[$widget_id]);
                        }
                    }
                    // Eksik kalan widget varsa ekle
                    foreach ($widgets as $widget_html) {
                        echo $widget_html;
                    }
                    ?>
                </div>

            </div>
        </div>

        <!-- Endeks dönem dağılımı -->
        <div class="modal fade" id="endeksDistributionModal" tabindex="-1" aria-labelledby="endeksDistributionTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="endeks-modal-hero">
                        <div class="d-flex align-items-start gap-3">
                            <span class="d-inline-flex align-items-center justify-content-center rounded-circle flex-shrink-0" style="width:46px;height:46px;background:rgba(255,255,255,.16);"><i class="bx bx-layer fs-3"></i></span>
                            <div>
                                <div class="text-uppercase fw-bold" style="font-size:10px;letter-spacing:.12em;opacity:.75;">Endeks okuma analizi</div>
                                <h4 class="modal-title text-white mb-1" id="endeksDistributionTitle">Bu Dönemin Dağılımı</h4>
                                <div id="endeksDistributionPeriod" style="font-size:12px;opacity:.78;"></div>
                            </div>
                            <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Kapat"></button>
                        </div>
                        <div class="row g-2 mt-3" id="endeksDistributionHeroStats"></div>
                    </div>
                    <div class="modal-body p-3 p-lg-4" style="background:#f5f7fb;">
                        <div class="row g-3">
                            <div class="col-lg-7">
                                <section class="endeks-modal-section h-100">
                                    <div class="d-flex align-items-center justify-content-between mb-3">
                                        <div><h6 class="mb-1 fw-bold"><i class="bx bx-pie-chart-alt-2 text-primary me-1"></i>Sayaç Durumu Dağılımı</h6><div class="text-muted" style="font-size:11px;">Okunan abonelerin sonuç türlerine göre dağılımı</div></div>
                                        <span class="badge bg-primary-subtle text-primary" id="endeksStatusCount"></span>
                                    </div>
                                    <div class="endeks-status-grid" id="endeksStatusDistribution"></div>
                                </section>
                            </div>
                            <div class="col-lg-5">
                                <section class="endeks-modal-section h-100">
                                    <div class="mb-3"><h6 class="mb-1 fw-bold"><i class="bx bx-map-alt text-info me-1"></i>Bölge Katkısı</h6><div class="text-muted" style="font-size:11px;">Toplam okumaya en çok katkı sağlayan bölgeler</div></div>
                                    <div id="endeksRegionDistribution"></div>
                                </section>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 py-2 px-4">
                        <span class="text-muted me-auto" style="font-size:10px;"><i class="bx bx-info-circle me-1"></i>Veriler, kartta gösterilen dönem aralığını kapsar.</span>
                        <a href="index.php?p=puantaj/raporlar&tab=karsilastirma" class="btn btn-primary btn-sm rounded-pill px-3"><i class="bx bx-line-chart me-1"></i>Detaylı Rapora Git</a>
                    </div>
                </div>
            </div>
        </div>

        <script>
        (function () {
            var istek = 0;
            var modalHtml = '<div class="modal fade" id="sahaPersonelModal" tabindex="-1" aria-labelledby="sahaPersonelTitle" aria-hidden="true">'
                + '<div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable"><div class="modal-content border-0" style="border-radius:16px;overflow:hidden;">'
                + '<div class="modal-header"><h5 class="modal-title fw-bold" id="sahaPersonelTitle">Personel</h5>'
                + '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button></div>'
                + '<div class="modal-body p-0"><div id="sahaPersonelListe"></div></div>'
                + '<div class="modal-footer justify-content-between"><span class="text-muted" style="font-size:12px;" id="sahaPersonelSayi"></span>'
                + '<a href="index.php?p=personel-takip/list" class="btn btn-sm btn-outline-secondary">Personel Takibi\'ne Git</a></div>'
                + '</div></div></div>';
            function sayiAyarla(metin) {
                var el = document.getElementById('sahaPersonelSayi');
                if (el) { el.textContent = metin; }
            }
            function modalHazirla() {
                var el = document.getElementById('sahaPersonelModal');
                if (!el) {
                    document.body.insertAdjacentHTML('beforeend', modalHtml);
                    el = document.getElementById('sahaPersonelModal');
                }
                return el;
            }
            function kapsa(v) { var d = document.createElement('div'); d.textContent = v == null ? '' : String(v); return d.innerHTML; }
            function bas(ad) { var p = String(ad || '').trim().split(/\s+/); return ((p[0] || '').charAt(0) + (p.length > 1 ? p[p.length - 1].charAt(0) : '')).toLocaleUpperCase('tr-TR'); }
            document.addEventListener('click', function (e) {
                var btn = e.target.closest ? e.target.closest('.pa-legend-btn[data-saha-grup]') : null;
                if (!btn) { return; }
                var grup = btn.getAttribute('data-saha-grup');
                var tur = btn.getAttribute('data-saha-tur') === 'arac' ? 'arac' : 'personel';
                var baslik = btn.getAttribute('data-saha-baslik') || 'Personel';
                var modalEl = modalHazirla();
                var liste = modalEl.querySelector('#sahaPersonelListe');
                var baslikEl = modalEl.querySelector('#sahaPersonelTitle');
                if (baslikEl) { baslikEl.textContent = baslik; }
                var altMetin = tur === 'arac' ? 'Bugün · araç durumu' : 'Bugün · saha takibindeki personel';
                sayiAyarla(altMetin);
                liste.innerHTML = '<div class="text-center text-muted py-5"><span class="spinner-border spinner-border-sm me-2"></span>' + kapsa(baslik) + ' listesi hazırlanıyor, işlem yapılıyor...</div>';
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
                var no = ++istek;
                var body = new URLSearchParams();
                body.append('action', tur === 'arac' ? 'get-saha-arac-detay' : 'get-saha-personel-detay');
                body.append('grup', grup);
                fetch('views/home/api.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString(), credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (no !== istek) { return; }
                        if (!res || res.status !== 'success') {
                            liste.innerHTML = '<div class="text-center text-danger py-5">' + kapsa(res && res.message ? res.message : 'Veri alınamadı.') + '</div>';
                            return;
                        }
                        var rows = res.data.liste || [];
                        sayiAyarla(altMetin + ' · ' + rows.length + (tur === 'arac' ? ' araç' : ' personel'));
                        if (!rows.length) {
                            liste.innerHTML = '<div class="text-center text-muted py-5">Kayıt bulunamadı.</div>';
                            return;
                        }
                        var html;
                        if (tur === 'arac') {
                            html = '<div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Plaka</th><th>Araç</th><th>Zimmetli Personel</th><th class="text-center">Sabah KM</th><th class="text-center">Akşam KM</th><th>Servis</th></tr></thead><tbody>';
                            rows.forEach(function (r) {
                                html += '<tr><td class="fw-semibold">' + kapsa(r.plaka) + '</td>'
                                    + '<td>' + kapsa(r.arac || '-') + '</td>'
                                    + '<td>' + kapsa(r.personel || '-') + '</td>'
                                    + '<td class="text-center">' + kapsa(r.sabah || '-') + '</td>'
                                    + '<td class="text-center">' + kapsa(r.aksam || '-') + '</td>'
                                    + '<td>' + kapsa(r.servis ? r.servis + (r.servis_tarihi ? ' · ' + r.servis_tarihi : '') : '-') + '</td></tr>';
                            });
                        } else {
                            html = '<div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Personel</th><th>Departman</th><th class="text-center">Mesai</th><th class="text-center">Başlama</th><th class="text-center">Bitiş</th><th>Durum</th></tr></thead><tbody>';
                            rows.forEach(function (r) {
                                html += '<tr><td><div class="d-flex align-items-center gap-2"><span class="saha-row-avatar">' + kapsa(bas(r.adi_soyadi)) + '</span><span class="fw-semibold">' + kapsa(r.adi_soyadi) + '</span></div></td>'
                                    + '<td>' + kapsa(r.departman || '-') + '</td>'
                                    + '<td class="text-center">' + kapsa(r.mesai) + '</td>'
                                    + '<td class="text-center">' + kapsa(r.baslama || '-') + '</td>'
                                    + '<td class="text-center">' + kapsa(r.bitis || '-') + '</td>'
                                    + '<td>' + kapsa(r.durum) + (r.gec ? ' <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill ms-1">Geç</span>' : '') + '</td></tr>';
                            });
                        }
                        liste.innerHTML = html + '</tbody></table></div>';
                    })
                    .catch(function () {
                        if (no === istek) { liste.innerHTML = '<div class="text-center text-danger py-5">Veri alınamadı.</div>'; }
                    });
            });
        })();
        </script>
        <div class="modal fade" id="kesmeDistributionModal" tabindex="-1" aria-labelledby="kesmeDistributionTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
                <div class="modal-content border-0" style="border-radius:18px;overflow:hidden;box-shadow:0 28px 75px -28px rgba(15,23,42,.6);">
                    <div class="p-4 text-white" style="background:radial-gradient(circle at 90% 10%,rgba(255,255,255,.2),transparent 25%),linear-gradient(135deg,#881337,#e11d48 58%,#f97316);">
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                            <div class="d-flex align-items-start gap-3">
                                <span class="d-inline-flex align-items-center justify-content-center rounded-circle flex-shrink-0" style="width:46px;height:46px;background:rgba(255,255,255,.16)">
                                    <i class="bx bx-power-off fs-3"></i>
                                </span>
                                <div>
                                    <div class="text-uppercase fw-bold" style="font-size:10px;letter-spacing:.12em;opacity:.75">Kesme/Açma analizi</div>
                                    <h4 class="text-white mb-1" id="kesmeDistributionTitle">Bu Dönemin İş Dağılımı</h4>
                                    <div id="kesmeDistributionPeriod" style="font-size:12px;opacity:.8"></div>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-2 ms-auto">
                                <div class="kesme-modal-filter-pills" id="kesmeModalTypeToggle" role="group" aria-label="Modal Sonuç Türü">
                                    <button type="button" class="kesme-pill-btn" data-type="all">Tümü</button>
                                    <button type="button" class="kesme-pill-btn active" data-type="olumlu"><i class="bx bx-check-circle me-1"></i>Olumlu</button>
                                    <button type="button" class="kesme-pill-btn" data-type="olumsuz"><i class="bx bx-x-circle me-1"></i>Olumsuz</button>
                                </div>
                                <button type="button" class="btn-close btn-close-white ms-2" data-bs-dismiss="modal" aria-label="Kapat"></button>
                            </div>
                        </div>
                        <div class="row g-2 mt-3" id="kesmeDistributionStats"></div>
                    </div>
                    <div class="modal-body p-3 p-lg-4" style="background:#f6f7fb"><div class="row g-3"><div class="col-lg-7"><div class="bg-white border rounded-4 p-3 h-100"><h6 class="fw-bold mb-1"><i class="bx bx-category text-danger me-1"></i>İş Sonucu Dağılımı</h6><p class="text-muted mb-3" style="font-size:11px">Sonuçlanan işlerin işlem türlerine göre dağılımı</p><div id="kesmeResultDistribution" class="row g-2"></div></div></div><div class="col-lg-5"><div class="bg-white border rounded-4 p-3 h-100"><h6 class="fw-bold mb-1"><i class="bx bx-map-alt text-warning me-1"></i>Bölge Katkısı</h6><p class="text-muted mb-3" style="font-size:11px">Dönem toplamına en çok katkı sağlayan bölgeler</p><div id="kesmeRegionDistribution"></div></div></div></div></div>
                    <div class="modal-footer border-0 py-2 px-4"><span class="text-muted me-auto" style="font-size:10px"><i class="bx bx-info-circle me-1"></i>Aynı gün aralığındaki sonuçlanan işler gösterilir.</span><a href="index.php?p=puantaj/raporlar&tab=kesme" class="btn btn-danger btn-sm rounded-pill px-3"><i class="bx bx-line-chart me-1"></i>Detaylı Rapora Git</a></div>
                </div>
            </div>
        </div>

        <!-- Modals (Detaylar, Onaylar vs.) -->
        <div class="modal fade" id="modalHomeDetay" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content border-0 shadow-lg">
                    <div class="modal-header py-2 px-3 position-relative" id="modalHeader"
                        style="background: #00d2ff; min-height: 50px; display: flex; align-items: center;">
                        <div class="d-flex align-items-center">
                            <i class="bx bx-list-ul text-white fs-4 me-2" id="modalHeaderIcon"></i>
                            <h5 class="modal-title text-white fw-semibold mb-0" id="modalTalepTipi">Talep Detayı</h5>
                        </div>
                        <button type="button" class="btn-close btn-close-white position-absolute"
                            style="right: 1rem; top: 50%; transform: translateY(-50%);" data-bs-dismiss="modal"
                            aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div id="modalLoading" class="text-center py-5">
                            <div class="spinner-border text-info" role="status">
                                <span class="visually-hidden">Yükleniyor...</span>
                            </div>
                        </div>
                        <div id="modalContent" class="row" style="display:none;">
                            <!-- Personel Bilgileri (Sol Taraf) -->
                            <div class="col-md-4 text-center border-end">
                                <div class="mb-3 mt-2">
                                    <img id="modalResim" src="assets/images/users/user-dummy-img.jpg"
                                        class="rounded-circle shadow-sm"
                                        style="width:120px;height:120px;object-fit:cover;border:4px solid #f8f9fa;">
                                </div>
                                <h5 class="fw-bold mb-1" id="modalPersonelAdi">-</h5>
                                <p class="text-muted small mb-1" id="modalDepartman"></p>
                                <p class="text-muted fs-11 text-uppercase mb-0" id="modalGorev"></p>
                            </div>
                            <!-- Talep Detayları (Sağ Taraf) -->
                            <div class="col-md-8">
                                <table class="table table-sm table-borderless align-middle mb-0">
                                    <tbody>
                                        <tr class="border-bottom">
                                            <td class="text-muted py-2" width="30%">Oluşturma Tarihi:</td>
                                            <td class="fw-semibold py-2" id="modalTarih">-</td>
                                        </tr>
                                        <tr class="border-bottom" id="rowBaslik">
                                            <td class="text-muted py-2">Başlık:</td>
                                            <td class="fw-bold py-2" id="modalBaslik">-</td>
                                        </tr>
                                        <tr class="border-bottom">
                                            <td class="text-muted py-2">Durum:</td>
                                            <td class="py-2" id="modalDurum"></td>
                                        </tr>
                                        <tr class="border-bottom">
                                            <td class="text-muted py-2">Açıklama:</td>
                                            <td class="py-2 text-wrap" id="modalDetay">-</td>
                                        </tr>
                                        <tr id="rowFotograf" style="display:none;">
                                            <td class="text-muted py-2">Fotoğraf:</td>
                                            <td class="py-2">
                                                <a href="#" id="modalFotoLink" target="_blank">
                                                    <img id="modalFoto" src="" class="img-thumbnail"
                                                        style="max-height: 150px; cursor: pointer;">
                                                </a>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0 p-3">
                        <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal">Kapat</button>
                        <a href="#" id="modalGitBtn" class="btn btn-primary d-none">Git</a>
                    </div>
                </div>
            </div>
        </div>

        
        

        
        <!-- Duyuru Detay Modal - Home Page -->
        <div class="modal fade no-upgrade" id="modalDuyuruDetay" tabindex="-1" aria-hidden="true" data-modal-subtitle="Kurumsal Bildirim" data-modal-icon="bx bx-news">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
                    <div class="modal-header py-3 px-4 bg-white border-bottom">
                        <div class="d-flex align-items-center">
                            <div class="bg-primary bg-opacity-10 rounded-circle p-2 me-3 d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                                <i class="bx bx-news text-primary fs-4"></i>
                            </div>
                            <div>
                                <h5 class="modal-title text-dark fw-bold mb-0">Duyuru Detayı</h5>
                                <small class="text-muted">Kurumsal Bildirim</small>
                            </div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div id="homeDuyuruModalResimContainer" class="mb-4 text-center d-none">
                            <img id="homeDuyuruModalResim" src="" class="img-fluid rounded-3 shadow-sm" style="max-height: 280px; width: 100%; object-fit: cover;">
                        </div>
                        <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2 pb-3 border-bottom">
                            <h4 class="fw-bold text-dark mb-0" id="homeDuyuruModalBaslik"></h4>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge bg-soft-primary text-primary px-3 py-2 rounded-pill" id="homeDuyuruModalTarih" style="font-size: 11px;"></span>
                                <span class="badge bg-soft-warning text-warning px-3 py-2 rounded-pill d-none" id="homeDuyuruModalEtkinlikTarih" style="font-size: 11px;"></span>
                            </div>
                        </div>
                        <div id="homeDuyuruModalIcerik" class="duyuru-modal-body-content text-secondary leading-relaxed pt-2" style="font-size: 15px; word-break: break-word;">
                        </div>
                    </div>
                    <div class="modal-footer bg-light py-3 border-0">
                        <button type="button" class="btn btn-secondary px-4 fw-semibold shadow-sm" data-bs-dismiss="modal">Kapat</button>
                    </div>
                </div>
            </div>
        </div>

        <script>
            function openHomeDuyuruModal(el) {
                let duyuruData;
                try {
                    const raw = typeof el === 'string' ? el : el.getAttribute('data-duyuru');
                    duyuruData = typeof raw === 'string' ? JSON.parse(raw) : raw;
                } catch(e) {
                    console.error('Duyuru verisi okunamadı', e);
                    return;
                }

                if (!duyuruData) return;

                $('#homeDuyuruModalBaslik').text(duyuruData.baslik || '');
                $('#homeDuyuruModalTarih').html('<i class="bx bx-calendar me-1"></i> Yayın: ' + (duyuruData.tarih || ''));

                if (duyuruData.etkinlik_tarihi) {
                    $('#homeDuyuruModalEtkinlikTarih').html('<i class="bx bx-time-five me-1"></i> Son Tarih: ' + duyuruData.etkinlik_tarihi).removeClass('d-none');
                } else {
                    $('#homeDuyuruModalEtkinlikTarih').addClass('d-none');
                }

                if (duyuruData.resim) {
                    $('#homeDuyuruModalResim').attr('src', duyuruData.resim);
                    $('#homeDuyuruModalResimContainer').removeClass('d-none');
                } else {
                    $('#homeDuyuruModalResimContainer').addClass('d-none');
                }

                let icerikHtml = duyuruData.icerik || '';
                if (!/<[a-z][\s\S]*>/i.test(icerikHtml)) {
                    icerikHtml = icerikHtml.split(/\r?\n\r?\n/).map(p => '<p>' + p.replace(/\r?\n/g, '<br>') + '</p>').join('');
                }
                $('#homeDuyuruModalIcerik').html(icerikHtml);

                $('#modalDuyuruDetay').modal('show');
            }
        </script>

        <!-- Log Detay Modal - Premium Design -->
        <style>
            #modalLogDetay .modal-content {
                border: none;
                border-radius: 20px;
                overflow: hidden;
                box-shadow: 0 25px 70px rgba(0, 0, 0, 0.18);
            }

            #modalLogDetay .log-modal-header {
                background: linear-gradient(135deg, #4361ee 0%, #3a0ca3 100%);
                padding: 1.5rem 1.75rem;
                position: relative;
                overflow: hidden;
            }

            #modalLogDetay .log-modal-header::before {
                content: '';
                position: absolute;
                top: -40px;
                right: -40px;
                width: 140px;
                height: 140px;
                background: rgba(255, 255, 255, 0.07);
                border-radius: 50%;
            }

            #modalLogDetay .log-modal-header::after {
                content: '';
                position: absolute;
                bottom: -50px;
                left: 30px;
                width: 100px;
                height: 100px;
                background: rgba(255, 255, 255, 0.05);
                border-radius: 50%;
            }

            #modalLogDetay .modal-icon-wrap {
                width: 44px;
                height: 44px;
                background: rgba(255, 255, 255, 0.15);
                border-radius: 12px;
                display: flex;
                align-items: center;
                justify-content: center;
                backdrop-filter: blur(6px);
                flex-shrink: 0;
            }

            #modalLogDetay .log-meta-card {
                background: #f8f9fc;
                border: 1px solid #e9ecf3;
                border-radius: 12px;
                padding: 0.85rem 1rem;
                transition: border-color 0.2s;
            }

            #modalLogDetay .log-meta-card:hover {
                border-color: #4361ee44;
            }

            #modalLogDetay .log-meta-label {
                font-size: 0.7rem;
                font-weight: 600;
                text-transform: uppercase;
                letter-spacing: 0.06em;
                color: #8a94ad;
                margin-bottom: 3px;
            }

            #modalLogDetay .log-meta-value {
                font-size: 0.925rem;
                font-weight: 700;
                color: #2d3a56;
                margin: 0;
                line-height: 1.3;
            }

            #modalLogDetay .log-content-box {
                background: linear-gradient(135deg, #f8f9fc 0%, #f0f3ff 100%);
                border: 1px solid #dde2f1;
                border-radius: 14px;
                padding: 1.1rem 1.25rem;
                min-height: 60px;
            }

            #modalLogDetay .log-content-box .change-table {
                border-radius: 10px;
                overflow: hidden;
                border: 1px solid #dde2f1;
                margin-top: 0.75rem;
            }

            #modalLogDetay .log-content-box .change-table thead th {
                background: #4361ee;
                color: #fff;
                font-size: 0.78rem;
                font-weight: 600;
                letter-spacing: 0.04em;
                padding: 0.6rem 0.9rem;
                border: none;
            }

            #modalLogDetay .log-content-box .change-table tbody td {
                padding: 0.55rem 0.9rem;
                font-size: 0.85rem;
                border-color: #eaecf4;
                vertical-align: middle;
            }

            #modalLogDetay .log-content-box .change-table tbody tr:hover td {
                background: #f0f3ff;
            }

            #modalLogDetay .log-content-box .change-table .field-cell {
                font-weight: 600;
                color: #4361ee;
                width: 32%;
            }

            #modalLogDetay .change-arrow {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                font-size: 0.82rem;
            }

            #modalLogDetay .change-arrow .from-val {
                background: #fee2e2;
                color: #b91c1c;
                padding: 1px 8px;
                border-radius: 20px;
                font-size: 0.78rem;
            }

            #modalLogDetay .change-arrow .to-val {
                background: #dcfce7;
                color: #15803d;
                padding: 1px 8px;
                border-radius: 20px;
                font-size: 0.78rem;
            }

            #modalLogDetay .change-arrow .arrow-icon {
                color: #94a3b8;
                font-size: 1rem;
            }

            #modalLogDetay .log-type-badge {
                display: inline-flex;
                align-items: center;
                gap: 5px;
                padding: 3px 10px;
                border-radius: 20px;
                font-size: 0.75rem;
                font-weight: 700;
                letter-spacing: 0.03em;
            }

            #modalLogDetay .modal-body {
                padding: 1.5rem 1.75rem 1rem;
            }

            #modalLogDetay .modal-footer {
                padding: 1rem 1.75rem 1.5rem;
                border-top: 1px solid #eaecf4;
                background: #fcfcff;
            }

            #modalLogDetay .btn-close-modal {
                background: linear-gradient(135deg, #4361ee, #3a0ca3);
                color: #fff;
                border: none;
                padding: 0.55rem 1.75rem;
                border-radius: 10px;
                font-size: 0.875rem;
                font-weight: 600;
                transition: opacity 0.2s, transform 0.15s;
                box-shadow: 0 4px 14px rgba(67, 97, 238, 0.35);
            }

            #modalLogDetay .btn-close-modal:hover {
                opacity: 0.9;
                transform: translateY(-1px);
                color: #fff;
            }

            #modalLogDetay .section-divider {
                display: flex;
                align-items: center;
                gap: 10px;
                margin: 1.1rem 0 0.85rem;
                color: #8a94ad;
                font-size: 0.72rem;
                font-weight: 700;
                text-transform: uppercase;
                letter-spacing: 0.07em;
            }

            #modalLogDetay .section-divider::before,
            #modalLogDetay .section-divider::after {
                content: '';
                flex: 1;
                height: 1px;
                background: #e2e6f0;
            }
        </style>

        <div class="modal fade" id="modalLogDetay" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content">

                    <!-- Header -->
                    <div class="log-modal-header d-flex align-items-center gap-3" style="position:relative;z-index:1;">
                        <div class="modal-icon-wrap">
                            <i class="bx bx-bell text-white fs-5"></i>
                        </div>
                        <div class="flex-grow-1">
                            <h5 class="mb-0 text-white fw-bold" style="font-size:1rem;letter-spacing:0.01em;">Bildirim Detayı
                            </h5>
                            <small class="text-white" style="opacity:0.65;font-size:0.75rem;">Sistem Olay Kaydı</small>
                        </div>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                            aria-label="Kapat"></button>
                    </div>

                    <!-- Body -->
                    <div class="modal-body">

                        <!-- Meta Kartlar -->
                        <div class="row g-3 mb-1">
                            <div class="col-md-5">
                                <div class="log-meta-card h-100">
                                    <div class="log-meta-label"><i class="bx bx-tag me-1"></i>İşlem Tipi</div>
                                    <p id="logDetayTitle" class="log-meta-value">-</p>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="log-meta-card h-100">
                                    <div class="log-meta-label"><i class="bx bx-user me-1"></i>İşlemi Yapan</div>
                                    <p id="logDetayUser" class="log-meta-value">-</p>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="log-meta-card h-100">
                                    <div class="log-meta-label"><i class="bx bx-calendar me-1"></i>Tarih</div>
                                    <p id="logDetayDate" class="log-meta-value" style="font-size:0.82rem;">-</p>
                                </div>
                            </div>
                        </div>

                        <!-- İçerik -->
                        <div class="section-divider">İçerik Detayı</div>
                        <div id="logDetayContent" class="log-content-box"
                            style="white-space:pre-wrap;line-height:1.65;font-size:0.875rem;color:#374151;">-</div>

                    </div>

                    <!-- Footer -->
                    <div class="modal-footer justify-content-end gap-2">
                        <button type="button" class="btn-close-modal" data-bs-dismiss="modal">
                            <i class="bx bx-x me-1"></i>Kapat
                        </button>
                    </div>

                </div>
            </div>
        </div>

        <div class="modal fade" id="modalAvansOnay" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title"><i class="bx bx-check-circle me-2"></i>Avans Onayı</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <form id="formAvansOnay">
                        <input type="hidden" name="id" id="avans_onay_id">
                        <input type="hidden" name="action" value="avans-onayla">
                        <div class="modal-body">
                            <div class="alert alert-success">
                                <strong id="avans_onay_personel"></strong> personelinin
                                <strong id="avans_onay_tutar"></strong> tutarındaki avans talebini onaylamak istediğinize emin
                                misiniz?
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Açıklama (Opsiyonel)</label>
                                <textarea class="form-control" name="aciklama" rows="2"
                                    placeholder="Onay açıklaması..."></textarea>
                            </div>
                            <div class="form-check">
                                <input type="hidden" name="hesaba_isle" value="1">
                                <input class="form-check-input" type="checkbox" id="hesabaIsle" value="1" checked disabled>
                                <label class="form-check-label" for="hesabaIsle">
                                    Avansı bordroya kesinti olarak işle
                                </label>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                            <button type="submit" class="btn btn-success"><i class="bx bx-check me-1"></i>Onayla</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="modal fade" id="modalAvansRed" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title"><i class="bx bx-x-circle me-2"></i>Avans Reddi</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <form id="formAvansRed">
                        <input type="hidden" name="id" id="avans_red_id">
                        <input type="hidden" name="action" value="avans-reddet">
                        <div class="modal-body">
                            <div class="alert alert-danger">
                                <strong id="avans_red_personel"></strong> personelinin avans talebini reddetmek istediğinize
                                emin misiniz?
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Red Açıklaması <span class="text-danger">*</span></label>
                                <textarea class="form-control" name="aciklama" rows="3"
                                    placeholder="Red sebebini açıklayınız..." required></textarea>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                            <button type="submit" class="btn btn-danger"><i class="bx bx-x me-1"></i>Reddet</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="modal fade" id="modalIzinOnay" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title"><i class="bx bx-calendar-check me-2"></i>İzin Onayı</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <form id="formIzinOnay">
                        <input type="hidden" name="id" id="izin_onay_id">
                        <input type="hidden" name="action" value="izin-onayla">
                        <div class="modal-body">
                            <div class="alert alert-success">
                                <strong id="izin_onay_personel"></strong> personelinin
                                <strong id="izin_onay_gun"></strong> günlük <strong id="izin_onay_tur"></strong> talebini
                                onaylamak istediğinize emin misiniz?
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Açıklama (Opsiyonel)</label>
                                <textarea class="form-control" name="aciklama" rows="2"
                                    placeholder="Onay açıklaması..."></textarea>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                            <button type="submit" class="btn btn-success"><i class="bx bx-check me-1"></i>Onayla</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="modal fade" id="modalIzinRed" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title"><i class="bx bx-x-circle me-2"></i>İzin Reddi</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <form id="formIzinRed">
                        <input type="hidden" name="id" id="izin_red_id">
                        <input type="hidden" name="action" value="izin-reddet">
                        <div class="modal-body">
                            <div class="alert alert-danger">
                                <strong id="izin_red_personel"></strong> personelinin izin talebini reddetmek istediğinize emin
                                misiniz?
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Red Açıklaması <span class="text-danger">*</span></label>
                                <textarea class="form-control" name="aciklama" rows="3"
                                    placeholder="Red sebebini açıklayınız..." required></textarea>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                            <button type="submit" class="btn btn-danger"><i class="bx bx-x me-1"></i>Reddet</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="modal fade" id="modalTalepCozuldu" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title"><i class="bx bx-check-circle me-2"></i>Talep Çözümü</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <form id="formTalepCozuldu">
                        <input type="hidden" name="id" id="talep_cozuldu_id">
                        <input type="hidden" name="action" value="talep-cozuldu">
                        <div class="modal-body">
                            <div class="alert alert-success">
                                <strong id="talep_cozuldu_baslik"></strong> talebini çözüldü olarak işaretlemek istediğinize
                                emin misiniz?
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Çözüm Açıklaması</label>
                                <textarea class="form-control" name="aciklama" rows="3"
                                    placeholder="Çözüm hakkında bilgi veriniz..."></textarea>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                            <button type="submit" class="btn btn-success"><i class="bx bx-check me-1"></i>Çözüldü Olarak
                                İşaretle</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <link rel="stylesheet" href="assets/css/home-dashboard-widgets.css?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/css/home-dashboard-widgets.css'); ?>">

        <link rel="stylesheet" href="assets/libs/gridstack/gridstack.min.css">
        <link rel="stylesheet" href="assets/css/dashboard-gridstack.css?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/css/dashboard-gridstack.css'); ?>">
        <script src="assets/libs/gridstack/gridstack-all.js"></script>
        <script src="assets/js/dashboard-gridstack.js?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/js/dashboard-gridstack.js'); ?>"></script>
        <script>window.__DASH_SAVED_SETTINGS = <?php echo json_encode(is_array($saved_settings ?? null) ? $saved_settings : new \stdClass(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>;</script>
        <?php
        $dgPersonelId = (int) ($_SESSION['user']->personel_id ?? 0);
        if ($dgPersonelId <= 0 && !empty($_SESSION['user']->adi_soyadi)) {
            try {
                $dgPersonelId = (int) ($personelModel->findByAdiSoyadi((string) $_SESSION['user']->adi_soyadi)->id ?? 0);
            } catch (\Throwable $e) {
                $dgPersonelId = 0;
            }
        }
        if ($dgPersonelId > 0) {
            try {
                $dgPersonel = $personelModel->find($dgPersonelId);
                $dgTs = !empty($dgPersonel->dogum_tarihi) ? strtotime((string) $dgPersonel->dogum_tarihi) : false;
                if ($dgTs !== false && date('m-d', $dgTs) === date('m-d')) {
                    $dgAd = preg_split('/\s+/u', trim((string) ($dgPersonel->adi_soyadi ?? '')));
                    echo '<script>window.PWA_DOGUM_GUNU = ' . json_encode(['aktif' => true, 'tarih' => date('Y-m-d'), 'hesap' => 'web_' . (int) ($_SESSION['user']->id ?? 0), 'ad' => $dgAd[0] ?? ''], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
                    echo '<script src="views/personel-pwa/assets/js/dogum-gunu.js?v=' . (int) @filemtime(__DIR__ . '/personel-pwa/assets/js/dogum-gunu.js') . '"></script>';
                }
            } catch (\Throwable $e) {
                error_log('Doğum günü konfeti hatası: ' . $e->getMessage());
            }
        }
        ?>
        <script>window.HOME_DASH_CFG = <?php echo json_encode([
            'months' => $months,
            'totals' => $totals,
            'userId' => (string) ($_SESSION['user_id'] ?? ''),
            'userIdInt' => (int) ($_SESSION['user_id'] ?? 0),
            'firmaKoduInt' => (string) (int) ($_SESSION['firma_kodu'] ?? 17),
            'firmaKoduRaw' => (string) ($_SESSION['firma_kodu'] ?? 17),
            'today' => date('Y-m-d'),
            'dbSettingsJson' => $dbSettingsJson ? (string) $dbSettingsJson : null,
            'dbOrderJson' => $dbOrderJson ? (string) $dbOrderJson : null,
            'dbFreeLayout' => $dbFreeLayout !== null ? $dbFreeLayout : null,
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>
        <script src="assets/js/pages/home-dashboard.js?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/js/pages/home-dashboard.js'); ?>"></script>
        <?php
} else {
    //Alert::danger("Bu sayfaya erişim yetkiniz yok!");
    /**Personelin yetkili olduğu ilk sayfaya yönlendir */
    $permissionModel = new PermissionsModel();
    $permissionModel->redirectFirstPersmissionPage();
}
