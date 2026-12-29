<?php
require __DIR__ . '/../backend/catalogo/common.php';
$authUser = auth_require_permission('productos');
if (($authUser['rol'] ?? '') !== 'administrador') {
    auth_deny(403, 'Solo un administrador puede agregar o editar productos y servicios.');
}
$catalogId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: '';
$prefijoRuta = '../';
require __DIR__ . '/../construct/header.php';
?>
<header class="app-page-header">
    <?= app_page_navigation_toggle() ?><div class="app-page-header-copy"><h1 class="app-page-header-title"><?= htmlspecialchars($currentSectionTitle, ENT_QUOTES, 'UTF-8') ?></h1></div>
    <button class="btn btn-secondary app-page-header-more-toggle" type="button" aria-expanded="false" aria-label="Mostrar acciones">Acciones</button>
    <div class="app-page-header-tools"><div class="app-page-header-actions"><a href="<?= catalogo_escape($catalogReturn) ?>" class="btn btn-secondary">Volver</a></div>
    </div>
</header>

<div class="container mt-5 mb-5 contain shadow-lg empresa-form-page" data-catalog-type="<?= catalogo_escape($catalogType) ?>" data-catalog-id="<?= catalogo_escape($catalogId) ?>" data-catalog-csrf="<?= catalogo_escape($_SESSION['catalogo_comercial_csrf']) ?>" data-catalog-return="<?= catalogo_escape($catalogReturn) ?>">

    <div id="catalog-message" class="visually-hidden" role="status" aria-live="polite">Preparando el formulario...</div>
    <form id="catalog-form" class="app-form-width d-none" novalidate>
        <div>
        <input type="hidden" id="catalog-version"><input type="hidden" id="catalog-id" value="<?= catalogo_escape($catalogId) ?>">
        <section class="card mb-4 empresa-form-card"><div class="card-body empresa-card-body p-4"><div class="mb-4"><p class="empresa-section-kicker mb-1">Identificación</p><h2 class="h4 mb-1">Datos generales</h2></div><div class="row g-3">
            <div class="col-md-4"><label class="form-label" for="catalog-code">Código</label><input class="form-control" id="catalog-code" value="Se asignará al guardar" readonly></div>
            <div class="col-md-4"><div class="d-flex justify-content-between align-items-center gap-2"><label class="form-label mb-1" for="catalog-category">Categoría <span class="required-mark">*</span></label><button class="btn btn-secondary btn-sm" id="catalog-add-category" type="button">Añadir</button></div><select class="form-select" id="catalog-category" required><option value="">Selecciona una categoría</option></select></div>
            <div class="col-md-4"><label class="form-label" for="catalog-unit">Unidad <span class="required-mark">*</span></label><select class="form-select" id="catalog-unit" required><option value="">Selecciona una unidad</option></select></div>
            <?php if ($catalogType === 'producto'): ?>
            <div class="col-md-6"><div class="d-flex justify-content-between align-items-center gap-2"><label class="form-label mb-1" for="catalog-brand">Marca</label><button class="btn btn-secondary btn-sm" id="catalog-add-brand" type="button">Añadir</button></div><select class="form-select" id="catalog-brand"><option value="">Sin marca especificada</option></select></div>
            <div class="col-md-6"><label class="form-label" for="catalog-model">Modelo</label><input class="form-control" id="catalog-model" maxlength="100"></div>
            <div class="col-md-6"><label class="form-label" for="catalog-delivery-type">Tiempo de entrega</label><select class="form-select" id="catalog-delivery-type"><option value="">Sin especificar</option></select></div>
            <div class="col-md-6"><label class="form-label" for="catalog-delivery-quantity">Cantidad</label><input class="form-control" type="number" id="catalog-delivery-quantity" min="1" max="65535" step="1" disabled></div>
            <div class="col-md-6"><label class="form-label" for="catalog-guarantee-type">Garantía</label><select class="form-select" id="catalog-guarantee-type"><option value="">Sin especificar</option></select></div>
            <div class="col-md-3"><label class="form-label" for="catalog-guarantee-duration">Vigencia</label><input class="form-control" id="catalog-guarantee-duration" type="number" min="1" max="65535" disabled></div>
            <div class="col-md-3"><label class="form-label" for="catalog-guarantee-unit">Unidad</label><select class="form-select" id="catalog-guarantee-unit" disabled><option value="dias">Días</option><option value="meses">Meses</option></select></div>
            <?php endif; ?>
            <div class="col-12"><label class="form-label" for="catalog-description">Descripción <span class="required-mark">*</span></label><textarea class="form-control" id="catalog-description" rows="4" maxlength="10000" required></textarea></div>
            <div class="col-md-8"><label class="form-label" for="catalog-provider">Proveedor directo</label><select class="form-select" id="catalog-provider"><option value="">Sin proveedor relacionado</option></select><div class="form-text">Se muestran empresas con rol Proveedor o Cliente-Proveedor.</div></div>
            <div class="col-md-4"><label class="form-label" for="catalog-active">Estatus</label><select class="form-select" id="catalog-active"><option value="1">Activo</option><option value="0">Inactivo</option></select></div>
        </div></div></section>
        <section class="card mb-4 empresa-form-card"><div class="card-body empresa-card-body p-4"><div class="mb-4"><p class="empresa-section-kicker mb-1">Precios</p><h2 class="h4 mb-1">Información comercial</h2><p class="text-muted mb-0">Sigue la lista para determinar el precio al público final.</p></div><div class="vstack gap-3">
            <?php if ($catalogType === 'producto'): ?>
            <div class="border rounded p-3"><h3 class="h6">1. Moneda del proveedor y conversión</h3><div class="row g-3"><div class="col-md-6"><label class="form-label" for="catalog-currency">Moneda del costo</label><select class="form-select" id="catalog-currency"><option value="MXN">Pesos mexicanos (MXN)</option><option value="USD">Dólares (USD)</option></select></div><div class="col-md-6"><label class="form-label" for="catalog-exchange-rate">Tipo de cambio a MXN</label><input class="form-control" type="number" min="0.000001" step="0.000001" id="catalog-exchange-rate" disabled><div id="catalog-exchange-rate-help" class="form-text">Se usará la tasa central cuando esté configurada.</div></div></div></div>
            <div class="border rounded p-3"><h3 class="h6">2. Costo de compra del proveedor</h3><input class="form-control" type="number" min="0" step="0.01" id="catalog-base-cost" required></div>
            <div class="border rounded p-3"><h3 class="h6">3. Descuento otorgado por el proveedor</h3><div class="row g-3"><div class="col-md-6"><select class="form-select" id="catalog-discount-type"><option value="porcentaje">Porcentaje</option><option value="monto">Cantidad monetaria</option></select></div><div class="col-md-6"><input class="form-control" type="number" min="0" step="0.01" id="catalog-discount" value="0"></div></div></div>
            <div class="border rounded p-3"><h3 class="h6">4. Costo de envío</h3><label class="form-label" for="catalog-shipping-cost">Paquetería para disponer del producto en SERVICOM (MXN)</label><input class="form-control" type="number" min="0" step="0.01" id="catalog-shipping-cost" value="0"></div>
            <div class="border rounded p-3 empresa-data-field"><div class="empresa-data-label">5. Costo real / precio para distribuidor (MXN)</div><div id="catalog-real-cost" class="empresa-data-value">$0.00</div></div>
            <div class="border rounded p-3"><h3 class="h6">6. Utilidad del producto</h3><div class="row g-3"><div class="col-md-6"><select class="form-select" id="catalog-utility-type"><option value="porcentaje">Porcentaje de margen</option><option value="monto">Cantidad monetaria</option></select></div><div class="col-md-6"><input class="form-control" type="number" min="0" step="0.01" id="catalog-utility" value="0"></div></div></div>
            <div class="border rounded p-3 empresa-data-field"><div class="empresa-data-label">7. Precio calculado (MXN)</div><div id="catalog-calculated-price" class="empresa-data-value">$0.00</div></div>
            <?php else: ?>
            <div class="border rounded p-3"><h3 class="h6">1. Origen del servicio</h3><select class="form-select" id="catalog-third-party"><option value="0">Servicio propio</option><option value="1">Servicio de un tercero</option></select></div>
            <div class="border rounded p-3 d-none" id="catalog-third-party-section"><h3 class="h6">2. Costo y descuento del tercero</h3><div class="row g-3"><div class="col-md-4"><label class="form-label" for="catalog-third-party-cost">Costo del tercero</label><input class="form-control" type="number" min="0" step="0.01" id="catalog-third-party-cost"></div><div class="col-md-4"><label class="form-label" for="catalog-discount-type">Tipo de descuento</label><select class="form-select" id="catalog-discount-type"><option value="porcentaje">Porcentaje</option><option value="monto">Cantidad monetaria</option></select></div><div class="col-md-4"><label class="form-label" for="catalog-discount">Valor del descuento</label><input class="form-control" type="number" min="0" step="0.01" id="catalog-discount" value="0"></div></div><div class="mt-3 empresa-data-field"><div class="empresa-data-label">Costo real del tercero</div><div id="catalog-third-party-real-cost" class="empresa-data-value">$0.00</div></div></div>
            <div class="border rounded p-3"><div class="d-flex justify-content-between gap-2 align-items-center"><div><h3 class="h6 mb-1">3. Costos de operación SERVICOM</h3><p class="text-muted small mb-0">Mano de obra, consumibles y gastos administrativos. Los viáticos se cotizan por separado.</p></div><button type="button" class="btn btn-secondary btn-sm" id="catalog-add-operation-cost">Agregar costo</button></div><div id="catalog-operation-costs" class="vstack gap-2 mt-3"></div></div>
            <div class="border rounded p-3 empresa-data-field"><div class="empresa-data-label">4. Costo de operación global</div><div id="catalog-operation-total" class="empresa-data-value">$0.00</div></div>
            <div class="border rounded p-3"><h3 class="h6">5. Factor de utilidad</h3><div class="input-group"><input class="form-control" type="number" min="0" max="99.99" step="0.01" id="catalog-utility" value="0"><span class="input-group-text">%</span></div><input type="hidden" id="catalog-utility-type" value="porcentaje"></div>
            <div class="border rounded p-3 empresa-data-field"><div class="empresa-data-label">6. Precio base calculado</div><div id="catalog-calculated-price" class="empresa-data-value">$0.00</div></div>
            <input type="hidden" id="catalog-currency" value="MXN"><input type="hidden" id="catalog-exchange-rate"><input type="hidden" id="catalog-base-cost"><input type="hidden" id="catalog-shipping-cost" value="0">
            <?php endif; ?>
            <div class="border rounded p-3"><h3 class="h6"><?= $catalogType === 'producto' ? '8' : '7' ?>. Precio al público final</h3><input class="form-control" type="number" min="0" step="0.01" id="catalog-public-price" required><div class="form-text">Editable por el administrador; puede coincidir con el precio calculado o ser superior.</div></div>
            <div class="text-muted small">Última actualización del precio: <strong id="catalog-price-updated">Pendiente de guardado</strong></div>
        </div></div></section>
        <div class="d-flex flex-column flex-sm-row justify-content-sm-end gap-2 pb-4"><a href="<?= catalogo_escape($catalogReturn) ?>" class="btn btn-danger">Cancelar</a><button id="catalog-save" type="submit" class="btn btn-success" disabled>Guardar <?= catalogo_escape($catalogTitle) ?></button></div>
        </div>
    </form>
</div>
<script src="../js/catalogo-form.js?v=<?= filemtime(__DIR__ . '/../js/catalogo-form.js') ?>"></script>
<?php require __DIR__ . '/../construct/footer.html'; ?>
