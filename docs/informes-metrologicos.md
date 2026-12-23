# Informes metrológicos

Cada equipo de una orden de servicio admite un solo informe y folio. La empresa y la venta se obtienen de la orden. El informe se inicia desde el equipo correspondiente en el detalle de la orden de servicio; no tiene acceso de creación en la navegación lateral. El formulario permite guardar borradores incompletos y enviarlos a aprobación.

La barra superior del informe concentra las acciones. `Guardar cambios` conserva el registro y devuelve la pantalla a consulta. `Enviar para aprobación` solo puede utilizarse una vez; al enviarlo, deja el informe en consulta con estado pendiente y conserva el acceso a `Editar informe` y a la orden de servicio relacionada. Guardar cambios de un informe pendiente conserva ese estado y también devuelve la pantalla a consulta. En la consulta de un informe pendiente, solo el administrador ve `Aprobar informe` junto a `Editar informe`. La consulta e impresión están disponibles después de aprobarlo. Un administrador puede editar un informe aprobado tras confirmar su contraseña; los cambios sobrescriben el mismo registro, conservan su estado y folio, y no crean revisiones ni un registro de historial para esa edición.

Los datos se guardan en `informes_metrologicos` y el historial en `informe_metrologico_historial`. Las migraciones están en `database/migrations/20261215_informes_metrologicos.sql` y `database/migrations/20261215_informe_unico_equipo.sql`. La impresión se genera bajo demanda y calcula Clase y Min con la misma regla del formulario para que los gráficos de exactitud tengan sus parámetros al imprimir. Esta etapa no almacena archivos PDF ni modifica producción.

## Datos maestros y aprobación

Mientras el informe esté en borrador o pendiente de aprobación, la consulta recupera empresa, contacto, dirección e instrumento desde sus registros maestros. La pantalla vuelve a consultarlos al recuperar el foco y periódicamente, conservando las mediciones capturadas. Al aprobar se guarda una fotografía de esos datos en el JSON del informe. La consulta y la impresión del aprobado utilizan esa fotografía. Los informes anteriores conservan los datos disponibles en su registro y orden de servicio. Guardar o enviar abre la vista de consulta del mismo folio.

## Presentación de magnitudes

Las capacidades, divisiones y mediciones de básculas se muestran con punto decimal y un espacio entre grupos de tres dígitos enteros (por ejemplo, 12 500.005). Los cálculos y el guardado usan valores sin agrupadores. La regla se aplica también a las tablas de equipos y los PDF de informes y órdenes de servicio. El botón Imprimir informe está disponible en la consulta de informes aprobados.

## Consulta y edición
La consulta presenta los valores como texto compacto, incluidos los resultados de las pruebas. Los controles de captura aparecen al editar. La impresión y las restricciones de aprobación mantienen sus reglas.

## Captura de cargas
En repetibilidad, excentricidad y exactitud el usuario captura manualmente las cargas iniciales y finales de forma independiente. La aplicación no propone ni copia cargas. Los cálculos de EMT y resultados se conservan.

## Puntos de exactitud y gráficas

Exactitud permite elegir de cinco a diez puntos, con cinco por defecto y sin fila de cero. La cantidad se comparte entre las pruebas inicial y final. Las cargas se capturan manualmente y deben ser positivas y no superar la capacidad máxima. La consulta muestra la gráfica de cada fase con las mediciones y los límites EMT sobre la escala completa de carga.

La lectura de carga cero se captura al inicio, seguida de los cinco a diez puntos seleccionados. La gráfica se actualiza durante la edición conforme se capturan pares de carga e indicación, y permanece disponible en consulta. La línea une las mediciones en orden de carga y las etiquetas identifican las cargas reales sobre el eje X.

En pantalla y PDF, el eje Y rotula cero y los EMT positivos y negativos de los tramos efectivos. La escala vertical se amplía para incluir errores fuera de tolerancia. El eje X identifica las transiciones de EMT dentro de la capacidad máxima y conserva referencias de escala y cargas medidas.

En el PDF, cada fase conserva una hoja tamaño carta. Repetibilidad y excentricidad se colocan lado a lado y conservan carga, resultado, diferencia máxima y EMT. Exactitud ocupa todo el ancho. Los informes anteriores sin lectura cero conservan sus mediciones originales al consultarlos.
