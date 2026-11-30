-- Datos de demostración: 2 grupos de Ingeniería en TI e Innovación Digital (3-1 y 5-1)
-- con 2 alumnos cada uno, todas las materias del cuatrimestre y docentes de ejemplo.
-- Contraseña de TODOS los usuarios demo: 123456   (importar después de esp32_attendance.sql; se puede repetir)

SET NAMES utf8mb4;
-- Estructura necesaria (por si todavía no se ha abierto ninguna página del sistema)
CREATE TABLE IF NOT EXISTS `periodos` (
  `id` int(11) NOT NULL AUTO_INCREMENT, `nombre` varchar(60) NOT NULL, `fecha_inicio` date NOT NULL,
  `fecha_fin` date NOT NULL, `activo` tinyint(1) NOT NULL DEFAULT 1, PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE `asistencias` ADD COLUMN IF NOT EXISTS `bloque` tinyint(4) NOT NULL DEFAULT 0 AFTER `hora`;
SET @carrera = (SELECT nombre FROM carreras WHERE clave = 'ITI' LIMIT 1);
SET @pass = '$2y$10$TojsenmXGwbH5zRJc5oTL.2mGGTpSGyNu1F7f.mPPxSHBsdODk9Ei';

-- Docentes (matrículas 2638001 a 2638014)
INSERT INTO usuarios (matricula,nombre,rol,estado,contrasena,carrera) VALUES
('2638001','Ricardo Alonso Treviño Garza','docente','activo',@pass,@carrera),
('2638002','Mariana Itzel Segura Cantú','docente','activo',@pass,@carrera),
('2638003','Héctor Manuel Rangel Ochoa','docente','activo',@pass,@carrera),
('2638004','Patricia Elena Lozano Barrón','docente','activo',@pass,@carrera),
('2638005','Jorge Iván Castillo Núñez','docente','activo',@pass,@carrera),
('2638006','Fernanda Sofía Peña Rosales','docente','activo',@pass,@carrera),
('2638007','Arturo Emilio Salinas Vega','docente','activo',@pass,@carrera),
('2638008','Gabriela Denisse Cruz Leal','docente','activo',@pass,@carrera),
('2638009','Óscar Eduardo Villanueva Mora','docente','activo',@pass,@carrera),
('2638010','Daniela Berenice Escamilla Tovar','docente','activo',@pass,@carrera),
('2638011','Roberto Carlos Guerra Zúñiga','docente','activo',@pass,@carrera),
('2638012','Laura Cecilia Domínguez Ibáñez','docente','activo',@pass,@carrera),
('2638013','Miguel Ángel Rivas Contreras','docente','activo',@pass,@carrera),
('2638014','Karla Verónica Esquivel Hinojosa','docente','activo',@pass,@carrera)
ON DUPLICATE KEY UPDATE nombre=VALUES(nombre), contrasena=VALUES(contrasena), carrera=VALUES(carrera), estado='activo';

-- Alumnos (matrículas 2639001 a 2639004)
INSERT INTO usuarios (matricula,nombre,rol,estado,contrasena,carrera,grupo,semestre) VALUES
('2639001','Valeria Montserrat Ortiz Salazar','alumno','activo',@pass,@carrera,'1',3),
('2639002','Diego Armando Ibarra Reyes','alumno','activo',@pass,@carrera,'1',3),
('2639003','Ximena Guadalupe Cortés Villarreal','alumno','activo',@pass,@carrera,'1',5),
('2639004','Luis Fernando Mendoza Aguilar','alumno','activo',@pass,@carrera,'1',5)
ON DUPLICATE KEY UPDATE nombre=VALUES(nombre), contrasena=VALUES(contrasena), carrera=VALUES(carrera), grupo='1', semestre=VALUES(semestre), estado='activo';

-- Caja del aula A215 (el grupo 3-1 usa la caja ESP32-A214 y el 5-1 esta)
INSERT INTO dispositivos (device_id,nombre,aula,password,estado) SELECT 'ESP32-A215','Caja A215','A215','12345','activo' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM dispositivos WHERE device_id='ESP32-A215' OR aula='A215');

