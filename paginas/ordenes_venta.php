<?php
require __DIR__ . '/../backend/ordenes_venta/common.php';
$prefijoRuta = '../';
require __DIR__ . '/../construct/header.php';
?>
<header class="app-page-header">
    <?= app_page_navigation_toggle() ?>
        <div class="app-page-header-copy"><h1 class="app-page-header-title"><?= htmlspecialchars($currentSectionTitle, ENT_QUOTES, 'UTF-8') ?></h1></div>
    <button class="btn btn-secondary app-page-header-more-toggle" type="button" aria-expanded="false" aria-label="Mostrar acciones">Acciones</button>
    <div class="app-page-header-tools">
        <div class="app-page-header-actions"><a href="form_orden_venta.php" class="btn btn-success"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nueva orden de venta</a></div>
    </div>
</header>

<div class="container mt-5 mb-5 contain shadow-lg oportunidades-page table-list-page" data-ov-csrf="<?= ov_escape($_SESSION['ordenes_venta_csrf']) ?>">

    <div id="mensaje_ordenes" class="alert d-none mt-4" role="status" aria-live="polite"></div>
    <div class="table-responsive data-table-shell data-table-managed table-wide mt-4">
        <table id="tabla-ordenes-venta" class="table table-striped align-middle mb-0 w-100">
            <thead><tr><th>Fecha</th><th>Orden</th><th>Descripci&#243;n corta</th><th class="table-razon-social-column">Razón social</th><th class="table-contacto-column">Contacto</th><th>Correo</th><th>Teléfono</th><th>Importe sin IVA</th><th>Estatus</th><th>Registro</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
</div>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script src="../js/datatable-filters.js?v=20261219-3"></script>
<script src="../js/datatable-config.js?v=20261208-2"></script>
<script src="../js/ordenes-venta-common.js?v=20261224-5"></script>
<script src="../js/tablaOrdenesVenta.js?v=20261226-1"></script>
<?php require __DIR__ . '/../construct/footer.html'; ?>
