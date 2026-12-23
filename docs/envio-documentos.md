# Envío de documentos por correo

La consulta de cotizaciones, órdenes de servicio selladas e informes aprobados ofrece Ver PDF y Enviar. El envío permite seleccionar el contacto y las copias internas, con descarga local activada por defecto. WhatsApp queda fuera del alcance.

## Configuración

1. Copiar `config/correo.example.php` a `config/correo.php` en cada servidor.
2. Configurar una cuenta SMTP autorizada, host, puerto, cifrado, usuario y contraseña. La propuesta es notificaciones@servicombasculas.com.mx con nombre Notificaciones SERVICOM.
3. Mantener el archivo real fuera de Git y restringir su lectura al servidor. El correo de respuesta será contacto@servicombasculas.com.mx.
4. Verificar con el proveedor SMTP la autorización del remitente y los registros SPF, DKIM y DMARC. Probar con destinatarios autorizados antes de habilitar el uso.

Se utiliza PHPMailer 6.10.0 incluido en lib/PHPMailer. El servicio informa aceptación SMTP; la entrega final depende del servidor destinatario.

Los PDF se generan en memoria mediante los generadores existentes. Las órdenes enviadas pueden incluir las firmas temporales mientras estén disponibles en la vista actual. Si ya no están disponibles, el modal advierte que el PDF irá sin firmas. Para obtener una copia firmada se mantiene el flujo de impresión firmado de la orden. No se crean tablas ni se almacenan adjuntos nuevos.
