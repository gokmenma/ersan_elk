<?php

use App\Helper\Form;
use App\Helper\Helper;
use App\Helper\Security;
use App\Model\DemirbasZimmetModel;
use App\Model\DemirbasModel;
use App\Model\AracZimmetModel;

$ZimmetModel = new DemirbasZimmetModel();
$DemirbasModel = new DemirbasModel();
$AracZimmetModel = new AracZimmetModel();

// Personelin zimmetlerini getir
$zimmetler = $ZimmetModel->getByPersonel($id);
$aracZimmetler = $AracZimmetModel->getHistoryByPersonel($id);

// Araçları zimmetler listesine ekle (normalize ederek)
foreach ($aracZimmetler as $az) {
    $zimmetler[] = (object) [
        'id' => $az->id,
        'demirbas_id' => $az->arac_id,
        'personel_id' => $az->personel_id,
        'teslim_tarihi' => $az->zimmet_tarihi,
        'teslim_miktar' => 1,
        'durum' => ($az->durum === 'aktif' ? 'teslim' : ($az->durum === 'iade_edildi' ? 'iade' : $az->durum)),
        'aciklama' => $az->notlar ?? '',
        'demirbas_no' => $az->plaka,
        'demirbas_adi' => 'ARAÇ: ' . $az->plaka,
        'marka' => $az->marka,
        'model' => $az->model,
        'kategori_adi' => 'Araçlar',
        'iade_tarihi' => $az->iade_tarihi ?? null,
        'is_arac' => true
    ];
}

// Stokta kalan demirbaşlar artık modal açıldığında AJAX (search-in-stock) ile çekilir.

// İstatistikler ve Kategoriler
$stats_per_kategori = [];
$aktifZimmet = 0;
$iadeEdilen = 0;
$kategoriler = [];
$grouped_zimmetler = [];

foreach ($zimmetler as $z) {
    $kat = $z->kategori_adi ?? 'Kategorisiz';

    if (!isset($stats_per_kategori[$kat])) {
        $stats_per_kategori[$kat] = ['aktif' => 0, 'iade' => 0];
    }

    if ($z->durum === 'teslim') {
        $aktifZimmet++;
        $stats_per_kategori[$kat]['aktif']++;
    } else {
        $iadeEdilen++;
        $stats_per_kategori[$kat]['iade']++;
    }

    // Kategori listesi oluştur
    if (!in_array($kat, $kategoriler)) {
        $kategoriler[] = $kat;
    }

    // Gruplama
    if (!isset($grouped_zimmetler[$kat])) {
        $grouped_zimmetler[$kat] = [
            'items' => [],
            'count' => 0
        ];
    }
    $grouped_zimmetler[$kat]['items'][] = $z;
    $grouped_zimmetler[$kat]['count']++;
}
$stats_per_kategori['all'] = ['aktif' => $aktifZimmet, 'iade' => $iadeEdilen];
sort($kategoriler);
?>

<style>
    .zimmet-card {
        border: 1px solid rgba(128, 137, 150, .2) !important;
        border-radius: 12px !important;
        box-shadow: 0 2px 10px rgba(18, 38, 63, .04);
        overflow: hidden;
    }

    .zimmet-stat-chip {
        display: inline-flex;
        align-items: center;
        gap: .4rem;
        background: #f8fafc;
        border: 1px solid rgba(128, 137, 150, .2);
        border-radius: 8px;
        padding: .3rem .65rem;
        font-size: 12px;
        line-height: 1.2;
    }

    .zimmet-stat-chip-label {
        color: #74788d;
        font-size: 11px;
        font-weight: 500;
    }

    .zimmet-stat-chip-value {
        font-weight: 700;
        font-size: 12.5px;
        transition: opacity 0.2s ease;
    }

    .zimmet-action-btn {
        width: 28px;
        height: 28px;
        padding: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 7px;
    }

    .badge-soft-info {
        background-color: #e7f5ff;
        color: #1c7ed6;
    }

    [data-bs-theme="dark"] .zimmet-stat-chip {
        background: rgba(255, 255, 255, .04);
        border-color: var(--dark-ui-border, rgba(255,255,255,.10));
    }
</style>

