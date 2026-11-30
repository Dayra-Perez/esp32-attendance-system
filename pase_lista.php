<?php
session_start();
require_once __DIR__ . '/includes/conexion.php';
require_once __DIR__ . '/api/attendance_helper.php';

// Verificar sesión
if (!isset($_SESSION['usuario'])) {
    header("Location: login.php");
    exit;
}

$user = $_SESSION['usuario'];
$rol = $user['rol'];

// Solo docentes y administrativos
if (!in_array($rol, ['docente', 'administrativo'], true)) {
    header("Location: index.php");
    exit;
}

$error = '';
$success = '';

$esDocente = ($rol === 'docente');

/**
 * Comprueba que la clase le pertenezca al docente en sesión.
 */
function claseDelDocente($pdo, $claseId, $matricula, $esDocente) {
    $sql = "SELECT c.*, u.nombre AS docente_nombre FROM clases c
            JOIN usuarios u ON u.matricula = c.docente_id
            WHERE c.id = :id";
    $params = ['id' => $claseId];

    if ($esDocente) {
        $sql .= " AND c.docente_id = :docente";
        $params['docente'] = $matricula;
    }

    $stmt = $pdo->prepare($sql . " LIMIT 1");
    $stmt->execute($params);
    return $stmt->fetch() ?: null;
}

