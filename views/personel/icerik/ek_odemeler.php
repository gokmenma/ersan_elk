<?php
use App\Helper\Security;
use App\Helper\Form;
use App\Helper\Date;
use App\Model\BordroParametreModel;

// Bordro parametrelerinden gelir türlerini getir
$BordroParametreModel = new BordroParametreModel();
$gelir_turleri_param = $BordroParametreModel->getGelirTurleri();

// PHP TABANLI FİLTRELEME (Server-side filtreleme yapıldığı için sadece input değerlerini $_GET üzerinden alır)
$filter_mode = $_GET['filter_mode'] ?? $_GET['filter_ek_mode'] ?? 'donem';
$filter_baslangic = $_GET['filter_ek_baslangic'] ?? '';
$filter_bitis = $_GET['filter_ek_bitis'] ?? '';
$filter_donem = $_GET['filter_ek_donem'] ?? '';
$filter_yil = $_GET['filter_ek_yil'] ?? date('Y');
$years = [];
for ($i = 2025; $i <= date('Y'); $i++) {
    $years[$i] = $i;
}

// İstatistikler ve Gruplama
$toplamEkOdeme = 0;
$aktifSurekliOdeme = 0;
$grouped_ek_odemeler = [];

foreach ($ek_odemeler as $k) {
    // İstatistikler
    if (($k->tekrar_tipi ?? 'tek_sefer') == 'surekli' && ($k->aktif ?? 1) == 1) {
        $aktifSurekliOdeme++;
    }
    // Tek seferlik ve sabit tutarların toplamı
    if (($k->tekrar_tipi ?? 'tek_sefer') == 'tek_sefer' || (($k->tekrar_tipi ?? 'tek_sefer') == 'surekli' && ($k->hesaplama_tipi ?? 'sabit') == 'sabit')) {
        $toplamEkOdeme += $k->tutar ?? 0;
    }

    // Gruplama Ana Adı (Örn: Prim, Yol Yardımı vb.)
    $grup_adi = $k->parametre_adi ?? ucfirst($k->tur ?? 'Diğer');
    if (!isset($grouped_ek_odemeler[$grup_adi])) {
        $grouped_ek_odemeler[$grup_adi] = [
            'items' => [], // Alt gruplandırılmış öğeler
            'toplam_tutar' => 0,
            'count' => 0
        ];
    }

    // Açıklamayı normalleştir (Adet bilgisini temizle, sadece fiyatı bırak)
    // Örn: "[Sayaç] ... (20 Adet x 80,00 ₺)" -> "[Sayaç] ... (80,00 ₺)"
    $raw_desc = $k->aciklama ?? '';
    $normalized_desc = preg_replace('/\(\d+\s*Adet\s*x\s*([\d,.]+)\s*₺\)/iu', '($1 ₺)', $raw_desc);
    
    // Alt Gruplama Anahtarı: Tür + Dönem + Normalize Edilmiş Açıklama
    $sub_key = md5(
        ($k->parametre_id ?? 0) . 
        ($k->donem_id ?? 0) . 
        ($k->hesaplama_tipi ?? '') . 
        ($k->tekrar_tipi ?? '') .
        $normalized_desc
    );

    if (!isset($grouped_ek_odemeler[$grup_adi]['items'][$sub_key])) {
        $grouped_ek_odemeler[$grup_adi]['items'][$sub_key] = (object)[
            'item' => clone $k,
            'adet' => 0,
            'toplam_tutar' => 0,
            'ids' => [],
            'display_desc' => $normalized_desc
        ];
    }

    $grouped_ek_odemeler[$grup_adi]['items'][$sub_key]->adet++;
    $grouped_ek_odemeler[$grup_adi]['items'][$sub_key]->toplam_tutar += $k->tutar ?? 0;
    $grouped_ek_odemeler[$grup_adi]['items'][$sub_key]->ids[] = $k->id;
    
    $grouped_ek_odemeler[$grup_adi]['count']++;

    // Grup toplam tutar
    if (($k->tekrar_tipi ?? 'tek_sefer') == 'tek_sefer' || (($k->tekrar_tipi ?? 'tek_sefer') == 'surekli' && ($k->hesaplama_tipi ?? 'sabit') == 'sabit')) {
        $grouped_ek_odemeler[$grup_adi]['toplam_tutar'] += $k->tutar ?? 0;
    }
}
?>

