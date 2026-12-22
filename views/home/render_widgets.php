<?php
/**
 * Bu dosya home.php'deki widget'ların hem ilk yüklemede hem de AJAX ile lazy-load 
 * edilmesinde ortak kullanılmasını sağlar.
 */

use App\Helper\Security;
use App\Service\Gate;

if (!isset($saved_settings) || !is_array($saved_settings)) {
    $saved_settings = isset($_COOKIE['dashboard_settings']) ? json_decode($_COOKIE['dashboard_settings'], true) : [];
}

if (!function_exists('getWidgetWidthClass')) {
    function getWidgetWidthClass($id, $defaultClass) {
        global $saved_settings, $dashboard_is_free;
        $is_free = $dashboard_is_free ?? ($_COOKIE['switch_free_layout'] ?? 'false') === 'true';
        if (!$is_free) return $defaultClass;
        
        $w = $saved_settings[$id]['width'] ?? '';
        if (empty($w) || !str_contains($w, 'col-')) {
            return $defaultClass;
        }
        return $w;
    }
}

if (!function_exists('getWidgetWidth')) {
    function getWidgetWidth($id, $default) {
        global $saved_settings, $dashboard_is_free;
        $is_free = $dashboard_is_free ?? ($_COOKIE['switch_free_layout'] ?? 'false') === 'true';
        if (!$is_free) return $default;
        return $saved_settings[$id]['width'] ?? $default;
    }
}

if (!function_exists('getWidgetHeight')) {
    function getWidgetHeight($id, $default) {
        global $saved_settings, $dashboard_is_free;
        $is_free = $dashboard_is_free ?? ($_COOKIE['switch_free_layout'] ?? 'false') === 'true';
        if (!$is_free) return $default;
        return $saved_settings[$id]['height'] ?? $default;
    }
}

