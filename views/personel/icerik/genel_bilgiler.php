<?php
use App\Helper\Form;
use App\Helper\Date;
use App\Helper\Security;
?>

<div class="row g-3">
    <div class="col-12">
        <div class="general-overview px-3 py-2 mb-0">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-3">
                    <span class="general-overview-icon"><i class="bx bx-id-card fs-4"></i></span>
                    <div>
                        <h5 class="mb-0 text-dark fw-semibold font-size-15">Genel personel bilgileri</h5>
                        <p class="text-muted mb-0 font-size-12">Kimlik, iletişim, kişisel ve fiziksel bilgileri tek form üzerinden yönetin.</p>
                    </div>
                </div>
                <button type="button"
                        class="btn btn-sm personel-ocr-trigger d-inline-flex align-items-center gap-2 text-nowrap"
                        id="btnPersonelBelgeAnalizAc"
                        data-bs-toggle="tooltip"
                        data-bs-placement="left"
                        title="Yapay zekâ kullanılmaz. Belgeler tarayıcıda yerel ve güvenli olarak OCR ile okunur.">
                    <i class="bx bx-scan font-size-16" aria-hidden="true"></i>
                    <span>Yerel OCR ile Doldur</span>
                    <span class="personel-ocr-pill"><i class="bx bx-shield-quarter"></i> Yerel</span>
                </button>
            </div>
        </div>
    </div>
    <!-- Sol Kolon: Kimlik ve Kişisel Bilgiler -->
    <div class="col-lg-6 d-flex flex-column gap-3">
        <div class="card border general-card mb-0">
            <div class="card-header bg-transparent border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <span class="general-section-icon identity"><i class="bx bx-id-card fs-5"></i></span>
                    <div>
                        <h5 class="card-title mb-0 text-dark font-size-14 fw-semibold">Kimlik bilgileri</h5>
                        <div class="general-subtitle">Resmî kimlik ve temel bilgiler</div>
                    </div>
                </div>
            </div>
            <div class="card-body p-3">
                <div class="row g-2">
                    <div class="col-md-6">
                        <?php echo Form::FormFloatInput("text", "tc_kimlik_no", $personel->tc_kimlik_no ?? "", "11 Haneli TC", "TC Kimlik No", "user", "form-control", true, 11, "off"); ?>
                    </div>
                    <div class="col-md-6">
                        <?php echo Form::FormFloatInput("text", "dogum_tarihi", Date::dmy($personel->dogum_tarihi ?? null) ?? "", "Doğum Tarihi", "Doğum Tarihi", "calendar", "form-control flatpickr", '', '', "off"); ?>
                    </div>
                    <div class="col-md-6">
                        <?php echo Form::FormFloatInput("text", "adi_soyadi", $personel->adi_soyadi ?? "", "Ad Soyad", "Adı Soyadı", "user", "form-control", true); ?>
                    </div>
                    <div class="col-md-6">
                        <?php echo Form::FormSelect2("cinsiyet", ['Erkek' => 'Erkek', 'Kadın' => 'Kadın'], $personel->cinsiyet ?? '', "Cinsiyet", "users"); ?>
                    </div>
                    <div class="col-md-6">
                        <?php echo Form::FormSelect2("medeni_durum", ['Evli' => 'Evli', 'Bekar' => 'Bekar'], $personel->medeni_durum ?? '', "Medeni Durum", "heart"); ?>
                    </div>
                    <div class="col-md-6">
                        <?php echo Form::FormFloatInput("text", "kan_grubu", $personel->kan_grubu ?? "", "Kan Gr.", "Kan Grubu", "activity"); ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="card border general-card mb-0 flex-grow-1">
            <div class="card-header bg-transparent border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <span class="general-section-icon personal"><i class="bx bx-user-circle fs-5"></i></span>
                    <div>
                        <h5 class="card-title mb-0 text-dark font-size-14 fw-semibold">Kişisel detaylar</h5>
                        <div class="general-subtitle">Aile, doğum ve çalışma tercihleri</div>
                    </div>
                </div>
            </div>
            <div class="card-body p-3">
                <div class="row g-2">
                    <div class="col-md-6">
                        <?php echo Form::FormFloatInput("text", "anne_adi", $personel->anne_adi ?? "", "Anne Adı", "Anne Adı", "user"); ?>
                    </div>
                    <div class="col-md-6">
                        <?php echo Form::FormFloatInput("text", "baba_adi", $personel->baba_adi ?? "", "Baba Adı", "Baba Adı", "user"); ?>
                    </div>
                    <div class="col-md-6">
                        <?php echo Form::FormFloatInput("text", "dogum_yeri_il", $personel->dogum_yeri_il ?? "", "Doğum Yeri İl", "Doğum Yeri İl", "map-pin"); ?>
                    </div>
                    <div class="col-md-6">
                        <?php echo Form::FormFloatInput("text", "dogum_yeri_ilce", $personel->dogum_yeri_ilce ?? "", "Doğum Yeri İlçe", "Doğum Yeri İlçe", "map-pin"); ?>
                    </div>
                    <div class="col-md-6">
                        <?php echo Form::FormFloatInput("text", "ehliyet_sinifi", $personel->ehliyet_sinifi ?? "", "Ehliyet Sınıfı", "Ehliyet Sınıfı", "credit-card"); ?>
                    </div>
                    <div class="col-md-6">
                        <?php echo Form::FormSelect2("seyahat_engeli", ['Var' => 'Var', 'Yok' => 'Yok'], $personel->seyahat_engeli ?? 'Yok', "Seyahat Engeli", "truck"); ?>
                    </div>
                    <?php if (\App\Model\KesmeNobetModel::sutunVar('personel', 'telefon_nobeti_tutar')): ?>
                        <div class="col-md-12">
                            <?php echo Form::FormSelect2("telefon_nobeti_tutar", ['0' => 'Hayır', '1' => 'Evet'],
                                (string) ($personel->telefon_nobeti_tutar ?? '0'), "Telefon Nöbeti Tutar", "phone"); ?>
                            <small class="text-muted d-block mt-1 ms-1 font-size-11">Kesme/Açma modülündeki ofis telefon nöbeti bu personeller arasında dağıtılır.</small>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Sağ Kolon: İletişim ve Diğer -->
    <div class="col-lg-6 d-flex flex-column gap-3">
        <div class="card border general-card mb-0">
            <div class="card-header bg-transparent border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <span class="general-section-icon contact"><i class="bx bx-phone fs-5"></i></span>
                    <div>
                        <h5 class="card-title mb-0 text-dark font-size-14 fw-semibold">İletişim bilgileri</h5>
                        <div class="general-subtitle">Telefon, e-posta ve adres</div>
                    </div>
                </div>
            </div>
            <div class="card-body p-3">
                <div class="row g-2">
                    <div class="col-md-6">
                        <?php echo Form::FormFloatInput("text", "cep_telefonu", $personel->cep_telefonu ?? "", "Cep Telefonu", "Cep Telefonu", "phone"); ?>
                    </div>
                    <div class="col-md-6">
                        <?php echo Form::FormFloatInput("text", "cep_telefonu_2", $personel->cep_telefonu_2 ?? "", "2. Cep Telefonu", "2. Cep Telefonu", "phone"); ?>
                    </div>
                    <div class="col-md-12">
                        <?php echo Form::FormFloatInput("email", "email_adresi", $personel->email_adresi ?? "", "Email", "Email", "mail", autocomplete: "new-password"); ?>
                    </div>
                    <div class="col-md-12">
                        <?php echo Form::FormFloatTextarea("adres", $personel->adres ?? "", "Adres", "Adres", "map", "form-control", false, "96px", 3); ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="card border general-card mb-0 flex-grow-1">
            <div class="card-header bg-transparent border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <span class="general-section-icon physical"><i class="bx bx-body fs-5"></i></span>
                    <div>
                        <h5 class="card-title mb-0 text-dark font-size-14 fw-semibold">Fiziksel ve diğer</h5>
                        <div class="general-subtitle">Beden ölçüleri ve ek tercihler</div>
                    </div>
                </div>
            </div>
            <div class="card-body p-3">
                <div class="row g-2">
                    <div class="col-md-4">
                        <?php echo Form::FormFloatInput("text", "ayakkabi_numarasi", $personel->ayakkabi_numarasi ?? "", "Ayakkabı", "Ayakkabı No", "target"); ?>
                    </div>
                    <div class="col-md-4">
                        <?php echo Form::FormFloatInput("text", "ust_beden_no", $personel->ust_beden_no ?? "", "Üst", "Üst Beden", "target"); ?>
                    </div>
                    <div class="col-md-4">
                        <?php echo Form::FormFloatInput("text", "alt_beden_no", $personel->alt_beden_no ?? "", "Alt", "Alt Beden", "target"); ?>
                    </div>
                    <div class="col-md-12">
                        <?php echo Form::FormSelect2("esi_calisiyor_mu", ['Evet' => 'Evet', 'Hayır' => 'Hayır'], $personel->esi_calisiyor_mu ?? 'Hayır', "Eşi Çalışıyor Mu?", "briefcase"); ?>
                    </div>
                    <div class="col-md-6 d-none">
                        <?php echo Form::FormFloatInput("text", "resim_yolu", $personel->resim_yolu ?? "", "Resim Yolu / URL", "Resim Yolu", "image"); ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    #home .general-overview {
        background: var(--bs-card-bg, #ffffff);
        border: 1px solid rgba(128, 137, 150, 0.2);
        border-radius: 12px;
        box-shadow: 0 2px 8px rgba(18, 38, 63, 0.04);
    }
    #home .general-overview-icon {
        align-items: center;
        background: rgba(var(--bs-primary-rgb), 0.1);
        border-radius: 10px;
        color: var(--bs-primary);
        display: inline-flex;
        flex: 0 0 auto;
        height: 40px;
        justify-content: center;
        width: 40px;
    }
    #home .personel-ocr-trigger {
        background: rgba(var(--bs-primary-rgb), 0.08);
        border: 1px solid rgba(var(--bs-primary-rgb), 0.24);
        color: var(--bs-primary);
        border-radius: 9px;
        padding: 7px 12px;
        font-weight: 600;
        font-size: 12.5px;
        transition: all 0.18s ease;
    }
    #home .personel-ocr-trigger:hover,
    #home .personel-ocr-trigger:focus {
        background: var(--bs-primary);
        border-color: var(--bs-primary);
        color: #ffffff;
        box-shadow: 0 4px 12px rgba(var(--bs-primary-rgb), 0.25);
    }
    #home .personel-ocr-pill {
        display: inline-flex;
        align-items: center;
        gap: 3px;
        font-size: 10px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        padding: 2px 6px;
        border-radius: 999px;
        background: rgba(var(--bs-primary-rgb), 0.12);
        color: inherit;
    }
    #home .personel-ocr-trigger:hover .personel-ocr-pill,
    #home .personel-ocr-trigger:focus .personel-ocr-pill {
        background: rgba(255, 255, 255, 0.2);
        color: #ffffff;
    }
    #home .general-card {
        border: 1px solid rgba(128, 137, 150, 0.2) !important;
        border-radius: 12px;
        box-shadow: 0 2px 10px rgba(18, 38, 63, 0.04);
        overflow: hidden;
    }
    #home .general-card .card-header {
        background: transparent;
        padding: 0.85rem 1rem;
    }
    #home .general-section-icon {
        align-items: center;
        border-radius: 9px;
        display: inline-flex;
        height: 34px;
        justify-content: center;
        width: 34px;
        flex-shrink: 0;
    }
    #home .general-section-icon.identity { background: rgba(85,110,230,.12); color: #556ee6; }
    #home .general-section-icon.personal { background: rgba(241,180,76,.14); color: #d89d2f; }
    #home .general-section-icon.contact { background: rgba(80,165,241,.12); color: #50a5f1; }
    #home .general-section-icon.physical { background: rgba(52,195,143,.12); color: #34c38f; }
    #home .general-subtitle { color: #74788d; font-size: 11.5px; line-height: 1.2; margin-top: 2px; }
    [data-bs-theme="dark"] #home .general-overview {
        background: var(--dark-ui-surface, #25282d);
        border-color: var(--dark-ui-border, rgba(255,255,255,.10));
    }
    [data-bs-theme="dark"] #home .personel-ocr-trigger {
        background: rgba(var(--bs-primary-rgb), 0.16);
        border-color: rgba(var(--bs-primary-rgb), 0.35);
        color: #dbe4ff;
    }
    [data-bs-theme="dark"] #home .personel-ocr-trigger:hover,
    [data-bs-theme="dark"] #home .personel-ocr-trigger:focus {
        background: var(--bs-primary);
        border-color: var(--bs-primary);
        color: #ffffff;
    }
    @media (max-width: 767.98px) {
        #home .general-card .card-header,
        #home .general-card .card-body { padding: 0.85rem; }
    }
    .personel-ai-panel {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        padding: 9px 12px;
        border: 1px solid rgba(124, 92, 255, .28);
        border-radius: 11px;
        background:
            linear-gradient(112deg, rgba(244, 241, 255, .98) 0%, rgba(238, 247, 255, .98) 48%, rgba(240, 253, 251, .98) 100%);
        box-shadow: 0 8px 25px rgba(79, 70, 229, .09), inset 0 1px 0 rgba(255, 255, 255, .8);
    }

    .personel-ai-panel::before {
        content: "";
        position: absolute;
        inset: 0;
        z-index: -1;
        background: linear-gradient(90deg, rgba(124, 92, 255, .07), transparent 35%, rgba(30, 191, 185, .07));
    }

    .personel-ai-content {
        position: relative;
        z-index: 2;
        padding-top: 7px;
        margin-top: 6px;
        border-top: 1px solid rgba(111, 82, 224, .12);
    }

    .personel-ai-toggle {
        position: relative;
        z-index: 2;
        display: flex;
        align-items: center;
        justify-content: space-between;
        width: 100%;
        padding: 0;
        border: 0;
        color: inherit;
        background: transparent;
        text-align: left;
    }

    .personel-ai-chevron {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 25px;
        height: 25px;
        border-radius: 50%;
        color: #6650c7;
        background: rgba(255, 255, 255, .7);
        font-size: 18px;
        transition: transform .2s ease, background .2s ease;
    }

    .personel-ai-toggle.collapsed .personel-ai-chevron {
        transform: rotate(180deg);
    }

    .personel-ai-toggle:hover .personel-ai-chevron {
        background: #fff;
    }

    .personel-ai-glow {
        position: absolute;
        z-index: 0;
        width: 150px;
        height: 150px;
        border-radius: 50%;
        filter: blur(48px);
        opacity: .35;
        pointer-events: none;
    }

    .personel-ai-glow-one {
        top: -95px;
        left: 14%;
        background: #8b5cf6;
    }

    .personel-ai-glow-two {
        right: 8%;
        bottom: -110px;
        background: #22d3ee;
    }

    .personel-ai-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 34px;
        height: 34px;
        border: 1px solid rgba(255, 255, 255, .8);
        border-radius: 10px;
        color: #fff;
        font-size: 19px;
        background: linear-gradient(135deg, #7655e9 0%, #397be8 55%, #18b9b0 100%);
        box-shadow: 0 7px 18px rgba(93, 78, 218, .28);
    }

    .personel-ai-title {
        color: #28234a;
        font-weight: 700;
        letter-spacing: -.01em;
        font-size: 13px;
    }

    .personel-ai-description {
        color: #667085;
        font-size: 12px;
    }

    .personel-ai-badge {
        display: inline-flex;
        align-items: center;
        padding: 3px 8px;
        border: 1px solid rgba(111, 82, 224, .18);
        border-radius: 20px;
        color: #6650c7;
        background: rgba(255, 255, 255, .72);
        font-size: 10px;
        font-weight: 700;
        letter-spacing: .03em;
        text-transform: uppercase;
    }

    .personel-ai-button {
        padding: 6px 12px;
        border: 0;
        border-radius: 8px;
        color: #fff;
        background: linear-gradient(110deg, #6f52df 0%, #3d78e7 55%, #1caea8 100%);
        box-shadow: 0 7px 16px rgba(75, 92, 210, .25);
        font-weight: 600;
        font-size: 12px;
        transition: transform .18s ease, box-shadow .18s ease, color .18s ease;
    }

    .personel-ai-button:hover,
    .personel-ai-button:focus {
        color: #fff;
        transform: translateY(-1px);
        box-shadow: 0 10px 22px rgba(75, 92, 210, .34);
    }

    [data-bs-theme="dark"] .personel-ai-panel {
        border-color: rgba(139, 124, 255, .42);
        background: linear-gradient(112deg, #24233a 0%, #202d3d 52%, #17383a 100%);
        box-shadow: 0 8px 25px rgba(0, 0, 0, .24), inset 0 1px 0 rgba(255, 255, 255, .06);
    }

    [data-bs-theme="dark"] .personel-ai-content {
        border-top-color: rgba(167, 153, 255, .2);
    }

    [data-bs-theme="dark"] .personel-ai-title {
        color: #f8fafc;
    }

    [data-bs-theme="dark"] .personel-ai-description {
        color: #cbd5e1;
    }

    [data-bs-theme="dark"] .personel-ai-badge,
    [data-bs-theme="dark"] .personel-ai-chevron {
        border-color: rgba(180, 169, 255, .28);
        color: #d7d0ff;
        background: rgba(15, 23, 42, .52);
    }

    [data-bs-theme="dark"] .personel-ai-toggle:hover .personel-ai-chevron {
        background: rgba(124, 92, 255, .25);
    }

    [data-bs-theme="dark"] .personel-ai-button {
        border: 1px solid rgba(255, 255, 255, .2);
        color: #ffffff;
        background: linear-gradient(110deg, #7657ef 0%, #437fea 52%, #16b8ae 100%);
        box-shadow: 0 7px 18px rgba(54, 88, 220, .38);
    }

    [data-bs-theme="dark"] .personel-ai-button:hover,
    [data-bs-theme="dark"] .personel-ai-button:focus {
        border-color: rgba(255, 255, 255, .38);
        color: #ffffff;
        background: linear-gradient(110deg, #8569f5 0%, #528cf2 52%, #20c8bd 100%);
        box-shadow: 0 10px 24px rgba(54, 88, 220, .5);
    }

    #personelBelgeAlanlar .personel-belge-duzenlenebilir {
        padding-top: .55rem;
        padding-bottom: .55rem;
        line-height: 1.35;
    }

    #personelBelgeAlanlar textarea.personel-belge-duzenlenebilir {
        min-height: 96px;
        resize: vertical;
    }

    #personelBelgeAlanlar .personel-belge-aday-satiri {
        cursor: pointer;
    }

    #personelBelgeAlanlar .personel-belge-aday-satiri:has(.personel-belge-alan:checked) {
        background-color: rgba(47, 128, 237, .055);
    }

    .ocr-loader { position: relative; width: 92px; height: 92px; }
    .ocr-loader-document {
        position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
        overflow: hidden; border: 1px solid rgba(89, 76, 219, .2); border-radius: 24px;
        color: #6650d8; background: linear-gradient(145deg, #f5f2ff, #eaf9ff);
        box-shadow: 0 12px 30px rgba(73, 71, 190, .14); font-size: 39px;
    }
    .ocr-loader-document::after {
        content: ""; position: absolute; inset: 7px; border: 1px dashed rgba(71, 112, 218, .2); border-radius: 18px;
    }
    .ocr-loader-scanline {
        position: absolute; z-index: 2; right: 11px; left: 11px; height: 2px; border-radius: 3px;
        background: linear-gradient(90deg, transparent, #6d56e8 18%, #18b9b0 82%, transparent);
        box-shadow: 0 0 11px rgba(38, 190, 184, .75); animation: personelOcrScan 1.8s ease-in-out infinite;
    }
    .ocr-loader-percent {
        position: absolute; z-index: 3; right: -15px; bottom: -7px; min-width: 43px; padding: 5px 7px;
        border: 3px solid #fff; border-radius: 20px; color: #fff;
        background: linear-gradient(120deg, #6852e4, #1ab5ad); box-shadow: 0 5px 12px rgba(58, 87, 191, .25);
        font-size: 11px; font-weight: 700;
    }
    .ocr-progress { width: min(420px, 90%); height: 7px; overflow: hidden; border-radius: 20px; background: #edf0f7; }
    .ocr-progress .progress-bar {
        border-radius: inherit; background: linear-gradient(90deg, #7255e7, #397ee9 55%, #1ab7ae);
        box-shadow: 0 0 12px rgba(57, 126, 233, .35); transition: width .45s ease;
    }
    .ocr-info-chip {
        display: inline-flex; align-items: center; gap: 5px; padding: 5px 9px; border: 1px solid #e5e9f2;
        border-radius: 20px; color: #667085; background: #f8fafc; font-size: 10px; font-weight: 600;
    }
    .ocr-info-secure { color: #13897f; border-color: rgba(26, 183, 174, .2); background: rgba(26, 183, 174, .07); }
    @keyframes personelOcrScan { 0%, 100% { top: 17px; opacity: .65; } 50% { top: 72px; opacity: 1; } }

    @media (max-width: 575.98px) {
        .personel-ai-panel {
            padding: 9px 10px;
        }

        .personel-ai-badge {
            display: none;
        }

        .personel-ai-button {
            width: 100%;
        }
    }
</style>

<div class="modal fade" id="modalPersonelBelgeAnaliz" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title"><i class="bx bx-scan text-primary me-2"></i>Yerel OCR ile Belge Oku</h5>
                    <small class="text-muted">Belgeler cihazınızda okunur; sonuçlar kontrolünüzden sonra forma aktarılır.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="personelBelgeSecimAlani">
                    <label for="personelBelgeDosyalari" class="form-label fw-semibold">Personel belgeleri</label>
                    <input type="hidden" id="personelBelgeCsrf" value="<?= htmlspecialchars(Security::csrf(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="file" class="form-control" id="personelBelgeDosyalari" multiple accept="application/pdf,image/jpeg,image/png,image/webp,image/heic,image/heif,.heic,.heif">
                    <div class="form-text">PDF, JPG, PNG, WEBP veya HEIC; en fazla 6 belge, belge başına 10 MB ve toplam 30 MB.</div>
                    <div id="personelBelgeDosyaListesi" class="mt-3"></div>
                    <div class="alert alert-warning d-flex gap-2 mt-3 mb-0 py-2">
                        <i class="bx bx-shield-quarter fs-5"></i>
                        <small><strong>Gizlilik:</strong> Bu işlem yapay zekâ kullanmaz. OCR tamamen cihazınızdaki tarayıcıda çalışır; belgeler okuma sırasında sunucuya veya dış servise gönderilmez. Yalnızca onayladığınız evraklar kaydetme aşamasında uygulama sunucunuza yüklenir.</small>
                    </div>
                </div>
                <div id="personelBelgeAnalizYukleniyor" class="text-center py-5 d-none">
                    <div class="ocr-loader mx-auto">
                        <div class="ocr-loader-document"><i class="bx bx-file"></i><span class="ocr-loader-scanline"></span></div>
                        <div class="ocr-loader-percent" id="personelOcrYuzde">0%</div>
                    </div>
                    <h6 class="mt-3 mb-1" id="personelOcrDurum">Belgeler hazırlanıyor</h6>
                    <p class="text-muted mb-3" id="personelOcrAciklama">Dosyalar güvenli çalışma alanına alınıyor.</p>
                    <div class="progress ocr-progress mx-auto" role="progressbar" aria-label="OCR ilerlemesi" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar" id="personelOcrProgressBar" style="width:0%"></div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center justify-content-center gap-2 mt-3">
                        <span class="ocr-info-chip"><i class="bx bx-file-blank"></i><span id="personelOcrBelgeSayisi">0 belge</span></span>
                        <span class="ocr-info-chip ocr-info-secure"><i class="bx bx-shield-quarter"></i>Yerel ve güvenli</span>
                        <span class="ocr-info-chip"><i class="bx bx-cloud-off"></i>Dışarı gönderilmez</span>
                    </div>
                </div>
                <div id="personelBelgeAnalizSonuc" class="d-none">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="mb-0">Bulunan bilgiler</h6>
                        <button type="button" class="btn btn-sm btn-link" id="btnPersonelBelgeYeniAnaliz">Yeni analiz</button>
                    </div>
                    <div id="personelBelgeUyarilar"></div>
                    <div class="table-responsive border rounded">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light"><tr><th style="width:42px"></th><th>Alan</th><th>Bulunan Değer</th><th>Kaynak</th><th>Güven</th></tr></thead>
                            <tbody id="personelBelgeAlanlar"></tbody>
                        </table>
                    </div>
                    <div id="personelBelgeArsivAlani" class="mt-3 d-none">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <div>
                                <h6 class="mb-0"><i class="bx bx-folder-plus text-primary me-1"></i>İşe giriş evraklarına kaydet</h6>
                                <small class="text-muted">Eşleşen belgeler personel kaydedilirken Evraklar sekmesine eklenir.</small>
                            </div>
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="personelBelgeTumunuArsivle" checked>
                                <label class="form-check-label" for="personelBelgeTumunuArsivle">Tümü</label>
                            </div>
                        </div>
                        <div id="personelBelgeArsivListesi" class="list-group"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Kapat</button>
                <button type="button" class="btn btn-primary" id="btnPersonelBelgeleriAnalizEt"><i class="bx bx-scan me-1"></i> Yerel OCR ile Oku</button>
                <button type="button" class="btn btn-success d-none" id="btnPersonelBelgeAlanlariniUygula"><i class="bx bx-check me-1"></i> Seçimleri Uygula</button>
            </div>
        </div>
    </div>
</div>
