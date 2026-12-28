<?php
declare(strict_types=1);

require __DIR__ . '/common.php';
require_once __DIR__ . '/firmas.php';
require_once __DIR__ . '/../documentos/orden_storage.php';
require_once __DIR__ . '/../documentos/versiones.php';
require_once __DIR__ . '/../helpers/folio_comercial.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$transaction = false;
$archivosSello = [];

try {
    $method = $_SERVER['REQUEST_METHOD'];
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        throw new InvalidArgumentException('Método no permitido.');
    }
    $input = $method === 'POST' ? $_POST : $_GET;
    $action = (string) ($input['action'] ?? 'list');
    if (!in_array($action, $method === 'GET' ? ['list', 'get', 'source'] : ['save', 'status', 'equipment_add', 'seal', 'authorize_edit', 'work'], true)) {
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
            os.fecha_generacion, os.fecha_programacion, o.descripcion_corta, os.tipo, os.estatus, os.version,
            COALESCE(ct.nombre, os.entrega_contacto) AS entrega_contacto,
            os.updated_at, (SELECT MAX(v.version_documental) FROM documentos_versiones v WHERE v.tipo_registro=\'orden_servicio\' AND v.registro_id=os.id) AS version_documental, (s.orden_servicio_id IS NOT NULL) AS sellada, s.datos AS sello_datos, ov.id AS orden_venta_id, ov.numero_venta,
            ov.empresa_id,
            CONCAT_WS(\' \', COALESCE(NULLIF(TRIM(e.razon_social), \'\'), e.empresa, ov.empresa_nombre), NULLIF(TRIM(e.regimen_capital), \'\')) AS empresa_nombre
            FROM ordenes_servicio os
            LEFT JOIN orden_servicio_sellos s ON s.orden_servicio_id = os.id
            JOIN ordenes_venta ov ON ov.id = os.orden_venta_id
            LEFT JOIN oportunidades_comerciales o ON o.id = ov.oportunidad_id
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
        $canEdit = os_admin_authorized((int) $order['id'], (int) $order['version']);
        $source = $order['sellada'] && !$canEdit
            ? ['addresses' => [], 'contacts' => [], 'company_contacts' => [], 'equipment' => []]
            : os_source($conexion, (int) $order['orden_venta_id']);
        $archived = ov_rows($conexion, "SELECT d.id, t.carpeta FROM documentos d
            JOIN documentos_relaciones r ON r.documento_id=d.id JOIN documentos_tipos t ON t.id=d.tipo_id
            WHERE r.tipo_registro='orden_servicio' AND r.registro_id=? AND d.empresa_id=? AND d.activo=1",
            'ii', [(int)$order['id'], (int)$order['empresa_id']]);
        $order['documentos_sellados'] = array_values(array_unique(array_column($archived, 'carpeta')));
        $result = [
            'order' => $order,
            'edicion_autorizada' => os_admin_authorized((int) $order['id'], (int) $order['version']),
            'huella' => os_fingerprint($order),
            'addresses' => $source['addresses'],
            'contacts' => $source['contacts'],
            'company_contacts' => $source['company_contacts'],
            'available_equipment' => $source['equipment'],
        ];
    } elseif ($action === 'source') {
        $result = os_source($conexion, ov_id($input['orden_venta_id'] ?? null));
    } elseif ($action === 'work') {
        $id = ov_id($input['id'] ?? null);
        $work = ov_text($input['trabajos_realizados'] ?? '', 60000);
        $conexion->begin_transaction();
        $transaction = true;
        $order = os_get($conexion, $id, true);
        if ($order['sellada']) throw new RuntimeException('La orden sellada requiere edición de administrador.');
        if ((string) ($input['version'] ?? '') !== (string) $order['version']) {
            throw new RuntimeException('La orden cambió. Recarga antes de guardar.');
        }
        $notes = array_key_exists('notas', $input) ? ov_text($input['notas'], 60000) : $order['notas'];
        ov_query($conexion, 'UPDATE ordenes_servicio SET trabajos_realizados = ?, notas = ?, version = version + 1,
            updated_at = CURRENT_TIMESTAMP WHERE id = ?', 'ssi', [$work, $notes, $id])->close();
        $updated = os_get($conexion, $id);
        $result = ['order' => $updated, 'huella' => os_fingerprint($updated)];
        $conexion->commit();
        $transaction = false;
    } elseif ($action === 'authorize_edit') {
        $id = ov_id($input['id'] ?? null);
        if (!os_admin_password((string) ($input['admin_password'] ?? ''))) {
            http_response_code(403);
            echo json_encode(['error' => 'Se requiere la contraseña del administrador activo.']);
            exit;
        }
        $order = os_get($conexion, $id);
        if (!$order['sellada'] || (int) $order['version'] !== (int) ($input['version'] ?? 0)) {
            throw new RuntimeException('La orden cambió. Recarga antes de editar.');
        }
        $_SESSION['os_edicion_admin'][$id] = ['version' => (int) $order['version'], 'expires' => time() + 600];
        $result = ['authorized' => true];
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
        os_validar_sellado($order);
        if (trim((string)($order['trabajos_realizados'] ?? '')) === '') {
            throw new InvalidArgumentException('Guarda los trabajos realizados antes de sellar la orden.');
        }
        $clientSignature = os_firma_png((string) ($input['firma_cliente'] ?? ''));
        $technicianSignature = os_firma_png((string) ($input['firma_tecnico'] ?? ''));
        $clientName = trim((string) ($input['nombre_cliente'] ?? ''));
        $technicianName = trim((string) ($input['nombre_tecnico'] ?? ''));
        if ($clientName === '' || $technicianName === '' || strlen($clientName) > 200 || strlen($technicianName) > 200
            || ($input['consentimiento'] ?? '') !== '1') {
            throw new InvalidArgumentException('Indica ambos firmantes y confirma su aceptación.');
        }
        $order['firmas'] = [
            'cliente' => ['nombre' => $clientName, 'sha256' => hash('sha256', $clientSignature)],
            'tecnico' => ['nombre' => $technicianName, 'sha256' => hash('sha256', $technicianSignature)],
            'consentimiento' => true, 'fecha' => date('Y-m-d H:i:s')
        ];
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
        $order['sellado_at'] = $order['firmas']['fecha'];
        $dir = documentosCarpetaOrden($order);
        $pdf = documentosPdfOrden($order, $clientSignature, $technicianSignature);
        if (!str_starts_with($pdf['bytes'] ?? '', '%PDF-')) throw new RuntimeException('No se pudo generar el PDF firmado.');
        $folio = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $order['numero_servicio']);
        foreach ([
            [$folio . '.pdf', $pdf['bytes'], 'application/pdf', 'Ordenes de servicio'],
            [$folio . '_cliente.png', $clientSignature, 'image/png', 'Firmas'],
            [$folio . '_tecnico.png', $technicianSignature, 'image/png', 'Firmas']
        ] as [$name, $bytes, $mime, $type]) {
            $archivosSello[] = documentosRegistrarOrden($conexion, $order, $dir, $name, $bytes, $mime, $type, $actor);
        }
        // El primer PDF firmado permanece como evidencia de aceptación.
        $versionRows = ov_rows($conexion, "SELECT d.id FROM documentos d JOIN documentos_relaciones r ON r.documento_id=d.id
            JOIN documentos_tipos t ON t.id=d.tipo_id WHERE r.tipo_registro='orden_servicio'
            AND r.registro_id=? AND t.carpeta='Ordenes de servicio' AND d.mime_type='application/pdf' ORDER BY d.id DESC LIMIT 1", 'i', [$id]);
        if (!$versionRows) throw new RuntimeException('No se registró el PDF firmado.');
        ov_query($conexion, "INSERT INTO documentos_versiones (documento_id,tipo_registro,registro_id,version_documental,responsable_id) VALUES (?,'orden_servicio',?,1,?)", 'iii', [(int)$versionRows[0]['id'],$id,$actor])->close();
        $snapshot = json_encode($order, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        ov_query($conexion, 'INSERT INTO orden_servicio_sellos (orden_servicio_id, datos, aprobado_por)
            VALUES (?, ?, ?)', 'isi', [$id, $snapshot, $actor])->close();
        ov_query($conexion, 'UPDATE ordenes_servicio SET version = version + 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?', 'i', [$id])->close();
        $sealedOrder = os_get($conexion, $id);
        $result = ['order' => $sealedOrder, 'huella' => os_fingerprint($sealedOrder)];
        $result['pdf_url'] = '../backend/documentos/ordenes_servicio.php?accion=pdf_sellado&orden_id=' . $id;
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
        $scheduledDate = trim((string) ($input['fecha_programacion'] ?? ''));
        $scheduledDate = $scheduledDate === '' ? null : ov_date($scheduledDate);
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
        $work = ov_text($input['trabajos_realizados'] ?? '', 60000);
        $notes = ov_text($input['notas'] ?? '', 60000);
        $equipmentIds = json_decode((string) ($input['equipos'] ?? '[]'), true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($equipmentIds) || count($equipmentIds) > 200) {
            throw new InvalidArgumentException('La selección de equipos no es válida.');
        }
        $equipmentIds = array_values(array_unique(array_map(static fn($value) => ov_id($value), $equipmentIds)));

        $conexion->begin_transaction();
        $transaction = true;
        $old = $id ? os_get($conexion, $id, true) : null;
        if ($old && !array_key_exists('instrucciones', $input)) $instructions = $old['instrucciones'] ?? '';
        $adminEdit = $old && $old['sellada'] && os_admin_authorized($id, (int) $old['version']);
        if ($old && $old['sellada'] && !$adminEdit) { throw new RuntimeException('La orden sellada requiere autorización de administrador.'); }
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
            ov_query($conexion, 'UPDATE ordenes_servicio SET fecha_generacion = ?, fecha_programacion = ?, tipo = ?,
                estatus = ?, entrega_direccion_id = ?, entrega_contacto_id = ?,
                entrega_contacto = ?, entrega_puesto = ?, entrega_departamento = ?,
                entrega_telefono = ?, entrega_correo = ?,
                entrega_direccion = ?, instrucciones = ?, trabajos_realizados = ?, notas = ?,
                updated_at = CURRENT_TIMESTAMP, version = version + 1 WHERE id = ?', ('ssss' . 'ii' . str_repeat('s', 9) . 'i'),
                [$generationDate, $scheduledDate, $type, $status, $deliveryAddressId, $deliveryContactId,
                $deliveryContact, $deliveryPosition, $deliveryDepartment, $deliveryPhone, $deliveryEmail,
                $deliveryAddress, $instructions, $work, $notes, $id])->close();
        } else {
            $number = reservarFolioComercial($conexion, 'OS', $generationDate);
            ov_query($conexion, 'INSERT INTO ordenes_servicio
                (numero_servicio, orden_venta_id, fecha_generacion, fecha_programacion, tipo, estatus,
                 fiscal_razon_social, fiscal_rfc, fiscal_regimen, fiscal_direccion,
                 entrega_direccion_id, entrega_contacto_id,
                 entrega_contacto, entrega_puesto, entrega_departamento,
                 entrega_telefono, entrega_correo, entrega_direccion,
                 instrucciones, trabajos_realizados, notas)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', ('si' . str_repeat('s', 8) . 'ii' . str_repeat('s', 9)),
                [$number, $saleOrderId, $generationDate, $scheduledDate, $type, $status,
                $source['fiscal']['razon_social'], $source['fiscal']['rfc'],
                $source['fiscal']['regimen'], $source['fiscal']['direccion'],
                $deliveryAddressId, $deliveryContactId,
                $deliveryContact, $deliveryPosition, $deliveryDepartment,
                $deliveryPhone, $deliveryEmail, $deliveryAddress,
                $instructions, $work, $notes])->close();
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
        if ($adminEdit) {
            $updated = os_get($conexion, $id, false, true);
            os_validar_sellado($updated);
            $reason = trim((string)($input['motivo_revision'] ?? ''));
            $name = trim((string)($input['nombre_responsable'] ?? ''));
            if ($reason === '' || strlen($reason)>500 || $name === '' || strlen($name)>200)
                throw new InvalidArgumentException('Indica el motivo y el responsable de la nueva versión.');
            $signature = os_firma_png((string)($input['firma_responsable'] ?? ''));
            $prior = documentosVersionArchivo($conexion, 'orden_servicio', $id);
            $updated['revision_documental'] = (int)$prior['version_documental'] + 1;
            $updated['motivo_revision'] = $reason;
            $updated['firmas'] = ['tecnico'=>['nombre'=>$name,'sha256'=>hash('sha256',$signature)],
                'cliente'=>['nombre'=>''], 'fecha'=>date('Y-m-d H:i:s')];
            $pdf = documentosPdfOrden($updated, '', $signature);
            documentosVersionGuardar($conexion, $updated, 'orden_servicio', $id, $pdf['bytes'], (int)auth_current_user()['id'], $reason);
            ov_query($conexion, 'UPDATE orden_servicio_sellos SET datos = ?, aprobado_por = ?, aprobado_at = CURRENT_TIMESTAMP WHERE orden_servicio_id = ?',
                'sii', [json_encode($updated, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), (int) auth_current_user()['id'], $id])->close();
            unset($_SESSION['os_edicion_admin'][$id]);
        }
        $result = ['order' => os_get($conexion, $id)];
        $conexion->commit();
        $transaction = false;
    }

    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    if ($transaction && isset($conexion)) {
        $conexion->rollback();
        foreach ($archivosSello as $archivo) { if (is_file($archivo)) unlink($archivo); }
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
