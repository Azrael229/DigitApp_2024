<?php
declare(strict_types=1);
require_once __DIR__ . '/versiones.php';
require_once __DIR__ . '/../auth/bootstrap.php';
$user=auth_require_login();
$type=(string)($_GET['tipo'] ?? '');
$id=filter_var($_GET['id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
try {
    if (!$id || !in_array($type,['orden_servicio','informe'],true)) throw new InvalidArgumentException('Documento no válido.');
    auth_require_permission($type==='informe' ? 'informes' : 'operacion');
    $db=auth_db();
    $version=documentosVersionArchivo($db,$type,$id);
    if (isset($_GET['version'])) {
        $n=filter_var($_GET['version'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $stmt=$db->prepare('SELECT v.documento_id FROM documentos_versiones v WHERE tipo_registro=? AND registro_id=? AND version_documental=?');
        $stmt->bind_param('sii',$type,$id,$n); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$row) throw new InvalidArgumentException('Versión no encontrada.');
        $stmt=$db->prepare('SELECT ruta_relativa,nombre_original FROM documentos WHERE id=? AND activo=1');
        $doc=(int)$row['documento_id']; $stmt->bind_param('i',$doc); $stmt->execute(); $file=$stmt->get_result()->fetch_assoc(); $stmt->close();
        $root=documentosRaizPrivada(); $path=$file ? realpath($root.'/'.$file['ruta_relativa']) : false;
        $norm=static fn($p)=>PHP_OS_FAMILY==='Windows' ? strtolower(str_replace(chr(92),'/',$p)) : str_replace(chr(92),'/',$p);
        if (!$path || !str_starts_with($norm($path),rtrim($norm($root),'/').'/') || !is_file($path)) throw new RuntimeException('Archivo no disponible.');
        $version['path']=$path; $version['nombre_original']=$file['nombre_original'];
    }
    header('Cache-Control: no-store');
    header('Content-Type: application/pdf');
    header("Content-Disposition: inline; filename*=UTF-8''".rawurlencode($version['nombre_original']));
    readfile($version['path']);
} catch (Throwable $e) {
    http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); echo 'PDF no disponible.';
}
