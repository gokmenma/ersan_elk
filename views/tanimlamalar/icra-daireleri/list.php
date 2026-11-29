<?php
require_once dirname(__DIR__, 3) . '/Autoloader.php';

use App\Helper\Form;
use App\Model\IcraDaireleriModel;
use App\Service\Gate;

if (!Gate::allows('tanimlamalar/icra-daireleri/list')) {
    echo '<div class="container-fluid"><div class="alert alert-danger mt-3">Bu sayfa için yetkiniz bulunmamaktadır.</div></div>';
    return;
}

$maintitle = "Tanımlamalar";
$title = "İcra Dairesi Tanımlamaları";

$Model = new IcraDaireleriModel();
$summary = $Model->summary((int) ($_SESSION['firma_id'] ?? 0));
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<script>try { document.documentElement.classList.toggle('icradaireleri-summary-hidden', localStorage.getItem('icradaireleri_summary_cards_state') === 'hidden'); } catch (e) {}</script>
<style>
#summaryCardsContainer { overflow: hidden; max-height: 1100px; opacity: 1; transition: max-height .3s ease, opacity .3s ease, margin .3s ease; }
.icradaireleri-summary-hidden #summaryCardsContainer { max-height: 0 !important; opacity: 0; margin-top: 0 !important; margin-bottom: 0 !important; pointer-events: none; }
@media (prefers-reduced-motion: reduce) { #summaryCardsContainer { transition: none; } }
#icraDaireleriTable tbody tr { cursor: pointer; }
</style>

<?php include 'layouts/breadcrumb.php'; ?>

<div class="container-fluid">
    <div class="row align-items-center mb-3">
        <div class="col-md-6 col-12 d-flex align-items-center gap-3">
            <div class="p-2 bg-primary-subtle text-primary rounded-3 border border-primary-subtle d-flex align-items-center justify-content-center shadow-sm flex-shrink-0" style="width: 44px; height: 44px;">
                <i class="bx bx-buildings fs-4 text-primary"></i>
            </div>
            <div>
                <h4 class="mb-0 fw-bold text-dark font-size-16">İcra Daireleri</h4>
                <p class="text-muted mb-0 font-size-12">İcra işlemlerinde kullanılacak daire, vergi ve IBAN bilgilerini yönetin</p>
            </div>
        </div>

        <div class="personel-action-toolbar col-md-6 col-12 d-flex align-items-center justify-content-md-end gap-2 mt-2 mt-md-0">
            <button type="button" class="btn btn-primary top-action-btn shadow-sm text-white" id="btnEkle">
                <i class="bx bx-plus font-size-16"></i> Yeni İcra Dairesi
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
                        <div>
                            <span class="summary-kpi-label">TOPLAM DAİRE</span>
                            <h3 class="summary-kpi-value my-1" id="kpi_toplam"><?php echo (int) $summary->toplam; ?></h3>
                        </div>
                        <div class="summary-kpi-icon bg-primary-subtle text-primary border border-primary-subtle">
                            <i class="bx bx-buildings"></i>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="summary-kpi-subtext" id="kpi_sub_il">İl: <?php echo (int) $summary->il_sayisi; ?></span>
                        <button type="button" class="btn btn-sm btn-subtle-primary rounded-pill px-2 py-0 status-quick-filter d-flex align-items-center gap-1 summary-pill-btn active" data-status="all">
                            <i class="bx bx-list-ul"></i> Tümü
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0">
                <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <span class="summary-kpi-label">AKTİF DAİRE</span>
                            <h3 class="summary-kpi-value my-1 text-success" id="kpi_aktif"><?php echo (int) $summary->aktif; ?></h3>
                        </div>
                        <div class="summary-kpi-icon bg-success-subtle text-success border border-success-subtle">
                            <i class="bx bx-check-circle"></i>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="summary-kpi-subtext text-success fw-semibold">Kullanımda olan</span>
                        <button type="button" class="btn btn-sm btn-subtle-success rounded-pill px-2 py-0 status-quick-filter d-flex align-items-center gap-1 summary-pill-btn" data-status="aktif">
                            <i class="bx bx-check-circle"></i> Aktif
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0">
                <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <span class="summary-kpi-label">PASİF DAİRE</span>
                            <h3 class="summary-kpi-value my-1 text-danger" id="kpi_pasif"><?php echo (int) $summary->pasif; ?></h3>
                        </div>
                        <div class="summary-kpi-icon bg-danger-subtle text-danger border border-danger-subtle">
                            <i class="bx bx-minus-circle"></i>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="summary-kpi-subtext text-danger fw-semibold">Devre dışı</span>
                        <button type="button" class="btn btn-sm btn-subtle-danger rounded-pill px-2 py-0 status-quick-filter d-flex align-items-center gap-1 summary-pill-btn" data-status="pasif">
                            <i class="bx bx-minus-circle"></i> Pasif
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0">
                <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <span class="summary-kpi-label">IBAN TANIMLI</span>
                            <h3 class="summary-kpi-value my-1 text-warning" id="kpi_iban"><?php echo (int) $summary->iban_tanimli; ?></h3>
                        </div>
                        <div class="summary-kpi-icon bg-warning-subtle text-warning border border-warning-subtle">
                            <i class="bx bx-credit-card"></i>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="summary-kpi-subtext">Ödeme bilgisi hazır</span>
                        <button type="button" class="btn btn-sm btn-subtle-warning rounded-pill px-2 py-0 status-quick-filter d-flex align-items-center gap-1 summary-pill-btn" data-status="iban_var">
                            <i class="bx bx-filter-alt"></i> IBAN'lı
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0" id="icraDaireleriListCard">
        <div class="card-header bg-white py-3 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <div class="bg-primary-subtle text-primary rounded-2 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                    <i class="bx bx-list-ul font-size-18"></i>
                </div>
                <div>
                    <h5 class="card-title font-size-14 fw-bold mb-0 text-dark">İcra Daireleri Listesi</h5>
                    <p class="text-muted font-size-11 mb-0">Anlık filtreleme ve sıralama; satıra tıklayarak düzenleyebilirsiniz</p>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary bg-white shadow-sm" id="btnHeaderPrint" title="Yazdır">
                    <i class="bx bx-printer font-size-14 me-1"></i> Yazdır
                </button>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table id="icraDaireleriTable" class="table table-bordered table-hover nowrap align-middle w-100 mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width: 60px;" data-filter="none">Sıra</th>
                            <th data-filter="string">Daire Bilgisi</th>
                            <th data-filter="string">İl / İlçe</th>
                            <th data-filter="string">İletişim</th>
                            <th data-filter="string">Vergi / IBAN</th>
                            <th class="text-center" style="width: 110px;" data-filter="select" data-filter-options="Aktif|Pasif">Durum</th>
                            <th class="text-center" style="width: 120px;" data-filter="none">İşlem</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Ekle / Düzenle Modal -->
<div class="modal fade" id="modalIcra" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold" id="modalTitle"><i class="bx bx-buildings me-2 text-primary"></i>İcra Dairesi Ekle</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body">
                <form id="formIcra" class="needs-validation" novalidate>
                    <input type="hidden" name="id" id="icra_id" value="0">
                    <input type="hidden" name="action" value="kaydet">

                    <div class="row g-3">
                        <div class="col-md-12">
                            <?php echo Form::FormFloatInput("text", "daire_adi", "", "Örn: Ankara 5. İcra Dairesi", "İcra Dairesi Adı", "home", "form-control", true); ?>
                        </div>

                        <div class="col-md-6">
                            <?php echo Form::FormFloatInput("text", "vergi_dairesi", "", "Vergi Dairesi", "Vergi Dairesi", "shield", "form-control", true); ?>
                        </div>
                        <div class="col-md-6">
                            <?php echo Form::FormFloatInput("text", "vergi_no", "", "Vergi No", "Vergi No", "credit-card", "form-control", true); ?>
                        </div>

                        <div class="col-md-12">
                            <?php echo Form::FormFloatInput("text", "iban", "TR", "TR00...", "IBAN Numarası", "hash", "form-control mask-iban", true); ?>
                        </div>

                        <div class="col-md-6">
                            <?php echo Form::FormFloatInput("text", "daire_kodu", "", "Kod", "Daire Kodu", "hash", "form-control"); ?>
                        </div>
                        <div class="col-md-6">
                            <?php echo Form::FormFloatInput("email", "email", "", "E-posta", "E-posta", "mail", "form-control"); ?>
                        </div>

                        <div class="col-md-6">
                            <?php echo Form::FormFloatInput("text", "il", "", "İl", "İl", "map-pin", "form-control"); ?>
                        </div>
                        <div class="col-md-6">
                            <?php echo Form::FormFloatInput("text", "ilce", "", "İlçe", "İlçe", "compass", "form-control"); ?>
                        </div>

                        <div class="col-12">
                            <?php echo Form::FormFloatTextarea("adres", "", "Tam Adres", "Adres", "map", "form-control", false, "80px"); ?>
                        </div>

                        <div class="col-md-6">
                            <?php echo Form::FormFloatInput("text", "telefon", "", "Telefon", "Telefon", "phone", "form-control"); ?>
                        </div>
                        <div class="col-md-6">
                            <?php echo Form::FormFloatInput("text", "faks", "", "Faks", "Faks", "printer", "form-control"); ?>
                        </div>

                        <div class="col-12 mt-3">
                            <div class="form-check form-switch form-switch-lg p-0 ps-5 ms-2">
                                <input class="form-check-input" type="checkbox" id="aktif" name="aktif" checked style="cursor: pointer;">
                                <label class="form-check-label fw-medium ms-2" for="aktif" style="cursor: pointer;">Kullanılabilir / Aktif</label>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">İptal</button>
                <button type="button" id="btnKaydet" class="btn btn-primary px-4 shadow-sm">Kaydet</button>
            </div>
        </div>
    </div>
</div>

<script src="views/tanimlamalar/icra-daireleri/js/script.js?v=<?php echo filemtime(__DIR__ . '/js/script.js'); ?>"></script>
