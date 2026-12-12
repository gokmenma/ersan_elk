<?php
require_once __DIR__ . '/../../Autoloader.php';

use App\Model\PersonelModel;
use App\Model\TanimlamalarModel;
use App\Service\Gate;

$Personel = new PersonelModel();
$Tanimlamalar = new TanimlamalarModel();
$personeller = $Personel->all(false, 'demirbas');

$sayacKatIds = [];
foreach ($Tanimlamalar->getDemirbasKategorileri() as $kat) {
	$katAdiLower = mb_strtolower($kat->tur_adi, 'UTF-8');
	if (str_contains($katAdiLower, 'sayaç') || str_contains($katAdiLower, 'sayac')) {
		$sayacKatIds[] = (string) $kat->id;
	}
}

$topluSilYetkisi = Gate::allows('demirbas_toplu_islem_sil');

$maintitle = "Sayaçlar";
$title = "Sayaç Deposu";
?>
<script>try { document.documentElement.classList.toggle('sayac-depo-summary-hidden', localStorage.getItem('sayac_depo_summary_cards_state') === 'hidden'); } catch (e) {}</script>
<style>
#summaryCardsContainer { overflow: hidden; max-height: 1100px; opacity: 1; transition: max-height .3s ease, opacity .3s ease, margin .3s ease; }
.sayac-depo-summary-hidden #summaryCardsContainer { max-height: 0 !important; opacity: 0; margin-top: 0 !important; margin-bottom: 0 !important; pointer-events: none; }
@media (prefers-reduced-motion: reduce) { #summaryCardsContainer { transition: none; } }
#summaryCardsContainer .summary-group { display: none; }
#summaryCardsContainer .summary-group.is-active { display: flex; }
#sayacDepoListCard .table tbody tr { cursor: pointer; }
#kaskiTarihTable td.details-control i { transition: transform .2s ease; }
#kaskiTarihTable tr.shown td.details-control i { transform: rotate(90deg); }
.personel-tarih-row .expand-chevron { transition: transform .2s ease; }
</style>

<?php include 'layouts/breadcrumb.php'; ?>

<div class="container-fluid">
	<div class="row align-items-center mb-3">
		<div class="col-lg-5 col-12 d-flex align-items-center gap-3">
			<div class="p-2 bg-primary-subtle text-primary rounded-3 border border-primary-subtle d-flex align-items-center justify-content-center shadow-sm flex-shrink-0" style="width: 44px; height: 44px;">
				<i class="bx bx-tachometer fs-4 text-primary"></i>
			</div>
			<div>
				<h4 class="mb-0 fw-bold text-dark font-size-16">Sayaç Deposu</h4>
				<p class="text-muted mb-0 font-size-12">KASKİ'den alınan sayaçların depo, personel ve hareket takibi</p>
			</div>
		</div>

		<div class="personel-action-toolbar col-lg-7 col-12 d-flex align-items-center justify-content-lg-end flex-wrap gap-2 mt-2 mt-lg-0">
			<button type="button" class="btn btn-primary top-action-btn shadow-sm text-white d-flex align-items-center gap-1" id="btnSayacEkle">
				<i class="bx bx-plus font-size-16"></i> Sayaç Gir
			</button>
			<button type="button" class="btn btn-outline-secondary bg-white top-action-btn shadow-sm align-items-center gap-1 depo-only-action d-none" id="btnPersoneleZimmetle">
				<i class="bx bx-user-check font-size-16 text-primary"></i> Personele Zimmetle
			</button>
			<button type="button" class="btn btn-outline-secondary bg-white top-action-btn shadow-sm align-items-center gap-1 depo-only-action d-none" id="btnSayacKaskiyeTeslim">
				<i class="bx bx-buildings font-size-16 text-primary"></i> Kaskiye İade Et
			</button>

			<div class="dropdown d-inline-block">
				<button type="button" class="btn btn-outline-secondary bg-white top-action-btn dropdown-toggle shadow-sm" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
					<i class="bx bx-cog font-size-16 text-primary"></i> İşlemler
				</button>
				<div class="dropdown-menu dropdown-menu-end shadow-lg border-0">
					<button type="button" class="dropdown-item d-flex align-items-center" id="btnHurdaSayacIade">
						<i class="bx bx-recycle me-2 font-size-16 text-danger"></i> Hurda Sayaç İade Al
					</button>
					<button type="button" class="dropdown-item d-flex align-items-center" id="exportExcel">
						<i class="bx bx-file me-2 font-size-16 text-success"></i> Excel'e Aktar
					</button>
					<?php if ($topluSilYetkisi): ?>
						<div class="dropdown-divider depo-only-action d-none"></div>
						<button type="button" class="dropdown-item d-flex align-items-center text-danger depo-only-action d-none" id="btnTopluSilSayac">
							<i class="bx bx-trash me-2 font-size-16"></i> Seçilenleri Sil
						</button>
					<?php endif; ?>
				</div>
			</div>

			<button type="button" class="btn btn-outline-secondary bg-white top-icon-btn shadow-sm" id="btnToggleSummaryCards" title="Özet Kartları Gizle" aria-label="Özet Kartları Göster/Gizle" aria-expanded="true">
				<i class="bx bx-chevron-up"></i>
			</button>
		</div>
	</div>

	<div id="summaryCardsContainer" class="mb-3">
		<div class="row g-3 summary-group" data-summary-tab="kaski">
			<div class="col-12 col-sm-6 col-xl-3">
				<div class="card summary-kpi-card h-100 mb-0">
					<div class="card-body">
						<div class="d-flex justify-content-between align-items-start">
							<div><span class="summary-kpi-label">KASKİ'den Alınan</span><h3 class="summary-kpi-value" id="kaskiSummaryToplamAlinan">-</h3></div>
							<div class="summary-kpi-icon bg-primary-subtle"><i class="bx bx-download"></i></div>
						</div>
						<div class="d-flex justify-content-between align-items-center">
							<span class="summary-kpi-subtext">Depoya giren yeni sayaç</span>
						</div>
					</div>
				</div>
			</div>
			<div class="col-12 col-sm-6 col-xl-3">
				<div class="card summary-kpi-card h-100 mb-0">
					<div class="card-body">
						<div class="d-flex justify-content-between align-items-start">
							<div><span class="summary-kpi-label">KASKİ'ye İade</span><h3 class="summary-kpi-value text-success" id="kaskiSummaryIadeEdilen">-</h3></div>
							<div class="summary-kpi-icon bg-success-subtle"><i class="bx bx-upload"></i></div>
						</div>
						<div class="d-flex justify-content-between align-items-center">
							<span class="summary-kpi-subtext">Teslim edilen hurda sayaç</span>
						</div>
					</div>
				</div>
			</div>
			<div class="col-12 col-sm-6 col-xl-3">
				<div class="card summary-kpi-card h-100 mb-0">
					<div class="card-body">
						<div class="d-flex justify-content-between align-items-start">
							<div><span class="summary-kpi-label">Bakiye (Fark)</span><h3 class="summary-kpi-value text-danger" id="kaskiSummaryFark">-</h3></div>
							<div class="summary-kpi-icon bg-danger-subtle"><i class="bx bx-calculator"></i></div>
						</div>
						<div class="d-flex justify-content-between align-items-center">
							<span class="summary-kpi-subtext">Alınan − iade edilen</span>
						</div>
					</div>
				</div>
			</div>
			<div class="col-12 col-sm-6 col-xl-3">
				<div class="card summary-kpi-card h-100 mb-0">
					<div class="card-body">
						<div class="d-flex justify-content-between align-items-start">
							<div><span class="summary-kpi-label">İade Oranı</span><h3 class="summary-kpi-value" id="kaskiSummaryOran">-</h3></div>
							<div class="summary-kpi-icon bg-warning-subtle"><i class="bx bx-pie-chart-alt-2"></i></div>
						</div>
						<div class="d-flex justify-content-between align-items-center">
							<span class="summary-kpi-subtext">İade edilen / alınan</span>
							<span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">KASKİ</span>
						</div>
					</div>
				</div>
			</div>
		</div>

		<div class="row g-3 summary-group" data-summary-tab="depo">
			<div class="col-12 col-sm-6 col-xl-3">
				<div class="card summary-kpi-card h-100 mb-0">
					<div class="card-body">
						<div class="d-flex justify-content-between align-items-start">
							<div><span class="summary-kpi-label">Toplam Alınan Yeni</span><h3 class="summary-kpi-value" id="sayacCardToplamGiren">-</h3></div>
							<div class="summary-kpi-icon bg-primary-subtle"><i class="bx bx-package"></i></div>
						</div>
						<div class="d-flex justify-content-between align-items-center">
							<span class="summary-kpi-subtext">Takılan: <strong id="sayacCardTakilan">-</strong> · Kayıp: <strong id="sayacCardKayipYeni">-</strong></span>
							<button type="button" class="btn btn-sm btn-subtle-primary rounded-pill px-2 py-0 d-flex align-items-center gap-1 summary-pill-btn sayac-quick-filter" data-status="">
								<i class="bx bx-layer"></i> Tümü
							</button>
						</div>
					</div>
				</div>
			</div>
			<div class="col-12 col-sm-6 col-xl-3">
				<div class="card summary-kpi-card h-100 mb-0">
					<div class="card-body">
						<div class="d-flex justify-content-between align-items-start">
							<div><span class="summary-kpi-label">Depodaki Yeni</span><h3 class="summary-kpi-value text-success" id="sayacCardDepoKalan">-</h3></div>
							<div class="summary-kpi-icon bg-success-subtle"><i class="bx bx-store-alt"></i></div>
						</div>
						<div class="d-flex justify-content-between align-items-center">
							<span class="summary-kpi-subtext">Personelde: <strong id="sayacCardPersonelZimmetli">-</strong></span>
							<button type="button" class="btn btn-sm btn-subtle-success rounded-pill px-2 py-0 d-flex align-items-center gap-1 summary-pill-btn sayac-quick-filter" data-status="yeni">
								<i class="bx bx-check-circle"></i> Yeni
							</button>
						</div>
					</div>
				</div>
			</div>
			<div class="col-12 col-sm-6 col-xl-3">
				<div class="card summary-kpi-card h-100 mb-0">
					<div class="card-body">
						<div class="d-flex justify-content-between align-items-start">
							<div><span class="summary-kpi-label">Depodaki Hurda</span><h3 class="summary-kpi-value text-danger" id="sayacCardHurda">-</h3></div>
							<div class="summary-kpi-icon bg-danger-subtle"><i class="bx bx-recycle"></i></div>
						</div>
						<div class="d-flex justify-content-between align-items-center">
							<span class="summary-kpi-subtext">Personelde: <strong id="sayacCardPersonelHurda">-</strong></span>
							<button type="button" class="btn btn-sm btn-subtle-danger rounded-pill px-2 py-0 d-flex align-items-center gap-1 summary-pill-btn sayac-quick-filter" data-status="hurda">
								<i class="bx bx-recycle"></i> Hurda
							</button>
						</div>
					</div>
				</div>
			</div>
			<div class="col-12 col-sm-6 col-xl-3">
				<div class="card summary-kpi-card h-100 mb-0">
					<div class="card-body">
						<div class="d-flex justify-content-between align-items-start">
							<div><span class="summary-kpi-label">Toplam Hurda</span><h3 class="summary-kpi-value" id="sayacCardToplamHurda">-</h3></div>
							<div class="summary-kpi-icon bg-warning-subtle"><i class="bx bx-trash-alt"></i></div>
						</div>
						<div class="d-flex justify-content-between align-items-center">
							<span class="summary-kpi-subtext">KASKİ'ye teslim: <strong id="sayacCardKaskiyeTeslim">-</strong></span>
							<span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Hurda Akışı</span>
						</div>
					</div>
				</div>
			</div>
		</div>

		<div class="row g-3 summary-group" data-summary-tab="personel">
			<div class="col-12 col-sm-6 col-xl-3">
				<div class="card summary-kpi-card h-100 mb-0">
					<div class="card-body">
						<div class="d-flex justify-content-between align-items-start">
							<div><span class="summary-kpi-label">Personele Verilen</span><h3 class="summary-kpi-value" id="persKpiVerilen">-</h3></div>
							<div class="summary-kpi-icon bg-primary-subtle"><i class="bx bx-user-check"></i></div>
						</div>
						<div class="d-flex justify-content-between align-items-center">
							<span class="summary-kpi-subtext">Takılan: <strong id="persKpiTakilan">-</strong></span>
						</div>
					</div>
				</div>
			</div>
			<div class="col-12 col-sm-6 col-xl-3">
				<div class="card summary-kpi-card h-100 mb-0">
					<div class="card-body">
						<div class="d-flex justify-content-between align-items-start">
							<div><span class="summary-kpi-label">Elde Kalan Yeni</span><h3 class="summary-kpi-value text-warning" id="persKpiEldeYeni">-</h3></div>
							<div class="summary-kpi-icon bg-warning-subtle"><i class="bx bx-package"></i></div>
						</div>
						<div class="d-flex justify-content-between align-items-center">
							<span class="summary-kpi-subtext">Henüz takılmamış</span>
						</div>
					</div>
				</div>
			</div>
			<div class="col-12 col-sm-6 col-xl-3">
				<div class="card summary-kpi-card h-100 mb-0">
					<div class="card-body">
						<div class="d-flex justify-content-between align-items-start">
							<div><span class="summary-kpi-label">Toplam Hurda</span><h3 class="summary-kpi-value" id="persKpiHurda">-</h3></div>
							<div class="summary-kpi-icon bg-info-subtle"><i class="bx bx-recycle"></i></div>
						</div>
						<div class="d-flex justify-content-between align-items-center">
							<span class="summary-kpi-subtext">Teslim edilen: <strong id="persKpiTeslimHurda">-</strong></span>
						</div>
					</div>
				</div>
			</div>
			<div class="col-12 col-sm-6 col-xl-3">
				<div class="card summary-kpi-card h-100 mb-0">
					<div class="card-body">
						<div class="d-flex justify-content-between align-items-start">
							<div><span class="summary-kpi-label">Elde Kalan Hurda</span><h3 class="summary-kpi-value text-danger" id="persKpiEldeHurda">-</h3></div>
							<div class="summary-kpi-icon bg-danger-subtle"><i class="bx bx-error"></i></div>
						</div>
						<div class="d-flex justify-content-between align-items-center">
							<span class="summary-kpi-subtext">Depoya teslim bekleyen</span>
							<span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Takip</span>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>

	<div class="card summary-kpi-card mb-3" id="sayacDepoListCard">
		<div class="card-header bg-transparent border-0 px-3 py-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
			<ul class="nav segment-control" id="sayacDepoTab" role="tablist">
				<li class="nav-item" role="presentation">
					<button class="nav-link active" id="kaski-tab" data-bs-toggle="tab" data-bs-target="#kaskiPane" data-tab-key="kaski" type="button" role="tab" aria-controls="kaskiPane" aria-selected="true">
						<i class="bx bx-building-house"></i> Kaski
					</button>
				</li>
				<li class="nav-item" role="presentation">
					<button class="nav-link" id="depo-tab" data-bs-toggle="tab" data-bs-target="#depoPane" data-tab-key="depo" type="button" role="tab" aria-controls="depoPane" aria-selected="false">
						<i class="bx bx-store-alt"></i> Bizim Depo
					</button>
				</li>
				<li class="nav-item" role="presentation">
					<button class="nav-link" id="personel-tab" data-bs-toggle="tab" data-bs-target="#personelPane" data-tab-key="personel" type="button" role="tab" aria-controls="personelPane" aria-selected="false">
						<i class="bx bx-user"></i> Personel
					</button>
				</li>
				<li class="nav-item" role="presentation">
					<button class="nav-link" id="hareket-tab" data-bs-toggle="tab" data-bs-target="#hareketPane" data-tab-key="hareket" type="button" role="tab" aria-controls="hareketPane" aria-selected="false">
						<i class="bx bx-history"></i> Hareketler
					</button>
				</li>
			</ul>

			<div class="d-flex align-items-center gap-2 ms-auto flex-wrap">
				<span class="dt-soft-loading-label d-none" id="sayacDepoYukleniyor" role="status" aria-live="polite">
					<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Yükleniyor
				</span>
				<div class="segment-control tab-toolbar d-none" data-toolbar-tab="depo" role="group" aria-label="Depo durum filtresi">
					<input type="radio" class="btn-check" name="sayac-status-filter" id="filter-all" value="" checked>
					<label class="btn" for="filter-all"><i class="bx bx-list-check"></i> Tümü</label>
					<input type="radio" class="btn-check" name="sayac-status-filter" id="filter-depo-yeni" value="yeni">
					<label class="btn" for="filter-depo-yeni"><i class="bx bx-package"></i> Yeni</label>
					<input type="radio" class="btn-check" name="sayac-status-filter" id="filter-hurda" value="hurda">
					<label class="btn" for="filter-hurda"><i class="bx bx-recycle"></i> Hurda</label>
				</div>

				<div class="segment-control tab-toolbar d-none" data-toolbar-tab="hareket" role="group" aria-label="Hareket türü filtresi">
					<input type="radio" class="btn-check" name="hareket-status-filter" id="hareket-filter-all" value="" checked>
					<label class="btn" for="hareket-filter-all"><i class="bx bx-list-check"></i> Tümü</label>
					<input type="radio" class="btn-check" name="hareket-status-filter" id="hareket-filter-kaski" value="kaski">
					<label class="btn" for="hareket-filter-kaski"><i class="bx bx-building-house"></i> Kaski</label>
					<input type="radio" class="btn-check" name="hareket-status-filter" id="hareket-filter-depo" value="depo">
					<label class="btn" for="hareket-filter-depo"><i class="bx bx-store-alt"></i> Depo</label>
					<input type="radio" class="btn-check" name="hareket-status-filter" id="hareket-filter-zimmet" value="zimmet">
					<label class="btn" for="hareket-filter-zimmet"><i class="bx bx-user-check"></i> Zimmet</label>
				</div>

				<div class="segment-control tab-toolbar d-none" data-toolbar-tab="hareket" role="group" aria-label="Hareket görünümü">
					<input type="radio" class="btn-check" name="hareket-view-mode" id="hareket-view-grouped" value="grouped" checked>
					<label class="btn" for="hareket-view-grouped" title="Personel ve gün bazında grupla"><i class="bx bx-grid-alt"></i> Grup</label>
					<input type="radio" class="btn-check" name="hareket-view-mode" id="hareket-view-list" value="list">
					<label class="btn" for="hareket-view-list" title="Tüm hareketleri listele"><i class="bx bx-list-ul"></i> Liste</label>
				</div>

				<?php if ($topluSilYetkisi): ?>
					<button type="button" class="btn btn-sm btn-subtle-danger px-2.5 py-1.5 align-items-center gap-1 rounded-3 fw-semibold shadow-xs d-none" id="btnTopluSilHareket" title="Seçili hareketleri sil">
						<i class="bx bx-trash font-size-15"></i> <span class="font-size-12">Seçilenleri Sil</span>
					</button>
				<?php endif; ?>

				<button type="button" class="btn btn-sm btn-subtle-success px-2.5 py-1.5 d-flex align-items-center gap-1 rounded-3 fw-semibold shadow-xs" id="btnHeaderExportExcel" title="Excel'e Aktar">
					<i class="bx bx-file font-size-15"></i> <span class="d-none d-sm-inline font-size-12">Excel</span>
				</button>
			</div>
		</div>

		<div class="card-body p-3 pt-0">
			<div class="tab-content">
				<div class="tab-pane fade show active" id="kaskiPane" role="tabpanel" aria-labelledby="kaski-tab">
					<div class="table-responsive">
						<table id="kaskiTarihTable" class="table table-bordered table-hover nowrap align-middle w-100 mb-0" data-dt-loader="off">
							<thead>
								<tr>
									<th class="text-center" style="width: 44px;" data-filter="none"></th>
									<th data-filter="date">Tarih</th>
									<th data-filter="string">İşlem</th>
									<th class="text-center" data-filter="string">Yön</th>
									<th class="text-center" data-filter="number">Adet</th>
								</tr>
							</thead>
							<tbody></tbody>
						</table>
					</div>
				</div>

				<div class="tab-pane fade" id="depoPane" role="tabpanel" aria-labelledby="depo-tab">
					<div class="table-responsive">
						<table id="depoSayacTable" class="table table-bordered table-hover nowrap align-middle w-100 mb-0" data-dt-loader="off">
							<thead>
								<tr>
									<th class="text-center" style="width: 44px;" data-filter="none">
										<div class="custom-checkbox-container d-inline-block">
											<input type="checkbox" class="custom-checkbox-input" id="selectAllSayac" aria-label="Tümünü seç">
											<label class="custom-checkbox-label" for="selectAllSayac"></label>
										</div>
									</th>
									<th data-filter="string">Sayaç Adı</th>
									<th data-filter="string">Marka / Model</th>
									<th data-filter="string">Seri / Abone No</th>
									<th class="text-center" data-filter="none">Stok</th>
									<th class="text-center" data-filter="select">Durum</th>
									<th data-filter="string">Açıklama</th>
									<th data-filter="date">Tarih</th>
									<th class="text-center" style="width: 130px;" data-filter="none">İşlemler</th>
								</tr>
							</thead>
							<tbody></tbody>
						</table>
					</div>
				</div>

				<div class="tab-pane fade" id="personelPane" role="tabpanel" aria-labelledby="personel-tab">
					<div class="table-responsive">
						<table id="sayacPersonelTable" class="table table-bordered table-hover nowrap align-middle w-100 mb-0" data-dt-loader="off">
							<thead>
								<tr>
									<th class="text-center" style="width: 50px;" data-filter="none">Sıra</th>
									<th data-filter="string">Personel</th>
									<th class="text-center" data-filter="number">Aldığı Yeni</th>
									<th class="text-center" data-filter="number">Taktığı</th>
									<th class="text-center" data-filter="number">Elinde Yeni</th>
									<th class="text-center" data-filter="number">Aldığı Hurda</th>
									<th class="text-center" data-filter="number">Teslim Hurda</th>
									<th class="text-center" data-filter="number">Elinde Hurda</th>
								</tr>
							</thead>
							<tbody></tbody>
						</table>
					</div>
				</div>

				<div class="tab-pane fade" id="hareketPane" role="tabpanel" aria-labelledby="hareket-tab">
					<div class="table-responsive">
						<table id="hareketTable" class="table table-bordered table-hover nowrap align-middle w-100 mb-0" data-dt-loader="off">
							<thead>
								<tr>
									<th class="text-center" style="width: 44px;" data-filter="none">
										<div class="form-check d-flex justify-content-center m-0">
											<input class="form-check-input" type="checkbox" id="selectAllHareket" aria-label="Tümünü seç">
										</div>
									</th>
									<th class="text-center" data-filter="number">ID</th>
									<th data-filter="string">Hareket Tipi</th>
									<th data-filter="string">Sayaç</th>
									<th data-filter="string">Seri / Abone No</th>
									<th class="text-center" data-filter="number">Adet</th>
									<th data-filter="string">Lokasyon / Personel</th>
									<th data-filter="string">Açıklama</th>
									<th data-filter="date">Tarih</th>
									<th class="text-center" style="width: 90px;" data-filter="none">İşlem</th>
								</tr>
							</thead>
							<tbody></tbody>
						</table>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

<script>
	var sayacKatIds = <?php echo json_encode($sayacKatIds); ?>;
</script>

<?php include_once __DIR__ . "/modal/sayac-gir-modal.php"; ?>
<?php include_once __DIR__ . "/modal/sayac-zimmet-modal.php"; ?>
<?php include_once __DIR__ . "/modal/kasiye-teslim-modal.php"; ?>
<?php include_once __DIR__ . "/modal/iade-modal.php"; ?>
<?php include_once __DIR__ . "/modal/hurda-iade-modal.php"; ?>

<div class="modal fade" id="personelDetayModal" tabindex="-1" aria-labelledby="personelDetayBaslik" aria-hidden="true" data-modal-icon="bx bx-user" data-modal-subtitle="Sayaç bakiye ve hareket detayları">
	<div class="modal-dialog modal-dialog-centered modal-xl">
		<div class="modal-content border-0 shadow-lg">
			<div class="modal-header border-bottom">
				<h5 class="modal-title fw-bold mb-0" id="personelDetayBaslik">Personel Detayı</h5>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
			</div>
			<div class="modal-body p-4">
				<div class="row g-3 mb-4" id="personelDetayKpi">
					<?php
					$pdKartlar = [
						['pdKpiAldigi', 'Aldığı Yeni', 'bx-down-arrow-alt', 'primary'],
						['pdKpiTaktigi', 'Taktığı', 'bx-check-circle', 'success'],
						['pdKpiEldeYeni', 'Elinde Yeni', 'bx-package', 'warning'],
						['pdKpiHurda', 'Aldığı Hurda', 'bx-recycle', 'info'],
						['pdKpiTeslimHurda', 'Teslim Hurda', 'bx-log-out-circle', 'success'],
						['pdKpiEldeHurda', 'Elinde Hurda', 'bx-error', 'danger'],
					];
					foreach ($pdKartlar as [$kartId, $etiket, $ikon, $renk]): ?>
						<div class="col-6 col-md-4 col-xl-2">
							<div class="card summary-kpi-card h-100 mb-0">
								<div class="card-body">
									<div class="d-flex justify-content-between align-items-start">
										<div><span class="summary-kpi-label"><?= htmlspecialchars($etiket, ENT_QUOTES, 'UTF-8') ?></span><h3 class="summary-kpi-value" id="<?= $kartId ?>">-</h3></div>
										<div class="summary-kpi-icon bg-<?= $renk ?>-subtle"><i class="bx <?= $ikon ?>"></i></div>
									</div>
								</div>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
				<div class="table-responsive">
					<table class="table table-bordered table-hover align-middle mb-0" id="personelDetayTarihTable">
						<thead class="table-light">
							<tr>
								<th style="width: 44px;"></th>
								<th>Tarih</th>
								<th class="text-center">Aldığı</th>
								<th class="text-center">Taktığı</th>
								<th class="text-center">Hurda Aldığı</th>
								<th class="text-center">Hurda Teslim</th>
								<th class="text-center">Kayıp</th>
							</tr>
						</thead>
						<tbody id="personelDetayTarihBody"></tbody>
					</table>
				</div>
			</div>
			<div class="modal-footer border-top py-2">
				<button type="button" class="btn btn-light fw-semibold px-4" data-bs-dismiss="modal">Kapat</button>
			</div>
		</div>
	</div>
</div>

<?php include_once __DIR__ . "/modal/gecmis-modal.php"; ?>