if (!function_exists('homeAvatarUrl')) {
    function homeAvatarUrl($path, int $width = 96): string {
        $dummy = 'assets/images/users/user-dummy-img.jpg';
        $path = trim((string) $path);
        if ($path === '') {
            $path = $dummy;
        }
        $normalized = ltrim(str_replace('\\', '/', $path), '/');
        if (str_starts_with($normalized, 'assets/images/users/')) {
            $token = Security::encryptStable($normalized);
            if ($token !== '') {
                return 'api/personel-thumb.php?w=' . $width . '&p=' . $token;
            }
        }
        return htmlspecialchars($path, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('getWidgetStyle')) {
    function getWidgetStyle($id) {
        global $saved_settings, $dashboard_is_free;
        $is_free = $dashboard_is_free ?? ($_COOKIE['switch_free_layout'] ?? 'false') === 'true';
        
        $w = $saved_settings[$id]['width'] ?? '';
        $h = $saved_settings[$id]['height'] ?? '';
        $left = $saved_settings[$id]['left'] ?? '';
        $top = $saved_settings[$id]['top'] ?? '';
        $hidden = $saved_settings[$id]['hidden'] ?? '';
        
        $style = '';
        
        // Only apply manual dimensions and positions if free layout is active
        if ($is_free) {
            if (!empty($w) && !str_contains($w, 'col-')) {
                $style .= "width: {$w} !important; flex: none !important; max-width: none !important; ";
            }
            if (!empty($h) && $h !== 'auto') {
                $style .= "height: {$h} !important; ";
            }
            if ($left !== '' && $top !== '') {
                $style .= "position: absolute !important; left: {$left} !important; top: {$top} !important; z-index: 100 !important; ";
            }
        }

        if ($hidden === 'true') {
            $style .= "display: none !important; ";
        }
        return $style;
    }
}

function homeWidgetPermission(string $widgetId): ?string {
    return match ($widgetId) {
        'widget-gunluk-muhurleme',
        'widget-gunluk-kesme-acma',
        'widget-gunluk-endeks-okuma',
        'widget-gunluk-sayac-degisimi',
        'widget-endeks-karsilastirma',
        'widget-kesme-karsilastirma',
        'widget-is-turu-istatistikleri',
        'widget-is-emri-sonucu-istatistikleri' => 'puantaj/raporlar',
        'widget-kacak-sayisi' => 'kacak_islemleri',
        'widget-ihbar-sayisi' => 'ihbar/list',
        'widget-gec-kalanlar' => 'personel-takip/list',
        'widget-nobetciler' => 'nobet/list',
        'widget-aparat-kritik' => 'aparat_takip',
        'widget-talep-nobet-ozet' => null,
        default => null,
    };
}

function homeHeroTakvimAlarmlari(int $firmaId, int $userId, int $year, int $month): array {
    $startDate = sprintf('%04d-%02d-01', $year, $month);
    $endDate = date('Y-m-t', strtotime($startDate));
    $takvimAlarmlar = [];

    foreach ((new \App\Model\GorevModel())->getTakvimGorevler($firmaId, $userId, $startDate, $endDate) as $g) {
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
    if (\App\Service\Gate::allows('evrak-takip/list')) {
        foreach ((new \App\Model\EvrakTakipModel())->getTakvimEvraklar($firmaId, $startDate, $endDate) as $e) {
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
    }
    if (\App\Service\Gate::allows('personel_listesi')) {
        $ayGunSayisi = (int) date('t', strtotime($startDate));
        foreach ((new \App\Model\DogumGunuBildirimModel())->getTumDogumGunleri((int) $firmaId) as $dg) {
            if ($dg['ay'] !== $month) {
                continue;
            }
            $takvimAlarmlar[] = [
                'tur' => 'dogum',
                'id' => 0,
                'tarih' => sprintf('%04d-%02d-%02d', $year, $month, min($dg['gun'], $ayGunSayisi)),
                'saat' => null,
                'baslik' => $dg['ad'],
                'alt' => trim(($year - $dg['yil']) . '. yaş · ' . $dg['bilgi'], ' ·'),
                'url' => 'index.php?p=personel/list',
            ];
        }
    }
    if ($year === (int) date('Y') && $month === (int) date('n')) {
        $bugunTarih = date('Y-m-d');
        if (\App\Service\Gate::allows('nobet/list')) {
            foreach ((new \App\Model\NobetModel())->getNobetlerByTarih($bugunTarih) as $nobet) {
                $takvimAlarmlar[] = [
                    'tur' => 'nobet',
                    'id' => 0,
                    'tarih' => $bugunTarih,
                    'saat' => null,
                    'baslik' => (string) ($nobet->adi_soyadi ?? ''),
                    'alt' => 'Bugünkü nöbetçi' . (!empty($nobet->cep_telefonu) ? ' · ' . $nobet->cep_telefonu : ''),
                    'url' => 'index.php?p=nobet/list',
                ];
            }
        }
        if (\App\Service\Gate::allows('talepler')) {
            $bekleyenTalep = homeBekleyenTalepSayisi((int) $firmaId);
            if ($bekleyenTalep > 0) {
                $takvimAlarmlar[] = [
                    'tur' => 'talep',
                    'id' => 0,
                    'tarih' => $bugunTarih,
                    'saat' => null,
                    'baslik' => $bekleyenTalep . ' bekleyen talep',
                    'alt' => 'Onay bekleyen işlemler',
                    'url' => 'index.php?p=talepler/list',
                ];
            }
        }
        if (\App\Service\Gate::allows('personel-takip/list')) {
            $gecKalan = (int) (new \App\Model\PersonelHareketleriModel())->getGecKalanlarCount($firmaId);
            if ($gecKalan > 0) {
                $takvimAlarmlar[] = [
                    'tur' => 'gec',
                    'id' => 0,
                    'tarih' => $bugunTarih,
                    'saat' => null,
                    'baslik' => $gecKalan . ' kişi geç kaldı',
                    'alt' => 'Bugün mesaiye geç kalanlar',
                    'url' => 'index.php?p=personel-takip/list&tab=tabGecKalanlar',
                ];
            }
        }
    }
    usort($takvimAlarmlar, static fn($a, $b) => strcmp($a['tarih'], $b['tarih']));

    return $takvimAlarmlar;
}

function homeBekleyenTalepSayisi(int $firmaId): int {
    $db = (new \App\Model\NobetModel())->getDb();
    $degisim = 0;
    $mazeret = 0;
    $talep = 0;
    try {
        $stmtDegisim = $db->prepare("SELECT COUNT(*) as count FROM nobet_degisim_talepleri dt LEFT JOIN nobetler n ON dt.nobet_id = n.id WHERE dt.durum IN ('beklemede', 'personel_onayladi') AND n.firma_id = :firma_id AND n.nobet_tarihi >= CURDATE()");
        $stmtDegisim->execute([':firma_id' => $firmaId]);
        $degisim = (int) $stmtDegisim->fetch(PDO::FETCH_OBJ)->count;

        $stmtMazeret = $db->prepare("SELECT COUNT(*) as count FROM nobetler WHERE durum = 'mazeret_bildirildi' AND silinme_tarihi IS NULL AND firma_id = :firma_id AND nobet_tarihi >= CURDATE()");
        $stmtMazeret->execute([':firma_id' => $firmaId]);
        $mazeret = (int) $stmtMazeret->fetch(PDO::FETCH_OBJ)->count;

        $stmtTalep = $db->prepare("SELECT COUNT(*) as count FROM nobetler WHERE durum = 'talep_edildi' AND silinme_tarihi IS NULL AND firma_id = :firma_id AND nobet_tarihi >= CURDATE()");
        $stmtTalep->execute([':firma_id' => $firmaId]);
        $talep = (int) $stmtTalep->fetch(PDO::FETCH_OBJ)->count;
    } catch (\Throwable $e) {
        error_log('Bekleyen talep sayısı hatası: ' . $e->getMessage());
    }

    $avans = \App\Service\Gate::allows('avans_talepleri') ? (int) (new \App\Model\AvansModel())->getBekleyenAvansSayisi() : 0;

    return $avans
        + (int) (new \App\Model\PersonelIzinleriModel())->getBekleyenIzinSayisi()
        + (int) (new \App\Model\TalepModel())->getBekleyenTalepSayisi()
        + $degisim + $mazeret + $talep;
}

function homeOperationalStatsCache(int $firmaId): ?array {
    $cachePath = dirname(__DIR__, 2) . "/cache/dashboard/data_{$firmaId}_operational_stats.json";
    if ($firmaId <= 0 || !is_file($cachePath) || date('Y-m-d', (int) @filemtime($cachePath)) !== date('Y-m-d')) {
        return null;
    }
    $data = json_decode((string) @file_get_contents($cachePath), true);
    if (!is_array($data) || !is_array($data['daily'] ?? null) || !is_array($data['monthly'] ?? null)) {
        return null;
    }
    return $data;
}

function homeWidgetAllowed(string $widgetId): bool {
    if ($widgetId === 'widget-is-operasyonlari') {
        return \App\Service\Gate::allowsAny(['puantaj/raporlar', 'kacak_islemleri', 'ihbar/list']);
    }
    if ($widgetId === 'widget-talep-nobet-ozet') {
        return \App\Service\Gate::allowsAny(['talepler', 'personel-takip/list', 'nobet/list']);
    }
    $permission = homeWidgetPermission($widgetId);
    return $permission === null || \App\Service\Gate::allows($permission);
}

function homeStatsFilterByPermission(array $stats): array {
    $groups = [
        'puantaj/raporlar' => ['muhurleme', 'kesme_acma', 'endeks_okuma', 'endeks_normal', 'endeks_kiyas', 'sayac_degisimi'],
        'kacak_islemleri' => ['kacak', 'kacak_onaylanan'],
        'ihbar/list' => ['ihbar', 'ihbar_olumlu'],
    ];
    $lastUpdate = [
        'puantaj/raporlar' => ['isler', 'isler_user', 'endeks', 'endeks_user', 'sayac', 'sayac_user'],
    ];
    foreach ($groups as $permission => $keys) {
        if (\App\Service\Gate::allows($permission)) {
            continue;
        }
        foreach (['daily', 'monthly'] as $period) {
            foreach ($keys as $key) {
                unset($stats[$period][$key]);
            }
        }
    }
    foreach ($lastUpdate as $permission => $keys) {
        if (\App\Service\Gate::allows($permission)) {
            continue;
        }
        foreach ($keys as $key) {
            unset($stats['last_update'][$key]);
        }
    }
    return $stats;
}

function renderWidget(string $widgetId, array $data = []) {
    if (!homeWidgetAllowed($widgetId)) {
        return '';
    }
    $widgetDomId = htmlspecialchars($data['render_id'] ?? $widgetId, ENT_QUOTES, 'UTF-8');
    extract($data, EXTR_SKIP);
    ob_start();
    
    switch ($widgetId) {
        case 'widget-personel-arac-ozet':
            $paEsc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
            $paPersonelVar = \App\Service\Gate::allows('personel_listesi');
            $paAracVar = \App\Service\Gate::allows('arac_takip_yonetim');
            $paSections = [];
            if ($paPersonelVar) {
                $so = is_array($saha_ozet ?? null) ? $saha_ozet : [];
                $aktif_p = (int) ($so['toplam'] ?? 0);
                $gorevde_p = (int) ($so['gorevde'] ?? 0);
                $tamam_p = (int) ($so['tamamladi'] ?? 0);
                $baslamadi_p = (int) ($so['baslamadi'] ?? 0);
                $izinli_p = (int) ($so['izinli'] ?? 0) + (int) ($so['molada'] ?? 0);
                $toplam_p = max(1, $aktif_p);
                $paSections[] = [
                    'detay' => \App\Service\Gate::allows('personel-takip/list'),
                    'icon' => 'bx-group', 'tone' => 'blue', 'label' => 'Personel Durumu', 'total' => $aktif_p, 'unit' => 'Saha', 'extra_total' => (int) ($istatistik->aktif_personel ?? 0), 'extra_unit' => 'Aktif',
                    'badge' => '%' . (int) round($gorevde_p / $toplam_p * 100) . ' Görevde', 'link' => 'index.php?p=personel/list', 'link_text' => 'Personel Listesi',
                    'segments' => [
                        ['Görevde', $gorevde_p, '#2563eb', round($gorevde_p / $toplam_p * 100, 2), 'gorevde'],
                        ['Tamamladı', $tamam_p, '#64748b', round($tamam_p / $toplam_p * 100, 2), 'tamamladi'],
                        ['Başlamadı', $baslamadi_p, '#06b6d4', round($baslamadi_p / $toplam_p * 100, 2), 'baslamadi'],
                        ['İzinli', $izinli_p, '#f59e0b', round($izinli_p / $toplam_p * 100, 2), 'izinli'],
                        ['Geç Kalan', (int) ($gec_kalan_sayisi ?? 0), '#e11d48', 0, 'gec_kalan'],
                    ],
                    'overlay' => [
                        'label' => 'Geç Kalan', 'value' => (int) ($gec_kalan_sayisi ?? 0), 'color' => '#e11d48', 'pct' => min(100, round((int) ($gec_kalan_sayisi ?? 0) / $toplam_p * 100, 2)),
                    ],
                ];
            }
            if ($paAracVar) {
                $arac_toplam = max(1, (int) ($toplam_aktif_arac ?? 0));
                $paSections[] = [
                    'detay' => true, 'tur' => 'arac',
                    'icon' => 'bx-car', 'tone' => 'purple', 'label' => 'Araç Durumu', 'total' => (int) ($toplam_aktif_arac ?? 0), 'unit' => 'aktif araç',
                    'badge' => '%' . (int) round((int) ($saha_arac ?? 0) / $arac_toplam * 100) . ' Sahada', 'link' => 'index.php?p=arac-takip/list', 'link_text' => 'Araç Listesi',
                    'segments' => [
                        ['Saha Aracı', (int) ($saha_arac ?? 0), '#059669', (float) ($aktif_a_yuzde ?? 0), 'saha'],
                        ['Serviste', (int) ($servisteki_arac ?? 0), '#e11d48', (float) ($servis_a_yuzde ?? 0), 'serviste'],
                        ['Boşta', (int) ($bosta_arac ?? 0), '#f59e0b', (float) ($bosta_a_yuzde ?? 0), 'bosta'],
                    ],
                    'extra_legend' => is_array($arac_gun_ozet ?? null) ? [
                        ['Görevde', (int) $arac_gun_ozet['gorevde'], '#2563eb', 'gorevde'],
                        ['Tamamladı', (int) $arac_gun_ozet['tamamladi'], '#64748b', 'tamamladi'],
                        ['Başlamadı', (int) $arac_gun_ozet['baslamadi'], '#06b6d4', 'baslamadi'],
                    ] : [],
                ];
            }
            if ($paSections === []) {
                break;
            }
            ?>
            <div class="<?php echo getWidgetWidthClass($widgetDomId, 'col-12'); ?> widget-item kpi-widget" id="<?php echo $widgetDomId; ?>" style="<?php echo getWidgetStyle($widgetDomId); ?>">
                <div class="card border-0 h-100 pa-card">
                    <div class="card-body pa-body">
                        <?php foreach ($paSections as $paIndex => $paSec): ?>
                            <?php if ($paIndex > 0): ?><div class="pa-divider"></div><?php endif; ?>
                            <section class="pa-sec">
                                <div class="pa-head">
                                    <div class="pa-title">
                                        <span class="pa-icon tone-<?php echo $paEsc($paSec['tone']); ?>"><i class="bx <?php echo $paEsc($paSec['icon']); ?>"></i></span>
                                        <span class="pa-label"><?php echo $paEsc($paSec['label']); ?></span>
                                        <b class="pa-total"><?php echo number_format($paSec['total'], 0, ',', '.'); ?></b>
                                        <small class="pa-unit"><?php echo $paEsc($paSec['unit']); ?></small>
                                        <?php if (isset($paSec['extra_total'])): ?><b class="pa-total pa-extra"><?php echo number_format($paSec['extra_total'], 0, ',', '.'); ?></b><small class="pa-unit"><?php echo $paEsc($paSec['extra_unit']); ?></small><?php endif; ?>
                                    </div>
                                    <div class="pa-actions">
                                        <span class="pa-badge tone-<?php echo $paEsc($paSec['tone']); ?>"><?php echo $paEsc($paSec['badge']); ?></span>
                                        <a href="<?php echo $paEsc($paSec['link']); ?>" class="dash-card-link"><?php echo $paEsc($paSec['link_text']); ?> <i class="bx bx-chevron-right"></i></a>
                                    </div>
                                </div>
                                <div class="pa-bar" role="img" aria-label="<?php echo $paEsc($paSec['label']); ?> dağılımı">
                                    <?php foreach ($paSec['segments'] as $paSeg): if ($paSeg[3] <= 0) continue; ?>
                                        <span style="width: <?php echo (float) $paSeg[3]; ?>%; background: <?php echo $paEsc($paSeg[2]); ?>;" title="<?php echo $paEsc($paSeg[0] . ': ' . $paSeg[1]); ?>"></span>
                                    <?php endforeach; ?>
                                    <?php if (!empty($paSec['overlay']) && $paSec['overlay']['pct'] > 0): ?>
                                        <span class="pa-bar-overlay" style="width: <?php echo (float) $paSec['overlay']['pct']; ?>%; background: <?php echo $paEsc($paSec['overlay']['color']); ?>;" title="<?php echo $paEsc($paSec['overlay']['label'] . ': ' . $paSec['overlay']['value']); ?>"></span>
                                    <?php endif; ?>
                                </div>
                                <div class="pa-legend">
                                    <?php foreach ($paSec['segments'] as $paSeg): ?>
                                        <?php if (!empty($paSec['detay']) && !empty($paSeg[4])): ?>
                                            <button type="button" class="pa-legend-item pa-legend-btn" data-saha-tur="<?php echo $paEsc($paSec['tur'] ?? 'personel'); ?>" data-saha-grup="<?php echo $paEsc($paSeg[4]); ?>" data-saha-baslik="<?php echo $paEsc($paSeg[0]); ?>" style="--dot: <?php echo $paEsc($paSeg[2]); ?>;"><i></i><span><?php echo $paEsc($paSeg[0]); ?></span><b><?php echo (int) $paSeg[1]; ?></b></button>
                                        <?php else: ?>
                                            <span class="pa-legend-item" style="--dot: <?php echo $paEsc($paSeg[2]); ?>;"><i></i><span><?php echo $paEsc($paSeg[0]); ?></span><b><?php echo (int) $paSeg[1]; ?></b></span>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                    <?php if (!empty($paSec['extra_legend'])): ?>
                                        <span class="pa-legend-sep" aria-hidden="true"></span>
                                        <?php foreach ($paSec['extra_legend'] as $paExtra): ?>
                                            <?php if (!empty($paSec['detay']) && !empty($paExtra[3])): ?>
                                                <button type="button" class="pa-legend-item pa-legend-btn" data-saha-tur="<?php echo $paEsc($paSec['tur'] ?? 'personel'); ?>" data-saha-grup="<?php echo $paEsc($paExtra[3]); ?>" data-saha-baslik="<?php echo $paEsc($paExtra[0]); ?>" style="--dot: <?php echo $paEsc($paExtra[2]); ?>;"><i></i><span><?php echo $paEsc($paExtra[0]); ?></span><b><?php echo (int) $paExtra[1]; ?></b></button>
                                            <?php else: ?>
                                                <span class="pa-legend-item" style="--dot: <?php echo $paEsc($paExtra[2]); ?>;"><i></i><span><?php echo $paEsc($paExtra[0]); ?></span><b><?php echo (int) $paExtra[1]; ?></b></span>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </section>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
<?php
            break;

        case 'widget-personel-ozeti':
        case 'widget-personel-ozet':
            $kpiEsc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
            $so = is_array($saha_ozet ?? null) ? $saha_ozet : [];
            $aktif_p = (int) ($so['toplam'] ?? 0);
            $saha_p = (int) ($so['gorevde'] ?? 0);
            $tamam_p = (int) ($so['tamamladi'] ?? 0);
            $baslamadi_p = (int) ($so['baslamadi'] ?? 0);
            $izinli_p = (int) ($so['izinli'] ?? 0) + (int) ($so['molada'] ?? 0);
            $gec_p = (int) ($gec_kalan_sayisi ?? 0);
            $toplam_p = max(1, $aktif_p);
            $saha_oran = (int) round($saha_p / $toplam_p * 100);
            ?>
            <div class="<?php echo getWidgetWidthClass($widgetDomId, 'col-md-4 col-xl-4'); ?> widget-item kpi-widget" id="<?php echo $widgetDomId; ?>" style="<?php echo getWidgetStyle($widgetDomId); ?>">
                <div class="card border-0 h-100 dash-kpi-card">
                    <div class="card-body dash-kpi-body">
                        <div class="dash-kpi-header">
                            <div>
                                <span class="dash-kpi-label">Personel Durumu</span>
                                <div class="dash-kpi-value"><?php echo number_format($aktif_p, 0, ',', '.'); ?><span class="dash-kpi-unit">saha personeli</span></div>
                            </div>
                            <div class="dash-kpi-icon icon-blue"><i class="bx bx-group"></i></div>
                        </div>
                        <div class="dash-kpi-seg" role="img" aria-label="Personel dağılımı">
                            <span style="width: <?php echo round($saha_p / $toplam_p * 100, 2); ?>%; background:#2563eb;" title="Görevde: <?php echo $saha_p; ?>"></span>
                            <span style="width: <?php echo round($tamam_p / $toplam_p * 100, 2); ?>%; background:#64748b;" title="Tamamladı: <?php echo $tamam_p; ?>"></span>
                            <span style="width: <?php echo round($baslamadi_p / $toplam_p * 100, 2); ?>%; background:#06b6d4;" title="Başlamadı: <?php echo $baslamadi_p; ?>"></span>
                            <span style="width: <?php echo round($izinli_p / $toplam_p * 100, 2); ?>%; background:#f59e0b;" title="İzinli: <?php echo $izinli_p; ?>"></span>
                        </div>
                        <div class="dash-kpi-legend">
                            <div class="dash-kpi-legend-item" style="--dot:#2563eb;"><span class="dash-kpi-legend-label">Görevde</span><span class="dash-kpi-legend-value"><?php echo $saha_p; ?></span></div>
                            <div class="dash-kpi-legend-item" style="--dot:#64748b;"><span class="dash-kpi-legend-label">Tamamladı</span><span class="dash-kpi-legend-value"><?php echo $tamam_p; ?></span></div>
                            <div class="dash-kpi-legend-item" style="--dot:#06b6d4;"><span class="dash-kpi-legend-label">Başlamadı</span><span class="dash-kpi-legend-value"><?php echo $baslamadi_p; ?></span></div>
                            <div class="dash-kpi-legend-item" style="--dot:#f59e0b;"><span class="dash-kpi-legend-label">İzinli</span><span class="dash-kpi-legend-value"><?php echo $izinli_p; ?></span></div>
                            <div class="dash-kpi-legend-item" style="--dot:#e11d48;"><span class="dash-kpi-legend-label">Geç Kalan</span><span class="dash-kpi-legend-value"><?php echo $gec_p; ?></span></div>
                        </div>
                        <div class="dash-kpi-footer">
                            <span class="dash-badge-soft soft-blue">%<?php echo $saha_oran; ?> Görevde</span>
                            <a href="index.php?p=personel/list" class="dash-card-link">Personel Listesi <i class="bx bx-chevron-right"></i></a>
                        </div>
                    </div>
                </div>
            </div>
<?php
            break;

        case 'widget-hero-takvim':
            $hYil = !empty($secili_yil) ? (int) $secili_yil : (int) date('Y');
            $hAy = !empty($secili_ay) ? (int) $secili_ay : (int) date('n');
            $hAylar = [1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan', 5 => 'Mayıs', 6 => 'Haziran', 7 => 'Temmuz', 8 => 'Ağustos', 9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık'];
            $hAylarKisa = [1 => 'Oca', 2 => 'Şub', 3 => 'Mar', 4 => 'Nis', 5 => 'May', 6 => 'Haz', 7 => 'Tem', 8 => 'Ağu', 9 => 'Eyl', 10 => 'Eki', 11 => 'Kas', 12 => 'Ara'];
            $hGunler = [1 => 'Pzt', 2 => 'Sal', 3 => 'Çar', 4 => 'Per', 5 => 'Cum', 6 => 'Cmt', 7 => 'Paz'];
            $hEsc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
            $hGunSayisi = (int) date('t', mktime(0, 0, 0, $hAy, 1, $hYil));
            $hListe = $takvim_alarmlar ?? [];
            $hGunBazli = [];
            $hTurSayi = [];
            $hDurumTurleri = ['nobet', 'talep', 'gec'];
            foreach ($hListe as $hItem) {
                $hGun = (int) date('j', strtotime($hItem['tarih']));
                $hTurSayi[$hItem['tur']] = ($hTurSayi[$hItem['tur']] ?? 0) + 1;
                if (!in_array($hItem['tur'], $hDurumTurleri, true)) {
                    $hGunBazli[$hGun] = ($hGunBazli[$hGun] ?? 0) + 1;
                }
            }
            $hTurler = [
                'evrak' => ['Evrak', 'bx-envelope'],
                'gorev' => ['Görev', 'bx-task'],
                'dogum' => ['Doğum Günü', 'bx-cake'],
                'nobet' => ['Nöbetçi', 'bx-calendar-star'],
                'talep' => ['Talep', 'bx-time-five'],
                'gec' => ['Geç Kalan', 'bx-alarm-exclamation'],
            ];
            $hEtiket = ['evrak' => 'Cevap', 'gorev' => 'Görev', 'dogum' => '🎂 Doğum Günü', 'nobet' => 'Nöbetçi', 'talep' => 'Talep', 'gec' => 'Geç Kalan'];
            $hBugunTarih = date('Y-m-d');
            $hBugun = ($hYil === (int) date('Y') && $hAy === (int) date('n')) ? (int) date('j') : 0;
            $hBugunAdet = 0;
            $hVarsayilanGun = 0;
            foreach ($hListe as $hItem) {
                if (substr((string) $hItem['tarih'], 0, 10) === $hBugunTarih) {
                    $hBugunAdet++;
                }
            }
            ?>
            <?php $hKapali = $hBugun > 0 && $hBugunAdet === 0; $hVarsayilanGun = (!$hKapali && $hBugun > 0 && $hBugunAdet > 0) ? $hBugun : 0; ?>
            <div class="hcal<?php echo $hKapali ? ' is-collapsed' : ''; ?>" id="heroCalendar" data-yil="<?php echo $hYil; ?>" data-ay="<?php echo $hAy; ?>" data-bugun="<?php echo $hBugunAdet > 0 ? $hBugun : 0; ?>">
                <div class="hcal-head">
                    <div class="hcal-nav">
                        <button type="button" class="hcal-nav-btn" onclick="navigateHeroCalendar(<?php echo $hYil; ?>, <?php echo $hAy - 1; ?>)" title="Önceki Ay" aria-label="Önceki ay"><i class="bx bx-chevron-left"></i></button>
                        <span class="hcal-title"><i class="bx bx-calendar-event"></i> <?php echo $hEsc(($hAylar[$hAy] ?? '') . ' ' . $hYil); ?></span>
                        <button type="button" class="hcal-nav-btn" onclick="navigateHeroCalendar(<?php echo $hYil; ?>, <?php echo $hAy + 1; ?>)" title="Sonraki Ay" aria-label="Sonraki ay"><i class="bx bx-chevron-right"></i></button>
                        <?php if (!$hBugun): ?>
                            <button type="button" class="hcal-today-btn" onclick="navigateHeroCalendar(<?php echo (int) date('Y'); ?>, <?php echo (int) date('n'); ?>)">Bugün</button>
                        <?php endif; ?>
                    </div>
                    <div class="hcal-filters" role="group" aria-label="Takvim filtresi">
                    <button type="button" class="hcal-chip chip-all<?php echo $hKapali ? '' : ' is-active'; ?>" data-type="all" onclick="filterHeroCalendar('all')"><i class="bx bx-list-ul"></i> Tümü <b><?php echo count($hListe); ?></b></button>
                    <?php foreach ($hTurler as $hKey => $hMeta): if (empty($hTurSayi[$hKey])) continue; ?>
                        <button type="button" class="hcal-chip chip-<?php echo $hKey; ?>" data-type="<?php echo $hKey; ?>" onclick="filterHeroCalendar('<?php echo $hKey; ?>')"><i class="bx <?php echo $hMeta[1]; ?>"></i> <?php echo $hMeta[0]; ?> <b><?php echo (int) $hTurSayi[$hKey]; ?></b></button>
                    <?php endforeach; ?>
                    </div>
                </div>
                <div class="hcal-strip" style="--hcal-n: <?php echo $hGunSayisi; ?>;">
                    <?php for ($hd = 1; $hd <= $hGunSayisi; $hd++):
                        $hDow = (int) date('N', mktime(0, 0, 0, $hAy, $hd, $hYil));
                        $hCls = ['hcal-day'];
                        if (isset($hGunBazli[$hd])) $hCls[] = 'has-alarm';
                        if ($hd === $hBugun) $hCls[] = 'is-today';
                        if ($hDow >= 6) $hCls[] = 'is-weekend';
                        if (sprintf('%04d-%02d-%02d', $hYil, $hAy, $hd) < $hBugunTarih) $hCls[] = 'is-past';
                        if ($hd === $hVarsayilanGun) $hCls[] = 'is-selected';
                        ?>
                        <button type="button" class="<?php echo implode(' ', $hCls); ?>" data-day="<?php echo $hd; ?>" onclick="selectHeroCalendarDay(<?php echo $hd; ?>)" title="<?php echo $hEsc($hd . ' ' . ($hAylar[$hAy] ?? '') . (isset($hGunBazli[$hd]) ? ' · ' . $hGunBazli[$hd] . ' alarm' : '')); ?>">
                            <small><?php echo $hGunler[$hDow]; ?></small>
                            <b><?php echo $hd; ?></b>
                            <?php if (isset($hGunBazli[$hd])): ?><i class="hcal-badge"><?php echo (int) $hGunBazli[$hd]; ?></i><?php endif; ?>
                        </button>
                    <?php endfor; ?>
                </div>
                <div class="hcal-list" id="heroCalList">
                    <?php if (empty($hListe)): ?>
                        <div class="hcal-empty"><i class="bx bx-calendar-check"></i> Bu ay için görev veya evrak alarmı yok</div>
                    <?php else: ?>
                        <?php foreach ($hListe as $hAlarm):
                            $hAGun = (int) date('j', strtotime($hAlarm['tarih']));
                            $hAAy = (int) date('n', strtotime($hAlarm['tarih']));
                            $hTur = $hAlarm['tur'] ?? '';
                            $hGorev = $hTur === 'gorev';
                            ?>
                            <a href="<?php echo $hEsc($hAlarm['url'] ?? '#'); ?>" class="hcal-item is-<?php echo $hEsc($hTur); ?><?php echo substr((string) $hAlarm['tarih'], 0, 10) < $hBugunTarih ? ' is-past' : ''; ?><?php echo ($hVarsayilanGun > 0 && $hAGun !== $hVarsayilanGun) ? ' d-none' : ''; ?><?php echo $hAGun === $hBugun ? ' is-today' : ''; ?>" data-day="<?php echo $hAGun; ?>" data-type="<?php echo $hEsc($hTur); ?>" title="<?php echo $hEsc(($hAlarm['baslik'] ?? '') . (!empty($hAlarm['alt']) ? ' — ' . $hAlarm['alt'] : '')); ?>">
                                <div class="hcal-item-top">
                                    <span class="hcal-item-date"><?php echo $hAGun . ' ' . ($hAylarKisa[$hAAy] ?? ''); ?></span>
                                    <span class="hcal-item-tag"><?php echo $hEsc($hEtiket[$hTur] ?? 'Kayıt'); ?></span>
                                </div>
                                <div class="hcal-item-title"><?php echo $hEsc($hAlarm['baslik'] ?? ''); ?></div>
                                <?php if (!empty($hAlarm['alt'])): ?><div class="hcal-item-sub"><?php echo $hEsc($hAlarm['alt']); ?></div><?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <div class="hcal-empty d-none" id="heroCalNoMatch"><i class="bx bx-filter-alt"></i> Bu filtre için kayıt yok</div>
                </div>
            </div>
            <?php
            break;

        case 'widget-takvim-alarmlar':
        case 'widget-gorev-evrak-takvimi':
            $targetYear = !empty($secili_yil) ? (int)$secili_yil : (int)date('Y');
            $targetMonth = !empty($secili_ay) ? (int)$secili_ay : (int)date('n');
            
            $aylarTr = [
                1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan', 5 => 'Mayıs', 6 => 'Haziran',
                7 => 'Temmuz', 8 => 'Ağustos', 9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık'
            ];
            $aylarKisaTr = [
                1 => 'Oca', 2 => 'Şub', 3 => 'Mar', 4 => 'Nis', 5 => 'May', 6 => 'Haz',
                7 => 'Tem', 8 => 'Ağu', 9 => 'Eyl', 10 => 'Eki', 11 => 'Kas', 12 => 'Ara'
            ];
            
            $monthTitle = ($aylarTr[$targetMonth] ?? '') . ' ' . $targetYear;
            $firstDayTimestamp = mktime(0, 0, 0, $targetMonth, 1, $targetYear);
            $totalDays = (int)date('t', $firstDayTimestamp);
            $startDayOfWeek = (int)date('N', $firstDayTimestamp); // 1 (Mon) - 7 (Sun)
            
            $alarmsList = $takvim_alarmlar ?? [];
            $alarmsByDay = [];
            foreach ($alarmsList as $item) {
                $dayNum = (int)date('j', strtotime($item['tarih']));
                if (!isset($alarmsByDay[$dayNum])) {
                    $alarmsByDay[$dayNum] = [];
                }
                $alarmsByDay[$dayNum][] = $item;
            }
            $totalAlarmCount = count($alarmsList);
            $todayY = (int)date('Y');
            $todayM = (int)date('n');
            $todayD = (int)date('j');
            ?>
            <div class="<?php echo getWidgetWidthClass($widgetDomId, 'col-md-4 col-xl-4'); ?> widget-item" id="<?php echo $widgetDomId; ?>" style="<?php echo getWidgetStyle($widgetDomId); ?>">
                <div class="card border-0 shadow-sm h-100 bordro-summary-card animate-card cal-alarm-card" style="border-radius: 12px; background: #fff; overflow: hidden; height: 260px !important; min-height: 260px !important; max-height: 260px !important;">
                    <div class="card-body p-2 px-3 d-flex flex-column h-100" style="overflow: hidden;">
                        <div class="row g-2 h-100 align-items-stretch">
                            <!-- Sol Kolon: Minimalist Takvim -->
                            <div class="col-7 cal-left-col d-flex flex-column justify-content-between">
                                <div class="cal-mini-header d-flex align-items-center justify-content-between px-2 py-1 text-white rounded-2 shadow-xs" style="background: #1c2430;">
                                    <button type="button" class="btn btn-link btn-sm text-white-50 p-0 text-decoration-none cal-nav-btn" onclick="navigateHomeCalendar(<?php echo $targetYear; ?>, <?php echo $targetMonth - 1; ?>)" title="Önceki Ay">
                                        <i class="bx bx-chevron-left" style="font-size: 15px;"></i>
                                    </button>
                                    <span class="fw-bold cal-month-title" style="font-size: 0.8rem; letter-spacing: -0.01em;"><?php echo $monthTitle; ?></span>
                                    <button type="button" class="btn btn-link btn-sm text-white-50 p-0 text-decoration-none cal-nav-btn" onclick="navigateHomeCalendar(<?php echo $targetYear; ?>, <?php echo $targetMonth + 1; ?>)" title="Sonraki Ay">
                                        <i class="bx bx-chevron-right" style="font-size: 15px;"></i>
                                    </button>
                                </div>

                                <div class="cal-weekdays-grid my-1">
                                    <span>P</span><span>S</span><span>Ç</span><span>P</span><span>C</span><span>C</span><span>P</span>
                                </div>

                                <div class="cal-days-grid flex-grow-1">
                                    <?php
                                    // Önceki aydan boşluklar
                                    for ($i = 1; $i < $startDayOfWeek; $i++) {
                                        echo '<div class="cal-day-cell cal-empty"></div>';
                                    }

                                    // Günler
                                    for ($day = 1; $day <= $totalDays; $day++) {
                                        $hasAlarm = isset($alarmsByDay[$day]);
                                        $isToday = ($targetYear === $todayY && $targetMonth === $todayM && $day === $todayD);
                                        $alarmCountDay = $hasAlarm ? count($alarmsByDay[$day]) : 0;
                                        
                                        $classes = ['cal-day-cell'];
                                        if ($hasAlarm) $classes[] = 'has-alarm';
                                        if ($isToday) $classes[] = 'is-today';
                                        
                                        $dayStr = sprintf('%04d-%02d-%02d', $targetYear, $targetMonth, $day);
                                        $titleTip = $isToday ? 'Bugün' : '';
                                        if ($hasAlarm) {
                                            $titleTip = ($titleTip ? $titleTip . ' | ' : '') . $alarmCountDay . ' Alarm (Görev/Evrak)';
                                        }
                                        
                                        echo '<div class="' . implode(' ', $classes) . '" data-day="' . $day . '" data-date="' . $dayStr . '" title="' . htmlspecialchars($titleTip, ENT_QUOTES, 'UTF-8') . '" onclick="selectHomeCalendarDay(' . $day . ')">';
                                        echo '<span class="cal-day-num">' . $day . '</span>';
                                        echo '</div>';
                                    }
                                    ?>
                                </div>
                            </div>

                            <!-- Sağ Kolon: Alarmlar Paneli -->
                            <div class="col-5 cal-right-col d-flex flex-column border-start ps-2">
                                <div class="d-flex flex-column align-items-center mb-1 cal-alarm-header">
                                    <div class="cal-bell-icon-wrapper mb-0">
                                        <svg width="15" height="17" viewBox="0 0 24 26" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <circle cx="12" cy="3" r="2" fill="#bd6b5c"/>
                                            <path d="M12 5V7M7 16H17C18.1046 16 19 15.1046 19 14V11.5C19 8.46243 16.5376 6 13.5 6H10.5C7.46243 6 5 8.46243 5 11.5V14C5 15.1046 5.89543 16 7 16Z" stroke="#bd6b5c" stroke-width="2" stroke-linecap="round"/>
                                            <path d="M10 18C10 19.1046 10.8954 20 12 20C13.1046 20 14 19.1046 14 18" stroke="#bd6b5c" stroke-width="2" stroke-linecap="round"/>
                                        </svg>
                                    </div>
                                    <div class="d-flex align-items-center gap-1">
                                        <span class="cal-alarm-count-badge fw-bold" id="calAlarmCountTitle"><?php echo $totalAlarmCount; ?> ALARM</span>
                                        <button type="button" class="btn btn-link btn-sm p-0 text-muted cal-reset-filter-btn d-none" id="btnCalResetFilter" onclick="resetHomeCalendarDayFilter()" title="Tümünü Göster">
                                            <i class="bx bx-x-circle" style="font-size: 13px;"></i>
                                        </button>
                                    </div>
                                </div>

                                <div class="cal-alarm-items-list flex-grow-1 overflow-auto" id="calAlarmItemsList" style="max-height: 168px;">
                                    <?php if (empty($alarmsList)): ?>
                                        <div class="text-center py-3 text-muted" style="font-size: 0.72rem;">
                                            <i class="bx bx-calendar-check text-muted opacity-50 fs-3 d-block mb-1"></i>
                                            <span>Alarm yok</span>
                                        </div>
                                    <?php else: ?>
                                        <?php foreach ($alarmsList as $alarm): ?>
                                            <?php
                                             $aDay = (int)date('j', strtotime($alarm['tarih']));
                                            $aMonth = (int)date('n', strtotime($alarm['tarih']));
                                            $tarihKisa = $aDay . ' ' . ($aylarKisaTr[$aMonth] ?? '');
                                            $isGorev = ($alarm['tur'] ?? '') === 'gorev';
                                            $badgeClass = $isGorev ? 'bg-primary-subtle text-primary' : 'bg-warning-subtle text-warning-emphasis';
                                            $badgeText = $isGorev ? 'Görev' : 'Cevap';
                                            $url = $alarm['url'] ?? '#';
                                            ?>
                                            <a href="<?php echo htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); ?>" class="cal-alarm-item d-block text-decoration-none mb-1" data-day="<?php echo $aDay; ?>" title="<?php echo htmlspecialchars($alarm['baslik'] . (!empty($alarm['alt']) ? ' — ' . $alarm['alt'] : '') . ' (' . $badgeText . ')', ENT_QUOTES, 'UTF-8'); ?>">
                                                <div class="d-flex align-items-center justify-content-between">
                                                    <span class="cal-alarm-date fw-bold"><?php echo $tarihKisa; ?></span>
                                                    <span class="badge <?php echo $badgeClass; ?> cal-mini-pill"><?php echo $badgeText; ?></span>
                                                </div>
                                                <div class="cal-alarm-text text-truncate fw-semibold text-dark"><?php echo htmlspecialchars($alarm['baslik'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                <?php if (!empty($alarm['alt'])): ?><div class="text-truncate text-muted" style="font-size: 0.62rem;"><?php echo htmlspecialchars($alarm['alt'], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
                                            </a>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <style>
                .cal-alarm-card {
                    font-family: inherit;
                    height: 260px !important;
                    min-height: 260px !important;
                    max-height: 260px !important;
                }
                .cal-mini-header {
                    user-select: none;
                }
                .cal-mini-header .cal-nav-btn {
                    line-height: 1;
                    opacity: 0.75;
                    transition: opacity .2s;
                }
                .cal-mini-header .cal-nav-btn:hover {
                    opacity: 1;
                }
                .cal-weekdays-grid {
                    display: grid;
                    grid-template-columns: repeat(7, 1fr);
                    text-align: center;
                    font-size: 9.5px;
                    font-weight: 600;
                    color: #8c97a8;
                    line-height: 1.1;
                }
                .cal-days-grid {
                    display: grid;
                    grid-template-columns: repeat(7, 1fr);
                    grid-auto-rows: 23px;
                    gap: 2px;
                    align-items: center;
                    justify-items: center;
                }
                .cal-day-cell {
                    width: 22px;
                    height: 22px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    border-radius: 50%;
                    font-size: 10.5px;
                    font-weight: 500;
                    color: #334155;
                    cursor: pointer;
                    transition: all .18s ease-in-out;
                    user-select: none;
                }
                .cal-day-cell:hover:not(.cal-empty) {
                    background: rgba(0, 0, 0, 0.05);
                }
                .cal-day-cell.cal-empty {
                    cursor: default;
                }
                /* Alarmlı Gün (Terrakota Daire - Görsel 1) */
                .cal-day-cell.has-alarm {
                    background-color: #bd6b5c !important;
                    color: #ffffff !important;
                    font-weight: 700;
                    box-shadow: 0 1px 3px rgba(189, 107, 92, 0.35);
                }
                .cal-day-cell.has-alarm:hover {
                    transform: scale(1.15);
                    filter: brightness(1.05);
                }
                /* Bugünün Tarihi (Turkuaz/Yeşil Halka - Görsel 1) */
                .cal-day-cell.is-today {
                    border: 2px solid #288e89 !important;
                    font-weight: 700;
                }
                .cal-day-cell.is-today:not(.has-alarm) {
                    color: #1e2530;
                }
                /* Seçili Gün */
                .cal-day-cell.is-selected {
                    outline: 2px solid #3b82f6;
                    outline-offset: 1px;
                }
                /* Sağ Alarm Paneli */
                .cal-alarm-count-badge {
                    color: #bd6b5c;
                    font-size: 9.5px;
                    letter-spacing: 0.8px;
                    text-transform: uppercase;
                }
                .cal-alarm-items-list {
                    scrollbar-width: thin;
                    scrollbar-color: #cbd5e1 transparent;
                }
                .cal-alarm-items-list::-webkit-scrollbar {
                    width: 3px;
                }
                .cal-alarm-items-list::-webkit-scrollbar-thumb {
                    background: #cbd5e1;
                    border-radius: 3px;
                }
                .cal-alarm-item {
                    border: 1px solid #ebd5d0;
                    background: #fffcfb;
                    border-radius: 5px;
                    padding: 3px 6px;
                    transition: all .2s ease;
                }
                .cal-alarm-item:hover {
                    transform: translateY(-1px);
                    box-shadow: 0 2px 5px rgba(189, 107, 92, 0.15);
                    border-color: #bd6b5c;
                }
                .cal-alarm-date {
                    color: #bd6b5c;
                    font-size: 9.5px;
                    font-family: monospace, sans-serif;
                }
                .cal-alarm-text {
                    font-size: 10px;
                    line-height: 1.15;
                }
                .cal-mini-pill {
                    font-size: 7.5px;
                    padding: 1px 3px;
                    font-weight: 600;
                }
                /* Koyu Tema Uyumu */
                [data-bs-theme="dark"] .cal-alarm-card {
                    background: #111827 !important;
                }
                [data-bs-theme="dark"] .cal-mini-header {
                    background: #0f172a !important;
                }
                [data-bs-theme="dark"] .cal-day-cell {
                    color: #cbd5e1;
                }
                [data-bs-theme="dark"] .cal-day-cell:hover:not(.cal-empty) {
                    background: rgba(255, 255, 255, 0.08);
                }
                [data-bs-theme="dark"] .cal-day-cell.is-today:not(.has-alarm) {
                    color: #5eead4;
                }
                [data-bs-theme="dark"] .cal-alarm-item {
                    background: #1e2530;
                    border-color: rgba(189, 107, 92, 0.35);
                }
                [data-bs-theme="dark"] .cal-alarm-text {
                    color: #f1f5f9 !important;
                }
                [data-bs-theme="dark"] .cal-right-col {
                    border-color: #334155 !important;
                }
            </style>
            <?php
            break;

        case 'widget-arac-ozeti':
        case 'widget-arac-ozet':
            $arac_toplam = max(1, (int) $toplam_aktif_arac);
            $arac_aktif_oran = (int) round((int) $saha_arac / $arac_toplam * 100);
            ?>
            <div class="<?php echo getWidgetWidthClass($widgetDomId, 'col-md-4 col-xl-4'); ?> widget-item kpi-widget" id="<?php echo $widgetDomId; ?>" style="<?php echo getWidgetStyle($widgetDomId); ?>">
                <div class="card border-0 h-100 dash-kpi-card">
                    <div class="card-body dash-kpi-body">
                        <div class="dash-kpi-header">
                            <div>
                                <span class="dash-kpi-label">Araç Durumu</span>
                                <div class="dash-kpi-value"><?php echo number_format((int) $toplam_aktif_arac, 0, ',', '.'); ?><span class="dash-kpi-unit">aktif araç</span></div>
                            </div>
                            <div class="dash-kpi-icon icon-purple"><i class="bx bx-car"></i></div>
                        </div>
                        <div class="dash-kpi-seg" role="img" aria-label="Araç dağılımı">
                            <span style="width: <?php echo (float) $aktif_a_yuzde; ?>%; background:#059669;" title="Saha: <?php echo (int) $saha_arac; ?>"></span>
                            <span style="width: <?php echo (float) $servis_a_yuzde; ?>%; background:#e11d48;" title="Serviste: <?php echo (int) $servisteki_arac; ?>"></span>
                            <span style="width: <?php echo (float) $bosta_a_yuzde; ?>%; background:#f59e0b;" title="Boşta: <?php echo (int) $bosta_arac; ?>"></span>
                        </div>
                        <div class="dash-kpi-legend cols-3">
                            <div class="dash-kpi-legend-item" style="--dot:#059669;"><span class="dash-kpi-legend-label">Saha Aracı</span><span class="dash-kpi-legend-value"><?php echo (int) $saha_arac; ?></span></div>
                            <div class="dash-kpi-legend-item" style="--dot:#e11d48;"><span class="dash-kpi-legend-label">Serviste</span><span class="dash-kpi-legend-value"><?php echo (int) $servisteki_arac; ?></span></div>
                            <div class="dash-kpi-legend-item" style="--dot:#f59e0b;"><span class="dash-kpi-legend-label">Boşta</span><span class="dash-kpi-legend-value"><?php echo (int) $bosta_arac; ?></span></div>
                        </div>
                        <div class="dash-kpi-footer">
                            <span class="dash-badge-soft soft-emerald">%<?php echo $arac_aktif_oran; ?> Sahada</span>
                            <a href="index.php?p=arac-takip/list" class="dash-card-link">Araç Listesi <i class="bx bx-chevron-right"></i></a>
                        </div>
                    </div>
                </div>
            </div>
<?php
            break;

        case 'widget-talep-nobet-ozet':
            $ozEsc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
            $ozTalepVar = \App\Service\Gate::allows('talepler');
            $ozGecVar = \App\Service\Gate::allows('personel-takip/list');
            $ozNobetVar = \App\Service\Gate::allows('nobet/list');
            $talepSayisi = (int) ($personel_talep_sayisi ?? 0);
            $gecSayisi = (int) ($gec_kalan_sayisi ?? 0);
            $nobetListe = is_array($nobetciler ?? null) ? $nobetciler : [];
            ?>
            <div class="<?php echo getWidgetWidthClass($widgetDomId, 'col-12 col-md-6'); ?> widget-item kpi-widget" id="<?php echo $widgetDomId; ?>" style="<?php echo getWidgetStyle($widgetDomId); ?>">
                <div class="card border-0 h-100 dash-kpi-card">
                    <div class="card-body dash-kpi-body dash-kpi-trio">
                        <?php if ($ozTalepVar): ?>
                        <div class="dash-kpi-trio-col">
                            <div class="dash-kpi-header">
                                <div>
                                    <span class="dash-kpi-label">Bekleyen Talepler</span>
                                    <div class="dash-kpi-value"><?php echo $talepSayisi; ?></div>
                                </div>
                                <div class="dash-kpi-icon icon-amber"><i class="bx bx-time-five"></i></div>
                            </div>
                            <div class="dash-kpi-note">Onay bekleyen işlemler</div>
                            <div class="dash-kpi-footer">
                                <span class="dash-badge-soft <?php echo $talepSayisi > 0 ? 'soft-amber' : 'soft-emerald'; ?>"><?php echo $talepSayisi > 0 ? 'Dikkat' : 'Stabil'; ?></span>
                                <a href="index.php?p=talepler/list" class="dash-card-link">Tümü <i class="bx bx-chevron-right"></i></a>
                            </div>
                        </div>
                        <?php endif; ?>
                        <?php if ($ozGecVar): ?>
                        <div class="dash-kpi-trio-col">
                            <div class="dash-kpi-header">
                                <div>
                                    <span class="dash-kpi-label">Geç Kalanlar</span>
                                    <div class="dash-kpi-value"><?php echo $gecSayisi; ?></div>
                                </div>
                                <div class="dash-kpi-icon icon-rose"><i class="bx bx-alarm-exclamation"></i></div>
                            </div>
                            <div class="dash-kpi-note">Bugün mesaiye geç kalanlar</div>
                            <div class="dash-kpi-footer">
                                <span class="dash-badge-soft <?php echo $gecSayisi > 0 ? 'soft-rose' : 'soft-emerald'; ?>"><?php echo $gecSayisi > 0 ? 'Gecikme' : 'Sorun yok'; ?></span>
                                <a href="index.php?p=personel-takip/list&amp;tab=tabGecKalanlar" class="dash-card-link">Tümü <i class="bx bx-chevron-right"></i></a>
                            </div>
                        </div>
                        <?php endif; ?>
                        <?php if ($ozNobetVar): ?>
                        <div class="dash-kpi-trio-col">
                            <div class="dash-kpi-header">
                                <div>
                                    <span class="dash-kpi-label">Bugünkü Nöbetçiler</span>
                                    <div class="dash-kpi-value"><?php echo count($nobetListe); ?></div>
                                </div>
                                <div class="dash-kpi-icon icon-blue"><i class="bx bx-calendar-star"></i></div>
                            </div>
                            <?php if ($nobetListe === []): ?>
                                <div class="dash-kpi-note">Bugün nöbetçi kaydı yok</div>
                            <?php else: ?>
                                <div class="dash-kpi-people">
                                    <?php foreach (array_slice($nobetListe, 0, 5) as $nobet): ?>
                                        <div class="dash-kpi-person">
                                            <img src="<?php echo homeAvatarUrl($nobet->resim_yolu ?? ''); ?>" alt="" onerror="this.src='assets/images/users/user-dummy-img.jpg'">
                                            <div class="flex-grow-1" style="min-width:0;">
                                                <div class="dash-kpi-person-name"><?php echo $ozEsc($nobet->adi_soyadi ?? ''); ?></div>
                                                <?php if (!empty($nobet->cep_telefonu)): ?><div class="dash-kpi-person-sub"><?php echo $ozEsc($nobet->cep_telefonu); ?></div><?php endif; ?>
                                            </div>
                                            <?php if (!empty($nobet->cep_telefonu)): ?><a href="tel:<?php echo $ozEsc($nobet->cep_telefonu); ?>" class="bx-no-drag" title="Ara"><i class="bx bx-phone"></i></a><?php endif; ?>
                                            <a href="javascript:void(0);" class="btn-send-nobet-reminder bx-no-drag" data-id="<?php echo $ozEsc(Security::encrypt($nobet->personel_id)); ?>" data-name="<?php echo $ozEsc($nobet->adi_soyadi ?? ''); ?>" title="Bildirim Gönder"><i class="bx bx-bell"></i></a>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <div class="dash-kpi-footer">
                                <span class="dash-badge-soft soft-blue">Nöbet</span>
                                <a href="index.php?p=nobet/list" class="dash-card-link">Takvim <i class="bx bx-chevron-right"></i></a>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
<?php
            break;

        case 'widget-bekleyen-talepler':
            $talepSayisi = (int) ($personel_talep_sayisi ?? 0);
            ?>
            <div class="<?php echo getWidgetWidthClass($widgetDomId, 'col-6 col-md-2'); ?> widget-item kpi-widget" id="<?php echo $widgetDomId; ?>" style="<?php echo getWidgetStyle($widgetDomId); ?>">
                <div class="card border-0 h-100 dash-kpi-card">
                    <div class="card-body dash-kpi-body">
                        <div class="dash-kpi-header">
                            <div>
                                <span class="dash-kpi-label">Bekleyen Talepler</span>
                                <div class="dash-kpi-value"><?php echo $talepSayisi; ?></div>
                            </div>
                            <div class="dash-kpi-icon icon-amber"><i class="bx bx-time-five"></i></div>
                        </div>
                        <div class="dash-kpi-note">Onay bekleyen işlemler</div>
                        <div class="dash-kpi-footer">
                            <span class="dash-badge-soft <?php echo $talepSayisi > 0 ? 'soft-amber' : 'soft-emerald'; ?>"><?php echo $talepSayisi > 0 ? 'Dikkat' : 'Stabil'; ?></span>
                            <a href="index.php?p=talepler/list" class="dash-card-link">Tümü <i class="bx bx-chevron-right"></i></a>
                        </div>
                    </div>
                </div>
            </div>
<?php
            break;

        case 'widget-dogum-gunleri':
            if (!Gate::allows('personel_listesi')) {
                break;
            }
            $dogumGunleri = $dogum_gunleri ?? [];
            $dgAylar = [1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan', 5 => 'Mayıs', 6 => 'Haziran', 7 => 'Temmuz', 8 => 'Ağustos', 9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık'];
            $dgYil = (int) date('Y');
            $dgAy = (int) date('n');
            $dgBugun = (int) date('j');
            $dgGunSayisi = (int) date('t');
            $dgIlkGun = (int) date('N', mktime(0, 0, 0, $dgAy, 1, $dgYil));
            $dgGunler = [];
            foreach ($dogumGunleri as $dgKayit) {
                $dgGun = $dgKayit['gun'];
                if ($dgKayit['ay'] === $dgAy) {
                    if ($dgGun > $dgGunSayisi) {
                        $dgGun = $dgGunSayisi;
                    }
                    $dgGunler[$dgGun][] = $dgKayit;
                }
            }
            ksort($dgGunler);
            $dgAyGunleri = $dgGunler;
            $dgGunler = isset($dgAyGunleri[$dgBugun]) ? [$dgBugun => $dgAyGunleri[$dgBugun]] : [];
            $dgToplam = 0;
            foreach ($dgGunler as $dgListe) {
                $dgToplam += count($dgListe);
            }
            ?>
            <div class="<?php echo getWidgetWidthClass($widgetDomId, 'col-md-4 col-xl-4'); ?> widget-item" id="<?php echo $widgetDomId; ?>" style="<?php echo getWidgetStyle($widgetDomId); ?>">
                <div class="card border-0 shadow-sm h-100 bordro-summary-card animate-card cal-alarm-card dg-card" data-dogum="<?php echo htmlspecialchars(json_encode($dogumGunleri, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>" data-yil="<?php echo $dgYil; ?>" data-ay="<?php echo $dgAy; ?>" style="border-radius: 12px; background: #fff; overflow: hidden; height: 260px !important; min-height: 260px !important; max-height: 260px !important;">
                    <div class="card-body p-2 px-3 d-flex flex-column h-100" style="overflow: hidden;">
                        <div class="row g-2 h-100 align-items-stretch">
                            <div class="col-7 cal-left-col d-flex flex-column justify-content-between">
                                <div class="cal-mini-header d-flex align-items-center justify-content-between px-2 py-1 text-white rounded-2 shadow-xs" style="background: #5b21b6;">
                                    <button type="button" class="btn btn-link btn-sm text-white-50 p-0 text-decoration-none cal-nav-btn" onclick="navigateDogumTakvimi(this, -1)" title="Önceki Ay">
                                        <i class="bx bx-chevron-left" style="font-size: 15px;"></i>
                                    </button>
                                    <span class="fw-bold cal-month-title dg-month-title" style="font-size: 0.8rem; letter-spacing: -0.01em;"><?php echo htmlspecialchars($dgAylar[$dgAy] . ' ' . $dgYil, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <button type="button" class="btn btn-link btn-sm text-white-50 p-0 text-decoration-none cal-nav-btn" onclick="navigateDogumTakvimi(this, 1)" title="Sonraki Ay">
                                        <i class="bx bx-chevron-right" style="font-size: 15px;"></i>
                                    </button>
                                </div>
                                <div class="cal-weekdays-grid my-1">
                                    <span>P</span><span>S</span><span>Ç</span><span>P</span><span>C</span><span>C</span><span>P</span>
                                </div>
                                <div class="cal-days-grid flex-grow-1 dg-days-grid">
                                    <?php
                                    for ($i = 1; $i < $dgIlkGun; $i++) {
                                        echo '<div class="cal-day-cell cal-empty"></div>';
                                    }
                                    for ($day = 1; $day <= $dgGunSayisi; $day++) {
                                        $classes = ['cal-day-cell'];
                                        if (isset($dgAyGunleri[$day])) {
                                            $classes[] = 'has-alarm';
                                        }
                                        if ($day === $dgBugun) {
                                            $classes[] = 'is-today';
                                        } elseif ($day < $dgBugun) {
                                            $classes[] = 'dg-past';
                                        }
                                        echo '<div class="' . implode(' ', $classes) . '" data-day="' . $day . '" onclick="selectDogumGunu(this, ' . $day . ')"><span class="cal-day-num">' . $day . '</span></div>';
                                    }
                                    ?>
                                </div>
                            </div>
                            <div class="col-5 cal-right-col d-flex flex-column border-start ps-2">
                                <div class="d-flex flex-column align-items-center mb-1 cal-alarm-header">
                                    <div class="mb-0"><i class="bx bx-cake" style="font-size: 17px; color: #7c3aed;"></i></div>
                                    <div class="d-flex align-items-center gap-1">
                                        <span class="cal-alarm-count-badge fw-bold dg-count">BUGÜN · <?php echo $dgToplam; ?> KİŞİ</span>
                                        <button type="button" class="btn btn-link btn-sm p-0 text-muted dg-reset d-none" onclick="resetDogumGunu(this)" title="Tümünü Göster">
                                            <i class="bx bx-x-circle" style="font-size: 13px;"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="cal-alarm-items-list flex-grow-1 overflow-auto dg-list" style="max-height: 168px;">
                                    <?php if (empty($dgGunler)): ?>
                                        <div class="text-center py-3 text-muted" style="font-size: 0.72rem;">
                                            <i class="bx bx-cake text-muted opacity-50 fs-3 d-block mb-1"></i>
                                            <span>Bugün doğum günü yok</span>
                                        </div>
                                    <?php else: ?>
                                        <?php foreach ($dgGunler as $gunNo => $gunListe): ?>
                                            <?php foreach ($gunListe as $dgKayit): ?>
                                                <div class="cal-alarm-item d-block mb-1" data-day="<?php echo (int) $gunNo; ?>" title="<?php echo htmlspecialchars($dgKayit['ad'], ENT_QUOTES, 'UTF-8'); ?>">
                                                    <div class="d-flex align-items-center justify-content-between">
                                                        <span class="cal-alarm-date fw-bold"><?php echo (int) $gunNo . ' ' . htmlspecialchars(mb_substr($dgAylar[$dgAy], 0, 3, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?></span>
                                                        <span class="badge dg-pill cal-mini-pill"><?php echo $dgYil - (int) $dgKayit['yil']; ?>. yaş</span>
                                                    </div>
                                                    <div class="cal-alarm-text text-truncate fw-semibold text-dark"><?php echo htmlspecialchars($dgKayit['ad'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <style>
                .dg-card .cal-mini-header { background: linear-gradient(135deg, #5b21b6, #7c3aed) !important; }
                .dg-card .cal-day-cell.has-alarm { background-color: #8b5cf6 !important; box-shadow: 0 1px 3px rgba(124, 58, 237, 0.35); }
                .dg-card .cal-day-cell.is-today { border-color: #f59e0b !important; }
                .dg-card .cal-day-cell.dg-past { opacity: 0.38; }
                .dg-card .cal-day-cell.is-selected { outline-color: #f59e0b; }
                .dg-card .cal-alarm-count-badge,
                .dg-card .cal-alarm-date { color: #6d28d9; }
                .dg-card .cal-alarm-item { background: #f5f3ff; border-color: #ddd6fe; }
                .dg-card .cal-alarm-item:hover { border-color: #8b5cf6; box-shadow: 0 2px 5px rgba(124, 58, 237, 0.15); }
                .dg-card .dg-pill { background: #ede9fe; color: #6d28d9; }
                [data-bs-theme="dark"] .dg-card .cal-alarm-item { background: #1e1b3a; border-color: rgba(139, 92, 246, 0.35); }
                [data-bs-theme="dark"] .dg-card .dg-pill { background: rgba(139, 92, 246, 0.2); color: #c4b5fd; }
            </style>
            <?php
            break;

        case 'widget-nobetciler':
            $nobetListe = is_array($nobetciler ?? null) ? $nobetciler : [];
            $nobetEsc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
            ?>
            <div class="<?php echo getWidgetWidthClass($widgetDomId, 'col-6 col-md-2'); ?> widget-item kpi-widget" id="<?php echo $widgetDomId; ?>" style="<?php echo getWidgetStyle($widgetDomId); ?>">
                <div class="card border-0 h-100 dash-kpi-card">
                    <div class="card-body dash-kpi-body">
                        <div class="dash-kpi-header">
                            <div>
                                <span class="dash-kpi-label">Bugünkü Nöbetçiler</span>
                                <div class="dash-kpi-value"><?php echo count($nobetListe); ?></div>
                            </div>
                            <div class="dash-kpi-icon icon-blue"><i class="bx bx-calendar-star"></i></div>
                        </div>
                        <?php if ($nobetListe === []): ?>
                            <div class="dash-kpi-note">Bugün nöbetçi kaydı yok</div>
                        <?php else: ?>
                            <div class="dash-kpi-people">
                                <?php foreach (array_slice($nobetListe, 0, 5) as $nobet): ?>
                                    <div class="dash-kpi-person">
                                        <img src="<?php echo homeAvatarUrl($nobet->resim_yolu ?? ''); ?>" alt="" onerror="this.src='assets/images/users/user-dummy-img.jpg'">
                                        <div class="flex-grow-1" style="min-width:0;">
                                            <div class="dash-kpi-person-name"><?php echo $nobetEsc($nobet->adi_soyadi ?? ''); ?></div>
                                            <?php if (!empty($nobet->cep_telefonu)): ?><div class="dash-kpi-person-sub"><?php echo $nobetEsc($nobet->cep_telefonu); ?></div><?php endif; ?>
                                        </div>
                                        <?php if (!empty($nobet->cep_telefonu)): ?><a href="tel:<?php echo $nobetEsc($nobet->cep_telefonu); ?>" class="bx-no-drag" title="Ara"><i class="bx bx-phone"></i></a><?php endif; ?>
                                        <a href="javascript:void(0);" class="btn-send-nobet-reminder bx-no-drag" data-id="<?php echo $nobetEsc(Security::encrypt($nobet->personel_id)); ?>" data-name="<?php echo $nobetEsc($nobet->adi_soyadi ?? ''); ?>" title="Bildirim Gönder"><i class="bx bx-bell"></i></a>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <div class="dash-kpi-footer">
                            <span class="dash-badge-soft soft-blue">Nöbet</span>
                            <a href="index.php?p=nobet/list" class="dash-card-link">Takvim <i class="bx bx-chevron-right"></i></a>
                        </div>
                    </div>
                </div>
            </div>
<?php
            break;

        case 'widget-gorevler':
        case 'widget-yaklasan-gorevler':
            ?>
            <div class="<?php echo getWidgetWidthClass($widgetDomId, ($width ?? 'col-md-6')); ?> widget-item" id="<?php echo $widgetDomId; ?>" style="<?php echo getWidgetStyle($widgetDomId); ?>">
                <div class="card summary-card" style="background: linear-gradient(145deg, rgba(255,255,255,0.98), rgba(248,250,252,0.99)); border: 1px solid rgba(226,232,240,0.8); border-radius: 12px; box-shadow: 0 4px 15px -3px rgba(0,0,0,0.05), 0 2px 5px -2px rgba(0,0,0,0.02);">
                    <div class="card-header align-items-center d-flex flex-wrap gap-2" style="border-bottom: 1px solid rgba(226,232,240,0.6); padding-bottom: 12px;">
                        <h5 class="card-title mb-0 d-flex align-items-center gap-2" style="font-family: 'Outfit', sans-serif;"><i class='bx bx-grid-vertical drag-handle' style="cursor: move;"></i><i class='bx bx-task' style="color: #6366f1;"></i> Yaklaşan Görevler <?php if (!empty($yaklasan_gorevler)): ?><span class="badge bg-light text-muted ms-1" style="font-size: 0.75rem; border: 1px solid var(--bs-border-color);"><?php echo count($yaklasan_gorevler); ?></span><?php endif; ?></h5>
                        <div class="d-flex align-items-center gap-2 ms-auto"><button type="button" class="btn btn-sm btn-soft-secondary rounded-circle p-0 d-flex align-items-center justify-content-center" style="width: 28px; height: 28px;" onclick="location.reload();"><i class="bx bx-refresh fs-5"></i></button><a href="index.php?p=gorevler/list" class="btn btn-sm btn-soft-primary rounded-pill fw-semibold border-0" style="padding: 0.25rem 0.75rem; font-size: 0.75rem;">Tümü <i class="bx bx-right-arrow-alt ms-1"></i></a></div>
                    </div>
                    <div class="card-body" style="padding: 1rem; min-height: <?php echo ($height ?? 'auto'); ?>;">
                        <?php if (empty($yaklasan_gorevler)): ?>
                            <div class="text-center py-4"><i class="bx bx-check-circle" style="font-size: 48px; opacity: 0.2; color: #10b981;"></i><p class="text-muted mt-2 mb-0" style="font-weight: 500;">Yaklaşan görev bulunmuyor.</p></div>
                        <?php else: ?>
                            <div class="yaklasan-gorev-list">
                                <?php foreach ($yaklasan_gorevler as $gorev): ?>
                                    <?php
                                    $renk = $gorev->liste_renk ?: '#6366f1';
                                    $tarihVar = !empty($gorev->tarih);
                                    $isGecikti = $tarihVar && (strtotime($gorev->tarih . ' ' . ($gorev->saat ?? '23:59:59')) < time());
                                    $isBugun = $tarihVar && ($gorev->tarih == date('Y-m-d'));
                                    $status_color = $isGecikti ? '#ef4444' : ($isBugun ? '#f59e0b' : ($tarihVar ? '#10b981' : '#64748b'));
                                    $status_text = $tarihVar ? date('d M', strtotime($gorev->tarih)) : 'Tarih Yok';
                                    $hex = ltrim($renk, '#');
                                    $iconBg = "rgba(".hexdec(substr($hex, 0, 2)).", ".hexdec(substr($hex, 2, 2)).", ".hexdec(substr($hex, 4, 2)).", 0.1)";
                                    ?>
                                    <a href="index.php?p=gorevler/list&task_id=<?php echo $gorev->id; ?>" class="gorev-card p-3">
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="icon-box" style="background: <?php echo $iconBg; ?>;"><i class="bx bx-check-double" style="color: <?php echo $renk; ?>; font-size: 1.1rem;"></i></div>
                                            <div class="flex-grow-1 overflow-hidden"><h6 class="mb-1 text-truncate fw-semibold" style="font-size: 0.9rem; color: var(--bs-heading-color);"><?php echo htmlspecialchars($gorev->baslik); ?></h6><div class="d-flex align-items-center gap-2"><i class="bx bx-folder" style="font-size: 0.75rem; color: <?php echo $renk; ?>;"></i><span class="text-muted text-truncate" style="font-size: 0.75rem;"><?php echo htmlspecialchars($gorev->liste_adi); ?></span></div></div>
                                            <div class="text-end flex-shrink-0 ms-2"><div class="d-flex align-items-center justify-content-end gap-2 mb-1"><span class="text-muted" style="font-size: 0.75rem;"><?php echo $status_text; ?></span><div class="status-dot" style="background-color: <?php echo $status_color; ?>;"></div><?php if ($isGecikti): ?><i class="bx bxs-error-circle text-danger" style="font-size: 0.9rem;"></i><?php endif; ?></div><i class="bx bx-chevron-right text-muted opacity-50"></i></div>
                                        </div>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php
            break;

        case 'widget-bildirimler':
            $logMetaHelper = function($log) {
                $actionType = $log->action_type ?? 'Sistem Olayı';
                $desc = $log->description ?? '';
                $level = (int)($log->level ?? 0);

                // Platform tespiti
                $platform = null;
                $platformIcon = 'bx-desktop';
                if (preg_match('/^\[(Desktop|Mobile|PWA|Cron|API|Sistem|Web)\]/i', $desc, $matches)) {
                    $platform = ucfirst(strtolower($matches[1]));
                    if (strtolower($platform) === 'mobile') $platformIcon = 'bx-mobile-alt';
                    elseif (strtolower($platform) === 'pwa') $platformIcon = 'bx-devices';
                    elseif (strtolower($platform) === 'cron') $platformIcon = 'bx-sync';
                    elseif (strtolower($platform) === 'api') $platformIcon = 'bx-code-alt';
                    else $platformIcon = 'bx-desktop';
                    
                    $cleanDesc = trim(preg_replace('/^\[(Desktop|Mobile|PWA|Cron|API|Sistem|Web)\]\s*/i', '', $desc));
                } else {
                    $cleanDesc = $desc;
                }

                $lowerAction = mb_strtolower($actionType, 'UTF-8');
                $lowerDesc = mb_strtolower($desc, 'UTF-8');

                if ($level >= 2 || str_contains($lowerAction, 'hata') || str_contains($lowerAction, 'kritik') || str_contains($lowerAction, 'güvenlik')) {
                    $icon = 'bx-error-circle';
                    $accent = '#ef4444';
                    $category = 'Kritik Olay';
                } elseif (str_contains($lowerAction, 'sil') || str_contains($lowerDesc, 'silindi')) {
                    $icon = 'bx-trash';
                    $accent = '#f43f5e';
                    $category = 'Silme İşlemi';
                } elseif (str_contains($lowerAction, 'sayfa') || str_contains($lowerAction, 'görüntüle')) {
                    $icon = 'bx-window-alt';
                    $accent = '#6366f1';
                    $category = 'Gezinti';
                } elseif (str_contains($lowerAction, 'cron') || str_contains($lowerAction, 'otomasyon')) {
                    $icon = 'bx-sync';
                    $accent = '#0ea5e9';
                    $category = 'Otomasyon';
                } elseif (str_contains($lowerAction, 'personel') || str_contains($lowerAction, 'çalışan')) {
                    $icon = 'bx-user-check';
                    $accent = '#3b82f6';
                    $category = 'Personel';
                } elseif (str_contains($lowerAction, 'maaş') || str_contains($lowerAction, 'bordro') || str_contains($lowerAction, 'avans') || str_contains($lowerAction, 'hakediş') || str_contains($lowerAction, 'fatura') || str_contains($lowerAction, 'cari')) {
                    $icon = 'bx-wallet';
                    $accent = '#10b981';
                    $category = 'Finans';
                } elseif (str_contains($lowerAction, 'puantaj') || str_contains($lowerAction, 'nöbet') || str_contains($lowerAction, 'izin') || str_contains($lowerAction, 'mesai')) {
                    $icon = 'bx-calendar-event';
                    $accent = '#8b5cf6';
                    $category = 'Vardiya';
                } elseif (str_contains($lowerAction, 'araç') || str_contains($lowerAction, 'yakıt') || str_contains($lowerAction, 'km') || str_contains($lowerAction, 'filo')) {
                    $icon = 'bx-car';
                    $accent = '#f59e0b';
                    $category = 'Araç & Filo';
                } elseif (str_contains($lowerAction, 'endeks') || str_contains($lowerAction, 'sayaç') || str_contains($lowerAction, 'kesme') || str_contains($lowerAction, 'online')) {
                    $icon = 'bx-broadcast';
                    $accent = '#06b6d4';
                    $category = 'Saha';
                } else {
                    $icon = 'bx-info-circle';
                    $accent = '#3b82f6';
                    $category = 'Sistem';
                }

                $hex = ltrim($accent, '#');
                $iconBg = "rgba(" . hexdec(substr($hex, 0, 2)) . ", " . hexdec(substr($hex, 2, 2)) . ", " . hexdec(substr($hex, 4, 2)) . ", 0.12)";

                $time = strtotime($log->created_at);
                $diff = time() - $time;
                if ($diff < 60) {
                    $relTime = 'Az önce';
                } elseif ($diff < 3600) {
                    $relTime = floor($diff / 60) . ' dk önce';
                } elseif ($diff < 86400) {
                    $relTime = floor($diff / 3600) . ' saat önce';
                } elseif ($diff < 172800) {
                    $relTime = 'Dün';
                } else {
                    $relTime = date('d.m.Y', $time);
                }

                $userName = $log->adi_soyadi ?? 'Sistem';
                $initials = mb_strtoupper(mb_substr($userName, 0, 1, 'UTF-8'), 'UTF-8');

                return [
                    'icon' => $icon,
                    'accent' => $accent,
                    'iconBg' => $iconBg,
                    'category' => $category,
                    'platform' => $platform,
                    'platformIcon' => $platformIcon,
                    'cleanDesc' => $cleanDesc,
                    'relTime' => $relTime,
                    'user' => $userName,
                    'initials' => $initials,
                    'dateFormatted' => date('d.m.Y', $time),
                    'timeFormatted' => date('H:i', $time)
                ];
            };

            $parseBrowserInfo = function($ua) {
                $ua = $ua ?: '';
                if (stripos($ua, 'Chrome') !== false && stripos($ua, 'Edg') === false && stripos($ua, 'OPR') === false) {
                    return ['icon' => 'bxl-chrome', 'name' => 'Chrome', 'color' => '#ea4335', 'bg' => 'rgba(234,67,53,0.12)'];
                } elseif (stripos($ua, 'Edg') !== false) {
                    return ['icon' => 'bxl-edge', 'name' => 'Edge', 'color' => '#0078d7', 'bg' => 'rgba(0,120,215,0.12)'];
                } elseif (stripos($ua, 'Firefox') !== false) {
                    return ['icon' => 'bxl-firefox', 'name' => 'Firefox', 'color' => '#ff7118', 'bg' => 'rgba(255,113,24,0.12)'];
                } elseif (stripos($ua, 'Safari') !== false && stripos($ua, 'Chrome') === false) {
                    return ['icon' => 'bxl-apple', 'name' => 'Safari', 'color' => '#0f172a', 'bg' => 'rgba(15,23,42,0.12)'];
                } elseif (stripos($ua, 'Opera') !== false || stripos($ua, 'OPR') !== false) {
                    return ['icon' => 'bxl-opera', 'name' => 'Opera', 'color' => '#ff1b2d', 'bg' => 'rgba(255,27,45,0.12)'];
                }
                return ['icon' => 'bx-globe', 'name' => (!empty($ua) ? mb_strimwidth($ua, 0, 16, '...') : 'Web'), 'color' => '#64748b', 'bg' => 'rgba(100,116,139,0.12)'];
            };

            $parseAiPrompt = function($rawPrompt) {
                $rawPrompt = trim($rawPrompt ?? '');
                $payload = null;
                $mainPrompt = $rawPrompt;
                
                if (preg_match('/^(.*?)(?:\s*(?:Bordro Bağlamı|Bağlam|Context|Veri Seti|Veri|JSON|Payload)\s*:\s*|\s+)(\{.*)$/us', $rawPrompt, $matches)) {
                    $mainPrompt = trim($matches[1]);
                    $payload = trim($matches[2]);
                } elseif (preg_match('/^(.*?)(?:\n\s*|\s+)(\{.*)$/us', $rawPrompt, $matches)) {
                    $mainPrompt = trim($matches[1]);
                    $payload = trim($matches[2]);
                }
                
                if (empty($mainPrompt) && !empty($payload)) {
                    $mainPrompt = 'Yapay Zeka Analiz / Rapor Sorgusu';
                }
                
                $shortSummary = mb_strimwidth($mainPrompt, 0, 130, '...');
                
                return [
                    'mainPrompt' => $mainPrompt,
                    'shortSummary' => $shortSummary,
                    'hasPayload' => !empty($payload),
                    'payload' => $payload,
                    'fullPrompt' => $rawPrompt
                ];
            };
            ?>
            <style>
                #widget-bildirimler .summary-card { border:1px solid #dbe4ef !important; box-shadow:0 4px 18px rgba(15,23,42,.04) !important; }
                #widget-bildirimler .notification-list { display:flex; flex-direction:column; gap:8px; background:#f8fafc; }
                #widget-bildirimler .notification-card { 
                    position:relative; 
                    background:#fff; 
                    border:1px solid #e2e8f0; 
                    border-left:3.5px solid var(--activity-accent,#3b82f6); 
                    border-radius:10px; 
                    padding:11px 14px;
                    transition:all .18s cubic-bezier(.16,1,.3,1); 
                    box-shadow:0 1px 3px rgba(0,0,0,.02);
                }
                #widget-bildirimler .notification-card:hover { 
                    border-color:#bfdbfe; 
                    box-shadow:0 6px 18px -2px rgba(15,23,42,.08); 
                    transform:translateY(-2px); 
                }
                #widget-bildirimler .notification-card .icon-box { 
                    width:38px;height:38px;min-width:38px;border-radius:10px;display:flex;align-items:center;justify-content:center;
                    transition:transform .18s ease;
                }
                #widget-bildirimler .notification-card:hover .icon-box { transform:scale(1.06); }
                #widget-bildirimler .finder-tabs-nav .nav-link.active,
                #widget-bildirimler .finder-tabs-nav .nav-link.active * { color:#1d4ed8 !important; }
                #widget-bildirimler .finder-tabs-nav .nav-link.active { background:#fff !important;border-color:#bfdbfe !important;box-shadow:0 2px 7px rgba(37,99,235,.12) !important; }
                #widget-bildirimler .finder-tabs-nav .nav-link.active .badge { background:#e0e7ff !important; color:#1e40af !important; }
                #widget-bildirimler .tab-content { background:#f8fafc; }
                #widget-bildirimler .tab-pane { padding: 12px; }
                #widget-bildirimler .log-subtle-table { width:100%; border-collapse:separate; border-spacing:0 8px; }
                #widget-bildirimler .log-subtle-table tr { 
                    background:#ffffff; 
                    border:1px solid #e2e8f0; 
                    border-radius:10px; 
                    transition:all .18s ease; 
                    box-shadow:0 1px 3px rgba(0,0,0,.02);
                }
                #widget-bildirimler .log-subtle-table tr:hover { 
                    border-color:#cbd5e1; 
                    box-shadow:0 4px 12px rgba(15,23,42,.06); 
                    transform:translateY(-1px);
                }
                #widget-bildirimler .log-subtle-table td { 
                    padding:10px 14px; 
                    vertical-align:middle; 
                    border-top:1px solid #e2e8f0; 
                    border-bottom:1px solid #e2e8f0; 
                }
                #widget-bildirimler .log-subtle-table td:first-child { 
                    border-left:1px solid #e2e8f0; 
                    border-top-left-radius:10px; 
                    border-bottom-left-radius:10px; 
                }
                #widget-bildirimler .log-subtle-table td:last-child { 
                    border-right:1px solid #e2e8f0; 
                    border-top-right-radius:10px; 
                    border-bottom-right-radius:10px; 
                }

                /* Dark mode */
                [data-bs-theme="dark"] #widget-bildirimler .notification-list,
                [data-bs-theme="dark"] #widget-bildirimler .tab-content { background:#151922; }
                [data-bs-theme="dark"] #widget-bildirimler .notification-card { background:#1e2430;border-color:#2e3646; }
                [data-bs-theme="dark"] #widget-bildirimler .notification-card:hover { border-color:#3e4a60; box-shadow:0 6px 18px rgba(0,0,0,.35); }
                [data-bs-theme="dark"] #widget-bildirimler .finder-tabs-nav .nav-link.active,
                [data-bs-theme="dark"] #widget-bildirimler .finder-tabs-nav .nav-link.active * { color:#60a5fa !important; }
                [data-bs-theme="dark"] #widget-bildirimler .finder-tabs-nav .nav-link.active .badge { background:#1e3a8a !important; color:#93c5fd !important; }
                [data-bs-theme="dark"] #widget-bildirimler .log-subtle-table tr { background:#1e2430; }
                [data-bs-theme="dark"] #widget-bildirimler .log-subtle-table td { border-color:#2e3646 !important; }
                [data-bs-theme="dark"] #widget-bildirimler .log-subtle-table tr:hover { border-color:#3e4a60; }
            </style>
            <div class="<?php echo getWidgetWidthClass($widgetDomId, ($width ?? 'col-12')); ?> widget-item" id="<?php echo $widgetDomId; ?>" style="<?php echo getWidgetStyle($widgetDomId); ?>">
                <div class="card summary-card" style="background: linear-gradient(145deg, rgba(255,255,255,0.98), rgba(248,250,252,0.99)); border: 1px solid rgba(226,232,240,0.8); border-radius: 12px; box-shadow: 0 4px 15px -3px rgba(0,0,0,0.05), 0 2px 5px -2px rgba(0,0,0,0.02);">
                    <div class="card-body p-0" style="min-height: <?php echo ($height ?? 'auto'); ?>;">
                        <div class="finder-tabs-shell px-3 pt-3 pb-2" style="display: none; border-bottom: 1px solid rgba(226,232,240,0.9); background: linear-gradient(180deg, #f8fafc 0%, #eef2f7 100%);">
                            <div class="d-flex align-items-center gap-3 flex-wrap">
                                <div class="flex-grow-1">
                                    <ul class="nav nav-pills finder-tabs-nav gap-2 m-0" role="tablist">
                                        <li class="nav-item" role="presentation">
                                            <a class="nav-link active d-flex align-items-center gap-2" data-bs-toggle="tab" href="#gorev-tab" role="tab" style="border-radius: 10px; padding: 0.5rem 0.85rem; background: rgba(255,255,255,0.72); border: 1px solid rgba(148,163,184,0.22); color: #334155; font-size: 0.78rem; font-weight: 600; box-shadow: inset 0 1px 0 rgba(255,255,255,0.65);">
                                                <i class="bx bx-bell" style="font-size: 1rem;"></i>
                                                <span>Görev ve Bildirimler</span>
                                                <?php if (!empty($recent_logs)): ?><span class="badge rounded-pill" style="background: #e2e8f0; color: #334155; font-size: 0.68rem;"><?php echo count($recent_logs); ?></span><?php endif; ?>
                                            </a>
                                        </li>
                                        <li class="nav-item" role="presentation">
                                            <a class="nav-link d-flex align-items-center gap-2" data-bs-toggle="tab" href="#personel-giris-tab" role="tab" style="border-radius: 10px; padding: 0.5rem 0.85rem; background: rgba(255,255,255,0.52); border: 1px solid rgba(148,163,184,0.18); color: #475569; font-size: 0.78rem; font-weight: 600;">
                                                <i class="bx bx-id-card" style="font-size: 1rem;"></i>
                                                <span>Personel Girişleri</span>
                                                <?php if (!empty($personelLogs)): ?><span class="badge rounded-pill" style="background: #e2e8f0; color: #334155; font-size: 0.68rem;"><?php echo count($personelLogs); ?></span><?php endif; ?>
                                            </a>
                                        </li>
                                        <li class="nav-item" role="presentation">
                                            <a class="nav-link d-flex align-items-center gap-2" data-bs-toggle="tab" href="#kullanici-giris-tab" role="tab" style="border-radius: 10px; padding: 0.5rem 0.85rem; background: rgba(255,255,255,0.52); border: 1px solid rgba(148,163,184,0.18); color: #475569; font-size: 0.78rem; font-weight: 600;">
                                                <i class="bx bx-shield-quarter" style="font-size: 1rem;"></i>
                                                <span>Yönetici Girişleri</span>
                                                <?php if (!empty($kullaniciLogs)): ?><span class="badge rounded-pill" style="background: #e2e8f0; color: #334155; font-size: 0.68rem;"><?php echo count($kullaniciLogs); ?></span><?php endif; ?>
                                            </a>
                                        </li>
                                        <?php if (\App\Service\Gate::allows('ai_is_ajani_arac_takip')): ?>
                                            <?php 
                                             if (!isset($aiAgentLogs)) {
                                                 $systemLogModel = new \App\Model\SystemLogModel();
                                                 $aiAgentLogs = $systemLogModel->getAiAgentLogs(10);
                                             }
                                             ?>
                                            <li class="nav-item" role="presentation">
                                                <a class="nav-link d-flex align-items-center gap-2" data-bs-toggle="tab" href="#ai-agent-tab" role="tab" style="border-radius: 10px; padding: 0.5rem 0.85rem; background: rgba(255,255,255,0.52); border: 1px solid rgba(148,163,184,0.18); color: #475569; font-size: 0.78rem; font-weight: 600;">
                                                    <i class="bx bx-bot" style="font-size: 1rem;"></i>
                                                    <span>Yapay Zeka Sorguları</span>
                                                    <?php if (!empty($aiAgentLogs)): ?><span class="badge rounded-pill" style="background: #e2e8f0; color: #334155; font-size: 0.68rem;"><?php echo count($aiAgentLogs); ?></span><?php endif; ?>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                                <div class="flex-shrink-0 ms-auto">
                                    <a href="index.php?p=logs/list" class="btn btn-sm rounded-pill" style="background: rgba(255,255,255,0.8); border: 1px solid rgba(148,163,184,0.22); color: #334155; font-weight: 600; padding: 0.45rem 0.9rem;">
                                        <i class="bx bx-list-ul me-1"></i> Tümünü Gör
                                    </a>
                                </div>
                            </div>
                        </div>
                        <div class="tab-content" style="height: <?php echo ($height ?? 'auto'); ?>; overflow-y: auto;">
                            <!-- 1. Sekme: Görev & Bildirimler / Sistem Logları -->
                            <div class="tab-pane active" id="gorev-tab" role="tabpanel">
                                <div class="notification-list">
                                    <?php if (empty($recent_logs)): ?>
                                        <div class="text-center py-5" style="color: #64748b;">
                                            <div class="avatar-md mx-auto mb-3">
                                                <div class="avatar-title rounded-circle bg-light text-muted font-size-24"><i class="bx bx-bell-off"></i></div>
                                            </div>
                                            <h6 class="fw-semibold text-dark mb-1">Kayıt Bulunmamaktadır</h6>
                                            <p class="text-muted font-size-12 mb-0">Sistemde son döneme ait bildirim kaydı mevcut değil.</p>
                                        </div>
                                    <?php else: ?>
                                        <?php foreach ($recent_logs as $log): ?>
                                            <?php
                                            $meta = $logMetaHelper($log);
                                            ?>
                                            <div class="notification-card btn-log-detay" style="cursor:pointer;--activity-accent:<?php echo $meta['accent']; ?>;" data-title="<?php echo htmlspecialchars($log->action_type, ENT_QUOTES, 'UTF-8'); ?>" data-user="<?php echo htmlspecialchars($meta['user'], ENT_QUOTES, 'UTF-8'); ?>" data-date="<?php echo date('d.m.Y H:i', strtotime($log->created_at)); ?>" data-content="<?php echo htmlspecialchars($log->description, ENT_QUOTES, 'UTF-8'); ?>">
                                                <div class="d-flex align-items-center gap-3">
                                                    <!-- İkon Kutusu -->
                                                    <div class="icon-box flex-shrink-0" style="background: <?php echo $meta['iconBg']; ?>;">
                                                        <i class="bx <?php echo $meta['icon']; ?>" style="color: <?php echo $meta['accent']; ?>; font-size: 1.25rem;"></i>
                                                    </div>

                                                    <!-- İçerik Bilgileri -->
                                                    <div class="flex-grow-1 overflow-hidden">
                                                        <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                                                            <span class="fw-bold font-size-13 text-dark text-truncate" style="max-width: 220px;"><?php echo htmlspecialchars($log->action_type, ENT_QUOTES, 'UTF-8'); ?></span>
                                                            <span class="badge rounded-pill px-2 py-0.5 font-size-11" style="background: <?php echo $meta['iconBg']; ?>; color: <?php echo $meta['accent']; ?>; font-weight: 600;">
                                                                <?php echo $meta['category']; ?>
                                                            </span>
                                                            <?php if ($meta['platform']): ?>
                                                                <span class="badge bg-light text-muted border px-2 py-0.5 font-size-11">
                                                                    <i class="bx <?php echo $meta['platformIcon']; ?> me-1"></i><?php echo $meta['platform']; ?>
                                                                </span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <p class="text-muted mb-0 text-truncate font-size-12" style="opacity:.92;" title="<?php echo htmlspecialchars($meta['cleanDesc'], ENT_QUOTES, 'UTF-8'); ?>">
                                                            <?php echo mb_strimwidth(htmlspecialchars($meta['cleanDesc'], ENT_QUOTES, 'UTF-8'), 0, 140, "..."); ?>
                                                        </p>
                                                    </div>

                                                    <!-- Sağ Taraf: Kullanıcı & Zaman -->
                                                    <div class="flex-shrink-0 text-end d-flex flex-column align-items-end gap-1 ps-2">
                                                        <div class="d-flex align-items-center gap-1.5 font-size-12 fw-semibold text-dark">
                                                            <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary fw-bold" style="width: 22px; height: 22px; font-size: 0.68rem;">
                                                                <?php echo $meta['initials']; ?>
                                                            </span>
                                                            <span class="text-truncate" style="max-width: 140px;"><?php echo htmlspecialchars($meta['user'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                        </div>
                                                        <div class="d-flex align-items-center gap-2 font-size-11 text-muted">
                                                            <span class="text-nowrap" title="<?php echo date('d.m.Y H:i:s', strtotime($log->created_at)); ?>">
                                                                <i class="bx bx-time-five me-1 opacity-75"></i><?php echo $meta['relTime']; ?>
                                                            </span>
                                                            <span class="badge bg-light text-muted border px-1.5 py-0.5 rounded font-size-11">
                                                                <?php echo $meta['timeFormatted']; ?>
                                                            </span>
                                                        </div>
                                                    </div>

                                                    <!-- Detay Ok İkonu -->
                                                    <div class="flex-shrink-0 text-muted opacity-50 ms-1">
                                                        <i class="bx bx-chevron-right font-size-18"></i>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- 2. Sekme: Personel Girişleri -->
                            <div class="tab-pane" id="personel-giris-tab" role="tabpanel">
                                <div class="table-responsive">
                                    <table class="log-subtle-table align-middle mb-0">
                                        <tbody>
                                            <?php if (empty($personelLogs)): ?>
                                                <tr><td colspan="4" class="text-center py-4 text-muted">Giriş kaydı bulunamadı.</td></tr>
                                            <?php else: foreach ($personelLogs as $ll): ?>
                                                <?php 
                                                $bInfo = $parseBrowserInfo($ll->tarayici ?? ''); 
                                                $pInitials = mb_strtoupper(mb_substr($ll->adi_soyadi ?? 'P', 0, 1, 'UTF-8'), 'UTF-8');
                                                ?>
                                                <tr>
                                                    <td style="width: 32%;">
                                                        <div style="display: flex; align-items: center; gap: 10px;">
                                                            <div style="width: 36px; height: 36px; min-width: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.85rem; background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%); color: #0284c7; flex-shrink: 0;">
                                                                <?php echo $pInitials; ?>
                                                            </div>
                                                            <div style="display: flex; flex-direction: column; justify-content: center; min-width: 0;">
                                                                <span class="log-user-name" style="font-size: 0.82rem; font-weight: 700; color: #1e293b; line-height: 1.25; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                                                    <?php echo htmlspecialchars($ll->adi_soyadi); ?>
                                                                </span>
                                                                <div style="margin-top: 3px;">
                                                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill font-size-10 px-1.5 py-0.5">Personel</span>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td style="width: 25%;">
                                                        <div class="d-flex align-items-center gap-1.5 font-size-12 text-muted">
                                                            <i class="bx bx-calendar text-primary font-size-14"></i>
                                                            <span class="fw-semibold text-dark"><?php echo date('d.m.Y', strtotime($ll->tarih)); ?></span>
                                                            <span class="badge bg-light text-muted border px-1.5 py-0.5 font-size-11"><?php echo date('H:i', strtotime($ll->tarih)); ?></span>
                                                        </div>
                                                    </td>
                                                    <td style="width: 23%;">
                                                        <span class="badge rounded-pill d-inline-flex align-items-center gap-1 font-size-11 px-2.5 py-1" style="background: <?php echo $bInfo['bg']; ?>; color: <?php echo $bInfo['color']; ?>; border: 1px solid rgba(0,0,0,0.06);">
                                                            <i class="bx <?php echo $bInfo['icon']; ?>"></i> <?php echo htmlspecialchars($bInfo['name']); ?>
                                                        </span>
                                                    </td>
                                                    <td style="width: 20%; text-align: right;">
                                                        <div class="d-inline-flex align-items-center gap-1 font-size-11 text-muted bg-light border rounded-pill px-2.5 py-1">
                                                            <i class="bx bx-network-chart text-info"></i>
                                                            <span class="font-monospace fw-medium"><?php echo htmlspecialchars($ll->ip_adresi); ?></span>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- 3. Sekme: Yönetici Girişleri -->
                            <div class="tab-pane" id="kullanici-giris-tab" role="tabpanel">
                                <div class="table-responsive">
                                    <table class="log-subtle-table align-middle mb-0">
                                        <tbody>
                                            <?php if (empty($kullaniciLogs)): ?>
                                                <tr><td colspan="4" class="text-center py-4 text-muted">Giriş kaydı bulunamadı.</td></tr>
                                            <?php else: foreach ($kullaniciLogs as $ll): ?>
                                                <?php 
                                                $uInitials = mb_strtoupper(mb_substr($ll->adi_soyadi ?? 'Y', 0, 1, 'UTF-8'), 'UTF-8');
                                                ?>
                                                <tr>
                                                    <td style="width: 32%;">
                                                        <div style="display: flex; align-items: center; gap: 10px;">
                                                            <div style="width: 36px; height: 36px; min-width: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.85rem; background: linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%); color: #16a34a; flex-shrink: 0;">
                                                                <?php echo $uInitials; ?>
                                                            </div>
                                                            <div style="display: flex; flex-direction: column; justify-content: center; min-width: 0;">
                                                                <span class="log-user-name" style="font-size: 0.82rem; font-weight: 700; color: #1e293b; line-height: 1.25; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                                                    <?php echo htmlspecialchars($ll->adi_soyadi); ?>
                                                                </span>
                                                                <div style="margin-top: 3px;">
                                                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill font-size-10 px-1.5 py-0.5">Yönetici</span>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td style="width: 26%;">
                                                        <div class="d-flex align-items-center gap-1.5 font-size-12 text-muted">
                                                            <i class="bx bx-calendar text-success font-size-14"></i>
                                                            <span class="fw-semibold text-dark"><?php echo date('d.m.Y', strtotime($ll->tarih)); ?></span>
                                                            <span class="badge bg-light text-muted border px-1.5 py-0.5 font-size-11"><?php echo date('H:i', strtotime($ll->tarih)); ?></span>
                                                        </div>
                                                    </td>
                                                    <td style="width: 22%;">
                                                        <span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill font-size-11 px-2.5 py-1">
                                                            <i class="bx bx-shield-check me-1"></i> Güvenli Oturum
                                                        </span>
                                                    </td>
                                                    <td style="width: 20%; text-align: right;">
                                                        <div class="d-inline-flex align-items-center gap-1 font-size-11 text-muted bg-light border rounded-pill px-2.5 py-1">
                                                            <i class="bx bx-shield-quarter text-success"></i>
                                                            <span class="font-monospace fw-medium"><?php echo htmlspecialchars($ll->ip_adresi); ?></span>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- 4. Sekme: Yapay Zeka Sorguları -->
                            <?php if (\App\Service\Gate::allows('ai_is_ajani_arac_takip')): ?>
                            <div class="tab-pane" id="ai-agent-tab" role="tabpanel">
                                <div class="table-responsive">
                                    <table class="log-subtle-table align-middle mb-0">
                                        <tbody>
                                            <?php if (empty($aiAgentLogs)): ?>
                                                <tr><td colspan="5" class="text-center py-4 text-muted">Yapay zeka sorgu kaydı bulunamadı.</td></tr>
                                            <?php else: foreach ($aiAgentLogs as $ail): ?>
                                                <?php 
                                                $aiInitials = mb_strtoupper(mb_substr($ail->adi_soyadi ?? 'A', 0, 1, 'UTF-8'), 'UTF-8');
                                                $parsed = $parseAiPrompt($ail->prompt ?? '');
                                                $modelName = $ail->model_used ?? 'gpt-4o-mini';
                                                ?>
                                                <tr class="btn-log-detay" style="cursor: pointer;"
                                                    data-title="Yapay Zeka Sorgusu (<?php echo htmlspecialchars($modelName, ENT_QUOTES, 'UTF-8'); ?>)"
                                                    data-user="<?php echo htmlspecialchars($ail->adi_soyadi ?? 'Kullanıcı', ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-date="<?php echo date('d.m.Y H:i', strtotime($ail->created_at)); ?>"
                                                    data-content="<?php echo htmlspecialchars(mb_strimwidth((string) $ail->prompt, 0, 4000, '...', 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?>"
                                                    data-response="<?php echo htmlspecialchars(mb_strimwidth((string) ($ail->response ?? ''), 0, 4000, '...', 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?>">
                                                    <td style="width: 22%;">
                                                        <div style="display: flex; align-items: center; gap: 10px;">
                                                            <div style="width: 36px; height: 36px; min-width: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.85rem; background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%); color: #d97706; flex-shrink: 0;">
                                                                <?php echo $aiInitials; ?>
                                                            </div>
                                                            <div style="display: flex; flex-direction: column; justify-content: center; min-width: 0;">
                                                                <span class="log-user-name" style="font-size: 0.82rem; font-weight: 700; color: #1e293b; line-height: 1.25; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                                                    <?php echo htmlspecialchars($ail->adi_soyadi); ?>
                                                                </span>
                                                                <div style="margin-top: 3px;">
                                                                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill font-size-10 px-1.5 py-0.5">Sorgulayan</span>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td style="width: 48%;">
                                                        <div class="d-flex flex-column gap-1">
                                                            <div class="d-flex align-items-start gap-1.5">
                                                                <i class="bx bx-bot text-warning font-size-15 mt-0.5 flex-shrink-0"></i>
                                                                <span class="font-size-12 fw-medium text-dark text-truncate" style="line-height: 1.4; max-width: 460px;" title="<?php echo htmlspecialchars($parsed['mainPrompt'], ENT_QUOTES, 'UTF-8'); ?>">
                                                                    <?php echo htmlspecialchars($parsed['shortSummary'], ENT_QUOTES, 'UTF-8'); ?>
                                                                </span>
                                                            </div>
                                                            <?php if ($parsed['hasPayload']): ?>
                                                                <div class="d-flex align-items-center gap-1 mt-0.5 ms-4">
                                                                    <span class="badge bg-light text-muted border font-size-10 px-1.5 py-0.5 rounded-pill">
                                                                        <i class="bx bx-data me-1 text-primary"></i>Veri Seti Eki İçeriyor
                                                                    </span>
                                                                    <span class="font-size-11 text-primary fw-medium ms-1"><i class="bx bx-show-alt me-0.5"></i>Detay için tıklayın</span>
                                                                </div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                    <td style="width: 13%; text-align: center;">
                                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2 py-1 font-size-11">
                                                            <i class="bx bx-chip me-1"></i><?php echo htmlspecialchars($modelName); ?>
                                                        </span>
                                                    </td>
                                                    <td style="width: 14%; text-align: right;">
                                                        <div class="font-size-11 text-muted text-nowrap">
                                                            <i class="bx bx-time-five me-1"></i><?php echo date('d.m.Y H:i', strtotime($ail->created_at)); ?>
                                                        </div>
                                                    </td>
                                                    <td style="width: 3%; text-align: center;">
                                                        <i class="bx bx-chevron-right text-muted opacity-50 font-size-16"></i>
                                                    </td>
                                                </tr>
                                            <?php endforeach; endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php
            break;

        case 'widget-gec-kalanlar':
            $gecSayisi = (int) ($gec_kalan_sayisi ?? 0);
            ?>
            <div class="<?php echo getWidgetWidthClass($widgetDomId, 'col-6 col-md-2'); ?> widget-item kpi-widget" id="<?php echo $widgetDomId; ?>" style="<?php echo getWidgetStyle($widgetDomId); ?>">
                <div class="card border-0 h-100 dash-kpi-card">
                    <div class="card-body dash-kpi-body">
                        <div class="dash-kpi-header">
                            <div>
                                <span class="dash-kpi-label">Geç Kalanlar</span>
                                <div class="dash-kpi-value"><?php echo $gecSayisi; ?></div>
                            </div>
                            <div class="dash-kpi-icon icon-rose"><i class="bx bx-alarm-exclamation"></i></div>
                        </div>
                        <div class="dash-kpi-note">Bugün mesaiye geç kalanlar</div>
                        <div class="dash-kpi-footer">
                            <span class="dash-badge-soft <?php echo $gecSayisi > 0 ? 'soft-rose' : 'soft-emerald'; ?>"><?php echo $gecSayisi > 0 ? 'Gecikme' : 'Sorun yok'; ?></span>
                            <a href="index.php?p=personel-takip/list&amp;tab=tabGecKalanlar" class="dash-card-link">Tümü <i class="bx bx-chevron-right"></i></a>
                        </div>
                    </div>
                </div>
            </div>
<?php
            break;

        case 'widget-talepler':
            ?>
            <div class="<?php echo getWidgetWidthClass('widget-talepler', 'col-md-6'); ?> widget-item" id="widget-talepler" style="<?php echo getWidgetStyle('widget-talepler'); ?>">
                <div class="card summary-card" style="border-radius: 12px; overflow: hidden;">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class='bx bx-grid-vertical drag-handle me-1'></i> Bekleyen Talepler</h5>
                    </div>
                    <div class="card-body p-0" style="height: <?php echo ($height ?? '300px'); ?>; overflow-y: auto;">
                        <div class="table-responsive">
                            <table class="table table-centered table-nowrap mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Personel</th>
                                        <th>Talep Tipi</th>
                                        <th>Detay</th>
                                        <th>Tarih</th>
                                        <th>İşlem</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $filtered_requests = [];
                                    if (!empty($recent_requests)) {
                                        $canAvans = \App\Service\Gate::allows('avans_talepleri');
                                        foreach ($recent_requests as $req) {
                                            if ($req->tip == 'Avans' && !$canAvans) {
                                                continue;
                                            }
                                            $filtered_requests[] = $req;
                                        }
                                    }
                                    ?>
                                    <?php if (empty($filtered_requests)): ?>
                                        <tr><td colspan="5" class="text-center py-4">Bekleyen talep bulunmamaktadır.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($filtered_requests as $req):
                                            $personel = $personel_map[$req->personel_id] ?? null;
                                            $badgeClass = 'badge-warning';
                                            if ($req->tip == 'Avans') $badgeClass = 'badge-success';
                                            if ($req->tip == 'İzin') $badgeClass = 'badge-primary';
                                            if ($req->tip == 'Talep') $badgeClass = 'badge-info';
                                            if ($req->tip == 'Nöbet Değişim') $badgeClass = 'bg-warning text-dark';
                                            if ($req->tip == 'Nöbet Mazeret') $badgeClass = 'bg-danger text-white';
                                            if ($req->tip == 'Nöbet Talebi') $badgeClass = 'bg-info text-white';

                                            $is_nobet = in_array($req->tip, ['Nöbet Değişim', 'Nöbet Mazeret', 'Nöbet Talebi']);
                                            $link_url = $is_nobet ? 'index.php?p=nobet/talepler' : 'index.php?p=talepler/list';
                                            ?>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <div class="flex-shrink-0 me-3">
                                                            <img src="<?php echo homeAvatarUrl($personel->resim_yolu ?? ''); ?>" alt="" class="avatar-xs rounded-circle" onerror="this.onerror=null;this.src='assets/images/users/user-dummy-img.jpg'">
                                                        </div>
                                                        <div class="flex-grow-1">
                                                            <h5 class="font-size-14 mb-1"><?php echo $personel ? $personel->adi_soyadi : 'Personel #'.$req->personel_id; ?></h5>
                                                            <p class="text-muted mb-0 font-size-12"><?php echo $personel ? $personel->departman : ''; ?></p>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td><span class="badge <?php echo $badgeClass; ?> font-size-12"><?php echo $req->tip; ?></span></td>
                                                <td><?php echo $req->tip == 'Avans' ? number_format($req->detay, 2) . ' ₺' : $req->detay; ?></td>
                                                <td><?php echo date('d.m.Y', strtotime($req->tarih)); ?></td>
                                                <td>
                                                    <div class="btn-group">
                                                        <a href="<?php echo $link_url; ?>" class="btn btn-primary btn-sm"><i class='bx bx-right-arrow-alt'></i></a>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <?php
            break;

        case 'widget-izindekiler':
            ?>
            <div class="<?php echo getWidgetWidthClass('widget-izindekiler', 'col-md-6'); ?> widget-item" id="widget-izindekiler" style="<?php echo getWidgetStyle('widget-izindekiler'); ?>">
                <div class="card summary-card" style="border-radius: 12px; overflow: hidden;">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class='bx bx-grid-vertical drag-handle me-1'></i> Şu Anda İzinde Olan Personeller</h5>
                    </div>
                    <div class="card-body p-0" style="height: <?php echo ($height ?? '300px'); ?>; overflow-y: auto;">
                        <div class="table-responsive">
                            <table class="table table-centered table-nowrap mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Personel</th>
                                        <th>İzin Tipi</th>
                                        <th>Bitiş Tarihi</th>
                                        <th>Kalan Gün</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($izindekiler)): ?>
                                        <tr><td colspan="4" class="text-center py-4">Şu an izinde olan personel bulunmamaktadır.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($izindekiler as $izin): ?>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <div class="flex-shrink-0 me-3">
                                                            <img src="<?php echo homeAvatarUrl($izin->resim_yolu ?? ''); ?>" alt="" class="avatar-xs rounded-circle" onerror="this.onerror=null;this.src='assets/images/users/user-dummy-img.jpg'">
                                                        </div>
                                                        <div class="flex-grow-1">
                                                            <h5 class="font-size-14 mb-1"><?php echo $izin->adi_soyadi; ?></h5>
                                                            <p class="text-muted mb-0 font-size-12"><?php echo $izin->departman; ?></p>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td><?php echo $izin->izin_tipi_adi; ?></td>
                                                <td><?php echo date('d.m.Y', strtotime($izin->bitis_tarihi)); ?></td>
                                                <td>
                                                    <?php
                                                    $bitis = new DateTime($izin->bitis_tarihi);
                                                    $bugun = new DateTime();
                                                    $diff = $bugun->diff($bitis);
                                                    echo $diff->format('%a gün');
                                                    ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <?php
            break;

        case 'widget-aparat-kritik':
            $akEsc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
            $akVeri = $aparat_kritik ?? ['depo' => [], 'ekipler' => [], 'toplam' => 0];
            $akRozet = static function (array $e) use ($akEsc): string {
                $renk = $e['seviye'] === 'bitti' ? 'danger' : 'warning';
                return '<span class="badge bg-' . $renk . '-subtle text-' . $renk . ' border border-' . $renk . '-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold me-1 mb-1">'
                    . $akEsc($e['aparat_adi']) . ': ' . (int) $e['adet'] . ' / ' . (int) $e['esik'] . '</span>';
            };
            ?>
            <div class="<?php echo getWidgetWidthClass('widget-aparat-kritik', 'col-md-6'); ?> widget-item" id="widget-aparat-kritik" style="<?php echo getWidgetStyle('widget-aparat-kritik'); ?>">
                <div class="card summary-card" style="border-radius: 12px; overflow: hidden;">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class='bx bx-grid-vertical drag-handle me-1'></i> Aparat Kritik Stok</h5>
                        <a href="index.php?p=aparat-takip/list" class="btn btn-sm btn-subtle-primary">Aparat Takip</a>
                    </div>
                    <div class="card-body" style="height: <?php echo ($height ?? '300px'); ?>; overflow-y: auto;">
                        <?php if (empty($akVeri['toplam'])): ?>
                            <div class="h-100 d-flex flex-column align-items-center justify-content-center text-center text-muted">
                                <i class="bx bx-check-circle text-success" style="font-size: 32px;"></i>
                                <div class="mt-1">Depoda ve ekiplerde kritik seviyede aparat yok.</div>
                            </div>
                        <?php else: ?>
                            <?php if (!empty($akVeri['depo'])): ?>
                                <div class="mb-3">
                                    <div class="fw-semibold text-dark mb-1"><i class="bx bx-buildings me-1"></i> Depo</div>
                                    <div><?php foreach ($akVeri['depo'] as $e) { echo $akRozet($e); } ?></div>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($akVeri['ekipler'])): ?>
                                <div class="fw-semibold text-dark mb-1"><i class="bx bx-group me-1"></i> Ekipler / Personel</div>
                                <ul class="list-unstyled mb-0">
                                    <?php foreach ($akVeri['ekipler'] as $ekip): ?>
                                        <li class="border-top py-2">
                                            <div class="font-size-13 fw-medium text-dark"><?php echo $akEsc($ekip['uyeler'] !== '' ? $ekip['uyeler'] : 'Personel atanmamış'); ?> <small class="text-muted">(<?php echo $akEsc($ekip['ekip_kodu']); ?>)</small></div>
                                            <div class="mt-1"><?php foreach ($ekip['eksikler'] as $e) { echo $akRozet($e); } ?></div>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php
            break;

        case 'widget-is-turu-istatistikleri':
            ?>
            <div class="<?php echo getWidgetWidthClass($widgetDomId, ($width ?? 'col-md-6')); ?> widget-item" id="<?php echo $widgetDomId; ?>" style="<?php echo getWidgetStyle($widgetDomId); ?>">
                <div class="card summary-card" style="border-radius: 12px; overflow: hidden;">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class='bx bx-grid-vertical drag-handle me-1'></i> İş Türü İstatistikleri</h5>
                        <div class="d-flex align-items-center gap-2">
                            <select class="form-select form-select-sm" id="stats-year-filter" style="width: 100px;">
                                <?php
                                $currentYear = date('Y');
                                for ($y = $currentYear; $y >= $currentYear - 4; $y--) {
                                    echo "<option value='$y'>$y</option>";
                                }
                                ?>
                            </select>
                        </div>
                    </div>
                    <div class="card-body" style="height: <?php echo ($height ?? '400px'); ?>; overflow-y: auto;">
                        <div id="work-type-stats-chart" style="min-height: 400px; height: 100%;">
                            <!-- Chart will be initialized by JS -->
                        </div>
                    </div>
                </div>
            </div>
            <?php
            break;

        case 'widget-is-emri-sonucu-istatistikleri':
            ?>
            <div class="<?php echo getWidgetWidthClass($widgetDomId, ($width ?? 'col-md-6')); ?> widget-item" id="<?php echo $widgetDomId; ?>" style="<?php echo getWidgetStyle($widgetDomId); ?>">
                <div class="card summary-card" style="border-radius: 12px; overflow: hidden;">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class='bx bx-grid-vertical drag-handle me-1'></i> İş Emri Sonuç İstatistikleri</h5>
                        <div class="d-flex align-items-center gap-2">
                            <select class="form-select form-select-sm" id="stats-result-month-filter" style="width: 120px;">
                                <?php
                                $aylar = ["Ocak", "Şubat", "Mart", "Nisan", "Mayıs", "Haziran", "Temmuz", "Ağustos", "Eylül", "Ekim", "Kasım", "Aralık"];
                                $currentMonth = date('n');
                                foreach ($aylar as $index => $ay) {
                                    $val = $index + 1;
                                    $selected = ($val == $currentMonth) ? 'selected' : '';
                                    echo "<option value='$val' $selected>$ay</option>";
                                }
                                ?>
                            </select>
                            <select class="form-select form-select-sm" id="stats-result-year-filter" style="width: 100px;">
                                <?php
                                $currentYear = date('Y');
                                for ($y = $currentYear; $y >= $currentYear - 4; $y--) {
                                    echo "<option value='$y'>$y</option>";
                                }
                                ?>
                            </select>
                        </div>
                    </div>
                    <div class="card-body" style="height: <?php echo ($height ?? '400px'); ?>; overflow-y: auto;">
                        <div id="work-result-stats-chart" style="min-height: 400px; height: 100%;">
                            <!-- Chart will be initialized by JS -->
                        </div>
                    </div>
                </div>
            </div>
            <?php
            break;
    }

    return ob_get_clean();
}

function renderSkeleton(string $widgetId, string $width = 'col-md-6', string $height = '200px') {
    global $saved_settings, $dashboard_is_free;
    $is_free = $dashboard_is_free ?? ($_COOKIE['switch_free_layout'] ?? 'false') === 'true';

    $w = $saved_settings[$widgetId]['width'] ?? '';
    $h = $saved_settings[$widgetId]['height'] ?? '';
    $left = $saved_settings[$widgetId]['left'] ?? '';
    $top = $saved_settings[$widgetId]['top'] ?? '';
    $hidden = $saved_settings[$widgetId]['hidden'] ?? '';
    $style = '';
    $class = $width;

    if ($is_free) {
        if (!empty($w)) {
            if (!str_contains($w, 'col-')) {
                $style .= "width: {$w} !important; ";
            } else {
                $class = $w;
            }
        }

        if (!empty($h) && $h !== 'auto') {
            $style .= "height: {$h} !important; ";
        } else {
            $style .= "min-height: {$height}; ";
        }

        if ($left !== '' && $top !== '') {
            $style .= "position: absolute !important; left: {$left} !important; top: {$top} !important; ";
        }
    } else {
        $style .= "min-height: {$height}; ";
    }

    if ($hidden === 'true') {
        $style .= "display: none !important; ";
    }

    return '
    <div class="'.$class.' widget-item lazy-widget" id="'.$widgetId.'" data-lazy-load="true" style="'.$style.'">
        <div class="card border-0 shadow-sm h-100" style="border-radius: 12px;">
            <div class="card-body p-4">
                <div class="skeleton-shimmer" style="height: 20px; width: 40%; margin-bottom: 20px; border-radius: 4px; background: rgba(0,0,0,0.05);"></div>
                <div class="skeleton-shimmer" style="height: 15px; width: 100%; margin-bottom: 10px; border-radius: 4px; background: rgba(0,0,0,0.03);"></div>
                <div class="skeleton-shimmer" style="height: 15px; width: 90%; margin-bottom: 10px; border-radius: 4px; background: rgba(0,0,0,0.03);"></div>
                <div class="skeleton-shimmer" style="height: 15px; width: 95%; margin-bottom: 10px; border-radius: 4px; background: rgba(0,0,0,0.03);"></div>
            </div>
        </div>
    </div>';
}
