<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth/bootstrap.php';
require_once __DIR__ . '/../helpers/folio_informe.php';
require_once __DIR__ . '/datos_maestros.php';
require_once __DIR__ . '/../documentos/informe_storage.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
$user = auth_require_permission('informes');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Ejecuta consultas parametrizadas del módulo.
function informe_query(mysqli $db, string $sql, string $types = '', array $args = []): mysqli_stmt
{
    $stmt = $db->prepare($sql);
    if ($types !== '') $stmt->bind_param($types, ...$args);
    $stmt->execute();
    return $stmt;
}

// Recupera filas de una consulta parametrizada.
function informe_rows(mysqli $db, string $sql, string $types = '', array $args = []): array
{
    $stmt = informe_query($db, $sql, $types, $args);
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

// Vuelve a autenticar la contraseña de un administrador activo sin guardarla en sesión.
function informe_verificar_clave_admin(int $userId, string $password): bool
{
    if ($password === '' || strlen($password) > 128) return false;
    $rows = informe_rows(auth_db(), 'SELECT password_hash FROM usuarios
        WHERE id = ? AND rol = \'administrador\' AND estado = \'activo\' LIMIT 1', 'i', [$userId]);
    return $rows && password_verify($password, (string) $rows[0]['password_hash']);
}

// Verifica que el equipo pertenezca a la orden y recupera su empresa por la venta.
function informe_equipo(mysqli $db, int $order, int $equipment): array
{
    $rows = informe_rows($db, 'SELECT oe.*, os.numero_servicio, ov.empresa_id, ov.numero_venta,
        COALESCE(NULLIF(e.razon_social, \'\'), e.empresa) AS empresa
        FROM orden_servicio_equipos oe JOIN ordenes_servicio os ON os.id = oe.orden_servicio_id
        JOIN ordenes_venta ov ON ov.id = os.orden_venta_id JOIN empresas e ON e.id_e = ov.empresa_id
        WHERE os.id = ? AND oe.id = ?', 'ii', [$order, $equipment]);
    if (!$rows) throw new InvalidArgumentException('Selecciona un equipo perteneciente a la orden de servicio.');
    return $rows[0];
}

// Identifica las seis filas históricas, que ya incluían la lectura cero.
function informe_exactitud_compatible(array $data): array
{
    foreach (['inicial', 'final'] as $phase) {
        $prefix = "{$phase}_exactitud";
        if (isset($data["{$prefix}_puntos"]) || !isset($data["{$prefix}_carga_0"]) || $data["{$prefix}_carga_0"] === '') continue;
        $data["{$prefix}_puntos"] = '5';
    }
    return $data;
}

// Comprueba los datos mínimos requeridos al enviar o aprobar un informe.
function informe_completo(array $data, bool $permitirCeroHistorico = false): void
{
    if (empty($data['contacto_id']) || empty($data['direccion_id'])) {
        throw new InvalidArgumentException('Selecciona el contacto y la dirección antes de enviar el informe.');
    }
    $division = (float) ($data['equipo']['division_real'] ?? 0);
    if ($division <= 0 || (float) ($data['equipo']['division_verificacion'] ?? 0) <= 0
        || (float) ($data['equipo']['capacidad_maxima'] ?? 0) <= 0) {
        throw new InvalidArgumentException('El equipo requiere capacidad máxima y divisiones válidas.');
    }
    for ($i = 1; $i <= 6; $i++) {
        $status = $data["inspeccion_{$i}_estado"] ?? '';
        if (!in_array($status, ['CUMPLE', 'NO CUMPLE', 'NO APLICA'], true)
            || ($status === 'NO APLICA' && trim($data["inspeccion_{$i}_observacion"] ?? '') === '')) {
            throw new InvalidArgumentException('Completa la inspección visual y los motivos de No aplica.');
        }
    }
    foreach (['inicial', 'final'] as $phase) {
        foreach (['repetibilidad', 'excentricidad', 'exactitud'] as $test) {
            $prefix = "{$phase}_{$test}";
            if (!empty($data["{$prefix}_no_aplica"])) {
                if (trim($data["{$prefix}_motivo"] ?? '') === '') throw new InvalidArgumentException('Indica el motivo de cada prueba que no aplica.');
                continue;
            }
            $fields = $test === 'repetibilidad' ? ["{$prefix}_carga"] : [];
            if ($test === 'excentricidad') $fields[] = "{$prefix}_carga";
            $cantidad = $test === 'exactitud' ? filter_var($data["{$prefix}_puntos"] ?? 5, FILTER_VALIDATE_INT) : 5;
            if ($test === 'exactitud' && ($cantidad < 5 || $cantidad > 10)) {
                throw new InvalidArgumentException('Selecciona de cinco a diez puntos de exactitud.');
            }
            for ($i = $test === 'exactitud' && !$permitirCeroHistorico ? 0 : 1; $i <= $cantidad; $i++) {
                $fields[] = $test === 'exactitud' ? "{$prefix}_indicacion_{$i}" : "{$prefix}_lectura_{$i}";
                if ($test === 'exactitud') $fields[] = "{$prefix}_carga_{$i}";
            }
            foreach ($fields as $field) {
                if (!isset($data[$field]) || !is_numeric($data[$field]) || !is_finite((float) $data[$field])) {
                    throw new InvalidArgumentException('Completa las mediciones de las pruebas aplicables.');
                }
                $number = (float) $data[$field];
                if (str_contains($field, '_carga') && $number < 0) throw new InvalidArgumentException('Las cargas deben ser positivas.');
                if ($test === 'exactitud' && $field === "{$prefix}_carga_0" && $number != 0) {
                    throw new InvalidArgumentException('La carga del punto inicial debe ser cero.');
                }
                if ($test === 'exactitud' && str_contains($field, '_carga_') && $field !== "{$prefix}_carga_0"
                    && (($number == 0 && !$permitirCeroHistorico) || $number > (float) $data['equipo']['capacidad_maxima'])) {
                    throw new InvalidArgumentException('Las cargas de exactitud deben ser mayores que cero y no superar la capacidad máxima.');
                }
                if (str_contains($field, '_lectura_') || str_contains($field, '_indicacion_')) {
                    $multiple = $number / $division;
                    if (abs($multiple - round($multiple)) > max(1e-9, abs($multiple) * 1e-10)) {
                        throw new InvalidArgumentException('Las indicaciones deben ser múltiplos de la división real.');
                    }
                }
            }
        }
    }
}

$db = null;
try {
    $method = $_SERVER['REQUEST_METHOD'];
    $input = $method === 'POST' ? $_POST : $_GET;
    $action = (string) ($input['action'] ?? 'list');
    if ($method === 'POST' && !auth_verify_csrf($input['csrf'] ?? null)) {
        http_response_code(403);
        echo json_encode(['error' => 'La sesión cambió. Recarga la página.']);
        exit;
    }
    require __DIR__ . '/../../config/conexion.php';
    $db = $conexion;
    $db->set_charset('utf8mb4');
    if ($method === 'GET' && $action === 'orders') {
        $result = ['orders' => informe_rows($db, 'SELECT os.id, os.numero_servicio, os.entrega_direccion_id, os.entrega_contacto_id, ov.numero_venta,
            ov.empresa_id, COALESCE(NULLIF(e.razon_social, \'\'), e.empresa) AS empresa
            FROM ordenes_servicio os JOIN ordenes_venta ov ON ov.id = os.orden_venta_id
            JOIN empresas e ON e.id_e = ov.empresa_id ORDER BY os.fecha_generacion DESC, os.id DESC'),
            'equipment' => informe_rows($db, 'SELECT oe.id, oe.orden_servicio_id, oe.empresa_equipo_id, oe.descripcion, oe.marca, oe.modelo, oe.identificacion,
            i.id AS informe_id FROM orden_servicio_equipos oe LEFT JOIN informes_metrologicos i ON i.orden_servicio_equipo_id=oe.id
            ORDER BY oe.orden_servicio_id, oe.posicion')];
    } elseif ($method === 'GET' && $action === 'list') {
        $reports = informe_rows($db, "SELECT i.id, i.folio, i.fecha_informe, i.estado, i.created_at, i.datos_informe,
            os.numero_servicio, ov.numero_venta, COALESCE(NULLIF(e.razon_social, ''), e.empresa) AS empresa,
            cd.nombre AS descripcion, ee.capacidad_maxima, ee.unidad
            FROM informes_metrologicos i JOIN ordenes_servicio os ON os.id = i.orden_servicio_id
            JOIN orden_servicio_equipos oe ON oe.id = i.orden_servicio_equipo_id
            JOIN ordenes_venta ov ON ov.id = os.orden_venta_id JOIN empresas e ON e.id_e = ov.empresa_id
            LEFT JOIN empresa_equipos ee ON ee.id = oe.empresa_equipo_id AND ee.empresa_id = ov.empresa_id
            LEFT JOIN catalogo_descripciones_equipo cd ON cd.id = ee.descripcion_id
            ORDER BY i.created_at DESC, i.id DESC");
        $contactIds = [];
        foreach ($reports as &$report) {
            $data = json_decode($report['datos_informe'], true) ?: [];
            $contactId = (int) ($data['contacto_id'] ?? 0);
            $snapshot = $report['estado'] === 'aprobado' ? ($data['maestros'] ?? []) : [];
            if ($snapshot) {
                $company = $snapshot['empresa'] ?? [];
                $report['empresa'] = trim(implode(' ', array_filter([($company['razon_social'] ?? '') ?: ($company['empresa'] ?? ''), $company['regimen_capital'] ?? ''])));
                $report['contacto'] = $snapshot['contacto']['nombre'] ?? '';
                $equipment = $snapshot['equipo'] ?? [];
                $report['descripcion'] = $equipment['descripcion'] ?? $report['descripcion'];
                $report['capacidad_maxima'] = $equipment['capacidad_maxima'] ?? $report['capacidad_maxima'];
                $report['unidad'] = $equipment['unidad'] ?? $report['unidad'];
            } elseif ($contactId) {
                $contactIds[$contactId] = $contactId;
            }
            $report['_contact_id'] = $snapshot ? 0 : $contactId;
            unset($report['datos_informe']);
        }
        unset($report);
        $contacts = [];
        if ($contactIds) {
            // Los identificadores se convierten a enteros antes de consultar el catálogo.
            foreach (informe_rows($db, 'SELECT id, nombre FROM contactos WHERE id IN (' . implode(',', $contactIds) . ')') as $contact) {
                $contacts[(int) $contact['id']] = $contact['nombre'];
            }
        }
        foreach ($reports as &$report) {
            $report['contacto'] = $report['contacto'] ?? ($contacts[$report['_contact_id']] ?? '');
            unset($report['_contact_id']);
        }
        unset($report);
        $result = ['reports' => $reports];
    } elseif ($method === 'GET' && $action === 'get') {
        $rows = informe_rows($db, 'SELECT * FROM informes_metrologicos WHERE id = ?', 'i', [(int) ($input['id'] ?? 0)]);
        if (!$rows) throw new OutOfBoundsException('Informe no encontrado.');
        $report = $rows[0];
        $report['datos_informe'] = json_decode($report['datos_informe'], true, 64, JSON_THROW_ON_ERROR);
        $datos = $report['datos_informe'];
        $report['maestros'] = $report['estado'] === 'aprobado'
            ? ($datos['maestros'] ?? informe_maestros_anteriores($db, (int) $report['orden_servicio_id'], $datos))
            : informe_datos_maestros($db, (int) $report['orden_servicio_id'], (int) $report['orden_servicio_equipo_id'],
                (int) ($datos['contacto_id'] ?? 0), (int) ($datos['direccion_id'] ?? 0));
        $report['equipo'] = $report['maestros']['equipo'];
        $report['pdf_archivado'] = (bool) informe_rows($db,
            "SELECT id FROM documentos_versiones WHERE tipo_registro='informe' AND registro_id=? LIMIT 1", 'i', [(int)$report['id']]);
        $result = ['report' => $report];
    } elseif ($method === 'POST' && $action === 'authorize_edit') {
        if ($user['rol'] !== 'administrador' || !informe_verificar_clave_admin((int) $user['id'], (string) ($input['admin_password'] ?? ''))) {
            http_response_code(403);
            echo json_encode(['error' => 'La contraseña de administrador no es correcta.']);
            exit;
        }
        $rows = informe_rows($db, 'SELECT estado, version FROM informes_metrologicos WHERE id = ? LIMIT 1', 'i', [(int) ($input['id'] ?? 0)]);
        if (!$rows || $rows[0]['estado'] !== 'aprobado' || (int) $rows[0]['version'] !== (int) ($input['version'] ?? 0)) {
            throw new RuntimeException('El informe cambió o ya no está aprobado. Vuelve a abrirlo.');
        }
        $token = bin2hex(random_bytes(32));
        $_SESSION['informe_edicion_administrador'][(int) $input['id']] = [
            'hash' => hash('sha256', $token),
            'version' => (int) $rows[0]['version'],
            'expires' => time() + 600,
        ];
        $result = ['authorized' => true, 'token' => $token];
    } elseif ($method === 'POST' && in_array($action, ['save', 'approve', 'finalize'], true)) {
        $id = (int) ($input['id'] ?? 0);
        $actor = (int) $user['id'];
        if ($action === 'approve') {
            http_response_code(403);
            echo json_encode(['error' => 'Usa Finalizar y archivar desde la consulta.']);
            exit;
        }
        $db->begin_transaction();
        if ($id) {
            $rows = informe_rows($db, 'SELECT * FROM informes_metrologicos WHERE id = ? FOR UPDATE', 'i', [$id]);
            if (!$rows) throw new OutOfBoundsException('Informe no encontrado.');
            $old = $rows[0];
            if ((int) ($input['version'] ?? 0) !== (int) $old['version']) throw new RuntimeException('El informe cambió. Vuelve a abrirlo.');
            if ($action === 'send' && $old['estado'] === 'pendiente_aprobacion') {
                throw new InvalidArgumentException('Este informe ya fue enviado para aprobación. No se puede enviar una segunda vez.');
            }
            $order = (int) $old['orden_servicio_id'];
            $equipment = (int) $old['orden_servicio_equipo_id'];
        } else {
            if (!in_array($action, ['save', 'send'], true)) throw new InvalidArgumentException('Guarda primero el informe.');
            $old = null;
            $order = (int) ($input['orden_id'] ?? 0);
            $equipment = (int) ($input['equipo_id'] ?? 0);
            if (informe_rows($db, 'SELECT id FROM informes_metrologicos WHERE orden_servicio_equipo_id=?', 'i', [$equipment])) {
                throw new InvalidArgumentException('Este equipo ya tiene un informe. Abre el informe existente.');
            }
        }
        $edicionAprobada = $old && $old['estado'] === 'aprobado';
        $tokenEdicion = $_SESSION['informe_edicion_administrador'][$id] ?? null;
        $tokenEdicionValido = $edicionAprobada && is_array($tokenEdicion)
            && (int) ($tokenEdicion['expires'] ?? 0) >= time()
            && (int) ($tokenEdicion['version'] ?? 0) === (int) $old['version']
            && hash_equals((string) ($tokenEdicion['hash'] ?? ''), hash('sha256', (string) ($input['admin_edit_token'] ?? '')));
        if ($edicionAprobada) {
            $db->rollback();
            http_response_code(403);
            echo json_encode(['error' => 'Solo un administrador puede guardar cambios en un informe aprobado después de confirmar su contraseña.']);
            exit;
        }
        if ($edicionAprobada) {
            $revisionReason=trim((string)($input['motivo_revision'] ?? ''));
            if ($revisionReason === '' || strlen($revisionReason)>500) throw new InvalidArgumentException('Indica el motivo de la revisión.');
        }
        $source = informe_equipo($db, $order, $equipment);
        if ($action === 'finalize') {
            if (!$old || $old['estado'] === 'aprobado') throw new InvalidArgumentException('El informe ya está finalizado o no existe.');
            $datos = informe_exactitud_compatible(json_decode($old['datos_informe'], true, 64, JSON_THROW_ON_ERROR));
            $datos['maestros'] = informe_datos_maestros($db, $order, $equipment, (int)($datos['contacto_id'] ?? 0), (int)($datos['direccion_id'] ?? 0));
            $datos['equipo'] = $datos['maestros']['equipo'];
            informe_completo($datos);
            $faltantes = [];
            $m = $datos['maestros'];
            if (empty($old['folio']) || empty($old['fecha_informe'])) $faltantes[] = 'Folio o fecha';
            if (empty($m['empresa']['razon_social']) && empty($m['empresa']['empresa'])) $faltantes[] = 'Razón social';
            if (empty($m['contacto']['nombre'])) $faltantes[] = 'Nombre del contacto';
            if (!filter_var($m['contacto']['correo'] ?? '', FILTER_VALIDATE_EMAIL)) $faltantes[] = 'Correo del contacto';

            foreach (['empresa'=>'Empresa','contacto'=>'Contacto','direccion'=>'Dirección'] as $key=>$label) {
                if (empty($m[$key])) $faltantes[] = $label;
            }
            foreach (['descripcion'=>'Descripción','marca'=>'Marca','modelo'=>'Modelo','identificacion'=>'ID',
                'numero_serie'=>'Serie','unidad'=>'Unidad','ubicacion'=>'Ubicación','capacidad_maxima'=>'Max',
                'division_real'=>'d','division_verificacion'=>'e','clase_exactitud'=>'Clase'] as $key=>$label)
                if (!isset($datos['equipo'][$key]) || trim((string)$datos['equipo'][$key]) === '') $faltantes[] = 'Instrumento: '.$label;
            if (trim((string)($datos['cierre_servicio'] ?? '')) === '') $faltantes[] = 'Cierre del servicio';
            if ($faltantes) throw new InvalidArgumentException('Pendiente: '.implode(', ', $faltantes));
        }

        $reason = null;
        if ($action === 'approve' || $action === 'finalize') {
            if ($action === 'approve' && (!$old || $old['estado'] !== 'pendiente_aprobacion')) throw new InvalidArgumentException('El estado del informe no permite aprobarlo.');
            $datosOriginales = json_decode($old['datos_informe'], true, 64, JSON_THROW_ON_ERROR);
            $esHistorico = !isset($datosOriginales['inicial_exactitud_indicacion_0'])
                || $datosOriginales['inicial_exactitud_indicacion_0'] === '';
            $datos = informe_exactitud_compatible($datosOriginales);
            $datos['maestros'] = informe_datos_maestros($db, $order, $equipment, (int) ($datos['contacto_id'] ?? 0), (int) ($datos['direccion_id'] ?? 0));
            $datos['equipo'] = $datos['maestros']['equipo'];
            informe_completo($datos, $esHistorico);
            $json = json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            informe_query($db, "UPDATE informes_metrologicos SET datos_informe=?, estado='aprobado', aprobado_por=?, aprobado_at=NOW(), version=version+1 WHERE id=?", 'sii', [$json, $actor, $id])->close();
            $historyAction = $action === 'finalize' ? 'finalizar' : 'aprobar';
        } else {
            $date = (string) ($input['fecha'] ?? '');
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$parsed || $parsed->format('Y-m-d') !== $date) throw new InvalidArgumentException('La fecha no es válida.');
            $data = json_decode((string) ($input['datos'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($data) || count($data) > 400) throw new InvalidArgumentException('Los datos del informe no son válidos.');
            foreach ($data as $key => $value) {
                if (in_array($key, ['contacto_id', 'direccion_id'], true) && is_string($value) && ($value === '' || ctype_digit($value))) continue;
                if (!is_string($key) || !preg_match('/^(inspeccion_[1-6]_(estado|observacion|resultado)|(?:inicial|final)_(?:repetibilidad|excentricidad|exactitud)_[a-z0-9_]+|cierre_servicio)$/D', $key)
                    || !is_string($value) || strlen($value) > 20000) throw new InvalidArgumentException('Un campo del informe no es válido.');
            }
            foreach (['inicial', 'final'] as $fase) {
                $campoCero = "{$fase}_exactitud_carga_0";
                if (array_key_exists($campoCero, $data)) $data[$campoCero] = '0';
            }
            if (!$edicionAprobada && !empty($data['direccion_id']) && !informe_rows($db, 'SELECT id FROM empresa_direcciones WHERE id=? AND empresa_id=?', 'ii', [(int) $data['direccion_id'], (int) $source['empresa_id']])) {
                throw new InvalidArgumentException('La dirección no pertenece a la empresa de la orden.');
            }
            if (!$edicionAprobada && !empty($data['contacto_id']) && !informe_rows($db, 'SELECT id_contacto FROM empresa_contactos WHERE id_contacto=? AND id_empresa=? AND activo=1', 'ii', [(int) $data['contacto_id'], (int) $source['empresa_id']])) {
                throw new InvalidArgumentException('El contacto no pertenece a la empresa de la orden.');
            }
            if ($edicionAprobada) {
                $previous = json_decode($old['datos_informe'], true, 64, JSON_THROW_ON_ERROR);
                $data['equipo'] = $previous['equipo'] ?? $source;
                if (isset($previous['maestros'])) {
                    $data['maestros'] = $previous['maestros'];
                    $data['contacto_id'] = $previous['contacto_id'] ?? '';
                    $data['direccion_id'] = $previous['direccion_id'] ?? '';
                } else {
                    $data['maestros'] = informe_maestros_anteriores($db, $order, $previous);
                    $data['maestros']['equipo'] = $data['equipo'];
                    $data['contacto_id'] = $previous['contacto_id'] ?? '';
                    $data['direccion_id'] = $previous['direccion_id'] ?? '';
                }
            } else {
                $data['maestros'] = informe_datos_maestros($db, $order, $equipment, (int) ($data['contacto_id'] ?? 0), (int) ($data['direccion_id'] ?? 0));
                $data['equipo'] = $data['maestros']['equipo'];
            }
            if ($action === 'send') informe_completo($data);
            $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $mantenerPendiente = $old && $old['estado'] === 'pendiente_aprobacion' && $action === 'save';
            $state = $edicionAprobada ? 'aprobado' : ($mantenerPendiente || $action === 'send' ? 'pendiente_aprobacion' : 'borrador');
            if (!$old) {
                $folio = reservarSiguienteFolioInforme($date);
                informe_query($db, 'INSERT INTO informes_metrologicos (orden_servicio_id, orden_servicio_equipo_id, folio, fecha_informe, estado, datos_informe, creado_por, enviado_por, enviado_at) VALUES (?,?,?,?,?,?,?,IF(?=1,?,NULL),IF(?=1,NOW(),NULL))', 'iissssiiii', [$order, $equipment, $folio, $date, $state, $json, $actor, (int) ($action === 'send'), $actor, (int) ($action === 'send')])->close();
                $id = (int) $db->insert_id;
                $historyAction = $action === 'send' ? 'enviar' : 'crear';
            } else {
                if ($edicionAprobada) {
                    informe_query($db, 'UPDATE informes_metrologicos SET fecha_informe=?, datos_informe=?, version=version+1 WHERE id=?', 'ssi', [$date, $json, $id])->close();
                    $historyAction = '';
                } elseif ($mantenerPendiente) {
                    informe_query($db, 'UPDATE informes_metrologicos SET fecha_informe=?, estado=?, datos_informe=?, version=version+1 WHERE id=?', 'sssi', [$date, $state, $json, $id])->close();
                    $historyAction = 'guardar';
                } else {
                    informe_query($db, 'UPDATE informes_metrologicos SET fecha_informe=?, estado=?, datos_informe=?, enviado_por=IF(?=1,?,NULL), enviado_at=IF(?=1,NOW(),NULL), version=version+1 WHERE id=?', 'sssiiii', [$date, $state, $json, (int) ($action === 'send'), $actor, (int) ($action === 'send'), $id])->close();
                    $historyAction = $action === 'send' ? 'enviar' : 'guardar';
                }
            }
        }
        if (!$edicionAprobada) {
            informe_query($db, 'INSERT INTO informe_metrologico_historial (informe_id, usuario_id, accion, datos_anteriores, motivo) VALUES (?,?,?,?,?)', 'iisss', [$id, $actor, $historyAction, $old['datos_informe'] ?? null, $reason])->close();
        }
        $db->commit();
        if ($action === 'approve' || $action === 'finalize' || $edicionAprobada) {
            // El generador consulta una conexión independiente y necesita datos confirmados.
            try {
                $db->begin_transaction();
                documentosArchivarInforme($db, $id, $actor, $edicionAprobada ? ($input['motivo_revision'] ?? 'Edición administrativa') : null);
                $db->commit();
            } catch (Throwable $archiveError) {
                $db->rollback();
                error_log('Archivo informe: ' . $archiveError->getMessage());
                $result = ['id'=>$id, 'advertencia'=>'El informe quedó aprobado, pero no se pudo archivar el PDF. Se reintentará al abrir la consulta como administrador.'];
                echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                exit;
            }
        }
        if ($edicionAprobada) unset($_SESSION['informe_edicion_administrador'][$id]);
        $result = ['id' => $id];
    } else throw new InvalidArgumentException('Acción no válida.');
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    if ($db instanceof mysqli) { try { $db->rollback(); } catch (Throwable $ignored) {} }
    http_response_code($error instanceof InvalidArgumentException ? 422 : ($error instanceof OutOfBoundsException ? 404 : 409));
    $message = $error instanceof mysqli_sql_exception ? 'No fue posible guardar o consultar el informe.' : $error->getMessage();
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
}
