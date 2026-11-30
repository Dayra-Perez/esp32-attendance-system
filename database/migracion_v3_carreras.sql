-- =========================================================================
-- Migración v3: catálogo oficial de carreras
-- =========================================================================
-- Unifica el nombre de la carrera que ya estaba capturada como texto libre
-- con el nombre oficial del catálogo (includes/carreras.php).
-- Es seguro ejecutarla más de una vez.

UPDATE usuarios
   SET carrera = 'Ingeniería en Tecnologías de la Información e Innovación Digital'
 WHERE carrera = 'Ingeniería en Tecnologías de la Información';

UPDATE clases
   SET carrera = 'Ingeniería en Tecnologías de la Información e Innovación Digital'
 WHERE carrera = 'Ingeniería en Tecnologías de la Información';

-- Carreras disponibles en el sistema:
--   1. Ingeniería en Tecnologías de la Información e Innovación Digital
--   2. Ingeniería Mecatrónica
--   3. Ingeniería en Sistemas Automotrices
--   4. Ingeniería en Manufactura Avanzada
--   5. Licenciatura en Administración y Gestión Empresarial / PyMES
--   6. Licenciatura en Comercio Internacional y Aduanas
