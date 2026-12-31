<?php
declare(strict_types=1);
require_once __DIR__ . '/../oportunidades/common.php';
require_once __DIR__ . '/orden_storage.php';
require_once __DIR__ . '/carga_comun.php';
header('Cache-Control: no-store');
try {
    $db = auth_db();
    $id = op_id($_GET['oportunidad_id'] ?? null);
    $op = op_get($db, $id);
    $company = (int)$op['empresa_id'];
    $action = (string)($_GET['accion'] ?? 'listar');
    if ($action === 'listar' || $action === 'ver') {
        $rows = op_rows($db, "SELECT d.id,d.nombre_original,d.ruta_relativa,d.fecha_carga,d.tamano_bytes,d.mime_type
            FROM documentos d JOIN documentos_relaciones r ON r.documento_id=d.id
            WHERE r.tipo_registro='oportunidad' AND r.registro_id=? AND d.empresa_id=? AND d.activo=1
            ORDER BY d.fecha_carga DESC,d.id DESC", 'ii', [$id,$company]);
        if ($action === 'listar') {
            $docs = array_map(static fn($r) => ['id'=>(int)$r['id'],'nombre'=>$r['nombre_original'],
                'fecha'=>substr($r['fecha_carga'],0,10),'bytes'=>(int)$r['tamano_bytes'],'mime'=>$r['mime_type']], $rows);
            header('Content-Type: application/json; charset=utf-8');
            $root = documentosRaizPrivada();
            $matches = glob($root . '/CLIENTES/' . sprintf('%06d_', $company) . '*', GLOB_ONLYDIR) ?: [];
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$op['fecha']);
            $months = [1=>'ENERO','FEBRERO','MARZO','ABRIL','MAYO','JUNIO','JULIO','AGOSTO','SEPTIEMBRE','OCTUBRE','NOVIEMBRE','DICIEMBRE'];
            $route = count($matches) === 1 && $date ? 'CLIENTES/' . basename($matches[0]) . '/' . $date->format('Y') . '/' . $date->format('m') . '_' . $months[(int)$date->format('n')] . '/OPORTUNIDADES_COMERCIALES/OP_' . $id : '';
            echo json_encode(['documentos'=>$docs,'ruta'=>$route,'csrf'=>auth_csrf()], JSON_INVALID_UTF8_SUBSTITUTE); exit;
        }
        $docId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        $row = null;
        foreach ($rows as $item) if ((int)$item['id'] === $docId) { $row=$item; break; }
        if (!$row) throw new InvalidArgumentException('Documento no encontrado.');
        $root = documentosRaizPrivada();
        $path = realpath($root . '/' . $row['ruta_relativa']);
        $norm = static fn($p) => PHP_OS_FAMILY === 'Windows' ? strtolower(str_replace(chr(92), '/', $p)) : str_replace(chr(92), '/', $p);
        if (!$path || !str_starts_with($norm($path), rtrim($norm($root), '/') . '/') || !is_file($path))
            throw new InvalidArgumentException('Archivo no disponible.');
        $inline = in_array($row['mime_type'], ['image/jpeg','image/png','application/pdf','image/gif','video/mp4','video/webm','audio/mpeg','audio/ogg','audio/wav','audio/mp4'], true);
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . ($inline ? $row['mime_type'] : 'application/octet-stream'));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($row['nombre_original']));
        readfile($path); exit;
    }
    if ($action !== 'cargar' || $_SERVER['REQUEST_METHOD'] !== 'POST') throw new InvalidArgumentException('Acción no válida.');
    [$file,$name,$mime] = documentosValidarCarga();
    documentosCrearCarpetaEmpresa($company, (string)$op['empresa']);
    $root = documentosRaizPrivada();
    $matches = glob($root . '/CLIENTES/' . sprintf('%06d_', $company) . '*', GLOB_ONLYDIR) ?: [];
    if (count($matches) !== 1 || is_link($matches[0])) throw new RuntimeException('Carpeta de empresa no disponible.');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$op['fecha']);
    if (!$date) throw new RuntimeException('Fecha de oportunidad no válida.');
    $months = [1=>'ENERO','FEBRERO','MARZO','ABRIL','MAYO','JUNIO','JULIO','AGOSTO','SEPTIEMBRE','OCTUBRE','NOVIEMBRE','DICIEMBRE'];
    $dir = $matches[0] . '/' . $date->format('Y') . '/' . $date->format('m') . '_' . $months[(int)$date->format('n')]
        . '/OPORTUNIDADES_COMERCIALES/OP_' . $id;
    documentosPrepararDirectorio($dir);
    $bytes = file_get_contents($file['tmp_name']);
    if ($bytes === false) throw new RuntimeException('No se pudo leer el archivo.');
    $target = $dir . '/' . $name;
    $handle = @fopen($target, 'xb');
    if (!$handle) throw new InvalidArgumentException('El archivo ya existe o no se puede guardar.');
    $db->begin_transaction();
    try {
        try { if (fwrite($handle, $bytes) !== strlen($bytes)) throw new RuntimeException('No se pudo escribir el archivo.'); }
        finally { fclose($handle); }
        $type = 'Oportunidades comerciales'; $folder = 'OPORTUNIDADES_COMERCIALES';
        $stmt=$db->prepare('INSERT INTO documentos_tipos (nombre,carpeta) VALUES (?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
        $stmt->bind_param('ss',$type,$folder); $stmt->execute(); $stmt->close(); $typeId=(int)$db->insert_id;
        $relative=str_replace(chr(92),'/',substr(realpath($target),strlen($root)+1));
        $size=strlen($bytes); $hash=hash('sha256',$bytes); $user=(int)auth_current_user()['id'];
        $stmt=$db->prepare('INSERT INTO documentos (empresa_id,tipo_id,nombre_original,ruta_relativa,mime_type,tamano_bytes,hash_sha256,usuario_id) VALUES (?,?,?,?,?,?,?,?)');
        $stmt->bind_param('iisssisi',$company,$typeId,$name,$relative,$mime,$size,$hash,$user);
        $stmt->execute(); $doc=(int)$db->insert_id; $stmt->close();
        $stmt=$db->prepare("INSERT INTO documentos_relaciones (documento_id,tipo_registro,registro_id) VALUES (?,'oportunidad',?)");
        $stmt->bind_param('ii',$doc,$id); $stmt->execute(); $stmt->close();
        $db->commit();
    } catch (Throwable $e) { $db->rollback(); if (is_file($target)) unlink($target); throw $e; }
    header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok'=>true]);
} catch (Throwable $e) {
    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    header('Content-Type: application/json; charset=utf-8');
    if (!$e instanceof InvalidArgumentException) error_log('Documentos oportunidad: ' . $e->getMessage());
    echo json_encode(['error'=>$e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo acceder al almacenamiento documental.'], JSON_INVALID_UTF8_SUBSTITUTE);
}
