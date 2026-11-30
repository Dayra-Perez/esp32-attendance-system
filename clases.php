<?php
// =========================================================================
// ADMIN · CLASES (horarios)
// Una "clase" aquí es un curso: materia + docente + grupo, que se imparte en
// uno o varios días (cada día es una fila de la tabla `clases`).
// Reglas: cuatrimestres 1-10, grupos N-1 / N-2, una caja ESP32 por aula
// (la misma caja sirve para todas las clases de esa aula).
// =========================================================================
session_start();
define('AREA_ADMIN', true);
require_once __DIR__ . '/includes/conexion.php';
require_once __DIR__ . '/api/attendance_helper.php';
require_once __DIR__ . '/includes/carreras.php';
require_once __DIR__ . '/includes/reglas.php';
require_once __DIR__ . '/includes/docente_datos.php';

if (!isset($_SESSION['usuario'])) { header('Location: login.php'); exit; }
$user = $_SESSION['usuario'];
if ($user['rol'] !== 'administrativo') { header('Location: index.php'); exit; }

$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$error = '';
$aviso = '';
$vista = $_GET['vista'] ?? 'lista';
if (!in_array($vista, ['lista', 'nueva', 'editar', 'periodo'], true)) $vista = 'lista';

$DIAS = ['lunes' => 'Lun', 'martes' => 'Mar', 'miercoles' => 'Mié', 'jueves' => 'Jue', 'viernes' => 'Vie'];
$avisos = ['guardada' => 'Clase guardada y alumnos del grupo inscritos.', 'actualizada' => 'Clase actualizada.', 'eliminada' => 'Clase eliminada del horario. Las asistencias previas se conservan.', 'periodo' => 'Periodo del cuatrimestre guardado.'];
if (isset($avisos[$_GET['ok'] ?? ''])) $aviso = $avisos[$_GET['ok']];
// Aviso de cambio de horario/materia: se muestra una sola vez, justo después de guardar el cambio
$avisoCambio = $_SESSION['aviso_cambio_clase'] ?? '';
unset($_SESSION['aviso_cambio_clase']);

/** Días de la semana (sin repetir) en que se imparte un curso: "Lun Mar Mié". */
function diasDelCurso(array $filas, array $DIAS): string {
    $dias = array_unique(array_column($filas, 'dia_semana'));
    $orden = array_keys($DIAS);
    usort($dias, fn($a, $b) => array_search($a, $orden, true) <=> array_search($b, $orden, true));
    return implode(' ', array_map(fn($d) => $DIAS[$d] ?? $d, $dias));
}

$form = ['carrera' => '', 'materia' => '', 'materia_otra' => '', 'docente' => '', 'grupo' => '', 'aula' => '', 'caja' => '',
         'hora_inicio' => '', 'hora_fin' => '', 'dias' => []];

