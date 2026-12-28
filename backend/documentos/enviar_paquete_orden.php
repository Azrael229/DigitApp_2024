<?php
declare(strict_types=1);
require_once __DIR__ . '/../auth/bootstrap.php';
require_once __DIR__ . '/../auth/mail_service.php';
require_once __DIR__ . '/versiones.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    auth_require_permission('operacion');
    $db=auth_db();
    $id=filter_var($_GET['id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!$id) throw new InvalidArgumentException('Orden no válida.');
    $stmt=$db->prepare('SELECT os.numero_servicio,ov.empresa_id,ov.contacto_id FROM ordenes_servicio os
        JOIN ordenes_venta ov ON ov.id=os.orden_venta_id JOIN orden_servicio_sellos s ON s.orden_servicio_id=os.id WHERE os.id=?');
    $stmt->bind_param('i',$id); $stmt->execute(); $order=$stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$order) throw new InvalidArgumentException('La orden debe estar aprobada y firmada.');
    $company=(int)$order['empresa_id'];
    $stmt=$db->prepare('SELECT c.id,c.nombre,c.correo FROM empresa_contactos ec JOIN contactos c ON c.id=ec.id_contacto
        WHERE ec.id_empresa=? AND ec.activo=1 AND c.activo=1 ORDER BY c.nombre,c.id');
    $stmt->bind_param('i',$company); $stmt->execute(); $contacts=$stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
    $documents=[];
    foreach ([['orden_servicio',$id,$order['numero_servicio']]] as [$type,$record,$label]) {
        $version=0;
        try { $v=documentosVersionArchivo($db,$type,$record); $version=(int)$v['version_documental']; }
        catch (RuntimeException $e) { /* Se muestra la orden aunque falte archivar su PDF. */ }
        $documents[]=['tipo'=>$type,'id'=>$record,'nombre'=>$label,'version'=>$version,'disponible'=>$version>0];
    }
    $stmt=$db->prepare("SELECT id,folio,estado FROM informes_metrologicos WHERE orden_servicio_id=? ORDER BY folio");
    $stmt->bind_param('i',$id); $stmt->execute(); $reports=$stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
    foreach ($reports as $report) {
        $version=0;
        if ($report['estado']==='aprobado') try {
            $v=documentosVersionArchivo($db,'informe',(int)$report['id']);
            $version=(int)$v['version_documental'];
        } catch (RuntimeException $e) { /* El informe aprobado aún puede carecer de PDF. */ }
        $documents[]=['tipo'=>'informe','id'=>(int)$report['id'],'nombre'=>$report['folio'],
            'version'=>$version,'disponible'=>$version>0,'estado'=>$report['estado']];
    }
    if ($_SERVER['REQUEST_METHOD']==='GET') {
        echo json_encode(['contactos'=>$contacts,'contacto_id'=>$order['contacto_id'],'documentos'=>$documents,
            'numero'=>$order['numero_servicio'],'csrf'=>auth_csrf()],JSON_UNESCAPED_UNICODE); exit;
    }
    if ($_SERVER['REQUEST_METHOD']!=='POST' || !auth_verify_csrf($_POST['csrf'] ?? null))
        throw new InvalidArgumentException('Sesión de envío no válida.');
    $selectedContacts=array_map('intval',(array)($_POST['contactos'] ?? []));
    $to=[];
    foreach (array_unique($selectedContacts) as $contactId) {
        $contact=array_values(array_filter($contacts,static fn($c)=>(int)$c['id']===$contactId))[0] ?? null;
        if (!$contact || !filter_var($contact['correo'],FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Contacto no válido.');
        $to[]=$contact['correo'];
    }
    $selected=(array)($_POST['documentos'] ?? []);
    $attachments=[];
    foreach (array_unique($selected) as $key) {
        $match=null;
        foreach ($documents as $doc) if ($doc['tipo'].':'.$doc['id'].':'.$doc['version']===$key) { $match=$doc; break; }
        if (!$match || !$match['disponible']) throw new InvalidArgumentException('Un documento no está disponible o cambió. Recarga el selector.');
        $v=documentosVersionArchivo($db,$match['tipo'],$match['id']);
        if ((int)$v['version_documental']!==$match['version']) throw new InvalidArgumentException('El documento cambió.');
        $bytes=file_get_contents($v['path']);
        if ($bytes===false || !str_starts_with($bytes,'%PDF-')) throw new RuntimeException('PDF no disponible.');
        $attachments[]=['bytes'=>$bytes,'nombre'=>$v['nombre_original'],'version_id'=>(int)$v['id']];
    }
    if (!$attachments) throw new InvalidArgumentException('Selecciona al menos un PDF.');
    $internal=['contacto@servicombasculas.com.mx','israel@servicombasculas.com.mx'];
    $cc=array_values(array_diff($internal,$to));
    if (!$to) { $to=[array_shift($cc)]; }
    $subject=trim((string)($_POST['asunto'] ?? ''));
    $body=trim((string)($_POST['mensaje'] ?? ''));
    if ($subject==='' || strlen($subject)>250 || preg_match('/[\r\n]/',$subject) || $body==='' || strlen($body)>30000)
        throw new InvalidArgumentException('Revisa el asunto y el mensaje.');
    $first=array_shift($attachments);
    digitapp_document_mail($to,$cc,$subject,$body,$first['bytes'],$first['nombre'],$attachments);
    $attachments[]=$first;
    try {
        foreach ($attachments as $attachment) {
            $stmt=$db->prepare('UPDATE documentos_versiones SET notificado_at=NOW() WHERE id=?');
            $stmt->bind_param('i',$attachment['version_id']); $stmt->execute(); $stmt->close();
        }
    } catch (Throwable $e) { error_log('Paquete enviado; registro de notificación pendiente.'); }
    echo json_encode(['ok'=>true,'contactos'=>count($selectedContacts),'documentos'=>count($attachments)]);
} catch (Throwable $e) {
    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    if (!$e instanceof InvalidArgumentException) error_log('Envío de orden: '.$e->getMessage());
    echo json_encode(['error'=>$e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo confirmar el envío. Revisa el servidor antes de reenviar.']);
}
