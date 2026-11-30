<?php
// =========================================================================
// Datos y cálculos del área del docente (Dashboard / Asistencia / Alumnado)
// =========================================================================
require_once __DIR__ . '/alumno_datos.php';

/** Crea las tablas del área docente si todavía no se corrió la migración. */
function asegurarTablasDocente(PDO $pdo): void {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS calendario_academico (
            id int(11) NOT NULL AUTO_INCREMENT, docente_id varchar(50) NOT NULL, clase_id int(11) NOT NULL,
            unidad tinyint(4) NOT NULL, evento varchar(200) NOT NULL, fecha_limite date NOT NULL,
            creado_en timestamp NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (id), KEY docente_fecha (docente_id, fecha_limite)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS cambios_aula (
            id int(11) NOT NULL AUTO_INCREMENT, docente_id varchar(50) NOT NULL, clase_id int(11) NOT NULL,
            aula_anterior varchar(50) DEFAULT NULL, aula_nueva varchar(50) NOT NULL, caja varchar(100) NOT NULL,
            motivo varchar(300) NOT NULL, creado_en timestamp NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (id), KEY docente (docente_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS mensajes (
            id int(11) NOT NULL AUTO_INCREMENT, de_id varchar(50) NOT NULL, para_id varchar(50) NOT NULL,
            cuerpo varchar(600) NOT NULL, leido tinyint(1) NOT NULL DEFAULT 0,
            creado_en timestamp NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (id), KEY para (para_id, leido)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {
        error_log('[docente_datos] No se pudieron crear las tablas: ' . $e->getMessage());
    }
}

/** "Maria Luisa Sandoval Castañeda" → ['Sandoval Castañeda', 'Maria Luisa'] */
function dividirNombre(string $nombre): array {
    $p = preg_split('/\s+/', trim($nombre)) ?: [];
    $n = count($p);
    if ($n <= 1) return ['', $nombre];
    if ($n === 2) return [$p[1], $p[0]];
    return [implode(' ', array_slice($p, -2)), implode(' ', array_slice($p, 0, $n - 2))];
}

function etiquetaGrupo($semestre, $grupo): string {
    return trim(($semestre !== null && $semestre !== '' ? $semestre : '?') . '-' . ($grupo !== null && $grupo !== '' ? $grupo : '?'));
}

/** Materias del docente agrupadas por materia + carrera + cuatrimestre + grupo. */
function cursosDelDocente(PDO $pdo, string $docente): array {
    $stmt = $pdo->prepare("
        SELECT id, nombre_materia, carrera, grupo, semestre, aula, dia_semana, hora_inicio
        FROM clases WHERE docente_id = :d
        ORDER BY nombre_materia, semestre, grupo, FIELD(dia_semana,'lunes','martes','miercoles','jueves','viernes','sabado'), hora_inicio
    ");
    $stmt->execute(['d' => $docente]);
    $cursos = [];
    foreach ($stmt->fetchAll() as $r) {
        $k = implode('|', [$r['nombre_materia'], $r['carrera'], $r['semestre'], $r['grupo']]);
        if (!isset($cursos[$k])) {
            $cursos[$k] = [
                'clave' => md5($k), 'materia' => $r['nombre_materia'], 'carrera' => $r['carrera'],
                'grupo' => etiquetaGrupo($r['semestre'], $r['grupo']), 'aula' => $r['aula'], 'clases' => [],
            ];
        }
        $cursos[$k]['clases'][] = (int)$r['id'];
    }
    return array_values($cursos);
}

function buscarCurso(array $cursos, string $clave): ?array {
    foreach ($cursos as $c) if ($c['clave'] === $clave) return $c;
    return null;
}

/**
 * Alumnos de todas las materias del docente con sus faltas por materia.
 * Devuelve filas: matricula, nombre, correo, materia, grupo, faltas, total, limite, estatus.
 */
function alumnosDelDocente(PDO $pdo, string $docente): array {
    $stmt = $pdo->prepare("
        SELECT c.id AS clase_id, c.nombre_materia, c.carrera, c.grupo, c.semestre,
               u.matricula, u.nombre, u.correo
        FROM clases c
        JOIN inscripciones i ON i.clase_id = c.id
        JOIN usuarios u ON u.matricula = i.alumno_id
        WHERE c.docente_id = :d
    ");
    $stmt->execute(['d' => $docente]);

    $acum = [];
    foreach ($stmt->fetchAll() as $r) {
        $k = $r['matricula'] . '|' . $r['nombre_materia'] . '|' . $r['carrera'] . '|' . $r['semestre'] . '|' . $r['grupo'];
        if (!isset($acum[$k])) {
            [$ap, $no] = dividirNombre($r['nombre']);
            $acum[$k] = [
                'matricula' => $r['matricula'], 'apellidos' => $ap, 'nombres' => $no, 'correo' => $r['correo'],
                'materia' => $r['nombre_materia'], 'grupo' => etiquetaGrupo($r['semestre'], $r['grupo']), 'clases' => [],
            ];
        }
        $acum[$k]['clases'][] = (int)$r['clase_id'];
    }
    $actual = unidadDeFecha();
    $planes = [];
    foreach ($acum as &$a) {
        $pk = implode(',', $a['clases']);
        if (!isset($planes[$pk])) $planes[$pk] = planPorUnidad($pdo, $a['clases']);
        $conteo = conteoPorUnidad($pdo, $a['matricula'], $a['clases']);
        $a['unidades'] = [];
        foreach ($planes[$pk] as $u => $p) {
            $f = $conteo[$u]['efectivas'];
            $a['unidades'][$u] = ['horas' => $p['horas'], 'limite' => $p['limite'], 'faltas' => $f,
                                  'faltas_reales' => $conteo[$u]['faltas'], 'retardos' => $conteo[$u]['retardos'],
                                  'estatus' => estatusPorLimite($f, $p['limite'])];
        }
        $a['faltas']  = $a['unidades'][$actual]['faltas'];
        $a['total']   = $a['unidades'][$actual]['horas'];
        $a['limite']  = $a['unidades'][$actual]['limite'];
        $a['estatus'] = $a['unidades'][$actual]['estatus'];
        $a['retardos'] = $a['unidades'][$actual]['retardos'];
        $a['faltas_reales'] = $a['unidades'][$actual]['faltas_reales'];
    }
    unset($a);
    return array_values($acum);
}

/** Estado de cada alumno en la sesión más reciente del docente: [matricula => estado]. */
function estadoUltimaSesion(PDO $pdo, string $docente): array {
    $stmt = $pdo->prepare("
        SELECT a.usuario_id, c.nombre_materia, a.estado
        FROM asistencias a
        JOIN clases c ON c.id = a.clase_id AND c.docente_id = :d
        JOIN (SELECT cx.nombre_materia m, MAX(x.fecha) f FROM asistencias x JOIN clases cx ON cx.id = x.clase_id
              WHERE cx.docente_id = :d2 AND x.fecha <= CURDATE() GROUP BY cx.nombre_materia) mm
             ON mm.m = c.nombre_materia AND mm.f = a.fecha
        ORDER BY a.bloque, a.hora
    ");
    $stmt->execute(['d' => $docente, 'd2' => $docente]);
    $out = [];
    foreach ($stmt->fetchAll() as $r) $out[$r['usuario_id'] . '|' . $r['nombre_materia']] = $r['estado'];
    return $out;
}

/** Historial de asistencia del propio docente (sesiones con pase de lista). */
function historialDelDocente(PDO $pdo, string $docente): array {
    $stmt = $pdo->prepare("
        (SELECT f.fecha, a.estado, a.hora, c.nombre_materia, c.hora_inicio, f.bloque
         FROM (SELECT DISTINCT x.clase_id, x.fecha, x.bloque FROM asistencias x
                JOIN clases cx ON cx.id = x.clase_id AND cx.docente_id = :d1
                WHERE NOT EXISTS (SELECT 1 FROM dias_inhabiles di WHERE di.clase_id = x.clase_id AND di.fecha = x.fecha)) f
         JOIN clases c ON c.id = f.clase_id
         LEFT JOIN asistencias a ON a.clase_id = f.clase_id AND a.fecha = f.fecha AND a.bloque = f.bloque AND a.usuario_id = :d2)
        UNION ALL
        (SELECT d.fecha, 'inhabil' AS estado, c.hora_inicio AS hora, c.nombre_materia, c.hora_inicio, 0 AS bloque
         FROM dias_inhabiles d JOIN clases c ON c.id = d.clase_id
         WHERE c.docente_id = :d3 AND d.fecha <= CURDATE())
        ORDER BY fecha DESC, bloque DESC, hora_inicio DESC
        LIMIT 300
    ");
    $stmt->execute(['d1' => $docente, 'd2' => $docente, 'd3' => $docente]);
    return $stmt->fetchAll();
}

function contarPendientesDocente(PDO $pdo, string $docente): int {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM justificantes j JOIN clases c ON c.id = j.clase_id
                           WHERE c.docente_id = :d AND j.estado = 'pendiente'");
    $stmt->execute(['d' => $docente]);
    return (int)$stmt->fetchColumn();
}

/** Días que faltan para el siguiente cierre del calendario (null si no hay). */
function diasProximoCierre(PDO $pdo, string $docente): ?int {
    $stmt = $pdo->prepare("SELECT MIN(fecha_limite) FROM calendario_academico WHERE docente_id = :d AND fecha_limite >= CURDATE()");
    $stmt->execute(['d' => $docente]);
    $f = $stmt->fetchColumn();
    return $f ? (int)floor((strtotime($f) - strtotime(fechaHoy())) / 86400) : null;
}