<div class="row">
    <div class="col-12">
        <div class="card border shadow-sm zimmet-card mb-4">
            <div class="card-header bg-transparent border-bottom py-2 px-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <div class="d-flex align-items-center gap-2">
                            <div class="avatar-xs d-flex align-items-center justify-content-center bg-primary-subtle text-primary rounded-2" style="width:34px;height:34px;font-size:18px;flex-shrink:0;">
                                <i class="bx bx-package"></i>
                            </div>
                            <div>
                                <h5 class="card-title mb-0 text-dark font-size-14 fw-semibold">Zimmet İşlemleri</h5>
                                <div class="font-size-12 text-muted">Personele zimmetlenen demirbaş ve araç kayıtlarını yönetin.</div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <div class="zimmet-stat-chip">
                                <i class="bx bx-check-shield text-warning"></i>
                                <span class="zimmet-stat-chip-label">Aktif Zimmet:</span>
                                <span class="zimmet-stat-chip-value text-warning" id="stat_aktif_count"><?= $aktifZimmet ?></span>
                            </div>
                            <div class="zimmet-stat-chip">
                                <i class="bx bx-history text-success"></i>
                                <span class="zimmet-stat-chip-label">İade Edilen:</span>
                                <span class="zimmet-stat-chip-value text-success" id="stat_iade_count"><?= $iadeEdilen ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <!-- Görünüm Modu -->
                        <div class="segmented-control-container bg-light-subtle" style="padding: 2px;">
                            <input type="radio" class="segmented-control-input" name="zimmetViewMode"
                                id="zimmetViewListe" autocomplete="off" onchange="toggleZimmetView('liste')">
                            <label class="segmented-control-label py-1 px-2 font-size-12" for="zimmetViewListe">
                                <i class="bx bx-list-ul me-1"></i>Liste
                            </label>

                            <input type="radio" class="segmented-control-input" name="zimmetViewMode"
                                id="zimmetViewGruplu" autocomplete="off" checked onchange="toggleZimmetView('gruplu')">
                            <label class="segmented-control-label py-1 px-2 font-size-12" for="zimmetViewGruplu">
                                <i class="bx bx-grid-alt me-1"></i>Gruplu
                            </label>
                        </div>

                        <div class="vr mx-1 d-none d-md-block" style="height: 22px; align-self: center;"></div>

                        <!-- İşlemler -->
                        <div class="action-container d-flex align-items-center gap-2">
                            <button type="button"
                                class="btn btn-sm btn-soft-success d-inline-flex align-items-center gap-1"
                                id="btnExportZimmetExcel" onclick="exportZimmetExcel()" title="Excel'e Aktar" style="height: 34px; border-radius: 8px;">
                                <i class="bx bx-file-blank font-size-16"></i>
                                <span>Excel</span>
                            </button>
                            <button type="button" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1 px-3"
                                id="btnOpenZimmetModal" style="height: 34px; border-radius: 8px;">
                                <i class="bx bx-plus font-size-16"></i>
                                <span>Yeni Zimmet</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Kategori Filtreleri -->
                <div class="d-flex flex-wrap align-items-center gap-2 pt-2 border-top">
                    <span class="font-size-11 fw-semibold text-muted text-uppercase me-1">Kategori:</span>
                    <div class="segmented-control-container bg-light-subtle" id="zimmetKategoriFiltreleri" style="padding: 2px;">
                        <input type="radio" name="katFilter" id="kat_all" class="segmented-control-input" checked
                            onchange="filterZimmetKategori('all', this)">
                        <label for="kat_all" class="segmented-control-label py-1 px-2 font-size-12">Tümü</label>

                        <?php foreach ($kategoriler as $idx => $kat): ?>
                            <input type="radio" name="katFilter" id="kat_<?= $idx ?>" class="segmented-control-input"
                                onchange="filterZimmetKategori('<?= htmlspecialchars($kat, ENT_QUOTES, 'UTF-8') ?>', this)">
                            <label for="kat_<?= $idx ?>"
                                class="segmented-control-label py-1 px-2 font-size-12"><?= htmlspecialchars($kat) ?></label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="card-body p-2">
                <div class="table-responsive">
                    <!-- Gruplu Görünüm -->
                    <table id="tblZimmetlerGruplu" class="table table-hover mb-0 w-100">
                        <thead class="table-light">
                            <tr>
                                <th>Kategori</th>
                                <th>Kayıt Sayısı</th>
                                <th class="text-end">İşlem</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($grouped_zimmetler as $kat_adi => $grup): ?>
                                <?php $row_id = 'grp_zim_' . md5($kat_adi . rand()); ?>
                                <tr class="group-header" data-kategori="<?= htmlspecialchars($kat_adi) ?>"
                                    style="cursor: pointer;" data-bs-toggle="collapse" data-bs-target="#<?= $row_id ?>"
                                    aria-expanded="false">
                                    <td class="fw-bold text-primary">
                                        <i class="bx bx-chevron-right me-1"></i> <?= htmlspecialchars($kat_adi) ?>
                                    </td>
                                    <td><span class="badge bg-secondary"><?= $grup['count'] ?> Adet</span></td>
                                    <td class="text-end"><i class="bx bx-chevron-down"></i></td>
                                </tr>
                                <tr class="collapse group-content" id="<?= $row_id ?>"
                                    data-kategori="<?= htmlspecialchars($kat_adi) ?>">
                                    <td colspan="3" class="p-0">
                                        <div class="p-3 bg-light">
                                            <table class="table table-sm table-bordered bg-white mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>Demirbaş Adı</th>
                                                        <th>Marka/Model</th>
                                                        <th class="text-center">Miktar</th>
                                                        <th>Teslim Tarihi</th>
                                                        <th>İade Tarihi</th>
                                                        <th class="text-center">Durum</th>
                                                        <th class="text-center">İşlem</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($grup['items'] as $zimmet): ?>
                                                        <?php
                                                        $enc_id = Security::encrypt($zimmet->id);
                                                        $teslimTarihi = date('d.m.Y', strtotime($zimmet->teslim_tarihi));
                                                        $iadeTarihi = $zimmet->iade_tarihi ? date('d.m.Y', strtotime($zimmet->iade_tarihi)) : '-';
                                                        ?>
                                                        <tr data-id="<?= $enc_id ?>">
                                                            <td class="fw-medium">
                                                                <?= htmlspecialchars($zimmet->demirbas_adi ?? '-') ?>
                                                            </td>
                                                            <td><?= htmlspecialchars(($zimmet->marka ?? '') . ' ' . ($zimmet->model ?? '')) ?>
                                                            </td>
                                                            <td class="text-center"><?= $zimmet->teslim_miktar ?? 1 ?></td>
                                                            <td><?= $teslimTarihi ?></td>
                                                            <td><?= $iadeTarihi ?></td>
                                                            <td class="text-center">
                                                                <?php if ($zimmet->durum === 'teslim'): ?>
                                                                    <span class="badge badge-soft-warning px-2"><i
                                                                            class="bx bx-time-five me-1"></i>Zimmetli</span>
                                                                <?php elseif ($zimmet->durum === 'iade'): ?>
                                                                    <span class="badge badge-soft-success px-2"><i
                                                                            class="bx bx-check-circle me-1"></i>İade Edildi</span>
                                                                <?php elseif ($zimmet->durum === 'kayip'): ?>
                                                                    <span class="badge badge-soft-danger px-2"><i
                                                                            class="bx bx-error-circle me-1"></i>Kayıp</span>
                                                                <?php else: ?>
                                                                    <span
                                                                        class="badge badge-soft-secondary px-2"><?= htmlspecialchars($zimmet->durum) ?></span>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td class="text-center text-nowrap">
                                                                <?php if ($zimmet->durum === 'teslim' && !($zimmet->is_arac ?? false)): ?>
                                                                    <button type="button"
                                                                        class="btn btn-sm btn-info btn-personel-zimmet-iade"
                                                                        data-id="<?= $enc_id ?>"
                                                                        data-demirbas="<?= htmlspecialchars($zimmet->demirbas_adi ?? '') ?>"
                                                                        data-miktar="<?= $zimmet->teslim_miktar ?? 1 ?>"
                                                                        title="İade Al">
                                                                        <i data-feather="rotate-ccw" class="icon-xs"></i>
                                                                    </button>
                                                                <?php endif; ?>
                                                                <?php if (!($zimmet->is_arac ?? false)): ?>
                                                                    <button type="button"
                                                                        class="btn btn-sm btn-secondary btn-personel-zimmet-detay"
                                                                        data-id="<?= $enc_id ?>" title="Detay">
                                                                        <i class="bx bx-list-ul"></i>
                                                                    </button>
                                                                    <button type="button"
                                                                        class="btn btn-sm btn-danger btn-personel-zimmet-sil"
                                                                        data-id="<?= $enc_id ?>" title="Sil">
                                                                        <i data-feather="trash-2" class="icon-xs"></i>
                                                                    </button>
                                                                <?php else: ?>
                                                                    <a href="index.php?p=arac-takip/list" 
                                                                       class="btn btn-sm btn-soft-primary" title="Araç Listesi">
                                                                        <i class="bx bx-right-arrow-alt"></i>
                                                                    </a>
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
                    <table id="tblZimmetlerListe" class="table datatable table-hover mb-0 w-100 d-none">
                        <thead class="table-light">
                            <tr>
                                <th data-filter="select">Kategori</th>
                                <th data-filter="string">Demirbaş Adı</th>
                                <th data-filter="string">Marka/Model</th>
                                <th class="text-center" data-filter="number">Miktar</th>
                                <th data-filter="date">Teslim Tarihi</th>
                                <th data-filter="date">İade Tarihi</th>
                                <th class="text-center" data-filter="select">Durum</th>
                                <th class="text-center">İşlem</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($zimmetler)): ?>
                                <?php foreach ($zimmetler as $zimmet): ?>
                                    <?php
                                    $enc_id = Security::encrypt($zimmet->id);
                                    $teslimTarihi = date('d.m.Y', strtotime($zimmet->teslim_tarihi));
                                    $iadeTarihi = $zimmet->iade_tarihi ? date('d.m.Y', strtotime($zimmet->iade_tarihi)) : '-';
                                    ?>
                                    <tr data-id="<?= $enc_id ?>"
                                        data-kategori="<?= htmlspecialchars($zimmet->kategori_adi ?? 'Kategorisiz') ?>">
                                        <td>
                                            <span class="badge bg-soft-primary text-primary">
                                                <?= htmlspecialchars($zimmet->kategori_adi ?? 'Kategorisiz') ?>
                                            </span>
                                        </td>
                                        <td class="fw-medium"><?= htmlspecialchars($zimmet->demirbas_adi ?? '-') ?></td>
                                        <td><?= htmlspecialchars(($zimmet->marka ?? '') . ' ' . ($zimmet->model ?? '')) ?></td>
                                        <td class="text-center"><?= $zimmet->teslim_miktar ?? 1 ?></td>
                                        <td><?= $teslimTarihi ?></td>
                                        <td><?= $iadeTarihi ?></td>
                                        <td class="text-center">
                                            <?php if ($zimmet->durum === 'teslim'): ?>
                                                <span class="badge badge-soft-warning px-2"><i
                                                        class="bx bx-time-five me-1"></i>Zimmetli</span>
                                            <?php elseif ($zimmet->durum === 'iade'): ?>
                                                <span class="badge badge-soft-success px-2"><i
                                                        class="bx bx-check-circle me-1"></i>İade Edildi</span>
                                            <?php elseif ($zimmet->durum === 'kayip'): ?>
                                                <span class="badge badge-soft-danger px-2"><i
                                                        class="bx bx-error-circle me-1"></i>Kayıp</span>
                                            <?php else: ?>
                                                <span
                                                    class="badge badge-soft-secondary px-2"><?= htmlspecialchars($zimmet->durum) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <?php if ($zimmet->durum === 'teslim' && !($zimmet->is_arac ?? false)): ?>
                                                <button type="button" class="btn btn-sm btn-soft-info zimmet-action-btn btn-personel-zimmet-iade"
                                                    data-id="<?= $enc_id ?>"
                                                    data-demirbas="<?= htmlspecialchars($zimmet->demirbas_adi ?? '') ?>"
                                                    data-miktar="<?= $zimmet->teslim_miktar ?? 1 ?>" title="İade Al">
                                                    <i data-feather="rotate-ccw" class="icon-xs"></i>
                                                </button>
                                            <?php endif; ?>
                                            <?php if (!($zimmet->is_arac ?? false)): ?>
                                                <button type="button" class="btn btn-sm btn-soft-secondary zimmet-action-btn btn-personel-zimmet-detay"
                                                    data-id="<?= $enc_id ?>" title="Detay">
                                                    <i class="bx bx-list-ul"></i>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-soft-danger zimmet-action-btn btn-personel-zimmet-sil"
                                                    data-id="<?= $enc_id ?>" title="Sil">
                                                    <i data-feather="trash-2" class="icon-xs"></i>
                                                </button>
                                            <?php else: ?>
                                                <a href="index.php?p=arac-takip/list" 
                                                   class="btn btn-sm btn-soft-primary zimmet-action-btn" title="Araç Listesi">
                                                    <i class="bx bx-right-arrow-alt"></i>
                                                </a>
                                            <?php endif; ?>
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
</div>

