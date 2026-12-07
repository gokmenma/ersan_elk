<?php

use App\Helper\Date;
use App\Helper\Form;
use App\Model\EndeksOkumaModel;

$EndeksOkuma = new EndeksOkumaModel();

// Varsayılan dönem değerleri
$defaultEnd = date('Ym');
$defaultStart = date('Ym', strtotime('-2 months'));

$baslangicDonem = $_GET['baslangic_donem'] ?? $defaultStart;
$bitisDonem = $_GET['bitis_donem'] ?? $defaultEnd;
$ilceTipi = $_GET['ilce_tipi'] ?? '';
$bolge = $_GET['bolge'] ?? '';
$defter = $_GET['defter'] ?? '';

// Bölge ve Defter listelerini central modelden çek
$firmaId = $_SESSION['firma_id'] ?? 0;
$Tanimlar = new \App\Model\TanimlamalarModel();
$bolgeListRaw = $Tanimlar->getFilteredEkipBolgeleri();
$bolgeOptions = ['' => 'Seçiniz...'];
foreach ($bolgeListRaw as $b) {
    $bolgeOptions[$b] = $b;
}

$defterListStmt = $EndeksOkuma->db->prepare("SELECT DISTINCT tur_adi FROM tanimlamalar WHERE firma_id = ? AND grup = 'defter_kodu' AND silinme_tarihi IS NULL AND tur_adi IS NOT NULL AND tur_adi != '' ORDER BY tur_adi");
$defterListStmt->execute([$firmaId]);
$defterListRaw = $defterListStmt->fetchAll(PDO::FETCH_COLUMN);
$defterOptions = ['' => 'Seçiniz...'];
foreach ($defterListRaw as $df) {
    $defterOptions[$df] = $df;
}

// Mevcut dönemleri çek
$donemListStmt = $EndeksOkuma->db->prepare("SELECT DISTINCT DATE_FORMAT(tarih, '%Y%m') as donem FROM endeks_okuma WHERE firma_id = ? AND silinme_tarihi IS NULL ORDER BY donem DESC");
$donemListStmt->execute([$firmaId]);
$donemListRaw = $donemListStmt->fetchAll(PDO::FETCH_COLUMN);
$donemOptions = [];
foreach ($donemListRaw as $d) {
    $donemOptions[$d] = substr($d, 0, 4) . '/' . substr($d, 4, 2);
}

// İlçe Tipi - endeks_okuma tablosunda yok, sabit liste
$ilceTipiOptions = ['' => 'Seçiniz...', 'Uzak İlçeler' => 'Uzak İlçeler', 'Merkez' => 'Merkez', 'Yakın İlçeler' => 'Yakın İlçeler'];
?>

<script>try { document.documentElement.classList.toggle('defterrapor-summary-hidden', localStorage.getItem('defterrapor_summary_cards_state') === 'hidden'); } catch (e) {}</script>

<?php
$maintitle = "Puantaj";
$title = "Defter Bazlı Rapor";
include 'layouts/breadcrumb.php';
?>

<div class="container-fluid">

    <!-- Flatpickr MonthSelect Plugin Assets -->
    <link rel="stylesheet" href="assets/libs/flatpickr/plugins/monthSelect/style.css">
    <script src="assets/libs/flatpickr/plugins/monthSelect/index.js"></script>

    <style>
        .page-content {
            padding-bottom: 10px !important;
        }
        .summary-cards-group {
            overflow: hidden;
            max-height: 1100px;
            opacity: 1;
            transition: max-height .3s ease, opacity .3s ease, margin .3s ease;
        }
        .defterrapor-summary-hidden .summary-cards-group {
            max-height: 0 !important;
            opacity: 0;
            margin-top: 0 !important;
            margin-bottom: 0 !important;
            pointer-events: none;
        }
        @media (prefers-reduced-motion: reduce) {
            .summary-cards-group {
                transition: none;
            }
        }
        /* MonthSelect premium aesthetic with borders */
        .flatpickr-monthSelect-months {
            padding: 5px !important;
            gap: 4px !important;
            display: flex !important;
            justify-content: center !important;
        }

        .flatpickr-monthSelect-month {
            color: #334155 !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 8px !important;
            margin: 0 !important;
            width: calc(33% - 4px) !important;
            transition: all 0.2s ease !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            height: 40px !important;
        }

        .flatpickr-monthSelect-month:hover {
            background: #f8fafc !important;
            border-color: var(--bs-primary) !important;
            color: var(--bs-primary) !important;
            transform: translateY(-1px);
            box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1) !important;
        }

        .flatpickr-monthSelect-month.selected {
            background: var(--bs-primary) !important;
            color: #fff !important;
            border-color: var(--bs-primary) !important;
            box-shadow: 0 4px 6px -1px rgba(var(--bs-primary-rgb), 0.4) !important;
        }

        .flatpickr-monthSelect-month.today {
            border-color: #94a3b8 !important;
            border-width: 1px !important;
        }

        /* Modal Sortable Headers */
        .sortable-header {
            cursor: pointer !important;
            position: relative;
            padding-right: 25px !important;
            user-select: none;
            transition: background-color 0.2s;
            white-space: nowrap;
        }
        .sortable-header:hover {
            background-color: rgba(var(--bs-primary-rgb), 0.05) !important;
        }
        .sortable-header i.sort-icon {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 14px;
            opacity: 0.3;
        }
        .sortable-header.active {
            color: var(--bs-primary) !important;
            background-color: rgba(var(--bs-primary-rgb), 0.02) !important;
        }
        .sortable-header.active i.sort-icon {
            opacity: 1;
        }
        .nav-pills .nav-link {
            transition: all 0.3s ease;
        }
        .nav-pills .nav-link.active {
            border-radius: 50px !important;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }

        /* Column Drag & Drop Styles */
        .sortable-ghost {
            opacity: 0.4;
            background-color: var(--bs-primary-bg-subtle) !important;
            border: 2px dashed var(--bs-primary) !important;
        }
        .sortable-chosen {
            background-color: rgba(var(--bs-primary-rgb), 0.1) !important;
        }
        .sortable-drag {
            cursor: grabbing !important;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2) !important;
            background-color: #fff !important;
            z-index: 9999 !important;
            opacity: 0.9 !important;
        }
        .draggable-header {
            cursor: grab !important;
            transition: background-color 0.2s;
        }
        .draggable-header:hover {
            background-color: rgba(var(--bs-primary-rgb), 0.1) !important;
        }
        .draggable-header:active {
            cursor: grabbing !important;
        }
        .drag-indicator {
            display: inline-block;
            margin-right: 6px;
            color: #94a3b8;
            font-size: 14px;
            vertical-align: middle;
            opacity: 0.6;
        }
        .draggable-header:hover .drag-indicator {
            color: var(--bs-primary);
            opacity: 1;
        }
    </style>

    <!-- ======= ÜST BAŞLIK VE ARAÇ ÇUBUĞU ======= -->
    <div class="row align-items-center mb-3">
        <div class="col-md-6 col-12 d-flex align-items-center gap-3">
            <div class="p-2 bg-primary-subtle text-primary rounded-3 border border-primary-subtle d-flex align-items-center justify-content-center shadow-sm flex-shrink-0" style="width: 44px; height: 44px;">
                <i class="bx bx-book-content fs-4 text-primary"></i>
            </div>
            <div>
                <h4 class="mb-0 fw-bold text-dark font-size-16">Defter Bazlı Rapor</h4>
                <p class="text-muted mb-0 font-size-12">Dönem bazlı abone karşılaştırma, okuma gün sayıları ve aylık defter özet analizleri</p>
            </div>
        </div>

        <div class="personel-action-toolbar col-md-6 col-12 d-flex align-items-center justify-content-md-end gap-2 mt-2 mt-md-0 flex-wrap">
            <button type="button" class="btn btn-primary top-action-btn shadow-sm text-white" id="btnRaporGetir">
                <i class="mdi mdi-file-chart font-size-16"></i> Raporu Getir
            </button>
            <button type="button" class="btn btn-outline-secondary bg-white top-action-btn shadow-sm" data-bs-toggle="collapse" data-bs-target="#collapseFilter" aria-expanded="true" aria-controls="collapseFilter">
                <i class="bx bx-filter-alt font-size-16"></i> Filtreler
            </button>
            <?php if (\App\Service\Gate::allows('defter_bazli_rapor_alt_limit')): ?>
                <button type="button" class="btn btn-outline-secondary bg-white top-icon-btn shadow-sm" data-bs-toggle="modal" data-bs-target="#defterLimitAyarlarModal" title="Rapor Ayarları" aria-label="Rapor Ayarları">
                    <i class="bx bx-cog"></i>
                </button>
            <?php endif; ?>
            <button type="button" class="btn btn-outline-secondary bg-white top-icon-btn shadow-sm" id="btnToggleSummaryCards" title="Özet Kartları Göster/Gizle" aria-label="Özet kartlarını gizle" aria-expanded="true">
                <i class="bx bx-chevron-up"></i>
            </button>
        </div>
    </div>

    <!-- ======= SEKMELER VE AKTİF FİLTRE ÖZETİ ======= -->
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <ul class="nav nav-pills bg-white p-1 rounded-pill shadow-sm border" id="defterRaporTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active py-2 px-3 rounded-pill fw-bold" id="tab-abone-donem" data-bs-toggle="tab" data-bs-target="#pane-abone-donem"
                    type="button" role="tab" style="font-size: 0.78rem;">
                    <i class="bx bx-bar-chart-alt-2 me-1"></i>Abone Dönem
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link py-2 px-3 rounded-pill fw-bold" id="tab-okuma-gun" data-bs-toggle="tab" data-bs-target="#pane-okuma-gun"
                    type="button" role="tab" style="font-size: 0.78rem;">
                    <i class="bx bx-calendar-event me-1"></i>Okuma Günleri
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link py-2 px-3 rounded-pill fw-bold" id="tab-defter-ozet" data-bs-toggle="tab" data-bs-target="#pane-defter-ozet"
                    type="button" role="tab" style="font-size: 0.78rem;">
                    <i class="bx bx-pie-chart-alt-2 me-1"></i>Defter Özeti
                </button>
            </li>
        </ul>

        <div id="filterSummary" class="d-none d-md-flex gap-2 flex-wrap align-items-center">
            <!-- ARALIK: ... JS ile dolacak -->
        </div>
    </div>

    <!-- ======= FİLTRE PANELİ ======= -->
    <div id="collapseFilter" class="collapse show mb-3">
        <div class="card shadow-sm border-0 mb-0">
            <div class="card-body py-3">
                <div class="row g-3 mb-3 align-items-center">
                    <div class="col-md-4">
                        <div id="rangeContainer">
                            <div class="row g-2">
                                <div class="col-6">
                                    <?php echo Form::FormFloatInput(
                                        type: 'text',
                                        name: 'baslangicDonem',
                                        value: $baslangicDonem,
                                        placeholder: '202601',
                                        label: 'Başlangıç',
                                        icon: 'calendar',
                                        maxlength: 6,
                                        class: 'form-control month-picker'
                                    ); ?>
                                </div>
                                <div class="col-6">
                                    <?php echo Form::FormFloatInput(
                                        type: 'text',
                                        name: 'bitisDonem',
                                        value: $bitisDonem,
                                        placeholder: '202602',
                                        label: 'Bitiş',
                                        icon: 'calendar',
                                        maxlength: 6,
                                        class: 'form-control month-picker'
                                    ); ?>
                                </div>
                            </div>
                        </div>

                        <div id="manualContainer" style="display: none;">
                            <?php echo Form::FormMultipleSelect2(
                                name: 'filterDonemler',
                                options: $donemOptions,
                                selectedValues: [],
                                label: 'Karşılaştırılacak Dönemleri Seçin',
                                icon: 'bx bx-calendar',
                                class: 'form-select select2'
                            ); ?>
                        </div>
                    </div>

                    <div class="col-md-8 d-flex align-items-center justify-content-md-end">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span class="fw-semibold text-muted small"><i class="bx bx-bolt-circle me-1"></i>Hızlı Seçim:</span>
                            <div class="btn-group" role="group">
                                <button type="button" class="btn btn-sm btn-outline-primary quick-period" data-type="manuel">Dönem Seçerek</button>
                                <button type="button" class="btn btn-sm btn-outline-primary quick-period" data-months="3">Son 3 Ay</button>
                                <button type="button" class="btn btn-sm btn-outline-primary quick-period" data-months="6">Son 6 Ay</button>
                                <button type="button" class="btn btn-sm btn-outline-primary quick-period" data-type="bu-yil">Bu Yıl</button>
                                <button type="button" class="btn btn-sm btn-outline-primary quick-period" data-type="gecen-yil">Geçen Yıl</button>
                                <button type="button" class="btn btn-sm btn-outline-primary quick-period" data-months="12">Son 12 Ay</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 align-items-center">
                    <div class="col-md-2">
                        <?php echo Form::FormSelect2(
                            name: 'filterIlceTipi',
                            options: $ilceTipiOptions,
                            selectedValue: $ilceTipi,
                            label: 'İlçe Tipi',
                            icon: 'bx bx-map-pin',
                            class: 'form-select select2'
                        ); ?>
                    </div>
                    <div class="col-md-2">
                        <?php echo Form::FormSelect2(
                            name: 'filterBolge',
                            options: $bolgeOptions,
                            selectedValue: $bolge,
                            label: 'Bölge',
                            icon: 'bx bx-map',
                            class: 'form-select select2'
                        ); ?>
                    </div>
                    <div class="col-md-2">
                        <?php echo Form::FormSelect2(
                            name: 'filterDefter',
                            options: $defterOptions,
                            selectedValue: $defter,
                            label: 'Defter',
                            icon: 'bx bx-book',
                            class: 'form-select select2'
                        ); ?>
                    </div>
                    <div class="col-md-6 d-flex align-items-center justify-content-md-end flex-wrap gap-2">
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn btn-primary view-mode-btn d-flex align-items-center" data-mode="period" title="Dönemlere Göre Grupla">
                                <i class="bx bx-calendar me-1"></i><span>Dönem</span>
                            </button>
                            <button type="button" class="btn btn-outline-secondary bg-white view-mode-btn d-flex align-items-center" data-mode="type" title="Türlere Göre Grupla">
                                <i class="bx bx-list-ul me-1"></i><span>Tür</span>
                            </button>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary bg-white shadow-sm" data-bs-toggle="modal" data-bs-target="#modalManageColumns" title="Sütun Seçimi">
                            <i class="bx bx-columns me-1"></i>Sütunlar
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-success bg-white shadow-sm" id="btnExcelIndir" data-filename="rapor.xls">
                            <i class="mdi mdi-file-excel me-1"></i>Excel
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary bg-white shadow-sm" id="btnTemizle" title="Filtreleri Temizle">
                            <i class="mdi mdi-filter-remove me-1"></i>Temizle
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary bg-white shadow-sm" id="btnTamEkran" title="Tam Ekran">
                            <i class="mdi mdi-fullscreen"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ======= TAB 1: Abone Dönem Karşılaştırma ======= -->
    <div class="tab-content" id="defterRaporTabContent">
        <div class="tab-pane fade show active" id="pane-abone-donem" role="tabpanel" aria-labelledby="tab-abone-donem">

            <!-- ======= ÖZET KPI KARTLARI ======= -->
            <div class="row g-3 mb-3 summary-cards-group" id="summaryCards" style="display: none;">
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card summary-kpi-card h-100 mb-0">
                        <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                            <div class="d-flex justify-content-between align-items-start">
                                <div class="drill-down-card" data-type="toplam_defter" style="cursor: pointer;">
                                    <span class="summary-kpi-label">TOPLAM DEFTER</span>
                                    <h3 class="summary-kpi-value my-1" id="totalDefter">0</h3>
                                </div>
                                <div class="summary-kpi-icon bg-primary-subtle text-primary border border-primary-subtle"><i class="bx bx-book-open"></i></div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center gap-1 flex-wrap">
                                <span class="summary-kpi-subtext drill-down-card" data-type="okunan_defter" style="cursor: pointer;">Okunan: <strong class="text-success" id="okunanDefter">0</strong></span>
                                <button type="button" class="btn btn-sm btn-subtle-warning rounded-pill px-2 py-0 d-flex align-items-center gap-1 summary-pill-btn drill-down-card" data-type="kalan_defter">
                                    <i class="bx bx-time-five"></i> Kalan: <span id="kalanDefter">0</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card summary-kpi-card h-100 mb-0">
                        <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                            <div class="d-flex justify-content-between align-items-start">
                                <div class="drill-down-card" data-type="toplam" style="cursor: pointer;">
                                    <span class="summary-kpi-label">TOPLAM ABONE</span>
                                    <h3 class="summary-kpi-value my-1" id="totalAbone">0</h3>
                                </div>
                                <div class="summary-kpi-icon bg-info-subtle text-info border border-info-subtle"><i class="bx bx-group"></i></div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="summary-kpi-subtext">Son dönem abone havuzu</span>
                                <button type="button" class="btn btn-sm btn-subtle-info rounded-pill px-2 py-0 d-flex align-items-center gap-1 summary-pill-btn drill-down-card" data-type="gidilen">
                                    <i class="bx bx-walk"></i> Gidilen: <span id="gidilenAbone">0</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card summary-kpi-card h-100 mb-0">
                        <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                            <div class="d-flex justify-content-between align-items-start">
                                <div class="drill-down-card" data-type="okunan" style="cursor: pointer;">
                                    <span class="summary-kpi-label">OKUNAN ABONE</span>
                                    <h3 class="summary-kpi-value my-1 text-success" id="okunanAbone">0</h3>
                                </div>
                                <div class="summary-kpi-icon bg-success-subtle text-success border border-success-subtle"><i class="bx bx-check-circle"></i></div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="summary-kpi-subtext text-success fw-semibold">Başarılı okuma sayısı</span>
                                <button type="button" class="btn btn-sm btn-subtle-success rounded-pill px-2 py-0 d-flex align-items-center gap-1 summary-pill-btn drill-down-card" data-type="okunan">
                                    <i class="bx bx-list-check"></i> Detay
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card summary-kpi-card h-100 mb-0">
                        <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                            <div class="d-flex justify-content-between align-items-start">
                                <div class="drill-down-card" data-type="kalan" style="cursor: pointer;">
                                    <span class="summary-kpi-label">KALAN ABONE</span>
                                    <h3 class="summary-kpi-value my-1 text-danger" id="kalanAbone">0</h3>
                                </div>
                                <div class="summary-kpi-icon bg-danger-subtle text-danger border border-danger-subtle"><i class="bx bx-error-circle"></i></div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="summary-kpi-subtext text-danger fw-semibold">Okunmamış bakiye</span>
                                <button type="button" class="btn btn-sm btn-subtle-danger rounded-pill px-2 py-0 d-flex align-items-center gap-1 summary-pill-btn drill-down-card" data-type="kalan">
                                    <i class="bx bx-show"></i> İncele
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Liste Kartı -->
            <div id="reportSection" style="display: none;">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white py-3 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <div class="bg-primary-subtle text-primary rounded-2 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                                <i class="bx bx-list-ul font-size-18"></i>
                            </div>
                            <div>
                                <h5 class="card-title font-size-14 fw-bold mb-0 text-dark">Abone Dönem Karşılaştırma Listesi</h5>
                                <p class="text-muted font-size-11 mb-0">Bölge, mahalle ve defter bazlı dönem okuma oranları</p>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-3 flex-wrap" id="reportActions" style="display: none;">
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" id="chkMahalleBirlestir" style="cursor:pointer;">
                                <label class="form-check-label fw-semibold font-size-12" for="chkMahalleBirlestir" style="cursor:pointer;">
                                    <i class="bx bx-merge text-primary me-1"></i>Mahalle bazlı birleştir
                                </label>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary bg-white shadow-sm btn-tab-fullscreen" data-target="reportSection" title="Tam Ekran">
                                    <i class="mdi mdi-fullscreen me-1"></i>Tam Ekran
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-success bg-white shadow-sm btn-tab-excel" data-table="comparisonTable" data-filename="abone_donem_karsilastirma.xls">
                                    <i class="mdi mdi-file-excel me-1"></i>Excel'e Aktar
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive" id="reportTableWrapper" style="overflow: auto;">
                            <!-- AJAX ile doldurulacak -->
                        </div>
                    </div>
                </div>
            </div>

            <!-- Loading Spinner -->
            <div class="row" id="loadingSection" style="display: none;">
                <div class="col-12">
                    <div class="card">
                        <div class="card-body text-center p-5">
                            <div class="spinner-border text-primary" role="status"></div>
                            <p class="mt-2 text-muted">Rapor hazırlanıyor...</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ======= SÜTUN YÖNETİM MODALI ======= -->
            <div class="modal fade" id="modalManageColumns" tabindex="-1" aria-labelledby="modalManageColumnsLabel"
                aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-sm">
                    <div class="modal-content border-0 shadow-lg" style="border-radius: 12px;">
                        <div class="modal-header bg-light border-bottom-0 pb-1" style="border-radius: 12px 12px 0 0;">
                            <h5 class="modal-title fw-bold fs-6" id="modalManageColumnsLabel">
                                <i class="bx bx-columns me-2 text-info"></i>Sütun Görünümü
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body pt-2">
                            <div class="list-group list-group-flush">
                                <label
                                    class="list-group-item d-flex justify-content-between align-items-center py-2 px-0 border-0 cursor-pointer">
                                    <span class="fw-medium text-dark"><i
                                            class="bx bx-user me-2 text-primary"></i>Abone</span>
                                    <div class="form-check form-switch m-0">
                                        <input class="form-check-input col-toggle" type="checkbox" data-col="abone"
                                            checked>
                                    </div>
                                </label>
                                <label
                                    class="list-group-item d-flex justify-content-between align-items-center py-2 px-0 border-0 cursor-pointer">
                                    <span class="fw-medium text-dark"><i
                                            class="bx bx-show me-2 text-success"></i>Okunan</span>
                                    <div class="form-check form-switch m-0">
                                        <input class="form-check-input col-toggle" type="checkbox" data-col="okunan"
                                            checked>
                                    </div>
                                </label>
                                <label
                                    class="list-group-item d-flex justify-content-between align-items-center py-2 px-0 border-0 cursor-pointer">
                                    <span class="fw-medium text-dark"><i
                                            class="bx bx-pie-chart-alt-2 me-2 text-warning"></i>Oran %</span>
                                    <div class="form-check form-switch m-0">
                                        <input class="form-check-input col-toggle" type="checkbox" data-col="oran"
                                            checked>
                                    </div>
                                </label>
                                <label
                                    class="list-group-item d-flex justify-content-between align-items-center py-2 px-0 border-0 cursor-pointer">
                                    <span class="fw-medium text-dark"><i
                                            class="bx bx-trending-up me-2 text-info"></i>Aylık Değişim %</span>
                                    <div class="form-check form-switch m-0">
                                        <input class="form-check-input col-toggle" type="checkbox" data-col="degisim">
                                    </div>
                                </label>
                            </div>
                        </div>
                        <div class="modal-footer border-top-0 pt-0">
                            <button type="button" class="btn btn-primary btn-sm w-100 py-2 fw-bold"
                                data-bs-dismiss="modal" style="border-radius: 8px;">Değişiklikleri Uygula</button>
                        </div>
                    </div>
                </div>
            </div>

        </div><!-- /tab-pane abone-donem -->

        <!-- ======= TAB 2: Okuma Gün Sayıları ======= -->
        <div class="tab-pane fade" id="pane-okuma-gun" role="tabpanel" aria-labelledby="tab-okuma-gun">

            <!-- Özet KPI Kartları -->
            <div class="row g-3 mb-3 summary-cards-group" id="okumaGunSummaryCards" style="display: none;">
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card summary-kpi-card h-100 mb-0">
                        <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <span class="summary-kpi-label">TOPLAM DEFTER</span>
                                    <h3 class="summary-kpi-value my-1" id="okumaGunTotalDefter">0</h3>
                                </div>
                                <div class="summary-kpi-icon bg-primary-subtle text-primary border border-primary-subtle"><i class="bx bx-book-open"></i></div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="summary-kpi-subtext">Takip edilen defter sayısı</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card summary-kpi-card h-100 mb-0">
                        <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <span class="summary-kpi-label">TOPLAM BÖLGE</span>
                                    <h3 class="summary-kpi-value my-1 text-success" id="okumaGunTotalBolge">0</h3>
                                </div>
                                <div class="summary-kpi-icon bg-success-subtle text-success border border-success-subtle"><i class="bx bx-map-alt"></i></div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="summary-kpi-subtext text-success fw-semibold">Aktif hizmet bölgesi</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card summary-kpi-card h-100 mb-0">
                        <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <span class="summary-kpi-label">DÖNEM SAYISI</span>
                                    <h3 class="summary-kpi-value my-1 text-warning" id="okumaGunTotalDonem">0</h3>
                                </div>
                                <div class="summary-kpi-icon bg-warning-subtle text-warning border border-warning-subtle"><i class="bx bx-calendar"></i></div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="summary-kpi-subtext">Karşılaştırılan dönem</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card summary-kpi-card h-100 mb-0">
                        <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <span class="summary-kpi-label">GÜN FARKI KONTROLÜ</span>
                                    <h3 class="summary-kpi-value my-1 text-danger" style="font-size: 1.05rem;">35+ Gün Eşiği</h3>
                                </div>
                                <div class="summary-kpi-icon bg-danger-subtle text-danger border border-danger-subtle"><i class="bx bx-time-five"></i></div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="summary-kpi-subtext">Tablo üstünden hızlı filtreleyin</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Liste Kartı -->
            <div id="okumaGunReportSection" style="display: none;">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white py-3 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <div class="bg-primary-subtle text-primary rounded-2 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                                <i class="bx bx-calendar-event font-size-18"></i>
                            </div>
                            <div>
                                <h5 class="card-title font-size-14 fw-bold mb-0 text-dark">Okuma Gün Sayıları Listesi</h5>
                                <p class="text-muted font-size-11 mb-0">Ardışık dönemler arası okuma tarihleri ve gün farkı takibi</p>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary bg-white shadow-sm btn-tab-fullscreen" data-target="okumaGunReportSection">
                                <i class="mdi mdi-fullscreen me-1"></i>Tam Ekran
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-success bg-white shadow-sm btn-tab-excel" data-table="okumaGunTable" data-filename="okuma_gun_sayilari.xls">
                                <i class="mdi mdi-file-excel me-1"></i>Excel’e Aktar
                            </button>
                        </div>
                    </div>
                    <div class="px-3 py-2 border-bottom bg-light-subtle" id="okumaGunFilterRow" style="display: none;">
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                            <div class="d-flex align-items-center gap-4 flex-wrap">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" id="chkOkumaGunMahalleBirlestir" style="cursor:pointer;">
                                    <label class="form-check-label fw-semibold font-size-12" for="chkOkumaGunMahalleBirlestir" style="cursor:pointer;">
                                        <i class="bx bx-merge text-primary me-1"></i>Mahalle bazlı birleştir
                                    </label>
                                </div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" id="chk35Plus" style="cursor:pointer;">
                                    <label class="form-check-label fw-semibold font-size-12" for="chk35Plus" style="cursor:pointer;">
                                        <i class="bx bx-error-circle text-danger me-1"></i>Sadece 35 ve üzeri gün farkı olanları göster
                                    </label>
                                </div>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" id="chk35PlusNoRead" style="cursor:pointer;">
                                    <label class="form-check-label fw-semibold font-size-12" for="chk35PlusNoRead" style="cursor:pointer;">
                                        <i class="bx bx-time text-warning me-1"></i>35 gündür okuma yapılmayanlar
                                    </label>
                                </div>
                            </div>
                            <div id="okumaGunFilterBadges" class="d-flex flex-wrap gap-2"></div>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive" id="okumaGunTableWrapper" style="overflow: auto;"></div>
                    </div>
                </div>
            </div>

            <!-- Loading Spinner -->
            <div class="row" id="okumaGunLoadingSection" style="display: none;">
                <div class="col-12">
                    <div class="card">
                        <div class="card-body text-center p-5">
                            <div class="spinner-border text-primary" role="status"></div>
                            <p class="mt-2 text-muted">Okuma Gün Sayıları raporu hazırlanıyor...</p>
                        </div>
                    </div>
                </div>
            </div>

        </div><!-- /tab-pane okuma-gun -->

        <!-- ======= TAB 3: Aylık Defter Özeti ======= -->
        <div class="tab-pane fade" id="pane-defter-ozet" role="tabpanel" aria-labelledby="tab-defter-ozet">

            <!-- Özet KPI Kartları -->
            <div class="row g-3 mb-3 summary-cards-group" id="defterOzetSummaryCards" style="display: none;">
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card summary-kpi-card h-100 mb-0">
                        <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <span class="summary-kpi-label">TOPLAM DEFTER</span>
                                    <h3 class="summary-kpi-value my-1" id="defterOzetTotalDefter">0</h3>
                                </div>
                                <div class="summary-kpi-icon bg-primary-subtle text-primary border border-primary-subtle"><i class="bx bx-book-open"></i></div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="summary-kpi-subtext">Özetlenen toplam defter</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card summary-kpi-card h-100 mb-0">
                        <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <span class="summary-kpi-label">TOPLAM BÖLGE</span>
                                    <h3 class="summary-kpi-value my-1 text-success" id="defterOzetTotalBolge">0</h3>
                                </div>
                                <div class="summary-kpi-icon bg-success-subtle text-success border border-success-subtle"><i class="bx bx-map-alt"></i></div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="summary-kpi-subtext text-success fw-semibold">Aktif hizmet bölgesi</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card summary-kpi-card h-100 mb-0">
                        <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <span class="summary-kpi-label">DÖNEM SAYISI</span>
                                    <h3 class="summary-kpi-value my-1 text-warning" id="defterOzetTotalDonem">0</h3>
                                </div>
                                <div class="summary-kpi-icon bg-warning-subtle text-warning border border-warning-subtle"><i class="bx bx-calendar"></i></div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="summary-kpi-subtext">Analiz edilen dönem</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="card summary-kpi-card h-100 mb-0">
                        <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <span class="summary-kpi-label">RAPOR GÖRÜNÜMÜ</span>
                                    <h3 class="summary-kpi-value my-1 text-info" style="font-size: 1.05rem;">Liste & Grafik</h3>
                                </div>
                                <div class="summary-kpi-icon bg-info-subtle text-info border border-info-subtle"><i class="bx bx-pie-chart-alt-2"></i></div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="summary-kpi-subtext">Tablo üstünden görünüm seçin</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Aksiyon Barı -->
            <div class="card shadow-sm border-0 mb-3" id="defterOzetActions" style="display: none;">
                <div class="card-header bg-white py-3 border-bottom-0 d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <div class="bg-primary-subtle text-primary rounded-2 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                            <i class="bx bx-pie-chart-alt-2 font-size-18"></i>
                        </div>
                        <div>
                            <h5 class="card-title font-size-14 fw-bold mb-0 text-dark">Aylık Defter Özeti</h5>
                            <p class="text-muted font-size-11 mb-0">Bölge ve dönem bazlı okunan/okunmayan defter dağılımı</p>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <div class="btn-group btn-group-sm" role="group" aria-label="Görünüm Seçimi">
                            <input type="radio" class="btn-check view-toggle" name="vOzetView" id="vOzetList" checked data-view="list" data-tab="ozet">
                            <label class="btn btn-outline-primary px-3" for="vOzetList"><i class="bx bx-list-ul me-1"></i> Liste</label>

                            <input type="radio" class="btn-check view-toggle" name="vOzetView" id="vOzetChart" data-view="chart" data-tab="ozet">
                            <label class="btn btn-outline-primary px-3" for="vOzetChart"><i class="bx bx-bar-chart-alt-2 me-1"></i> Grafik</label>
                        </div>

                        <button type="button" class="btn btn-sm btn-outline-secondary bg-white shadow-sm btn-tab-fullscreen" data-target="defterOzetReportSection">
                            <i class="mdi mdi-fullscreen me-1"></i>Tam Ekran
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-success bg-white shadow-sm btn-tab-excel" data-table="defterOzetTable" data-filename="aylik_defter_ozeti.xls">
                            <i class="mdi mdi-file-excel me-1"></i>Excel'e Aktar
                        </button>
                    </div>
                </div>
            </div>

            <!-- Grafik Bölümü -->
            <div id="defterOzetChartSection" style="display: none;">
                <div class="card border-0 shadow-sm mb-3">
                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
                            <h5 class="card-title mb-0 fw-bold"><i class="bx bx-bar-chart-alt-2 me-2 text-primary"></i>Dönem Bazlı Bölge Dağılımı</h5>
                            <div class="btn-group btn-group-sm">
                                <button type="button" class="btn btn-outline-secondary active do-chart-type" data-type="percent">Oran (%)</button>
                                <button type="button" class="btn btn-outline-secondary do-chart-type" data-type="compare">Karşılaştırmalı (Sayı)</button>
                                <button type="button" class="btn btn-outline-secondary do-chart-type" data-type="toplam">Toplam</button>
                                <button type="button" class="btn btn-outline-secondary do-chart-type" data-type="okunan">Okunan</button>
                                <button type="button" class="btn btn-outline-secondary do-chart-type" data-type="okunmayan">Okunmayan</button>
                            </div>
                        </div>
                        <div id="defterOzetChart" style="min-height: 450px; width: 100%;"></div>
                    </div>
                </div>
            </div>

            <!-- Rapor Tablosu -->
            <div id="defterOzetReportSection" style="display: none;">
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-0">
                        <div class="table-responsive" id="defterOzetTableWrapper" style="overflow: auto;"></div>
                    </div>
                </div>
            </div>

            <!-- Loading Spinner -->
            <div class="row" id="defterOzetLoadingSection" style="display: none;">
                <div class="col-12">
                    <div class="card">
                        <div class="card-body text-center p-5">
                            <div class="spinner-border text-primary" role="status"></div>
                            <p class="mt-2 text-muted">Defter özet raporu hazırlanıyor...</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ======= BİRLEŞİK DEFTER LİSTESİ MODALI ======= -->
            <div class="modal fade no-upgrade" id="modalOkunmayanDefterler" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
                    <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
                        <div class="modal-header border-bottom-0 py-3" id="unifiedModalHeader" style="background: #2a3042;">
                            <div class="d-flex align-items-center justify-content-between w-100 me-2">
                                <h5 class="modal-title fw-bold text-white mb-0" id="modalDefterListTitle">
                                    <i class="bx bx-list-ul me-2"></i>Defter Listesi
                                </h5>
                                <div class="d-none" id="modalViewToggles"></div>
                            </div>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Kapat"></button>
                        </div>
                        <div class="modal-body bg-light pt-0">
                            <!-- Modal Summary Area -->
                            <div class="row g-2 mb-3 bg-white p-3 border-bottom shadow-sm sticky-top" style="z-index: 100; margin-left: -1rem; margin-right: -1rem;">
                                <div class="col-md-auto">
                                    <div class="d-flex align-items-center bg-primary-subtle text-primary py-2 px-3 rounded-3 border border-primary-subtle h-100 modal-summary-box modal-filter-card active"
                                         data-status="all" role="button" tabindex="0" title="Tüm defterleri göster">
                                        <i class="bx bx-book-open fs-4 me-2"></i>
                                        <div>
                                            <div class="small fw-bold opacity-75" style="font-size: 0.65rem; line-height: 1;">DEFTER SAYISI</div>
                                            <div class="fw-bold fs-5" id="modalStatDefterCount">0</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-auto">
                                    <div class="d-flex align-items-center bg-success-subtle text-success py-2 px-3 rounded-3 border border-success-subtle h-100 modal-summary-box">
                                        <i class="bx bx-user-check fs-4 me-2"></i>
                                        <div>
                                            <div class="small fw-bold opacity-75" style="font-size: 0.65rem; line-height: 1;">OKUNAN ABONE</div>
                                            <div class="fw-bold fs-5" id="modalStatReadAbone">0</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-auto">
                                    <div class="d-flex align-items-center bg-danger-subtle text-danger py-2 px-3 rounded-3 border border-danger-subtle h-100 modal-summary-box">
                                        <i class="bx bx-user-x fs-4 me-2"></i>
                                        <div>
                                            <div class="small fw-bold opacity-75" style="font-size: 0.65rem; line-height: 1;">OKUNMAYAN ABONE</div>
                                            <div class="fw-bold fs-5" id="modalStatUnreadAbone">0</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-auto">
                                    <div class="d-flex align-items-center bg-success-subtle text-success py-2 px-3 rounded-3 border border-success-subtle h-100 modal-summary-box modal-filter-card"
                                         data-status="okunan" role="button" tabindex="0" title="Okunan defterleri filtrele">
                                        <i class="bx bx-check-double fs-4 me-2"></i>
                                        <div>
                                            <div class="small fw-bold opacity-75" style="font-size: 0.65rem; line-height: 1;">OKUNAN DEFTER</div>
                                            <div class="fw-bold fs-5" id="modalStatReadDefter">0</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-auto">
                                    <div class="d-flex align-items-center bg-danger-subtle text-danger py-2 px-3 rounded-3 border border-danger-subtle h-100 modal-summary-box modal-filter-card"
                                         data-status="okunmayan" role="button" tabindex="0" title="Okunmayan defterleri filtrele">
                                        <i class="bx bx-x-circle fs-4 me-2"></i>
                                        <div>
                                            <div class="small fw-bold opacity-75" style="font-size: 0.65rem; line-height: 1;">OKUNMAYAN DEFTER</div>
                                            <div class="fw-bold fs-5" id="modalStatUnreadDefter">0</div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-md-auto ms-md-auto d-flex gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-success d-flex align-items-center fw-bold" id="btnModalExcelExport" title="Listeyi Excel'e aktar">
                                        <i class="bx bxs-file-export me-1"></i> Excel
                                    </button>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text bg-white border-end-0"><i class="bx bx-search text-muted"></i></span>
                                        <input type="text" class="form-control border-start-0" id="modalListSearch" placeholder="Listede ara...">
                                    </div>
                                </div>
                            </div>

                            <div id="modalDefterListBody">
                                <!-- JS ile doldurulacak -->
                            </div>
                        </div>
                        <div class="modal-footer bg-light border-top-0 py-2">
                            <button type="button" class="btn btn-secondary btn-sm px-4 fw-bold" data-bs-dismiss="modal" style="border-radius: 8px;">Kapat</button>
                        </div>
                    </div>
                </div>
            </div>

        </div><!-- /tab-pane defter-ozet -->
    </div><!-- /tab-content -->

