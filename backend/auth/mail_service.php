<?php
declare(strict_types=1);

require_once __DIR__ . '/service.php';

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
function digitapp_document_mail(array $to, array $cc, string $subject, string $body, string $pdf, string $filename): void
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
    $mail->setFrom($digitappCorreoRemitente, $digitappCorreoNombre ?? 'Notificaciones SERVICOM');
    $contact = $digitappCorreoContacto ?? 'contacto@servicombasculas.com.mx';
    if (filter_var($contact, FILTER_VALIDATE_EMAIL)) $mail->addReplyTo($contact);
    foreach ($to as $address) $mail->addAddress($address);
    foreach ($cc as $address) $mail->addCC($address);
    $mail->Subject = $subject;
    $mail->Body = $body . "\n\nEste mensaje fue generado automáticamente. Por favor, no respondas a este correo. Para aclaraciones escribe a " . $contact . ".\n\nNotificaciones SERVICOM";
    $mail->addStringAttachment($pdf, $filename, 'base64', 'application/pdf');
    $mail->send();
}
