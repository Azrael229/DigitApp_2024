<?php
declare(strict_types=1);
require_once __DIR__ . '/versiones.php';

/** Genera el PDF de un informe ya confirmado en la base de datos. */
function documentosInformePdf(int $id, int $version, ?string $reason): array
{
    if (!defined('DIGITAPP_PDF_MEMORIA')) define('DIGITAPP_PDF_MEMORIA',true);
    $GLOBALS['informeRevisionDocumental'] = ['version'=>$version, 'motivo'=>$reason];
    return (static function(int $id): array {
        $_POST=['informe_registro_id'=>$id];
        return require __DIR__ . '/../../fpdf/informePDF.php';
    })($id);
}

/** Archiva una versión del informe vinculada a su orden y a su equipo. */
function documentosArchivarInforme(mysqli $db, int $id, int $actor, ?string $reason = null): int
{
    $stmt=$db->prepare("SELECT i.estado,i.folio AS informe_folio,i.orden_servicio_id,ov.empresa_id,os.numero_servicio,os.fecha_generacion,
        COALESCE(NULLIF(TRIM(e.razon_social),''),e.empresa) AS empresa_nombre
        FROM informes_metrologicos i JOIN ordenes_servicio os ON os.id=i.orden_servicio_id
        JOIN ordenes_venta ov ON ov.id=os.orden_venta_id JOIN empresas e ON e.id_e=ov.empresa_id WHERE i.id=? FOR UPDATE");
    $stmt->bind_param('i',$id); $stmt->execute(); $order=$stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$order || $order['estado']!=='aprobado') throw new InvalidArgumentException('El informe debe estar aprobado.');
    $stmt=$db->prepare("SELECT COALESCE(MAX(version_documental),0)+1 AS siguiente FROM documentos_versiones WHERE tipo_registro='informe' AND registro_id=?");
    $stmt->bind_param('i',$id); $stmt->execute(); $next=(int)$stmt->get_result()->fetch_assoc()['siguiente']; $stmt->close();
    $pdf=documentosInformePdf($id,$next,$reason);
    return documentosVersionGuardar($db,$order,'informe',$id,$pdf['bytes'],$actor,$reason);
}
