<!-- Required Vendor Scripts -->

<?php

use App\Helper\Helper;

$page = $_GET['p'] ?? 'home';

?>
<script src="<?= in_array($page, ['bordro/list', 'gelir-gider/list'], true) ? 'assets/libs/jquery-validation/jquery.validate.min.js' : 'https://cdn.jsdelivr.net/npm/jquery-validation@1.19.5/dist/jquery.validate.js' ?>"></script>
<script src="assets/libs/imask/imask.min.js"></script>
<script src="<?php echo Helper::assetVersion('assets/js/session-guard.js'); ?>"></script>

<!-- Sayfalara Özel Scriptler -->
<!--***************************************-->

<?php if ($page == 'home' || $page == 'cari/dashboard' || $page == 'demirbas/list' || $page == 'demirbas/sayac-deposu' || $page == 'demirbas/aparat-deposu' || $page == 'demirbas/servis' || $page == 'demirbas/zimmet' || $page == 'personel/performans-raporu' || $page == 'arac-takip/arac-performans' || $page == 'puantaj/defter-bazli-rapor' || $page == 'puantaj/veri-yukleme') { ?>
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
    <?php if ($page == 'home') { ?>
        <script src="assets/js/pages/allchart.js"></script>
    <?php } ?>
<?php } ?>

<?php if ($page == 'ihbar/list' || $page == 'kacak/list' || $page == 'puantaj/personel-is-raporu' || $page == 'cari/dashboard' || $page == 'ik-ise-alim/dashboard' || $page == 'aparat-takip/dashboard' || $page == 'maliyet-raporu/list' || $page == 'talepler/list') { ?>
    <script src="assets/libs/apexcharts/apexcharts.min.js"></script>
<?php } ?>

<?php if ($page == 'ihbar/list' || $page == 'kacak/list') { ?>
    <script src="<?php echo Helper::assetVersion('assets/js/image-compress.js'); ?>"></script>
    <script src="<?php echo Helper::assetVersion('assets/js/exif-cekim.js'); ?>"></script>
<?php } ?>

<?php if ($page == 'personel/list') { ?>
    <script src="<?php echo Helper::assetVersion('assets/js/sozlesme-belge.js'); ?>"></script>
    <script src="<?php echo Helper::assetVersion('views/personel/js/list.js'); ?>"></script>
<?php } ?>

<?php if ($page == 'personel/manage') { ?>
    <script src="<?php echo Helper::assetVersion('views/personel/js/manage.js'); ?>"></script>
    <script src="<?php echo Helper::assetVersion('views/personel/js/izin.js'); ?>"></script>
<?php } ?>

<?php if ($page == 'demirbas/list' || $page == 'demirbas/sayac-deposu' || $page == 'demirbas/aparat-deposu' || $page == 'demirbas/servis' || $page == 'demirbas/zimmet') { ?>
    <script src="<?php echo Helper::assetVersion('views/demirbas/js/demirbas.js'); ?>"></script>
<?php } ?>

<?php if ($page == 'demirbas/list') { ?>
    <script src="<?php echo Helper::assetVersion('views/demirbas/js/list.js'); ?>"></script>
<?php } ?>

<?php if ($page == 'demirbas/sayac-deposu') { ?>
    <script src="<?php echo Helper::assetVersion('views/demirbas/js/sayac-deposu.js'); ?>"></script>
<?php } ?>

<?php if ($page == 'demirbas/aparat-deposu') { ?>
    <script src="<?php echo Helper::assetVersion('views/demirbas/js/aparat-deposu.js'); ?>"></script>
<?php } ?>

<?php if ($page == 'demirbas/servis') { ?>
    <script src="<?php echo Helper::assetVersion('views/demirbas/js/servis.js'); ?>"></script>
<?php } ?>

<?php if ($page == 'demirbas/zimmet') { ?>
    <script src="<?php echo Helper::assetVersion('views/demirbas/js/zimmet.js'); ?>"></script>
<?php } ?>

<!-- Gelir gider türü tanımlama -->
<?php if ($page == 'tanimlamalar/gelir-gider-turu') { ?>
    <script src="views/tanimlamalar/js/gelir-gider-turu.js"></script>
<?php } ?>

