-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Servidor: localhost
-- Tiempo de generación: 30-10-2026 a las 15:07:07
-- Versión del servidor: 10.4.32-MariaDB
-- Versión de PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `esp32_attendance`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `asistencias`
--

CREATE TABLE `asistencias` (
  `id` int(11) NOT NULL,
  `usuario_id` varchar(50) NOT NULL,
  `clase_id` int(11) DEFAULT NULL,
  `fecha` date NOT NULL,
  `hora` time NOT NULL,
  `bloque` tinyint(4) NOT NULL DEFAULT 0,
  `tipo` enum('RFID_VERIFICADO','MATRICULA_VERIFICADA','AUTORIZADO_DOCENTE') NOT NULL,
  `estado` enum('presente','retardo','falta','justificado') DEFAULT 'presente',
  `docente_autorizo_id` varchar(50) DEFAULT NULL,
  `dispositivo_id` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `asistencias`
--

INSERT INTO `asistencias` (`id`, `usuario_id`, `clase_id`, `fecha`, `hora`, `tipo`, `estado`, `docente_autorizo_id`, `dispositivo_id`) VALUES
(1, '2330018', NULL, '2026-07-09', '10:14:25', 'RFID_VERIFICADO', 'presente', NULL, NULL),
(2, '2330018', 2, '2026-09-08', '07:54:00', 'MATRICULA_VERIFICADA', 'falta', NULL, NULL),
(3, '2330319', 2, '2026-09-08', '07:54:00', 'MATRICULA_VERIFICADA', 'falta', NULL, NULL),
(4, '2330018', 5, '2026-10-16', '08:49:00', 'MATRICULA_VERIFICADA', 'falta', NULL, NULL),
(5, '2330319', 5, '2026-10-16', '08:49:00', 'MATRICULA_VERIFICADA', 'falta', NULL, NULL),
(6, '2430257', NULL, '2026-10-16', '11:31:48', 'MATRICULA_VERIFICADA', 'presente', NULL, 'ESP32-A214');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `clases`
--

CREATE TABLE `clases` (
  `id` int(11) NOT NULL,
  `codigo_materia` varchar(10) NOT NULL DEFAULT '0000',
  `nombre_materia` varchar(100) NOT NULL,
  `docente_id` varchar(50) NOT NULL,
  `dia_semana` enum('lunes','martes','miercoles','jueves','viernes','sabado') NOT NULL,
  `hora_inicio` time NOT NULL,
  `hora_fin` time NOT NULL,
  `aula` varchar(50) DEFAULT NULL,
  `carrera` varchar(100) DEFAULT NULL,
  `grupo` varchar(20) DEFAULT NULL,
  `semestre` int(11) DEFAULT NULL,
  `total_sesiones` int(11) DEFAULT 0,
  `limite_faltas` int(11) DEFAULT 3
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `clases`
--

INSERT INTO `clases` (`id`, `codigo_materia`, `nombre_materia`, `docente_id`, `dia_semana`, `hora_inicio`, `hora_fin`, `aula`, `carrera`, `grupo`, `semestre`, `total_sesiones`, `limite_faltas`) VALUES
(1, '0005', 'Sistemas Inteligentes', '2330319', 'lunes', '07:00:00', '07:54:00', 'A214', 'Ingeniería en Tecnologías de la Información e Innovación Digital', '1', 9, 0, 3),
(2, '0001', 'Sistemas Inteligentes', '2330319', 'martes', '07:00:00', '07:54:00', 'A214', 'Ingeniería en Tecnologías de la Información e Innovación Digital', '1', 9, 0, 3),
(3, '0002', 'Sistemas Inteligentes', '2330319', 'jueves', '07:00:00', '07:54:00', 'A214', 'Ingeniería en Tecnologías de la Información e Innovación Digital', '1', 9, 0, 3),
(4, '0003', 'Sistemas Inteligentes', '2330319', 'miercoles', '07:00:00', '07:54:00', 'A214', 'Ingeniería en Tecnologías de la Información e Innovación Digital', '1', 9, 0, 3),
(5, '0004', 'Sistemas Inteligentes', '2330319', 'viernes', '07:00:00', '08:49:00', 'A214', 'Ingeniería en Tecnologías de la Información e Innovación Digital', '1', 9, 0, 3);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `codigos_verificacion`
--

CREATE TABLE `codigos_verificacion` (
  `id` int(11) NOT NULL,
  `usuario_id` varchar(50) NOT NULL,
  `codigo` varchar(10) NOT NULL,
  `tipo_flujo` enum('RFID','MATRICULA') NOT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  `expira_en` timestamp NOT NULL DEFAULT '0000-00-00 00:00:00',
  `intentos` int(11) DEFAULT 0,
  `estado` enum('pendiente','verificado','expirado') DEFAULT 'pendiente'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `codigos_verificacion`
--

INSERT INTO `codigos_verificacion` (`id`, `usuario_id`, `codigo`, `tipo_flujo`, `creado_en`, `expira_en`, `intentos`, `estado`) VALUES
(1, '2330018', '7508', 'MATRICULA', '2026-07-09 13:54:02', '2026-07-09 13:59:02', 0, 'expirado'),
(2, '2330018', '7731', 'MATRICULA', '2026-07-09 13:57:43', '2026-07-09 14:02:43', 1, 'expirado'),
(3, '2330018', '1484', 'MATRICULA', '2026-07-09 15:31:00', '2026-07-09 15:36:00', 0, 'expirado'),
(4, '2330018', '2340', 'MATRICULA', '2026-07-09 15:52:20', '2026-07-09 15:57:20', 0, 'expirado'),
(5, '2330018', '4071', 'RFID', '2026-07-09 15:53:11', '2026-07-09 15:58:11', 0, 'expirado'),
(6, '2330018', '7594', 'RFID', '2026-07-09 15:56:57', '2026-07-09 16:01:57', 0, 'expirado'),
(7, '2330018', '5408', 'RFID', '2026-07-09 16:01:52', '2026-07-09 16:06:52', 0, 'expirado'),
(8, '2330018', '0543', 'RFID', '2026-07-09 16:02:45', '2026-07-09 16:07:45', 0, 'expirado'),
(9, '2330018', '5220', 'RFID', '2026-07-09 16:02:55', '2026-07-09 16:07:55', 0, 'expirado'),
(10, '2330018', '0798', 'RFID', '2026-07-09 16:04:01', '2026-07-09 16:09:01', 0, 'expirado'),
(11, '2330018', '6487', 'RFID', '2026-07-09 16:05:21', '2026-07-09 16:10:21', 0, 'expirado'),
(12, '2330018', '8402', 'RFID', '2026-07-09 16:06:41', '2026-07-09 16:11:41', 0, 'expirado'),
(13, '2330018', '0945', 'RFID', '2026-07-09 16:13:48', '2026-07-09 16:18:48', 0, 'verificado'),
(14, '2330018', '2193', 'RFID', '2026-07-09 16:16:55', '2026-07-09 16:21:55', 0, 'expirado'),
(15, '2330018', '9418', 'MATRICULA', '2026-10-16 16:41:29', '2026-10-16 16:46:29', 0, 'expirado'),
(16, '2430257', '5625', 'MATRICULA', '2026-10-16 17:00:51', '2026-10-16 17:05:51', 0, 'expirado'),
(17, '2430257', '5885', 'MATRICULA', '2026-10-16 17:03:24', '2026-10-16 17:08:24', 0, 'expirado'),
(18, '2430257', '9794', 'MATRICULA', '2026-10-16 17:04:19', '2026-10-16 17:09:19', 0, 'expirado'),
(19, '2430257', '7440', 'MATRICULA', '2026-10-16 17:10:17', '2026-10-16 17:15:17', 0, 'expirado'),
(20, '2330018', '5808', 'MATRICULA', '2026-10-16 17:11:52', '2026-10-16 17:16:52', 0, 'pendiente'),
(21, '2430257', '1964', 'MATRICULA', '2026-10-16 17:12:54', '2026-10-16 17:17:54', 0, 'expirado'),
(22, '2430257', '1199', 'MATRICULA', '2026-10-16 17:21:58', '2026-10-16 17:26:58', 0, 'expirado'),
(23, '2430257', '2609', 'MATRICULA', '2026-10-16 17:31:35', '2026-10-16 17:36:35', 0, 'verificado');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `dispositivos`
--

CREATE TABLE `dispositivos` (
  `id` int(11) NOT NULL,
  `device_id` varchar(50) NOT NULL COMMENT 'Identificador único grabado en el firmware',
  `nombre` varchar(100) DEFAULT NULL,
  `aula` varchar(50) DEFAULT NULL,
  `password` varchar(10) DEFAULT NULL,
  `estado` enum('activo','inactivo') NOT NULL DEFAULT 'activo',
  `ultima_conexion` timestamp NULL DEFAULT NULL,
  `ultima_ip` varchar(45) DEFAULT NULL,
  `total_lecturas` int(11) NOT NULL DEFAULT 0,
  `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `dispositivos`
--

INSERT INTO `dispositivos` (`id`, `device_id`, `nombre`, `aula`, `password`, `estado`, `ultima_conexion`, `ultima_ip`, `total_lecturas`, `fecha_registro`) VALUES
(1, 'ESP32-A214', 'Caja principal', 'A214', NULL, 'activo', '2026-10-16 17:31:59', '192.168.1.90', 522, '2026-09-08 13:49:48');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `enrolamientos_rfid`
--

CREATE TABLE `enrolamientos_rfid` (
  `id` int(11) NOT NULL,
  `matricula` varchar(50) NOT NULL COMMENT 'Usuario al que se le asignará la tarjeta',
  `solicitado_por` varchar(50) DEFAULT NULL COMMENT 'Admin o docente que autorizó',
  `origen` enum('web','caja') NOT NULL DEFAULT 'web',
  `device_id` varchar(50) DEFAULT NULL COMMENT 'Caja que debe leer la tarjeta (NULL = cualquiera)',
  `uid` varchar(50) DEFAULT NULL COMMENT 'UID leído al completarse',
  `estado` enum('pendiente','completado','cancelado','expirado') NOT NULL DEFAULT 'pendiente',
  `mensaje` varchar(150) DEFAULT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  `expira_en` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `inscripciones`
--

CREATE TABLE `inscripciones` (
  `id` int(11) NOT NULL,
  `clase_id` int(11) NOT NULL,
  `alumno_id` varchar(50) NOT NULL,
  `fecha_inscripcion` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `inscripciones`
--

INSERT INTO `inscripciones` (`id`, `clase_id`, `alumno_id`, `fecha_inscripcion`) VALUES
(1, 1, '2330018', '2026-09-08 13:49:48'),
(2, 2, '2330018', '2026-09-08 13:49:48'),
(3, 3, '2330018', '2026-09-08 13:49:48'),
(4, 4, '2330018', '2026-09-08 13:49:48'),
(5, 5, '2330018', '2026-09-08 13:49:48');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `usuarios`
--

CREATE TABLE `usuarios` (
  `matricula` varchar(50) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `rol` enum('alumno','docente','administrativo') NOT NULL DEFAULT 'alumno',
  `estado` enum('activo','inactivo') NOT NULL DEFAULT 'activo',
  `tarjeta_rfid` varchar(50) DEFAULT NULL,
  `contrasena` varchar(255) NOT NULL,
  `correo` varchar(100) DEFAULT NULL,
  `carrera` varchar(100) DEFAULT NULL,
  `grupo` varchar(20) DEFAULT NULL,
  `semestre` int(11) DEFAULT NULL,
  `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `usuarios`
--

INSERT INTO `usuarios` (`matricula`, `nombre`, `rol`, `estado`, `tarjeta_rfid`, `contrasena`, `correo`, `carrera`, `grupo`, `semestre`, `fecha_creacion`) VALUES
('2330018', 'Veyra Gutierrez', 'alumno', 'activo', 'B144B71D', '$2y$10$Dhs33ghW9XZqByn7WFpxlegVKDspjaCthFAiCfYJrROkFtA3aKwj6', '2330018@upv.edu.mx', 'Ingeniería en Tecnologías de la Información e Innovación Digital', '1', 9, '2026-07-09 13:45:13'),
('2330319', 'Ingridh Gracia', 'docente', 'activo', 'B144B71A', '$2y$10$CeQnY4Vd7beYIybmaftUHO5LUkeYFkoMhsq25DBbPZe84SJ6F1l6a', '2330319@upv.edu.mx', NULL, NULL, NULL, '2026-07-09 15:26:20'),
('2430257', 'Angel Enciso', 'alumno', 'activo', '2430257@UPV.EDU.MX', '$2y$10$nfuS3HjBXhvkhAIYC1Vrl.wy6laJClgCnIzIPo0opah70RQ76g92K', '2430257@upv.edu.mx', 'Ingenieria en Tecnologias de la Informacion E Innovacion Digital', '1', 6, '2026-10-16 17:00:08'),
('ADMIN01', 'Administrador General', 'administrativo', 'activo', NULL, '$2y$10$fLN/3wXESQ8VtiK6sSmRU.ZtcAfQdCHjkpFcqbBcL6kLMpl.mTlOS', 'admin@sistema.com', NULL, NULL, NULL, '2026-07-09 11:06:21');

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `asistencias`
--
ALTER TABLE `asistencias`
  ADD PRIMARY KEY (`id`),
  ADD KEY `usuario_id` (`usuario_id`),
  ADD KEY `clase_id` (`clase_id`),
  ADD KEY `docente_autorizo_id` (`docente_autorizo_id`),
  ADD KEY `dispositivo_id` (`dispositivo_id`);

--
-- Indices de la tabla `clases`
--
ALTER TABLE `clases`
  ADD PRIMARY KEY (`id`),
  ADD KEY `docente_id` (`docente_id`);

--
-- Indices de la tabla `codigos_verificacion`
--
ALTER TABLE `codigos_verificacion`
  ADD PRIMARY KEY (`id`),
  ADD KEY `usuario_id` (`usuario_id`);

--
-- Indices de la tabla `dispositivos`
--
ALTER TABLE `dispositivos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `device_id` (`device_id`),
  ADD UNIQUE KEY `uniq_aula` (`aula`);

--
-- Indices de la tabla `enrolamientos_rfid`
--
ALTER TABLE `enrolamientos_rfid`
  ADD PRIMARY KEY (`id`),
  ADD KEY `matricula` (`matricula`),
  ADD KEY `estado` (`estado`);

--
-- Indices de la tabla `inscripciones`
--
ALTER TABLE `inscripciones`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `clase_alumno` (`clase_id`,`alumno_id`),
  ADD KEY `alumno_id` (`alumno_id`);

--
-- Indices de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  ADD PRIMARY KEY (`matricula`),
  ADD UNIQUE KEY `tarjeta_rfid` (`tarjeta_rfid`),
  ADD UNIQUE KEY `correo` (`correo`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `asistencias`
--
ALTER TABLE `asistencias`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT de la tabla `clases`
--
ALTER TABLE `clases`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT de la tabla `codigos_verificacion`
--
ALTER TABLE `codigos_verificacion`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=24;

--
-- AUTO_INCREMENT de la tabla `dispositivos`
--
ALTER TABLE `dispositivos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT de la tabla `enrolamientos_rfid`
--
ALTER TABLE `enrolamientos_rfid`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `inscripciones`
--
ALTER TABLE `inscripciones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `asistencias`
--
ALTER TABLE `asistencias`
  ADD CONSTRAINT `asistencias_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`matricula`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `asistencias_ibfk_2` FOREIGN KEY (`clase_id`) REFERENCES `clases` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `asistencias_ibfk_3` FOREIGN KEY (`docente_autorizo_id`) REFERENCES `usuarios` (`matricula`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `asistencias_ibfk_4` FOREIGN KEY (`dispositivo_id`) REFERENCES `dispositivos` (`device_id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Filtros para la tabla `clases`
--
ALTER TABLE `clases`
  ADD CONSTRAINT `clases_ibfk_1` FOREIGN KEY (`docente_id`) REFERENCES `usuarios` (`matricula`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Filtros para la tabla `codigos_verificacion`
--
ALTER TABLE `codigos_verificacion`
  ADD CONSTRAINT `codigos_verificacion_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`matricula`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Filtros para la tabla `enrolamientos_rfid`
--
ALTER TABLE `enrolamientos_rfid`
  ADD CONSTRAINT `enrolamientos_ibfk_1` FOREIGN KEY (`matricula`) REFERENCES `usuarios` (`matricula`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Filtros para la tabla `inscripciones`
--
ALTER TABLE `inscripciones`
  ADD CONSTRAINT `inscripciones_ibfk_1` FOREIGN KEY (`clase_id`) REFERENCES `clases` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `inscripciones_ibfk_2` FOREIGN KEY (`alumno_id`) REFERENCES `usuarios` (`matricula`) ON DELETE CASCADE ON UPDATE CASCADE;
--
-- Justificantes de inasistencia y días inhábiles (agregados después del esquema base)
--

CREATE TABLE IF NOT EXISTS `justificantes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `alumno_id` varchar(50) NOT NULL,
  `clase_id` int(11) NOT NULL,
  `fecha` date NOT NULL COMMENT 'Día de la inasistencia que se justifica',
  `motivo` text NOT NULL,
  `unidad` tinyint(4) DEFAULT NULL COMMENT 'Unidad que declara el alumno',
  `tipo_reporte` enum('inasistencia','retardo') NOT NULL DEFAULT 'inasistencia',
  `causa` varchar(60) DEFAULT NULL,
  `archivo` varchar(255) DEFAULT NULL COMMENT 'Nombre del archivo en uploads/justificantes',
  `archivo_nombre` varchar(255) DEFAULT NULL COMMENT 'Nombre original del archivo',
  `estado` enum('pendiente','aceptado','rechazado') NOT NULL DEFAULT 'pendiente',
  `comentario_docente` varchar(500) DEFAULT NULL,
  `resuelto_por` varchar(50) DEFAULT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  `resuelto_en` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `alumno_clase_fecha` (`alumno_id`,`clase_id`,`fecha`),
  KEY `clase_id` (`clase_id`),
  KEY `estado` (`estado`),
  CONSTRAINT `justificantes_ibfk_1` FOREIGN KEY (`alumno_id`) REFERENCES `usuarios` (`matricula`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `justificantes_ibfk_2` FOREIGN KEY (`clase_id`) REFERENCES `clases` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `dias_inhabiles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clase_id` int(11) NOT NULL,
  `fecha` date NOT NULL,
  `motivo` varchar(150) DEFAULT NULL,
  `marcado_por` varchar(50) DEFAULT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `clase_fecha` (`clase_id`,`fecha`),
  CONSTRAINT `dias_inhabiles_ibfk_1` FOREIGN KEY (`clase_id`) REFERENCES `clases` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Carreras de la UPV y planes de estudio (mapas curriculares vigentes)

CREATE TABLE IF NOT EXISTS `carreras` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `clave` varchar(10) NOT NULL,
  `nombre` varchar(150) NOT NULL,
  `titulo_tsu` varchar(150) DEFAULT NULL COMMENT 'Título de Técnico Superior Universitario (primer ciclo)',
  `cuatrimestres` tinyint(4) NOT NULL DEFAULT 10,
  `tiene_plan` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 si ya se cargó su mapa curricular',
  PRIMARY KEY (`id`),
  UNIQUE KEY `clave` (`clave`),
  UNIQUE KEY `nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `plan_estudios` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `carrera_id` int(11) NOT NULL,
  `cuatrimestre` tinyint(4) NOT NULL,
  `orden` tinyint(4) NOT NULL DEFAULT 0,
  `materia` varchar(120) NOT NULL,
  `horas` smallint(6) DEFAULT NULL,
  `es_estadia` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `carrera_cuatri_materia` (`carrera_id`,`cuatrimestre`,`materia`),
  CONSTRAINT `plan_estudios_ibfk_1` FOREIGN KEY (`carrera_id`) REFERENCES `carreras` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `carreras` (`clave`,`nombre`,`titulo_tsu`,`cuatrimestres`,`tiene_plan`) VALUES
('ADM','Licenciatura en Administración',NULL,10,0),
('ITI','Ingeniería en Tecnologías de la Información e Innovación Digital','Técnico Superior Universitario en Desarrollo de Software Multiplataforma',10,1),
('LCIA','Licenciatura en Comercio Internacional y Aduanas',NULL,10,0),
('IMA','Ingeniería en Manufactura Avanzada','Técnico Superior Universitario en Procesos de Fabricación',10,1),
('ISA','Ingeniería en Sistemas Automotrices','Técnico Superior Universitario en Sistemas Automotrices',10,1);

INSERT IGNORE INTO `plan_estudios` (`carrera_id`,`cuatrimestre`,`orden`,`materia`,`horas`,`es_estadia`) VALUES
((SELECT id FROM carreras WHERE clave='ITI'),1,1,'Inglés I',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),1,2,'Desarrollo Humano y Valores',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),1,3,'Fundamentos Matemáticos',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),1,4,'Fundamentos de Redes',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),1,5,'Física',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),1,6,'Fundamentos de Programación',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),1,7,'Comunicación y Habilidades Digitales',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),2,1,'Inglés II',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),2,2,'Habilidades Socioemocionales y Manejo de Conflictos',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),2,3,'Cálculo Diferencial',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),2,4,'Conmutación y Enrutamiento de Redes',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),2,5,'Probabilidad y Estadística',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),2,6,'Programación Estructurada',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),2,7,'Sistemas Operativos',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),3,1,'Inglés III',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),3,2,'Desarrollo del Pensamiento y Toma de Decisiones',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),3,3,'Cálculo Integral',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),3,4,'Tópicos de Calidad para el Diseño de Software',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),3,5,'Bases de Datos',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),3,6,'Programación Orientada a Objetos',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),3,7,'Proyecto Integrador I',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),4,1,'Inglés IV',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),4,2,'Ética Profesional',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),4,3,'Cálculo de Varias Variables',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),4,4,'Aplicaciones Web',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),4,5,'Estructura de Datos',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),4,6,'Desarrollo de Aplicaciones Móviles',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),4,7,'Análisis y Diseño de Software',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),5,1,'Inglés V',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),5,2,'Liderazgo de Equipos de Alto Desempeño',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),5,3,'Ecuaciones Diferenciales',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),5,4,'Aplicaciones Web Orientadas a Servicios',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),5,5,'Bases de Datos Avanzadas',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),5,6,'Estándares y Métricas para el Desarrollo de Software',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),5,7,'Proyecto Integrador II',NULL,0),
((SELECT id FROM carreras WHERE clave='ITI'),6,1,'ESTADÍA',NULL,1);

