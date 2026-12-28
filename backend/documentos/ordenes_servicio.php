<?php
declare(strict_types=1);
require_once __DIR__ . '/../ordenes_servicio/common.php';
require_once __DIR__ . '/orden_storage.php';
header('Cache-Control: no-store');
try {
    $db = auth_db();
    $id = filter_var($_GET['orden_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$id) throw new InvalidArgumentException('Orden no válida.');
    $order = os_get($db, $id);
    $action = (string)($_GET['accion'] ?? 'listar');
    if ($action === 'pdf_sellado') {
        require_once __DIR__ . '/versiones.php';
        $version=documentosVersionArchivo($db,'orden_servicio',$id);
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename*=UTF-8\'\''.rawurlencode($version['nombre_original']));
        readfile($version['path']); exit;
    }
    if ($action === 'cargar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        require_once __DIR__ . '/carga_comun.php';
        [$file, $name, $mime] = documentosValidarCarga();
        $dir = documentosCarpetaOrden($order);
        $bytes = file_get_contents($file['tmp_name']);
        if ($bytes === false) throw new RuntimeException('No se pudo leer el archivo.');
        $path = null;
        $db->begin_transaction();
        try {
            $path = documentosRegistrarOrden($db, $order, $dir, $name, $bytes, $mime, 'Adjuntos de servicio', (int)auth_current_user()['id']);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollback();
            if ($path && is_file($path)) unlink($path);
            throw $e;
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok'=>true]); exit;
    }
    if (in_array($action, ['listar','ver','pdf_sellado','firma'], true)) {
        // Incluye los documentos ligados a la orden y a sus informes, sin mover archivos.
        $stmt = $db->prepare("SELECT DISTINCT d.id,d.nombre_original,d.ruta_relativa,d.fecha_carga,d.tamano_bytes,d.mime_type,t.carpeta
            FROM documentos d JOIN documentos_relaciones r ON r.documento_id=d.id
            JOIN documentos_tipos t ON t.id=d.tipo_id
            WHERE ((r.tipo_registro='orden_servicio' AND r.registro_id=?)
                OR (r.tipo_registro='informe' AND r.registro_id IN
                    (SELECT id FROM informes_metrologicos WHERE orden_servicio_id=?)))
                AND d.empresa_id=? AND d.activo=1
            ORDER BY d.fecha_carga DESC,d.id DESC");
        $company = (int)$order['empresa_id'];
        $stmt->bind_param('iii',$id,$id,$company); $stmt->execute(); $res=$stmt->get_result(); $rows=[];
        while ($row=$res->fetch_assoc()) $rows[]=$row;
        $stmt->close();
        if ($action === 'listar') {
            $docs=[];
            foreach ($rows as $row) {
                if ($row['carpeta']==='Firmas') continue;
                $docs[]=['id'=>(int)$row['id'],'nombre'=>$row['nombre_original'],'fecha'=>substr($row['fecha_carga'],0,10),'bytes'=>(int)$row['tamano_bytes']];
            }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['documentos'=>$docs,'csrf'=>auth_csrf()], JSON_INVALID_UTF8_SUBSTITUTE); exit;
        }
        $key = $action === 'pdf_sellado' ? 'pdf' : (string)($_GET['id'] ?? '');
        $row=null;
        foreach ($rows as $item) {
            if ($action === 'pdf_sellado' && $item['carpeta']==='Ordenes de servicio' && $item['mime_type']==='application/pdf') { $row=$item; break; }
            if ($action === 'firma' && $item['carpeta']==='Firmas' && in_array($_GET['persona'] ?? '', ['cliente','tecnico'], true)
                && str_ends_with($item['nombre_original'], '_' . $_GET['persona'] . '.png')) { $row=$item; break; }
            if ($action === 'ver' && (string)$item['id']===$key && $item['carpeta']!=='Firmas') { $row=$item; break; }
        }
        if (!$row) throw new InvalidArgumentException('Documento no encontrado.');
        $root = documentosRaizPrivada();
        $path = realpath($root . DIRECTORY_SEPARATOR . $row['ruta_relativa']);
        $base = rtrim(str_replace(chr(92),'/', $root), '/') . '/';
        $normalized = $path ? str_replace(chr(92),'/', $path) : '';
        if (PHP_OS_FAMILY === 'Windows') { $base=strtolower($base); $normalized=strtolower($normalized); }
        if (!$path || !str_starts_with($normalized,$base) || !is_file($path)) throw new InvalidArgumentException('Archivo no disponible.');
        $inline = in_array($row['mime_type'], ['application/pdf','image/png','image/jpeg'], true);
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . ($inline ? $row['mime_type'] : 'application/octet-stream'));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($row['nombre_original']));
        readfile($path); exit;
    }
    throw new InvalidArgumentException('Acción no válida.');
} catch (Throwable $e) {
    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    header('Content-Type: application/json; charset=utf-8');
    if (!$e instanceof InvalidArgumentException) error_log('Documentos orden: ' . $e->getMessage());
    echo json_encode(['error'=>$e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo acceder a los documentos.']);
}
