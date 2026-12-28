
<?php
$prefijoRuta = '../';
require_once __DIR__ . '/../backend/auth/bootstrap.php';
$authUser = auth_require_permission('comercial');
$esAdministrador = ($authUser['rol'] ?? '') === 'administrador';
?>
<?php  require (__DIR__ . "/../construct/header.php")   ?>
<?php  require (__DIR__ . "/../backend/cotizaciones/query_all_cotizaciones.php")   ?>
<header class="app-page-header">
    <?= app_page_navigation_toggle() ?>
            <div class="app-page-header-copy">

                <h1 class="app-page-header-title"><?= htmlspecialchars($currentSectionTitle, ENT_QUOTES, 'UTF-8') ?></h1>
            </div>
    <button class="btn btn-secondary app-page-header-more-toggle" type="button" aria-expanded="false" aria-label="Mostrar acciones">Acciones</button>
    <div class="app-page-header-tools">
            <div class="app-page-header-actions">
                <a href="<?= $prefijoRuta ?>paginas/nuevaCotizacion.php" class="btn btn-success">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i> Nueva cotización
                </a>
            </div>
    </div>
</header>

<div class="container mt-5 mb-5 contain shadow-lg oportunidades-page table-list-page" data-cot-status-csrf="<?= htmlspecialchars($_SESSION['cotizacion_status_csrf'], ENT_QUOTES, 'UTF-8') ?>"<?= $esAdministrador ? ' data-admin-delete-csrf="' . htmlspecialchars(auth_csrf(), ENT_QUOTES, 'UTF-8') . '"' : '' ?>>

    <div class="table-responsive data-table-shell data-table-managed table-wide mt-4 empresa-table-wrap">
                <table id="example" class="table table-secondary table-striped align-middle mb-0 w-100 cotizaciones-directory-table">
                    <thead>
                        <tr>
                            <th scope="col" class="table-date-column">FECHA</th>
                            <th scope="col" class="cot-col-number">NÚMERO</th>
                            <th scope="col" class="cot-col-company table-razon-social-column">RAZÓN SOCIAL</th>
                            <th scope="col" class="cot-col-contact table-contacto-column">CONTACTO</th>
                            <th scope="col" class="cot-col-concepts">CONCEPTOS</th>
                            <th scope="col" class="cot-col-email">CORREO ELECTRÓNICO</th>
                            <th scope="col" class="cot-col-amount">IMPORTE SIN IVA</th>
                            <th scope="col" class="cot-col-status">ESTATUS</th>
                            <th scope="col" class="table-action-column">PDF</th>
                            <th scope="col" class="table-action-column">DUPLICAR</th>
                            <?php if ($esAdministrador): ?><th scope="col" class="admin-delete-column">ELIMINAR</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($result_cotizaciones as $row_coti): ?>
                        <tr>
                            <td class="table-date-column"><?php echo htmlspecialchars((string) ($row_coti['cot_fecha'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="cot-col-number">
                                <a class="entity-link fw-semibold" href="ver_cotizacion.php?id=<?= (int) $row_coti['id_coti'] ?>">
                                    <?= htmlspecialchars((string) (($row_coti['cot_numero'] ?? '') ?: $row_coti['id_coti']), ENT_QUOTES, 'UTF-8') ?>
                                </a>
                            </td>
                            <td class="cot-col-company table-razon-social-column"><div class="table-text-wrap"><?= htmlspecialchars((string) ($row_coti['cot_empresa'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div></td>
                            <td class="cot-col-contact table-contacto-column"><div class="table-text-wrap"><?= htmlspecialchars((string) ($row_coti['cot_contacto'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div></td>
                            <td class="cot-col-concepts"><div class="table-text-wrap table-text-wrap-3-lines" title="<?= htmlspecialchars((string) ($row_coti['conceptos'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) (($row_coti['conceptos'] ?? '') ?: 'Sin partidas registradas'), ENT_QUOTES, 'UTF-8') ?></div></td>
                            <td class="cot-col-email table-nowrap"><?= htmlspecialchars((string) (($row_coti['cot_correo'] ?? '') ?: 'Sin correo'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="cot-col-amount" data-order="<?= htmlspecialchars(number_format((float) $row_coti['cot_subtotal'], 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>">$ <?= htmlspecialchars(number_format((float) $row_coti['cot_subtotal'], 2, '.', ' '), ENT_QUOTES, 'UTF-8') ?></td>
                            <?php $estatusClave = cotizacionEstatusClave($row_coti['cot_status'] ?? ''); ?>
                            <td class="cot-col-status"><select class="form-select form-select-sm cot-status-select" data-id="<?= (int) $row_coti['id_coti'] ?>" aria-label="Estatus de cotización <?= htmlspecialchars((string) ($row_coti['cot_numero'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><?php foreach (COTIZACION_ESTATUS as $clave => $etiqueta): ?><option value="<?= $clave ?>"<?= $estatusClave === $clave ? ' selected' : '' ?>><?= htmlspecialchars($etiqueta, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></td>
                            <td class="table-action-column"><?php if ($row_coti['pdf_disponible']): ?><a class="entity-link" href="../backend/documentos/cotizacion_ver_pdf.php?id=<?= (int)$row_coti['id_coti'] ?>" target="_blank" rel="noopener" aria-label="Abrir PDF"><i class="bi bi-file-earmark-pdf fs-5" aria-hidden="true"></i></a><?php else: ?><span title="Sin PDF archivado">—</span><?php endif; ?></td>
                            <td class="table-action-column"><a class="btn btn-outline-secondary btn-sm text-nowrap" href="nuevaCotizacion.php?duplicar_id=<?= (int) $row_coti['id_coti'] ?>"><i class="bi bi-copy" aria-hidden="true"></i> Duplicar</a></td>
                            <?php if ($esAdministrador): ?><td class="admin-delete-column"><button type="button" class="btn btn-outline-danger btn-sm" data-admin-delete data-delete-entity="cotizacion" data-delete-id="<?= (int) $row_coti['id_coti'] ?>" data-delete-label="la cotización <?= htmlspecialchars((string) ($row_coti['cot_numero'] ?? $row_coti['id_coti']), ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-trash" aria-hidden="true"></i> Eliminar</button></td><?php endif; ?>
                        </tr>
                        <?php endforeach;  ?>

                    </tbody>
                </table>
    </div>
</div>










<!-- JQuery 3.7.1-->
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>

<!-- Data Tables 1.13.7 -->
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.js"></script>

<!-- Data Tables 1.13.7 boostrap5 -->
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>

<script src="<?= $prefijoRuta ?>js/datatable-filters.js?v=20261219-3"></script>
<script src="<?= $prefijoRuta ?>js/datatable-config.js?v=20261208-2"></script>
<script src="<?= $prefijoRuta ?>js/cotizaciones-status.js?v=20261003-1"></script>
<?php if ($esAdministrador): ?><script src="<?= $prefijoRuta ?>js/admin-delete.js?v=20261224-5"></script><?php endif; ?>
<script src="<?= $prefijoRuta ?>js/tablaCotizacion.js?v=20261228-1"></script>
<?php  require (__DIR__ . "/../construct/footer.html")   ?>