INSERT IGNORE INTO `plan_estudios` (`carrera_id`,`cuatrimestre`,`orden`,`materia`,`horas`,`es_estadia`) VALUES
((SELECT id FROM carreras WHERE clave='IMA'),1,1,'Inglés I',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),1,2,'Desarrollo Humano y Valores',60,0),
((SELECT id FROM carreras WHERE clave='IMA'),1,3,'Fundamentos Matemáticos',105,0),
((SELECT id FROM carreras WHERE clave='IMA'),1,4,'Seguridad, Higiene y Medio Ambiente',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),1,5,'Química Básica',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),1,6,'Metrología',60,0),
((SELECT id FROM carreras WHERE clave='IMA'),1,7,'Comunicación y Habilidades Digitales',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),2,1,'Inglés II',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),2,2,'Habilidades Socioemocionales y Manejo de Conflictos',60,0),
((SELECT id FROM carreras WHERE clave='IMA'),2,3,'Cálculo Diferencial',90,0),
((SELECT id FROM carreras WHERE clave='IMA'),2,4,'Física',90,0),
((SELECT id FROM carreras WHERE clave='IMA'),2,5,'Estudio del Trabajo',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),2,6,'Costos de Producción',60,0),
((SELECT id FROM carreras WHERE clave='IMA'),2,7,'Probabilidad y Estadística',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),3,1,'Inglés III',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),3,2,'Desarrollo del Pensamiento y Toma de Decisiones',60,0),
((SELECT id FROM carreras WHERE clave='IMA'),3,3,'Cálculo Integral',60,0),
((SELECT id FROM carreras WHERE clave='IMA'),3,4,'Dibujo Industrial',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),3,5,'Procesos de Fabricación',105,0),
((SELECT id FROM carreras WHERE clave='IMA'),3,6,'Control de Calidad',90,0),
((SELECT id FROM carreras WHERE clave='IMA'),3,7,'Proyecto Integrador I',60,0),
((SELECT id FROM carreras WHERE clave='IMA'),4,1,'Inglés IV',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),4,2,'Ética Profesional',60,0),
((SELECT id FROM carreras WHERE clave='IMA'),4,3,'Cálculo de Varias Variables',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),4,4,'Dibujo para Ingeniería',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),4,5,'Procesos de Fabricación (Maq. y Herr.)',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),4,6,'Mantenimiento Industrial',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),4,7,'Fundamentos de Mecánica',90,0),
((SELECT id FROM carreras WHERE clave='IMA'),5,1,'Inglés V',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),5,2,'Liderazgo de Equipos de Alto Desempeño',60,0),
((SELECT id FROM carreras WHERE clave='IMA'),5,3,'Ecuaciones Diferenciales',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),5,4,'Manufactura Asistida por Computadora',90,0),
((SELECT id FROM carreras WHERE clave='IMA'),5,5,'Dimensiones y Tolerancias Geométricas',60,0),
((SELECT id FROM carreras WHERE clave='IMA'),5,6,'Electricidad y Electrónica Industrial',105,0),
((SELECT id FROM carreras WHERE clave='IMA'),5,7,'Proyecto Integrador II',60,0),
((SELECT id FROM carreras WHERE clave='IMA'),6,1,'ESTADÍA',600,1),
((SELECT id FROM carreras WHERE clave='IMA'),7,1,'Inglés VI',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),7,2,'Habilidades Gerenciales',60,0),
((SELECT id FROM carreras WHERE clave='IMA'),7,3,'Sistemas de Producción (MRP y ERP)',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),7,4,'Mecánica de Materiales',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),7,5,'Sistemas Neumáticos e Hidráulicos',105,0),
((SELECT id FROM carreras WHERE clave='IMA'),7,6,'Lógica Digital para la Manufactura',60,0),
((SELECT id FROM carreras WHERE clave='IMA'),7,7,'Ingeniería de Plástico',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),8,1,'Inglés VII',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),8,2,'Sistemas Avanzados de la Calidad',90,0),
((SELECT id FROM carreras WHERE clave='IMA'),8,3,'Administración Financiera',60,0),
((SELECT id FROM carreras WHERE clave='IMA'),8,4,'Diseño del Producto',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),8,5,'Manufactura Aditiva',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),8,6,'PLC y Redes Industriales',90,0),
((SELECT id FROM carreras WHERE clave='IMA'),8,7,'Investigación de Operaciones',60,0),
((SELECT id FROM carreras WHERE clave='IMA'),9,1,'Inglés VIII',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),9,2,'Simulación de Procesos de Manufactura',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),9,3,'Lean Six Sigma',90,0),
((SELECT id FROM carreras WHERE clave='IMA'),9,4,'Ingeniería Asistida por Computadora',75,0),
((SELECT id FROM carreras WHERE clave='IMA'),9,5,'Sistemas de Manufactura Flexible',90,0),
((SELECT id FROM carreras WHERE clave='IMA'),9,6,'Innovaciones de Manufactura',60,0),
((SELECT id FROM carreras WHERE clave='IMA'),9,7,'Proyecto Integrador III',60,0),
((SELECT id FROM carreras WHERE clave='IMA'),10,1,'ESTADÍA',600,1);

