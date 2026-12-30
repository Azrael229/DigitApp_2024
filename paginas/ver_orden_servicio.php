<?php
require __DIR__ . '/../backend/ordenes_servicio/common.php';
$usuarioOrdenServicio = auth_require_permission('operacion');
$prefijoRuta = '../';
require __DIR__ . '/../construct/header.php';
?>
<header class="app-page-header">
    <?= app_page_navigation_toggle() ?><div class="app-page-header-copy"><h1 class="app-page-header-title"><?= htmlspecialchars($currentSectionTitle, ENT_QUOTES, 'UTF-8') ?> <span id="os-number" class="ov-title-number"></span> <span id="os-status" class="badge os-status ov-title-status d-none"></span></h1></div>
    <button class="btn btn-secondary app-page-header-more-toggle" type="button" aria-expanded="false" aria-label="Mostrar acciones">Acciones</button>
    <div class="app-page-header-tools"><div class="app-page-header-actions"><button type="button" id="os-ver-pdf" class="btn btn-secondary d-none">Ver PDF</button><button type="button" id="os-enviar-documento" class="btn btn-primary d-none" disabled>Enviar</button><a id="os-edit" class="btn btn-secondary d-none"><i class="bi bi-pencil" aria-hidden="true"></i> Editar orden</a><a href="ordenes_servicio.php" class="btn btn-secondary"><i class="bi bi-arrow-left" aria-hidden="true"></i> Volver</a></div>
    </div>
</header>

<div class="container mt-5 mb-5 contain shadow-lg empresa-detalle detail-page" data-ov-csrf="<?= ov_escape($_SESSION['ordenes_venta_csrf']) ?>" data-informe-csrf="<?= ov_escape(auth_csrf()) ?>" data-auth-csrf="<?= ov_escape(auth_csrf()) ?>" data-es-administrador="<?= $usuarioOrdenServicio['rol'] === 'administrador' ? '1' : '0' ?>">

    <div id="mensaje_servicio" class="alert d-none mt-4" role="status" aria-live="polite"></div>
    <div id="os-detail" class="d-none">
        <section class="card mb-4 empresa-form-card empresa-detail-section"><div class="card-body empresa-card-body"><div class="empresa-section-heading mb-3"><p class="empresa-section-kicker mb-1">Control</p><h2 class="h5 mb-0">Datos de la orden</h2></div><div class="row g-3"><div class="col-md-3 empresa-data-field"><div class="empresa-data-label">Fecha de generación</div><div id="os-date" class="empresa-data-value"></div></div><div class="col-md-3 empresa-data-field"><div class="empresa-data-label">Tipo de servicio</div><div id="os-type" class="empresa-data-value"></div></div><div class="col-md-3 empresa-data-field"><div class="empresa-data-label">Orden de venta</div><a id="os-sale" class="empresa-data-value entity-link"></a></div><div class="col-md-3 empresa-data-field"><div class="empresa-data-label">Empresa</div><a id="os-company" class="empresa-data-value entity-link"></a></div></div></div></section>
        <section class="card mb-4 empresa-form-card empresa-detail-section"><div class="card-body empresa-card-body"><div class="empresa-section-heading mb-3"><p class="empresa-section-kicker mb-1">Cliente</p><h2 class="h5 mb-0">Datos fiscales y de entrega</h2></div><div class="row g-4"><div class="col-lg-6 os-client-column"><h3 class="h6">Datos fiscales</h3><div id="os-fiscal" class="ov-multiline empresa-data-value"></div></div><div class="col-lg-6 os-client-column"><h3 class="h6">Entrega y contacto</h3><div id="os-delivery" class="ov-multiline empresa-data-value"></div></div></div></div></section>
        <section class="card mb-4 empresa-form-card empresa-detail-section"><div class="card-body empresa-card-body"><div class="empresa-section-heading mb-3"><p class="empresa-section-kicker mb-1">Equipos</p><h2 class="h5 mb-0">Equipos incluidos en el servicio</h2><p class="empresa-notes-help mb-0">Selecciona un equipo activo de la dirección de entrega. En instalaciones de SERVICOM puedes añadir equipos de cualquier dirección de la empresa.</p></div><div class="row g-2 align-items-end mb-4"><div class="col-md-9"><label class="form-label" for="os-detail-equipment-select">Equipo de la empresa</label><select class="form-select" id="os-detail-equipment-select"><option value="">Selecciona un equipo</option></select></div><div class="col-md-3"><button class="btn btn-secondary w-100" id="os-detail-add-equipment" type="button"><i class="bi bi-plus-lg" aria-hidden="true"></i> Añadir equipo</button></div></div><div class="table-responsive data-table-shell table-wide"><table id="os-detail-equipment" class="table table-striped align-middle mb-0"><thead><tr><th>Descripción de equipo</th><th>Ubicación</th><th>Marca</th><th>Modelo</th><th>ID</th><th>Serie</th><th>Max</th><th>(d)</th><th>(e)</th><th>Clase</th><th>PDF informe</th></tr></thead><tbody id="os-detail-equipment-body"></tbody></table></div><div id="os-detail-equipment-empty" class="alert alert-info mt-3 mb-0 d-none">Esta orden no tiene equipos registrados.</div></div></section>
        <section class="card mb-4 empresa-form-card empresa-detail-section">
            <div class="card-body empresa-card-body">
                <div class="empresa-section-heading mb-3"><p class="empresa-section-kicker mb-1">Ejecución</p><h2 class="h5 mb-0">Trabajos realizados</h2></div>
                <div id="os-instructions" class="empresa-data-value ov-multiline d-none"></div>
                <div id="os-work-editor" class="d-none">
                    <label class="form-label" for="os-work-input">Descripción de los trabajos realizados</label>
                    <textarea id="os-work-input" class="form-control" rows="4" maxlength="60000"></textarea>
                    <div class="d-flex flex-wrap align-items-center gap-3 mt-3">
                        <button type="button" id="os-work-save" class="btn btn-success">Guardar trabajos</button>
                        <span id="os-work-state" class="badge text-bg-secondary" role="status" aria-live="polite">Sin trabajos guardados</span>
                    </div>
                </div>
            </div>
        </section>
        <section class="card mb-4 empresa-form-card empresa-detail-section" id="os-signature-section">
            <div class="card-body empresa-card-body">
                <h2 class="h5">Aceptación del servicio</h2>
                <div id="os-signature-capture">
                    <p>El cliente y el técnico pueden firmar en pantalla. Al sellar se guardarán las firmas y el PDF.</p>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="os-tech-name">Nombre del técnico</label>
                            <input class="form-control mb-2" id="os-tech-name" maxlength="200">
                            <button type="button" class="btn btn-secondary os-signature-trigger" data-signature-open="tecnico">
                                <img class="os-signature-preview d-none" alt="Firma aceptada del técnico">
                                <span class="os-signature-label">Firmar como técnico</span>
                            </button>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="os-client-name">Nombre del cliente</label>
                            <input class="form-control mb-2" id="os-client-name" maxlength="200" autocomplete="name">
                            <button type="button" class="btn btn-secondary os-signature-trigger" data-signature-open="cliente">
                                <img class="os-signature-preview d-none" alt="Firma aceptada del cliente">
                                <span class="os-signature-label">Firmar como cliente</span>
                            </button>
                        </div>
                    </div>
                    <p class="empresa-notes-help mt-3 mb-0" id="os-signature-status" role="status" aria-live="polite">Se requieren ambas firmas para sellar la orden.</p>
                </div>
                <p id="os-admin-edit-note" class="text-warning d-none mt-2">Esta orden fue modificada por administración después de la firma.</p>
            </div>
        </section>
        <?php $documentPhysical = true; $documentTitle = 'Gestión documental'; $documentEndpoint = '../backend/documentos/ordenes_servicio.php'; $documentParams = ['orden_id' => (int)($_GET['id'] ?? 0)]; require __DIR__ . '/../construct/gestion_documental.php'; ?>
    </div>