-- Se limpian las clases demo anteriores para poder repetir la importación
DELETE FROM asistencias WHERE clase_id IN (SELECT id FROM clases WHERE codigo_materia REGEXP '^0[35]0[1-7]$' AND aula IN ('A214','A215'));
DELETE FROM calendario_academico WHERE clase_id IN (SELECT id FROM clases WHERE codigo_materia REGEXP '^0[35]0[1-7]$' AND aula IN ('A214','A215'));
DELETE FROM mensajes WHERE para_id BETWEEN '2639001' AND '2639004' OR (para_id = '23001' AND de_id = '123456');
DELETE FROM clases WHERE codigo_materia REGEXP '^0[35]0[1-7]$' AND aula IN ('A214','A215');

-- Cuatrimestre 3, grupo 3-1, aula A214 (clases de lunes a viernes en todas las horas; la caja ESP32-A214 pasa lista a la materia que toca)
INSERT INTO clases (codigo_materia,nombre_materia,docente_id,dia_semana,hora_inicio,hora_fin,aula,carrera,grupo,semestre) VALUES
('0301',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=1),'2638001','lunes','07:00:00','07:54:59','A214',@carrera,'1',3),
('0305',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=5),'2638005','lunes','07:55:00','08:49:59','A214',@carrera,'1',3),
('0302',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=2),'2638002','lunes','08:50:00','09:44:59','A214',@carrera,'1',3),
('0303',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=3),'2638003','lunes','09:45:00','10:39:59','A214',@carrera,'1',3),
('0301',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=1),'2638001','lunes','11:10:00','12:04:59','A214',@carrera,'1',3),
('0305',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=5),'2638005','lunes','12:05:00','12:59:59','A214',@carrera,'1',3),
('0304',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=4),'2638004','lunes','13:00:00','13:54:59','A214',@carrera,'1',3),
('0306',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=6),'2638006','lunes','14:00:00','14:54:59','A214',@carrera,'1',3),
('0307',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=7),'2638007','lunes','14:55:00','15:49:59','A214',@carrera,'1',3),
('0305',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=5),'2638005','lunes','15:50:00','16:44:59','A214',@carrera,'1',3),
('0303',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=3),'2638003','martes','07:00:00','07:54:59','A214',@carrera,'1',3),
('0301',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=1),'2638001','martes','07:55:00','08:49:59','A214',@carrera,'1',3),
('0305',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=5),'2638005','martes','08:50:00','09:44:59','A214',@carrera,'1',3),
('0304',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=4),'2638004','martes','09:45:00','10:39:59','A214',@carrera,'1',3),
('0306',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=6),'2638006','martes','11:10:00','12:04:59','A214',@carrera,'1',3),
('0307',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=7),'2638007','martes','12:05:00','12:59:59','A214',@carrera,'1',3),
('0305',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=5),'2638005','martes','13:00:00','13:54:59','A214',@carrera,'1',3),
('0301',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=1),'2638001','martes','14:00:00','14:54:59','A214',@carrera,'1',3),
('0305',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=5),'2638005','martes','14:55:00','15:49:59','A214',@carrera,'1',3),
('0302',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=2),'2638002','martes','15:50:00','16:44:59','A214',@carrera,'1',3),
('0304',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=4),'2638004','miercoles','07:00:00','07:54:59','A214',@carrera,'1',3),
('0306',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=6),'2638006','miercoles','07:55:00','08:49:59','A214',@carrera,'1',3),
('0307',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=7),'2638007','miercoles','08:50:00','09:44:59','A214',@carrera,'1',3),
('0305',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=5),'2638005','miercoles','09:45:00','10:39:59','A214',@carrera,'1',3),
('0301',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=1),'2638001','miercoles','11:10:00','12:04:59','A214',@carrera,'1',3),
('0305',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=5),'2638005','miercoles','12:05:00','12:59:59','A214',@carrera,'1',3),
('0302',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=2),'2638002','miercoles','13:00:00','13:54:59','A214',@carrera,'1',3),
('0303',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=3),'2638003','miercoles','14:00:00','14:54:59','A214',@carrera,'1',3),
('0301',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=1),'2638001','miercoles','14:55:00','15:49:59','A214',@carrera,'1',3),
('0305',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=5),'2638005','miercoles','15:50:00','16:44:59','A214',@carrera,'1',3),
('0305',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=5),'2638005','jueves','07:00:00','07:54:59','A214',@carrera,'1',3),
('0301',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=1),'2638001','jueves','07:55:00','08:49:59','A214',@carrera,'1',3),
('0305',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=5),'2638005','jueves','08:50:00','09:44:59','A214',@carrera,'1',3),
('0302',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=2),'2638002','jueves','09:45:00','10:39:59','A214',@carrera,'1',3),
('0303',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=3),'2638003','jueves','11:10:00','12:04:59','A214',@carrera,'1',3),
('0301',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=1),'2638001','jueves','12:05:00','12:59:59','A214',@carrera,'1',3),
('0305',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=5),'2638005','jueves','13:00:00','13:54:59','A214',@carrera,'1',3),
('0304',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=4),'2638004','jueves','14:00:00','14:54:59','A214',@carrera,'1',3),
('0306',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=6),'2638006','jueves','14:55:00','15:49:59','A214',@carrera,'1',3),
('0307',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=7),'2638007','jueves','15:50:00','16:44:59','A214',@carrera,'1',3),
('0302',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=2),'2638002','viernes','07:00:00','07:54:59','A214',@carrera,'1',3),
('0303',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=3),'2638003','viernes','07:55:00','08:49:59','A214',@carrera,'1',3),
('0301',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=1),'2638001','viernes','08:50:00','09:44:59','A214',@carrera,'1',3),
('0305',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=5),'2638005','viernes','09:45:00','10:39:59','A214',@carrera,'1',3),
('0304',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=4),'2638004','viernes','11:10:00','12:04:59','A214',@carrera,'1',3),
('0306',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=6),'2638006','viernes','12:05:00','12:59:59','A214',@carrera,'1',3),
('0307',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=7),'2638007','viernes','13:00:00','13:54:59','A214',@carrera,'1',3),
('0305',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=5),'2638005','viernes','14:00:00','14:54:59','A214',@carrera,'1',3),
('0301',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=1),'2638001','viernes','14:55:00','15:49:59','A214',@carrera,'1',3),
('0305',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=3 AND orden=5),'2638005','viernes','15:50:00','16:44:59','A214',@carrera,'1',3);

