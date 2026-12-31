<?php // Sección documental compartida. ?>
<section class="card mb-4 empresa-form-card empresa-detail-section" data-document-manager
    data-physical="<?= !empty($documentPhysical) ? '1' : '0' ?>"
    data-endpoint="<?= htmlspecialchars($documentEndpoint, ENT_QUOTES, 'UTF-8') ?>"
    data-params="<?= htmlspecialchars(json_encode($documentParams, JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8') ?>"
    data-csrf="<?= htmlspecialchars(auth_csrf(), ENT_QUOTES, 'UTF-8') ?>"
    data-can-delete="<?= (auth_current_user()['rol'] ?? '') === 'administrador' ? '1' : '0' ?>">
    <div class="card-body empresa-card-body">
        <div class="empresa-section-heading mb-3">
            <p class="empresa-section-kicker mb-1">Gestión documental</p>
            <h2 class="h5 card-title mb-1"><?= htmlspecialchars($documentTitle, ENT_QUOTES, 'UTF-8') ?></h2>
            <p class="empresa-notes-help mb-0" data-doc-path>Consultando ruta relativa…</p>
        </div>
        <form class="row g-3 align-items-end mb-3" data-doc-form enctype="multipart/form-data">
            <div class="col-12 col-lg-8">
                <div class="empresa-file-drop" data-doc-zone>
                    <i class="bi bi-cloud-arrow-up empresa-file-drop-icon" aria-hidden="true"></i>
                    <span>Arrastra aquí los archivos</span>
                    <button type="button" class="btn empresa-file-choose" data-doc-choose><i class="bi bi-folder2-open" aria-hidden="true"></i> Seleccionar archivos</button>
                    <input class="visually-hidden" type="file" multiple data-doc-input accept="<?= htmlspecialchars($documentAccept ?? '.pdf,.xml,.jpg,.jpeg,.png,.gif,.bmp,.svg,.webp,.doc,.docx,.xls,.xlsx,.xlsm,.zip,.rar,.7z,.txt,.rtf,.ndjson,.json,.db,.sqlite,.accdb,.ini,.html,.htm,.mp4,.mov,.webm,.avi,.mp3,.ogg,.opus,.wav,.m4a,.aac', ENT_QUOTES, 'UTF-8') ?>">
                    <div class="empresa-file-selection" data-doc-selection aria-live="polite" hidden></div>
                </div>
            </div>
            <div class="col-12"><button type="submit" class="btn btn-secondary"><i class="bi bi-upload" aria-hidden="true"></i> Cargar documentos</button></div>
        </form>
        <div class="empresa-notes-help mb-2" data-doc-status role="status" aria-live="polite"></div>
        <div class="table-responsive empresa-table-wrap">
            <table class="table table-secondary align-middle empresa-detail-table mb-0">
                <thead><tr><th>Nombre del documento</th><th>Tipo de archivo</th><th>Consultar</th><?php if ((auth_current_user()['rol'] ?? '') === 'administrador'): ?><th>Eliminar</th><?php endif; ?></tr></thead>
                <tbody data-doc-body></tbody>
            </table>
        </div>
    </div>
</section>
