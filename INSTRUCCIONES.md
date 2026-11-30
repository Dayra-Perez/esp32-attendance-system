# Sistema de Asistencia IoT con ESP32

Control de asistencia escolar con cajas ESP32 (lector RFID, teclado 4x4 y
pantalla LCD), verificación en dos pasos con un código de 4 dígitos y un panel
web en PHP/MySQL con tres áreas: alumno, docente y administrador.

La instalación paso a paso está en `LEEME_PRIMERO.md`. Este documento explica
cómo funciona cada parte.

*Última revisión: 20 de noviembre de 2026.*

---

## 1. Estructura del proyecto

### Páginas que se usan hoy

| Ruta | Quién | Qué hace |
|---|---|---|
| `login.php` / `logout.php` | Todos | Acceso al sistema |
| `index.php` | Todos | Redirige: alumno → `asistencia.php`, docente → `docente_asistencia.php`, administrador → `clases.php` |
| `asistencia.php` | Alumno | Historial, riesgo por materia, reportar inasistencia o retardo, historial de justificantes y código de 4 dígitos |
| `docente_asistencia.php` | Docente | Historial propio, Calendario Académico y Reubicar Clase |
| `docente_alumnado.php` | Docente | Alumnos por grupo, Alumnos en Riesgo (con mensajes) y Justificantes (aprobar o rechazar) |
| `docentes.php` | Admin | Alta y edición de docentes |
| `clases.php` | Admin | Clases, horarios y periodo del cuatrimestre |
| `dispositivos.php` | Admin | Cajas ESP32, su password y el historial de cambios de aula |
| `ver_justificante.php` | Todos | Muestra el archivo de un justificante solo a quien tiene permiso |

### Páginas que siguen existiendo sin pestaña en el menú

El administrador puede abrirlas escribiendo la dirección:

| Ruta | Qué hace |
|---|---|
| `usuarios.php` | Alta, edición, baja lógica, contraseñas y tarjetas de alumnos |
| `inscripciones.php` | Inscribir o quitar alumnos de una clase uno por uno |
| `plan_estudios.php` | Consultar y editar los planes de estudio |
| `pase_lista.php` | Pase de lista con corrección manual y días inhábiles |
| `historial.php` | Historial global con filtros y exportación a CSV |
| `mis_grupos.php`, `justificantes.php` | Vistas anteriores de grupos y justificantes |

A un docente que entra a una página vieja el sistema lo regresa a
`index.php`, porque su área nueva solo acepta páginas marcadas con
`AREA_DOCENTE`.

### Lógica y configuración

| Ruta | Qué es |
|---|---|
| `api/attendance.php` | Recibe las lecturas de la caja (tarjeta, matrícula, firma docente) |
| `api/verify_code.php` | Valida el código de 4 dígitos |
| `api/rfid_enroll.php` | Alta y cambio de tarjetas desde la caja y desde la web |
| `api/attendance_helper.php` | Horarios, estados, cajas, faltas automáticas y respuestas JSON |
| `api/rfid_helper.php` | Lógica del alta de tarjetas |
| `includes/config.php` | Zona horaria, tolerancias, PIN, porcentaje mínimo, unidades |
| `includes/conexion.php` | Conexión PDO; alinea la hora de MySQL con la de PHP |
| `includes/reglas.php` | Grupos, matrícula automática, aulas, periodo, bloques por hora, límites de faltas |
| `includes/carreras.php` | Catálogo oficial de carreras |
| `includes/alumno_datos.php`, `includes/docente_datos.php` | Consultas de cada área y creación automática de tablas |
| `esp32_code/esp32_code.ino` | Programa de la caja |

### Archivos sin uso

- `dashboard_alumno.php`, `dashboard_docente.php`: el Dashboard se quitó del
  menú y nadie los enlaza.
- `historial_docente.php` y `includes/docente_grupos.php`: vista de historial
  con captura de calificaciones por parcial. Necesita
  `database/migracion_v4_calificaciones.sql` y hoy no tiene enlace.
