<?php
declare(strict_types=1);

require __DIR__ . '/common.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$user = auth_require_login();
if (($user['rol'] ?? '') !== 'administrador' || !empty($user['debe_cambiar_password'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Se requiere el rol administrador.']);
    exit;
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Las referencias se limitan a columnas de la aplicación conocidas.
const ADMIN_CATALOGS = [
    'marcas' => ['table' => 'catalogo_marcas_equipo', 'refs' => [
        ['catalogo_items_comerciales', 'marca_id'], ['empresa_equipos', 'marca_id']]],
    'categorias' => ['table' => 'catalogo_categorias_comerciales', 'scope' => 'tipo',
        'refs' => [['catalogo_items_comerciales', 'categoria_id']]],
    'equipos' => ['table' => 'catalogo_descripciones_equipo', 'scope' => 'tipo_equipo',
        'refs' => [['empresa_equipos', 'descripcion_id']]],
    'departamentos' => ['table' => 'catalogo_departamentos', 'refs' => [['contactos', 'id_departamento']]],
    'solicitudes' => ['table' => 'catalogo_solicitudes_comerciales', 'scope' => 'grupo',
        'refs' => [['oportunidad_solicitudes', 'solicitud_id']]],
];

try {
    $method = $_SERVER['REQUEST_METHOD'];
    if (!in_array($method, ['GET', 'POST'], true)) throw new InvalidArgumentException('Método no permitido.');
    $input = $method === 'POST' ? $_POST : $_GET;
    $key = (string) ($input['catalog'] ?? '');
    if (!isset(ADMIN_CATALOGS[$key])) throw new InvalidArgumentException('Catálogo inválido.');
    $config = ADMIN_CATALOGS[$key];
    $table = $config['table'];
    $scope = $config['scope'] ?? null;
    $references = [];
    foreach ($config['refs'] as [$refTable, $column]) {
        $references[] = "(SELECT COUNT(*) FROM {$refTable} r WHERE r.{$column} = c.id)";
    }
    $count = implode(' + ', $references);
    $db = auth_db();
    if ($method === 'GET') {
        $scopeSelect = $scope ? "c.{$scope}" : "''";
        $extra = $key === 'solicitudes' ? ', c.abreviatura' : '';
        $rows = catalogo_rows($db, "SELECT c.id, c.nombre, c.activo, {$scopeSelect} AS grupo, ({$count}) AS asociados {$extra}
            FROM {$table} c ORDER BY c.nombre, c.id");
        echo json_encode(['items' => $rows], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!auth_verify_csrf($input['csrf'] ?? null)) {
        http_response_code(403);
        echo json_encode(['error' => 'La sesión cambió. Recarga la página.']);
        exit;
    }
    $action = (string) ($input['action'] ?? '');
    if (!in_array($action, ['add', 'edit', 'active', 'delete', 'merge'], true)) {
        throw new InvalidArgumentException('Acción inválida.');
    }
    $db->begin_transaction();
    $id = $action === 'add' ? null : catalogo_id($input['id'] ?? '');
    $current = $id ? catalogo_rows($db, "SELECT * FROM {$table} WHERE id = ? FOR UPDATE", 'i', [$id]) : [];
    if ($id && !$current) throw new InvalidArgumentException('La opción ya no existe.');
    if ($action === 'add' || $action === 'edit') {
        $name = catalogo_text($input['name'] ?? '', 100, 'El nombre', true);
        if ($action === 'edit') {
            catalogo_query($db, "UPDATE {$table} SET nombre = ? WHERE id = ?", 'si', [$name, $id])->close();
            if ($key === 'solicitudes' && isset($input['abbreviation'])) {
                $abbr = catalogo_text($input['abbreviation'], 20, 'La abreviatura', true);
                catalogo_query($db, "UPDATE {$table} SET abreviatura = ? WHERE id = ?", 'si', [$abbr, $id])->close();
            }
        } elseif ($scope) {
            $group = (string) ($input['group'] ?? '');
            $allowed = $key === 'equipos' ? ['bascula', 'pesa'] : CATALOGO_TIPOS;
            if (!in_array($group, $allowed, true)) throw new InvalidArgumentException('Selecciona un grupo válido.');
            if ($key === 'categorias') {
                $slug = catalogo_category_key($db, $group, $name);
                catalogo_query($db, "INSERT INTO {$table} (nombre, tipo, clave, activo) VALUES (?, ?, ?, 1)",
                    'sss', [$name, $group, $slug])->close();
            } elseif ($key === 'solicitudes') {
                $abbr = catalogo_text($input['abbreviation'] ?? '', 20, 'La abreviatura', true);
                catalogo_query($db, "INSERT INTO {$table} (nombre, grupo, abreviatura, activo) VALUES (?, ?, ?, 1)",
                    'sss', [$name, $group, $abbr])->close();
            } else {
                catalogo_query($db, "INSERT INTO {$table} (nombre, tipo_equipo, activo) VALUES (?, ?, 1)",
                    'ss', [$name, $group])->close();
            }
        } else {
            catalogo_query($db, "INSERT INTO {$table} (nombre, activo) VALUES (?, 1)", 's', [$name])->close();
        }
    } elseif ($action === 'active') {
        $active = filter_var($input['active'] ?? null, FILTER_VALIDATE_INT);
        if (!in_array($active, [0, 1], true)) throw new InvalidArgumentException('Estatus inválido.');
        catalogo_query($db, "UPDATE {$table} SET activo = ? WHERE id = ?", 'ii', [$active, $id])->close();
    } elseif ($action === 'delete') {
        $used = catalogo_rows($db, "SELECT ({$count}) AS total FROM {$table} c WHERE c.id = ?", 'i', [$id]);
        if ((int) $used[0]['total'] > 0) throw new InvalidArgumentException('La opción tiene registros asociados. Desactívala o fusiónala.');
        catalogo_query($db, "DELETE FROM {$table} WHERE id = ?", 'i', [$id])->close();
    } else {
        $target = catalogo_id($input['target'] ?? '');
        if ($target === $id) throw new InvalidArgumentException('Selecciona otra opción.');
        $destination = catalogo_rows($db, "SELECT * FROM {$table} WHERE id = ? FOR UPDATE", 'i', [$target]);
        if (!$destination || !(int) $destination[0]['activo'] ||
            ($scope && $current[0][$scope] !== $destination[0][$scope])) {
            throw new InvalidArgumentException('El destino debe estar activo y pertenecer al mismo grupo.');
        }
        if ($key === 'solicitudes') {
            catalogo_query($db, 'INSERT IGNORE INTO oportunidad_solicitudes (oportunidad_id, solicitud_id)
                SELECT oportunidad_id, ? FROM oportunidad_solicitudes WHERE solicitud_id = ?', 'ii', [$target, $id])->close();
            catalogo_query($db, 'DELETE FROM oportunidad_solicitudes WHERE solicitud_id = ?', 'i', [$id])->close();
        }
        foreach ($key === 'solicitudes' ? [] : $config['refs'] as [$refTable, $column]) {
            $version = $refTable === 'contactos' || $refTable === 'empresa_equipos' || $refTable === 'catalogo_items_comerciales'
                ? ', version = version + 1' : '';
            catalogo_query($db, "UPDATE {$refTable} SET {$column} = ?{$version} WHERE {$column} = ?", 'ii', [$target, $id])->close();
        }
        catalogo_query($db, "UPDATE {$table} SET activo = 0 WHERE id = ?", 'i', [$id])->close();
    }
    $db->commit();
    echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    if (isset($db) && $db instanceof mysqli) $db->rollback();
    $duplicate = $error instanceof mysqli_sql_exception && $error->getCode() === 1062;
    $schemaError = $error instanceof mysqli_sql_exception && in_array($error->getCode(), [1054, 1146], true);
    http_response_code($error instanceof InvalidArgumentException || $duplicate ? 409 : 500);
    if (!($error instanceof InvalidArgumentException) && !$duplicate) {
        error_log('Administración de catálogos: ' . $error->getMessage());
    }
    $message = $error instanceof InvalidArgumentException ? $error->getMessage()
        : ($duplicate ? 'Ya existe una opción con ese nombre.'
            : ($schemaError ? 'La estructura de la base de datos no coincide con el catálogo. Contacta al administrador.'
                : 'No fue posible completar la operación.'));
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
}
