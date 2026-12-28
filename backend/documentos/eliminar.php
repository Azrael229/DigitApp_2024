<?php
declare(strict_types=1);
require_once __DIR__ . '/../auth/bootstrap.php';
require_once __DIR__ . '/carpetas_empresa.php';
$user = auth_require_login();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($user['rol'] ?? '') !== 'administrador') { http_response_code(403); echo json_encode(['error'=>'Solo el administrador puede eliminar documentos.']); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !auth_verify_csrf($_POST['csrf'] ?? null) || ($_POST['confirmacion'] ?? '') !== 'borrar') {
    http_response_code(422); echo json_encode(['error'=>'Confirmación no válida.']); exit;
}
$db = auth_db();
$original = $staged = null;
$transaction = false;
try {
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$id) throw new InvalidArgumentException('Documento no válido.');
    $db->begin_transaction(); $transaction = true;
    $stmt = $db->prepare('SELECT d.ruta_relativa,t.carpeta FROM documentos d JOIN documentos_tipos t ON t.id=d.tipo_id WHERE d.id=? AND d.activo=1 FOR UPDATE');
    $stmt->bind_param('i', $id); $stmt->execute(); $doc = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$doc) throw new InvalidArgumentException('Documento no encontrado.');
    // Conserva las evidencias firmadas y los PDF de cotizaciones enviadas.
    $stmt = $db->prepare("SELECT r.tipo_registro,r.registro_id FROM documentos_relaciones r WHERE r.documento_id=?");
    $stmt->bind_param('i', $id); $stmt->execute(); $relations = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
    foreach ($relations as $relation) {
        $record = (int)$relation['registro_id'];
        if ($relation['tipo_registro'] === 'orden_servicio' && in_array($doc['carpeta'], ['Firmas', 'Ordenes de servicio'], true)) {
            throw new InvalidArgumentException('Los archivos del sellado de una orden deben conservarse.');
        }
        if ($relation['tipo_registro'] === 'cotizacion') {
            $stmt = $db->prepare('SELECT cot_status FROM cotizaciones WHERE id_coti=?');
            $stmt->bind_param('i', $record); $stmt->execute(); $quote = $stmt->get_result()->fetch_assoc(); $stmt->close();
            require_once __DIR__ . '/../cotizaciones/common.php';
            if ($quote && cotizacionEstatusClave($quote['cot_status']) === 'enviada') {
                throw new InvalidArgumentException('Los PDF de cotizaciones enviadas deben conservarse.');
            }
        }
    }
    $root = documentosRaizPrivada();
    $original = realpath($root . '/' . $doc['ruta_relativa']);
    $norm = static fn(string $p): string => PHP_OS_FAMILY === 'Windows' ? strtolower(str_replace(chr(92), '/', $p)) : str_replace(chr(92), '/', $p);
    if (!$original || !str_starts_with($norm($original), rtrim($norm($root), '/') . '/') || !is_file($original)) {
        throw new RuntimeException('Archivo no disponible.');
    }
    // Aparta el archivo para poder restaurarlo si falla la transacción.
    $staged = $original . '.delete-' . bin2hex(random_bytes(12));
    if (!rename($original, $staged)) { $staged = null; throw new RuntimeException('No se pudo retirar el archivo.'); }
    $stmt = $db->prepare('DELETE FROM documentos_relaciones WHERE documento_id=?');
    $stmt->bind_param('i', $id); $stmt->execute(); $stmt->close();
    $stmt = $db->prepare('DELETE FROM documentos WHERE id=?');
    $stmt->bind_param('i', $id); $stmt->execute(); $stmt->close();
    $db->commit(); $transaction = false;
    if (!unlink($staged)) {
        error_log('DigitApp: no se pudo retirar archivo temporal de eliminación documental.');
        echo json_encode(['ok'=>true, 'aviso'=>'Registro eliminado. El administrador del servidor debe retirar el archivo temporal.']); exit;
    }
    echo json_encode(['ok'=>true]);
} catch (Throwable $e) {
    if ($transaction) $db->rollback();
    if ($staged && is_file($staged) && $original && !file_exists($original)) rename($staged, $original);
    if (!$e instanceof InvalidArgumentException) error_log('Eliminación documental: ' . $e->getMessage());
    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    echo json_encode(['error'=>$e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo eliminar el documento.']);
}