<div class="row">
    <!-- Ek Ödemeler Bölümü -->
    <div class="col-12 mb-4">
        <div class="card border shadow-sm" style="border-radius: 12px; overflow: hidden;">
            <div class="card-header bg-transparent border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3">
                <div class="d-flex align-items-center gap-2">
                    <div class="avatar-xs d-flex align-items-center justify-content-center bg-success-subtle text-success rounded-2" style="width:34px;height:34px;font-size:18px;flex-shrink:0;">
                        <i class="bx bx-plus-circle"></i>
                    </div>
                    <div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <h5 class="card-title mb-0 text-dark font-size-14 fw-semibold">Personel Ek Ödemeleri</h5>
                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Toplam: <?= number_format($toplamEkOdeme, 2, ',', '.') ?> TL</span>
                            <?php if ($aktifSurekliOdeme > 0): ?>
                                <span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold"><i class="bx bx-refresh me-1"></i><?= $aktifSurekliOdeme ?> Sürekli Ödeme</span>
                            <?php endif; ?>
                        </div>
                        <div class="font-size-12 text-muted">Personele ait prim, ikramiye, yol/araç ve diğer tüm ek ödemeleri yönetin.</div>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <!-- Görünüm Modu -->
                    <div class="segmented-control-container bg-light-subtle" style="padding: 2px;">
                        <input type="radio" class="segmented-control-input" name="ekOdemeViewMode" id="ekOdemeViewListe"
                            autocomplete="off" onchange="toggleEkOdemeView('liste')">
                        <label class="segmented-control-label py-1 px-2 font-size-12" for="ekOdemeViewListe">
                            <i class="bx bx-list-ul me-1"></i>Liste
                        </label>

                        <input type="radio" class="segmented-control-input" name="ekOdemeViewMode"
                            id="ekOdemeViewGruplu" autocomplete="off" checked onchange="toggleEkOdemeView('gruplu')">
                        <label class="segmented-control-label py-1 px-2 font-size-12" for="ekOdemeViewGruplu">
                            <i class="bx bx-grid-alt me-1"></i>Gruplu
                        </label>
                    </div>

                    <div class="vr mx-1 d-none d-md-block" style="height: 22px; align-self: center;"></div>

                    <!-- İşlemler -->
                    <div class="action-container d-flex align-items-center gap-2">
                        <!-- Filtre Butonu -->
                        <button class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" type="button"
                            data-bs-toggle="collapse" data-bs-target="#filterEkOdemeCollapse" aria-expanded="false" style="height: 34px; border-radius: 8px;">
                            <i data-feather="filter" style="width:14px; height:14px;"></i>
                            <span>Filtrele</span>
                        </button>

                        <button type="button" class="btn btn-sm btn-success d-inline-flex align-items-center gap-1 px-3"
                            id="btnOpenEkOdemeModal" style="height: 34px; border-radius: 8px;">
                            <i class="bx bx-plus font-size-16"></i>
                            <span>Yeni Ek Ödeme Ekle</span>
                        </button>
                    </div>
                </div>
            </div>
            <div class="card-body p-2">
                <!-- Filtre Alanı -->
                <?php
                $is_ek_filter_open = $_GET['is_ek_filter_open'] ?? null;
                if ($is_ek_filter_open !== null) {
                    $ek_collapse_class = $is_ek_filter_open == '1' ? 'show' : '';
                } else {
                    $has_ek_filter = !empty($_GET['filter_mode']) && $_GET['filter_mode'] !== 'donem';
                    if ($has_ek_filter || !empty($_GET['filter_ek_baslangic']) || !empty($_GET['filter_ek_bitis']) || !empty($_GET['filter_ek_donem'])) {
                        $ek_collapse_class = 'show';
                    } else {
                        $ek_collapse_class = '';
                    }
                }
                ?>
                <div class="collapse border-bottom <?= $ek_collapse_class ?>" id="filterEkOdemeCollapse">
                    <div class="px-3 py-2 bg-light-subtle rounded-2 mb-2">
                        <form id="formEkOdemeFilter" method="GET">
                            <?php foreach ($_GET as $key => $val): ?>
                                <?php if (!str_starts_with($key, 'filter_ek_') && $key !== 'filter_mode'): ?>
                                    <input type="hidden" name="<?= htmlspecialchars($key) ?>"
                                        value="<?= htmlspecialchars($val) ?>">
                                <?php endif; ?>
                            <?php endforeach; ?>

                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <!-- Sol: Mod Seçimi -->
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <span class="font-size-12 fw-semibold text-muted text-nowrap">
                                        <i class="bx bx-filter-alt me-1 text-primary"></i>Filtre Modu:
                                    </span>
                                    <div class="segmented-control-container bg-white border" style="padding: 2px;">
                                        <input type="radio" class="segmented-control-input" name="filter_mode"
                                            id="modeEkTarih" value="tarih" <?= $filter_mode === 'tarih' ? 'checked' : '' ?>>
                                        <label class="segmented-control-label py-1 px-2 font-size-12" for="modeEkTarih">Tarih</label>

                                        <input type="radio" class="segmented-control-input" name="filter_mode"
                                            id="modeEkDonem" value="donem" <?= $filter_mode === 'donem' ? 'checked' : '' ?>>
                                        <label class="segmented-control-label py-1 px-2 font-size-12" for="modeEkDonem">Dönem</label>

                                        <input type="radio" class="segmented-control-input" name="filter_mode"
                                            id="modeEkYil" value="yil" <?= $filter_mode === 'yil' ? 'checked' : '' ?>>
                                        <label class="segmented-control-label py-1 px-2 font-size-12" for="modeEkYil">Yıl</label>
                                    </div>
                                </div>

                                <!-- Sağ: Seçili Mod Alanları -->
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <!-- Tarih Aralığı Inputları -->
                                    <div class="filter-group filter-tarih <?= $filter_mode !== 'tarih' ? 'd-none' : '' ?>" style="min-width: 170px;">
                                        <?= Form::FormFloatInput("text", "filter_ek_baslangic", $_GET['filter_ek_baslangic'] ?? '', "Başlangıç Tarihi", "Tarih Seçin", "calendar", "form-control flatpickr", false, null, "off", false, 'id="filter_ek_baslangic"') ?>
                                    </div>
                                    <div class="filter-group filter-tarih <?= $filter_mode !== 'tarih' ? 'd-none' : '' ?>" style="min-width: 170px;">
                                        <?= Form::FormFloatInput("text", "filter_ek_bitis", $_GET['filter_ek_bitis'] ?? '', "Bitiş Tarihi", "Tarih Seçin", "calendar", "form-control flatpickr", false, null, "off", false, 'id="filter_ek_bitis"') ?>
                                    </div>

                                    <!-- Dönem Inputu -->
                                    <div class="filter-group filter-donem <?= $filter_mode !== 'donem' ? 'd-none' : '' ?>" style="min-width: 220px;">
                                        <?= Form::FormSelect2(
                                            name: "filter_ek_donem",
                                            options: ['' => 'Tüm Dönemler'] + ($tum_donemler ?? []),
                                            selectedValue: $_GET['filter_ek_donem'] ?? '',
                                            label: "Dönem Filtresi",
                                            icon: "calendar",
                                            valueField: '',
                                            textField: '',
                                            required: false,
                                        ) ?>
                                    </div>

                                    <!-- Yıl Inputu -->
                                    <div class="filter-group filter-yil <?= $filter_mode !== 'yil' ? 'd-none' : '' ?>" style="min-width: 160px;">
                                        <?= Form::FormSelect2(
                                            name: "filter_ek_yil",
                                            options: $years,
                                            selectedValue: $filter_yil,
                                            label: "Yıl Filtresi",
                                            icon: "calendar",
                                            valueField: '',
                                            textField: '',
                                            required: false,
                                        ) ?>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <script>
                    setTimeout(function () {
                        if (typeof feather !== 'undefined') { feather.replace(); }

                        // Month Picker initialization - REMOVED
                        if (typeof flatpickr !== 'undefined') {
                            // Filtre formundaki flatpickrlar için otomatik submit
                            flatpickr("#formEkOdemeFilter .flatpickr", {
                                locale: "tr",
                                dateFormat: "d.m.Y",
                                onChange: function () {
                                    $('#formEkOdemeFilter').submit();
                                }
                            });

                            // Diğer flatpickrlar (modallar vb.) için normal başlatma
                            flatpickr(".flatpickr:not(#formEkOdemeFilter .flatpickr)", {
                                locale: "tr",
                                dateFormat: "d.m.Y"
                            });
                        }
                    }, 200);

                    // Mod değişimini dinle
                    $(document).on('change', 'input[name="filter_mode"]', function () {
                        const mode = $(this).val();
                        $('.filter-group').addClass('d-none');
                        $('.filter-' + mode).removeClass('d-none');
                        $('#formEkOdemeFilter').submit();
                    });

                    // select2 ve diğer input değişimlerini dinle
                    $(document).on('change', '#formEkOdemeFilter select, #formEkOdemeFilter input:not(.segmented-control-input)', function () {
                        $('#formEkOdemeFilter').submit();
                    });

                    // AJAX tabanlı filtreleme
                    $(document).off('submit', '#formEkOdemeFilter').on('submit', '#formEkOdemeFilter', function (e) {
                        e.preventDefault();
                        var mode = $('input[name="filter_mode"]:checked').val();
                        var filter_baslangic = $('#filter_ek_baslangic').val();
                        var filter_bitis = $('#filter_ek_bitis').val();
                        var filter_donem = $('[name="filter_ek_donem"]').val() || '';
                        var filter_yil = $('[name="filter_ek_yil"]').val() || '';
                        var is_open = $('#filterEkOdemeCollapse').hasClass('show') ? 1 : 0;

                        var targetPane = document.getElementById('ek_odemeler');
                        if (targetPane) {
                            var url = 'views/personel/get-tab-content.php?tab=ek_odemeler&id=<?= $id ?>' +
                                '&filter_mode=' + mode +
                                '&filter_ek_baslangic=' + filter_baslangic +
                                '&filter_ek_bitis=' + filter_bitis +
                                '&filter_ek_donem=' + filter_donem +
                                '&filter_ek_yil=' + filter_yil +
                                '&is_ek_filter_open=' + is_open;

                            targetPane.setAttribute('data-url', url);
                            targetPane.setAttribute('data-loaded', 'false');
                            if (typeof window.loadTabContent === 'function') {
                                window.loadTabContent(targetPane);
                            }
                        }
                    });
                </script>

                <div class="table-responsive">
                    <!-- Gruplu Görünüm -->
                    <table class="table table-hover mb-0 w-100" id="tblEkOdemelerGruplu">
                        <thead class="table-light">
                            <tr>
                                <th>Tür</th>
                                <th>Kayıt Sayısı</th>
                                <th>Toplam Tutar</th>
                                <th class="text-end">İşlem</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($grouped_ek_odemeler as $grup_adi => $grup): ?>
                                <?php $row_id = 'grp_' . md5($grup_adi . rand()); ?>
                                <tr style="cursor: pointer;" data-bs-toggle="collapse" data-bs-target="#<?= $row_id ?>"
                                    aria-expanded="false">
                                    <td class="fw-bold text-success">
                                        <i class="bx bx-chevron-right me-1"></i> <?= htmlspecialchars($grup_adi) ?>
                                    </td>
                                    <td><span class="badge bg-secondary"><?= $grup['count'] ?> Adet</span></td>
                                    <td class="fw-bold"><?= number_format($grup['toplam_tutar'], 2, ',', '.') ?> TL</td>
                                    <td class="text-end"><i class="bx bx-chevron-down"></i></td>
                                </tr>
                                <tr class="collapse" id="<?= $row_id ?>">
                                    <td colspan="4" class="p-0">
                                        <div class="p-3 bg-light">
                                            <table class="table table-sm table-bordered bg-white mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>Tür</th>
                                                        <th>Tekrar</th>
                                                        <th>Hesaplama</th>
                                                        <th>Tutar / Oran</th>
                                                        <th>Kayıt Yapan / Kayıt Tarihi</th>
                                                        <th>Tarih</th>
                                                        <th>Dönem</th>
                                                        <th>Açıklama</th>
                                                        <th>Durum</th>
                                                        <th class="text-center">İşlem</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($grup['items'] as $g_item): ?>
                                                        <?php 
                                                        $k = $g_item->item; 
                                                        $adet = $g_item->adet;
                                                        $toplam_tutar = $g_item->toplam_tutar;
                                                        $ids = implode(',', $g_item->ids);
                                                        $enc_id = Security::encrypt($k->id); 
                                                        ?>
                                                        <tr data-id="<?= $enc_id ?>" data-ids="<?= $ids ?>">
                                                            <td>
                                                                <span class="badge bg-soft-danger text-white">
                                                                    <?= $k->parametre_adi ?? ucfirst($k->tur ?? 'Diğer') ?>
                                                                </span>
                                                            </td>
                                                            <td>
                                                                <?php if (($k->tekrar_tipi ?? 'tek_sefer') == 'surekli'): ?>
                                                                    <span class="badge bg-warning text-dark"><i
                                                                            class="bx bx-refresh me-1"></i>Sürekli</span>
                                                                <?php else: ?>
                                                                    <span class="badge bg-secondary">Tek Seferlik</span>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td>
                                                                <?php
                                                                $hesaplama_labels = [
                                                                    'sabit' => '<i class="bx bx-money"></i> Sabit Tutar',
                                                                    'oran_net' => '<i class="bx bx-percent"></i> Net Üzerinden',
                                                                    'oran_brut' => '<i class="bx bx-percent"></i> Brüt Üzerinden'
                                                                ];
                                                                echo $hesaplama_labels[$k->hesaplama_tipi ?? 'sabit'] ?? 'Sabit Tutar';
                                                                ?>
                                                                <?php if (intval($k->banka_matrahina_ekle ?? 1) === 1): ?>
                                                                    <div class="mt-1"><span class="badge bg-soft-success text-success" style="font-size: 10px;"><i class="bx bxs-bank me-1"></i>Banka Matrahı</span></div>
                                                                <?php else: ?>
                                                                    <?php if (!\App\Helper\BordroGorunum::eldenGizli()): ?><div class="mt-1"><span class="badge bg-soft-warning text-warning" style="font-size: 10px;"><i class="bx bx-money me-1"></i>Elden / Harici</span></div><?php endif; ?>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td class="fw-bold">
                                                                 <?php if (($k->hesaplama_tipi ?? 'sabit') == 'sabit'): ?>
                                                                     <?php if ($toplam_tutar > 0): ?>
                                                                         <div><?= number_format($toplam_tutar, 2, ',', '.') ?> TL <span class="text-muted small">ek</span></div>
                                                                     <?php endif; ?>
                                                                     <?php if (($k->resmi_tutar ?? 0) > 0): ?>
                                                                         <div class="text-info small"><i class="bx bx-shield-check"></i> <?= number_format(($k->resmi_tutar ?? 0) * $adet, 2, ',', '.') ?> TL resmi</div>
                                                                     <?php endif; ?>
                                                                     <?php if ($toplam_tutar <= 0 && ($k->resmi_tutar ?? 0) <= 0): ?>
                                                                         0,00 TL
                                                                     <?php endif; ?>
                                                                     <?php if ($adet > 1): ?>
                                                                         <div class="small text-muted mt-1">
                                                                             <span class="badge bg-light text-dark border"><?= $adet ?> Adet</span>
                                                                         </div>
                                                                     <?php endif; ?>
                                                                 <?php else: ?>
                                                                     %<?= number_format($k->oran ?? 0, 2, ',', '.') ?>
                                                                 <?php endif; ?>
                                                             </td>
                                                             <td>
                                                                 <div class="fw-bold text-dark">
                                                                     <?= htmlspecialchars($k->kayit_yapan_ad_soyad ?? 'Sistem', ENT_QUOTES, 'UTF-8') ?>
                                                                 </div>
                                                                 <div class="text-muted small">
                                                                     <?= !empty($k->created_at) ? date('d.m.Y H:i', strtotime($k->created_at)) : '-' ?>
                                                                 </div>
                                                             </td>
                                                             <td>
                                                                 <div class="fw-bold">
                                                                     <?php if ($adet > 1): ?>
                                                                         <span class="text-muted" title="Birden fazla tarih içeriyor">-</span>
                                                                     <?php else: ?>
                                                                         <?= !empty($k->tarih) ? date('d.m.Y', strtotime($k->tarih)) : '-' ?>
                                                                     <?php endif; ?>
                                                                 </div>
                                                             </td>
                                                             <td>
                                                                 <?php if (($k->tekrar_tipi ?? 'tek_sefer') == 'surekli'): ?>
                                                                     <small>
                                                                         <?= $k->baslangic_donemi ? date('d.m.Y', strtotime($k->baslangic_donemi)) : '-' ?>
                                                                         <i class="bx bx-right-arrow-alt"></i>
                                                                         <?= $k->bitis_donemi ? date('d.m.Y', strtotime($k->bitis_donemi)) : '<span class="text-success">Süresiz</span>' ?>
                                                                     </small>
                                                                 <?php else: ?>
                                                                     <?= $k->donem_adi ?? App\Helper\Helper::getDonemAdi($k->donem_id) ?>
                                                                 <?php endif; ?>
                                                             </td>
                                                             <td>
                                                                 <?= htmlspecialchars($g_item->display_desc ?? $k->aciklama ?? '-') ?>
                                                             </td>
                                                             <td>
                                                                <?php if (($k->tekrar_tipi ?? 'tek_sefer') == 'surekli'): ?>
                                                                    <?php if (($k->aktif ?? 1) == 1): ?>
                                                                        <span class="badge bg-success"><i class="bx bx-check-circle me-1"></i>Aktif</span>
                                                                    <?php else: ?>
                                                                        <span class="badge bg-secondary"><i class="bx bx-minus-circle me-1"></i>Pasif</span>
                                                                    <?php endif; ?>
                                                                <?php else: ?>
                                                                    <span class="badge bg-light text-muted">-</span>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td class="text-center">
                                                                <?php if (($k->tekrar_tipi ?? 'tek_sefer') == 'surekli' && ($k->aktif ?? 1) == 1 && !($k->kapali_mi ?? 0)): ?>
                                                                    <button type="button"
                                                                        class="btn btn-sm btn-warning btn-personel-ek-odeme-sonlandir"
                                                                        data-id="<?= $k->id ?>" title="Sonlandır">
                                                                        <i class="bx bx-stop"></i>
                                                                    </button>
                                                                <?php endif; ?>
                                                                <?php if (!($k->kapali_mi ?? 0)): ?>
                                                                    <button type="button"
                                                                        class="btn btn-sm btn-primary btn-personel-ek-odeme-duzenle"
                                                                        data-id="<?= $k->id ?>"
                                                                        data-personel-id="<?= $id ?>"
                                                                        title="Düzenle">
                                                                        <i class="bx bx-edit"></i>
                                                                    </button>
                                                                    <button type="button"
                                                                        class="btn btn-sm btn-danger btn-personel-ek-odeme-sil"
                                                                        data-id="<?= $adet > 1 ? $ids : $k->id ?>" 
                                                                        data-multiple="<?= $adet > 1 ? 'true' : 'false' ?>"
                                                                        title="<?= $adet > 1 ? 'Tüm Grubu Sil' : 'Sil' ?>">
                                                                        <i class="bx bx-trash"></i>
                                                                    </button>
                                                                <?php endif; ?>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <!-- Liste Görünümü -->
                    <table class="table table-hover mb-0 datatable w-100 d-none" id="tblEkOdemelerListe">
                        <thead class="table-light">
                            <tr>
                                <th data-filter="select">Tür</th>
                                <th data-filter="select">Tekrar</th>
                                <th data-filter="select">Hesaplama</th>
                                <th data-filter="number">Tutar / Oran</th>
                                <th data-filter="string">Kayıt Yapan / Kayıt Tarihi</th>
                                <th data-filter="date">Tarih</th>
                                <th data-filter="select">Dönem</th>
                                <th data-filter="string">Açıklama</th>
                                <th data-filter="select">Durum</th>
                                <th class="text-center">İşlem</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ek_odemeler as $k): ?>
                                <?php $enc_id = Security::encrypt($k->id); ?>
                                <tr data-id="<?= $enc_id ?>">
                                    <td>
                                        <span class="badge bg-soft-danger text-white">
                                            <?= $k->parametre_adi ?? ucfirst($k->tur ?? 'Diğer') ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (($k->tekrar_tipi ?? 'tek_sefer') == 'surekli'): ?>
                                            <span class="badge bg-warning text-dark"><i
                                                    class="bx bx-refresh me-1"></i>Sürekli</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Tek Seferlik</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $hesaplama_labels = [
                                            'sabit' => '<i class="bx bx-money"></i> Sabit Tutar',
                                            'oran_net' => '<i class="bx bx-percent"></i> Net Üzerinden',
                                            'oran_brut' => '<i class="bx bx-percent"></i> Brüt Üzerinden'
                                        ];
                                        echo $hesaplama_labels[$k->hesaplama_tipi ?? 'sabit'] ?? 'Sabit Tutar';
                                        ?>
                                    </td>
                                    <td class="fw-bold">
                                        <?php if (($k->hesaplama_tipi ?? 'sabit') == 'sabit'): ?>
                                            <?php if (($k->tutar ?? 0) > 0): ?>
                                                <div><?= number_format($k->tutar ?? 0, 2, ',', '.') ?> TL <span class="text-muted small">ek</span></div>
                                            <?php endif; ?>
                                            <?php if (($k->resmi_tutar ?? 0) > 0): ?>
                                                <div class="text-info small"><i class="bx bx-shield-check"></i> <?= number_format($k->resmi_tutar ?? 0, 2, ',', '.') ?> TL resmi</div>
                                            <?php endif; ?>
                                            <?php if (($k->tutar ?? 0) <= 0 && ($k->resmi_tutar ?? 0) <= 0): ?>
                                                0,00 TL
                                            <?php endif; ?>
                                        <?php else: ?>
                                            %<?= number_format($k->oran ?? 0, 2, ',', '.') ?>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-dark">
                                            <?= htmlspecialchars($k->kayit_yapan_ad_soyad ?? 'Sistem', ENT_QUOTES, 'UTF-8') ?>
                                        </div>
                                        <div class="text-muted small">
                                            <?= !empty($k->created_at) ? date('d.m.Y H:i', strtotime($k->created_at)) : '-' ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="fw-bold">
                                            <?= !empty($k->tarih) ? date('d.m.Y', strtotime($k->tarih)) : '-' ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if (($k->tekrar_tipi ?? 'tek_sefer') == 'surekli'): ?>
                                            <small>
                                                <?= $k->baslangic_donemi ? date('d.m.Y', strtotime($k->baslangic_donemi)) : '-' ?>
                                                <i class="bx bx-right-arrow-alt"></i>
                                                <?= $k->bitis_donemi ? date('d.m.Y', strtotime($k->bitis_donemi)) : '<span class="text-success">Süresiz</span>' ?>
                                            </small>
                                        <?php else: ?>
                                            <?= $k->donem_adi ?? App\Helper\Helper::getDonemAdi($k->donem_id) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($k->aciklama ?? '-') ?></td>
                                    <td>
                                        <?php if (($k->tekrar_tipi ?? 'tek_sefer') == 'surekli'): ?>
                                            <?php if (($k->aktif ?? 1) == 1): ?>
                                                <span class="badge bg-success"><i class="bx bx-check-circle me-1"></i>Aktif</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary"><i class="bx bx-minus-circle me-1"></i>Pasif</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if (($k->tekrar_tipi ?? 'tek_sefer') == 'surekli' && ($k->aktif ?? 1) == 1 && !($k->kapali_mi ?? 0)): ?>
                                            <button type="button" class="btn btn-sm btn-warning btn-personel-ek-odeme-sonlandir"
                                                data-id="<?= $k->id ?>" title="Sonlandır">
                                                <i class="bx bx-stop"></i>
                                            </button>
                                        <?php endif; ?>
                                        <?php if (!($k->kapali_mi ?? 0)): ?>
                                            <button type="button" class="btn btn-sm btn-primary btn-personel-ek-odeme-duzenle"
                                                data-id="<?= $k->id ?>"
                                                data-personel-id="<?= $id ?>"
                                                title="Düzenle">
                                                <i class="bx bx-edit"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-danger btn-personel-ek-odeme-sil"
                                                data-id="<?= $k->id ?>" title="Sil">
                                                <i class="bx bx-trash"></i>
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function toggleEkOdemeView(mode) {
        if (mode === 'liste') {
            document.getElementById('tblEkOdemelerGruplu').classList.add('d-none');
            document.getElementById('tblEkOdemelerListe').classList.remove('d-none');
            localStorage.setItem('ekOdemeViewMode', 'liste');
        } else {
            document.getElementById('tblEkOdemelerListe').classList.add('d-none');
            document.getElementById('tblEkOdemelerGruplu').classList.remove('d-none');
            localStorage.setItem('ekOdemeViewMode', 'gruplu');
        }
    }

    // Sayfa yüklendiğinde tercihi uygula
    (function () {
        var savedMode = localStorage.getItem('ekOdemeViewMode') || 'gruplu';

        // Radio butonunu güncelle
        if (savedMode === 'liste') {
            if (document.getElementById('ekOdemeViewListe')) document.getElementById('ekOdemeViewListe').checked = true;
        } else {
            if (document.getElementById('ekOdemeViewGruplu')) document.getElementById('ekOdemeViewGruplu').checked = true;
        }

        // Görünümü uygula
        toggleEkOdemeView(savedMode);
    })();