-- Cuatrimestre 5, grupo 5-1, aula A215
INSERT INTO clases (codigo_materia,nombre_materia,docente_id,dia_semana,hora_inicio,hora_fin,aula,carrera,grupo,semestre) VALUES
('0501',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=5 AND orden=1),'2638008','lunes','07:00:00','07:54:59','A215',@carrera,'1',5),
('0501',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=5 AND orden=1),'2638008','miercoles','07:00:00','07:54:59','A215',@carrera,'1',5),
('0503',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=5 AND orden=3),'2638009','lunes','07:55:00','09:44:59','A215',@carrera,'1',5),
('0503',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=5 AND orden=3),'2638009','miercoles','07:55:00','09:44:59','A215',@carrera,'1',5),
('0505',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=5 AND orden=5),'2638010','lunes','11:10:00','12:59:59','A215',@carrera,'1',5),
('0505',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=5 AND orden=5),'2638010','miercoles','11:10:00','12:59:59','A215',@carrera,'1',5),
('0502',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=5 AND orden=2),'2638011','martes','07:00:00','08:49:59','A215',@carrera,'1',5),
('0502',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=5 AND orden=2),'2638011','jueves','07:00:00','08:49:59','A215',@carrera,'1',5),
('0504',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=5 AND orden=4),'2638012','martes','08:50:00','09:44:59','A215',@carrera,'1',5),
('0504',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=5 AND orden=4),'2638012','jueves','08:50:00','09:44:59','A215',@carrera,'1',5),
('0506',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=5 AND orden=6),'2638013','martes','11:10:00','12:59:59','A215',@carrera,'1',5),
('0506',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=5 AND orden=6),'2638013','jueves','11:10:00','12:59:59','A215',@carrera,'1',5),
('0507',(SELECT materia FROM plan_estudios WHERE carrera_id=2 AND cuatrimestre=5 AND orden=7),'2638014','viernes','07:00:00','09:44:59','A215',@carrera,'1',5);

