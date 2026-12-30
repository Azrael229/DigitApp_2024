<?php
declare(strict_types=1);
require_once __DIR__ . '/orden_storage.php';

/** Archiva una copia sin sustituir archivos existentes. */
function documentosArchivarCotizacion(mysqli $db, array $quote, string $bytes, int $user, bool $transaction = true): int
{
    $company = (int) $quote['empresa_id'];
    $id = (int) $quote['id_coti'];
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $quote['cot_fecha']);
    if (!$date || $date->format('Y-m-d') !== $quote['cot_fecha'] || $company < 1 || $id < 1
        || !str_starts_with($bytes, '%PDF-')) throw new RuntimeException('Datos de archivo no válidos.');
    documentosCrearCarpetaEmpresa($company, (string) $quote['empresa_actual']);
    $root = documentosRaizPrivada();
    $matches = glob($root . '/CLIENTES/' . sprintf('%06d_', $company) . '*', GLOB_ONLYDIR) ?: [];
    if (count($matches) !== 1 || is_link($matches[0])) throw new RuntimeException('Carpeta de empresa no disponible.');
    $months = [1=>'ENERO','FEBRERO','MARZO','ABRIL','MAYO','JUNIO','JULIO','AGOSTO','SEPTIEMBRE','OCTUBRE','NOVIEMBRE','DICIEMBRE'];
    $dir = $matches[0] . '/' . $date->format('Y') . '/' . $date->format('m') . '_' . $months[(int)$date->format('n')] . '/COTIZACIONES';
    $folio = (string)$quote['cot_numero'];
    if (!preg_match('/^[A-Za-z0-9_-]+$/D', $folio)) throw new RuntimeException('Folio no válido.');
    $dir .= '/' . $folio;
    documentosPrepararDirectorio($dir);
    $hash = hash('sha256', $bytes);
    // Reabrir el mismo PDF no crea copias idénticas.
    $stmt = $db->prepare("SELECT d.ruta_relativa FROM documentos d JOIN documentos_relaciones r ON r.documento_id=d.id
        WHERE d.empresa_id=? AND r.tipo_registro='cotizacion' AND r.registro_id=? AND d.hash_sha256=? AND d.activo=1");
    $stmt->bind_param('iis', $company, $id, $hash);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($existing as $row) {
        $candidate = realpath($root . '/' . $row['ruta_relativa']);
        if ($candidate && is_file($candidate) && hash_file('sha256', $candidate) === $hash) {
            $stmt = $db->prepare('SELECT id FROM documentos WHERE ruta_relativa=?');
            $stmt->bind_param('s', $row['ruta_relativa']); $stmt->execute();
            $id = (int)$stmt->get_result()->fetch_assoc()['id']; $stmt->close();
            return $id;
        }
    }
    $name = $folio . '.pdf';
    $path = $dir . '/' . $name;
    $handle = @fopen($path, 'xb');
    if (!$handle) {
        if (is_file($path) && hash_file('sha256', $path) === $hash) {
            $relative = str_replace(chr(92), '/', substr($path, strlen($root) + 1));
            $stmt = $db->prepare('SELECT id FROM documentos WHERE ruta_relativa=?');
            $stmt->bind_param('s', $relative); $stmt->execute(); $row = $stmt->get_result()->fetch_assoc(); $stmt->close();
            if ($row) return (int)$row['id'];
        }
        throw new RuntimeException('Ya existe el PDF oficial o no se puede crear. No se sobrescribió.');
    }
    if (!$path) throw new RuntimeException('No hay un nombre disponible para el PDF.');
    try {
        try {
            if (fwrite($handle, $bytes) !== strlen($bytes)) throw new RuntimeException('No se pudo escribir el PDF.');
        } finally { fclose($handle); }
        $relative = str_replace(chr(92), '/', substr($path, strlen($root) + 1));
        $type = 'Cotizaciones';
        if ($transaction) $db->begin_transaction();
        try {
            $stmt = $db->prepare('INSERT INTO documentos_tipos (nombre,carpeta) VALUES (?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
            $stmt->bind_param('ss', $type, $type); $stmt->execute(); $stmt->close();
            $typeId = (int)$db->insert_id;
            $mime = 'application/pdf'; $size = strlen($bytes);
            $stmt = $db->prepare('INSERT INTO documentos (empresa_id,tipo_id,nombre_original,ruta_relativa,mime_type,tamano_bytes,hash_sha256,usuario_id) VALUES (?,?,?,?,?,?,?,?)');
            $stmt->bind_param('iisssisi', $company, $typeId, $name, $relative, $mime, $size, $hash, $user);
            $stmt->execute(); $docId = (int)$db->insert_id; $stmt->close();
            $stmt = $db->prepare("INSERT INTO documentos_relaciones (documento_id,tipo_registro,registro_id) VALUES (?,'cotizacion',?)");
            $stmt->bind_param('ii', $docId, $id); $stmt->execute(); $stmt->close();
            if ($transaction) $db->commit();
            return $docId;
        } catch (Throwable $e) { if ($transaction) $db->rollback(); throw $e; }
    } catch (Throwable $e) {
        // Solo se elimina el archivo nuevo incompleto, nunca uno preexistente.
        unlink($path);
        throw $e;
    }
}