</div>
<dialog id="os-signature-dialog" class="os-signature-dialog" aria-labelledby="os-signature-title">
    <div class="d-flex justify-content-between align-items-start gap-3">
        <h2 id="os-signature-title" class="h5 mb-2">Firma</h2>
        <button type="button" class="btn btn-secondary btn-sm" id="os-signature-cancel" aria-label="Cerrar sin aceptar">Cerrar</button>
    </div>
    <p id="os-signature-declaration"></p>
    <canvas id="os-signature-canvas" class="os-signature-pad" aria-label="Área para dibujar la firma"></canvas>
    <p id="os-signature-error" class="text-danger d-none mt-2" role="alert"></p>
    <div class="d-flex justify-content-end gap-2 mt-3">
        <button type="button" class="btn btn-secondary" id="os-signature-clear">Borrar firma</button>
        <button type="button" class="btn btn-success" id="os-signature-accept">Aceptar</button>
    </div>
</dialog>
<dialog id="os-admin-dialog" class="os-admin-dialog">
    <form id="os-admin-form">
        <h2 class="h5">Autorizar edición</h2>
        <label for="os-admin-password" class="form-label">Contraseña del administrador</label>
        <input type="password" id="os-admin-password" class="form-control" autocomplete="current-password" required>
        <p id="os-admin-error" class="text-danger d-none mt-2" role="alert"></p>
        <div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit">Autorizar</button><button class="btn btn-secondary" type="button" id="os-admin-cancel">Cancelar</button></div>
    </form>
</dialog>
<script src="../js/enviar-paquete-orden.js?v=<?= filemtime(__DIR__ . '/../js/enviar-paquete-orden.js') ?>"></script>
<script src="../js/gestion-documental.js?v=<?= filemtime(__DIR__ . '/../js/gestion-documental.js') ?>"></script>
<script src="../js/signature_pad.min.js?v=5.1.9"></script>
<script src="../js/ordenes-servicio-common.js?v=20261224-5"></script><script src="../js/orden-servicio-firmas.js?v=<?= filemtime(__DIR__ . '/../js/orden-servicio-firmas.js') ?>"></script><script src="../js/verOrdenServicio.js?v=<?= filemtime(__DIR__ . '/../js/verOrdenServicio.js') ?>"></script>
<?php require __DIR__ . '/../construct/footer.html'; ?>
