<?php
declare(strict_types=1);
require_once __DIR__ . '/../auth/bootstrap.php';
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../documentos/cotizacion_storage.php';
header('Content-Type: application/json; charset=utf-8');
$db=auth_db(); $path=null;
try {
    $user=auth_require_permission('comercial');
    if ($_SERVER['REQUEST_METHOD']!=='POST' || !auth_verify_csrf($_POST['csrf'] ?? null))
        throw new InvalidArgumentException('Sesión no válida.');
    $id=filter_var($_POST['id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!$id) throw new InvalidArgumentException('Cotización no válida.');
    $db->begin_transaction();
    $stmt=$db->prepare('SELECT cot_status FROM cotizaciones WHERE id_coti=? FOR UPDATE');
    $stmt->bind_param('i',$id); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$row || cotizacionEstatusClave($row['cot_status'])!=='preparacion') throw new InvalidArgumentException('La cotización ya no está en preparación.');
    $quote=cotizacionDetalle($db,$id);
    $pending=cotizacionPendientesParaPdf($quote,$quote['partidas']);
    if (empty($quote['contacto_actual']) || empty($quote['direccion_actual_id']) || empty($quote['empresa_actual']))
        $pending[]='empresa, contacto o dirección';
    if ($pending) throw new InvalidArgumentException('Pendiente: '.implode(', ',$pending));
    if (!defined('DIGITAPP_PDF_MEMORIA')) define('DIGITAPP_PDF_MEMORIA',true);
    $pdf=(static function(int $id): array { $_POST=['cotizacion_id'=>$id]; return require __DIR__ . '/../../fpdf/cotizacionPDF.php'; })($id);
    $doc=documentosArchivarCotizacion($db,$quote,$pdf['bytes'],(int)$user['id'],false);
    $snapshot=json_encode($quote,JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $op=(int)$quote['oportunidad_id']; $uid=(int)$user['id'];
    $stmt=$db->prepare('INSERT INTO cotizaciones_envios (cotizacion_id,oportunidad_id,documento_id,datos,usuario_id) VALUES (?,?,?,?,?)');
    $stmt->bind_param('iiisi',$id,$op,$doc,$snapshot,$uid); $stmt->execute(); $stmt->close();
    $stmt=$db->prepare("UPDATE cotizaciones SET cot_status='finalizada',version=version+1 WHERE id_coti=?");
    $stmt->bind_param('i',$id); $stmt->execute(); $stmt->close();
    $db->commit();
    echo json_encode(['ok'=>true]);
} catch (Throwable $e) {
    $db->rollback();
    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    echo json_encode(['error'=>$e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo finalizar la cotización.']);
}
