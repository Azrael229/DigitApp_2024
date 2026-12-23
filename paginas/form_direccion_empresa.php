<?php
$prefijoRuta = '../';
$empresaId = filter_input(INPUT_GET, 'empresa_id', FILTER_VALIDATE_INT);
$direccionId = filter_input(INPUT_GET, 'direccion_id', FILTER_VALIDATE_INT);
$returnUrl = (string) ($_GET['return_url'] ?? '');
if ($returnUrl !== '' && !preg_match('/^informe\.php(?:\?.*)?$/', $returnUrl)) {
    $returnUrl = '';
}
?>
<?php require (__DIR__ . "/../construct/header.php"); ?>

<header class="app-page-header">
    <?= app_page_navigation_toggle() ?>
        <div class="app-page-header-copy">
            <h3 id="titulo_direccion" class="app-page-header-title"><?= htmlspecialchars($currentSectionTitle, ENT_QUOTES, 'UTF-8') ?></h3>
        </div>
    <button class="btn btn-secondary app-page-header-more-toggle" type="button" aria-expanded="false" aria-label="Mostrar acciones">Acciones</button>
    <div class="app-page-header-tools">
        <div class="app-page-header-actions">
            <a href="<?= htmlspecialchars($returnUrl !== '' ? $returnUrl : 'ver_empresa.php?id=' . (string) $empresaId, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> <?= $returnUrl !== '' ? 'Volver al informe' : 'Volver a empresa' ?></a>
        </div>
        <?php if ($empresaId !== false && $empresaId !== null): ?><div class="app-page-header-actions" data-page-header-actions><button class="btn btn-success" type="submit" form="form_direccion_empresa">Guardar dirección</button></div><?php endif; ?>
    </div>
</header>

