<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

function digitapp_firma_correo(mysqli $db, int $userId): ?array
{
    try {
        $stmt = $db->prepare('SELECT * FROM firmas_correo WHERE usuario_id=? AND activo=1');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $signature = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $signature;
    } catch (mysqli_sql_exception $error) {
        error_log('DigitApp: no se pudo consultar la firma de correo.');
        return null;
    }
}

function digitapp_firma_notificaciones(mysqli $db): ?array
{
    try {
        return $db->query('SELECT * FROM firma_notificaciones WHERE id=1 AND activo=1')->fetch_assoc() ?: null;
    } catch (mysqli_sql_exception $error) {
        error_log('DigitApp: no se pudo consultar la firma de notificaciones.');
        return null;
    }
}
