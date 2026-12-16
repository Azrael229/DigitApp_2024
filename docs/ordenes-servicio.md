# Órdenes de servicio

## Datos y sello

Mientras la orden está abierta, el detalle y la impresión consultan los datos vigentes del equipo y del cliente. Los cambios de equipos entre pestañas notifican al detalle para que vuelva a consultar.

La acción **Aprobar y sellar** está disponible para los usuarios con acceso a Operación. Antes de confirmar, el servidor comprueba que los datos no hayan cambiado desde su consulta. Al sellar guarda en `orden_servicio_sellos` una fotografía de los datos de la orden, incluyendo cliente, entrega, equipos, instrucciones y notas, junto con el usuario y la fecha. La consulta y la impresión utilizan esa fotografía. El archivo PDF se genera al imprimir y no se almacena.

Una orden sellada no admite edición, cambios de estado ni incorporación de equipos. El catálogo maestro puede seguir actualizándose sin alterar la orden sellada. Los informes vinculados conservan su propio flujo de aprobación.

## Instalación

Aplicar la migración local `database/migrations/20261216_sellos_orden_servicio.sql` antes de desplegar el código. Crea únicamente la tabla de sellos. La instalación en producción requiere revisar primero su esquema y contar con autorización expresa.