<script>
    function toggleZimmetView(mode) {
        var grupluTbl = document.getElementById('tblZimmetlerGruplu');
        var listeTbl = document.getElementById('tblZimmetlerListe');
        var listeWrapper = document.getElementById('tblZimmetlerListe_wrapper');

        if (mode === 'liste') {
            if (grupluTbl) grupluTbl.classList.add('d-none');
            if (listeTbl) listeTbl.classList.remove('d-none');
            if (listeWrapper) listeWrapper.classList.remove('d-none');
            localStorage.setItem('zimmetViewMode', 'liste');

            if (window.jQuery && $.fn && $.fn.DataTable && $.fn.DataTable.isDataTable('#tblZimmetlerListe')) {
                setTimeout(function () {
                    $('#tblZimmetlerListe').DataTable().columns.adjust();
                }, 40);
            }
        } else {
            if (listeTbl) listeTbl.classList.add('d-none');
            if (listeWrapper) listeWrapper.classList.add('d-none');
            if (grupluTbl) grupluTbl.classList.remove('d-none');
            localStorage.setItem('zimmetViewMode', 'gruplu');
        }
    }

    function exportZimmetExcel() {
        var personelId = '<?= $id ?>';
        var activeInput = document.querySelector('input[name="katFilter"]:checked');
        var label = document.querySelector('label[for="' + (activeInput ? activeInput.id : '') + '"]');
        var activeKat = label ? label.innerText.trim() : 'Tümü';

        var katParam = (activeKat === 'Tümü') ? '' : activeKat;
        var url = 'views/personel/export-zimmet-excel.php?personel_id=' + personelId + '&kategori=' + encodeURIComponent(katParam);
        window.location.href = url;
    }

    const zimmetStats = <?= json_encode($stats_per_kategori) ?>;

    function filterZimmetKategori(kategori, el) {
        // İstatistikleri güncelle
        const stats = zimmetStats[kategori] || { aktif: 0, iade: 0 };
        const aktifEl = document.getElementById('stat_aktif_count');
        const iadeEl = document.getElementById('stat_iade_count');

        if (aktifEl && iadeEl) {
            aktifEl.style.opacity = 0;
            iadeEl.style.opacity = 0;
            setTimeout(() => {
                aktifEl.innerText = stats.aktif;
                iadeEl.innerText = stats.iade;
                aktifEl.style.opacity = 1;
                iadeEl.style.opacity = 1;
            }, 150);
        }

        // Gruplu görünüm filtresi
        document.querySelectorAll('#tblZimmetlerGruplu .group-header').forEach(row => {
            var match = (kategori === 'all' || row.dataset.kategori === kategori);
            row.classList.toggle('d-none', !match);
        });
        document.querySelectorAll('#tblZimmetlerGruplu .group-content').forEach(row => {
            if (kategori !== 'all' && row.dataset.kategori !== kategori) {
                row.classList.remove('show');
                row.classList.add('d-none');
            } else {
                row.classList.remove('d-none');
            }
        });

        // Liste görünüm filtresi (DataTables API varsa onu kullan, yoksa DOM)
        if (window.jQuery && $.fn && $.fn.DataTable && $.fn.DataTable.isDataTable('#tblZimmetlerListe')) {
            var dt = $('#tblZimmetlerListe').DataTable();
            if (kategori === 'all') {
                dt.column(0).search('').draw();
            } else {
                var escaped = $.fn.dataTable.util.escapeRegex(kategori);
                dt.column(0).search('^\\s*' + escaped + '\\s*$', true, false).draw();
            }
        } else {
            document.querySelectorAll('#tblZimmetlerListe tbody tr').forEach(row => {
                var match = (kategori === 'all' || row.dataset.kategori === kategori);
                row.classList.toggle('d-none', !match);
            });
        }
    }

    // Sayfa yüklendiğinde tercihi uygula
    (function () {
        var savedMode = localStorage.getItem('zimmetViewMode') || 'gruplu';

        if (savedMode === 'liste') {
            if (document.getElementById('zimmetViewListe')) document.getElementById('zimmetViewListe').checked = true;
        } else {
            if (document.getElementById('zimmetViewGruplu')) document.getElementById('zimmetViewGruplu').checked = true;
        }

        toggleZimmetView(savedMode);
        // DataTables başlatıldıktan sonra görünüm wrapper'ını senkronize et
        setTimeout(function () {
            toggleZimmetView(savedMode);
        }, 120);
    })();
