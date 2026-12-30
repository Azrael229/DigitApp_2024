<?php
require __DIR__ . '/../backend/catalogo/common.php';
$authUser = auth_require_permission('productos');
$isCatalogAdmin = ($authUser['rol'] ?? '') === 'administrador';
$catalogId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$catalogId) {
    http_response_code(404);
    exit('El registro solicitado no existe.');
}
require __DIR__ . '/../config/conexion.php';
$conexion->set_charset('utf8mb4');
$item = catalogo_item($conexion, (int) $catalogId);
$principal = $catalogType === 'producto' && $item
    ? catalogo_rows($conexion, "SELECT id FROM catalogo_producto_archivos WHERE producto_id=? AND tipo='imagen' AND es_principal=1 LIMIT 1", 'i', [(int)$item['id']])
    : [];
$conexion->close();
if (!$item || $item['tipo'] !== $catalogType) {
    http_response_code(404);
    exit('El registro solicitado no existe.');
}
$money = static fn($value): string => '$' . number_format((float) ($value ?? 0), 2);
$discount = $item['descuento_costo_tipo'] === 'porcentaje'
    ? number_format((float) $item['descuento_costo'], 2) . '%'
    : $money($item['descuento_costo']);
$utility = $item['utilidad_tipo'] === 'porcentaje'
    ? number_format((float) $item['utilidad_valor'], 2) . '%'
    : $money($item['utilidad_valor']);
$thirdPartyReal = null;
if ($catalogType === 'servicio' && (int) $item['es_tercero']) {
    $thirdPartyReal = $item['descuento_costo_tipo'] === 'porcentaje'
        ? (float) $item['costo_tercero'] * (1 - (float) $item['descuento_costo'] / 100)
        : (float) $item['costo_tercero'] - (float) $item['descuento_costo'];
}
$prefijoRuta = '../';
require __DIR__ . '/../construct/header.php';
?>
<header class="app-page-header">
    <?= app_page_navigation_toggle() ?>
        <div class="app-page-header-copy"><h1 class="app-page-header-title"><?= htmlspecialchars($currentSectionTitle, ENT_QUOTES, 'UTF-8') ?></h1></div>
    <button class="btn btn-secondary app-page-header-more-toggle" type="button" aria-expanded="false" aria-label="Mostrar acciones">Acciones</button>
    <div class="app-page-header-tools">
        <div class="app-page-header-actions"><?php if ($isCatalogAdmin): ?><a class="btn btn-success" href="<?= catalogo_escape($catalogForm) ?>?id=<?= (int) $item['id'] ?>">Editar</a><?php endif; ?><a class="btn btn-secondary" href="<?= catalogo_escape($catalogReturn) ?>">Volver</a></div>
    </div>
</header>

