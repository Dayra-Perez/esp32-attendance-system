-- =========================================================================
-- Migración: nuevo apartado del alumno (Reportar inasistencia o retardo)
-- Ejecutar UNA vez sobre la base de datos existente (phpMyAdmin > SQL).
-- Es seguro repetirla: no falla si las columnas ya existen.
-- (La página asistencia.php también las crea sola si faltan.)
-- =========================================================================
ALTER TABLE `justificantes`
  ADD COLUMN IF NOT EXISTS `unidad` tinyint(4) DEFAULT NULL COMMENT 'Unidad que declara el alumno',
  ADD COLUMN IF NOT EXISTS `tipo_reporte` enum('inasistencia','retardo') NOT NULL DEFAULT 'inasistencia',
  ADD COLUMN IF NOT EXISTS `causa` varchar(60) DEFAULT NULL;
