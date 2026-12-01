# Registro y Gestión de Defectos (Bugs) — NexusERP

| Dato                    | Valor                                                                                                              |
| ----------------------- | ------------------------------------------------------------------------------------------------------------------ |
| Proyecto                | NexusERP: CRM, pre-nómina y asistente de IA multiempresa                                                           |
| Versión evaluada        | 1.0.1                                                                                                              |
| Módulo documentado      | Módulo de Pre-Nómina (integración con Checadas, Asistencias, Empleados y CI)                                       |
| Fecha de actualización  | 30/11/2026                                                                                                         |
| Documentos relacionados | [Plan de pruebas](PLAN_DE_PRUEBAS.md), [Casos de prueba](CASOS_DE_PRUEBA.md) y [Proceso de liberación](RELEASE.md) |

---

## 1. Criterios de clasificación y ciclo de vida

Para dar seguimiento formal a cada defecto detectado durante las pruebas funcionales, de integración y de análisis estático, se utilizan los siguientes niveles de severidad y estados:

### Severidad

| Nivel       | Criterio                                                                                                                               |
| ----------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| **Crítica** | Provoca fallos fatales (error 500), pérdida o corrupción de datos, cálculos erróneos graves o omisión de bloqueos de seguridad/estado. |
| **Alta**    | Impide completar un flujo principal o deja información desincronizada entre módulos sin bloquear la aplicación.                        |
| **Media**   | Afecta funcionalidades secundarias, validaciones de borde o persistencia parcial; existe flujo alternativo o impacto acotado.          |
| **Baja**    | Detalle visual, de formato o reporte incompleto sin impacto en la integridad de los datos.                                             |

### Ciclo de vida (flujo de seguimiento)

```text
Detectado ──▶ En corrección ──▶ Resuelto ──▶ Verificado
```

---

## 2. Resumen ejecutivo de defectos

| Severidad   | Detectados | Resueltos / Verificados | Abiertos |
| ----------- | ---------- | ----------------------- | -------- |
| **Crítica** | 4          | 4                       | 0        |
| **Alta**    | 5          | 5                       | 0        |
| **Media**   | 5          | 5                       | 0        |
| **Baja**    | 1          | 1                       | 0        |
| **Total**   | **15**     | **15**                  | **0**    |

> **Cumplimiento de criterio de aceptación:** Se cumple el criterio #4 definido en el [Plan de pruebas](PLAN_DE_PRUEBAS.md) (_0 defectos críticos o altos abiertos_) para la liberación de la versión `1.0.1`.

---

## 3. Índice rápido de defectos

