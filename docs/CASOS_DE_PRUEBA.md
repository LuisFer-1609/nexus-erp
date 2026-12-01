# Documentación de casos de prueba — NexusERP

| Dato                | Valor                                                                                   |
| ------------------- | --------------------------------------------------------------------------------------- |
| Versión evaluada    | versión 1.0.1 (rama `SP02-CorreccionPruebasRelease`)                                    |
| Fecha de ejecución  | 30/11/2026                                                                              |
| Entorno             | macOS, PHP 8.5.13, Pest 4.7.8, MySQL 9.7.4 en una base aislada (`nexus_erp_local_test`) |
| Comando             | `DB_CONNECTION=mysql DB_DATABASE=nexus_erp_local_test php vendor/bin/pest`              |
| Origen de los casos | Pruebas automatizadas del repositorio (`tests/Unit` y `tests/Feature`)                  |

**Resultado:** 215 casos (24 unitarios y 191 de integración): 215 aprobados, 0 fallidos, 0 omitidos.
Contando cada variante de datos por separado son 248 ejecuciones, con 0 fallidas.

**Precondiciones comunes:** dependencias instaladas con `composer install`. En las pruebas de integración la base de pruebas se migra y cada prueba se revierte al terminar; el correo y los archivos se manejan en entorno de pruebas y los servicios externos (Gemini, Meta, puente de WhatsApp) se simulan.

**Cómo leer las tablas:** «Aserciones» es el número de comprobaciones que ejecutó la prueba. La carpeta `tests/Feature` se documenta como pruebas de integración (peticiones HTTP, lógica y base de datos); no ejercitan el navegador.

## Resumen por módulo

| Tipo        | Módulo                                    | Casos | Aprobados | Fallidos | Omitidos |
| ----------- | ----------------------------------------- | ----- | --------- | -------- | -------- |
| Unitaria    | Permisos del asistente Nexus              | 5     | 5         | 0        | 0        |
| Unitaria    | Etiquetas de reportes                     | 4     | 4         | 0        | 0        |
| Unitaria    | Vectores y fragmentos para búsqueda       | 5     | 5         | 0        | 0        |
| Unitaria    | Cálculo de asistencia                     | 5     | 5         | 0        | 0        |
| Unitaria    | Prueba de ejemplo                         | 1     | 1         | 0        | 0        |
| Unitaria    | Formato de mensajes de WhatsApp           | 4     | 4         | 0        | 0        |
| Integración | Chat web de Nexus                         | 20    | 20        | 0        | 0        |
| Integración | Cliente de Gemini                         | 8     | 8         | 0        | 0        |
| Integración | Zona horaria                              | 1     | 1         | 0        | 0        |
| Integración | Asistente Nexus                           | 17    | 17        | 0        | 0        |
| Integración | Carga de conocimiento de la IA            | 8     | 8         | 0        | 0        |
| Integración | Consultas, reportes y pre-nómina de la IA | 29    | 29        | 0        | 0        |
| Integración | Integración con WhatsApp                  | 26    | 26        | 0        | 0        |
| Integración | Autenticación                             | 12    | 12        | 0        | 0        |
| Integración | Verificación de correo                    | 7     | 7         | 0        | 0        |
| Integración | Confirmación de contraseña                | 2     | 2         | 0        | 0        |
| Integración | Recuperación de contraseña                | 5     | 5         | 0        | 0        |
| Integración | Registro público deshabilitado            | 2     | 2         | 0        | 0        |
| Integración | Segundo factor                            | 2     | 2         | 0        | 0        |
| Integración | Reenvío de verificación                   | 2     | 2         | 0        | 0        |
| Integración | Checadas y asistencias                    | 10    | 10        | 0        | 0        |
| Integración | Checadas                                  | 3     | 3         | 0        | 0        |
| Integración | Conexión con Meta (OAuth)                 | 4     | 4         | 0        | 0        |
| Integración | Persistencia de datos de Meta             | 4     | 4         | 0        | 0        |
| Integración | Lectura de cuentas de Meta                | 1     | 1         | 0        | 0        |
| Integración | Dashboard                                 | 3     | 3         | 0        | 0        |
| Integración | Página de inicio                          | 1     | 1         | 0        | 0        |
| Integración | Administración de la plataforma           | 3     | 3         | 0        | 0        |
| Integración | Aislamiento de pre-nómina por empresa     | 3     | 3         | 0        | 0        |
| Integración | Catálogos y empleados                     | 3     | 3         | 0        | 0        |
| Integración | Perfil de usuario                         | 5     | 5         | 0        | 0        |
| Integración | Ajustes de seguridad                      | 5     | 5         | 0        | 0        |
| Integración | Usuario de soporte                        | 5     | 5         | 0        | 0        |

## Pruebas unitarias

### Permisos del asistente Nexus

Archivo: `tests/Unit/Ai/AccessLevelEnforcementTest.php`

| ID      | Descripción                                                                              | Precondiciones                              | Pasos                                            | Resultado esperado                                                               | Resultado obtenido                    | Estado   |
| ------- | ---------------------------------------------------------------------------------------- | ------------------------------------------- | ------------------------------------------------ | -------------------------------------------------------------------------------- | ------------------------------------- | -------- |
| UNI-001 | A un invitado no se le ofrecen herramientas de datos ni se busca contexto de la empresa  | Gemini simulado; nivel de acceso Invitado   | Preguntar por sueldos desde un grupo de WhatsApp | Solo se ofrecen novedades y aclaración; no se busca contexto ni se envían tablas | Conforme a lo esperado (7 aserciones) | Aprobado |
| UNI-002 | Un chat autorizado consulta datos y reportes, pero no puede preparar la pre-nómina       | Gemini simulado; nivel Autorizado           | Preguntar cuántos leads hay                      | Puede consultar y generar PDF, pero no preparar pre-nómina                       | Conforme a lo esperado (7 aserciones) | Aprobado |
| UNI-003 | El dueño conserva todas las herramientas, igual que en la web                            | Gemini simulado; nivel Dueño                | Preguntar cuántos leads hay                      | Se ofrecen las seis herramientas                                                 | Conforme a lo esperado (3 aserciones) | Aprobado |
| UNI-004 | Aunque el modelo pida una herramienta que no se le ofreció, no se ejecuta                | Herramientas creadas para un Invitado       | Ejecutar consultar_datos sobre employees         | Error "No tienes permiso" y esquema vacío                                        | Conforme a lo esperado (3 aserciones) | Aprobado |
| UNI-005 | Una herramienta sin argumentos se reenvía a Gemini con «args» como objeto, no como lista | Respuestas de Gemini simuladas en secuencia | Preguntar novedades                              | La llamada se reenvía con "args" como objeto vacío                               | Conforme a lo esperado (3 aserciones) | Aprobado |

### Etiquetas de reportes

Archivo: `tests/Unit/Ai/ReportChartLabelsTest.php`

| ID      | Descripción                                                                            | Precondiciones        | Pasos                                                   | Resultado esperado                           | Resultado obtenido                    | Estado   |
| ------- | -------------------------------------------------------------------------------------- | --------------------- | ------------------------------------------------------- | -------------------------------------------- | ------------------------------------- | -------- |
| UNI-006 | Las fechas AAAA-MM-DD de una gráfica se muestran como día de la semana en español      | Servicio de reportes  | Formatear dos fechas válidas                            | Se muestran como día de la semana en español | Conforme a lo esperado (1 aserciones) | Aprobado |
| UNI-007 | Las etiquetas que no son fechas válidas no cambian                                     | Servicio de reportes  | Formatear textos y una fecha imposible                  | Las etiquetas no cambian                     | Conforme a lo esperado (1 aserciones) | Aprobado |
| UNI-008 | Las fechas de las celdas del reporte llevan el nombre del día, con la hora si la traen | Servicio de reportes  | Formatear fecha, fecha-hora, hora, número, texto y nulo | Solo las fechas válidas se convierten        | Conforme a lo esperado (7 aserciones) | Aprobado |
| UNI-009 | El eje de una gráfica de conteos usa solo números enteros                              | Generador de gráficas | Calcular la escala de varias series                     | El eje usa números enteros                   | Conforme a lo esperado (3 aserciones) | Aprobado |

### Vectores y fragmentos para búsqueda

Archivo: `tests/Unit/Ai/VectorCodecTest.php`

