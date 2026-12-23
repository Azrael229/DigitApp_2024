<?php
require_once __DIR__ . '/../backend/auth/bootstrap.php';
auth_require_permission('informes');
$prefijoRuta = '../';
require __DIR__ . '/../construct/header.php';
?>
<header class="app-page-header">
    <?= app_page_navigation_toggle() ?>
        <h1 class="app-page-header-title"><?= htmlspecialchars($currentSectionTitle, ENT_QUOTES, 'UTF-8') ?></h1>
    <button class="btn btn-secondary app-page-header-more-toggle" type="button" aria-expanded="false" aria-label="Mostrar acciones">Acciones</button>
    <div class="app-page-header-tools">
        <div class="app-page-header-actions"><a class="btn btn-success" href="informe.php">Nuevo informe</a></div>
    </div>
</header>

<div class="container mt-5 mb-5 contain shadow-lg table-list-page">

    <p id="informes-mensaje" role="status">Cargando informes…</p>
    <div class="table-responsive data-table-shell data-table-managed table-wide">
        <table class="table table-striped align-middle mb-0 w-100" id="informes-tabla">
            <thead><tr><th class="table-nowrap informe-fecha-column">Fecha de creación</th><th class="table-nowrap">Folio</th><th class="table-razon-social-column">Razón social</th><th class="table-contacto-column">Contacto</th><th>Descripción del equipo</th><th class="table-nowrap informe-max-column">Máx</th><th class="table-nowrap">Estatus</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
</div>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script src="../js/datatable-filters.js?v=20261219-3"></script>
<script src="../js/datatable-config.js?v=20261208-2"></script>
<script src="../js/informes-metrologicos-lista.js?v=<?= filemtime(__DIR__ . '/../js/informes-metrologicos-lista.js') ?>"></script>
<?php require __DIR__ . '/../construct/footer.html'; ?>
