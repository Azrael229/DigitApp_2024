<?php
$prefijoRuta = '../';
require_once __DIR__ . '/../backend/auth/bootstrap.php';
$authUser = auth_require_permission('clientes');
$esAdministrador = ($authUser['rol'] ?? '') === 'administrador';
require __DIR__ . '/../backend/contactos/query_all_contactos.php';
require_once __DIR__ . '/../backend/helpers/entity_links.php';
require __DIR__ . '/../construct/header.php';

function escaparContacto($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}
?>

<header class="app-page-header">
    <?= app_page_navigation_toggle() ?>
        <div class="app-page-header-copy">

            <h1 class="app-page-header-title"><?= htmlspecialchars($currentSectionTitle, ENT_QUOTES, 'UTF-8') ?></h1>
        </div>
    <button class="btn btn-secondary app-page-header-more-toggle" type="button" aria-expanded="false" aria-label="Mostrar acciones">Acciones</button>
    <div class="app-page-header-tools">
        <div class="app-page-header-actions">
            <a href="form_contacto.php" class="btn btn-secondary">
                <i class="bi bi-plus-lg" aria-hidden="true"></i> Añadir contacto
            </a>
        </div>
    </div>
</header>

<div class="container mt-5 mb-5 contain shadow-lg contactos-directorio table-list-page"<?= $esAdministrador ? ' data-admin-delete-csrf="' . htmlspecialchars(auth_csrf(), ENT_QUOTES, 'UTF-8') . '"' : '' ?>>


    <div class="table-responsive data-table-shell data-table-managed table-wide contactos-table-wrap">
                <table id="example" class="table table-secondary table-striped align-middle contactos-table mb-0">
                    <caption class="visually-hidden">Directorio de contactos</caption>
                    <thead>
                        <tr>
                            <th scope="col" class="table-contacto-column">Nombre</th>
                            <th scope="col">Teléfono</th>
                            <th scope="col">Correo</th>
                            <th scope="col">Departamento</th>
                            <th scope="col" class="table-razon-social-column">Razón social principal / empresas</th>
                            <th scope="col">Estado</th>
                            <?php if ($esAdministrador): ?><th scope="col" class="admin-delete-column">Eliminar</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($result_contactos as $contacto): ?>
                            <?php
                            $id = (int) $contacto['id'];
                            $empresa = trim((string) ($contacto['empresa'] ?? ''));
                            $totalEmpresas = (int) ($contacto['empresas_relacionadas'] ?? 0);
                            $empresaTexto = $empresa === '' ? 'Sin empresa' : $empresa;
                            if ($totalEmpresas > 1) {
                                $empresaTexto .= ' (+' . ($totalEmpresas - 1) . ')';
                            }
                            $activo = (int) ($contacto['activo'] ?? 0) === 1;
                            ?>
                            <tr>
                                <td class="table-contacto-column">
                                    <?= renderizarEnlaceEntidad('contacto', $id, (string) $contacto['nombre']) ?>
                                </td>
                                <td class="table-nowrap"><?= escaparContacto($contacto['celular'] ?: '—') ?></td>
                                <td class="contactos-email table-nowrap"><?= escaparContacto($contacto['correo'] ?: '—') ?></td>
                                <td><?= escaparContacto($contacto['departamento'] ?: '—') ?></td>
                                <td class="contactos-empresas table-razon-social-column">
                                    <?php if ($totalEmpresas === 0): ?>
                                        <span class="badge contactos-sin-empresa">Sin empresa</span>
                                    <?php else: ?>
                                        <?= renderizarEnlaceEntidad('empresa', $contacto['empresa_id'] ?? null, $empresaTexto) ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge contactos-status <?= $activo ? 'contactos-status-active' : 'contactos-status-inactive' ?>">
                                        <?= $activo ? 'Activo' : 'Inactivo' ?>
                                    </span>
                                </td>
                                <?php if ($esAdministrador): ?><td class="admin-delete-column"><button type="button" class="btn btn-outline-danger btn-sm" data-admin-delete data-delete-entity="contacto" data-delete-id="<?= $id ?>" data-delete-label="el contacto <?= escaparContacto($contacto['nombre']) ?>"><i class="bi bi-trash" aria-hidden="true"></i> Eliminar</button></td><?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script src="<?= $prefijoRuta ?>js/datatable-filters.js?v=20261219-3"></script>
<script src="<?= $prefijoRuta ?>js/datatable-config.js?v=20261208-2"></script>
<?php if ($esAdministrador): ?><script src="<?= $prefijoRuta ?>js/admin-delete.js?v=20261224-5"></script><?php endif; ?>
<script src="<?= $prefijoRuta ?>js/tablaContactos.js?v=20261117-1"></script>

<?php require __DIR__ . '/../construct/footer.html'; ?>
