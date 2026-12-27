<?php
$prefijoRuta = '../';
require_once __DIR__ . '/../backend/auth/bootstrap.php';
$authUser = auth_require_permission('clientes');
$esAdministrador = ($authUser['rol'] ?? '') === 'administrador';
if (empty($_SESSION['empresas_tabla_csrf'])) {
    $_SESSION['empresas_tabla_csrf'] = bin2hex(random_bytes(32));
}
?>
<?php require_once __DIR__ . '/../backend/helpers/entity_links.php'; ?>
<?php  require (__DIR__ . "/../construct/header.php")   ?>
<?php  require (__DIR__ . "/../backend/empresas/query_all_empresas.php")   ?>


<!-- container -->
<header class="app-page-header">
    <?= app_page_navigation_toggle() ?>
                    <div class="app-page-header-copy">

                              <h1 class="app-page-header-title"><?= htmlspecialchars($currentSectionTitle, ENT_QUOTES, 'UTF-8') ?></h1>
                    </div>
    <button class="btn btn-secondary app-page-header-more-toggle" type="button" aria-expanded="false" aria-label="Mostrar acciones">Acciones</button>
    <div class="app-page-header-tools">
                    <div class="app-page-header-actions">
                              <a href="form_empresa.php" class="btn btn-secondary">
                                        <i class="bi bi-plus-lg"></i> Añadir empresa
                              </a>
                              <a href="contactos.php" class="btn btn-outline-secondary">
                                        <i class="bi bi-person-lines-fill" aria-hidden="true"></i> Contactos
                              </a>
                    </div>
    </div>
</header>

<div class="container mt-5 mb-5 contain shadow-lg oportunidades-page table-list-page" data-empresas-csrf="<?= htmlspecialchars($_SESSION['empresas_tabla_csrf'], ENT_QUOTES, 'UTF-8') ?>"<?= $esAdministrador ? ' data-admin-delete-csrf="' . htmlspecialchars(auth_csrf(), ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
          <!-- titulo container -->


          <!-- Tabla de empresas -->
                    <div class="table-responsive table-wide data-table-shell data-table-managed empresa-directory-table-wrap">
                         <!-- tabla -->
                         <table id="example" class="table table-secondary table-striped empresa-directory-table">
                              <thead>
                                   <tr>
                                        <th class="empresa-col-fecha">Fecha de creación</th>
                                        <th class="empresa-col-nombre">Nombre comercial</th>
                                        <th class="empresa-col-razon table-razon-social-column">Razón social</th>
                                        <th class="empresa-col-ciudad">Ciudad</th>
                                        <th class="empresa-col-municipio">Municipio</th>
                                        <th class="empresa-col-estado">Estado</th>
                                        <th class="empresa-col-rfc">RFC</th>
                                        <th>Rol</th>
                                        <th>Origen</th>
                                        <th>Estado comercial</th>
                                        <?php if ($esAdministrador): ?><th class="admin-delete-column">Eliminar</th><?php endif; ?>

                                   </tr>
                              </thead>
                              <tbody>

                                   <?php  foreach ($result_empresas as $row): ?>
                                        <tr>
                                             <td class="empresa-col-fecha" data-order="<?= htmlspecialchars((string) ($row['created_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(substr((string) ($row['created_at'] ?? ''), 0, 10), ENT_QUOTES, 'UTF-8') ?></td>
                                             <td class="empresa-col-nombre"><div class="empresa-text-wrap"><?= renderizarEnlaceEntidad('empresa', $row['id_e'] ?? null, (string) ($row['empresa'] ?? '')) ?></div></td>
                                             <td class="empresa-col-razon table-razon-social-column"><div class="empresa-text-wrap"><?= htmlspecialchars(trim(implode(' ', array_filter([($row['razon_social'] ?? '') ?: ($row['empresa'] ?? ''), $row['regimen_capital'] ?? '']))), ENT_QUOTES, 'UTF-8') ?></div></td>
                                             <td class="empresa-col-ciudad"><?php echo htmlspecialchars($row['ciudad_principal'] ?? '') ?></td>
                                             <td class="empresa-col-municipio"><?php echo htmlspecialchars($row['municipio_principal'] ?? '') ?></td>
                                             <td class="empresa-col-estado"><?php echo htmlspecialchars($row['estado_principal'] ?? '') ?></td>
                                             <td class="empresa-col-rfc"><?php echo htmlspecialchars($row['rfc'] ?? '') ?></td>
                                             <td><select class="form-select form-select-sm empresa-role-select" data-id="<?= (int) $row['id_e'] ?>" data-version="<?= (int) ($row['version'] ?? 1) ?>" aria-label="Rol de <?= htmlspecialchars((string) ($row['empresa'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><?php foreach (['Cliente','Proveedor','Prospecto','Cliente-Proveedor','Otro'] as $rol): ?><option value="<?= $rol ?>"<?= ($row['rol'] ?? '') === $rol ? ' selected' : '' ?>><?= $rol ?></option><?php endforeach; ?></select></td>
                                             <td data-order="<?= ($row['origen_registro'] ?? 'manual') === 'historica' ? 1 : 0 ?>"><span class="badge text-bg-secondary"><?= ($row['origen_registro'] ?? 'manual') === 'historica' ? 'Histórica' : 'Registro directo' ?></span></td>
                                             <td>
                                                 <select class="form-select form-select-sm empresa-commercial-select" data-id="<?= (int) $row['id_e'] ?>" data-version="<?= (int) ($row['version'] ?? 1) ?>" aria-label="Estado comercial">
                                                     <?php foreach (['vigente' => 'Vigente', 'por_reactivar' => 'Por reactivar', 'en_seguimiento' => 'En seguimiento', 'inactiva' => 'Inactiva'] as $valor => $etiqueta): ?>
                                                         <option value="<?= $valor ?>"<?= ($row['estado_comercial'] ?? 'vigente') === $valor ? ' selected' : '' ?>><?= $etiqueta ?></option>
                                                     <?php endforeach; ?>
                                                 </select>
                                             </td>
                                             <?php if ($esAdministrador): ?><td class="admin-delete-column"><button type="button" class="btn btn-outline-danger btn-sm" data-admin-delete data-delete-entity="empresa" data-delete-id="<?= (int) $row['id_e'] ?>" data-delete-label="la empresa <?= htmlspecialchars((string) ($row['empresa'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-trash" aria-hidden="true"></i> Eliminar</button></td><?php endif; ?>

                                        </tr>
                                   <?php  endforeach;    ?>

                              </tbody>

                         </table>
                         <!-- tabla -->
                    </div>
</div>
<!-- container -->



<!-- JQuery 3.7.1-->
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>

<!-- Data Tables 1.13.7 -->
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.js"></script>

<!-- Data Tables 1.13.7 boostrap5 -->
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>

<script src="<?= $prefijoRuta ?>js/datatable-filters.js?v=20261219-3"></script>
<script src="<?= $prefijoRuta ?>js/datatable-config.js?v=20261208-2"></script>
<?php if ($esAdministrador): ?><script src="<?= $prefijoRuta ?>js/admin-delete.js?v=20261224-5"></script><?php endif; ?>
<script src="<?= $prefijoRuta ?>js/tablaEmpresas.js?v=20261227-1"></script>

<?php  require (__DIR__ . "/../construct/footer.html")   ?>
