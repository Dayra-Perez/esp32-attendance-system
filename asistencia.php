<?php
session_start();
require_once __DIR__ . '/includes/conexion.php';
require_once __DIR__ . '/api/attendance_helper.php';
require_once __DIR__ . '/includes/alumno_datos.php';
require_once __DIR__ . '/includes/docente_datos.php';

if (!isset($_SESSION['usuario'])) {
    header("Location: login.php");
    exit;
}
$user = $_SESSION['usuario'];
if ($user['rol'] !== 'alumno') {
    header("Location: index.php");
    exit;
}

$matricula = $user['matricula'];
$error = '';
$aviso = isset($_GET['enviado']) ? 'Reporte enviado. Tu docente lo revisará y aquí verás su respuesta.' : '';

$tiposPermitidos = [
    'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
    'image/gif' => 'gif', 'application/pdf' => 'pdf',
];
$numerosDia = ['lunes' => 1, 'martes' => 2, 'miercoles' => 3, 'jueves' => 4, 'viernes' => 5, 'sabado' => 6];

/** Guarda el archivo subido. Devuelve [guardado, original] o un string con el error. */
function guardarArchivoJustificante(array $archivo, array $tiposPermitidos) {
    if ($archivo['error'] === UPLOAD_ERR_NO_FILE) return [null, null];
    if ($archivo['error'] === UPLOAD_ERR_INI_SIZE || $archivo['error'] === UPLOAD_ERR_FORM_SIZE
        || $archivo['size'] > JUSTIFICANTE_MAX_BYTES) {
        return 'El archivo es demasiado grande (máximo 5 MB).';
    }
    if ($archivo['error'] !== UPLOAD_ERR_OK) return 'No se pudo subir el archivo. Intenta de nuevo.';

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
    if (!isset($tiposPermitidos[$mime])) return 'Solo se aceptan fotos (JPG, PNG, WEBP, GIF) o PDF.';

    if (!is_dir(JUSTIFICANTES_DIR) && !mkdir(JUSTIFICANTES_DIR, 0775, true)) {
        error_log('[asistencia.php] No se pudo crear ' . JUSTIFICANTES_DIR);
        return 'No se pudo guardar el archivo en el servidor. Avísale al administrador.';
    }
    $htaccess = JUSTIFICANTES_DIR . '/.htaccess';
    if (!is_file($htaccess)) @file_put_contents($htaccess, "Require all denied\n");

    $nombre = bin2hex(random_bytes(16)) . '.' . $tiposPermitidos[$mime];
    if (!move_uploaded_file($archivo['tmp_name'], JUSTIFICANTES_DIR . '/' . $nombre)) {
        error_log('[asistencia.php] move_uploaded_file falló para ' . $nombre);
        return 'No se pudo guardar el archivo en el servidor. Avísale al administrador.';
    }
    return [$nombre, mb_substr(basename($archivo['name']), 0, 200)];
}

asegurarColumnasJustificantes($pdo);
generarFaltasPendientes($pdo); // cierra las clases que ya terminaron (falta automática)

try {
    $cursos = cursosDelAlumno($pdo, $matricula);
} catch (PDOException $e) {
    $cursos = [];
    $error = mensajeErrorBD($e, 'cargar tus materias', $user['rol'] ?? null, 'asistencia.php');
}

// -------------------------------------------------------------------------
// ENVIAR REPORTE (inasistencia o retardo)
// -------------------------------------------------------------------------
$form = ['materia' => '', 'unidad' => unidadDeFecha(), 'tipo' => 'inasistencia', 'fecha' => '', 'causa' => '', 'motivo' => ''];
$vista = $_GET['vista'] ?? 'historial';

