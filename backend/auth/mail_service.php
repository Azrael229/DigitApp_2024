<?php
declare(strict_types=1);

require_once __DIR__ . '/service.php';
require_once __DIR__ . '/firma_correo.php';

function auth_mail_settings(): ?array
{
    $path = __DIR__ . '/../../config/correo.php';
    if (!is_file($path)) {
        return null;
    }
    require $path;
    if (empty($digitappCorreoRemitente) || !filter_var($digitappCorreoRemitente, FILTER_VALIDATE_EMAIL)) {
        return null;
    }
    return [(string) $digitappCorreoRemitente, (string) ($digitappCorreoNombre ?? 'DigitApp 2024')];
}

function auth_absolute_url(string $path): string
{
    $scheme = auth_is_https() ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $root = preg_replace('#/backend/auth/[^/]+$#', '', $script) ?: '';
    return $scheme . '://' . $host . $root . '/' . ltrim($path, '/');
}

function auth_send_mail(string $to, string $subject, string $body): bool
{
    $settings = auth_mail_settings();
    if (!$settings) {
        return false;
    }
    [$from, $name] = $settings;
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'From: ' . $name . ' <' . $from . '>',
        'Reply-To: ' . $from,
        'X-Mailer: PHP/' . PHP_VERSION,
    ];
    return mail($to, $subject, $body, implode("\r\n", $headers));
}


// Envía documentos mediante SMTP autenticado sin exponer credenciales al navegador.
function digitapp_document_mail(array $to, array $cc, string $subject, string $body, string $pdf, string $filename, array $extras = [], ?string $sender = null): void
{
    $path = __DIR__ . '/../../config/correo.php';
    if (!is_file($path)) throw new RuntimeException('Configura el correo SMTP del servidor.');
    require $path;
    if (empty($digitappSmtpHost) || empty($digitappSmtpUsuario) || empty($digitappSmtpClave)
        || !filter_var($digitappCorreoRemitente ?? '', FILTER_VALIDATE_EMAIL)
        || !in_array($digitappSmtpSeguridad ?? '', ['tls', 'ssl'], true)) {
        throw new RuntimeException('La cuenta SMTP aún no está configurada.');
    }
    require_once __DIR__ . '/../../lib/PHPMailer/Exception.php';
    require_once __DIR__ . '/../../lib/PHPMailer/PHPMailer.php';
    require_once __DIR__ . '/../../lib/PHPMailer/SMTP.php';
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $digitappSmtpHost;
    $mail->Port = (int) ($digitappSmtpPuerto ?? 587);
    $mail->SMTPAuth = true;
    $mail->Username = $digitappSmtpUsuario;
    $mail->Password = $digitappSmtpClave;
    $mail->SMTPSecure = $digitappSmtpSeguridad;
    $mail->Timeout = 20;
    $mail->CharSet = 'UTF-8';
    $from = $digitappCorreoRemitente;
    if ($sender !== null && $sender !== $from) {
        // El servidor SMTP debe autorizar explícitamente el remitente alternativo.
        $allowed = $digitappRemitentesAutorizados ?? [];
        if (!in_array($sender, $allowed, true)) throw new RuntimeException('El remitente no está autorizado en SMTP.');
        $from = $sender;
    }
    $user = auth_current_user();
    $personal = $sender !== null && $user && strcasecmp($sender, (string)$user['correo']) === 0;
    $mail->setFrom($from, $personal ? $user['nombre_completo'] : ($digitappCorreoNombre ?? 'Notificaciones SERVICOM'));
    $contact = $digitappCorreoContacto ?? 'contacto@servicombasculas.com.mx';
    if (filter_var($contact, FILTER_VALIDATE_EMAIL)) $mail->addReplyTo($contact);
    foreach ($to as $address) $mail->addAddress($address);
    foreach ($cc as $address) $mail->addCC($address);
    $mail->Subject = $subject;
    $notice = "Este mensaje fue generado automáticamente. Para aclaraciones escribe a " . $contact . ".";
    $signature = $personal ? digitapp_firma_correo(auth_db(), (int)$user['id']) : digitapp_firma_notificaciones(auth_db());
    if ($signature) {
        $escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $heading = trim($signature['puesto'] ?? '') !== '' ? $signature['puesto'] . ' | ' . $signature['empresa'] : $signature['empresa'];
        $lines = array_filter([$signature['nombre'], $heading,
            $signature['especialidad'], $signature['ubicacion'], $signature['telefono'], $signature['correo'],
            $signature['sitio'], $signature['servicios']], static fn($v) => trim((string)$v, ' |') !== '');
        $logo = __DIR__ . '/../../imgs/Logo_SERVICOM_texto_negro_sin_fondo.png';
        $image = '';
        if (is_file($logo)) {
            $mail->addEmbeddedImage($logo, 'servicom-logo', 'servicom.png');
            $image = '<td style="vertical-align:top;padding-right:14px"><img src="cid:servicom-logo" width="160" alt="SERVICOM"></td>';
        }
        $mail->isHTML(true);
        $mail->Body = '<div style="font-family:Arial,sans-serif;font-size:14px">' . nl2br($escape($body))
            . '<p style="font-size:12px;color:#666">' . $escape($notice) . '</p><table cellpadding="0" cellspacing="0"><tr>' . $image
            . '<td style="border-left:2px solid #59b6ff;padding-left:14px;color:#334155;font-size:13px">'
            . '<strong style="color:#237ab5;font-size:16px">' . $escape($signature['nombre']) . '</strong><br>'
            . implode('<br>', array_map($escape, array_slice(array_values($lines), 1))) . '</td></tr></table></div>';
        $mail->AltBody = $body . "\n\n" . $notice . "\n\n" . implode("\n", $lines);
    } else {
        $mail->Body = $body . "\n\n" . $notice . "\n\nNotificaciones SERVICOM";
    }
    $mail->addStringAttachment($pdf, $filename, 'base64', 'application/pdf');
    foreach ($extras as $attachment) $mail->addStringAttachment($attachment['bytes'], $attachment['nombre'], 'base64', 'application/pdf');
    $mail->send();
}
