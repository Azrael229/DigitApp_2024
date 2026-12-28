<?php
declare(strict_types=1);
const COT_COND_COLUMNAS = [
    'tiempo' => 'cot_tiempo_entrega_tipo', 'entrega' => 'cot_condicion_entrega',
    'pago' => 'cot_condicion_pago_tipo', 'garantia' => 'cot_garantia_tipo', 'envio' => 'cot_costos_envio',
];
const COT_COND_COMPORTAMIENTOS = [
    'tiempo' => ['inmediato', 'dias_habiles', 'semanas'], 'entrega' => ['texto'],
    'pago' => ['texto', 'anticipo_saldo', 'credito'], 'garantia' => ['texto', 'vigencia'], 'envio' => ['texto'],
];
function cotCondCatalogo(mysqli $db, bool $activos = true): array {
    $result = $db->query('SELECT grupo,codigo,nombre,comportamiento,activo FROM catalogo_condiciones_cotizacion' .
        ($activos ? ' WHERE activo = 1' : '') . ' ORDER BY id');
    $groups = [];
    foreach ($result->fetch_all(MYSQLI_ASSOC) as $row) $groups[$row['grupo']][$row['codigo']] = $row;
    return $groups;
}
// Etiquetas originales para cotizaciones anteriores a los catálogos editables.
function cotCondLegado(): array {
    return [
        'tiempo' => ['inmediato'=>['Inmediato','inmediato'], 'dias_habiles'=>['Días hábiles','dias_habiles'], 'semanas'=>['Semanas','semanas']],
        'entrega' => ['instalaciones_cliente'=>['Instalaciones del cliente','texto'], 'paqueteria'=>['Paquetería','texto'], 'instalaciones_servicom'=>['Instalaciones de SERVICOM Básculas Digitales','texto']],
        'pago' => ['anticipado'=>['Pago anticipado','texto'], 'anticipado_total'=>['Pago 100% anticipado','texto'], 'anticipo_saldo'=>['Pago con anticipo y saldo','anticipo_saldo'], 'credito'=>['Días de crédito','credito']],
        'garantia' => ['sin_garantia'=>['Sin garantía especificada','texto'], 'producto'=>['Producto por defectos de fabricación','vigencia'], 'mano_obra'=>['Mano de obra','vigencia']],
        'envio' => ['incluye'=>['Incluye costos de envío','texto'], 'no_incluye'=>['No incluye costos de envío','texto']],
    ];
}
function cotCondDatos(array $quote, array $catalogo): array {
    $snapshot = json_decode((string) ($quote['cot_condiciones_snapshot'] ?? ''), true);
    $result = [];
    foreach (COT_COND_COLUMNAS as $grupo => $columna) {
        $codigo = (string) ($quote[$columna] ?? '');
        $row = $catalogo[$grupo][$codigo] ?? ['codigo'=>$codigo, 'nombre'=>$codigo, 'comportamiento'=>$codigo === '' ? '' : 'texto'];
        if (!is_array($snapshot) && isset(cotCondLegado()[$grupo][$codigo])) {
            [$row['nombre'], $row['comportamiento']] = cotCondLegado()[$grupo][$codigo];
        }
        $result[$grupo] = is_array($snapshot[$grupo] ?? null) && ($snapshot[$grupo]['codigo'] ?? '') === $codigo
            ? $snapshot[$grupo] : $row;
    }
    return $result;
}
function cotCondComportamiento(array $quote, string $grupo): string {
    return (string) ($quote['_condiciones'][$grupo]['comportamiento'] ?? '');
}
function cotCondNombre(array $quote, string $grupo): string {
    return (string) ($quote['_condiciones'][$grupo]['nombre'] ?? 'No especificado');
}

function cotCondTexto(array $q, string $grupo): string {
    $nombre = cotCondNombre($q, $grupo);
    $tipo = cotCondComportamiento($q, $grupo);
    if ($grupo === 'tiempo') {
        if ($tipo === 'inmediato') return $nombre;
        $n = (int) ($q['cot_tiempo_entrega_cantidad'] ?? 0);
        if ($tipo === 'semanas') return $n . ($n === 1 ? ' semana' : ' semanas');
        if ($tipo === 'dias_habiles') return $n . ($n === 1 ? ' día hábil' : ' días hábiles');
    }
    if ($grupo === 'pago' && $tipo === 'anticipo_saldo') {
        $a = (float) ($q['cot_pago_anticipo_porcentaje'] ?? 0);
        $momento = ($q['cot_pago_saldo_momento'] ?? '') === 'contra_aviso_entrega' ? 'contra aviso de entrega' : 'al finalizar';
        $fmt = static fn(float $n): string => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
        return $fmt($a) . '% de anticipo y ' . $fmt(100-$a) . '% ' . $momento;
    }
    if ($grupo === 'pago' && $tipo === 'credito') {
        $n = (int) ($q['cot_pago_credito_dias'] ?? 0);
        return $n . ($n === 1 ? ' día de crédito' : ' días de crédito');
    }
    if ($grupo === 'garantia' && $tipo === 'vigencia') {
        $n = (int) ($q['cot_garantia_vigencia'] ?? 0);
        $u = ($q['cot_garantia_unidad'] ?? '') === 'meses' ? ($n === 1 ? ' mes' : ' meses') : ($n === 1 ? ' día' : ' días');
        return $nombre . ': ' . $n . $u;
    }
    return $nombre;
}
