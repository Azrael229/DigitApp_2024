<?php
declare(strict_types=1);
require_once __DIR__ . '/orden_storage.php';

/** Recupera un archivo privado registrado sin aceptar rutas del cliente. */
function documentosVersionArchivo(mysqli $db, string $type, int $id): array
{
    $stmt = $db->prepare("SELECT v.*,d.ruta_relativa,d.nombre_original FROM documentos_versiones v
        JOIN documentos d ON d.id=v.documento_id WHERE v.tipo_registro=? AND v.registro_id=? AND d.activo=1
        ORDER BY v.version_documental DESC LIMIT 1");
    $stmt->bind_param('si',$type,$id); $stmt->execute();
    $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$row) throw new RuntimeException('No existe una versión documental.');
    $root=documentosRaizPrivada(); $path=realpath($root.'/'.$row['ruta_relativa']);
    $norm=static fn($p)=>PHP_OS_FAMILY==='Windows' ? strtolower(str_replace(chr(92),'/',$p)) : str_replace(chr(92),'/',$p);
    if (!$path || !str_starts_with($norm($path),rtrim($norm($root),'/').'/') || !is_readable($path))
        throw new RuntimeException('El archivo oficial no está disponible.');
    $row['path']=$path;
    return $row;
}

/** Registra un PDF nuevo sin sobrescribir archivos y vincula su versión anterior. */
function documentosVersionGuardar(mysqli $db, array $order, string $type, int $id, string $bytes, int $actor, ?string $reason = null): int
{
    if (!in_array($type,['orden_servicio','informe'],true) || !str_starts_with($bytes,'%PDF-'))
        throw new InvalidArgumentException('PDF no válido.');
    $stmt=$db->prepare('SELECT id,version_documental FROM documentos_versiones WHERE tipo_registro=? AND registro_id=? ORDER BY version_documental DESC LIMIT 1 FOR UPDATE');
    $stmt->bind_param('si',$type,$id); $stmt->execute(); $previous=$stmt->get_result()->fetch_assoc(); $stmt->close();
    $version=$previous ? (int)$previous['version_documental']+1 : 1;
    $prior=$previous ? (int)$previous['id'] : null;
    $dir=documentosCarpetaOrden($order);
    if ($type==='informe') {
        $dir .= '/INFORMES'; documentosPrepararDirectorio($dir);
    }
    $folio=preg_replace('/[^A-Za-z0-9_-]/','_', (string)($type==='informe' ? $id : $order['numero_servicio']));
    $name=$folio.'_V'.$version.'.pdf';
    $path=$dir.'/'.$name;
    $handle=@fopen($path,'xb');
    if (!$handle) throw new RuntimeException('No se pudo crear el PDF de la versión.');
    try {
        try { if (fwrite($handle,$bytes)!==strlen($bytes)) throw new RuntimeException('No se pudo escribir el PDF.'); }
        finally { fclose($handle); }
        $root=documentosRaizPrivada(); $relative=str_replace(chr(92),'/',substr($path,strlen($root)+1));
        $label=$type==='informe' ? 'Informes' : 'Ordenes de servicio';
        $stmt=$db->prepare('INSERT INTO documentos_tipos (nombre,carpeta) VALUES (?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
        $stmt->bind_param('ss',$label,$label); $stmt->execute(); $stmt->close(); $typeId=(int)$db->insert_id;
        $company=(int)$order['empresa_id']; $mime='application/pdf'; $size=strlen($bytes); $hash=hash('sha256',$bytes);
        $stmt=$db->prepare('INSERT INTO documentos (empresa_id,tipo_id,nombre_original,ruta_relativa,mime_type,tamano_bytes,hash_sha256,usuario_id) VALUES (?,?,?,?,?,?,?,?)');
        $stmt->bind_param('iisssisi',$company,$typeId,$name,$relative,$mime,$size,$hash,$actor);
        $stmt->execute(); $doc=(int)$db->insert_id; $stmt->close();
        $stmt=$db->prepare('INSERT INTO documentos_relaciones (documento_id,tipo_registro,registro_id) VALUES (?,?,?)');
        $stmt->bind_param('isi',$doc,$type,$id); $stmt->execute(); $stmt->close();
        $stmt=$db->prepare('INSERT INTO documentos_versiones (documento_id,tipo_registro,registro_id,version_documental,sustituye_id,motivo,responsable_id) VALUES (?,?,?,?,?,?,?)');
        $stmt->bind_param('isiiisi',$doc,$type,$id,$version,$prior,$reason,$actor);
        $stmt->execute(); $stmt->close();
        return $doc;
    } catch (Throwable $e) { if (is_file($path)) unlink($path); throw $e; }
}
