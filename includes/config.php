<?php
// =========================================================================
// Configuración general del sistema
// =========================================================================

// Textos de error para el usuario final (mensajeErrorBD).
require_once __DIR__ . '/errores.php';

// -------------------------------------------------------------------------
// ZONA HORARIA
// -------------------------------------------------------------------------
// Se define en un solo lugar y se aplica tanto a PHP como a MySQL
// (ver includes/conexion.php). Antes, PHP usaba la hora de México pero
// MySQL usaba la del servidor (UTC en AWS), por lo que las asistencias se
// guardaban con varias horas de diferencia y el cálculo de retardo fallaba.
define('APP_TIMEZONE', 'America/Mexico_City');
date_default_timezone_set(APP_TIMEZONE);

/**
 * Fecha actual (YYYY-MM-DD) en la zona horaria del sistema.
 */
function fechaHoy() {
    return date('Y-m-d');
}

/**
 * Hora actual (HH:MM:SS) en la zona horaria del sistema.
 */
function horaAhora() {
    return date('H:i:s');
}

// -------------------------------------------------------------------------
// CONFIGURACIÓN DE HORARIOS (tolerancia en minutos)
// -------------------------------------------------------------------------
define('TOLERANCIA_RETARDO', 10); // Minutos de tolerancia en cada pase de lista (cada hora); despues es "Retardo"
define('TOLERANCIA_FALTA', 60);   // (sin uso directo) la falta se genera al cerrar el bloque de una hora

// -------------------------------------------------------------------------
// ENROLAMIENTO DE TARJETAS RFID
// -------------------------------------------------------------------------
// PIN que se teclea en la caja (tecla D) para poder dar de alta tarjetas.
// CÁMBIALO por uno propio (4 a 8 dígitos).
define('PIN_ALTA_TARJETAS', '1234');
define('ENROL_TIMEOUT_SEGUNDOS', 60); // Ventana para acercar la tarjeta al lector

// -------------------------------------------------------------------------
// CRITERIOS ACADÉMICOS
// -------------------------------------------------------------------------
define('PORCENTAJE_MINIMO_ASISTENCIA', 80); // Por debajo de esto el alumno queda en riesgo de reprobar

// -------------------------------------------------------------------------
// JUSTIFICANTES (fotos / recetas que sube el alumno)
// -------------------------------------------------------------------------
define('JUSTIFICANTES_DIR', __DIR__ . '/../uploads/justificantes');
define('JUSTIFICANTE_MAX_BYTES', 5 * 1024 * 1024); // 5 MB

// -------------------------------------------------------------------------
// UNIDADES DEL PERIODO ESCOLAR (área del alumno)
// -------------------------------------------------------------------------
// El sistema divide el periodo en NUM_UNIDADES partes iguales para saber en
// qué unidad está cada fecha. Ajusta las fechas al calendario de tu escuela.
define('NUM_UNIDADES', 3);
define('PERIODO_INICIO', '2026-08-24');
define('PERIODO_FIN', '2026-12-11');
