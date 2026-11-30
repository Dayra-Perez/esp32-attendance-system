<?php
// =========================================================================
// REGLAS DEL SISTEMA (cuatrimestres, grupos, matrículas, aulas y cajas)
// =========================================================================

const MAX_CUATRIMESTRES = 10;   // Solo existen 10 cuatrimestres
const GRUPOS_POR_CUATRI = 2;    // Cada cuatrimestre tiene grupo 1 y, si hace falta, grupo 2

/** Etiqueta "cuatrimestre-grupo", p. ej. "3-2". */
function etiquetaCuatriGrupo($cuatri, $grupo) {
    return (int)$cuatri . '-' . (int)$grupo;
}

/** Los 20 grupos posibles: 1-1, 1-2, 2-1 ... 10-2. */
function listaGrupos() {
    $l = [];
    for ($c = 1; $c <= MAX_CUATRIMESTRES; $c++) {
        for ($g = 1; $g <= GRUPOS_POR_CUATRI; $g++) {
            $l[] = ['valor' => "$c-$g", 'cuatri' => $c, 'grupo' => $g];
        }
    }
    return $l;
}

/**
 * Valida cuatrimestre (1 a 10) y grupo (1 o 2).
 * Devuelve null si está bien o el mensaje de error.
 */
function validarCuatriGrupo($cuatri, $grupo) {
    $c = (int)$cuatri;
    $g = (int)$grupo;
    if ($c < 1 || $c > MAX_CUATRIMESTRES) {
        return 'El cuatrimestre debe estar entre 1 y ' . MAX_CUATRIMESTRES . '.';
    }
    if ($g < 1 || $g > GRUPOS_POR_CUATRI) {
        return 'El grupo debe ser 1 o 2 (por ejemplo ' . $c . '-1 o ' . $c . '-2).';
    }
    return null;
}

/**
 * Siguiente matrícula incremental del año en curso.
 * Formato: AA + "3" + consecutivo de 4 dígitos (2026 -> 2630001, 2630002...).
 * Al cambiar de año el consecutivo vuelve a empezar con los dígitos del año nuevo.
 */