INSERT IGNORE INTO `plan_estudios` (`carrera_id`,`cuatrimestre`,`orden`,`materia`,`horas`,`es_estadia`) VALUES
((SELECT id FROM carreras WHERE clave='ISA'),1,1,'Inglés I',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),1,2,'Desarrollo Humano y Valores',60,0),
((SELECT id FROM carreras WHERE clave='ISA'),1,3,'Fundamentos Matemáticos',105,0),
((SELECT id FROM carreras WHERE clave='ISA'),1,4,'Metrología',60,0),
((SELECT id FROM carreras WHERE clave='ISA'),1,5,'Física',90,0),
((SELECT id FROM carreras WHERE clave='ISA'),1,6,'Materiales Automotrices',60,0),
((SELECT id FROM carreras WHERE clave='ISA'),1,7,'Comunicación y Habilidades Digitales',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),2,1,'Inglés II',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),2,2,'Habilidades Socioemocionales y Manejo de Conflictos',60,0),
((SELECT id FROM carreras WHERE clave='ISA'),2,3,'Cálculo Diferencial',90,0),
((SELECT id FROM carreras WHERE clave='ISA'),2,4,'Dibujo por Computadora',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),2,5,'Probabilidad y Estadística',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),2,6,'Procesos Industriales Automotrices',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),2,7,'Electricidad Automotriz',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),3,1,'Inglés III',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),3,2,'Desarrollo del Pensamiento y Toma de Decisiones',60,0),
((SELECT id FROM carreras WHERE clave='ISA'),3,3,'Cálculo Integral',60,0),
((SELECT id FROM carreras WHERE clave='ISA'),3,4,'Termodinámica Automotriz',90,0),
((SELECT id FROM carreras WHERE clave='ISA'),3,5,'Máquinas Eléctricas Automotrices',90,0),
((SELECT id FROM carreras WHERE clave='ISA'),3,6,'Control y Aseguramiento de la Calidad',90,0),
((SELECT id FROM carreras WHERE clave='ISA'),3,7,'Proyecto Integrador I',60,0),
((SELECT id FROM carreras WHERE clave='ISA'),4,1,'Inglés IV',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),4,2,'Ética Profesional',60,0),
((SELECT id FROM carreras WHERE clave='ISA'),4,3,'Cálculo de Varias Variables',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),4,4,'Electrónica Automotriz',90,0),
((SELECT id FROM carreras WHERE clave='ISA'),4,5,'Mecánica de Materiales',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),4,6,'Sistemas Hidráulicos y Neumáticos',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),4,7,'Seis Sigma',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),5,1,'Inglés V',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),5,2,'Liderazgo de Equipos de Alto Desempeño',60,0),
((SELECT id FROM carreras WHERE clave='ISA'),5,3,'Ecuaciones Diferenciales',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),5,4,'Sistemas Mecánicos Automotrices',90,0),
((SELECT id FROM carreras WHERE clave='ISA'),5,5,'Automoción',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),5,6,'Autotrónica',90,0),
((SELECT id FROM carreras WHERE clave='ISA'),5,7,'Proyecto Integrador II',60,0),
((SELECT id FROM carreras WHERE clave='ISA'),6,1,'ESTADÍA',600,1),
((SELECT id FROM carreras WHERE clave='ISA'),7,1,'Inglés VI',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),7,2,'Habilidades Gerenciales',60,0),
((SELECT id FROM carreras WHERE clave='ISA'),7,3,'Sistemas Embebidos',90,0),
((SELECT id FROM carreras WHERE clave='ISA'),7,4,'Tecnología del Plástico',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),7,5,'Manufactura Esbelta',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),7,6,'Manufactura CAE',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),7,7,'Control de la Producción',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),8,1,'Inglés VII',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),8,2,'Cómputo Automotriz',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),8,3,'Administración y Evaluación de Proyectos',60,0),
((SELECT id FROM carreras WHERE clave='ISA'),8,4,'Marketing y Costos',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),8,5,'Innovación Tecnológica',60,0),
((SELECT id FROM carreras WHERE clave='ISA'),8,6,'Redes Industriales',90,0),
((SELECT id FROM carreras WHERE clave='ISA'),8,7,'Vibraciones Mecánicas',90,0),
((SELECT id FROM carreras WHERE clave='ISA'),9,1,'Inglés VIII',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),9,2,'Sistemas Inteligentes',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),9,3,'Motores Automotrices Alternativos',75,0),
((SELECT id FROM carreras WHERE clave='ISA'),9,4,'Diseño Automotriz',90,0),
((SELECT id FROM carreras WHERE clave='ISA'),9,5,'Manufactura Avanzada',90,0),
((SELECT id FROM carreras WHERE clave='ISA'),9,6,'Análisis Multifísico',60,0),
((SELECT id FROM carreras WHERE clave='ISA'),9,7,'Proyecto Integrador III',60,0),
((SELECT id FROM carreras WHERE clave='ISA'),10,1,'ESTADÍA',600,1);