// -------------------------------------------------------------------------
// ACCIONES: marcar asistencia manualmente
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $claseId  = (int)($_POST['clase_id'] ?? 0);
    $fecha    = $_POST['fecha'] ?? fechaHoy();
    $alumnoId = trim($_POST['alumno_id'] ?? '');
    $estado   = $_POST['estado'] ?? '';
    $accion   = $_POST['accion'] ?? '';
    $bloque   = max(0, (int)($_POST['bloque'] ?? 0));

    $clase = claseDelDocente($pdo, $claseId, $user['matricula'], $esDocente);

    if (!$clase) {
        $error = 'No tienes permiso para pasar lista en esa clase.';
    } elseif (in_array($accion, ['inhabil', 'quitar_inhabil'], true)) {
        // El docente decide si un día no cuenta (suspensión, puente, paro...)
        $diasNum = ['lunes' => 1, 'martes' => 2, 'miercoles' => 3, 'jueves' => 4, 'viernes' => 5];
        $fechaOk = DateTime::createFromFormat('Y-m-d', $fecha);
        $fechaOk = $fechaOk && $fechaOk->format('Y-m-d') === $fecha;

        if (!$fechaOk) {
            $error = 'Indica una fecha válida.';
        } elseif ((int)date('N', strtotime($fecha)) !== ($diasNum[$clase['dia_semana']] ?? 0)) {
            $error = 'El ' . date('d/m/Y', strtotime($fecha)) . ' no cae en ' . $clase['dia_semana']
                   . ', que es el día de esta clase.';
        } else {
            try {
                if ($accion === 'quitar_inhabil') {
                    $pdo->prepare("DELETE FROM dias_inhabiles WHERE clase_id = :c AND fecha = :f")
                        ->execute(['c' => $claseId, 'f' => $fecha]);
                    $success = 'El ' . date('d/m/Y', strtotime($fecha)) . ' vuelve a contar como día de clase.';
                } else {
                    $pdo->beginTransaction();
                    $pdo->prepare("
                        INSERT INTO dias_inhabiles (clase_id, fecha, motivo, marcado_por)
                        VALUES (:c, :f, :m, :u)
                        ON DUPLICATE KEY UPDATE motivo = VALUES(motivo), marcado_por = VALUES(marcado_por)
                    ")->execute([
                        'c' => $claseId, 'f' => $fecha,
                        'm' => mb_substr(trim($_POST['motivo'] ?? ''), 0, 150) ?: null,
                        'u' => $user['matricula'],
                    ]);
                    // Las faltas de ese día ya no aplican; las asistencias que sí se tomaron se conservan
                    $pdo->prepare("DELETE FROM asistencias WHERE clase_id = :c AND fecha = :f AND estado = 'falta'")
                        ->execute(['c' => $claseId, 'f' => $fecha]);
                    $pdo->commit();
                    $success = 'El ' . date('d/m/Y', strtotime($fecha)) . ' quedó como día inhábil: no cuenta para el porcentaje de nadie.';
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = mensajeErrorBD($e, 'guardar el día inhábil', $user['rol'] ?? null, 'pase_lista.php');
            }
        }
    } elseif (!in_array($estado, ['presente', 'retardo', 'falta', 'justificado'], true)) {
        $error = 'El estado seleccionado no es válido.';
    } else {
        try {
            // ¿Ya hay un registro de ese alumno en esa clase y fecha?
            $stmt = $pdo->prepare("
                SELECT id FROM asistencias
                WHERE usuario_id = :alumno AND clase_id = :clase AND fecha = :fecha AND bloque = :bloque
                LIMIT 1
            ");
            $stmt->execute(['alumno' => $alumnoId, 'clase' => $claseId, 'fecha' => $fecha, 'bloque' => $bloque]);
            $existente = $stmt->fetchColumn();

            if ($accion === 'quitar') {
                if ($existente) {
                    $pdo->prepare("DELETE FROM asistencias WHERE id = :id")->execute(['id' => $existente]);
                    $success = 'Registro eliminado.';
                } else {
                    $error = 'Ese alumno no tenía registro en esta fecha.';
                }
            } elseif ($existente) {
                $stmt = $pdo->prepare("
                    UPDATE asistencias
                    SET estado = :estado, tipo = 'AUTORIZADO_DOCENTE', docente_autorizo_id = :docente
                    WHERE id = :id
                ");
                $stmt->execute(['estado' => $estado, 'docente' => $user['matricula'], 'id' => $existente]);
                $success = 'Asistencia actualizada a "' . $estado . '".';
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO asistencias (usuario_id, clase_id, fecha, hora, bloque, tipo, estado, docente_autorizo_id)
                    VALUES (:alumno, :clase, :fecha, :hora, :bloque, 'AUTORIZADO_DOCENTE', :estado, :docente)
                ");
                $stmt->execute([
                    'alumno' => $alumnoId,
                    'clase' => $claseId,
                    'fecha' => $fecha,
                    'bloque' => $bloque,
                    'hora' => ($fecha === fechaHoy()) ? horaAhora() : $clase['hora_inicio'],
                    'estado' => $estado,
                    'docente' => $user['matricula'],
                ]);
                $success = 'Asistencia registrada como "' . $estado . '".';
            }
        } catch (PDOException $e) {
            $error = mensajeErrorBD($e, 'guardar el pase de lista', $user['rol'] ?? null, 'pase_lista.php');
        }
    }

    // Mantener la vista donde estaba
    $_GET['clase_id'] = $claseId;
    $_GET['fecha'] = $fecha;
    $_GET['grupo'] = $_POST['grupo'] ?? '';
}

// -------------------------------------------------------------------------
// DATOS
// -------------------------------------------------------------------------
$claseSeleccionada = null;
$listaAlumnos = [];
$diaInhabil = false;
$motivoInhabil = null;
$statsCurso = ['sesiones' => 0, 'alumnos' => []];
$resumen = ['presente' => 0, 'retardo' => 0, 'falta' => 0, 'justificado' => 0, 'sin_registro' => 0];

$fechaConsulta = $_GET['fecha'] ?? fechaHoy();
$bloqueSel = max(0, (int)($_GET['bloque'] ?? 0));

try {
    // Clases del docente (o todas, si es administrativo)
    if ($esDocente) {
        $stmt = $pdo->prepare("
            SELECT c.*, (SELECT COUNT(*) FROM inscripciones i WHERE i.clase_id = c.id) AS inscritos
            FROM clases c
            WHERE c.docente_id = :docente
            ORDER BY FIELD(c.dia_semana,'lunes','martes','miercoles','jueves','viernes'), c.hora_inicio
        ");
        $stmt->execute(['docente' => $user['matricula']]);
        $misClases = $stmt->fetchAll();
    } else {
        $misClases = $pdo->query("
            SELECT c.*, (SELECT COUNT(*) FROM inscripciones i WHERE i.clase_id = c.id) AS inscritos
            FROM clases c
            ORDER BY FIELD(c.dia_semana,'lunes','martes','miercoles','jueves','viernes'), c.hora_inicio
        ")->fetchAll();
    }

    // Grupos disponibles y filtro opcional para acotar el selector de clases
    $gruposDisponibles = array_values(array_unique(array_filter(array_column($misClases, 'grupo'), 'strlen')));
    sort($gruposDisponibles);
    $grupoFiltro = trim($_GET['grupo'] ?? '');
    if ($grupoFiltro !== '') {
        $misClases = array_values(array_filter($misClases, fn($c) => (string)$c['grupo'] === $grupoFiltro));
    }

    $claseId = isset($_GET['clase_id']) ? (int)$_GET['clase_id'] : 0;

    if ($claseId > 0) {
        $claseSeleccionada = claseDelDocente($pdo, $claseId, $user['matricula'], $esDocente);

        if (!$claseSeleccionada) {
            $error = $error ?: 'Esa clase no está entre las tuyas.';
        } else {
            generarFaltasParaClaseYFecha($pdo, $claseId, $fechaConsulta);

            $stmt = $pdo->prepare("SELECT motivo FROM dias_inhabiles WHERE clase_id = :c AND fecha = :f");
            $stmt->execute(['c' => $claseId, 'f' => $fechaConsulta]);
            $filaInhabil = $stmt->fetch();
            $diaInhabil = $filaInhabil !== false;
            $motivoInhabil = $diaInhabil ? $filaInhabil['motivo'] : null;

            // Porcentaje de cada alumno sobre todo el curso (todos los días de la misma materia y grupo)
            $stmt = $pdo->prepare("
                SELECT id FROM clases
                WHERE docente_id = :d AND nombre_materia = :n
                  AND carrera <=> :c AND grupo <=> :g AND semestre <=> :s
            ");
            $stmt->execute([
                'd' => $claseSeleccionada['docente_id'], 'n' => $claseSeleccionada['nombre_materia'],
                'c' => $claseSeleccionada['carrera'], 'g' => $claseSeleccionada['grupo'],
                's' => $claseSeleccionada['semestre'],
            ]);
            $statsCurso = estadisticasCurso($pdo, $stmt->fetchAll(PDO::FETCH_COLUMN));
            $stmt = $pdo->prepare("
                SELECT u.matricula, u.nombre, u.grupo, u.semestre, u.tarjeta_rfid,
                       a.estado, a.hora, a.tipo, a.dispositivo_id,
                       d.nombre AS autorizo_nombre
                FROM inscripciones i
                JOIN usuarios u ON u.matricula = i.alumno_id
                LEFT JOIN asistencias a
                       ON a.usuario_id = u.matricula AND a.clase_id = i.clase_id AND a.fecha = :fecha AND a.bloque = :bloque
                LEFT JOIN usuarios d ON d.matricula = a.docente_autorizo_id
                WHERE i.clase_id = :clase_id
                ORDER BY u.nombre ASC
            ");
            $stmt->execute(['fecha' => $fechaConsulta, 'bloque' => $bloqueSel, 'clase_id' => $claseId]);
            $listaAlumnos = $stmt->fetchAll();

            foreach ($listaAlumnos as $al) {
                $clave = $al['estado'] ?: 'sin_registro';
                if (isset($resumen[$clave])) {
                    $resumen[$clave]++;
                }
            }
        }
    }
} catch (PDOException $e) {
    $error = mensajeErrorBD($e, 'cargar el pase de lista', $user['rol'] ?? null, 'pase_lista.php');
    $misClases = [];
}

require_once __DIR__ . '/header.php';
?>

<div class="top-bar">
    <div class="page-title">
        <h2>Pase de Lista</h2>
        <p>Consulta quién registró asistencia en cada sesión y corrige manualmente lo que haga falta.</p>
    </div>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger">
        <i class="fa-solid fa-circle-exclamation"></i>
        <span><?php echo htmlspecialchars($error); ?></span>
    </div>
<?php endif; ?>

<?php if (!empty($success)): ?>
    <div class="alert alert-success">
        <i class="fa-solid fa-circle-check"></i>
        <span><?php echo htmlspecialchars($success); ?></span>
    </div>
<?php endif; ?>

<!-- SELECTOR -->
<div class="filter-card">
    <form action="pase_lista.php" method="GET">
        <div class="filter-grid">
            <div class="form-group" style="margin-bottom: 0;">
                <label for="grupo">GRUPO</label>
                <select id="grupo" name="grupo" class="form-select" onchange="this.form.clase_id.value=''; this.form.submit()">
                    <option value="">Todos los grupos</option>
                    <?php foreach (($gruposDisponibles ?? []) as $g): ?>
                        <option value="<?php echo htmlspecialchars($g); ?>" <?php echo (($grupoFiltro ?? '') === (string)$g) ? 'selected' : ''; ?>>
                            Grupo <?php echo htmlspecialchars($g); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 0; grid-column: span 2;">
                <label for="clase_id">MATERIA / CLASE</label>
                <select id="clase_id" name="clase_id" class="form-select" onchange="this.form.submit()">
                    <option value="">Selecciona una clase...</option>
                    <?php foreach ($misClases as $c): ?>
                        <option value="<?php echo $c['id']; ?>" <?php echo ($claseSeleccionada && $claseSeleccionada['id'] == $c['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($c['nombre_materia']); ?>
                            — <?php echo ucfirst($c['dia_semana']); ?>
                            <?php echo date('h:i A', strtotime($c['hora_inicio'])); ?>
                            (<?php echo (int)$c['inscritos']; ?> alumnos)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="fecha">FECHA DE LA SESIÓN</label>
                <input type="date" id="fecha" name="fecha" class="form-date"
                       value="<?php echo htmlspecialchars($fechaConsulta); ?>" max="<?php echo fechaHoy(); ?>">
            </div>

            <?php $bl = $claseSeleccionada ? bloquesDeClase($claseSeleccionada) : []; if (count($bl) > 1): ?>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="bloque">HORA</label>
                <select id="bloque" name="bloque" class="form-select" onchange="this.form.submit()">
                    <?php foreach ($bl as $b): ?>
                        <option value="<?php echo $b['indice']; ?>" <?php echo $bloqueSel === $b['indice'] ? 'selected' : ''; ?>><?php echo substr($b['inicio'],0,5) . ' - ' . substr($b['fin'],0,5); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div style="display: flex; align-items: flex-end;">
                <button type="submit" class="btn-filter" style="width: 100%;">
                    <i class="fa-solid fa-magnifying-glass"></i> Consultar
                </button>
            </div>
        </div>
    </form>
</div>

<?php if (!$claseSeleccionada): ?>

    <!-- SIN CLASE SELECCIONADA: mostrar el horario del docente -->
    <div class="panel-card">
        <div class="panel-header">
            <div class="panel-title">
                <i class="fa-solid fa-calendar-days icon-blue" style="margin-right: 8px;"></i>
                <?php echo $esDocente ? 'Mis clases' : 'Todas las clases'; ?>
            </div>
        </div>

        <div class="table-responsive">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Día</th>
                        <th>Horario</th>
                        <th>Materia</th>
                        <th>Grupo</th>
                        <th>Aula</th>
                        <th>Alumnos</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($misClases)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 30px 10px;">
                                No tienes clases asignadas. Pide al administrador que te las registre.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($misClases as $c): ?>
                            <?php $esHoy = (obtenerDiaSemanaEspanol() === $c['dia_semana']); ?>
                            <tr <?php echo $esHoy ? 'style="background: rgba(99,102,241,0.06);"' : ''; ?>>
                                <td>
                                    <span class="badge badge-role-alumno" style="background: rgba(99, 102, 241, 0.15); color: #AB33B1;">
                                        <?php echo ucfirst($c['dia_semana']); ?>
                                    </span>
                                    <?php if ($esHoy): ?>
                                        <div style="font-size: 0.7rem; color: var(--success, #22c55e); margin-top: 3px;">HOY</div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div><strong><?php echo date('h:i A', strtotime($c['hora_inicio'])); ?></strong></div>
                                    <div style="font-size: 0.8rem; color: var(--text-muted);">a <?php echo date('h:i A', strtotime($c['hora_fin'])); ?></div>
                                </td>
                                <td><strong><?php echo htmlspecialchars($c['nombre_materia']); ?></strong></td>
                                <td><?php echo htmlspecialchars($c['grupo'] ?: '—'); ?></td>
                                <td><?php echo htmlspecialchars($c['aula'] ?: 'Sin asignar'); ?></td>
                                <td><?php echo (int)$c['inscritos']; ?></td>
                                <td>
                                    <a href="pase_lista.php?clase_id=<?php echo $c['id']; ?>" class="btn-filter"
                                       style="padding: 6px 12px; height: auto; font-size: 0.8rem;">
                                        <i class="fa-solid fa-clipboard-user"></i> Pasar lista
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else: ?>

    <!-- RESUMEN DE LA SESIÓN -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-info">
                <span class="stat-value"><?php echo $resumen['presente']; ?></span>
                <span class="stat-label">Presentes</span>
            </div>
            <div class="stat-icon stat-green"><i class="fa-solid fa-circle-check"></i></div>
        </div>
        <div class="stat-card">
            <div class="stat-info">
                <span class="stat-value"><?php echo $resumen['retardo']; ?></span>
                <span class="stat-label">Retardos</span>
            </div>
            <div class="stat-icon stat-orange"><i class="fa-solid fa-clock"></i></div>
        </div>
        <div class="stat-card">
            <div class="stat-info">
                <span class="stat-value"><?php echo $resumen['falta'] + $resumen['sin_registro']; ?></span>
                <span class="stat-label">Faltas / Sin registro</span>
            </div>
            <div class="stat-icon stat-danger"><i class="fa-solid fa-circle-xmark"></i></div>
        </div>
        <div class="stat-card">
            <div class="stat-info">
                <span class="stat-value"><?php echo count($listaAlumnos); ?></span>
                <span class="stat-label">Alumnos inscritos</span>
            </div>
            <div class="stat-icon stat-blue"><i class="fa-solid fa-users"></i></div>
        </div>
    </div>

    <div class="panel-card">
        <div class="panel-header">
            <div class="panel-title">
                <i class="fa-solid fa-clipboard-user icon-purple" style="margin-right: 8px;"></i>
                <?php echo htmlspecialchars($claseSeleccionada['nombre_materia']); ?>
                — <?php echo date('d/m/Y', strtotime($fechaConsulta)); ?>
            </div>
            <span style="font-size: 0.8rem; color: var(--text-muted);">
                <?php echo ucfirst($claseSeleccionada['dia_semana']); ?>
                <?php echo date('h:i A', strtotime($claseSeleccionada['hora_inicio'])); ?>
                · Aula <?php echo htmlspecialchars($claseSeleccionada['aula'] ?: 'S/A'); ?>
            </span>
        </div>

        <?php
            $numerosDia = ['lunes' => 1, 'martes' => 2, 'miercoles' => 3, 'jueves' => 4, 'viernes' => 5];
            $diaDeLaFecha = (int)date('N', strtotime($fechaConsulta));
        ?>
        <?php if ($diaDeLaFecha !== ($numerosDia[$claseSeleccionada['dia_semana']] ?? 0)): ?>
            <div class="alert alert-danger" style="margin: 0 0 16px 0;">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <span>Ojo: el <?php echo date('d/m/Y', strtotime($fechaConsulta)); ?> no cae en <?php echo ucfirst($claseSeleccionada['dia_semana']); ?>, que es el día de esta clase.</span>
            </div>
        <?php endif; ?>

        <?php if ($diaInhabil): ?>
            <div class="alert alert-warning" style="margin: 0 0 16px 0; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                <span>
                    <i class="fa-solid fa-calendar-xmark"></i>
                    Este día está marcado como <strong>inhábil</strong>
                    <?php echo $motivoInhabil ? '(' . htmlspecialchars($motivoInhabil) . ')' : ''; ?>:
                    no se pasa lista en la caja y no cuenta para el porcentaje.
                </span>
                <form action="pase_lista.php" method="POST" style="margin: 0;">
                    <input type="hidden" name="accion" value="quitar_inhabil">
                    <input type="hidden" name="clase_id" value="<?php echo (int)$claseSeleccionada['id']; ?>">
                    <input type="hidden" name="fecha" value="<?php echo htmlspecialchars($fechaConsulta); ?>"><input type="hidden" name="bloque" value="<?php echo $bloqueSel; ?>">
                    <input type="hidden" name="grupo" value="<?php echo htmlspecialchars($grupoFiltro ?? ''); ?>">
                    <input type="hidden" name="estado" value="presente">
                    <button type="submit" class="btn-reset" style="padding: 6px 12px; height: auto;">Quitar marca</button>
                </form>
            </div>
        <?php else: ?>
            <details style="margin-bottom: 16px;">
                <summary style="cursor: pointer; font-size: 0.85rem; color: var(--text-muted);">
                    <i class="fa-solid fa-calendar-xmark"></i> Marcar un día como inhábil (no cuenta para el porcentaje)
                </summary>
                <form action="pase_lista.php" method="POST" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: flex-end; margin-top: 10px;"
                      onsubmit="return confirm('Se borrarán las faltas de ese día y nadie tendrá falta. ¿Continuar?')">
                    <input type="hidden" name="accion" value="inhabil">
                    <input type="hidden" name="clase_id" value="<?php echo (int)$claseSeleccionada['id']; ?>">
                    <input type="hidden" name="grupo" value="<?php echo htmlspecialchars($grupoFiltro ?? ''); ?>">
                    <input type="hidden" name="estado" value="presente">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="fecha_inhabil">FECHA</label>
                        <input type="date" id="fecha_inhabil" name="fecha" class="form-date" required
                               value="<?php echo htmlspecialchars($fechaConsulta); ?>">
                    </div>
                    <div class="form-group" style="margin-bottom: 0; min-width: 220px;">
                        <label for="motivo_inhabil">MOTIVO (opcional)</label>
                        <input type="text" id="motivo_inhabil" name="motivo" class="form-select" maxlength="150"
                               placeholder="Ej: Suspensión oficial, puente...">
                    </div>
                    <button type="submit" class="btn-filter"><i class="fa-solid fa-ban"></i> Marcar inhábil</button>
                </form>
            </details>
        <?php endif; ?>

        <div class="table-responsive">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Alumno</th>
                        <th>% asistencia</th>
                        <th>Estado</th>
                        <th>Hora de registro</th>
                        <th>Método</th>
                        <th>Marcar manualmente</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($listaAlumnos)): ?>
                        <tr>
                            <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 30px 10px;">
                                No hay alumnos inscritos en esta clase.
                                <a href="inscripciones.php?clase_id=<?php echo (int)$claseSeleccionada['id']; ?>">Inscribirlos ahora</a>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($listaAlumnos as $al): ?>
                            <tr>
                                <td>
                                    <div><strong><?php echo htmlspecialchars($al['nombre']); ?></strong></div>
                                    <div style="font-size: 0.8rem; color: var(--text-muted);">
                                        <?php echo htmlspecialchars($al['matricula']); ?>
                                        <?php if (empty($al['tarjeta_rfid'])): ?>
                                            <i class="fa-solid fa-id-card" style="color: var(--danger);" title="Sin tarjeta RFID asignada"></i>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <?php $est = $statsCurso['alumnos'][$al['matricula']] ?? null; ?>
                                    <?php if ($est && $est['porcentaje'] !== null): ?>
                                        <strong style="color: <?php echo $est['en_riesgo'] ? '#ef4444' : '#22c55e'; ?>;">
                                            <?php echo formatoPorcentaje($est['porcentaje']); ?>
                                        </strong>
                                        <div style="font-size: 0.72rem; color: var(--text-muted);">
                                            <?php echo $est['asistidas']; ?>/<?php echo $statsCurso['sesiones']; ?> clases · <?php echo $est['faltas']; ?> faltas
                                        </div>
                                        <?php if ($est['en_riesgo']): ?>
                                            <span class="badge badge-falta" style="font-size: 0.65rem;">En riesgo</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted);">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($al['estado']): ?>
                                        <span class="badge badge-<?php echo $al['estado']; ?>"><?php echo $al['estado']; ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-inactive">sin registro</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php echo $al['hora'] ? date('h:i A', strtotime($al['hora'])) : '—'; ?>
                                </td>
                                <td style="font-size: 0.8rem;">
                                    <?php if ($al['tipo'] === 'RFID_VERIFICADO'): ?>
                                        <i class="fa-solid fa-id-card icon-blue"></i> Tarjeta
                                    <?php elseif ($al['tipo'] === 'MATRICULA_VERIFICADA'): ?>
                                        <i class="fa-solid fa-keyboard icon-purple"></i> Matrícula
                                    <?php elseif ($al['tipo'] === 'AUTORIZADO_DOCENTE'): ?>
                                        <i class="fa-solid fa-signature icon-green"></i>
                                        <?php echo htmlspecialchars($al['autorizo_nombre'] ?: 'Docente'); ?>
                                    <?php else: ?>
                                        <span style="color: var(--text-muted);">—</span>
                                    <?php endif; ?>
                                    <?php if ($al['dispositivo_id']): ?>
                                        <div style="font-size: 0.7rem; color: var(--text-muted);">
                                            <i class="fa-solid fa-microchip"></i> <?php echo htmlspecialchars($al['dispositivo_id']); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="display: flex; gap: 4px; flex-wrap: wrap;">
                                        <form action="pase_lista.php" method="POST" style="display: flex; gap: 4px;">
                                            <input type="hidden" name="grupo" value="<?php echo htmlspecialchars($grupoFiltro ?? ''); ?>">
                                            <input type="hidden" name="clase_id" value="<?php echo (int)$claseSeleccionada['id']; ?>">
                                            <input type="hidden" name="fecha" value="<?php echo htmlspecialchars($fechaConsulta); ?>"><input type="hidden" name="bloque" value="<?php echo $bloqueSel; ?>">
                                            <input type="hidden" name="alumno_id" value="<?php echo htmlspecialchars($al['matricula']); ?>">

                                            <button type="submit" name="estado" value="presente" class="btn-action" title="Marcar presente" style="color: #22c55e;">
                                                <i class="fa-solid fa-check"></i>
                                            </button>
                                            <button type="submit" name="estado" value="retardo" class="btn-action" title="Marcar retardo" style="color: #f59e0b;">
                                                <i class="fa-solid fa-clock"></i>
                                            </button>
                                            <button type="submit" name="estado" value="falta" class="btn-action" title="Marcar falta" style="color: #ef4444;">
                                                <i class="fa-solid fa-xmark"></i>
                                            </button>
                                            <button type="submit" name="estado" value="justificado" class="btn-action" title="Justificar" style="color: #AB33B1;">
                                                <i class="fa-solid fa-file-medical"></i>
                                            </button>
                                        </form>

                                        <?php if ($al['estado']): ?>
                                            <form action="pase_lista.php" method="POST" style="display: inline;"
                                                  onsubmit="return confirm('¿Borrar el registro de <?php echo htmlspecialchars($al['nombre'], ENT_QUOTES); ?> en esta fecha?')">
                                                <input type="hidden" name="clase_id" value="<?php echo (int)$claseSeleccionada['id']; ?>">
                                                <input type="hidden" name="fecha" value="<?php echo htmlspecialchars($fechaConsulta); ?>"><input type="hidden" name="bloque" value="<?php echo $bloqueSel; ?>">
                                                <input type="hidden" name="alumno_id" value="<?php echo htmlspecialchars($al['matricula']); ?>">
                                                <input type="hidden" name="accion" value="quitar">
                                                <input type="hidden" name="estado" value="presente">
                                                <button type="submit" class="btn-action btn-delete" title="Borrar el registro">
                                                    <i class="fa-solid fa-eraser"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php endif; ?>

<?php if ($claseSeleccionada && $fechaConsulta === fechaHoy()): ?>
<script>
// Lista dinámica: se recarga sola para reflejar las lecturas de la caja.
const urlVivo = 'pase_lista.php?<?php echo http_build_query(['grupo' => $grupoFiltro ?? '', 'clase_id' => (int)$claseSeleccionada['id'], 'fecha' => $fechaConsulta, 'bloque' => $bloqueSel]); ?>';
// GET (no reload) para no reenviar un POST de corrección manual.
setTimeout(() => location.replace(urlVivo), 20000);
</script>
<?php endif; ?>

<?php
require_once __DIR__ . '/footer.php';
?>