- `api/telegram_helper.php`: quedó del flujo con Telegram, que ya se eliminó.
  Ningún archivo lo carga.
- `public/`, `server.js`, `data/`, `package.json`: prototipo viejo en Node.js.
  Solo `public/*.css` y `public/*.js` del área nueva se siguen usando
  (`alumno.css`, `docente.css`, `admin.css`, `tema.css`, `dashboard.css`,
  `alumno.js`, `docente.js`).

---

## 2. Base de datos

`database/esp32_attendance.sql` crea las tablas principales: `usuarios`,
`clases`, `asistencias`, `codigos_verificacion`, `dispositivos`,
`inscripciones`, `enrolamientos_rfid`, `justificantes`, `dias_inhabiles`,
`carreras`, `plan_estudios`, `aulas`, `periodos`, `calendario_academico`,
`cambios_aula` y `mensajes`.

Las migraciones sirven para actualizar bases que ya existían. Todas se pueden
repetir:

| Archivo | Qué agrega |
|---|---|
| `migracion_v2.sql` | Cajas, inscripciones y alta de tarjetas (bases muy viejas) |
| `migracion_v3_carreras.sql` | Unifica los nombres de carrera con el catálogo |
| `migracion_alumno.sql` | Columnas `unidad`, `tipo_reporte` y `causa` en justificantes |
| `migracion_docente.sql` | Calendario académico, cambios de aula y mensajes |
| `migracion_carreras.sql` | Carreras de la UPV y sus planes de estudio |
| `migracion_admin.sql` | Quita Telegram, password de cajas, una caja por aula, aulas, periodos y `asistencias.bloque` |
| `migracion_v4_calificaciones.sql` | Tabla de calificaciones (solo si se reactiva `historial_docente.php`) |
| `datos_demo_grupos.sql` | Datos de prueba: grupos 3-1 y 5-1 de ITI, contraseña `123456` |

Además, al conectarse el sistema revisa y crea solo lo que falte (periodos,
bloques, aulas, columnas de cajas, tablas del docente y del alumno).

---

## 3. Configuración (`includes/config.php`)

```php
define('APP_TIMEZONE', 'America/Mexico_City');
define('TOLERANCIA_RETARDO', 10);   // minutos de cada pase antes de contar retardo
define('TOLERANCIA_FALTA', 60);     // ya no se usa directo: la falta sale al cerrar el bloque
define('PIN_ALTA_TARJETAS', '1234'); // PIN de las teclas D y A en la caja. Cámbialo.
define('ENROL_TIMEOUT_SEGUNDOS', 60);
define('PORCENTAJE_MINIMO_ASISTENCIA', 80);
define('JUSTIFICANTE_MAX_BYTES', 5 * 1024 * 1024); // 5 MB
define('NUM_UNIDADES', 3);
define('PERIODO_INICIO', '2026-08-24'); // respaldo si no hay periodo en la base
define('PERIODO_FIN', '2026-12-11');
```

Los datos de MySQL (host, usuario, contraseña) van en `includes/conexion.php`.

---

## 4. Área del administrador

Tiene tres pestañas: **Docentes**, **Clases** y **Cajas ESP32**.

### Reglas que se validan

- **Cuatrimestres y grupos:** del 1 al 10. Los grupos son `1-1`, `1-2` …
  `10-1`, `10-2`.
- **Matrícula automática por año:** formato `AA3NNNN`. En 2026 empieza en
  `2630001`; en 2027 en `2730001`. Se asigna al registrar docentes y a
  cualquier usuario si dejas la matrícula vacía.
- **Contraseña temporal:** al registrar un docente o restablecer una
  contraseña se muestra una sola vez.

### Clases

1. Se elige **Carrera → Grupo** (el número de la izquierda es el cuatrimestre).
2. La lista de **Materia** muestra solo las del plan de estudios de esa carrera
   y cuatrimestre. "Otra materia…" aparece solo si no hay plan cargado (por
   ejemplo ITI de 7.º a 10.º).
3. La lista de **Docente** muestra a los de esa carrera y a los marcados como
   "Todas las carreras".