-- Unifica el nombre de la carrera en datos anteriores
UPDATE `clases`   SET `carrera` = 'Ingeniería en Tecnologías de la Información e Innovación Digital' WHERE `carrera` = 'Ingeniería en Tecnologías de la Información';
UPDATE `usuarios` SET `carrera` = 'Ingeniería en Tecnologías de la Información e Innovación Digital' WHERE `carrera` = 'Ingeniería en Tecnologías de la Información';

CREATE TABLE IF NOT EXISTS `calendario_academico` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `docente_id` varchar(50) NOT NULL,
  `clase_id` int(11) NOT NULL COMMENT 'Cualquier clase de la materia/grupo',
  `unidad` tinyint(4) NOT NULL,
  `evento` varchar(200) NOT NULL,
  `fecha_limite` date NOT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `docente_fecha` (`docente_id`,`fecha_limite`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cambios_aula` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `docente_id` varchar(50) NOT NULL,
  `clase_id` int(11) NOT NULL COMMENT 'Cualquier clase de la materia/grupo',
  `aula_anterior` varchar(50) DEFAULT NULL,
  `aula_nueva` varchar(50) NOT NULL,
  `caja` varchar(100) NOT NULL,
  `motivo` varchar(300) NOT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `docente` (`docente_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mensajes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `de_id` varchar(50) NOT NULL,
  `para_id` varchar(50) NOT NULL,
  `cuerpo` varchar(600) NOT NULL,
  `leido` tinyint(1) NOT NULL DEFAULT 0,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `para` (`para_id`,`leido`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;


-- --------------------------------------------------------
-- Catálogo de aulas (una caja ESP32 por aula)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `aulas` (
  `nombre` varchar(50) NOT NULL,
  PRIMARY KEY (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO `aulas` (`nombre`) VALUES
('A11'),('A12'),('A13'),('A14'),
('A201'),('A202'),('A203'),('A204'),('A205'),('A206'),('A207'),('A208'),('A209'),('A210'),
('A211'),('A212'),('A213'),('A214'),('A215'),('A216'),('A217'),('A218'),('A219'),('A220');

-- Periodo del cuatrimestre (lo define el administrador) y pases de lista por hora
CREATE TABLE IF NOT EXISTS `periodos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(60) NOT NULL,
  `fecha_inicio` date NOT NULL,
  `fecha_fin` date NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `periodos` (`nombre`, `fecha_inicio`, `fecha_fin`, `activo`)
SELECT 'Cuatrimestre actual', '2026-08-24', '2026-12-11', 1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `periodos`);
ALTER TABLE `asistencias` ADD COLUMN IF NOT EXISTS `bloque` tinyint(4) NOT NULL DEFAULT 0 AFTER `hora`;
