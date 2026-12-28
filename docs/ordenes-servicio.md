# Órdenes de servicio

## Datos y sello

Mientras la orden está abierta, el detalle y la impresión consultan los datos vigentes del equipo y del cliente. Los cambios de equipos entre pestañas notifican al detalle para que vuelva a consultar.

La acción **Aprobar y sellar** comprueba que la orden no haya cambiado. Requiere trabajos realizados, datos del cliente, equipos con descripción, ubicación, Max, d, e y clase, nombres y ambas firmas. Marca, modelo, ID y serie pueden quedar vacíos.

Al confirmar, se guarda la fotografía en `orden_servicio_sellos`, se genera el PDF firmado y se archivan el PDF y los dos PNG bajo `CLIENTES/<ID>_<empresa>/<año>/<mes>/ORDENES_SERVICIO/<folio>/`. Los documentos quedan relacionados con la orden mediante las tablas documentales. El PDF se abre en otra pestaña. Si falla el almacenamiento o el registro, no se confirma el sello.

La sección Gestión documental permite cargar varios adjuntos, consultarlos y descargar archivos. Comparte interfaz y comportamiento con los documentos administrativos de empresa. Las firmas se consultan en la sección de aceptación mediante acceso autorizado.

Las órdenes selladas anteriormente sin archivos archivados conservan sus datos y huellas. No es posible recuperar sus trazos desde las huellas. La edición administrativa conserva el sello original archivado; el PDF archivado representa la aceptación original.

## Instalación

Aplicar la migración local `database/migrations/20261216_sellos_orden_servicio.sql` antes de desplegar el código. Crea únicamente la tabla de sellos. La instalación en producción requiere revisar primero su esquema y contar con autorización expresa.

## Formato de orden de servicio

La primera página carta contiene fecha de asignación, fecha de realización del servicio y fecha de aceptación en formato AAAA-MM-DD. La realización se registra al sellar. La primera hoja admite cinco equipos. Las siguientes repiten el encabezado, tipo y fechas y admiten hasta diez equipos en dos grupos de cinco. Las firmas aparecen al pie de la última hoja. El texto extenso se conserva en hojas de continuación. Trabajos realizados se guarda en la orden y se puede completar desde su detalle. Las instrucciones históricas se conservan.

La columna local `trabajos_realizados` se añadió mediante `database/migrations/20261219_trabajos_realizados_os.sql`. Producción requiere una revisión y autorización independiente.

En el detalle de una orden abierta, Guardar trabajos guarda conjuntamente `trabajos_realizados` y `notas` en `ordenes_servicio`, identificada por su ID. Al volver al detalle se recuperan ambos campos. La versión evita sobrescribir cambios concurrentes. Las órdenes selladas mantienen sus datos de consulta y requieren la edición administrativa autorizada.

El PDF incluye trabajos realizados y notas en la sección de trabajos, con hojas de continuación si el texto excede el espacio. En órdenes selladas, Descargar orden descarga y abre el PDF con el folio y tipo en el nombre. Las firmas disponibles se incorporan una sola vez; para otro PDF firmado se requiere firmar de nuevo.

## Secuencia de aceptación

En el detalle, los equipos preceden a Trabajos realizados. El indicador distingue texto pendiente de trabajos guardados. Se conservan las notas internas existentes sin mostrarlas en este flujo. El técnico firma primero y después el cliente. Modificar los trabajos invalida las firmas pendientes. El sellado requiere trabajos guardados y ambas firmas.