</script>

<!-- Ek Ödeme Ekle Modal -->
<div class="modal fade" id="modalPersonelEkOdemeEkle" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-success bg-gradient text-white py-3">
                <div class="d-flex align-items-center">
                    <div class="avatar-sm me-3">
                        <div class="avatar-title bg-white bg-opacity-25 rounded-circle fs-4">
                            <i class="bx bx-plus-circle"></i>
                        </div>
                    </div>
                    <div>
                        <h5 class="modal-title mb-0">Yeni Ek Ödeme Ekle</h5>
                        <p class="mb-0 fs-12 opacity-75">Personel için ek kazanç veya prim girişi yapın.</p>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="formPersonelEkOdemeEkle" novalidate>
                <input type="hidden" name="personel_id" value="<?= $id ?>">
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <!-- Ek Ödeme Türü -->
                        <div class="col-12">
                            <div class="form-floating form-floating-custom">
                                <select class="form-select select2" id="ek_odeme_parametre_id" name="parametre_id" required
                                    style="width: 100%" data-dropdown-parent="#modalPersonelEkOdemeEkle">
                                    <option value="">Ek ödeme türü seçiniz...</option>
                                    <?php 
                                    $hesaplamaLabels = [
                                        'brut' => 'Brüt',
                                        'net' => 'Net',
                                        'kismi_muaf' => 'Kısmi Muaf',
                                        'gunluk_brut' => 'Günlük Brüt',
                                        'gunluk_net' => 'Günlük Net',
                                        'gunluk_kismi_muaf' => 'Günlük Kısmi Muaf',
                                        'aylik_gun_brut' => 'Aylık (Çalışılan Gün) - Brüt',
                                        'aylik_gun_net' => 'Aylık (Çalışılan Gün) - Net',
                                        'aylik_fiili_gun_net' => 'Aylık (Fiili Çalışılan Gün) - Net'
                                    ];
                                    foreach ($gelir_turleri_param as $param): ?>
                                        <?php 
                                        $label = $param->etiket;
                                        if (strpos($param->hesaplama_tipi ?? '', 'oran') !== false && ($param->oran ?? 0) > 0) {
                                            $label .= ' (%' . $param->oran . ')';
                                        }
                                        $h_label = $hesaplamaLabels[$param->hesaplama_tipi] ?? ucfirst($param->hesaplama_tipi ?? 'Sabit');
                                        ?>
                                        <option value="<?= $param->id ?>" 
                                            data-kod="<?= $param->kod ?>"
                                            data-hesaplama="<?= $param->hesaplama_tipi ?>" 
                                            data-hesaplama-etiket="<?= htmlspecialchars($h_label) ?>"
                                            data-oran="<?= $param->oran ?? 0 ?>"
                                            data-tutar="<?= $param->varsayilan_tutar ?? 0 ?>"
                                            data-sgk="<?= $param->sgk_matrahi_dahil ?? 0 ?>"
                                            data-gv="<?= $param->gelir_vergisi_dahil ?? 1 ?>"
                                            data-dv="<?= $param->damga_vergisi_dahil ?? 0 ?>">
                                            <?= htmlspecialchars($label) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <label for="ek_odeme_parametre_id">Ek Ödeme Türü</label>
                                <div class="form-floating-icon">
                                    <i class="bx bx-category"></i>
                                </div>
                            </div>
                        </div>

                        <!-- Parametre Bilgi Barı -->
                        <div class="col-12 mt-0">
                            <div id="param_info_bar" class="d-none">
                                <div class="alert alert-soft-primary border-0 p-2 mb-0 fs-12 rounded-3">
                                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                        <div>
                                            <i class="bx bx-info-circle me-1 fs-5 align-middle"></i>
                                            <span class="fw-bold">Hesaplama:</span> <span id="info_hesaplama">-</span> | 
                                            <span class="fw-bold">Değer:</span> <span id="info_deger">-</span>
                                        </div>
                                        <div class="d-flex gap-2" id="info_vergi_ayarlari">
                                            <span id="info_sgk" class="badge rounded-pill bg-light text-dark border">SGK</span>
                                            <span id="info_gv" class="badge rounded-pill bg-light text-dark border">GV</span>
                                            <span id="info_dv" class="badge rounded-pill bg-light text-dark border">DV</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Ödeme Tipi & Hesaplama Tipi (Yan Yana) -->
                        <div class="col-md-6">
                            <label class="form-label fs-11 fw-bold text-uppercase text-muted mb-1 ls-1">Ödeme Tipi</label>
                            <div class="segmented-control-container bg-light w-100 p-1 rounded-3" style="height: 48px;">
                                <input type="radio" class="segmented-control-input" name="ek_tekrar_tipi" id="ek_tekrar_tek_sefer" value="tek_sefer" checked>
                                <label class="segmented-control-label rounded-2 py-2" for="ek_tekrar_tek_sefer">
                                    <i class="bx bx-calendar-check me-1"></i> Tek Sefer
                                </label>

                                <input type="radio" class="segmented-control-input" name="ek_tekrar_tipi" id="ek_tekrar_surekli" value="surekli">
                                <label class="segmented-control-label rounded-2 py-2" for="ek_tekrar_surekli">
                                    <i class="bx bx-refresh me-1"></i> Sürekli
                                </label>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fs-11 fw-bold text-uppercase text-muted mb-1 ls-1">Hesaplama Tipi</label>
                            <div class="segmented-control-container bg-light w-100 p-1 rounded-3" style="height: 48px;">
                                <input type="radio" class="segmented-control-input" name="ek_hesaplama_tipi" id="ek_hesaplama_sabit" value="sabit" checked>
                                <label class="segmented-control-label rounded-2 py-2" for="ek_hesaplama_sabit" title="Sabit Tutar">
                                    <i class="bx bx-money"></i> Sabit Tutar
                                </label>

                                <input type="radio" class="segmented-control-input" name="ek_hesaplama_tipi" id="ek_hesaplama_oran_net" value="oran_net">
                                <label class="segmented-control-label rounded-2 py-2" for="ek_hesaplama_oran_net" title="Net Üzerinden %">
                                    Net %
                                </label>

                                <input type="radio" class="segmented-control-input" name="ek_hesaplama_tipi" id="ek_hesaplama_oran_brut" value="oran_brut">
                                <label class="segmented-control-label rounded-2 py-2" for="ek_hesaplama_oran_brut" title="Brüt Üzerinden %">
                                    Brüt %
                                </label>
                            </div>
                        </div>

                        <!-- Dinamik Dönem/Tarih Alanları -->
                        <div class="col-12" id="ek_div_tek_sefer_donem">
                            <?= Form::FormSelect2(
                                name: "ek_odeme_donem",
                                options: $acik_donemler,
                                selectedValue: array_key_first($acik_donemler) ?? '',
                                label: "Uygulanacak Dönem",
                                icon: "bx bx-calendar-event",
                                required: true
                            ) ?>
                        </div>

                        <div class="col-md-6 d-none" id="ek_div_surekli_baslangic">
                            <?= Form::FormFloatInput("text", "ek_odeme_baslangic_donemi", date('01.m.Y'), "GG.AA.YYYY", "Başlangıç Tarihi", "calendar", "form-control flatpickr", true, null, "off", false, '') ?>
                        </div>
                        <div class="col-md-6 d-none" id="ek_div_surekli_bitis">
                            <?= Form::FormFloatInput("text", "ek_odeme_bitis_donemi", "", "GG.AA.YYYY", "Bitiş Tarihi (Opsiyonel)", "calendar", "form-control flatpickr", false, null, "off", false, '') ?>
                        </div>

                        <!-- Değer & Kayıt Tarihi -->
                        <div class="col-md-6" id="ek_div_tutar">
                            <?= Form::FormFloatInput("number", "ek_odeme_tutar", "", "0.00", "Maaşa Ek Tutar (TL)", "bx bx-wallet", "form-control", false, null, "off", false, 'step="0.01" id="ek_odeme_tutar" min="0"') ?>
                            <div class="text-muted mt-1" style="font-size: 11px;">Nakden ödenecek ek tutar (0 ise boş bırakın)</div>
                        </div>
                        <div class="col-md-6" id="ek_div_resmi_tutar">
                            <?= Form::FormFloatInput("number", "ek_odeme_resmi_tutar", "", "0.00", "Resmi Alacağa Dahil Tutar (TL)", "bx bx-shield-check", "form-control", false, null, "off", false, 'step="0.01" id="ek_odeme_resmi_tutar" min="0"') ?>
                            <div class="text-muted mt-1" style="font-size: 11px;">Yemek bedelinden düşülerek resmi alacağa eklenir</div>
                        </div>
                        <div class="col-md-6 d-none" id="ek_div_oran">
                            <?= Form::FormFloatInput("number", "oran", "", "0", "Hesaplama Oranı (%)", "bx bx-percent", "form-control", false, null, "off", false, 'step="0.01" id="ek_odeme_oran" min="0" max="100"') ?>
                        </div>

                        <div class="col-md-6">
                            <?= Form::FormFloatInput("text", "ek_odeme_tarih", Date::today(), "GG.AA.YYYY", "Kayıt/İşlem Tarihi", "calendar", "form-control flatpickr", true, null, "off", false) ?>
                        </div>

                        <!-- Banka Matrahı / Kanalı -->
                        <div class="col-md-6 <?= \App\Helper\BordroGorunum::eldenGizli() ? 'd-none' : '' ?>">
                            <label class="form-label fs-11 fw-bold text-uppercase text-muted mb-1 ls-1">Banka Matrahı</label>
                            <div class="segmented-control-container bg-light w-100 p-1 rounded-3" style="height: 48px;">
                                <input type="radio" class="segmented-control-input" name="banka_matrahina_ekle" id="ek_banka_matrah_evet" value="1" checked>
                                <label class="segmented-control-label rounded-2 py-2" for="ek_banka_matrah_evet" title="Banka Matrahına Eklenir (Bankadan Ödenir)">
                                    <i class="bx bxs-bank me-1 text-success"></i> Banka
                                </label>

                                <input type="radio" class="segmented-control-input" name="banka_matrahina_ekle" id="ek_banka_matrah_hayir" value="0">
                                <label class="segmented-control-label rounded-2 py-2" for="ek_banka_matrah_hayir" title="Banka Matrahına Eklenmez (Elden Ödenir)">
                                    <i class="bx bx-money me-1 text-warning"></i> Elden
                                </label>
                            </div>
                        </div>

                        <!-- Açıklama -->
                        <div class="col-12">
                            <?= Form::FormFloatInput("text", "aciklama", "", "Kısa bir açıklama belirtin...", "Açıklama / Not", "bx bx-message-square-detail", "form-control", false, null, "off", false, 'id="ek_odeme_aciklama"') ?>
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light p-3 border-top">
                    <button type="button" class="btn btn-outline-secondary px-4 me-auto" data-bs-dismiss="modal">İptal</button>
                    <button type="button" class="btn btn-success px-5" id="btnPersonelEkOdemeKaydet">
                        <i class="bx bx-check-circle me-1 fs-5"></i><span>Kaydet</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
