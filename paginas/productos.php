<?php
require __DIR__ . '/../backend/catalogo/common.php';
$authUser = auth_require_permission('productos');
$isCatalogAdmin = ($authUser['rol'] ?? '') === 'administrador';
require __DIR__ . '/../config/conexion.php';
$conexion->set_charset('utf8mb4');
$items = catalogo_items($conexion, 'producto');
$codeLength = max([6, ...array_map(static fn(array $item): int => mb_strlen((string) $item['codigo'], 'UTF-8'), $items)]);
$conexion->close();
$prefijoRuta = '../';
require __DIR__ . '/../construct/header.php';
?>
<header class="app-page-header">
    <?= app_page_navigation_toggle() ?><div class="app-page-header-copy"><h1 class="app-page-header-title"><?= htmlspecialchars($currentSectionTitle, ENT_QUOTES, 'UTF-8') ?></h1></div>
    <button class="btn btn-secondary app-page-header-more-toggle" type="button" aria-expanded="false" aria-label="Mostrar acciones">Acciones</button>
    <div class="app-page-header-tools"><?php if ($isCatalogAdmin): ?><div class="app-page-header-actions"><a href="form_producto.php" class="btn btn-success">Agregar producto</a></div><?php endif; ?>
    </div>
</header>

<div class="container mt-5 mb-5 contain shadow-lg oportunidades-page table-list-page">

    <div class="table-responsive data-table-shell data-table-managed table-wide mt-4 empresa-table-wrap"><table id="catalogo-table" class="table table-secondary table-striped align-middle mb-0 w-100 catalogo-directory-table catalogo-productos-table" style="--catalogo-code-ch: <?= (int) $codeLength ?>ch"><thead><tr><th class="table-date-column catalogo-col-date">Actualización</th><th class="catalogo-col-code">Código</th><th data-select-filter class="catalogo-col-provider">Proveedor</th><th data-select-filter class="catalogo-col-category">Categoría</th><th data-select-filter class="catalogo-col-brand">Marca</th><th class="catalogo-col-model">Modelo</th><th class="catalogo-col-description">Descripción</th><th class="catalogo-col-money">Precio público</th><th class="catalogo-col-status">Estatus</th><th class="table-action-column">WhatsApp</th></tr></thead><tbody>
    <?php foreach ($items as $item): ?><tr><td class="table-date-column catalogo-col-date" data-order="<?= catalogo_escape($item['precio_actualizado_at'] ?? '') ?>"><?= $item['precio_actualizado_at'] ? catalogo_escape((new DateTimeImmutable($item['precio_actualizado_at']))->format('Y-m-d')) : '—' ?></td><td class="catalogo-col-code"><a class="entity-link fw-semibold" href="ver_producto.php?id=<?= (int) $item['id'] ?>"><?= catalogo_escape($item['codigo']) ?></a></td><td class="catalogo-col-provider"><div class="table-text-wrap table-text-wrap-2-lines" title="<?= catalogo_escape($item['proveedor'] ?: '—') ?>"><?= catalogo_escape($item['proveedor'] ?: '—') ?></div></td><td class="catalogo-col-category"><?= catalogo_escape($item['categoria']) ?></td><td class="catalogo-col-brand"><?= catalogo_escape($item['marca'] ?? '—') ?></td><td class="catalogo-col-model"><?= catalogo_escape($item['modelo'] ?? '—') ?></td><td class="catalogo-col-description"><div class="table-text-wrap table-text-wrap-3-lines" title="<?= catalogo_escape($item['descripcion']) ?>"><?= catalogo_escape($item['descripcion']) ?></div></td><td class="catalogo-col-money">$<?= number_format((float) ($item['precio_publico'] ?? 0), 2) ?></td><td class="catalogo-col-status"><span class="badge <?= (int) $item['activo'] ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= (int) $item['activo'] ? 'Activo' : 'Inactivo' ?></span></td><td><button type="button" class="btn btn-sm btn-outline-success producto-whatsapp" data-id="<?= (int)$item['id'] ?>" data-marca="<?= catalogo_escape($item['marca'] ?? '') ?>" data-modelo="<?= catalogo_escape($item['modelo'] ?? '') ?>" data-descripcion="<?= catalogo_escape($item['descripcion']) ?>" data-precio="<?= catalogo_escape(number_format((float)$item['precio_publico'], 2)) ?>" data-entrega="<?= catalogo_escape($item['tiempo_entrega_tipo'] && $item['tiempo_entrega_cantidad'] ? $item['tiempo_entrega_cantidad'] . ($item['tiempo_entrega_tipo'] === 'dias' ? ' dias' : ' semanas') : '') ?>" aria-label="Copiar datos del producto" title="Copiar para WhatsApp"><i class="bi bi-clipboard"></i></button><button type="button" class="btn btn-sm btn-outline-success producto-copiar-imagen" data-id="<?= (int)$item['id'] ?>" title="Copiar imagen"><i class="bi bi-image"></i></button></td></tr><?php endforeach; ?>
    </tbody></table></div>
</div>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.js"></script><script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script src="../js/datatable-select-filters.js?v=<?= filemtime(__DIR__ . '/../js/datatable-select-filters.js') ?>"></script><script src="../js/datatable-filters.js?v=<?= filemtime(__DIR__ . '/../js/datatable-filters.js') ?>"></script><script src="../js/datatable-config.js?v=20261208-2"></script><script src="../js/catalogo-list.js?v=20261225-1"></script>
<script src="../js/producto-whatsapp.js?v=20270102-4" defer></script>
<?php require __DIR__ . '/../construct/footer.html'; ?>
