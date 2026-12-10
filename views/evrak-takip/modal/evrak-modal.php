<?php 
use App\Helper\Form;
$araclar_list = $Evrak->getActiveVehicles();
?>

<style>
#evrakModal .gelen-tur-kart { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border: 1.5px solid #e2e8f0; border-radius: 12px; cursor: pointer; transition: border-color .15s, background-color .15s, box-shadow .15s; background: #fff; margin: 0; }
#evrakModal .gelen-tur-kart:hover { border-color: #94a3b8; }
#evrakModal .gelen-tur-ikon { width: 40px; height: 40px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0; }
#evrakModal .gelen-tur-metin { display: flex; flex-direction: column; min-width: 0; }
#evrakModal .gelen-tur-baslik { font-weight: 700; font-size: 14px; color: #1e293b; }
#evrakModal .gelen-tur-alt { font-size: 12px; color: #64748b; }
#evrakModal .btn-check:checked + .gelen-tur-kart { border-color: #475569; background: #f8fafc; box-shadow: 0 0 0 3px rgba(71, 85, 105, .14); }
#evrakModal .btn-check:focus-visible + .gelen-tur-kart { outline: 2px solid #475569; outline-offset: 2px; }
html[data-theme-preset="macos-dark"] #evrakModal .gelen-tur-kart, html[data-bs-theme="dark"] #evrakModal .gelen-tur-kart { background: transparent; border-color: rgba(255,255,255,.14); }
html[data-theme-preset="macos-dark"] #evrakModal .gelen-tur-baslik, html[data-bs-theme="dark"] #evrakModal .gelen-tur-baslik { color: #f5f7fa; }
html[data-theme-preset="macos-dark"] #evrakModal .gelen-tur-alt, html[data-bs-theme="dark"] #evrakModal .gelen-tur-alt { color: rgba(215,220,232,.6); }
html[data-theme-preset="macos-dark"] #evrakModal .btn-check:checked + .gelen-tur-kart, html[data-bs-theme="dark"] #evrakModal .btn-check:checked + .gelen-tur-kart { border-color: #0a84ff; background: rgba(10,132,255,.12); box-shadow: none; }
#evrakModal .cevap-etiket { display: block; font-size: 12.5px; font-weight: 600; color: #475569; margin-bottom: 6px; }
#evrakModal .cevap-etiket i { margin-right: 4px; }
html[data-theme-preset="macos-dark"] #evrakModal .cevap-etiket, html[data-bs-theme="dark"] #evrakModal .cevap-etiket { color: rgba(215,220,232,.7); }
#evrakModal .evrak-ocr-baslik[aria-expanded="true"] .evrak-ocr-ok { transform: rotate(180deg); }
#evrakModal .evrak-ocr-ok { transition: transform .2s; }
#evrakModal .cevap-select-kutu .select2-container--default .select2-selection--multiple { display: flex !important; align-items: center !important; }
#evrakModal .cevap-select-kutu .select2-selection--multiple .select2-selection__rendered { display: flex; flex-wrap: wrap; align-items: center; gap: 4px; padding: 0 !important; margin: 0 !important; width: 100%; }
#evrakModal .cevap-select-kutu .select2-selection--multiple .select2-search--inline { flex: 1 1 100%; min-width: 140px; margin: 0; float: none; }
#evrakModal .cevap-select-kutu .select2-selection--multiple .select2-search__field { margin: 0 !important; padding: 0 !important; height: 24px; line-height: 24px; font-size: 13px; width: 100% !important; }
#evrakModal .cevap-select-kutu .select2-selection--multiple .select2-selection__choice { margin: 0 !important; }
#evrakModal .evrak-dropzone { display: flex; align-items: center; gap: 14px; padding: 12px 16px; border: 1.5px dashed #cbd5e1; border-radius: 12px; background: #f8fafc; cursor: pointer; margin: 0; transition: border-color .15s, background-color .15s; }
#evrakModal .evrak-dropzone:hover, #evrakModal .evrak-dropzone.surukle { border-color: #475569; background: #f1f5f9; }
#evrakModal .evrak-dropzone-ikon { width: 40px; height: 40px; border-radius: 10px; background: #e2e8f0; color: #475569; display: inline-flex; align-items: center; justify-content: center; font-size: 22px; flex-shrink: 0; }
#evrakModal .evrak-dropzone-metin { display: flex; flex-direction: column; min-width: 0; flex: 1; }
#evrakModal .evrak-dropzone-baslik { font-weight: 700; font-size: 13.5px; color: #1e293b; }
#evrakModal .evrak-dropzone-alt { font-size: 12px; color: #64748b; }
#evrakModal .evrak-dropzone-btn { padding: 6px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; font-size: 12.5px; font-weight: 600; color: #334155; flex-shrink: 0; }
html[data-theme-preset="macos-dark"] #evrakModal .evrak-dropzone, html[data-bs-theme="dark"] #evrakModal .evrak-dropzone { background: transparent; border-color: rgba(255,255,255,.2); }
html[data-theme-preset="macos-dark"] #evrakModal .evrak-dropzone-baslik, html[data-bs-theme="dark"] #evrakModal .evrak-dropzone-baslik { color: #f5f7fa; }
html[data-theme-preset="macos-dark"] #evrakModal .evrak-dropzone-alt, html[data-bs-theme="dark"] #evrakModal .evrak-dropzone-alt { color: rgba(215,220,232,.6); }
html[data-theme-preset="macos-dark"] #evrakModal .evrak-dropzone-ikon, html[data-bs-theme="dark"] #evrakModal .evrak-dropzone-ikon { background: rgba(255,255,255,.1); color: #f5f7fa; }
html[data-theme-preset="macos-dark"] #evrakModal .evrak-dropzone-btn, html[data-bs-theme="dark"] #evrakModal .evrak-dropzone-btn { background: transparent; color: #f5f7fa; border-color: rgba(255,255,255,.2); }
#evrakModal .modal-header .evrak-no-ust { margin: 0 !important; width: 200px; }
#evrakModal .evrak-no-ust .form-control { border: 0 !important; background: transparent !important; box-shadow: none !important; text-align: right; padding-left: 0 !important; padding-right: 4px !important; font-weight: 700; }
#evrakModal .evrak-no-ust .form-floating-icon { display: none !important; }
#evrakModal .evrak-no-ust > .form-floating > label, #evrakModal .evrak-no-ust label { left: auto !important; right: 0; width: 100%; text-align: right; padding-left: 0 !important; padding-right: 4px !important; background: transparent !important; }
html[data-theme-preset="macos-dark"] #evrakModal .evrak-modal-kapat, html[data-bs-theme="dark"] #evrakModal .evrak-modal-kapat { filter: invert(1) grayscale(100%) brightness(200%); }
#evrakModal .cevap-adim { width: 22px; height: 22px; border-radius: 50%; background: #475569; color: #fff; font-size: 12px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; margin-top: 1px; }
#evrakModal .cevap-yazisi-grup { background: rgba(71,85,105,.04); }
</style>

