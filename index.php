<?php
$prefijoRuta = '';
require __DIR__ . '/construct/header.php';
$rolLabel = AUTH_ROLE_LABELS[$authUser['rol']] ?? $authUser['rol'];
?>
<header class="app-page-header">
    <?= app_page_navigation_toggle() ?>

        <h1 class="app-page-header-title"><?= htmlspecialchars($currentSectionTitle, ENT_QUOTES, 'UTF-8') ?></h1>

    </header>

<main class="container mt-5 mb-5 contain shadow-lg dashboard-home">

    <section class="row g-4 mt-2" aria-label="Información de la sesión">
        <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body p-4"><p class="contactos-kicker mb-2">Correo de acceso</p><strong><?= htmlspecialchars($authUser['correo'], ENT_QUOTES, 'UTF-8') ?></strong></div></div></div>
        <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body p-4"><p class="contactos-kicker mb-2">Rol</p><strong><?= htmlspecialchars($rolLabel, ENT_QUOTES, 'UTF-8') ?></strong></div></div></div>
        <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body p-4"><p class="contactos-kicker mb-2">Sesión</p><strong>Protegida durante 30 días</strong><p class="contactos-muted mb-0 mt-2">Administra tus dispositivos desde Mi cuenta.</p></div></div></div>
    </section>
    <section class="card border-0 shadow-sm mt-4"><div class="card-body p-4"><h2 class="h4">Flujo de trabajo</h2><p class="contactos-muted mb-0">Utiliza la barra superior para avanzar desde Clientes hacia Comercial, Operación y las funciones autorizadas para tu perfil.</p></div></section>
    <?php
    $historial = json_decode((string) file_get_contents(__DIR__ . '/docs/historial-git.json'), true) ?: [];
    $publicaciones = json_decode((string) file_get_contents(__DIR__ . '/docs/publicaciones.json'), true) ?: [];
    ?>
    <section id="historial-versiones" class="card border-0 shadow-sm mt-4">
        <div class="card-body p-4">
            <h2 class="h4">Novedades y actualizaciones</h2>
            <p class="contactos-muted">Versión instalada · <?= htmlspecialchars(DIGITAPP_VERSION, ENT_QUOTES, 'UTF-8') ?></p>
            <div class="table-responsive">
                <table class="table table-secondary align-middle">
                    <thead><tr><th>Versión</th><th>Fecha</th><th>Novedades</th></tr></thead>
                    <tbody>
                    <?php foreach ($publicaciones as $publicacion): ?>
                        <tr><td><?= htmlspecialchars($publicacion['version'], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($publicacion['fecha'], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($publicacion['mensaje'], ENT_QUOTES, 'UTF-8') ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <details>
                <summary>Historial técnico anterior (<?= count($historial) ?> cambios)</summary>
                <div class="table-responsive mt-3">
                    <table class="table table-secondary align-middle">
                        <thead><tr><th>Fecha</th><th>Cambio</th><th>Commit</th></tr></thead>
                        <tbody>
                        <?php foreach ($historial as $entry): ?>
                            <tr><td><?= htmlspecialchars($entry['fecha'], ENT_QUOTES, 'UTF-8') ?></td><td><?= htmlspecialchars($entry['mensaje'], ENT_QUOTES, 'UTF-8') ?></td><td><code><?= htmlspecialchars(substr($entry['commit'], 0, 7), ENT_QUOTES, 'UTF-8') ?></code></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        </div>
    </section>
</main>
<?php require __DIR__ . '/construct/footer.html'; ?>