</div>

<style>
    /* ======= ACCORDION FILTER ======= */
    .accordion-button:not(.collapsed) #filterSummary {
        display: none !important;
    }

    .filter-summary-badge {
        display: flex;
        align-items: center;
        background: var(--bs-primary);
        color: #fff;
        border-radius: 6px;
        font-size: 11px;
        font-weight: 500;
        overflow: hidden;
        white-space: nowrap;
        flex-shrink: 0;
        border: 1px solid var(--bs-primary);
        box-shadow: 0 2px 4px rgba(var(--bs-primary-rgb), 0.15);
    }

    .filter-summary-badge .badge-label {
        padding: 6px 8px;
        background: rgba(0, 0, 0, 0.15);
        color: rgba(255, 255, 255, 0.85);
        border-right: 1px solid rgba(255, 255, 255, 0.1);
    }

    .filter-summary-badge .badge-value {
        padding: 6px 10px;
        font-weight: 600;
    }

    .btn-clear-filter {
        background: rgba(255, 255, 255, 0.2);
        border: none;
        color: #fff;
        padding: 4px 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.2s ease;
        font-size: 14px;
        height: 100%;
        border-left: 1px solid rgba(255, 255, 255, 0.1);
    }

    .do-badge-toplam.clickable:hover {
        background: #3b82f6;
        color: white;
        border-color: #1d4ed8;
        box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
    }

    .do-badge-okunan {
        display: inline-block;
        padding: 4px 10px;
        background: #ecfdf5;
        color: #059669;
        font-weight: 600;
        border-radius: 6px;
        font-size: 11px;
        min-width: 35px;
        border: 1px solid transparent;
        transition: all 0.2s;
    }

    .do-badge-okunan.clickable:hover {
        background: #10b981;
        color: white;
        border-color: #059669;
        box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.2);
    }

    .do-badge-okunmayan {
        display: inline-block;
        padding: 4px 10px;
        background: #fff1f2;
        color: #e11d48;
        font-weight: 600;
        border-radius: 6px;
        font-size: 11px;
        min-width: 35px;
        border: 1px solid #fecdd3;
        transition: all 0.2s;
    }

    .do-badge-okunmayan.zero {
        background: transparent;
        border: 1px solid #eee;
        color: #ccc;
        opacity: 0.5;
    }

    .do-badge-okunmayan:not(.zero):hover {
        background: #f43f5e;
        color: white;
        border-color: #e11d48;
        box-shadow: 0 0 0 2px rgba(225, 29, 72, 0.2);
        cursor: pointer;
    }

    /* Clickable Cursor */
    .clickable {
        cursor: pointer !important;
    }

    .btn-clear-filter:hover {
        background: rgba(255, 255, 255, 0.35);
        color: #fff;
    }

    .btn-clear-filter i {
        pointer-events: none;
    }

    /* ======= QUICK PERIOD BUTTONS ======= */
    .quick-period {
        font-size: 12px;
        padding: 4px 12px;
        font-weight: 500;
    }

    .quick-period.active-period {
        background: var(--bs-primary) !important;
        color: #fff !important;
        border-color: var(--bs-primary) !important;
    }

    /* ======= SORTABLE HEADERS ======= */
    .sortable-header {
        cursor: pointer;
        user-select: none;
        position: relative;
        padding-right: 18px !important;
    }

    .sortable-header:hover {
        filter: brightness(1.15);
    }

    .sort-icon {
        position: absolute;
        right: 3px;
        top: 50%;
        transform: translateY(-50%);
        font-size: 10px;
        opacity: 0.4;
    }

    .sort-icon.active {
        opacity: 1;
    }

    .footer {
        display: none !important;
    }

    /* ======= COMPARISON TABLE ======= */
    #reportTableWrapper,
    #okumaGunTableWrapper,
    #defterOzetTableWrapper {
        border-radius: 6px;
        overflow: auto;
        max-height: calc(100vh - 405px) !important;
        border: 1px solid var(--bs-border-color, #eee);
    }

    #comparisonTable {
        border-collapse: collapse !important;
        font-size: 12px;
        width: 100%;
        table-layout: auto;
        min-width: 1200px;
        border: 1px solid rgba(0, 0, 0, 0.18) !important;
    }

    #comparisonTable th,
    #comparisonTable td {
        vertical-align: middle !important;
        text-align: center !important;
        border: 1px solid rgba(0, 0, 0, 0.18) !important;
        padding: 4px 4px !important;
        white-space: nowrap;
    }

    #comparisonTable thead th {
        /* Theme compatible opaque background (White + 10% Primary Tint) */
        background: linear-gradient(rgba(var(--bs-primary-rgb, 85, 110, 230), 0.1), rgba(var(--bs-primary-rgb, 85, 110, 230), 0.1)), #ffffff !important;
        color: var(--bs-primary, #556ee6) !important;
        font-weight: 800;
        font-size: 11px;
        position: sticky;
        top: 0;
        z-index: 20;
        border-color: rgba(var(--bs-primary-rgb), 0.15) !important;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    [data-bs-theme="dark"] #comparisonTable thead th {
        background: #2a3042 !important;
        color: #eff2f7 !important;
        border-color: #32394e !important;
    }

    /* thead offset adjustments for Consolidated 2-row structure - pixel perfect fix */
    #comparisonTable thead tr:nth-child(1) th {
        top: -1px;
        z-index: 30;
    }

    #comparisonTable thead tr:nth-child(2) th {
        top: 25px;
        /* Tightened to remove gap */
        z-index: 29;
    }

    .column-search {
        height: 34px !important;
        font-size: 11px !important;
        padding: 4px 10px !important;
        background-color: #ffffff !important;
        border: 1px solid #e9ecef !important;
        border-radius: 6px !important;
        /* As seen in the reference */
        width: 100% !important;
        transition: all 0.2s ease;
        color: #495057;
        margin: 0 !important;
    }

    /* Premium Report Layout */
    .do-genel-row {
        background-color: #f1f5f9 !important;
        border-top: 3px solid var(--bs-primary) !important;
    }
    
    .do-bolge-row td {
        border-top: 2px solid #edf2f7 !important;
    }
    
    .do-oran-cell {
        background-color: rgba(var(--bs-primary-rgb), 0.04) !important;
        border-left: 1px dashed rgba(var(--bs-primary-rgb), 0.2) !important;
    }

    .do-sub-info-text {
        font-size: 8px;
        color: #94a3b8;
        text-transform: uppercase;
        display: block;
        margin-top: -2px;
        letter-spacing: 0.5px;
    }
    
    .do-period-end {
        border-right: 5px solid rgba(var(--bs-primary-rgb), 0.6) !important;
    }

    /* Sub-row Indentation & Shading */
    .do-sub-row td {
        background-color: rgba(var(--bs-primary-rgb), 0.005) !important;
        border-top: none !important;
        padding-top: 0 !important;
        padding-bottom: 8px !important;
        vertical-align: top !important;
    }
    
    .do-sub-row .do-badge-sub {
        font-size: 11px;
        color: #64748b;
        font-weight: 500;
    }

    /* Enhanced Data Points */
    .do-badge-toplam {
        color: #1e293b !important;
        font-weight: 800 !important;
        font-size: 14px !important;
    }
    .do-badge-okunan {
        color: #059669 !important;
        font-weight: 700 !important;
        font-size: 13.5px !important;
    }
    .do-badge-okunmayan {
        color: #dc2626 !important;
        font-weight: 700 !important;
        font-size: 13.5px !important;
    }

    /* Period Headers */
    #defterOzetTable thead .period-header {
        background: #f8fafc !important;
        font-weight: 800 !important;
        color: #334155 !important;
        font-size: 12px !important;
        letter-spacing: 1px;
    }

    #defterOzetTable .column-search {
        height: 30px !important;
        font-size: 11px !important;
        border-radius: 4px !important;
    }

    .column-search::placeholder {
        color: #94a3b8;
        opacity: 0.7;
    }

    .column-search:focus {
        border-color: var(--bs-primary) !important;
        box-shadow: 0 0 0 0.15rem rgba(var(--bs-primary-rgb), 0.15) !important;
        outline: none;
        background-color: #fff !important;
    }

    .search-row th {
        background-color: #f8f9fa !important;
        padding: 0 !important;
        /* Key fix to fill cell */
        border-top: none !important;
    }

    [data-bs-theme="dark"] .column-search {
        background-color: #2e3548 !important;
        border-color: #32394e !important;
        color: #eff2f7 !important;
    }

    [data-bs-theme="dark"] .search-row th {
        background-color: #2a3042 !important;
    }

    /* ======= COLUMN FILTER POPUP ======= */
    .sub-header {
        position: relative;
    }

    .col-filter-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 18px;
        height: 18px;
        border: none;
        background: var(--bs-primary, #556ee6);
        border-radius: 4px;
        cursor: pointer;
        font-size: 11px;
        color: #fff !important;
        margin-right: 6px;
        padding: 0;
        vertical-align: middle;
        transition: all 0.2s ease;
        line-height: 1;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
    }

    .col-filter-btn:hover {
        background: #32394e;
        transform: scale(1.1);
        box-shadow: 0 3px 6px rgba(0, 0, 0, 0.15);
    }

    .col-filter-btn.col-filter-active {
        background: #34c38f;
        /* Green for active */
        box-shadow: 0 0 0 2px rgba(52, 195, 143, 0.3);
    }

    .col-filter-popup {
        position: fixed;
        z-index: 9999;
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15), 0 4px 10px rgba(0, 0, 0, 0.08);
        padding: 12px;
        min-width: 200px;
        display: none;
    }

    .col-filter-popup.show {
        display: block;
        animation: filterPopupIn 0.15s ease-out;
    }

    @keyframes filterPopupIn {
        from {
            opacity: 0;
            transform: translateY(-4px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .col-filter-popup .filter-popup-title {
        font-size: 11px;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-bottom: 8px;
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .col-filter-popup .filter-popup-title i {
        font-size: 14px;
        color: var(--bs-primary);
    }

    .col-filter-popup select {
        width: 100%;
        padding: 6px 8px;
        border: 1px solid #e2e8f0;
        border-radius: 6px;
        font-size: 12px;
        margin-bottom: 6px;
        background: #f8fafc;
        color: #334155;
        cursor: pointer;
        transition: border-color 0.2s;
    }

    .col-filter-popup select:focus {
        border-color: var(--bs-primary);
        outline: none;
    }

    .col-filter-popup input[type="number"] {
        width: 100%;
        padding: 6px 8px;
        border: 1px solid #e2e8f0;
        border-radius: 6px;
        font-size: 12px;
        margin-bottom: 8px;
        transition: border-color 0.2s;
        color: #334155;
    }

    .col-filter-popup input[type="number"]:focus {
        border-color: var(--bs-primary);
        outline: none;
        box-shadow: 0 0 0 2px rgba(var(--bs-primary-rgb), 0.1);
    }

    .col-filter-popup .filter-popup-actions {
        display: flex;
        gap: 6px;
    }

    .col-filter-popup .btn-filter-apply {
        flex: 1;
        padding: 5px 10px;
        border: none;
        border-radius: 6px;
        font-size: 11px;
        font-weight: 600;
        cursor: pointer;
        background: var(--bs-primary, #556ee6);
        color: #fff;
        transition: all 0.2s;
    }

    .col-filter-popup .btn-filter-apply:hover {
        filter: brightness(1.1);
    }

    .col-filter-popup .btn-filter-clear {
        padding: 5px 10px;
        border: 1px solid #e2e8f0;
        border-radius: 6px;
        font-size: 11px;
        font-weight: 500;
        cursor: pointer;
        background: #f8fafc;
        color: #64748b;
        transition: all 0.2s;
    }

    .col-filter-popup .btn-filter-clear:hover {
        background: #fee2e2;
        color: #ef4444;
        border-color: #fecaca;
    }

    [data-bs-theme="dark"] .col-filter-popup {
        background: #2a3042;
        border-color: #32394e;
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.4);
    }

    [data-bs-theme="dark"] .col-filter-popup select,
    [data-bs-theme="dark"] .col-filter-popup input[type="number"] {
        background: #32394e;
        border-color: #3b4565;
        color: #eff2f7;
    }

    [data-bs-theme="dark"] .col-filter-popup .btn-filter-clear {
        background: #32394e;
        border-color: #3b4565;
        color: #a6b0cf;
    }

    /* Active filter indicator badge on sub-header */
    .filter-active-dot {
        display: inline-block;
        width: 6px;
        height: 6px;
        background: #34c38f;
        border-radius: 50%;
        margin-left: 2px;
        vertical-align: middle;
        animation: filterDotPulse 1.5s infinite;
    }

    @keyframes filterDotPulse {

        0%,
        100% {
            opacity: 1;
        }

        50% {
            opacity: 0.4;
        }
    }

    /* Fixed columns */
    #comparisonTable .fix-col-1 {
        position: sticky;
        left: 0;
        z-index: 10;
        background-color: var(--bs-card-bg, #fff);
        min-width: 100px;
        max-width: 100px;
    }

    #comparisonTable .fix-col-2 {
        position: sticky;
        left: 100px;
        z-index: 10;
        background-color: var(--bs-card-bg, #fff);
        min-width: 140px;
        max-width: 140px;
    }

    #comparisonTable .fix-col-3 {
        position: sticky;
        left: 240px;
        z-index: 10;
        background-color: var(--bs-card-bg, #fff);
        min-width: 80px;
        max-width: 80px;
    }

    #comparisonTable .fix-col-4 {
        position: sticky;
        left: 320px;
        z-index: 10;
        background-color: var(--bs-card-bg, #fff);
        min-width: 130px;
        max-width: 130px;
    }

    #comparisonTable .fix-col-5 {
        position: sticky;
        left: 450px;
        z-index: 10;
        background-color: var(--bs-card-bg, #fff);
        min-width: 80px;
        max-width: 80px;
    }

    #comparisonTable thead .fix-col-1,
    #comparisonTable thead .fix-col-2,
    #comparisonTable thead .fix-col-3,
    #comparisonTable thead .fix-col-4,
    #comparisonTable thead .fix-col-5 {
        z-index: 40 !important;
        /* Higher than regular thead th */
        background: linear-gradient(rgba(var(--bs-primary-rgb, 85, 110, 230), 0.1), rgba(var(--bs-primary-rgb, 85, 110, 230), 0.1)), #ffffff !important;
        color: var(--bs-primary, #556ee6) !important;
    }

    /* Fixed columns in Row 2 (Inputs/Subheaders) also need top offset */
    #comparisonTable thead tr:nth-child(2) .fix-col-1,
    #comparisonTable thead tr:nth-child(2) .fix-col-2,
    #comparisonTable thead tr:nth-child(2) .fix-col-3,
    #comparisonTable thead tr:nth-child(2) .fix-col-4,
    #comparisonTable thead tr:nth-child(2) .fix-col-5 {
        top: 25px !important;
    }

    [data-bs-theme="dark"] #comparisonTable thead .fix-col-1,
    [data-bs-theme="dark"] #comparisonTable thead .fix-col-2,
    [data-bs-theme="dark"] #comparisonTable thead .fix-col-3,
    [data-bs-theme="dark"] #comparisonTable thead .fix-col-4,
    [data-bs-theme="dark"] #comparisonTable thead .fix-col-5 {
        background: #2a3042 !important;
        color: #eff2f7 !important;
        border-color: #32394e !important;
    }


    /* Period group header */
    .period-header {
        text-align: center !important;
        font-weight: 700 !important;
        font-size: 12px !important;
        letter-spacing: 0.5px;
    }

    /* Sub-header columns */
    .sub-header {
        position: relative;
    }

    .sub-header-abone {
        color: rgba(255, 255, 255, 0.85) !important;
    }

    .sub-header-okunan {
        color: rgba(255, 255, 255, 0.85) !important;
    }

    .sub-header-oran {
        color: rgba(255, 255, 255, 1) !important;
    }

    /* Oran cell coloring */
    .oran-high {
        background-color: rgba(52, 195, 143, 0.15) !important;
        color: #34c38f !important;
        font-weight: 700;
    }

    .oran-medium {
        background-color: rgba(241, 180, 76, 0.15) !important;
        color: #f1b44c !important;
        font-weight: 700;
    }

    .oran-low {
        background-color: rgba(244, 106, 106, 0.15) !important;
        color: #f46a6a !important;
        font-weight: 700;
    }

    #comparisonTable td {
        padding: 4px 6px !important;
        /* "ias" padding (small) */
    }

    /* Row hover */
    #comparisonTable tbody tr:hover td {
        background-color: rgba(85, 110, 230, 0.05) !important;
    }

    #comparisonTable tbody tr:nth-child(even) td {
        background-color: rgba(0, 0, 0, 0.015);
    }

    #comparisonTable tbody tr:nth-child(even):hover td {
        background-color: rgba(85, 110, 230, 0.05) !important;
    }

    /* Period separator */
    .period-end, .ogr-period-end, .do-period-end {
        border-right: 5px solid #64748b !important;
        box-shadow: inset -1px 0 0 0 #64748b !important;
    }

    .type-end {
        border-right: 4px solid #64748b !important;
        box-shadow: inset -1px 0 0 0 #64748b !important;
    }

    .period-start, .ogr-period-start, .do-period-start {
        border-left: 5px solid #64748b !important;
    }

    .month-frame-header {
        border-left: 5px solid #334155 !important;
        border-right: 5px solid #334155 !important;
        background: rgba(51, 65, 85, 0.08) !important;
        color: #1e293b !important;
    }

    /* ======= STICKY FOOTER (TOTALS) ======= */
    #comparisonTable tfoot {
        position: sticky;
        bottom: -1px;
        z-index: 25;
    }

    #comparisonTable tfoot th,
    #comparisonTable tfoot td {
        background-color: #f8f9fa !important;
        font-weight: 800;
        border-top: 2px solid var(--bs-primary, #556ee6) !important;
        color: var(--bs-primary, #2a3042);
        z-index: 24;
    }

    /* Fixed columns in footer also need stickiness */
    #comparisonTable tfoot .fix-col-1,
    #comparisonTable tfoot .fix-col-2,
    #comparisonTable tfoot .fix-col-3,
    #comparisonTable tfoot .fix-col-4,
    #comparisonTable tfoot .fix-col-5 {
        z-index: 35 !important;
        background-color: #f0f2f5 !important;
        position: sticky;
        bottom: -1px;
    }

    [data-bs-theme="dark"] #comparisonTable tfoot th,
    [data-bs-theme="dark"] #comparisonTable tfoot td {
        background-color: #32394e !important;
        color: #eff2f7;
        border-top-color: var(--bs-primary) !important;
    }

    [data-bs-theme="dark"] #comparisonTable tfoot .fix-col-1,
    [data-bs-theme="dark"] #comparisonTable tfoot .fix-col-2,
    [data-bs-theme="dark"] #comparisonTable tfoot .fix-col-3,
    [data-bs-theme="dark"] #comparisonTable tfoot .fix-col-4,
    [data-bs-theme="dark"] #comparisonTable tfoot .fix-col-5 {
        background-color: #3b4258 !important;
    }

    /* Fullscreen Mode */
    .fullscreen-mode {
        background: var(--bs-card-bg, #f4f5f8) !important;
        padding: 20px !important;
        display: flex !important;
        flex-direction: column !important;
        height: 100vh !important;
        width: 100% !important;
    }

    [data-bs-theme="dark"] .fullscreen-mode {
        background: #191e22 !important;
    }

    .fullscreen-mode>.col-12 {
        flex: 1;
        display: flex;
        flex-direction: column;
        height: 100%;
    }

    .fullscreen-mode .card {
        flex: 1;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        margin-bottom: 0;
    }

    .fullscreen-mode .card-body {
        flex: 1;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        padding: 0 !important;
    }

    .fullscreen-mode .table-responsive,
    .fullscreen-mode #reportTableWrapper,
    .fullscreen-mode #okumaGunTableWrapper {
        max-height: none !important;1
        flex: 1;
        overflow: auto !important;
    }

    /* ======= DARK MODE ======= */
    [data-bs-theme="dark"] #comparisonTable {
        color: #eff2f7;
    }

    [data-bs-theme="dark"] #comparisonTable th,
    [data-bs-theme="dark"] #comparisonTable td {
        border-color: #32394e !important;
    }

    [data-bs-theme="dark"] .fix-col-1,
    [data-bs-theme="dark"] .fix-col-2,
    [data-bs-theme="dark"] .fix-col-3,
    [data-bs-theme="dark"] .fix-col-4,
    [data-bs-theme="dark"] .fix-col-5 {
        background-color: var(--bs-card-bg, #282f36) !important;
    }

    [data-bs-theme="dark"] #comparisonTable tbody tr:nth-child(even) td {
        background-color: rgba(255, 255, 255, 0.02);
    }

    /* ======= OKUMA GÜN SAYILARI TABLE ======= */
    #okumaGunTable {
        border-collapse: collapse !important;
        font-size: 12px;
        width: 100%;
        table-layout: auto;
        min-width: 900px;
        border: 1px solid rgba(0, 0, 0, 0.18) !important;
    }

    #okumaGunTable th,
    #okumaGunTable td {
        vertical-align: middle !important;
        text-align: center !important;
        border: 1px solid rgba(0, 0, 0, 0.18) !important;
        padding: 5px 6px !important;
        white-space: nowrap;
    }

    #okumaGunTable thead th {
        background: linear-gradient(rgba(var(--bs-primary-rgb, 85, 110, 230), 0.1), rgba(var(--bs-primary-rgb, 85, 110, 230), 0.1)), #ffffff !important;
        color: var(--bs-primary, #556ee6) !important;
        font-weight: 800;
        font-size: 11px;
        position: sticky;
        top: 0;
        z-index: 20;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    #okumaGunTable thead tr:nth-child(1) th {
        top: -1px;
        z-index: 30;
    }

    #okumaGunTable thead tr:nth-child(2) th {
        top: 25px;
        z-index: 29;
    }

    #okumaGunTable .fix-col-1 {
        position: sticky;
        left: 0;
        z-index: 10;
        min-width: 100px;
        max-width: 100px;
    }

    #okumaGunTable .fix-col-2 {
        position: sticky;
        left: 100px;
        z-index: 10;
        min-width: 140px;
        max-width: 140px;
    }

    #okumaGunTable .fix-col-3 {
        position: sticky;
        left: 240px;
        z-index: 10;
        min-width: 80px;
        max-width: 80px;
    }

    #okumaGunTable .fix-col-4 {
        position: sticky;
        left: 320px;
        z-index: 10;
        min-width: 130px;
        max-width: 130px;
    }

    #okumaGunTable .fix-col-5 {
        position: sticky;
        left: 450px;
        z-index: 10;
        min-width: 80px;
        max-width: 80px;
    }

    #okumaGunTable thead .fix-col-1,
    #okumaGunTable thead .fix-col-2,
    #okumaGunTable thead .fix-col-3,
    #okumaGunTable thead .fix-col-4,
    #okumaGunTable thead .fix-col-5 {
        z-index: 40 !important;
        background: linear-gradient(rgba(var(--bs-primary-rgb, 85, 110, 230), 0.1), rgba(var(--bs-primary-rgb, 85, 110, 230), 0.1)), #ffffff !important;
        color: var(--bs-primary, #556ee6) !important;
    }

    /* Region row coloring */
    .ogr-region-header {
        font-weight: 700 !important;
        font-size: 12px !important;
        letter-spacing: 0.5px;
    }

    /* Fark cell: 35+ gün kırmızı */
    .fark-danger {
        background-color: rgba(244, 63, 94, 0.15) !important;
        color: #e11d48 !important;
        font-weight: 700;
    }

    /* Fark cell: normal */
    .fark-normal {
        color: #059669 !important;
        font-weight: 600;
    }

    /* ======= FILTER BADGES (Tab 2) ======= */
    .filter-badge {
        display: inline-flex;
        align-items: center;
        background: #f0fdf4;
        color: #166534;
        border: 1px solid #bbf7d0;
        border-radius: 6px;
        padding: 4px 10px;
        font-size: 11px;
        font-weight: 500;
        box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        transition: all 0.2s ease;
    }

    [data-bs-theme="dark"] .filter-badge {
        background: rgba(52, 195, 143, 0.1);
        color: #34c38f;
        border-color: rgba(52, 195, 143, 0.2);
    }

    .filter-badge .badge-label {
        font-weight: 700;
        margin-right: 4px;
        opacity: 0.8;
    }

    .filter-badge .badge-value {
        font-weight: 800;
    }

    .filter-badge .badge-close {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 16px;
        height: 16px;
        margin-left: 8px;
        padding: 0;
        background: rgba(22, 101, 52, 0.1);
        border: none;
        border-radius: 4px;
        color: inherit;
        font-size: 14px;
        cursor: pointer;
        transition: all 0.2s;
    }

    .filter-badge .badge-close:hover {
        background: #ef4444;
        color: #fff;
    }

    /* Period separator */
    .ogr-period-end {
        border-right: 2px solid var(--bs-primary, #556ee6) !important;
    }

    #okumaGunTable tbody tr:hover td {
        filter: brightness(0.97);
    }

    .og-sortable-header {
        cursor: pointer;
        user-select: none;
    }

    .og-sortable-header:hover {
        background-color: rgba(var(--bs-primary-rgb, 85, 110, 230), 0.15) !important;
    }

    .og-column-search {
        font-size: 10px !important;
        padding: 2px 4px !important;
        height: 22px !important;
        border-radius: 4px !important;
    }

    [data-bs-theme="dark"] #okumaGunTable thead th {
        background: #2a3042 !important;
        color: #eff2f7 !important;
        border-color: #32394e !important;
    }

    [data-bs-theme="dark"] #okumaGunTable th,
    [data-bs-theme="dark"] #okumaGunTable td {
        border-color: #32394e !important;
    }

    [data-bs-theme="dark"] #okumaGunTable .fix-col-ilce,
    [data-bs-theme="dark"] #okumaGunTable .fix-col-mahalle,
    [data-bs-theme="dark"] #okumaGunTable .fix-col-defter,
    [data-bs-theme="dark"] #okumaGunTable .fix-col-abone {
        background-color: var(--bs-card-bg, #282f36) !important;
    }

    [data-bs-theme="dark"] #okumaGunTable thead .fix-col-ilce,
    [data-bs-theme="dark"] #okumaGunTable thead .fix-col-mahalle,
    [data-bs-theme="dark"] #okumaGunTable thead .fix-col-defter,
    [data-bs-theme="dark"] #okumaGunTable thead .fix-col-abone {
        background: #2a3042 !important;
        color: #eff2f7 !important;
    }

    /* ======= DEFTER ÖZET TABLOSU ======= */
    #defterOzetTable {
        border-collapse: collapse !important;
        font-size: 12px;
        width: 100%;
        table-layout: auto;
        border: 1px solid rgba(0, 0, 0, 0.18) !important;
    }

    #defterOzetTable th,
    #defterOzetTable td {
        vertical-align: middle !important;
        text-align: center !important;
        border: 1px solid rgba(0, 0, 0, 0.18) !important;
        padding: 6px 8px !important;
        white-space: nowrap;
    }

    #defterOzetTable thead th {
        background: linear-gradient(rgba(var(--bs-primary-rgb, 85, 110, 230), 0.1), rgba(var(--bs-primary-rgb, 85, 110, 230), 0.1)), #ffffff !important;
        color: var(--bs-primary, #556ee6) !important;
        font-weight: 800;
        font-size: 11px;
        position: sticky;
        top: 0;
        z-index: 20;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    #defterOzetTable thead tr:nth-child(1) th {
        top: -1px;
        z-index: 30;
    }

    #defterOzetTable thead tr:nth-child(2) th {
        top: 27px;
        z-index: 29;
    }

    #defterOzetTable .fix-col-bolge {
        position: sticky;
        left: 0;
        z-index: 10;
        min-width: 160px;
        max-width: 200px;
        text-align: left !important;
        background-color: var(--bs-card-bg, #fff);
    }

    #defterOzetTable thead .fix-col-bolge {
        z-index: 40 !important;
        background: linear-gradient(rgba(var(--bs-primary-rgb, 85, 110, 230), 0.1), rgba(var(--bs-primary-rgb, 85, 110, 230), 0.1)), #ffffff !important;
        color: var(--bs-primary, #556ee6) !important;
    }

    #defterOzetTable tfoot {
        position: sticky;
        bottom: -1px;
        z-index: 25;
    }

    #defterOzetTable tfoot th {
        background-color: #f0f2f5 !important;
        font-weight: 800;
        border-top: 2px solid var(--bs-primary) !important;
        color: var(--bs-dark);
    }

    #defterOzetTable tfoot .fix-col-bolge {
        z-index: 35 !important;
        background-color: #f0f2f5 !important;
    }

    #defterOzetTable tbody tr:hover td {
        background-color: rgba(85, 110, 230, 0.04) !important;
    }

    .do-period-end {
        border-right: 3px solid #94a3b8 !important;
        box-shadow: inset -1px 0 0 0 #94a3b8 !important;
    }

    /* Alternating Month Column Background tint */
    .do-month-alt {
        background-image: linear-gradient(rgba(0, 0, 0, 0.03), rgba(0, 0, 0, 0.03)) !important;
    }

    .do-badge-toplam {
        background: rgba(var(--bs-primary-rgb), 0.1);
        color: var(--bs-primary);
        font-weight: 700;
        border-radius: 6px;
        padding: 4px 10px;
        font-size: 12px;
        display: inline-block;
        min-width: 40px;
    }

    .do-badge-okunan {
        background: rgba(52, 195, 143, 0.12);
        color: #059669;
        font-weight: 700;
        border-radius: 6px;
        padding: 4px 10px;
        font-size: 12px;
        display: inline-block;
        min-width: 40px;
    }

    .do-badge-okunmayan {
        background: rgba(244, 63, 94, 0.12);
        color: #e11d48;
        font-weight: 700;
        border-radius: 6px;
        padding: 4px 10px;
        font-size: 12px;
        display: inline-block;
        min-width: 40px;
        cursor: pointer;
        transition: all 0.2s ease;
        border: 1px solid transparent;
    }

    .do-badge-okunmayan:hover {
        background: rgba(244, 63, 94, 0.25);
        border-color: #f43f5e;
        transform: scale(1.05);
        box-shadow: 0 3px 8px rgba(244, 63, 94, 0.2);
    }

    .do-badge-okunmayan.zero {
        cursor: default;
        opacity: 0.5;
    }

    .do-badge-okunmayan.zero:hover {
        background: rgba(244, 63, 94, 0.12);
        border-color: transparent;
        transform: none;
        box-shadow: none;
    }

    .do-badge-oran {
        font-weight: 700;
        border-radius: 6px;
        padding: 4px 10px;
        font-size: 11px;
        display: inline-block;
        min-width: 50px;
    }

    .do-oran-high {
        background: rgba(52, 195, 143, 0.15);
        color: #059669;
    }

    .do-oran-medium {
        background: rgba(241, 180, 76, 0.15);
        color: #d97706;
    }

    .do-oran-low {
        background: rgba(244, 63, 94, 0.15);
        color: #e11d48;
    }

    .do-bolge-row {
        background: rgba(var(--bs-primary-rgb), 0.03);
    }

    .do-genel-row td {
        background: linear-gradient(135deg, rgba(var(--bs-primary-rgb), 0.06), rgba(var(--bs-primary-rgb), 0.02)) !important;
        font-weight: 700 !important;
        font-size: 13px !important;
        border-top: 2px solid rgba(var(--bs-primary-rgb), 0.2) !important;
    }

    [data-bs-theme="dark"] #defterOzetTable thead th {
        background: #2a3042 !important;
        color: #eff2f7 !important;
        border-color: #32394e !important;
    }

    [data-bs-theme="dark"] #defterOzetTable th,
    [data-bs-theme="dark"] #defterOzetTable td {
        border-color: #32394e !important;
    }

    [data-bs-theme="dark"] #defterOzetTable .fix-col-bolge {
        background-color: var(--bs-card-bg, #282f36) !important;
    }

    [data-bs-theme="dark"] #defterOzetTable tfoot th {
        background-color: #32394e !important;
        color: #eff2f7;
    }

    /* Modal defter listesi tablosu */
    #okunmayanDefterTable {
        font-size: 12px;
    }

    #okunmayanDefterTable th {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        background: #f8fafc;
        color: #64748b;
    }

    #okunmayanDefterTable td {
        padding: 8px 12px;
    }

    .modal-summary-box {
        transition: transform 0.2s ease, box-shadow 0.2s ease, filter 0.2s ease;
    }

    .modal-filter-card {
        cursor: pointer;
        user-select: none;
    }

    .modal-filter-card:hover {
        transform: translateY(-1px);
        box-shadow: 0 10px 20px rgba(15, 23, 42, 0.08);
        filter: saturate(1.02);
    }

    .modal-filter-card:focus-visible {
        outline: 2px solid rgba(var(--bs-primary-rgb, 85, 110, 230), 0.35);
        outline-offset: 2px;
    }

    .modal-filter-card.active {
        transform: translateY(-1px);
        box-shadow: 0 0 0 2px rgba(var(--bs-primary-rgb, 85, 110, 230), 0.2), 0 12px 24px rgba(15, 23, 42, 0.1);
    }

    .modal-filter-card[data-status="okunan"].active {
        box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.25), 0 12px 24px rgba(16, 185, 129, 0.12);
    }

    .modal-filter-card[data-status="okunmayan"].active {
        box-shadow: 0 0 0 2px rgba(244, 63, 94, 0.25), 0 12px 24px rgba(244, 63, 94, 0.12);
    }

    [data-bs-theme="dark"] .modal-filter-card:hover,
    [data-bs-theme="dark"] .modal-filter-card.active {
        box-shadow: 0 0 0 2px rgba(148, 163, 184, 0.25), 0 12px 24px rgba(2, 6, 23, 0.35);
    }
