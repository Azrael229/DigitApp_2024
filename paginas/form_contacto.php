<?php
$prefijoRuta = '../';
$idContacto = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$idInvalido = isset($_GET['id']) && ($idContacto === false || $idContacto < 1);
$empresaParametroId = filter_input(INPUT_GET, 'empresa_id', FILTER_VALIDATE_INT);
$returnUrl = (string) ($_GET['return_url'] ?? '');
if ($returnUrl !== '' && !preg_match('/^informe\.php(?:\?.*)?$/', $returnUrl)) {
    $returnUrl = '';
}
$origenEmpresa = ($_GET['from'] ?? '') === 'empresa';
$empresaContextoId = $idContacto ? null : $empresaParametroId;
$empresaRetornoId = $origenEmpresa ? $empresaParametroId : null;
$empresaContextoInvalida = ($empresaContextoId !== null || $empresaRetornoId !== null)
    && ($empresaParametroId === false || $empresaParametroId < 1);

if ($idContacto === false || $idContacto < 1) {
    $idContacto = null;
}

if ($empresaParametroId !== false && $empresaParametroId !== null && $empresaParametroId > 0
    && ($empresaContextoId !== null || $empresaRetornoId !== null)) {
    require __DIR__ . '/../config/conexion.php';
    $consultaEmpresaContexto = $conexion->prepare('SELECT id_e FROM empresas WHERE id_e = ? LIMIT 1');
    $consultaEmpresaContexto->bind_param('i', $empresaParametroId);
    $consultaEmpresaContexto->execute();
    $empresaContextoValida = $consultaEmpresaContexto->get_result()->fetch_assoc() !== null;
    $consultaEmpresaContexto->close();
    mysqli_close($conexion);
    $empresaContextoInvalida = !$empresaContextoValida;
} else {
    $empresaContextoId = null;
    $empresaRetornoId = null;
}

require __DIR__ . '/../backend/empresas/query_all_empresas.php';
require __DIR__ . '/../config/conexion.php';
$consultaDireccionesContacto = $conexion->query(
    'SELECT d.id, d.empresa_id, d.tipo_direccion, d.alias, d.calle, d.numero_exterior,
            d.colonia, d.ciudad, d.estado, e.empresa
     FROM empresa_direcciones d
     JOIN empresas e ON e.id_e = d.empresa_id
     ORDER BY e.empresa, d.es_principal DESC, d.tipo_direccion, d.id'
);
$direccionesContacto = $consultaDireccionesContacto->fetch_all(MYSQLI_ASSOC);
mysqli_close($conexion);
require __DIR__ . '/../construct/header.php';
?>

<header class="app-page-header">
    <?= app_page_navigation_toggle() ?>
        <div class="app-page-header-copy">

            <h1 id="titulo_form_contacto" class="app-page-header-title"><?= htmlspecialchars($currentSectionTitle, ENT_QUOTES, 'UTF-8') ?></h1>
        </div>
    <button class="btn btn-secondary app-page-header-more-toggle" type="button" aria-expanded="false" aria-label="Mostrar acciones">Acciones</button>
    <div class="app-page-header-tools">
        <div class="app-page-header-actions" data-page-header-actions>
            <a id="btn_cancelar_contacto" href="contactos.php" class="btn btn-danger">Cancelar</a>
            <button id="btn_guardar_contacto" type="submit" form="form_contacto" class="btn btn-secondary">Guardar contacto</button>
        </div>
    </div>
</header>