function siguienteMatricula(PDO $pdo, $anio = null) {
    $aa = substr((string)($anio ?: date('Y')), -2);
    $prefijo = $aa . '3';
    $stmt = $pdo->prepare("SELECT MAX(CAST(SUBSTRING(matricula, 4) AS UNSIGNED))
                           FROM usuarios WHERE matricula REGEXP :re");
    $stmt->execute(['re' => '^' . $prefijo . '[0-9]{4}$']);
    $max = (int)$stmt->fetchColumn();
    return $prefijo . str_pad((string)($max + 1), 4, '0', STR_PAD_LEFT);
}

/** Catálogo de aulas (si la tabla aún no existe la crea con aulas base). */
function asegurarTablaAulas(PDO $pdo) {
    static $hecho = false;
    if ($hecho) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS aulas (
        nombre VARCHAR(50) NOT NULL PRIMARY KEY
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if ((int)$pdo->query("SELECT COUNT(*) FROM aulas")->fetchColumn() === 0) {
        $ins = $pdo->prepare("INSERT IGNORE INTO aulas (nombre) VALUES (:n)");
        foreach (array_merge(['A11', 'A12', 'A13', 'A14'], array_map(fn($i) => 'A2' . str_pad((string)$i, 2, '0', STR_PAD_LEFT), range(1, 20))) as $n) {
            $ins->execute(['n' => $n]);
        }
    }
    $hecho = true;
}

/** Asegura las columnas nuevas de dispositivos (password) y la regla "una caja por aula". */
function asegurarColumnasCajas(PDO $pdo) {
    static $hecho = false;
    if ($hecho) return;
    $col = $pdo->query("SHOW COLUMNS FROM dispositivos LIKE 'password'")->fetch();
    if (!$col) {
        $pdo->exec("ALTER TABLE dispositivos ADD COLUMN password VARCHAR(10) DEFAULT NULL AFTER aula");
    }
    $idx = $pdo->query("SHOW INDEX FROM dispositivos WHERE Key_name = 'uniq_aula'")->fetch();
    if (!$idx) {
        try { $pdo->exec("ALTER TABLE dispositivos ADD UNIQUE KEY uniq_aula (aula)"); } catch (PDOException $e) { /* hay aulas duplicadas: se valida en la app */ }
    }
    $hecho = true;
}

/** Caja asignada a un aula (o null). */
function cajaDeAula(PDO $pdo, $aula, $exceptoDeviceId = null) {
    $sql = "SELECT * FROM dispositivos WHERE aula = :a";
    $p = ['a' => $aula];
    if ($exceptoDeviceId !== null) { $sql .= " AND device_id <> :d"; $p['d'] = $exceptoDeviceId; }
    $stmt = $pdo->prepare($sql . " LIMIT 1");
    $stmt->execute($p);
    return $stmt->fetch() ?: null;
}

// =========================================================================
// PERIODO DEL CUATRIMESTRE Y PASES DE LISTA POR HORA
// =========================================================================

if (!defined('DIAS_REPORTE_ADELANTADO')) define('DIAS_REPORTE_ADELANTADO', 7); // Días máximos para reportar una inasistencia por adelantado
const DIAS_LECTIVOS = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes']; // Lunes a viernes
const DURACION_BLOQUE_MIN = 60; // Se pasa lista cada hora

/** Crea la tabla de periodos y la columna `bloque` de asistencias si faltan (idempotente). */
function asegurarEsquemaPeriodos(PDO $pdo) {
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `periodos` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `nombre` varchar(60) NOT NULL,
            `fecha_inicio` date NOT NULL,
            `fecha_fin` date NOT NULL,
            `activo` tinyint(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $n = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'asistencias' AND COLUMN_NAME = 'bloque'")->fetchColumn();
        if (!$n) {
            $pdo->exec("ALTER TABLE `asistencias` ADD COLUMN `bloque` tinyint(4) NOT NULL DEFAULT 0 AFTER `hora`");
        }
        // Estado que tenía el registro antes de justificarse (para saber si fue falta o retardo)
        $n = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'asistencias' AND COLUMN_NAME = 'estado_original'")->fetchColumn();
        if (!$n) {
            $pdo->exec("ALTER TABLE `asistencias` ADD COLUMN `estado_original` enum('presente','retardo','falta') DEFAULT NULL AFTER `estado`");
        }
        if (!$pdo->query("SELECT COUNT(*) FROM `periodos`")->fetchColumn() && defined('PERIODO_INICIO')) {
            $pdo->prepare("INSERT INTO `periodos` (nombre, fecha_inicio, fecha_fin, activo) VALUES ('Cuatrimestre actual', :i, :f, 1)")
                ->execute(['i' => PERIODO_INICIO, 'f' => PERIODO_FIN]);
        }
    } catch (PDOException $e) {
        error_log('[asegurarEsquemaPeriodos] ' . $e->getMessage());
    }
}

/** Periodo activo definido por el administrador: ['nombre','fecha_inicio','fecha_fin'] (o el de config.php). */
function periodoVigente(PDO $pdo = null) {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = ['nombre' => 'Cuatrimestre', 'fecha_inicio' => PERIODO_INICIO, 'fecha_fin' => PERIODO_FIN];
    if ($pdo === null) { global $pdo; }
    if ($pdo instanceof PDO) {
        try {
            $r = $pdo->query("SELECT nombre, fecha_inicio, fecha_fin FROM periodos WHERE activo = 1 ORDER BY id DESC LIMIT 1")->fetch();
            if ($r) $cache = $r;
        } catch (PDOException $e) { /* se usa config.php */ }
    }
    return $cache;
}

/** ¿La fecha (Y-m-d) cae dentro del periodo del cuatrimestre? */
function fechaEnPeriodo($fecha, PDO $pdo = null) {
    $p = periodoVigente($pdo);
    return $fecha >= $p['fecha_inicio'] && $fecha <= $p['fecha_fin'];
}

/** Horas de clase de la universidad (inicio, fin). Cada una es un pase de lista. */
const HORAS_CLASE = [
    ['07:00', '07:54'], ['07:55', '08:49'], ['08:50', '09:44'], ['09:45', '10:39'],
    ['11:10', '12:04'], ['12:05', '12:59'], ['13:00', '13:54'], ['14:00', '14:54'],
    ['14:55', '15:49'], ['15:50', '16:44'],
];

/**
 * Bloques (pases de lista) de una clase: cada hora de clase que cae dentro de su horario.
 * Una clase de 2 horas seguidas = 2 pases. Cada bloque: ['indice','inicio','fin'] (HH:MM:SS).
 * Si el horario no coincide con las horas de la universidad se parte en bloques de 60 minutos.
 */
function bloquesDeClase(array $clase) {
    $ini = substr($clase['hora_inicio'], 0, 5);
    $fin = substr($clase['hora_fin'], 0, 5);
    $bloques = [];
    foreach (HORAS_CLASE as $h) {
        if ($h[0] >= $ini && $h[1] <= $fin) {
            $bloques[] = ['indice' => count($bloques), 'inicio' => $h[0] . ':00', 'fin' => $h[1] . ':59'];
        }
    }
    if ($bloques) return $bloques;

    $mi = (int)substr($ini, 0, 2) * 60 + (int)substr($ini, 3, 2);
    $mf = (int)substr($fin, 0, 2) * 60 + (int)substr($fin, 3, 2);
    $f = function ($m) { return sprintf('%02d:%02d:00', intdiv($m, 60), $m % 60); };
    for ($m = $mi, $i = 0; $m < $mf; $m += DURACION_BLOQUE_MIN, $i++) {
        $bloques[] = ['indice' => $i, 'inicio' => $f($m), 'fin' => $f(min($m + DURACION_BLOQUE_MIN, $mf))];
    }
    return $bloques;
}

/** Bloque de la clase al que pertenece la hora dada (o null si está fuera de la clase). */
function bloqueDeHora(array $clase, $hora) {
    foreach (bloquesDeClase($clase) as $b) {
        if ($hora >= $b['inicio'] && $hora < $b['fin']) return $b;
    }
    return null;
}

/**
 * Justifica una sesión de clase aprobada por el docente.
 * - Reporte de inasistencia: las horas con falta (o sin registro) pasan a 'justificado'.
 * - Reporte de retardo: solo las horas con retardo pasan a 'justificado' (dejan de sumar para la falta por 2 retardos).
 * Las horas en que el alumno estuvo presente no se tocan. Se guarda el estado original.
 */
function justificarSesion(PDO $pdo, $alumno, $claseId, $fecha, $docente, $tipoReporte = 'inasistencia') {
    $st = $pdo->prepare("SELECT hora_inicio, hora_fin FROM clases WHERE id = :id");
    $st->execute(['id' => $claseId]);
    $c = $st->fetch();
    if (!$c) return;
    $justificables = $tipoReporte === 'retardo' ? ['retardo'] : ['falta', 'retardo'];
    foreach (bloquesDeClase($c) as $b) {
        $q = $pdo->prepare("SELECT id, estado FROM asistencias WHERE usuario_id = :a AND clase_id = :c AND fecha = :f AND bloque = :b LIMIT 1");
        $q->execute(['a' => $alumno, 'c' => $claseId, 'f' => $fecha, 'b' => $b['indice']]);
        $reg = $q->fetch();
        if ($reg) {
            if (!in_array($reg['estado'], $justificables, true)) continue;
            $pdo->prepare("UPDATE asistencias SET estado_original = estado, estado = 'justificado', docente_autorizo_id = :d WHERE id = :id")
                ->execute(['d' => $docente, 'id' => $reg['id']]);
        } elseif ($tipoReporte === 'retardo') {
            continue;
        } else {
            $pdo->prepare("INSERT INTO asistencias (usuario_id, clase_id, fecha, hora, bloque, tipo, estado, estado_original, docente_autorizo_id)
                           VALUES (:a, :c, :f, :h, :b, 'AUTORIZADO_DOCENTE', 'justificado', 'falta', :d)")
                ->execute(['a' => $alumno, 'c' => $claseId, 'f' => $fecha, 'h' => $b['inicio'], 'b' => $b['indice'], 'd' => $docente]);
        }
    }
}

// =========================================================================
// LÍMITE DE FALTAS POR MATERIA Y UNIDAD
// =========================================================================

/** Unidad (1..NUM_UNIDADES) de una fecha: el periodo del cuatrimestre se divide en partes iguales. */
function unidadDePeriodo($fecha = null) {
    $t = strtotime($fecha ?: date('Y-m-d'));
    $per = periodoVigente();
    $ini = strtotime($per['fecha_inicio']);
    $fin = strtotime($per['fecha_fin']);
    if ($t <= $ini || $fin <= $ini) return 1;
    if ($t >= $fin) return NUM_UNIDADES;
    return min(NUM_UNIDADES, 1 + (int)floor(($t - $ini) / (($fin - $ini) / NUM_UNIDADES)));
}

/** Máximo de faltas permitidas para cumplir el % mínimo de asistencia sobre N horas de clase. */
function limiteFaltasPorHoras($horas) {
    return (int)floor($horas * (100 - PORCENTAJE_MINIMO_ASISTENCIA) / 100 + 1e-9);
}

/**
 * Horas de clase (pases de lista) de una materia en cada unidad del periodo.
 * $claseIds: filas de `clases` de esa materia/grupo (una por día de la semana).
 * Devuelve [unidad => ['inicio','fin','horas','transcurridas','limite']] sin contar días inhábiles.
 */
function planPorUnidad(PDO $pdo, array $claseIds) {
    $plan = [];
    for ($u = 1; $u <= NUM_UNIDADES; $u++) {
        $plan[$u] = ['inicio' => null, 'fin' => null, 'horas' => 0, 'transcurridas' => 0, 'limite' => 0];
    }
    if (!$claseIds) return $plan;
    $in = implode(',', array_map('intval', $claseIds));
    $clases = $pdo->query("SELECT id, dia_semana, hora_inicio, hora_fin FROM clases WHERE id IN ($in)")->fetchAll();
    $inhabiles = [];
    foreach ($pdo->query("SELECT clase_id, fecha FROM dias_inhabiles WHERE clase_id IN ($in)")->fetchAll() as $r) {
        $inhabiles[$r['clase_id'] . '|' . $r['fecha']] = true;
    }
    $dias = [1 => 'lunes', 2 => 'martes', 3 => 'miercoles', 4 => 'jueves', 5 => 'viernes'];
    $per = periodoVigente();
    $hoy = date('Y-m-d');
    for ($t = strtotime($per['fecha_inicio']); $t <= strtotime($per['fecha_fin']); $t += 86400) {
        $f = date('Y-m-d', $t);
        $u = unidadDePeriodo($f);
        if ($plan[$u]['inicio'] === null) $plan[$u]['inicio'] = $f;
        $plan[$u]['fin'] = $f;
        $dia = $dias[(int)date('N', $t)] ?? null;
        if (!$dia) continue;
        foreach ($clases as $c) {
            if ($c['dia_semana'] !== $dia || isset($inhabiles[$c['id'] . '|' . $f])) continue;
            $n = count(bloquesDeClase($c));
            $plan[$u]['horas'] += $n;
            if ($f <= $hoy) $plan[$u]['transcurridas'] += $n;
        }
    }
    foreach ($plan as $u => $p) $plan[$u]['limite'] = limiteFaltasPorHoras($p['horas']);
    return $plan;
}

if (!defined('RETARDOS_POR_FALTA')) define('RETARDOS_POR_FALTA', 2);     // 2 retardos acumulados = 1 falta
if (!defined('FALTAS_AVISO_CRITICO')) define('FALTAS_AVISO_CRITICO', 2); // Advertencia cuando le faltan 2 faltas (o menos) para quedar en crítico

/**
 * Faltas y retardos de un usuario por unidad en las clases dadas.
 * Devuelve [unidad => ['faltas' => reales, 'retardos' => n, 'por_retardos' => faltas por retardos, 'efectivas' => total]].
 * Los retardos justificados ya no son 'retardo', así que dejan de sumar.
 */
function conteoPorUnidad(PDO $pdo, $matricula, array $claseIds) {
    $out = [];
    for ($u = 1; $u <= NUM_UNIDADES; $u++) $out[$u] = ['faltas' => 0, 'retardos' => 0, 'por_retardos' => 0, 'efectivas' => 0];
    if (!$claseIds) return $out;
    $in = implode(',', array_map('intval', $claseIds));
    $st = $pdo->prepare("SELECT a.fecha, a.estado, COUNT(DISTINCT a.clase_id, a.bloque) n FROM asistencias a
        WHERE a.usuario_id = :m AND a.clase_id IN ($in) AND a.estado IN ('falta','retardo')
          AND NOT EXISTS (SELECT 1 FROM dias_inhabiles di WHERE di.clase_id = a.clase_id AND di.fecha = a.fecha)
        GROUP BY a.fecha, a.estado");
    $st->execute(['m' => $matricula]);
    foreach ($st->fetchAll() as $r) {
        $out[unidadDePeriodo($r['fecha'])][$r['estado'] === 'falta' ? 'faltas' : 'retardos'] += (int)$r['n'];
    }
    foreach ($out as $u => $c) {
        $out[$u]['por_retardos'] = intdiv($c['retardos'], RETARDOS_POR_FALTA);
        $out[$u]['efectivas'] = $c['faltas'] + $out[$u]['por_retardos'];
    }
    return $out;
}

/** Faltas que generan los retardos: por cada unidad, 1 falta por cada RETARDOS_POR_FALTA retardos. $fechas = fecha de cada retardo. */
function faltasPorRetardos(array $fechas) {
    $porUnidad = [];
    foreach ($fechas as $f) { $u = unidadDePeriodo($f); $porUnidad[$u] = ($porUnidad[$u] ?? 0) + 1; }
    $n = 0;
    foreach ($porUnidad as $c) $n += intdiv($c, RETARDOS_POR_FALTA);
    return $n;
}

/** Faltas efectivas (faltas + 1 por cada 2 retardos) de un usuario por unidad: [unidad => n]. */
function faltasPorUnidad(PDO $pdo, $matricula, array $claseIds) {
    return array_map(fn($c) => $c['efectivas'], conteoPorUnidad($pdo, $matricula, $claseIds));
}

/**
 * Estatus de riesgo:
 * - crítico: pasó el límite de faltas, ya no tiene derecho a examen;
 * - advertencia: está a FALTAS_AVISO_CRITICO faltas (o menos) de quedar en crítico;
 * - seguro: en otro caso.
 */
function estatusPorLimite($faltas, $limite) {
    $faltas = (int)$faltas; $limite = (int)$limite;
    if ($faltas > $limite) return 'critico';
    if ($faltas > 0 && ($limite + 1 - $faltas) <= FALTAS_AVISO_CRITICO) return 'advertencia';
    return 'seguro';
}

/** Cuántas faltas más puede tener antes de quedar en crítico (0 = la siguiente lo deja en crítico). */
function faltasRestantes($faltas, $limite) {
    return max(0, (int)$limite - (int)$faltas);
}