| ID      | Descripción                                                                                      | Precondiciones                  | Pasos                                         | Resultado esperado                                      | Resultado obtenido                     | Estado   |
| ------- | ------------------------------------------------------------------------------------------------ | ------------------------------- | --------------------------------------------- | ------------------------------------------------------- | -------------------------------------- | -------- |
| UNI-010 | Un vector se empaqueta y se recupera sin perder precisión útil                                   | Ninguna                         | Empaquetar y desempaquetar un vector          | Se recupera con precisión de 1e-6                       | Conforme a lo esperado (6 aserciones)  | Aprobado |
| UNI-011 | Normalizar deja el vector con longitud 1 y el producto punto es la similitud coseno              | Ninguna                         | Normalizar vectores y calcular producto punto | Longitud 1; vectores perpendiculares dan 0              | Conforme a lo esperado (2 aserciones)  | Aprobado |
| UNI-012 | El cliente local da mayor similitud a textos relacionados que a los distintos                    | Cliente local de embeddings     | Comparar un texto relacionado y otro distinto | El relacionado obtiene mayor similitud                  | Conforme a lo esperado (2 aserciones)  | Aprobado |
| UNI-013 | Un documento corto queda en un solo fragmento con su encabezado                                  | Fragmentador de 1200 caracteres | Dividir un documento corto                    | Un solo fragmento con su encabezado                     | Conforme a lo esperado (3 aserciones)  | Aprobado |
| UNI-014 | Un texto muy largo se divide en varios fragmentos que respetan el límite y repiten el encabezado | Fragmentador de 300 caracteres  | Dividir un texto largo                        | Varios fragmentos de máximo 300 con encabezado repetido | Conforme a lo esperado (47 aserciones) | Aprobado |

### Cálculo de asistencia

Archivo: `tests/Unit/AttendanceCalculatorTest.php`

| ID      | Descripción                                                   | Precondiciones                      | Pasos                                                  | Resultado esperado                                                                                   | Resultado obtenido                                 | Estado   |
| ------- | ------------------------------------------------------------- | ----------------------------------- | ------------------------------------------------------ | ---------------------------------------------------------------------------------------------------- | -------------------------------------------------- | -------- |
| UNI-015 | Calcular retardo y horas extra de un empleado que llega tarde | Horario 09:00–18:00, no es descanso | Calcular con entrada 09:18 y salida 18:40              | 18 min de retardo, 0.67 h extra, estado "late"                                                       | Conforme a lo esperado (6 aserciones)              | Aprobado |
| UNI-016 | Marcar falta cuando no hay entrada                            | Horario 09:00–18:00                 | Calcular sin entrada ni salida                         | Estado "absent", 0 retardo y 0 extra                                                                 | Conforme a lo esperado (6 aserciones)              | Aprobado |
| UNI-017 | Día de descanso sin retardo ni extra                          | Horario marcado como descanso       | Calcular con 10:00–15:00                               | Estado "day_off", 0 retardo y 0 extra                                                                | Conforme a lo esperado (6 aserciones)              | Aprobado |
| UNI-018 | Casos reales de jornada 9:00–18:00                            | Horario 09:00–18:00                 | Calcular cada par entrada/salida del conjunto de datos | Retardo, extra, salida anticipada, tiempo trabajado y estado coinciden con la tabla de cada variante | Conforme a lo esperado (9 aserciones, 9 variantes) | Aprobado |
| UNI-019 | Cálculo de turno nocturno                                     | Horario 22:00–06:00                 | Calcular con 22:15 y 05:30                             | 15 min retardo, 30 min salida anticipada, 26100 s trabajados, 0 extra                                | Conforme a lo esperado (8 aserciones)              | Aprobado |

### Prueba de ejemplo

Archivo: `tests/Unit/ExampleTest.php`

| ID      | Descripción                     | Precondiciones | Pasos             | Resultado esperado | Resultado obtenido                    | Estado   |
| ------- | ------------------------------- | -------------- | ----------------- | ------------------ | ------------------------------------- | -------- |
| UNI-020 | Prueba de ejemplo del esqueleto | Ninguna        | Evaluar verdadero | La aserción pasa   | Conforme a lo esperado (1 aserciones) | Aprobado |

### Formato de mensajes de WhatsApp

Archivo: `tests/Unit/WhatsApp/WhatsappFormatterTest.php`

| ID      | Descripción                                                                       | Precondiciones | Pasos                                       | Resultado esperado                      | Resultado obtenido                    | Estado   |
| ------- | --------------------------------------------------------------------------------- | -------------- | ------------------------------------------- | --------------------------------------- | ------------------------------------- | -------- |
| UNI-021 | Convierte negritas, encabezados y viñetas de Markdown al formato de WhatsApp      | Formateador    | Convertir Markdown con encabezado y viñetas | Texto en formato WhatsApp               | Conforme a lo esperado (1 aserciones) | Aprobado |
| UNI-022 | Las tablas se convierten en filas legibles y se quitan los separadores            | Formateador    | Convertir una tabla Markdown                | Filas legibles sin separadores          | Conforme a lo esperado (1 aserciones) | Aprobado |
| UNI-023 | Los enlaces muestran el texto y la dirección, y no quedan líneas en blanco de más | Formateador    | Convertir un enlace y líneas en blanco      | Texto con dirección y sin líneas de más | Conforme a lo esperado (1 aserciones) | Aprobado |
| UNI-024 | Los mensajes demasiado largos se recortan con puntos suspensivos                  | Formateador    | Formatear 5000 caracteres                   | Se recorta al máximo y termina en "…"   | Conforme a lo esperado (2 aserciones) | Aprobado |

## Pruebas de integración

### Chat web de Nexus

Archivo: `tests/Feature/Ai/ChatEndpointTest.php`

| ID      | Descripción                                                                                  | Precondiciones                           | Pasos                                                    | Resultado esperado                                                     | Resultado obtenido                     | Estado   |
| ------- | -------------------------------------------------------------------------------------------- | ---------------------------------------- | -------------------------------------------------------- | ---------------------------------------------------------------------- | -------------------------------------- | -------- |
| INT-001 | Un invitado no puede usar el chat                                                            | Visitante                                | Enviar mensaje                                           | Respuesta 401                                                          | Conforme a lo esperado (1 aserciones)  | Aprobado |
| INT-002 | Un usuario sin empresa no puede usar el chat y no se consulta al asistente                   | Usuario sin empresa                      | Preguntar                                                | 403 sin consultar al asistente                                         | Conforme a lo esperado (2 aserciones)  | Aprobado |
| INT-003 | El mensaje es obligatorio salvo que se adjunte un documento, y tiene un máximo               | Usuario de empresa                       | Enviar vacío y muy largo                                 | Errores de validación                                                  | Conforme a lo esperado (4 aserciones)  | Aprobado |
| INT-004 | Responde con la empresa del usuario autenticado aunque el navegador envíe otra               | Usuario de empresa 1; asistente simulado | Enviar company_id 2                                      | Responde con la empresa 1                                              | Conforme a lo esperado (17 aserciones) | Aprobado |
| INT-005 | Devuelve los reportes y las acciones pendientes que preparó Nexus                            | Asistente simulado                       | Pedir generar                                            | Respuesta con archivo y acción                                         | Conforme a lo esperado (4 aserciones)  | Aprobado |
| INT-006 | Envía al asistente solo los últimos turnos de la conversación                                | Conversación con 5 preguntas previas     | Enviar la sexta                                          | Solo se envían los 6 turnos guardados más recientes                    | Conforme a lo esperado (10 aserciones) | Aprobado |
| INT-007 | Acepta documentos adjuntos y los pasa al asistente sin confiar en el historial del navegador | PDF simulado                             | Enviar el documento junto con un historial del navegador | El documento llega al asistente y el historial del navegador se ignora | Conforme a lo esperado (8 aserciones)  | Aprobado |
| INT-008 | Se puede mandar solo el documento, sin texto                                                 | Archivo de texto                         | Enviar sin mensaje                                       | Respuesta 200                                                          | Conforme a lo esperado (2 aserciones)  | Aprobado |
| INT-009 | Rechaza archivos que no son documentos permitidos o que pesan demasiado                      | Usuario de empresa                       | Enviar ejecutable, archivo pesado y cuatro archivos      | Errores de validación                                                  | Conforme a lo esperado (6 aserciones)  | Aprobado |
| INT-010 | Si la IA no está disponible el usuario ve un mensaje claro sin detalles técnicos             | IA no disponible                         | Preguntar                                                | 503 con mensaje claro                                                  | Conforme a lo esperado (4 aserciones)  | Aprobado |
| INT-011 | Sin llaves configuradas el mensaje indica que falta configurar Nexus                         | Sin llaves                               | Preguntar                                                | 503 que menciona las llaves de Gemini                                  | Conforme a lo esperado (3 aserciones)  | Aprobado |
| INT-012 | El chat tiene un límite de mensajes por minuto para proteger la cuota de las llaves          | Usuario de empresa                       | Enviar 31 mensajes                                       | El número 31 recibe 429                                                | Conforme a lo esperado (31 aserciones) | Aprobado |
| INT-013 | Un reporte solo lo puede descargar un usuario de la empresa que lo generó                    | Reporte de empresa 1                     | Descargar como visitante, propio y ajeno                 | Solo la empresa propietaria descarga                                   | Conforme a lo esperado (7 aserciones)  | Aprobado |
| INT-014 | Solo quien recibió la propuesta puede confirmarla, y se ejecuta una sola vez                 | Acción pendiente                         | Confirmar con otros usuarios y con el dueño              | Ajenos 404; dueño confirma                                             | Conforme a lo esperado (6 aserciones)  | Aprobado |
| INT-015 | Si la acción ya fue atendida o expiró, el usuario recibe una explicación                     | Acción ya confirmada                     | Confirmar                                                | 422 con explicación                                                    | Conforme a lo esperado (3 aserciones)  | Aprobado |
| INT-016 | El usuario puede cancelar una acción propuesta                                               | Acción pendiente                         | Cancelar                                                 | Estado cancelado                                                       | Conforme a lo esperado (2 aserciones)  | Aprobado |
| INT-017 | La pantalla completa del asistente vive en Nexus IA y requiere autenticación                 | Usuario RH                               | Abrir asistente                                          | 200; visitante redirigido                                              | Conforme a lo esperado (11 aserciones) | Aprobado |
| INT-018 | Una pregunta que cita un mensaje con imagen envía esa imagen al asistente                    | Conversación con imagen                  | Citar el mensaje                                         | Se reenvía la misma imagen                                             | Conforme a lo esperado (7 aserciones)  | Aprobado |
| INT-019 | Sin cita, la pregunta también recibe los documentos recientes de la conversación, con límite | Cuatro documentos                        | Preguntar sin cita                                       | Se envían tres                                                         | Conforme a lo esperado (7 aserciones)  | Aprobado |
| INT-020 | Borrar todo el historial elimina solo las conversaciones del usuario y sus archivos          | Dos usuarios con conversaciones          | Borrar historial                                         | Solo se borra lo propio y sus archivos                                 | Conforme a lo esperado (8 aserciones)  | Aprobado |

