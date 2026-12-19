<?php
use App\Helper\Form;
use App\Helper\Helper;
?>

<style>
    #finansal .finance-overview {
        background: var(--bs-card-bg, #ffffff);
        border: 1px solid rgba(128, 137, 150, .2);
        border-radius: 12px;
        box-shadow: 0 2px 8px rgba(18, 38, 63, .04);
    }
    #finansal .finance-overview-icon, #finansal .finance-section-icon {
        align-items: center; display: inline-flex; flex: 0 0 auto; justify-content: center;
    }
    #finansal .finance-overview-icon {
        background: rgba(var(--bs-primary-rgb), .1);
        border-radius: 10px;
        color: var(--bs-primary);
        height: 40px;
        width: 40px;
    }
    #finansal .finance-section-card {
        border: 1px solid rgba(128, 137, 150, .2) !important;
        border-radius: 12px;
        box-shadow: 0 2px 10px rgba(18, 38, 63, .04);
        overflow: hidden;
    }
    #finansal .finance-section-card .card-header {
        background: transparent;
        padding: .85rem 1rem;
    }
    #finansal .finance-section-icon { border-radius: 9px; height: 34px; width: 34px; }
    #finansal .finance-section-icon.bank { background: rgba(80, 165, 241, .12); color: #50a5f1; }
    #finansal .finance-section-icon.benefit { background: rgba(241, 180, 76, .14); color: #d89d2f; }
    #finansal .finance-section-icon.social { background: rgba(52, 195, 143, .12); color: #34c38f; }
    #finansal .finance-subtitle { color: #74788d; font-size: 11.5px; line-height: 1.2; margin-top: 2px; }
    #finansal .finance-help { background: rgba(116, 120, 141, .055); border-radius: 9px; color: #74788d; font-size: .78rem; padding: .65rem .8rem; }
    #finansal .finance-group { background: #f8fafc; border: 1px solid rgba(128, 137, 150, .16); border-radius: 10px; padding: .9rem 1rem; }
    #finansal .finance-group > h6 { align-items: center; display: flex; gap: .35rem; }
    #finansal .iban-copy-field .form-control { padding-right: 3.25rem; }
    #finansal .iban-copy-button {
        align-items: center;
        background: transparent;
        border: 0;
        border-radius: 8px;
        color: #74788d;
        display: inline-flex;
        height: 36px;
        justify-content: center;
        padding: 0;
        position: absolute;
        right: 10px;
        top: 50%;
        transform: translateY(-50%);
        transition: background-color .15s ease, color .15s ease;
        width: 36px;
        z-index: 5;
    }
    #finansal .iban-copy-button:hover,
    #finansal .iban-copy-button:focus { background: rgba(85, 110, 230, .1); color: #556ee6; }
    #finansal .iban-copy-button.is-copied { background: rgba(52, 195, 143, .12); color: #34c38f; }
    #finansal .social-benefit-card { background: rgba(255,255,255,.7); border: 1px solid rgba(128, 137, 150, .16); border-radius: 12px; height: 100%; }
    #finansal .social-benefit-card .form-switch { align-items: center; background: rgba(52,195,143,.06); border-radius: 9px; display: flex; margin: -0.15rem -0.15rem 1rem; padding: .65rem .75rem; }
    #finansal .social-benefit-card .form-check-input {
        flex: 0 0 auto;
        float: none;
        margin-left: 0 !important;
        margin-right: .6rem;
        margin-top: 0;
        position: static;
    }
    #finansal .social-benefit-card .form-check-label { flex: 1; }
    #finansal .history-card { border: 1px solid rgba(128, 137, 150, .18) !important; border-radius: 14px; overflow: hidden; }
    #finansal .history-card .table > :not(caption) > * > * { padding: .8rem .9rem; }
    #finansal .history-card .table thead th { color: #74788d; font-size: .73rem; letter-spacing: .025em; text-transform: uppercase; white-space: nowrap; }
    [data-bs-theme="dark"] #finansal .finance-overview { background: var(--dark-ui-surface, #25282d); border-color: var(--dark-ui-border, rgba(255,255,255,.10)); }
    [data-bs-theme="dark"] #finansal .finance-group, [data-bs-theme="dark"] #finansal .social-benefit-card { background: rgba(255,255,255,.035); border-color: var(--dark-ui-border, rgba(255,255,255,.10)); }
    @media (max-width: 767.98px) { #finansal .finance-section-card .card-header, #finansal .finance-section-card .card-body { padding: .85rem; } }

    /* Select2 Multiple Floating Label Fix */
    .form-floating-custom .select2-container--default .select2-selection--multiple {
        min-height: 58px !important;
        padding-top: 20px !important;
        padding-bottom: 4px !important;
    }

    .form-floating-custom .select2-container--default .select2-selection--multiple .select2-selection__rendered {
        padding-left: 45px !important;
    }

    .form-floating-custom .select2-container--default .select2-selection--multiple .select2-selection__choice {
        margin-top: 2px !important;
        background-color: rgba(28, 132, 238, 0.1) !important;
        border: 1px solid rgba(28, 132, 238, 0.2) !important;
        color: #1c84ee !important;
        font-weight: 500;
    }

    .form-floating-custom .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
        color: #ef4444 !important;
        margin-right: 5px !important;
    }

    /* Fixed icon alignment for multiple select */
    .form-floating-custom .form-floating-icon {
        z-index: 10;
        pointer-events: none;
    }

    .readonly {
        opacity: 0.6;
        background-color: #f8f9fa;

    }

    /* Toggle Switch Styling */
    .form-switch-lg .form-check-input {
        width: 3rem;
        height: 1.5rem;
        cursor: pointer;
    }
    .form-switch-lg .form-check-label {
        padding-left: 0.5rem;
        padding-top: 0.2rem;
        cursor: pointer;
        font-size: 1rem;
    }