<div class="container mt-5 mb-5 contain shadow-lg empresa-detail-page">

    <section class="card mb-4 empresa-form-card empresa-detail-section"><div class="card-body empresa-card-body p-4"><div class="mb-4"><p class="empresa-section-kicker mb-1">Identificación</p><h2 class="h4 mb-1">Datos generales</h2></div><div class="row g-3">
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Código</div><div class="empresa-data-value"><?= catalogo_escape($item['codigo']) ?></div></div>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Categoría</div><div class="empresa-data-value"><?= catalogo_escape($item['categoria']) ?></div></div>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Unidad</div><div class="empresa-data-value"><?= catalogo_escape($item['unidad']) ?></div></div>
        <?php if ($catalogType === 'producto'): ?>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Marca</div><div class="empresa-data-value"><?= catalogo_escape($item['marca'] ?: 'Sin marca especificada') ?></div></div>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Modelo</div><div class="empresa-data-value"><?= catalogo_escape($item['modelo'] ?: 'Sin modelo especificado') ?></div></div>
        <?php require_once __DIR__ . '/../backend/helpers/cotizacion_condiciones.php';
        $conditionDb = auth_db();
        $conditions = cotCondCatalogo($conditionDb, false);
        $delivery = $conditions['tiempo'][$item['tiempo_entrega_codigo'] ?? ''] ?? null;
        $guarantee = $conditions['garantia'][$item['garantia_codigo'] ?? ''] ?? null; ?>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Tiempo de entrega</div><div class="empresa-data-value"><?= catalogo_escape($delivery
            ? $delivery['nombre'] . (in_array($delivery['comportamiento'], ['dias_habiles','semanas'], true) ? ' · ' . (int)$item['tiempo_entrega_cantidad'] : '')
            : ($item['tiempo_entrega_tipo'] === 'dias' ? (int)$item['tiempo_entrega_cantidad'] . ' días' : ($item['tiempo_entrega_tipo'] === 'semanas' ? (int)$item['tiempo_entrega_cantidad'] . ' semanas' : 'Sin especificar'))) ?></div></div>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Garantía</div><div class="empresa-data-value"><?= catalogo_escape($guarantee
            ? $guarantee['nombre'] . ($guarantee['comportamiento'] === 'vigencia' ? ' · ' . (int)$item['garantia_vigencia'] . ' ' . $item['garantia_unidad'] : '')
            : 'Sin especificar') ?></div></div>
        <?php endif; ?>
        <div class="col-12 empresa-data-field"><div class="empresa-data-label">Descripción</div><div class="empresa-data-value"><?= nl2br(catalogo_escape($item['descripcion'])) ?></div></div>
        <div class="col-md-8 empresa-data-field"><div class="empresa-data-label">Proveedor directo</div><div class="empresa-data-value"><?= catalogo_escape($item['proveedor'] ?: 'Sin proveedor relacionado') ?></div></div>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Estatus</div><div class="empresa-data-value"><span class="badge <?= (int) $item['activo'] ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= (int) $item['activo'] ? 'Activo' : 'Inactivo' ?></span></div></div>
    </div></div></section>
    <section class="card mb-4 empresa-form-card empresa-detail-section"><div class="card-body empresa-card-body p-4"><div class="mb-4"><p class="empresa-section-kicker mb-1">Precios</p><h2 class="h4 mb-1">Información comercial</h2></div><div class="row g-3">
        <?php if ($catalogType === 'producto'): ?>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Moneda del proveedor</div><div class="empresa-data-value"><?= catalogo_escape($item['moneda_costo']) ?></div></div>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Tipo de cambio</div><div class="empresa-data-value"><?= $item['tipo_cambio'] === null ? 'No aplica' : number_format((float) $item['tipo_cambio'], 6) ?></div></div>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Costo del proveedor</div><div class="empresa-data-value"><?= $item['moneda_costo'] === 'USD' ? 'US$' : '$' ?><?= number_format((float) $item['costo_base'], 2) ?></div></div>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Descuento del proveedor</div><div class="empresa-data-value"><?= catalogo_escape($discount) ?></div></div>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Costo de envío</div><div class="empresa-data-value"><?= $money($item['costo_envio']) ?></div></div>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Costo real en MXN</div><div class="empresa-data-value"><?= $money($item['costo_real']) ?></div></div>
        <?php else: ?>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Origen</div><div class="empresa-data-value"><?= (int) $item['es_tercero'] ? 'Servicio de un tercero' : 'Servicio propio' ?></div></div>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Costo del tercero</div><div class="empresa-data-value"><?= $item['costo_tercero'] === null ? 'No aplica' : $money($item['costo_tercero']) ?></div></div>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Descuento del tercero</div><div class="empresa-data-value"><?= (int) $item['es_tercero'] ? catalogo_escape($discount) : 'No aplica' ?></div></div>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Costo real del tercero</div><div class="empresa-data-value"><?= $thirdPartyReal === null ? 'No aplica' : $money(max(0, $thirdPartyReal)) ?></div></div>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Costo de operación global</div><div class="empresa-data-value"><?= $money($item['costo_operacion_total']) ?></div></div>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Costo global del servicio</div><div class="empresa-data-value"><?= $money($item['costo_real']) ?></div></div>
        <?php endif; ?>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Utilidad</div><div class="empresa-data-value"><?= catalogo_escape($utility) ?></div></div>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label"><?= $catalogType === 'producto' ? 'Precio calculado' : 'Precio base calculado' ?></div><div class="empresa-data-value"><?= $money($item['precio_calculado']) ?></div></div>
        <div class="col-md-4 empresa-data-field"><div class="empresa-data-label">Precio al público final</div><div class="empresa-data-value"><?= $money($item['precio_publico']) ?></div></div>
        <div class="col-12 empresa-data-field"><div class="empresa-data-label">Última actualización del precio</div><div class="empresa-data-value"><?= $item['precio_actualizado_at'] ? catalogo_escape((new DateTimeImmutable($item['precio_actualizado_at']))->format('d/m/Y H:i')) : 'Sin registro' ?></div></div>
    </div></div></section>
    <?php if ($catalogType === 'producto'): ?>
    <section class="card mb-4 empresa-form-card empresa-detail-section"><div class="card-body empresa-card-body p-4">
        <p class="empresa-section-kicker mb-1">Cotización</p><h2 class="h4 mb-3">Imagen principal</h2>
        <div id="producto-imagen-carrusel" aria-live="polite">
            <div data-imagen-vacia class="text-muted">No hay imágenes disponibles.</div>
            <div data-imagenes class="align-items-start gap-3" style="overflow-x:auto;scroll-snap-type:x mandatory" hidden></div>
        </div>
    </div></section>
    <?php require __DIR__ . '/producto_archivos_seccion.php'; endif; ?>
    <?php if ($catalogType === 'servicio'): ?><section class="card mb-4 empresa-form-card empresa-detail-section"><div class="card-body empresa-card-body p-4"><div class="mb-4"><p class="empresa-section-kicker mb-1">Operación</p><h2 class="h4 mb-1">Costos incluidos</h2></div><?php if ($item['costos_operacion']): ?><div class="table-responsive data-table-shell"><table class="table table-secondary table-striped align-middle mb-0"><thead><tr><th>Concepto</th><th>Importe</th></tr></thead><tbody><?php foreach ($item['costos_operacion'] as $cost): ?><tr><td><?= catalogo_escape($cost['concepto']) ?></td><td><?= $money($cost['importe']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="alert alert-info mb-0">Este servicio no tiene costos de operación desglosados.</div><?php endif; ?></div></section><?php endif; ?>
</div>
<?php require __DIR__ . '/../construct/footer.html'; ?>
