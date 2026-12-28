<?php
declare(strict_types=1);
require_once __DIR__ . '/../auth/bootstrap.php';
auth_require_permission('comercial');
require_once __DIR__ . '/cotizacion_pdf.php';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) { http_response_code(422); exit('Cotización no válida.'); }
try {
    $pdf = documentosCotizacionesPdf(auth_db(), $id)[$id] ?? null;
    if (!$pdf) { http_response_code(404); exit('No hay un PDF archivado disponible.'); }
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: application/pdf');
    header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($pdf['nombre']));
    readfile($pdf['path']);
} catch (Throwable $e) {
    error_log('PDF cotización: ' . $e->getMessage());
    http_response_code(500);
    echo 'No se pudo consultar el PDF.';
}