4. Se pone aula, día (lunes a viernes) y horario. El sistema avisa si el
   docente ya tiene otra clase encimada.
5. Al guardar, se inscriben solos los alumnos activos de ese grupo.

En **Periodo del Cuatrimestre** se definen la fecha de inicio y de cierre.
Fuera de ese rango la caja responde "Fuera de periodo" y no se generan faltas.
Las 3 unidades se calculan dividiendo ese rango en partes iguales.

### Cajas ESP32

- **Una caja por aula.** Esa caja sirve para todas las clases del aula. Se
  identifica como `ESP32-<aula>` (por ejemplo `ESP32-A213`).
- Al registrarla se le pone un **password de 5 dígitos**. El mismo valor va en
  `DEVICE_PASS` del programa y viaja en el encabezado `X-Device-Pass`. Si la
  caja no tiene password, no se valida.
- No se puede registrar una segunda caja en la misma aula, ni cambiar o borrar
  una caja que tenga clases asignadas.
- Si una caja desconocida manda una lectura, se registra sola como
  "Caja <ID>" para que el administrador la complete.
- Ahí mismo se ve el historial de reubicaciones que hacen los docentes.

---

## 5. Área del docente

Menú: **Asistencia** y **Alumnado**.

### Asistencia (`docente_asistencia.php`)

- **Historial:** registros de sus clases.
- **Calendario Académico:** agendar y eliminar eventos (exámenes, entrega o
  cierre de calificaciones, otras fechas). El alumno los ve como próximos
  eventos.
- **Reubicar Clase:** cambia el aula de una materia al aula de otra caja. El
  cambio queda en el historial de cambios de aula.

### Alumnado (`docente_alumnado.php`)

- **Alumnos:** lista por grupo con su asistencia.
- **Alumnos en Riesgo:** quienes van cerca o pasados del límite de faltas.
  Con **Enviar Mnje** les manda un mensaje que aparece en el área del alumno.
- **Justificantes:** ve el motivo y el archivo, y decide **Aprobar** o
  **Rechazar**. Al aprobar, la falta pasa a `justificado`.

---

## 6. Área del alumno

Menú: **Asistencia** (`asistencia.php`).

- **Historial:** sus registros, los próximos eventos de sus materias y los
  mensajes de sus docentes.
- **Mi código de pase de lista:** botón *Generar código*. Da 4 dígitos que
  valen 5 minutos.
- **Riesgo de Asistencia:** por materia y unidad. Menos faltas que el límite =
  Seguro; igual al límite = Advertencia; más = Crítico. "Derecho a exámenes"
  son las materias que no están en Crítico.
- **Reportar inasistencia o retardo:** elige materia y fecha, la causa, el
  motivo y adjunta una foto o PDF (JPG, PNG, WEBP, GIF o PDF, máximo 5 MB).
- **Historial de Justificantes** y su **Detalle**, con el comentario del docente.

Los archivos se guardan en `uploads/justificantes/` con nombre aleatorio y
acceso directo bloqueado por `.htaccess`. El tipo se valida por contenido, no
por extensión. Solo los ven el alumno, el docente de la clase y el
administrador, a través de `ver_justificante.php`.

---

## 7. La caja ESP32

### Configuración del programa

```cpp
const char* ssid     = "NOMBRE_DE_TU_WIFI";
const char* password = "CONTRASENA_DEL_WIFI";
const String serverBaseUrl = "http://IP_DE_LA_PC/esp32-attendance-system/api";
const String DEVICE_ID   = "ESP32-A214";  // ESP32-<aula>
const String DEVICE_PASS = "12345";       // igual al de Cajas ESP32
```

### Pines

| Pieza | Pines |
|---|---|
| RC522 | SDA(SS)=5, SCK=26, MOSI=32, MISO=33, RST=23 |
| LCD I2C 16x2 | SDA=21, SCL=22 |
| Teclado 4x4 | Filas {15, 4, 16, 17}, columnas {13, 18, 19, 2} |

GPIO 2, 12 y 15 son pines de arranque. Si la placa no arranca o no deja subir
el programa, desconecta el teclado un momento.

