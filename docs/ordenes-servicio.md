# Órdenes de servicio

## Datos y sello

Mientras la orden está abierta, el detalle y la impresión consultan los datos vigentes del equipo y del cliente. Los cambios de equipos entre pestañas notifican al detalle para que vuelva a consultar.

La acción **Aprobar y sellar** está disponible para los usuarios con acceso a Operación. Antes de confirmar, el servidor comprueba que los datos no hayan cambiado desde su consulta. Al sellar guarda en `orden_servicio_sellos` una fotografía de los datos de la orden, incluyendo cliente, entrega, equipos, instrucciones y notas, junto con el usuario y la fecha. La consulta y la impresión utilizan esa fotografía. El archivo PDF se genera al imprimir y no se almacena.

El sellado requiere los nombres y firmas del cliente y del técnico, la confirmación de aceptación, los datos del cliente y al menos un equipo con descripción, ubicación, Max, d, e y clase. Marca, modelo, identificación y serie pueden quedar vacíos.

Cada firmante abre su ventana, puede borrar el trazo y acepta expresamente el contenido. Ambas firmas habilitan el sellado. Imprimir orden permanece disponible y abre únicamente el PDF. Las firmas se incorporan una sola vez y se descartan de la memoria de la vista tras generar el PDF. Para otra impresión firmada, ambas personas deben volver a firmar. Las impresiones sin firmas siguen disponibles.

No se guardan ni se abren archivos PNG. En el sello original se conservan los nombres, la fecha, la aceptación y las huellas SHA-256 de los PNG. Las firmas nuevas para impresión son temporales y no sustituyen las del sello.

Solo un administrador autenticado puede editar una orden sellada tras confirmar su contraseña. La edición sobrescribe la fotografía conservando las firmas originales y el folio. El PDF indica que hubo una edición administrativa posterior. Se mantiene el acceso de consulta para los usuarios autorizados. Los informes vinculados conservan su propio flujo de aprobación.

La integración de archivos queda separada en `backend/ordenes_servicio/firmas.php` y el flujo de generación en `fpdf/ordenServicioPDF.php`. Una futura conexión al servidor privado deberá incorporar almacenamiento seguro y recuperación de los originales antes de retirar el archivo manual.

## Instalación

Aplicar la migración local `database/migrations/20261216_sellos_orden_servicio.sql` antes de desplegar el código. Crea únicamente la tabla de sellos. La instalación en producción requiere revisar primero su esquema y contar con autorización expresa.

## Formato de orden de servicio

La primera página carta contiene fecha de asignación, fecha de realización del servicio y fecha de aceptación en formato AAAA-MM-DD. La realización se registra al sellar. La primera hoja admite cinco equipos. Las siguientes repiten el encabezado, tipo y fechas y admiten hasta diez equipos en dos grupos de cinco. Las firmas aparecen al pie de la última hoja. El texto extenso se conserva en hojas de continuación. Trabajos realizados se guarda en la orden y se puede completar desde su detalle. Las instrucciones históricas se conservan.

La columna local `trabajos_realizados` se añadió mediante `database/migrations/20261219_trabajos_realizados_os.sql`. Producción requiere una revisión y autorización independiente.

En el detalle de una orden abierta, Guardar trabajos guarda conjuntamente `trabajos_realizados` y `notas` en `ordenes_servicio`, identificada por su ID. Al volver al detalle se recuperan ambos campos. La versión evita sobrescribir cambios concurrentes. Las órdenes selladas mantienen sus datos de consulta y requieren la edición administrativa autorizada.

El PDF incluye trabajos realizados y notas en la sección de trabajos, con hojas de continuación si el texto excede el espacio. En órdenes selladas, Descargar orden descarga y abre el PDF con el folio y tipo en el nombre. Las firmas disponibles se incorporan una sola vez; para otro PDF firmado se requiere firmar de nuevo.
