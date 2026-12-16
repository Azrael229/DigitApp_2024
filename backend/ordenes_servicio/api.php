<?php
declare(strict_types=1);

require __DIR__ . '/common.php';
require_once __DIR__ . '/../helpers/folio_comercial.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$transaction = false;

try {
    $method = $_SERVER['REQUEST_METHOD'];
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        throw new InvalidArgumentException('Método no permitido.');
    }
    $input = $method === 'POST' ? $_POST : $_GET;
    $action = (string) ($input['action'] ?? 'list');
    if (!in_array($action, $method === 'GET' ? ['list', 'get', 'source'] : ['save', 'status', 'equipment_add', 'seal'], true)) {
        throw new InvalidArgumentException('Acción no válida.');
    }
    if ($method === 'POST' && !hash_equals($_SESSION['ordenes_venta_csrf'], (string) ($input['csrf'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['error' => 'La sesión del formulario cambió. Recarga la página.']);
        exit;
    }

    require __DIR__ . '/../../config/conexion.php';
    $conexion->set_charset('utf8mb4');

    if ($action === 'list') {
        $result = ['data' => ov_rows($conexion, 'SELECT os.id, os.numero_servicio,
            os.fecha_generacion, os.tipo, os.estatus, os.version,
            COALESCE(ct.nombre, os.entrega_contacto) AS entrega_contacto,
            os.updated_at, (s.orden_servicio_id IS NOT NULL) AS sellada, s.datos AS sello_datos, ov.id AS orden_venta_id, ov.numero_venta,
            ov.empresa_id,
            CONCAT_WS(\' \', COALESCE(NULLIF(TRIM(e.razon_social), \'\'), e.empresa, ov.empresa_nombre), NULLIF(TRIM(e.regimen_capital), \'\')) AS empresa_nombre
            FROM ordenes_servicio os
            LEFT JOIN orden_servicio_sellos s ON s.orden_servicio_id = os.id
            JOIN ordenes_venta ov ON ov.id = os.orden_venta_id
            LEFT JOIN empresas e ON e.id_e = ov.empresa_id
            LEFT JOIN contactos ct ON ct.id = COALESCE(os.entrega_contacto_id, ov.contacto_id)
            ORDER BY os.created_at DESC, os.id DESC')];
        foreach ($result['data'] as &$row) {
            if ($row['sellada']) {
                $snapshot = json_decode($row['sello_datos'], true, 512, JSON_THROW_ON_ERROR);
                $row['empresa_nombre'] = $snapshot['empresa_nombre'];
                $row['entrega_contacto'] = $snapshot['entrega_contacto'];
                $row['numero_venta'] = $snapshot['numero_venta'];
            }
            unset($row['sello_datos']);
        }
        unset($row);
    } elseif ($action === 'get') {
        $order = os_get($conexion, ov_id($input['id'] ?? null));
        $source = $order['sellada']
            ? ['addresses' => [], 'contacts' => [], 'company_contacts' => [], 'equipment' => []]
            : os_source($conexion, (int) $order['orden_venta_id']);
        $result = [
            'order' => $order,
            'huella' => os_fingerprint($order),
            'addresses' => $source['addresses'],
            'contacts' => $source['contacts'],
            'company_contacts' => $source['company_contacts'],
            'available_equipment' => $source['equipment'],
        ];
    } elseif ($action === 'source') {
        $result = os_source($conexion, ov_id($input['orden_venta_id'] ?? null));
    } elseif ($action === 'seal') {
        $id = ov_id($input['id'] ?? null);
        $conexion->begin_transaction();
        $transaction = true;
        $order = os_get($conexion, $id, true);
        if ($order['sellada']) {
            throw new RuntimeException('La orden ya está sellada.');
        }
        if ((string) ($input['version'] ?? '') !== (string) $order['version']) {
            throw new RuntimeException('La orden cambió. Recarga antes de sellarla.');
        }
        if (!hash_equals(os_fingerprint($order), (string) ($input['huella'] ?? ''))) {
            throw new RuntimeException('Los datos cambiaron. Recarga y revisa la orden antes de sellarla.');
        }
        $actor = (int) (auth_current_user()['id'] ?? 0);
        if (!$actor) { throw new RuntimeException('La sesión no es válida.'); }
        // Fija también los datos del equipo usados por los informes vinculados a la orden.
        foreach ($order['equipos'] as $equipment) {
            ov_query($conexion, 'UPDATE orden_servicio_equipos SET descripcion=?, marca=?, modelo=?,
                identificacion=?, numero_serie=?, ubicacion=?, unidad=?, capacidad_maxima=?,
                division_real=?, division_verificacion=?, clase_exactitud=? WHERE id=? AND orden_servicio_id=?',
                'sssssssdddsii', [
                    $equipment['descripcion'], $equipment['marca'], $equipment['modelo'], $equipment['identificacion'],
                    $equipment['numero_serie'], $equipment['ubicacion'], $equipment['unidad'], $equipment['capacidad_maxima'],
                    $equipment['division_real'], $equipment['division_verificacion'], $equipment['clase_exactitud'],
                    $equipment['id'], $id
                ])->close();
        }
        $snapshot = json_encode($order, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        ov_query($conexion, 'INSERT INTO orden_servicio_sellos (orden_servicio_id, datos, aprobado_por)
            VALUES (?, ?, ?)', 'isi', [$id, $snapshot, $actor])->close();
        ov_query($conexion, 'UPDATE ordenes_servicio SET version = version + 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?', 'i', [$id])->close();
        $result = ['order' => os_get($conexion, $id)];
        $conexion->commit();
        $transaction = false;
    } elseif ($action === 'status') {
        $id = ov_id($input['id'] ?? null);
        $status = (string) ($input['estatus'] ?? '');
        if (!isset(OS_ESTATUS[$status])) {
            throw new InvalidArgumentException('El estatus de la orden de servicio no es válido.');
        }
        $conexion->begin_transaction();
        $transaction = true;
        $old = os_get($conexion, $id, true);
        if ($old['sellada']) { throw new RuntimeException('La orden está sellada y no se puede editar.'); }
        if ((string) ($input['version'] ?? '') !== (string) $old['version']) {
            throw new RuntimeException('Otra edición modificó esta orden. Recarga la página antes de guardar.');
        }
        ov_query($conexion, 'UPDATE ordenes_servicio SET estatus = ?, updated_at = CURRENT_TIMESTAMP,
            version = version + 1 WHERE id = ?', 'si', [$status, $id])->close();
        if ($status === 'completada') {
            os_complete_sale_order($conexion, (int) $old['orden_venta_id']);
        }
        $result = ['order' => os_get($conexion, $id)];
        $conexion->commit();
        $transaction = false;
    } elseif ($action === 'equipment_add') {
        $id = ov_id($input['id'] ?? null);
        $equipmentId = ov_id($input['equipment_id'] ?? null);
        $conexion->begin_transaction();
        $transaction = true;
        $old = os_get($conexion, $id, true);
        if ($old['sellada']) { throw new RuntimeException('La orden está sellada y no se puede editar.'); }
        if ((string) ($input['version'] ?? '') !== (string) $old['version']) {
            throw new RuntimeException('Otra edición modificó esta orden. Recarga la página antes de agregar el equipo.');
        }
        $equipmentRows = ov_rows($conexion, 'SELECT id, direccion_id FROM empresa_equipos
            WHERE id = ? AND empresa_id = ? AND estatus = \'activo\'', 'ii',
            [$equipmentId, (int) $old['empresa_id']]);
        if (!$equipmentRows) {
            throw new InvalidArgumentException('El equipo seleccionado no está activo o no pertenece a la empresa de la orden.');
        }
        if (!os_equipment_matches_delivery($equipmentRows[0], $old)) {
            throw new InvalidArgumentException('El equipo seleccionado no está asociado con la dirección de entrega de la orden.');
        }
        $duplicates = ov_rows($conexion, 'SELECT id FROM orden_servicio_equipos
            WHERE orden_servicio_id = ? AND empresa_equipo_id = ?', 'ii', [$id, $equipmentId]);
        if ($duplicates) {
            throw new InvalidArgumentException('El equipo seleccionado ya está incluido en la orden.');
        }
        $positions = ov_rows($conexion, 'SELECT COALESCE(MAX(posicion), 0) AS ultima
            FROM orden_servicio_equipos WHERE orden_servicio_id = ?', 'i', [$id]);
        os_insert_equipment($conexion, $id, (int) $old['empresa_id'], $equipmentId,
            (int) $positions[0]['ultima'] + 1);
        ov_query($conexion, 'UPDATE ordenes_servicio SET updated_at = CURRENT_TIMESTAMP,
            version = version + 1 WHERE id = ?', 'i', [$id])->close();
        ov_query($conexion, 'UPDATE ordenes_venta SET updated_at = CURRENT_TIMESTAMP,
            version = version + 1 WHERE id = ?', 'i', [(int) $old['orden_venta_id']])->close();
        $order = os_get($conexion, $id);
        $source = os_source($conexion, (int) $order['orden_venta_id']);
        $result = ['order' => $order, 'huella' => os_fingerprint($order), 'available_equipment' => $source['equipment']];
        $conexion->commit();
        $transaction = false;
    } else {
        $id = ov_id($input['id'] ?? '', true);
        $generationDate = ov_date($input['fecha_generacion'] ?? '');
        $type = (string) ($input['tipo'] ?? '');
        $status = (string) ($input['estatus'] ?? 'pendiente');
        if (!isset(OS_TIPOS[$type])) {
            throw new InvalidArgumentException('Selecciona un tipo de servicio válido.');
        }
        if (!isset(OS_ESTATUS[$status])) {
            throw new InvalidArgumentException('El estatus de la orden de servicio no es válido.');
        }
        $deliveryOption = trim((string) ($input['entrega_direccion_id'] ?? ''));
        $isServicomDelivery = $deliveryOption === OS_SERVICOM_DELIVERY_KEY;
        $deliveryAddressId = $isServicomDelivery ? null : ov_id($deliveryOption);
        $deliveryContactId = ov_id($input['entrega_contacto_id'] ?? null);
        $instructions = ov_text($input['instrucciones'] ?? '', 60000);
        $notes = ov_text($input['notas'] ?? '', 60000);
        $equipmentIds = json_decode((string) ($input['equipos'] ?? '[]'), true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($equipmentIds) || count($equipmentIds) > 200) {
            throw new InvalidArgumentException('La selección de equipos no es válida.');
        }
        $equipmentIds = array_values(array_unique(array_map(static fn($value) => ov_id($value), $equipmentIds)));

        $conexion->begin_transaction();
        $transaction = true;
        $old = $id ? os_get($conexion, $id, true) : null;
        if ($old && $old['sellada']) { throw new RuntimeException('La orden está sellada y no se puede editar.'); }
        if ($old && (string) ($input['version'] ?? '') !== (string) $old['version']) {
            throw new RuntimeException('Otra edición modificó esta orden. Recarga la página antes de guardar.');
        }
        $saleOrderId = $old ? (int) $old['orden_venta_id'] : ov_id($input['orden_venta_id'] ?? null);
        ov_get($conexion, $saleOrderId, true);
        $source = os_source($conexion, $saleOrderId);
        if ($isServicomDelivery) {
            $deliveryRows = ov_rows($conexion, 'SELECT c.nombre, c.celular, c.correo, c.puesto,
                    COALESCE(cd.nombre, c.depto) AS departamento
                FROM empresa_contactos ec
                JOIN contactos c ON c.id = ec.id_contacto AND c.activo = 1
                LEFT JOIN catalogo_departamentos cd ON cd.id = c.id_departamento
                WHERE ec.id_empresa = ? AND ec.activo = 1 AND c.id = ?', 'ii',
                [$source['order']['empresa_id'], $deliveryContactId]);
        } else {
            $deliveryRows = ov_rows($conexion, 'SELECT d.*, c.nombre, c.celular, c.correo, c.puesto,
                    COALESCE(cd.nombre, c.depto) AS departamento
                FROM empresa_direcciones d
                JOIN empresa_direccion_contactos edc ON edc.direccion_id = d.id AND edc.activo = 1
                JOIN contactos c ON c.id = edc.contacto_id AND c.activo = 1
                LEFT JOIN catalogo_departamentos cd ON cd.id = c.id_departamento
                WHERE d.id = ? AND d.empresa_id = ? AND c.id = ?', 'iii',
                [$deliveryAddressId, $source['order']['empresa_id'], $deliveryContactId]);
        }
        if (!$deliveryRows) {
            throw new InvalidArgumentException('El contacto seleccionado no está asociado con la dirección de entrega.');
        }
        $delivery = $deliveryRows[0];
        $deliveryContact = trim((string) $delivery['nombre']);
        $deliveryPosition = trim((string) $delivery['puesto']);
        $deliveryDepartment = trim((string) $delivery['departamento']);
        $deliveryPhone = trim((string) $delivery['celular']);
        $deliveryEmail = trim((string) $delivery['correo']);
        $deliveryAddress = $isServicomDelivery ? OS_SERVICOM_DELIVERY_ADDRESS : os_address($delivery);

        if ($old) {
            ov_query($conexion, 'UPDATE ordenes_servicio SET fecha_generacion = ?, tipo = ?,
                estatus = ?, entrega_direccion_id = ?, entrega_contacto_id = ?,
                entrega_contacto = ?, entrega_puesto = ?, entrega_departamento = ?,
                entrega_telefono = ?, entrega_correo = ?,
                entrega_direccion = ?, instrucciones = ?, notas = ?,
                updated_at = CURRENT_TIMESTAMP, version = version + 1 WHERE id = ?', 'sssiissssssssi',
                [$generationDate, $type, $status, $deliveryAddressId, $deliveryContactId,
                $deliveryContact, $deliveryPosition, $deliveryDepartment, $deliveryPhone, $deliveryEmail,
                $deliveryAddress, $instructions, $notes, $id])->close();
        } else {
            $number = reservarFolioComercial($conexion, 'OS', $generationDate);
            ov_query($conexion, 'INSERT INTO ordenes_servicio
                (numero_servicio, orden_venta_id, fecha_generacion, tipo, estatus,
                 fiscal_razon_social, fiscal_rfc, fiscal_regimen, fiscal_direccion,
                 entrega_direccion_id, entrega_contacto_id,
                 entrega_contacto, entrega_puesto, entrega_departamento,
                 entrega_telefono, entrega_correo, entrega_direccion,
                 instrucciones, notas)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', 'sisssssssiissssssss',
                [$number, $saleOrderId, $generationDate, $type, $status,
                $source['fiscal']['razon_social'], $source['fiscal']['rfc'],
                $source['fiscal']['regimen'], $source['fiscal']['direccion'],
                $deliveryAddressId, $deliveryContactId,
                $deliveryContact, $deliveryPosition, $deliveryDepartment,
                $deliveryPhone, $deliveryEmail, $deliveryAddress,
                $instructions, $notes])->close();
            $id = (int) $conexion->insert_id;
        }

        // Conserva los identificadores usados por informes y actualiza solo la selección de la orden.
        $existingEquipment = ov_rows($conexion, 'SELECT id, empresa_equipo_id FROM orden_servicio_equipos
            WHERE orden_servicio_id = ?', 'i', [$id]);
        $existingByEquipment = [];
        foreach ($existingEquipment as $existing) {
            $equipmentId = (int) $existing['empresa_equipo_id'];
            $existingByEquipment[$equipmentId] = (int) $existing['id'];
            if (!in_array($equipmentId, $equipmentIds, true)) {
                $reports = ov_rows($conexion, 'SELECT id FROM informes_metrologicos WHERE orden_servicio_equipo_id = ? LIMIT 1',
                    'i', [(int) $existing['id']]);
                if ($reports) throw new InvalidArgumentException('No se puede retirar un equipo que tiene informes metrológicos asociados.');
                ov_query($conexion, 'DELETE FROM orden_servicio_equipos WHERE id = ?', 'i', [(int) $existing['id']])->close();
            }
        }
        $position = 0;
        foreach ($equipmentIds as $equipmentId) {
            $position++;
            if (isset($existingByEquipment[$equipmentId])) {
                ov_query($conexion, 'UPDATE orden_servicio_equipos SET posicion = ? WHERE id = ?', 'ii',
                    [$position, $existingByEquipment[$equipmentId]])->close();
            } else {
                os_insert_equipment($conexion, $id, (int) $source['order']['empresa_id'], $equipmentId, $position);
            }
        }
        ov_query($conexion, 'UPDATE ordenes_venta SET updated_at = CURRENT_TIMESTAMP,
            version = version + 1 WHERE id = ?', 'i', [$saleOrderId])->close();
        if ($status === 'completada') {
            os_complete_sale_order($conexion, $saleOrderId);
        }
        $result = ['order' => os_get($conexion, $id)];
        $conexion->commit();
        $transaction = false;
    }

    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    if ($transaction && isset($conexion)) {
        $conexion->rollback();
    }
    $status = 500;
    $message = 'No se pudo completar la operación. Intenta nuevamente.';
    if ($error instanceof JsonException || $error instanceof InvalidArgumentException) {
        $status = 422;
        $message = $error instanceof JsonException ? 'La selección de equipos no es válida.' : $error->getMessage();
    } elseif ($error instanceof OutOfBoundsException) {
        $status = 404;
        $message = $error->getMessage();
    } elseif ($error instanceof RuntimeException) {
        $status = 409;
        $message = $error->getMessage();
    } elseif ($error instanceof mysqli_sql_exception) {
        error_log('Órdenes de servicio: error SQL ' . $error->getCode());
    } else {
        error_log('Órdenes de servicio: ' . get_class($error) . ' en línea ' . $error->getLine() . ': ' . $error->getMessage());
    }
    http_response_code($status);
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
} finally {
    if (isset($conexion) && $conexion instanceof mysqli) {
        $conexion->close();
    }
}
