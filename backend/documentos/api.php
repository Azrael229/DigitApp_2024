<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth/bootstrap.php';
require_once __DIR__ . '/../auth/mail_service.php';
require_once __DIR__ . '/versiones.php';

header('Cache-Control: no-store');
$bufferLevel = ob_get_level();
ob_start();
try {
    $type = (string) ($_GET['tipo'] ?? '');
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $action = (string) ($_GET['accion'] ?? 'datos');
    $permissions = ['informe' => 'informes', 'orden' => 'operacion', 'cotizacion' => 'comercial'];
    if (!$id || !isset($permissions[$type])) throw new InvalidArgumentException('Documento no válido.');
    auth_require_permission($permissions[$type]);
    if (!in_array($action, ['datos', 'pdf', 'enviar'], true)) throw new InvalidArgumentException('Acción no válida.');
    if ($action === 'enviar' && ($_SERVER['REQUEST_METHOD'] !== 'POST' || !auth_verify_csrf($_POST['csrf'] ?? null))) {
        throw new InvalidArgumentException('La sesión del formulario expiró. Recarga la página.');
    }
    require __DIR__ . '/../../config/conexion.php';
    $conexion->set_charset('utf8mb4');
    $email = '';
    $number = '';
    if ($type === 'informe') {
        $stmt = $conexion->prepare('SELECT i.folio, i.estado, i.datos_informe FROM informes_metrologicos i WHERE i.id=?');
        $stmt->bind_param('i', $id); $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$row) throw new InvalidArgumentException('Informe no encontrado.');
        if ($action !== 'pdf' && $row['estado'] !== 'aprobado') {
            throw new InvalidArgumentException('Solo se pueden enviar informes aprobados.');
        }
        $data = json_decode($row['datos_informe'], true) ?: [];
        $email = (string) ($data['maestros']['contacto']['correo'] ?? '');
        $number = (string) $row['folio'];
    } elseif ($type === 'orden') {
        require_once __DIR__ . '/../ordenes_servicio/common.php';
        $row = os_get($conexion, $id);
        if ($action !== 'pdf' && empty($row['sellada'])) throw new InvalidArgumentException('La orden debe estar sellada.');
        $email = (string) ($row['entrega_correo'] ?? '');
        $number = (string) $row['numero_servicio'];
    } else {
        require_once __DIR__ . '/../cotizaciones/common.php';
        $row = cotizacionDetalle($conexion, $id);
        if (!$row) throw new InvalidArgumentException('Cotización no encontrada.');
        $email = (string) ($row['correo_actual'] ?? $row['cot_correo'] ?? '');
        $number = (string) $row['cot_numero'];
    }
    if ($action === 'datos') {
        ob_end_clean();
        header('Content-Type: application/json; charset=utf-8');
    $contactName = $type === 'informe' ? ($data['maestros']['contacto']['nombre'] ?? '') : ($row['entrega_contacto'] ?? '');
    echo json_encode(['correo' => $email, 'contacto' => $contactName, 'numero' => $number, 'csrf' => auth_csrf()]);
        exit;
    }
    $to = []; $cc = [];
    if ($action === 'enviar') {
        foreach (['para' => &$to, 'cc' => &$cc] as $key => &$list) {
            $values = $_POST[$key] ?? [];
            if (!is_array($values) || count($values) > 10) throw new InvalidArgumentException('Destinatarios no válidos.');
            foreach ($values as $value) {
                if (!is_string($value) || !filter_var($value, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Correo no válido.');
                $list[] = $value;
            }
        }
        unset($list);
        $to = array_values(array_unique($to)); $cc = array_values(array_diff(array_unique($cc), $to));
        if (!$to) throw new InvalidArgumentException('Selecciona al menos un destinatario.');
    }
    $download = !empty($_POST['descargar']);
    $generating = true;
    register_shutdown_function(static function () use (&$generating, $bufferLevel, $action): void {
        if (!$generating) return;
        $message = trim(strip_tags((string) ob_get_contents()));
        while (ob_get_level() > $bufferLevel) ob_end_clean();
        http_response_code(422);
        if ($action === 'pdf') {
            header('Content-Type: text/plain; charset=utf-8');
            echo $message ?: 'No se pudo generar el PDF.';
        } else {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => $message ?: 'No se pudo generar el PDF.']);
        }
    });
    // Los generadores existentes producen los mismos bytes en memoria para ver y enviar.
    define('DIGITAPP_PDF_MEMORIA', true);
    $signatures = [];
    if ($type === 'orden' && $action === 'enviar' && isset($_POST['firma_cliente'], $_POST['firma_tecnico'])) {
        foreach (['firma_cliente', 'firma_tecnico', 'nombre_cliente', 'nombre_tecnico', 'modo_firma', 'consentimiento'] as $key) {
            $signatures[$key] = (string) ($_POST[$key] ?? '');
        }
    }
    $_SERVER['REQUEST_METHOD'] = $type === 'orden' && !$signatures ? 'GET' : 'POST';
    $_POST = $type === 'informe' ? ['informe_registro_id' => $id]
        : ($type === 'orden' ? array_merge(['id' => $id, 'csrf' => auth_csrf()], $signatures) : ['cotizacion_id' => $id]);
    $_GET = $type === 'orden' ? ['id' => $id, 'sin_firmas' => '1'] : [];
    $file = ['informe' => 'informePDF.php', 'orden' => 'ordenServicioPDF.php', 'cotizacion' => 'cotizacionPDF.php'][$type];
    $pdf = (static function (string $path) {
        global $maestrosInformeAprobado;
        return require $path;
    })(__DIR__ . '/../../fpdf/' . $file);
    $generating = false;
    if (!is_array($pdf) || !str_starts_with($pdf['bytes'] ?? '', '%PDF-')) throw new RuntimeException('No se pudo generar el PDF.');
    $name = preg_replace('/[^A-Za-z0-9._ -]/', '_', basename($pdf['nombre']));
    // Los envíos oficiales reutilizan los bytes archivados.
    if ($action === 'enviar' && in_array($type, ['orden','informe'], true)) {
        $official = documentosVersionArchivo($conexion, $type === 'orden' ? 'orden_servicio' : 'informe', $id);
        $pdf['bytes'] = file_get_contents($official['path']);
        $name = $official['nombre_original'];
        if ($pdf['bytes'] === false) throw new RuntimeException('PDF oficial no disponible.');
    }
    if ($action === 'pdf') {
        ob_end_clean();
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $name . '"');
        echo $pdf['bytes'];
        exit;
    }
    $label = ['informe' => 'Informe metrológico', 'orden' => 'Orden de servicio', 'cotizacion' => 'Cotización'][$type];
    $body = "Estimado cliente,\n\nAdjuntamos su " . strtolower($label) . " correspondiente. Quedamos atentos a cualquier consulta.";
    $subject = $label . ' ' . $number;
    if (in_array($type, ['orden','informe'], true) && isset($_POST['asunto'], $_POST['mensaje'])) {
        $subject = trim((string)$_POST['asunto']);
        $body = trim((string)$_POST['mensaje']);
        if ($subject === '' || strlen($subject) > 250 || preg_match('/[\r\n]/', $subject) || $body === '' || strlen($body) > 30000)
            throw new InvalidArgumentException('Revisa el asunto y el mensaje.');
    }
    // Conserva la descarga aunque el servicio SMTP no esté disponible.
    $mailSent = false;
    try {
        digitapp_document_mail($to, $cc, $subject, $body, $pdf['bytes'], $name);
        $mailSent = true;
        if ($type === 'orden' || $type === 'informe') {
            try {
                $stmt = $conexion->prepare('UPDATE documentos_versiones SET notificado_at=NOW() WHERE id=?');
                $versionId=(int)$official['id']; $stmt->bind_param('i',$versionId); $stmt->execute(); $stmt->close();
            } catch (Throwable $e) { error_log('Correo enviado; notificación documental sin registrar.'); }
        }
    } catch (Throwable $mailError) {
        error_log('DigitApp: no se pudo enviar el documento por SMTP.');
    }
    ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => $mailSent, 'nombre' => $name, 'pdf' => $download ? base64_encode($pdf['bytes']) : null,
        'error' => $mailSent ? null : 'No se pudo enviar el correo. El PDF se descargó en este dispositivo.']);
} catch (Throwable $error) {
    $generating = false;
    while (ob_get_level() > $bufferLevel) ob_end_clean();
    http_response_code($error instanceof InvalidArgumentException ? 422 : 500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $error instanceof InvalidArgumentException || $error instanceof RuntimeException
        ? $error->getMessage() : 'No se pudo completar la operación. Revisa la configuración del servidor.']);
}