| ID      | Módulo / Archivo                                | Título del defecto                                                       | Severidad | Estado                | Seguimiento (PR / Commit)        |
| ------- | ----------------------------------------------- | ------------------------------------------------------------------------ | --------- | --------------------- | -------------------------------- |
| BUG-001 | `app/Services/PreNominaService.php`             | Constantes inexistentes en modelos `Employee` y `Attendance`             | Crítica   | Resuelto / Verificado | `fc3f229` (PR #31)               |
| BUG-002 | `PreNominaService.php` / Modelos de nómina      | Fallos silenciosos al guardar en BD (`MassAssignmentException`)          | Crítica   | Resuelto / Verificado | `fc3f229` (PR #31)               |
| BUG-003 | `PreNominaService.php`                          | Mezcla de empleados entre frecuencias y filtro de estatus                | Alta      | Resuelto / Verificado | Módulo Pre-Nómina (PR #31 / #37) |
| BUG-004 | `PreNominaService.php` / Checadas / `incidents` | Cálculo incorrecto con múltiples checadas por día                        | Crítica   | Resuelto / Verificado | `493c033` (PR #28 / #37)         |
| BUG-005 | Checadas / Asistencias / Empleados / Pre-Nómina | Falta de sincronización automática hacia la pre-nómina abierta           | Alta      | Resuelto / Verificado | `493c033` (PR #28 / #37)         |
| BUG-006 | `PreNominaService.php`                          | Salidas anticipadas y horas trabajadas sin reflejar en nómina            | Alta      | Resuelto / Verificado | Módulo Pre-Nómina (PR #37)       |
| BUG-007 | `PreNominaService.php` / Modal de creación      | Frecuencias personalizadas y límite de días hardcodeado                  | Media     | Resuelto / Verificado | Módulo Pre-Nómina (PR #37)       |
| BUG-008 | `resources/js/pages/preNomina/PreNomina.vue`    | Selector de periodicidad roto                                            | Alta      | Resuelto / Verificado | Módulo Pre-Nómina (PR #37)       |
| BUG-009 | `PreNomina.vue` / `PreNominaController.php`     | Stepper de estados y acciones masivas sin persistencia en BD             | Alta      | Resuelto / Verificado | `8218935` / `fc3f229` (PR #31)   |
| BUG-010 | `PreNominaService.php` / `PreNomina.vue`        | Modificaciones permitidas en períodos en estado `Cerrado`                | Crítica   | Resuelto / Verificado | Módulo Pre-Nómina (PR #37)       |
| BUG-011 | `PreNominaService.php` (`bulkBonus`)            | Pérdida de penalización por salidas anticipadas al aplicar bono masivo   | Media     | Resuelto / Verificado | Módulo Pre-Nómina (PR #37)       |
| BUG-012 | `PreNominaService.php` / `PreNomina.vue`        | Pérdida del motivo de ajuste (`adjustmentReason`) al recargar            | Media     | Resuelto / Verificado | Módulo Pre-Nómina (PR #37)       |
| BUG-013 | `PreNominaService.php` / `PreNomina.vue`        | Error silencioso en períodos duplicados y falta de borrado de borradores | Media     | Resuelto / Verificado | `fc3f229` (PR #31 / #37)         |
| BUG-014 | `PreNomina.vue` / Exportación CSV               | Desglose incompleto en modal de ajuste en vivo y en exportación CSV      | Baja      | Resuelto / Verificado | Módulo Pre-Nómina (PR #37)       |
| BUG-015 | Componentes Vue / CI (`vue-tsc`, PHPStan, Pint) | Errores de tipado, props incorrectas en `NexusBadge` y `NexusPageHeader` | Media     | Resuelto / Verificado | `5949027` (PR #35)               |

---

## 4. Registro detallado de defectos

### BUG-001 — Constantes inexistentes en modelos (`PreNominaService.php`)

- **Módulo / Archivo:** Pre-Nómina (`app/Services/PreNominaService.php`)
- **Severidad:** Crítica
- **Estado:** Resuelto / Verificado
- **Descripción:** El servicio consultaba constantes inexistentes en el esquema actual (`Employee::FIRST_NAME`, `Employee::LAST_NAME`, `Employee::BASE_SALARY`, `Employee::OVERTIME_RATE`, `Employee::IS_ACTIVE` y `Attendance::DATE`), provocando errores fatales en PHP y pantallas vacías al intentar cargar el módulo.
- **Pasos para reproducir:**
    1. Iniciar sesión en NexusERP con un usuario autorizado.
    2. Ingresar al módulo **Pre-Nómina** (`/pre-nomina`).
    3. Intentar listar un período o ejecutar el recálculo de nómina.
    4. **Resultado anterior:** Error fatal por constante indefinida en clase y vista vacía.
- **Resolución:** Se enlazó el modelo `employees` con `users` mediante carga ansiosa (`with('user')`) para obtener los datos nominales del empleado y se reemplazó la referencia errónea por la columna real `attendance_date`.
- **Evidencia de seguimiento:** Corrección integrada en el commit `fc3f229` (`fix(PRE-NOMINA): corregir relaciones de empleado, fecha de asistencias y persistencia de periodos`) y verificada en PR #31 (`SP02-VistaPreNomina-EV`).

---

### BUG-002 — Fallos silenciosos al guardar en BD (`MassAssignmentException`)

- **Módulo / Archivo:** Pre-Nómina (`PreNominaService.php`, `PayrollPeriod`, `Payroll`, `PayrollDetail`)
- **Severidad:** Crítica
- **Estado:** Resuelto / Verificado
- **Descripción:** Al crear períodos (`PayrollPeriod`), registros de nómina (`Payroll`) o ajustes manuales (`PayrollDetail`), Laravel lanzaba `MassAssignmentException` porque los modelos no tenían declarada la propiedad `$fillable`, cancelando silenciosamente las inserciones dentro de bloques `try/catch`.
- **Pasos para reproducir:**
    1. Ir al módulo **Pre-Nómina**.
    2. Abrir el modal **Crear período**, llenar fechas y confirmar (o intentar guardar un ajuste manual sobre un empleado).
    3. Recargar la página.
    4. **Resultado anterior:** La operación aparentaba terminar pero no se guardaba ningún registro en la base de datos.
- **Resolución:** Se reemplazó la creación masiva vulnerable por asignación explícita mediante `forceFill()` seguida de `save()`, garantizando la persistencia transaccional en BD.
- **Evidencia de seguimiento:** Corrección aplicada en el commit `fc3f229` (PR #31) y validada contra MySQL en las pruebas de integración del módulo.

---

### BUG-003 — Mezcla de empleados entre frecuencias y filtro de estatus

- **Módulo / Archivo:** Pre-Nómina (`app/Services/PreNominaService.php`)
- **Severidad:** Alta
- **Estado:** Resuelto / Verificado
- **Descripción:** Al crear o recalcular períodos no se filtraba por `payroll_frequency_id` y se excluían empleados cuyo estatus estaba almacenado como valor numérico (`1`), ocasionando períodos vacíos o con personal semanal, quincenal y mensual mezclado en un mismo cálculo.
- **Pasos para reproducir:**
    1. Tener empleados activos asignados a distintas frecuencias (por ejemplo, semanal y quincenal) y con estatus `1` o `'activo'`.
    2. Crear un período de nómina quincenal.
    3. **Resultado anterior:** Aparecían empleados de frecuencia semanal/mensual en el período o el período quedaba sin empleados.
- **Resolución:** Se ajustaron las consultas de creación y recálculo para filtrar estrictamente por `payroll_frequency_id` correspondiente al período y aceptar empleados activos de forma consistente.
- **Evidencia de seguimiento:** Validado en el flujo de creación y recálculo del módulo de Pre-Nómina e integrado hacia `main` en PR #31 / #37.

---

### BUG-004 — Cálculo incorrecto con el nuevo checador (múltiples registros por día)

- **Módulo / Archivo:** Pre-Nómina / Checadas / Asistencias (`PreNominaService.php`)
- **Severidad:** Crítica
- **Estado:** Resuelto / Verificado
- **Descripción:** Al habilitar múltiples entradas y salidas en un mismo día desde el checador, el cálculo de pre-nómina contaba cada fila de asistencia como un día trabajado distinto (por ejemplo, salir a comer y regresar se contabilizaba como 2 días). Además, se sumaban como días trabajados los registros marcados como fuera de turno (`out_of_shift`) y las faltas.
- **Pasos para reproducir:**
    1. Registrar dos pares de entrada/salida en una misma fecha para un empleado desde `/checadas` (ej. mañana y tarde) o tener un registro con estatus `out_of_shift` / `falta`.
    2. Ir a **Pre-Nómina** y ejecutar **Recalcular período**.
    3. **Resultado anterior:** Los días trabajados superaban los días reales del calendario y pagaban días con falta o fuera de turno.
- **Resolución:** Se modificó el conteo para agrupar por fechas distintas válidas, excluir los registros `out_of_shift` y respetar las faltas justificadas registradas en la tabla `incidents`.
- **Evidencia de seguimiento:** Relacionado con la actualización del checador en `493c033` (PR #28 `SP02-ChecadasAsistencias`) y consolidado en `development` / `main` (PR #37).

---

### BUG-005 — Falta de sincronización entre Checadas, Asistencias, Empleados y Pre-Nómina

- **Módulo / Archivo:** Checadas, Asistencias, Empleados y Pre-Nómina
- **Severidad:** Alta
- **Estado:** Resuelto / Verificado
- **Descripción:** Registrar entradas o salidas en `/checadas`, corregir horarios/asistencias manualmente o cambiar la frecuencia de pago de un empleado no actualizaba los cálculos de la pre-nómina abierta, mostrando totales desactualizados hasta forzar un recálculo manual.
- **Pasos para reproducir:**
    1. Mantener un período de pre-nómina en estado abierto (`Borrador` o `En Revisión`).
    2. Registrar una checada con retardo en `/checadas`, corregir una asistencia en `/pre-nomina/asistencias` o cambiar la frecuencia de un empleado.
    3. Consultar nuevamente `/pre-nomina`.
    4. **Resultado anterior:** La pre-nómina seguía mostrando los valores previos sin reflejar el cambio.
- **Resolución:** Se implementó sincronización automática mediante `syncEmployeeDate` y `syncCompanyOpenPeriods` al registrar checadas, actualizar asistencias o modificar datos del empleado.
- **Evidencia de seguimiento:** Integrado en la evolución de checadas y pre-nómina en tiempo real (`493c033` y actualización del módulo de pre-nómina en PR #37).

---

### BUG-006 — Salidas anticipadas y horas trabajadas sin reflejar en nómina

- **Módulo / Archivo:** Pre-Nómina (`app/Services/PreNominaService.php`)
- **Severidad:** Alta
- **Estado:** Resuelto / Verificado
- **Descripción:** El motor de cálculo ignoraba los minutos de salida anticipada (`early_leave_minutes`) y los segundos efectivos trabajados (`worked_seconds`), además de mezclar sanciones económicas dentro del campo de deducción de ISR.
- **Pasos para reproducir:**
    1. Registrar una asistencia donde el empleado salga antes de su horario (`early_leave_minutes > 0`).
    2. Recalcular el período en **Pre-Nómina**.
    3. Inspeccionar el desglose de deducciones del empleado.
    4. **Resultado anterior:** El descuento por salida anticipada no se aplicaba o quedaba oculto dentro del monto de ISR.
- **Resolución:** Se incorporó el cálculo real con base en `worked_seconds` y `early_leave_minutes`, separando claramente el desglose individual de IMSS, ISR, retardos, salidas anticipadas y faltas.
- **Evidencia de seguimiento:** Verificado en el cálculo de desglose de pre-nómina y tests de integración del área (PR #37).

---

### BUG-007 — Frecuencias personalizadas y límite de días hardcodeado

- **Módulo / Archivo:** Pre-Nómina (`PreNominaService.php` y modal de creación de períodos)
- **Severidad:** Media
- **Estado:** Resuelto / Verificado
- **Descripción:** El recálculo tenía un valor fijo de 15 días, el modal de creación solo ofrecía opciones estáticas (_Semanal_, _Quincenal_, _Mensual_) y existía un tope fijo de 31 días, impidiendo operar ciclos personalizados del catálogo `payroll_frequencies` (como 12 o 45 días).
- **Pasos para reproducir:**
    1. Dar de alta una frecuencia personalizada en **Catálogos ➔ Frecuencias** (ej. 12 o 45 días).
    2. Abrir el modal para crear un nuevo período en **Pre-Nómina**.
    3. **Resultado anterior:** La frecuencia personalizada no aparecía o el cálculo se forzaba a 15 días / fallaba al superar 31 días.
- **Resolución:** Se consultan dinámicamente todas las frecuencias activas de `payroll_frequencies` (soportando de 1 a 365 días) con cálculo automático de fechas de inicio y fin según los días configurados.
- **Evidencia de seguimiento:** Validado contra catálogo dinámico de frecuencias e integrado en PR #37.

---

### BUG-008 — Selector de periodicidad roto en `PreNomina.vue`

- **Módulo / Archivo:** Frontend Pre-Nómina (`resources/js/pages/preNomina/PreNomina.vue`)
- **Severidad:** Alta
- **Estado:** Resuelto / Verificado
- **Descripción:** El filtro superior de periodicidad enlazaba `freq.name` en lugar de `freq.id`, mostraba la etiqueta `"todas"` en minúsculas, vaciaba el listado de períodos al seleccionarse y no disparaba la recarga de datos desde el backend.
- **Pasos para reproducir:**
    1. Entrar a `/pre-nomina`.
    2. Abrir el selector de periodicidad y elegir una opción distinta (ej. _Quincenal_ o _Semanal_).
    3. **Resultado anterior:** La tabla y el selector de períodos quedaban vacíos sin realizar petición al servidor.
- **Resolución:** Se corrigió el enlace del `v-model` / opciones del selector para usar `freq.id`, normalizar la etiqueta _"Todas las frecuencias"_ y ejecutar la consulta Inertia al backend al cambiar la selección.
- **Evidencia de seguimiento:** Verificado manualmente en navegador y validado con revisión de tipos frontend (`vue-tsc`) en PR #37.

---

### BUG-009 — Stepper de estados y acciones masivas sin persistencia

- **Módulo / Archivo:** Pre-Nómina (`PreNomina.vue`, `PreNominaController.php`, `PreNominaService.php`)
- **Severidad:** Alta
- **Estado:** Resuelto / Verificado
- **Descripción:** Al avanzar en el stepper de aprobación (`Borrador` ➔ `En Revisión` ➔ `Aprobado RH` ➔ `Cerrado`) o ejecutar acciones masivas (_Aprobar Estado_ y _Bono Masivo_), los cambios únicamente alteraban el estado reactivo en memoria del navegador sin guardarse en la base de datos.
- **Pasos para reproducir:**
    1. Seleccionar un período en **Pre-Nómina** y cambiar su estado en el stepper (o aplicar un bono masivo).
    2. Presionar `F5` para recargar la página.
    3. **Resultado anterior:** El período regresaba a su estado anterior y los bonos desaparecían.
- **Resolución:** Se conectaron el stepper y los botones de acciones masivas a los endpoints persistentes en backend (`cambiar-estado`, `aprobar-masivo` y bono masivo) guardando los cambios en BD.
- **Evidencia de seguimiento:** Implementación de persistencia en `8218935` (`feat(PRE-NOMINA): habilitar endpoints funcionales y persistencia real en base de datos`) y correcciones en `fc3f229` (PR #31).

---

### BUG-010 — Modificaciones permitidas en períodos `Cerrado`

- **Módulo / Archivo:** Pre-Nómina (`PreNominaService.php` y `PreNomina.vue`)
- **Severidad:** Crítica
- **Estado:** Resuelto / Verificado
- **Descripción:** Tanto el backend como la barra de acciones masivas en el frontend permitían editar ajustes individuales, aprobar filas o aplicar bonos sobre períodos cuyo estado ya era `Cerrado`, comprometiendo la integridad de nóminas ya finalizadas.
- **Pasos para reproducir:**
    1. Cambiar un período de pre-nómina hasta el estado `Cerrado`.
    2. Intentar abrir un ajuste manual, aplicar un bono masivo o enviar una petición POST a los endpoints de modificación.
    3. **Resultado anterior:** El sistema permitía alterar montos y estados de un período cerrado.
- **Resolución:** Se agregó validación estricta `isPeriodClosed` en el backend para rechazar cualquier modificación sobre períodos cerrados y se deshabilitaron los controles de edición y acciones masivas en la interfaz.
- **Evidencia de seguimiento:** Validado en flujo de aprobación y cierre de nómina (PR #37).

---

### BUG-011 — Pérdida de penalización al aplicar bono masivo

- **Módulo / Archivo:** Pre-Nómina (`app/Services/PreNominaService.php` — método `bulkBonus`)
- **Severidad:** Media
- **Estado:** Resuelto / Verificado
- **Descripción:** Al aplicar un bono masivo a los empleados de un período, el método `bulkBonus()` enviaba el parámetro `earlyLeaveMinutes: 0` de manera fija, sobrescribiendo y eliminando el descuento real por salidas anticipadas que ya tenía el empleado.
- **Pasos para reproducir:**
    1. Tener un empleado con minutos de salida anticipada y su respectivo descuento calculado en el período.
    2. Seleccionar al empleado y ejecutar la acción **Bono Masivo**.
    3. **Resultado anterior:** El bono se aplicaba, pero la penalización por salida anticipada desaparecía dejándola en `$0.00`.
- **Resolución:** Se actualizó `bulkBonus()` para consultar previamente las salidas anticipadas reales acumuladas del empleado en el período antes de ejecutar el recálculo.
- **Evidencia de seguimiento:** Corregido en `PreNominaService.php` y validado en recálculo posterior a bono masivo (PR #37).

---

### BUG-012 — Pérdida del motivo de ajuste al recargar

- **Módulo / Archivo:** Pre-Nómina (`PreNominaService.php` y `PreNomina.vue`)
- **Severidad:** Media
- **Estado:** Resuelto / Verificado
- **Descripción:** Al guardar un ajuste manual, el motivo (`adjustmentReason`) se almacenaba correctamente en `payroll_details.notes`, pero el servicio no consultaba dicha columna al construir las filas para el renderizado inicial, provocando que el texto desapareciera de la interfaz tras recargar.
- **Pasos para reproducir:**
    1. Abrir el modal de ajuste manual de un empleado, capturar un motivo (ej. _"Bono por meta mensual"_) y guardar.
    2. Recargar la vista `/pre-nomina`.
    3. Reabrir el modal o revisar la fila del empleado.
    4. **Resultado anterior:** El motivo de ajuste aparecía vacío.
- **Resolución:** Se incluyó la lectura de `payroll_details.notes` dentro de la consulta de filas en `PreNominaService.php` para mostrar el motivo tanto en el desglose expandible como precargado al reabrir el modal de ajuste.
- **Evidencia de seguimiento:** Validado en pruebas funcionales del modal de ajuste y desglose de fila (PR #37).

---

### BUG-013 — Error silencioso en períodos duplicados y falta de borrado de borradores

- **Módulo / Archivo:** Pre-Nómina (`PreNominaService.php` y `PreNomina.vue`)
- **Severidad:** Media
- **Estado:** Resuelto / Verificado
- **Descripción:** Intentar crear un período con la misma frecuencia y fecha de inicio que uno ya existente chocaba contra el índice único `uq_payroll_periods` y fallaba silenciosamente. Asimismo, no existía forma de eliminar períodos creados por error en estado `Borrador`.
- **Pasos para reproducir:**
    1. Crear un período quincenal con una fecha de inicio específica.
    2. Intentar crear nuevamente otro período con la misma frecuencia y fecha de inicio.
    3. Intentar eliminar un período en estado `Borrador` desde la interfaz.
    4. **Resultado anterior:** Fallo silencioso por restricción única en BD y ausencia de botón/endpoint para borrar borradores.
- **Resolución:** Se manejó la colisión actualizando el período existente si está abierto y mostrando un aviso claro si está cerrado o no tiene empleados activos. Además, se implementó la funcionalidad para eliminar períodos exclusivamente cuando su estado es `Borrador`.
- **Evidencia de seguimiento:** Corregido en `fc3f229` (PR #31) y completado con eliminación de borradores (PR #37).

---

### BUG-014 — Desglose incompleto en modal y CSV

- **Módulo / Archivo:** Pre-Nómina (`PreNomina.vue` y exportación CSV)
- **Severidad:** Baja
- **Estado:** Resuelto / Verificado
- **Descripción:** La vista previa de cálculo en vivo dentro del modal de ajuste no mostraba la línea correspondiente al descuento por salidas anticipadas, y el archivo CSV exportado omitía las columnas de periodicidad, horas trabajadas y salidas anticipadas.
- **Pasos para reproducir:**
    1. Abrir el modal de ajuste de un empleado con salidas anticipadas y revisar el desglose en vivo.
    2. Exportar el reporte CSV del período de pre-nómina.
    3. **Resultado anterior:** Faltaba la línea de salidas anticipadas en el modal y las columnas indicadas no aparecían en el CSV descargado.
- **Resolución:** Se añadió la fila de salidas anticipadas al cálculo reactivo del modal y se actualizaron las columnas del generador CSV para incluir periodicidad, horas trabajadas y salidas anticipadas.
- **Evidencia de seguimiento:** Verificado mediante inspección de UI y descarga de CSV en pruebas manuales (PR #37).

---

### BUG-015 — Errores de TypeScript (`vue-tsc`), PHPStan y Pint

- **Módulo / Archivo:** Frontend y CI (`NexusBadge`, `NexusPageHeader`, pruebas y análisis estático)
- **Severidad:** Media
- **Estado:** Resuelto / Verificado
- **Descripción:** El componente `<NexusBadge>` recibía el texto por slot en lugar de la prop `:label`, provocando etiquetas vacías en pantalla; `<NexusPageHeader>` utilizaba `category` en lugar de `eyebrow`, y existían inconsistencias de tipado/estilo detectadas por `vue-tsc`, PHPStan y Laravel Pint.
- **Pasos para reproducir:**
    1. Ejecutar `composer ci:check` (o `npm run types:check` / `vendor/bin/phpstan analyse`).
    2. Observar las insignias de estado en pantalla.
    3. **Resultado anterior:** El pipeline de CI fallaba por errores de tipos/análisis estático y las etiquetas `<NexusBadge>` se mostraban vacías.
- **Resolución:** Se estandarizaron las props (`:label` en `<NexusBadge>`, `eyebrow` en `<NexusPageHeader>`) y se corrigieron los tipos y formato de código hasta dejar todo el pipeline en verde.
- **Evidencia de seguimiento:** Corrección aplicada en el commit `5949027` (`fix(CI): corregir migraciones, pruebas, análisis estático y etiquetas vacías`) dentro del PR #35 (`SP02-CorreccionPruebasRelease`).

---

## 5. Evidencia general de seguimiento y cierre

1. **Trazabilidad en control de versiones (Git / GitHub):**
    - Rama de módulo Pre-Nómina: `SP02-VistaPreNomina-EV` (PR #31, commits `8218935`, `fc3f229`).
    - Rama de Checadas y Asistencias: `SP02-ChecadasAsistencias` (PR #28, commit `493c033`).
    - Rama de correcciones de CI y etiquetas: `SP02-CorreccionPruebasRelease` (PR #35, commit `5949027`).
    - Integración final a `development` y `main`: PR #36 y PR #37 (`30633cf`).
2. **Validación automatizada y pruebas de regresión:**
    - Suite automatizada documentada en [Casos de prueba](CASOS_DE_PRUEBA.md): **215 casos** (24 unitarios y 191 de integración), **215 aprobados, 0 fallidos, 0 omitidos**.
    - Análisis estático y calidad de código: `composer ci:check` (Laravel Pint, Larastan/PHPStan, `vp check` y `vue-tsc`).
3. **Estado final:** Todos los defectos críticos, altos, medios y bajos documentados para el módulo de Pre-Nómina se encuentran **resueltos y verificados**.