<div class="modal fade" id="evrakModal" tabindex="-1" aria-labelledby="evrakModalLabel" aria-hidden="true" style="z-index: 1060;">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0">
            <div class="modal-header bg-dark py-3 px-1">
                <div class="modal-title-section ps-3">
                    <div class="modal-icon-box bg-warning-subtle text-warning">
                        <i data-feather="file-text"></i>
                    </div>
                    <div class="modal-title-group">
                        <h5 class="modal-title text-white fw-bold" id="evrakModalLabel">Yeni Gelen Evrak Kaydı</h5>
                        <p class="modal-subtitle text-white-50">Önce evrak türünü seçin, ardından bilgileri girin.</p>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-3 me-3">
                            <div class="mb-3 evrak-no-ust">
                                <?php echo Form::FormFloatInput('text', 'evrak_no', 'Kayıtta Alacak', 'Evrak Numarası', 'Evrak No / Kayıt No', 'hash', 'form-control', false, null, 'off', true); ?>
                            </div>
                    <button type="button" class="btn-close evrak-modal-kapat" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            <div class="modal-body p-4">
                <form id="evrakForm" enctype="multipart/form-data">
                    <input type="hidden" name="id" id="evrak_id" value="">
                    <input type="hidden" name="action" value="evrak-kaydet">

                    <div class="evrak-ocr-panel border border-dashed rounded-3 mb-3" id="evrakOcrPanel">
                        <button type="button" class="evrak-ocr-baslik btn w-100 d-flex align-items-center gap-3 text-start p-3 border-0 bg-transparent" data-bs-toggle="collapse" data-bs-target="#evrakOcrIcerik" aria-expanded="false" aria-controls="evrakOcrIcerik">
                            <span class="bg-primary bg-opacity-10 text-primary rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 38px; height: 38px;"><i class="bx bx-scan fs-5"></i></span>
                            <span class="flex-grow-1">
                                <span class="d-block fw-bold">Evraktan otomatik doldur <span class="badge bg-success-subtle text-success ms-1 fw-normal"><i class="bx bx-lock-alt"></i> Yerel OCR</span></span>
                                <span class="d-block text-muted font-size-12">Belgeyi yükleyin; kurum, tarih, plaka ve ceza tutarı otomatik gelsin.</span>
                            </span>
                            <i class="bx bx-chevron-down fs-4 evrak-ocr-ok"></i>
                        </button>
                        <div class="collapse" id="evrakOcrIcerik">
                            <div class="px-3 pb-3">
                                <div class="row g-2 align-items-center">
                                    <div class="col-sm-8">
                                        <input type="file" id="evrakOcrDosya" class="form-control form-control-sm shadow-none" accept=".pdf,.jpg,.jpeg,.png,.webp">
                                    </div>
                                    <div class="col-sm-4 d-grid">
                                        <button type="button" class="btn btn-sm btn-dark fw-semibold rounded-pill" id="btnEvrakOcr">
                                            <i class="bx bx-analyse me-1"></i>Oku ve Doldur
                                        </button>
                                    </div>
                                </div>
                                <div class="form-text mt-1">PDF, JPG, PNG veya WEBP · en fazla 10 MB · Okuma yalnızca tarayıcınızda yapılır, belge dış servise gönderilmez.</div>
                                <div id="evrakOcrSonuc" class="small mt-2 d-none"></div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3 evrak-dosya-alani">
                        <input type="hidden" name="ek_duzen_json" id="gelen_ek_duzen_json" value="[]">
                        <input type="hidden" name="silinen_ek_ids_json" id="gelen_silinen_ek_ids_json" value="[]">
                        <input type="file" id="gelenEkDosyalari" class="d-none" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.odt,.ods">
                        <label for="gelenEkDosyalari" id="gelenEkDosyaDropzone" class="evrak-dropzone w-100">
                            <span class="evrak-dropzone-ikon"><i class="bx bx-cloud-upload"></i></span>
                            <span class="evrak-dropzone-metin">
                                <span class="evrak-dropzone-baslik">Evrak dosyalarını seçin veya buraya sürükleyin</span>
                                <span class="evrak-dropzone-alt" id="gelenEkDosyalariYardim">PDF, görsel, Word veya Excel · birden fazla dosya · dosya başına en fazla 10 MB</span>
                            </span>
                            <span class="evrak-dropzone-btn">Dosya Seç</span>
                        </label>
                        <div id="mevcutDosya" class="mt-2" style="display:none;">
                            <a href="#" target="_blank" class="btn btn-sm btn-soft-info w-100 fw-bold border-dashed rounded-3">
                                <i data-feather="eye" class="icon-xs me-1"></i> Mevcut Dosyayı Gör
                            </a>
                        </div>
                        <div id="gelenEvrakDosyaListesi" class="d-grid gap-2 mt-2"></div>
                    </div>

                    <div class="mb-4" id="gelenTurSecim">
                        <div class="fw-bold small text-uppercase text-muted mb-2">Bu evrak için ne yapılacak?</div>
                        <div class="row g-2">
                            <div class="col-sm-6">
                                <input type="radio" class="btn-check" name="gelen_tur" id="gelenTurIslem" value="islem" checked>
                                <label class="gelen-tur-kart w-100" for="gelenTurIslem">
                                    <span class="gelen-tur-ikon bg-warning-subtle text-warning"><i class="bx bx-edit-alt"></i></span>
                                    <span class="gelen-tur-metin">
                                        <span class="gelen-tur-baslik">İşlem / Cevap Gerekli</span>
                                        <span class="gelen-tur-alt">Gereği yapılacak yazı; cevap bekleniyor</span>
                                    </span>
                                </label>
                            </div>
                            <div class="col-sm-6">
                                <input type="radio" class="btn-check" name="gelen_tur" id="gelenTurBilgi" value="bilgi">
                                <label class="gelen-tur-kart w-100" for="gelenTurBilgi">
                                    <span class="gelen-tur-ikon bg-info-subtle text-info"><i class="bx bx-info-circle"></i></span>
                                    <span class="gelen-tur-metin">
                                        <span class="gelen-tur-baslik">Bilgi Amaçlı</span>
                                        <span class="gelen-tur-alt">Bilgimize sunulmuş; cevap gerekmez</span>
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="row g-4">
                        <!-- Sol Kolon: Evrak Temel Bilgileri -->
                        <div class="col-lg-4 border-end" id="evrakKolonSol">
                            <div class="d-flex align-items-center mb-3">
                                <span class="badge bg-primary-subtle text-primary p-1 rounded-pill me-2">
                                    <i data-feather="info" style="width: 14px; height: 14px;"></i>
                                </span>
                                <h6 class="mb-0 fw-bold">Evrak Detayları</h6>
                                <span id="evrakKilitRozet" class="badge bg-secondary-subtle text-secondary border rounded-pill ms-2 d-none"><i class="bx bx-lock-alt"></i> Salt okunur</span>
                            </div>
                            
                            <div class="mb-3" style="height:0;margin:0 !important;">
                                <input type="hidden" name="evrak_tipi" id="tipGelen" value="gelen">
                            </div>

                            <div class="mb-3">
                                <?php echo Form::FormFloatInput('text', 'kurum_adi', '', 'Kurum / Firma Adı', 'Gelen / Giden Kurum Adı *', 'home', 'form-control', true); ?>
                            </div>

                            <div class="mb-3">
                                <?php 
                                $konu_options = [
                                    '' => 'Seçiniz veya Yazınız...',
                                    'İcra Yazısı' => 'İcra Yazısı',
                                    'Haciz Kaldırma Yazısı' => 'Haciz Kaldırma Yazısı',
                                    'Maaş Haczi' => 'Maaş Haczi',
                                    'Sigorta Giriş/Çıkış' => 'Sigorta Giriş/Çıkış',
                                    'Resmi Yazışma' => 'Resmi Yazışma'
                                ];
                                echo Form::FormSelect2('konu', $konu_options, '', 'Evrak Konusu *', 'type', 'key', '', 'form-select evrak-select2-tags', true); 
                                ?>
                            </div>

                            <div class="mb-3">
                                <?php echo Form::FormFloatInput('text', 'tarih', date('d.m.Y'), 'Evrak Tarihi', 'Evrak Tarihi *', 'calendar', 'form-control flatpickr', true); ?>
                            </div>

                            <div class="mb-3">
                                <?php echo Form::FormFloatTextarea('aciklama', '', 'Açıklama', 'Açıklama / Not (Opsiyonel)', 'edit-3', 'form-control', false, '90px', 3); ?>
                            </div>

                        </div>

                        <!-- Sağ Kolon: Atama ve İşlem -->
                        <div class="col-lg-4 border-end" id="evrakKolonOrta">
                            <div class="d-flex align-items-center mb-3">
                                <span class="badge bg-success-subtle text-success p-1 rounded-pill me-2">
                                    <i data-feather="user-check" style="width: 14px; height: 14px;"></i>
                                </span>
                                <h6 class="mb-0 fw-bold">Kime Atanacak?</h6>
                            </div>
                            
                            <div class="mb-3">
                                <?php 
                                $per_options_ofis = ['' => 'Seçiniz...'];
                                $per_options_ilgili = ['' => 'Seçiniz...'];
                                
                                foreach ($personeller as $per) {
                                    // Zimmetlenen (Ofis) için sadece BÜRO departmanı
                                    if ($per->departman == 'BÜRO') {
                                        $per_options_ofis[$per->id] = $per->adi_soyadi;
                                    }
                                    
                                    // İlgili personel için hepsi
                                    $per_options_ilgili[$per->id] = $per->adi_soyadi;
                                }
                                
                                echo Form::FormSelect2('personel_id', $per_options_ofis, '', 'Zimmetlenen Personel (Ofis)', 'user-check', 'key', '', 'form-select evrak-select2'); 
                                ?>
                            </div>

                            <div class="mb-3">
                                <?php 
                                echo Form::FormSelect2('ilgili_personel_id', $per_options_ilgili, '', 'İlgili Personel', 'user', 'key', '', 'form-select evrak-select2'); 
                                ?>
                            </div>

                            <div id="bildirimContainer" class="mb-3 px-3 d-none align-items-center justify-content-between bg-light rounded-3 py-2 border border-dashed">
                                <div class="d-flex align-items-center">
                                    <i data-feather="bell" class="text-warning me-2" style="width: 18px;"></i>
                                    <span class="small fw-bold text-muted">Personele Bildirim Gönder</span>
                                </div>
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="personel_bildirim_durumu" value="1" id="personel_bildir">
                                </div>
                            </div>

                            <hr class="my-3 opacity-50">

                            <!-- Trafik Cezası Bilgileri (Dinamik) -->
                            <div id="trafficFineSection" class="d-none border border-dashed border-primary rounded-3 p-3 mb-3" style="background-color: rgba(var(--bs-primary-rgb), 0.04);">
                                <div class="d-flex align-items-center mb-3 text-primary">
                                    <span class="badge bg-primary text-white p-1 rounded-pill me-2">
                                        <i data-feather="alert-circle" style="width: 14px; height: 14px;"></i>
                                    </span>
                                    <h6 class="mb-0 fw-bold">Trafik Cezası Detayları</h6>
                                </div>
                                <div class="row g-2">
                                    <div class="col-12 mb-2">
                                        <label class="ps-1 mb-2 fw-bold text-muted small">Ceza Kime / Neye Yazıldı?</label>
                                        <div class="d-flex gap-3 p-2 bg-light rounded-3 border">
                                            <div class="form-check m-0 ps-4">
                                                <input class="form-check-input" type="radio" name="ceza_hedef_tipi" id="cezaHedefArac" value="arac" checked>
                                                <label class="form-check-label fw-bold small" for="cezaHedefArac">ARAÇ</label>
                                            </div>
                                            <div class="form-check m-0 ps-4">
                                                <input class="form-check-input" type="radio" name="ceza_hedef_tipi" id="cezaHedefPersonel" value="personel">
                                                <label class="form-check-label fw-bold small" for="cezaHedefPersonel">PERSONEL</label>
                                            </div>
                                        </div>
                                    </div>
                                    <div id="cezaAracContainer" class="col-md-12 mb-2">
                                        <?php 
                                        $arac_options = ['' => 'Plaka Seçiniz...'];
                                        foreach ($araclar_list as $ar) {
                                            $label_ar = $ar->plaka . " - " . $ar->marka . " " . $ar->model;
                                            $arac_options[$ar->plaka] = $label_ar;
                                        }
                                        echo Form::FormSelect2('plaka', $arac_options, '', 'Araç Plakası', 'truck', 'key', '', 'form-select select2'); 
                                        ?>
                                        <div id="plakaFeedback" class="small mt-1 px-1 fw-bold" style="display:none; font-size: 11px;"></div>
                                    </div>
                                    <div id="cezaPersonelContainer" class="col-md-12 mb-2 d-none">
                                        <?php
                                        echo Form::FormSelect2('ceza_personel_id', $per_options_ilgili, '', 'Ceza Yazılan Personel', 'user', 'key', '', 'form-select evrak-select2');
                                        ?>
                                    </div>
                                    <div class="col-md-6 mb-0">
                                        <?php echo Form::FormFloatInput('number', 'ceza_tutari', '', 'Ceza Tutarı (TL)', 'Ceza Tutarı', 'credit-card', 'form-control'); ?>
                                    </div>
                                    <div class="col-md-6 mb-0">
                                        <?php echo Form::FormFloatInput('number', 'tutar', '', 'Kesilecek Tutar (TL)', 'Kesilecek Tutar', 'dollar-sign', 'form-control'); ?>
                                        <div class="small mt-1 px-1 text-muted" style="font-size: 10px;">Ceza tutarına göre otomatik %25 erken ödeme indirimi uygulanır; isterseniz elle değiştirebilirsiniz.</div>
                                    </div>
                                    <div class="col-12 mt-2">
                                        <div class="d-flex align-items-center justify-content-between p-2 bg-light rounded-3 border">
                                            <div class="d-flex align-items-center">
                                                <i data-feather="check-circle" class="text-success me-2" style="width: 18px;"></i>
                                                <span class="small fw-bold">Ceza ödendi</span>
                                            </div>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" name="ceza_odendi" value="1" id="ceza_odendi">
                                            </div>
                                        </div>
                                    </div>
                                    <input type="hidden" name="ceza_odeme_formu" value="1">
                                    <div id="cezaOdemeContainer" class="col-12 d-none">
                                        <div class="row g-2 mt-0">
                                            <div class="col-md-6">
                                                <?php echo Form::FormFloatInput('text', 'ceza_odeme_tarihi', '', 'Ödeme Tarihi', 'Ödeme Tarihi', 'calendar', 'form-control flatpickr'); ?>
                                            </div>
                                            <div class="col-md-6">
                                                <?php echo Form::FormFloatInput('number', 'ceza_odenen_tutar', '', 'Ödenen Tutar (TL)', 'Ödenen Tutar', 'dollar-sign', 'form-control'); ?>
                                            </div>
                                            <div class="col-12">
                                                <input type="hidden" id="ceza_dekont_sil" name="ceza_dekont_sil" value="0">
                                                <label class="ps-1 mb-1 fw-bold text-muted small" for="ceza_dekont">Ödeme Dekontu</label>
                                                <input type="file" id="ceza_dekont" name="ceza_dekont" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp">
                                                <div class="form-text">PDF veya görsel · en fazla 10 MB</div>
                                                <div id="cezaDekontMevcut" class="border rounded-3 p-2 d-none align-items-center gap-2 mt-2">
                                                    <span class="badge bg-info-subtle text-info p-2 rounded-circle"><i class="bx bx-file font-size-16"></i></span>
                                                    <div id="cezaDekontAdi" class="flex-grow-1 fw-bold small text-truncate"></div>
                                                    <a id="cezaDekontGoruntule" class="btn btn-sm btn-subtle-info" href="#" target="_blank" title="Dekontu görüntüle"><i class="bx bx-show font-size-14"></i></a>
                                                    <button type="button" id="cezaDekontKaldir" class="btn btn-sm btn-subtle-danger" title="Kaldır"><i class="bx bx-trash font-size-14"></i></button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Giden Evrak için İlişkilendirme -->
                            <div id="gidenIliskiSection" class="d-none">
                                <div class="mb-3">
                                    <?php 
                                    $gelen_options = ['' => 'Bu cevap hangi evraka ait? (Seçiniz)'];
                                    foreach ($gelen_evraklar as $ge) {
                                        $label_ge = $ge->evrak_no . " - " . $ge->konu . " (" . date('d.m.Y', strtotime($ge->tarih)) . ")";
                                        $gelen_options[\App\Helper\Security::encrypt($ge->id)] = $label_ge;
                                    }
                                    echo Form::FormSelect2('ilgili_evrak_id', $gelen_options, '', 'İlişkili Gelen Evrak', 'link', 'key', '', 'form-select evrak-select2'); 
                                    ?>
                                </div>
                            </div>

                        </div>

                        <div class="col-lg-4" id="cevapKolon">
                            <!-- Gelen Evrak için Cevap Alanı -->
                            <div id="gelenCevapSection">
                                <div class="d-flex align-items-center mb-3">
                                    <span class="badge bg-warning-subtle text-warning p-1 rounded-pill me-2">
                                        <i data-feather="check-square" style="width: 14px; height: 14px;"></i>
                                    </span>
                                    <h6 class="mb-0 fw-bold">Cevap Durumu</h6>
                                </div>
                                <div class="mb-3" id="sonTarihWrap">
                                    <?php echo Form::FormFloatInput('text', 'son_tarih', '', 'Cevap için Son Tarih (Opsiyonel)', 'Son Tarih / Cevap Süresi', 'calendar', 'form-control flatpickr'); ?>
                                </div>

                                <div class="mb-3 px-3 d-flex align-items-center justify-content-between rounded-3 py-2 border evrak-cevap-kutu">
                                    <div class="d-flex align-items-center">
                                        <i data-feather="message-circle" class="text-primary me-2" style="width: 18px;"></i>
                                        <span class="small fw-bold">Cevap verildi</span>
                                    </div>
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="cevap_verildi_mi" value="1" id="cevap_verildi">
                                    </div>
                                </div>

                                <div id="cevapTarihiContainer" class="d-none">
                                    <div class="cevap-yazisi-grup border rounded-3 p-3 mb-3">
                                        <div class="d-flex align-items-start gap-2 mb-3">
                                            <span class="cevap-adim">1</span>
                                            <div>
                                                <div class="fw-bold small">Cevap yazısını seçin</div>
                                                <div class="text-muted font-size-12">Bu evraka verdiğiniz cevap sistemde kayıtlı bir giden evrak ise buradan seçin.</div>
                                            </div>
                                        </div>
                                        <div class="mb-3 cevap-select-kutu">
                                            <?php
                                            $cevap_giden_options = [];
                                            foreach ($Evrak->getGidenCevapSecenekleri() as $gd) {
                                                $cevap_giden_options[\App\Helper\Security::encrypt($gd->id)] = trim(($gd->evrak_no ?: '-') . ' - ' . ($gd->konu ?: '-') . (!empty($gd->tarih) ? ' (' . date('d.m.Y', strtotime($gd->tarih)) . ')' : ''));
                                            }
                                            echo Form::FormSelect2('cevap_giden_ids[]', $cevap_giden_options, '', 'Sistemdeki Giden Evrak (Cevap Yazısı)', 'link', 'key', '', 'form-select evrak-select2-cevap', false, 'width:100%', 'multiple', 'cevap_giden_ids');
                                            ?>
                                        </div>

                                        <div class="cevap-alternatif d-flex align-items-center flex-wrap gap-2">
                                            <span class="text-muted font-size-12">Sistemde yoksa:</span>
                                            <button type="button" class="btn btn-sm btn-outline-secondary bg-white" data-bs-toggle="collapse" data-bs-target="#cevapDosyaCollapse" aria-expanded="false"><i class="bx bx-upload me-1"></i>Dosya yükle</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary bg-white" data-bs-toggle="collapse" data-bs-target="#cevapMetinCollapse" aria-expanded="false"><i class="bx bx-pencil me-1"></i>Yazı ekle</button>
                                        </div>

                                        <div class="collapse mt-3" id="cevapDosyaCollapse">
                                            <input type="hidden" id="silinen_cevap_dosya_ids_json" name="silinen_cevap_dosya_ids_json" value="[]">
                                            <input type="file" id="cevapDosyalari" name="cevap_dosyalari[]" class="form-control" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.odt">
                                            <div class="form-text">PDF, görsel veya Word · dosya başına en fazla 10 MB</div>
                                            <div id="cevapDosyaListesi" class="d-grid gap-2 mt-2"></div>
                                        </div>
                                        <div class="collapse mt-3" id="cevapMetinCollapse">
                                            <?php echo Form::FormFloatTextarea('cevap_metni', '', 'Cevap özeti', 'Cevap Özeti / Açıklama', 'edit-3', 'form-control', false, '90px', 3); ?>
                                        </div>
                                    </div>

                                    <div class="d-flex align-items-start gap-2 mb-2">
                                        <span class="cevap-adim">2</span>
                                        <div class="fw-bold small">Cevabın verildiği tarih</div>
                                    </div>
                                    <div class="mb-3">
                                        <?php echo Form::FormFloatInput('text', 'cevap_tarihi', '', 'Gelen Evraka Verilen Cevap Tarihi', 'Cevap Tarihi', 'calendar', 'form-control flatpickr'); ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                </form>
            </div>
            <div class="modal-footer border-top p-3 px-4">
                <button type="button" class="btn btn-link text-muted fw-bold text-decoration-none px-3" data-bs-dismiss="modal">Vazgeç</button>
                <button type="submit" form="evrakForm" id="btnEvrakKaydet" class="btn btn-primary px-5 shadow-sm fw-bold rounded-pill">
                     Bilgileri Kaydet
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="evrakPdfModal" tabindex="-1" aria-labelledby="evrakPdfModalLabel" aria-hidden="true" style="z-index: 1070;">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header py-2.5 px-3">
                <div class="modal-title-section">
                    <div class="modal-icon-box bg-warning-subtle text-warning">
                        <i class="bx bx-file-find fs-4"></i>
                    </div>
                    <div class="modal-title-group">
                        <h5 class="modal-title fw-bold mb-0" id="evrakPdfModalLabel">Resmî Yazı Önizleme</h5>
                    </div>
                </div>
            </div>
            <div class="modal-body p-0" style="min-height: 72vh;">
                <div class="d-flex evrak-pdf-layout">
                    <div id="evrakPdfArea" class="position-relative flex-grow-1" style="min-width:0; min-height:72vh;">
                        <div id="evrakPdfLoader" class="position-absolute top-0 start-0 w-100 h-100 bg-white d-flex align-items-center justify-content-center" style="z-index:2;">
                            <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Yükleniyor...</span></div>
                        </div>
                        <iframe id="evrakPdfFrame" title="Evrak PDF Önizleme" class="w-100 border-0" style="height:72vh; display:none;"></iframe>
                    </div>
                    <aside id="evrakImzaPanel" class="d-none border-start bg-light flex-column" style="width:360px; min-width:320px; height:72vh; overflow:hidden;">
                        <div class="p-3 border-bottom bg-white flex-shrink-0">
                            <div class="text-uppercase text-muted fw-semibold font-size-10 mb-1">E-İmza Süreci</div>
                            <div id="evrakImzaBelgeBaslik" class="fw-bold text-dark">İmza bilgileri yükleniyor</div>
                            <div id="evrakImzaBelgeMeta" class="text-muted font-size-11 mt-1"></div>
                        </div>
                        <div id="evrakImzaPanelLoader" class="py-5 text-center"><span class="spinner-border spinner-border-sm text-primary"></span></div>
                        <div id="evrakImzaPanelContent" class="d-none p-3 flex-grow-1" style="min-height:0; overflow-y:auto;">
                            <h6 class="text-uppercase text-muted fw-bold font-size-10 mb-3">İmza Sırası</h6>
                            <div id="evrakImzaSignerList"></div>
                            <h6 class="text-uppercase text-muted fw-bold font-size-10 mt-4 mb-3">İşlem Tarihçesi</h6>
                            <div id="evrakImzaTimeline"></div>
                        </div>
                        <div id="evrakImzaOnayAction" class="d-none flex-shrink-0 p-3 border-top bg-white shadow-sm">
                            <div id="modalEimzaAjanDurum" class="d-flex align-items-start gap-1 font-size-11 text-muted mb-2" role="status" aria-live="polite"></div>
                            <div class="mb-2">
                                <?= Form::FormFloatInput('password', 'modal_eimza_pin', '', 'E-İmza PIN kodu', 'E-İmza PIN Kodu', 'bx bx-key', 'form-control', false, 32, 'new-password'); ?>
                            </div>
                            <div class="d-flex justify-content-end gap-2">
                                <button type="button" id="btnModalImzaIade" class="btn btn-outline-warning evrak-e-imza-iade d-flex align-items-center justify-content-center gap-1" data-id="" title="Düzeltilmek üzere iade et">
                                    <i class="bx bx-undo"></i><span>İade Et</span>
                                </button>
                                <button type="button" id="btnModalPadesImzala" class="btn btn-success d-flex align-items-center justify-content-center gap-2" data-id="">
                                    <i class="bx bx-pen"></i><span>E-İmza ile İmzala</span>
                                </button>
                                <?php if (\App\Service\MobilImzaPadesService::isEnabled((int) ($_SESSION['firma_id'] ?? 0))): ?>
                                <button type="button" id="btnModalMobilImza" class="btn btn-info d-flex align-items-center justify-content-center gap-2" data-id="" title="Turkcell Mobil İmza ile imzala">
                                    <i class="bx bx-mobile-alt"></i><span>Mobil İmza</span>
                                </button>
                                <?php endif; ?>
                            </div>
                            <div id="modalPadesProgress" class="d-none mt-3">
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <span id="modalPadesProgressText" class="fw-semibold text-dark" style="font-size:11px;">İşlem hazırlanıyor</span>
                                    <span id="modalPadesProgressPercent" class="text-muted" style="font-size:10px;">0%</span>
                                </div>
                                <div class="progress" style="height:6px;">
                                    <div id="modalPadesProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-success" role="progressbar" style="width:0%" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"></div>
                                </div>
                                <div id="modalPadesProgressDetail" class="text-muted mt-2" style="font-size:10px;"></div>
                            </div>
                        </div>
                    </aside>
                </div>
            </div>
            <div class="modal-footer d-flex align-items-center justify-content-end gap-2 border-top">
                <a id="evrakPdfYeniSekme" href="#" target="_blank" class="btn btn-outline-primary px-4 d-none"><i class="bx bx-open-external me-1"></i>Yeni Sekmede Aç</a>
                <button type="button" id="btnPdfTamEkran" class="btn btn-outline-secondary px-4 d-inline-flex align-items-center gap-1"><i class="bx bx-fullscreen"></i> <span>Tam Ekran</span></button>
                <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal" title="Kapat"><i class="bx bx-x me-1"></i>Kapat</button>
            </div>
        </div>
    </div>