<!-- Rehber Listesi -->
<?php if ($page == 'rehber/list') { ?>
    <script src="<?php echo Helper::assetVersion('views/rehber/js/rehber.js'); ?>"></script>
<?php } ?>

<!-- Kullanıcı Sayfası -->
<?php if ($page == 'kullanici/list') { ?>
    <script src="<?php echo Helper::assetVersion('views/kullanici/js/user.js'); ?>"></script>
<?php } ?>

<!-- Kullanıcı Grupları Sayfası -->
<?php if ($page == 'kullanici-gruplari/list') { ?>
    <script src="views/kullanici-gruplari/js/list.js?v=<?php echo time(); ?>"></script>
<?php } ?>

<?php if ($page == 'kullanici-gruplari/yetki-matrisi') { ?>
    <script src="views/kullanici-gruplari/js/yetki-matrisi.js?v=<?php echo filemtime(dirname(__DIR__) . '/views/kullanici-gruplari/js/yetki-matrisi.js'); ?>"></script>
<?php } ?>

<?php if ($page == 'kullanici-gruplari/yetki-denetimi') { ?>
    <script src="views/kullanici-gruplari/js/yetki-denetimi.js?v=<?php echo filemtime(dirname(__DIR__) . '/views/kullanici-gruplari/js/yetki-denetimi.js'); ?>"></script>
<?php } ?>

<?php if ($page == 'kullanici-gruplari/yetki-katalogu') { ?>
    <script src="views/kullanici-gruplari/js/yetki-katalogu.js?v=<?php echo filemtime(dirname(__DIR__) . '/views/kullanici-gruplari/js/yetki-katalogu.js'); ?>"></script>
<?php } ?>

<!-- Menü Yönetimi Sayfası -->
<?php if ($page == 'menu-yonetimi/list') { ?>
    <script src="views/menu-yonetimi/js/list.js?v=<?php echo filemtime(dirname(__DIR__) . '/views/menu-yonetimi/js/list.js'); ?>"></script>
<?php } ?>

<?php if ($page == 'kullanici-gruplari/duzenle') { ?>
    <script src="views/kullanici-gruplari/js/duzenle.js?v=<?php echo filemtime(dirname(__DIR__) . '/views/kullanici-gruplari/js/duzenle.js'); ?>"></script>
<?php } ?>

<!-- Sms Gönder -->
<?php if ($page == 'mail-sms/sms-gonder') { ?>
    <script src="views/mail-sms/js/sms.js"></script>
<?php } ?>

<?php
if ($page == "slider/duzenle" || $page == "evrak-takip/giden-evrak" || $page == "evrak-takip/list" || $page == "mail-sms/mail-gonder" || $page == "duyuru/list" || $page == "efatura/olustur" || $page == "personel/sozlesme-sablonlari") {
    $summernoteVersion = filemtime(dirname(__DIR__) . '/assets/libs/summernote/summernote-lite.min.js');
    echo '<script src="assets/libs/summernote/summernote-lite.min.js?v=' . $summernoteVersion . '"></script>';
    echo '<script src="assets/libs/summernote/lang/summernote-tr-TR.min.js?v=' . $summernoteVersion . '"></script>';
    echo '<script src="./assets/js/summernote-init.js?v=' . $summernoteVersion . '"></script>';
    echo '<script src="assets/libs/summernote/summernote-table-styles.js?v=' . $summernoteVersion . '"></script>';
}

if ($page == "slider/list" || $page == "slider/duzenle") {
    echo '<script src="views/slider/js/slider.js"></script>';
}

if ($page == "mail-sms/mail-gonder") {
    echo '<script src="views/mail-sms/js/mail.js"></script>';
}

if ($page == "hakedisler/index") {
    echo '<script src="views/hakedisler/js/sozlesmeler.js?v=' . time() . '"></script>';
}
if ($page == "hakedisler/sozlesme-detay") {
    echo '<script src="views/hakedisler/js/sozlesme-detay.js?v=' . time() . '"></script>';
}
if ($page == "hakedisler/hakedis-detay") {
    echo '<script src="views/hakedisler/js/hakedis-detay.js?v=' . time() . '"></script>';
}
?>

