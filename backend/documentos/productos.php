<?php

declare(strict_types=1);

require_once __DIR__ . '/../catalogo/common.php';

require_once __DIR__ . '/orden_fisicos.php';

require_once __DIR__ . '/carga_comun.php';

header('Cache-Control: no-store');

try {

    $user = auth_require_permission('productos');

    $db = auth_db();

    $id = filter_var($_GET['producto'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);

    if (!$id) throw new InvalidArgumentException('Producto no vÃ¡lido.');

    $item = catalogo_item($db, $id);

    if (!$item || $item['tipo'] !== 'producto') throw new InvalidArgumentException('Producto no encontrado.');

    $action = $_GET['accion'] ?? 'listar';

    if ($action === 'principal_imagen') {
        $row = catalogo_rows($db, "SELECT ruta_relativa,mime_type FROM catalogo_producto_archivos WHERE producto_id=? AND tipo='imagen' AND es_principal=1 LIMIT 1", 'i', [$id])[0] ?? null;
        if (!$row) throw new InvalidArgumentException('El producto no tiene imagen principal.');
        $root = documentosRaizPrivada(); $path = realpath($root . '/' . $row['ruta_relativa']);
        $norm = static fn($p) => PHP_OS_FAMILY === 'Windows' ? strtolower(str_replace(chr(92),'/', $p)) : str_replace(chr(92),'/', $p);
        if (!$path || !str_starts_with($norm($path),rtrim($norm($root),'/').'/') || !is_file($path)) throw new InvalidArgumentException('Imagen no disponible.');
        header('Content-Type: ' . $row['mime_type']); readfile($path); exit;
    }
    if ($action === 'listar' || $action === 'archivo') {

        $rows = catalogo_rows($db, 'SELECT * FROM catalogo_producto_archivos WHERE producto_id=? ORDER BY es_principal DESC,creado_at DESC,id DESC', 'i', [$id]);

        if ($action === 'listar') {
            $root=documentosRaizPrivada(); $prefix=sprintf('PRODUCTO_%06d',$id);
            $matches=array_values(array_filter(glob($root.'/PRODUCTOS/'.$prefix.'*',GLOB_ONLYDIR) ?: [],
                static fn($p)=>basename($p)===$prefix || str_starts_with(basename($p),$prefix.'_')));
            if (count($matches)>1) throw new RuntimeException('Carpetas ambiguas.');
            $files=[];
            foreach (['IMAGENES'=>'imagen','FICHAS_TECNICAS'=>'ficha_tecnica','COTIZACIONES_PROVEEDORES'=>'cotizacion','DOCUMENTOS_ADICIONALES'=>'otro'] as $folder=>$type) {
                if (!$matches) continue;
                documentosPrepararDirectorio($matches[0].'/'.$folder);
                foreach (documentosListarOrden($matches[0].'/'.$folder) as $file) {
                    $relative=$file['ruta'].'/'.$file['nombre']; $existing=null;
                    foreach ($rows as $row) if (str_replace(chr(92),'/', $row['ruta_relativa'])===$relative) { $existing=$row; break; }
                    $files[]=['id'=>$existing['id'] ?? 0,'nombre_original'=>$file['nombre'],'ruta_relativa'=>$relative,
                        'tipo'=>$type,'es_principal'=>$existing['es_principal'] ?? 0,'mime_type'=>$file['mime']];
                }
            }
            header('Content-Type: application/json');
            echo json_encode(['archivos'=>$files,'ruta'=>count($matches) === 1 ? 'PRODUCTOS/' . basename($matches[0]) : '', 'csrf'=>auth_csrf()],JSON_INVALID_UTF8_SUBSTITUTE); exit;
        }
        if (isset($_GET['ruta'])) {
            $relative=(string)$_GET['ruta'];
            $parts=explode('/',str_replace(chr(92),'/', $relative)); $prefix=sprintf('PRODUCTO_%06d',$id);
            if (count($parts)!==4 || $parts[0]!=='PRODUCTOS' || !($parts[1]===$prefix || str_starts_with($parts[1],$prefix.'_')) ||
                !in_array($parts[2],['IMAGENES','FICHAS_TECNICAS','COTIZACIONES_PROVEEDORES','DOCUMENTOS_ADICIONALES'],true))
                throw new InvalidArgumentException('Ruta no válida.');
            $path=documentosArchivoOrden(documentosRaizPrivada().'/'.$parts[0].'/'.$parts[1].'/'.$parts[2],$parts[3]);
            $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
            header('X-Content-Type-Options: nosniff');
            header('Content-Type: '.$mime);
            $inline = in_array($mime, ['application/pdf','image/png','image/jpeg','image/gif','video/mp4','audio/mpeg'], true);
            header('Content-Disposition: '.(isset($_GET['descargar']) || !$inline ? 'attachment' : 'inline')."; filename*=UTF-8''".rawurlencode($parts[3]));
            readfile($path); exit;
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

        throw new InvalidArgumentException('No tienes autorizaciÃ³n para modificar archivos.');

    }

    if ($action === 'eliminar_fisico') {
        if (($_POST['confirmacion'] ?? '')!=='borrar') throw new InvalidArgumentException('Confirmación no válida.');
        $parts=explode('/',str_replace(chr(92),'/',(string)($_POST['ruta'] ?? ''))); $prefix=sprintf('PRODUCTO_%06d',$id);
        if (count($parts)!==4 || $parts[0]!=='PRODUCTOS' || !($parts[1]===$prefix || str_starts_with($parts[1],$prefix.'_')) ||
            !in_array($parts[2],['IMAGENES','FICHAS_TECNICAS','COTIZACIONES_PROVEEDORES','DOCUMENTOS_ADICIONALES'],true))
            throw new InvalidArgumentException('Ruta no válida.');
        $path=documentosArchivoOrden(documentosRaizPrivada().'/'.$parts[0].'/'.$parts[1].'/'.$parts[2],$parts[3]);
        $relative=implode('/',$parts);
        if (catalogo_rows($db,'SELECT id FROM catalogo_producto_archivos WHERE producto_id=? AND ruta_relativa=?','is',[$id,$relative]))
            throw new InvalidArgumentException('Usa la acción del archivo registrado.');
        if (!unlink($path)) throw new RuntimeException('No se pudo eliminar el archivo.');
        header('Content-Type: application/json'); echo json_encode(['ok'=>true]); exit;
    }
    if ($action === 'principal_fisica') {
        $relative=(string)($_POST['ruta'] ?? '');
        $parts=explode('/',str_replace(chr(92),'/', $relative)); $prefix=sprintf('PRODUCTO_%06d',$id);
        if (count($parts)!==4 || $parts[0]!=='PRODUCTOS' || !($parts[1]===$prefix || str_starts_with($parts[1],$prefix.'_')) || $parts[2]!=='IMAGENES')
            throw new InvalidArgumentException('Imagen no válida.');
        $root=documentosRaizPrivada(); $path=documentosArchivoOrden($root.'/'.$parts[0].'/'.$parts[1].'/IMAGENES',$parts[3]);
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!in_array($mime,['image/png','image/jpeg'],true)) throw new InvalidArgumentException('Imagen no válida.');
        $db->begin_transaction();
        $stmt=$db->prepare('SELECT id FROM catalogo_items_comerciales WHERE id=? FOR UPDATE');
        $stmt->bind_param('i',$id); $stmt->execute(); $stmt->close();
        $stmt=$db->prepare("UPDATE catalogo_producto_archivos SET es_principal=0 WHERE producto_id=? AND tipo='imagen'");
        $stmt->bind_param('i',$id); $stmt->execute(); $stmt->close();
        $existing=catalogo_rows($db,'SELECT id FROM catalogo_producto_archivos WHERE producto_id=? AND ruta_relativa=?','is',[$id,$relative]);
        if ($existing) {
            $doc=(int)$existing[0]['id']; $stmt=$db->prepare('UPDATE catalogo_producto_archivos SET es_principal=1 WHERE id=?');
            $stmt->bind_param('i',$doc); $stmt->execute(); $stmt->close();
        } else {
            $name=$parts[3]; $size=filesize($path); $uid=(int)$user['id'];
            $stmt=$db->prepare("INSERT INTO catalogo_producto_archivos (producto_id,tipo,nombre_original,ruta_relativa,mime_type,tamano_bytes,es_principal,usuario_id) VALUES (?,'imagen',?,?,?,?,1,?)");
            $stmt->bind_param('isssii',$id,$name,$relative,$mime,$size,$uid); $stmt->execute(); $stmt->close();
        }
        $db->commit(); header('Content-Type: application/json'); echo json_encode(['ok'=>true]); exit;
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

    } elseif ($action === 'eliminar') {

        if (($_POST['confirmacion'] ?? '') !== 'borrar') throw new InvalidArgumentException('Confirmación no válida.');

        $doc = (int)($_POST['id'] ?? 0);

        $db->begin_transaction();

        $rows = catalogo_rows($db, 'SELECT * FROM catalogo_producto_archivos WHERE producto_id=? AND id=? FOR UPDATE', 'ii', [$id,$doc]);

        if (!$rows) throw new InvalidArgumentException('Archivo no encontrado.');

        $root = documentosRaizPrivada();

        $original = realpath($root . '/' . $rows[0]['ruta_relativa']);

        $norm = static fn($p) => PHP_OS_FAMILY === 'Windows' ? strtolower(str_replace(chr(92), '/', $p)) : str_replace(chr(92), '/', $p);

        if (!$original || !str_starts_with($norm($original), rtrim($norm($root), '/') . '/') || !is_file($original)) throw new RuntimeException('Archivo no disponible.');

        $staged = $original . '.delete-' . bin2hex(random_bytes(12));

        if (!rename($original, $staged)) throw new RuntimeException('No se pudo retirar el archivo.');

        try {

            $stmt = $db->prepare('DELETE FROM catalogo_producto_archivos WHERE producto_id=? AND id=?');

            $stmt->bind_param('ii',$id,$doc); $stmt->execute(); $stmt->close();

            if ($rows[0]['tipo'] === 'imagen' && (int)$rows[0]['es_principal'] === 1) {

                $stmt = $db->prepare("UPDATE catalogo_producto_archivos SET es_principal=1 WHERE producto_id=? AND tipo='imagen' ORDER BY id LIMIT 1");

                $stmt->bind_param('i',$id); $stmt->execute(); $stmt->close();

            }

            $db->commit();

        } catch (Throwable $e) {

            $db->rollback();

            if (!rename($staged, $original)) error_log('No se pudo restaurar un archivo de producto.');

            throw $e;

        }

        if (!unlink($staged)) error_log('No se pudo retirar el archivo temporal de producto.');

    } elseif ($action === 'cargar') {

        [$file,$name,$mime] = documentosValidarCarga(true);

        $type = (string)($_POST['tipo'] ?? '');

        $folders = ['imagen'=>'IMAGENES','ficha_tecnica'=>'FICHAS_TECNICAS','cotizacion'=>'COTIZACIONES_PROVEEDORES','otro'=>'DOCUMENTOS_ADICIONALES','brochure'=>'DOCUMENTOS_ADICIONALES','catalogo'=>'DOCUMENTOS_ADICIONALES'];

        if (!isset($folders[$type]) || ($type === 'imagen' && !in_array($mime,['image/jpeg','image/png','image/bmp','image/x-ms-bmp'],true)))
            throw new InvalidArgumentException('Selecciona una carpeta v�lida; la carpeta de im�genes requiere JPG, PNG o BMP.');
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

        $bmp = in_array($mime, ['image/bmp','image/x-ms-bmp'], true);

        $path = $dir . '/' . ($bmp ? pathinfo($name, PATHINFO_FILENAME) . '.png' : $name);
        if (file_exists($path)) throw new InvalidArgumentException('Ya existe un archivo con ese nombre.');

        if ($bmp) {

            $png = productoBmpAPng($file['tmp_name']);

            if (file_put_contents($path, $png, LOCK_EX) === false) throw new RuntimeException('No se pudo guardar la imagen.');

            $mime = 'image/png';

        } elseif (!move_uploaded_file($file['tmp_name'],$path)) throw new RuntimeException('No se pudo guardar el archivo.');

        try {

            $db->begin_transaction();

            $stmt = $db->prepare('SELECT id FROM catalogo_items_comerciales WHERE id=? FOR UPDATE');

            $stmt->bind_param('i',$id); $stmt->execute(); $stmt->close();

            $principal = $type === 'imagen' && !catalogo_rows($db, "SELECT id FROM catalogo_producto_archivos WHERE producto_id=? AND tipo='imagen' AND es_principal=1", 'i', [$id]) ? 1 : 0;

            $relative = str_replace(chr(92),'/',substr(realpath($path),strlen($root)+1));

            $size = filesize($path); $uid = (int)$user['id'];

            $stmt = $db->prepare('INSERT INTO catalogo_producto_archivos (producto_id,tipo,nombre_original,ruta_relativa,mime_type,tamano_bytes,es_principal,usuario_id) VALUES (?,?,?,?,?,?,?,?)');

            $storedType = $type;
            $stmt->bind_param('issssiii',$id,$storedType,$name,$relative,$mime,$size,$principal,$uid);

            $stmt->execute(); $stmt->close(); $db->commit();

        } catch (Throwable $e) { $db->rollback(); if (is_file($path)) unlink($path); throw $e; }

    } else throw new InvalidArgumentException('AcciÃ³n no vÃ¡lida.');

    header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok'=>true]);

} catch (Throwable $e) {

    if (isset($db)) { try { $db->rollback(); } catch (Throwable $ignored) {} }

    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);

    if (!$e instanceof InvalidArgumentException) error_log('Archivos producto: ' . $e->getMessage());

    header('Content-Type: application/json; charset=utf-8');

    echo json_encode(['error'=>$e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo acceder al almacenamiento del producto.']);

}





/** Convierte BMP RGB sin compresión de 24/32 bits a PNG, con límites de memoria. */

function productoBmpAPng(string $path): string

{

    $bytes = file_get_contents($path);

    if ($bytes === false || strlen($bytes) < 54 || substr($bytes, 0, 2) !== 'BM') throw new InvalidArgumentException('BMP no válido.');

    $offset = unpack('V', substr($bytes, 10, 4))[1];

    $header = unpack('Vsize/Vwidth/Vheight/vplanes/vbits/Vcompression', substr($bytes, 14, 20));

    $width = $header['width'];

    $height = $header['height'];

    if ($header['size'] < 40 || $header['planes'] !== 1 || !in_array($header['bits'], [24,32], true)

        || $header['compression'] !== 0 || $width < 1 || $height < 1 || $width * $height > 4000000) {

        throw new InvalidArgumentException('Este BMP no es compatible. Guárdalo como PNG o JPG.');

    }

    $step = intdiv($header['bits'], 8);

    $stride = ($width * $step + 3) & ~3;

    if ($offset < 54 || $offset + $stride * $height > strlen($bytes)) throw new InvalidArgumentException('BMP incompleto.');

    $raw = '';

    for ($y = $height - 1; $y >= 0; $y--) {

        $raw .= "\0";

        $start = $offset + $y * $stride;

        for ($x = 0; $x < $width; $x++) {

            $i = $start + $x * $step;

            $raw .= $bytes[$i+2] . $bytes[$i+1] . $bytes[$i];

        }

    }

    $chunk = static fn(string $type, string $data): string => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));

    return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))

        . $chunk('IDAT', gzcompress($raw)) . $chunk('IEND', '');

}
