<?php
require_once dirname(__DIR__, 2) . '/Autoloader.php';

use App\Helper\Form;

$maintitle = "Demirbaş";
$title = "Servis Kayıtları";
?>
<script>try { document.documentElement.classList.toggle('servis-summary-hidden', localStorage.getItem('servis_summary_cards_state') === 'hidden'); } catch (e) {}</script>
<style>
#summaryCardsContainer { overflow: hidden; max-height: 1100px; opacity: 1; transition: max-height .3s ease, opacity .3s ease, margin .3s ease; }
.servis-summary-hidden #summaryCardsContainer { max-height: 0 !important; opacity: 0; margin-top: 0 !important; margin-bottom: 0 !important; pointer-events: none; }
@media (prefers-reduced-motion: reduce) { #summaryCardsContainer { transition: none; } }
#servisListCard tbody tr { cursor: pointer; }
</style>

<?php include 'layouts/breadcrumb.php'; ?>

<div class="container-fluid">
    <div class="row align-items-center mb-3">
        <div class="col-md-6 col-12 d-flex align-items-center gap-3">
            <div class="p-2 bg-primary-subtle text-primary rounded-3 border border-primary-subtle d-flex align-items-center justify-content-center shadow-sm flex-shrink-0" style="width: 44px; height: 44px;">
                <i class="bx bx-wrench fs-4 text-primary"></i>
            </div>
            <div>
                <h4 class="mb-0 fw-bold text-dark font-size-16">Servis Kayıtları</h4>
                <p class="text-muted mb-0 font-size-12">Servise giden demirbaşlar, işlem detayları, maliyet ve fatura takibi</p>
            </div>
        </div>

        <div class="personel-action-toolbar col-md-6 col-12 d-flex align-items-center justify-content-md-end gap-2 mt-2 mt-md-0">
            <button type="button" id="btnYeniServis" class="btn btn-primary top-action-btn shadow-sm text-white">
                <i class="bx bx-plus font-size-16"></i> Yeni Servis Kaydı
            </button>
            <button type="button" class="btn btn-outline-secondary bg-white top-icon-btn shadow-sm" id="btnToggleSummaryCards" title="Özet Kartları Göster/Gizle" aria-label="Özet kartlarını gizle" aria-expanded="true">
                <i class="bx bx-chevron-up"></i>
            </button>
        </div>
    </div>

    <div class="row g-3 mb-3 summary-cards-group" id="summaryCardsContainer">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0">
                <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                    <div class="d-flex justify-content-between align-items-start">
                        <div><span class="summary-kpi-label">TOPLAM KAYIT</span><h3 class="summary-kpi-value my-1" id="servis_toplam_kayit">0</h3></div>
                        <div class="summary-kpi-icon bg-primary-subtle text-primary border border-primary-subtle"><i class="bx bx-wrench"></i></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="summary-kpi-subtext">Seçili tarih aralığı</span>
                        <button type="button" class="btn btn-sm btn-subtle-primary rounded-pill px-2 py-0 status-quick-filter d-flex align-items-center gap-1 summary-pill-btn active" data-status="all">
                            <i class="bx bx-layer"></i> Tümü
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0">
                <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                    <div class="d-flex justify-content-between align-items-start">
                        <div><span class="summary-kpi-label">ŞU AN SERVİSTE</span><h3 class="summary-kpi-value my-1 text-warning" id="servis_aktif_sayisi">0</h3></div>
                        <div class="summary-kpi-icon bg-warning-subtle text-warning border border-warning-subtle"><i class="bx bx-time"></i></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="summary-kpi-subtext text-warning fw-semibold">Çıkışı yapılmamış</span>
                        <button type="button" class="btn btn-sm btn-subtle-warning rounded-pill px-2 py-0 status-quick-filter d-flex align-items-center gap-1 summary-pill-btn" data-status="active">
                            <i class="bx bx-wrench"></i> Serviste
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0">
                <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                    <div class="d-flex justify-content-between align-items-start">
                        <div><span class="summary-kpi-label">TAMAMLANAN</span><h3 class="summary-kpi-value my-1 text-success" id="servis_biten_sayisi">0</h3></div>
                        <div class="summary-kpi-icon bg-success-subtle text-success border border-success-subtle"><i class="bx bx-check-circle"></i></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="summary-kpi-subtext text-success fw-semibold">Çıkışı yapılan</span>
                        <button type="button" class="btn btn-sm btn-subtle-success rounded-pill px-2 py-0 status-quick-filter d-flex align-items-center gap-1 summary-pill-btn" data-status="completed">
                            <i class="bx bx-check-circle"></i> Bitti
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0">
                <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                    <div class="d-flex justify-content-between align-items-start">
                        <div><span class="summary-kpi-label">TOPLAM MALİYET</span><h3 class="summary-kpi-value my-1" id="servis_toplam_maliyet">0,00 ₺</h3></div>
                        <div class="summary-kpi-icon bg-info-subtle text-info border border-info-subtle"><i class="bx bx-money"></i></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="summary-kpi-subtext text-muted">Servis giderleri</span>
                        <span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Maliyet</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card summary-kpi-card mb-3" id="servisListCard">
        <div class="card-header bg-transparent border-0 px-3 py-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <div class="p-2 bg-primary-subtle text-primary rounded-3 border border-primary-subtle d-flex align-items-center justify-content-center shadow-sm flex-shrink-0" style="width: 38px; height: 38px;">
                    <i class="bx bx-list-ul font-size-20"></i>
                </div>
                <div>
                    <h5 class="card-title mb-0 font-size-14 fw-bold text-dark">Servis Kayıt Listesi</h5>
                    <p class="text-muted mb-0 font-size-12" style="margin-top: 2px;">Anlık arama, sütun filtreleme ve servis takibi</p>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2 ms-auto flex-wrap">
                <div class="status-filter-group shadow-sm">
                    <input type="radio" class="btn-check" name="servis-status-filter" id="servis_status_all" value="all" checked>
                    <label class="btn px-3" for="servis_status_all"><i class="bx bx-check-double"></i> Tümü</label>
                    <input type="radio" class="btn-check" name="servis-status-filter" id="servis_status_active" value="active">
                    <label class="btn px-3" for="servis_status_active"><i class="bx bx-wrench"></i> Serviste</label>
                    <input type="radio" class="btn-check" name="servis-status-filter" id="servis_status_completed" value="completed">
                    <label class="btn px-3" for="servis_status_completed"><i class="bx bx-check-circle"></i> Bitti</label>
                </div>
                <div style="width: 250px;">
                    <?php echo Form::FormFloatInput('text', 'servis_filtre_range', date('01.m.Y') . ' to ' . date('t.m.Y'), 'Tarih Aralığı', 'Tarih Aralığı', 'calendar', 'form-control flatpickr-range'); ?>
                </div>
                <button type="button" id="btnServisListele" class="btn btn-sm btn-subtle-primary px-2.5 py-1.5 d-flex align-items-center gap-1 rounded-3 fw-semibold shadow-xs">
                    <i class="bx bx-search-alt font-size-15"></i> <span class="font-size-12">Listele</span>
                </button>
                <button type="button" id="btnExportExcelServis" class="btn btn-sm btn-subtle-success px-2.5 py-1.5 d-flex align-items-center gap-1 rounded-3 fw-semibold shadow-xs" title="Excel'e Aktar">
                    <i class="bx bx-file font-size-15"></i> <span class="d-none d-sm-inline font-size-12">Excel</span>
                </button>
                <button type="button" id="btnHeaderPrint" class="btn btn-sm btn-subtle-secondary px-2.5 py-1.5 d-flex align-items-center gap-1 rounded-3 fw-semibold shadow-xs" title="Tabloyu Yazdır">
                    <i class="bx bx-printer font-size-15"></i> <span class="d-none d-sm-inline font-size-12">Yazdır</span>
                </button>
            </div>
        </div>

        <div class="card-body p-3 pt-0">
            <div class="table-responsive" style="overflow-x: auto !important;">
                <table id="servisTable" class="table table-bordered table-hover nowrap align-middle w-100 mb-0">
                    <thead>
                        <tr>
                            <th class="text-center" style="width:50px" data-filter="none">SIRA</th>
                            <th data-filter="string">DEMİRBAŞ</th>
                            <th class="text-center" style="width:110px" data-filter="date">GİRİŞ TARİHİ</th>
                            <th class="text-center" style="width:110px" data-filter="date">ÇIKIŞ TARİHİ</th>
                            <th data-filter="string">SERVİS NOKTASI</th>
                            <th data-filter="string">TESLİM EDEN</th>
                            <th data-filter="string">NEDEN / YAPILAN İŞLEM</th>
                            <th class="text-end" style="width:110px" data-filter="string">TUTAR</th>
                            <th class="text-center" style="width:120px" data-filter="none">İŞLEMLER</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include_once "modal/servis-modal.php" ?>
<?php include_once "modal/gecmis-modal.php" ?>
