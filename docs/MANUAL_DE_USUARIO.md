# Manual de usuario — NexusERP

NexusERP reúne en una sola plataforma el CRM, las checadas, la pre-nómina y el asistente **Nexus IA**. Cada empresa ve únicamente sus propios datos.

**Dirección:** https://nexus.exoasistent.com

## 1. Antes de empezar

- Usa un navegador actualizado.
- Para checar, permite que el navegador acceda a tu ubicación.
- No hay registro público: un administrador de la plataforma te invita.

## 2. Credenciales de prueba

> Las contraseñas no se guardan en el repositorio. Complétalas en la copia que se entregue al evaluador.

| Perfil                         | Correo                       | RFC en el inicio de sesión | Contraseña |
| ------------------------------ | ---------------------------- | -------------------------- | ---------- |
| Administrador de la plataforma | `admin@utt.com`              | Dejar vacío                | ______     |
| Soporte (solo lectura)         | `soporte@pruebas.test`       | Dejar vacío                | ______     |
| Usuario de prueba 1            | `luis.fernando@pruebas.test` | RFC de su empresa          | ______     |
| Usuario de prueba 2            | `yair@pruebas.test`          | RFC de su empresa          | ______     |
| Usuario de prueba 3            | `juan.angel@pruebas.test`    | RFC de su empresa          | ______     |
| Usuario de prueba 4            | `jose.eduardo@pruebas.test`  | RFC de su empresa          | ______     |

Empresas de prueba registradas en el despliegue: `PRU200101AA1`, `PRU200102BB2`, `PRU200103CC3` y `PRU200104DD4`. Confirma en el panel de administración qué empresa y rol tiene cada usuario.

## 3. Roles y accesos

| Módulo                                         | Administrador | Recursos Humanos | Marketing | General |
| ---------------------------------------------- | :-----------: | :--------------: | :-------: | :-----: |
| Dashboard                                      |      Sí       |        Sí        |    Sí     |   Sí    |
| Checadas                                       |      Sí       |        Sí        |    Sí     |   Sí    |
| Nexus IA (asistente y WhatsApp)                |      Sí       |        Sí        |    Sí     |   Sí    |
| CRM: leads, clientes, campañas                 |      Sí       |        No        |    Sí     |   No    |
| CRM: configuración                             |      Sí       |        No        |    No     |   No    |
| Pre-nómina, empleados, asistencias y catálogos |      Sí       |        Sí        |    No     |   No    |

El **administrador de la plataforma** gestiona empresas y accesos, pero no ve los datos de las empresas. El usuario de **soporte** elige una empresa y la consulta sin poder modificar nada.

## 4. Acceso a la cuenta

### 4.1 Activar tu cuenta

1. Un administrador te envía una invitación por correo.
2. Abre el enlace, escribe la **Nueva contraseña**, confírmala y pulsa **Establecer contraseña**.

### 4.2 Iniciar sesión

1. Entra a la dirección de NexusERP.
2. Escribe el **RFC de la empresa** (los administradores de la plataforma y soporte lo dejan vacío).
3. Escribe tu **Correo electrónico** y **Contraseña**.
4. Pulsa **Ingresar a NexusERP**.
5. Si activaste la verificación en dos pasos, escribe el código.

Tras varios intentos fallidos el acceso se bloquea temporalmente.

### 4.3 Recuperar la contraseña

1. En el inicio de sesión pulsa **¿Olvidaste tu contraseña?**
2. Escribe tu correo y pulsa **Enviar enlace de restablecimiento**.
3. Abre el enlace recibido y define la nueva contraseña.

> **Aviso:** al 30/11/2026 el servidor no tiene configurado el envío de correo, por lo que las invitaciones, la verificación y la recuperación de contraseña no entregan mensajes.

### 4.4 Perfil y seguridad

En **Mi perfil** actualiza tu nombre y correo. En seguridad cambia tu contraseña indicando la actual.

## 5. Flujos principales

### 5.1 Administrar empresas y usuarios (administrador de la plataforma)

1. En **Empresas y accesos**, bajo **Nueva empresa**, escribe nombre y RFC y pulsa **Crear**. El RFC debe ser válido y no repetirse.
2. En **Invitar usuario**, indica nombre, correo, empresa y rol.
3. Pulsa **Crear y enviar invitación**. Con **Reenviar** se manda otra vez.

### 5.2 Registrar checadas

Requisito: tu cuenta debe estar vinculada a un empleado. Si aparece «Tu cuenta no está vinculada a un empleado», pide a un Administrador o a Recursos Humanos que la vincule desde **Vincular cuentas con empleados**.

