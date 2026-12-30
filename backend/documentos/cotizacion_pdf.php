<?php
declare(strict_types=1);
require_once __DIR__ . '/carpetas_empresa.php';

/** Encuentra el PDF oficial por folio sin generar copias. */
function documentosCotizacionesPdf(mysqli $db, ?int $id = null): array
{
    try { $root=documentosRaizPrivada(); } catch (RuntimeException $e) { return []; }
    $sql='SELECT c.id_coti,c.cot_numero,c.cot_fecha,c.empresa_id FROM cotizaciones c';
    if ($id !== null) $sql.=' WHERE c.id_coti=?';
    $stmt=$db->prepare($sql);
    if ($id !== null) $stmt->bind_param('i',$id);
    $stmt->execute(); $rows=$stmt->get_result(); $found=[];
    $months=[1=>'ENERO','FEBRERO','MARZO','ABRIL','MAYO','JUNIO','JULIO','AGOSTO','SEPTIEMBRE','OCTUBRE','NOVIEMBRE','DICIEMBRE'];
    foreach ($rows as $quote) {
        $folio=(string)$quote['cot_numero'];
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',(string)$quote['cot_fecha']);
        if (!$date || !preg_match('/^[A-Za-z0-9_-]+$/D',$folio)) continue;
        $matches=glob($root.'/CLIENTES/'.sprintf('%06d_',(int)$quote['empresa_id']).'*',GLOB_ONLYDIR) ?: [];
        if (count($matches)!==1 || is_link($matches[0])) continue;
        $path=realpath($matches[0].'/'.$date->format('Y').'/'.$date->format('m').'_'.$months[(int)$date->format('n')].'/COTIZACIONES/'.$folio.'/'.$folio.'.pdf');
        if (!$path || !is_file($path) || !is_readable($path)) continue;
        $found[(int)$quote['id_coti']]=['path'=>$path,'nombre'=>$folio.'.pdf'];
    }
    $stmt->close(); return $found;
}
