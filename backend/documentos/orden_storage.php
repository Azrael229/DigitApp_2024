<?php
declare(strict_types=1);
require_once __DIR__ . '/carpetas_empresa.php';

/** Localiza la carpeta privada de una empresa por su ID y prepara el destino de la orden. */
function documentosCarpetaOrden(array $order): string
{
    $id = (int) $order['empresa_id'];
    documentosCrearCarpetaEmpresa($id, (string) $order['empresa_nombre']);
    $root = documentosRaizPrivada();
    $matches = glob($root . '/CLIENTES/' . sprintf('%06d_', $id) . '*', GLOB_ONLYDIR) ?: [];
    if (count($matches) !== 1 || is_link($matches[0])) throw new RuntimeException('Carpeta de empresa no disponible.');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', substr((string) $order['fecha_generacion'], 0, 10));
    if (!$date) throw new RuntimeException('Fecha de orden no válida.');
    $months = [1=>'ENERO','FEBRERO','MARZO','ABRIL','MAYO','JUNIO','JULIO','AGOSTO','SEPTIEMBRE','OCTUBRE','NOVIEMBRE','DICIEMBRE'];
    $folio = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $order['numero_servicio']);
    $dir = $matches[0] . '/' . $date->format('Y') . '/' . $date->format('m') . '_' . $months[(int)$date->format('n')] . '/ORDENES_SERVICIO/' . $folio;
    documentosPrepararDirectorio($dir);
    return $dir;
}

/** Impide salir de la raíz privada o seguir enlaces simbólicos. */
function documentosPrepararDirectorio(string $dir): void
{
    $root = documentosRaizPrivada();
    $norm = static fn(string $p): string => PHP_OS_FAMILY === 'Windows' ? strtolower(str_replace(chr(92), '/', $p)) : str_replace(chr(92), '/', $p);
    $base = rtrim($norm($root), '/');
    $target = $norm($dir);
    if (!str_starts_with($target . '/', $base . '/')) throw new RuntimeException('Destino no válido.');
    $relative = substr($target, strlen($base) + 1);
    $current = $root;
    foreach (explode('/', $relative) as $part) {
        if ($part === '' || $part === '.' || $part === '..') throw new RuntimeException('Destino no válido.');
        $current .= DIRECTORY_SEPARATOR . $part;
        if (is_link($current) || (!is_dir($current) && !mkdir($current, 0750))) throw new RuntimeException('No se pudo preparar el almacenamiento.');
    }
}

/** Registra un archivo privado y su relación comercial dentro de la transacción activa. */
function documentosRegistrarOrden(mysqli $db, array $order, string $dir, string $name, string $bytes, string $mime, string $type, int $user): string
{
    $root = documentosRaizPrivada();
    if ($name === '' || basename($name) !== $name || str_contains($name, chr(92)) || str_starts_with($name, '.')) {
        throw new InvalidArgumentException('Nombre de archivo no válido.');
    }
    $path = $dir . DIRECTORY_SEPARATOR . $name;
    if (file_exists($path)) throw new InvalidArgumentException('Ya existe un archivo con ese nombre en la orden.');
    $handle = fopen($path, 'xb');
    if (!$handle) throw new RuntimeException('No se pudo crear el archivo de la orden.');
    try {
        if (fwrite($handle, $bytes) !== strlen($bytes)) throw new RuntimeException('No se pudo escribir el archivo.');
    } catch (Throwable $e) {
        fclose($handle);
        unlink($path);
        throw $e;
    }
    fclose($handle);
    try {
        $real = realpath($path);
        $relative = str_replace(chr(92), '/', substr($real, strlen($root) + 1));
        $stmt = $db->prepare('INSERT INTO documentos_tipos (nombre,carpeta) VALUES (?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
        $stmt->bind_param('ss', $type, $type); $stmt->execute(); $stmt->close();
        $typeId = (int)$db->insert_id;
        $company = (int)$order['empresa_id']; $size = strlen($bytes); $hash = hash('sha256', $bytes);
        $stmt = $db->prepare('INSERT INTO documentos (empresa_id,tipo_id,nombre_original,ruta_relativa,mime_type,tamano_bytes,hash_sha256,usuario_id) VALUES (?,?,?,?,?,?,?,?)');
        $stmt->bind_param('iisssisi', $company, $typeId, $name, $relative, $mime, $size, $hash, $user);
        $stmt->execute(); $doc = (int)$db->insert_id; $stmt->close();
        $orderId = (int)$order['id'];
        $stmt = $db->prepare("INSERT INTO documentos_relaciones (documento_id,tipo_registro,registro_id) VALUES (?,'orden_servicio',?)");
        $stmt->bind_param('ii', $doc, $orderId); $stmt->execute(); $stmt->close();
        return $path;
    } catch (Throwable $e) {
        unlink($path);
        throw $e;
    }
}

/** Genera el PDF usando exactamente la orden y las firmas que se están sellando. */
function documentosPdfOrden(array $order, string $client, string $technician): array
{
    return (static function (array $ordenDocumento, array $firmasDocumento): array {
        if (!defined('DIGITAPP_PDF_MEMORIA')) define('DIGITAPP_PDF_MEMORIA', true);
        return require __DIR__ . '/../../fpdf/ordenServicioPDF.php';
    })($order, ['cliente' => $client, 'tecnico' => $technician]);
}
