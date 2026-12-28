<?php
declare(strict_types=1);
require_once __DIR__ . '/firma_correo.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    $actor = auth_require_login();
    if (($actor['rol'] ?? '') !== 'administrador' || !empty($actor['debe_cambiar_password'])) {
        http_response_code(403);
        echo json_encode(['error'=>'Se requiere el rol administrador.']); exit;
    }
    $db = auth_db();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $notification = $db->query('SELECT * FROM firma_notificaciones WHERE id=1')->fetch_assoc();
        $rows = $db->query('SELECT u.id, u.nombre_completo, f.nombre, f.puesto, f.empresa, f.especialidad, f.ubicacion, f.telefono, f.correo, f.sitio, f.servicios, f.activo FROM usuarios u LEFT JOIN firmas_correo f ON f.usuario_id=u.id ORDER BY u.nombre_completo')->fetch_all(MYSQLI_ASSOC);
        if ($notification) { $notification['id'] = 'notificaciones'; $notification['nombre_completo'] = 'Notificaciones SERVICOM'; array_unshift($rows, $notification); }
        echo json_encode(['items'=>$rows], JSON_UNESCAPED_UNICODE); exit;
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !auth_verify_csrf($_POST['csrf'] ?? null)) throw new InvalidArgumentException('Sesión no válida.');
    $notification = ($_POST['usuario_id'] ?? '') === 'notificaciones';
    $id = $notification ? 1 : filter_var($_POST['usuario_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$id) throw new InvalidArgumentException('Usuario no válido.');
    if (!$notification) {
        $stmt = $db->prepare('SELECT id FROM usuarios WHERE id=?');
        $stmt->bind_param('i', $id); $stmt->execute(); $exists = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$exists) throw new InvalidArgumentException('Usuario no encontrado.');
    }
    $fields = ['nombre'=>150,'puesto'=>150,'empresa'=>150,'especialidad'=>150,'ubicacion'=>150,'telefono'=>40,'correo'=>190,'sitio'=>190,'servicios'=>250];
    $values = [];
    foreach ($fields as $key=>$max) {
        $value = trim((string)($_POST[$key] ?? ''));
        if (mb_strlen($value) > $max || preg_match('/[\r\n\x00]/', $value)) throw new InvalidArgumentException('Un campo supera el tamaño permitido.');
        $values[] = $value;
    }
    if ($values[0] === '' || !filter_var($values[6], FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Indica nombre y correo válido.');
    if ($values[7] !== '' && !preg_match('/^(?:https?:\/\/)?[a-z0-9.-]+(?:\/[a-z0-9._~\/-]*)?$/i', $values[7])) throw new InvalidArgumentException('Sitio web no válido.');
    $values[] = isset($_POST['activo']) ? 1 : 0;
    $table = $notification ? 'firma_notificaciones' : 'firmas_correo';
    $key = $notification ? 'id' : 'usuario_id';
    $stmt = $db->prepare("INSERT INTO {$table} ({$key},nombre,puesto,empresa,especialidad,ubicacion,telefono,correo,sitio,servicios,activo) VALUES (?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE nombre=VALUES(nombre),puesto=VALUES(puesto),empresa=VALUES(empresa),especialidad=VALUES(especialidad),ubicacion=VALUES(ubicacion),telefono=VALUES(telefono),correo=VALUES(correo),sitio=VALUES(sitio),servicios=VALUES(servicios),activo=VALUES(activo)");
    $stmt->bind_param('i' . str_repeat('s', 9) . 'i', $id, ...$values); $stmt->execute(); $stmt->close();
    echo json_encode(['ok'=>true]);
} catch (Throwable $error) {
    http_response_code($error instanceof InvalidArgumentException ? 422 : 500);
    echo json_encode(['error'=>$error instanceof InvalidArgumentException ? $error->getMessage() : 'No se pudo guardar la firma.'], JSON_UNESCAPED_UNICODE);
}
