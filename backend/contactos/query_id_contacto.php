<?php

require_once __DIR__ . '/../auth/bootstrap.php';
auth_require_permission('clientes');

$id = filter_var(trim(file_get_contents('php://input')), FILTER_VALIDATE_INT);

require __DIR__ . '/../../config/conexion.php';

header('Content-Type: application/json; charset=utf-8');

if ($id === false || $id < 1) {
    http_response_code(422);
    echo json_encode(['error' => 'Contacto no válido']);
    mysqli_close($conexion);
    exit;
}

$consultaContacto = $conexion->prepare(
    'SELECT c.id, c.nombre, c.celular, c.correo, c.depto, c.id_departamento,
            COALESCE(d.nombre, c.depto) AS departamento, c.puesto, c.activo,
            c.fecha_creacion, c.fecha_actualizacion
     FROM contactos AS c
     LEFT JOIN catalogo_departamentos AS d ON d.id = c.id_departamento
     WHERE c.id = ?
     LIMIT 1'
);
$consultaContacto->bind_param('i', $id);
$consultaContacto->execute();
$contacto = $consultaContacto->get_result()->fetch_assoc();
$consultaContacto->close();

if ($contacto === null) {
    http_response_code(404);
    echo json_encode(['error' => 'Contacto no encontrado']);
    mysqli_close($conexion);
    exit;
}

$consultaRelaciones = $conexion->prepare(
    'SELECT ec.id, ec.id_empresa, ec.es_principal,
            CONCAT_WS(\' \', COALESCE(NULLIF(TRIM(e.razon_social), \'\'), e.empresa), NULLIF(TRIM(e.regimen_capital), \'\')) AS empresa,
            e.dir_entrega
     FROM empresa_contactos AS ec
     INNER JOIN empresas AS e ON e.id_e = ec.id_empresa
     WHERE ec.id_contacto = ? AND ec.activo = 1
     ORDER BY empresa ASC, ec.id ASC'
);
$consultaRelaciones->bind_param('i', $id);
$consultaRelaciones->execute();
$relaciones = $consultaRelaciones->get_result()->fetch_all(MYSQLI_ASSOC);
$consultaRelaciones->close();
$contacto['empresas'] = $relaciones;

$consultaDirecciones = $conexion->prepare(
    'SELECT edc.direccion_id, d.empresa_id, edc.es_principal
     FROM empresa_direccion_contactos edc JOIN empresa_direcciones d ON d.id=edc.direccion_id
     WHERE edc.contacto_id=? AND edc.activo=1'
);
$consultaDirecciones->bind_param('i', $id);
$consultaDirecciones->execute();
$contacto['direcciones'] = $consultaDirecciones->get_result()->fetch_all(MYSQLI_ASSOC);
$consultaDirecciones->close();
$contacto['empresa'] = '';
$contacto['empresa_id'] = null;
$contacto['dir_entrega'] = '';
$contacto['relaciones'] = $relaciones;
$contacto['depto_historico'] = $contacto['depto'];
$contacto['depto'] = $contacto['departamento'];

echo json_encode($contacto, JSON_UNESCAPED_UNICODE);

mysqli_close($conexion);
?>
