<?php
declare(strict_types=1);
/** Valida sesión, tamaño y contenido de una carga documental. */
function documentosValidarCarga(bool $permitirBmp = false): array
{
    $file = $_FILES['archivo'] ?? null;
    if (!$file) throw new InvalidArgumentException('El servidor no recibiÃ³ el archivo. Revisa el lÃ­mite de tamaÃ±o de carga.');
    if (!auth_verify_csrf($_POST['csrf'] ?? null)) throw new InvalidArgumentException('La sesiÃ³n de carga venciÃ³ o no pudo validarse. Recarga la pÃ¡gina e intenta nuevamente.');
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $erroresCarga = [
            UPLOAD_ERR_INI_SIZE => 'El archivo supera el lÃ­mite de carga del servidor.',
            UPLOAD_ERR_FORM_SIZE => 'El archivo supera el lÃ­mite permitido.',
            UPLOAD_ERR_PARTIAL => 'La carga se interrumpiÃ³. Intenta nuevamente.',
            UPLOAD_ERR_NO_FILE => 'No se recibiÃ³ ningÃºn archivo.',
            UPLOAD_ERR_NO_TMP_DIR => 'El servidor no tiene carpeta temporal de carga.',
            UPLOAD_ERR_CANT_WRITE => 'El servidor no pudo escribir el archivo temporal.',
            UPLOAD_ERR_EXTENSION => 'Una extensiÃ³n del servidor detuvo la carga.',
        ];
        throw new InvalidArgumentException($erroresCarga[$file['error']] ?? 'El servidor rechazÃ³ la carga.');
    }
    if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 20 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('Selecciona un archivo vÃ¡lido de hasta 20 MB.');
    $name = basename(str_replace(chr(92), '/', $file['name']));
    if ($name === '' || strlen($name) > 255 || preg_match('/[\x00-\x1F]/', $name) || str_starts_with($name, '.')) throw new InvalidArgumentException('Nombre de archivo no vÃ¡lido.');
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    // Extensiones documentales admitidas. Nunca aceptar scripts ejecutables.
    $allowed = [
        'pdf'=>['application/pdf'], 'xml'=>['application/xml','text/xml','text/plain'],
        'jpg'=>['image/jpeg'], 'jpeg'=>['image/jpeg'], 'png'=>['image/png'],
        'gif'=>['image/gif'], 'bmp'=>['image/bmp','image/x-ms-bmp'], 'svg'=>['image/svg+xml','text/xml','application/xml','text/plain'],
        'webp'=>['image/webp'], 'docx'=>['application/zip','application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'xlsx'=>['application/zip','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'xlsm'=>['application/zip','application/vnd.ms-excel.sheet.macroEnabled.12'],
        'doc'=>['application/msword','application/x-ole-storage','application/CDFV2'],
        'xls'=>['application/vnd.ms-excel','application/x-ole-storage','application/CDFV2'],
        'zip'=>['application/zip','application/x-zip-compressed'], 'rar'=>['application/vnd.rar','application/x-rar','application/x-rar-compressed'],
        '7z'=>['application/x-7z-compressed'], 'txt'=>['text/plain'], 'rtf'=>['application/rtf','text/rtf','text/plain'],
        'ndjson'=>['application/x-ndjson','application/json','text/plain'], 'json'=>['application/json','text/plain'],
        'db'=>['application/x-sqlite3','application/vnd.sqlite3','application/octet-stream'],
        'sqlite'=>['application/x-sqlite3','application/vnd.sqlite3','application/octet-stream'],
        'accdb'=>['application/vnd.ms-access','application/octet-stream'], 'ini'=>['text/plain','application/octet-stream'],
        'html'=>['text/html','text/plain'], 'htm'=>['text/html','text/plain'],
        'mp4'=>['video/mp4','application/mp4'], 'mov'=>['video/quicktime','video/mp4'], 'webm'=>['video/webm','audio/webm'],
        'avi'=>['video/x-msvideo','video/avi'], 'mp3'=>['audio/mpeg','audio/mp3'], 'ogg'=>['audio/ogg','application/ogg','video/ogg'],
        'opus'=>['audio/ogg','audio/opus','application/ogg'], 'wav'=>['audio/wav','audio/x-wav','audio/vnd.wave'],
        'm4a'=>['audio/mp4','audio/x-m4a','video/mp4'], 'aac'=>['audio/aac','audio/x-hx-aac-adts']
    ];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($allowed[$ext]) || !in_array($mime, $allowed[$ext], true))
        throw new InvalidArgumentException('Tipo de archivo no permitido o contenido incompatible.');
    $date = trim((string) ($_POST['fecha_documento'] ?? '')) ?: null;
    if ($date !== null && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]))) throw new InvalidArgumentException('Fecha no vÃ¡lida.');
    return [$file, $name, $mime, $date];
}
