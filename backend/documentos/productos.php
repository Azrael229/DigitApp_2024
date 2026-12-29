<?php
declare(strict_types=1);
require_once __DIR__ . '/../catalogo/common.php';
require_once __DIR__ . '/orden_storage.php';
require_once __DIR__ . '/carga_comun.php';
header('Cache-Control: no-store');
try {
    $user = auth_require_permission('productos');
    $db = auth_db();
    $id = filter_var($_GET['producto'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$id) throw new InvalidArgumentException('Producto no válido.');
    $item = catalogo_item($db, $id);
    if (!$item || $item['tipo'] !== 'producto') throw new InvalidArgumentException('Producto no encontrado.');
    $action = $_GET['accion'] ?? 'listar';
    if ($action === 'listar' || $action === 'archivo') {
        $rows = catalogo_rows($db, 'SELECT * FROM catalogo_producto_archivos WHERE producto_id=? ORDER BY es_principal DESC,creado_at DESC,id DESC', 'i', [$id]);
        if ($action === 'listar') {
            foreach ($rows as &$row) unset($row['ruta_relativa']);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['archivos'=>$rows,'csrf'=>auth_csrf()], JSON_INVALID_UTF8_SUBSTITUTE); exit;
        }
        $doc = (int)($_GET['id'] ?? 0);
        $row = null;
        foreach ($rows as $r) if ((int)$r['id'] === $doc) { $row = $r; break; }
        if (!$row) throw new InvalidArgumentException('Archivo no encontrado.');
        $root = documentosRaizPrivada();
        $path = realpath($root . '/' . $row['ruta_relativa']);
        $norm = static fn($p) => PHP_OS_FAMILY === 'Windows' ? strtolower(str_replace(chr(92), '/', $p)) : str_replace(chr(92), '/', $p);
        if (!$path || !str_starts_with($norm($path), rtrim($norm($root), '/') . '/') || !is_file($path)) throw new RuntimeException('Archivo no disponible.');
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . $row['mime_type']);
        header('Content-Disposition: ' . (isset($_GET['descargar']) ? 'attachment' : 'inline') . "; filename*=UTF-8''" . rawurlencode($row['nombre_original']));
        readfile($path); exit;
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($user['rol'] ?? '') !== 'administrador' || !auth_verify_csrf($_POST['csrf'] ?? null)) {
        throw new InvalidArgumentException('No tienes autorización para modificar archivos.');
    }
    if ($action === 'principal') {
        $doc = (int)($_POST['id'] ?? 0);
        $db->begin_transaction();
        $stmt = $db->prepare('SELECT id FROM catalogo_items_comerciales WHERE id=? FOR UPDATE');
        $stmt->bind_param('i',$id); $stmt->execute(); $stmt->close();
        $rows = catalogo_rows($db, "SELECT id FROM catalogo_producto_archivos WHERE producto_id=? AND id=? AND tipo='imagen'", 'ii', [$id,$doc]);
        if (!$rows) throw new InvalidArgumentException('Imagen no encontrada.');
        $stmt = $db->prepare("UPDATE catalogo_producto_archivos SET es_principal=(id=?) WHERE producto_id=? AND tipo='imagen'");
        $stmt->bind_param('ii',$doc,$id); $stmt->execute(); $stmt->close(); $db->commit();
    } elseif ($action === 'cargar') {
        [$file,$name,$mime] = documentosValidarCarga();
        $type = (string)($_POST['tipo'] ?? '');
        $folders = ['imagen'=>'IMAGENES','ficha_tecnica'=>'FICHAS_TECNICAS','brochure'=>'BROCHURES','catalogo'=>'CATALOGOS','otro'=>'OTROS_DOCUMENTOS'];
        if (!isset($folders[$type]) || ($type === 'imagen' ? !in_array($mime,['image/jpeg','image/png'],true) : $mime !== 'application/pdf')) {
            throw new InvalidArgumentException('Selecciona una imagen JPG/PNG o un documento PDF según su tipo.');
        }
        $root = documentosRaizPrivada();
        // Conserva la carpeta asociada al ID para no romper rutas de archivos existentes.
        $base = $root . '/PRODUCTOS';
        $prefix = sprintf('PRODUCTO_%06d', $id);
        $matches = array_values(array_filter(glob($base . '/' . $prefix . '*', GLOB_ONLYDIR) ?: [],
            static fn(string $path): bool => basename($path) === $prefix || str_starts_with(basename($path), $prefix . '_')));
        if (count($matches) > 1) throw new RuntimeException('Hay varias carpetas para este producto.');
        $part = static function (?string $value): string {
            $value = trim((string)$value);
            $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
            return trim((string)preg_replace('/[^A-Za-z0-9]+/', '_', $ascii === false ? $value : $ascii), '_');
        };
        $suffix = array_filter([$part($item['marca'] ?? null), $part($item['modelo'] ?? null)], static fn($v) => $v !== '');
        $folder = $matches[0] ?? $base . '/' . $prefix . ($suffix ? '_' . implode('_', $suffix) : '');
        $dir = $folder . '/' . $folders[$type];
        foreach ($folders as $subfolder) documentosPrepararDirectorio($folder . '/' . $subfolder);
        $path = $dir . '/' . bin2hex(random_bytes(16)) . '.' . strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!move_uploaded_file($file['tmp_name'],$path)) throw new RuntimeException('No se pudo guardar el archivo.');
        try {
            $db->begin_transaction();
            $stmt = $db->prepare('SELECT id FROM catalogo_items_comerciales WHERE id=? FOR UPDATE');
            $stmt->bind_param('i',$id); $stmt->execute(); $stmt->close();
            $principal = $type === 'imagen' && !catalogo_rows($db, "SELECT id FROM catalogo_producto_archivos WHERE producto_id=? AND tipo='imagen' AND es_principal=1", 'i', [$id]) ? 1 : 0;
            $relative = str_replace(chr(92),'/',substr(realpath($path),strlen($root)+1));
            $size = filesize($path); $uid = (int)$user['id'];
            $stmt = $db->prepare('INSERT INTO catalogo_producto_archivos (producto_id,tipo,nombre_original,ruta_relativa,mime_type,tamano_bytes,es_principal,usuario_id) VALUES (?,?,?,?,?,?,?,?)');
            $stmt->bind_param('issssiii',$id,$type,$name,$relative,$mime,$size,$principal,$uid);
            $stmt->execute(); $stmt->close(); $db->commit();
        } catch (Throwable $e) { $db->rollback(); if (is_file($path)) unlink($path); throw $e; }
    } else throw new InvalidArgumentException('Acción no válida.');
    header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok'=>true]);
} catch (Throwable $e) {
    if (isset($db)) { try { $db->rollback(); } catch (Throwable $ignored) {} }
    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    if (!$e instanceof InvalidArgumentException) error_log('Archivos producto: ' . $e->getMessage());
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error'=>$e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo acceder al almacenamiento del producto.']);
}
