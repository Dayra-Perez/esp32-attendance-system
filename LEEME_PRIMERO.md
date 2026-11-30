# Cómo echar a andar el proyecto

Guía para dejar funcionando el sistema de asistencia en tu computadora.
Toma unos 15 minutos. Al final vienen los problemas más comunes y cómo
resolverlos.

Para entender a detalle cómo funciona cada parte, lee `INSTRUCCIONES.md`.

*Última revisión: 20 de noviembre de 2026.*

---

## Lo que necesitas

- **XAMPP** (Apache + MySQL + PHP 8) → https://www.apachefriends.org
- **Arduino IDE**, solo si vas a programar las cajas ESP32

---

## Paso 1. Poner la carpeta en su lugar

Copia la carpeta `esp32-attendance-system` completa dentro de `htdocs`:

- **Windows:** `C:\xampp\htdocs\esp32-attendance-system`
- **Mac:** `/Applications/XAMPP/htdocs/esp32-attendance-system`

## Paso 2. Prender XAMPP

En el panel de XAMPP dale **Start** a **Apache** y a **MySQL**. Los dos
tienen que quedar en verde.

## Paso 3. Crear la base de datos

1. Entra a http://localhost/phpmyadmin
2. Clic en **Nueva** y crea una base llamada exactamente `esp32_attendance`,
   con cotejamiento `utf8mb4_unicode_ci`.
3. Con esa base seleccionada, ve a **Importar** y sube estos archivos
   **en este orden**:

   | # | Archivo | Para qué |
   |---|---|---|
   | 1 | `database/esp32_attendance.sql` | Todas las tablas base, el administrador y las cajas |
   | 2 | `database/migracion_carreras.sql` | Las carreras de la UPV y sus planes de estudio |
   | 3 | `database/migracion_admin.sql` | Password de cajas, una caja por aula, aulas, periodo y pases por hora |
   | 4 | `database/datos_demo_grupos.sql` | *(Opcional)* Grupos 3-1 y 5-1 de ITI con alumnos y docentes de prueba |

Todos se pueden volver a correr sin duplicar nada. Además, el sistema crea
solo las tablas y columnas que le falten la primera vez que abres una página,
así que si se te pasa alguno no se rompe.

> **¿Ya tenías una base vieja?** No borres nada: corre los archivos 2 y 3 de
> la tabla. Si tu base es muy anterior (antes de octubre de 2026) corre antes
> `migracion_v2.sql`, `migracion_v3_carreras.sql`, `migracion_alumno.sql` y
> `migracion_docente.sql`.

## Paso 4. Comprobar la conexión

Abre:

```
http://localhost/esp32-attendance-system/verificacion.php
```

Revisa la conexión, la hora y cuántos usuarios hay. Si algo sale en rojo, ahí
mismo te dice qué hacer. **Ojo:** esa página todavía menciona
`migracion_v2.sql`; si ya importaste `esp32_attendance.sql` puedes ignorar ese
aviso.

Cuando todo esté bien, **borra `verificacion.php`**. No debe quedar en un
servidor público.

## Paso 5. Entrar al sistema

```
http://localhost/esp32-attendance-system/login.php
```

Usuario `ADMIN01`. Si no sabes la contraseña, ponle `admin123` desde
phpMyAdmin, pestaña **SQL**:

```sql
UPDATE usuarios
SET contrasena = '$2y$12$YZYhwFZmtMi1q5iWFKZ6iOyJZE372uArYlEsX0Q3LanWeovDgPxhe'
WHERE matricula = 'ADMIN01';
```

Si importaste los datos de demostración, todos los alumnos y docentes de
prueba entran con la contraseña `123456` (los docentes van de la matrícula
`2638001` a la `2638014`).

## Paso 6. Configuración inicial (como administrador)

Haz esto antes de que los alumnos empiecen a pasar lista:

1. **Clases → Periodo del Cuatrimestre:** pon la fecha de inicio y de cierre.
   Fuera de ese rango la caja no registra nada y no se generan faltas.
2. **Docentes:** da de alta a los maestros. La matrícula se asigna sola y la
   contraseña temporal sale **una sola vez** en pantalla; anótala.
3. **Cajas ESP32:** registra una caja por aula con su password de 5 dígitos.
4. **Alumnos:** dalos de alta en `usuarios.php` (ya no tiene pestaña en el
   menú; escribe la dirección a mano) con su carrera, cuatrimestre y grupo.
5. **Clases:** crea cada materia eligiendo Carrera → Grupo → Materia del plan
   → Docente → aula, día y horario. Al guardarla se inscriben solos todos los
   alumnos activos de ese grupo. Para ajustes uno por uno está
   `inscripciones.php`.
6. Cambia el **PIN de alta de tarjetas** en `includes/config.php`
   (`PIN_ALTA_TARJETAS`, viene en `1234`).

---

## Paso 7. Programar la caja ESP32 (solo si tienes una)

Abre `esp32_code/esp32_code.ino` en el Arduino IDE.

**Bibliotecas** (Herramientas → Administrar bibliotecas): `MFRC522`, `Keypad`
y `LiquidCrystal I2C`. También necesitas el soporte de placas ESP32.

Cambia estas líneas de hasta arriba:

