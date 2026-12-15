<?php
use App\Helper\Security;
use App\Model\PersonelModel;

$tutanakPersonelOptions = ['' => 'Personel Seçiniz...'];
foreach ((new PersonelModel())->optionList('all_with_external', null, true) as $pid => $pad) {
    $tutanakPersonelOptions[Security::encrypt($pid)] = $pad;
}
$tutanakSabitPersonel = '';
include __DIR__ . '/modal/tutanak-modal.php';
?>
<script src="views/evrak-takip/js/tutanaklar.js?v=<?= (int) filemtime(__DIR__ . '/js/tutanaklar.js') ?>"></script>
<script>
    jQuery(function () {
        Tutanak.init(function () {
            var tablo = window.jQuery.fn.dataTable.isDataTable('#evrakTable') ? window.jQuery('#evrakTable').DataTable() : null;
            if (tablo) { tablo.ajax.reload(null, false); } else { window.location.reload(); }
        });
        Tutanak.satirOlaylari('');
    });
</script>
