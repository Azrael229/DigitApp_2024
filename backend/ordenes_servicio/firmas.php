<?php
declare(strict_types=1);

// Valida una firma PNG recibida sin almacenarla en el servidor.
function os_firma_png(string $data): string
{
    if (strlen($data) > 1400000 || !str_starts_with($data, 'data:image/png;base64,')) {
        throw new InvalidArgumentException('La firma PNG no es válida.');
    }
    $bytes = base64_decode(substr($data, 22), true);
    if ($bytes === false || !str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
        throw new InvalidArgumentException('La firma PNG no es válida.');
    }
    $size = @getimagesizefromstring($bytes);
    if (!$size || $size[2] !== IMAGETYPE_PNG || $size[0] < 20 || $size[1] < 10 || $size[0] > 2400 || $size[1] > 1600) {
        throw new InvalidArgumentException('Las dimensiones de la firma no son válidas.');
    }
    return $bytes;
}

// Comprueba los datos obligatorios antes de congelar la orden.
function os_validar_sellado(array $order): void
{
    if (trim((string) ($order['empresa_nombre'] ?? '')) === '') {
        throw new InvalidArgumentException('Completa los datos del cliente.');
    }
    if (trim((string) ($order['trabajos_realizados'] ?? '')) === '') {
        throw new InvalidArgumentException('Captura los trabajos realizados antes de sellar.');
    }
    if (empty($order['equipos'])) throw new InvalidArgumentException('Incluye al menos un equipo.');
    foreach ($order['equipos'] as $equipment) {
        foreach (['descripcion', 'ubicacion', 'clase_exactitud'] as $field) {
            if (trim((string) ($equipment[$field] ?? '')) === '') {
                throw new InvalidArgumentException('Cada equipo requiere descripción, ubicación y clase.');
            }
        }
        foreach (['capacidad_maxima', 'division_real', 'division_verificacion'] as $field) {
            if (!is_numeric($equipment[$field] ?? null) || (float) $equipment[$field] <= 0) {
                throw new InvalidArgumentException('Cada equipo requiere Max, d y e mayores que cero.');
            }
        }
    }
}

// Verifica la contraseña del administrador de la sesión sin conservarla.
function os_admin_password(string $password): bool
{
    $user = auth_current_user();
    if (!$user || $user['rol'] !== 'administrador' || $password === '' || strlen($password) > 128) return false;
    $stmt = auth_db()->prepare("SELECT password_hash FROM usuarios WHERE id = ? AND rol = 'administrador' AND estado = 'activo'");
    $id = (int) $user['id'];
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row && password_verify($password, (string) $row['password_hash']);
}

// La autorización temporal queda limitada a la orden y su versión.
function os_admin_authorized(int $id, int $version): bool
{
    $grant = $_SESSION['os_edicion_admin'][$id] ?? [];
    return (auth_current_user()['rol'] ?? '') === 'administrador'
        && ($grant['version'] ?? 0) === $version && ($grant['expires'] ?? 0) > time();
}