</style>

<div class="finance-overview px-3 py-2 mb-3">
    <div class="d-flex align-items-center gap-3">
        <span class="finance-overview-icon"><i class="bx bx-wallet fs-4"></i></span>
        <div>
            <h5 class="mb-0 text-dark fw-semibold font-size-15">Maaş ve yan haklar</h5>
            <p class="text-muted mb-0 font-size-12">Banka ödeme bilgileri, kesintiler, sosyal yardımlar ve maaş geçmişini tek akışta yönetin.</p>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-md-12">
        <div class="card border finance-section-card mb-0">
            <div class="card-header bg-transparent border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <span class="finance-section-icon bank"><i class="bx bx-money fs-5"></i></span>
                    <div><h5 class="card-title mb-0 text-dark font-size-14 fw-semibold">Maaş ve banka bilgileri</h5><div class="finance-subtitle">Ödeme hesapları ve vergi matrahı devri</div></div>
                </div>
            </div>
            <div class="card-body p-3">
                <!-- 1. Grup: Banka Bilgileri -->
                <div class="mb-3 finance-group">
                    <h6 class="fw-bold text-muted mb-3"><i class="bx bx-building-house me-1 text-primary"></i>Banka bilgileri</h6>
                    <div class="row">
                        <div class="col-md-4 mb-2">
                            <div class="iban-copy-field position-relative">
                                <?php echo Form::FormFloatInput("text", "iban_numarasi", Helper::formatIban($personel->iban_numarasi ?? ""), "TR00 0000 0000 0000 0000 0000 00", "Maaş IBAN Numarası", "credit-card", "form-control mask-iban", false, 32); ?>
                                <button type="button" class="iban-copy-button" id="btnCopyMaasIban" title="TR olmadan kopyala" aria-label="Maaş IBAN numarasını TR olmadan kopyala">
                                    <i class="bx bx-copy fs-5" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-4 mb-2">
                            <?php echo Form::FormFloatInput("text", "ek_odeme_iban_numarasi", Helper::formatIban($personel->ek_odeme_iban_numarasi ?? ""), "TR00 0000 0000 0000 0000 0000 00", "Ek Ödeme IBAN", "credit-card", "form-control mask-iban", false, 32); ?>
                        </div>
                        <div class="col-md-4 mb-2">
                            <?php echo Form::FormFloatInput("text", "kumulatif_matrah_devir", Helper::formattedMoney($personel->kumulatif_matrah_devir ?? 0), "Küm. Vergi Matrahı Devri", "Devir Kümülatif Matrah", "trending-up", "form-control money"); ?>
                        </div>
                    </div>
                </div>

                <!-- YAN HAKLAR VE BANKA BİLGİLERİ -->

                <!-- 3. Grup: Yan Haklar & Kesintiler -->
                <div class="mb-4 finance-group">
                    <h6 class="fw-bold text-muted mb-3"><i class="bx bx-star me-1 text-warning"></i>Yan haklar ve kesintiler</h6>
                    <div class="row">
                        <div class="col-md-3 mb-2">
                            <?php echo Form::FormSelect2("bes_kesintisi_varmi", ['1' => 'Evet', '0' => 'Hayır'], $personel->bes_kesintisi_varmi ?? '', "Bes Kesintisi Var mı?", "dollar-sign"); ?>
                        </div>
                        <div class="col-md-3 mb-2">
                            <?php echo Form::FormFloatInput("text", "sodexo", Helper::formattedMoney($personel->sodexo ?? 0), "Sodexo Ödemesi Tutarı", "Sodexo", "gift", "form-control money"); ?>
                        </div>
                        <div class="col-md-3 mb-2">
                            <?php echo Form::FormFloatInput("text", "sodexo_kart_no", $personel->sodexo_kart_no ?? "", "Sodexo Kart No", "Sodexo Kart Numarası", "credit-card"); ?>
                        </div>
                        <div class="col-md-3 mb-2">
                            <?php echo Form::FormSelect2("puantaj_hakedis_dahil", ["1" => "Evet", "0" => "Hayır"], $personel->puantaj_hakedis_dahil ?? 1, "Puantaj Çalışmaları", "check-circle"); ?>
                            <small class="text-muted d-block mt-1" style="font-size: 11px;">
                                <i class="bx bx-info-circle me-1 text-primary"></i>Puantaj çalışmaları resmi alacağa eklenir
                            </small>
                        </div>
                    </div>
                </div>

                <!-- 4. Grup: Ek Sosyal Yardımlar -->
                <div class="mt-4 pt-2 border-top finance-group">
                    <h6 class="fw-bold text-muted mb-3"><i class="bx bx-plus-circle me-1 text-success"></i>Ek sosyal yardımlar</h6>
                    <div class="row">
                        <!-- Yemek Yardımı -->
                        <div class="col-md-6 mb-3">
                            <div class="card social-benefit-card">
                                <div class="card-body p-3">
                                    <div class="form-check form-switch mb-3">
                                        <input type="hidden" name="yemek_yardimi_aliyor" value="0">
                                        <input class="form-check-input" type="checkbox" id="yemek_yardimi_aliyor" name="yemek_yardimi_aliyor" value="1" <?= ($personel->yemek_yardimi_aliyor ?? 0) == 1 ? 'checked' : '' ?>>
                                        <label class="form-check-label fw-bold text-dark" for="yemek_yardimi_aliyor">
                                            <i class="bx bx-dish me-1 text-primary"></i> Yemek Yardımı Alıyor mu?
                                        </label>
                                    </div>
                                    <div id="sectionYemekParametre" style="display: <?= ($personel->yemek_yardimi_aliyor ?? 0) == 1 ? 'block' : 'none' ?>;">
                                        <div class="row">
                                            <div class="col-md-7">
                                                <?php 
                                                $BordroParametreModel = new \App\Model\BordroParametreModel();
                                                $yemekParams = $BordroParametreModel->where('aktif', 1);
                                                $yemekOptions = [];
                                                $today = date('Y-m-d');
                                                foreach ($yemekParams as $yp) {
                                                    if (stripos($yp->kod, 'yemek') !== false) {
                                                        // Bitiş tarihi geçmişse listede gösterme
                                                        if (!empty($yp->gecerlilik_bitis) && $yp->gecerlilik_bitis < $today) {
                                                            continue;
                                                        }
                                                        $yemekOptions[$yp->id] = $yp->etiket . " (" . $yp->kod . ")";
                                                    }
                                                }
                                                echo Form::FormSelect2("yemek_yardimi_parametre_id", $yemekOptions, $personel->yemek_yardimi_parametre_id ?? '', "Yemek Yardımı Parametresi", "file-text");
                                                ?>
                                            </div>
                                            <div class="col-md-5">
                                                <div class="d-flex align-items-center">
                                                    <div class="flex-grow-1">
                                                        <?php echo Form::FormFloatInput("text", "yemek_yardimi_tutari", Helper::formattedMoney($personel->yemek_yardimi_tutari ?? 0), "Manuel Yemek Tutarı", "Manuel Tutar", "dollar-sign", "form-control money"); ?>
                                                    </div>
                                                    <div class="ms-2 mt-3">
                                                        <div class="form-check" title="Bu seçenek işaretlenirse, yemek yardımı tutarı sistem tarafından (Hedef Maaş - Asgari Ücret) farkı olarak otomatik hesaplanır ve toplam hakediş sözleşme tutarına eşitlenir.">
                                                            <input type="hidden" name="yemek_yardimi_dahil" value="0">
                                                            <input class="form-check-input" type="checkbox" name="yemek_yardimi_dahil" value="1" id="yemek_yardimi_dahil" <?= ($personel->yemek_yardimi_dahil ?? 0) == 1 ? 'checked' : '' ?>>
                                                            <label class="form-check-label text-nowrap" for="yemek_yardimi_dahil" style="font-size: 11px;">
                                                                Maaşa Dahil
                                                            </label>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Eş Yardımı -->
                        <div class="col-md-6 mb-3">
                            <div class="card social-benefit-card">
                                <div class="card-body p-3">
                                    <div class="form-check form-switch mb-3">
                                        <input type="hidden" name="es_yardimi_aliyor" value="0">
                                        <input class="form-check-input" type="checkbox" id="es_yardimi_aliyor" name="es_yardimi_aliyor" value="1" <?= ($personel->es_yardimi_aliyor ?? 0) == 1 ? 'checked' : '' ?>>
                                        <label class="form-check-label fw-bold text-dark" for="es_yardimi_aliyor">
                                            <i class="bx bx-heart me-1 text-danger"></i> Eş Yardımı Alıyor mu?
                                        </label>
                                    </div>
                                    <div id="sectionEsParametre" style="display: <?= ($personel->es_yardimi_aliyor ?? 0) == 1 ? 'block' : 'none' ?>;">
                                        <div class="row">
                                            <div class="col-md-7">
                                        <?php 
                                        $esParams = $BordroParametreModel->where('aktif', 1);
                                        $esOptions = [];
                                        foreach ($esParams as $ep) {
                                            if (stripos($ep->kod, 'es_yardimi') !== false || stripos($ep->kod, 'aile') !== false) {
                                                // Bitiş tarihi geçmişse listede gösterme
                                                if (!empty($ep->gecerlilik_bitis) && $ep->gecerlilik_bitis < $today) {
                                                    continue;
                                                }
                                                $esOptions[$ep->id] = $ep->etiket . " (" . $ep->kod . ")";
                                            }
                                        }
                                        echo Form::FormSelect2("es_yardimi_parametre_id", $esOptions, $personel->es_yardimi_parametre_id ?? '', "Eş Yardımı Parametresi", "file-text");
                                        ?>
                                            </div>
                                            <div class="col-md-5">
                                                <div class="d-flex align-items-center">
                                                    <div class="flex-grow-1">
                                                        <?php echo Form::FormFloatInput("text", "es_yardimi_tutari", Helper::formattedMoney($personel->es_yardimi_tutari ?? 0), "Manuel Es Yardimi Tutari", "Manuel Tutar", "dollar-sign", "form-control money"); ?>
                                                    </div>
                                                    <div class="ms-2 mt-3">
                                                        <div class="form-check">
                                                            <input type="hidden" name="es_yardimi_dahil" value="0">
                                                            <input class="form-check-input" type="checkbox" name="es_yardimi_dahil" value="1" id="es_yardimi_dahil" <?= ($personel->es_yardimi_dahil ?? 0) == 1 ? 'checked' : '' ?>>
                                                            <label class="form-check-label text-nowrap" for="es_yardimi_dahil" style="font-size: 11px;">
                                                                Maa&#351;a Dahil
                                                            </label>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-12 mt-3">
        <div class="card border h-100 history-card">
            <div class="card-header bg-transparent border-bottom d-flex justify-content-between align-items-center py-3">
                <div class="d-flex align-items-center gap-2">
                    <div class="avatar-xs d-flex align-items-center justify-content-center bg-primary-subtle text-primary rounded-2" style="width:34px;height:34px;font-size:18px;flex-shrink:0;">
                        <i class="bx bx-briefcase"></i>
                    </div>
                    <div>
                        <h5 class="card-title mb-0 text-dark fw-bold">Maaş Tipi Geçmişi</h5>
                        <div class="small text-muted">Çalışma devam ederken yapılan görev, maaş türü ve ücret değişikliklerini yönetin.</div>
                    </div>
                </div>
                <div id="gorevGecmisiButtonContainer">
                    <?php if ($id > 0): ?>
                        <?php 
                        ?>
                        <button type="button" class="btn btn-sm btn-primary" id="btnOpenGorevGecmisiModal">
                            <i class="bx bx-plus"></i> Maaş Değişikliği Tanımla
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-body p-1">
                <?php if ($id > 0): ?>
                    <div class="table-responsive">
                        <table id="tblGorevGecmisi" class="table table-hover mb-0 w-100">
                            <thead class="table-light">
                                <tr>
                                    <th style="display:none">ID</th>
                                    <th data-filter="string">Departman & Görev</th>
                                    <th data-filter="select">Maaş Tipi</th>
                                    <th data-filter="number">Tutar</th>
                                    <th data-filter="date">Başlangıç Tarihi</th>
                                    <th data-filter="date">Bitiş Tarihi</th>
                                    <th data-filter="select">Durum</th>
                                    <th class="text-center">İşlem</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $gorevGecmisi = $PersonelModel->getGorevGecmisi($id);
                                if (!empty($gorevGecmisi)):
                                    foreach ($gorevGecmisi as $g):
                                        ?>
                                        <tr>
                                            <td style="display:none"><?= $g->id ?></td>
                                            <td>
                                                <div class="d-flex flex-column">
                                                    <span
                                                        class="fw-bold text-dark"><?= htmlspecialchars($g->gorev ?? 'Belirtilmemiş') ?></span>
                                                    <small class="text-muted"><?= htmlspecialchars($g->departman ?? '') ?></small>
                                                </div>
                                            </td>
                                            <td><span
                                                    class="fw-bold text-dark"><?= htmlspecialchars($g->maas_durumu ?? '') ?></span>
                                            </td>
                                            <td><?= Helper::formattedMoney($g->maas_tutari ?? 0) ?></td>
                                            <td><?= date('d.m.Y', strtotime($g->baslangic_tarihi)) ?></td>
                                            <td><?= $g->bitis_tarihi ? date('d.m.Y', strtotime($g->bitis_tarihi)) : '<span class="badge bg-soft-success text-success">Devam Ediyor</span>' ?>
                                            </td>
                                            <td>
                                                <?php
                                                $bugun = date('Y-m-d');
                                                if ($g->baslangic_tarihi <= $bugun && ($g->bitis_tarihi === null || $g->bitis_tarihi >= $bugun)) {
                                                    if ($g->bitis_tarihi === null) {
                                                        echo '<span class="badge bg-success">Aktif</span>';
                                                    } elseif ($g->bitis_tarihi == $bugun) {
                                                        echo '<span class="badge bg-warning">Bitti</span>';
                                                    } else {
                                                        echo '<span class="badge bg-info">Süreli Aktif</span>';
                                                    }
                                                } else {
                                                    echo '<span class="badge bg-secondary">Pasif</span>';
                                                }
                                                ?>
                                            </td>
                                            <td class="text-center text-nowrap">
                                                <button type="button"
                                                    class="btn btn-sm btn-soft-primary btn-gorev-gecmisi-duzenle me-1"
                                                    data-id="<?= $g->id ?>" title="Düzenle">
                                                    <i class="bx bx-edit-alt"></i>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-soft-danger btn-gorev-gecmisi-sil"
                                                    data-id="<?= $g->id ?>" title="Sil">
                                                    <i class="bx bx-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="p-4 text-center text-muted">
                        <i class="bx bx-info-circle fs-2 mb-2 d-block"></i>
                        Yeni personel eklerken önce personeli kaydedin, ardından maaş tipi tanımlaması yapabilirsiniz.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Personele Özel İş Türü Ücretleri Tablosu -->
    <div class="col-md-12 mt-3">
        <div class="card border h-100 shadow-sm history-card">
            <div class="card-header bg-transparent border-bottom d-flex justify-content-between align-items-center py-3">
                <div class="d-flex align-items-center gap-2">
                    <div class="avatar-xs d-flex align-items-center justify-content-center bg-primary-subtle text-primary rounded-2" style="width:34px;height:34px;font-size:18px;flex-shrink:0;">
                        <i class="bx bx-purchase-tag"></i>
                    </div>
                    <div>
                        <h5 class="card-title mb-0 text-dark fw-bold">Özel İş Türü Birim Fiyatları</h5>
                        <div class="small text-muted">Bu personele özel tanımlanan birim fiyatlar, sistemdeki genel iş türü fiyatlarının üzerine yazar.</div>
                    </div>
                </div>
                <div>
                    <?php if ($id > 0): ?>
                        <button type="button" class="btn btn-sm btn-primary" id="btnOpenOzelUcretModal">
                            <i class="bx bx-plus me-1"></i> Yeni Özel Fiyat Tanımla
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-body p-1">
                <?php if ($id > 0): ?>
                    <div class="table-responsive">
                        <table id="tblOzelIsTuruUcretleri" class="table table-hover align-middle mb-0 w-100">
                            <thead class="table-light">
                                <tr>
                                    <th data-filter="string">İş Türü</th>
                                    <th data-filter="number">Özel Birim Ücret</th>
                                    <th data-filter="number">Özel Araçlı Ücret</th>
                                    <th data-filter="date">Geçerlilik Başlangıç</th>
                                    <th data-filter="date">Geçerlilik Bitiş</th>
                                    <th data-filter="select">Durum</th>
                                    <th class="text-center">İşlem</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $ozelUcretler = $PersonelModel->getOzelIsTuruUcretleri($id);
                                if (!empty($ozelUcretler)):
                                    foreach ($ozelUcretler as $ou):
                                ?>
                                    <tr>
                                        <td>
                                            <span class="fw-bold text-dark"><?= htmlspecialchars($ou->is_turu_adi ?? 'Belirtilmemiş') ?></span>
                                            <?php if (!empty($ou->tur_adi)): ?>
                                                <br><small class="text-muted"><?= htmlspecialchars($ou->tur_adi) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= floatval($ou->ucret ?? 0) > 0 ? '<span class="badge bg-soft-primary text-primary fs-6 px-2 py-1">' . Helper::formattedMoney($ou->ucret) . '</span>' : '<span class="badge bg-soft-secondary text-secondary fs-6 px-2 py-1">0,00 ₺ (Ücretsiz)</span>' ?></td>
                                        <td><?= floatval($ou->aracli_ucret ?? 0) > 0 ? '<span class="badge bg-soft-info text-info fs-6 px-2 py-1">' . Helper::formattedMoney($ou->aracli_ucret) . '</span>' : '<span class="text-muted">-</span>' ?></td>
                                        <td><?= (!empty($ou->gecerlilik_baslangic) && $ou->gecerlilik_baslangic !== '0000-00-00') ? date('d.m.Y', strtotime($ou->gecerlilik_baslangic)) : '<span class="text-muted">-</span>' ?></td>
                                        <td><?= (!empty($ou->gecerlilik_bitis) && $ou->gecerlilik_bitis !== '0000-00-00') ? date('d.m.Y', strtotime($ou->gecerlilik_bitis)) : '<span class="badge bg-soft-success text-success">Süresiz</span>' ?></td>
                                        <td>
                                            <?php
                                            $bugun = date('Y-m-d');
                                            $ouBitis = $ou->gecerlilik_bitis;
                                            $isAktif = intval($ou->aktif ?? 1) === 1;
                                            $bitisBitti = (!empty($ouBitis) && $ouBitis !== '0000-00-00' && $ouBitis < $bugun);
                                            
                                            if (!$isAktif) {
                                                echo '<span class="badge bg-secondary">Pasif</span>';
                                            } elseif ($bitisBitti) {
                                                echo '<span class="badge bg-warning">Süresi Doldu</span>';
                                            } else {
                                                echo '<span class="badge bg-success">Aktif</span>';
                                            }
                                            ?>
                                        </td>
                                        <td class="text-center text-nowrap">
                                            <button type="button" class="btn btn-sm btn-soft-primary btn-ozel-ucret-duzenle me-1" data-id="<?= $ou->id ?>" title="Düzenle">
                                                <i class="bx bx-edit-alt"></i>
                                            </button>
                                            <button type="button" class="btn btn-sm btn-soft-danger btn-ozel-ucret-sil" data-id="<?= $ou->id ?>" title="Sil">
                                                <i class="bx bx-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-4 text-muted">
                                            <i class="bx bx-info-circle fs-4 d-block mb-1"></i>
                                            Bu personele ait özel birim fiyat tanımı bulunmuyor. Sistem genel iş türü fiyatlarını baz almaktadır.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="p-4 text-center text-muted">
                        <i class="bx bx-info-circle fs-2 mb-2 d-block"></i>
                        Personeli kaydettikten sonra özel birim fiyat tanımlaması yapabilirsiniz.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<script>
