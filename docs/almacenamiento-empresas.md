# Carpetas de empresas

Al crear una empresa desde el formulario, se comprueba el nombre o RFC existente y se crea `CLIENTES/000123_Nombre comercial/` con `ADMINISTRATIVOS`, `FOTOS` y `OTROS_DOCUMENTOS`. El ID procede de MySQL. Si ya existe una carpeta con ese ID se reutiliza; si hay varias se registra un error sin moverlas.

Configurar la variable de entorno del servidor web `DIGITAPP_DOCUMENTS_ROOT` con una ruta absoluta privada existente, fuera del directorio público, con permiso de escritura para PHP. Por ejemplo, una carpeta privada independiente en XAMPP o una ruta privada de la cuenta de hosting. No apuntar a la copia de migración ni a una carpeta pública sin revisar permisos y estructura. Reiniciar el servicio web si requiere recoger la variable.

Se crea también el año y mes actual con COTIZACIONES, ORDENES_SERVICIO, ORDENES_COMPRA, INFORMES y FACTURAS. Los períodos posteriores deberán crearse al archivar documentos. Si el almacenamiento falla, la empresa permanece guardada y se muestra un aviso; consultar el registro de errores de PHP. La creación puede reintentarse mediante `documentosCrearCarpetaEmpresa` usando el ID y nombre existentes. No se modifica la base de datos para esta función.

## Documentos administrativos en Ver empresa

La sección posterior a Actividad relacionada permite cargar PDF, XML, JPG, PNG, DOCX y XLSX de hasta 20 MB (sujeto a los límites de PHP). Se conserva el nombre original en ADMINISTRATIVOS y se registra la ruta relativa, fecha opcional, tamaño, tipo, usuario y SHA-256 en las tablas documentales existentes. No se sobrescriben archivos con el mismo nombre.

La tabla muestra también archivos administrativos preexistentes de la carpeta, aunque aún no tengan metadatos en MySQL. La consulta requiere permiso de clientes. Los PDF e imágenes se abren en otra pestaña; otros formatos se descargan. La raíz se configura por ambiente mediante DIGITAPP_DOCUMENTS_ROOT. En XAMPP de pruebas apunta a C:/xampp/digitapp_storage_pruebas; el histórico migrado se conserva por separado.