</div>

<style>
#evrakPdfModal .modal-header{display:none!important}
#evrakPdfModal .modal-footer{padding:8px 14px!important;min-height:0!important;margin:0!important;gap:8px!important}
#evrakPdfModal .modal-footer>*{margin:0!important}
#evrakPdfModal .modal-footer .btn{padding:4px 16px!important;font-size:12.5px!important;line-height:1.5!important;height:34px!important;min-height:0!important}
/* Gelen Evrak Modalı Koyu Mod Uyumluluğu */
[data-bs-theme="dark"] #evrakModal .modal-content,
html[data-theme-preset="macos-dark"] #evrakModal .modal-content,
body[data-layout-mode="dark"] #evrakModal .modal-content {
    background-color: #1a1c22 !important;
    color: #e2e8f0 !important;
}
[data-bs-theme="dark"] #evrakModal .modal-footer,
html[data-theme-preset="macos-dark"] #evrakModal .modal-footer,
body[data-layout-mode="dark"] #evrakModal .modal-footer {
    background-color: rgba(22, 24, 29, 0.95) !important;
    border-top-color: rgba(255, 255, 255, 0.08) !important;
}
[data-bs-theme="dark"] #bildirimContainer,
html[data-theme-preset="macos-dark"] #bildirimContainer,
body[data-layout-mode="dark"] #bildirimContainer {
    background-color: rgba(255, 255, 255, 0.04) !important;
    border-color: rgba(255, 255, 255, 0.12) !important;
}
[data-bs-theme="dark"] #trafficFineSection,
html[data-theme-preset="macos-dark"] #trafficFineSection,
body[data-layout-mode="dark"] #trafficFineSection {
    background-color: rgba(59, 130, 246, 0.06) !important;
}
[data-bs-theme="dark"] #trafficFineSection .bg-light,
html[data-theme-preset="macos-dark"] #trafficFineSection .bg-light,
body[data-layout-mode="dark"] #trafficFineSection .bg-light {
    background-color: rgba(255, 255, 255, 0.04) !important;
    border-color: rgba(255, 255, 255, 0.12) !important;
}
.evrak-cevap-kutu {
    background-color: rgba(0, 0, 0, 0.03);
}
[data-bs-theme="dark"] .evrak-cevap-kutu,
html[data-theme-preset="macos-dark"] .evrak-cevap-kutu,
body[data-layout-mode="dark"] .evrak-cevap-kutu {
    background-color: rgba(255, 255, 255, 0.04) !important;
    border-color: rgba(255, 255, 255, 0.1) !important;
}
</style>