</script>

<!-- Yeni Zimmet Ekle Modal -->
<div class="modal fade" id="modalPersonelZimmetEkle" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title"><i data-feather="repeat" class="me-2"></i>Personele Zimmet Ver</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="formPersonelZimmetEkle">
                <input type="hidden" name="personel_id" value="<?= $id ?>">
                <div class="modal-body">
                    <div class="alert alert-info p-2 mb-3">
                        <small><i class="bx bx-info-circle me-1"></i> Zimmetlenen miktar stoktan düşülecektir.</small>
                    </div>

                    <div class="mb-3">
                        <?php
                        echo Form::FormSelect2(
                            'demirbas_id',
                            [],
                            '',
                            'Demirbaş Seçin *',
                            'package',
                            'key',
                            '',
                            'form-select',
                            true,
                            'width:100%'
                        );
                        ?>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <?= Form::FormFloatInput(
                                'number',
                                'teslim_miktar',
                                '1',
                                'Miktar',
                                'Teslim Miktarı *',
                                'hash',
                                'form-control',
                                true,
                                null,
                                'on',
                                false,
                                'min="1"'
                            ) ?>
                            <div class="mt-1">
                                <small class="text-muted">Stoktaki Kalan: <span id="personelKalanMiktar"
                                        class="fw-bold">-</span></small>
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <?= Form::FormFloatInput(
                                'text',
                                'teslim_tarihi',
                                date('d.m.Y'),
                                'Tarih',
                                'Teslim Tarihi *',
                                'calendar',
                                'form-control flatpickr',
                                true,
                                null,
                                'on',
                                false
                            ) ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <?= Form::FormFloatTextarea(
                            'aciklama',
                            '',
                            'Notlar...',
                            'Açıklama',
                            'file-text',
                            'form-control',
                            false,
                            '80px',
                            2
                        ) ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="button" class="btn btn-warning" id="btnPersonelZimmetKaydet">
                        <i data-feather="check" class="me-1 icon-xs"></i>Zimmet Ver
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- İade Modal -->
<div class="modal fade" id="modalPersonelIade" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title"><i data-feather="rotate-ccw" class="me-2"></i>Zimmet İade Al</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="formPersonelIade">
                <input type="hidden" name="zimmet_id" id="personel_iade_zimmet_id">
                <div class="modal-body">
                    <div class="alert alert-secondary mb-3">
                        <strong>Demirbaş:</strong> <span id="personel_iade_demirbas_adi">-</span><br>
                        <strong>Teslim Miktarı:</strong> <span id="personel_iade_miktar_goster">-</span>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <?= Form::FormFloatInput(
                                'number',
                                'iade_miktar',
                                '1',
                                'Miktar',
                                'İade Miktarı *',
                                'hash',
                                'form-control',
                                true,
                                null,
                                'on',
                                false,
                                'min="1"'
                            ) ?>
                        </div>
                        <div class="col-md-6 mb-3">
                            <?= Form::FormFloatInput(
                                'text',
                                'iade_tarihi',
                                date('d.m.Y'),
                                'Tarih',
                                'İade Tarihi *',
                                'calendar',
                                'form-control flatpickr',
                                true,
                                null,
                                'on',
                                false
                            ) ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <?= Form::FormFloatTextarea(
                            'iade_aciklama',
                            '',
                            'İade notu...',
                            'Açıklama',
                            'file-text',
                            'form-control',
                            false,
                            '80px',
                            2
                        ) ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                    <button type="button" class="btn btn-info" id="btnPersonelIadeKaydet">
                        <i data-feather="rotate-ccw" class="me-1 icon-xs"></i>İade Al
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include_once __DIR__ . '/../../demirbas/modal/zimmet-detay-modal.php'; ?>