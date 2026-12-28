<?php

require (__DIR__ . "/../../config/conexion.php");
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../documentos/cotizacion_pdf.php';

$sql = "SELECT c.id_coti, c.cot_numero, c.cot_fecha,
               CONCAT_WS(' ', COALESCE(NULLIF(TRIM(e.razon_social), ''), e.empresa, c.cot_empresa), NULLIF(TRIM(e.regimen_capital), '')) AS cot_empresa,
               COALESCE(ct.nombre, c.cot_contacto) AS cot_contacto,
               COALESCE(ct.correo, c.cot_correo) AS cot_correo,
               c.cot_subtotal, c.cot_status
        FROM cotizaciones c
        LEFT JOIN empresas e ON e.id_e = c.empresa_id
        LEFT JOIN contactos ct ON ct.id = c.contacto_id
        ORDER BY c.id_coti DESC";

$resultado = mysqli_query($conexion, $sql);
$cotizaciones = $resultado ? $resultado->fetch_all(MYSQLI_ASSOC) : [];
$resultado?->free();

// Agrupa las descripciones guardadas de cada partida para permitir filtrar conceptos desde el directorio.
$conceptosPorCotizacion = [];
$partidasResultado = mysqli_query($conexion, 'SELECT p.cotizacion_id, p.codigo_catalogo, p.descripcion
    FROM cotizacion_partidas p
    INNER JOIN cotizaciones c ON c.id_coti = p.cotizacion_id
    ORDER BY p.cotizacion_id, p.posicion');
if ($partidasResultado) {
    while ($partida = mysqli_fetch_assoc($partidasResultado)) {
        $descripcion = trim(implode(' ', array_filter([
            trim((string) ($partida['codigo_catalogo'] ?? '')),
            trim((string) ($partida['descripcion'] ?? '')),
        ], static fn(string $texto): bool => $texto !== '')));
        if ($descripcion !== '') {
            $conceptosPorCotizacion[(int) $partida['cotizacion_id']][] = $descripcion;
        }
    }
    $partidasResultado->free();
}
$pdfs = documentosCotizacionesPdf($conexion);
foreach ($cotizaciones as &$cotizacion) {
    $cotizacion['pdf_disponible'] = isset($pdfs[(int)$cotizacion['id_coti']]);
    $cotizacion['conceptos'] = implode(' · ', $conceptosPorCotizacion[(int) $cotizacion['id_coti']] ?? []);
}
unset($cotizacion);
$result_cotizaciones = $cotizaciones;


mysqli_close($conexion);


?>