// Código de 4 dígitos para el pase de lista en la caja (vigente 5 minutos)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'generar_codigo') {
    try {
        $pdo->prepare("UPDATE codigos_verificacion SET estado = 'expirado' WHERE usuario_id = :u AND estado = 'pendiente'")
            ->execute(['u' => $matricula]);
        $pdo->prepare("INSERT INTO codigos_verificacion (usuario_id, codigo, tipo_flujo, expira_en, estado)
                       VALUES (:u, :c, 'MATRICULA', DATE_ADD(NOW(), INTERVAL 5 MINUTE), 'pendiente')")
            ->execute(['u' => $matricula, 'c' => sprintf('%04d', random_int(0, 9999))]);
        header('Location: asistencia.php');
        exit;
    } catch (PDOException $e) {
        $error = mensajeErrorBD($e, 'generar tu código', $user['rol'] ?? null, 'asistencia.php');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') !== 'generar_codigo') {
    $vista = 'reportar';
    $form = [
        'materia' => trim($_POST['materia'] ?? ''),
        'unidad'  => (int)($_POST['unidad'] ?? 0),
        'tipo'    => ($_POST['tipo'] ?? '') === 'retardo' ? 'retardo' : 'inasistencia',
        'fecha'   => trim($_POST['fecha'] ?? ''),
        'causa'   => trim($_POST['causa'] ?? ''),
        'motivo'  => trim($_POST['motivo'] ?? ''),
    ];
    $etiqueta = $form['tipo'] === 'retardo' ? 'retardo' : 'inasistencia';

    $curso = null;
    foreach ($cursos as $c) {
        if ($c['clave'] === $form['materia']) { $curso = $c; break; }
    }
    $fechaOk = DateTime::createFromFormat('Y-m-d', $form['fecha']);
    $fechaOk = $fechaOk && $fechaOk->format('Y-m-d') === $form['fecha'];
    $claseId = 0;
    if ($curso && $fechaOk) {
        $dow = (int)date('N', strtotime($form['fecha']));
        foreach ($curso['clases'] as $cl) {
            if (($numerosDia[$cl['dia']] ?? 0) === $dow) { $claseId = $cl['id']; break; }
        }
    }

    try {
        if (!$curso) {
            $error = 'Elige una materia en la que estés inscrito.';
        } elseif ($form['unidad'] < 1 || $form['unidad'] > NUM_UNIDADES) {
            $error = 'Elige la unidad.';
        } elseif (!$fechaOk) {
            $error = "Indica la fecha de la $etiqueta.";
        } elseif ($form['fecha'] > date('Y-m-d', strtotime('+' . DIAS_REPORTE_ADELANTADO . ' days'))) {
            $error = 'Solo puedes reportar una inasistencia con hasta ' . DIAS_REPORTE_ADELANTADO . ' días de anticipación.';
        } elseif (!fechaEnPeriodo($form['fecha'], $pdo)) {
            $error = 'Esa fecha está fuera del periodo del cuatrimestre.';
        } elseif (!$claseId) {
            $dias = implode(', ', array_unique(array_map(fn($x) => $x['dia'], $curso['clases'])));
            $error = 'El ' . date('d/m/Y', strtotime($form['fecha'])) . ' no hubo clase de esa materia; se imparte: ' . $dias . '.';
        } elseif (!isset(CAUSAS_JUSTIFICANTE[$form['causa']])) {
            $error = 'Elige la causa.';
        } elseif (mb_strlen($form['motivo']) < 10) {
            $error = 'Escribe la justificación (al menos 10 caracteres).';
        } elseif (mb_strlen($form['motivo']) > 1000) {
            $error = 'La justificación es muy larga (máximo 1000 caracteres).';
        } elseif (esDiaInhabil($pdo, $claseId, $form['fecha'])) {
            $error = 'Ese día el docente lo marcó como inhábil: no cuenta como falta, no necesitas reportarlo.';
        } else {
            $stmt = $pdo->prepare("SELECT estado FROM asistencias WHERE usuario_id = :m AND clase_id = :c AND fecha = :f LIMIT 1");
            $stmt->execute(['m' => $matricula, 'c' => $claseId, 'f' => $form['fecha']]);
            $estadoActual = $stmt->fetchColumn();

            $stmt = $pdo->prepare("SELECT id, estado, archivo FROM justificantes WHERE alumno_id = :m AND clase_id = :c AND fecha = :f LIMIT 1");
            $stmt->execute(['m' => $matricula, 'c' => $claseId, 'f' => $form['fecha']]);
            $previo = $stmt->fetch();

            if ($estadoActual === 'presente') {
                $error = 'Ese día sí registraste asistencia; no hay nada que reportar.';
            } elseif ($form['tipo'] === 'retardo' && $estadoActual !== 'retardo') {
                $error = 'Ese día no tienes un retardo registrado en esa materia.';
            } elseif ($form['tipo'] === 'inasistencia' && $estadoActual === 'retardo') {
                $error = 'Ese día tienes un retardo, no una inasistencia. Elige "Retardo" como tipo de reporte.';
            } elseif ($estadoActual === 'justificado' || ($previo && $previo['estado'] === 'aceptado')) {
                $error = 'Ese día ya está justificado.';
            } elseif ($previo && $previo['estado'] === 'pendiente') {
                $error = 'Ya enviaste un reporte para ese día y está esperando respuesta del docente.';
            } else {
                $guardado = guardarArchivoJustificante($_FILES['archivo'] ?? ['error' => UPLOAD_ERR_NO_FILE], $tiposPermitidos);
                if (is_string($guardado)) {
                    $error = $guardado;
                } else {
                    [$nombreArchivo, $nombreOriginal] = $guardado;
                    $datos = [
                        'motivo' => $form['motivo'], 'archivo' => $nombreArchivo, 'orig' => $nombreOriginal,
                        'unidad' => $form['unidad'], 'tipo' => $form['tipo'], 'causa' => $form['causa'],
                    ];
                    if ($previo) { // reenvío de uno rechazado
                        if (!empty($previo['archivo'])) @unlink(JUSTIFICANTES_DIR . '/' . basename($previo['archivo']));
                        $stmt = $pdo->prepare("
                            UPDATE justificantes
                            SET motivo = :motivo, archivo = :archivo, archivo_nombre = :orig, unidad = :unidad,
                                tipo_reporte = :tipo, causa = :causa, estado = 'pendiente', comentario_docente = NULL,
                                resuelto_por = NULL, resuelto_en = NULL, creado_en = NOW()
                            WHERE id = :id
                        ");
                        $datos['id'] = $previo['id'];
                    } else {
                        $stmt = $pdo->prepare("
                            INSERT INTO justificantes (alumno_id, clase_id, fecha, motivo, archivo, archivo_nombre, unidad, tipo_reporte, causa)
                            VALUES (:m, :c, :f, :motivo, :archivo, :orig, :unidad, :tipo, :causa)
                        ");
                        $datos += ['m' => $matricula, 'c' => $claseId, 'f' => $form['fecha']];
                    }
                    $stmt->execute($datos);
                    header('Location: asistencia.php?vista=justificantes&enviado=1');
                    exit;
                }
            }
        }
    } catch (PDOException $e) {
        $error = mensajeErrorBD($e, 'enviar tu reporte', $user['rol'] ?? null, 'asistencia.php');
    }
}

// -------------------------------------------------------------------------
// DATOS DE LA VISTA
// -------------------------------------------------------------------------
$historial = $justificantes = [];
$detalle = null;
$mensajes = [];
$codigoVigente = null;
$eventos = [];
$reportables = 0;
try {
    $historial = historialDelAlumno($pdo, $matricula);
    $reportables = contarReportables($pdo, $matricula);

    $stmt = $pdo->prepare("
        SELECT j.*, c.nombre_materia, doc.nombre AS docente_nombre
        FROM justificantes j
        JOIN clases c ON c.id = j.clase_id
        JOIN usuarios doc ON doc.matricula = c.docente_id
        WHERE j.alumno_id = :m
        ORDER BY j.creado_en DESC
    ");
    $stmt->execute(['m' => $matricula]);
    $justificantes = $stmt->fetchAll();

    // Mensajes de los docentes y próximos eventos agendados
    asegurarTablasDocente($pdo);
    $stmt = $pdo->prepare("SELECT m.id, m.cuerpo, m.creado_en, m.leido, u.nombre AS de_nombre
                           FROM mensajes m JOIN usuarios u ON u.matricula = m.de_id
                           WHERE m.para_id = :m ORDER BY m.creado_en DESC, m.id DESC LIMIT 5");
    $stmt->execute(['m' => $matricula]);
    $mensajes = $stmt->fetchAll();
    if ($vista === 'historial') {
        $pdo->prepare("UPDATE mensajes SET leido = 1 WHERE para_id = :m AND leido = 0")->execute(['m' => $matricula]);
    }
    $stmt = $pdo->prepare("
        SELECT DISTINCT e.id, e.evento, e.unidad, e.fecha_limite, c.nombre_materia, doc.nombre AS docente_nombre
        FROM calendario_academico e
        JOIN clases c ON c.id = e.clase_id
        JOIN usuarios doc ON doc.matricula = e.docente_id
        JOIN clases c2 ON c2.nombre_materia = c.nombre_materia AND c2.docente_id = c.docente_id
             AND c2.carrera <=> c.carrera AND c2.semestre <=> c.semestre AND c2.grupo <=> c.grupo
        JOIN inscripciones i ON i.clase_id = c2.id AND i.alumno_id = :m
        WHERE e.fecha_limite >= CURDATE()
        ORDER BY e.fecha_limite, e.id LIMIT 10");
    $stmt->execute(['m' => $matricula]);
    $eventos = $stmt->fetchAll();

    $stmt = $pdo->prepare("SELECT codigo, expira_en FROM codigos_verificacion
                           WHERE usuario_id = :u AND estado = 'pendiente' AND expira_en > NOW()
                           ORDER BY id DESC LIMIT 1");
    $stmt->execute(['u' => $matricula]);
    $codigoVigente = $stmt->fetch() ?: null;
} catch (PDOException $e) {
    $error = $error ?: mensajeErrorBD($e, 'cargar tu asistencia', $user['rol'] ?? null, 'asistencia.php');
}

if ($vista === 'detalle') {
    $idDet = (int)($_GET['id'] ?? 0);
    foreach ($justificantes as $j) {
        if ((int)$j['id'] === $idDet) { $detalle = $j; break; }
    }
    if (!$detalle) $vista = 'justificantes';
}
if (!in_array($vista, ['historial', 'riesgo', 'reportar', 'justificantes', 'detalle'], true)) {
    $vista = 'historial';
}

$conDerecho = count(array_filter($cursos, fn($c) => $c['estatus'] !== 'critico'));
$tarjetaActiva = ['riesgo' => 'riesgo', 'reportar' => 'reportar', 'justificantes' => 'justif', 'detalle' => 'justif'][$vista] ?? '';

$estadoAsist = [
    'presente'   => ['Presente', 'ok'],
    'retardo'    => ['Retardo', 'warn'],
    'justificado'=> ['Justificado', 'info'],
    'falta'      => ['Falta', 'bad'],
];
$estadoJust = [
    'aceptado'  => ['Aprobado', 'ok'],
    'pendiente' => ['En Revisión', 'warn'],
    'rechazado' => ['Rechazado', 'bad'],
];
$estatusRiesgoTxt = ['seguro' => ['Seguro', 'ok'], 'advertencia' => ['Advertencia', 'warn'], 'critico' => ['Crítico', 'bad']];
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

require_once __DIR__ . '/header.php';
?>

<nav class="al-cards" aria-label="Resumen de asistencia">
    <a href="asistencia.php?vista=riesgo" class="al-card <?php echo $tarjetaActiva === 'riesgo' ? 'selected' : ''; ?>">
        <span class="al-card-icon">
            <svg viewBox="0 0 24 40" width="26" height="42" aria-hidden="true">
                <rect x="3" y="1" width="18" height="38" rx="5" fill="#fff" stroke="#222" stroke-width="2"/>
                <circle cx="12" cy="9" r="4" fill="#e5484d"/><circle cx="12" cy="20" r="4" fill="#f5c542"/><circle cx="12" cy="31" r="4" fill="#2ebd85"/>
            </svg>
        </span>
        <span class="al-card-text"><small>Derecho a Exámenes</small><strong><?php echo $conDerecho . '/' . count($cursos); ?></strong></span>
    </a>
    <a href="asistencia.php?vista=reportar" class="al-card <?php echo $tarjetaActiva === 'reportar' ? 'selected' : ''; ?>">
        <span class="al-card-icon"><i class="fa-regular fa-file-lines"></i></span>
        <span class="al-card-text"><small>Reportar Inasistencia u Retardo</small><strong><?php echo $reportables; ?></strong></span>
    </a>
    <a href="asistencia.php?vista=justificantes" class="al-card <?php echo $tarjetaActiva === 'justif' ? 'selected' : ''; ?>">
        <span class="al-card-icon al-card-icon-green"><i class="fa-solid fa-user-check"></i></span>
        <span class="al-card-text"><small>Justificantes y Estatus</small><strong><?php echo count($justificantes); ?></strong></span>
    </a>
</nav>

<?php if ($aviso): ?><div class="al-alert ok"><i class="fa-solid fa-circle-check"></i> <?php echo $h($aviso); ?></div><?php endif; ?>
<?php if ($error): ?><div class="al-alert bad"><i class="fa-solid fa-circle-exclamation"></i> <?php echo $h($error); ?></div><?php endif; ?>

<?php if ($vista === 'historial'): ?>
<?php if ($vista === 'historial'): ?>
<section class="al-panel" style="margin-bottom:20px">
    <h1>Mi código de pase de lista</h1>
    <div style="display:flex;align-items:center;gap:20px;flex-wrap:wrap;margin-top:10px">
        <?php if ($codigoVigente): ?>
            <strong style="font-size:2rem;letter-spacing:.35em;color:#6A0B6F"><?php echo $h($codigoVigente['codigo']); ?></strong>
            <span class="al-sub">Vence a las <?php echo date('H:i', strtotime($codigoVigente['expira_en'])); ?></span>
        <?php endif; ?>
        <form method="POST" action="asistencia.php" style="margin:0">
            <input type="hidden" name="accion" value="generar_codigo">
            <button type="submit" class="al-btn primary"><?php echo $codigoVigente ? 'Generar uno nuevo' : 'Generar código'; ?></button>
        </form>
    </div>
</section>
<?php endif; ?>

<section class="al-panel">
    <div class="al-panel-head">
        <div>
            <h1>Asistencia</h1>
            <p class="al-sub">Historial</p>
        </div>
        <div class="al-tools">
            <label class="al-search"><i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" id="buscar" placeholder="Search" autocomplete="off" aria-label="Buscar">
            </label>
            <label class="al-sort">Sort by :
                <select id="orden" aria-label="Ordenar">
                    <option value="nuevo">Newest</option>
                    <option value="viejo">Oldest</option>
                    <option value="materia">Materia</option>
                </select>
            </label>
        </div>
    </div>
    <div class="al-table-wrap">
        <table class="al-table" id="tabla-historial">
            <thead><tr><th>Materia</th><th>Docente</th><th class="c">Unidad</th><th>Fecha</th><th>Hora</th><th class="c">Status</th></tr></thead>
            <tbody>
            <?php foreach ($historial as $r):
                $est = $estadoAsist[$r['estado'] ?? 'falta'] ?? $estadoAsist['falta'];
                // Hora en que el alumno pasó su tarjeta o tecleó su matrícula; las faltas no tienen hora de registro
                $conRegistro = in_array($r['estado'], ['presente', 'retardo'], true)
                    || ($r['estado'] === 'justificado' && in_array($r['estado_original'], ['presente', 'retardo'], true));
                $horaReg = $conRegistro && !empty($r['hora']) ? $r['hora'] : null;
                $horaOrden = $horaReg ?: (bloquesDeClase($r)[(int)$r['bloque']]['inicio'] ?? $r['hora_inicio']);
                $unidadReg = unidadDeFecha($r['fecha']); ?>
                <tr data-fecha="<?php echo $h($r['fecha']); ?>" data-hora="<?php echo $h($horaOrden); ?>"
                    data-materia="<?php echo $h(mb_strtolower($r['nombre_materia'])); ?>"
                    data-texto="<?php echo $h(mb_strtolower($r['nombre_materia'] . ' ' . $r['docente_nombre'] . ' ' . $est[0])); ?>">
                    <td><?php echo $h($r['nombre_materia']); ?></td>
                    <td><?php echo $h($r['docente_nombre']); ?></td>
                    <td class="c"><?php echo $unidadReg; ?></td>
                    <td><?php echo date('d/m/Y', strtotime($r['fecha'])); ?></td>
                    <td><?php echo $horaReg ? date('H:i', strtotime($horaReg)) : '<span class="al-sub muted" title="No registró asistencia">—</span>'; ?></td>
                    <td class="c"><span class="al-badge <?php echo $est[1]; ?>"><?php echo $est[0]; ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="al-empty" id="vacio-historial" <?php echo $historial ? 'hidden' : ''; ?>>Aún no hay sesiones registradas.</p>
    </div>
</section>

<?php elseif ($vista === 'riesgo'): ?>
<section class="al-panel">
    <h1>Riesgo de Asistencia</h1>
    <p class="al-sub">Derecho a Exámen</p>
    <div class="al-table-wrap">
        <table class="al-table">
            <thead><tr><th>Materia</th><th>Docente</th><th class="c">Unidad</th><th class="c">Faltas Totales</th><th class="c">Limite</th><th class="c">Status</th></tr></thead>
            <tbody>
            <?php foreach ($cursos as $c): $st = $estatusRiesgoTxt[$c['estatus']]; ?>
                <tr>
                    <td><?php echo $h($c['materia']); ?></td>
                    <td><?php echo $h($c['docente']); ?></td>
                    <td class="c"><?php echo unidadDeFecha(); ?></td>
                    <td class="c"><?php echo $c['faltas'] . '/' . $c['total']; ?></td>
                    <td class="c"><?php echo $c['limite']; ?></td>
                    <td class="c"><span class="al-badge <?php echo $st[1]; ?>"><?php echo $st[0]; ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (!$cursos): ?><p class="al-empty">Todavía no estás inscrito en ninguna materia.</p><?php endif; ?>
    </div>
</section>

<?php elseif ($vista === 'reportar'): ?>
<?php $docenteSel = ''; foreach ($cursos as $c) { if ($c['clave'] === $form['materia']) $docenteSel = $c['docente']; } ?>
<section class="al-panel">
    <h1>Detalles del Reporte</h1>
    <form action="asistencia.php?vista=reportar" method="POST" enctype="multipart/form-data" class="al-form" id="form-reporte">
        <div class="al-grid">
            <label>Materia
                <select name="materia" id="f-materia" required>
                    <option value="" data-docente="">Selecciona la materia</option>
                    <?php foreach ($cursos as $c): ?>
                        <option value="<?php echo $c['clave']; ?>" data-docente="<?php echo $h($c['docente']); ?>"
                            <?php echo $form['materia'] === $c['clave'] ? 'selected' : ''; ?>><?php echo $h($c['materia']); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Unidad
                <select name="unidad" required>
                    <?php for ($u = 1; $u <= NUM_UNIDADES; $u++): ?>
                        <option value="<?php echo $u; ?>" <?php echo (int)$form['unidad'] === $u ? 'selected' : ''; ?>>Unidad <?php echo $u; ?></option>
                    <?php endfor; ?>
                </select>
            </label>
            <label>Docente
                <input type="text" id="f-docente" value="<?php echo $h($docenteSel); ?>" placeholder="Se llena al elegir la materia" disabled>
            </label>
            <fieldset class="al-radios">
                <legend>Tipo de Reporte</legend>
                <label><input type="radio" name="tipo" value="inasistencia" <?php echo $form['tipo'] === 'inasistencia' ? 'checked' : ''; ?>> Inasistencia</label>
                <label><input type="radio" name="tipo" value="retardo" <?php echo $form['tipo'] === 'retardo' ? 'checked' : ''; ?>> Retardo</label>
            </fieldset>
            <label>Fecha de la Inasistencia/Retardo
                <input type="date" name="fecha" value="<?php echo $h($form['fecha']); ?>" max="<?php echo date('Y-m-d', strtotime('+' . DIAS_REPORTE_ADELANTADO . ' days')); ?>" required>
            </label>
            <label>Causa
                <select name="causa" required>
                    <option value="">Selecciona la causa</option>
                    <?php foreach (CAUSAS_JUSTIFICANTE as $k => $v): ?>
                        <option value="<?php echo $k; ?>" <?php echo $form['causa'] === $k ? 'selected' : ''; ?>><?php echo $h($v[0]); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <label>Justificación
            <textarea name="motivo" rows="4" maxlength="1000" required placeholder="Explica con detalle lo que ocurrió (mínimo 10 caracteres)"><?php echo $h($form['motivo']); ?></textarea>
        </label>
        <label>Adjuntar Documento <span class="al-hint">(JPG, PNG, WEBP, GIF o PDF · máx. 5 MB · opcional)</span>
            <input type="file" name="archivo" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,image/*,application/pdf">
        </label>
        <div class="al-actions">
            <a href="asistencia.php" class="al-btn ghost">Cancelar</a>
            <button type="submit" class="al-btn primary">Enviar reporte <i class="fa-solid fa-arrow-right"></i></button>
        </div>
    </form>
</section>

<?php elseif ($vista === 'justificantes'): ?>
<section class="al-panel">
    <h1>Historial de Justificantes y Estatus</h1>
    <div class="al-table-wrap">
        <table class="al-table">
            <thead><tr><th>Justificante</th><th>Materia</th><th class="c">Unidad</th><th class="c">Status</th><th class="c">Fecha de Solicitud</th><th class="c">Action</th></tr></thead>
            <tbody>
            <?php foreach ($justificantes as $j): $st = $estadoJust[$j['estado']] ?? ['—', 'info']; ?>
                <tr>
                    <td><?php echo $h(etiquetaJustificante($j['causa'] ?? null)); ?></td>
                    <td><?php echo $h($j['nombre_materia']); ?></td>
                    <td class="c"><?php echo ((int)($j['unidad'] ?? 0) >= 1 && (int)$j['unidad'] <= NUM_UNIDADES) ? (int)$j['unidad'] : '—'; ?></td>
                    <td class="c"><span class="al-badge <?php echo $st[1]; ?>"><?php echo $st[0]; ?></span></td>
                    <td class="c"><?php echo date('d/m/Y', strtotime($j['creado_en'])); ?></td>
                    <td class="c"><a class="al-link" href="asistencia.php?vista=detalle&id=<?php echo (int)$j['id']; ?>">Detalles</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (!$justificantes): ?><p class="al-empty">Aún no has enviado ningún reporte.</p><?php endif; ?>
    </div>
</section>

<?php elseif ($vista === 'detalle'): $j = $detalle; $st = $estadoJust[$j['estado']] ?? ['—', 'info']; ?>
<section class="al-panel">
    <a href="asistencia.php?vista=justificantes" class="al-back"><i class="fa-solid fa-arrow-left"></i> Historial de Justificantes y Estatus</a>
    <div class="al-det-head">
        <div>
            <h1><?php echo $h(etiquetaJustificante($j['causa'] ?? null)); ?></h1>
            <p class="al-sub">Fecha de solicitud: <?php echo date('d/m/Y', strtotime($j['creado_en'])); ?></p>
        </div>
        <span class="al-badge big <?php echo $st[1]; ?>"><?php echo $st[0]; ?></span>
    </div>

    <h2>Detalles del Reporte</h2>
    <dl class="al-dl">
        <div><dt>Materia</dt><dd><?php echo $h($j['nombre_materia']); ?></dd></div>
        <div><dt>Unidad</dt><dd><?php echo ((int)($j['unidad'] ?? 0) >= 1 && (int)$j['unidad'] <= NUM_UNIDADES) ? (int)$j['unidad'] : '—'; ?></dd></div>
        <div><dt>Docente</dt><dd><?php echo $h($j['docente_nombre']); ?></dd></div>
        <div><dt>Tipo de Reporte</dt><dd><?php echo ($j['tipo_reporte'] ?? '') === 'retardo' ? 'Retardo' : 'Inasistencia'; ?></dd></div>
        <div><dt>Fecha de la Inasistencia/Retardo</dt><dd><?php echo date('d/m/Y', strtotime($j['fecha'])); ?></dd></div>
        <div><dt>Causa</dt><dd><?php echo $h(!empty($j['causa']) ? (CAUSAS_JUSTIFICANTE[$j['causa']][0] ?? $j['causa']) : '—'); ?></dd></div>
    </dl>
    <div class="al-just"><h3>Justificación</h3><p><?php echo nl2br($h($j['motivo'])); ?></p></div>

    <?php if ($j['estado'] === 'rechazado' && !empty($j['comentario_docente'])): ?>
        <div class="al-just bad"><h3>Comentario del docente</h3><p><?php echo nl2br($h($j['comentario_docente'])); ?></p></div>
    <?php endif; ?>

    <h2>Documento adjunto</h2>
    <?php if (!empty($j['archivo'])): ?>
        <div class="al-doc">
            <span><i class="fa-regular fa-file"></i> <?php echo $h($j['archivo_nombre'] ?: 'Documento'); ?></span>
            <a class="al-btn primary small" href="ver_justificante.php?id=<?php echo (int)$j['id']; ?>&descargar=1"><i class="fa-solid fa-download"></i> Descargar</a>
        </div>
    <?php else: ?>
        <p class="al-sub muted">No adjuntaste ningún documento.</p>
    <?php endif; ?>

    <div class="al-actions between">
        <span class="al-note"><i class="fa-regular fa-circle-check"></i> Reporte enviado · Información de solo consulta</span>
        <a href="asistencia.php?vista=justificantes" class="al-btn ghost">Volver al historial</a>
    </div>
</section>
<?php endif; ?>

<script src="public/alumno.js"></script>
<?php require_once __DIR__ . '/footer.php'; ?>
