# Historial de versiones de DigitApp 2024

## 1.0.16 — 2026-12-28

- Corrige carga de imágenes y eliminación documental de productos

## 1.0.15 — 2026-12-28

- Identifica carpetas nuevas de productos por ID, marca y modelo

## 1.0.14 — 2026-12-28

- Fija columnas y miniaturas de productos en PDF de cotización

## 1.0.13 — 2026-12-28

- Integra tiempos de entrega y garantías en productos

## 1.0.12 — 2026-12-28

- Agrega filtros múltiples reutilizables en productos

## 1.0.11 — 2026-12-28

- Gestiona archivos de productos y copia datos de catálogo

## 1.0.10 — 2026-12-28

- Corrige catálogos y mejora la creación de opciones

## 1.0.9 — 2026-12-28

- Corrige la consulta y mejora la creación de opciones en la administración de catálogos

## 1.0.8 — 2026-12-28

- Añade gestión documental a oportunidades comerciales

## 1.0.7 — 2026-12-28

- Añade gestión documental y vista previa de fotografías a oportunidades comerciales.

## 1.0.6 — 2026-12-28

- Archiva y consulta órdenes e informes, con envío de paquetes y mensajes editables.
- Mejora la aprobación, los enlaces PDF y las versiones documentales.

## 1.0.5 — 2026-12-28

- Muestra resultado del envío de propuestas durante cinco segundos

## 1.0.4 — 2026-12-28

- Unifica relaciones de contactos con empresas

## 1.0.3 — 2026-12-28

- Integrar envío de propuestas y firmas de correo

## 1.0.2 — 2026-12-28

- Actualización automática del historial de novedades y versiones

## 1.0.1 — 2026-12-28

- Eliminación documental exclusiva de administradores.
- Historial de publicaciones visible en Inicio.

## 1.0.0

Versión inicial del sistema de publicación de versiones.

- Historial de cambios visible en Inicio, con los commits anteriores conservados en `docs/historial-git.json`.
- Versión instalada visible en la barra lateral.
- Gestión documental de cotizaciones, con carga de PDF históricos y acceso desde los listados.
- Archivado de PDF de cotizaciones generadas sin sobrescribir archivos anteriores.
- Acceso al PDF archivado desde cotizaciones y oportunidades comerciales.

## Criterio para futuras publicaciones

Usar `mayor.menor.corrección`. Incrementar el último número para correcciones, el segundo para funciones compatibles y el primero para cambios incompatibles. Cada componente admite varios dígitos.

El hook de Git registra automáticamente el mensaje y la fecha e incrementa la corrección al preparar cada commit. Activarlo una vez por clon con `git config core.hooksPath tools/git-hooks` y disponer de Python. El número visible corresponde al código instalado. Los commits anteriores a 1.0.0 se presentan con sus fechas y mensajes originales, sin asignarles versiones retrospectivas.
