<?php
declare(strict_types=1);

/** Devuelve la raíz privada configurada fuera del directorio público. */
function documentosRaizPrivada(): string
{
    $raiz = getenv('DIGITAPP_DOCUMENTS_ROOT');
    if (!$raiz || !is_dir($raiz) || !is_writable($raiz)) {
        throw new RuntimeException('Almacenamiento privado no configurado o no disponible.');
    }
    $real = realpath($raiz);
    $publico = realpath(__DIR__ . '/../..');
    $normalizar = static fn(string $p): string => rtrim(str_replace('\\', '/', $p), '/');
    $a = $normalizar($real);
    $b = $normalizar($publico);
    if (PHP_OS_FAMILY === 'Windows') { $a = strtolower($a); $b = strtolower($b); }
    if ($a === $b || str_starts_with($a . '/', $b . '/')) {
        throw new RuntimeException('El almacenamiento debe estar fuera de la aplicación pública.');
    }
    $web = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    if ($web !== false) {
        $web = $normalizar($web);
        if (PHP_OS_FAMILY === 'Windows') $web = strtolower($web);
        if ($a === $web || str_starts_with($a . '/', $web . '/')) {
            throw new RuntimeException('El almacenamiento debe estar fuera del directorio web.');
        }
    }
    return $real;
}

/** Crea de forma idempotente las carpetas de una empresa identificada por su ID. */
function documentosCrearCarpetaEmpresa(int $id, string $nombre): void
{
    if ($id < 1) throw new InvalidArgumentException('ID de empresa no válido.');
    $nombre = str_replace(['<', '>', ':', '"', '/', chr(92), '|', '?', '*'], '_', trim($nombre));
    $nombre = preg_replace('/[\x00-\x1F]/u', '_', $nombre);
    $nombre = rtrim((string) $nombre, ". ");
    if ($nombre === '') throw new InvalidArgumentException('Nombre de empresa no válido.');
    $base = documentosRaizPrivada() . DIRECTORY_SEPARATOR . 'CLIENTES';
    $prefijo = sprintf('%06d_', $id);
    if (!is_dir($base) && !mkdir($base, 0750, true) && !is_dir($base)) {
        throw new RuntimeException('No se pudo crear la carpeta de clientes.');
    }
    // Respetar carpetas existentes del mismo ID aunque se haya actualizado el nombre.
    $existentes = glob($base . DIRECTORY_SEPARATOR . $prefijo . '*', GLOB_ONLYDIR) ?: [];
    if (count($existentes) > 1) throw new RuntimeException('Hay varias carpetas para este ID.');
    $carpeta = $existentes[0] ?? $base . DIRECTORY_SEPARATOR . $prefijo . $nombre;
    $meses = [1 => 'ENERO', 'FEBRERO', 'MARZO', 'ABRIL', 'MAYO', 'JUNIO',
        'JULIO', 'AGOSTO', 'SEPTIEMBRE', 'OCTUBRE', 'NOVIEMBRE', 'DICIEMBRE'];
    $ahora = new DateTimeImmutable('now', new DateTimeZone('America/Mexico_City'));
    $periodo = $ahora->format('Y') . DIRECTORY_SEPARATOR . $ahora->format('m') . '_' . $meses[(int) $ahora->format('n')];
    $subcarpetas = ['ADMINISTRATIVOS', 'FOTOS', 'OTROS_DOCUMENTOS'];
    foreach (['COTIZACIONES', 'ORDENES_SERVICIO', 'ORDENES_COMPRA', 'INFORMES', 'FACTURAS', 'OPORTUNIDADES_COMERCIALES'] as $tipo) {
        $subcarpetas[] = $periodo . DIRECTORY_SEPARATOR . $tipo;
    }
    foreach ($subcarpetas as $subcarpeta) {
        $ruta = $carpeta . DIRECTORY_SEPARATOR . $subcarpeta;
        if (!is_dir($ruta) && !mkdir($ruta, 0750, true) && !is_dir($ruta)) {
            throw new RuntimeException('No se pudo completar la estructura de la empresa.');
        }
    }
}