### Cliente de Gemini

Archivo: `tests/Feature/Ai/GeminiClientTest.php`

| ID      | Descripción                                                                                  | Precondiciones                  | Pasos            | Resultado esperado                         | Resultado obtenido                    | Estado   |
| ------- | -------------------------------------------------------------------------------------------- | ------------------------------- | ---------------- | ------------------------------------------ | ------------------------------------- | -------- |
| INT-021 | Los embeddings se piden con la llave del pool y el formato de la API                         | Llave simulada                  | Pedir embeddings | Petición con formato y llave correctos     | Conforme a lo esperado (2 aserciones) | Aprobado |
| INT-022 | La generación usa el modelo ligero configurado, instrucciones de sistema y devuelve el texto | Llave simulada                  | Generar texto    | Usa el modelo configurado y devuelve texto | Conforme a lo esperado (2 aserciones) | Aprobado |
| INT-023 | Con varias llaves el pool reparte las consultas al azar entre todas                          | Tres llaves                     | 60 peticiones    | Se usan las tres                           | Conforme a lo esperado (1 aserciones) | Aprobado |
| INT-024 | Si una llave llega a su cuota se usa otra y la agotada descansa                              | Una llave agotada y una válida  | Seis peticiones  | Todas responden con la válida              | Conforme a lo esperado (6 aserciones) | Aprobado |
| INT-025 | Una llave que recibe 429 queda apartada y no se vuelve a elegir hasta que descanse           | Una llave agotada               | Pedir dos veces  | Falla y no reintenta la llave              | Conforme a lo esperado (4 aserciones) | Aprobado |
| INT-026 | Una llave inválida se aparta por largo rato y se prueba con las demás                        | Una llave inválida y una válida | Pedir            | Responde con la válida                     | Conforme a lo esperado (1 aserciones) | Aprobado |
| INT-027 | Sin llaves configuradas falla con un mensaje claro y no llama a Google                       | Sin llaves                      | Pedir            | Error claro sin llamar a Google            | Conforme a lo esperado (3 aserciones) | Aprobado |
| INT-028 | Un error de solicitud (no de llave) no se reintenta con otras llaves                         | Dos llaves; error 400           | Pedir            | Una sola petición                          | Conforme a lo esperado (3 aserciones) | Aprobado |

### Zona horaria

Archivo: `tests/Feature/Ai/LocalTimeTest.php`

| ID      | Descripción                                                               | Precondiciones           | Pasos                                    | Resultado esperado                           | Resultado obtenido                    | Estado   |
| ------- | ------------------------------------------------------------------------- | ------------------------ | ---------------------------------------- | -------------------------------------------- | ------------------------------------- | -------- |
| INT-029 | Convierte una fecha con hora de UTC a la hora local y deja igual lo demás | Zona America/Mexico_City | Convertir fecha-hora, fecha, hora y nulo | Solo la fecha-hora UTC se convierte (−06:00) | Conforme a lo esperado (6 aserciones) | Aprobado |

### Asistente Nexus

Archivo: `tests/Feature/Ai/NexusAssistantTest.php`

| ID      | Descripción                                                                                                    | Precondiciones                       | Pasos                           | Resultado esperado                                   | Resultado obtenido                                 | Estado   |
| ------- | -------------------------------------------------------------------------------------------------------------- | ------------------------------------ | ------------------------------- | ---------------------------------------------------- | -------------------------------------------------- | -------- |
| INT-030 | Sin contexto relevante el modelo está obligado a usar una herramienta o declarar que no hay datos              | Gemini y buscador simulados          | Preguntar algo fuera de alcance | Responde que no hay información                      | Conforme a lo esperado (5 aserciones)              | Aprobado |
| INT-031 | Los saludos se contestan sin consultar datos ni modelo                                                         | Sin llamadas externas                | Saludar                         | Responde sin consultar datos ni modelo               | Conforme a lo esperado (4 aserciones)              | Aprobado |
| INT-032 | Con datos recuperados el modelo recibe ese contexto, las reglas estrictas y las herramientas                   | Contexto simulado                    | Preguntar por un lead           | El modelo recibe contexto, reglas y herramientas     | Conforme a lo esperado (5 aserciones)              | Aprobado |
| INT-033 | Cuando el modelo pide una herramienta se ejecuta y se le devuelve el resultado junto con su turno original     | Gemini en secuencia                  | Preguntar cuántos leads hay     | La herramienta se ejecuta y su resultado se devuelve | Conforme a lo esperado (9 aserciones)              | Aprobado |
| INT-034 | Los reportes generados llegan en la respuesta como tarjetas de descarga                                        | Reporte simulado                     | Pedir un reporte                | La respuesta incluye el archivo                      | Conforme a lo esperado (3 aserciones)              | Aprobado |
| INT-035 | Una acción que modifica datos solo se propone y llega como pendiente de confirmación                           | Acción simulada                      | Pedir generar pre-nómina        | Queda pendiente de confirmar                         | Conforme a lo esperado (2 aserciones)              | Aprobado |
| INT-036 | Pedir aclaración corta la conversación y muestra la pregunta tal cual                                          | Herramienta de aclaración            | Pedir un reporte ambiguo        | Devuelve la pregunta                                 | Conforme a lo esperado (3 aserciones)              | Aprobado |
| INT-037 | Si el modelo insiste en pedir herramientas la conversación termina en el tope de vueltas                       | Modelo que siempre pide herramientas | Preguntar                       | Se detiene a las 8 llamadas                          | Conforme a lo esperado (4 aserciones)              | Aprobado |
| INT-038 | Los documentos adjuntos viajan al modelo y no obligan a usar una herramienta                                   | Archivo PDF simulado                 | Pedir un resumen                | El documento se envía al modelo                      | Conforme a lo esperado (4 aserciones)              | Aprobado |
| INT-039 | Un dato que intenta cerrar el bloque de contexto no puede escapar de él                                        | Dato con etiquetas maliciosas        | Preguntar                       | No escapa del bloque de contexto                     | Conforme a lo esperado (2 aserciones)              | Aprobado |
| INT-040 | Una pregunta corta de seguimiento busca con la pregunta anterior del usuario                                   | Historial previo                     | Preguntar "¿y el mes pasado?"   | Se busca con la pregunta anterior                    | Conforme a lo esperado (4 aserciones)              | Aprobado |
| INT-041 | Si el modelo devuelve vacío se responde que no hay información en lugar de inventar                            | Respuesta vacía del modelo           | Preguntar                       | Responde sin inventar                                | Conforme a lo esperado (3 aserciones)              | Aprobado |
| INT-042 | Si el usuario pidió una gráfica, un reporte de datos sin gráfica no se genera y se le pide al modelo agregarla | Gemini en secuencia                  | Pedir PDF graficado             | Se exige y agrega la gráfica                         | Conforme a lo esperado (5 aserciones)              | Aprobado |
| INT-043 | Un documento sin datos o un pedido sin gráfica no exigen gráfica                                               | Herramientas simuladas               | Pedir cada variante             | El reporte se genera sin exigir gráfica              | Conforme a lo esperado (6 aserciones, 3 variantes) | Aprobado |
| INT-044 | Si el PDF no se generó, Nexus no puede decir que está listo                                                    | Generación con error                 | Pedir reporte                   | Informa que falló                                    | Conforme a lo esperado (3 aserciones)              | Aprobado |
| INT-045 | Una gráfica escrita dentro de la consulta se respeta y no se pierde                                            | Sección con gráfica anidada          | Extraer la especificación       | La gráfica se respeta                                | Conforme a lo esperado (2 aserciones)              | Aprobado |
| INT-046 | Las asistencias indexadas no se usan para contestar: se consultan en vivo                                      | Fragmentos antiguos                  | Preguntar hora de entrada       | No usa el dato indexado                              | Conforme a lo esperado (3 aserciones)              | Aprobado |

