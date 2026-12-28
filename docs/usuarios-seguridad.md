# Usuarios, sesiones y seguridad

## Alcance

DigitApp 2024 utiliza tres roles fijos:

- **Administrador:** acceso completo, gráficas, usuarios, sesiones y bitácora.
- **Administrativo:** flujo de clientes, comercial y operativo, informes, productos y facturación sin gráficas.
- **Técnico-administrativo:** flujo de clientes, comercial y operativo, informes y productos; sin facturación ni XML.

Los permisos se validan en el servidor. Ocultar una opción del menú no sustituye esa validación.

## Primera configuración local

Mientras la tabla `usuarios` esté vacía, `configurar_administrador.php` permite crear el único administrador. La página solo responde desde la propia computadora y se deshabilita automáticamente al existir el primer usuario.

Correo de acceso previsto: `israel@servicombasculas.com.mx`.

Correo de recuperación confirmado: `israel.navarrete229@gmail.com`.

## Contraseñas y bloqueos

- Longitud entre 5 y 128 caracteres.
- Se permiten frases y espacios.
- Las contraseñas se guardan con `password_hash()` y se comprueban con `password_verify()`.
- No se pueden reutilizar las últimas cinco contraseñas.
- Cinco intentos fallidos bloquean 15 minutos; el siguiente grupo de cinco bloquea 30 minutos.
- Un acceso correcto reinicia el contador y el nivel de bloqueo.
- Las contraseñas temporales obligan a establecer una contraseña personal.

## Sesiones y dispositivos

- Cada sesión vence 30 días después de iniciarse, aunque exista actividad.
- Cerrar el navegador no cierra la sesión.
- Los dispositivos confiables permanecen registrados hasta que el usuario o el administrador los revoquen.
- Cada usuario puede cerrar sus sesiones y retirar sus dispositivos.
- El administrador puede consultar o cerrar cualquier sesión y cerrar todas las sesiones del sistema.
- Desactivar un usuario revoca inmediatamente sus sesiones activas.

## Recuperación por correo

Los enlaces vencen en 30 minutos y son de un solo uso. El correo alternativo debe verificarse. Para habilitar el envío, copiar `config/correo.example.php` como `config/correo.php` y definir una dirección remitente válida. El archivo real está excluido de Git.

## Bitácora

`seguridad_bitacora` registra accesos, bloqueos, cambios de contraseña, dispositivos y acciones administrativas. No guarda contraseñas, cookies ni tokens. La interfaz administrativa muestra los últimos 90 días y la limpieza se ejecuta después de un acceso correcto.

## Guardado de formularios y versiones

- Los formularios ya no guardan ni restauran datos en `localStorage`; el usuario debe guardarlos explícitamente en la aplicación para retomarlos después.
- Al recargar o salir antes de guardar, los cambios del formulario se descartan.
- La versión de aplicación en `localStorage` sigue controlando actualizaciones y recargas; las preferencias visuales y la sincronización entre pestañas también permanecen.
- Empresas, contactos, direcciones, equipos, oportunidades, cotizaciones y órdenes utilizan una versión de registro para impedir sobrescrituras simultáneas silenciosas.