$(document).ready(function() {
    $('#btnCopyMaasIban').on('click', async function() {
        const button = this;
        const iban = String($('#iban_numarasi').val() || '')
            .replace(/\s+/g, '')
            .replace(/^TR/i, '');

        if (!iban) {
            Swal.fire({
                icon: 'warning',
                title: 'IBAN bulunamadı',
                timer: 1400,
                showConfirmButton: false
            });
            return;
        }

        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(iban);
            } else {
                const copyArea = document.createElement('textarea');
                copyArea.value = iban;
                copyArea.style.position = 'fixed';
                copyArea.style.opacity = '0';
                document.body.appendChild(copyArea);
                copyArea.select();
                const copied = document.execCommand('copy');
                copyArea.remove();
                if (!copied) throw new Error('Kopyalama başarısız');
            }

            $(button).addClass('is-copied').find('i').attr('class', 'bx bx-check fs-5');
            setTimeout(function() {
                $(button).removeClass('is-copied').find('i').attr('class', 'bx bx-copy fs-5');
            }, 1400);
        } catch (error) {
            Swal.fire({
                icon: 'error',
                title: 'Kopyalanamadı',
                text: 'IBAN numarası panoya kopyalanırken bir hata oluştu.'
            });
        }
    });

    // Yemek Yardımı Toggle
    $('input[name="yemek_yardimi_aliyor"]').on('change', function() {
      if ($(this).is(':checked')) {
        $('#sectionYemekParametre').slideDown();
      } else {
        $('#sectionYemekParametre').slideUp();
        $('select[name="yemek_yardimi_parametre_id"]').val('').trigger('change');
        $('input[name="yemek_yardimi_tutari"]').val('0,00');
        $('input[name="yemek_yardimi_dahil"]').prop('checked', false);
      }
    });

    // Eş Yardımı Toggle
    $('input[name="es_yardimi_aliyor"]').on('change', function() {
        if ($(this).is(':checked')) {
            $('#sectionEsParametre').slideDown();
        } else {
            $('#sectionEsParametre').slideUp();
            $('select[name="es_yardimi_parametre_id"]').val('').trigger('change');
            $('input[name="es_yardimi_tutari"]').val('0,00');
            $('input[name="es_yardimi_dahil"]').prop('checked', false);
        }
    });
});
</script>
