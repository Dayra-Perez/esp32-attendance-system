-- =========================================================================
-- Migración v4: calificaciones por parcial (vista Historial del docente)
-- =========================================================================
-- Ejecutar UNA sola vez sobre la base `esp32_attendance` (phpMyAdmin -> SQL).
-- Es seguro repetirla: usa IF NOT EXISTS.
--
-- Una calificación pertenece a: docente + materia + alumno + parcial (1 a 3).
-- Se guarda por MATERIA (no por clase) porque una misma materia puede tener
-- varias filas en `clases` (una por cada día de la semana).

USE `esp32_attendance`;

CREATE TABLE IF NOT EXISTS `calificaciones` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `docente_id` varchar(50) NOT NULL,
  `materia` varchar(100) NOT NULL,
  `alumno_id` varchar(50) NOT NULL,
  `parcial` tinyint(1) NOT NULL COMMENT '1, 2 o 3',
  `calificacion` decimal(5,2) NOT NULL COMMENT 'Escala 0 a 100',
  `actualizado` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `docente_materia_alumno_parcial` (`docente_id`,`materia`,`alumno_id`,`parcial`),
  KEY `alumno_id` (`alumno_id`),
  CONSTRAINT `calificaciones_ibfk_1` FOREIGN KEY (`docente_id`) REFERENCES `usuarios` (`matricula`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `calificaciones_ibfk_2` FOREIGN KEY (`alumno_id`) REFERENCES `usuarios` (`matricula`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