-- Docente Dayra (matrícula 123456): imparte Inglés III y Bases de Datos del grupo 3-1
-- (en horas distintas, incluido Bases de Datos los viernes de 14:00 a 14:54). Si no existe se crea con contraseña dayra123.
INSERT INTO usuarios (matricula,nombre,rol,estado,contrasena,carrera) VALUES
('123456','Dayra','docente','activo','$2y$10$TDIMDjY9IDoKQ1Kx20HIH.vFK4.5VnaLMFhKiR0zd4.7sflkJjyAC',@carrera)
ON DUPLICATE KEY UPDATE carrera=@carrera, estado='activo';
UPDATE clases SET docente_id='123456' WHERE codigo_materia IN ('0301','0305') AND aula='A214';

-- Alumno Carlos (matrícula 23001): queda en el grupo 3-1 de ITIID. Si no existe se crea con contraseña carlos123.
INSERT INTO usuarios (matricula,nombre,rol,estado,contrasena,carrera,grupo,semestre) VALUES
('23001','Carlos','alumno','activo','$2y$10$x1bSl2oOSGygH9c2k7u6z..uNR318ArtIYMiRw0XVfynh9cgAHxFi',@carrera,'1',3)
ON DUPLICATE KEY UPDATE carrera=@carrera, grupo='1', semestre=3, estado='activo';

-- Cada alumno queda inscrito en todas las clases de su grupo
INSERT INTO inscripciones (clase_id, alumno_id)
SELECT c.id, u.matricula FROM clases c JOIN usuarios u ON u.rol='alumno' AND u.carrera=c.carrera AND u.grupo=c.grupo AND u.semestre=c.semestre
WHERE c.codigo_materia REGEXP '^0[35]0[1-7]$' AND c.aula IN ('A214','A215')
  AND NOT EXISTS (SELECT 1 FROM inscripciones i WHERE i.clase_id=c.id AND i.alumno_id=u.matricula);

-- Correo = matrícula@upv.edu.mx para los usuarios de estos grupos
UPDATE usuarios SET correo = CONCAT(LOWER(matricula), '@upv.edu.mx')
WHERE matricula IN ('23001','123456') OR matricula BETWEEN '2638001' AND '2639004';

-- Registros de asistencia de las últimos 10 días (al menos 5 días de clases) para que
-- el docente y los alumnos vean información. Se generan solo dentro del periodo del cuatrimestre.
DROP TEMPORARY TABLE IF EXISTS _slots;
CREATE TEMPORARY TABLE _slots (ini CHAR(5), fin CHAR(5));
INSERT INTO _slots VALUES ('07:00','07:54'),('07:55','08:49'),('08:50','09:44'),('09:45','10:39'),
 ('11:10','12:04'),('12:05','12:59'),('13:00','13:54'),('14:00','14:54'),('14:55','15:49'),('15:50','16:44');
DROP TEMPORARY TABLE IF EXISTS _dias;
CREATE TEMPORARY TABLE _dias (f DATE);
INSERT INTO _dias SELECT CURDATE() - INTERVAL n DAY FROM
 (SELECT a.i + b.i * 10 + 1 AS n FROM (SELECT 0 i UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) a,
  (SELECT 0 i UNION SELECT 1 UNION SELECT 2) b) t WHERE n <= 10;
DROP TEMPORARY TABLE IF EXISTS _part;
CREATE TEMPORARY TABLE _part (clase_id INT, usuario_id VARCHAR(50), es_docente TINYINT);
INSERT INTO _part SELECT i.clase_id, i.alumno_id, 0 FROM inscripciones i JOIN clases c ON c.id = i.clase_id
 WHERE c.codigo_materia REGEXP '^0[35]0[1-7]$' AND c.aula IN ('A214','A215');
INSERT INTO _part SELECT c.id, c.docente_id, 1 FROM clases c WHERE c.codigo_materia REGEXP '^0[35]0[1-7]$' AND c.aula IN ('A214','A215');

