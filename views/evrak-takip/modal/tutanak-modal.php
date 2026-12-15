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
<div class="modal fade" id="tutanakModal" tabindex="-1" aria-labelledby="tutanakModalLabel" aria-hidden="true" data-sabit-personel="<?= htmlspecialchars($tutanakSabitPersonel, ENT_QUOTES, 'UTF-8') ?>">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-bottom-0 pb-0 pt-4 px-4 align-items-start">
                <div class="d-flex align-items-center">
                    <div class="bg-primary-subtle text-primary rounded-circle d-flex align-items-center justify-content-center me-3" style="width: 48px; height: 48px;">
                        <i class="bx bx-file font-size-22"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold mb-1" id="tutanakModalLabel">Yeni Tutanak</h5>
                        <p class="text-muted small mb-0" data-modal-subtitle>İmzalı nüsha yüklenince evrak takibe kaydedilir.</p>
                    </div>
                </div>
                <button type="button" class="btn-close mt-1" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>

            <form id="tutanakForm" autocomplete="off" class="d-flex flex-column flex-grow-1" style="min-height:0;overflow:hidden;">
                <input type="hidden" name="action" value="tutanak-kaydet">
                <input type="hidden" name="id" id="tutanak_id" value="">

                <div class="modal-body px-4 pt-3 pb-2">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <?= Form::FormSelect2('personel_id', $tutanakPersonelOptions, $tutanakSabitPersonel, 'Personel', 'user', 'key', '', 'form-select select2', false, 'width:100%', '', 'tutanak_personel_id') ?>
                        </div>
                        <div class="col-md-6">
                            <?= Form::FormSelect2('tutanak_turu', $tutanakTurOptions, 'olay_tespit', 'Tutanak Türü', 'file-text', 'key', '', 'form-select select2', false, 'width:100%', '', 'tutanak_turu') ?>
                        </div>

                        <div class="col-md-4">
                            <?= Form::FormFloatInput('text', 'duzenleme_tarihi', date('d.m.Y'), 'gg.aa.yyyy', 'Düzenleme Tarihi', 'calendar', 'form-control tutanak-tarih', true, 10, 'off') ?>
                        </div>
                        <div class="col-md-3">
                            <?= Form::FormFloatInput('text', 'duzenleme_saati', date('H:i'), 'ss:dd', 'Düzenleme Saati', 'clock', 'form-control tutanak-saat', false, 5, 'off') ?>
                        </div>
                        <div class="col-md-5">
                            <?= Form::FormFloatInput('text', 'duzenleme_yeri', '', 'Düzenlendiği Yer / Departman', 'Düzenlendiği Yer / Departman', 'map-pin', 'form-control', false, 255) ?>
                        </div>

                        <div class="col-12 tutanak-grup" data-turler="savunma_istemi,tebellug_imtina,savunma_imtina">
                            <?= Form::FormSelect2('ust_tutanak_id', ['' => 'Bağlı tutanak yok'], '', 'Bağlı Olay Tespit / Savunma İstemi', 'link', 'key', '', 'form-select select2', false, 'width:100%', '', 'ust_tutanak_id') ?>
                        </div>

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
                            <?= Form::FormFloatTextarea('olay_aciklamasi', '', 'Olay / isnat edilen fiil ayrıntılı ve somut olarak yazılır', 'Olay / İsnat Edilen Fiil *', 'file-text', 'form-control', false, '110px', 4) ?>
                        </div>
                        <div class="col-12 tutanak-grup" data-turler="olay_tespit">
                            <?= Form::FormFloatTextarea('zarar_etki', '', 'Oluşan zarar veya çalışma düzenine etkisi', 'Zarar / Çalışma Düzenine Etkisi', 'alert-circle', 'form-control', false, '80px', 3) ?>
                        </div>

                        <div class="col-md-4 tutanak-grup" data-turler="savunma_istemi,tebellug_imtina,savunma_imtina">
                            <?= Form::FormFloatInput('text', 'teblig_tarihi', '', 'gg.aa.yyyy', 'Tebliğ Tarihi', 'calendar', 'form-control tutanak-tarih', false, 10, 'off') ?>
                        </div>
                        <div class="col-md-3 tutanak-grup" data-turler="savunma_istemi,tebellug_imtina">
                            <?= Form::FormFloatInput('text', 'teblig_saati', '', 'ss:dd', 'Tebliğ Saati', 'clock', 'form-control tutanak-saat', false, 5, 'off') ?>
                        </div>
                        <div class="col-md-5 tutanak-grup" data-turler="savunma_istemi,tebellug_imtina,savunma_imtina">
                            <?= Form::FormFloatInput('number', 'savunma_suresi_gun', '3', 'Savunma Süresi (iş günü)', 'Savunma Süresi (iş günü)', 'hash', 'form-control', false, null, 'off', false, 'min="1" max="30"') ?>
                        </div>

                        <div class="col-12 tutanak-grup" data-turler="olay_tespit">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="imza_imtina" name="imza_imtina" value="1">
                                <label class="form-check-label" for="imza_imtina">Çalışan tutanağı imzalamaktan imtina etti (şerh eklenir)</label>
                            </div>
                        </div>

                        <div class="col-12"><hr class="my-1"><span class="text-muted font-size-12 fw-semibold">TUTANAĞI DÜZENLEYENLER</span></div>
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

                        <div class="col-12 tutanak-grup" data-turler="olay_tespit,tebellug_imtina,savunma_imtina"><hr class="my-1"><span class="text-muted font-size-12 fw-semibold">TANIKLAR</span></div>
                        <div class="col-md-5 tutanak-grup" data-turler="olay_tespit,tebellug_imtina,savunma_imtina">
                            <?= Form::FormFloatInput('text', 'tanik1_ad', '', 'Tanık 1 Adı Soyadı', 'Tanık 1 Adı Soyadı', 'user', 'form-control', false, 150) ?>
                        </div>
                        <div class="col-md-3 tutanak-grup" data-turler="olay_tespit,tebellug_imtina,savunma_imtina">
                            <?= Form::FormFloatInput('text', 'tanik1_tc', '', 'T.C. Kimlik No', 'T.C. Kimlik No', 'credit-card', 'form-control', false, 11) ?>
                        </div>
                        <div class="col-md-4 tutanak-grup" data-turler="olay_tespit,tebellug_imtina,savunma_imtina">
                            <?= Form::FormFloatInput('text', 'tanik1_gorev', '', 'Görevi', 'Görevi', 'briefcase', 'form-control', false, 150) ?>
                        </div>
                        <div class="col-md-5 tutanak-grup" data-turler="olay_tespit,tebellug_imtina">
                            <?= Form::FormFloatInput('text', 'tanik2_ad', '', 'Tanık 2 Adı Soyadı', 'Tanık 2 Adı Soyadı', 'user', 'form-control', false, 150) ?>
                        </div>
                        <div class="col-md-3 tutanak-grup" data-turler="olay_tespit,tebellug_imtina">
                            <?= Form::FormFloatInput('text', 'tanik2_tc', '', 'T.C. Kimlik No', 'T.C. Kimlik No', 'credit-card', 'form-control', false, 11) ?>
                        </div>
                        <div class="col-md-4 tutanak-grup" data-turler="olay_tespit,tebellug_imtina">
                            <?= Form::FormFloatInput('text', 'tanik2_gorev', '', 'Görevi', 'Görevi', 'briefcase', 'form-control', false, 150) ?>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top bg-white px-4 py-3 flex-shrink-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Vazgeç</button>
                    <button type="submit" class="btn btn-primary px-4" id="btnTutanakKaydet"><i class="bx bx-save me-1"></i> Kaydet</button>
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
