<?php
declare(strict_types=1);
require_once __DIR__ . '/../cotizaciones/common.php';
require_once __DIR__ . '/orden_fisicos.php';
require_once __DIR__ . '/carga_comun.php';
header('Cache-Control: no-store');
try {
    $db=auth_db();
    $id=filter_var($_GET['cotizacion_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $quote=$id ? cotizacionDetalle($db,$id) : null;
    if (!$quote) throw new InvalidArgumentException('Cotizacion no valida.');
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',(string)$quote['cot_fecha']);
    $folio=(string)$quote['cot_numero'];
    if (!$date || !preg_match('/^[A-Za-z0-9_-]+$/D',$folio)) throw new InvalidArgumentException('Datos de cotizacion no validos.');
    $company=(int)$quote['empresa_id'];
    documentosCrearCarpetaEmpresa($company,(string)$quote['empresa_actual']);
    $root=documentosRaizPrivada();
    $matches=glob($root.'/CLIENTES/'.sprintf('%06d_',$company).'*',GLOB_ONLYDIR) ?: [];
    if (count($matches)!==1 || is_link($matches[0])) throw new RuntimeException('Carpeta no disponible.');
    $months=[1=>'ENERO','FEBRERO','MARZO','ABRIL','MAYO','JUNIO','JULIO','AGOSTO','SEPTIEMBRE','OCTUBRE','NOVIEMBRE','DICIEMBRE'];
    $dir=$matches[0].'/'.$date->format('Y').'/'.$date->format('m').'_'.$months[(int)$date->format('n')].'/COTIZACIONES/'.$folio;
    documentosPrepararDirectorio($dir);
    $action=$_GET['accion'] ?? 'listar';
    if ($action==='listar') {
        $rows=documentosListarOrden($dir);
        foreach ($rows as &$row) if ($row['nombre']===$folio.'.pdf') $row['oficial']=true;
        unset($row);
        header('Content-Type: application/json'); echo json_encode(['documentos'=>$rows,'ruta'=>str_replace(chr(92),'/',substr($dir,strlen($root)+1)),'csrf'=>auth_csrf()]); exit;
    }
    if ($action==='ver') {
        $name=(string)($_GET['nombre'] ?? '');
        $path=documentosArchivoOrden($dir,$name);
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);
        $inline=in_array($mime,['application/pdf','image/png','image/jpeg','image/gif','video/mp4','video/webm','audio/mpeg','audio/ogg','audio/wav','audio/mp4'],true);
        header('X-Content-Type-Options: nosniff'); header('Content-Type: '.($inline ? $mime : 'application/octet-stream'));
        header('Content-Disposition: '.($inline ? 'inline' : 'attachment')."; filename*=UTF-8''".rawurlencode($name));
        readfile($path); exit;
    }
    if ($action==='cargar' && $_SERVER['REQUEST_METHOD']==='POST') {
        [$file,$name]=documentosValidarCarga();
        documentosGuardarFisico($dir,$name,$file['tmp_name']);
        header('Content-Type: application/json'); echo json_encode(['ok'=>true]); exit;
    }
    if ($action==='borrar' && $_SERVER['REQUEST_METHOD']==='POST') {
        if ((auth_current_user()['rol'] ?? '')!=='administrador' || !auth_verify_csrf($_POST['csrf'] ?? null) || ($_POST['confirmacion'] ?? '')!=='borrar')
            throw new InvalidArgumentException('Confirmacion no valida.');
        $name=(string)($_POST['nombre'] ?? '');
        if ($name===$folio.'.pdf' && cotizacionEstatusClave($quote['cot_status'])!=='preparacion') throw new InvalidArgumentException('El PDF oficial debe conservarse.');
        if (!unlink(documentosArchivoOrden($dir,$name))) throw new RuntimeException('No se pudo eliminar.');
        header('Content-Type: application/json'); echo json_encode(['ok'=>true]); exit;
    }
    throw new InvalidArgumentException('Accion no valida.');
} catch (Throwable $e) {
    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    header('Content-Type: application/json');
    echo json_encode(['error'=>$e instanceof InvalidArgumentException ? $e->getMessage() : 'Almacenamiento no disponible.']);
}