INSERT INTO asistencias (usuario_id, clase_id, fecha, hora, bloque, tipo, estado, dispositivo_id)
SELECT y.usuario_id, y.clase_id, y.f,
       CASE WHEN y.rr = 0 THEN TIME(CONCAT(y.fin, ':59'))
            WHEN y.rr <= 3 THEN TIME(CONCAT(y.ini, ':00')) + INTERVAL (11 + y.rr) MINUTE
            WHEN y.rr = 4 THEN TIME(CONCAT(y.ini, ':00'))
            ELSE TIME(CONCAT(y.ini, ':00')) + INTERVAL (y.rr MOD 5) MINUTE END,
       y.bloque,
       CASE WHEN y.rr = 0 THEN 'MATRICULA_VERIFICADA' WHEN y.rr = 4 THEN 'AUTORIZADO_DOCENTE' ELSE 'RFID_VERIFICADO' END,
       CASE WHEN y.rr = 0 THEN 'falta' WHEN y.rr <= 3 THEN 'retardo' WHEN y.rr = 4 THEN 'justificado' ELSE 'presente' END,
       IF(y.rr IN (0, 4), NULL, y.disp)
FROM (
  SELECT p.usuario_id, c.id AS clase_id, d.f, s.ini, s.fin, dv.device_id AS disp,
         (SELECT COUNT(*) FROM _slots s2 WHERE s2.ini >= LEFT(c.hora_inicio,5) AND s2.ini < s.ini) AS bloque,
         CRC32(CONCAT(p.usuario_id, d.f, s.ini, p.clase_id)) MOD 24 AS rr
  FROM clases c
  JOIN _part p ON p.clase_id = c.id
  JOIN _dias d ON ELT(WEEKDAY(d.f) + 1,'lunes','martes','miercoles','jueves','viernes','sabado','domingo') = c.dia_semana
  JOIN _slots s ON s.ini >= LEFT(c.hora_inicio,5) AND s.fin <= LEFT(c.hora_fin,5)
  LEFT JOIN dispositivos dv ON dv.aula = c.aula
  WHERE d.f <= CURDATE()
) y;
DROP TEMPORARY TABLE IF EXISTS _slots;
DROP TEMPORARY TABLE IF EXISTS _dias;
DROP TEMPORARY TABLE IF EXISTS _part;

-- =========================================================================
-- Casos variados para que el historial y los paneles muestren de todo
-- =========================================================================
-- a) Distintas formas de registro: tarjeta, matrícula tecleada y autorizado por el docente
UPDATE asistencias a JOIN clases c ON c.id = a.clase_id
SET a.tipo = 'MATRICULA_VERIFICADA'
WHERE c.codigo_materia REGEXP '^0[35]0[1-7]$' AND c.aula IN ('A214','A215')
  AND a.estado IN ('presente','retardo') AND MOD(CRC32(a.id), 7) = 0;
UPDATE asistencias a JOIN clases c ON c.id = a.clase_id JOIN usuarios u ON u.matricula = a.usuario_id AND u.rol = 'alumno'
SET a.tipo = 'AUTORIZADO_DOCENTE', a.docente_autorizo_id = c.docente_id
WHERE c.codigo_materia REGEXP '^0[35]0[1-7]$' AND c.aula IN ('A214','A215')
  AND a.estado IN ('presente','retardo') AND MOD(CRC32(a.id), 11) = 1;

-- b) Un día inhábil (lunes de esta semana) en Inglés III del grupo 3-1: no cuenta para nadie
INSERT INTO dias_inhabiles (clase_id, fecha, motivo, marcado_por)
SELECT c.id, DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), 'Suspensión de clases', c.docente_id
FROM clases c WHERE c.codigo_materia = '0301' AND c.aula = 'A214' AND c.dia_semana = 'lunes';
DELETE a FROM asistencias a JOIN dias_inhabiles d ON d.clase_id = a.clase_id AND d.fecha = a.fecha AND a.estado = 'falta';

