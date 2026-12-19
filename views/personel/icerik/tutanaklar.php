<?php

use App\Helper\Security;
use App\Model\EvrakTakipModel;
use App\Model\PersonelTutanakModel;
use App\Service\Gate;

if (!Gate::allows('evrak-takip/tutanaklar')) {
    echo '<div class="alert alert-warning m-3">Bu bölümü görüntüleme yetkiniz yok.</div>';
    return;
}

$h = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$tarihTr = static fn($v): string => $v ? date('d.m.Y', strtotime((string) $v)) : '';

$TutanakModel = new PersonelTutanakModel();
$tutanaklar = $TutanakModel->getByPersonel((int) $id);
$evrakNolar = $TutanakModel->evrakNoMap(array_map(static fn($t) => (int) $t->evrak_takip_id, $tutanaklar));
$evrakListeYetkisi = Gate::allows('evrak-takip/list');
$atananEvraklar = $evrakListeYetkisi ? (new EvrakTakipModel())->getByPersonelAtama((int) $id, (int) ($_SESSION['firma_id'] ?? 0)) : [];
$tutanakSabitPersonel = Security::encrypt((int) $id);
$tutanakPersonelOptions = [$tutanakSabitPersonel => (string) ($personel->adi_soyadi ?? '')];
?>
<div class="row" id="tutanaklarTab">
    <div class="col-12">
        <div class="card border">
            <div class="card-header bg-transparent border-bottom d-flex justify-content-between align-items-center py-3">
                <div class="d-flex align-items-center gap-2">
                    <div class="d-flex align-items-center justify-content-center bg-primary-subtle text-primary rounded-2" style="width:34px;height:34px;font-size:18px;flex-shrink:0;">
                        <i class="bx bx-file"></i>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <h5 class="card-title mb-0 text-dark fw-bold">Tutanaklar</h5>
                            <span class="badge bg-primary"><?= count($tutanaklar) ?> Tutanak</span>
                        </div>
                        <div class="small text-muted">Islak imzalı nüsha yüklenince evrak takipte gelen evrak olarak kaydedilir.</div>
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-primary" id="btnYeniTutanakTab"><i class="bx bx-plus"></i> Yeni Tutanak</button>
            </div>
            <div class="card-body p-0">
                <?php if (!$tutanaklar): ?>
                    <div class="text-center text-muted p-5">Bu personel için kayıtlı tutanak bulunmuyor.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:110px;">Tarih</th>
                                    <th style="width:170px;">Tür</th>
                                    <th>Konu</th>
                                    <th style="width:120px;">Savunma Son</th>
                                    <th style="width:100px;">Evrak No</th>
                                    <th style="width:90px;" class="text-center">İmzalı</th>
                                    <th style="width:170px;" class="text-center">İşlemler</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tutanaklar as $t):
                                    $tur = PersonelTutanakModel::TURLER[$t->tutanak_turu];
                                    $sifreliId = Security::encrypt((int) $t->id);
                                ?>
                                    <tr>
                                        <td><?= $h($tarihTr($t->duzenleme_tarihi)) ?></td>
                                        <td><span class="badge bg-<?= $h($tur['renk']) ?>-subtle text-<?= $h($tur['renk']) ?> border border-<?= $h($tur['renk']) ?>-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold"><?= $h($tur['kisa']) ?></span></td>
                                        <td class="text-secondary font-size-12"><?= $h($t->konu) ?></td>
                                        <td><?= $h($tarihTr($t->savunma_son_tarihi)) ?></td>
                                        <td><?= $evrakNolar[(int) $t->evrak_takip_id] ?? '<span class="text-muted font-size-11">Kayıt yok</span>' ?></td>
                                        <td class="text-center">
                                            <?php if (!empty($t->imzali_dosya_yolu)): ?>
                                                <a href="views/evrak-takip/tutanak-yazdir.php?dosya=1&id=<?= $h($sifreliId) ?>" target="_blank" rel="noopener" class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Yüklü</a>
                                            <?php else: ?>
                                                <span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">İmza bekliyor</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <div class="action-btn-group d-flex justify-content-center gap-1">
                                                <a href="views/evrak-takip/tutanak-yazdir.php?id=<?= $h($sifreliId) ?>" target="_blank" rel="noopener" class="btn btn-subtle-primary table-action-btn" title="Yazdır"><i class="bx bx-printer"></i></a>
                                                <button type="button" class="btn btn-subtle-info table-action-btn tutanak-dosya-btn" data-id="<?= $h($sifreliId) ?>" title="İmzalı Dosya Yükle"><i class="bx bx-upload"></i></button>
                                                <?php if (empty($t->imzali_dosya_yolu)): ?>
                                                    <button type="button" class="btn btn-subtle-warning table-action-btn tutanak-duzenle-btn" data-id="<?= $h($sifreliId) ?>" title="Düzenle"><i class="bx bx-edit"></i></button>
                                                <?php endif; ?>
                                                <button type="button" class="btn btn-subtle-danger table-action-btn tutanak-sil-btn" data-id="<?= $h($sifreliId) ?>" title="Sil"><i class="bx bx-trash"></i></button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php if ($evrakListeYetkisi): ?>
    <div class="col-12 mt-3">
        <div class="card border">
            <div class="card-header bg-transparent border-bottom d-flex align-items-center gap-2 py-3">
                <div class="d-flex align-items-center justify-content-center bg-info-subtle text-info rounded-2" style="width:34px;height:34px;font-size:18px;flex-shrink:0;">
                    <i class="bx bx-folder-open"></i>
                </div>
                <div>
                    <div class="d-flex align-items-center gap-2">
                        <h5 class="card-title mb-0 text-dark fw-bold">Personele Yazılan / Zimmetlenen Evraklar</h5>
                        <span class="badge bg-info"><?= count($atananEvraklar) ?> Evrak</span>
                    </div>
                    <div class="small text-muted">Evrak takipte bu personele zimmetli veya ilgili personel olarak atanmış kayıtlar.</div>
                </div>
            </div>
            <div class="card-body p-0">
                <?php if (!$atananEvraklar): ?>
                    <div class="text-center text-muted p-4">Bu personele zimmetlenmiş veya yazılmış evrak bulunmuyor.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:110px;">Tarih</th>
                                    <th style="width:90px;">Tip</th>
                                    <th style="width:110px;">Evrak No</th>
                                    <th>Konu</th>
                                    <th>Gelen/Giden Kurum</th>
                                    <th style="width:130px;">İlişki</th>
                                    <th style="width:80px;" class="text-center">Önizleme</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($atananEvraklar as $e):
                                    $gelen = $e->evrak_tipi === 'gelen';
                                    $zimmetli = (int) $e->personel_id === (int) $id;
                                    $ilgili = (int) $e->ilgili_personel_id === (int) $id;
                                    $evrakSifreliId = Security::encrypt((int) $e->id);
                                ?>
                                    <tr>
                                        <td><?= $h($tarihTr($e->tarih)) ?></td>
                                        <td><span class="badge bg-<?= $gelen ? 'success' : 'danger' ?>-subtle text-<?= $gelen ? 'success' : 'danger' ?> border border-<?= $gelen ? 'success' : 'danger' ?>-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold"><?= $gelen ? 'Gelen' : 'Giden' ?></span></td>
                                        <td class="text-nowrap"><a href="index?p=evrak-takip/list" target="_blank" rel="noopener"><?= $h($e->evrak_no) ?></a></td>
                                        <td class="text-secondary font-size-12"><?= $h($e->konu) ?></td>
                                        <td class="text-secondary font-size-12"><?= $h($e->kurum_adi) ?></td>
                                        <td>
                                            <?php if ($zimmetli): ?><span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Zimmetli</span><?php endif; ?>
                                            <?php if ($ilgili): ?><span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">İlgili Personel</span><?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <div class="action-btn-group d-flex justify-content-center">
                                                <button type="button" class="btn btn-subtle-info table-action-btn evrak-onizle-btn" data-id="<?= $h($evrakSifreliId) ?>" data-tip="<?= $gelen ? 'gelen' : 'giden' ?>" data-baslik="<?= $h($e->evrak_no) ?>" title="Önizleme"><i class="bx bx-show"></i></button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="modal fade" id="personelEvrakOnizleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title" id="personelEvrakOnizleBaslik">Evrak Önizleme</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
                </div>
                <div class="modal-body p-0" style="height:75vh;">
                    <div class="d-flex align-items-center justify-content-center h-100 text-muted" id="personelEvrakOnizleYukleniyor">Yükleniyor...</div>
                    <iframe id="personelEvrakOnizleFrame" class="w-100 h-100 border-0 d-none" title="Evrak önizleme"></iframe>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php include dirname(__DIR__, 2) . '/evrak-takip/modal/tutanak-modal.php'; ?>
