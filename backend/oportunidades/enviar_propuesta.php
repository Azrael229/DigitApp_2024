<?php
declare(strict_types=1);
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../cotizaciones/common.php';
require_once __DIR__ . '/../documentos/cotizacion_storage.php';
require_once __DIR__ . '/../documentos/cotizacion_pdf.php';
require_once __DIR__ . '/../auth/mail_service.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    $user = auth_require_permission('comercial');
    $opId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$opId) throw new InvalidArgumentException('Oportunidad no válida.');
    $db = auth_db();
    $op = op_get($db, $opId);
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $db->prepare('SELECT c.id,c.nombre,c.correo FROM empresa_contactos ec JOIN contactos c ON c.id=ec.id_contacto WHERE ec.id_empresa=? AND ec.activo=1 AND c.activo=1 ORDER BY c.nombre,c.id');
        $company = (int)$op['empresa_id']; $stmt->bind_param('i', $company); $stmt->execute();
        $contacts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        $stmt = $db->prepare('SELECT c.id_coti,c.cot_numero,c.cot_status FROM cotizaciones c JOIN oportunidad_cotizaciones r ON r.cotizacion_id=c.id_coti WHERE r.oportunidad_id=? AND c.empresa_id=?');
        $stmt->bind_param('ii', $opId, $company); $stmt->execute();
        $quotes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        foreach ($quotes as &$quote) {
            $detail = cotizacionDetalle($db, (int)$quote['id_coti']);
            if (!$detail) throw new RuntimeException('No se pudo consultar una cotización.');
            $quote['mensaje'] = propuestaResumen($detail);
        }
        unset($quote);
        echo json_encode(['contactos'=>$contacts,'contacto_id'=>$op['contacto_id'],'cotizaciones'=>$quotes,
            'descripcion'=>$op['descripcion_corta'],'correo_usuario'=>$user['correo'],'csrf'=>auth_csrf()], JSON_UNESCAPED_UNICODE); exit;
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !auth_verify_csrf($_POST['csrf'] ?? null)) throw new InvalidArgumentException('Sesión de envío no válida.');
    $ids = array_values(array_unique(array_map('intval', (array)($_POST['cotizaciones'] ?? []))));
    if (!$ids || count($ids)>15 || min($ids)<1) throw new InvalidArgumentException('Selecciona cotizaciones.');
    $contactIds = array_values(array_unique(array_map('intval', (array)($_POST['contactos'] ?? []))));
    if ($contactIds && min($contactIds)<1) throw new InvalidArgumentException('Contacto no válido.');
    $to = []; $names = [];
    foreach ($contactIds as $contactId) {
        $stmt = $db->prepare('SELECT c.nombre,c.correo FROM contactos c JOIN empresa_contactos ec ON ec.id_contacto=c.id WHERE c.id=? AND ec.id_empresa=? AND ec.activo=1 AND c.activo=1');
        $company = (int)$op['empresa_id']; $stmt->bind_param('ii', $contactId, $company); $stmt->execute();
        $contact = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$contact || !filter_var($contact['correo'], FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Un contacto no tiene correo válido o pertenece a otra empresa.');
        $to[] = $contact['correo']; $names[] = $contact['nombre'];
    }
    $sender = ($_POST['remitente'] ?? '') === 'usuario' ? (string)$user['correo'] : null;
    $subject = trim((string)($_POST['asunto'] ?? ''));
    if ($subject === '' || strlen($subject)>250 || preg_match('/[\r\n]/', $subject)) throw new InvalidArgumentException('Asunto no válido.');
    $editedBody = trim((string)($_POST['mensaje'] ?? ''));
    if ($editedBody === '' || mb_strlen($editedBody, 'UTF-8') > 30000 || str_contains($editedBody, chr(0))) {
        throw new InvalidArgumentException('Revisa el cuerpo del correo.');
    }
    // Bloquea las cotizaciones mientras se prepara y registra el envío.
    sort($ids);
    $db->begin_transaction();
    $stmt = $db->prepare('SELECT id_coti FROM cotizaciones WHERE id_coti=? FOR UPDATE');
    foreach ($ids as $id) { $stmt->bind_param('i', $id); $stmt->execute(); $stmt->get_result()->fetch_assoc(); }
    $stmt->close();
    documentosRaizPrivada();
    $stmt = $db->prepare('SELECT cotizacion_id FROM cotizaciones_envios LIMIT 0');
    $stmt->execute(); $stmt->close();
    $attachments = []; $quotes = [];
    foreach ($ids as $id) {
        $quote = cotizacionDetalle($db, $id);
        if (!$quote || (int)$quote['oportunidad_id'] !== $opId || (int)$quote['empresa_id'] !== (int)$op['empresa_id']
            || in_array(cotizacionEstatusClave($quote['cot_status']), ['aceptada','rechazada','cancelada','vencida'], true)) {
            throw new InvalidArgumentException('La cotización no pertenece a esta oportunidad o ya está resuelta.');
        }
        $stmt = $db->prepare('SELECT datos,documento_id FROM cotizaciones_envios WHERE cotizacion_id=?');
        $stmt->bind_param('i', $id); $stmt->execute(); $frozen = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if ($frozen) {
            $pdf = documentosCotizacionesPdf($db, $id)[$id] ?? null;
            if (!$pdf) throw new RuntimeException('No se encontró el PDF oficial.');
            $bytes = file_get_contents($pdf['path']); $name = $pdf['nombre'];
            $quote = json_decode($frozen['datos'], true, 512, JSON_THROW_ON_ERROR);
            $quote['version'] = cotizacionDetalle($db, $id)['version'];
        } else {
            // El generador consulta su propia conexión y devuelve bytes sin archivar.
            $bytes = documentosVistaCotizacion($id, $db);
            $name = 'COT_' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string)$quote['cot_numero']) . '.pdf';
        }
        if (!is_string($bytes) || !str_starts_with($bytes, '%PDF-')) throw new RuntimeException('No se pudo generar el PDF.');
        $attachments[] = ['bytes'=>$bytes,'nombre'=>$name];
        $quotes[$id] = $quote;
    }
    $body = $editedBody;
    $cc = array_values(array_diff(['contacto@servicombasculas.com.mx','israel@servicombasculas.com.mx'], $to));
    digitapp_document_mail(array_unique($to), $cc, $subject, $body, $attachments[0]['bytes'], $attachments[0]['nombre'], array_slice($attachments, 1), $sender);
    try {
        foreach ($quotes as $id => $quote) {
            $stmt = $db->prepare('SELECT cot_status,version FROM cotizaciones WHERE id_coti=? FOR UPDATE');
            $stmt->bind_param('i', $id); $stmt->execute(); $current = $stmt->get_result()->fetch_assoc(); $stmt->close();
            if (!$current || (int)$current['version'] !== (int)$quote['version']) throw new RuntimeException('La cotización cambió durante el envío. Revisa el registro.');
            $doc = documentosArchivarCotizacion($db, $quote, $attachments[array_search($id, array_keys($quotes), true)]['bytes'], (int)$user['id'], false);
            $snapshot = json_encode($quote, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $uid = (int)$user['id'];
            $stmt = $db->prepare('INSERT INTO cotizaciones_envios (cotizacion_id,oportunidad_id,documento_id,datos,usuario_id) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE enviado_at=CURRENT_TIMESTAMP');
            $stmt->bind_param('iiisi', $id, $opId, $doc, $snapshot, $uid); $stmt->execute(); $stmt->close();
            $stmt = $db->prepare("UPDATE cotizaciones SET cot_status='enviada',version=version+1 WHERE id_coti=?");
            $stmt->bind_param('i', $id); $stmt->execute(); $stmt->close();
        }
        $stmt = $db->prepare("UPDATE oportunidades_comerciales SET estatus='negociacion',version=version+1 WHERE id=?");
        $stmt->bind_param('i', $opId); $stmt->execute(); $stmt->close();
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        error_log('Propuesta enviada, registro pendiente: ' . $e->getMessage());
        echo json_encode(['ok'=>false, 'enviado'=>true, 'resultado'=>[
            'contacto'=>count($to) ? 'enviado' : 'omitido',
            'internos'=>true, 'pdf'=>false
        ]]);
        exit;
    }
    echo json_encode(['ok'=>true, 'resultado'=>[
        'contacto'=>count($to) ? 'enviado' : 'omitido',
        'internos'=>true, 'pdf'=>true
    ]]);
} catch (Throwable $e) {
    if (isset($db)) { try { $db->rollback(); } catch (Throwable $ignored) {} }
    if (!$e instanceof InvalidArgumentException) error_log('Propuesta: ' . $e->getMessage());
    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    echo json_encode(['error'=>$e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo completar el envío o su registro. Verifica el servidor antes de reenviar.']);
}

/** Prepara el texto editable sin incluir precios ni cantidades. */
function propuestaResumen(array $quote): string
{
    $delivery = ['inmediato'=>'Inmediato','dias_habiles'=>'días hábiles','semanas'=>'semanas'];
    $kind = $quote['cot_tiempo_entrega_tipo'] ?? '';
    $lines = ['Cotización ' . $quote['cot_numero'], 'Tiempo de entrega: ' . ($kind === 'inmediato' ? 'Inmediato' : ($quote['cot_tiempo_entrega_cantidad'] ?? '') . ' ' . ($delivery[$kind] ?? 'Por definir'))];
    foreach ($quote['partidas'] as $item) $lines[] = '• ' . $item['descripcion'];
    $lines[] = 'Garantía: ' . (['producto'=>'Producto', 'mano_obra'=>'Mano de obra', 'sin_garantia'=>'Sin garantía'][$quote['cot_garantia_tipo'] ?? ''] ?? 'Por definir') . ' ' . ($quote['cot_garantia_vigencia'] ?? '') . ' ' . ($quote['cot_garantia_unidad'] ?? '');
    $lines[] = 'Condición de entrega: ' . (['instalaciones_cliente'=>'Instalaciones del cliente', 'paqueteria'=>'Paquetería', 'instalaciones_servicom'=>'Instalaciones de SERVICOM'][$quote['cot_condicion_entrega'] ?? ''] ?? 'Por definir');
    $lines[] = 'Condición de pago: ' . (['anticipado'=>'Pago anticipado', 'anticipado_total'=>'Pago totalmente anticipado', 'anticipo_saldo'=>'Anticipo y saldo', 'credito'=>'Crédito'][$quote['cot_condicion_pago_tipo'] ?? ''] ?? 'Por definir');
    foreach ($quote['notas'] as $note) $lines[] = $note['texto'];
    return implode("\n", $lines);
}

/** Genera el PDF con los datos guardados sin archivarlo durante la consulta. */
function documentosVistaCotizacion(int $id, mysqli $db): string
{
    $quote = cotizacionDetalle($db, $id);
    $stmt = $db->prepare('SELECT posicion,codigo_catalogo,cantidad,unidad,cantidad_secundaria,unidad_secundaria,descripcion,valor_unitario,importe_bruto,descuento_tipo,descuento_valor,descuento_importe,importe FROM cotizacion_partidas WHERE cotizacion_id=? ORDER BY posicion');
    $stmt->bind_param('i', $id); $stmt->execute(); $partidas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
    $pending = cotizacionPendientesParaPdf($quote, $partidas);
    if ($pending || empty($quote['contacto_actual']) || empty($quote['direccion_actual_id'])) throw new InvalidArgumentException('Completa la cotización antes de enviarla.');
    if (!defined('DIGITAPP_PDF_MEMORIA')) define('DIGITAPP_PDF_MEMORIA', true);
    $result = (static function (int $id) {
        $_POST['cotizacion_id'] = $id;
        return require __DIR__ . '/../../fpdf/cotizacionPDF.php';
    })($id);
    return $result['bytes'];
}
