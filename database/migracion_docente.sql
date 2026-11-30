-- =========================================================================
-- Migración: nuevo apartado del docente (calendario académico, reubicar
-- clase y mensajes a alumnos). Ejecutar UNA vez; es seguro repetirla.
-- (Las páginas del docente también crean estas tablas solas si faltan.)
-- =========================================================================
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
