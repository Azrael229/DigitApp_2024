<?php
require_once __DIR__ . '/../backend/auth/bootstrap.php';
auth_require_permission('informes');
$prefijoRuta = '../';
require __DIR__ . '/../construct/header.php';
?>
<div class="container mt-5 mb-5 contain shadow-lg table-list-page">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h1 class="h2 mb-0">Informes metrológicos</h1>
        <a class="btn btn-success" href="informe.php">Nuevo informe</a>
    </div>
    <p id="informes-mensaje" role="status">Cargando informes…</p>
    <div class="table-responsive data-table-shell data-table-managed table-wide">
        <table class="table table-striped align-middle mb-0 w-100" id="informes-tabla">
            <thead><tr><th>Folio</th><th>Fecha</th><th>Orden de servicio</th><th class="table-razon-social-column">Razón social</th><th>Equipo</th><th>Estado</th><th>Acción</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
</div>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script src="../js/datatable-filters.js?v=20261008-2"></script>
<script src="../js/datatable-config.js?v=20261208-2"></script>
<script src="../js/informes-metrologicos-lista.js?v=<?= filemtime(__DIR__ . '/../js/informes-metrologicos-lista.js') ?>"></script>
<?php require __DIR__ . '/../construct/footer.html'; ?>