### Teclas

| Tecla | Función |
|---|---|
| `#` | Confirmar |
| `*` | Cancelar en cualquier momento |
| `B` | Borrar el último dígito |
| `D` | Alta de la primera tarjeta de un alumno (pide PIN) |
| `A` | Cambiar la tarjeta de un alumno (pide PIN; la anterior queda dada de baja) |
| `C` | Sin uso |

### Flujos de asistencia

1. **Tarjeta + código:** el alumno genera su código en la web, pasa la
   tarjeta y escribe los 4 dígitos + `#`.
2. **Matrícula + código:** igual, pero teclea su matrícula + `#`.
3. **Firma del docente:** si el alumno no tiene código vigente, la caja pide
   la tarjeta de un docente o administrativo para autorizar.

### Alta y cambio de tarjetas

- **Desde la caja:** `D` (o `A` para cambiar) → PIN + `#` → matrícula +
  `#` → acercar la tarjeta en menos de 60 segundos. Si con `A` el alumno no
  tenía tarjeta, la caja avisa "Sin tarj. usa D". La tarjeta vieja deja de
  funcionar y la caja dirá "TARJETA CAMBIADA".
- **Desde la web** (`usuarios.php`, botón de tarjeta del alumno): eliges la
  caja, pulsas *Iniciar lectura* y acercas la tarjeta. La caja consulta al
  servidor cada 4 segundos.

Si la tarjeta ya es de otra persona, no se reasigna. Todo queda anotado en
`enrolamientos_rfid`.

### Mensajes de la pantalla

| Mensaje | Qué significa |
|---|---|
| SIN SERVIDOR | No llega a la computadora (WiFi, IP o Apache) |
| Password caja mal | `DEVICE_PASS` no coincide con el registrado |
| Sin clase ahora | No hay clase de ese usuario en esa aula y hora |
| Sin clases hoy | Es sábado o domingo |
| Fuera de periodo | La fecha está fuera del periodo del cuatrimestre |
| Dia inhabil | El docente marcó ese día como inhábil |
| Ya registrado | Ese alumno ya pasó lista en ese bloque |
| RFID NO RESPONDE | El lector no contesta; revisa cables |

---

## 8. Cálculo de asistencia

- **Pase por hora:** cada hora de clase es un bloque. Una clase de 2 horas
  seguidas tiene 2 pases de lista.
- **Presente:** dentro de los primeros `TOLERANCIA_RETARDO` minutos (10) del
  bloque.
- **Retardo:** después de esa tolerancia, dentro de la misma hora.
- **Falta:** si no hay registro, se genera sola al cerrar el bloque.
- **Justificado:** cuando el docente aprueba un justificante o lo marca a mano.
- **Días inhábiles:** no cuentan para el porcentaje, no generan faltas y la
  caja no acepta lecturas.
- El alumno queda en riesgo por debajo de `PORCENTAJE_MINIMO_ASISTENCIA` (80 %)
  o al pasar el límite de faltas de la materia, que depende de sus horas.

---

## 9. Zona horaria

La zona se define solo en `APP_TIMEZONE`. `includes/conexion.php` manda a
MySQL el mismo desplazamiento al conectarse y las asistencias se guardan con
la fecha y hora calculadas en PHP. Si el proyecto se usa en otra zona, basta
con cambiar esa constante.

---

## 10. Despliegue en AWS

```bash
ssh -i "ruta/a/KeyPair.pem" ubuntu@<IP_DEL_SERVIDOR>
```

- Importa la base igual que en local y da permiso de escritura a Apache en la
  carpeta del proyecto (para `uploads/`).
- Borra `verificacion.php` del servidor.
- El archivo `.pem` es una llave privada. No lo subas a ningún repositorio; el
  `.gitignore` ya lo excluye.

Si el navegador bloquea algo por no usar HTTPS durante pruebas locales, estas
opciones de Chrome ayudan:

- `chrome://flags/#unsafely-treat-insecure-origin-as-secure`
- `chrome://flags/#enable-webrtc-hide-local-ips-with-mdns`
