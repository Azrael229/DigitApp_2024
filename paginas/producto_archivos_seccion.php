<section class="card mb-4 empresa-form-card empresa-detail-section" id="producto-archivos" data-producto="<?= (int)$item['id'] ?>" data-admin="<?= $isCatalogAdmin ? '1' : '0' ?>">
    <div class="card-body empresa-card-body">
        <div class="empresa-section-heading mb-3">
            <p class="empresa-section-kicker mb-1">Gestión documental</p>
            <h2 class="h5 card-title mb-1">Documentos e imágenes del producto</h2>
            <p class="empresa-notes-help mb-0">Carga y consulta las imágenes y fichas relacionadas.</p>
        </div>
        <?php if ($isCatalogAdmin): ?>
        <form id="producto-archivo-form" class="row g-3 align-items-end mb-3" enctype="multipart/form-data">
            <div class="col-12 col-lg-8"><label class="form-label" for="producto-tipo">Tipo de archivo</label>
                <select id="producto-tipo" name="tipo" class="form-select">
                    <option value="imagen">Imagen</option><option value="ficha_tecnica">Ficha técnica</option>
                    <option value="brochure">Brochure</option><option value="catalogo">Catálogo</option><option value="otro">Otro PDF</option>
                </select></div>
            <div class="col-12 col-lg-8">
                <div class="empresa-file-drop" data-producto-zone>
                    <i class="bi bi-cloud-arrow-up empresa-file-drop-icon" aria-hidden="true"></i>
                    <span>Arrastra aquí el archivo</span>
                    <button type="button" class="btn empresa-file-choose" data-producto-choose><i class="bi bi-folder2-open" aria-hidden="true"></i> Seleccionar archivo</button>
                    <input class="visually-hidden" id="producto-archivo" name="archivo" type="file" accept=".jpg,.jpeg,.png,.bmp,.pdf">
                    <div class="empresa-file-selection" data-producto-selection aria-live="polite" hidden></div>
                </div>
            </div>
            <div class="col-12"><button class="btn btn-secondary" type="submit"><i class="bi bi-upload" aria-hidden="true"></i> Cargar documentos</button></div>
        </form>
        <?php endif; ?>
        <div class="empresa-notes-help mb-2" data-producto-status role="status" aria-live="polite"></div>
        <div class="table-responsive empresa-table-wrap" id="producto-archivos-lista" aria-live="polite">
            <table class="table table-secondary align-middle empresa-detail-table mb-0">
                <thead><tr><th>Vista previa</th><th>Archivo</th><th>Tipo</th><th>Fecha de carga</th><th>Acciones</th></tr></thead>
                <tbody data-producto-body><tr><td colspan="5">Consultando archivos…</td></tr></tbody>
            </table>
        </div>
    </div>
</section>
<script src="../js/producto-archivos.js?v=<?= filemtime(__DIR__ . '/../js/producto-archivos.js') ?>" defer></script>
