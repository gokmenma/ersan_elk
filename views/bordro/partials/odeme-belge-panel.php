<?php
if (empty($selectedDonem) || !\App\Service\Gate::allows('bordro/list')) return;

use App\Helper\Form;
use App\Helper\Security;
use App\Model\BordroOdemeBelgeModel;
use App\Service\BordroOdemeBelgeService;

$odemeBelgeUzantilar = '.' . implode(',.', BordroOdemeBelgeService::kabulEdilenUzantilar());
?>
<div class="modal fade" id="odemeBelgeModal" tabindex="-1" aria-labelledby="odemeBelgeModalLabel" aria-hidden="true"
    data-modal-icon="bx bx-receipt"
    data-modal-subtitle="<?= htmlspecialchars((string) $selectedDonem->donem_adi, ENT_QUOTES, 'UTF-8') ?> dönemine ait banka dekontu ve ödeme listeleri">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="odemeBelgeModalLabel">Ödeme Belgeleri</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning py-2 px-3 d-none" id="odemeBelgeAcikUyari">
                    <i class="bx bx-lock-open-alt me-1"></i> Belge yüklemek için önce dönemi kapatın.
                </div>
                <form id="odemeBelgeForm" class="d-none" enctype="multipart/form-data" novalidate>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <?= Form::FormSelect2(
                                name: 'belge_turu',
                                options: BordroOdemeBelgeModel::TURLER,
                                selectedValue: 'dekont',
                                label: 'Belge Türü',
                                icon: 'file-text',
                                class: 'form-control select2',
                                id: 'odemeBelgeTuru'
                            ) ?>
                        </div>
                        <div class="col-md-6">
                            <?= Form::FormDate('odeme_tarihi', date('d.m.Y'), 'Ödeme Tarihi') ?>
                        </div>
                        <div class="col-12">
                            <?= Form::FormFileInput(
                                name: 'dosyalar[]',
                                label: 'Dosya Seç (birden fazla seçilebilir)',
                                icon: 'paperclip',
                                required: true,
                                attributes: 'multiple accept="' . htmlspecialchars($odemeBelgeUzantilar, ENT_QUOTES, 'UTF-8') . '"',
                                id: 'odemeBelgeDosyalar'
                            ) ?>
                            <div class="font-size-12 text-muted mt-1">PDF, JPG, PNG, Excel, CSV veya TXT. Dosya başına en fazla 15 MB.</div>
                        </div>
                        <div class="col-12">
                            <?= Form::FormFloatInput('text', 'aciklama', '', 'Açıklama', 'Açıklama (isteğe bağlı)', 'edit-3', 'form-control', false, 255, 'off') ?>
                        </div>
                        <div class="col-12 text-end">
                            <button type="submit" class="btn btn-primary" id="odemeBelgeYukleBtn">
                                <i class="bx bx-upload me-1"></i> Belgeyi Yükle
                            </button>
                        </div>
                    </div>
                    <hr>
                </form>
                <div id="odemeBelgeListe" aria-live="polite"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Kapat</button>
            </div>
        </div>
    </div>
</div>
<script>
window.bordroOdemeBelgeConfig = <?= json_encode([
    'donem_token' => Security::encrypt((int) $selectedDonem->id),
    'csrf_token' => Security::csrf(),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<script src="views/bordro/js/bordro-odeme-belgeleri.js?v=<?= filemtime(dirname(__DIR__) . '/js/bordro-odeme-belgeleri.js') ?>"></script>
