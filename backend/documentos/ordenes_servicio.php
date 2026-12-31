<?php
declare(strict_types=1);
require_once __DIR__ . '/../ordenes_servicio/common.php';
require_once __DIR__ . '/orden_fisicos.php';
require_once __DIR__ . '/versiones.php';
require_once __DIR__ . '/carga_comun.php';
header('Cache-Control: no-store');
try {
    auth_require_permission('operacion');
    $db = auth_db();
    $id = filter_var($_GET['orden_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$id) throw new InvalidArgumentException('Orden no vÃ¡lida.');
    $order = os_get($db, $id);
    $action = (string)($_GET['accion'] ?? 'listar');
    if ($action === 'pdf_sellado') {
        $dir = documentosCarpetaOrden($order);
        try { $path = documentosArchivoOrden($dir, preg_replace('/[^A-Za-z0-9_-]/', '_', (string)$order['numero_servicio']) . '.pdf'); }
        catch (InvalidArgumentException $e) { $path = documentosVersionArchivo($db,'orden_servicio',$id)['path']; }
        header('Content-Type: application/pdf');
        header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode(basename($path)));
        readfile($path); exit;
    }
    if ($action === 'firma') {
        $persona = (string)($_GET['persona'] ?? '');
        if (!in_array($persona,['cliente','tecnico'],true)) throw new InvalidArgumentException('Firma no vÃ¡lida.');
        $dir = documentosCarpetaOrden($order);
        $path = documentosArchivoOrden($dir, preg_replace('/[^A-Za-z0-9_-]/', '_', (string)$order['numero_servicio']) . '_' . $persona . '.png');
        header('Content-Type: image/png'); readfile($path); exit;
    }
    if ($action === 'listar') {
        $dir = documentosCarpetaOrden($order);
        $rows = documentosListarOrden($dir);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['documentos'=>$rows,'ruta'=>str_replace(chr(92),'/',substr($dir,strlen(documentosRaizPrivada())+1)),'csrf'=>auth_csrf()], JSON_INVALID_UTF8_SUBSTITUTE); exit;
    }
    if ($action === 'ver') {
        $dir = documentosCarpetaOrden($order);
        $name = (string)($_GET['nombre'] ?? '');
        if (preg_match('/_(cliente|tecnico)\.png$/i', $name)) throw new InvalidArgumentException('Firma no disponible en esta sección.');
        $path = documentosArchivoOrden($dir,$name);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $inline = in_array($mime,['application/pdf','image/png','image/jpeg','image/gif','video/mp4','video/webm','audio/mpeg','audio/ogg','audio/wav','audio/mp4'],true);
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . ($inline ? $mime : 'application/octet-stream'));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($name));
        readfile($path); exit;
    }
    if ($action === 'borrar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if ((auth_current_user()['rol'] ?? '') !== 'administrador' || !auth_verify_csrf($_POST['csrf'] ?? null)
            || ($_POST['confirmacion'] ?? '') !== 'borrar') throw new InvalidArgumentException('Confirmación no válida.');
        $name = (string)($_POST['nombre'] ?? '');
        $dir = documentosCarpetaOrden($order);
        if (preg_match('/_(cliente|tecnico)\.png$/i', $name) || ($order['sellada'] && $name === $order['numero_servicio'] . '.pdf'))
            throw new InvalidArgumentException('El documento de aceptación debe conservarse.');
        $path = documentosArchivoOrden($dir, $name);
        if (!unlink($path)) throw new RuntimeException('No se pudo eliminar.');
        header('Content-Type: application/json'); echo json_encode(['ok'=>true]); exit;
    }
    if ($action === 'cargar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        [$file,$name] = documentosValidarCarga();
        if (preg_match('/_(cliente|tecnico)\.png$/i', $name)) throw new InvalidArgumentException('Nombre reservado para firmas.');
        $dir = documentosCarpetaOrden($order);
        documentosGuardarFisico($dir,$name,$file['tmp_name']);
        header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok'=>true]); exit;
    }
    throw new InvalidArgumentException('AcciÃ³n no vÃ¡lida.');
} catch (Throwable $e) {
    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    header('Content-Type: application/json; charset=utf-8');
    if (!$e instanceof InvalidArgumentException) error_log('Documentos orden: ' . $e->getMessage());
    echo json_encode(['error'=>$e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo acceder al almacenamiento.']);
}
