<?php
require_once dirname(__DIR__, 2) . '/Autoloader.php';

use App\Helper\Security;
use App\Model\PersonelModel;

$maintitle = 'Evrak Takip';
$title = 'Personel Tutanakları';

$tutanakPersonelOptions = ['' => 'Personel Seçiniz...'];
foreach ((new PersonelModel())->optionList('all_with_external', null, true) as $pid => $pad) {
    $tutanakPersonelOptions[Security::encrypt($pid)] = $pad;
}
$tutanakSabitPersonel = '';
?>
<script>try { document.documentElement.classList.toggle('tutanak-summary-hidden', localStorage.getItem('evrak_tutanak_summary_cards_state') === 'hidden'); } catch (e) {}</script>
<style>
#summaryCardsContainer { overflow: hidden; max-height: 1100px; opacity: 1; transition: max-height .3s ease, opacity .3s ease, margin .3s ease; }
.tutanak-summary-hidden #summaryCardsContainer { max-height: 0 !important; opacity: 0; margin-top: 0 !important; margin-bottom: 0 !important; pointer-events: none; }
@media (prefers-reduced-motion: reduce) { #summaryCardsContainer { transition: none; } }
</style>

<?php include 'layouts/breadcrumb.php'; ?>

<div class="container-fluid">
    <div class="row align-items-center mb-3">
        <div class="col-md-6 col-12 d-flex align-items-center gap-3">
            <div class="p-2 bg-primary-subtle text-primary rounded-3 border border-primary-subtle d-flex align-items-center justify-content-center shadow-sm flex-shrink-0" style="width: 44px; height: 44px;">
                <i class="bx bx-file fs-4 text-primary"></i>
            </div>
            <div>
                <h4 class="mb-0 fw-bold text-dark font-size-16">Personel Tutanakları</h4>
                <p class="text-muted mb-0 font-size-12">Olay tespit, savunma istemi ve imtina tutanakları evrak takipte kayıt altına alınır</p>
            </div>
        </div>
        <div class="personel-action-toolbar col-md-6 col-12 d-flex align-items-center justify-content-md-end gap-2 mt-2 mt-md-0">
            <button type="button" class="btn btn-primary top-action-btn shadow-sm text-white" id="btnYeniTutanak">
                <i class="bx bx-plus font-size-16"></i> Yeni Tutanak
            </button>
            <a href="index.php?p=evrak-takip/list" class="btn btn-outline-secondary bg-white top-action-btn shadow-sm">
                <i class="bx bx-folder font-size-16 text-primary"></i> <span class="d-none d-sm-inline">Evrak Takip</span>
            </a>
            <button type="button" class="btn btn-outline-secondary bg-white top-icon-btn shadow-sm" id="btnToggleSummaryCards" title="Özet Kartları Göster/Gizle" aria-expanded="true">
                <i class="bx bx-chevron-up"></i>
            </button>
        </div>
    </div>

    <div class="row g-3 mb-3 summary-cards-group" id="summaryCardsContainer">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0"><div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                <div class="d-flex justify-content-between align-items-start">
                    <div><span class="summary-kpi-label">TOPLAM TUTANAK</span><h3 class="summary-kpi-value my-1" id="stat_toplam">0</h3></div>
                    <div class="summary-kpi-icon bg-primary-subtle text-primary border border-primary-subtle"><i class="bx bx-file"></i></div>
                </div>
                <div class="d-flex justify-content-between align-items-center border-top pt-2">
                    <span class="summary-kpi-subtext">İmzası bekleyen: <strong id="stat_imzasiz">0</strong></span>
                    <button type="button" class="btn btn-sm btn-subtle-primary rounded-pill px-2 py-0 status-quick-filter d-flex align-items-center gap-1 summary-pill-btn active" data-tur=""><i class="bx bx-layer"></i> Tümü</button>
                </div>
            </div></div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0"><div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                <div class="d-flex justify-content-between align-items-start">
                    <div><span class="summary-kpi-label">OLAY TESPİT</span><h3 class="summary-kpi-value my-1 text-danger" id="stat_olay">0</h3></div>
                    <div class="summary-kpi-icon bg-danger-subtle text-danger border border-danger-subtle"><i class="bx bx-error-circle"></i></div>
                </div>
                <div class="d-flex justify-content-between align-items-center border-top pt-2">
                    <span class="summary-kpi-subtext">Olay / durum tespit tutanakları</span>
                    <button type="button" class="btn btn-sm btn-subtle-danger rounded-pill px-2 py-0 status-quick-filter d-flex align-items-center gap-1 summary-pill-btn" data-tur="olay_tespit"><i class="bx bx-filter"></i> Filtrele</button>
                </div>
            </div></div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0"><div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                <div class="d-flex justify-content-between align-items-start">
                    <div><span class="summary-kpi-label">SAVUNMA İSTEMİ</span><h3 class="summary-kpi-value my-1 text-warning" id="stat_savunma">0</h3></div>
                    <div class="summary-kpi-icon bg-warning-subtle text-warning border border-warning-subtle"><i class="bx bx-envelope"></i></div>
                </div>
                <div class="d-flex justify-content-between align-items-center border-top pt-2">
                    <span class="summary-kpi-subtext">Süresi devam eden: <strong id="stat_devam">0</strong></span>
                    <button type="button" class="btn btn-sm btn-subtle-warning rounded-pill px-2 py-0 status-quick-filter d-flex align-items-center gap-1 summary-pill-btn" data-tur="savunma_istemi"><i class="bx bx-filter"></i> Filtrele</button>
                </div>
            </div></div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0"><div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                <div class="d-flex justify-content-between align-items-start">
                    <div><span class="summary-kpi-label">İMTİNA TUTANAKLARI</span><h3 class="summary-kpi-value my-1 text-info" id="stat_imtina">0</h3></div>
                    <div class="summary-kpi-icon bg-info-subtle text-info border border-info-subtle"><i class="bx bx-block"></i></div>
                </div>
                <div class="d-flex justify-content-between align-items-center border-top pt-2">
                    <span class="summary-kpi-subtext">Tebellüğ ve savunma imtinası</span>
                    <button type="button" class="btn btn-sm btn-subtle-info rounded-pill px-2 py-0 status-quick-filter d-flex align-items-center gap-1 summary-pill-btn" data-tur="tebellug_imtina"><i class="bx bx-filter"></i> Tebellüğ</button>
                </div>
            </div></div>
        </div>
    </div>

    <div class="card summary-kpi-card mb-3" id="tutanakListCard">
        <div class="card-header bg-transparent border-0 px-3 py-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <div class="p-2 bg-primary-subtle text-primary rounded-3 border border-primary-subtle d-flex align-items-center justify-content-center shadow-sm flex-shrink-0" style="width: 38px; height: 38px;">
                    <i class="bx bx-list-ul font-size-20"></i>
                </div>
                <div>
                    <h5 class="card-title mb-0 font-size-14 fw-bold text-dark">Tutanak Listesi</h5>
                    <p class="text-muted mb-0 font-size-12" style="margin-top: 2px;">Her tutanak evrak takipte gelen evrak olarak numaralandırılır</p>
                </div>
            </div>
        </div>
        <div class="card-body p-3 pt-0">
            <div class="table-responsive" style="overflow-x: auto !important;">
                <table id="tutanakTable" class="table table-bordered table-hover nowrap align-middle w-100 mb-0">
                    <thead>
                        <tr>
                            <th data-filter="none" style="width: 50px;" class="text-center">SIRA</th>
                            <th data-filter="date" style="width: 110px;">TARİH</th>
                            <th data-filter="string">PERSONEL</th>
                            <th data-filter="none" style="width: 140px;">TÜR</th>
                            <th data-filter="string">KONU</th>
                            <th data-filter="string" style="width: 100px;">EVRAK NO</th>
                            <th data-filter="date" style="width: 120px;">SAVUNMA SON</th>
                            <th data-filter="none" style="width: 90px;" class="text-center">İMZALI</th>
                            <th data-filter="none" style="width: 170px;" class="text-center">İŞLEMLER</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/modal/tutanak-modal.php'; ?>
<script src="views/evrak-takip/js/tutanaklar.js?v=<?= (int) filemtime(__DIR__ . '/js/tutanaklar.js') ?>"></script>