<div class="container mt-5 mb-5 contain shadow-lg contacto-form-page" data-contact-id="<?= $idContacto ? (int) $idContacto : '' ?>" data-context-company-id="<?= !$empresaContextoInvalida && $empresaContextoId ? (int) $empresaContextoId : '' ?>" data-return-company-id="<?= !$empresaContextoInvalida && $empresaRetornoId ? (int) $empresaRetornoId : '' ?>" data-return-url="<?= htmlspecialchars($returnUrl, ENT_QUOTES, 'UTF-8') ?>">


    <?php if ($idInvalido): ?>
        <script>DigitAppFeedback.notify(<?= json_encode('El identificador del contacto no es válido.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>, "error");</script>
    <?php endif; ?>
    <?php if ($empresaContextoInvalida): ?>
        <script>DigitAppFeedback.notify(<?= json_encode('La empresa de origen no pudo cargarse. Puedes seleccionar una empresa manualmente.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>, "error");</script>
    <?php endif; ?>
    <div id="mensaje_form_contacto" class="alert d-none mt-4" role="status" aria-live="polite"></div>

    <form id="form_contacto" action="<?= $prefijoRuta ?>backend/contactos/add_contacto.php" method="POST" novalidate>
        <input type="hidden" id="contacto_id" name="contacto_id" value="<?= $idContacto && $idContacto > 0 ? (int) $idContacto : '' ?>">
        <input type="hidden" id="contacto_version" name="version" value="">
        <input type="hidden" id="contacto_csrf" name="csrf" value="<?= htmlspecialchars(auth_csrf(), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="empresas_presentes" value="1">
        <input type="hidden" name="direcciones_presentes" value="1">
        <input type="hidden" name="return_url" value="<?= htmlspecialchars($returnUrl, ENT_QUOTES, 'UTF-8') ?>">
        <?php if (!$empresaContextoInvalida && $empresaContextoId): ?>
            <input type="hidden" name="empresa_contexto" value="<?= (int) $empresaContextoId ?>">
        <?php endif; ?>
        <?php if (!$empresaContextoInvalida && $empresaRetornoId): ?>
            <input type="hidden" name="return_empresa_id" value="<?= (int) $empresaRetornoId ?>">
        <?php endif; ?>

        <div class="d-flex flex-column gap-4 mt-4">
            <section class="card border-0 shadow-sm contacto-form-card">
                <div class="card-body p-4 contacto-form-card-body">
                    <div class="mb-4">
                        <h2 class="h4 mb-1">Datos generales</h2>
                        <p class="contactos-muted mb-0">Información principal de la persona.</p>
                        <p class="contactos-required-note mb-0"><span class="required-mark" aria-hidden="true">*</span> Campo obligatorio</p>
                    </div>
                    <div class="row g-4">
                        <div class="col-12">
                            <label for="contacto_nombre" class="form-label fw-semibold">Nombre <span class="required-mark" aria-hidden="true">*</span></label>
                            <input type="text" class="form-control" id="contacto_nombre" name="contacto_nombre" maxlength="50" required autocomplete="name">
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="contacto_cel" class="form-label fw-semibold">Teléfono</label>
                            <input type="tel" class="form-control" id="contacto_cel" name="contacto_cel" maxlength="20" autocomplete="tel">
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="contacto_email" class="form-label fw-semibold">Correo</label>
                            <input type="email" class="form-control" id="contacto_email" name="contacto_email" maxlength="50" autocomplete="email">
                        </div>
                        <div class="col-12"><div class="form-text">Captura al menos un teléfono o un correo electrónico.</div></div>
                    </div>
                </div>
            </section>

            <section class="card border-0 shadow-sm contacto-form-card">
                <div class="card-body p-4 contacto-form-card-body">
                    <div class="mb-4">
                        <h2 class="h4 mb-1">Información laboral</h2>
                        <p class="contactos-muted mb-0">Departamento y puesto actuales.</p>
                    </div>
                    <div class="row g-4">
                        <div class="col-12 col-md-6">
                            <label for="id_departamento" class="form-label fw-semibold">Departamento</label>
                            <select class="form-select" id="id_departamento" name="id_departamento">
                                <option value="">Sin departamento asignado</option>
                            </select>
                            <div class="input-group mt-2">
                                <input class="form-control" type="text" id="nuevo_departamento" maxlength="100" placeholder="Nuevo departamento">
                                <button class="btn btn-secondary" type="button" id="btn_agregar_departamento">Agregar</button>
                            </div>
                            <div id="estado_departamento" class="empresa-notes-status mt-1" role="status" aria-live="polite"></div>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="puesto" class="form-label fw-semibold">Puesto</label>
                            <input type="text" class="form-control" id="puesto" name="puesto" maxlength="100" autocomplete="organization-title">
                        </div>
                    </div>
                </div>
            </section>

            <section class="card border-0 shadow-sm contacto-form-card">
                <div class="card-body p-4 contacto-form-card-body">
                    <div class="mb-4">
                        <h2 class="h4 mb-1">Empresas asociadas</h2>
                        <p class="contactos-muted mb-0">La asociación con empresas es opcional.</p>
                    </div>
                    <div class="row g-4">
                        <div class="col-12 contacto-empresas-select">
                            <label for="empresas" class="form-label fw-semibold">Empresas</label>
                            <select class="form-select" id="empresas" name="empresas[]" multiple>
                                <?php foreach ($result_empresas as $empresa): ?>
                                    <option value="<?= (int) $empresa['id_e'] ?>"><?= htmlspecialchars((string) $empresa['empresa'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 contacto-empresas-select">
                            <label for="direcciones" class="form-label fw-semibold">Direcciones asociadas</label>
                            <select class="form-select" id="direcciones" name="direcciones[]" multiple>
                                <?php foreach ($direccionesContacto as $direccion): ?>
                                    <?php $tipoDireccionEtiqueta = $direccion['tipo_direccion'] === 'servicom' ? 'Servicom' : $direccion['tipo_direccion']; $etiquetaDireccion = implode(' · ', array_filter([$direccion['empresa'], $direccion['alias'], $tipoDireccionEtiqueta, trim((string) $direccion['calle'] . ' ' . (string) $direccion['numero_exterior']), $direccion['ciudad'], $direccion['estado']])); ?>
                                    <option value="<?= (int) $direccion['id'] ?>" data-company-id="<?= (int) $direccion['empresa_id'] ?>"><?= htmlspecialchars($etiquetaDireccion, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Solo se muestran direcciones pertenecientes a las empresas seleccionadas.</div>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="empresa_principal" class="form-label fw-semibold">Empresa principal</label>
                            <select class="form-select" id="empresa_principal" name="empresa_principal" disabled>
                                <option value="">Sin empresa principal</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="activo" class="form-label fw-semibold">Estado</label>
                            <select class="form-select" id="activo" name="activo">
                                <option value="1" selected>Activo</option>
                                <option value="0">Inactivo</option>
                            </select>
                        </div>
                    </div>
                </div>
            </section>
        </div>


    </form>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="<?= $prefijoRuta ?>js/duplicate-warning.js?v=20261224-5"></script>
<script src="<?= $prefijoRuta ?>js/form_contacto.js?v=20261224-5"></script>

<?php require __DIR__ . '/../construct/footer.html'; ?>