-- c) Reportes de inasistencia en distintos estados (aceptado, pendiente y rechazado)
INSERT INTO justificantes (alumno_id, clase_id, fecha, motivo, unidad, tipo_reporte, causa, estado, comentario_docente, resuelto_por, resuelto_en)
SELECT g.usuario_id, g.clase_id, g.fecha,
       ELT(1 + MOD(CRC32(CONCAT(g.usuario_id, g.fecha)), 4), 'Cita médica con constancia del doctor', 'Asunto familiar urgente que no pude evitar', 'Problema de transporte en la ruta hacia la universidad', 'Trámite escolar en control escolar durante la clase'),
       -- Unidad siempre entre 1 y NUM_U (aunque la fecha quede fuera del periodo activo)
       1 + GREATEST(0, LEAST(NUM_U - 1, COALESCE(FLOOR(DATEDIFF(g.fecha, (SELECT fecha_inicio FROM periodos WHERE activo = 1 ORDER BY id DESC LIMIT 1)) /
           NULLIF(DATEDIFF((SELECT fecha_fin FROM periodos WHERE activo = 1 ORDER BY id DESC LIMIT 1), (SELECT fecha_inicio FROM periodos WHERE activo = 1 ORDER BY id DESC LIMIT 1)) / NUM_U, 0)), 0))),
       'inasistencia',
       ELT(1 + MOD(CRC32(CONCAT(g.usuario_id, g.fecha)), 4), 'medica', 'familiar', 'transporte', 'tramite'),
       g.est,
       IF(g.est = 'rechazado', 'No se adjuntó comprobante. Preséntalo en la siguiente clase.', NULL),
       IF(g.est = 'pendiente', NULL, g.docente_id),
       IF(g.est = 'pendiente', NULL, TIMESTAMP(DATE_ADD(g.fecha, INTERVAL 1 DAY), '10:00:00'))
FROM (
  SELECT a.usuario_id, a.clase_id, a.fecha, c.docente_id, 3 AS NUM_U,
         CASE WHEN MAX(a.estado = 'justificado') = 1 THEN 'aceptado'
              WHEN MOD(CRC32(CONCAT(a.usuario_id, a.fecha)), 3) = 0 THEN 'pendiente'
              ELSE 'rechazado' END AS est
  FROM asistencias a
  JOIN clases c ON c.id = a.clase_id
  JOIN usuarios u ON u.matricula = a.usuario_id AND u.rol = 'alumno'
  WHERE c.codigo_materia REGEXP '^0[35]0[1-7]$' AND c.aula IN ('A214','A215')
    AND a.estado IN ('falta','justificado')
  GROUP BY a.usuario_id, a.clase_id, a.fecha, c.docente_id
  HAVING MAX(a.estado = 'justificado') = 1 OR MOD(CRC32(CONCAT(a.usuario_id, a.fecha, 'r')), 2) = 0
) g;

-- d) Calendario académico de Dayra (fechas ya cerradas y próximas)
INSERT INTO calendario_academico (docente_id, clase_id, unidad, evento, fecha_limite)
SELECT docente_id, MIN(id), 1, 'Subir calificaciones de la unidad 1', DATE_SUB(CURDATE(), INTERVAL 20 DAY) FROM clases WHERE codigo_materia = '0301' AND aula = 'A214' GROUP BY docente_id
UNION ALL SELECT docente_id, MIN(id), 2, 'Cierre de calificaciones de la unidad 2', DATE_ADD(CURDATE(), INTERVAL 14 DAY) FROM clases WHERE codigo_materia = '0301' AND aula = 'A214' GROUP BY docente_id
UNION ALL SELECT docente_id, MIN(id), 1, 'Entrega de proyecto de base de datos', DATE_SUB(CURDATE(), INTERVAL 6 DAY) FROM clases WHERE codigo_materia = '0305' AND aula = 'A214' GROUP BY docente_id
UNION ALL SELECT docente_id, MIN(id), 2, 'Examen de la unidad 2', DATE_ADD(CURDATE(), INTERVAL 30 DAY) FROM clases WHERE codigo_materia = '0305' AND aula = 'A214' GROUP BY docente_id;

-- e) Mensajes de la docente Dayra a sus alumnos
INSERT INTO mensajes (de_id, para_id, cuerpo, leido) VALUES
('123456', '23001', 'Hola Carlos, llevas varias inasistencias en Inglés III. Por favor acércate conmigo.', 0),
('123456', '2639001', 'Valeria, recuerda entregar tu justificante de la semana pasada.', 1),
('123456', '2639002', 'Diego, el examen de Bases de Datos será el próximo mes. Prepárate.', 0);