### Carga de conocimiento de la IA

Archivo: `tests/Feature/Ai/SyncAndIsolationTest.php`

| ID      | Descripción                                                                                          | Precondiciones       | Pasos                                      | Resultado esperado                          | Resultado obtenido                      | Estado   |
| ------- | ---------------------------------------------------------------------------------------------------- | -------------------- | ------------------------------------------ | ------------------------------------------- | --------------------------------------- | -------- |
| INT-047 | Cada fragmento queda marcado con su empresa, también en tablas que llegan a ella por llaves foráneas | Datos demo           | Ejecutar la carga                          | Cada fragmento tiene la empresa correcta    | Conforme a lo esperado (64 aserciones)  | Aprobado |
| INT-048 | La búsqueda de una empresa nunca devuelve datos de otra                                              | Datos demo cargados  | Buscar desde cada empresa                  | Solo fragmentos propios                     | Conforme a lo esperado (156 aserciones) | Aprobado |
| INT-049 | Contraseñas, tokens y datos personales sensibles nunca se guardan                                    | Datos demo           | Ejecutar la carga                          | No se guardan contraseñas, CURP ni NSS      | Conforme a lo esperado (4 aserciones)   | Aprobado |
| INT-050 | Los empleados se nombran con su nombre y no con el de su área                                        | Datos demo           | Revisar fragmentos de asistencia           | Aparece el nombre del empleado              | Conforme a lo esperado (1 aserciones)   | Aprobado |
| INT-051 | El resumen permite contar: incluye totales y también el cero cuando no hay registros                 | Datos demo           | Revisar resúmenes                          | Totales correctos, incluido cero            | Conforme a lo esperado (3 aserciones)   | Aprobado |
| INT-052 | La recarga solo vuelve a procesar lo que cambió, agrega lo nuevo y elimina lo borrado                | Datos demo cargados  | Cambiar, agregar y borrar datos y recargar | Solo se procesan las diferencias            | Conforme a lo esperado (12 aserciones)  | Aprobado |
| INT-053 | Aprende solo una tabla y una columna nuevas, sin cambiar código                                      | Tabla temporal       | Cargar, agregar columna y eliminar tabla   | El esquema se aprende y se limpia           | Conforme a lo esperado (8 aserciones)   | Aprobado |
| INT-054 | Sin proveedor de embeddings configurado la carga falla con un mensaje claro y no deja datos a medias | Sin llaves de Gemini | Ejecutar la carga                          | Falla con mensaje claro sin datos parciales | Conforme a lo esperado (3 aserciones)   | Aprobado |

### Consultas, reportes y pre-nómina de la IA

Archivo: `tests/Feature/Ai/ToolsAndReportsTest.php`

| ID      | Descripción                                                                                    | Precondiciones             | Pasos                                      | Resultado esperado                        | Resultado obtenido                                  | Estado   |
| ------- | ---------------------------------------------------------------------------------------------- | -------------------------- | ------------------------------------------ | ----------------------------------------- | --------------------------------------------------- | -------- |
| INT-055 | Cuenta y agrupa con nombres legibles, no con ids                                               | Datos demo                 | Contar leads por etapa                     | Totales con nombres legibles              | Conforme a lo esperado (3 aserciones)               | Aprobado |
| INT-056 | Cada consulta se limita a la empresa: es imposible leer datos de otra                          | Datos demo de dos empresas | Consultar leads e inyectar otra empresa    | Solo datos propios                        | Conforme a lo esperado (7 aserciones)               | Aprobado |
| INT-057 | Las columnas sensibles no se pueden consultar ni aparecen por omisión                          | Datos demo                 | Pedir contraseñas, CURP y NSS              | Error y no aparecen                       | Conforme a lo esperado (11 aserciones)              | Aprobado |
| INT-058 | Una consulta inválida devuelve un error claro al modelo para que la corrija                    | Datos demo                 | Enviar consultas mal formadas              | Mensajes de error explicativos            | Conforme a lo esperado (6 aserciones)               | Aprobado |
| INT-059 | Los valores con comillas o SQL se tratan como texto y no rompen la consulta                    | Datos demo                 | Filtrar con texto de inyección SQL         | Se trata como texto; la tabla permanece   | Conforme a lo esperado (2 aserciones)               | Aprobado |
| INT-060 | Filtra por el nombre de la persona sin conocer su id y agrupa por mes                          | Datos demo                 | Filtrar por nombre y agrupar por mes       | Conteos correctos                         | Conforme a lo esperado (5 aserciones)               | Aprobado |
| INT-061 | Los totales y promedios de una columna numérica los calcula la base de datos                   | Datos demo                 | Sumar y obtener máximo de retardos         | Coinciden con la base                     | Conforme a lo esperado (2 aserciones)               | Aprobado |
| INT-062 | El límite se respeta y avisa si hay más filas                                                  | Datos demo                 | Pedir 5 filas                              | 5 filas y aviso de truncado               | Conforme a lo esperado (2 aserciones)               | Aprobado |
| INT-063 | Genera un reporte PDF con datos reales y lo deja listo para descargar                          | Datos demo                 | Generar PDF de dos secciones               | PDF válido con 7 filas                    | Conforme a lo esperado (9 aserciones)               | Aprobado |
| INT-064 | Un reporte con una consulta inválida no se genera y se le explica al modelo                    | Datos demo                 | Pedir reporte de tabla inexistente         | Error y sin reporte                       | Conforme a lo esperado (3 aserciones)               | Aprobado |
| INT-065 | La pre-nómina se calcula con las asistencias y descuenta las faltas justificadas               | Datos demo                 | Calcular vista previa y justificar falta   | Totales correctos                         | Conforme a lo esperado (7 aserciones)               | Aprobado |
| INT-066 | La pre-nómina valida fechas, periodo y frecuencia con mensajes claros                          | Datos demo                 | Enviar fechas y frecuencia inválidas       | Mensajes claros                           | Conforme a lo esperado (10 aserciones)              | Aprobado |
| INT-067 | Preparar la pre-nómina NO guarda nada: solo deja una acción pendiente de confirmar             | Datos demo                 | Preparar pre-nómina                        | Solo queda una acción pendiente           | Conforme a lo esperado (7 aserciones)               | Aprobado |
| INT-068 | Al confirmar se genera la pre-nómina y su PDF una sola vez; regenerar actualiza sin duplicar   | Acción preparada           | Confirmar, repetir, regenerar y exportar   | Sin duplicados; exportado no se modifica  | Conforme a lo esperado (14 aserciones)              | Aprobado |
| INT-069 | Una acción vencida no se ejecuta                                                               | Acción expirada            | Confirmar                                  | Se rechaza                                | Conforme a lo esperado (3 aserciones)               | Aprobado |
| INT-070 | Las novedades de la plataforma y las aclaraciones funcionan como herramientas                  | Herramientas activas       | Ejecutar novedades, aclaración y sin datos | Respuestas esperadas                      | Conforme a lo esperado (18 aserciones)              | Aprobado |
| INT-071 | Un documento de novedades usa las novedades reales y no consulta datos de la empresa           | Novedades simuladas        | Generar documento                          | PDF sin consultar datos de la empresa     | Conforme a lo esperado (4 aserciones)               | Aprobado |
| INT-072 | El documento renderiza textos e introducción sin inventar un resumen de registros              | Plantilla PDF              | Renderizar un documento de texto           | Contiene el texto sin resumen inventado   | Conforme a lo esperado (7 aserciones)               | Aprobado |
| INT-073 | Las secciones mal formadas o las gráficas sin sentido se rechazan con un mensaje para corregir | Datos demo                 | Pedir cada sección inválida                | Se rechaza con el mensaje correspondiente | Conforme a lo esperado (12 aserciones, 6 variantes) | Aprobado |
| INT-074 | Una gráfica con una sola categoría se rechaza                                                  | Datos demo                 | Graficar un único valor                    | Se rechaza                                | Conforme a lo esperado (1 aserciones)               | Aprobado |
| INT-075 | Los catálogos compartidos se consultan y son iguales para todas las empresas                   | Datos demo                 | Consultar catálogos desde dos empresas     | Mismos datos para ambas                   | Conforme a lo esperado (16 aserciones)              | Aprobado |
| INT-076 | Las tablas internas siguen fuera del alcance del asistente                                     | Datos demo                 | Consultar tablas internas                  | No disponibles                            | Conforme a lo esperado (4 aserciones)               | Aprobado |
| INT-077 | Nexus reconoce solo los catálogos propios de la empresa por su forma                           | Datos demo                 | Revisar el esquema                         | Solo los catálogos propios se marcan así  | Conforme a lo esperado (4 aserciones)               | Aprobado |
| INT-078 | Un listado sin columnas pedidas omite las de control y la de empresa                           | Datos demo                 | Listar áreas sin columnas                  | Sin columnas de control                   | Conforme a lo esperado (3 aserciones)               | Aprobado |
| INT-079 | Una sección de catálogo en un documento trae todas sus filas                                   | Datos demo                 | Documento con sección de catálogo          | Incluye todas las filas hasta 200         | Conforme a lo esperado (2 aserciones)               | Aprobado |
| INT-080 | Las fechas con hora se leen, filtran y agrupan en la hora local de la empresa                  | Checada en UTC             | Listar, filtrar y agrupar                  | Fechas en hora de Ciudad de México        | Conforme a lo esperado (4 aserciones)               | Aprobado |
| INT-081 | Se busca a una persona por su nombre en cualquier tabla y las duraciones llegan convertidas    | Registros de duración      | Buscar persona con cada variante           | Suma 1 h 21 min 41 s                      | Conforme a lo esperado (5 aserciones, 5 variantes)  | Aprobado |
| INT-082 | Por nombre tampoco se puede llegar a los datos de otra empresa                                 | Datos demo                 | Buscar persona de otra empresa por nombre  | Sin filas                                 | Conforme a lo esperado (2 aserciones)               | Aprobado |
| INT-083 | Los estados de asistencia se muestran y se filtran en español                                  | Registros fuera de horario | Filtrar por estado en español e inglés     | Mismos resultados en español              | Conforme a lo esperado (9 aserciones)               | Aprobado |

