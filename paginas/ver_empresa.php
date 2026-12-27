<?php
require_once __DIR__ . '/../backend/auth/bootstrap.php';
$authUser = auth_require_permission('clientes');
$esAdministrador = ($authUser['rol'] ?? '') === 'administrador';
$prefijoRuta = '../';
$returnUrl = (string) ($_GET['return_url'] ?? '');
if ($returnUrl !== '' && !preg_match('/^informe\.php(?:\?.*)?$/', $returnUrl)) {
    $returnUrl = '';
}
if (empty($_SESSION['empresa_notas_csrf'])) {
    $_SESSION['empresa_notas_csrf'] = bin2hex(random_bytes(32));
}
?>
<?php require (__DIR__ . "/../construct/header.php"); ?>

<header class="app-page-header">
    <?= app_page_navigation_toggle() ?>
        <div class="app-page-header-copy">

            <h1 id="titulo_empresa" class="app-page-header-title"><?= htmlspecialchars($currentSectionTitle, ENT_QUOTES, 'UTF-8') ?></h1>

        </div>
    <button class="btn btn-secondary app-page-header-more-toggle" type="button" aria-expanded="false" aria-label="Mostrar acciones">Acciones</button>
    <div class="app-page-header-tools">
        <div class="app-page-header-actions">
            <a id="btn_editar_empresa" href="#" class="btn btn-secondary disabled text-nowrap" aria-disabled="true"><i class="bi bi-pencil"></i> Editar datos generales</a>
            <a href="<?= htmlspecialchars($returnUrl !== '' ? $returnUrl : 'empresas.php', ENT_QUOTES, 'UTF-8') ?>" class="btn btn-secondary text-nowrap"><i class="bi bi-arrow-left"></i> <?= $returnUrl !== '' ? 'Volver al informe' : 'Directorio' ?></a>
        </div>
    </div>
</header>

