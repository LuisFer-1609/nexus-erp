# Changelog

Los cambios relevantes de NexusERP se registran aquí. El formato sigue [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/) y las versiones siguen [Versionado Semántico](https://semver.org/lang/es/).

## [1.0.1] - 2026-11-30

### Corregido

- Las migraciones ya no declaran dos veces la llave primaria, por lo que corren en SQLite. El esquema en MySQL no cambia.
- Las etiquetas de estado de Pre-nómina y del modal de ajuste se mostraban vacías.
- El encabezado de Pre-nómina no mostraba la ruta «Recursos Humanos / Nómina».
- Pruebas desactualizadas respecto a las reglas de acceso (empresa y rol), al historial del chat y a la vinculación de checadas; y una prueba de WhatsApp que no enviaba los identificadores del remitente.

### Cambiado

- Formato y análisis estático en verde: Pint, PHPStan, `vp check` y `vue-tsc`.
- Los catálogos desconocidos responden 404.

### Agregado

- Plan de pruebas, documentación de casos de prueba y manual de usuario.
- Este changelog y el proceso de release.

## [1.0.0] - 2026-11-30

Primera versión desplegada en producción (commit `b42237c`).

### Agregado

- Autenticación con RFC de la empresa, verificación en dos pasos, recuperación de contraseña e invitaciones.
- Administración de empresas y usuarios, y usuario de soporte de solo lectura.
- CRM con leads, clientes y conexión con Meta para campañas.
- Dashboard con indicadores de Meta y leads.
- Checadas con geolocalización y sincronización con asistencias.
- Empleados, catálogos, importación CSV, horarios y asistencias.
- Pre-nómina con cálculo, ajustes, estados de aprobación y exportaciones.
- Asistente Nexus IA con consultas, reportes PDF y acciones con confirmación.
- Nexus por WhatsApp en chats y grupos con permisos.

[1.0.1]: https://github.com/LuisFer-1609/nexus-erp/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/LuisFer-1609/nexus-erp/releases/tag/v1.0.0