/** Choque de horario del docente o del aula (excluye las filas indicadas). */
function choqueHorario(PDO $pdo, string $docente, string $aula, string $dia, string $ini, string $fin, array $excluir): string {
    $ex = $excluir ? ' AND id NOT IN (' . implode(',', array_map('intval', $excluir)) . ')' : '';
    $s = $pdo->prepare("SELECT nombre_materia, hora_inicio, hora_fin FROM clases
                        WHERE docente_id = :d AND dia_semana = :dia AND hora_inicio < :fin AND hora_fin > :ini $ex LIMIT 1");
    $s->execute(['d' => $docente, 'dia' => $dia, 'ini' => $ini, 'fin' => $fin]);
    if ($c = $s->fetch()) {
        return 'Ese docente ya tiene "' . $c['nombre_materia'] . '" el ' . $dia . ' de ' . substr($c['hora_inicio'], 0, 5) . ' a ' . substr($c['hora_fin'], 0, 5) . '.';
    }
    if ($aula !== '') {
        $s = $pdo->prepare("SELECT nombre_materia, hora_inicio, hora_fin FROM clases
                            WHERE aula = :a AND dia_semana = :dia AND hora_inicio < :fin AND hora_fin > :ini $ex LIMIT 1");
        $s->execute(['a' => $aula, 'dia' => $dia, 'ini' => $ini, 'fin' => $fin]);
        if ($c = $s->fetch()) {
            return 'El aula ' . $aula . ' ya está ocupada por "' . $c['nombre_materia'] . '" el ' . $dia . ' de ' . substr($c['hora_inicio'], 0, 5) . ' a ' . substr($c['hora_fin'], 0, 5) . '.';
        }
    }
    return '';
}

/** Inscribe a los alumnos activos del mismo grupo/cuatrimestre/carrera. */
function inscribirGrupo(PDO $pdo, int $claseId, ?string $carrera, int $cuatri, int $grupo): void {
    $sql = "INSERT IGNORE INTO inscripciones (clase_id, alumno_id)
            SELECT :c, matricula FROM usuarios
            WHERE rol = 'alumno' AND estado = 'activo' AND semestre = :s AND grupo = :g";
    $p = ['c' => $claseId, 's' => $cuatri, 'g' => (string)$grupo];
    if ($carrera) { $sql .= " AND carrera = :ca"; $p['ca'] = $carrera; }
    $pdo->prepare($sql)->execute($p);
}

try {
    asegurarTablaAulas($pdo);
    asegurarColumnasCajas($pdo);

    $plan = planesDeEstudio($pdo);
    $periodo = periodoVigente($pdo);
    $carrerasLista = array_column(listarCarreras($pdo), 'nombre');

    // Cajas con aula (una por aula)
    $cajas = $pdo->query("SELECT device_id, aula, estado FROM dispositivos WHERE aula IS NOT NULL AND aula <> '' ORDER BY LENGTH(aula), aula")->fetchAll();
    $docentesAct = $pdo->query("SELECT matricula, nombre, carrera FROM usuarios WHERE rol = 'docente' AND estado = 'activo' ORDER BY nombre")->fetchAll();

    // Cursos (agrupados por materia + docente + carrera + cuatrimestre + grupo)
    $filas = $pdo->query("SELECT c.*, u.nombre AS docente_nombre FROM clases c LEFT JOIN usuarios u ON u.matricula = c.docente_id
                          ORDER BY c.nombre_materia, c.semestre, c.grupo, FIELD(c.dia_semana,'lunes','martes','miercoles','jueves','viernes'), c.hora_inicio")->fetchAll();
    $cursos = [];
    foreach ($filas as $r) {
        $k = implode('|', [$r['nombre_materia'], $r['docente_id'], $r['carrera'], $r['semestre'], $r['grupo']]);
        if (!isset($cursos[$k])) {
            $cursos[$k] = ['clave' => md5($k), 'materia' => $r['nombre_materia'], 'docente_id' => $r['docente_id'],
                           'docente' => $r['docente_nombre'] ?: $r['docente_id'], 'carrera' => $r['carrera'],
                           'semestre' => $r['semestre'], 'grupo' => $r['grupo'], 'aula' => $r['aula'], 'filas' => []];
        }
        $cursos[$k]['filas'][] = $r;
    }

    // ---------------------------------------------------------------------
    // ACCIONES
    // ---------------------------------------------------------------------
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $accion = $_POST['accion'] ?? '';
        $ids = array_values(array_filter(array_map('intval', explode(',', $_POST['ids'] ?? ''))));

        if ($accion === 'periodo') {
            $vista = 'periodo';
            $pn = mb_substr(trim($_POST['nombre'] ?? ''), 0, 60) ?: 'Cuatrimestre';
            $pi = trim($_POST['fecha_inicio'] ?? ''); $pf = trim($_POST['fecha_fin'] ?? '');
            $okI = DateTime::createFromFormat('Y-m-d', $pi); $okF = DateTime::createFromFormat('Y-m-d', $pf);
            if (!$okI || $okI->format('Y-m-d') !== $pi || !$okF || $okF->format('Y-m-d') !== $pf) {
                $error = 'Indica la fecha de inicio y la fecha de cierre.';
            } elseif ($pf <= $pi) {
                $error = 'La fecha de cierre debe ser posterior a la de inicio.';
            } else {
                $pdo->exec("UPDATE periodos SET activo = 0");
                $pdo->prepare("INSERT INTO periodos (nombre, fecha_inicio, fecha_fin, activo) VALUES (:n, :i, :f, 1)")
                    ->execute(['n' => $pn, 'i' => $pi, 'f' => $pf]);
                header('Location: clases.php?vista=periodo&ok=periodo');
                exit;
            }
        }

        if ($accion === 'eliminar') {
            if ($ids) {
                $in = implode(',', $ids);
                $pdo->exec("DELETE FROM clases WHERE id IN ($in)");
            }
            header('Location: clases.php?ok=eliminada');
            exit;
        }

        if ($accion === 'guardar' || $accion === 'actualizar') {
            $vista = $accion === 'guardar' ? 'nueva' : 'editar';
            $form = [
                'carrera' => trim($_POST['carrera'] ?? ''),
                'materia' => trim($_POST['materia'] ?? ''),
                'materia_otra' => trim($_POST['materia_otra'] ?? ''),
                'docente' => trim($_POST['docente'] ?? ''),
                'grupo' => trim($_POST['grupo'] ?? ''),
                'aula' => trim($_POST['aula'] ?? ''),
                'caja' => trim($_POST['caja'] ?? ''),
                'hora_inicio' => trim($_POST['hora_inicio'] ?? ''),
                'hora_fin' => trim($_POST['hora_fin'] ?? ''),
                'dias' => array_values(array_intersect(array_keys($DIAS), (array)($_POST['dias'] ?? []))),
            ];
            $materia = $form['materia'] === '__otra' ? $form['materia_otra'] : $form['materia'];
            $okGrupo = preg_match('/^(\d{1,2})-(\d)$/', $form['grupo'], $mg) ? validarCuatriGrupo($mg[1], $mg[2]) : 'Elige el grupo (por ejemplo 3-1 o 3-2).';
            $cuatri = $mg[1] ?? 0; $grp = $mg[2] ?? 0;

            // Aula / caja: la caja manda, y debe pertenecer al aula elegida
            $aula = $form['aula'];
            $cajaSel = null;
            foreach ($cajas as $c) { if ($c['device_id'] === $form['caja']) $cajaSel = $c; }
            $aulaOriginal = '';
            if ($accion === 'actualizar') {
                foreach ($cursos as $c) { if (array_column($c['filas'], 'id') == $ids) $aulaOriginal = (string)$c['aula']; }
            }

            $st = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE matricula = :m AND rol = 'docente' AND estado = 'activo'");
            $st->execute(['m' => $form['docente']]);
            $docenteOk = (int)$st->fetchColumn() > 0;

            $materiaOriginal = '';
            if ($accion === 'actualizar') {
                foreach ($cursos as $c) { if (array_column($c['filas'], 'id') == $ids) $materiaOriginal = $c['materia']; }
            }
            $materiasPlan = [];
            if (!$okGrupo && $form['carrera'] !== '' && !empty($plan[$form['carrera']][(int)$cuatri])) {
                $materiasPlan = array_column($plan[$form['carrera']][(int)$cuatri], 'materia');
            }
            $docCarrera = null;
            foreach ($docentesAct as $dd) { if ($dd['matricula'] === $form['docente']) $docCarrera = $dd['carrera']; }

            if ($accion === 'guardar' && $form['carrera'] === '') {
                $error = 'Elige la carrera.';
            } elseif ($materia === '' || mb_strlen($materia) > 100) {
                $error = 'Elige o escribe la materia.';
            } elseif ($materiasPlan && !in_array($materia, $materiasPlan, true) && $materia !== $materiaOriginal) {
                $error = 'Esa materia no pertenece al cuatrimestre ' . $cuatri . ' de la carrera elegida.';
            } elseif (!$docenteOk) {
                $error = 'Elige un docente activo.';
            } elseif ($docCarrera && $form['carrera'] !== '' && $docCarrera !== $form['carrera']) {
                $error = 'Ese docente está asignado a otra carrera.';
            } elseif ($okGrupo) {
                $error = $okGrupo;
            } elseif (!$form['dias']) {
                $error = 'Marca al menos un día de clase.';
            } elseif (!preg_match('/^\d{2}:\d{2}$/', $form['hora_inicio']) || !preg_match('/^\d{2}:\d{2}$/', $form['hora_fin']) || $form['hora_fin'] <= $form['hora_inicio']) {
                $error = 'Indica la hora de inicio y una hora final posterior.';
            } elseif ((!in_array($form['hora_inicio'], array_column(HORAS_CLASE, 0), true) && $form['hora_inicio'] !== trim($_POST['orig_inicio'] ?? ''))
                   || (!in_array($form['hora_fin'], array_column(HORAS_CLASE, 1), true) && $form['hora_fin'] !== trim($_POST['orig_fin'] ?? ''))) {
                $error = 'Elige las horas del menú.';
            } elseif ($cajaSel) {
                if ($cajaSel['estado'] !== 'activo') $error = 'La caja ' . $cajaSel['device_id'] . ' está inactiva.';
                $aula = $cajaSel['aula'];
                if ($form['aula'] !== '' && $form['aula'] !== $aula) $error = 'La caja ' . $cajaSel['device_id'] . ' está en el aula ' . $aula . ', no en ' . $form['aula'] . '.';
            } elseif ($accion === 'actualizar' && $aulaOriginal !== '' && $form['aula'] === $aulaOriginal && !cajaDeAula($pdo, $aulaOriginal)) {
                $aula = $aulaOriginal; // aula antigua sin caja: se respeta mientras no se cambie
            } else {
                $error = 'Elige la caja asignada (el aula debe tener una ESP32 registrada).';
            }

            if (!$error) {
                $pdo->beginTransaction();
                $horasOrig = [trim($_POST['orig_inicio'] ?? ''), trim($_POST['orig_fin'] ?? '')];
                $tocarHoras = $accion === 'guardar' || $horasOrig !== [$form['hora_inicio'], $form['hora_fin']];
                $ini = $form['hora_inicio'] . ':00'; $fin = $form['hora_fin'] . ':59';
                $carrera = $form['carrera'] !== '' ? $form['carrera'] : null;

                if ($accion === 'guardar') {
                    $dup = $pdo->prepare("SELECT COUNT(*) FROM clases WHERE nombre_materia = :m AND docente_id = :d AND semestre = :s AND grupo = :g AND carrera <=> :c");
                    $dup->execute(['m' => $materia, 'd' => $form['docente'], 's' => $cuatri, 'g' => (string)$grp, 'c' => $carrera]);
                    if ((int)$dup->fetchColumn() > 0) $error = 'Esa clase ya existe para ese docente y grupo: ábrela con Detalles para editarla.';
                }
                // Choques de horario por cada día
                if (!$error) {
                    foreach ($form['dias'] as $dia) {
                        $ch = choqueHorario($pdo, $form['docente'], $aula, $dia, $ini, $fin, $accion === 'actualizar' ? $ids : []);
                        if ($ch) { $error = $ch; break; }
                    }
                }

                if ($error) {
                    $pdo->rollBack();
                } else {
                    if ($accion === 'actualizar') {
                        $existentes = $pdo->query("SELECT id, dia_semana FROM clases WHERE id IN (" . implode(',', $ids ?: [0]) . ")")->fetchAll(PDO::FETCH_KEY_PAIR);
                        $base = $ids[0] ?? 0;
                        foreach ($existentes as $id => $dia) {
                            if (!in_array($dia, $form['dias'], true)) { $pdo->prepare("DELETE FROM clases WHERE id = :i")->execute(['i' => $id]); }
                        }
                        $sql = "UPDATE clases SET nombre_materia = :m, docente_id = :d, aula = :a, carrera = :c, grupo = :g, semestre = :s"
                             . ($tocarHoras ? ", hora_inicio = :i, hora_fin = :f" : "") . " WHERE id = :id";
                        foreach ($existentes as $id => $dia) {
                            if (!in_array($dia, $form['dias'], true)) continue;
                            $p = ['m' => $materia, 'd' => $form['docente'], 'a' => $aula, 'c' => $carrera, 'g' => (string)$grp, 's' => $cuatri, 'id' => $id];
                            if ($tocarHoras) { $p['i'] = $ini; $p['f'] = $fin; }
                            $pdo->prepare($sql)->execute($p);
                        }
                        foreach ($form['dias'] as $dia) {
                            if (in_array($dia, $existentes, true)) continue;
                            $pdo->prepare("INSERT INTO clases (nombre_materia, docente_id, dia_semana, hora_inicio, hora_fin, aula, carrera, grupo, semestre)
                                           VALUES (:m, :d, :dia, :i, :f, :a, :c, :g, :s)")
                                ->execute(['m' => $materia, 'd' => $form['docente'], 'dia' => $dia, 'i' => $ini, 'f' => $fin, 'a' => $aula, 'c' => $carrera, 'g' => (string)$grp, 's' => $cuatri]);
                            $nuevoId = (int)$pdo->lastInsertId();
                            if ($base) $pdo->prepare("INSERT IGNORE INTO inscripciones (clase_id, alumno_id) SELECT :n, alumno_id FROM inscripciones WHERE clase_id = :b")->execute(['n' => $nuevoId, 'b' => $base]);
                        }
                        $pdo->commit();
                        if ($tocarHoras || $materia !== $materiaOriginal) {
                            $diasTxt = implode(', ', array_map(fn($d) => $DIAS[$d] ?? $d, $form['dias']));
                            $_SESSION['aviso_cambio_clase'] = 'A partir de ahora la asistencia de "' . $materia . '" del grupo '
                                . etiquetaCuatriGrupo($cuatri, $grp) . ' se tomará de ' . $form['hora_inicio'] . ' a ' . $form['hora_fin']
                                . ' (' . $diasTxt . ')' . ($aula !== '' ? ' en el aula ' . $aula : '') . '.';
                        }
                        header('Location: clases.php?ok=actualizada');
                        exit;
                    }

                    foreach ($form['dias'] as $dia) {
                        $pdo->prepare("INSERT INTO clases (nombre_materia, docente_id, dia_semana, hora_inicio, hora_fin, aula, carrera, grupo, semestre)
                                       VALUES (:m, :d, :dia, :i, :f, :a, :c, :g, :s)")
                            ->execute(['m' => $materia, 'd' => $form['docente'], 'dia' => $dia, 'i' => $ini, 'f' => $fin, 'a' => $aula, 'c' => $carrera, 'g' => (string)$grp, 's' => $cuatri]);
                        inscribirGrupo($pdo, (int)$pdo->lastInsertId(), $carrera, (int)$cuatri, (int)$grp);
                    }
                    $pdo->commit();
                    header('Location: clases.php?ok=guardada');
                    exit;
                }
            }
        }
    }

    // Curso a editar
    $cursoEdit = null;
    if (isset($_GET['curso'])) {
        foreach ($cursos as $c) { if ($c['clave'] === $_GET['curso']) $cursoEdit = $c; }
        if ($cursoEdit) {
            $vista = 'editar';
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $f0 = $cursoEdit['filas'][0];
                $cajaDe = cajaDeAula($pdo, (string)$cursoEdit['aula']);
                $form = ['carrera' => (string)$cursoEdit['carrera'], 'materia' => $cursoEdit['materia'], 'materia_otra' => '',
                         'docente' => $cursoEdit['docente_id'], 'grupo' => etiquetaCuatriGrupo($cursoEdit['semestre'], $cursoEdit['grupo']),
                         'aula' => (string)$cursoEdit['aula'], 'caja' => $cajaDe['device_id'] ?? '',
                         'hora_inicio' => substr($f0['hora_inicio'], 0, 5), 'hora_fin' => substr($f0['hora_fin'], 0, 5),
                         'dias' => array_column($cursoEdit['filas'], 'dia_semana')];
            }
        } else {
            $vista = 'lista';
            $error = $error ?: 'No se encontró esa clase.';
        }
    } elseif ($vista === 'editar') {
        // POST fallido de edición: reconstruir el curso por los ids enviados
        $idsP = array_values(array_filter(array_map('intval', explode(',', $_POST['ids'] ?? ''))));
        foreach ($cursos as $c) { if (array_column($c['filas'], 'id') == $idsP) $cursoEdit = $c; }
        if (!$cursoEdit) $vista = 'lista';
    }

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    $error = mensajeErrorBD($e, 'procesar las clases', $user['rol'] ?? null, 'clases.php');
    $cursos = $cursos ?? []; $cajas = $cajas ?? []; $docentesAct = $docentesAct ?? []; $plan = $plan ?? []; $carrerasLista = $carrerasLista ?? CARRERAS_UPV; $cursoEdit = $cursoEdit ?? null;
}

if ($form['carrera'] !== '' && !in_array($form['carrera'], $carrerasLista, true)) $carrerasLista[] = $form['carrera'];

$horasInicio = array_column(HORAS_CLASE, 0); $horasFin = array_column(HORAS_CLASE, 1);
if ($form['hora_inicio'] !== '' && !in_array($form['hora_inicio'], $horasInicio, true)) { $horasInicio[] = $form['hora_inicio']; sort($horasInicio); }
if ($form['hora_fin'] !== '' && !in_array($form['hora_fin'], $horasFin, true)) { $horasFin[] = $form['hora_fin']; sort($horasFin); }

require_once __DIR__ . '/header.php';
?>
<nav class="al-cards two" aria-label="Clases">
    <a href="clases.php?vista=periodo" class="al-card <?php echo $vista === 'periodo' ? 'selected' : ''; ?>">
        <span class="al-card-icon"><i class="fa-regular fa-calendar-days"></i></span>
        <span class="al-card-text"><small>Periodo del Cuatrimestre</small><strong style="font-size:1rem"><?php echo $h(date('d/m/Y', strtotime($periodo['fecha_inicio'])) . ' - ' . date('d/m/Y', strtotime($periodo['fecha_fin']))); ?></strong></span>
    </a>
    <a href="clases.php?vista=nueva" class="al-card <?php echo $vista === 'nueva' ? 'selected' : ''; ?>">
        <span class="al-card-icon"><i class="fa-solid fa-user-check"></i></span>
        <span class="al-card-text"><span class="al-card-label">Registrar Nueva Clase</span></span>
    </a>
</nav>

<?php if ($aviso): ?><div class="al-alert ok"><i class="fa-solid fa-circle-check"></i> <?php echo $h($aviso); ?></div><?php endif; ?>
<?php if ($avisoCambio): ?>
<div class="al-alert warn" role="alert" id="aviso-cambio-clase"><i class="fa-solid fa-clock-rotate-left"></i>
    <span><strong>Cambio de horario.</strong> <?php echo $h($avisoCambio); ?></span></div>
<script>window.addEventListener('load', function () { alert(<?php echo json_encode('Cambio de horario: ' . $avisoCambio, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>); });</script>
<?php endif; ?>
<?php if ($error): ?><div class="al-alert bad"><i class="fa-solid fa-circle-exclamation"></i> <?php echo $h($error); ?></div><?php endif; ?>

<?php if ($vista === 'lista'): ?>
<section class="al-panel">
    <div class="al-panel-head">
        <div><h1>Clases</h1></div>
        <div class="al-tools">
            <label class="al-search"><i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" id="buscar-tabla" placeholder="Search" autocomplete="off" aria-label="Buscar"></label>
            <label class="al-sort">Sort by :
                <select id="orden-tabla" aria-label="Ordenar">
                    <option value="nuevo">Newest</option><option value="az">A-Z</option><option value="za">Z-A</option>
                </select></label>
        </div>
    </div>
    <div class="al-table-wrap">
        <table class="al-table" id="tabla-ordenable">
            <thead><tr><th>Materia</th><th>Docente</th><th class="c">Grupo</th><th class="c">Aula</th><th class="c">Horario</th><th class="c"></th></tr></thead>
            <tbody>
            <?php foreach ($cursos as $c):
                $f0 = $c['filas'][0];
                $dias = diasDelCurso($c['filas'], $DIAS);
                $maxId = max(array_column($c['filas'], 'id')); ?>
                <tr data-clave="<?php echo $h(mb_strtolower($c['materia'])); ?>" data-num="<?php echo str_pad((string)$maxId, 8, '0', STR_PAD_LEFT); ?>"
                    data-texto="<?php echo $h(mb_strtolower($c['materia'] . ' ' . $c['docente'] . ' ' . etiquetaCuatriGrupo($c['semestre'], $c['grupo']) . ' ' . $c['aula'])); ?>">
                    <td><?php echo $h($c['materia']); ?></td>
                    <td><?php echo $h($c['docente']); ?></td>
                    <td class="c"><?php echo $h(etiquetaGrupo($c['semestre'], $c['grupo'])); ?></td>
                    <td class="c"><?php echo $h($c['aula'] ?: '—'); ?></td>
                    <td class="c"><?php echo substr($f0['hora_inicio'], 0, 5) . ' - ' . substr($f0['hora_fin'], 0, 5); ?><span class="dc-mini"><?php echo $h($dias); ?></span></td>
                    <td class="c"><a href="clases.php?curso=<?php echo $c['clave']; ?>" class="al-btn ghost small" style="background:#fff">Detalles</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="al-empty" id="vacio-tabla" <?php echo $cursos ? 'hidden' : ''; ?>>Todavía no hay clases registradas.</p>
    </div>
</section>

<?php elseif ($vista === 'periodo'): ?>
<section class="al-panel">
    <h1>Periodo del Cuatrimestre</h1>
    <hr class="ad-hr">
    <form method="POST" action="clases.php?vista=periodo" class="al-form" autocomplete="off">
        <input type="hidden" name="accion" value="periodo">
        <div class="ad-grid3">
            <label>Nombre<input type="text" name="nombre" maxlength="60" value="<?php echo $h($_POST['nombre'] ?? $periodo['nombre']); ?>"></label>
            <label>Fecha de Inicio<input type="date" name="fecha_inicio" required value="<?php echo $h($_POST['fecha_inicio'] ?? $periodo['fecha_inicio']); ?>"></label>
            <label>Fecha de Cierre<input type="date" name="fecha_fin" required value="<?php echo $h($_POST['fecha_fin'] ?? $periodo['fecha_fin']); ?>"></label>
        </div>
        <div class="al-actions">
            <span style="display:inline-flex;gap:12px">
                <a href="clases.php" class="al-btn ghost">Cancelar</a>
                <button type="submit" class="al-btn green">Guardar</button>
            </span>
        </div>
    </form>
</section>

<?php else: $editando = $vista === 'editar' && $cursoEdit; ?>
<section class="al-panel">
    <h1><?php echo $editando ? $h($cursoEdit['materia']) : 'Detalles del Registro'; ?></h1>
    <?php if ($editando): ?><a href="clases.php" class="ad-back"><i class="fa-solid fa-arrow-left"></i> Clases</a><?php endif; ?>
    <hr class="ad-hr">
    <form method="POST" action="<?php echo $editando ? 'clases.php?curso=' . $h($cursoEdit['clave']) : 'clases.php?vista=nueva'; ?>" class="al-form" id="form-clase" autocomplete="off">
        <input type="hidden" name="accion" value="<?php echo $editando ? 'actualizar' : 'guardar'; ?>">
        <?php if ($editando): ?>
            <input type="hidden" name="ids" value="<?php echo $h(implode(',', array_column($cursoEdit['filas'], 'id'))); ?>">
            <input type="hidden" name="orig_inicio" value="<?php echo $h(substr($cursoEdit['filas'][0]['hora_inicio'], 0, 5)); ?>">
            <input type="hidden" name="orig_fin" value="<?php echo $h(substr($cursoEdit['filas'][0]['hora_fin'], 0, 5)); ?>">
        <?php endif; ?>

        <div class="ad-grid3">
            <label>Carrera
                <select name="carrera" id="f-carrera" <?php echo $editando ? '' : 'required'; ?>>
                    <option value=""></option>
                    <?php foreach ($carrerasLista as $n): ?><option value="<?php echo $h($n); ?>" <?php echo $form['carrera'] === $n ? 'selected' : ''; ?>><?php echo $h($n); ?></option><?php endforeach; ?>
                </select>
            </label>
            <label>Grupo
                <select name="grupo" id="f-grupo" required>
                    <option value=""></option>
                    <?php foreach (listaGrupos() as $g): ?><option value="<?php echo $g['valor']; ?>" <?php echo $form['grupo'] === $g['valor'] ? 'selected' : ''; ?>><?php echo $g['valor']; ?></option><?php endforeach; ?>
                </select>
            </label>
            <label>Materia
                <select name="materia" id="f-materia" required data-actual="<?php echo $h($form['materia']); ?>"></select>
                <input type="text" name="materia_otra" id="f-materia-otra" maxlength="100" hidden value="<?php echo $h($form['materia_otra']); ?>">
            </label>
        </div>

        <div class="ad-grid3">
            <label>Docente
                <select name="docente" id="f-docente" required>
                    <option value=""></option>
                    <?php foreach ($docentesAct as $d): ?><option value="<?php echo $h($d['matricula']); ?>" data-carrera="<?php echo $h($d['carrera']); ?>" <?php echo $form['docente'] === $d['matricula'] ? 'selected' : ''; ?>><?php echo $h($d['nombre']); ?></option><?php endforeach; ?>
                </select>
            </label>
            <label>Caja Asignada
                <select name="caja" id="f-caja">
                    <option value=""></option>
                    <?php foreach ($cajas as $c): ?><option value="<?php echo $h($c['device_id']); ?>" data-aula="<?php echo $h($c['aula']); ?>" <?php echo $form['caja'] === $c['device_id'] ? 'selected' : ''; ?>><?php echo $h($c['device_id']); ?></option><?php endforeach; ?>
                </select>
            </label>
            <label>Aula
                <select name="aula" id="f-aula">
                    <option value=""></option>
                    <?php $aulasConCaja = array_column($cajas, 'aula');
                    foreach ($aulasConCaja as $a): ?><option value="<?php echo $h($a); ?>" <?php echo $form['aula'] === $a ? 'selected' : ''; ?>><?php echo $h($a); ?></option><?php endforeach; ?>
                    <?php if ($form['aula'] !== '' && !in_array($form['aula'], $aulasConCaja, true)): ?>
                        <option value="<?php echo $h($form['aula']); ?>" selected><?php echo $h($form['aula']); ?> (sin caja)</option>
                    <?php endif; ?>
                </select>
            </label>
        </div>

        <div class="ad-grid3">
            <label>Hora de Inicio
                <select name="hora_inicio" required>
                    <option value=""></option>
                    <?php foreach ($horasInicio as $v): ?><option value="<?php echo $v; ?>" <?php echo $form['hora_inicio'] === $v ? 'selected' : ''; ?>><?php echo $v; ?></option><?php endforeach; ?>
                </select></label>
            <label>Hora Final
                <select name="hora_fin" required>
                    <option value=""></option>
                    <?php foreach ($horasFin as $v): ?><option value="<?php echo $v; ?>" <?php echo $form['hora_fin'] === $v ? 'selected' : ''; ?>><?php echo $v; ?></option><?php endforeach; ?>
                </select></label>
            <div><span style="font-size:.8rem;font-weight:600;display:block;margin-bottom:7px">Días</span>
                <div class="ad-days">
                    <?php foreach ($DIAS as $k => $lbl): ?>
                        <label><input type="checkbox" name="dias[]" value="<?php echo $k; ?>" <?php echo in_array($k, $form['dias'], true) ? 'checked' : ''; ?>> <?php echo $lbl; ?></label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="al-actions <?php echo $editando ? 'between' : ''; ?>">
            <?php if ($editando): ?>
                <button type="submit" form="form-eliminar" class="al-btn danger" onclick="return confirm('¿Eliminar esta clase del horario?')"><i class="fa-regular fa-trash-can"></i> Eliminar</button>
            <?php endif; ?>
            <span style="display:inline-flex;gap:12px">
                <a href="clases.php" class="al-btn ghost">Cancelar</a>
                <button type="submit" class="al-btn green">Guardar</button>
            </span>
        </div>
    </form>
    <?php if ($editando): ?>
    <form method="POST" action="clases.php" id="form-eliminar">
        <input type="hidden" name="accion" value="eliminar">
        <input type="hidden" name="ids" value="<?php echo $h(implode(',', array_column($cursoEdit['filas'], 'id'))); ?>">
    </form>
    <?php endif; ?>
</section>
<script>
(function () {
    var PLAN = <?php echo json_encode($plan, JSON_UNESCAPED_UNICODE); ?>;
    var car = document.getElementById('f-carrera'), gr = document.getElementById('f-grupo'), mat = document.getElementById('f-materia'),
        otra = document.getElementById('f-materia-otra'), caja = document.getElementById('f-caja'), aula = document.getElementById('f-aula');
    var actual = mat.dataset.actual || '';
    function llenarMaterias(conservar) {
        var cuatri = parseInt((gr.value || '').split('-')[0], 10), lista = [];
        var p = PLAN[car.value];
        if (p && cuatri && p[cuatri]) lista = p[cuatri].map(function (m) { return m.materia; });
        var sel = conservar || mat.value;
        var hay = lista.length > 0;
        mat.innerHTML = '<option value="">' + '' + '</option>';
        if (sel && sel !== '__otra' && lista.indexOf(sel) === -1 && actual === sel) lista.unshift(sel);
        lista.forEach(function (m) { var o = document.createElement('option'); o.value = m; o.textContent = m; if (m === sel) o.selected = true; mat.appendChild(o); });
        // "Otra materia" solo cuando esa carrera/cuatrimestre no tiene plan cargado
        if (!hay && car.value && cuatri) { var oo = document.createElement('option'); oo.value = '__otra'; oo.textContent = 'Otra materia…'; if (sel === '__otra') oo.selected = true; mat.appendChild(oo); }
        mostrarOtra();
    }
    function mostrarOtra() { otra.hidden = mat.value !== '__otra'; otra.required = mat.value === '__otra'; }
    var doc = document.getElementById('f-docente');
    function filtrarDocentes() {
        for (var i = 0; i < doc.options.length; i++) {
            var o = doc.options[i], c = o.dataset.carrera;
            var ok = !o.value || !c || !car.value || c === car.value;
            o.hidden = !ok; o.disabled = !ok;
        }
        if (doc.selectedOptions[0] && doc.selectedOptions[0].disabled) doc.value = '';
    }
    car.addEventListener('change', function () { llenarMaterias(''); filtrarDocentes(); });
    gr.addEventListener('change', function () { llenarMaterias(''); });
    mat.addEventListener('change', mostrarOtra);
    caja.addEventListener('change', function () {
        var o = caja.options[caja.selectedIndex]; if (o && o.dataset.aula) aula.value = o.dataset.aula;
    });
    aula.addEventListener('change', function () {
        for (var i = 0; i < caja.options.length; i++) if (caja.options[i].dataset.aula === aula.value) { caja.selectedIndex = i; return; }
        caja.selectedIndex = 0;
    });
    llenarMaterias(actual);
    filtrarDocentes();
})();
</script>
<?php endif; ?>

<script src="public/docente.js"></script>
<?php require_once __DIR__ . '/footer.php'; ?>
