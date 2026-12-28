# Firmas de correo

Administración de catálogos → Firmas de correo permite al administrador configurar una firma activa por usuario. Los envíos de documentos incorporan la firma del usuario conectado, con el logotipo de SERVICOM y una alternativa de texto para clientes de correo sin HTML. Sin firma activa se conserva la identificación de Notificaciones SERVICOM.

La migración `database/migrations/20261229_firmas_correo.sql` crea la tabla e inicializa la firma de Israel si existe su cuenta con el correo indicado. Es idempotente y conserva firmas ya registradas. Aplicar al entorno correspondiente antes de usar la administración de firmas.
