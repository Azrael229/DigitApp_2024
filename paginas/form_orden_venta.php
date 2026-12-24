<?php
require __DIR__ . '/../backend/ordenes_venta/common.php';
$prefijoRuta = '../';
require __DIR__ . '/../construct/header.php';
$orderId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$opportunityId = filter_input(INPUT_GET, 'oportunidad_id', FILTER_VALIDATE_INT);
$quoteId = filter_input(INPUT_GET, 'cotizacion_id', FILTER_VALIDATE_INT);
?>
<header class="app-page-header">
    <?= app_page_navigation_toggle() ?>
        <div class="app-page-header-copy"><h1 id="ov-form-title" class="app-page-header-title"><?= htmlspecialchars($currentSectionTitle, ENT_QUOTES, 'UTF-8') ?></h1><div class="app-page-header-meta mt-2"><span class="app-page-header-meta-item">Oportunidad <strong id="ov-header-opportunity">Sin seleccionar</strong></span><span class="app-page-header-meta-item">Cotización <strong id="ov-header-quote">Sin seleccionar</strong></span></div></div>
    <button class="btn btn-secondary app-page-header-more-toggle" type="button" aria-expanded="false" aria-label="Mostrar acciones">Acciones</button>
    <div class="app-page-header-tools">
        <div class="app-page-header-actions"><a href="ordenes_venta.php" class="btn btn-secondary"><i class="bi bi-arrow-left" aria-hidden="true"></i> Órdenes de venta</a></div>
        <div class="app-page-header-actions" data-page-header-actions><a href="ordenes_venta.php" class="btn btn-danger">Cancelar</a><button id="ov-save" class="btn btn-success" type="submit" form="form_orden_venta" disabled>Guardar orden de venta</button></div>
    </div>
</header>

<div class="container mt-5 mb-5 contain shadow-lg empresa-form-page"
     data-ov-csrf="<?= ov_escape($_SESSION['ordenes_venta_csrf']) ?>"
     data-order-id="<?= ov_escape($orderId ?: '') ?>"
     data-opportunity-id="<?= ov_escape($opportunityId ?: '') ?>"
     data-quote-id="<?= ov_escape($quoteId ?: '') ?>">

    <div id="mensaje_form_orden" class="visually-hidden" role="status" aria-live="polite">Preparando el formulario...</div>
    <form id="form_orden_venta" class="app-form-width d-none" novalidate>
        <input type="hidden" id="ov-id" value="<?= ov_escape($orderId ?: '') ?>">
        <input type="hidden" id="ov-version" value="">

        <section class="card mb-4 empresa-form-card"><div class="card-body empresa-card-body p-4">
            <div class="mb-4"><p class="empresa-section-kicker mb-1">Configuración</p><h2 class="h4 mb-1">Datos de la orden de venta</h2></div>
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label" for="ov-fecha">Fecha de generación <span class="required-mark">*</span></label><input class="form-control" type="date" id="ov-fecha" required></div>
                <div class="col-md-8"><label class="form-label" for="ov-estatus">Estatus</label><select class="form-select" id="ov-estatus"><?php foreach (OV_ESTATUS as $key => $label): ?><option value="<?= ov_escape($key) ?>"><?= ov_escape($label) ?></option><?php endforeach; ?></select></div>
                <div class="col-12"><label class="form-label" for="ov-instructions">Instrucciones para realizar el servicio o trabajo</label><textarea class="form-control" id="ov-instructions" rows="4" maxlength="60000" placeholder="Indicaciones operativas que debe conocer el equipo de trabajo."></textarea></div>
                <div class="col-12"><label class="form-label" for="ov-notas">Notas internas</label><textarea class="form-control" id="ov-notas" rows="3" maxlength="60000" placeholder="Información interna relacionada con esta orden de venta."></textarea></div>
            </div>
        </div></section>

        <section class="card mb-4 empresa-form-card"><div class="card-body empresa-card-body p-4">
            <div class="mb-4"><p class="empresa-section-kicker mb-1">Origen comercial</p><h2 class="h4 mb-1">Oportunidad y cotización</h2><p class="empresa-notes-help mb-0">Busca por número de cotización u oportunidad. Solo se muestran oportunidades Ganadas y cotizaciones Aceptadas, comenzando por las más recientes.</p></div>
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label" for="ov-quote">Número de cotización <span class="required-mark">*</span></label><select class="form-select" id="ov-quote" required><option value="">Buscar o seleccionar cotización</option></select></div>
                <div class="col-md-6"><label class="form-label" for="ov-opportunity">Oportunidad comercial <span class="required-mark">*</span></label><select class="form-select" id="ov-opportunity" required><option value="">Buscar o seleccionar oportunidad</option></select></div>
            </div>
        </div></section>

        <section class="card mb-4 empresa-form-card"><div class="card-body empresa-card-body p-4">
            <div class="mb-4"><p class="empresa-section-kicker mb-1">Datos relacionados · Cliente y proyecto</p><h2 id="ov-company" class="op-company-title mb-1">—</h2><p class="empresa-notes-help mb-0">Selecciona el contacto y la dirección entre los registros vigentes de la empresa.</p></div>
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label" for="ov-contact">Contacto <span class="required-mark">*</span></label><select class="form-select" id="ov-contact" required disabled><option value="">Selecciona primero una cotización</option></select></div>
                <div class="col-md-6 empresa-data-field"><div class="empresa-data-label">Correo electrónico</div><div id="ov-email" class="empresa-data-value">—</div></div>
                <div class="col-md-6 empresa-data-field"><div class="empresa-data-label">Teléfono</div><div id="ov-phone" class="empresa-data-value">—</div></div>
                <div class="col-12"><label class="form-label" for="ov-address">Dirección <span class="required-mark">*</span></label><select class="form-select" id="ov-address" required disabled><option value="">Selecciona primero una cotización</option></select></div>
                <div class="col-12 empresa-data-field"><div class="empresa-data-label">Descripción breve</div><div id="ov-short-description" class="empresa-data-value ov-multiline">—</div></div>
                <div class="col-12 empresa-data-field"><div class="empresa-data-label">Descripción larga</div><div id="ov-long-description" class="empresa-data-value ov-multiline">—</div></div>
                <div class="col-md-6 empresa-data-field"><div class="empresa-data-label">Importe sin IVA</div><div id="ov-amount" class="empresa-data-value">—</div></div>
            </div>
        </div></section>

        <section class="card mb-4 empresa-form-card"><div class="card-body empresa-card-body p-4">
            <div class="mb-3"><p class="empresa-section-kicker mb-1">Seguimiento</p><h2 class="h4 mb-1">Control del registro</h2></div>
            <div class="row g-3">
                <div class="col-md-6 empresa-data-field"><div class="empresa-data-label">Fecha de generación</div><div id="ov-tracking-generation" class="empresa-data-value">—</div></div>
                <div class="col-md-6 empresa-data-field"><div class="empresa-data-label">Actualizaciones</div><div id="ov-tracking-updates" class="empresa-data-value">Sin actualizaciones; se registrará al guardar.</div></div>
            </div>
        </div></section>

    </form>
</div>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="../js/ordenes-venta-common.js?v=20261224-5"></script>
<script src="../js/formOrdenVenta.js?v=20261101-1"></script>
<?php require __DIR__ . '/../construct/footer.html'; ?>