</style>

<script>
    $(document).ready(function () {
        // Özet Kartları Aç/Kapa (Sıçramasız + LocalStorage)
        function syncSummaryToggleUi() {
            const isHidden = document.documentElement.classList.contains('defterrapor-summary-hidden');
            const $btn = $('#btnToggleSummaryCards');
            $btn.attr('aria-expanded', isHidden ? 'false' : 'true');
            $btn.attr('aria-label', isHidden ? 'Özet kartlarını göster' : 'Özet kartlarını gizle');
            $btn.attr('title', isHidden ? 'Özet Kartları Göster' : 'Özet Kartları Gizle');
            $btn.find('i').toggleClass('bx-chevron-up', !isHidden).toggleClass('bx-chevron-down', isHidden);
        }
        syncSummaryToggleUi();
        $(document).on('click', '#btnToggleSummaryCards', function () {
            const isHidden = document.documentElement.classList.toggle('defterrapor-summary-hidden');
            try {
                localStorage.setItem('defterrapor_summary_cards_state', isHidden ? 'hidden' : 'visible');
            } catch (e) {}
            syncSummaryToggleUi();
        });

        // View Mode Switcher
        $(document).on('click', '.view-mode-btn', function() {
            const mode = $(this).data('mode');
            $('.view-mode-btn').removeClass('active btn-primary').addClass('btn-outline-secondary bg-white');
            $(this).addClass('active btn-primary').removeClass('btn-outline-secondary bg-white');
            _viewMode = mode;
            
            if ($('#tab-abone-donem').hasClass('active')) renderTable(_tableData, _tableDonemler, true);
            else if ($('#tab-okuma-gun').hasClass('active')) renderOkumaGunTable(_okumaGunData, _okumaGunDonemler, true);
            else if ($('#tab-defter-ozet').hasClass('active')) renderDefterOzetTable(_defterOzetData, true);
        });
        // Helper: Init Column Sortable
        window.initColumnSortable = function(tableId, onEndCallback) {
            const headerRow = document.querySelector('#' + tableId + ' thead tr.main-headers-row');
            if (!headerRow || typeof Sortable === 'undefined') return;

            // Clear previous instances if any (though unlikely on new DOM)
            if (Sortable.get(headerRow)) Sortable.get(headerRow).destroy();

            new Sortable(headerRow, {
                animation: 150,
                handle: '.draggable-header',
                draggable: '.draggable-header',
                ghostClass: 'sortable-ghost',
                chosenClass: 'sortable-chosen',
                dragClass: 'sortable-drag',
                forceFallback: true, // Native drag bazen çakışabiliyor, fallback daha güvenli
                onStart: function() {
                    console.log('Column drag started on:', tableId);
                },
                onEnd: function () {
                    const newOrder = [];
                    const headers = headerRow.querySelectorAll('.period-header');
                    headers.forEach(h => {
                        const d = h.getAttribute('data-donem');
                        if (d) newOrder.push(d);
                        
                        // Handle Type Order if in Type mode
                        const t = h.getAttribute('data-type');
                        if (t) {
                            if (!window._tempTypeOrder) window._tempTypeOrder = [];
                            window._tempTypeOrder.push(t);
                        }
                    });
                    
                    if (newOrder.length > 0) _columnOrder = newOrder;
                    if (window._tempTypeOrder && window._tempTypeOrder.length > 0) {
                        _typeOrder = window._tempTypeOrder;
                        delete window._tempTypeOrder;
                    }

                    console.log('New column order:', _columnOrder);
                    console.log('New type order:', _typeOrder);
                    if (onEndCallback) onEndCallback();
                }
            });
            console.log('Sortable initialized for:', tableId);
        };
        // Initialize Select2
        $('.select2').select2({
            width: '100%',
            allowClear: true
        });

        // Initialize Flatpickr MonthSelect
        $(".month-picker").flatpickr({
            locale: "tr",
            disableMobile: true,
            plugins: [
                new monthSelectPlugin({
                    shorthand: false, // Long names to avoid 'Ara' confusion
                    dateFormat: "Ym",
                    altFormat: "Ym",
                    theme: "light" // Matches the forced white background
                })
            ],
            onChange: function (selectedDates, dateStr, instance) {
                updateFilterSummary();
            }
        });

        // Feather icons reinit
        if (typeof feather !== 'undefined') feather.replace();

        // ======= FİLTER SUMMARY (Accordion kapalıyken görünür) =======
        function updateFilterSummary() {
            let summary = '';
            const baslangic = $('#baslangicDonem').val();
            const bitis = $('#bitisDonem').val();
            const donemler = $('#filterDonemler').val();
            const ilceTipiText = $('#filterIlceTipi option:selected').text();
            const bolgeText = $('#filterBolge option:selected').text();
            const defterText = $('#filterDefter option:selected').text();

            if (baslangic || bitis) {
                summary += `<div class="filter-summary-badge"><span class="badge-label">Aralık:</span><span class="badge-value">${baslangic || '?'} - ${bitis || '?'}</span></div>`;
            }
            if (donemler && donemler.length > 0) {
                summary += `<div class="filter-summary-badge"><span class="badge-label">Özel:</span><span class="badge-value">${donemler.join(', ')}</span></div>`;
            }
            if ($('#filterIlceTipi').val()) {
                summary += `<div class="filter-summary-badge"><span class="badge-label">İlçe:</span><span class="badge-value">${ilceTipiText}</span><button type="button" class="btn-clear-filter" data-filter="filterIlceTipi"><i class="bx bx-x"></i></button></div>`;
            }
            if ($('#filterBolge').val()) {
                summary += `<div class="filter-summary-badge"><span class="badge-label">Bölge:</span><span class="badge-value">${bolgeText}</span><button type="button" class="btn-clear-filter" data-filter="filterBolge"><i class="bx bx-x"></i></button></div>`;
            }
            if ($('#filterDefter').val()) {
                summary += `<div class="filter-summary-badge"><span class="badge-label">Defter:</span><span class="badge-value">${defterText}</span><button type="button" class="btn-clear-filter" data-filter="filterDefter"><i class="bx bx-x"></i></button></div>`;
            }

            $('#filterSummary').html(summary);
        }

        // Initial summary
        updateFilterSummary();

        $('#filterIlceTipi, #filterBolge, #filterDefter, #filterDonemler').on('change', function () {
            updateFilterSummary();
        });

        $('#baslangicDonem, #bitisDonem').on('input', function () {
            updateFilterSummary();
        });

        // Clear filter badge click
        $(document).on('click', '.btn-clear-filter', function (e) {
            e.stopPropagation();
            const filterType = $(this).data('filter');
            $('#' + filterType).val('').trigger('change');
            updateFilterSummary();
        });

        $('.quick-period').on('click', function () {
            const months = $(this).data('months');
            const type = $(this).data('type');
            const now = new Date();

            if (type === 'manuel') {
                // Manuel seçimi göster, aralığı gizle
                $('#rangeContainer').hide();
                $('#manualContainer').fadeIn(300);
                $('#baslangicDonem, #bitisDonem').val('');
            } else {
                // Aralığı göster, manueli gizle
                $('#manualContainer').hide();
                $('#rangeContainer').fadeIn(300);
                $('#filterDonemler').val([]).trigger('change');

                if (type === 'bu-yil') {
                    $('#baslangicDonem').val(now.getFullYear() + '01');
                    $('#bitisDonem').val(formatDonem(now));
                } else if (type === 'gecen-yil') {
                    const lastYear = now.getFullYear() - 1;
                    $('#baslangicDonem').val(lastYear + '01');
                    $('#bitisDonem').val(lastYear + '12');
                } else if (months) {
                    const start = new Date(now);
                    start.setMonth(start.getMonth() - (months - 1));
                    $('#baslangicDonem').val(formatDonem(start));
                    $('#bitisDonem').val(formatDonem(now));
                }
            }

            // Highlight active button
            $('.quick-period').removeClass('active-period');
            $(this).addClass('active-period');
            updateFilterSummary();
        });

        // ======= DRILL DOWN CLICK =======
        $(document).on('click', '.drill-down-card', function() {
            const type = $(this).data('type');
            openDrillDown(type);
        });

        // Modal type toggle
        $(document).on('click', '.modal-type-toggle', function() {
            $('.modal-type-toggle').removeClass('active btn-light').addClass('btn-outline-light');
            $(this).addClass('active btn-light').removeClass('btn-outline-light');
            
            const searchText = $('#modalListSearch').val();
            renderUnifiedModalContent(searchText);
        });

        // Modal search
        $(document).on('input', '#modalListSearch', function() {
            const searchText = $(this).val();
            if (_modalContext === 'defter-ozet') {
                renderDefterModalTable();
                return;
            }
            renderUnifiedModalContent(searchText);
        });

        $(document).on('click', '.modal-filter-card', function () {
            if (!_modalContext) return;

            const selectedStatus = $(this).data('status') || 'all';
            _modalStatusFilter = (_modalStatusFilter === selectedStatus && selectedStatus !== 'all') ? 'all' : selectedStatus;
            setModalFilterCardState();

            if (_modalContext === 'defter-ozet') {
                renderDefterModalTable();
            } else {
                renderUnifiedModalContent($('#modalListSearch').val());
            }
        });

        $(document).on('keydown', '.modal-filter-card', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                $(this).trigger('click');
            }
        });

        function openDrillDown(type) {
            if (!_tableData || _tableData.length === 0) return;
            
            resetModalFilters('drilldown');
            
            // Update title
            const sonDonem = _tableDonemler[_tableDonemler.length - 1];
            const sonDonemFormatted = String(sonDonem).substring(0, 4) + '/' + String(sonDonem).substring(4);
            $('#modalDefterListTitle').html('<i class="bx bx-list-ul me-2"></i>Defter Listesi (' + sonDonemFormatted + ')');
            $('#modalOkunmayanDefterler .modal-header').css('background', '#2a3042');

            // Render content
            renderUnifiedModalContent();
            
            // Show modal
            var modalEl = document.getElementById('modalOkunmayanDefterler');
            var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            modal.show();
        }

        function renderUnifiedModalContent(filterText = '') {
            const sonDonem = _tableDonemler[_tableDonemler.length - 1];
            if (!sonDonem) return;

            const normalizedFilter = normalizeModalSearchText(filterText);

            let baseList = _tableData;
            
            // Search filter
            if (normalizedFilter) {
                baseList = baseList.filter(function (d) {
                    return normalizeModalSearchText(d.bolge).includes(normalizedFilter) ||
                        normalizeModalSearchText(d.defter).includes(normalizedFilter) ||
                        normalizeModalSearchText(d.mahalle).includes(normalizedFilter);
                });
            }

            // 3. Totals
            let totalAbone = 0;
            let readAbone = 0;
            let unreadAbone = 0;
            let readBooks = 0;
            let unreadBooks = 0;

            baseList.forEach(item => {
                const dData = item.donemler[sonDonem] || { okunan: 0 };
                const itemTotal = parseInt(item.abone_sayisi) || 0;
                const itemRead = parseInt(dData.okunan) || 0;

                totalAbone += itemTotal;
                readAbone += itemRead;
                if (itemRead > 0) readBooks++;
                else unreadBooks++;
            });
            unreadAbone = Math.max(0, totalAbone - readAbone);

            updateModalSummaryCards({
                totalBooks: baseList.length,
                totalRead: readAbone,
                totalUnread: unreadAbone,
                readBooks: readBooks,
                unreadBooks: unreadBooks
            });

            let list = baseList;
            if (_modalStatusFilter === 'okunan' || _modalStatusFilter === 'okunmayan') {
                list = baseList.filter(function (item) {
                    const dData = item.donemler[sonDonem] || { okunan: 0 };
                    const itemRead = parseInt(dData.okunan) || 0;
                    return (itemRead > 0 ? 'okunan' : 'okunmayan') === _modalStatusFilter;
                });
            }

            // 4. Render Table
            let html = '';
            if (list.length === 0) {
                html = '<div class="text-center p-5 text-muted bg-white border rounded-3 mt-3"><i class="bx bx-search-alt fs-1 d-block mb-3 opacity-25"></i>Aradığınız kriterlere uygun defter bulunamadı.</div>';
            } else {
                html += '<div class="table-responsive bg-white border rounded-3 mt-1 shadow-sm"><table class="table table-sm table-hover mb-0 align-middle" id="modalUnifiedTable">';
                html += '<thead class="bg-light sticky-top"><tr><th class="ps-3" style="width: 50px;">#</th><th>Bölge / İlçe Tipi</th><th>Defter</th><th>Mahalle</th><th class="text-end">Toplam Abone</th><th class="text-end text-success">Okunan</th><th class="text-end text-danger">Kalan</th><th class="text-end">Oran %</th><th class="text-end pe-3">Durum</th></tr></thead><tbody>';
                
                list.forEach((item, index) => {
                    const dData = item.donemler[sonDonem] || { okunan: 0 };
                    const itemTotal = (item.abone_sayisi || 0);
                    const itemRead = (dData.okunan || 0);
                    const itemKalan = Math.max(0, itemTotal - itemRead);
                    const itemOran = itemTotal > 0 ? ((itemRead / itemTotal) * 100).toFixed(1) : '0.0';
                    
                    const isOkunan = itemRead > 0;
                    const statusBadge = isOkunan ? 
                        '<span class="badge bg-success-subtle text-success px-2 py-1"><i class="bx bx-check me-1"></i>Okundu</span>' : 
                        '<span class="badge bg-danger-subtle text-danger px-2 py-1"><i class="bx bx-x me-1"></i>Bekliyor</span>';

                    html += `<tr>
                        <td class="text-muted small ps-3">${index + 1}</td>
                        <td>
                            <div class="fw-bold text-dark">${item.bolge}</div>
                            <div class="text-muted" style="font-size: 0.75rem;">${item.ilce_tipi}</div>
                        </td>
                        <td><span class="badge bg-primary-subtle text-primary fw-bold" style="font-size: 0.85rem;">${item.defter}</span></td>
                        <td class="small">${item.mahalle}</td>
                        <td class="text-end fw-semibold">${itemTotal.toLocaleString('tr-TR')}</td>
                        <td class="text-end text-success fw-bold">${itemRead.toLocaleString('tr-TR')}</td>
                        <td class="text-end text-danger fw-bold">${itemKalan.toLocaleString('tr-TR')}</td>
                        <td class="text-end">
                            <div class="fw-bold">${itemOran}%</div>
                            <div class="progress" style="height: 3px; width: 40px; margin-left: auto;">
                                <div class="progress-bar ${itemOran > 50 ? 'bg-success' : 'bg-warning'}" role="progressbar" style="width: ${itemOran}%"></div>
                            </div>
                        </td>
                        <td class="text-end pe-3">${statusBadge}</td>
                    </tr>`;
                });
                html += '</tbody></table></div>';
            }
            $('#modalDefterListBody').html(html);
        }


        function formatDonem(d) {
            return d.getFullYear() + String(d.getMonth() + 1).padStart(2, '0');
        }

        // ======= RAPORU GETİR =======
        $('#btnRaporGetir').on('click', function () {
            loadReport();
        });

        // ======= MAHALLE BAZLI BİRLEŞTİRME TOGGLE =======
        $(document).on('change', '#chkMahalleBirlestir', function () {
            if (_tableData && _tableData.length > 0) {
                renderTable(_tableData, _tableDonemler, true);
            }
        });

        $('#btnTemizle').on('click', function () {
            $('#filterIlceTipi').val('').trigger('change');
            $('#filterBolge').val('').trigger('change');
            $('#filterDefter').val('').trigger('change');
            $('#filterDonemler').val([]).trigger('change');

            const now = new Date();
            const start = new Date(now);
            start.setMonth(start.getMonth() - 2);
            $('#baslangicDonem').val(formatDonem(start));
            $('#bitisDonem').val(formatDonem(now));

            $('.quick-period').removeClass('active-period');

            // Arama filtrelerini de sıfırla
            _searchFilters = { ilce_tipi: '', bolge: '', defter: '' };
            _numericFilters = {};
            if (_tableData && _tableData.length > 0) {
                renderTable(_tableData, _tableDonemler, true);
            }

            updateFilterSummary();
        });

        // ======= RAPOR YÜKLEME =======
        function loadReport() {
            const baslangicDonem = $('#baslangicDonem').val().trim();
            const bitisDonem = $('#bitisDonem').val().trim();
            const donemler = $('#filterDonemler').val();
            const ilceTipi = $('#filterIlceTipi').val();
            const bolge = $('#filterBolge').val();
            const defterVal = $('#filterDefter').val();

            if ((!baslangicDonem || !bitisDonem) && (!donemler || donemler.length === 0)) {
                Swal.fire('Uyarı', 'Lütfen en az bir dönem veya aralık seçiniz.', 'warning');
                return;
            }

            // Accordion'u kapat
            var collapseElement = document.getElementById('collapseFilter');
            var collapse = bootstrap.Collapse.getInstance(collapseElement);
            if (collapse) collapse.hide();
            else if (collapseElement.classList.contains('show')) new bootstrap.Collapse(collapseElement, { toggle: false }).hide();

            $('#loadingSection').show();
            $('#reportSection').hide();
            $('#summaryCards').hide();

            $.ajax({
                url: 'views/puantaj/api.php',
                type: 'GET',
                data: {
                    action: 'defter-bazli-rapor',
                    baslangic_donem: baslangicDonem,
                    bitis_donem: bitisDonem,
                    donemler: donemler,
                    ilce_tipi: ilceTipi,
                    bolge: bolge,
                    defter: defterVal
                },
                dataType: 'json',
                success: function (response) {
                    $('#loadingSection').hide();

                    if (response.status === 'success') {
                        renderSummaryCards(response.summary);
                        renderTable(response.data, response.donemler);
                        $('#summaryCards').fadeIn(300);
                        $('#reportSection').fadeIn(300);
                        updateFilterSummary();
                    } else {
                        Swal.fire('Hata', response.message || 'Rapor oluşturulurken bir hata oluştu.', 'error');
                    }
                },
                error: function () {
                    $('#loadingSection').hide();
                    Swal.fire('Hata', 'Sunucuyla iletişim kurulamadı.', 'error');
                }
            });
        }

        // ======= ÖZET KARTLARI =======
        function renderSummaryCards(summary) {
            $('#totalDefter').text(summary.toplam_defter.toLocaleString('tr-TR'));
            $('#okunanDefter').text(summary.okunan_defter.toLocaleString('tr-TR'));
            $('#kalanDefter').text(summary.kalan_defter.toLocaleString('tr-TR'));
            $('#totalAbone').text(summary.toplam_abone.toLocaleString('tr-TR'));
            $('#gidilenAbone').text(summary.gidilen_abone.toLocaleString('tr-TR'));
            $('#okunanAbone').text(summary.okunan_abone.toLocaleString('tr-TR'));
            $('#kalanAbone').text(summary.kalan_abone.toLocaleString('tr-TR'));
        }

        // ======= SORT STATE =======
        let _tableData = [];
        let _tableDonemler = [];
        let _sortColumn = null; // 'ilce_tipi', 'bolge', 'defter', or '{donem}_{field}'
        let _sortDirection = 'asc';
        let _visibleColumns = {
            abone: true,
            okunan: true,
            oran: true,
            degisim: false
        };
        try {
            const savedCols = localStorage.getItem('defter_bazli_rapor_visible_columns');
            if (savedCols) {
                const parsed = JSON.parse(savedCols);
                if (parsed && typeof parsed === 'object') {
                    _visibleColumns = { ..._visibleColumns, ...parsed };
                }
            }
        } catch (e) {
            console.error('Failed to load columns from localStorage', e);
        }

        // Set initial checkbox states based on loaded _visibleColumns
        $('.col-toggle').each(function() {
            const col = $(this).data('col');
            if (col in _visibleColumns) {
                $(this).prop('checked', _visibleColumns[col]);
            }
        });
        let _columnOrder = null; // Will store the array of period strings
        let _viewMode = 'period'; // 'period' (Dönem Bazlı) or 'type' (Tür Bazlı)
        let _typeOrder = ['abone', 'okunan', 'degisim', 'oran'];

        // ======= NUMERIC FILTER STATE =======
        // Key: '{donem}_{field}', Value: { operator: '>' | '<' | '>=' | '<=' | '=', value: number }
        let _numericFilters = {};

        // ======= TABLO OLUŞTURMA =======
        let _searchFilters = { ilce_tipi: '', bolge: '', defter: '', mahalle: '', abone_sayisi: '' };
        let _searchTimeout;

        function renderTable(data, donemler, keep) {
            _tableData = data;
            _tableDonemler = donemler;

            if (keep !== true) {
                _sortColumn = null;
                _sortDirection = 'asc';
                _searchFilters = { ilce_tipi: '', bolge: '', defter: '', mahalle: '', abone_sayisi: '' };
            }

            if (!data || data.length === 0) {
                $('#reportTableWrapper').html('<div class="text-center p-5 text-muted"><i class="bx bx-search-alt fs-1 d-block mb-2"></i>Seçilen kriterlere uygun veri bulunamadı.</div>');
                return;
            }

            // ======= MAHALLE BAZLI BİRLEŞTİRME =======
            const isMergeActive = $('#chkMahalleBirlestir').is(':checked');
            if (isMergeActive) {
                const mergeMap = {}; // key: bolge|mahalle
                data.forEach(function(row) {
                    const mahalle = (row.mahalle || '').trim();
                    const bolge = (row.bolge || '').trim();
                    const key = bolge + '|' + mahalle;
                    if (!mergeMap[key]) {
                        mergeMap[key] = {
                            ilce_tipi: row.ilce_tipi,
                            bolge: bolge,
                            defter: String(row.defter || ''),
                            mahalle: mahalle,
                            abone_sayisi: parseInt(row.abone_sayisi) || 0,
                            donemler: {}
                        };
                        // Her dönem için başlangıç değerleri
                        donemler.forEach(function(d) {
                            const dd = row.donemler[d] || { abone: 0, okunan: 0, gidilen: 0 };
                            mergeMap[key].donemler[d] = {
                                abone: parseInt(dd.abone) || 0,
                                okunan: parseInt(dd.okunan) || 0,
                                gidilen: parseInt(dd.gidilen) || 0
                            };
                        });
                    } else {
                        // Defter kodlarını birleştir
                        const existingDefters = mergeMap[key].defter.split(', ');
                        const newDefter = String(row.defter || '');
                        if (newDefter && !existingDefters.includes(newDefter)) {
                            mergeMap[key].defter += ', ' + newDefter;
                        }
                        // Abone sayısını topla
                        mergeMap[key].abone_sayisi += parseInt(row.abone_sayisi) || 0;
                        // Dönem verilerini topla
                        donemler.forEach(function(d) {
                            const dd = row.donemler[d] || { abone: 0, okunan: 0, gidilen: 0 };
                            mergeMap[key].donemler[d].abone += parseInt(dd.abone) || 0;
                            mergeMap[key].donemler[d].okunan += parseInt(dd.okunan) || 0;
                            mergeMap[key].donemler[d].gidilen += parseInt(dd.gidilen) || 0;
                        });
                    }
                });
                data = Object.values(mergeMap);
            }

            // Arama filtrelerini uygula
            let filteredData = data.filter(function (item) {
                const ilceMatch = !_searchFilters.ilce_tipi || (item.ilce_tipi || '').toLowerCase().includes(_searchFilters.ilce_tipi.toLowerCase());
                const bolgeMatch = !_searchFilters.bolge || (item.bolge || '').toLowerCase().includes(_searchFilters.bolge.toLowerCase());
                const defterMatch = !_searchFilters.defter || (item.defter || '').toString().toLowerCase().includes(_searchFilters.defter.toLowerCase());
                const mahalleMatch = !_searchFilters.mahalle || (item.mahalle || '').toLowerCase().includes(_searchFilters.mahalle.toLowerCase());
                const aboneMatch = !_searchFilters.abone_sayisi || (item.abone_sayisi || '').toString().includes(_searchFilters.abone_sayisi);
                if (!(ilceMatch && bolgeMatch && defterMatch && mahalleMatch && aboneMatch)) return false;

                // Sayısal kolon filtrelerini uygula
                for (const filterKey in _numericFilters) {
                    const f = _numericFilters[filterKey];
                    if (!f || !f.operator) continue;
                    if (f.operator !== 'empty' && f.operator !== 'not_empty' && (f.value === '' || f.value === null || f.value === undefined)) continue;

                    const parts = filterKey.split('_');
                    const field = parts.pop(); // abone, okunan, oran
                    const donemKey = parts.join('_');
                    const donemData = item.donemler[donemKey] || { abone: 0, okunan: 0 };

                    let cellVal;
                    if (field === 'oran') {
                        cellVal = donemData.abone > 0 ? (donemData.okunan / donemData.abone) * 100 : 0;
                    } else if (field === 'degisim') {
                        const idx = effectiveDonemler.indexOf(donemKey);
                        const prevDonem = effectiveDonemler[idx - 1];
                        const prevData = prevDonem ? item.donemler[prevDonem] : null;
                        const curVal = parseInt(donemData.okunan) || 0;
                        const prevVal = prevData ? (parseInt(prevData.okunan) || 0) : 0;
                        cellVal = prevVal > 0 ? ((curVal - prevVal) / prevVal) * 100 : 0;
                    } else {
                        cellVal = parseFloat(donemData[field]) || 0;
                    }

                    if (f.operator === 'empty') {
                        if (cellVal !== 0 && cellVal !== '' && cellVal !== null && cellVal !== undefined) return false;
                    } else if (f.operator === 'not_empty') {
                        if (cellVal === 0 || cellVal === '' || cellVal === null || cellVal === undefined) return false;
                    } else {
                        const filterVal = parseFloat(f.value);
                        if (isNaN(filterVal)) continue;

                        switch (f.operator) {
                            case '>': if (!(cellVal > filterVal)) return false; break;
                            case '<': if (!(cellVal < filterVal)) return false; break;
                            case '>=': if (!(cellVal >= filterVal)) return false; break;
                            case '<=': if (!(cellVal <= filterVal)) return false; break;
                            case '=': if (!(Math.abs(cellVal - filterVal) < 0.01)) return false; break;
                        }
                    }
                }
                return true;
            });

            // Sıralamayı uygula
            let sortedData = [...filteredData];
            if (_sortColumn) {
                sortedData.sort(function (a, b) {
                    let valA, valB;

                    if (_sortColumn === 'ilce_tipi') {
                        valA = (a.ilce_tipi || '').toLowerCase();
                        valB = (b.ilce_tipi || '').toLowerCase();
                    } else if (_sortColumn === 'bolge') {
                        valA = (a.bolge || '').toLowerCase();
                        valB = (b.bolge || '').toLowerCase();
                    } else if (_sortColumn === 'defter') {
                        valA = (a.defter || '').toString();
                        valB = (b.defter || '').toString();
                        // Try numeric sort for defter
                        const numA = parseInt(valA), numB = parseInt(valB);
                        if (!isNaN(numA) && !isNaN(numB)) {
                            valA = numA; valB = numB;
                        }
                    } else if (_sortColumn === 'mahalle') {
                        valA = (a.mahalle || '').toLowerCase();
                        valB = (b.mahalle || '').toLowerCase();
                    } else if (_sortColumn === 'abone_sayisi') {
                        valA = parseInt(a.abone_sayisi) || 0;
                        valB = parseInt(b.abone_sayisi) || 0;
                    } else {
                        // Period column: format is '{donem}_{field}'
                        const parts = _sortColumn.split('_');
                        const field = parts.pop(); // abone, okunan, oran
                        const donem = parts.join('_');
                        const dA = a.donemler[donem] || { abone: 0, okunan: 0 };
                        const dB = b.donemler[donem] || { abone: 0, okunan: 0 };

                        if (field === 'oran') {
                            valA = dA.abone > 0 ? (dA.okunan / dA.abone) * 100 : 0;
                            valB = dB.abone > 0 ? (dB.okunan / dB.abone) * 100 : 0;
                        } else if (field === 'degisim') {
                            const idx = effectiveDonemler.indexOf(donem);
                            const prevDonem = effectiveDonemler[idx - 1];
                            const prevA = prevDonem ? a.donemler[prevDonem] : null;
                            const prevB = prevDonem ? b.donemler[prevDonem] : null;

                            const curValA = parseInt(dA.okunan) || 0;
                            const prevValA = prevA ? (parseInt(prevA.okunan) || 0) : 0;
                            valA = prevValA > 0 ? ((curValA - prevValA) / prevValA) * 100 : 0;

                            const curValB = parseInt(dB.okunan) || 0;
                            const prevValB = prevB ? (parseInt(prevB.okunan) || 0) : 0;
                            valB = prevValB > 0 ? ((curValB - prevValB) / prevValB) * 100 : 0;
                        } else {
                            valA = parseInt(dA[field]) || 0;
                            valB = parseInt(dB[field]) || 0;
                        }
                    }

                    if (valA < valB) return _sortDirection === 'asc' ? -1 : 1;
                    if (valA > valB) return _sortDirection === 'asc' ? 1 : -1;
                    return 0;
                });
            }

            // Sort indicator helper
            function sortIcon(colKey) {
                if (_sortColumn === colKey) {
                    const icon = _sortDirection === 'asc' ? '▲' : '▼';
                    return `<span class="sort-icon active">${icon}</span>`;
                }
                return '<span class="sort-icon">⇅</span>';
            }

            // Bölgelere göre grupla
            const regionMap = {};
            const regionOrder = [];
            sortedData.forEach(function (row) {
                const region = row.bolge || 'TANIMSIZ';
                if (!regionMap[region]) {
                    regionMap[region] = [];
                    regionOrder.push(region);
                }
                regionMap[region].push(row);
            });

            let html = '<table class="table table-bordered table-sm mb-0" id="comparisonTable">';

            // ======= THEAD =======
            html += '<thead>';

            const visibleCount = Object.values(_visibleColumns).filter(v => v).length;

            // Apply Column Order if exists
            let effectiveDonemler = [...donemler];
            if (_columnOrder && _columnOrder.length > 0) {
                effectiveDonemler = _columnOrder.filter(d => donemler.includes(d));
                donemler.forEach(d => {
                    if (!effectiveDonemler.includes(d)) effectiveDonemler.push(d);
                });
            }

            // Filter button helper
            function filterBtn(colKey) {
                const f = _numericFilters[colKey];
                const isActive = f && f.operator && (f.operator === 'empty' || f.operator === 'not_empty' || (f.value !== '' && f.value !== null));
                const activeClass = isActive ? 'col-filter-active' : '';
                const dot = isActive ? '<span class="filter-active-dot"></span>' : '';
                return `<button type="button" class="col-filter-btn ${activeClass}" data-filter-col="${colKey}" title="Filtrele"><i class="bx bx-filter-alt"></i></button>${dot}`;
            }

            if (_viewMode === 'period') {
                // Row 1: Months
                html += '<tr class="main-headers-row">';
                html += `<th class="fix-col-1 sortable-header" data-sort-col="ilce_tipi">İLÇE TİPİ${sortIcon('ilce_tipi')}</th>`;
                html += `<th class="fix-col-2 sortable-header" data-sort-col="bolge">BÖLGE${sortIcon('bolge')}</th>`;
                html += `<th class="fix-col-3 sortable-header" data-sort-col="defter">DEFTER${sortIcon('defter')}</th>`;
                html += `<th class="fix-col-4 sortable-header" data-sort-col="mahalle">MAHALLE${sortIcon('mahalle')}</th>`;
                html += `<th class="fix-col-5 sortable-header" data-sort-col="abone_sayisi">ABONE SAYISI${sortIcon('abone_sayisi')}</th>`;

                effectiveDonemler.forEach(function (donem, idx) {
                    if (visibleCount === 0) return;
                    const isAlt = idx % 2 === 1;
                    const formatted = donem.substring(0, 4) + '/' + donem.substring(4);
                    let firstVisible = 'abone';
                    if (_visibleColumns.abone) firstVisible = 'abone';
                    else if (_visibleColumns.okunan) firstVisible = 'okunan';
                    else if (_visibleColumns.degisim) firstVisible = 'degisim';
                    else if (_visibleColumns.oran) firstVisible = 'oran';

                    html += `<th colspan="${visibleCount}" class="period-header month-frame-header draggable-header sortable-header ${isAlt ? 'do-month-alt' : ''}" data-donem="${donem}" data-sort-col="${donem}_${firstVisible}">
                        <i class="bx bx-grid-vertical drag-indicator"></i>${formatted}
                    </th>`;
                });
                html += '</tr>';

                // Row 2: Search Inputs + Sub-headers
                html += '<tr class="sub-headers-row search-row">';
                html += `<th class="fix-col-1"><input type="text" class="form-control column-search" id="search_ilce_tipi" data-col="ilce_tipi" value="${_searchFilters.ilce_tipi || ''}" placeholder="İLÇE TİPİ"></th>`;
                html += `<th class="fix-col-2"><input type="text" class="form-control column-search" id="search_bolge" data-col="bolge" value="${_searchFilters.bolge || ''}" placeholder="BÖLGE"></th>`;
                html += `<th class="fix-col-3"><input type="text" class="form-control column-search" id="search_defter" data-col="defter" value="${_searchFilters.defter || ''}" placeholder="DEFTER"></th>`;
                html += `<th class="fix-col-4"><input type="text" class="form-control column-search" id="search_mahalle" data-col="mahalle" value="${_searchFilters.mahalle || ''}" placeholder="MAHALLE"></th>`;
                html += `<th class="fix-col-5"><input type="text" class="form-control column-search" id="search_abone_sayisi" data-col="abone_sayisi" value="${_searchFilters.abone_sayisi || ''}" placeholder="ABONE"></th>`;

                effectiveDonemler.forEach(function (donem, idx) {
                    const isAlt = idx % 2 === 1;
                    if (_visibleColumns.abone)
                        html += `<th class="sub-header sub-header-abone sortable-header period-start ${isAlt ? 'do-month-alt' : ''}" data-sort-col="${donem}_abone">${filterBtn(donem + '_abone')} ABONE${sortIcon(donem + '_abone')}</th>`;
                    if (_visibleColumns.okunan)
                        html += `<th class="sub-header sub-header-okunan sortable-header ${_visibleColumns.abone ? '' : 'period-start'} ${isAlt ? 'do-month-alt' : ''}" data-sort-col="${donem}_okunan">${filterBtn(donem + '_okunan')} OKUNAN${sortIcon(donem + '_okunan')}</th>`;
                    if (_visibleColumns.degisim)
                        html += `<th class="sub-header sub-header-degisim sortable-header ${_visibleColumns.abone || _visibleColumns.okunan ? '' : 'period-start'} ${isAlt ? 'do-month-alt' : ''}" data-sort-col="${donem}_degisim">${filterBtn(donem + '_degisim')} DEĞİŞİM %${sortIcon(donem + '_degisim')}</th>`;
                    if (_visibleColumns.oran)
                        html += `<th class="sub-header sub-header-oran sortable-header period-end ${_visibleColumns.abone || _visibleColumns.okunan || _visibleColumns.degisim ? '' : 'period-start'} ${isAlt ? 'do-month-alt' : ''}" data-sort-col="${donem}_oran">${filterBtn(donem + '_oran')} ORAN %${sortIcon(donem + '_oran')}</th>`;
                });
                html += '</tr>';
            } else {
                // Row 1: Types (Abone, Okunan, Oran)
                html += '<tr class="main-headers-row">';
                html += `<th class="fix-col-1 sortable-header" data-sort-col="ilce_tipi">İLÇE TİPİ${sortIcon('ilce_tipi')}</th>`;
                html += `<th class="fix-col-2 sortable-header" data-sort-col="bolge">BÖLGE${sortIcon('bolge')}</th>`;
                html += `<th class="fix-col-3 sortable-header" data-sort-col="defter">DEFTER${sortIcon('defter')}</th>`;
                html += `<th class="fix-col-4 sortable-header" data-sort-col="mahalle">MAHALLE${sortIcon('mahalle')}</th>`;
                html += `<th class="fix-col-5 sortable-header" data-sort-col="abone_sayisi">ABONE SAYISI${sortIcon('abone_sayisi')}</th>`;

                if (_visibleColumns.abone)
                    html += `<th colspan="${effectiveDonemler.length}" class="period-header month-frame-header draggable-header type-end sortable-header" data-type="abone" data-sort-col="${effectiveDonemler[effectiveDonemler.length - 1]}_abone" style="background: #eff6ff; color: #1e40af;">
                        <i class="bx bx-grid-vertical drag-indicator"></i>ABONE SAYILARI
                    </th>`;
                if (_visibleColumns.okunan)
                    html += `<th colspan="${effectiveDonemler.length}" class="period-header month-frame-header draggable-header type-end sortable-header" data-type="okunan" data-sort-col="${effectiveDonemler[effectiveDonemler.length - 1]}_okunan" style="background: #ecfdf5; color: #065f46;">
                        <i class="bx bx-grid-vertical drag-indicator"></i>OKUNAN SAYILARI
                    </th>`;
                if (_visibleColumns.degisim)
                    html += `<th colspan="${effectiveDonemler.length}" class="period-header month-frame-header draggable-header type-end sortable-header" data-type="degisim" data-sort-col="${effectiveDonemler[effectiveDonemler.length - 1]}_degisim" style="background: #f0f9ff; color: #0369a1;">
                        <i class="bx bx-grid-vertical drag-indicator"></i>AYLIK DEĞİŞİM %
                    </th>`;
                if (_visibleColumns.oran)
                    html += `<th colspan="${effectiveDonemler.length}" class="period-header month-frame-header draggable-header type-end sortable-header" data-type="oran" data-sort-col="${effectiveDonemler[effectiveDonemler.length - 1]}_oran" style="background: #fffbeb; color: #92400e;">
                        <i class="bx bx-grid-vertical drag-indicator"></i>OKUMA ORANLARI %
                    </th>`;
                html += '</tr>';

                // Row 2: Search Inputs + Months
                html += '<tr class="sub-headers-row search-row">';
                html += `<th class="fix-col-1"><input type="text" class="form-control column-search" id="search_ilce_tipi" data-col="ilce_tipi" value="${_searchFilters.ilce_tipi || ''}" placeholder="İLÇE TİPİ"></th>`;
                html += `<th class="fix-col-2"><input type="text" class="form-control column-search" id="search_bolge" data-col="bolge" value="${_searchFilters.bolge || ''}" placeholder="BÖLGE"></th>`;
                html += `<th class="fix-col-3"><input type="text" class="form-control column-search" id="search_defter" data-col="defter" value="${_searchFilters.defter || ''}" placeholder="DEFTER"></th>`;
                html += `<th class="fix-col-4"><input type="text" class="form-control column-search" id="search_mahalle" data-col="mahalle" value="${_searchFilters.mahalle || ''}" placeholder="MAHALLE"></th>`;
                html += `<th class="fix-col-5"><input type="text" class="form-control column-search" id="search_abone_sayisi" data-col="abone_sayisi" value="${_searchFilters.abone_sayisi || ''}" placeholder="ABONE"></th>`;

                _typeOrder.forEach(type => {
                    if (!_visibleColumns[type]) return;
                    effectiveDonemler.forEach(function (donem, idx) {
                        const isAlt = idx % 2 === 1;
                        const formatted = donem.substring(0, 4) + '/' + donem.substring(4);
                        const colKey = donem + '_' + type;
                        const isEnd = idx === effectiveDonemler.length - 1;
                        html += `<th class="sub-header sortable-header ${isAlt ? 'do-month-alt' : ''} ${isEnd ? 'type-end' : ''}" data-sort-col="${colKey}">${filterBtn(colKey)} ${formatted}${sortIcon(colKey)}</th>`;
                    });
                });
                html += '</tr>';
            }

            html += '</thead>';

            // ======= TBODY =======
            html += '<tbody>';

            // Totals calculation object
            let colTotals = {};
            let globalDefterStats = {};
            effectiveDonemler.forEach(d => {
                colTotals[d] = { abone: 0, okunan: 0 };
                globalDefterStats[d] = { read: 0, unread: 0, total: 0 };
            });
            // Calculate active columns for colspan
            let visibleCountPerPeriod = 0;
            if (_visibleColumns.abone) visibleCountPerPeriod++;
            if (_visibleColumns.okunan) visibleCountPerPeriod++;
            if (_visibleColumns.degisim) visibleCountPerPeriod++;
            if (_visibleColumns.oran) visibleCountPerPeriod++;
            const totalHeaderCols = 5 + (effectiveDonemler.length * visibleCountPerPeriod);

            let rowNum = 0;
            regionOrder.forEach(function (region, regionIdx) {
                const regionColor = _regionColors[regionIdx % _regionColors.length];
                const rows = regionMap[region];

                // Calculate Region Totals
                let regionTotals = {
                    master_abone: 0,
                    donemler: {}
                };
                effectiveDonemler.forEach(d => {
                    regionTotals.donemler[d] = { abone: 0, okunan: 0 };
                });

                rows.forEach(function (row) {
                    regionTotals.master_abone += parseInt(row.abone_sayisi) || 0;
                    effectiveDonemler.forEach(d => {
                        const dData = row.donemler[d] || { abone: 0, okunan: 0 };
                        regionTotals.donemler[d].abone += parseInt(dData.abone) || 0;
                        regionTotals.donemler[d].okunan += parseInt(dData.okunan) || 0;
                    });
                });

                // Calculate Region Stats (Defter counts)
                let regionDefterStats = {};
                effectiveDonemler.forEach(d => {
                    let rCount = 0;
                    rows.forEach(item => {
                        const dData = item.donemler[d];
                        if (dData && parseInt(dData.okunan) > 0) rCount++;
                    });
                    regionDefterStats[d] = { read: rCount, unread: rows.length - rCount };
                    
                    // Update global stats
                    globalDefterStats[d].read += regionDefterStats[d].read;
                    globalDefterStats[d].unread += regionDefterStats[d].unread;
                    globalDefterStats[d].total += rows.length;
                });

                // Defter Durum Satırı (Bölge başlığı üstüne)
                html += `<tr class="ogr-region-stats-row"><td colspan="5" class="text-end fw-bold py-1" style="background: rgba(0,0,0,0.02); font-size: 10px; color: #64748b;">OKUMA DURUMU (DEFTER):</td>`;
                effectiveDonemler.forEach(donem => {
                    const stats = regionDefterStats[donem];
                    const rTotals = regionTotals.donemler[donem];
                    const content = `<div class="d-flex justify-content-center gap-1">
                        <span class="badge bg-soft-success text-success border border-success-subtle px-2" style="font-size:9.5px;" title="Okunan Defter Sayısı">Okn. Def: <b>${stats.read}</b></span>
                        <span class="badge bg-soft-danger text-danger border border-danger-subtle px-2" style="font-size:9.5px;" title="Okunmayan Defter Sayısı">Okn.m. Def: <b>${stats.unread}</b></span>
                        <span class="badge bg-soft-primary text-primary border border-primary-subtle px-2 ms-1" style="font-size:9.5px;" title="Toplam Kayıtlı Abone Sayısı">Abone: <b>${rTotals.abone.toLocaleString('tr-TR')}</b></span>
                        <span class="badge bg-light text-dark border px-2" style="font-size:9.5px;" title="Toplam Okunan Abone Sayısı">Okunan: <b>${rTotals.okunan.toLocaleString('tr-TR')}</b></span>
                    </div>`;
                    html += `<td colspan="${visibleCountPerPeriod}" class="text-center py-1" style="background: rgba(0,0,0,0.02);">${content}</td>`;
                });
                html += '</tr>';

                // Bölge başlık satırı
                html += `<tr class="ogr-region-row">`;
                html += `<td colspan="4" class="ogr-region-header text-start" style="background: ${regionColor.header}; color: ${regionColor.text};">`;
                html += `<i class="bx bx-map me-1"></i>${region} <span class="badge bg-white text-dark ms-2" style="font-size:10px;">${rows.length} defter</span>`;
                html += '</td>';
                
                // Master Abone Sayısı Total for Region
                html += `<td class="ogr-region-header text-end" style="background: ${regionColor.header}; color: ${regionColor.text}; font-weight: 800;">${regionTotals.master_abone.toLocaleString('tr-TR')}</td>`;

                // Period Totals for Region
                if (_viewMode === 'period') {
                    effectiveDonemler.forEach(function (donem, idx) {
                        const rTotals = regionTotals.donemler[donem];
                        const prevDonem = effectiveDonemler[idx - 1];
                        const pTotals = prevDonem ? regionTotals.donemler[prevDonem] : null;

                        if (_visibleColumns.abone)
                            html += `<td class="ogr-region-header text-end period-start" style="background: ${regionColor.header}; color: ${regionColor.text}; font-weight: 800;">${rTotals.abone.toLocaleString('tr-TR')}</td>`;
                        if (_visibleColumns.okunan)
                            html += `<td class="ogr-region-header text-end ${_visibleColumns.abone ? '' : 'period-start'}" style="background: ${regionColor.header}; color: ${regionColor.text}; font-weight: 800;">${rTotals.okunan.toLocaleString('tr-TR')}</td>`;
                        
                        if (_visibleColumns.degisim) {
                            let degVal = 0;
                            if (pTotals && pTotals.okunan > 0) {
                                degVal = ((rTotals.okunan - pTotals.okunan) / pTotals.okunan) * 100;
                            }
                            const degStr = prevDonem ? (degVal > 0 ? '+' : '') + degVal.toFixed(1) + '%' : '-';
                            const degClass = degVal > 0 ? 'text-success' : (degVal < 0 ? 'text-danger' : '');
                            html += `<td class="ogr-region-header text-end ${_visibleColumns.abone || _visibleColumns.okunan || _visibleColumns.degisim ? '' : 'period-start'} ${degClass}" style="background: ${regionColor.header}; font-weight: 800;">${degStr}</td>`;
                        }

                        if (_visibleColumns.oran) {
                            const rOranRaw = rTotals.abone > 0 ? (rTotals.okunan / rTotals.abone) * 100 : 0;
                            const rOran = rOranRaw.toFixed(1);
                            let rOranClass = 'text-danger';
                            if (rOranRaw >= 70) rOranClass = 'text-success';
                            else if (rOranRaw >= 50) rOranClass = 'text-warning';
                            html += `<td class="ogr-region-header text-end period-end ${_visibleColumns.abone || _visibleColumns.okunan || _visibleColumns.degisim ? '' : 'period-start'} ${rOranClass}" style="background: ${regionColor.header}; font-weight: 800;">${rOran}%</td>`;
                        }
                    });
                } else {
                    _typeOrder.forEach(type => {
                        if (!_visibleColumns[type]) return;
                        effectiveDonemler.forEach(function (donem, idx) {
                            const isEnd = idx === effectiveDonemler.length - 1;
                            const rTotals = regionTotals.donemler[donem];
                            if (type === 'abone')
                                html += `<td class="ogr-region-header text-end ${isEnd ? 'type-end' : ''}" style="background: ${regionColor.header}; color: ${regionColor.text}; font-weight: 800;">${rTotals.abone.toLocaleString('tr-TR')}</td>`;
                            else if (type === 'okunan')
                                html += `<td class="ogr-region-header text-end ${isEnd ? 'type-end' : ''}" style="background: ${regionColor.header}; color: ${regionColor.text}; font-weight: 800;">${rTotals.okunan.toLocaleString('tr-TR')}</td>`;
                            else if (type === 'degisim') {
                                const prevDonem = effectiveDonemler[idx - 1];
                                const pTotals = prevDonem ? regionTotals.donemler[prevDonem] : null;
                                let degVal = 0;
                                if (pTotals && pTotals.okunan > 0) {
                                    degVal = ((rTotals.okunan - pTotals.okunan) / pTotals.okunan) * 100;
                                }
                                const degStr = prevDonem ? (degVal > 0 ? '+' : '') + degVal.toFixed(1) + '%' : '-';
                                const degClass = degVal > 0 ? 'text-success' : (degVal < 0 ? 'text-danger' : '');
                                html += `<td class="ogr-region-header text-end ${degClass} ${isEnd ? 'type-end' : ''}" style="background: ${regionColor.header}; font-weight: 800;">${degStr}</td>`;
                            }
                            else if (type === 'oran') {
                                const rOranRaw = rTotals.abone > 0 ? (rTotals.okunan / rTotals.abone) * 100 : 0;
                                const rOran = rOranRaw.toFixed(1);
                                let rOranClass = 'text-danger';
                                if (rOranRaw >= 70) rOranClass = 'text-success';
                                else if (rOranRaw >= 50) rOranClass = 'text-warning';
                                html += `<td class="ogr-region-header text-end ${rOranClass} ${isEnd ? 'type-end' : ''}" style="background: ${regionColor.header}; font-weight: 800;">${rOran}%</td>`;
                            }
                        });
                    });
                }
                html += '</tr>';

                rows.forEach(function (row) {
                    rowNum++;
                    html += `<tr style="background-color: ${regionColor.bg};">`;
                    html += `<td class="fix-col-1 text-start fw-medium" style="background: linear-gradient(${regionColor.bg}, ${regionColor.bg}), #ffffff;">${row.ilce_tipi}</td>`;
                    html += `<td class="fix-col-2 text-start fw-medium" style="background: linear-gradient(${regionColor.bg}, ${regionColor.bg}), #ffffff;">${row.bolge}</td>`;
                    html += `<td class="fix-col-3 text-start fw-medium" style="background: linear-gradient(${regionColor.bg}, ${regionColor.bg}), #ffffff;">${row.defter}</td>`;
                    html += `<td class="fix-col-4 text-start" style="background: linear-gradient(${regionColor.bg}, ${regionColor.bg}), #ffffff;">${row.mahalle || ''}</td>`;
                    html += `<td class="fix-col-5" style="background: linear-gradient(${regionColor.bg}, ${regionColor.bg}), #ffffff;">${row.abone_sayisi ? row.abone_sayisi.toLocaleString('tr-TR') : ''}</td>`;

                    if (_viewMode === 'period') {
                        effectiveDonemler.forEach(function (donem, idx) {
                            const donemData = row.donemler[donem] || { abone: 0, okunan: 0, gidilen: 0 };
                            colTotals[donem].abone += parseInt(donemData.abone) || 0;
                            colTotals[donem].okunan += parseInt(donemData.okunan) || 0;
                            
                            const prevDonem = effectiveDonemler[idx - 1];
                            const prevData = prevDonem ? row.donemler[prevDonem] : null;
                            
                            const oran = donemData.abone > 0 ? ((donemData.okunan / donemData.abone) * 100).toFixed(1) : 0;
                            let oranClass = oran >= 70 ? 'oran-high' : (oran >= 50 ? 'oran-medium' : 'oran-low');
                            
                            if (_visibleColumns.abone) html += `<td class="period-start">${donemData.abone > 0 ? donemData.abone.toLocaleString('tr-TR') : ''}</td>`;
                            if (_visibleColumns.okunan) html += `<td class="${_visibleColumns.abone ? '' : 'period-start'}">${donemData.okunan > 0 ? donemData.okunan.toLocaleString('tr-TR') : ''}</td>`;
                            
                            if (_visibleColumns.degisim) {
                                let degVal = 0;
                                const currentVal = parseInt(donemData.okunan) || 0;
                                const prevVal = prevData ? (parseInt(prevData.okunan) || 0) : 0;
                                if (prevVal > 0) {
                                    degVal = ((currentVal - prevVal) / prevVal) * 100;
                                }
                                const degStr = prevDonem ? (degVal > 0 ? '+' : '') + degVal.toFixed(1) + '%' : '-';
                                const degClass = degVal > 0 ? 'text-success fw-bold' : (degVal < 0 ? 'text-danger fw-bold' : '');
                                html += `<td class="${degClass} ${_visibleColumns.abone || _visibleColumns.okunan || _visibleColumns.degisim ? '' : 'period-start'}">${degStr}</td>`;
                            }

                            if (_visibleColumns.oran) html += `<td class="${oranClass} period-end ${_visibleColumns.abone || _visibleColumns.okunan || _visibleColumns.degisim ? '' : 'period-start'}">${donemData.abone > 0 ? oran + '%' : ''}</td>`;
                        });
                    } else {
                        _typeOrder.forEach(type => {
                            if (!_visibleColumns[type]) return;
                            effectiveDonemler.forEach(function (donem, idx) {
                                const isEnd = idx === effectiveDonemler.length - 1;
                                const endClass = isEnd ? 'type-end' : '';
                                const donemData = row.donemler[donem] || { abone: 0, okunan: 0 };
                                if (type === 'abone') {
                                    colTotals[donem].abone += parseInt(donemData.abone) || 0;
                                    html += `<td class="${endClass}">${donemData.abone > 0 ? donemData.abone.toLocaleString('tr-TR') : ''}</td>`;
                                } else if (type === 'okunan') {
                                    colTotals[donem].okunan += parseInt(donemData.okunan) || 0;
                                    html += `<td class="${endClass}">${donemData.okunan > 0 ? donemData.okunan.toLocaleString('tr-TR') : ''}</td>`;
                                } else if (type === 'degisim') {
                                    const prevDonem = effectiveDonemler[idx - 1];
                                    const prevData = prevDonem ? row.donemler[prevDonem] : null;
                                    let degVal = 0;
                                    const currentVal = parseInt(donemData.okunan) || 0;
                                    const prevVal = prevData ? (parseInt(prevData.okunan) || 0) : 0;
                                    if (prevVal > 0) {
                                        degVal = ((currentVal - prevVal) / prevVal) * 100;
                                    }
                                    const degStr = prevDonem ? (degVal > 0 ? '+' : '') + degVal.toFixed(1) + '%' : '-';
                                    const degClass = degVal > 0 ? 'text-success fw-bold' : (degVal < 0 ? 'text-danger fw-bold' : '');
                                    html += `<td class="${degClass} ${endClass}">${degStr}</td>`;
                                } else if (type === 'oran') {
                                    const oran = donemData.abone > 0 ? ((donemData.okunan / donemData.abone) * 100).toFixed(1) : 0;
                                    let oranClass = oran >= 70 ? 'oran-high' : (oran >= 50 ? 'oran-medium' : 'oran-low');
                                    html += `<td class="${oranClass} ${endClass}">${donemData.abone > 0 ? oran + '%' : ''}</td>`;
                                }
                            });
                        });
                    }

                    html += '</tr>';
                });
            });
            html += '</tbody>';

            // ======= TFOOT =======
            html += '<tfoot>';
            html += '<tr>';
            html += '<th class="fix-col-1 text-center" colspan="5">GENEL TOPLAM</th>';

            if (_viewMode === 'period') {
                effectiveDonemler.forEach(function (donem, idx) {
                    const totals = colTotals[donem];
                    const gStats = globalDefterStats[donem];
                    const prevDonem = effectiveDonemler[idx - 1];
                    const prevTotals = prevDonem ? colTotals[prevDonem] : null;

                    if (_visibleColumns.abone) {
                        html += `<th class="period-start text-end">
                            <div style="font-size: 9px; color: #64748b; font-weight: normal; margin-bottom: 2px;">Def: ${gStats.total}</div>
                            ${totals.abone.toLocaleString('tr-TR')}
                        </th>`;
                    }
                    if (_visibleColumns.okunan) {
                        html += `<th class="${_visibleColumns.abone ? '' : 'period-start'} text-end">
                            <div style="font-size: 9px; color: #10b981; font-weight: normal; margin-bottom: 2px;">Okn: ${gStats.read}</div>
                            ${totals.okunan.toLocaleString('tr-TR')}
                        </th>`;
                    }
                    if (_visibleColumns.degisim) {
                        let degVal = 0;
                        if (prevTotals && prevTotals.okunan > 0) {
                            degVal = ((totals.okunan - prevTotals.okunan) / prevTotals.okunan) * 100;
                        }
                        const degStr = prevDonem ? (degVal > 0 ? '+' : '') + degVal.toFixed(1) + '%' : '-';
                        const degClass = degVal > 0 ? 'text-success' : (degVal < 0 ? 'text-danger' : '');
                        html += `<th class="${_visibleColumns.abone || _visibleColumns.okunan || _visibleColumns.degisim ? '' : 'period-start'} ${degClass} text-center">
                            <div style="font-size: 9px; color: #64748b; font-weight: normal; margin-bottom: 2px;">Değişim</div>
                            ${degStr}
                        </th>`;
                    }
                    if (_visibleColumns.oran) {
                        const rawOran = totals.abone > 0 ? (totals.okunan / totals.abone) * 100 : 0;
                        const totalOran = rawOran.toFixed(1);
                        let totalOranClass = rawOran >= 70 ? 'oran-high' : (rawOran >= 50 ? 'oran-medium' : 'oran-low');
                        
                        let warningIcon = "";
                        if (rawOran > 100.5) {
                            warningIcon = `<i class="bx bx-info-circle text-warning ms-1" title="Bazı defterlerde abone sayısı 0 veya eksik tanımlandığı için oran %100'ü geçmiştir."></i>`;
                        }

                        html += `<th class="period-end ${_visibleColumns.abone || _visibleColumns.okunan || _visibleColumns.degisim ? '' : 'period-start'} ${totalOranClass} text-center">
                            <div style="font-size: 9px; color: #64748b; font-weight: normal; margin-bottom: 2px;">Başarı</div>
                            ${totalOran}% ${warningIcon}
                        </th>`;
                    }
                });
            } else {
                _typeOrder.forEach(type => {
                    if (!_visibleColumns[type]) return;
                    effectiveDonemler.forEach(function (donem, idx) {
                        const isEnd = idx === effectiveDonemler.length - 1;
                        const endClass = isEnd ? 'type-end' : '';
                        const totals = colTotals[donem];
                        const gStats = globalDefterStats[donem];
                        const prevDonem = effectiveDonemler[idx - 1];
                        const prevTotals = prevDonem ? colTotals[prevDonem] : null;

                        if (type === 'abone') {
                            html += `<th class="text-end ${endClass}">
                                <div style="font-size: 9px; color: #64748b; font-weight: normal; margin-bottom: 2px;">Def: ${gStats.total}</div>
                                ${totals.abone.toLocaleString('tr-TR')}
                            </th>`;
                        } else if (type === 'okunan') {
                            html += `<th class="text-end ${endClass}">
                                <div style="font-size: 9px; color: #10b981; font-weight: normal; margin-bottom: 2px;">Okn: ${gStats.read}</div>
                                ${totals.okunan.toLocaleString('tr-TR')}
                            </th>`;
                        } else if (type === 'degisim') {
                            let degVal = 0;
                            if (prevTotals && prevTotals.okunan > 0) {
                                degVal = ((totals.okunan - prevTotals.okunan) / prevTotals.okunan) * 100;
                            }
                            const degStr = prevDonem ? (degVal > 0 ? '+' : '') + degVal.toFixed(1) + '%' : '-';
                            const degClass = degVal > 0 ? 'text-success' : (degVal < 0 ? 'text-danger' : '');
                            html += `<th class="text-center ${degClass} ${endClass}">
                                <div style="font-size: 9px; color: #64748b; font-weight: normal; margin-bottom: 2px;">Değişim</div>
                                ${degStr}
                            </th>`;
                        } else if (type === 'oran') {
                            const rawOran = totals.abone > 0 ? (totals.okunan / totals.abone) * 100 : 0;
                            const totalOran = rawOran.toFixed(1);
                            let totalOranClass = rawOran >= 70 ? 'oran-high' : (rawOran >= 50 ? 'oran-medium' : 'oran-low');
                            
                            let warningIcon = "";
                            if (rawOran > 100.5) {
                                warningIcon = `<i class="bx bx-info-circle text-warning ms-1" title="Bazı defterlerde abone sayısı 0 veya eksik tanımlandığı için oran %100'ü geçmiştir."></i>`;
                            }

                            html += `<th class="${totalOranClass} text-center ${endClass}">
                                <div style="font-size: 9px; color: #64748b; font-weight: normal; margin-bottom: 2px;">Başarı</div>
                                ${totalOran}% ${warningIcon}
                            </th>`;
                        }
                    });
                });
            }
            html += '</tr>';
            html += '</tfoot>';

            html += '</table>';

            $('#reportTableWrapper').html(html);
            $('#reportActions').fadeIn(300);

            // Initialize Sortable for columns
            initColumnSortable('comparisonTable', function() {
                renderTable(_tableData, _tableDonemler, true);
            });

            // Bind sort click handlers
            $('#comparisonTable').on('click', '.sortable-header', function (e) {
                // Filtre butonuna veya arama kutusuna tıklandıysa sıralamayı tetikleme
                if ($(e.target).closest('.col-filter-btn, .column-search').length) return;
                
                const col = $(this).data('sort-col');
                if (_sortColumn === col) {
                    _sortDirection = _sortDirection === 'asc' ? 'desc' : 'asc';
                } else {
                    _sortColumn = col;
                    _sortDirection = 'asc';
                }
                renderTable(_tableData, _tableDonemler, true);
            });
        }

        // ======= FILTER POPUP OPENER =======
        function openFilterPopup(btn) {
            const colKey = $(btn).data('filter-col') || $(btn).data('do-filter-col');
            const popup = $('#colFilterPopup');

            // Aynı butona tekrar tıklanırsa kapat
            if (_activeFilterCol === colKey && popup.hasClass('show')) {
                popup.removeClass('show');
                _activeFilterCol = null;
                return;
            }

            _activeFilterCol = colKey;

            // Sütun adını parse et
            const parts = colKey.split('_');
            const field = parts.pop();
            const donem = parts.join('_');
            const fieldNames = { abone: 'Abone', okunan: 'Okunan', gidilen: 'Gidilen', oran: 'Oran %', fark: 'Fark', tarih: 'Okuma Tarihi', toplam: 'Toplam' };
            const formatted = donem.substring(0, 4) + '/' + donem.substring(4);
            $('#colFilterPopupTitle').text(formatted + ' – ' + (fieldNames[field] || field));

            // Mevcut filtreyi doldur
            const existing = _numericFilters[colKey] || _doNumericFilters[colKey];
            if (existing) {
                $('#colFilterOperator').val(existing.operator || '');
                $('#colFilterValue').val(existing.value !== null && existing.value !== undefined ? existing.value : '');
                if (existing.operator === 'empty' || existing.operator === 'not_empty') {
                    $('#colFilterValue').hide();
                } else {
                    $('#colFilterValue').show();
                }
            } else {
                $('#colFilterOperator').val('');
                $('#colFilterValue').val('').show();
            }

            // Pozisyon hesapla
            const btnRect = btn.getBoundingClientRect();
            let top = btnRect.bottom + 6;
            let left = btnRect.left - 80;

            // Ekran sınırları
            if (left + 220 > window.innerWidth) left = window.innerWidth - 230;
            if (left < 10) left = 10;
            if (top + 200 > window.innerHeight) top = btnRect.top - 200;

            popup.css({ top: top + 'px', left: left + 'px' }).addClass('show');
            setTimeout(() => $('#colFilterOperator').focus(), 50);
        }

        // ======= GLOBAL FILTER BUTTON HANDLER =======
        $(document).on('click', '.col-filter-btn', function (e) {
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
            
            const tableId = $(this).closest('table').attr('id');
            if (tableId === 'defterOzetTable') {
                _activeFilterTab = 'defter-ozet';
            } else {
                _activeFilterTab = null;
            }
            
            openFilterPopup(this);
        });

        // ======= ARAMA EVENT HANDLER (TAB 1) =======
        $(document).on('input', '#comparisonTable .column-search', function () {
            const col = $(this).data('col');
            const val = $(this).val();
            const id = $(this).attr('id');
            const pos = this.selectionStart;

            _searchFilters[col] = val;

            clearTimeout(_searchTimeout);
            _searchTimeout = setTimeout(function () {
                renderTable(_tableData, _tableDonemler, true);

                // Focusu geri al - Robust handling
                if (id) {
                    setTimeout(() => {
                        const input = document.getElementById(id);
                        if (input) {
                            input.focus();
                            input.setSelectionRange(pos, pos);
                        }
                    }, 0);
                }
            }, 400);
        });

        $(document).on('click', '.column-search', function (e) {
            e.stopPropagation(); // Sıralama işlemini tetiklemesin
        });

        // ======= KOLON FİLTRE POPUP =======
        // Popup HTML – sayfaya bir kez ekle
        $('body').append(`
            <div class="col-filter-popup" id="colFilterPopup">
                <div class="filter-popup-title"><i class="bx bx-filter-alt"></i> <span id="colFilterPopupTitle">Filtre</span></div>
                <select id="colFilterOperator">
                    <option value="">Operatör Seçin</option>
                    <option value=">">Büyüktür ( > )</option>
                    <option value="<">Küçüktür ( < )</option>
                    <option value=">=">Büyük Eşit ( ≥ )</option>
                    <option value="<=">Küçük Eşit ( ≤ )</option>
                    <option value="=">Eşit ( = )</option>
                    <option value="empty">Boş olanlar</option>
                    <option value="not_empty">Boş olmayanlar</option>
                </select>
                <input type="number" id="colFilterValue" placeholder="Değer girin..." step="any">
                <div class="filter-popup-actions">
                    <button type="button" class="btn-filter-clear" id="colFilterClear"><i class="bx bx-trash-alt me-1"></i>Temizle</button>
                    <button type="button" class="btn-filter-apply" id="colFilterApply"><i class="bx bx-check me-1"></i>Uygula</button>
                </div>
            </div>
        `);

        $(document).on('change', '#colFilterOperator', function () {
            const op = $(this).val();
            if (op === 'empty' || op === 'not_empty') {
                $('#colFilterValue').hide();
            } else {
                $('#colFilterValue').show();
            }
        });

        let _activeFilterCol = null;
        let _activeFilterTab = null;

        // Filtre Uygula (Popup içindeki buton)
        $(document).on('click', '#colFilterApply', function () {
            const operator = $('#colFilterOperator').val();
            const value = $('#colFilterValue').val();

            const isNoValueOp = operator === 'empty' || operator === 'not_empty';

            if (_activeFilterTab === 'defter-ozet') {
                if (value === '' && !isNoValueOp) {
                    delete _doNumericFilters[_activeFilterCol];
                } else {
                    _doNumericFilters[_activeFilterCol] = { operator, value };
                }
                renderDefterOzetTable(_defterOzetData);
            } else if ($('#tab-okuma-gun').hasClass('active')) {
                if (value === '' && !isNoValueOp) {
                    delete _numericFilters[_activeFilterCol];
                } else {
                    _numericFilters[_activeFilterCol] = { operator, value };
                }
                renderOkumaGunTable(_okumaGunData, _okumaGunDonemler, true);
            } else {
                if (value === '' && !isNoValueOp) {
                    delete _numericFilters[_activeFilterCol];
                } else {
                    _numericFilters[_activeFilterCol] = { operator, value };
                }
                renderTable(_tableData, _tableDonemler, true);
            }

            $('#colFilterPopup').removeClass('show');
            _activeFilterCol = null;
            _activeFilterTab = null;
        });

        // Temizle
        $(document).on('click', '#colFilterClear', function () {
            if (_activeFilterTab === 'defter-ozet') {
                if (_activeFilterCol) delete _doNumericFilters[_activeFilterCol];
                renderDefterOzetTable(_defterOzetData);
            } else if (_activeFilterCol) {
                delete _numericFilters[_activeFilterCol];
                if ($('#tab-okuma-gun').hasClass('active')) {
                    renderOkumaGunTable(_okumaGunData, _okumaGunDonemler, true);
                } else {
                    renderTable(_tableData, _tableDonemler, true);
                }
            }
            $('#colFilterOperator').val('');
            $('#colFilterValue').val('');
            $('#colFilterPopup').removeClass('show');
            _activeFilterCol = null;
            _activeFilterTab = null;
        });

        // Popup dışına tıklanınca kapat
        $(document).on('click', function (e) {
            if (!$(e.target).closest('#colFilterPopup, .col-filter-btn').length) {
                $('#colFilterPopup').removeClass('show');
                _activeFilterCol = null;
            }
        });

        // Enter tuşu ile filtreyi uygula (popup içinde)
        $(document).on('keypress', '#colFilterValue, #colFilterOperator', function (e) {
            if (e.which === 13) {
                $('#colFilterApply').trigger('click');
            }
        });

        // ======= FONKSİYONLAR: EXCEL VE TAM EKRAN =======
        function exportTableToExcel(tableId, filename) {
            const table = document.getElementById(tableId);
            if (!table) {
                Swal.fire('Uyarı', 'Tablo bulunamadı.', 'warning');
                return;
            }

            const htmlContent = table.outerHTML;
            const excelHtml = `<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="utf-8"><style>td,th{mso-number-format:'\\@';}</style></head><body>${htmlContent}</body></html>`;
            const blob = new Blob(['\ufeff', excelHtml], { type: 'application/vnd.ms-excel' });
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.download = filename || 'rapor.xls';
            link.href = url;
            link.click();
            setTimeout(() => URL.revokeObjectURL(url), 100);
        }

        $(document).on('click', '#btnModalExcelExport', function () {
            let tableId = $('#modalUnifiedTable').length > 0 ? 'modalUnifiedTable' : 'okunmayanDefterTable';
            let title = $('#modalDefterListTitle').text().trim().replace(/[^a-z0-9]/gi, '_').toLowerCase();
            exportTableToExcel(tableId, (title || 'defter_listesi') + '.xls');
        });

        function toggleFullscreen(elemId, btn) {
            const elem = document.getElementById(elemId);
            if (!elem) return;

            if (!document.fullscreenElement) {
                elem.requestFullscreen().catch(err => console.log('Fullscreen error:', err));
                if (btn) $(btn).html('<i class="mdi mdi-fullscreen-exit me-1"></i>Küçült');
                $(elem).addClass('fullscreen-mode');
            } else {
                document.exitFullscreen();
                if (btn) $(btn).html('<i class="mdi mdi-fullscreen me-1"></i>Tam Ekran');
                $(elem).removeClass('fullscreen-mode');
            }
        }

        // ======= EXCEL İNDİR =======
        $('#btnExcelIndir').on('click', function () {
            const isTab2 = $('#tab-okuma-gun').hasClass('active');
            const tableId = isTab2 ? 'okumaGunTable' : 'comparisonTable';
            const filename = $(this).data('filename') || (isTab2 ? 'okuma_gun_sayilari.xls' : 'abone_donem_karsilastirma.xls');
            exportTableToExcel(tableId, filename);
        });

        $(document).on('click', '.btn-tab-excel', function () {
            const tableId = $(this).data('table');
            const filename = $(this).data('filename');
            exportTableToExcel(tableId, filename);
        });

        // Enter tuşu ile rapor getir
        $('#filterDonemler, #baslangicDonem, #bitisDonem').on('keypress', function (e) {
            if (e.which === 13) {
                loadReport();
            }
        });

        // ======= TAM EKRAN =======
        $(document).on('click', '#btnTamEkran', function () {
            const isTab2 = $('#tab-okuma-gun').hasClass('active');
            const targetId = isTab2 ? 'okumaGunReportSection' : 'reportSection';
            toggleFullscreen(targetId, this);
        });

        $(document).on('click', '.btn-tab-fullscreen', function () {
            const targetId = $(this).data('target');
            toggleFullscreen(targetId, this);
        });

        document.addEventListener('fullscreenchange', () => {
            if (!document.fullscreenElement) {
                $('#btnTamEkran, .btn-tab-fullscreen').html('<i class="mdi mdi-fullscreen me-1"></i>Tam Ekran');
                $('#reportSection, #okumaGunReportSection').removeClass('fullscreen-mode');
            }
        });

        // ======= SÜTUN YÖNETİMİ =======
        $(document).on('change', '.col-toggle', function () {
            const col = $(this).data('col');
            const isVisible = $(this).is(':checked');
            _visibleColumns[col] = isVisible;

            try {
                localStorage.setItem('defter_bazli_rapor_visible_columns', JSON.stringify(_visibleColumns));
            } catch (e) {
                console.error('Failed to save columns to localStorage', e);
            }

            if (_tableData && _tableData.length > 0) {
                renderTable(_tableData, _tableDonemler, true);
            }
        });

        // Sayfa açıldığında otomatik olarak raporu yükle
        loadReport();

        // ======= TAB 2: OKUMA GÜN SAYILARI =======
        let _okumaGunData = [];
        let _okumaGunDonemler = [];
        let _okumaGunLoaded = false;

        // Sort state for Tab 2
        let _ogSortColumn = null; // 'ilce', 'mahalle', 'defter', 'abone_sayisi', '{donem}_fark'
        let _ogSortDirection = 'asc';
        let _ogSearchFilters = { ilce: '', mahalle: '', defter: '', abone_sayisi: '' };
        let _ogSearchTimeout;

        // Bölge renk paleti (pastel, birbirinden ayrışan renkler)
        const _regionColors = [
            { bg: 'rgba(59, 130, 246, 0.08)', header: 'rgba(59, 130, 246, 0.18)', text: '#1e40af' },
            { bg: 'rgba(16, 185, 129, 0.08)', header: 'rgba(16, 185, 129, 0.18)', text: '#065f46' },
            { bg: 'rgba(245, 158, 11, 0.08)', header: 'rgba(245, 158, 11, 0.18)', text: '#92400e' },
            { bg: 'rgba(239, 68, 68, 0.08)', header: 'rgba(239, 68, 68, 0.18)', text: '#991b1b' },
            { bg: 'rgba(139, 92, 246, 0.08)', header: 'rgba(139, 92, 246, 0.18)', text: '#5b21b6' },
            { bg: 'rgba(236, 72, 153, 0.08)', header: 'rgba(236, 72, 153, 0.18)', text: '#9d174d' },
            { bg: 'rgba(6, 182, 212, 0.08)', header: 'rgba(6, 182, 212, 0.18)', text: '#155e75' },
            { bg: 'rgba(132, 204, 22, 0.08)', header: 'rgba(132, 204, 22, 0.18)', text: '#3f6212' },
            { bg: 'rgba(251, 146, 60, 0.08)', header: 'rgba(251, 146, 60, 0.18)', text: '#9a3412' },
            { bg: 'rgba(168, 85, 247, 0.08)', header: 'rgba(168, 85, 247, 0.18)', text: '#6b21a8' },
        ];

        // Sekme değiştiğinde Tab 2 verilerini yükle
        $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function (e) {
            if (e.target.id === 'tab-okuma-gun') {
                loadOkumaGunSayilari();
            }
        });

        // Rapor Getir butonuna tıklanınca aktif sekmeye göre yükle
        $(document).on('click', '#btnRaporGetir', function () {
            if ($('#tab-okuma-gun').hasClass('active')) {
                _okumaGunLoaded = false;
                loadOkumaGunSayilari();
            }
        });

        // 35+ gün filtreleri + Mahalle birleştirme
        $('#chk35Plus, #chk35PlusNoRead, #chkOkumaGunMahalleBirlestir').on('change', function () {
            if (_okumaGunData.length > 0) {
                renderOkumaGunTable(_okumaGunData, _okumaGunDonemler, true);
            }
        });

        // Tab 2 Sort click handler
        $(document).on('click', '#okumaGunTable .og-sortable-header', function (e) {
            if ($(e.target).closest('.column-search, .col-filter-btn').length) return;
            const col = $(this).data('sort-col');
            if (!col) return;
            if (_ogSortColumn === col) {
                _ogSortDirection = _ogSortDirection === 'asc' ? 'desc' : 'asc';
            } else {
                _ogSortColumn = col;
                _ogSortDirection = 'asc';
            }
            renderOkumaGunTable(_okumaGunData, _okumaGunDonemler, true);
        });

        // Tab 2 Search input handler
        $(document).on('input', '#okumaGunTable .column-search', function () {
            const col = $(this).data('col');
            const val = $(this).val();
            const id = $(this).attr('id');
            const pos = this.selectionStart;
            
            _ogSearchFilters[col] = val;
            clearTimeout(_ogSearchTimeout);
            
            _ogSearchTimeout = setTimeout(function () {
                renderOkumaGunTable(_okumaGunData, _okumaGunDonemler, true);
                
                // Focusu geri al - Detached olan self yerine ID üzerinden buluyoruz
                if (id) {
                    setTimeout(() => {
                        const input = document.getElementById(id);
                        if (input) {
                            input.focus();
                            input.setSelectionRange(pos, pos);
                        }
                    }, 0);
                }
            }, 300);
        });

        function loadOkumaGunSayilari() {
            const baslangicDonem = $('#baslangicDonem').val().trim();
            const bitisDonem = $('#bitisDonem').val().trim();
            const donemler = $('#filterDonemler').val();
            const bolge = $('#filterBolge').val();
            const defterVal = $('#filterDefter').val();

            if ((!baslangicDonem || !bitisDonem) && (!donemler || donemler.length === 0)) {
                Swal.fire('Uyarı', 'Lütfen en az bir dönem veya aralık seçiniz.', 'warning');
                return;
            }

            // Accordion'u kapat
            var collapseElement = document.getElementById('collapseFilter');
            var collapse = bootstrap.Collapse.getInstance(collapseElement);
            if (collapse) collapse.hide();
            else if (collapseElement.classList.contains('show')) new bootstrap.Collapse(collapseElement, { toggle: false }).hide();

            $('#okumaGunLoadingSection').show();
            $('#okumaGunReportSection').hide();
            $('#okumaGunSummaryCards').hide();
            $('#okumaGunFilterRow').hide();

            $.ajax({
                url: 'views/puantaj/api.php',
                type: 'GET',
                data: {
                    action: 'okuma-gun-sayilari',
                    baslangic_donem: baslangicDonem,
                    bitis_donem: bitisDonem,
                    donemler: donemler,
                    bolge: bolge,
                    defter: defterVal
                },
                dataType: 'json',
                success: function (response) {
                    $('#okumaGunLoadingSection').hide();

                    if (response.status === 'success') {
                        _okumaGunData = response.data;
                        _okumaGunDonemler = response.donemler;
                        _okumaGunLoaded = true;

                        // Özet kartlarını güncelle
                        $('#okumaGunTotalDefter').text((response.summary.toplam_defter || 0).toLocaleString('tr-TR'));
                        $('#okumaGunTotalBolge').text((response.summary.toplam_bolge || 0).toLocaleString('tr-TR'));
                        $('#okumaGunTotalDonem').text((response.summary.donem_sayisi || 0).toLocaleString('tr-TR'));

                        // Reset sort/search on new data
                        _ogSortColumn = null;
                        _ogSortDirection = 'asc';
                        _ogSearchFilters = { ilce_tipi: '', bolge: '', defter: '', mahalle: '', abone_sayisi: '' };

                        renderOkumaGunTable(response.data, response.donemler);
                        $('#okumaGunSummaryCards').fadeIn(300);
                        $('#okumaGunFilterRow').fadeIn(300);
                        $('#okumaGunReportSection').fadeIn(300);
                    } else {
                        Swal.fire('Hata', response.message || 'Rapor oluşturulurken bir hata oluştu.', 'error');
                    }
                },
                error: function () {
                    $('#okumaGunLoadingSection').hide();
                    Swal.fire('Hata', 'Sunucuyla iletişim kurulamadı.', 'error');
                }
            });
        }

        function renderOkumaGunTable(data, donemler, keepState) {
            if (!data || data.length === 0) {
                $('#okumaGunTableWrapper').html('<div class="text-center p-5 text-muted"><i class="bx bx-search-alt fs-1 d-block mb-2"></i>Seçilen kriterlere uygun veri bulunamadı.</div>');
                return;
            }

            if (keepState !== true) {
                _ogSortColumn = null;
                _ogSortDirection = 'asc';
                _ogSearchFilters = { ilce_tipi: '', bolge: '', defter: '', mahalle: '', abone_sayisi: '' };
            }

            // ======= MAHALLE BAZLI BİRLEŞTİRME (Okuma Günleri) =======
            const isOgMergeActive = $('#chkOkumaGunMahalleBirlestir').is(':checked');
            if (isOgMergeActive) {
                const mergeMap = {};
                data.forEach(function(row) {
                    const mahalle = (row.mahalle || '').trim();
                    const bolge = (row.bolge || '').trim();
                    const key = bolge + '|' + mahalle;
                    if (!mergeMap[key]) {
                        mergeMap[key] = {
                            ilce_tipi: row.ilce_tipi,
                            bolge: bolge,
                            defter: String(row.defter || ''),
                            mahalle: mahalle,
                            abone_sayisi: parseInt(row.abone_sayisi) || 0,
                            donemler: {}
                        };
                        donemler.forEach(function(d) {
                            const dd = row.donemler[d] || { okuma_tarihi: '', okuma_tarihi_raw: '', fark: null };
                            mergeMap[key].donemler[d] = {
                                okuma_tarihi: dd.okuma_tarihi || '',
                                okuma_tarihi_raw: dd.okuma_tarihi_raw || '',
                                fark: dd.fark
                            };
                        });
                    } else {
                        const existingDefters = mergeMap[key].defter.split(', ');
                        const newDefter = String(row.defter || '');
                        if (newDefter && !existingDefters.includes(newDefter)) {
                            mergeMap[key].defter += ', ' + newDefter;
                        }
                        mergeMap[key].abone_sayisi += parseInt(row.abone_sayisi) || 0;
                        // Dönemlerde en son okuma tarihini ve en büyük farkı al
                        donemler.forEach(function(d) {
                            const dd = row.donemler[d] || { okuma_tarihi: '', okuma_tarihi_raw: '', fark: null };
                            const existing = mergeMap[key].donemler[d];
                            // En son okuma tarihini al
                            if (dd.okuma_tarihi_raw && (!existing.okuma_tarihi_raw || dd.okuma_tarihi_raw > existing.okuma_tarihi_raw)) {
                                existing.okuma_tarihi = dd.okuma_tarihi;
                                existing.okuma_tarihi_raw = dd.okuma_tarihi_raw;
                            }
                            // En büyük farkı al
                            if (dd.fark !== null && dd.fark !== undefined) {
                                if (existing.fark === null || existing.fark === undefined || dd.fark > existing.fark) {
                                    existing.fark = dd.fark;
                                }
                            }
                        });
                    }
                });
                data = Object.values(mergeMap);
            }

            const only35Plus = $('#chk35Plus').is(':checked');
            const only35PlusNoRead = $('#chk35PlusNoRead').is(':checked');
            const today = new Date();

            // Apply search filters
            let filteredData = data.filter(function (row) {
                const ilceTipiMatch = !_ogSearchFilters.ilce_tipi || (row.ilce_tipi || '').toLowerCase().includes(_ogSearchFilters.ilce_tipi.toLowerCase());
                const bolgeMatch = !_ogSearchFilters.bolge || (row.bolge || '').toLowerCase().includes(_ogSearchFilters.bolge.toLowerCase());
                const defterMatch = !_ogSearchFilters.defter || (row.defter || '').toString().toLowerCase().includes(_ogSearchFilters.defter.toLowerCase());
                const mahalleMatch = !_ogSearchFilters.mahalle || (row.mahalle || '').toLowerCase().includes(_ogSearchFilters.mahalle.toLowerCase());
                const aboneMatch = !_ogSearchFilters.abone_sayisi || (row.abone_sayisi || '').toString().includes(_ogSearchFilters.abone_sayisi);
                
                let dateMatch = true;
                for (const d of donemler) {
                    const filterVal = _ogSearchFilters[d + '_tarih'];
                    if (filterVal) {
                        const di = row.donemler[d];
                        const dateStr = di ? (di.okuma_tarihi || '') : '';
                        if (!dateStr.toLowerCase().includes(filterVal.toLowerCase())) {
                            dateMatch = false;
                            break;
                        }
                    }
                }
                
                return ilceTipiMatch && bolgeMatch && defterMatch && mahalleMatch && aboneMatch && dateMatch;
            });

            // 1. "Sadece 35 ve üzeri gün farkı olanları göster" (Dönemler arası fark)
            if (only35Plus) {
                filteredData = filteredData.filter(function (row) {
                    for (const d of donemler) {
                        const di = row.donemler[d];
                        if (di && di.fark !== null && di.fark >= 35) return true;
                    }
                    return false;
                });
            }

            // 2. "Son okumadan itibaren 35+ gün geçenler" (En son okuma vs Bugün)
            if (only35PlusNoRead) {
                filteredData = filteredData.filter(function (row) {
                    let lastOkuma = null;
                    for (const d of donemler) {
                        const di = row.donemler[d];
                        if (di && di.okuma_tarihi_raw) {
                            const readDate = new Date(di.okuma_tarihi_raw);
                            if (!lastOkuma || readDate > lastOkuma) {
                                lastOkuma = readDate;
                            }
                        }
                    }
                    if (!lastOkuma) return false;
                    const diffTime = Math.abs(today - lastOkuma);
                    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
                    return diffDays >= 35;
                });
            }

            // Sayısal filtreleri uygula (FARK ve TARIH için)
            for (const filterKey in _numericFilters) {
                const filter = _numericFilters[filterKey];
                if (!filter || !filter.operator) continue;
                if (filter.operator !== 'empty' && filter.operator !== 'not_empty' && (filter.value === null || filter.value === '')) continue;

                const isOkumaGun = filterKey.endsWith('_fark') || filterKey.endsWith('_tarih');
                if (!isOkumaGun) continue;

                const parts = filterKey.split('_');
                const field = parts.pop();
                const filterDonem = parts.join('_');

                filteredData = filteredData.filter(function (row) {
                    const donemData = row.donemler[filterDonem];
                    let rowVal = donemData ? donemData[field] : null;

                    if (filter.operator === 'empty') {
                        return (rowVal === null || rowVal === undefined || rowVal === '');
                    } else if (filter.operator === 'not_empty') {
                        return (rowVal !== null && rowVal !== undefined && rowVal !== '');
                    }

                    if (rowVal === null || rowVal === undefined) return false;

                    const fVal = parseFloat(filter.value);
                    const rVal = parseFloat(rowVal);

                    if (isNaN(fVal) || isNaN(rVal)) return false;

                    switch (filter.operator) {
                        case '>': return rVal > fVal;
                        case '<': return rVal < fVal;
                        case '>=': return rVal >= fVal;
                        case '<=': return rVal <= fVal;
                        case '=': return rVal === fVal;
                        default: return true;
                    }
                });
            }



            // Apply sort
            let sortedData = [...filteredData];
            if (_ogSortColumn) {
                sortedData.sort(function (a, b) {
                    let valA, valB;
                    if (_ogSortColumn === 'ilce_tipi') {
                        valA = (a.ilce_tipi || '').toLowerCase();
                        valB = (b.ilce_tipi || '').toLowerCase();
                    } else if (_ogSortColumn === 'bolge') {
                        valA = (a.bolge || '').toLowerCase();
                        valB = (b.bolge || '').toLowerCase();
                    } else if (_ogSortColumn === 'defter') {
                        valA = (a.defter || '').toString();
                        valB = (b.defter || '').toString();
                        const nA = parseInt(valA), nB = parseInt(valB);
                        if (!isNaN(nA) && !isNaN(nB)) { valA = nA; valB = nB; }
                    } else if (_ogSortColumn === 'mahalle') {
                        valA = (a.mahalle || '').toLowerCase();
                        valB = (b.mahalle || '').toLowerCase();
                    } else if (_ogSortColumn === 'abone_sayisi') {
                        valA = parseInt(a.abone_sayisi) || 0;
                        valB = parseInt(b.abone_sayisi) || 0;
                    } else if (_ogSortColumn.endsWith('_fark')) {
                        const donem = _ogSortColumn.replace('_fark', '');
                        valA = (a.donemler[donem] && a.donemler[donem].fark !== null) ? a.donemler[donem].fark : -1;
                        valB = (b.donemler[donem] && b.donemler[donem].fark !== null) ? b.donemler[donem].fark : -1;
                    } else if (_ogSortColumn.endsWith('_tarih')) {
                        const donem = _ogSortColumn.replace('_tarih', '');
                        valA = (a.donemler[donem] && a.donemler[donem].okuma_tarihi_raw) ? a.donemler[donem].okuma_tarihi_raw : '';
                        valB = (b.donemler[donem] && b.donemler[donem].okuma_tarihi_raw) ? b.donemler[donem].okuma_tarihi_raw : '';
                    }
                    if (valA < valB) return _ogSortDirection === 'asc' ? -1 : 1;
                    if (valA > valB) return _ogSortDirection === 'asc' ? 1 : -1;
                    return 0;
                });
            }

            // Sort indicator helper
            function ogSortIcon(colKey) {
                if (_ogSortColumn === colKey) {
                    const icon = _ogSortDirection === 'asc' ? '▲' : '▼';
                    return `<span class="sort-icon active">${icon}</span>`;
                }
                return '<span class="sort-icon">⇅</span>';
            }

            // Bölgelere göre grupla
            const regionMap = {};
            const regionOrder = [];
            sortedData.forEach(function (row) {
                const region = row.bolge || 'TANIMSIZ';
                if (!regionMap[region]) {
                    regionMap[region] = [];
                    regionOrder.push(region);
                }
                regionMap[region].push(row);
            });

            let html = '<table class="table table-bordered table-sm mb-0" id="okumaGunTable">';

            // ======= THEAD =======
            html += '<thead>';

            // Row 1: Fixed labels + Periods
            html += '<tr class="main-headers-row">';
            html += `<th class="fix-col-1 og-sortable-header" data-sort-col="ilce_tipi">İLÇE TİPİ${ogSortIcon('ilce_tipi')}</th>`;
            html += `<th class="fix-col-2 og-sortable-header" data-sort-col="bolge">BÖLGE${ogSortIcon('bolge')}</th>`;
            html += `<th class="fix-col-3 og-sortable-header" data-sort-col="defter">DEFTER${ogSortIcon('defter')}</th>`;
            html += `<th class="fix-col-4 og-sortable-header" data-sort-col="mahalle">MAHALLE${ogSortIcon('mahalle')}</th>`;
            html += `<th class="fix-col-5 og-sortable-header" data-sort-col="abone_sayisi">ABONE SAYISI${ogSortIcon('abone_sayisi')}</th>`;

            // Apply Column Order if exists
            let effectiveDonemler = [...donemler];
            if (_columnOrder && _columnOrder.length > 0) {
                effectiveDonemler = _columnOrder.filter(d => donemler.includes(d));
                donemler.forEach(d => {
                    if (!effectiveDonemler.includes(d)) effectiveDonemler.push(d);
                });
            }

            effectiveDonemler.forEach(function (donem, idx) {
                const isAlt = idx % 2 === 1;
                const formatted = donem.substring(0, 4) + '/' + donem.substring(4);
                const colSpan = _visibleColumns.degisim ? 3 : 2;
                html += `<th colspan="${colSpan}" class="period-header ogr-period-end draggable-header ${isAlt ? 'do-month-alt' : ''}" data-donem="${donem}">
                    <i class="bx bx-grid-vertical drag-indicator"></i>${formatted}
                </th>`;
            });
            html += '</tr>';

            // Row 2: Search Inputs + Sub-headers
            html += '<tr class="sub-headers-row search-row">';
            html += `<th class="fix-col-1"><input type="text" class="form-control column-search" id="og_search_ilce_tipi" data-col="ilce_tipi" value="${_ogSearchFilters.ilce_tipi || ''}" placeholder="İLÇE TİPİ"></th>`;
            html += `<th class="fix-col-2"><input type="text" class="form-control column-search" id="og_search_bolge" data-col="bolge" value="${_ogSearchFilters.bolge || ''}" placeholder="BÖLGE"></th>`;
            html += `<th class="fix-col-3"><input type="text" class="form-control column-search" id="og_search_defter" data-col="defter" value="${_ogSearchFilters.defter || ''}" placeholder="DEFTER"></th>`;
            html += `<th class="fix-col-4"><input type="text" class="form-control column-search" id="og_search_mahalle" data-col="mahalle" value="${_ogSearchFilters.mahalle || ''}" placeholder="MAHALLE"></th>`;
            html += `<th class="fix-col-5"><input type="text" class="form-control column-search" id="og_search_abone_sayisi" data-col="abone_sayisi" value="${_ogSearchFilters.abone_sayisi || ''}" placeholder="ABONE"></th>`;

            effectiveDonemler.forEach(function (donem, idx) {
                const isAlt = idx % 2 === 1;
                
                // Okuma Tarihi (Search input inside header)
                html += `<th class="sub-header og-sortable-header ${isAlt ? 'do-month-alt' : ''}" data-sort-col="${donem}_tarih">
                    <input type="text" class="form-control column-search text-center mb-1 mx-auto" id="og_search_${donem}_tarih" style="height:22px; width:90%; padding:2px; font-size:10px;" data-col="${donem}_tarih" value="${_ogSearchFilters[donem + '_tarih'] || ''}" placeholder="Ara...">
                    <br>OKUMA TARİHİ${ogSortIcon(donem + '_tarih')}
                </th>`;
                
                // Fark (Numeric filter button)
                const filterKey = donem + '_fark';
                const f = _numericFilters[filterKey];
                const isActive = f && f.operator && (f.operator === 'empty' || f.operator === 'not_empty' || (f.value !== '' && f.value !== null));
                const activeClass = isActive ? 'col-filter-active' : '';
                const dot = isActive ? '<span class="filter-dot"></span>' : '';
                html += `<th class="sub-header og-sortable-header ${_visibleColumns.degisim ? '' : 'ogr-period-end'} ${isAlt ? 'do-month-alt' : ''}" data-sort-col="${filterKey}">
                    <div class="d-flex align-items-center justify-content-center gap-1 mb-1">
                        <button type="button" class="col-filter-btn ${activeClass}" data-filter-col="${filterKey}" title="Sayısal Filtrele">
                            <i class="bx bx-filter-alt"></i>
                        </button>${dot}
                    </div>
                    FARK${ogSortIcon(filterKey)}
                </th>`;

                if (_visibleColumns.degisim) {
                    html += `<th class="sub-header og-sortable-header ogr-period-end ${isAlt ? 'do-month-alt' : ''}">DEĞİŞİM</th>`;
                }
            });
            html += '</tr>';
            html += '</thead>';

            // TBODY
            html += '<tbody>';

            if (filteredData.length === 0) {
                const totalCols = 5 + (donemler.length * 2);
                html += `<tr><td colspan="${totalCols}" class="text-center p-4 text-muted"><i class="bx bx-info-circle me-1"></i>Filtrelere uygun veri bulunamadı.</td></tr>`;
            }

            let rowNum = 0;
            regionOrder.forEach(function (region, regionIdx) {
                const regionColor = _regionColors[regionIdx % _regionColors.length];
                const rows = regionMap[region];

                // Calculate Region Totals (Tab 2)
                let regionAboneSum = 0;
                rows.forEach(function (row) {
                    regionAboneSum += parseInt(row.abone_sayisi) || 0;
                });

                // Bölge başlık satırı
                html += `<tr class="ogr-region-row">`;
                html += `<td colspan="4" class="ogr-region-header text-start" style="background: ${regionColor.header}; color: ${regionColor.text};">`;
                html += `<i class="bx bx-map me-1"></i>${region} <span class="badge bg-white text-dark ms-2" style="font-size:10px;">${rows.length} defter</span>`;
                html += '</td>';
                
                // Master Abone Sayısı Total for Region
                html += `<td class="ogr-region-header text-end" style="background: ${regionColor.header}; color: ${regionColor.text}; font-weight: 800;">${regionAboneSum.toLocaleString('tr-TR')}</td>`;

                // Empty cells for periods (Date and Diff don't sum)
                effectiveDonemler.forEach(function (donem, idx) {
                    const colSpan = _visibleColumns.degisim ? 3 : 2;
                    html += `<td class="ogr-region-header" style="background: ${regionColor.header};" colspan="${colSpan}"></td>`;
                });
                html += '</tr>';

                rows.forEach(function (row) {
                    rowNum++;
                    html += `<tr style="background-color: ${regionColor.bg};">`;
                    html += `<td class="fix-col-1 text-start" style="background: linear-gradient(${regionColor.bg}, ${regionColor.bg}), #ffffff;">${row.ilce_tipi || '-'}</td>`;
                    html += `<td class="fix-col-2 text-start fw-medium" style="background: linear-gradient(${regionColor.bg}, ${regionColor.bg}), #ffffff;">${row.bolge || '-'}</td>`;
                    html += `<td class="fix-col-3 fw-bold" style="background: linear-gradient(${regionColor.bg}, ${regionColor.bg}), #ffffff;">${row.defter}</td>`;
                    html += `<td class="fix-col-4 text-start" style="background: linear-gradient(${regionColor.bg}, ${regionColor.bg}), #ffffff;">${row.mahalle || '-'}</td>`;
                    html += `<td class="fix-col-5" style="background: linear-gradient(${regionColor.bg}, ${regionColor.bg}), #ffffff;">${row.abone_sayisi ? row.abone_sayisi.toLocaleString('tr-TR') : '-'}</td>`;

                    effectiveDonemler.forEach(function (donem, idx) {
                        const isAlt = idx % 2 === 1;
                        const di = row.donemler[donem] || { okuma_tarihi: '', fark: null };
                        const altClass = isAlt ? 'do-month-alt' : '';

                        html += `<td class="${altClass}">${di.okuma_tarihi || ''}</td>`;

                        let farkClass = '';
                        let farkText = '';
                        if (di.fark !== null && di.fark !== undefined) {
                            farkText = di.fark;
                            farkClass = di.fark >= 35 ? 'fark-danger' : 'fark-normal';
                        }
                        html += `<td class="${farkClass} ${_visibleColumns.degisim ? '' : 'ogr-period-end'} ${altClass}">${farkText}</td>`;

                        if (_visibleColumns.degisim) {
                            const prevDonem = effectiveDonemler[idx - 1];
                            const prevDi = prevDonem ? row.donemler[prevDonem] : null;
                            let degText = '-';
                            let degClass = '';
                            if (prevDi && prevDi.fark !== null && di.fark !== null) {
                                const diff = di.fark - prevDi.fark;
                                degText = (diff > 0 ? '+' : '') + diff;
                                if (diff < 0) degClass = 'text-success fw-bold';
                                else if (diff > 0) degClass = 'text-danger fw-bold';
                            }
                            html += `<td class="${degClass} ogr-period-end ${altClass}">${degText}</td>`;
                        }
                    });

                    html += '</tr>';
                });
            });

            html += '</tbody>';
            html += '</table>';

            $('#okumaGunTableWrapper').html(html);
            updateNumericFilterBadges();

            initColumnSortable('okumaGunTable', function() {
                renderOkumaGunTable(_okumaGunData, _okumaGunDonemler, true);
            });
        }

        function updateNumericFilterBadges() {
            const container = $('#okumaGunFilterBadges');
            if (!container.length) return;
            container.empty();

            for (const key in _numericFilters) {
                const f = _numericFilters[key];
                if (!f) continue;

                // Sadece Tab 2 için olanları (fark) göster
                if (!key.endsWith('_fark')) continue;

                const parts = key.split('_');
                const field = parts.pop();
                const donem = parts.join('_');
                const formattedDonem = donem.substring(0, 4) + '/' + donem.substring(4);
                const fieldName = field === 'fark' ? 'FARK' : field.toUpperCase();

                container.append(`
                    <div class="filter-badge">
                        <span class="badge-label">${formattedDonem} ${fieldName}:</span>
                        <span class="badge-value">${f.operator} ${f.value}</span>
                        <button type="button" class="badge-close" data-filter-key="${key}" title="Filtreyi Kaldır">
                            <i class="bx bx-x"></i>
                        </button>
                    </div>
                `);
            }
        }

        // Badge temizleme
        $(document).on('click', '.badge-close', function (e) {
            const key = $(this).data('filter-key');
            if (key) {
                delete _numericFilters[key];
                if ($('#tab-okuma-gun').hasClass('active')) {
                    renderOkumaGunTable(_okumaGunData, _okumaGunDonemler, true);
                } else {
                    renderTable(_tableData, _tableDonemler, true);
                }
            }
        });

        // ======= TAB 3: AYLIK DEFTER ÖZETİ =======
        let _defterOzetData = null;
        let _defterOzetLoaded = false;
        
        // Tab 3 State
        let _doSearchFilters = { bolge: '' };
        let _doNumericFilters = {}; // key: donem_field -> {operator, value}
        let _doSortColumn = null;
        let _doSortDirection = 'asc';
        let _doSearchTimeout;

        // Sekme değiştiğinde Tab 3 verilerini yükle
        $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function (e) {
            if (e.target.id === 'tab-defter-ozet') {
                loadDefterOzet();
            }
        });

        // Rapor Getir butonuna tıklanınca aktif sekmeye göre yükle
        $(document).on('click', '#btnRaporGetir', function () {
            if ($('#tab-defter-ozet').hasClass('active')) {
                _defterOzetLoaded = false;
                loadDefterOzet();
            }
        });

        function loadDefterOzet() {
            const baslangicDonem = $('#baslangicDonem').val().trim();
            const bitisDonem = $('#bitisDonem').val().trim();
            const donemler = $('#filterDonemler').val();
            const bolge = $('#filterBolge').val();
            const defterVal = $('#filterDefter').val();

            if ((!baslangicDonem || !bitisDonem) && (!donemler || donemler.length === 0)) {
                Swal.fire('Uyarı', 'Lütfen en az bir dönem veya aralık seçiniz.', 'warning');
                return;
            }

            // Accordion'u kapat
            var collapseElement = document.getElementById('collapseFilter');
            var collapse = bootstrap.Collapse.getInstance(collapseElement);
            if (collapse) collapse.hide();
            else if (collapseElement.classList.contains('show')) new bootstrap.Collapse(collapseElement, { toggle: false }).hide();

            $('#defterOzetLoadingSection').show();
            $('#defterOzetReportSection').hide();
            $('#defterOzetSummaryCards').hide();
            $('#defterOzetActions').hide();

            $.ajax({
                url: 'views/puantaj/api.php',
                type: 'GET',
                data: {
                    action: 'defter-ozet-rapor',
                    baslangic_donem: baslangicDonem,
                    bitis_donem: bitisDonem,
                    donemler: donemler,
                    bolge: bolge,
                    defter: defterVal
                },
                dataType: 'json',
                success: function (response) {
                    $('#defterOzetLoadingSection').hide();

                    if (response.status === 'success') {
                        _defterOzetData = response;
                        _defterOzetLoaded = true;

                        // Reset filters on new data load (Optional, or keep them)
                        // _doNumericFilters = {};
                        // _doSearchFilters = { bolge: '' };

                        // Özet kartlarını güncelle
                        $('#defterOzetTotalDefter').text((response.summary.toplam_defter || 0).toLocaleString('tr-TR'));
                        $('#defterOzetTotalBolge').text((response.summary.toplam_bolge || 0).toLocaleString('tr-TR'));
                        $('#defterOzetTotalDonem').text((response.summary.donem_sayisi || 0).toLocaleString('tr-TR'));

                        renderDefterOzetTable(response, true);
                        $('#defterOzetSummaryCards').fadeIn(300);
                        $('#defterOzetActions').fadeIn(300);
                        $('#defterOzetReportSection').fadeIn(300);
                    } else {
                        Swal.fire('Hata', response.message || 'Rapor oluşturulurken bir hata oluştu.', 'error');
                    }
                },
                error: function () {
                    $('#defterOzetLoadingSection').hide();
                    Swal.fire('Hata', 'Sunucuyla iletişim kurulamadı.', 'error');
                }
            });
        }

        function renderDefterOzetTable(data, resetScroll) {
            const donemler = data.donemler;
            const genel = data.genel;
            const bolgeData = data.bolge;

            if (!donemler || donemler.length === 0) {
                $('#defterOzetTableWrapper').html('<div class="text-center p-5 text-muted"><i class="bx bx-search-alt fs-1 d-block mb-2"></i>Veri bulunamadı.</div>');
                return;
            }

            // === FILTRELEME MANTIGI ===
            let filteredBolgeNames = Object.keys(bolgeData).filter(function(bName) {
                // 1. Bolge Ismi Ara
                if (_doSearchFilters.bolge && !bName.toLowerCase().includes(_doSearchFilters.bolge.toLowerCase())) {
                    return false;
                }

                // 2. Sayisal Filtreler
                for (let fKey in _doNumericFilters) {
                    const filter = _doNumericFilters[fKey];
                    if (!filter || !filter.operator) continue;
                    if (filter.operator !== 'empty' && filter.operator !== 'not_empty' && (filter.value === '' || filter.value === null)) continue;

                    const parts = fKey.split('_');
                    const field = parts.pop(); // toplam, okunan, okunmayan, oran
                    const donem = parts.join('_');

                    const bStat = (bolgeData[bName] && bolgeData[bName][donem]) || { toplam_defter: 0, okunan_defter: 0, okunmayan_defter: 0, oran: 0 };
                    let rowVal = 0;
                    if (field === 'toplam') rowVal = bStat.toplam_defter;
                    else if (field === 'okunan') rowVal = bStat.okunan_defter;
                    else if (field === 'okunmayan') rowVal = bStat.okunmayan_defter;
                    else if (field === 'oran') rowVal = bStat.oran;

                    if (filter.operator === 'empty') {
                        if (rowVal !== 0 && rowVal !== '' && rowVal !== null && rowVal !== undefined) return false;
                    } else if (filter.operator === 'not_empty') {
                        if (rowVal === 0 || rowVal === '' || rowVal === null || rowVal === undefined) return false;
                    } else {
                        const fVal = parseFloat(filter.value);
                        const rVal = parseFloat(rowVal);
                        if (isNaN(fVal) || isNaN(rVal)) continue;

                        let match = false;
                        switch (filter.operator) {
                            case '>': match = rVal > fVal; break;
                            case '<': match = rVal < fVal; break;
                            case '>=': match = rVal >= fVal; break;
                            case '<=': match = rVal <= fVal; break;
                            case '=': match = rVal === fVal; break;
                            default: match = true;
                        }
                        if (!match) return false;
                    }
                }
                return true;
            });

            // === SIRALAMA MANTIGI (Opsiyonel, simdilik ksort gibi) ===
            filteredBolgeNames.sort();

            let html = '<table class="table table-bordered table-sm mb-0" id="defterOzetTable">';

            // ======= THEAD =======
            html += '<thead>';

            // Apply Column Order if exists
            let effectiveDonemler = [...donemler];
            if (_columnOrder && _columnOrder.length > 0) {
                effectiveDonemler = _columnOrder.filter(d => donemler.includes(d));
                donemler.forEach(d => {
                    if (!effectiveDonemler.includes(d)) effectiveDonemler.push(d);
                });
            }

            if (_viewMode === 'period') {
                // Row 1: Basliklar (Months)
                html += '<tr class="main-headers-row">';
                html += '<th class="fix-col-bolge" colspan="2">BÖLGE / TÜR</th>';
                effectiveDonemler.forEach(function (donem, idx) {
                    const isAlt = idx % 2 === 1;
                    const formatted = String(donem).substring(0, 4) + '/' + String(donem).substring(4);
                    const colSpan = _visibleColumns.degisim ? 5 : 4;
                    html += `<th colspan="${colSpan}" class="period-header do-period-end draggable-header ${isAlt ? 'do-month-alt' : ''}" data-donem="${donem}">
                        <i class="bx bx-grid-vertical drag-indicator"></i>${formatted}
                    </th>`;
                });
                html += '</tr>';

                // Row 2: Search + Sub-headers
                html += '<tr class="search-row">';
                html += '<th class="fix-col-bolge"><input type="text" class="form-control do-column-search" id="do_search_bolge" placeholder="Bölge Ara..." value="' + (_doSearchFilters.bolge || '') + '"></th>';
                html += '<th style="width: 30px; font-size: 8px; font-weight: 800; color: #94a3b8; background: #f8f9fa; vertical-align: middle; text-align: center;">TÜR</th>';
                
                effectiveDonemler.forEach(function (donem, idx) {
                    const isAlt = idx % 2 === 1;
                    const fields = ['toplam', 'okunan', 'okunmayan', 'oran'];
                    const labels = ['TOPLAM', 'OKUNAN', 'KALAN', 'BAŞARI %'];

                    fields.forEach(function(f, fIdx) {
                        const fKey = donem + '_' + f;
                        const isActive = _doNumericFilters[fKey] && _doNumericFilters[fKey].value !== '';
                        const activeClass = isActive ? 'col-filter-active' : '';
                        const dot = isActive ? '<span class="filter-dot"></span>' : '';
                        const isLastFieldWithoutDeg = !_visibleColumns.degisim && fIdx === 3;
                        const altClass = isAlt ? 'do-month-alt' : '';

                        html += `<th class="sub-header ${isLastFieldWithoutDeg ? 'do-period-end' : ''} ${altClass}">`;
                        html += '<div class="d-flex align-items-center justify-content-center gap-1 mb-1">';
                        html += `<button type="button" class="col-filter-btn ${activeClass}" data-do-filter-col="${fKey}" title="${labels[fIdx]} Filtrele">`;
                        html += '<i class="bx bx-filter-alt" style="font-size:10px;"></i>';
                        html += '</button>' + dot;
                        html += '</div>';
                        html += '<div style="font-size:9px;">' + labels[fIdx] + '</div>';
                        html += '</th>';
                    });
                });
                html += '</tr>';
            } else {
                // Row 1: Types (TOPLAM, OKUNAN, KALAN, BAŞARI %)
                html += '<tr class="main-headers-row">';
                html += '<th class="fix-col-bolge" colspan="2">BÖLGE / TÜR</th>';
                const typeLabels = ['DEFTER TOPLAM', 'DEFTER OKUNAN', 'DEFTER KALAN', 'BAŞARI ORANI %'];
                const typeColors = ['#eff6ff', '#ecfdf5', '#fef2f2', '#fffbeb'];
                const textColors = ['#1e40af', '#065f46', '#991b1b', '#92400e'];

                typeLabels.forEach((label, tIdx) => {
                    html += `<th colspan="${effectiveDonemler.length}" class="period-header" style="background: ${typeColors[tIdx]}; color: ${textColors[tIdx]};">${label}</th>`;
                });
                html += '</tr>';

                // Row 2: Search + Months
                html += '<tr class="search-row">';
                html += '<th class="fix-col-bolge"><input type="text" class="form-control do-column-search" id="do_search_bolge" placeholder="Bölge Ara..." value="' + (_doSearchFilters.bolge || '') + '"></th>';
                html += '<th style="width: 30px; font-size: 8px; font-weight: 800; color: #94a3b8; background: #f8f9fa; vertical-align: middle; text-align: center;">TÜR</th>';

                ['toplam', 'okunan', 'okunmayan', 'oran'].forEach(type => {
                    effectiveDonemler.forEach(function (donem, idx) {
                        const isAlt = idx % 2 === 1;
                        const fKey = donem + '_' + type;
                        const formatted = String(donem).substring(0, 4) + '/' + String(donem).substring(4);
                        const isActive = _doNumericFilters[fKey] && _doNumericFilters[fKey].value !== '';
                        const activeClass = isActive ? 'col-filter-active' : '';
                        const dot = isActive ? '<span class="filter-dot"></span>' : '';
                        const altClass = isAlt ? 'do-month-alt' : '';

                        html += `<th class="sub-header ${altClass}">`;
                        html += '<div class="d-flex align-items-center justify-content-center gap-1 mb-1">';
                        html += `<button type="button" class="col-filter-btn ${activeClass}" data-do-filter-col="${fKey}">`;
                        html += '<i class="bx bx-filter-alt" style="font-size:10px;"></i>';
                        html += '</button>' + dot;
                        html += '</div>';
                        html += '<div style="font-size:9px;">' + formatted + '</div>';
                        html += '</th>';
                    });
                });
                html += '</tr>';
            }
            html += '</thead>';

            // ======= TBODY =======
            html += '<tbody>';

            if (filteredBolgeNames.length === 0) {
                const totalCols = 2 + (donemler.length * 4);
                html += '<tr><td colspan="' + totalCols + '" class="text-center p-4 text-muted">Filtrelere uygun bölge bulunamadı.</td></tr>';
            } else {
                // GENEL TOPLAM SATIRI
                html += '<tr class="do-genel-row">';
                html += '<td rowspan="2" class="fix-col-bolge fw-bold" style="font-size: 13px; vertical-align: middle; background: #fff; border-right: none;"><i class="bx bx-globe me-1 text-primary"></i>GENEL TOPLAM</td>';
                html += '<td style="vertical-align: middle; background: #fff; text-align: center; border-left: none;" title="Defter Bazlı Veriler"><i class="bx bx-book-open text-muted fs-5"></i></td>';
                
            if (_viewMode === 'period') {
                effectiveDonemler.forEach(function (donem, idx) {
                    const isAlt = idx % 2 === 1;
                    const d = String(donem);
                    const g = genel[d] || { toplam_defter: 0, okunan_defter: 0, okunmayan_defter: 0, oran: 0, sub_toplam: 0, sub_okunan: 0, sub_kalan: 0, sub_oran: 0 };
                    const oranClass = g.oran >= 80 ? 'do-oran-high' : (g.oran >= 50 ? 'do-oran-medium' : 'do-oran-low');
                    const altClass = isAlt ? 'do-month-alt' : '';

                    html += `<td class="${altClass}"><span class="do-badge-toplam clickable no-upgrade" data-type="toplam_detay" data-donem="${d}" data-bolge="__GENEL__" title="Tıklayın: Toplam defterleri görün">${g.toplam_defter}</span></td>`;
                    html += `<td class="${altClass}"><span class="do-badge-okunan clickable no-upgrade" data-type="okunan_detay" data-donem="${d}" data-bolge="__GENEL__" title="Tıklayın: Okunan defterleri görün">${g.okunan_defter}</span></td>`;

                    if (g.okunmayan_defter > 0) {
                        html += `<td class="${altClass}"><span class="do-badge-okunmayan clickable no-upgrade" data-type="okunmayan_detay" data-donem="${d}" data-bolge="__GENEL__" title="Tıklayın: Okunmayan defterleri görün">${g.okunmayan_defter}</span></td>`;
                    } else {
                        html += `<td class="${altClass}"><span class="do-badge-okunmayan zero no-upgrade">${g.okunmayan_defter}</span></td>`;
                    }

                    html += `<td class="do-oran-cell ${_visibleColumns.degisim ? '' : 'do-period-end'} ${altClass}">`;
                    html += `<span class="do-badge-oran ${oranClass}" style="padding: 2px 8px; font-size: 13px;">${g.oran}%</span>`;
                    html += `</td>`;

                    if (_visibleColumns.degisim) {
                        const prevDonem = effectiveDonemler[idx - 1];
                        const prevG = prevDonem ? (genel[String(prevDonem)] || { okunan_defter: 0 }) : null;
                        let degVal = 0;
                        if (prevG && prevG.okunan_defter > 0) {
                            degVal = ((g.okunan_defter - prevG.okunan_defter) / prevG.okunan_defter) * 100;
                        }
                        const degStr = prevDonem ? (degVal > 0 ? '+' : '') + degVal.toFixed(1) + '%' : '-';
                        const degClass = degVal > 0 ? 'text-success fw-bold' : (degVal < 0 ? 'text-danger fw-bold' : '');
                        html += `<td class="do-period-end ${altClass} text-center"><span class="${degClass}" style="font-size: 11.5px;">${degStr}</span></td>`;
                    }
                });
            } else {
                ['toplam', 'okunan', 'okunmayan', 'oran'].forEach(type => {
                    effectiveDonemler.forEach(function (donem, idx) {
                        const isAlt = idx % 2 === 1;
                        const d = String(donem);
                        const g = genel[d] || { toplam_defter: 0, okunan_defter: 0, okunmayan_defter: 0, oran: 0 };
                        const altClass = isAlt ? 'do-month-alt' : '';
                        if (type === 'toplam') html += `<td class="${altClass}"><span class="do-badge-toplam clickable no-upgrade" data-type="toplam_detay" data-donem="${d}" data-bolge="__GENEL__">${g.toplam_defter}</span></td>`;
                        else if (type === 'okunan') html += `<td class="${altClass}"><span class="do-badge-okunan clickable no-upgrade" data-type="okunan_detay" data-donem="${d}" data-bolge="__GENEL__">${g.okunan_defter}</span></td>`;
                        else if (type === 'okunmayan') html += `<td class="${altClass}"><span class="do-badge-okunmayan ${g.okunmayan_defter > 0 ? 'clickable' : 'zero'} no-upgrade" data-type="okunmayan_detay" data-donem="${d}" data-bolge="__GENEL__">${g.okunmayan_defter}</span></td>`;
                        else if (type === 'oran') {
                            const oranClass = g.oran >= 80 ? 'do-oran-high' : (g.oran >= 50 ? 'do-oran-medium' : 'do-oran-low');
                            html += `<td class="do-oran-cell ${altClass}"><span class="do-badge-oran ${oranClass}" style="padding: 2px 8px;">${g.oran}%</span></td>`;
                        }
                    });
                });
            }
                html += '</tr>';

                // GENEL TOPLAM ABONE SATIRI
                html += '<tr class="do-sub-row">';
                html += '<td style="vertical-align: middle; text-align: center; border-left: none; background: rgba(var(--bs-primary-rgb), 0.01);" title="Abone Bazlı Veriler"><i class="bx bx-user text-muted fs-5"></i></td>';
                
            effectiveDonemler.forEach(function (donem, idx) {
                const isAlt = idx % 2 === 1;
                const d = String(donem);
                const g = genel[d] || { sub_toplam: 0, sub_okunan: 0, sub_kalan: 0, sub_oran: 0 };
                const altClass = isAlt ? 'do-month-alt' : '';

                html += `<td class="${altClass}"><span class="do-badge-sub do-badge-sub-toplam">${(g.sub_toplam || 0).toLocaleString('tr-TR')}</span></td>`;
                html += `<td class="${altClass}"><span class="do-badge-sub do-badge-sub-okunan">${(g.sub_okunan || 0).toLocaleString('tr-TR')}</span></td>`;
                html += `<td class="${altClass}"><span class="do-badge-sub do-badge-sub-kalan">${(g.sub_kalan || 0).toLocaleString('tr-TR')}</span></td>`;
                
                let subOranClassGenel = g.sub_oran >= 80 ? 'text-success' : (g.sub_oran >= 50 ? 'text-warning' : 'text-danger');
                html += `<td class="do-oran-cell ${_visibleColumns.degisim ? '' : 'do-period-end'} ${altClass}"><span class="${subOranClassGenel} fw-bold" style="font-size: 11.5px;">${g.sub_oran}%</span></td>`;
                
                if (_visibleColumns.degisim) {
                    const prevDonem = effectiveDonemler[idx - 1];
                    const prevG = prevDonem ? (genel[String(prevDonem)] || { sub_okunan: 0 }) : null;
                    let degVal = 0;
                    if (prevG && prevG.sub_okunan > 0) {
                        degVal = ((g.sub_okunan - prevG.sub_okunan) / prevG.sub_okunan) * 100;
                    }
                    const degStr = prevDonem ? (degVal > 0 ? '+' : '') + degVal.toFixed(1) + '%' : '-';
                    const degClass = degVal > 0 ? 'text-success fw-bold' : (degVal < 0 ? 'text-danger fw-bold' : '');
                    html += `<td class="do-period-end ${altClass} text-center"><span class="${degClass}" style="font-size: 11.5px;">${degStr}</span></td>`;
                }
            });
                html += '</tr>';

                // BÖLGE SATIRLARI
                let regionIdx = 0;
                filteredBolgeNames.forEach(function (bName) {
                    const regionColor = _regionColors[regionIdx % _regionColors.length];
                    regionIdx++;

                    html += '<tr class="do-bolge-row">';
                    html += '<td rowspan="2" class="fix-col-bolge fw-semibold text-start" style="background: linear-gradient(' + regionColor.bg + ', ' + regionColor.bg + '), #ffffff; vertical-align: middle; border-left: 4px solid ' + regionColor.text + '; border-right: none;">';
                    html += bName;
                    html += '</td>';
                    html += '<td style="vertical-align: middle; background: linear-gradient(' + regionColor.bg + ', ' + regionColor.bg + '), #ffffff; text-align: center; border-left: none;" title="Defter Verileri"><i class="bx bx-book-open text-muted fs-6"></i></td>';

                    effectiveDonemler.forEach(function (donem, idx) {
                        const isAlt = idx % 2 === 1;
                        const d = String(donem);
                        const bStat = (bolgeData[bName] && bolgeData[bName][d]) || { toplam_defter: 0, okunan_defter: 0, okunmayan_defter: 0, oran: 0 };
                        const oranClass = bStat.oran >= 80 ? 'do-oran-high' : (bStat.oran >= 50 ? 'do-oran-medium' : 'do-oran-low');
                        const altClass = isAlt ? 'do-month-alt' : '';

                        html += `<td style="background: ${regionColor.bg};" class="${altClass}"><span class="do-badge-toplam clickable no-upgrade" data-type="toplam_detay" data-donem="${d}" data-bolge="${bName}" title="Tıklayın: ${bName} toplam defterleri">${bStat.toplam_defter}</span></td>`;
                        html += `<td style="background: ${regionColor.bg};" class="${altClass}"><span class="do-badge-okunan clickable no-upgrade" data-type="okunan_detay" data-donem="${d}" data-bolge="${bName}" title="Tıklayın: ${bName} okunan defterleri">${bStat.okunan_defter}</span></td>`;

                        if (bStat.okunmayan_defter > 0) {
                            html += `<td style="background: ${regionColor.bg};" class="${altClass}"><span class="do-badge-okunmayan clickable no-upgrade" data-type="okunmayan_detay" data-donem="${d}" data-bolge="${bName}" title="Tıklayın: ${bName} okunmayan defterleri">${bStat.okunmayan_defter}</span></td>`;
                        } else {
                            html += `<td style="background: ${regionColor.bg};" class="${altClass}"><span class="do-badge-okunmayan zero no-upgrade">${bStat.okunmayan_defter}</span></td>`;
                        }

                        html += `<td class="do-oran-cell ${_visibleColumns.degisim ? '' : 'do-period-end'} ${altClass}" style="background: ${regionColor.bg};">`;
                        html += `<span class="do-badge-oran ${oranClass}" style="padding: 2px 8px; font-size: 13px;">${bStat.oran}%</span>`;
                        html += `</td>`;

                        if (_visibleColumns.degisim) {
                            const prevDonem = effectiveDonemler[idx - 1];
                            const prevB = prevDonem ? ((bolgeData[bName] && bolgeData[bName][String(prevDonem)]) || { okunan_defter: 0 }) : null;
                            let degVal = 0;
                            if (prevB && prevB.okunan_defter > 0) {
                                degVal = ((bStat.okunan_defter - prevB.okunan_defter) / prevB.okunan_defter) * 100;
                            }
                            const degStr = prevDonem ? (degVal > 0 ? '+' : '') + degVal.toFixed(1) + '%' : '-';
                            const degClass = degVal > 0 ? 'text-success fw-bold' : (degVal < 0 ? 'text-danger fw-bold' : '');
                            html += `<td class="do-period-end ${altClass} text-center" style="background: ${regionColor.bg};"><span class="${degClass}" style="font-size: 11.5px;">${degStr}</span></td>`;
                        }
                    });
                    html += '</tr>';

                    // BÖLGE ABONE SATIRI
                    html += '<tr class="do-sub-row">';
                    html += '<td style="vertical-align: middle; text-align: center; border-left: none; background: rgba(var(--bs-primary-rgb), 0.005);" title="Abone Verileri"><i class="bx bx-user text-muted fs-6"></i></td>';
                    
                    effectiveDonemler.forEach(function (donem, idx) {
                        const isAlt = idx % 2 === 1;
                        const d = String(donem);
                        const bStat = (bolgeData[bName] && bolgeData[bName][d]) || { sub_toplam: 0, sub_okunan: 0, sub_kalan: 0, sub_oran: 0 };
                        const altClass = isAlt ? 'do-month-alt' : '';

                        html += `<td class="${altClass}"><span class="do-badge-sub do-badge-sub-toplam">${(bStat.sub_toplam || 0).toLocaleString('tr-TR')}</span></td>`;
                        html += `<td class="${altClass}"><span class="do-badge-sub do-badge-sub-okunan">${(bStat.sub_okunan || 0).toLocaleString('tr-TR')}</span></td>`;
                        html += `<td class="${altClass}"><span class="do-badge-sub do-badge-sub-kalan">${(bStat.sub_kalan || 0).toLocaleString('tr-TR')}</span></td>`;
                        
                        let subOranClass = bStat.sub_oran >= 80 ? 'text-success' : (bStat.sub_oran >= 50 ? 'text-warning' : 'text-danger');
                        html += `<td class="do-oran-cell ${_visibleColumns.degisim ? '' : 'do-period-end'} ${altClass}"><span class="${subOranClass} fw-bold" style="font-size: 11.5px;">${bStat.sub_oran}%</span></td>`;
                        
                        if (_visibleColumns.degisim) {
                            const prevDonem = effectiveDonemler[idx - 1];
                            const prevB = prevDonem ? ((bolgeData[bName] && bolgeData[bName][String(prevDonem)]) || { sub_okunan: 0 }) : null;
                            let degVal = 0;
                            if (prevB && prevB.sub_okunan > 0) {
                                degVal = ((bStat.sub_okunan - prevB.sub_okunan) / prevB.sub_okunan) * 100;
                            }
                            const degStr = prevDonem ? (degVal > 0 ? '+' : '') + degVal.toFixed(1) + '%' : '-';
                            const degClass = degVal > 0 ? 'text-success fw-bold' : (degVal < 0 ? 'text-danger fw-bold' : '');
                            html += `<td class="do-period-end ${altClass} text-center"><span class="${degClass}" style="font-size: 11.5px;">${degStr}</span></td>`;
                        }
                    });
                    html += '</tr>';
                });
            }

            html += '</tbody>';
            html += '</table>';

            $('#defterOzetTableWrapper').html(html);
            if (resetScroll) $('#defterOzetTableWrapper').scrollTop(0);

            initColumnSortable('defterOzetTable', function() {
                renderDefterOzetTable(_defterOzetData, false);
            });
        }

        // ======= TAB 3 OLAYLARI (Arama ve Filtreleme) =======
        
        // 1. Bolge Arama (Input Handler)
        $(document).on('input', '#defterOzetTable .do-column-search', function () {
            const val = $(this).val();
            const id = $(this).attr('id');
            const pos = this.selectionStart;
            _doSearchFilters.bolge = val;
            
            clearTimeout(_doSearchTimeout);
            _doSearchTimeout = setTimeout(function () {
                if (_defterOzetData) renderDefterOzetTable(_defterOzetData);
                if (id) {
                    setTimeout(() => {
                        const input = document.getElementById(id);
                        if (input) {
                            input.focus();
                            input.setSelectionRange(pos, pos);
                        }
                    }, 0);
                }
            }, 300);
        });

        // 2. Sayisal Filtre Popu'unu Ac - (Global handler handles this now)
        
        // ======= DEFTER DETAY MODALI (Sıralama Destekli) =======
        let _modalDataList = [];
        let _modalDataType = '';
        let _modalColTitle = '';
        let _modalBadgeLabel = '';
        let _modalSortCol = 'bolge';
        let _modalSortDir = 'asc';
        let _modalContext = null;
        let _modalStatusFilter = 'all';

        function normalizeModalSearchText(value) {
            return String(value || '').toLocaleLowerCase('tr-TR');
        }

        function getModalItemStatus(item) {
            return (parseInt(item.okunan) || 0) > 0 ? 'okunan' : 'okunmayan';
        }

        function compareModalValues(v1, v2, dir) {
            const isNumeric = typeof v1 === 'number' && typeof v2 === 'number';
            if (isNumeric) {
                return dir === 'asc' ? v1 - v2 : v2 - v1;
            }

            const value1 = String(v1 || '');
            const value2 = String(v2 || '');
            return dir === 'asc'
                ? value1.localeCompare(value2, 'tr', { numeric: true, sensitivity: 'base' })
                : value2.localeCompare(value1, 'tr', { numeric: true, sensitivity: 'base' });
        }

        function setModalFilterCardState() {
            $('.modal-filter-card').removeClass('active');
            $('.modal-filter-card[data-status="' + (_modalStatusFilter || 'all') + '"]').addClass('active');
        }

        function updateModalSummaryCards(stats) {
            $('#modalStatDefterCount').text((stats.totalBooks || 0).toLocaleString('tr-TR'));
            $('#modalStatReadAbone').text((stats.totalRead || 0).toLocaleString('tr-TR'));
            $('#modalStatUnreadAbone').text((stats.totalUnread || 0).toLocaleString('tr-TR'));
            $('#modalStatReadDefter').text((stats.readBooks || 0).toLocaleString('tr-TR'));
            $('#modalStatUnreadDefter').text((stats.unreadBooks || 0).toLocaleString('tr-TR'));
            setModalFilterCardState();
        }

        function resetModalFilters(context) {
            _modalContext = context;
            _modalStatusFilter = 'all';
            $('#modalListSearch').val('');
            setModalFilterCardState();
        }

        function applyModalStatusFilter(list) {
            if (_modalStatusFilter !== 'okunan' && _modalStatusFilter !== 'okunmayan') {
                return list;
            }

            return list.filter(function (item) {
                return getModalItemStatus(item) === _modalStatusFilter;
            });
        }

        function getModalGroupSortValue(groupName, group) {
            switch (_modalSortCol) {
                case 'abone':
                case 'toplam':
                    return group.sumToplam;
                case 'okunan':
                    return group.sumOkunan;
                case 'kalan':
                    return group.sumKalan;
                case 'oran':
                    return group.sumToplam > 0 ? (group.sumOkunan / group.sumToplam) * 100 : 0;
                case 'durum':
                    return group.items.filter(function (item) {
                        return getModalItemStatus(item) === 'okunan';
                    }).length;
                case 'bolge':
                default:
                    return groupName;
            }
        }

        function getModalItemSortValue(item) {
            const itemTotal = parseInt(item.abone_sayisi) || 0;
            const itemRead = parseInt(item.okunan) || 0;
            const itemKalan = parseInt(item.okunmayan) || 0;

            switch (_modalSortCol) {
                case 'defter':
                    return item.defter || '';
                case 'mahalle':
                    return item.mahalle || '';
                case 'abone':
                case 'toplam':
                    return itemTotal;
                case 'okunan':
                    return itemRead;
                case 'kalan':
                    return itemKalan;
                case 'oran':
                    return itemTotal > 0 ? (itemRead / itemTotal) * 100 : 0;
                case 'durum':
                    return getModalItemStatus(item) === 'okunan' ? 1 : 0;
                case 'bolge':
                    return item.bolge || '';
                default:
                    return item.defter || '';
            }
        }


        function renderDefterModalTable() {
            const searchText = normalizeModalSearchText($('#modalListSearch').val());
            let baseList = [..._modalDataList];

            if (searchText) {
                baseList = baseList.filter(function (d) {
                    return normalizeModalSearchText(d.bolge).includes(searchText) ||
                        normalizeModalSearchText(d.defter).includes(searchText) ||
                        normalizeModalSearchText(d.mahalle).includes(searchText);
                });
            }

            let totalAbone = 0;
            let totalRead = 0;
            let totalUnread = 0;
            let readBooks = 0;
            let unreadBooks = 0;

            baseList.forEach(function (d) {
                totalAbone += (parseInt(d.abone_sayisi) || 0);
                totalRead += (parseInt(d.okunan) || 0);
                totalUnread += (parseInt(d.okunmayan) || 0);
                if (getModalItemStatus(d) === 'okunan') readBooks++;
                else unreadBooks++;
            });

            updateModalSummaryCards({
                totalBooks: baseList.length,
                totalRead: totalRead,
                totalUnread: totalUnread,
                readBooks: readBooks,
                unreadBooks: unreadBooks
            });

            const defterList = applyModalStatusFilter(baseList);
            if (defterList.length === 0) {
                $('#modalDefterListBody').html('<div class="text-center p-5 text-muted bg-white border rounded-3 mt-3"><i class="bx bx-search-alt fs-1 d-block mb-3 opacity-25"></i>Aradığınız kriterlere uygun defter bulunamadı.</div>');
                return;
            }

            // Group data
            const grouped = {};
            defterList.forEach(function (d) {
                const b = d.bolge || 'TANIMSIZ';
                if (!grouped[b]) grouped[b] = { items: [], sumToplam: 0, sumOkunan: 0, sumKalan: 0 };
                
                grouped[b].items.push(d);
                grouped[b].sumToplam += (parseInt(d.abone_sayisi) || 0);
                grouped[b].sumOkunan += (parseInt(d.okunan) || 0);
                grouped[b].sumKalan += (parseInt(d.okunmayan) || 0);
            });

            // Sort groups
            let groupedKeys = Object.keys(grouped);
            groupedKeys.sort((a, b) => {
                return compareModalValues(
                    getModalGroupSortValue(a, grouped[a]),
                    getModalGroupSortValue(b, grouped[b]),
                    _modalSortDir
                );
            });

            // Sort items in groups
            groupedKeys.forEach(b => {
                grouped[b].items.sort((a, b) => {
                    return compareModalValues(getModalItemSortValue(a), getModalItemSortValue(b), _modalSortDir);
                });
            });

            const sortIcon = function (col) {
                if (_modalSortCol !== col) return 'bx-sort';
                return _modalSortDir === 'asc' ? 'bx-sort-up' : 'bx-sort-down';
            };

            let modalHtml = '';
            modalHtml += '<div class="table-responsive bg-white border rounded-3 shadow-sm mt-3" style="max-height: 500px; overflow: auto;">';
            modalHtml += '<table class="table table-sm table-hover mb-0 align-middle" id="okunmayanDefterTable">';
            modalHtml += '<thead class="bg-light sticky-top"><tr>';
            modalHtml += '<th class="ps-3" style="width: 50px;">#</th>';
            
            const cols = [
                { id: 'bolge', label: 'BÖLGE' },
                { id: 'defter', label: 'DEFTER' },
                { id: 'mahalle', label: 'MAHALLE' },
                { id: 'toplam', label: 'TOPLAM ABONE' },
                { id: 'okunan', label: 'OKUNAN' },
                { id: 'kalan', label: 'KALAN' },
                { id: 'oran', label: 'ORAN %' },
                { id: 'durum', label: 'DURUM' }
            ];

            cols.forEach(c => {
                const isActive = _modalSortCol === c.id;
                const isNumericLike = ['toplam', 'okunan', 'kalan', 'oran', 'durum'].includes(c.id);
                modalHtml += `<th class="sortable-header ${isActive ? 'active' : ''} ${isNumericLike ? 'text-end' : ''}" data-sort="${c.id}">${c.label} <i class="bx ${sortIcon(c.id)} sort-icon"></i></th>`;
            });
            modalHtml += '</tr></thead><tbody>';

            let sira = 0;
            groupedKeys.forEach(function (bName) {
                const group = grouped[bName];
                const items = group.items;

                // Bölge header row
                modalHtml += `<tr class="bg-primary-subtle" style="position: sticky; top: 31px; z-index: 10;">
                    <td colspan="4" class="ps-3 fw-bold py-2"><i class="bx bx-map me-1 text-primary"></i>${bName} <span class="badge bg-white text-dark border ms-2 fw-normal">${items.length} Defter</span></td>
                    <td class="text-end fw-bold py-2">${group.sumToplam.toLocaleString('tr-TR')}</td>
                    <td class="text-end fw-bold text-success py-2">${group.sumOkunan.toLocaleString('tr-TR')}</td>
                    <td class="text-end fw-bold text-danger py-2">${group.sumKalan.toLocaleString('tr-TR')}</td>
                    <td colspan="2" class="text-end pe-3 py-2">
                        <span class="badge bg-white text-primary border">${(group.sumToplam > 0 ? (group.sumOkunan/group.sumToplam*100).toFixed(1) : 0)}%</span>
                    </td>
                </tr>`;

                items.forEach(function (d) {
                    sira++;
                    const itemTotal = (parseInt(d.abone_sayisi) || 0);
                    const itemRead = (parseInt(d.okunan) || 0);
                    const itemKalan = (parseInt(d.okunmayan) || 0);
                    const itemOran = itemTotal > 0 ? ((itemRead/itemTotal)*100).toFixed(1) : '0.0';
                    const isOkunan = itemRead > 0;
                    
                    const statusBadge = isOkunan ? 
                        '<span class="badge bg-success-subtle text-success px-2 py-1"><i class="bx bx-check me-1"></i>Okundu</span>' : 
                        '<span class="badge bg-danger-subtle text-danger px-2 py-1"><i class="bx bx-x me-1"></i>Bekliyor</span>';

                    modalHtml += `<tr>
                        <td class="text-muted small ps-3">${sira}</td>
                        <td class="text-muted small">${d.bolge || ''}</td>
                        <td><span class="badge bg-primary-subtle text-primary fw-bold" style="font-size: 0.85rem;">${d.defter}</span></td>
                        <td class="small">${d.mahalle || ''}</td>
                        <td class="text-end fw-semibold">${itemTotal.toLocaleString('tr-TR')}</td>
                        <td class="text-end text-success fw-bold">${itemRead.toLocaleString('tr-TR')}</td>
                        <td class="text-end text-danger fw-bold">${itemKalan.toLocaleString('tr-TR')}</td>
                        <td class="text-end text-dark fw-bold">${itemOran}%</td>
                        <td class="text-end pe-3">${statusBadge}</td>
                    </tr>`;
                });
            });

            modalHtml += '</tbody></table></div>';
            $('#modalDefterListBody').html(modalHtml);
        }

        // Modal Header Click Listener for Sorting
        $(document).on('click', '#modalDefterListBody .sortable-header', function() {
            const col = $(this).data('sort');
            if (_modalSortCol === col) {
                _modalSortDir = (_modalSortDir === 'asc' ? 'desc' : 'asc');
            } else {
                _modalSortCol = col;
                _modalSortDir = 'asc';
                // Değer bazlılarda desc başlasın daha mantıklı (büyükten küçüğe)
                if (['abone', 'toplam', 'okunan', 'kalan', 'oran'].includes(col)) _modalSortDir = 'desc';
            }
            renderDefterModalTable();
        });



        // ======= BADGE CLICK HANDLER (Dışarıda, tek sefer bağlanır) =======
        $(document).on('click', '.do-badge-toplam.clickable, .do-badge-okunan.clickable, .do-badge-okunmayan.clickable', function (e) {
            e.stopPropagation();
            const $el = $(this);
            const donem = $el.attr('data-donem');
            const bolge = $el.attr('data-bolge');
            const type = $el.attr('data-type'); // toplam_detay, okunan_detay, okunmayan_detay

            if (!donem || !_defterOzetData) {
                console.warn('Defter özet click: donem veya data yok', donem, _defterOzetData);
                return;
            }

            // Başlık belirleme
            let typeTitle = 'Defterler';
            let titleIcon = 'bx-book';
            let titleBg = 'linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%)';

            if (type === 'okunan_detay') {
                typeTitle = 'Okunan Defterler';
                titleIcon = 'bx-check-double';
                titleBg = 'linear-gradient(135deg, #10b981 0%, #047857 100%)';
            } else if (type === 'okunmayan_detay') {
                typeTitle = 'Okunmayan Defterler';
                titleIcon = 'bx-x-circle';
                titleBg = 'linear-gradient(135deg, #f43f5e 0%, #e11d48 100%)';
            } else if (type === 'toplam_detay') {
                typeTitle = 'Toplam Defterler';
                titleIcon = 'bx-list-ul';
                titleBg = 'linear-gradient(135deg, #64748b 0%, #334155 100%)';
            }

            const formatted = String(donem).substring(0, 4) + '/' + String(donem).substring(4);
            let defterList = [];

            const details = _defterOzetData[type] || {};
            const donemDetails = details[donem] || {};

            if (bolge === '__GENEL__') {
                // Tüm bölgelerdeki defterleri birleştir
                for (const bName in donemDetails) {
                    defterList = defterList.concat(donemDetails[bName]);
                }
                $('#modalDefterListTitle').html('<i class="bx ' + titleIcon + ' me-2"></i>' + typeTitle + ' — ' + formatted + ' (Tüm Bölgeler)');
            } else {
                defterList = donemDetails[bolge] || [];
                $('#modalDefterListTitle').html('<i class="bx ' + titleIcon + ' me-2"></i>' + typeTitle + ' — ' + formatted + ' — <span class="text-warning">' + bolge + '</span>');
            }

            // Modal Header rengini güncelle
            $('#modalOkunmayanDefterler .modal-header').css('background', titleBg);

            let badgeLabel = 'Abone';
            let colTitle = 'Abone Sayısı';

            if (type === 'okunan_detay') {
                badgeLabel = 'Okunan';
                colTitle = 'Okunan Sayısı';
            } else if (type === 'okunmayan_detay') {
                badgeLabel = 'Okunmayan';
                colTitle = 'Okunmayan Sayısı';
            }

            resetModalFilters('defter-ozet');
            _modalDataList = defterList;
            _modalDataType = type;
            _modalColTitle = colTitle;
            _modalBadgeLabel = badgeLabel;
            _modalSortCol = 'bolge';
            _modalSortDir = 'asc';

            renderDefterModalTable();

            // Modal'ı aç (mevcut instance varsa onu kullan)
            var modalEl = document.getElementById('modalOkunmayanDefterler');
            const _existingModal_ = bootstrap.Modal.getInstance(modalEl);
            if (_existingModal_) {
                _existingModal_.show();
            } else {
                var modal = new bootstrap.Modal(modalEl);
                modal.show();
            }
        });

        // ======= GRAFİK MANTİĞI =======
        let _defterOzetChartInstances = [];

        $(document).on('change', '.view-toggle', function() {
            const view = $(this).data('view');
            const tab = $(this).data('tab');
            
            if (tab === 'ozet') {
                if (view === 'chart') {
                    $('#defterOzetReportSection').hide();
                    $('#defterOzetChartSection').fadeIn(300);
                    renderDefterOzetChart(_defterOzetData);
                } else {
                    $('#defterOzetChartSection').hide();
                    $('#defterOzetReportSection').fadeIn(300);
                }
            }
        });

        $(document).on('click', '.do-chart-type', function() {
            $('.do-chart-type').removeClass('active');
            $(this).addClass('active');
            const type = $(this).data('type');
            renderDefterOzetChart(_defterOzetData, type);
        });

        function renderDefterOzetChart(data, type = 'percent') {
            if (!data || !data.donemler || !data.bolge) return;
            
            const chartWrapper = document.querySelector("#defterOzetChart");
            if (!chartWrapper) return;

            // Önceki grafikleri temizle
            _defterOzetChartInstances.forEach(ch => { if (ch && ch.destroy) ch.destroy(); });
            _defterOzetChartInstances = [];
            chartWrapper.innerHTML = ''; 

            const donemler = data.donemler;
            const bolgeData = data.bolge;
            const regions = Object.keys(bolgeData).sort();

            if (type === 'compare') {
                const row = document.createElement('div');
                row.className = 'row g-4';
                chartWrapper.appendChild(row);

                donemler.forEach((d, dIdx) => {
                    const formattedDonem = String(d).substring(0, 4) + '/' + String(d).substring(4);
                    const chartId = 'chart_compare_' + d;
                    
                    const col = document.createElement('div');
                    let colClass = 'col-xl-4 col-lg-6';
                    if (donemler.length === 1) colClass = 'col-12';
                    else if (donemler.length === 2) colClass = 'col-lg-6';
                    col.className = colClass;

                    col.innerHTML = `
                        <div class="card border shadow-none mb-0">
                            <div class="card-header bg-light py-2">
                                <h6 class="text-center fw-bold text-primary mb-0" style="font-size: 0.9rem;">
                                    <i class="bx bx-calendar-event me-2"></i>Dönem: ${formattedDonem}
                                </h6>
                            </div>
                            <div class="card-body p-2">
                                <div id="${chartId}" style="min-height: 350px;"></div>
                            </div>
                        </div>
                    `;
                    row.appendChild(col);

                    // Verileri hazırla
                    const sToplam = { name: 'Toplam', data: [] };
                    const sOkunan = { name: 'Okunan', data: [] };
                    const sOkunmayan = { name: 'Okunmayan', data: [] };

                    regions.forEach(bName => {
                        const stat = (bolgeData[bName] && bolgeData[bName][d]) || { toplam_defter: 0, okunan_defter: 0, okunmayan_defter: 0 };
                        sToplam.data.push(stat.toplam_defter || 0);
                        sOkunan.data.push(stat.okunan_defter || 0);
                        sOkunmayan.data.push(stat.okunmayan_defter || 0);
                    });

                    const options = {
                        series: [sToplam, sOkunan, sOkunmayan],
                        chart: {
                            type: 'bar',
                            height: 350,
                            toolbar: { show: true },
                            fontFamily: 'inherit'
                        },
                        plotOptions: {
                            bar: {
                                horizontal: false,
                                columnWidth: '75%',
                                borderRadius: 3,
                                dataLabels: { position: 'top' }
                            }
                        },
                        dataLabels: {
                            enabled: true,
                            offsetY: -18,
                            style: { fontSize: '8px', colors: ["#304758"] }
                        },
                        stroke: { show: true, width: 2, colors: ['transparent'] },
                        xaxis: {
                            categories: regions,
                            labels: { rotate: -45, style: { fontSize: '9px' } }
                        },
                        yaxis: {
                            labels: { 
                                style: { fontSize: '10px' },
                                formatter: function(v) { return v.toFixed(0); } 
                            }
                        },
                        colors: ['#556ee6', '#34c38f', '#f1b44c'],
                        tooltip: { y: { formatter: function(v) { return v + " Defter"; } } },
                        grid: { padding: { top: 15 } },
                        legend: { position: 'bottom', horizontalAlign: 'center', fontSize: '10px', offsetY: 5 }
                    };

                    const chart = new ApexCharts(document.querySelector("#" + chartId), options);
                    chart.render();
                    _defterOzetChartInstances.push(chart);
                });
            } else {
                // Standart Tekli Grafik Görünümü (Oran, Toplam, Okunan, Okunmayan)
                const chartId = 'chart_single_view';
                const container = document.createElement('div');
                container.id = chartId;
                container.style.minHeight = '450px';
                chartWrapper.appendChild(container);

                const categories = donemler.map(d => String(d).substring(0, 4) + '/' + String(d).substring(4));
                const series = [];
                let chartColors = ['#556ee6', '#34c38f', '#f1b44c', '#f46a6a', '#50a5f1', '#2ca01c', '#e83e8c', '#6f42c1', '#fd7e14', '#20c997'];

                regions.forEach(bName => {
                    const bValues = [];
                    donemler.forEach(d => {
                        const stat = (bolgeData[bName] && bolgeData[bName][d]) || { toplam_defter: 0, okunan_defter: 0, okunmayan_defter: 0, oran: 0 };
                        if (type === 'percent') bValues.push(stat.oran || 0);
                        else if (type === 'toplam') bValues.push(stat.toplam_defter || 0);
                        else if (type === 'okunan') bValues.push(stat.okunan_defter || 0);
                        else if (type === 'okunmayan') bValues.push(stat.okunmayan_defter || 0);
                    });
                    series.push({ name: bName, data: bValues });
                });

                const options = {
                    series: series,
                    chart: { type: 'bar', height: 450, toolbar: { show: true }, fontFamily: 'inherit' },
                    plotOptions: { bar: { horizontal: false, columnWidth: '70%', borderRadius: 4, dataLabels: { position: 'top' } } },
                    dataLabels: {
                        enabled: true,
                        offsetY: -20,
                        style: { fontSize: '9px', colors: ["#5156be"] },
                        formatter: function(val) { return type === 'percent' ? val + "%" : val; }
                    },
                    stroke: { show: true, width: 2, colors: ['transparent'] },
                    xaxis: { categories: categories, labels: { rotate: -45, style: { fontSize: '10px' } } },
                    yaxis: {
                        title: { text: type === 'percent' ? 'Okuma Oranı (%)' : 'Defter Sayısı' },
                        max: type === 'percent' ? 110 : undefined,
                        labels: { formatter: function(v) { return v.toFixed(0); } }
                    },
                    grid: { padding: { top: 15 } },
                    fill: { opacity: 1 },
                    tooltip: { y: { formatter: function(val) { return type === 'percent' ? val + " %" : val + " Defter"; } } },
                    colors: chartColors,
                    legend: { position: 'bottom', horizontalAlign: 'center', offsetY: 8 }
                };

                const chart = new ApexCharts(document.querySelector("#" + chartId), options);
                chart.render();
                _defterOzetChartInstances.push(chart);
            }
        }

        // Sekme geçişleri sırasında accordion'un kapanmasını engelle
        $('#defterRaporTabs button').on('click', function(e) {
            e.stopPropagation();
        });

        // ======= AYARLARI KAYDET =======
        $('#btnSaveDefterLimit').on('click', function () {
            let limit = $('#defterOkunanLimit').val();
            const type = $('#defterLimitType').val();
            
            if (type === 'yuzde') {
                limit = limit + '%';
            }

            const $btn = $(this);
            
            $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Kaydediliyor...');
            
            $.ajax({
                url: 'views/puantaj/api.php',
                type: 'POST',
                data: {
                    action: 'save-report-settings',
                    defter_bazli_rapor_alt_limit: limit
                },
                dataType: 'json',
                success: function (response) {
                    $btn.prop('disabled', false).html('Değişiklikleri Kaydet');
                    if (response.status === 'success') {
                        Swal.fire({
                            title: 'Başarılı',
                            text: 'Ayarlar kaydedildi.',
                            icon: 'success',
                            timer: 1500,
                            showConfirmButton: false
                        }).then(() => {
                            location.reload();
                        });
                        $('#defterLimitAyarlarModal').modal('hide');
                    } else {
                        Swal.fire('Hata', response.message || 'Bir hata oluştu.', 'error');
                    }
                },
                error: function () {
                    $btn.prop('disabled', false).html('Değişiklikleri Kaydet');
                    Swal.fire('Hata', 'Sunucuyla iletişim kurulamadı.', 'error');
                }
            });
        });
    });