<!-- Datatable Scripts -->
<?php if (
    $page == "home" ||
    $page == "personel/manage" || $page == "personel/list" ||
    $page == "sube/duzenle" || $page == "sube/list" ||
    $page == "gelir-gider/list" ||
    $page == "temsilcilik/list" || $page == "temsilcilik/talep" || $page == "temsilcilik/duzenle" ||
    $page == "tanimlamalar/gelir-gider-turu" ||
    $page == "demirbas/list" || $page == "demirbas/sayac-deposu" || $page == "demirbas/aparat-deposu" || $page == "demirbas/servis" || $page == "demirbas/zimmet" || $page == "rehber/list" ||
    $page == "evrak-takip/list" || $page == "evrak-takip/giden-evrak" || $page == "evrak-takip/tutanaklar" ||
    $page == "slider/list" ||
    $page == "kullanici/list" || $page == "kullanici-gruplari/list" || $page == "kullanici-gruplari/yetki-denetimi" || $page == "kullanici-gruplari/yetki-katalogu" ||
    $page == "mail-sms/sms-gonder" ||
    $page == "kasa/list" || $page == "gelir-gider/online-hesap-hareketleri" || $page == "tanimlamalar/ekip-kodu" ||
    $page == "bordro/list" || $page == "bordro/ai-analiz" || strpos($page, "bordro/") === 0 || $page == "demirbas/list" || $page == "puantaj/veri-yukleme" ||
    $page == "tanimlamalar/is-turu" || $page == "mail-sms/list" || $page == "tanimlamalar/izin-turu" ||
    strpos($page, "tanimlamalar/") === 0 ||
    strpos($page, "puantaj/") === 0 ||
    strpos($page, "nobet/") === 0 ||
    strpos($page, "arac-takip/") === 0 ||
    ($page !== "aparat-takip/dashboard" && strpos($page, "aparat-takip/") === 0) ||
    $page == "mail-sms/mail-gonder" || $page == "arac-takip/list" || $page == "arac-takip/duzenle" ||
    $page == "personel-takip/list" || $page == "nobet/talepler" || $page == "talepler/list" ||
    $page == "tanimlamalar/unvan-ucret" ||
    $page == "gorev-bildirimler" ||
    $page == "hakedisler/index" ||
    $page == "hakedisler/sozlesme-detay" ||
    $page == "hakedisler/hakedis-detay" ||
    $page == "bordro/parametreler" ||
    $page == "duyuru/list" ||
    $page == "raporlar/list" || $page == "maliyet-raporu/list" || strpos($page, "bordro/raporlar/") === 0 ||
    $page == "personel/performans-raporu" || $page == "personel/yillik-izin-hakedisleri" || $page == "arac-takip/arac-performans" ||
    strpos($page, "cari/") === 0 ||
    ($page !== "ik-ise-alim/dashboard" && strpos($page, "ik-ise-alim/") === 0) ||
    strpos($page, "site-yonetimi/") === 0 ||
    $page == "formlar/list" || $page == "formlar/manage" ||
    $page == "yardim/list" || $page == "yardim/user-list" ||
    $page == "bildirim/list" || $page == "bildirim/gonder" ||
    $page == "raporlar/riskli-islemler" ||
    $page == "ihbar/list" ||
    $page == "kacak/list" ||
    $page == "kesme-acma/list" ||
    $page == "efatura/giden-list" ||
    $page == "efatura/gelen-list" ||
    strpos($page, "efatura/") === 0 ||
    $page == "menu-yonetimi/list" ||
    $page == "yedekleme/list" ||
    $page == "firma-yonetimi/list" ||
    $page == "dosya-yonetimi/list"
) { ?>

    <!-- Datatable init js -->
    <?php require_once "datatable-scripts.php"; ?>
<?php } ?>

<?php if ($page === 'gelir-gider/list'): ?>
<!-- Tablo isteğini genel arayüz eklentilerinden önce başlat. -->
<script src="assets/libs/flatpickr/flatpickr.min.js"></script>
<script src="assets/libs/flatpickr/l10n/tr.js"></script>
<script src="<?= Helper::assetVersion('views/gelir-gider/js/gelir-gider.js'); ?>"></script>
<?php endif; ?>

