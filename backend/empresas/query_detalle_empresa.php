<?php
require_once __DIR__ . '/../auth/bootstrap.php';
auth_require_permission('clientes');
$id = filter_var(trim(file_get_contents('php://input')), FILTER_VALIDATE_INT);

require (__DIR__ . "/../../config/conexion.php");

header('Content-Type: application/json; charset=utf-8');

if ($id === false || $id < 1) {
    http_response_code(422);
    echo json_encode(['error' => 'Empresa no valida']);
    mysqli_close($conexion);
    exit;
}

$consultaEmpresa = $conexion->prepare(
    'SELECT id_e, empresa, razon_social, rfc, rol, actividad_economica,
            regimen_fiscal_codigo, regimen_fiscal_descripcion, regimen_capital,
            tipo_persona, giro_mercantil, mercado, telefono_principal,
            email_principal, pagina_web, estatus, origen_registro, estado_comercial, observaciones,
            created_at, updated_at, version
     FROM empresas
     WHERE id_e = ?
     LIMIT 1'
);
$consultaEmpresa->bind_param('i', $id);
$consultaEmpresa->execute();
$empresa = $consultaEmpresa->get_result()->fetch_assoc();
$consultaEmpresa->close();

if ($empresa === null) {
    http_response_code(404);
    echo json_encode(['error' => 'Empresa no encontrada']);
    mysqli_close($conexion);
    exit;
}

$consultaDirecciones = $conexion->prepare(
    'SELECT id, tipo_direccion, alias, es_principal, calle, numero_exterior,
            numero_interior, colonia, localidad, municipio, ciudad, estado,
            codigo_postal, pais, entre_calles, referencia, enlace_maps, version
     FROM empresa_direcciones
     WHERE empresa_id = ?
     ORDER BY tipo_direccion, es_principal DESC, id ASC'
);
$consultaDirecciones->bind_param('i', $id);
$consultaDirecciones->execute();
$direcciones = $consultaDirecciones->get_result()->fetch_all(MYSQLI_ASSOC);
$consultaDirecciones->close();

$consultaContactos = $conexion->prepare(
    'SELECT c.id, c.nombre, c.celular, c.correo,
            COALESCE(d.nombre, c.depto) AS departamento,
            c.puesto, c.activo, ec.es_principal
     FROM empresa_contactos ec
     INNER JOIN contactos c ON c.id = ec.id_contacto
     LEFT JOIN catalogo_departamentos d ON d.id = c.id_departamento
     WHERE ec.id_empresa = ?
       AND ec.activo = 1
     ORDER BY ec.es_principal DESC, c.nombre ASC, c.id ASC'
);
$consultaContactos->bind_param('i', $id);
$consultaContactos->execute();
$contactos = $consultaContactos->get_result()->fetch_all(MYSQLI_ASSOC);
$consultaContactos->close();

$consultaContactosDisponibles = $conexion->prepare(
    'SELECT c.id, c.nombre, c.fecha_creacion
     FROM contactos c
     LEFT JOIN empresa_contactos actual
       ON actual.id_contacto = c.id AND actual.id_empresa = ? AND actual.activo = 1
     WHERE c.activo = 1 AND actual.id IS NULL
     ORDER BY c.fecha_creacion DESC, c.id DESC'
);
$consultaContactosDisponibles->bind_param('i', $id);
$consultaContactosDisponibles->execute();
$contactosDisponibles = $consultaContactosDisponibles->get_result()->fetch_all(MYSQLI_ASSOC);
$consultaContactosDisponibles->close();

