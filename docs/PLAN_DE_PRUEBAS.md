# Plan de pruebas — NexusERP

| Dato                    | Valor                                                                       |
| ----------------------- | --------------------------------------------------------------------------- |
| Proyecto                | NexusERP: CRM, pre-nómina y asistente de IA multiempresa                    |
| Versión del plan        | 1.1 (30/11/2026)                                                            |
| Versión evaluada        | 1.0.1                                                                       |
| Documentos relacionados | [Casos de prueba](CASOS_DE_PRUEBA.md) y [Proceso de liberación](RELEASE.md) |

## 1. Objetivos

**General:** comprobar que NexusERP funciona según lo esperado y protege los datos de cada empresa antes de liberar cambios a producción.

**Específicos:**

1. Verificar los cálculos de asistencia (retardos, horas extra, salidas anticipadas, turnos nocturnos).
2. Verificar los flujos de autenticación y recuperación de contraseña.
3. Comprobar el aislamiento de datos entre empresas y los permisos por rol.
4. Validar los módulos de CRM/Meta, checadas, pre-nómina, asistente de IA y WhatsApp.
5. Detectar regresiones en cada cambio mediante ejecución automatizada.

## 2. Alcance

### Incluido

| Módulo                 | Qué se prueba                                                                                                 |
| ---------------------- | ------------------------------------------------------------------------------------------------------------- |
| Autenticación y cuenta | Inicio y cierre de sesión con RFC, 2FA, verificación de correo, recuperación de contraseña, perfil, seguridad |
| Plataforma y soporte   | Alta de empresas, invitaciones, usuario de soporte de solo lectura                                            |
| Dashboard y CRM        | Indicadores, conexión con Meta, campañas, importación de leads                                                |
| Checadas y asistencias | Registro de entradas y salidas, vinculación con empleados, cálculo diario                                     |
| Pre-nómina             | Catálogos, empleados, importación CSV, aislamiento por empresa                                                |
| Nexus IA y WhatsApp    | Chat, consultas, reportes PDF, acciones con confirmación, niveles de acceso                                   |

### Excluido en esta versión

- Pruebas automatizadas en navegador (E2E) y de la interfaz Vue.
- Pruebas de carga, estrés y rendimiento.
- Llamadas reales a Gemini, Meta y WhatsApp: se simulan.
- Medición de cobertura de código: todavía no se genera reporte.

## 3. Tipos de pruebas

| Tipo                       | Descripción                                                                                                                                                         | Ubicación                                | Casos actuales |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------- | -------------- |
| Unitarias                  | Clases y funciones aisladas: cálculo de asistencia, permisos del asistente, etiquetas, vectores, formato de WhatsApp                                                | `tests/Unit`                             | 24             |
| Integración                | Petición HTTP, lógica y base de datos con servicios externos simulados                                                                                              | `tests/Feature`                          | 191            |
| Funcionales                | Flujos principales desde el servidor (incluidos en integración) y recorrido manual con el [manual de usuario](MANUAL_DE_USUARIO.md)                                 | `tests/Feature` y manual                 | Ver casos      |
| Seguridad                  | Autenticación, autorización por rol, rutas protegidas, aislamiento entre empresas, token del puente, límites de peticiones, texto de inyección SQL, datos sensibles | Dentro de `tests/Unit` y `tests/Feature` | Ver casos      |
| Análisis estático y estilo | PHP (PHPStan/Larastan, Pint) y frontend (`vp check`, `vue-tsc`)                                                                                                     | `composer ci:check`                      | —              |
| Regresión                  | Toda la suite en cada pull request y en cada push a `main`                                                                                                          | GitHub Actions                           | 215            |

No hay todavía pruebas dedicadas a XSS ni a CSRF: las pruebas envían un token CSRF fijo, pero ninguna comprueba que se rechace una petición sin él.

## 4. Estrategia

1. El desarrollador escribe o actualiza las pruebas junto con su cambio.
2. Ejecuta la suite en local antes de abrir el pull request.
3. GitHub Actions (`.github/workflows/tests.yml`) ejecuta `composer ci:check`.
4. Los fallos se registran con el ID del caso, severidad y pasos para reproducir, y se corrigen antes de integrar.
5. Después de desplegar se hace una verificación de humo: abrir `/login`, iniciar sesión y entrar a cada módulo.

## 5. Ambientes y datos

| Ambiente             | Detalle                                                                                                                   |
| -------------------- | ------------------------------------------------------------------------------------------------------------------------- |
| Local                | PHP 8.3 o superior (ejecución documentada: 8.5.13), MySQL, Node                                                           |
| Base de pruebas      | Aislada. `tests/TestCase.php` cancela la ejecución si la base no es SQLite en memoria o no se llama `nexus_erp_*_test(s)` |
| Integración continua | Ubuntu, PHP 8.3, Node 22                                                                                                  |
| Producción           | `https://nexus.exoasistent.com`. **No se ejecutan pruebas automatizadas aquí**                                            |
| Datos de prueba      | Fábricas de usuarios, datos sembrados por las migraciones y `NexusAiDemoSeeder`                                           |

