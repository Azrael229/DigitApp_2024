<?php
require_once __DIR__ . '/../backend/auth/bootstrap.php';
$user = auth_require_login();
if (($user['rol'] ?? '') !== 'administrador') auth_deny(403, 'Se requiere el rol administrador.');
$prefijoRuta = '../';
require __DIR__ . '/../construct/header.php';
?>
<header class="app-page-header">
    <?= app_page_navigation_toggle() ?>
    <div class="app-page-header-copy"><h1 class="app-page-header-title">Administración de catálogos</h1></div>
</header>
<main class="container contain table-list-page catalog-admin-page" id="catalog-admin" data-csrf="<?= htmlspecialchars(auth_csrf(), ENT_QUOTES, 'UTF-8') ?>">
        <div class="row g-3 align-items-end catalog-admin-toolbar">
            <div class="col-12 col-md-6"><label class="form-label" for="admin-catalog-select">Catálogo</label>
                <select class="form-select" id="admin-catalog-select">
                    <option value="marcas">Marcas</option><option value="categorias">Categorías comerciales</option>
                    <option value="equipos">Descripciones de equipo</option><option value="departamentos">Departamentos</option>
                    <option value="solicitudes">Solicitudes de oportunidad</option>
                    <optgroup label="Condiciones comerciales de cotización">
                        <option value="cond_tiempo">Tiempo de entrega</option>
                        <option value="cond_entrega">Condiciones de entrega</option>
                        <option value="cond_pago">Condiciones de pago</option>
                        <option value="cond_garantia">Garantías</option>
                        <option value="cond_envio">Costos de envío</option>
                    </optgroup>
                </select>
            </div>
            <div class="col-12 col-md-auto"><button class="btn btn-success" id="admin-catalog-add" type="button"><i class="bi bi-plus-lg" aria-hidden="true"></i> Añadir opción</button></div>
            <div class="col-12 col-md-auto ms-md-auto"><a class="btn btn-secondary" href="firmas_correo.php"><i class="bi bi-envelope" aria-hidden="true"></i> Firmas de correo</a></div>
        </div>
        <section class="data-table-shell data-table-managed catalog-admin-table">
        <table id="admin-catalog-table" class="table table-striped align-middle mb-0">
            <thead><tr><th>Nombre</th><th>Grupo</th><th class="catalog-admin-count">Registros asociados</th><th>Estado</th><th class="catalog-admin-action-column">Acciones</th></tr></thead>
            <tbody id="admin-catalog-body"></tbody>
        </table>
        </section>
</main>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script src="../js/datatable-filters.js?v=20261219-3"></script>
<script src="../js/datatable-config.js?v=20261208-2"></script>
<script src="../js/administracion-catalogos.js?v=20270101-1"></script>
<?php require __DIR__ . '/../construct/footer.html'; ?>