### Integración con WhatsApp

Archivo: `tests/Feature/Ai/WhatsappWebhookTest.php`

| ID      | Descripción                                                                                              | Precondiciones                   | Pasos                                | Resultado esperado                                     | Resultado obtenido                                  | Estado   |
| ------- | -------------------------------------------------------------------------------------------------------- | -------------------------------- | ------------------------------------ | ------------------------------------------------------ | --------------------------------------------------- | -------- |
| INT-084 | Solo el puente con su token puede llamar a las rutas internas                                            | Token configurado                | Llamar sin token o con token erróneo | Respuesta 401                                          | Conforme a lo esperado (3 aserciones)               | Aprobado |
| INT-085 | Sin token configurado en Nexus nadie puede usar las rutas internas                                       | Token vacío                      | Llamar la ruta interna               | Respuesta 401                                          | Conforme a lo esperado (1 aserciones)               | Aprobado |
| INT-086 | Responde como el usuario dueño del WhatsApp, con los datos de su empresa, y guarda la conversación       | Asistente simulado               | Enviar pregunta                      | Respuesta formateada y conversación guardada           | Conforme a lo esperado (9 aserciones)               | Aprobado |
| INT-087 | Cada usuario conversa en su propia conversación y los mensajes siguientes llevan el historial            | Dos usuarios                     | Alternar mensajes                    | Historiales separados                                  | Conforme a lo esperado (8 aserciones)               | Aprobado |
| INT-088 | «nuevo» empieza una conversación desde cero sin consultar a la IA                                        | Conversación activa              | Enviar "Nuevo"                       | Conversación reiniciada                                | Conforme a lo esperado (6 aserciones)               | Aprobado |
| INT-089 | El mismo mensaje no se contesta dos veces                                                                | Mismo id de mensaje              | Enviar dos veces                     | La segunda respuesta va vacía                          | Conforme a lo esperado (3 aserciones)               | Aprobado |
| INT-090 | Una nota de voz llega al asistente como audio con la instrucción de escucharla                           | Audio simulado                   | Enviar nota                          | Llega como audio al asistente                          | Conforme a lo esperado (7 aserciones)               | Aprobado |
| INT-091 | Rechaza archivos de tipos no permitidos o mal codificados                                                | Archivos inválidos               | Enviar                               | Respuesta 422                                          | Conforme a lo esperado (4 aserciones)               | Aprobado |
| INT-092 | Los reportes PDF que genera Nexus se devuelven como documento                                            | Reporte propio                   | Pedir reporte                        | Se entrega el PDF                                      | Conforme a lo esperado (5 aserciones)               | Aprobado |
| INT-093 | No entrega reportes de otra empresa aunque el asistente los mencione                                     | Reporte ajeno                    | Pedir reporte                        | No se entrega                                          | Conforme a lo esperado (3 aserciones)               | Aprobado |
| INT-094 | Si la IA no está disponible avisa y la pregunta no queda en el historial                                 | IA no disponible                 | Preguntar                            | Aviso y sin historial                                  | Conforme a lo esperado (5 aserciones)               | Aprobado |
| INT-095 | Un usuario sin empresa recibe una explicación clara                                                      | Usuario sin empresa              | Enviar mensaje                       | Explicación clara                                      | Conforme a lo esperado (3 aserciones)               | Aprobado |
| INT-096 | El límite de mensajes es por usuario                                                                     | Dos usuarios                     | Enviar 21 mensajes                   | 429 solo para quien excede                             | Conforme a lo esperado (23 aserciones)              | Aprobado |
| INT-097 | El puente avisa cuando un teléfono se vincula o se desvincula                                            | Usuario                          | Enviar eventos del puente            | Estado actualizado; inválido 422                       | Conforme a lo esperado (8 aserciones)               | Aprobado |
| INT-098 | Con los otros chats desactivados Nexus no responde fuera del chat personal                               | Otros chats apagados             | Escribir en un grupo                 | No responde                                            | Conforme a lo esperado (4 aserciones)               | Aprobado |
| INT-099 | El dueño activa y desactiva Nexus en otros chats desde su chat personal                                  | Dueño                            | Enviar comandos                      | El ajuste cambia                                       | Conforme a lo esperado (6 aserciones)               | Aprobado |
| INT-100 | En un grupo, alguien que no es el dueño recibe ayuda como invitado y Nexus sabe dónde está y quién habla | Chats activos                    | Otra persona pregunta en grupo       | Acceso de invitado                                     | Conforme a lo esperado (9 aserciones)               | Aprobado |
| INT-101 | Solo el dueño puede autorizar un chat; después ese chat consulta datos sin poder hacer acciones          | Chats activos                    | Autorizar y revocar un grupo         | Niveles de acceso correctos                            | Conforme a lo esperado (10 aserciones)              | Aprobado |
| INT-102 | A un invitado nunca se le entregan reportes PDF                                                          | Invitado en grupo                | Pedir nómina                         | Sin documentos                                         | Conforme a lo esperado (3 aserciones)               | Aprobado |
| INT-103 | Cada chat tiene su propia conversación, separada del chat personal                                       | Chat personal, grupo y directo   | Escribir en cada uno                 | Tres conversaciones distintas                          | Conforme a lo esperado (5 aserciones)               | Aprobado |
| INT-104 | «Nexus» a secas responde breve una sola vez aunque lo llamen varias personas seguidas                    | Grupo                            | Llamar "Nexus" dos veces             | Una sola respuesta                                     | Conforme a lo esperado (5 aserciones)               | Aprobado |
| INT-105 | El puente consulta el ajuste y la página lo cambia y se lo avisa al puente                               | Puente simulado                  | Cambiar ajuste desde la web          | El puente recibe el cambio                             | Conforme a lo esperado (6 aserciones)               | Aprobado |
| INT-106 | Un usuario solo puede quitar el acceso a sus propios chats                                               | Chat de otro usuario             | Intentar revocar                     | 404; el dueño sí puede                                 | Conforme a lo esperado (5 aserciones)               | Aprobado |
| INT-107 | Cada mensaje lleva quién lo escribió, y el dueño se reconoce por su nombre de WhatsApp                   | Chats activos                    | Varios remitentes                    | Cada mensaje identifica a su autor                     | Conforme a lo esperado (9 aserciones)               | Aprobado |
| INT-108 | El dueño puede dar acceso a personas concretas con una mención, y quitárselo                             | Chats activos                    | Autorizar y revocar por mención      | Niveles: autorizado, invitado, invitado y sin miembros | Conforme a lo esperado (8 aserciones)               | Aprobado |
| INT-109 | Si el dueño perdió el acceso a su empresa, Nexus no responde con datos por WhatsApp                      | Dueño sin acceso (cada variante) | Preguntar por WhatsApp               | Sin datos ni documentos                                | Conforme a lo esperado (32 aserciones, 4 variantes) | Aprobado |

