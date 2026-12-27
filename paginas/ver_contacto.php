<?php
$prefijoRuta = '../';
require __DIR__ . '/../construct/header.php';
?>

<header class="app-page-header">
    <?= app_page_navigation_toggle() ?>
        <div class="app-page-header-copy">

            <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-2">
                <h1 id="titulo_contacto" class="app-page-header-title"><?= htmlspecialchars($currentSectionTitle, ENT_QUOTES, 'UTF-8') ?></h1>
                <span id="estado_contacto" class="badge contactos-status contactos-status-inactive">Cargando</span>
            </div>

        </div>
    <button class="btn btn-secondary app-page-header-more-toggle" type="button" aria-expanded="false" aria-label="Mostrar acciones">Acciones</button>
    <div class="app-page-header-tools">
        <div class="app-page-header-actions">
            <a id="btn_editar_contacto" href="#" class="btn btn-secondary disabled" aria-disabled="true"><i class="bi bi-pencil" aria-hidden="true"></i> Editar</a>
            <a id="btn_volver_contacto" href="contactos.php" class="btn btn-secondary"><i class="bi bi-arrow-left" aria-hidden="true"></i> Volver</a>
        </div>
    </div>
</header>
<?php if (isset($_GET['carpeta_pendiente'])): ?>
    <script>DigitAppFeedback.notify('La empresa se guardó, pero no se pudo crear su carpeta. Revisa el almacenamiento privado.', 'warning');</script>
<?php endif; ?>


<div class="container mt-5 mb-5 contain shadow-lg contacto-detalle detail-page">


    <div id="mensaje_contacto" class="visually-hidden" role="status" aria-live="polite">Cargando información del contacto...</div>

    <div id="contenido_contacto" class="d-none">
        <section class="card mb-4 contacto-detail-card">
            <div class="card-body">
                <div class="contacto-detail-heading mb-3">
                    <p class="contactos-kicker mb-1">Canales disponibles</p>
                    <h2 class="h5 card-title mb-0">Datos de contacto</h2>
                </div>
                <div class="row g-3" id="datos_contacto"></div>
            </div>
        </section>

        <section class="card mb-4 contacto-detail-card">
            <div class="card-body">
                <div class="contacto-detail-heading mb-3">
                    <p class="contactos-kicker mb-1">Perfil interno</p>
                    <h2 class="h5 card-title mb-0">Información laboral</h2>
                </div>
                <div class="row g-3" id="datos_laborales"></div>
            </div>
        </section>

        <section class="card mb-4 contacto-detail-card">
            <div class="card-body">
                <div class="contacto-detail-heading mb-3">
                    <p class="contactos-kicker mb-1">Vínculos vigentes</p>
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                        <h2 class="h5 card-title mb-0">Empresas asociadas</h2>
                        <a id="btn_crear_empresa_contacto" class="btn btn-secondary btn-sm disabled" href="#" aria-disabled="true"><i class="bi bi-plus-lg" aria-hidden="true"></i> Crear empresa y relacionar</a>
                    </div>
                </div>
                <div id="empresas_contacto"></div>
            </div>
        </section>
    </div>
</div>

<script src="<?= $prefijoRuta ?>js/ver_contacto.js?v=20261224-5"></script>

<?php require __DIR__ . '/../construct/footer.html'; ?>