Comando con MySQL (crear antes la base vacía):

```bash
composer install
DB_CONNECTION=mysql DB_DATABASE=nexus_erp_local_test php vendor/bin/pest
```

Antes de ejecutar, asegúrate de que no exista configuración en caché (`php artisan config:clear`): con caché, las variables del comando se ignoran.

## 6. Criterios

### De entrada

- El código compila y las dependencias están instaladas.
- Existe una base de pruebas aislada.

### De aceptación

| #   | Criterio                                                           | Meta  | Estado al 30/11/2026                                                 |
| --- | ------------------------------------------------------------------ | ----- | -------------------------------------------------------------------- |
| 1   | Pruebas unitarias aprobadas                                        | 100 % | Cumple (24 de 24)                                                    |
| 2   | Pruebas de integración aprobadas                                   | 100 % | Cumple con MySQL (191 de 191)                                        |
| 3   | Fallos en autenticación, autorización o aislamiento entre empresas | 0     | Cumple                                                               |
| 4   | Defectos críticos o altos abiertos                                 | 0     | Pendiente: falta el registro de defectos                             |
| 5   | Pipeline de CI en verde                                            | Sí    | Verificado en una simulación local; pendiente de confirmar en GitHub |
| 6   | Migraciones ejecutables en la base de pruebas por defecto          | Sí    | Cumple                                                               |

### De salida

Se libera cuando se cumplen todos los criterios de aceptación. Para la versión 1.0.1 faltan los criterios 4 y 5.

### De suspensión y reanudación

Se suspende si las migraciones fallan o la base de pruebas no está disponible; se reanuda al corregirlo.

## 7. Herramientas

| Herramienta                     | Versión              | Uso                                                     |
| ------------------------------- | -------------------- | ------------------------------------------------------- |
| Pest                            | 4.7.8                | Ejecución de pruebas                                    |
| PHPUnit                         | 12.5.33              | Motor de pruebas                                        |
| Mockery                         | 1.6.15               | Objetos simulados                                       |
| Utilidades de prueba de Laravel | Laravel 13.35.0      | HTTP, correo, notificaciones y almacenamiento simulados |
| Larastan / PHPStan              | 3.13.0               | Análisis estático                                       |
| Laravel Pint                    | 1.32.1               | Estilo de código                                        |
| vue-tsc y `vp check`            | según `package.json` | Revisión del frontend                                   |
| GitHub Actions                  | —                    | Integración continua                                    |
| Dependabot                      | —                    | Revisión de dependencias                                |

## 8. Responsables

Asignación propuesta según el historial de cambios del repositorio; el equipo debe confirmarla.

| Integrante                    | Rol en las pruebas                | Módulos                                 |
| ----------------------------- | --------------------------------- | --------------------------------------- |
| Juan Ángel Castañeda Chávez   | Líder; aprueba la liberación      | Nexus IA, WhatsApp, soporte, despliegue |
| Luis Fernando Robles Ibarra   | Responsable de pruebas del módulo | Autenticación, CRM y Meta               |
| José Eduardo Villarreal Pérez | Responsable de pruebas del módulo | Pre-nómina                              |
| Yahir Álvarez Amaya           | Responsable de pruebas del módulo | Asistencias, horarios y cálculo         |
| Aziel Atlai Ochoa Alvarado    | Responsable de pruebas del módulo | Checadas, catálogos y empleados         |

## 9. Calendario

| Actividad            | Momento                              |
| -------------------- | ------------------------------------ |
| Pruebas locales      | Antes de cada pull request           |
| Ejecución en CI      | En cada pull request y push a `main` |
| Verificación de humo | Después de cada despliegue           |
| Revisión del plan    | Al cerrar cada sprint                |

## 10. Riesgos

| Riesgo                                        | Efecto                                           | Mitigación                                             |
| --------------------------------------------- | ------------------------------------------------ | ------------------------------------------------------ |
| Pruebas desactualizadas respecto a las reglas | Fallos falsos o defectos ocultos                 | Actualizar las pruebas en el mismo cambio que la regla |
| La CI usa SQLite                              | 70 ejecuciones se omiten y no se verifican en CI | Ejecutar la suite con MySQL antes de liberar           |
| Ejecutar pruebas contra una base real         | Pérdida de datos                                 | Protección en `TestCase`; no probar en producción      |
| Correo sin configurar en producción           | La recuperación de contraseña no envía correos   | Configurar SMTP antes de la validación final           |

## 11. Entregables

- Este plan.
- [Documentación de casos de prueba](CASOS_DE_PRUEBA.md) con resultados.
- [Manual de usuario](MANUAL_DE_USUARIO.md).