1. Abre **Checadas**.
2. Permite el acceso a la ubicación y, si hace falta, pulsa **Actualizar ubicación**.
3. Registra la entrada o salida; el sistema alterna según tu última checada.
4. Consulta el **Historial de entradas y salidas** y, con **Ver mapa**, la ubicación.

### 5.3 Dar de alta empleados

1. Antes, crea en **Catálogos** las áreas, puestos, frecuencias, conceptos, nacionalidades y tipos de negocio que necesites.
2. Abre **Empleados** y pulsa **Nuevo empleado**.
3. Completa datos personales, área, puesto, frecuencia de nómina y estado.
4. Para varios a la vez usa **Importar CSV**: descarga la plantilla, súbela, revisa la vista previa y confirma. Las filas con errores no se importan.
5. Usa **Editar** o **Baja** en cada empleado.

### 5.4 Revisar y corregir asistencias

1. Abre **Asistencias**.
2. Filtra por fecha, empleado o estado (A tiempo, Retardo, Salida anticipada, Fuera de horario, Falta, Descanso).
3. Pulsa **Corregir**, cambia **Entrada real** o **Salida real** y pulsa **Guardar corrección**. Queda marcada como manual.
4. En **Horarios de trabajo** ajusta la jornada semanal.

### 5.5 Generar la pre-nómina

1. Abre **Pre-nómina** y elige periodicidad y periodo, o pulsa **Nueva Pre-Nómina**.
2. Pulsa **Recalcular** para actualizar con las asistencias.
3. Revisa el detalle por colaborador y los marcados como **Revisar**.
4. Usa **Exportar** para el reporte CSV o los archivos de dispersión (BBVA, Banorte, Santander).

Los importes son estimados; verifícalos antes de pagar.

### 5.6 CRM y campañas de Meta

> Solo un **Administrador** puede abrir **Configuración** para conectar Meta. Necesitas una cuenta de Facebook con acceso al Business Manager y a sus cuentas publicitarias.

1. En **Configuración**, conecta tu cuenta de Meta y selecciona el Business Manager.
2. En **Campañas**, vincula las cuentas publicitarias, elige fechas y pulsa **Consultar**.
3. Con **Importar leads ahora** trae los leads de las páginas vinculadas.
4. Revisa **Leads** y **Clientes**.

### 5.7 Usar Nexus IA

1. Abre **Nexus IA → Asistente**.
2. Escribe tu pregunta (máximo 1000 caracteres), por ejemplo: «¿Cuántos leads tengo por etapa?».
3. Puedes adjuntar hasta 3 archivos.
4. Para un documento, pide: «Hazme un reporte PDF con gráfica de leads por etapa».
5. Las acciones que modifican datos, como generar la pre-nómina, se muestran primero: **confirma o cancela**.
6. Usa **Nueva conversación** o el historial para retomar o borrar charlas.

Hay un límite de 30 mensajes por minuto. Nexus solo responde con datos de tu empresa.

### 5.8 Nexus por WhatsApp

1. Abre **Nexus IA → WhatsApp**, genera el código QR y escanéalo desde WhatsApp en tu teléfono.
2. Escribe en tu chat personal para consultar. **nuevo** inicia una conversación desde cero.
3. Para usarlo en grupos u otros chats escribe **activar chats** (y **desactivar chats** para apagarlo) y llámalo con la palabra «Nexus».
4. Solo tú puedes dar acceso a los datos: **autoriza este grupo**, **autoriza a @persona**, **quita el acceso**.
5. Desde la misma pantalla puedes **Quitar acceso** o **Desvincular WhatsApp**.

> Las personas sin autorización no reciben datos ni reportes de la empresa.

### 5.9 Soporte

Inicia sesión sin RFC, elige una empresa en **Elige una empresa** y consulta su información. El acceso es de solo lectura.

## 6. Problemas frecuentes

| Problema                     | Qué hacer                                                                                                     |
| ---------------------------- | ------------------------------------------------------------------------------------------------------------- |
| No puedo iniciar sesión      | Revisa RFC, correo y contraseña; confirma que la empresa esté activa y que ya hayas establecido tu contraseña |
| Error 403 al abrir un módulo | Tu rol no tiene acceso; pide el cambio al administrador de la plataforma                                      |
| No puedo checar              | Vincula tu cuenta a un empleado y permite la ubicación                                                        |
| No llega el correo           | El envío de correo aún no está configurado en el servidor; contacta al administrador                          |
| Nexus no responde            | Intenta de nuevo en unos segundos; si persiste, avisa al administrador                                        |
