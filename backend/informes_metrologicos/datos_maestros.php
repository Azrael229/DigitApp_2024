<?php
declare(strict_types=1);

// Lee una fila maestra sin modificar el registro de origen.
function informe_fila_maestra(mysqli $db, string $sql, string $types, array $args): ?array
{
    $stmt = $db->prepare($sql);
    $stmt->bind_param($types, ...$args);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

// Reúne los datos vigentes del cliente y del instrumento vinculado a la orden.
function informe_datos_maestros(mysqli $db, int $orden, int $equipo, int $contacto, int $direccion): array
{
    $instrumento = informe_fila_maestra($db, 'SELECT oe.id, oe.orden_servicio_id, oe.empresa_equipo_id,
        oe.posicion, oe.created_at, ee.ubicacion, ee.modelo, ee.identificacion, ee.numero_serie,
        ee.unidad, ee.capacidad_maxima, ee.division_real, ee.division_verificacion, ee.clase_exactitud,
        cd.nombre AS descripcion, cm.nombre AS marca, os.numero_servicio, ov.empresa_id, ov.numero_venta
        FROM orden_servicio_equipos oe JOIN ordenes_servicio os ON os.id=oe.orden_servicio_id
        JOIN ordenes_venta ov ON ov.id=os.orden_venta_id
        JOIN empresa_equipos ee ON ee.id=oe.empresa_equipo_id AND ee.empresa_id=ov.empresa_id
        LEFT JOIN catalogo_descripciones_equipo cd ON cd.id=ee.descripcion_id
        LEFT JOIN catalogo_marcas_equipo cm ON cm.id=ee.marca_id WHERE os.id=? AND oe.id=?', 'ii', [$orden, $equipo]);
    if (!$instrumento) throw new InvalidArgumentException('El instrumento no pertenece a la orden.');
    $empresaId = (int) $instrumento['empresa_id'];
    $empresa = informe_fila_maestra($db, 'SELECT id_e, empresa, razon_social, regimen_capital FROM empresas WHERE id_e=?', 'i', [$empresaId]);
    $persona = $contacto ? informe_fila_maestra($db, 'SELECT c.id, c.nombre, c.correo FROM contactos c
        JOIN empresa_contactos ec ON ec.id_contacto=c.id WHERE c.id=? AND ec.id_empresa=? AND ec.activo=1',
        'ii', [$contacto, $empresaId]) : null;
    $domicilio = $direccion ? informe_fila_maestra($db, 'SELECT * FROM empresa_direcciones WHERE id=? AND empresa_id=?',
        'ii', [$direccion, $empresaId]) : null;
    if (!$empresa || ($contacto && !$persona) || ($direccion && !$domicilio)) {
        throw new InvalidArgumentException('El cliente, contacto o dirección ya no corresponde a la orden.');
    }
    $instrumento['empresa'] = trim(implode(' ', array_filter([$empresa['razon_social'] ?: $empresa['empresa'], $empresa['regimen_capital']])));
    return ['empresa' => $empresa, 'contacto' => $persona, 'direccion' => $domicilio, 'equipo' => $instrumento];
}

// Recupera los datos conservados en órdenes e informes anteriores al sellado de maestros.
function informe_maestros_anteriores(mysqli $db, int $orden, array $datos): array
{
    $os = informe_fila_maestra($db, 'SELECT fiscal_razon_social, entrega_contacto, entrega_correo, entrega_direccion
        FROM ordenes_servicio WHERE id=?', 'i', [$orden]);
    $equipo = $datos['equipo'] ?? [];
    return [
        'empresa' => ['razon_social' => $os['fiscal_razon_social'] ?? ($equipo['empresa'] ?? ''), 'regimen_capital' => ''],
        'contacto' => ['id' => $datos['contacto_id'] ?? '', 'nombre' => $os['entrega_contacto'] ?? '', 'correo' => $os['entrega_correo'] ?? ''],
        'direccion' => ['id' => $datos['direccion_id'] ?? '', 'direccion_original' => $os['entrega_direccion'] ?? ''],
        'equipo' => $equipo,
    ];
}
