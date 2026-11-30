<?php
// =========================================================================
// Datos y cálculos del área del alumno (Dashboard / Asistencia)
// =========================================================================

const CAUSAS_JUSTIFICANTE = [
    'medica'    => ['Salud / cita médica',        'Justificante Médico'],
    'familiar'  => ['Asunto familiar',            'Justificante Familiar'],
    'transporte'=> ['Problema de transporte',     'Justificante de Transporte'],
    'trabajo'   => ['Trabajo',                    'Justificante Laboral'],
    'tramite'   => ['Trámite oficial o escolar',  'Justificante de Trámite'],
    'otro'      => ['Otra causa',                 'Justificante'],
];

/** Crea las columnas nuevas de justificantes si la migración no se ha corrido. */
function asegurarColumnasJustificantes(PDO $pdo): void {
    try {
        $existentes = $pdo->query("
            SELECT COLUMN_NAME FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'justificantes'
        ")->fetchAll(PDO::FETCH_COLUMN);
        if (!$existentes || in_array('causa', $existentes, true)) {
            return;
        }
        $pdo->exec("ALTER TABLE justificantes
            ADD COLUMN unidad tinyint(4) DEFAULT NULL,
            ADD COLUMN tipo_reporte enum('inasistencia','retardo') NOT NULL DEFAULT 'inasistencia',
            ADD COLUMN causa varchar(60) DEFAULT NULL");
    } catch (PDOException $e) {
        error_log('[alumno_datos] No se pudieron crear las columnas: ' . $e->getMessage());
    }
}

function etiquetaJustificante(?string $causa): string {
    return CAUSAS_JUSTIFICANTE[$causa][1] ?? 'Justificante';
}

/** Unidad (1..NUM_UNIDADES) a la que pertenece una fecha según el calendario configurado. */
function unidadDeFecha(?string $fecha = null): int {
    return unidadDePeriodo($fecha ?: fechaHoy());
}

/** Estatus de riesgo de una materia: seguro / advertencia / critico. */
function estatusRiesgo(int $faltas, int $limite): string {
    return estatusPorLimite($faltas, $limite);
}

/**
 * Materias del alumno agrupadas (una materia puede tener varias clases, una por día).
 * El límite de faltas se calcula por unidad: horas de clase de la unidad x (100 - % mínimo de asistencia).
 * Devuelve [curso] con 'unidades' (por unidad) y, en el nivel superior, los datos de la unidad actual.
 */
function cursosDelAlumno(PDO $pdo, string $matricula): array {
    $stmt = $pdo->prepare("
        SELECT c.id, c.nombre_materia, c.docente_id, c.carrera, c.grupo, c.semestre, c.dia_semana,
               doc.nombre AS docente_nombre
        FROM inscripciones i
        JOIN clases c ON c.id = i.clase_id
        JOIN usuarios doc ON doc.matricula = c.docente_id
        WHERE i.alumno_id = :m
        ORDER BY c.nombre_materia, FIELD(c.dia_semana,'lunes','martes','miercoles','jueves','viernes'), c.hora_inicio
    ");
    $stmt->execute(['m' => $matricula]);

    $cursos = [];
    foreach ($stmt->fetchAll() as $r) {
        $k = implode('|', [$r['nombre_materia'], $r['docente_id'], $r['carrera'], $r['grupo'], $r['semestre']]);
        if (!isset($cursos[$k])) {
            $cursos[$k] = ['clave' => md5($k), 'materia' => $r['nombre_materia'], 'docente' => $r['docente_nombre'], 'clases' => []];
        }
        $cursos[$k]['clases'][] = ['id' => (int)$r['id'], 'dia' => $r['dia_semana']];
    }
    $actual = unidadDeFecha();
    foreach ($cursos as &$c) {
        $ids = array_column($c['clases'], 'id');
        $plan = planPorUnidad($pdo, $ids);
        $conteo = conteoPorUnidad($pdo, $matricula, $ids);
        $c['unidades'] = [];
        foreach ($plan as $u => $p) {
            $f = $conteo[$u]['efectivas'];
            $c['unidades'][$u] = ['horas' => $p['horas'], 'limite' => $p['limite'], 'faltas' => $f,
                                  'faltas_reales' => $conteo[$u]['faltas'], 'retardos' => $conteo[$u]['retardos'],
                                  'estatus' => estatusPorLimite($f, $p['limite'])];
        }
        $c['unidad']   = $actual;
        $c['faltas']   = $c['unidades'][$actual]['faltas'];
        $c['total']    = $c['unidades'][$actual]['horas'];
        $c['limite']   = $c['unidades'][$actual]['limite'];
        $c['estatus']  = $c['unidades'][$actual]['estatus'];
        $c['retardos'] = $c['unidades'][$actual]['retardos'];
        $c['faltas_reales'] = $c['unidades'][$actual]['faltas_reales'];
    }
    unset($c);
    return array_values($cursos);
}

/** Historial: todas las sesiones en que se pasó lista, con el registro del alumno. */
function historialDelAlumno(PDO $pdo, string $matricula): array {
    $stmt = $pdo->prepare("
        SELECT f.clase_id, f.fecha, f.bloque, a.estado, a.estado_original, a.hora, c.nombre_materia, c.hora_inicio, c.hora_fin,
               doc.nombre AS docente_nombre
        FROM (SELECT DISTINCT x.clase_id, x.fecha, x.bloque FROM asistencias x
               WHERE x.clase_id IN (SELECT clase_id FROM inscripciones WHERE alumno_id = :m1)
                 AND NOT EXISTS (SELECT 1 FROM dias_inhabiles di WHERE di.clase_id = x.clase_id AND di.fecha = x.fecha)) f
        JOIN clases c ON c.id = f.clase_id
        JOIN usuarios doc ON doc.matricula = c.docente_id
        LEFT JOIN asistencias a ON a.clase_id = f.clase_id AND a.fecha = f.fecha AND a.bloque = f.bloque AND a.usuario_id = :m2
        ORDER BY f.fecha DESC, f.bloque DESC, c.hora_inicio DESC
        LIMIT 300
    ");
    $stmt->execute(['m1' => $matricula, 'm2' => $matricula]);
    return $stmt->fetchAll();
}

/** Faltas y retardos que aún se pueden reportar (sin reporte pendiente o aceptado). */
function contarReportables(PDO $pdo, string $matricula): int {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM asistencias a
        WHERE a.usuario_id = :m AND a.estado IN ('falta','retardo')
          AND NOT EXISTS (SELECT 1 FROM dias_inhabiles di WHERE di.clase_id = a.clase_id AND di.fecha = a.fecha)
          AND NOT EXISTS (SELECT 1 FROM justificantes j WHERE j.alumno_id = a.usuario_id AND j.clase_id = a.clase_id
                           AND j.fecha = a.fecha AND j.estado IN ('pendiente','aceptado'))
    ");
    $stmt->execute(['m' => $matricula]);
    return (int)$stmt->fetchColumn();
}

/** Dos iniciales o el nombre cortado para el avatar. */
function iniciales(string $nombre): string {
    $p = preg_split('/\s+/', trim($nombre));
    return mb_strtoupper(mb_substr($p[0] ?? '?', 0, 1) . (isset($p[1]) ? mb_substr($p[1], 0, 1) : ''));
}