<!-- Required Vendor Scripts -->
<script src="assets/libs/moment/min/moment-with-locales.min.js"></script>
<script src="<?= in_array($page, ['bordro/list', 'gelir-gider/list'], true) ? 'assets/libs/sweetalert2/sweetalert2.all.min.js' : 'https://cdn.jsdelivr.net/npm/sweetalert2@11' ?>"></script>

<!-- Bootstrap Bundle JS -->
<script src="assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>
<script type="text/javascript" src="assets/libs/toastify/toastify.min.js"></script>
<!-- Menu Scripts -->
<script src="assets/libs/metismenu/metisMenu.min.js"></script>

<!-- Simplebar -->
<script src="assets/libs/simplebar/simplebar.min.js"></script>

<!-- Waves Animation -->
<script src="assets/libs/node-waves/waves.min.js"></script>

<!-- Feather Icons: bordro sayfasında ilk çizim için head-style.php içinde zaten yüklenir. -->
<?php if ($page !== 'bordro/list'): ?>
<script src="assets/libs/feather-icons/feather.min.js"></script>
<?php endif; ?>
<!-- Bordroda Pace tablo hazırlanırken çalışması için head-style.php içinde yüklenir. -->
<?php if ($page !== 'bordro/list'): ?>
<script src="assets/libs/pace-js/pace.min.js"></script>
<?php endif; ?>

<!-- Flatpickr -->
<?php if ($page !== 'gelir-gider/list'): ?>
<script src="assets/libs/flatpickr/flatpickr.min.js"></script>
<script src="assets/libs/flatpickr/l10n/tr.js"></script>
<?php endif; ?>
<?php if ($page == 'personel/performans-raporu' || $page == 'arac-takip/list' || $page == 'personel/manage' || $page == 'arac-takip/arac-performans' || $page == 'puantaj/veri-yukleme' || $page == 'kacak/list') { ?>
<link rel="stylesheet" href="assets/libs/flatpickr/plugins/monthSelect/style.css">
<script src="assets/libs/flatpickr/plugins/monthSelect/index.js"></script>
<?php } ?>

<?php if ($page == 'personel/performans-raporu' || $page == 'arac-takip/arac-performans') { ?>
<script src="assets/libs/flatpickr/plugins/weekSelect/weekSelect.js"></script>
<?php } ?>

<script src="assets/js/jquery.inputmask.js"></script>

<!-- App -General js -->
<script src="assets/js/app_module.js?v=<?php echo filemtime('assets/js/app_module.js'); ?>"></script>

<script src="assets/js/page.init.js?v=<?= filemtime('assets/js/page.init.js') ?>"></script>
<!-- Functions and declarations-->
<script src="assets/js/app.js?v=<?php echo filemtime('assets/js/app.js'); ?>"></script>

<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('./sw.js?v=<?php echo file_exists("sw.js") ? filemtime("sw.js") : time(); ?>').then(function (registration) {
                registration.update();
                console.log('ServiceWorker registration successful with scope: ', registration.scope);
            }, function (err) {
                console.log('ServiceWorker registration failed: ', err);
            });
        });
    }
</script>

<!-- SortableJS (Global for sidebar and reorderable lists) -->
<?php if ($page !== 'gelir-gider/list'): ?>
<script src="assets/libs/sortablejs/sortable.min.js" onerror="this.onerror=null;this.src='https://cdn.jsdelivr.net/npm/sortablejs@1.15.6/Sortable.min.js';"></script>
<?php endif; ?>

<?php if ($page == 'gorevler/list') { ?>
    <script src="views/gorevler/js/gorevler.js?v=<?php echo time(); ?>"></script>
<?php } ?>

<!-- Sidebar Particles / Constellation Animation -->
<script src="assets/js/sidebar-particles.js?v=<?php echo file_exists(dirname(__DIR__) . '/assets/js/sidebar-particles.js') ? filemtime(dirname(__DIR__) . '/assets/js/sidebar-particles.js') : time(); ?>"></script>

<?php if (($_SESSION['portal_scope'] ?? '') !== 'kaski'): ?>
    <?php include_once __DIR__ . '/destek-chat.php'; ?>
<?php endif; ?>
