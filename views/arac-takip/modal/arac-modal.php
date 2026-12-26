<?php use App\Helper\Form; ?>
<!-- Araç Ekleme/Düzenleme Modal -->
<div class="modal fade" id="aracModal" tabindex="-1" aria-labelledby="aracModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg overflow-hidden" style="border-radius: 12px;">
            <!-- Üst Header - Tam Genişlik -->
            <div class="modal-header bg-white p-3 border-bottom">
                <div class="d-flex align-items-center">
                    <div class="bg-primary bg-opacity-10 rounded-circle p-2 me-3 d-flex align-items-center justify-content-center" style="width: 45px; height: 45px;">
                        <i data-feather="truck" class="text-primary"></i>
                    </div>
                    <div>
                        <h5 class="modal-title mb-0 fw-bold text-dark" id="aracModalLabel">Yeni Araç Ekle</h5>
                        <small class="text-muted">Yeni kayıt oluşturmak için bilgileri doldurun.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="row g-0 p-3 flex-grow-1 bg-light bg-opacity-50">
                <!-- Sağ Form Alanı -->
                <div class="col-12">
                    <div class="d-flex flex-column shadow-sm bg-white rounded-3 overflow-hidden h-100">
                        <div class="modal-body p-0 flex-grow-1">
                        <!-- Tab Navigation -->
                        <ul class="nav nav-tabs nav-tabs-custom nav-justified bg-light bg-opacity-50 border-bottom" id="aracModalTabs" role="tablist">
                            <li class="nav-item">
                                <a class="nav-link active py-3" data-bs-toggle="tab" data-no-url-update="true" href="#tab-genel" role="tab">
                                    <i class="bx bx-info-circle fs-5 d-block mb-1"></i>
                                    <span>Genel Bilgiler</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link py-3" data-bs-toggle="tab" data-no-url-update="true" href="#tab-teknik" role="tab">
                                    <i class="bx bx-cog fs-5 d-block mb-1"></i>
                                    <span>Teknik & KM</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link py-3" data-bs-toggle="tab" data-no-url-update="true" href="#tab-tarih" role="tab">
                                    <i class="bx bx-calendar fs-5 d-block mb-1"></i>
                                    <span>Evraklar & Notlar</span>
                                </a>
                            </li>
                        </ul>

                        <form id="aracForm" class="p-4">
                            <input type="hidden" name="id" value="">
                            <div class="tab-content mt-2">
                                <!-- Tab 1: Genel Bilgiler -->
                                <div class="tab-pane active" id="tab-genel" role="tabpanel">
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <div class="arac-ai-panel p-3" id="aracAiPanel">
                                                <div class="d-flex align-items-start gap-3">
                                                    <div class="bg-primary bg-opacity-10 text-primary rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px;">
                                                        <i class="bx bx-bot fs-4"></i>
                                                    </div>
                                                    <div class="flex-grow-1">
                                                        <div class="fw-bold text-dark">Ruhsattan Otomatik Doldur <span class="badge bg-success-subtle text-success ms-1 fw-normal"><i class="bx bx-lock-alt"></i> Yerel OCR</span></div>
                                                        <div class="text-muted small mb-2">Ruhsat fotoğrafını veya PDF'ini yükleyin; plaka, marka, model, şase, motor ve muayene tarihi otomatik doldurulur. Okuma yalnızca tarayıcınızda yapılır, belge dış servise gönderilmez. Kaydetmeden önce kontrol ediniz.</div>
                                                        <div class="row g-2 align-items-center">
                                                            <div class="col-sm-8">
                                                                <input type="file" id="aracRuhsatAiDosya" class="form-control form-control-sm shadow-none" accept=".pdf,.jpg,.jpeg,.png,.webp">
                                                            </div>
                                                            <div class="col-sm-4 d-grid">
                                                                <button type="button" class="btn btn-sm btn-dark fw-semibold rounded-pill" id="btnAracRuhsatAi">
                                                                    <i class="bx bx-analyse me-1"></i>Oku ve Doldur
                                                                </button>
                                                            </div>
                                                        </div>
                                                        <div class="form-text mt-1">PDF, JPG, PNG veya WEBP, en fazla 8 MB. İlk okuma dil modelini yüklediği için birkaç saniye sürebilir. Yeni araçta ruhsat dosyası kayıt sonrası otomatik şifreli saklanır.</div>
                                                        <div id="aracRuhsatAiSonuc" class="small mt-2 d-none"></div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                                                                <div class="col-md-6 mb-2">
                                            <?php echo Form::FormFloatInput('text', 'plaka', null, '34 ABC 123', 'Plaka *', 'credit-card', 'form-control fw-bold', true, null, 'on', false, 'style="text-transform: uppercase; font-size: 1.1rem; color: #556ee6;"'); ?>
                                        </div>
                                        <div class="col-md-6 mb-2">
                                            <?php echo Form::FormSelect2('aktif_mi', ['1' => 'Aktif', '0' => 'Pasif'], '1', 'Durum', 'check-circle'); ?>
                                        </div>

                                        <div class="col-md-4 mb-2">
                                            <?php echo Form::FormFloatInput('text', 'marka', null, 'Ford, Renault...', 'Marka', 'truck'); ?>
                                        </div>
                                        <div class="col-md-4 mb-2">
                                            <?php echo Form::FormFloatInput('text', 'model', null, 'Focus, Clio...', 'Model', 'truck'); ?>
                                        </div>
                                        <div class="col-md-4 mb-2">
                                            <?php echo Form::FormFloatInput('number', 'model_yili', null, date('Y'), 'Model Yılı', 'calendar', 'form-control', false, null, 'on', false, 'min="1990" max="2030"'); ?>
                                        </div>

                                        <div class="col-md-6 mb-2">
                                            <?php echo Form::FormFloatInput('text', 'renk', null, 'Beyaz, Siyah...', 'Renk', 'aperture'); ?>
                                        </div>
                                        <div class="col-md-6 mb-2">
                                            <?php echo Form::FormSelect2('departmani', \App\Helper\Helper::DEPARTMAN, null, 'Departman', 'briefcase'); ?>
                                        </div>

                                        <div class="col-md-4 mb-2">
                                            <?php
                                            $aracTipleri = ['binek' => 'Binek', 'kamyonet' => 'Kamyonet', 'kamyon' => 'Kamyon', 'minibus' => 'Minibüs', 'otobus' => 'Otobüs', 'motosiklet' => 'Motosiklet', 'diger' => 'Diğer'];
                                            echo Form::FormSelect2('arac_tipi', $aracTipleri, null, 'Araç Tipi', 'truck');
                                            ?>
                                        </div>
                                        <div class="col-md-4 mb-2">
                                            <?php
                                            $yakitTipleri = ['dizel' => 'Dizel', 'benzin' => 'Benzin', 'lpg' => 'LPG', 'elektrik' => 'Elektrik', 'hibrit' => 'Hibrit'];
                                            echo Form::FormSelect2('yakit_tipi', $yakitTipleri, null, 'Yakıt Tipi', 'droplet');
                                            ?>
                                        </div>
                                        <div class="col-md-4 mb-2">
                                                <?php
                                            $mulkiyetTipleri = ['Şirket Aracı' => 'Şirket Aracı', 'Personel Aracı' => 'Personel Aracı', 'Kiralık Araç' => 'Kiralık Araç', 'İkame Araç' => 'İkame Araç'];
                                            echo Form::FormSelect2('mulkiyet', $mulkiyetTipleri, null, 'Mülkiyet Durumu', 'key');
                                            ?>
                                        </div>
                                    </div>
                                </div>

                                <!-- Tab 2: Teknik & KM -->
                                <div class="tab-pane" id="tab-teknik" role="tabpanel">
                                    <div class="row g-3">
                                        <div class="col-md-12">
                                            <div class="alert alert-info border-0 bg-info bg-opacity-10 d-flex align-items-center mb-4" role="alert">
                                                <i class="bx bx-info-circle fs-4 me-2 text-info"></i>
                                                <div class="small">Araç şase ve motor bilgilerini ruhsat üzerinden kontrol ederek giriniz.</div>
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-2">
                                            <?php echo Form::FormFloatInput('text', 'sase_no', null, 'VIN Numarası', 'Şase No', 'hash'); ?>
                                        </div>
                                        <div class="col-md-6 mb-2">
                                            <?php echo Form::FormFloatInput('text', 'motor_no', null, '', 'Motor No', 'settings'); ?>
                                        </div>
                                        <div class="col-12 mb-2">
                                            <?php echo Form::FormFloatInput('text', 'ruhsat_sahibi', null, 'Ad Soyad veya Firma Adı', 'Ruhsat Sahibi', 'user'); ?>
                                        </div>
                                        <div class="col-md-6 mb-2">
                                            <?php echo Form::FormFloatInput('number', 'baslangic_km', null, '0', 'Başlangıç KM', 'activity', 'form-control', false, null, 'on', false, 'min="0"'); ?>
                                        </div>
                                        <div class="col-md-6 mb-2">
                                            <?php echo Form::FormFloatInput('number', 'guncel_km', null, '0', 'Güncel KM', 'activity', 'form-control', false, null, 'on', false, 'min="0"'); ?>
                                        </div>
                                    </div>
                                </div>

                                <!-- Tab 3: Evrak ve Tarihler -->
                                <div class="tab-pane" id="tab-tarih" role="tabpanel">
                                    <div class="row g-3">
                                        <div class="col-md-4 mb-2">
                                            <div class="p-2 border rounded bg-light bg-opacity-50">
                                                <div class="text-muted small mb-1 fw-semibold"><i class="bx bx-shield-quarter me-1"></i>Muayene</div>
                                                <?php echo Form::FormFloatInput('text', 'muayene_bitis_tarihi', null, '', 'Bitiş Tarihi', 'calendar', 'form-control flatpickr', false, null, 'on', false); ?>
                                            </div>
                                        </div>
                                        <div class="col-md-4 mb-2">
                                            <div class="p-2 border rounded bg-light bg-opacity-50">
                                                <div class="text-muted small mb-1 fw-semibold"><i class="bx bx-check-shield me-1"></i>Sigorta</div>
                                                <?php echo Form::FormFloatInput('text', 'sigorta_bitis_tarihi', null, '', 'Bitiş Tarihi', 'calendar', 'form-control flatpickr', false, null, 'on', false); ?>
                                            </div>
                                        </div>
                                        <div class="col-md-4 mb-2">
                                            <div class="p-2 border rounded bg-light bg-opacity-50">
                                                <div class="text-muted small mb-1 fw-semibold"><i class="bx bx-lock-shield me-1"></i>Kasko</div>
                                                <?php echo Form::FormFloatInput('text', 'kasko_bitis_tarihi', null, '', 'Bitiş Tarihi', 'calendar', 'form-control flatpickr', false, null, 'on', false); ?>
                                            </div>
                                        </div>
                                        <div class="col-12 mt-3">
                                            <?php echo Form::FormFloatTextarea('notlar', null, 'Araç hakkında notlar...', 'Kayda Ait Notlar', 'file-text', 'form-control', false, '150px'); ?>
                                        </div>

                                        <div class="col-12 mt-3">
                                            <div class="p-3 border rounded bg-light bg-opacity-50" id="ruhsatGorselAlani">
                                                <div class="d-flex justify-content-between align-items-center mb-2">
                                                    <div class="text-muted small fw-semibold">
                                                        <i class="bx bx-id-card me-1"></i>Ruhsat Görseli
                                                        <span class="badge bg-success bg-opacity-10 text-success border border-success ms-1">
                                                            <i class="bx bx-lock-alt"></i> Şifreli Saklanır
                                                        </span>
                                                    </div>
                                                    <button type="button" class="btn btn-sm btn-outline-primary d-none" id="btnRuhsatEkle">
                                                        <i class="bx bx-plus me-1"></i>Ruhsat Ekle
                                                    </button>
                                                </div>

                                                <div id="ruhsatYeniAracUyari" class="text-muted small d-none">
                                                    <i class="bx bx-info-circle me-1"></i>Ruhsat görseli yükleyebilmek için önce aracı kaydedin.
                                                </div>

                                                <div id="ruhsatYuklemeAlani" class="d-none border rounded bg-white p-3 mb-3">
                                                    <input type="file" class="form-control form-control-sm" id="ruhsatDosyaInput" accept="image/jpeg,image/png,image/webp,application/pdf">
                                                    <small class="text-muted d-block mt-1">JPG, PNG, WEBP veya PDF - Maks. 8MB. Dosya seçildiğinde otomatik kaydedilir.</small>
                                                    <div class="progress d-none mt-2" id="ruhsatUploadProgress" style="height: 6px;">
                                                        <div class="progress-bar" role="progressbar" style="width: 0%"></div>
                                                    </div>
                                                    <div class="text-end mt-2">
                                                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnRuhsatVazgec">Vazgeç</button>
                                                    </div>
                                                </div>

                                                <div id="ruhsatMevcutAlani" class="d-none">
                                                    <div class="table-responsive">
                                                        <table class="table table-sm table-bordered align-middle mb-0 font-size-12">
                                                            <thead>
                                                                <tr>
                                                                    <th>Dosya</th>
                                                                    <th style="width:80px" class="text-end">Boyut</th>
                                                                    <th style="width:130px">Yüklenme</th>
                                                                    <th class="text-center text-nowrap" style="width:170px">İşlem</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                <tr>
                                                                    <td><i class="bx bx-file-blank fs-5 text-primary me-1 align-middle" id="ruhsatDosyaIkon"></i><span id="ruhsatDosyaAdi">-</span></td>
                                                                    <td class="text-end" id="ruhsatDosyaMeta">-</td>
                                                                    <td id="ruhsatDosyaTarih">-</td>
                                                                    <td class="text-center text-nowrap">
                                                                        <button type="button" class="btn btn-sm btn-outline-primary me-1" id="btnRuhsatGoruntule" title="Görüntüle"><i class="bx bx-show"></i></button>
                                                                        <button type="button" class="btn btn-sm btn-outline-success me-1" id="btnRuhsatPaylas" title="Paylaş" aria-label="Ruhsatı Paylaş"><i class="bx bx-share-alt"></i></button>
                                                                        <button type="button" class="btn btn-sm btn-outline-secondary me-1" id="btnRuhsatDegistir" title="Değiştir"><i class="bx bx-refresh"></i></button>
                                                                        <button type="button" class="btn btn-sm btn-outline-danger" id="btnRuhsatSil" title="Kaldır"><i class="bx bx-trash"></i></button>
                                                                    </td>
                                                                </tr>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-12 mt-3">
                                            <div class="p-3 border rounded bg-light bg-opacity-50" id="policeAlani">
                                                <div class="d-flex justify-content-between align-items-center mb-2">
                                                    <div class="text-muted small fw-semibold">
                                                        <i class="bx bx-shield-alt-2 me-1"></i>Sigorta, Kasko &amp; Muayene Belgeleri
                                                        <span class="badge bg-success bg-opacity-10 text-success border border-success ms-1">
                                                            <i class="bx bx-lock-alt"></i> Şifreli Saklanır
                                                        </span>
                                                    </div>
                                                    <button type="button" class="btn btn-sm btn-outline-primary d-none" id="btnPoliceFormAc">
                                                        <i class="bx bx-plus me-1"></i>Belge Ekle
                                                    </button>
                                                </div>

                                                <div id="policeYeniAracUyari" class="text-muted small">
                                                    <i class="bx bx-info-circle me-1"></i>Belge ekleyebilmek için önce aracı kaydedin.
                                                </div>

                                                <div id="policeForm" class="d-none border rounded bg-white p-3 mb-3">
                                                    <div class="row g-2">
                                                        <div class="col-md-4">
                                                            <?php echo Form::FormSelect2('pol_turu', ['sigorta' => 'Trafik Sigortası', 'kasko' => 'Kasko', 'muayene' => 'Araç Muayenesi'], 'sigorta', 'Belge Türü', 'shield'); ?>
                                                        </div>
                                                        <div class="col-md-4">
                                                            <?php echo Form::FormFloatInput('text', 'pol_sirket_adi', null, 'Sigorta Şirketi / Muayene İstasyonu', 'Şirket / İstasyon', 'briefcase', 'form-control', false, 150); ?>
                                                        </div>
                                                        <div class="col-md-4">
                                                            <?php echo Form::FormFloatInput('text', 'pol_police_no', null, 'Poliçe No', 'Poliçe No', 'hash', 'form-control', false, 100); ?>
                                                        </div>
                                                        <div class="col-md-4">
                                                            <?php echo Form::FormFloatInput('text', 'pol_baslangic_tarihi', null, '', 'Başlangıç Tarihi', 'calendar', 'form-control flatpickr', false, null, 'off'); ?>
                                                        </div>
                                                        <div class="col-md-4">
                                                            <?php echo Form::FormFloatInput('text', 'pol_bitis_tarihi', null, '', 'Bitiş Tarihi', 'calendar', 'form-control flatpickr', true, null, 'off'); ?>
                                                        </div>
                                                        <div class="col-md-4">
                                                            <?php echo Form::FormFloatInput('text', 'pol_prim_tutari', null, '0,00', 'Prim Tutarı (₺)', 'dollar-sign', 'form-control', false, null, 'off', false, 'inputmode="decimal"'); ?>
                                                        </div>
                                                        <div class="col-12">
                                                            <input type="file" class="form-control form-control-sm" id="polDosyaInput" accept="image/jpeg,image/png,image/webp,application/pdf">
                                                            <small class="text-muted d-block mt-1">Belge dosyası (isteğe bağlı): JPG, PNG, WEBP veya PDF - Maks. 8MB.</small>
                                                        </div>
                                                        <div class="col-12 text-end">
                                                            <button type="button" class="btn btn-sm btn-outline-secondary me-1" id="btnPoliceVazgec">Vazgeç</button>
                                                            <button type="button" class="btn btn-sm btn-primary" id="btnPoliceKaydet">
                                                                <i class="bx bx-save me-1"></i>Belgeyi Kaydet
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>

                                                <div id="policeListe" class="d-none"></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>

                    <div class="modal-footer bg-white p-3 border-top">
                        <button type="button" class="btn btn-outline-secondary px-4 me-2" data-bs-dismiss="modal">
                            <i class="bx bx-x me-1"></i> Vazgeç
                        </button>
                        <button type="button" id="btnAracKaydet" class="btn btn-dark px-4 shadow-sm">
                            <i class="bx bx-save me-1"></i> Kaydet
                        </button>
                    </div>
                    </div> <!-- NEW: Closing div for form wrapper -->
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .nav-tabs-custom .nav-link {
        border: none;
        border-bottom: 2px solid transparent;
        color: #495057;
        font-weight: 500;
        transition: all 0.3s ease;
        text-align: center;
    }

    .nav-tabs-custom .nav-link.active {
        color: #556ee6;
        background-color: transparent;
        border-bottom: 2px solid #556ee6;
    }

    .modal-header .btn-close {
        background-color: rgba(0, 0, 0, 0.05);
        padding: 0.5rem;
        border-radius: 50%;
        opacity: 0.5;
    }

    #aracModal .modal-dialog > .select2-container--open {
        z-index: 1080;
        pointer-events: auto;
    }

    #aracModal .arac-ai-panel {
        border: 1.5px dashed #b8c2f2;
        background: linear-gradient(135deg, rgba(85, 110, 230, 0.06), rgba(85, 110, 230, 0.02));
        border-radius: 12px;
    }

    #aracModal .arac-ai-panel.arac-ai-dolu {
        border-style: solid;
        border-color: #34c38f;
        background: rgba(52, 195, 143, 0.06);
    }

    #aracModal .arac-ai-doldu {
        animation: aracAiVurgu 1.6s ease;
    }

    @keyframes aracAiVurgu {
        0% { box-shadow: 0 0 0 3px rgba(52, 195, 143, 0.55); }
        100% { box-shadow: 0 0 0 0 rgba(52, 195, 143, 0); }
    }

    #aracModal .arac-bolum-baslik {
        font-size: 12px;
        font-weight: 700;
        letter-spacing: .04em;
        text-transform: uppercase;
        color: #74788d;
    }

    .ruhsat-paylas-popup .swal2-title {
        text-align: left;
        font-size: 16px;
        padding: 18px 24px 0;
    }

    #aracModal .ruhsat-paylas-popup .swal2-close {
        position: absolute !important;
        top: 14px !important;
        right: 14px !important;
        width: 36px;
        height: 36px;
        margin: 0 !important;
    }

    .ruhsat-paylas-popup .swal2-html-container {
        margin: 0;
        padding: 18px 24px 22px;
        text-align: left;
    }

    .ruhsat-paylas-hedefler {
        display: flex;
        justify-content: space-between;
        gap: 4px;
        padding-top: 4px;
        overflow-x: auto;
    }

    .ruhsat-paylas-hedef {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 8px;
        flex: 1 1 0;
        min-width: 58px;
        font-size: 12px;
        color: inherit;
    }

    .ruhsat-paylas-ikon {
        display: grid;
        place-items: center;
        width: 54px;
        height: 54px;
        border-radius: 50%;
        font-size: 27px;
        color: #fff;
        transition: transform .15s ease;
    }

    .ruhsat-paylas-hedef:hover .ruhsat-paylas-ikon {
        transform: scale(1.06);
    }

    .ruhsat-paylas-ikon.whatsapp { background: #25d366; }
    .ruhsat-paylas-ikon.eposta { background: #64748b; }
    .ruhsat-paylas-ikon.gmail { background: #ea4335; }
    .ruhsat-paylas-ikon.telegram { background: #229ed9; }
    .ruhsat-paylas-ikon.indir { background: #334155; }

    .ruhsat-paylas-baglanti {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-top: 22px;
        padding: 8px 8px 8px 16px;
        border: 1px solid rgba(100, 116, 139, .4);
        border-radius: 12px;
    }

    .ruhsat-paylas-baglanti input {
        flex: 1;
        min-width: 0;
        border: 0;
        outline: 0;
        background: transparent;
        color: inherit;
        font-size: 13px;
        text-overflow: ellipsis;
    }

    .ruhsat-paylas-baglanti button {
        flex-shrink: 0;
        padding: 8px 16px;
        border: 1px solid rgba(100, 116, 139, .4);
        border-radius: 980px;
        background: transparent;
        color: inherit;
        font-size: 13px;
        font-weight: 600;
    }

    .ruhsat-paylas-not {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: 4px 12px;
        margin-top: 12px;
        font-size: 11.5px;
        opacity: .85;
    }

    .ruhsat-paylas-not button {
        padding: 0;
        border: 0;
        background: transparent;
        color: #dc2626;
        font-weight: 600;
    }
</style>