<style>
    #evrakModal .uets-kilit-uyari { padding: 14px 16px; border-radius: 12px; background: #fff8e6; border: 1px solid #fde7a8; color: #7a5b00; }
    #evrakModal .uets-kilit-ikon { width: 36px; height: 36px; border-radius: 10px; background: #fdebb0; display: inline-flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0; }
    #evrakModal .modal-body { overflow-x: hidden; }
    #evrakModal #gelenEvrakDosyaListesi { grid-template-columns: minmax(0, 1fr); }
    #evrakModal .evrak-dosya-kart > .min-w-0 { min-width: 0; }
    #evrakModal.uets-kilitli .uets-kilit-uyari { margin-bottom: 1rem !important; padding: 10px 14px; }
    #evrakModal.uets-kilitli .modal-body { padding-top: 1rem !important; padding-bottom: .5rem !important; }
    #evrakModal .uets-ozet-kart { border: 1px solid #e2e8f0; border-radius: 12px; background: #f8fafc; overflow: hidden; }
    #evrakModal .uets-ozet-satir { display: flex; gap: 12px; padding: 10px 14px; border-bottom: 1px solid #eef2f6; align-items: baseline; }
    #evrakModal .uets-ozet-satir:last-child { border-bottom: 0; }
    #evrakModal .uets-ozet-etiket { flex: 0 0 104px; font-size: 11.5px; font-weight: 600; text-transform: uppercase; letter-spacing: .4px; color: #64748b; }
    #evrakModal .uets-ozet-etiket i { margin-right: 5px; font-size: 14px; vertical-align: -2px; }
    #evrakModal .uets-ozet-deger { font-size: 13px; font-weight: 500; color: #1e293b; word-break: break-word; min-width: 0; }
    html[data-theme-preset="macos-dark"] #evrakModal .uets-ozet-kart, body[data-layout-mode="dark"] #evrakModal .uets-ozet-kart { background: rgba(255,255,255,.04); border-color: rgba(255,255,255,.1); }
    html[data-theme-preset="macos-dark"] #evrakModal .uets-ozet-satir, body[data-layout-mode="dark"] #evrakModal .uets-ozet-satir { border-bottom-color: rgba(255,255,255,.08); }
    html[data-theme-preset="macos-dark"] #evrakModal .uets-ozet-deger, body[data-layout-mode="dark"] #evrakModal .uets-ozet-deger { color: #f1f5f9; }
    #evrakModal.uets-kilitli #evrakKolonOrta, #evrakModal.uets-kilitli #cevapKolon { background: rgba(var(--bs-primary-rgb), .03); border-radius: 12px; padding: 14px 16px 4px; }
    #evrakModal .evrak-dosya-kart { background: #f8fafc; border-color: #e2e8f0 !important; transition: background .15s, border-color .15s; }
    #evrakModal .evrak-dosya-kart:hover { background: #f1f5f9; border-color: #cbd5e1 !important; }
    html[data-theme-preset="macos-dark"] #evrakModal .uets-kilit-uyari, body[data-layout-mode="dark"] #evrakModal .uets-kilit-uyari { background: rgba(250,204,21,.08); border-color: rgba(250,204,21,.25); color: #fde68a; }
    html[data-theme-preset="macos-dark"] #evrakModal .uets-kilit-ikon, body[data-layout-mode="dark"] #evrakModal .uets-kilit-ikon { background: rgba(250,204,21,.15); }
    html[data-theme-preset="macos-dark"] #evrakModal .evrak-dosya-kart, body[data-layout-mode="dark"] #evrakModal .evrak-dosya-kart { background: rgba(255,255,255,.04); border-color: rgba(255,255,255,.1) !important; }
</style>

<style>
    #evrakModal .evrak-ocr-panel { background: rgba(var(--bs-primary-rgb), 0.04); border-color: rgba(var(--bs-primary-rgb), 0.35) !important; }
    #evrakModal .evrak-ocr-doldu { animation: evrakOcrVurgu 1.6s ease; border-radius: 0.5rem; }
    @keyframes evrakOcrVurgu {
        0% { box-shadow: 0 0 0 3px rgba(52, 195, 143, 0.55); }
        100% { box-shadow: 0 0 0 0 rgba(52, 195, 143, 0); }
    }
</style>
