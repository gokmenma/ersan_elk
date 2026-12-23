<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__, 2) . '/Autoloader.php';
require_once __DIR__ . '/render_widgets.php';

use App\Model\PuantajModel;
use App\Model\EndeksOkumaModel;
use App\Model\PermissionPolicyModel;
use App\Service\Gate;
use App\Service\SayacDegisimService;

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
\App\Helper\ResponseCompression::enable();

if (!function_exists('safeJsonEncode')) {
    function safeJsonEncode($data): string
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
        $json = json_encode($data, $flags);

        if ($json === false) {
            $json = json_encode(
                ['status' => 'error', 'message' => 'JSON encode failed: ' . json_last_error_msg()],
                $flags
            );
        }

        return $json === false ? '{"status":"error","message":"JSON encode failed"}' : $json;
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // PERF: Session değişkenlerini oku ve session lock'ı hemen serbest bırak.
    $firmaId = $_SESSION['firma_id'] ?? 0;
    $userId = $_SESSION['user_id'] ?? 0;
    $firmaKodu = $_SESSION['firma_kodu'] ?? 17;
    session_write_close();

    $settingsModel = new \App\Model\SettingsModel();
    $dbSettingsJson = $settingsModel->getSettingByUser('dashboard_settings', $userId, $firmaId);
    $dbFreeLayout = $settingsModel->getSettingByUser('switch_free_layout', $userId, $firmaId);
    $saved_settings = $dbSettingsJson ? (json_decode($dbSettingsJson, true) ?: []) : [];
    $dashboard_is_free = false;

    $action = $_POST['action'] ?? '';
    if ($firmaId <= 0 || $userId <= 0) {
        http_response_code(403);
        echo safeJsonEncode(['status' => 'error', 'message' => 'Oturum süresi doldu.']);
        exit;
    }
    $permissionPolicy = new PermissionPolicyModel();
    if ($permissionPolicy->isReady()) {
        Gate::authorizeApiPolicy('home/api', (string) $action);
    }
    $puantajModel = new PuantajModel();
    $aylar = ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
    $aylarUzun = ["Ocak", "Şubat", "Mart", "Nisan", "Mayıs", "Haziran", "Temmuz", "Ağustos", "Eylül", "Ekim", "Kasım", "Aralık"];

    // CACHE HELPER
    $getWidgetCache = function($key) use ($firmaId, $userId) {
        $cachePath = dirname(__DIR__, 2) . "/cache/dashboard/widget_v7_{$firmaId}_{$userId}_{$key}.html";
        if (file_exists($cachePath) && (time() - filemtime($cachePath)) < 300) {
            return file_get_contents($cachePath);
        }
        return null;
    };

    $setWidgetCache = function($key, $html) use ($firmaId, $userId) {
        $dir = dirname(__DIR__, 2) . "/cache/dashboard";
        if (!is_dir($dir)) mkdir($dir, 0777, true);
        $cachePath = "$dir/widget_v7_{$firmaId}_{$userId}_{$key}.html";
        file_put_contents($cachePath, $html);
    };

    $getDataCache = function($key) use ($firmaId) {
        $cachePath = dirname(__DIR__, 2) . "/cache/dashboard/data_{$firmaId}_{$key}.json";
        if (file_exists($cachePath) && (time() - filemtime($cachePath)) < 300) {
            return json_decode(file_get_contents($cachePath), true);
        }
        return null;
    };

    $setDataCache = function($key, $data) use ($firmaId) {
        $dir = dirname(__DIR__, 2) . "/cache/dashboard";
        if (!is_dir($dir)) mkdir($dir, 0777, true);
        $cachePath = "$dir/data_{$firmaId}_{$key}.json";
        file_put_contents($cachePath, safeJsonEncode($data));
    };

    try {
        switch ($action) {
            case 'save-dashboard-settings':
                $settings = $_POST['settings'] ?? '{}';
                $order = $_POST['order'] ?? '[]';
                $isFree = $_POST['is_free'] ?? 'false';
                
                $settingsModel = new \App\Model\SettingsModel();
                $ok = $settingsModel->upsertMultipleSettings([
                    'dashboard_settings' => $settings,
                    'dashboard_order' => $order,
                    'switch_free_layout' => $isFree
                ], $firmaId, $userId);
                
                echo safeJsonEncode(['status' => $ok ? 'success' : 'error']);
                exit;

            case 'get-calendar-alarms':
                $year = (int)($_POST['year'] ?? date('Y'));
                $month = (int)($_POST['month'] ?? date('n'));
                if ($month < 1) {
                    $month = 12;
                    $year--;
                } elseif ($month > 12) {
                    $month = 1;
                    $year++;
                }

                if (($_POST['layout'] ?? '') === 'hero') {
                    $heroAlarmlar = homeHeroTakvimAlarmlari((int) $firmaId, (int) $userId, $year, $month);
                    echo safeJsonEncode([
                        'status' => 'success',
                        'html' => renderWidget('widget-hero-takvim', ['takvim_alarmlar' => $heroAlarmlar, 'secili_yil' => $year, 'secili_ay' => $month]),
                        'year' => $year,
                        'month' => $month,
                        'count' => count($heroAlarmlar)
                    ]);
                    exit;
                }

                $startDate = sprintf('%04d-%02d-01', $year, $month);
                $endDate = date('Y-m-t', strtotime($startDate));

                $gorevModel = new \App\Model\GorevModel();
                $evrakModel = new \App\Model\EvrakTakipModel();
                $takvimGorevler = $gorevModel->getTakvimGorevler($firmaId, $userId, $startDate, $endDate);
                $takvimEvraklar = $evrakModel->getTakvimEvraklar($firmaId, $startDate, $endDate);

                $takvimAlarmlar = [];
                foreach ($takvimGorevler as $g) {
                    $takvimAlarmlar[] = [
                        'tur' => 'gorev',
                        'id' => $g->id,
                        'tarih' => $g->tarih,
                        'saat' => $g->saat,
                        'baslik' => $g->baslik,
                        'liste_adi' => $g->liste_adi,
                        'url' => 'index.php?p=gorevler/list&task_id=' . $g->id,
                    ];
                }
                foreach ($takvimEvraklar as $e) {
                    $takvimAlarmlar[] = [
                        'tur' => 'evrak',
                        'id' => $e->id,
                        'tarih' => $e->son_tarih,
                        'saat' => null,
                        'baslik' => !empty($e->konu) ? $e->konu : (string) $e->kurum_adi,
                        'alt' => 'Cevap son günü · ' . trim((!empty($e->kurum_adi) ? $e->kurum_adi : '') . (!empty($e->evrak_no) ? ' · No: ' . $e->evrak_no : ''), ' ·'),
                        'liste_adi' => $e->konu,
                        'url' => 'index.php?p=evrak-takip/list&evrak=' . rawurlencode(\App\Helper\Security::encrypt((int) $e->id)),
                    ];
                }
                usort($takvimAlarmlar, function($a, $b) {
                    return strcmp($a['tarih'], $b['tarih']);
                });

                $html = renderWidget('widget-takvim-alarmlar', [
                    'takvim_alarmlar' => $takvimAlarmlar,
                    'secili_yil' => $year,
                    'secili_ay' => $month
                ]);

                echo safeJsonEncode([
                    'status' => 'success',
                    'html' => $html,
                    'year' => $year,
                    'month' => $month,
                    'count' => count($takvimAlarmlar)
                ]);
                exit;

            case 'batch-load-all':
                $widgetIds = $_POST['widgets'] ?? [];
                $widths = $_POST['widths'] ?? [];
                $force = isset($_POST['force']) && $_POST['force'] == 'true';
                $statsIstendi = ($_POST['stats'] ?? '1') !== '0';
                $response = ['status' => 'success', 'results' => [], 'stats' => null];

                // 1. Stats
                $stats = $force || !$statsIstendi ? null : $getDataCache('operational_stats');
                if (!$stats && $statsIstendi) {
                    $endeksModel = new EndeksOkumaModel();
                    $sayacService = new SayacDegisimService();
                    $ihbarModel = new \App\Model\IhbarModel();
                    $dailyWorkStats = $puantajModel->getDailyStats();
                    $monthlyWorkStats = $puantajModel->getMonthlyStats();
                    $dailyReadingTur = $endeksModel->getOkumaTurStats(date('Y-m-d'), date('Y-m-d'));
                    $monthlyReadingTur = $endeksModel->getOkumaTurStats();
                    $dailyReadingTotal = $dailyReadingTur['toplam'];
                    $monthlyReadingTotal = $monthlyReadingTur['toplam'];
                    $sayacDailyStats = $sayacService->getDailyStats();
                    $sayacMonthlyStats = $sayacService->getMonthlyStats();
                    $kacakDailyTotal = $puantajModel->getKacakDailyStats();
                    $kacakMonthlyTotal = $puantajModel->getKacakMonthlyStats();
                    $ihbarDailyTotal = $ihbarModel->getDailyStats();
                    $ihbarMonthlyTotal = $ihbarModel->getMonthlyStats();

                    $lastUpdateEndeks = null; $lastUpdateIsler = null; $lastUpdateSayac = null;
                    $lastUserEndeks = null; $lastUserIsler = null; $lastUserSayac = null;
                    try {
                        $db = $puantajModel->getDb();
                        $stmtUpdates = $db->prepare("SELECT
                                (SELECT MAX(created_at) FROM endeks_okuma WHERE firma_id = :firma_id AND created_at >= CURDATE()) AS last_update_endeks,
                                (SELECT MAX(created_at) FROM yapilan_isler WHERE firma_id = :firma_id AND created_at >= CURDATE()) AS last_update_isler,
                                (SELECT MAX(created_at) FROM sayac_degisim WHERE firma_id = :firma_id AND created_at >= CURDATE()) AS last_update_sayac");
                        $stmtUpdates->execute([':firma_id' => $firmaId]);
                        $updates = $stmtUpdates->fetch(PDO::FETCH_ASSOC) ?: [];
                        $lastUpdateEndeks = $updates['last_update_endeks'] ?? null;
                        $lastUpdateIsler = $updates['last_update_isler'] ?? null;
                        $lastUpdateSayac = $updates['last_update_sayac'] ?? null;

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
                        $lastUserIsler = $findUser(['Online Kesme/Açma Sorgulama', 'Online Puantaj Sorgulama']);
                        $lastUserEndeks = $findUser(['Online Endeks Okuma Sorgulama', 'Online İcmal (Endeks Okuma) Sorgulama']);
                        $lastUserSayac = $findUser(['Online Sayaç Değişim Sorgulama']);
                    } catch (\Exception $e) {}

                    $stats = [
                        'daily' => ['muhurleme' => (int)($dailyWorkStats->muhurleme ?? 0), 'kesme_acma' => (int)($dailyWorkStats->kesme_acma ?? 0), 'endeks_okuma' => (int)($dailyReadingTotal ?? 0), 'endeks_normal' => $dailyReadingTur['normal'], 'endeks_kiyas' => $dailyReadingTur['kiyas'], 'sayac_degisimi' => (int)($sayacDailyStats->sayac_degisimi ?? 0), 'kacak' => (int)($kacakDailyTotal->toplam ?? 0), 'kacak_onaylanan' => (int)($kacakDailyTotal->onaylanan ?? 0), 'ihbar' => (int)($ihbarDailyTotal->toplam ?? 0), 'ihbar_olumlu' => (int)($ihbarDailyTotal->olumlu ?? 0)],
                        'monthly' => ['muhurleme' => (int)($monthlyWorkStats->muhurleme ?? 0), 'kesme_acma' => (int)($monthlyWorkStats->kesme_acma ?? 0), 'endeks_okuma' => (int)($monthlyReadingTotal ?? 0), 'endeks_normal' => $monthlyReadingTur['normal'], 'endeks_kiyas' => $monthlyReadingTur['kiyas'], 'sayac_degisimi' => (int)($sayacMonthlyStats->sayac_degisimi ?? 0), 'kacak' => (int)($kacakMonthlyTotal->toplam ?? 0), 'kacak_onaylanan' => (int)($kacakMonthlyTotal->onaylanan ?? 0), 'ihbar' => (int)($ihbarMonthlyTotal->toplam ?? 0), 'ihbar_olumlu' => (int)($ihbarMonthlyTotal->olumlu ?? 0)],
                        'last_update' => ['isler' => $lastUpdateIsler, 'isler_user' => $lastUserIsler, 'endeks' => $lastUpdateEndeks, 'endeks_user' => $lastUserEndeks, 'sayac' => $lastUpdateSayac, 'sayac_user' => $lastUserSayac]
                    ];
                    $setDataCache('operational_stats', $stats);
                }
                $response['stats'] = is_array($stats) ? homeStatsFilterByPermission($stats) : $stats;

                // 2. Widgets
                $personelModel = new \App\Model\PersonelModel();
                $avansModel = new \App\Model\AvansModel();
                $izinModel = new \App\Model\PersonelIzinleriModel();
                $aracModel = new \App\Model\AracModel();
                $talepModel = new \App\Model\TalepModel();
                $nobetModel = new \App\Model\NobetModel();
                $gorevModel = new \App\Model\GorevModel();
                $systemLogModel = new \App\Model\SystemLogModel();
                $hareketModel = new \App\Model\PersonelHareketleriModel();

                foreach ($widgetIds as $index => $widgetId) {
                    if (!homeWidgetAllowed((string) $widgetId)) { continue; }
                    $cacheHtml = ($force || $widgetId === 'widget-bildirimler' || $widgetId === 'widget-takvim-alarmlar' || $widgetId === 'widget-gorev-evrak-takvimi') ? null : $getWidgetCache($widgetId);
                    if ($cacheHtml) { $response['results'][$widgetId] = $cacheHtml; continue; }

                    $data = []; $data['width'] = $widths[$index] ?? null;
                    try {
                        if ($widgetId == 'widget-personel-arac-ozet') {
                            if (\App\Service\Gate::allows('personel_listesi')) {
                                $data['istatistik'] = $personelModel->personelSayilari('personel');
                                $data['saha_ozet'] = $hareketModel->getSahaGunOzeti($firmaId, null, null, $personelModel->getRestrictedDeptArray());
                                $data['gec_kalan_sayisi'] = $data['saha_ozet']['gec_kalan'];
                            }
                            if (\App\Service\Gate::allows('arac_takip_yonetim')) {
                                $aracStats = $aracModel->getStats();
                                $data['toplam_aktif_arac'] = $aracStats->aktif_arac ?? 0;
                                $data['servisteki_arac'] = $aracModel->getServistekiAracSayisi();
                                $data['bosta_arac'] = $aracStats->bosta_arac ?? 0;
                                $data['saha_arac'] = max(0, $data['toplam_aktif_arac'] - $data['servisteki_arac'] - $data['bosta_arac']);
                                $aracToplam = $data['toplam_aktif_arac'] ?: 1;
                                $data['aktif_a_yuzde'] = ($data['saha_arac'] / $aracToplam) * 100;
                                $data['servis_a_yuzde'] = ($data['servisteki_arac'] / $aracToplam) * 100;
                                $data['bosta_a_yuzde'] = ($data['bosta_arac'] / $aracToplam) * 100;
                                $data['arac_gun_ozet'] = (new \App\Model\AracKmBildirimModel())->getGunlukDurumOzeti((int) $firmaId);
                            }
                        } elseif ($widgetId == 'widget-personel-ozet' || $widgetId == 'widget-personel-ozeti') {
                            $data['istatistik'] = $personelModel->personelSayilari('personel');
                            $data['saha_ozet'] = $hareketModel->getSahaGunOzeti($firmaId, null, null, $personelModel->getRestrictedDeptArray());
                            $data['gec_kalan_sayisi'] = $data['saha_ozet']['gec_kalan'];
                        } elseif ($widgetId == 'widget-dogum-gunleri') {
                            if (!\App\Service\Gate::allows('personel_listesi')) {
                                continue;
                            }
                            $data['dogum_gunleri'] = (new \App\Model\DogumGunuBildirimModel())->getTumDogumGunleri((int) $firmaId);
                        } elseif ($widgetId == 'widget-arac-ozet' || $widgetId == 'widget-arac-ozeti') {
                            $aracStats = $aracModel->getStats();
                            $data['toplam_aktif_arac'] = $aracStats->aktif_arac ?? 0;
                            $data['servisteki_arac'] = $aracModel->getServistekiAracSayisi();
                            $data['bosta_arac'] = $aracStats->bosta_arac ?? 0;
                            $data['saha_arac'] = max(0, $data['toplam_aktif_arac'] - $data['servisteki_arac'] - $data['bosta_arac']);
                            $total_for_calc = $data['toplam_aktif_arac'] ?: 1;
                            $data['aktif_a_yuzde'] = ($data['saha_arac'] / $total_for_calc) * 100;
                            $data['servis_a_yuzde'] = ($data['servisteki_arac'] / $total_for_calc) * 100;
                            $data['bosta_a_yuzde'] = ($data['bosta_arac'] / $total_for_calc) * 100;
                        } elseif ($widgetId == 'widget-bekleyen-talepler' || $widgetId == 'widget-talep-nobet-ozet') {
                            $ozetTalepIzni = true;
                            if ($widgetId == 'widget-talep-nobet-ozet') {
                                $ozetTalepIzni = \App\Service\Gate::allows('talepler');
                                $data['ozet_talep_izni'] = $ozetTalepIzni;
                                if (\App\Service\Gate::allows('nobet/list')) {
                                    $data['nobetciler'] = $nobetModel->getNobetlerByTarih(date('Y-m-d'));
                                }
                                if (\App\Service\Gate::allows('personel-takip/list')) {
                                    $data['gec_kalan_sayisi'] = $hareketModel->getGecKalanlarCount($firmaId);
                                }
                            }
                            if ($ozetTalepIzni) {
                            $data['personel_talep_sayisi'] = homeBekleyenTalepSayisi((int) $firmaId);
                            }
                        } elseif ($widgetId == 'widget-nobetciler') {
                            $data['nobetciler'] = $nobetModel->getNobetlerByTarih(date('Y-m-d'));
                        } elseif ($widgetId == 'widget-takvim-alarmlar' || $widgetId == 'widget-gorev-evrak-takvimi') {
                            $targetYear = (int)date('Y');
                            $targetMonth = (int)date('n');
                            $startDate = sprintf('%04d-%02d-01', $targetYear, $targetMonth);
                            $endDate = date('Y-m-t', strtotime($startDate));
                            
                            $evrakModel = new \App\Model\EvrakTakipModel();
                            $takvimGorevler = $gorevModel->getTakvimGorevler($firmaId, $userId, $startDate, $endDate);
                            $takvimEvraklar = $evrakModel->getTakvimEvraklar($firmaId, $startDate, $endDate);
                            
                            $takvimAlarmlar = [];
                            foreach ($takvimGorevler as $g) {
                                $takvimAlarmlar[] = [
                                    'tur' => 'gorev',
                                    'id' => $g->id,
                                    'tarih' => $g->tarih,
                                    'saat' => $g->saat,
                                    'baslik' => $g->baslik,
                                    'liste_adi' => $g->liste_adi,
                                    'url' => 'index.php?p=gorevler/list&task_id=' . $g->id,
                                ];
                            }
                            foreach ($takvimEvraklar as $e) {
                                $takvimAlarmlar[] = [
                                    'tur' => 'evrak',
                                    'id' => $e->id,
                                    'tarih' => $e->son_tarih,
                                    'saat' => null,
                                    'baslik' => !empty($e->konu) ? $e->konu : (string) $e->kurum_adi,
                                    'alt' => 'Cevap son günü · ' . trim((!empty($e->kurum_adi) ? $e->kurum_adi : '') . (!empty($e->evrak_no) ? ' · No: ' . $e->evrak_no : ''), ' ·'),
                                    'liste_adi' => $e->konu,
                                    'url' => 'index.php?p=evrak-takip/list&evrak=' . rawurlencode(\App\Helper\Security::encrypt((int) $e->id)),
                                ];
                            }
                            usort($takvimAlarmlar, function($a, $b) {
                                return strcmp($a['tarih'], $b['tarih']);
                            });
                            
                            $data['takvim_alarmlar'] = $takvimAlarmlar;
                            $data['secili_yil'] = $targetYear;
                            $data['secili_ay'] = $targetMonth;
                        } elseif ($widgetId == 'widget-gorevler' || $widgetId == 'widget-yaklasan-gorevler') {
                            $data['yaklasan_gorevler'] = $gorevModel->getYaklasanGorevler($firmaId, $userId, 10);
                        } elseif ($widgetId == 'widget-bildirimler') {
                            $data['recent_logs'] = $systemLogModel->getRecentLogs(10, 0);
                            $data['personelLogs'] = $systemLogModel->getPersonelLoginLogs(10);
                            $data['kullaniciLogs'] = $systemLogModel->getUserLoginLogs(10);
                            if (\App\Service\Gate::allows('ai_is_ajani_arac_takip')) {
                                 $data['aiAgentLogs'] = $systemLogModel->getAiAgentLogs(10);
                            }
                        } elseif ($widgetId == 'widget-gec-kalanlar') {
                            $data['gec_kalan_sayisi'] = $hareketModel->getGecKalanlarCount($firmaId);
                        } elseif ($widgetId == 'widget-talepler') {
                            $canAvans = \App\Service\Gate::allows('avans_talepleri');
                            $avanslar = $canAvans ? $avansModel->getBekleyenAvanslarForDashboard(5) : [];
                            $izinler = $izinModel->getBekleyenIzinlerForDashboard(5);
                            $talepler = $talepModel->getBekleyenTaleplerForDashboard(5);

                            $nobet_all = [];
                            try {
                                $db = $nobetModel->getDb();
                                // Nöbet Değişim
                                $stmt = $db->prepare("SELECT dt.id, dt.talep_eden_id as personel_id, dt.talep_tarihi as tarih, dt.durum, n.nobet_tarihi, p1.adi_soyadi as talep_eden_adi, p2.adi_soyadi as talep_edilen_adi FROM nobet_degisim_talepleri dt LEFT JOIN nobetler n ON dt.nobet_id = n.id LEFT JOIN personel p1 ON dt.talep_eden_id = p1.id LEFT JOIN personel p2 ON dt.talep_edilen_id = p2.id WHERE dt.durum IN ('beklemede', 'personel_onayladi') AND n.firma_id = :firma_id AND n.nobet_tarihi >= CURDATE()");
                                $stmt->execute([':firma_id' => $firmaId]);
                                foreach ($stmt->fetchAll(PDO::FETCH_OBJ) as $nd) {
                                    $nobet_all[] = (object) [
                                        'tip' => 'Nöbet Değişim',
                                        'id' => $nd->id,
                                        'personel_id' => $nd->personel_id,
                                        'tarih' => $nd->tarih ?: $nd->nobet_tarihi,
                                        'durum' => $nd->durum,
                                        'detay' => ($nd->talep_eden_adi ?? 'Personel') . ' -> ' . ($nd->talep_edilen_adi ?? 'Personel') . ' (' . date('d.m.Y', strtotime($nd->nobet_tarihi)) . ')',
                                    ];
                                }

                                // Nöbet Mazeret
                                $stmt = $db->prepare("SELECT id, personel_id, nobet_tarihi as tarih, durum, mazeret_aciklama as detay FROM nobetler WHERE durum = 'mazeret_bildirildi' AND silinme_tarihi IS NULL AND firma_id = :firma_id AND nobet_tarihi >= CURDATE()");
                                $stmt->execute([':firma_id' => $firmaId]);
                                foreach ($stmt->fetchAll(PDO::FETCH_OBJ) as $nm) {
                                    $nobet_all[] = (object) [
                                        'tip' => 'Nöbet Mazeret',
                                        'id' => $nm->id,
                                        'personel_id' => $nm->personel_id,
                                        'tarih' => $nm->tarih,
                                        'durum' => $nm->durum,
                                        'detay' => 'Mazeret Bildirimi: ' . date('d.m.Y', strtotime($nm->tarih)) . ' ' . ($nm->detay ?: ''),
                                    ];
                                }

                                // Nöbet Talebi
                                $stmt = $db->prepare("SELECT id, personel_id, nobet_tarihi as tarih, durum, aciklama as detay FROM nobetler WHERE durum = 'talep_edildi' AND silinme_tarihi IS NULL AND firma_id = :firma_id AND nobet_tarihi >= CURDATE()");
                                $stmt->execute([':firma_id' => $firmaId]);
                                foreach ($stmt->fetchAll(PDO::FETCH_OBJ) as $nt) {
                                    $nobet_all[] = (object) [
                                        'tip' => 'Nöbet Talebi',
                                        'id' => $nt->id,
                                        'personel_id' => $nt->personel_id,
                                        'tarih' => $nt->tarih,
                                        'durum' => $nt->durum,
                                        'detay' => 'Nöbet Talebi: ' . date('d.m.Y', strtotime($nt->tarih)) . ' ' . ($nt->detay ?: ''),
                                    ];
                                }
                            } catch (\Exception $e) {}

                            $all = array_merge($avanslar, $izinler, $talepler, $nobet_all);
                            usort($all, fn($a, $b) => strtotime($b->tarih) - strtotime($a->tarih));
                            $data['recent_requests'] = array_slice($all, 0, 10);
                            $pIds = array_values(array_filter(array_unique(array_column($data['recent_requests'], 'personel_id'))));
                            $data['personel_map'] = [];
                            if (!empty($pIds)) { $personeller = $personelModel->whereIn('id', $pIds); foreach ($personeller as $p) $data['personel_map'][$p->id] = $p; }
                        } elseif ($widgetId == 'widget-izindekiler') {
                            $data['izindekiler'] = $izinModel->getAktifIzinler(10);
                        } elseif ($widgetId == 'widget-aparat-kritik') {
                            try {
                                (new \App\Service\AparatStokService())->otomatikKirmaSenkronize((int) $firmaId);
                            } catch (\Throwable $ke) {
                                error_log('Aparat otomatik kırma senkronu: ' . $ke->getMessage());
                            }
                            $data['aparat_kritik'] = (new \App\Model\AparatStokModel())->kritikStoklar();
                        }
                        $html = renderWidget($widgetId, $data);
                        $setWidgetCache($widgetId, $html);
                        $response['results'][$widgetId] = $html;
                    } catch (Throwable $we) { $response['results'][$widgetId] = '<div class="alert alert-danger small p-2">Widget Error: ' . $we->getMessage() . '</div>'; }
                }
                echo safeJsonEncode($response);
                break;

            case 'get-work-type-stats':
                if (!\App\Service\Gate::allows('puantaj/raporlar')) { http_response_code(403); echo safeJsonEncode(['status' => 'error', 'message' => 'Bu veriyi görüntüleme yetkiniz bulunmamaktadır.']); exit; }
                $year = intval($_POST['year'] ?? date('Y'));
                $month = !empty($_POST['month']) ? intval($_POST['month']) : null;
                $stats = $puantajModel->getWorkTypeStats($year, $month);
                $formattedData = []; $workTypes = [];
                foreach ($stats as $row) {
                    if (!in_array($row->tur, $workTypes)) $workTypes[] = $row->tur;
                    $formattedData[$row->tur][$row->ay] = intval($row->toplam);
                }
                $series = [];
                foreach ($workTypes as $type) {
                    $data = [];
                    if ($month) $data[] = $formattedData[$type][$month] ?? 0;
                    else for ($i = 1; $i <= 12; $i++) $data[] = $formattedData[$type][$i] ?? 0;
                    $series[] = ['name' => $type, 'data' => $data];
                }
                echo safeJsonEncode(['status' => 'success', 'data' => ['series' => $series, 'categories' => $month ? [$aylarUzun[$month - 1]] : $aylar]]);
                break;

            case 'get-work-result-stats':
                if (!\App\Service\Gate::allows('puantaj/raporlar')) { http_response_code(403); echo safeJsonEncode(['status' => 'error', 'message' => 'Bu veriyi görüntüleme yetkiniz bulunmamaktadır.']); exit; }
                $year = intval($_POST['year'] ?? date('Y'));
                $month = !empty($_POST['month']) ? intval($_POST['month']) : date('n');
                $stats = $puantajModel->getWorkResultStats($year, $month);
                $seriesData = []; $categories = [];
                foreach ($stats as $row) {
                    $sonuc = $row->sonuc ?: 'Belirtilmemiş';
                    $categories[] = $sonuc;
                    $seriesData[] = intval($row->toplam);
                }
                echo safeJsonEncode(['status' => 'success', 'data' => ['series' => [['name' => 'İş Adeti', 'data' => $seriesData]], 'categories' => $categories, 'selected_month' => $aylarUzun[$month - 1]]]);
                break;

            case 'get-endeks-comparison':
                if (!\App\Service\Gate::allows('puantaj/raporlar')) { http_response_code(403); echo safeJsonEncode(['status' => 'error', 'message' => 'Bu veriyi görüntüleme yetkiniz bulunmamaktadır.']); exit; }
                $endeksModel = new EndeksOkumaModel();
                echo safeJsonEncode(['status' => 'success', 'data' => $endeksModel->getMonthlyComparisonByDay()]);
                break;

            case 'get-kesme-comparison':
                if (!\App\Service\Gate::allows('puantaj/raporlar')) { http_response_code(403); echo safeJsonEncode(['status' => 'error', 'message' => 'Bu veriyi görüntüleme yetkiniz bulunmamaktadır.']); exit; }
                $type = (string) ($_POST['type'] ?? $_POST['sonuc_tipi'] ?? 'olumlu');
                echo safeJsonEncode(['status' => 'success', 'data' => $puantajModel->getKesmeMonthlyComparisonByDay($type)]);
                break;

            case 'get-operasyon-donem':
                $donemKeys = [];
                if (\App\Service\Gate::allows('puantaj/raporlar')) {
                    $donemKeys = ['reading', 'reading_kiyas', 'cut_open', 'meter_change', 'sealing'];
                }
                if (\App\Service\Gate::allows('kacak_islemleri')) {
                    $donemKeys[] = 'illegal';
                }
                if ($donemKeys === []) { http_response_code(403); echo safeJsonEncode(['status' => 'error', 'message' => 'Bu veriyi görüntüleme yetkiniz bulunmamaktadır.']); exit; }
                $donemCacheKey = 'operasyon_donem_' . md5(implode(',', $donemKeys));
                $donemCacheDir = dirname(__DIR__, 2) . '/cache/dashboard';
                $donemCacheMtime = (int) @filemtime("$donemCacheDir/data_{$firmaId}_{$donemCacheKey}.json");
                $opsCacheMtime = (int) @filemtime("$donemCacheDir/data_{$firmaId}_operational_stats.json");
                $donemData = $opsCacheMtime > 0 && $donemCacheMtime > $opsCacheMtime ? $getDataCache($donemCacheKey) : null;
                if (!is_array($donemData)) {
                    $donemData = (new \App\Model\MobileDashboardModel())->contractProgress($donemKeys);
                    $setDataCache($donemCacheKey, $donemData);
                }
                echo safeJsonEncode(['status' => 'success', 'data' => $donemData]);
                break;

            case 'get-dashboard-operational-stats':
                // Legacy support (optional, can be redirected to batch-load-all)
                if (!\App\Service\Gate::allows('puantaj/raporlar')) { http_response_code(403); echo safeJsonEncode(['status' => 'error', 'message' => 'Bu veriyi görüntüleme yetkiniz bulunmamaktadır.']); exit; }
                $endeksModel = new EndeksOkumaModel();
                $sayacService = new SayacDegisimService();
                $dailyWorkStats = $puantajModel->getDailyStats();
                $monthlyWorkStats = $puantajModel->getMonthlyStats();
                $dailyReadingTotal = $endeksModel->getDailyStats();
                $monthlyReadingTotal = $endeksModel->getMonthlyStats();
                $dailyReadingTur = $endeksModel->getOkumaTurStats(date('Y-m-d'), date('Y-m-d'));
                $monthlyReadingTur = $endeksModel->getOkumaTurStats();
                $sayacDailyStats = $sayacService->getDailyStats();
                $sayacMonthlyStats = $sayacService->getMonthlyStats();
                $kacakDailyTotal = $puantajModel->getKacakDailyStats();
                $kacakMonthlyTotal = $puantajModel->getKacakMonthlyStats();
                echo safeJsonEncode(['status' => 'success', 'data' => ['daily' => ['muhurleme' => (int)($dailyWorkStats->muhurleme ?? 0), 'kesme_acma' => (int)($dailyWorkStats->kesme_acma ?? 0), 'endeks_okuma' => (int)($dailyReadingTotal ?? 0), 'endeks_normal' => $dailyReadingTur['normal'], 'endeks_kiyas' => $dailyReadingTur['kiyas'], 'sayac_degisimi' => (int)($sayacDailyStats->sayac_degisimi ?? 0), 'kacak' => (int)($kacakDailyTotal->toplam ?? 0), 'kacak_onaylanan' => (int)($kacakDailyTotal->onaylanan ?? 0)], 'monthly' => ['muhurleme' => (int)($monthlyWorkStats->muhurleme ?? 0), 'kesme_acma' => (int)($monthlyWorkStats->kesme_acma ?? 0), 'endeks_okuma' => (int)($monthlyReadingTotal ?? 0), 'endeks_normal' => $monthlyReadingTur['normal'], 'endeks_kiyas' => $monthlyReadingTur['kiyas'], 'sayac_degisimi' => (int)($sayacMonthlyStats->sayac_degisimi ?? 0), 'kacak' => (int)($kacakMonthlyTotal->toplam ?? 0), 'kacak_onaylanan' => (int)($kacakMonthlyTotal->onaylanan ?? 0)]]]);
                break;

            case 'batch-load-widgets':
                // Legacy support
                $widgetIds = $_POST['widgets'] ?? [];
                $results = [];
                foreach ($widgetIds as $id) { $results[$id] = renderWidget($id, []); }
                echo safeJsonEncode(['status' => 'success', 'results' => $results]);
                break;

            case 'get-saha-personel-detay':
                if (!\App\Service\Gate::allows('personel-takip/list')) {
                    http_response_code(403);
                    echo safeJsonEncode(['status' => 'error', 'message' => 'Bu veriyi görüntüleme yetkiniz bulunmamaktadır.']);
                    break;
                }
                $grup = (string) ($_POST['grup'] ?? '');
                if (!in_array($grup, ['gorevde', 'tamamladi', 'baslamadi', 'izinli', 'gec_kalan'], true)) {
                    throw new Exception('Geçersiz durum.');
                }
                $sahaPersonelModel = new \App\Model\PersonelModel();
                $sahaHareketModel = new \App\Model\PersonelHareketleriModel();
                $sahaSatirlar = $sahaHareketModel->getSahaGunPersonelleri($firmaId, $grup, null, null, $sahaPersonelModel->getRestrictedDeptArray());
                $sahaListe = [];
                foreach ($sahaSatirlar as $satir) {
                    $sp = $satir['p'];
                    $sahaListe[] = [
                        'adi_soyadi' => (string) $sp->adi_soyadi,
                        'departman' => (string) ($sp->departman ?? ''),
                        'baslama' => !empty($sp->son_baslama) ? date('H:i', strtotime($sp->son_baslama)) : '',
                        'bitis' => !empty($sp->son_bitis) ? date('H:i', strtotime($sp->son_bitis)) : '',
                        'durum' => (string) $sp->durum_text,
                        'mesai' => (string) $satir['limit_saat'],
                        'gec' => (bool) $satir['gec'],
                    ];
                }
                echo safeJsonEncode(['status' => 'success', 'data' => ['grup' => $grup, 'liste' => $sahaListe]]);
                break;

            case 'get-saha-arac-detay':
                if (!\App\Service\Gate::allows('arac_takip_yonetim')) {
                    http_response_code(403);
                    echo safeJsonEncode(['status' => 'error', 'message' => 'Bu veriyi görüntüleme yetkiniz bulunmamaktadır.']);
                    break;
                }
                $grup = (string) ($_POST['grup'] ?? '');
                if (!in_array($grup, ['gorevde', 'tamamladi', 'baslamadi', 'serviste', 'saha', 'bosta'], true)) {
                    throw new Exception('Geçersiz durum.');
                }
                $sahaAracSatirlar = (new \App\Model\AracKmBildirimModel())->getGunlukDurumAraclari((int) $firmaId, $grup);
                $sahaAracListe = [];
                foreach ($sahaAracSatirlar as $satir) {
                    $sahaAracListe[] = [
                        'plaka' => (string) $satir['plaka'],
                        'arac' => trim((string) $satir['marka'] . ' ' . (string) $satir['model']),
                        'personel' => (string) ($satir['personel_adi'] ?? ''),
                        'sabah' => !empty($satir['sabah_saat']) ? date('H:i', strtotime($satir['sabah_saat'])) : '',
                        'aksam' => !empty($satir['aksam_saat']) ? date('H:i', strtotime($satir['aksam_saat'])) : '',
                        'servis' => trim((string) ($satir['servis_adi'] ?? '')),
                        'servis_tarihi' => !empty($satir['servis_tarihi']) ? date('d.m.Y', strtotime($satir['servis_tarihi'])) : '',
                    ];
                }
                echo safeJsonEncode(['status' => 'success', 'data' => ['grup' => $grup, 'liste' => $sahaAracListe]]);
                break;

            case 'get-arac-evrak-stats':
                $aracModel = new \App\Model\AracModel();
                $expiredCounts = $aracModel->getAracEvrakStats();
                echo safeJsonEncode(['status' => 'success', 'data' => ['has_expired' => ($expiredCounts->muayene_biten > 0 || $expiredCounts->sigorta_biten > 0 || $expiredCounts->kasko_biten > 0), 'counts' => $expiredCounts]]);
                break;

            default:
                throw new Exception('Geçersiz işlem.');
        }
    } catch (Exception $e) {
        echo safeJsonEncode(['status' => 'error', 'message' => $e->getMessage()]);
    }
}