<script>
    (function () {
        Tutanak.init(function () {
            if (typeof window.reloadTab === 'function') {
                window.reloadTab('tutanaklar');
                return;
            }
            $('#tutanaklar').attr('data-loaded', 'false');
            $('a[href="#tutanaklar"]').trigger('click');
        });
        Tutanak.satirOlaylari('#tutanaklarTab');
        $('#btnYeniTutanakTab').on('click', function () { Tutanak.yeni(); });

        var onizleUrl = null;
        function onizleTemizle() {
            if (onizleUrl) { URL.revokeObjectURL(onizleUrl); onizleUrl = null; }
            $('#personelEvrakOnizleFrame').addClass('d-none').attr('src', 'about:blank');
        }
        $('body > #personelEvrakOnizleModal').remove();
        $('#personelEvrakOnizleModal').appendTo('body').on('hidden.bs.modal', onizleTemizle);
        $('#tutanaklarTab').on('click', '.evrak-onizle-btn', function () {
            var $b = $(this);
            var veri = { id: $b.data('id') };
            if ($b.data('tip') === 'gelen') { veri.type = 'ekler_birlesik'; }
            onizleTemizle();
            $('#personelEvrakOnizleBaslik').text('Evrak Önizleme - ' + $b.data('baslik'));
            $('#personelEvrakOnizleYukleniyor').removeClass('d-none').text('Yükleniyor...');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('personelEvrakOnizleModal')).show();
            $.ajax({
                url: 'views/evrak-takip/pdf.php',
                type: 'GET',
                data: veri,
                xhrFields: { responseType: 'blob' },
                success: function (blob) {
                    if (blob.type !== 'application/pdf') {
                        $('#personelEvrakOnizleYukleniyor').text('Bu evrak için önizleme oluşturulamadı.');
                        return;
                    }
                    onizleUrl = URL.createObjectURL(blob);
                    $('#personelEvrakOnizleYukleniyor').addClass('d-none');
                    $('#personelEvrakOnizleFrame').attr('src', onizleUrl).removeClass('d-none');
                },
                error: function () {
                    $('#personelEvrakOnizleYukleniyor').text('Önizleme yüklenemedi.');
                }
            });
        });
    })();
</script>
