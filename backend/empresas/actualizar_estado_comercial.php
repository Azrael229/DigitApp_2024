<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth/bootstrap.php';
auth_require_permission('clientes');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !auth_verify_csrf($_POST['csrf'] ?? null)) {
        http_response_code(403);
        throw new RuntimeException('Solicitud no autorizada.');
    }
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    $version = filter_var($_POST['version'] ?? null, FILTER_VALIDATE_INT);
    $estado = (string) ($_POST['estado'] ?? '');
    if (!$id || !$version || !in_array($estado, ['vigente', 'por_reactivar', 'en_seguimiento', 'inactiva'], true)) {
        http_response_code(422);
        throw new RuntimeException('Estado comercial no válido.');
    }
    require __DIR__ . '/../../config/conexion.php';
    $stmt = $conexion->prepare('UPDATE empresas SET estado_comercial = ?, version = version + 1 WHERE id_e = ? AND version = ?');
    $stmt->bind_param('sii', $estado, $id, $version);
    $stmt->execute();
    if ($stmt->affected_rows !== 1) {
        http_response_code(409);
        throw new RuntimeException('La empresa cambió. Recarga el listado.');
    }
    echo json_encode(['estado' => $estado, 'version' => $version + 1]);
} catch (Throwable $error) {
    if (http_response_code() < 400) http_response_code(500);
    echo json_encode(['error' => http_response_code() === 500 ? 'No fue posible actualizar el estado.' : $error->getMessage()]);
}