<div class="container mt-5 mb-5 contain shadow-lg">


    <?php if ($empresaId === false || $empresaId === null): ?>
        <script>DigitAppFeedback.notify(<?= json_encode('No se indicó una empresa válida.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>, "error");</script>
    <?php else: ?>
        <form id="form_direccion_empresa" class="direccion-empresa-form" action="<?= $prefijoRuta ?>backend/empresas/guardar_direccion_empresa.php" method="POST">
            <input type="hidden" name="empresa_id" value="<?= htmlspecialchars((string) $empresaId) ?>">
            <input type="hidden" name="direccion_id" id="direccion_id" value="<?= htmlspecialchars((string) ($direccionId ?: '')) ?>">
            <input type="hidden" name="version" id="direccion_version" value="">
            <input type="hidden" name="return_url" value="<?= htmlspecialchars($returnUrl, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="localidad" id="localidad" value="">
            <input type="hidden" name="entre_calles" id="entre_calles" value="">
            <input type="hidden" name="referencia" id="referencia" value="">

            <div class="row">
                <div class="col-12 col-md-10 col-lg-8 mx-auto">
                    <div class="card mb-4 empresa-form-card">
                        <div class="card-body empresa-card-body">
                            <h5 class="card-title">Información de dirección</h5>
                            <div class="row g-3">
                                <div class="col-12 col-sm-6">
                                    <label class="form-label" for="tipo_direccion">Tipo *</label>
                                    <select class="form-control" name="tipo_direccion" id="tipo_direccion" required>
                                        <option value="entrega">Entrega</option>
                                        <option value="fiscal">Fiscal</option>
                                        <option value="servicom">Servicom</option>
                                    </select>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label class="form-label" for="alias">Alias</label>
                                    <input class="form-control" type="text" name="alias" id="alias" maxlength="100" placeholder="Ej. Planta Querétaro">
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="codigo_postal">Código postal</label>
                                    <input class="form-control" type="text" name="codigo_postal" id="codigo_postal" inputmode="numeric" autocomplete="postal-code" maxlength="5" pattern="[0-9]{5}" aria-describedby="postali-status" placeholder="5 dígitos">
                                    <div id="postali-status" class="form-text" role="status" aria-live="polite">Busca por código postal, estado, municipio o colonia. Ciudad o localidad se mostrará solo si Postali devuelve ese dato.</div>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="estado">Estado</label>
                                    <select class="form-select" name="estado" id="estado">
                                        <option value="">Escribe o selecciona un estado</option>
                                        <option value="Aguascalientes">Aguascalientes</option>
                                        <option value="Baja California">Baja California</option>
                                        <option value="Baja California Sur">Baja California Sur</option>
                                        <option value="Campeche">Campeche</option>
                                        <option value="Chiapas">Chiapas</option>
                                        <option value="Chihuahua">Chihuahua</option>
                                        <option value="Ciudad de México">Ciudad de México</option>
                                        <option value="Coahuila de Zaragoza">Coahuila de Zaragoza</option>
                                        <option value="Colima">Colima</option>
                                        <option value="Durango">Durango</option>
                                        <option value="Estado de México">Estado de México</option>
                                        <option value="Guanajuato">Guanajuato</option>
                                        <option value="Guerrero">Guerrero</option>
                                        <option value="Hidalgo">Hidalgo</option>
                                        <option value="Jalisco">Jalisco</option>
                                        <option value="Michoacán de Ocampo">Michoacán de Ocampo</option>
                                        <option value="Morelos">Morelos</option>
                                        <option value="Nayarit">Nayarit</option>
                                        <option value="Nuevo León">Nuevo León</option>
                                        <option value="Oaxaca">Oaxaca</option>
                                        <option value="Puebla">Puebla</option>
                                        <option value="Querétaro">Querétaro</option>
                                        <option value="Quintana Roo">Quintana Roo</option>
                                        <option value="San Luis Potosí">San Luis Potosí</option>
                                        <option value="Sinaloa">Sinaloa</option>
                                        <option value="Sonora">Sonora</option>
                                        <option value="Tabasco">Tabasco</option>
                                        <option value="Tamaulipas">Tamaulipas</option>
                                        <option value="Tlaxcala">Tlaxcala</option>
                                        <option value="Veracruz de Ignacio de la Llave">Veracruz de Ignacio de la Llave</option>
                                        <option value="Yucatán">Yucatán</option>
                                        <option value="Zacatecas">Zacatecas</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="municipio">Municipio o alcaldía</label>
                                    <select class="form-select direccion-territorial-select" name="municipio" id="municipio" data-placeholder="Escribe o selecciona un municipio o alcaldía">
                                        <option value=""></option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="ciudad">Ciudad o localidad</label>
                                    <input class="form-control" type="text" name="ciudad" id="ciudad" readonly aria-readonly="true" aria-describedby="postali-status" placeholder="Se completa si Postali proporciona el dato">
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="colonia">Colonia</label>
                                    <select class="form-select direccion-territorial-select" name="colonia" id="colonia" data-placeholder="Escribe o selecciona una colonia">
                                        <option value=""></option>
                                    </select>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label class="form-label" for="calle">Calle *</label>
                                    <input class="form-control" type="text" name="calle" id="calle" autocomplete="address-line1" maxlength="150" required>
                                </div>
                                <div class="col-6 col-sm-3">
                                    <label class="form-label" for="numero_exterior">No. exterior</label>
                                    <input class="form-control" type="text" name="numero_exterior" id="numero_exterior" autocomplete="address-line2" maxlength="30">
                                </div>
                                <div class="col-6 col-sm-3">
                                    <label class="form-label" for="numero_interior">No. interior</label>
                                    <input class="form-control" type="text" name="numero_interior" id="numero_interior" maxlength="30">
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="pais">País</label>
                                    <input class="form-control" type="text" name="pais" id="pais" value="México" autocomplete="country-name" maxlength="100">
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="enlace_maps">Enlace de Google Maps</label>
                                    <input class="form-control" type="text" inputmode="url" autocomplete="url" name="enlace_maps" id="enlace_maps" maxlength="500" placeholder="https://maps.app.goo.gl/... o maps.google.com/..."><div class="form-text">Opcional. La búsqueda postal no completa este campo.</div>
                                </div>
                                <div class="col-12">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="es_principal" id="es_principal">
                                        <label class="form-check-label" for="es_principal">Marcar como dirección principal</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </form>
    <?php endif; ?>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="<?= $prefijoRuta ?>js/form_direccion_empresa.js?v=20261209-14"></script>

<?php require (__DIR__ . "/../construct/footer.html"); ?>
