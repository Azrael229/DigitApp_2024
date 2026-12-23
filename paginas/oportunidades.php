<?php
require __DIR__ . '/../backend/oportunidades/common.php';
$prefijoRuta = '../';
require __DIR__ . '/../construct/header.php';
?>
<header class="app-page-header">
    <?= app_page_navigation_toggle() ?>
        <div class="app-page-header-copy"><h1 class="app-page-header-title"><?= htmlspecialchars($currentSectionTitle, ENT_QUOTES, 'UTF-8') ?></h1></div>
    <button class="btn btn-secondary app-page-header-more-toggle" type="button" aria-expanded="false" aria-label="Mostrar acciones">Acciones</button>
    <div class="app-page-header-tools">
        <div class="app-page-header-actions">
            <a href="form_oportunidad.php" class="btn btn-success"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nueva oportunidad</a>
            <a href="tablaCotizaciones.php" class="btn btn-secondary"><i class="bi bi-file-earmark-text" aria-hidden="true"></i> Cotizaciones</a>
        </div>
    </div>
</header>

<div class="container mt-5 mb-5 contain shadow-lg oportunidades-page table-list-page" data-csrf="<?= op_escape($_SESSION['oportunidades_csrf']) ?>">

    <div id="mensaje_oportunidades" class="alert d-none mt-4" role="status" aria-live="polite"></div>
    <div class="data-table-shell data-table-managed table-wide mt-4 oportunidades-table-shell">
        <table id="tabla-oportunidades" class="table table-secondary table-striped align-middle mb-0 w-100">
            <thead><tr><th>Fecha</th><th>Número</th><th class="table-razon-social-column">Razón social</th><th class="table-contacto-column">Contacto</th><th class="table-proyecto-column">Proyecto</th><th>Importe sin IVA</th><th class="table-colaborador-column">Colaborador</th><th>Estatus</th><th>Registro</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
</div>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script src="../js/datatable-filters.js?v=20261219-3"></script>
<script src="../js/datatable-config.js?v=20261208-2"></script>
<script src="../js/oportunidades-common.js?v=20261224-5"></script>
<script src="../js/tablaOportunidades.js?v=20261219-2"></script>
<?php require __DIR__ . '/../construct/footer.html'; ?>