### Autenticación

Archivo: `tests/Feature/Auth/AuthenticationTest.php`

| ID      | Descripción                                                           | Precondiciones                 | Pasos                                     | Resultado esperado                      | Resultado obtenido                                  | Estado   |
| ------- | --------------------------------------------------------------------- | ------------------------------ | ----------------------------------------- | --------------------------------------- | --------------------------------------------------- | -------- |
| INT-110 | Mostrar la pantalla de inicio de sesión                               | Visitante                      | Abrir /login                              | Respuesta 200                           | Conforme a lo esperado (1 aserciones)               | Aprobado |
| INT-111 | Iniciar sesión con RFC, correo y contraseña                           | Usuario de empresa activa      | Enviar credenciales válidas               | Sesión iniciada y redirección a inicio  | Conforme a lo esperado (3 aserciones)               | Aprobado |
| INT-112 | Pedir segundo factor                                                  | Usuario con 2FA                | Enviar credenciales válidas               | Redirige al reto 2FA sin iniciar sesión | Conforme a lo esperado (4 aserciones)               | Aprobado |
| INT-113 | El RFC ignora mayúsculas, espacios y guiones                          | Usuario de empresa             | Enviar RFC con formato irregular          | Sesión iniciada                         | Conforme a lo esperado (3 aserciones)               | Aprobado |
| INT-114 | Rechazar RFC ausente, desconocido, ajeno, inválido o empresa inactiva | Dos empresas creadas           | Intentar iniciar sesión con cada variante | Error en correo y sin sesión            | Conforme a lo esperado (15 aserciones, 5 variantes) | Aprobado |
| INT-115 | Rechazar usuario sin empresa                                          | Usuario sin empresa            | Enviar credenciales                       | Sin sesión                              | Conforme a lo esperado (1 aserciones)               | Aprobado |
| INT-116 | Administrador de plataforma entra sin RFC                             | Administrador de plataforma    | Enviar RFC vacío                          | Sesión iniciada                         | Conforme a lo esperado (3 aserciones)               | Aprobado |
| INT-117 | Administrador de plataforma no entra con RFC                          | Administrador ligado a empresa | Enviar RFC                                | Sin sesión                              | Conforme a lo esperado (1 aserciones)               | Aprobado |
| INT-118 | Rechazar contraseña incorrecta                                        | Usuario existente              | Enviar contraseña errónea                 | Sin sesión                              | Conforme a lo esperado (1 aserciones)               | Aprobado |
| INT-119 | Cerrar sesión                                                         | Usuario autenticado            | Enviar cierre de sesión                   | Sesión terminada y redirección          | Conforme a lo esperado (3 aserciones)               | Aprobado |
| INT-120 | Limitar intentos de acceso                                            | 5 intentos previos registrados | Intentar de nuevo                         | Respuesta 429                           | Conforme a lo esperado (1 aserciones)               | Aprobado |
| INT-121 | La interfaz recibe nombre y RFC de la empresa                         | Usuario de empresa autenticado | Abrir perfil                              | Propiedades de empresa y RFC presentes  | Conforme a lo esperado (10 aserciones)              | Aprobado |

### Verificación de correo

Archivo: `tests/Feature/Auth/EmailVerificationTest.php`

| ID      | Descripción                          | Precondiciones          | Pasos                       | Resultado esperado                 | Resultado obtenido                    | Estado   |
| ------- | ------------------------------------ | ----------------------- | --------------------------- | ---------------------------------- | ------------------------------------- | -------- |
| INT-122 | Mostrar pantalla de verificación     | Usuario sin verificar   | Abrir el aviso              | Respuesta 200                      | Conforme a lo esperado (1 aserciones) | Aprobado |
| INT-123 | Bloquear usuario sin verificar       | Usuario sin verificar   | Abrir ajustes de apariencia | Redirige al aviso                  | Conforme a lo esperado (2 aserciones) | Aprobado |
| INT-124 | Verificar correo                     | Enlace firmado válido   | Abrir el enlace             | Correo verificado y evento emitido | Conforme a lo esperado (4 aserciones) | Aprobado |
| INT-125 | Rechazar hash inválido               | Enlace con hash erróneo | Abrir el enlace             | No se verifica                     | Conforme a lo esperado (2 aserciones) | Aprobado |
| INT-126 | Rechazar id inválido                 | Enlace con id ajeno     | Abrir el enlace             | No se verifica                     | Conforme a lo esperado (2 aserciones) | Aprobado |
| INT-127 | Usuario ya verificado sale del aviso | Usuario verificado      | Abrir el aviso              | Redirige a inicio                  | Conforme a lo esperado (3 aserciones) | Aprobado |
| INT-128 | No repetir la verificación           | Usuario verificado      | Abrir enlace válido         | Redirige sin emitir el evento      | Conforme a lo esperado (4 aserciones) | Aprobado |

### Confirmación de contraseña

Archivo: `tests/Feature/Auth/PasswordConfirmationTest.php`

| ID      | Descripción                        | Precondiciones      | Pasos             | Resultado esperado                       | Resultado obtenido                    | Estado   |
| ------- | ---------------------------------- | ------------------- | ----------------- | ---------------------------------------- | ------------------------------------- | -------- |
| INT-129 | Mostrar confirmación de contraseña | Usuario autenticado | Abrir la pantalla | Respuesta 200 con el componente correcto | Conforme a lo esperado (8 aserciones) | Aprobado |
| INT-130 | Exigir sesión para confirmar       | Visitante           | Abrir la pantalla | Redirige a login                         | Conforme a lo esperado (2 aserciones) | Aprobado |

### Recuperación de contraseña

Archivo: `tests/Feature/Auth/PasswordResetTest.php`

| ID      | Descripción                          | Precondiciones                     | Pasos                   | Resultado esperado             | Resultado obtenido                    | Estado   |
| ------- | ------------------------------------ | ---------------------------------- | ----------------------- | ------------------------------ | ------------------------------------- | -------- |
| INT-131 | Mostrar solicitud de recuperación    | Visitante                          | Abrir la pantalla       | Respuesta 200                  | Conforme a lo esperado (1 aserciones) | Aprobado |
| INT-132 | Solicitar enlace                     | Usuario existente; correo simulado | Enviar el correo        | Se envía la notificación       | Conforme a lo esperado (1 aserciones) | Aprobado |
| INT-133 | Mostrar pantalla de nueva contraseña | Token generado                     | Abrir con el token      | Respuesta 200                  | Conforme a lo esperado (2 aserciones) | Aprobado |
| INT-134 | Restablecer con token válido         | Token generado                     | Enviar nueva contraseña | Sin errores y redirige a login | Conforme a lo esperado (4 aserciones) | Aprobado |
| INT-135 | Rechazar token inválido              | Usuario existente                  | Enviar token falso      | Error en correo                | Conforme a lo esperado (2 aserciones) | Aprobado |

### Registro público deshabilitado

Archivo: `tests/Feature/Auth/RegistrationTest.php`

| ID      | Descripción                    | Precondiciones | Pasos                    | Resultado esperado | Resultado obtenido                    | Estado   |
| ------- | ------------------------------ | -------------- | ------------------------ | ------------------ | ------------------------------------- | -------- |
| INT-136 | No existe pantalla de registro | Visitante      | Abrir /register          | Respuesta 404      | Conforme a lo esperado (1 aserciones) | Aprobado |
| INT-137 | No existe endpoint de registro | Visitante      | Enviar datos a /register | 404 y sin sesión   | Conforme a lo esperado (2 aserciones) | Aprobado |

### Segundo factor

Archivo: `tests/Feature/Auth/TwoFactorChallengeTest.php`

| ID      | Descripción                | Precondiciones                           | Pasos         | Resultado esperado | Resultado obtenido                    | Estado   |
| ------- | -------------------------- | ---------------------------------------- | ------------- | ------------------ | ------------------------------------- | -------- |
| INT-138 | Reto 2FA sin sesión previa | Visitante                                | Abrir el reto | Redirige a login   | Conforme a lo esperado (2 aserciones) | Aprobado |
| INT-139 | Mostrar reto 2FA           | Usuario con 2FA tras enviar credenciales | Abrir el reto | Respuesta 200      | Conforme a lo esperado (8 aserciones) | Aprobado |

### Reenvío de verificación

Archivo: `tests/Feature/Auth/VerificationNotificationTest.php`