</script>

<?php if (\App\Service\Gate::allows('defter_bazli_rapor_alt_limit')): 
    $SettingsModel = new \App\Model\SettingsModel();
    $currentLimitRaw = $SettingsModel->getAllSettingsAsKeyValue($_SESSION['firma_id'])['defter_bazli_rapor_alt_limit'] ?? '0';
    $isPercent = str_contains($currentLimitRaw, '%');
    $currentLimitValue = str_replace('%', '', $currentLimitRaw);
?>
<!-- Ayarlar Modalı -->
<div class="modal fade" id="defterLimitAyarlarModal" tabindex="-1" aria-labelledby="defterLimitAyarlarModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="defterLimitAyarlarModalLabel">
                    <i class="bx bx-cog me-1"></i> Rapor Ayarları
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label for="defterOkunanLimit" class="form-label fw-bold primary-text">Okuma Alt Sınırı</label>
                    <div class="input-group">
                        <input type="number" class="form-control" id="defterOkunanLimit" value="<?= htmlspecialchars($currentLimitValue) ?>" min="0">
                        <select class="form-select" id="defterLimitType" style="max-width: 110px;">
                            <option value="adet" <?= !$isPercent ? 'selected' : '' ?>>Abone</option>
                            <option value="yuzde" <?= $isPercent ? 'selected' : '' ?>>% (Yüzde)</option>
                        </select>
                    </div>
                    <div class="form-text mt-2">
                        <i class="bx bx-info-circle me-1"></i>
                        <span id="limitDescription">
                            <?= $isPercent 
                                ? 'Defterdeki "Okunan abone oranı" bu % değerden az ise, o defter <b>okunmamış</b> sayılacaktır.' 
                                : 'Defterdeki "Okunan abone sayısı" bu değerden az ise, o defter <b>okunmamış</b> sayılacaktır.' ?>
                        </span>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light p-3">
                <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal">Kapat</button>
                <button type="button" class="btn btn-primary px-4" id="btnSaveDefterLimit">Değişiklikleri Kaydet</button>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    $('#defterLimitType').on('change', function() {
        const type = $(this).val();
        if (type === 'yuzde') {
            $('#limitDescription').html('Defterdeki "Okunan abone oranı" bu % değerden az ise, o defter <b>okunmamış</b> sayılacaktır.');
        } else {
            $('#limitDescription').html('Defterdeki "Okunan abone sayısı" bu değerden az ise, o defter <b>okunmamış</b> sayılacaktır.');
        }
    });
});
</script>
<?php endif; ?>
