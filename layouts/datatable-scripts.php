<!-- Required datatable js -->
<?php require_once __DIR__ . '/datatable-core.php'; ?>
<?php $isBordroListTable = ($_GET['p'] ?? '') === 'bordro/list'; ?>
<?php $isGelirGiderListTable = ($_GET['p'] ?? '') === 'gelir-gider/list'; ?>
<?php $isHomeTable = ($_GET['p'] ?? 'home') === 'home'; ?>
<?php if (!$isBordroListTable && !$isGelirGiderListTable && !$isHomeTable): ?>
<link rel="stylesheet" href="assets/libs/datatables.net-responsive-bs4/css/responsive.bootstrap4.min.css">

<!-- Responsive examples -->
<script src="assets/libs/datatables.net-responsive/js/dataTables.responsive.min.js"></script>
<script src="assets/libs/datatables.net-responsive-bs4/js/responsive.bootstrap4.min.js"></script>

<!-- DataTables Buttons JS ve CSS -->
<link rel="stylesheet" href="assets/libs/datatables.net-buttons-bs4/css/buttons.bootstrap4.min.css">
<script src="assets/libs/datatables.net-buttons/js/dataTables.buttons.min.js"></script>
<script src="assets/libs/datatables.net-buttons-bs4/js/buttons.bootstrap4.min.js"></script>
<script src="assets/libs/jszip/jszip.min.js"></script>
<script src="assets/libs/datatables.net-buttons/js/buttons.html5.min.js"></script>
<script src="assets/libs/datatables.net-buttons/js/buttons.print.min.js"></script>


<!-- DataTables Column Reorder & SortableJS -->
<link rel="stylesheet" href="https://cdn.datatables.net/colreorder/1.7.0/css/colReorder.bootstrap4.min.css">
<script src="https://cdn.datatables.net/colreorder/1.7.0/js/dataTables.colReorder.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>

<!-- DataTables FixedHeader -->
<link rel="stylesheet" href="https://cdn.datatables.net/fixedheader/3.4.0/css/fixedHeader.bootstrap4.min.css">
<script src="https://cdn.datatables.net/fixedheader/3.4.0/js/dataTables.fixedHeader.min.js"></script>
<?php endif; ?>

<?php if ($isGelirGiderListTable): ?>
<!-- Gelir-gider sunucu taraflı çalışır; kullanılmayan Responsive, Buttons,
     JSZip, Print ve FixedHeader paketleri ilk çizime dahil edilmez. -->
<link rel="stylesheet" href="https://cdn.datatables.net/colreorder/1.7.0/css/colReorder.bootstrap4.min.css">
<script src="https://cdn.datatables.net/colreorder/1.7.0/js/dataTables.colReorder.min.js"></script>
<script src="assets/libs/sortablejs/sortable.min.js"></script>
<?php endif; ?>
