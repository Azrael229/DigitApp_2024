<?php
declare(strict_types=1);
require __DIR__ . '/common.php';
require_once __DIR__ . '/../helpers/cotizacion_condiciones.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$user = auth_require_login();
if (($user['rol'] ?? '') !== 'administrador' || !empty($user['debe_cambiar_password'])) {
    http_response_code(403); echo json_encode(['error'=>'Se requiere el rol administrador.']); exit;
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $method = $_SERVER['REQUEST_METHOD'];
    if (!in_array($method, ['GET','POST'], true)) throw new InvalidArgumentException('Método inválido.');
    $input = $method === 'GET' ? $_GET : $_POST;
    $group = (string) ($input['group'] ?? '');
    if (!isset(COT_COND_COLUMNAS[$group])) throw new InvalidArgumentException('Catálogo inválido.');
    $db = auth_db();
    if ($method === 'GET') {
        $column = COT_COND_COLUMNAS[$group];
        $rows = catalogo_rows($db, "SELECT c.id,c.nombre,c.codigo,c.comportamiento,c.activo,
          (SELECT COUNT(*) FROM cotizaciones q WHERE BINARY q.{$column}=BINARY c.codigo) AS asociados
          FROM catalogo_condiciones_cotizacion c WHERE c.grupo=? ORDER BY c.id", 's', [$group]);
        echo json_encode(['items'=>$rows], JSON_UNESCAPED_UNICODE); exit;
    }
    if (!auth_verify_csrf($input['csrf'] ?? null)) {
        http_response_code(403); echo json_encode(['error'=>'Recarga la página.']); exit;
    }
    $action = (string) ($input['action'] ?? '');
    if (!in_array($action, ['add','edit','active'], true)) throw new InvalidArgumentException('Acción inválida.');
    if ($action === 'active') {
        $id = catalogo_id($input['id'] ?? '');
        $active = filter_var($input['active'] ?? null, FILTER_VALIDATE_INT);
        if (!in_array($active, [0,1], true)) throw new InvalidArgumentException('Estado inválido.');
        catalogo_query($db, 'UPDATE catalogo_condiciones_cotizacion SET activo=? WHERE id=? AND grupo=?', 'iis', [$active,$id,$group])->close();
    } else {
        $name = catalogo_text($input['name'] ?? '', 100, 'El nombre', true);
        if ($action === 'edit') {
            $id = catalogo_id($input['id'] ?? '');
            catalogo_query($db, 'UPDATE catalogo_condiciones_cotizacion SET nombre=? WHERE id=? AND grupo=?', 'sis', [$name,$id,$group])->close();
        } else {
            $behavior = (string) ($input['behavior'] ?? '');
            if (!in_array($behavior, COT_COND_COMPORTAMIENTOS[$group], true)) throw new InvalidArgumentException('Comportamiento inválido.');
            $code = 'op_' . bin2hex(random_bytes(12));
            catalogo_query($db, 'INSERT INTO catalogo_condiciones_cotizacion (grupo,codigo,nombre,comportamiento,activo) VALUES (?,?,?,?,1)', 'ssss', [$group,$code,$name,$behavior])->close();
        }
    }
    echo json_encode(['ok'=>true]);
} catch (Throwable $e) {
    http_response_code($e instanceof InvalidArgumentException || $e->getCode() === 1062 ? 409 : 500);
    if (!($e instanceof InvalidArgumentException)) error_log('Condiciones de cotización: ' . $e->getMessage());
    echo json_encode(['error'=>$e instanceof InvalidArgumentException ? $e->getMessage() : ($e->getCode() === 1062 ? 'La opción ya existe.' : 'No se pudo completar la operación.')], JSON_UNESCAPED_UNICODE);
}
