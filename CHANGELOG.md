# Historial de versiones de DigitApp 2024

## 1.0.0

Versión inicial del sistema de publicación de versiones.

- Historial de cambios visible en Inicio, con los commits anteriores conservados en `docs/historial-git.json`.
- Versión instalada visible en la barra lateral.
- Gestión documental de cotizaciones, con carga de PDF históricos y acceso desde los listados.
- Archivado de PDF de cotizaciones generadas sin sobrescribir archivos anteriores.
- Acceso al PDF archivado desde cotizaciones y oportunidades comerciales.

## Criterio para futuras publicaciones

Usar `mayor.menor.corrección`. Incrementar el último número para correcciones, el segundo para funciones compatibles y el primero para cambios incompatibles. Cada componente admite varios dígitos.

Actualizar `DIGITAPP_VERSION` en `backend/auth/config.php` y registrar fecha y resumen en este archivo antes del commit autorizado. El número visible corresponde al código instalado. Los commits anteriores a 1.0.0 se presentan con sus fechas y mensajes originales, sin asignarles versiones retrospectivas.
