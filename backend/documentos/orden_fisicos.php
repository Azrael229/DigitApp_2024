<?php
declare(strict_types=1);
require_once __DIR__ . '/orden_storage.php';

/** Resuelve archivos directos de la carpeta autorizada de una orden. */
function documentosArchivoOrden(string $dir, string $name): string
{
    if ($name === '' || basename($name) !== $name || str_contains($name, chr(92)) || str_starts_with($name, '.'))
        throw new InvalidArgumentException('Nombre de archivo no válido.');
    $path = $dir . DIRECTORY_SEPARATOR . $name;
    $real = realpath($path);
    $base = realpath($dir);
    if (!$real || !$base || is_link($path) || dirname($real) !== $base || !is_file($real))
        throw new InvalidArgumentException('Archivo no disponible.');
    return $real;
}

/** Enumera los documentos físicos sin exponer rutas absolutas. */
function documentosListarOrden(string $dir): array
{
    $root = documentosRaizPrivada();
    $base = realpath($root); $resolved = realpath($dir);
    $normalize = static fn(string $p): string => PHP_OS_FAMILY === 'Windows' ? strtolower(str_replace(chr(92), '/', $p)) : str_replace(chr(92), '/', $p);
    if (!$base || !$resolved || !str_starts_with($normalize($resolved), rtrim($normalize($base), '/') . '/'))
        throw new RuntimeException('Carpeta no válida.');
    $rows = [];
    foreach (new DirectoryIterator($dir) as $file) {
        if ($file->isDot() || $file->isLink() || !$file->isFile() || str_starts_with($file->getFilename(), '.')) continue;
        $name = $file->getFilename();
        // Las firmas se consultan en su sección y nunca se ofrecen como adjuntos.
        if (preg_match('/_(cliente|tecnico)\.png$/i', $name)) continue;
        $rows[] = ['nombre'=>$name, 'ruta'=>str_replace(chr(92), '/', substr($dir, strlen($root)+1)),
            'mime'=>(new finfo(FILEINFO_MIME_TYPE))->file($file->getPathname()) ?: 'application/octet-stream'];
    }
    usort($rows, static fn($a,$b)=>strnatcasecmp($a['nombre'],$b['nombre']));
    return $rows;
}

/** Copia una carga sin sustituir archivos existentes. */
function documentosGuardarFisico(string $dir, string $name, string $source): void
{
    if ($name === '' || basename($name) !== $name || str_contains($name, chr(92)) || str_starts_with($name, '.'))
        throw new InvalidArgumentException('Nombre de archivo no válido.');
    $out = @fopen($dir . '/' . $name, 'xb');
    if (!$out) throw new InvalidArgumentException('El archivo ya existe o no se puede crear.');
    $in = fopen($source, 'rb');
    try {
        if (!$in || stream_copy_to_stream($in, $out) !== filesize($source)) throw new RuntimeException('Carga incompleta.');
    } catch (Throwable $e) {
        fclose($out);
        if ($in) fclose($in);
        unlink($dir . '/' . $name);
        throw $e;
    }
    fclose($out);
    fclose($in);
}
