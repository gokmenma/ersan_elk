<?php

require_once dirname(__DIR__, 2) . '/Autoloader.php';
use App\Helper\Form;
use App\Model\TanimlamalarModel;

$maintitle = "Tanımlamalar";
$title = "Defter Tanımlamaları";

$Tanimlamalar = new TanimlamalarModel();
$summary = $Tanimlamalar->defterKoduSummary((int) ($_SESSION['firma_id'] ?? 0));
$nf = fn($v) => number_format((float) $v, 0, ',', '.');
?>
<script>try { document.documentElement.classList.toggle('defterkodu-summary-hidden', localStorage.getItem('defterkodu_summary_cards_state') === 'hidden'); } catch (e) {}</script>
<style>
#summaryCardsContainer { overflow: hidden; max-height: 1100px; opacity: 1; transition: max-height .3s ease, opacity .3s ease, margin .3s ease; }
.defterkodu-summary-hidden #summaryCardsContainer { max-height: 0 !important; opacity: 0; margin-top: 0 !important; margin-bottom: 0 !important; pointer-events: none; }
@media (prefers-reduced-motion: reduce) { #summaryCardsContainer { transition: none; } }
#defterKoduTable tbody tr { cursor: pointer; }
</style>

<?php include 'layouts/breadcrumb.php'; ?>

<div class="container-fluid">
    <div class="row align-items-center mb-3">
        <div class="col-md-6 col-12 d-flex align-items-center gap-3">
            <div class="p-2 bg-primary-subtle text-primary rounded-3 border border-primary-subtle d-flex align-items-center justify-content-center shadow-sm flex-shrink-0" style="width: 44px; height: 44px;">
                <i class="bx bx-book fs-4 text-primary"></i>
            </div>
            <div>
                <h4 class="mb-0 fw-bold text-dark font-size-16">Defter Kodları</h4>
                <p class="text-muted mb-0 font-size-12">Bölge ve mahalle bazlı defter kodları ile abone sayıları</p>
            </div>
        </div>

        <div class="personel-action-toolbar col-md-6 col-12 d-flex align-items-center justify-content-md-end gap-2 mt-2 mt-md-0">
            <button type="button" class="btn btn-primary top-action-btn shadow-sm text-white" id="actionEkle" data-bs-toggle="modal" data-bs-target="#actionModal">
                <i class="bx bx-plus font-size-16"></i> Yeni Defter Kodu
            </button>

            <div class="dropdown">
                <button class="btn btn-outline-secondary bg-white top-action-btn dropdown-toggle shadow-sm" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bx bx-cog font-size-16"></i> İşlemler
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="#" id="btnIcmal"><i class="bx bx-list-check me-2"></i>İcmal</a></li>
                    <li><a class="dropdown-item" href="#" id="btnExcelAktar"><i class="bx bx-download me-2"></i>Excel'e Aktar</a></li>
                    <li><a class="dropdown-item" href="#" id="btnExcelYukle" data-bs-toggle="modal" data-bs-target="#excelModal"><i class="bx bx-upload me-2"></i>Excel'den Yükle</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="#" id="btnApiSorgula"><i class="bx bx-refresh me-2"></i>API'den Sorgula</a></li>
                </ul>
            </div>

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
                        <div><span class="summary-kpi-label">TOPLAM DEFTER</span><h3 class="summary-kpi-value my-1" id="kpi_toplam"><?php echo $nf($summary->toplam); ?></h3></div>
                        <div class="summary-kpi-icon bg-primary-subtle text-primary border border-primary-subtle"><i class="bx bx-book"></i></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="summary-kpi-subtext" id="kpi_sub_toplam">Bölge: <?php echo $nf($summary->bolge); ?></span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0">
                <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                    <div class="d-flex justify-content-between align-items-start">
                        <div><span class="summary-kpi-label">TOPLAM ABONE</span><h3 class="summary-kpi-value my-1 text-success" id="kpi_abone"><?php echo $nf($summary->abone); ?></h3></div>
                        <div class="summary-kpi-icon bg-success-subtle text-success border border-success-subtle"><i class="bx bx-group"></i></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="summary-kpi-subtext" id="kpi_sub_abone">Sistemde kayıtlı abone</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0">
                <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                    <div class="d-flex justify-content-between align-items-start">
                        <div><span class="summary-kpi-label">API ABONE</span><h3 class="summary-kpi-value my-1 text-info" id="kpi_api"><?php echo $nf($summary->api_abone); ?></h3></div>
                        <div class="summary-kpi-icon bg-info-subtle text-info border border-info-subtle"><i class="bx bx-sync"></i></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="summary-kpi-subtext" id="kpi_sub_api">Sorgulanan defter: <?php echo $nf($summary->api_sorgulanan); ?></span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0">
                <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                    <div class="d-flex justify-content-between align-items-start">
                        <div><span class="summary-kpi-label">ABONE FARKI</span><h3 class="summary-kpi-value my-1 text-warning" id="kpi_fark"><?php echo $nf($summary->fark); ?></h3></div>
                        <div class="summary-kpi-icon bg-warning-subtle text-warning border border-warning-subtle"><i class="bx bx-git-compare"></i></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="summary-kpi-subtext" id="kpi_sub_fark">Kayıtlı - API (sorgulananlar)</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0" id="defterKoduListCard">
        <div class="card-header bg-white py-3 border-bottom d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-2">
                <div class="bg-primary-subtle text-primary rounded-2 d-flex align-items-center justify-content-center" style="width: 38px; height: 38px;">
                    <i class="bx bx-list-ul font-size-18"></i>
                </div>
                <div>
                    <h5 class="card-title font-size-14 fw-bold mb-0 text-dark">Defter Kodları Listesi</h5>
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
                <table id="defterKoduTable" class="table table-bordered table-hover nowrap align-middle w-100 mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width: 60px;" data-data="id">Sıra</th>
                            <th class="text-center" data-filter="number" data-data="tur_adi">Defter Kodu</th>
                            <th data-filter="string" data-data="defter_bolge">Bölge</th>
                            <th data-filter="string" data-data="defter_mahalle">Mahalle</th>
                            <th class="text-center" data-filter="number" data-data="defter_abone_sayisi">Abone Sayısı</th>
                            <th class="text-center" data-filter="number" data-data="defter_api_abone_sayisi">API Abone Sayısı</th>
                            <th class="text-center" data-filter="date" data-data="baslangic_tarihi">Başlangıç Tarihi</th>
                            <th class="text-center" data-filter="date" data-data="bitis_tarihi">Bitiş Tarihi</th>
                            <th data-data="aciklama">Açıklama</th>
                            <th class="text-center" style="width: 100px;" data-data="islem" data-orderable="false">İşlem</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="actionModal" tabindex="-1" aria-labelledby="actionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="actionModalLabel">Defter Kodu İşlemleri</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="actionForm">
                    <input type="hidden" name="id" id="id" class="form-control" value="0">
                    <input type="hidden" name="grup" value="defter_kodu">

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <?php echo
                                Form::FormFloatInput(
                                    "text",
                                    "tur_adi",
                                    "",
                                    "Defter Kodu giriniz!",
                                    "Defter Kodu",
                                    "book",
                                    "form-control"
                                ); ?>
                        </div>
                        <div class="col-md-6">
                            <?php echo
                                Form::FormFloatInput(
                                    "text",
                                    "defter_bolge",
                                    "",
                                    "Bölge giriniz!",
                                    "Bölge",
                                    "map-pin",
                                    "form-control"
                                ); ?>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-4">
                            <?php echo
                                Form::FormFloatInput(
                                    "text",
                                    "defter_mahalle",
                                    "",
                                    "Mahalle giriniz!",
                                    "Mahalle",
                                    "map",
                                    "form-control"
                                ); ?>
                        </div>
                        <div class="col-md-4">
                            <?php echo
                                Form::FormFloatInput(
                                    "text",
                                    "defter_abone_sayisi",
                                    "",
                                    "Abone Sayısı giriniz!",
                                    "Abone Sayısı",
                                    "users",
                                    "form-control"
                                ); ?>
                        </div>
                        <div class="col-md-4">
                            <?php echo
                                Form::FormFloatInput(
                                    "text",
                                    "defter_api_abone_sayisi",
                                    "",
                                    "API Abone Sayısı",
                                    "API Abone Sayısı",
                                    "users",
                                    "form-control",
                                    false,
                                    null,
                                    "on",
                                    true
                                ); ?>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <?php echo
                                Form::FormFloatInput(
                                    "text",
                                    "baslangic_tarihi",
                                    "",
                                    "Başlangıç Tarihi giriniz!",
                                    "Başlangıç Tarihi",
                                    "calendar",
                                    "form-control flatpickr"
                                ); ?>
                        </div>
                        <div class="col-md-6">
                            <?php echo
                                Form::FormFloatInput(
                                    "text",
                                    "bitis_tarihi",
                                    "",
                                    "Bitiş Tarihi giriniz!",
                                    "Bitiş Tarihi",
                                    "calendar",
                                    "form-control flatpickr"
                                ); ?>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-12">
                            <?php echo
                                Form::FormFloatTextarea(
                                    "aciklama",
                                    "",
                                    "Açıklama giriniz",
                                    "Açıklama",
                                    "align-left"
                                ); ?>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary waves-effect btn-label waves-light float-start"
                    data-bs-dismiss="modal"><i class="bx bx-x label-icon"></i>Kapat</button>
                <button type="button" id="actionKaydet"
                    class="btn btn-primary waves-effect btn-label waves-light float-end"><i
                        class="bx bx-save label-icon"></i>Kaydet</button>
            </div>
        </div>
    </div>
</div>

<!-- Excel Yükle Modal -->
<div class="modal fade" id="excelModal" tabindex="-1" aria-labelledby="excelModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="excelModalLabel"><i class="bx bx-plus-circle me-2"></i>Defter Kodu Ekle
                    (Excel)
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                    aria-label="Close"></button>
            </div>
            <form id="formExcelYukle" enctype="multipart/form-data">
                <div class="modal-body">
                    <div
                        class="alert alert-success bg-success bg-opacity-10 border border-success border-opacity-25 mb-3">
                        <div class="d-flex align-items-start">
                            <i class="bx bx-download fs-4 me-2 text-success"></i>
                            <div class="flex-grow-1">
                                <h6 class="mb-1"><strong>Şablon Dosyasını İndirin</strong></h6>
                                <p class="mb-2 small text-muted">
                                    Tanımladığınız defter kodu parametrelerine göre hazırlanan Excel şablonunu indirin.
                                </p>
                                <a href="views/tanimlamalar/defter-kodu-excel-sablon.php"
                                    class="btn btn-sm btn-success">
                                    <i class="bx bx-download me-1"></i>Defter Kodu Şablonunu İndir
                                </a>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="excelFile" class="form-label">Excel Dosyası <span
                                class="text-danger">*</span></label>
                        <input type="file" class="form-control" id="excelFile" name="excel_file" accept=".xlsx,.xls"
                            required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn btn-success"><i class="bx bx-upload me-1"></i>Yükle</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- İcmal Modal -->
<div class="modal fade" id="icmalModal" tabindex="-1" aria-labelledby="icmalModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="icmalModalLabel"><i class="bx bx-list-check me-2"></i>Bölge Bazlı Defter ve Abone İcmali</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0" id="icmalContent">
                <!-- AJAX ile yüklenecek -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Kapat</button>
            </div>
        </div>
    </div>
</div>

<script src="<?php echo \App\Helper\Helper::assetVersion('views/tanimlamalar/js/defter-kodu.js'); ?>"></script>