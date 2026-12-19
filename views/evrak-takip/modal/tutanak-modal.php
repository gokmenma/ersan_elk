<?php

use App\Helper\Form;
use App\Model\PersonelTutanakModel;

$tutanakTurOptions = [];
foreach (PersonelTutanakModel::TURLER as $anahtar => $tur) {
    if ($anahtar === 'savunma_istemi') {
        continue;
    }
    $tutanakTurOptions[$anahtar] = $tur['etiket'];
}
$tutanakPersonelOptions = $tutanakPersonelOptions ?? ['' => 'Personel Seçiniz...'];
$tutanakSabitPersonel = $tutanakSabitPersonel ?? '';
?>
<link rel="stylesheet" href="views/evrak-takip/css/tutanak-modal.css?v=<?= (int) @filemtime(dirname(__DIR__) . '/css/tutanak-modal.css') ?>">
<div class="modal fade tn-modal" id="tutanakModal" tabindex="-1" aria-labelledby="tutanakModalLabel" aria-hidden="true" data-sabit-personel="<?= htmlspecialchars($tutanakSabitPersonel, ENT_QUOTES, 'UTF-8') ?>">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header premium-modal-header modal-header-danger" id="tutanakHeader">
                <div class="modal-title-section">
                    <div class="modal-icon-box"><i class="bx bx-error-circle" id="tutanakHeaderIcon"></i></div>
                    <div class="modal-title-group">
                        <h5 class="modal-title" id="tutanakModalLabel">Yeni Tutanak</h5>
                        <p class="modal-subtitle" id="tutanakModalSubtitle">Yeni kayıt oluşturmak için bilgileri doldurun.</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>

            <form id="tutanakForm" autocomplete="off" novalidate class="d-flex flex-column flex-grow-1 tn-form">
                <input type="hidden" name="action" value="tutanak-kaydet">
                <input type="hidden" name="id" id="tutanak_id" value="">

                <div class="modal-body tn-body">
                    <section class="tn-section">
                        <div class="tn-section-head"><i class="bx bx-info-circle"></i><span>Genel Bilgiler</span></div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <?= Form::FormSelect2('personel_id', $tutanakPersonelOptions, $tutanakSabitPersonel, 'Personel *', 'user', 'key', '', 'form-select select2', false, 'width:100%', '', 'tutanak_personel_id') ?>
                                <div class="tn-error" data-for="tutanak_personel_id">Lütfen personel seçiniz.</div>
                            </div>
                            <div class="col-md-6">
                                <?= Form::FormSelect2('tutanak_turu', $tutanakTurOptions, 'olay_tespit', 'Tutanak Türü *', 'file-text', 'key', '', 'form-select select2', false, 'width:100%', '', 'tutanak_turu') ?>
                            </div>
                            <div class="col-12">
                                <div class="tn-tur-bilgi" id="tutanakTurBilgi" data-renk="danger"><i class="bx bx-info-circle"></i><span></span></div>
                            </div>

                            <div class="col-md-4">
                                <?= Form::FormFloatInput('text', 'duzenleme_tarihi', date('d.m.Y'), 'gg.aa.yyyy', 'Düzenleme Tarihi *', 'calendar', 'form-control tutanak-tarih', true, 10, 'off') ?>
                                <div class="tn-error" data-for="duzenleme_tarihi">Düzenleme tarihi zorunludur.</div>
                            </div>
                            <div class="col-md-3">
                                <?= Form::FormFloatInput('text', 'duzenleme_saati', date('H:i'), 'ss:dd', 'Düzenleme Saati', 'clock', 'form-control tutanak-saat', false, 5, 'off') ?>
                            </div>
                            <div class="col-md-5">
                                <?= Form::FormFloatInput('text', 'duzenleme_yeri', '', 'Düzenlendiği Yer / Departman', 'Düzenlendiği Yer / Departman', 'map-pin', 'form-control', false, 255) ?>
                            </div>
                        </div>
                    </section>

                    <section class="tn-section tutanak-grup" data-turler="savunma_istemi,tebellug_imtina,savunma_imtina">
                        <div class="tn-section-head"><i class="bx bx-link"></i><span>Bağlı Tutanak</span></div>
                        <div class="row g-3">
                            <div class="col-12">
                                <?= Form::FormSelect2('ust_tutanak_id', ['' => 'Bağlı tutanak yok'], '', 'Bağlı Olay Tespit / Savunma İstemi', 'link', 'key', '', 'form-select select2', false, 'width:100%', '', 'ust_tutanak_id') ?>
                            </div>
                        </div>
                    </section>

                    <section class="tn-section tutanak-grup" data-turler="olay_tespit,savunma_istemi,savunma_imtina,tebellug_imtina">
                        <div class="tn-section-head"><i class="bx bx-edit-alt"></i><span data-tn-baslik="olay">Olay Bilgileri</span></div>
                        <div class="row g-3">
                            <div class="col-md-4 tutanak-grup" data-turler="olay_tespit,savunma_istemi">
                                <?= Form::FormFloatInput('text', 'olay_tarihi', '', 'gg.aa.yyyy', 'Olay Tarihi', 'calendar', 'form-control tutanak-tarih', false, 10, 'off') ?>
                            </div>
                            <div class="col-md-3 tutanak-grup" data-turler="olay_tespit,savunma_istemi">
                                <?= Form::FormFloatInput('text', 'olay_saati', '', 'ss:dd', 'Olay Saati', 'clock', 'form-control tutanak-saat', false, 5, 'off') ?>
                            </div>
                            <div class="col-md-5 tutanak-grup" data-turler="olay_tespit,savunma_istemi,savunma_imtina,tebellug_imtina">
                                <?= Form::FormFloatInput('text', 'konu', '', 'Kısa Konu (boşsa otomatik)', 'Kısa Konu', 'tag', 'form-control', false, 255) ?>
                            </div>

                            <div class="col-12 tutanak-grup" data-turler="olay_tespit,savunma_istemi,savunma_imtina">
                                <div class="tn-alan-sayac">
                                    <?= Form::FormFloatTextarea('olay_aciklamasi', '', 'Olay / isnat edilen fiil ayrıntılı ve somut olarak yazılır', 'Olay / İsnat Edilen Fiil *', 'file-text', 'form-control', false, '120px', 4, 'maxlength="5000" data-sayac="5000"') ?>
                                    <span class="tn-sayac" data-sayac-for="olay_aciklamasi">0 / 5000</span>
                                </div>
                                <div class="tn-error" data-for="olay_aciklamasi">Olay / isnat edilen fiil açıklaması zorunludur.</div>
                                <div class="tn-ipucu"><i class="bx bx-bulb"></i> Kim, ne zaman, nerede, ne yaptı? Yorum katmadan, görülen ve tespit edilen somut olguları yazın.</div>
                            </div>
                            <div class="col-12 tutanak-grup" data-turler="olay_tespit">
                                <div class="tn-alan-sayac">
                                    <?= Form::FormFloatTextarea('zarar_etki', '', 'Oluşan zarar veya çalışma düzenine etkisi', 'Zarar / Çalışma Düzenine Etkisi', 'alert-circle', 'form-control', false, '80px', 3, 'maxlength="3000" data-sayac="3000"') ?>
                                    <span class="tn-sayac" data-sayac-for="zarar_etki">0 / 3000</span>
                                </div>
                            </div>
                            <div class="col-12 tutanak-grup" data-turler="olay_tespit">
                                <label class="tn-switch-kart" for="imza_imtina">
                                    <span class="tn-switch-ikon"><i class="bx bx-pen"></i></span>
                                    <span class="tn-switch-metin">
                                        <strong>Çalışan tutanağı imzalamaktan imtina etti</strong>
                                        <small>İşaretlenirse tutanağa imtina şerhi eklenir.</small>
                                    </span>
                                    <span class="form-check form-switch mb-0">
                                        <input class="form-check-input" type="checkbox" role="switch" id="imza_imtina" name="imza_imtina" value="1">
                                    </span>
                                </label>
                            </div>
                        </div>
                    </section>

                    <section class="tn-section tutanak-grup" data-turler="savunma_istemi,tebellug_imtina,savunma_imtina">
                        <div class="tn-section-head"><i class="bx bx-timer"></i><span>Tebliğ ve Savunma Süresi</span></div>
                        <div class="row g-3">
                            <div class="col-md-4 tutanak-grup" data-turler="savunma_istemi,tebellug_imtina,savunma_imtina">
                                <?= Form::FormFloatInput('text', 'teblig_tarihi', '', 'gg.aa.yyyy', 'Tebliğ Tarihi', 'calendar', 'form-control tutanak-tarih', false, 10, 'off') ?>
                                <div class="tn-error" data-for="teblig_tarihi">Savunma istemi için tebliğ tarihi zorunludur.</div>
                            </div>
                            <div class="col-md-3 tutanak-grup" data-turler="savunma_istemi,tebellug_imtina">
                                <?= Form::FormFloatInput('text', 'teblig_saati', '', 'ss:dd', 'Tebliğ Saati', 'clock', 'form-control tutanak-saat', false, 5, 'off') ?>
                            </div>
                            <div class="col-md-5 tutanak-grup" data-turler="savunma_istemi,tebellug_imtina,savunma_imtina">
                                <?= Form::FormFloatInput('number', 'savunma_suresi_gun', '3', 'Savunma Süresi (iş günü)', 'Savunma Süresi (iş günü)', 'hash', 'form-control', false, null, 'off', false, 'min="1" max="30"') ?>
                            </div>
                        </div>
                    </section>

                    <section class="tn-section">
                        <div class="tn-section-head"><i class="bx bx-user-check"></i><span>Tutanağı Düzenleyenler</span></div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <?= Form::FormFloatInput('text', 'duzenleyen_ad', '', 'Yetkili Adı Soyadı', 'Birim Amiri / Yetkili', 'user-check', 'form-control', false, 150) ?>
                            </div>
                            <div class="col-md-6">
                                <?= Form::FormFloatInput('text', 'duzenleyen_unvan', '', 'Unvanı', 'Yetkili Unvanı', 'briefcase', 'form-control', false, 150) ?>
                            </div>
                            <div class="col-md-6 tutanak-grup" data-turler="olay_tespit,savunma_imtina">
                                <?= Form::FormFloatInput('text', 'sorumlu_ad', '', 'Departman Sorumlusu', 'Departman Sorumlusu', 'user', 'form-control', false, 150) ?>
                            </div>
                            <div class="col-md-6 tutanak-grup" data-turler="olay_tespit,savunma_imtina">
                                <?= Form::FormFloatInput('text', 'sorumlu_unvan', '', 'Unvanı', 'Sorumlu Unvanı', 'briefcase', 'form-control', false, 150) ?>
                            </div>
                        </div>
                    </section>

                    <section class="tn-section tutanak-grup" data-turler="olay_tespit,tebellug_imtina,savunma_imtina">
                        <div class="tn-section-head"><i class="bx bx-group"></i><span>Tanıklar</span><small class="tn-section-not">İsteğe bağlı</small></div>
                        <div class="tn-tanik">
                            <div class="tn-tanik-baslik"><span class="tn-tanik-no">1</span> Birinci Tanık</div>
                            <div class="row g-3">
                                <div class="col-md-5">
                                    <?= Form::FormFloatInput('text', 'tanik1_ad', '', 'Tanık 1 Adı Soyadı', 'Tanık 1 Adı Soyadı', 'user', 'form-control', false, 150) ?>
                                </div>
                                <div class="col-md-3">
                                    <?= Form::FormFloatInput('text', 'tanik1_tc', '', 'T.C. Kimlik No', 'T.C. Kimlik No', 'credit-card', 'form-control tn-tc', false, 11, 'off', false, 'inputmode="numeric"') ?>
                                    <div class="tn-error" data-for="tanik1_tc">11 haneli olmalıdır.</div>
                                </div>
                                <div class="col-md-4">
                                    <?= Form::FormFloatInput('text', 'tanik1_gorev', '', 'Görevi', 'Görevi', 'briefcase', 'form-control', false, 150) ?>
                                </div>
                            </div>
                        </div>
                        <div class="tn-tanik tutanak-grup" data-turler="olay_tespit,tebellug_imtina" id="tanik2Kutu">
                            <div class="tn-tanik-baslik"><span class="tn-tanik-no">2</span> İkinci Tanık
                                <button type="button" class="btn btn-sm btn-link text-danger p-0 ms-auto d-none" id="btnTanik2Kaldir"><i class="bx bx-x"></i> Kaldır</button>
                            </div>
                            <div class="row g-3 d-none" id="tanik2Alanlar">
                                <div class="col-md-5">
                                    <?= Form::FormFloatInput('text', 'tanik2_ad', '', 'Tanık 2 Adı Soyadı', 'Tanık 2 Adı Soyadı', 'user', 'form-control', false, 150) ?>
                                </div>
                                <div class="col-md-3">
                                    <?= Form::FormFloatInput('text', 'tanik2_tc', '', 'T.C. Kimlik No', 'T.C. Kimlik No', 'credit-card', 'form-control tn-tc', false, 11, 'off', false, 'inputmode="numeric"') ?>
                                    <div class="tn-error" data-for="tanik2_tc">11 haneli olmalıdır.</div>
                                </div>
                                <div class="col-md-4">
                                    <?= Form::FormFloatInput('text', 'tanik2_gorev', '', 'Görevi', 'Görevi', 'briefcase', 'form-control', false, 150) ?>
                                </div>
                            </div>
                            <button type="button" class="tn-ekle-btn" id="btnTanik2Ekle"><i class="bx bx-plus"></i> İkinci tanık ekle</button>
                        </div>
                    </section>
                </div>

                <div class="modal-footer tn-footer">
                    <span class="tn-footer-not"><kbd>Ctrl</kbd> + <kbd>Enter</kbd> ile kaydet &middot; <b>*</b> zorunlu alan</span>
                    <div class="d-flex gap-2 ms-auto">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Vazgeç</button>
                        <button type="submit" class="btn btn-primary px-4" id="btnTutanakKaydet"><i class="bx bx-save me-1"></i> Kaydet</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="tutanakDosyaModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <form id="tutanakDosyaForm" enctype="multipart/form-data">
                <input type="hidden" name="action" value="tutanak-dosya-yukle">
                <input type="hidden" name="id" id="tutanak_dosya_id" value="">
                <div class="modal-header border-bottom-0">
                    <h5 class="modal-title fw-bold" data-modal-title>İmzalı Tutanak Yükle</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
                </div>
                <div class="modal-body pt-0">
                    <p class="text-muted font-size-12" data-modal-subtitle>Islak imzalı taranmış tutanağı (PDF, JPG, PNG, WEBP; en fazla 10 MB) yükleyin. Yüklenince evrak takipte gelen evrak olarak numara alır; sonrasında tutanak düzenlenemez.</p>
                    <input type="file" class="form-control" name="dosya" id="tutanak_dosya" accept=".pdf,.jpg,.jpeg,.png,.webp" required>
                </div>
                <div class="modal-footer border-top-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Vazgeç</button>
                    <button type="submit" class="btn btn-primary px-4"><i class="bx bx-upload me-1"></i> Yükle</button>
                </div>
            </form>
        </div>
    </div>
</div>
