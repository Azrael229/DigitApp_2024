<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth/bootstrap.php';
require_once __DIR__ . '/carpetas_empresa.php';
$user = auth_require_permission('clientes');
header('Cache-Control: no-store');

try {
    $db = auth_db();
    $id = filter_var($_GET['empresa_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id) throw new InvalidArgumentException('Empresa no válida.');
    $stmt = $db->prepare('SELECT empresa FROM empresas WHERE id_e=?');
    $stmt->bind_param('i', $id); $stmt->execute();
    $empresa = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$empresa) throw new InvalidArgumentException('Empresa no encontrada.');
    $root = documentosRaizPrivada();
    $matches = glob($root . DIRECTORY_SEPARATOR . 'CLIENTES' . DIRECTORY_SEPARATOR . sprintf('%06d_', $id) . '*', GLOB_ONLYDIR) ?: [];
    if (count($matches) > 1) throw new RuntimeException('Hay varias carpetas para esta empresa.');
    if ($matches && is_link($matches[0])) throw new RuntimeException('Carpeta de empresa no válida.');
    $dir = ($matches[0] ?? '') . DIRECTORY_SEPARATOR . 'ADMINISTRATIVOS';
    if (!$matches) $dir = '';
    $action = $_GET['accion'] ?? 'listar';
    if ($action === 'listar') {
        $rows = [];
        if ($dir !== '' && is_dir($dir) && !is_link($dir)) {
            $stmt = $db->prepare('SELECT id, ruta_relativa, fecha_carga FROM documentos WHERE empresa_id=? AND activo=1');
            $stmt->bind_param('i', $id); $stmt->execute();
            $result = $stmt->get_result(); $dates = [];
            while ($row = $result->fetch_assoc()) $dates[basename($row['ruta_relativa'])] = $row;
            $stmt->close();
            foreach (new DirectoryIterator($dir) as $file) {
                if ($file->isDot() || $file->isLink() || !$file->isFile() || str_starts_with($file->getFilename(), '.')) continue;
                $metadata = $dates[$file->getFilename()] ?? null;
                $rows[] = ['nombre' => $file->getFilename(), 'fecha' => $metadata ? substr($metadata['fecha_carga'], 0, 10) : null,
                    'bytes' => $file->getSize(), 'orden_fecha' => $metadata['fecha_carga'] ?? '', 'orden_id' => (int) ($metadata['id'] ?? 0)];
            }
            // Las cargas recientes van primero; los archivos sin registro quedan al final.
            usort($rows, static fn(array $a, array $b): int =>
                strcmp($b['orden_fecha'], $a['orden_fecha']) ?: ($b['orden_id'] <=> $a['orden_id']) ?: strnatcasecmp($a['nombre'], $b['nombre']));
            foreach ($rows as &$row) unset($row['orden_fecha'], $row['orden_id']);
            unset($row);
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['documentos' => $rows, 'csrf' => auth_csrf()], JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
    if ($action === 'ver') {
        $name = (string) ($_GET['nombre'] ?? '');
        if ($dir === '' || $name === '' || basename($name) !== $name || str_contains($name, chr(92)) || str_starts_with($name, '.')) throw new InvalidArgumentException('Archivo no válido.');
        $path = $dir . DIRECTORY_SEPARATOR . $name;
        if (!is_file($path) || is_link($path) || is_link($dir)) throw new InvalidArgumentException('Archivo no encontrado.');
        $realPath = realpath($path);
        $realDir = realpath($dir);
        if (!$realPath || !$realDir || dirname($realPath) !== $realDir || is_link($matches[0])) throw new InvalidArgumentException('Archivo no válido.');
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
        $inline = in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true);
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . ($inline ? $mime : 'application/octet-stream'));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($name));
        readfile($path); exit;
    }
    if ($action !== 'cargar' || $_SERVER['REQUEST_METHOD'] !== 'POST') throw new InvalidArgumentException('Solicitud de carga no válida.');
    $file = $_FILES['archivo'] ?? null;
    if (!$file) throw new InvalidArgumentException('El servidor no recibió el archivo. Revisa el límite de tamaño de carga.');
    if (!auth_verify_csrf($_POST['csrf'] ?? null)) throw new InvalidArgumentException('La sesión de carga venció o no pudo validarse. Recarga la página e intenta nuevamente.');
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $erroresCarga = [
            UPLOAD_ERR_INI_SIZE => 'El archivo supera el límite de carga del servidor.',
            UPLOAD_ERR_FORM_SIZE => 'El archivo supera el límite permitido.',
            UPLOAD_ERR_PARTIAL => 'La carga se interrumpió. Intenta nuevamente.',
            UPLOAD_ERR_NO_FILE => 'No se recibió ningún archivo.',
            UPLOAD_ERR_NO_TMP_DIR => 'El servidor no tiene carpeta temporal de carga.',
            UPLOAD_ERR_CANT_WRITE => 'El servidor no pudo escribir el archivo temporal.',
            UPLOAD_ERR_EXTENSION => 'Una extensión del servidor detuvo la carga.',
        ];
        throw new InvalidArgumentException($erroresCarga[$file['error']] ?? 'El servidor rechazó la carga.');
    }
    if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 20 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('Selecciona un archivo válido de hasta 20 MB.');
    $name = basename(str_replace(chr(92), '/', $file['name']));
    if ($name === '' || strlen($name) > 255 || preg_match('/[\x00-\x1F]/', $name) || str_starts_with($name, '.')) throw new InvalidArgumentException('Nombre de archivo no válido.');
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $allowed = ['pdf' => ['application/pdf'], 'xml' => ['application/xml','text/xml'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'docx' => ['application/zip','application/vnd.openxmlformats-officedocument.wordprocessingml.document'], 'xlsx' => ['application/zip','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($allowed[$ext]) || !in_array($mime, $allowed[$ext], true)) throw new InvalidArgumentException('Tipo de archivo no permitido.');
    $date = trim((string) ($_POST['fecha_documento'] ?? '')) ?: null;
    if ($date !== null && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]))) throw new InvalidArgumentException('Fecha no válida.');
    if ($dir === '') {
        documentosCrearCarpetaEmpresa($id, (string) $empresa['empresa']);
        $matches = glob($root . DIRECTORY_SEPARATOR . 'CLIENTES' . DIRECTORY_SEPARATOR . sprintf('%06d_', $id) . '*', GLOB_ONLYDIR) ?: [];
        if (count($matches) !== 1) throw new RuntimeException('No se encontró la carpeta de empresa.');
        $dir = $matches[0] . DIRECTORY_SEPARATOR . 'ADMINISTRATIVOS';
    }
    if (is_link($dir) || (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir))) throw new RuntimeException('No se pudo preparar la carpeta.');
    $realDir = realpath($dir);
    $realRoot = realpath($root . DIRECTORY_SEPARATOR . 'CLIENTES');
    $normalize = static fn(string $path): string => PHP_OS_FAMILY === 'Windows' ? strtolower(str_replace(chr(92), '/', $path)) : $path;
    if (!$realDir || !$realRoot || !str_starts_with($normalize($realDir) . '/', rtrim($normalize($realRoot), '/') . '/')) {
        throw new RuntimeException('La carpeta no pertenece al almacenamiento privado.');
    }
    $target = $dir . DIRECTORY_SEPARATOR . $name;
    if (file_exists($target)) throw new InvalidArgumentException('Ya existe un archivo con ese nombre.');
    $relative = 'CLIENTES/' . basename(dirname($dir)) . '/ADMINISTRATIVOS/' . $name;
    $hash = hash_file('sha256', $file['tmp_name']);
    $db->begin_transaction();
    $moved = false;
    try {
        $db->query("INSERT INTO documentos_tipos (nombre, carpeta) VALUES ('Administrativos','ADMINISTRATIVOS') ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)");
        $type = (int) $db->insert_id;
        if (!move_uploaded_file($file['tmp_name'], $target)) throw new RuntimeException('No se pudo guardar el archivo.');
        $moved = true;
        $size = (int) $file['size']; $uid = (int) $user['id'];
        $stmt = $db->prepare('INSERT INTO documentos (empresa_id,tipo_id,nombre_original,ruta_relativa,fecha_documento,mime_type,tamano_bytes,hash_sha256,usuario_id) VALUES (?,?,?,?,?,?,?,?,?)');
        $stmt->bind_param('iissssisi', $id, $type, $name, $relative, $date, $mime, $size, $hash, $uid);
        $stmt->execute(); $stmt->close(); $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        if ($moved && is_file($target)) unlink($target);
        throw $e;
    }
    header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    header('Content-Type: application/json; charset=utf-8');
    if (!$e instanceof InvalidArgumentException) {
        error_log('Documentos administrativos: ' . $e->getMessage());
    }
    $mensaje = $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo acceder al almacenamiento o guardar el registro del documento. Contacta al administrador.';
    echo json_encode(['error' => $mensaje], JSON_INVALID_UTF8_SUBSTITUTE);
}