<div class="container mt-5 mb-5 contain shadow-lg empresa-detalle detail-page" data-notas-csrf="<?= htmlspecialchars($_SESSION['empresa_notas_csrf'], ENT_QUOTES, 'UTF-8') ?>" data-contactos-csrf="<?= htmlspecialchars(auth_csrf(), ENT_QUOTES, 'UTF-8') ?>" data-return-url="<?= htmlspecialchars($returnUrl, ENT_QUOTES, 'UTF-8') ?>" data-is-admin="<?= $esAdministrador ? '1' : '0' ?>"<?= $esAdministrador ? ' data-admin-delete-csrf="' . htmlspecialchars(auth_csrf(), ENT_QUOTES, 'UTF-8') . '"' : '' ?>>


    <?php if (isset($_GET['equipo_guardado'])): ?>
        <script>DigitAppFeedback.notify(<?= json_encode('Equipo registrado correctamente.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>, "success");</script>
    <?php elseif (isset($_GET['equipo_actualizado'])): ?>
        <script>DigitAppFeedback.notify(<?= json_encode('Equipo actualizado correctamente.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>, "success");</script>
    <?php elseif (!empty($_GET['error_equipo'])): ?>
        <script>DigitAppFeedback.notify(<?= json_encode((string) $_GET['error_equipo'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>, "error");</script>
    <?php endif; ?>

    <div id="mensaje_empresa" class="visually-hidden" role="status" aria-live="polite">Cargando información de la empresa...</div>

    <div id="contenido_empresa" class="d-none">
        <div class="card mb-4 empresa-form-card empresa-detail-section">
            <div class="card-body empresa-card-body">
                <div class="empresa-section-heading">
                    <div>
                        <p class="empresa-section-kicker mb-1">Identificación</p>
                        <h2 class="h5 card-title mb-0">Datos generales</h2>
                    </div>
                </div>
                <div class="row g-3 mt-1" id="datos_generales"></div>
            </div>
        </div>

        <div class="card mb-4 empresa-form-card empresa-detail-section">
            <div class="card-body empresa-card-body">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3 mb-3 empresa-section-heading">
                    <div>
                        <p class="empresa-section-kicker mb-1">Información operativa</p>
                        <h2 class="h5 card-title mb-1">Notas de la empresa</h2>
                        <p class="empresa-notes-help mb-0">Procedimientos, requisitos de acceso, facturación y otros datos importantes.</p>
                    </div>
                    <button id="btn_guardar_notas" type="button" class="btn btn-secondary btn-sm" disabled>
                        <i class="bi bi-floppy" aria-hidden="true"></i> Guardar notas
                    </button>
                </div>
                <label for="empresa_notas" class="visually-hidden">Notas de la empresa</label>
                <textarea id="empresa_notas" class="form-control empresa-notes-textarea" rows="8" maxlength="15000" placeholder="Escribe aquí procedimientos, requisitos o indicaciones de esta empresa..." disabled></textarea>
                <div id="estado_notas_empresa" class="empresa-notes-status mt-2" role="status" aria-live="polite">Cargando notas...</div>
            </div>
        </div>

        <div class="card mb-4 empresa-form-card empresa-detail-section">
            <div class="card-body empresa-card-body">
                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-3 empresa-section-heading">
                    <div>
                        <p class="empresa-section-kicker mb-1">Domicilios registrados</p>
                        <h2 class="h5 card-title mb-0">Direcciones</h2>
                    </div>
                    <a id="btn_agregar_direccion" href="#" class="btn btn-secondary btn-sm disabled" aria-disabled="true">
                        <i class="bi bi-plus-lg"></i> Añadir dirección
                    </a>
                </div>
                <div class="table-responsive empresa-table-wrap">
                    <table class="table table-secondary align-middle empresa-detail-table empresa-address-table mb-0">
                        <caption class="visually-hidden">Direcciones registradas de la empresa</caption>
                        <thead><tr><th scope="col">Tipo</th><th scope="col">Alias</th><th scope="col">Dirección</th><th scope="col">Editar</th><?php if ($esAdministrador): ?><th scope="col" class="admin-delete-column">Eliminar</th><?php endif; ?></tr></thead>
                        <tbody id="tabla_direcciones"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card mb-4 empresa-form-card empresa-detail-section">
            <div class="card-body empresa-card-body">
                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mb-3 empresa-section-heading">
                    <div>
                        <p class="empresa-section-kicker mb-1">Personas vinculadas</p>
                        <h2 class="h5 card-title mb-0">Contactos</h2>
                    </div>
                    <button id="btn_gestionar_contacto" type="button" class="btn btn-secondary btn-sm" disabled>
                        <i class="bi bi-person-plus" aria-hidden="true"></i> Añadir o vincular contacto
                    </button>
                </div>
                <div id="panel_vincular_contacto" class="row g-3 align-items-end mb-3 d-none">
                    <div class="col-12 col-lg-7">
                        <label for="selector_contacto_empresa" class="form-label">Contacto existente</label>
                        <select id="selector_contacto_empresa" class="form-select" disabled><option value="">Seleccionar contacto</option></select>
                        <div class="form-text">Los contactos se muestran por nombre, comenzando por los registrados más recientemente.</div>
                    </div>
                    <div class="col-12 col-sm-auto"><button id="btn_vincular_contacto" type="button" class="btn btn-success" disabled>Vincular seleccionado</button></div>
                    <div class="col-12 col-sm-auto"><a id="btn_nuevo_contacto" class="btn btn-outline-secondary" href="#"><i class="bi bi-plus-lg" aria-hidden="true"></i> Registrar nuevo contacto</a></div>
                    <div id="estado_vincular_contacto" class="col-12 empresa-notes-help" role="status" aria-live="polite"></div>
                </div>
                <div class="table-responsive empresa-table-wrap">
                    <table class="table table-secondary align-middle empresa-detail-table empresa-contacts-table mb-0">
                        <caption class="visually-hidden">Contactos registrados de la empresa</caption>
                        <thead><tr><th scope="col" class="table-contacto-column">Nombre</th><th scope="col">Teléfono</th><th scope="col">Correo</th><th scope="col">Departamento</th><th scope="col">Puesto</th><th scope="col">Estado</th><th scope="col">Editar</th></tr></thead>
                        <tbody id="tabla_contactos"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div id="equipos" class="card mb-4 empresa-form-card empresa-detail-section">
            <div class="card-body empresa-card-body">
                <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-start gap-3 mb-3 empresa-section-heading">
                    <div>
                        <p class="empresa-section-kicker mb-1">Inventario de equipos</p>
                        <h2 class="h5 card-title mb-1">Equipos</h2>
                        <p class="empresa-notes-help mb-0">Básculas registradas en las direcciones de esta empresa.</p>
                    </div>
                    <a id="btn_agregar_equipo" href="#" class="btn btn-secondary btn-sm disabled" aria-disabled="true">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i> Añadir equipo
                    </a>
                </div>

                <div class="row g-3 align-items-end mb-3">
                    <div class="col-12 col-md-6 col-lg-4">
                        <label class="form-label" for="filtro_direccion_equipos">Dirección</label>
                        <select id="filtro_direccion_equipos" class="form-select" disabled>
                            <option value="">Todas las direcciones</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-6 col-lg-8">
                        <p id="ayuda_equipos" class="empresa-notes-help mb-0">Cargando direcciones y equipos...</p>
                    </div>
                </div>

                <div class="table-responsive data-table-shell data-table-managed empresa-table-wrap table-wide">
                    <table id="tabla_equipos_empresa" class="table table-secondary table-striped align-middle mb-0 w-100">
                        <caption class="visually-hidden">Equipos registrados en la empresa</caption>
                        <thead>
                            <tr>
                                <th scope="col">Descripción de equipo</th>
                                <th scope="col">Marca</th>
                                <th scope="col">Modelo</th>
                                <th scope="col">Identificación</th>
                                <th scope="col">Ubicación</th>
                                <th scope="col">Serie</th>
                                <th scope="col">Capacidad</th>
                                <th scope="col">d</th>
                                <th scope="col">e</th>
                                <th scope="col">Clase de exactitud</th>
                                <th scope="col">Editar</th>
                                <th scope="col">Estatus</th>
                                <?php if ($esAdministrador): ?><th scope="col" class="admin-delete-column">Eliminar</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card mb-4 empresa-form-card empresa-detail-section">
            <div class="card-body empresa-card-body">
                <div class="empresa-section-heading mb-3 d-flex justify-content-between align-items-center flex-wrap gap-3">
                    <div>
                        <p class="empresa-section-kicker mb-1">Historial comercial</p>
                        <h2 class="h5 card-title mb-1">Actividad relacionada</h2>
                        <p class="empresa-notes-help mb-0">Consulta las oportunidades y órdenes vinculadas con esta empresa.</p>
                    </div>
                    <?php if (auth_has_permission('comercial', $authUser)): ?>
                        <a id="btn_nueva_oportunidad_empresa" class="btn btn-secondary ms-auto" href="form_oportunidad.php"><i class="bi bi-plus-lg" aria-hidden="true"></i> Añadir nueva oportunidad comercial</a>
                    <?php endif; ?>
                </div>
                <ul class="nav nav-tabs empresa-history-tabs" id="empresa-historial-tabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="empresa-oportunidades-tab" data-bs-toggle="tab" data-bs-target="#empresa-oportunidades-pane" type="button" role="tab" aria-controls="empresa-oportunidades-pane" aria-selected="true">Oportunidades comerciales</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="empresa-ventas-tab" data-bs-toggle="tab" data-bs-target="#empresa-ventas-pane" type="button" role="tab" aria-controls="empresa-ventas-pane" aria-selected="false">Órdenes de venta</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="empresa-servicios-tab" data-bs-toggle="tab" data-bs-target="#empresa-servicios-pane" type="button" role="tab" aria-controls="empresa-servicios-pane" aria-selected="false">Órdenes de servicio</button>
                    </li>
                </ul>
                <div class="tab-content" id="empresa-historial-contenido">
                    <div class="tab-pane fade show active empresa-history-pane" id="empresa-oportunidades-pane" role="tabpanel" aria-labelledby="empresa-oportunidades-tab" tabindex="0">
                        <div class="table-responsive data-table-shell data-table-managed empresa-table-wrap table-wide">
                            <table id="tabla_oportunidades_empresa" class="table table-secondary table-striped align-middle mb-0 w-100">
                                <caption class="visually-hidden">Oportunidades comerciales relacionadas con la empresa</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">Fecha</th>
                                        <th scope="col">Número</th>
                                        <th scope="col" class="table-contacto-column">Contacto</th>
                                        <th scope="col">Proyecto</th>
                                        <th scope="col">Importe sin IVA</th>
                                        <th scope="col">Estatus</th>
                                        <th scope="col">Registro</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="tab-pane fade empresa-history-pane" id="empresa-ventas-pane" role="tabpanel" aria-labelledby="empresa-ventas-tab" tabindex="0">
                        <div class="table-responsive data-table-shell data-table-managed empresa-table-wrap table-wide">
                            <table id="tabla_ventas_empresa" class="table table-secondary table-striped align-middle mb-0 w-100">
                                <caption class="visually-hidden">Órdenes de venta relacionadas con la empresa</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">Fecha</th>
                                        <th scope="col">Número</th>
                                        <th scope="col">Oportunidad comercial</th>
                                        <th scope="col">Importe sin IVA</th>
                                        <th scope="col">Estatus</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="tab-pane fade empresa-history-pane" id="empresa-servicios-pane" role="tabpanel" aria-labelledby="empresa-servicios-tab" tabindex="0">
                        <div class="table-responsive data-table-shell data-table-managed empresa-table-wrap table-wide">
                            <table id="tabla_servicios_empresa" class="table table-secondary table-striped align-middle mb-0 w-100">
                                <caption class="visually-hidden">Órdenes de servicio relacionadas con la empresa</caption>
                                <thead><tr>
                                    <th scope="col">Fecha</th><th scope="col">Número</th><th scope="col">Orden de venta</th>
                                    <th scope="col">Tipo</th><th scope="col">Estatus</th>
                                </tr></thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <section class="card mb-4 empresa-form-card empresa-detail-section">
            <div class="card-body empresa-card-body">
                <div class="empresa-section-heading mb-3">
                    <p class="empresa-section-kicker mb-1">Gestión documental</p>
                    <h2 class="h5 card-title mb-1">Documentos administrativos</h2>
                    <p class="empresa-notes-help mb-0">Carga y consulta los documentos administrativos de la empresa.</p>
                </div>
                <form id="form_documentos_empresa" class="row g-3 align-items-end mb-3" enctype="multipart/form-data" data-csrf="<?= htmlspecialchars(auth_csrf(), ENT_QUOTES, 'UTF-8') ?>">
                    <div class="col-12 col-lg-8">
                        <div id="zona_documento_empresa" class="empresa-file-drop">
                            <i class="bi bi-cloud-arrow-up empresa-file-drop-icon" aria-hidden="true"></i>
                            <span>Arrastra aquí los archivos</span>
                            <button id="elegir_documento_empresa" type="button" class="btn empresa-file-choose"><i class="bi bi-folder2-open" aria-hidden="true"></i> Seleccionar archivos</button>
                            <input id="archivo_documento_empresa" class="visually-hidden" type="file" multiple accept=".pdf,.xml,.jpg,.jpeg,.png,.docx,.xlsx">
                            <div id="seleccion_documento_empresa" class="empresa-file-selection" aria-live="polite" hidden></div>
                        </div>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-secondary"><i class="bi bi-upload" aria-hidden="true"></i> Cargar documentos</button>
                    </div>
                </form>
                <div id="estado_documentos_empresa" class="empresa-notes-help mb-2" role="status" aria-live="polite"></div>
                <div class="table-responsive empresa-table-wrap">
                    <table class="table table-secondary align-middle empresa-detail-table mb-0">
                        <caption class="visually-hidden">Documentos administrativos de la empresa</caption>
                        <thead><tr><th scope="col">Documento</th><th scope="col">Fecha de carga</th><th scope="col">Tamaño</th><th scope="col">Consultar</th></tr></thead>
                        <tbody id="tabla_documentos_empresa"></tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script src="<?= $prefijoRuta ?>js/datatable-filters.js?v=20261219-3"></script>
<script src="<?= $prefijoRuta ?>js/datatable-config.js?v=20261208-2"></script>
<?php if ($esAdministrador): ?><script src="<?= $prefijoRuta ?>js/admin-delete.js?v=20261224-5"></script><?php endif; ?>
<script src="<?= $prefijoRuta ?>js/ver_empresa.js?v=20261227-7"></script>

<?php require (__DIR__ . "/../construct/footer.html"); ?>
