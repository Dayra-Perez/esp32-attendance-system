<?php
// =========================================================================
// Carreras de la UPV y sus planes de estudio (tablas carreras / plan_estudios)
// Si las tablas aún no existen (falta correr database/migracion_carreras.sql)
// se usa esta lista fija para que los formularios sigan funcionando.
// =========================================================================

const CARRERAS_UPV = [
    'Licenciatura en Administración',
    'Ingeniería en Tecnologías de la Información e Innovación Digital',
    'Licenciatura en Comercio Internacional y Aduanas',
    'Ingeniería en Manufactura Avanzada',
    'Ingeniería en Sistemas Automotrices',
];

/** Lista de carreras: [['nombre'=>..., 'clave'=>..., 'titulo_tsu'=>..., 'tiene_plan'=>0|1], ...] */
function listarCarreras(PDO $pdo): array {
    try {
        $filas = $pdo->query("SELECT clave, nombre, titulo_tsu, tiene_plan FROM carreras ORDER BY id")->fetchAll();
        if ($filas) return $filas;
    } catch (PDOException $e) {
        error_log('[carreras] ' . $e->getMessage());
    }
    return array_map(fn($n) => ['clave' => '', 'nombre' => $n, 'titulo_tsu' => null, 'tiene_plan' => 0], CARRERAS_UPV);
}

/** Plan de estudios: [nombreCarrera => [cuatrimestre => [['materia'=>, 'horas'=>, 'es_estadia'=>], ...]]] */
function planesDeEstudio(PDO $pdo): array {
    $plan = [];
    try {
        $stmt = $pdo->query("
            SELECT c.nombre AS carrera, p.cuatrimestre, p.materia, p.horas, p.es_estadia
            FROM plan_estudios p JOIN carreras c ON c.id = p.carrera_id
            ORDER BY c.id, p.cuatrimestre, p.orden
        ");
        foreach ($stmt->fetchAll() as $r) {
            $plan[$r['carrera']][(int)$r['cuatrimestre']][] = [
                'materia' => $r['materia'], 'horas' => $r['horas'] !== null ? (int)$r['horas'] : null,
                'es_estadia' => (int)$r['es_estadia'],
            ];
        }
    } catch (PDOException $e) {
        error_log('[carreras] ' . $e->getMessage());
    }
    return $plan;
}

/** <option> de carreras; conserva un valor anterior aunque no esté en la lista. */
function opcionesCarrera(PDO $pdo, ?string $actual): string {
    $html = '<option value="">— Sin carrera —</option>';
    $nombres = array_column(listarCarreras($pdo), 'nombre');
    if ($actual !== null && $actual !== '' && !in_array($actual, $nombres, true)) {
        $nombres[] = $actual;
    }
    foreach ($nombres as $n) {
        $sel = ($n === $actual) ? ' selected' : '';
        $html .= '<option value="' . htmlspecialchars($n) . '"' . $sel . '>' . htmlspecialchars($n) . '</option>';
    }
    return $html;
}