| ID      | Descripción                       | Precondiciones        | Pasos         | Resultado esperado       | Resultado obtenido                    | Estado   |
| ------- | --------------------------------- | --------------------- | ------------- | ------------------------ | ------------------------------------- | -------- |
| INT-140 | Reenviar correo de verificación   | Usuario sin verificar | Pedir reenvío | Se envía la notificación | Conforme a lo esperado (3 aserciones) | Aprobado |
| INT-141 | No reenviar si ya está verificado | Usuario verificado    | Pedir reenvío | No se envía nada         | Conforme a lo esperado (3 aserciones) | Aprobado |

### Checadas y asistencias

Archivo: `tests/Feature/ChecadasAsistenciasTest.php`

| ID      | Descripción                                                                               | Precondiciones               | Pasos                               | Resultado esperado                                 | Resultado obtenido                                 | Estado   |
| ------- | ----------------------------------------------------------------------------------------- | ---------------------------- | ----------------------------------- | -------------------------------------------------- | -------------------------------------------------- | -------- |
| INT-142 | Si la cuenta tiene un empleado por su usuario del ERP, la checada pasa sola a Asistencias | Cuenta ligada a usuario ERP  | Checar a las 09:05                  | Se crea la asistencia y se vincula el empleado     | Conforme a lo esperado (5 aserciones)              | Aprobado |
| INT-143 | Sin empleado vinculado no se puede checar                                                 | Cuenta sin empleado          | Intentar checar                     | No se registra y se muestra aviso                  | Conforme a lo esperado (24 aserciones)             | Aprobado |
| INT-144 | El usuario común no puede vincularse ni ver la lista de empleados                         | Usuario con rol Marketing    | Intentar vincularse                 | 403 y no ve la lista de empleados                  | Conforme a lo esperado (15 aserciones)             | Aprobado |
| INT-145 | RH vincula una cuenta con un empleado y sus checadas anteriores pasan a Asistencias       | Checadas previas; usuario RH | Vincular cuenta y empleado          | Las checadas se convierten en asistencia           | Conforme a lo esperado (6 aserciones)              | Aprobado |
| INT-146 | Un empleado no puede quedar vinculado a dos cuentas                                       | Empleado ya vinculado        | Vincularlo a otra cuenta            | Error de validación                                | Conforme a lo esperado (4 aserciones)              | Aprobado |
| INT-147 | Cada entrada con su salida es un registro y el día se calcula completo                    | Empleado con horario 9–18    | Checar las horas de cada variante   | Los registros y cálculos coinciden con la variante | Conforme a lo esperado (8 aserciones, 8 variantes) | Aprobado |
| INT-148 | Varios registros en un día cuentan como un solo día trabajado                             | Cuatro checadas en un día    | Consultar estadísticas y pre-nómina | Un día trabajado con dos registros                 | Conforme a lo esperado (14 aserciones)             | Aprobado |
| INT-149 | Corregir un registro recalcula los demás del día                                          | Dos jornadas en el día       | Corregir la primera                 | Se recalculan retardo y salida anticipada          | Conforme a lo esperado (2 aserciones)              | Aprobado |
| INT-150 | La checada de madrugada de unos segundos queda fuera de horario                           | Horario 9–18                 | Checar de madrugada 27 s            | Estado "out_of_shift"                              | Conforme a lo esperado (1 aserciones)              | Aprobado |
| INT-151 | Asistencias pone primero a quien acaba de checar                                          | Dos empleados con registros  | Abrir Asistencias                   | El más reciente aparece primero                    | Conforme a lo esperado (18 aserciones)             | Aprobado |

### Checadas

Archivo: `tests/Feature/ChecadasTest.php`

| ID      | Descripción                                                                                       | Precondiciones                           | Pasos                                | Resultado esperado                               | Resultado obtenido                     | Estado   |
| ------- | ------------------------------------------------------------------------------------------------- | ---------------------------------------- | ------------------------------------ | ------------------------------------------------ | -------------------------------------- | -------- |
| INT-152 | Si no hay checadas previas la primera se marca como entrada y las siguientes alternan el booleano | Usuario autenticado                      | Registrar tres checadas              | Entrada, salida, entrada; margen según precisión | Conforme a lo esperado (11 aserciones) | Aprobado |
| INT-153 | La vista de checadas y el acceso directo del dashboard reflejan el siguiente estado               | Usuario autenticado                      | Ver dashboard, checar y ver checadas | Se refleja el siguiente tipo de checada          | Conforme a lo esperado (37 aserciones) | Aprobado |
| INT-154 | Vincular empleado registra entrada y salida en attendances con retardos y horas extra para la ia  | Empleado con horario; usuario de empresa | Vincular, checar 09:20 y 19:30       | Asistencia con 20 min de retardo y 1.5 h extra   | Conforme a lo esperado (10 aserciones) | Aprobado |

### Conexión con Meta (OAuth)

Archivo: `tests/Feature/Crm/MetaOAuthTest.php`

| ID      | Descripción                              | Precondiciones                      | Pasos                                               | Resultado esperado                                      | Resultado obtenido                     | Estado   |
| ------- | ---------------------------------------- | ----------------------------------- | --------------------------------------------------- | ------------------------------------------------------- | -------------------------------------- | -------- |
| INT-155 | Vincular cuenta publicitaria             | API de Meta simulada; administrador | Conectar, listar, vincular, consultar y desvincular | Token cifrado y solo la cuenta vinculada es consultable | Conforme a lo esperado (33 aserciones) | Aprobado |
| INT-156 | El estado OAuth no se reutiliza          | Dos empresas                        | Usar el estado de otra empresa y repetirlo          | Respuesta 403 sin conexiones                            | Conforme a lo esperado (3 aserciones)  | Aprobado |
| INT-157 | Una cuenta de otra empresa no se vincula | Cuenta ligada a empresa A           | Empresa B intenta listarla y vincularla             | No aparece y se rechaza                                 | Conforme a lo esperado (5 aserciones)  | Aprobado |
| INT-158 | Conexiones separadas por administrador   | API simulada; dos administradores   | Conectar cada uno                                   | Dos conexiones con su propio token                      | Conforme a lo esperado (9 aserciones)  | Aprobado |

### Persistencia de datos de Meta

Archivo: `tests/Feature/Crm/MetaPersistenceTest.php`

| ID      | Descripción                             | Precondiciones                 | Pasos                                  | Resultado esperado                                 | Resultado obtenido                    | Estado   |
| ------- | --------------------------------------- | ------------------------------ | -------------------------------------- | -------------------------------------------------- | ------------------------------------- | -------- |
| INT-159 | Guardar campañas sin duplicar           | API simulada; cuenta vinculada | Guardar tres veces, cambiando el gasto | Dos registros; solo se actualiza lo que cambia     | Conforme a lo esperado (7 aserciones) | Aprobado |
| INT-160 | Importar leads sin duplicar             | Página vinculada; API simulada | Importar dos veces tras editar un lead | Una importación y se conservan los cambios del CRM | Conforme a lo esperado (4 aserciones) | Aprobado |
| INT-161 | Otra empresa no guarda campañas ajenas  | Cuenta de otra empresa         | Intentar guardar                       | 403 sin registros                                  | Conforme a lo esperado (2 aserciones) | Aprobado |
| INT-162 | Mostrar campañas si fallan las métricas | API de métricas con error 500  | Consultar campañas                     | Campañas visibles con aviso de error               | Conforme a lo esperado (3 aserciones) | Aprobado |

### Lectura de cuentas de Meta

Archivo: `tests/Feature/Crm/MetaReadTest.php`

| ID      | Descripción                  | Precondiciones                | Pasos             | Resultado esperado                     | Resultado obtenido                    | Estado   |
| ------- | ---------------------------- | ----------------------------- | ----------------- | -------------------------------------- | ------------------------------------- | -------- |
| INT-163 | Listar cuentas publicitarias | API simulada; conexión activa | Consultar cuentas | JSON esperado y token en el encabezado | Conforme a lo esperado (3 aserciones) | Aprobado |

### Dashboard

Archivo: `tests/Feature/DashboardTest.php`

| ID      | Descripción                                    | Precondiciones                   | Pasos           | Resultado esperado                    | Resultado obtenido                     | Estado   |
| ------- | ---------------------------------------------- | -------------------------------- | --------------- | ------------------------------------- | -------------------------------------- | -------- |
| INT-164 | Proteger el dashboard                          | Visitante                        | Abrir dashboard | Redirige a login                      | Conforme a lo esperado (2 aserciones)  | Aprobado |
| INT-165 | Abrir el dashboard                             | Usuario con empresa y rol        | Abrir dashboard | Respuesta 200                         | Conforme a lo esperado (1 aserciones)  | Aprobado |
| INT-166 | Mismo periodo de 30 días para campañas y leads | Leads y campañas de dos empresas | Abrir dashboard | Solo datos propios dentro del periodo | Conforme a lo esperado (26 aserciones) | Aprobado |

