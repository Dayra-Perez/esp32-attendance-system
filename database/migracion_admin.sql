-- Migración del área de administración (idempotente; se puede correr varias veces)
-- 1) Se elimina Telegram
ALTER TABLE `usuarios` DROP COLUMN IF EXISTS `id_telegram`;

-- 2) Cajas ESP32: password de 5 dígitos y una sola caja por aula
ALTER TABLE `dispositivos` ADD COLUMN IF NOT EXISTS `password` varchar(10) DEFAULT NULL AFTER `aula`;
UPDATE `dispositivos` SET `device_id` = 'ESP32-A214'
 WHERE `device_id` = 'ESP32-A214-01' AND NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM `dispositivos` WHERE `device_id` = 'ESP32-A214') x);
-- Si una misma aula tenía varias cajas, deja solo una antes de crear el índice único
UPDATE `dispositivos` d JOIN `dispositivos` o ON o.`aula` = d.`aula` AND o.`id` < d.`id` SET d.`aula` = NULL;
ALTER TABLE `dispositivos` ADD UNIQUE KEY IF NOT EXISTS `uniq_aula` (`aula`);

-- 3) Catálogo de aulas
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
