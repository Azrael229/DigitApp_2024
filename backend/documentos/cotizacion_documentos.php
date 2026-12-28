<?php
declare(strict_types=1);
require_once __DIR__ . '/../auth/bootstrap.php';
require_once __DIR__ . '/../cotizaciones/common.php';
require_once __DIR__ . '/cotizacion_pdf.php';
require_once __DIR__ . '/orden_storage.php';
$user = auth_require_permission('comercial');
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');
$path = null;
try {
    $id = filter_var($_GET['cotizacion_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$id) throw new InvalidArgumentException('Cotización no válida.');
    $db = auth_db();
    $quote = cotizacionDetalle($db, $id);
    if (!$quote) throw new InvalidArgumentException('Cotización no encontrada.');
    $action = $_GET['accion'] ?? 'listar';
    if ($action === 'ver' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $documentId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$documentId) throw new InvalidArgumentException('Documento no válido.');
        $company = (int)$quote['empresa_id'];
        $stmt = $db->prepare("SELECT d.ruta_relativa,d.nombre_original FROM documentos d
            JOIN documentos_relaciones r ON r.documento_id=d.id
            WHERE d.id=? AND r.tipo_registro='cotizacion' AND r.registro_id=? AND d.empresa_id=?
            AND d.activo=1 AND d.mime_type='application/pdf'");
        $stmt->bind_param('iii', $documentId, $id, $company); $stmt->execute();
        $doc = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$doc) throw new InvalidArgumentException('Documento no encontrado.');
        $root = documentosRaizPrivada();
        $path = realpath($root . '/' . $doc['ruta_relativa']);
        $norm = static fn(string $p): string => PHP_OS_FAMILY === 'Windows' ? strtolower(str_replace(chr(92), '/', $p)) : str_replace(chr(92), '/', $p);
        if (!$path || !str_starts_with($norm($path), rtrim($norm($root), '/') . '/') || !is_file($path)) throw new InvalidArgumentException('Archivo no disponible.');
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: application/pdf');
        header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($doc['nombre_original']));
        readfile($path); exit;
    }
    if ($action === 'listar' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $db->prepare("SELECT d.id,d.nombre_original,d.fecha_carga,d.tamano_bytes
            FROM documentos d JOIN documentos_relaciones r ON r.documento_id=d.id
            WHERE r.tipo_registro='cotizacion' AND r.registro_id=? AND d.empresa_id=? AND d.activo=1 AND d.mime_type='application/pdf'
            ORDER BY d.id DESC");
        $company = (int)$quote['empresa_id'];
        $stmt->bind_param('ii', $id, $company); $stmt->execute();
        $docs = [];
        foreach ($stmt->get_result() as $row) {
            $row['nombre'] = $row['nombre_original']; $row['fecha'] = substr($row['fecha_carga'], 0, 10);
            $row['bytes'] = (int)$row['tamano_bytes']; $docs[] = $row;
        }
        echo json_encode(['documentos'=>$docs, 'csrf'=>auth_csrf()], JSON_INVALID_UTF8_SUBSTITUTE); exit;
    }
    if ($action !== 'cargar' || $_SERVER['REQUEST_METHOD'] !== 'POST') throw new InvalidArgumentException('Acción no válida.');
    require_once __DIR__ . '/carga_comun.php';
    [$file, $name, $mime] = documentosValidarCarga();
    if ($mime !== 'application/pdf' || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'pdf') {
        throw new InvalidArgumentException('Selecciona un archivo PDF.');
    }
    $company = (int)$quote['empresa_id'];
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$quote['cot_fecha']);
    if (!$date || $date->format('Y-m-d') !== $quote['cot_fecha'] || !$company) throw new InvalidArgumentException('La cotización requiere empresa y fecha válidas.');
    documentosCrearCarpetaEmpresa($company, (string)$quote['empresa_actual']);
    $root = documentosRaizPrivada();
    $matches = glob($root . '/CLIENTES/' . sprintf('%06d_', $company) . '*', GLOB_ONLYDIR) ?: [];
    if (count($matches) !== 1 || is_link($matches[0])) throw new RuntimeException('Carpeta de empresa no disponible.');
    $months = [1=>'ENERO','FEBRERO','MARZO','ABRIL','MAYO','JUNIO','JULIO','AGOSTO','SEPTIEMBRE','OCTUBRE','NOVIEMBRE','DICIEMBRE'];
    $dir = $matches[0] . '/' . $date->format('Y') . '/' . $date->format('m') . '_' . $months[(int)$date->format('n')] . '/COTIZACIONES';
    documentosPrepararDirectorio($dir);
    $target = $dir . '/' . $name;
    $out = @fopen($target, 'xb');
    if (!$out) throw new InvalidArgumentException('No se pudo crear el archivo. Puede que ya exista con ese nombre.');
    $path = $target;
    try {
        $in = fopen($file['tmp_name'], 'rb');
        if (!$in) throw new RuntimeException('No se pudo leer el archivo.');
        try {
            if (stream_copy_to_stream($in, $out) !== (int)$file['size']) throw new RuntimeException('Carga incompleta.');
        } finally { fclose($in); }
    } finally { fclose($out); }
    $relative = str_replace(chr(92), '/', substr($target, strlen($root) + 1));
    $hash = hash_file('sha256', $target); $size = (int)$file['size']; $uid = (int)$user['id']; $type = 'Cotizaciones';
    $db->begin_transaction();
    try {
        $stmt = $db->prepare('INSERT INTO documentos_tipos (nombre,carpeta) VALUES (?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
        $stmt->bind_param('ss', $type, $type); $stmt->execute(); $stmt->close(); $typeId = (int)$db->insert_id;
        $stmt = $db->prepare('INSERT INTO documentos (empresa_id,tipo_id,nombre_original,ruta_relativa,mime_type,tamano_bytes,hash_sha256,usuario_id) VALUES (?,?,?,?,?,?,?,?)');
        $stmt->bind_param('iisssisi', $company, $typeId, $name, $relative, $mime, $size, $hash, $uid);
        $stmt->execute(); $doc = (int)$db->insert_id; $stmt->close();
        $stmt = $db->prepare("INSERT INTO documentos_relaciones (documento_id,tipo_registro,registro_id) VALUES (?,'cotizacion',?)");
        $stmt->bind_param('ii', $doc, $id); $stmt->execute(); $stmt->close(); $db->commit();
    } catch (Throwable $e) { $db->rollback(); throw $e; }
    $path = null;
    echo json_encode(['ok'=>true]);
} catch (Throwable $e) {
    if ($path && is_file($path)) unlink($path);
    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    if (!$e instanceof InvalidArgumentException) error_log('Documentos cotización: ' . $e->getMessage());
    echo json_encode(['error'=>$e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo guardar el documento. Contacta al administrador.'], JSON_INVALID_UTF8_SUBSTITUTE);
}
