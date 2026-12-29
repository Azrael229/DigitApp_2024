# Archivos de productos

En el detalle de un producto existente o nuevo, la sección Gestión documental permite al administrador cargar imágenes JPG/PNG y PDF de fichas técnicas, brochures, catálogos u otros documentos. La primera imagen es principal; se puede elegir otra. Los usuarios con permiso de productos pueden consultar y descargar.

Los archivos se guardan bajo `DIGITAPP_DOCUMENTS_ROOT/PRODUCTOS/PRODUCTO_000123/`, separados por tipo. La raíz debe existir fuera del directorio público y permitir escritura al proceso PHP. La tabla `catalogo_producto_archivos` relaciona los archivos con el ID del producto. Los nombres físicos son únicos y el nombre original se conserva para consulta.

Aplicar `database/migrations/20270102_producto_archivos.sql` después de respaldar la base de datos. La migración solo crea la tabla; no modifica productos existentes. No subir archivos privados al repositorio.

El botón de WhatsApp usa el menú de compartir del dispositivo cuando admite imágenes. En otros navegadores permite copiar la imagen y abrir WhatsApp con texto y precio público. La disponibilidad de copia depende del navegador y de HTTPS o localhost. No utiliza la API de WhatsApp ni envía mensajes automáticamente.

En el envío de propuestas se pueden seleccionar PDF de productos incluidos en las cotizaciones elegidas. Los adjuntos se envían mediante el SMTP ya configurado. Las partidas antiguas sin vínculo al catálogo no permiten identificar automáticamente sus fichas.
