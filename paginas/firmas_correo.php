<?php
require_once __DIR__ . '/../backend/auth/bootstrap.php';
$user = auth_require_login();
if (($user['rol'] ?? '') !== 'administrador' || !empty($user['debe_cambiar_password'])) auth_deny(403, 'Se requiere el rol administrador.');
$prefijoRuta = '../';
require __DIR__ . '/../construct/header.php';
?>
<header class="app-page-header">
    <?= app_page_navigation_toggle() ?>
    <div class="app-page-header-copy"><h1 class="app-page-header-title">Firmas de correo</h1></div>
</header>
<main class="container contain" id="firmas-correo" data-csrf="<?= htmlspecialchars(auth_csrf(), ENT_QUOTES, 'UTF-8') ?>">
    <section class="card app-form-width mx-auto"><div class="card-body">
        <form id="firma-form">
            <label class="form-label" for="firma-usuario">Usuario</label>
            <select class="form-select mb-3" id="firma-usuario" name="usuario_id" required></select>
            <?php foreach (['nombre'=>'Nombre','puesto'=>'Puesto','empresa'=>'Empresa','especialidad'=>'Especialidad','ubicacion'=>'Ubicación','telefono'=>'Teléfono','correo'=>'Correo','sitio'=>'Sitio web','servicios'=>'Servicios'] as $key=>$label): ?>
            <label class="form-label" for="firma-<?= $key ?>"><?= $label ?></label>
            <input class="form-control mb-3" id="firma-<?= $key ?>" name="<?= $key ?>" <?= $key === 'correo' ? 'type="email"' : 'type="text"' ?> <?= in_array($key, ['nombre','correo'], true) ? 'required' : '' ?> maxlength="<?= $key === 'servicios' ? 250 : ($key === 'telefono' ? 40 : (in_array($key, ['correo','sitio'], true) ? 190 : 150)) ?>">
            <?php endforeach; ?>
            <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" name="activo" id="firma-activo" checked><label class="form-check-label" for="firma-activo">Firma activa</label></div>
            <button class="btn btn-primary" type="submit">Guardar firma</button>
            <a class="btn btn-secondary" href="administracion_catalogos.php">Volver a catálogos</a>
        </form>
    </div></section>
</main>
<script src="../js/firmas-correo.js?v=<?= filemtime(__DIR__ . '/../js/firmas-correo.js') ?>"></script>
<?php require __DIR__ . '/../construct/footer.html'; ?>