$consultaEquipos = $conexion->prepare(
    'SELECT ee.id, ee.direccion_id, COALESCE(ee.ubicacion, \'\') AS ubicacion,
            COALESCE(ee.modelo, \'\') AS modelo,
            COALESCE(ee.identificacion, \'\') AS identificacion,
            COALESCE(ee.numero_serie, \'\') AS numero_serie,
            ee.tipo_equipo, ee.valor_nominal, ee.material_fabricacion, ee.unidad, ee.capacidad_maxima, ee.division_real, ee.division_verificacion,
            COALESCE(ee.clase_exactitud, \'\') AS clase_exactitud, ee.estatus, ee.version,
            COALESCE(cd.nombre, \'\') AS descripcion, COALESCE(cm.nombre, \'\') AS marca
     FROM empresa_equipos ee
     LEFT JOIN catalogo_descripciones_equipo cd ON cd.id = ee.descripcion_id
     LEFT JOIN catalogo_marcas_equipo cm ON cm.id = ee.marca_id
     WHERE ee.empresa_id = ?
     ORDER BY ee.direccion_id ASC, cd.nombre ASC, ee.identificacion ASC, ee.id ASC'
);
$consultaEquipos->bind_param('i', $id);
$consultaEquipos->execute();
$equipos = $consultaEquipos->get_result()->fetch_all(MYSQLI_ASSOC);
$consultaEquipos->close();

$consultaOportunidades = $conexion->prepare(
    'SELECT o.id, o.numero_oportunidad, o.fecha, o.contacto_id, c.nombre AS contacto,
            o.descripcion_corta,
            COALESCE((SELECT SUM(q.cot_subtotal) FROM oportunidad_cotizaciones oc
                JOIN cotizaciones q ON q.id_coti = oc.cotizacion_id
                WHERE oc.oportunidad_id = o.id AND LOWER(q.cot_status) LIKE \'%aceptada%\'), o.importe) AS importe,
            o.estatus, o.created_at
     FROM oportunidades_comerciales o
     LEFT JOIN contactos c ON c.id = o.contacto_id
     WHERE o.empresa_id = ?
     ORDER BY o.created_at DESC, o.id DESC'
);
$consultaOportunidades->bind_param('i', $id);
$consultaOportunidades->execute();
$oportunidades = $consultaOportunidades->get_result()->fetch_all(MYSQLI_ASSOC);
$consultaOportunidades->close();

$consultaVentas = $conexion->prepare(
    'SELECT ov.id, ov.numero_venta, ov.fecha_generacion, ov.estatus,
            o.numero_oportunidad, q.cot_subtotal AS importe_sin_iva
     FROM ordenes_venta ov
     JOIN oportunidades_comerciales o ON o.id = ov.oportunidad_id
     LEFT JOIN cotizaciones q ON q.id_coti = ov.cotizacion_id
     WHERE ov.empresa_id = ?
     ORDER BY ov.fecha_generacion DESC, ov.id DESC'
);
$consultaVentas->bind_param('i', $id);
$consultaVentas->execute();
$ordenesVenta = $consultaVentas->get_result()->fetch_all(MYSQLI_ASSOC);
$consultaVentas->close();

$consultaServicios = $conexion->prepare(
    'SELECT os.id, os.numero_servicio, os.fecha_generacion, os.tipo, os.estatus,
            ov.numero_venta
     FROM ordenes_servicio os
     JOIN ordenes_venta ov ON ov.id = os.orden_venta_id
     WHERE ov.empresa_id = ?
     ORDER BY os.fecha_generacion DESC, os.id DESC'
);
$consultaServicios->bind_param('i', $id);
$consultaServicios->execute();
$ordenesServicio = $consultaServicios->get_result()->fetch_all(MYSQLI_ASSOC);
$consultaServicios->close();

$consultaCotizaciones = $conexion->prepare(
    'SELECT c.id_coti, c.cot_fecha, COALESCE(ct.nombre, c.cot_contacto) AS cot_contacto,
            c.cot_total, c.cot_archivo, c.cot_numero, c.cot_status
     FROM cotizaciones c
     LEFT JOIN contactos ct ON ct.id = c.contacto_id
     WHERE c.empresa_id = ?
     ORDER BY c.id_coti DESC'
);
$consultaCotizaciones->bind_param('i', $id);
$consultaCotizaciones->execute();
$cotizaciones = $consultaCotizaciones->get_result()->fetch_all(MYSQLI_ASSOC);
$consultaCotizaciones->close();

foreach ($cotizaciones as &$cotizacion) {
    $archivo = trim((string) ($cotizacion['cot_archivo'] ?? ''));
    $cotizacion['cot_status'] = trim(strip_tags((string) ($cotizacion['cot_status'] ?? '')));
    $cotizacion['pdf_disponible'] = $archivo !== ''
        && strpos($archivo, '/') === false
        && strpos($archivo, '\\') === false
        && preg_match('/\.pdf$/i', $archivo) === 1
        && is_file(__DIR__ . '/../../filesPDF/' . $archivo);
}
unset($cotizacion);

echo json_encode([
    'empresa' => $empresa,
    'direcciones' => $direcciones,
    'contactos' => $contactos,
    'contactos_disponibles' => $contactosDisponibles,
    'equipos' => $equipos,
    'oportunidades' => $oportunidades,
    'ordenes_venta' => $ordenesVenta,
    'ordenes_servicio' => $ordenesServicio,
    'cotizaciones' => $cotizaciones,
], JSON_UNESCAPED_UNICODE);

mysqli_close($conexion);
?>