### Página de inicio

Archivo: `tests/Feature/ExampleTest.php`

| ID      | Descripción                  | Precondiciones         | Pasos                     | Resultado esperado | Resultado obtenido                    | Estado   |
| ------- | ---------------------------- | ---------------------- | ------------------------- | ------------------ | ------------------------------------- | -------- |
| INT-167 | La página de inicio responde | Aplicación configurada | Visitar la ruta de inicio | Respuesta 200      | Conforme a lo esperado (1 aserciones) | Aprobado |

### Administración de la plataforma

Archivo: `tests/Feature/PlatformAccessTest.php`

| ID      | Descripción                                                                  | Precondiciones                             | Pasos                                                         | Resultado esperado                                                                   | Resultado obtenido                     | Estado   |
| ------- | ---------------------------------------------------------------------------- | ------------------------------------------ | ------------------------------------------------------------- | ------------------------------------------------------------------------------------ | -------------------------------------- | -------- |
| INT-168 | Platform administrator can invite company users but cannot read company data | Administrador de plataforma, empresa y rol | Invitar usuario, probar accesos cruzados y cambiar su empresa | Invitación enviada; accesos cruzados 403; no se cambia de empresa                    | Conforme a lo esperado (11 aserciones) | Aprobado |
| INT-169 | Invited user cannot sign in until setting a password                         | Usuario invitado sin contraseña activa     | Intentar entrar y luego establecer contraseña                 | Primero rechazado; después queda activo y verificado                                 | Conforme a lo esperado (4 aserciones)  | Aprobado |
| INT-170 | El RFC es obligatorio, válido y único                                        | Administrador de plataforma                | Crear y editar empresas con distintos RFC                     | Se normaliza el válido, se rechazan inválidos y repetidos; usuario normal recibe 403 | Conforme a lo esperado (17 aserciones) | Aprobado |

### Aislamiento de pre-nómina por empresa

Archivo: `tests/Feature/PreNomina/AislamientoEmpresaTest.php`

| ID      | Descripción                                           | Precondiciones          | Pasos                                   | Resultado esperado               | Resultado obtenido                     | Estado   |
| ------- | ----------------------------------------------------- | ----------------------- | --------------------------------------- | -------------------------------- | -------------------------------------- | -------- |
| INT-171 | Asistencias y periodos muestran solo lo de la empresa | Dos empresas con nómina | Consultar asistencias y periodos        | Solo datos propios               | Conforme a lo esperado (50 aserciones) | Aprobado |
| INT-172 | No se puede ver ni modificar nada de otra empresa     | Dos empresas con nómina | Intentar leer y modificar datos ajenos  | 404 y datos intactos             | Conforme a lo esperado (13 aserciones) | Aprobado |
| INT-173 | Lo propio sí se puede modificar                       | Empresa con nómina      | Modificar asistencia, horario y periodo | Cambios guardados y recalculados | Conforme a lo esperado (6 aserciones)  | Aprobado |

### Catálogos y empleados

Archivo: `tests/Feature/PreNomina/CatalogosAndEmpleadosTest.php`

| ID      | Descripción                                                                        | Precondiciones                         | Pasos                                                    | Resultado esperado                          | Resultado obtenido                     | Estado   |
| ------- | ---------------------------------------------------------------------------------- | -------------------------------------- | -------------------------------------------------------- | ------------------------------------------- | -------------------------------------- | -------- |
| INT-174 | Se pueden administrar los 6 catálogos de pre-nómina con aislamiento por empresa    | Usuario de la empresa 1 y otra empresa | Crear, editar y borrar en los seis catálogos             | CRUD correcto, protegido y aislado          | Conforme a lo esperado (19 aserciones) | Aprobado |
| INT-175 | Crud de empleados relaciona catálogos, horarios y estadísticas de asistencias      | Catálogos existentes                   | Alta, consulta, edición y baja de empleado               | Se crean 7 horarios y los cambios persisten | Conforme a lo esperado (8 aserciones)  | Aprobado |
| INT-176 | Importación csv marca errores en vista previa e importa solo los registros válidos | Catálogos existentes                   | Previsualizar CSV con fila válida e inválida y confirmar | Solo se importa la válida                   | Conforme a lo esperado (8 aserciones)  | Aprobado |

### Perfil de usuario

Archivo: `tests/Feature/Settings/ProfileUpdateTest.php`

| ID      | Descripción                                   | Precondiciones      | Pasos                            | Resultado esperado                         | Resultado obtenido                    | Estado   |
| ------- | --------------------------------------------- | ------------------- | -------------------------------- | ------------------------------------------ | ------------------------------------- | -------- |
| INT-177 | Mostrar perfil                                | Usuario autenticado | Abrir perfil                     | Respuesta 200                              | Conforme a lo esperado (1 aserciones) | Aprobado |
| INT-178 | Actualizar nombre y correo                    | Usuario autenticado | Enviar datos nuevos              | Se guardan y el correo queda sin verificar | Conforme a lo esperado (6 aserciones) | Aprobado |
| INT-179 | Conservar verificación si no cambia el correo | Usuario verificado  | Actualizar solo el nombre        | Sigue verificado                           | Conforme a lo esperado (4 aserciones) | Aprobado |
| INT-180 | Eliminar cuenta propia                        | Usuario autenticado | Eliminar con contraseña correcta | Cuenta eliminada y sesión cerrada          | Conforme a lo esperado (5 aserciones) | Aprobado |
| INT-181 | Exigir contraseña para eliminar               | Usuario autenticado | Enviar contraseña errónea        | Error y la cuenta permanece                | Conforme a lo esperado (5 aserciones) | Aprobado |

### Ajustes de seguridad

Archivo: `tests/Feature/Settings/SecurityTest.php`

| ID      | Descripción                          | Precondiciones         | Pasos                 | Resultado esperado              | Resultado obtenido                     | Estado   |
| ------- | ------------------------------------ | ---------------------- | --------------------- | ------------------------------- | -------------------------------------- | -------- |
| INT-182 | Mostrar seguridad con 2FA y passkeys | Contraseña confirmada  | Abrir seguridad       | Opciones visibles               | Conforme a lo esperado (15 aserciones) | Aprobado |
| INT-183 | Exigir confirmación de contraseña    | Usuario sin confirmar  | Abrir seguridad       | Redirige a confirmar            | Conforme a lo esperado (2 aserciones)  | Aprobado |
| INT-184 | Ocultar 2FA si está deshabilitado    | Funciones desactivadas | Abrir seguridad       | Sin opciones de 2FA ni passkeys | Conforme a lo esperado (16 aserciones) | Aprobado |
| INT-185 | Cambiar contraseña                   | Usuario autenticado    | Enviar actual y nueva | Contraseña actualizada          | Conforme a lo esperado (4 aserciones)  | Aprobado |
| INT-186 | Exigir contraseña actual             | Usuario autenticado    | Enviar actual errónea | Error en contraseña actual      | Conforme a lo esperado (4 aserciones)  | Aprobado |

### Usuario de soporte

Archivo: `tests/Feature/Soporte/SoporteTest.php`

| ID      | Descripción                                                    | Precondiciones              | Pasos                                    | Resultado esperado           | Resultado obtenido                    | Estado   |
| ------- | -------------------------------------------------------------- | --------------------------- | ---------------------------------------- | ---------------------------- | ------------------------------------- | -------- |
| INT-187 | El soporte entra sin RFC y primero elige empresa               | Usuario de soporte          | Iniciar sesión sin RFC y abrir dashboard | Redirige a elegir empresa    | Conforme a lo esperado (8 aserciones) | Aprobado |
| INT-188 | El soporte consulta la empresa que eligió y solo esa           | Dos empresas activas        | Elegir una y cambiar a la otra           | Solo queda activa la elegida | Conforme a lo esperado (5 aserciones) | Aprobado |
| INT-189 | El soporte no puede elegir una empresa inactiva ni inexistente | Empresa inactiva            | Elegir inactiva o inexistente            | Error de validación          | Conforme a lo esperado (4 aserciones) | Aprobado |
| INT-190 | El soporte es de solo lectura: no puede escribir ni en el chat | Soporte con empresa elegida | Intentar usar el chat y crear empresa    | Respuesta 403                | Conforme a lo esperado (2 aserciones) | Aprobado |
| INT-191 | Quien no es soporte no ve la pantalla de elegir empresa        | Usuario normal              | Abrir elección de empresa                | Respuesta 403                | Conforme a lo esperado (1 aserciones) | Aprobado |

## Observaciones

- No hay casos fallidos en esta ejecución.
- Con la configuración por defecto (SQLite en memoria), que es la que usa la integración continua, las pruebas que requieren MySQL se omiten: 248 ejecuciones, 178 aprobadas, 70 omitidas y 0 fallidas.
