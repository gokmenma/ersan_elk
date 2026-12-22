<?php

use App\Helper\BordroGorunum;
use App\Service\Gate;

if (!Gate::isSuperAdmin()) {
    return;
}

$eldenGizli = BordroGorunum::eldenGizli();
?>

<form action="" id="bordroGorunumForm">
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-light">
            <h5 class="mb-0 text-primary"><i class="bx bx-hide me-2"></i>Bordro Görünüm Ayarları</h5>
        </div>
        <div class="card-body p-4">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h6 class="mb-1">Elden Tutarları Gizle</h6>
                    <p class="text-muted mb-0 font-size-13">
                        Açıkken bordro ekranlarında, detaylarda, Excel çıktılarında ve mobil ekranlarda elden tutar alanları gösterilmez.
                        Hesaplama ve kayıtlı veriler değişmez.
                    </p>
                </div>
                <div class="col-md-4 text-end">
                    <div class="form-check form-switch form-switch-lg d-inline-block">
                        <input class="form-check-input" type="checkbox" role="switch" id="bordro_elden_gizli"
                            name="bordro_elden_gizli" value="1" <?= $eldenGizli ? 'checked' : '' ?>>
                        <label class="form-check-label" for="bordro_elden_gizli">
                            <span id="bordro-elden-durum" class="badge <?= $eldenGizli ? 'bg-danger' : 'bg-success' ?> font-size-12">
                                <?= $eldenGizli ? 'Gizli' : 'Görünür' ?>
                            </span>
                        </label>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="row mt-4 mb-3">
        <div class="col-md-12 text-end">
            <button type="button" id="saveBordroGorunumButton" class="btn btn-success waves-effect btn-label waves-light">
                <i class="ti ti-device-floppy label-icon me-1"></i> Ayarları Kaydet
            </button>
        </div>
    </div>
</form>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        $('#bordro_elden_gizli').on('change', function () {
            const gizli = this.checked;
            $('#bordro-elden-durum').text(gizli ? 'Gizli' : 'Görünür').toggleClass('bg-danger', gizli).toggleClass('bg-success', !gizli);
        });
        $('#saveBordroGorunumButton').on('click', function () {
            $.post('views/ayarlar/api.php', {
                action: 'save_bordro_gorunum',
                bordro_elden_gizli: $('#bordro_elden_gizli').is(':checked') ? 1 : 0
            }, null, 'json').done(function (r) {
                Swal.fire(r.status === 'success' ? 'Başarılı' : 'Hata', r.message, r.status);
            }).fail(function () {
                Swal.fire('Hata', 'Ayar kaydedilemedi.', 'error');
            });
        });
    });
</script>
