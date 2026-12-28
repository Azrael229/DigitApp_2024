<?php
declare(strict_types=1);
require_once __DIR__ . '/carpetas_empresa.php';

/** Localiza el último PDF archivado y verificable de cada cotización. */
function documentosCotizacionesPdf(mysqli $db, ?int $id = null): array
{
    try { $root = documentosRaizPrivada(); } catch (RuntimeException $e) { return []; }
    $sql = "SELECT r.registro_id, d.id, d.ruta_relativa, d.nombre_original, d.hash_sha256
        FROM documentos_relaciones r JOIN documentos d ON d.id=r.documento_id
        JOIN cotizaciones c ON c.id_coti=r.registro_id AND c.empresa_id=d.empresa_id
        WHERE r.tipo_registro='cotizacion' AND d.activo=1 AND d.mime_type='application/pdf'";
    if ($id !== null) $sql .= ' AND r.registro_id=?';
    $sql .= ' ORDER BY d.id DESC';
    $stmt = $db->prepare($sql);
    if ($id !== null) $stmt->bind_param('i', $id);
    $stmt->execute();
    $rows = $stmt->get_result();
    $found = [];
    $normalize = static fn(string $p): string => PHP_OS_FAMILY === 'Windows' ? strtolower(str_replace(chr(92), '/', $p)) : str_replace(chr(92), '/', $p);
    $base = rtrim($normalize($root), '/') . '/';
    while ($row = $rows->fetch_assoc()) {
        $quote = (int)$row['registro_id'];
        if (isset($found[$quote])) continue;
        $path = realpath($root . '/' . $row['ruta_relativa']);
        if (!$path || !str_starts_with($normalize($path), $base) || !is_file($path) || !is_readable($path)) continue;
        $found[$quote] = ['id' => (int)$row['id'], 'path' => $path, 'nombre' => $row['nombre_original']];
    }
    $stmt->close();
    return $found;
}