```cpp
const char* ssid     = "NOMBRE_DE_TU_WIFI";
const char* password = "CONTRASENA_DEL_WIFI";

// IP de la computadora con XAMPP (no sirve "localhost")
const String serverBaseUrl = "http://192.168.1.85/esp32-attendance-system/api";

// Una caja por aula, con el formato ESP32-<aula>
const String DEVICE_ID   = "ESP32-A214";

// El mismo password de 5 dígitos que pusiste en Cajas ESP32
const String DEVICE_PASS = "12345";
```

Para saber la IP de tu computadora:
- **Windows:** abre `cmd`, escribe `ipconfig` y busca "Dirección IPv4".
- **Mac:** Ajustes → Red → Wi-Fi → Detalles.

La computadora y las cajas tienen que estar **en la misma red WiFi**.

### Conexiones

| Pieza | Pines del ESP32 |
|---|---|
| Lector RC522 | SDA(SS)=5, SCK=26, MOSI=32, MISO=33, RST=23, 3.3V y GND |
| LCD I2C 16x2 | SDA=21, SCL=22 |
| Teclado 4x4 | Filas {15, 4, 16, 17}, columnas {13, 18, 19, 2} |

Los pines 2, 12 y 15 afectan el arranque. Si la placa no prende o no deja
subir el programa, desconecta el teclado un momento.

Al encender, el monitor serie debe mostrar `RC522 version: 0x92` (o parecido).
Si la pantalla dice **RFID NO RESPONDE**, revisa los cables del lector.

### Cómo se usa la caja

| Para qué | Qué hacer |
|---|---|
| Pasar lista con tarjeta | Acercarla al lector y teclear el código de 4 dígitos + `#` |
| Pasar lista con matrícula | Teclear la matrícula + `#`, luego el código + `#` |
| Sin código vigente | La caja pide la tarjeta de un docente para autorizar |
| Dar de alta la primera tarjeta | `D` → PIN + `#` → matrícula + `#` → acercar la tarjeta |
| Cambiar la tarjeta de un alumno | `A` → PIN + `#` → matrícula + `#` → acercar la tarjeta nueva |
| Borrar el último dígito | `B` |
| Cancelar | `*` |
| Confirmar | `#` |

El código de 4 dígitos lo genera el alumno en su página: **Asistencia → Mi
código de pase de lista → Generar código**. Dura 5 minutos.

---

## Problemas comunes

**MySQL no arranca.**
Otro MySQL ocupa el puerto 3306. En Mac suele ser el de Oracle (Ajustes del
Sistema → MySQL → *Stop MySQL Server*). En Windows revisa si tienes otro XAMPP
o un MySQL instalado por separado.

**Apache no arranca.**
Algo usa el puerto 80 (Skype, IIS u otro servidor). Ciérralo o cambia Apache
al 8080; entonces las direcciones quedan como `http://localhost:8080/...`.

**"No se pudo conectar con la base de datos".**
Tu MySQL tiene contraseña para `root`. Ponla en `includes/conexion.php`:
```php
$pass = 'aqui_tu_contrasena';
```

**Las asistencias salen con la hora equivocada.**
Revisa la zona horaria en `includes/config.php`:
```php
define('APP_TIMEZONE', 'America/Mexico_City');
```

**La caja dice "SIN SERVIDOR".**
No alcanza a la computadora. Revisa que estén en el mismo WiFi, que la IP de
`serverBaseUrl` sea la correcta y que Apache esté prendido. Abre esa misma
dirección desde el celular para probar.

**La caja dice "Password caja mal".**
El `DEVICE_PASS` del programa no coincide con el que tiene la caja en
**Cajas ESP32**. Corrige uno de los dos y vuelve a subir el programa.

**La caja dice "Sin clase ahora".**
No hay clase de ese alumno en esa aula a esa hora, o la fecha está fuera del
periodo del cuatrimestre. Las clases son de lunes a viernes.

**La caja dice "Dia inhabil".**
El docente marcó ese día como inhábil. Ese día no se pasa lista.

**La caja pide la tarjeta del docente en vez del código.**
El alumno no tiene un código vigente. Que genere uno en su página o que el
docente autorice con su tarjeta.

**Las fotos de justificantes no se suben.**
Apache necesita permiso de escritura en la carpeta del proyecto para crear
`uploads/justificantes/`.

---

## Cómo está armado

| Carpeta / archivo | Qué es |
|---|---|
| `login.php`, `index.php` | Entrada; `index.php` manda a cada quien a su sección |
| `asistencia.php` | Alumno: historial, riesgo, reportes y código de 4 dígitos |
| `docente_asistencia.php`, `docente_alumnado.php` | Docente: asistencia, calendario, reubicar clase, alumnos y justificantes |
| `docentes.php`, `clases.php`, `dispositivos.php` | Administrador: docentes, clases y cajas |
| `api/` | Lo que consumen las cajas ESP32 |
| `includes/` | Configuración, conexión y reglas del sistema |
| `database/` | Base completa, migraciones y datos de demostración |
| `esp32_code/` | El programa de la caja |
| `INSTRUCCIONES.md` | Explicación a detalle de todo el sistema |

---

## Antes de compartir el proyecto

El programa de la caja (`esp32_code.ino`) guarda la clave del WiFi y el
password de la caja en texto plano. **Bórralos antes de subir la carpeta a
GitHub** o de mandársela a alguien. Lo mismo con `el prompt.md`, que trae
datos de acceso al servidor de AWS.
