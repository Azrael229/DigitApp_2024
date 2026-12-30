<?php
declare(strict_types=1);
require_once __DIR__ . '/../auth/bootstrap.php';
require_once __DIR__ . '/../auth/mail_service.php';
require_once __DIR__ . '/versiones.php';
require_once __DIR__ . '/../ordenes_servicio/common.php';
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
    $fullOrder=os_get($db,$id);
    $dir=documentosCarpetaOrden($fullOrder);
    require_once __DIR__ . '/orden_fisicos.php';
    $documents=[];
    foreach (documentosListarOrden($dir) as $file) {
        if ($file['mime'] !== 'application/pdf') continue;
        $documents[]=['tipo'=>'archivo','id'=>$file['nombre'],'nombre'=>$file['nombre'],
            'version'=>1,'disponible'=>true];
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
        $path=documentosArchivoOrden($dir,(string)$match['id']);
        $bytes=file_get_contents($path);
        if ($bytes===false || !str_starts_with($bytes,'%PDF-')) throw new RuntimeException('PDF no disponible.');
        $attachments[]=['bytes'=>$bytes,'nombre'=>$match['nombre']];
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
        $root=documentosRaizPrivada();
        foreach ($attachments as $attachment) {
            $relative=str_replace(chr(92),'/',substr(documentosArchivoOrden($dir,$attachment['nombre']),strlen($root)+1));
            $stmt=$db->prepare('UPDATE documentos_versiones v JOIN documentos d ON d.id=v.documento_id SET v.notificado_at=NOW() WHERE d.ruta_relativa=?');
            $stmt->bind_param('s',$relative); $stmt->execute(); $stmt->close();
        }
    } catch (Throwable $e) { error_log('Correo enviado; no se pudo registrar la notificación.'); }

    echo json_encode(['ok'=>true,'contactos'=>count($selectedContacts),'documentos'=>count($attachments)]);
} catch (Throwable $e) {
    http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    if (!$e instanceof InvalidArgumentException) error_log('Envío de orden: '.$e->getMessage());
    echo json_encode(['error'=>$e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo confirmar el envío. Revisa el servidor antes de reenviar.']);
}
