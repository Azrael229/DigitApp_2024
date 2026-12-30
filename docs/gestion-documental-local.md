# Gestión documental · etapa local

- Al finalizar una cotización se archiva el PDF con el folio como nombre, dentro de COTIZACIONES/folio/folio.pdf. La consulta previa no archiva.
- Los archivos de una orden viven juntos en la carpeta de su folio dentro de ORDENES_SERVICIO. El PDF y las firmas se conservan al sellar la orden.
- La finalización del informe congela sus datos y archiva su PDF junto a la orden. Los documentos físicos adicionales se listan desde la carpeta.
- Los productos separan IMAGENES, FICHAS_TECNICAS, COTIZACIONES_PROVEEDORES y DOCUMENTOS_ADICIONALES. La imagen principal se identifica mediante los metadatos existentes.
- La raíz privada se configura mediante DIGITAPP_STORAGE_PATH. No se incluyen archivos privados en el repositorio.

## Base local

Se amplió el valor permitido de catalogo_producto_archivos.tipo con cotizacion y el de informe_metrologico_historial.accion con finalizar. No se eliminaron registros. Se mantienen las tablas existentes de documentos oficiales, versiones y firmas por compatibilidad con el flujo actual; las cargas manuales consultan las carpetas físicas.

## Validación

Revisar sintaxis PHP y JavaScript y verificar permisos de escritura de PHP en la raíz privada. La publicación y adaptación de la base de producción requieren autorización posterior.
