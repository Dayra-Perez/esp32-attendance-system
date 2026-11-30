<?php
session_start();
define('AREA_DOCENTE', true);
require_once __DIR__ . '/includes/conexion.php';
require_once __DIR__ . '/api/attendance_helper.php';
require_once __DIR__ . '/includes/docente_datos.php';

if (!isset($_SESSION['usuario'])) { header("Location: login.php"); exit; }
$user = $_SESSION['usuario'];
if ($user['rol'] !== 'docente') { header("Location: index.php"); exit; }

$doc = $user['matricula'];
$error = '';
$aviso = '';
asegurarColumnasJustificantes($pdo);
asegurarTablasDocente($pdo);
generarFaltasPendientes($pdo); // cierra las clases que ya terminaron (falta automática)
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

try {
    $filas = alumnosDelDocente($pdo, $doc);
} catch (PDOException $e) {
    $filas = [];
    $error = mensajeErrorBD($e, 'cargar tus alumnos', $user['rol'], 'docente_alumnado.php');
}

// -------------------------------------------------------------------------
// ACCIONES: resolver justificante / enviar mensaje
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    try {
        if ($accion === 'mensaje') {
            $para = trim($_POST['para_id'] ?? '');
            $cuerpo = trim($_POST['cuerpo'] ?? '');
            $esMio = false;
            foreach ($filas as $f) if ($f['matricula'] === $para) { $esMio = true; break; }
            if (!$esMio) $error = 'Ese alumno no está en tus grupos.';
            elseif (mb_strlen($cuerpo) < 5 || mb_strlen($cuerpo) > 600) $error = 'Escribe el mensaje (5 a 600 caracteres).';
            else {
                $pdo->prepare("INSERT INTO mensajes (de_id, para_id, cuerpo) VALUES (:d,:p,:c)")
                    ->execute(['d' => $doc, 'p' => $para, 'c' => $cuerpo]);
                header('Location: docente_alumnado.php?vista=riesgo&ok=mensaje&grupo=' . urlencode($_POST['grupo'] ?? ''));
                exit;
            }
            $_GET['vista'] = 'riesgo';
        } elseif ($accion === 'resolver') {
            $id = (int)($_POST['id'] ?? 0);
            $decision = $_POST['decision'] ?? '';
            $comentario = trim($_POST['comentario'] ?? '');
            $stmt = $pdo->prepare("SELECT j.*, c.docente_id, c.hora_inicio FROM justificantes j JOIN clases c ON c.id = j.clase_id WHERE j.id = :id LIMIT 1");
            $stmt->execute(['id' => $id]);
            $j = $stmt->fetch();
            $_GET['vista'] = 'detalle'; $_GET['id'] = $id;
            if (!$j || $j['docente_id'] !== $doc) $error = 'Ese justificante no existe o no es de una de tus clases.';
            elseif ($j['estado'] !== 'pendiente') $error = 'Ese justificante ya fue resuelto.';
            elseif (!in_array($decision, ['aceptar', 'rechazar'], true)) $error = 'Elige si apruebas o rechazas el justificante.';
            elseif ($decision === 'rechazar' && mb_strlen($comentario) < 5) $error = 'Para rechazarlo escribe un comentario con el motivo (al menos 5 caracteres).';
            elseif (mb_strlen($comentario) > 500) $error = 'El comentario es muy largo (máximo 500 caracteres).';
            else {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("UPDATE justificantes SET estado = :e, comentario_docente = :c, resuelto_por = :d, resuelto_en = NOW() WHERE id = :id AND estado = 'pendiente'");
                $stmt->execute(['e' => $decision === 'aceptar' ? 'aceptado' : 'rechazado', 'c' => $comentario === '' ? null : $comentario, 'd' => $doc, 'id' => $id]);
                if ($stmt->rowCount() === 0) {
                    $pdo->rollBack();
                    $error = 'Ese justificante ya fue resuelto.';
                } else {
                    if ($decision === 'aceptar') {
                        justificarSesion($pdo, $j['alumno_id'], $j['clase_id'], $j['fecha'], $doc, $j['tipo_reporte'] ?? 'inasistencia');
                    }
                    $pdo->commit();
                    header('Location: docente_alumnado.php?vista=detalle&id=' . $id . '&ok=' . ($decision === 'aceptar' ? 'aprobado' : 'rechazado'));
                    exit;
                }
            }
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = mensajeErrorBD($e, 'guardar el cambio', $user['rol'], 'docente_alumnado.php');
    }
}
$okMsg = ['mensaje' => 'Mensaje enviado al alumno.', 'aprobado' => 'Justificante aprobado: la falta quedó como justificada.', 'rechazado' => 'Justificante rechazado. El alumno verá tu comentario.'];
if (isset($okMsg[$_GET['ok'] ?? ''])) $aviso = $okMsg[$_GET['ok']];

// -------------------------------------------------------------------------
// DATOS
// -------------------------------------------------------------------------
$vista = $_GET['vista'] ?? 'alumnos';
if (!in_array($vista, ['alumnos', 'riesgo', 'justificantes', 'detalle'], true)) $vista = 'alumnos';

$grupos = [];
foreach ($filas as $f) $grupos[$f['grupo']] = true;
$grupos = array_keys($grupos);
natsort($grupos);
$grupos = array_values($grupos);
$grupo = $_GET['grupo'] ?? ($_POST['grupo'] ?? ($grupos[0] ?? ''));
if (!in_array($grupo, $grupos, true)) $grupo = $grupos[0] ?? '';

$materiasGrupo = [];
foreach ($filas as $f) if ($f['grupo'] === $grupo) $materiasGrupo[$f['materia']] = true;
$materiasGrupo = array_keys($materiasGrupo);
sort($materiasGrupo);
$filasGrupo = array_values(array_filter($filas, fn($f) => $f['grupo'] === $grupo));

$riesgoTodos = array_values(array_filter($filas, fn($f) => $f['estatus'] !== 'seguro'));
$alumnosEnRiesgo = count(array_unique(array_column($riesgoTodos, 'matricula')));

$pendientes = 0; $justificantes = []; $detalle = null;
$estados = [];
try {
    $pendientes = contarPendientesDocente($pdo, $doc);
    $estados = estadoUltimaSesion($pdo, $doc);
    $stmt = $pdo->prepare("
        SELECT j.*, c.nombre_materia, u.nombre AS alumno_nombre
        FROM justificantes j JOIN clases c ON c.id = j.clase_id JOIN usuarios u ON u.matricula = j.alumno_id
        WHERE c.docente_id = :d ORDER BY FIELD(j.estado,'pendiente','aceptado','rechazado'), j.creado_en DESC
    ");
    $stmt->execute(['d' => $doc]);
    $justificantes = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = $error ?: mensajeErrorBD($e, 'cargar tus alumnos', $user['rol'], 'docente_alumnado.php');
}
if ($vista === 'detalle') {
    foreach ($justificantes as $j) if ((int)$j['id'] === (int)($_GET['id'] ?? 0)) { $detalle = $j; break; }
    if (!$detalle) $vista = 'justificantes';
}

$estadoAsist = ['presente' => ['Presente', 'ok'], 'retardo' => ['Retardo', 'warn'], 'justificado' => ['Justificado', 'info'], 'falta' => ['Falta', 'bad']];
$estadoJust = ['aceptado' => ['Aprobado', 'ok'], 'pendiente' => ['En Revisión', 'warn'], 'rechazado' => ['Rechazado', 'bad']];
$activa = ['riesgo' => 'riesgo', 'justificantes' => 'reportes', 'detalle' => 'reportes'][$vista] ?? '';

require_once __DIR__ . '/header.php';

/** Pestañas de grupo (2-1, 3-2 ...) */
function pestanasGrupo(array $grupos, string $actual, string $vista): void {
    if (count($grupos) < 1) return;
    echo '<div class="dc-tabs">';
    foreach ($grupos as $g) {
        echo '<a href="docente_alumnado.php?vista=' . $vista . '&grupo=' . urlencode($g) . '" class="' . ($g === $actual ? 'on' : '') . '">' . htmlspecialchars($g) . '</a>';
    }
    echo '</div>';
}
?>
<nav class="al-cards two" aria-label="Accesos">
    <a href="docente_alumnado.php?vista=riesgo" class="al-card <?php echo $activa === 'riesgo' ? 'selected' : ''; ?>">
        <span class="al-card-icon dc-red"><i class="fa-solid fa-users"></i></span>
        <span class="al-card-text"><small>Alumnos En Riesgo o Estado Critico</small><strong><?php echo $alumnosEnRiesgo; ?></strong></span>
    </a>
    <a href="docente_alumnado.php?vista=justificantes" class="al-card <?php echo $activa === 'reportes' ? 'selected' : ''; ?>">
        <span class="al-card-icon"><i class="fa-solid fa-inbox"></i></span>
        <span class="al-card-text"><small>Reportes Pendientes</small><strong><?php echo $pendientes; ?></strong></span>
    </a>
</nav>

<?php if ($aviso): ?><div class="al-alert ok"><i class="fa-solid fa-circle-check"></i> <?php echo $h($aviso); ?></div><?php endif; ?>
<?php if ($error): ?><div class="al-alert bad"><i class="fa-solid fa-circle-exclamation"></i> <?php echo $h($error); ?></div><?php endif; ?>

<?php if ($vista === 'alumnos'):
    $lista = $filasGrupo;
    usort($lista, fn($a, $b) => strcasecmp($a['apellidos'], $b['apellidos'])); ?>
<?php pestanasGrupo($grupos, $grupo, 'alumnos') ?>
<section class="al-panel">
    <div class="al-panel-head">
        <div><h1>Alumnos</h1><p class="al-sub">Active Members</p></div>
        <div class="al-tools">
            <label class="al-search"><i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" id="buscar-tabla" placeholder="Search" autocomplete="off" aria-label="Buscar"></label>
            <label class="al-sort">Sort by :
                <select id="orden-tabla" aria-label="Ordenar">
                    <option value="az">A-Z</option><option value="za">Z-A</option><option value="nuevo">Newest</option><?php foreach ($materiasGrupo as $mg): if (count($materiasGrupo) > 1): ?><option value="m:<?php echo $h(mb_strtolower($mg)); ?>"><?php echo $h($mg); ?></option><?php endif; endforeach; ?>
                </select></label>
        </div>
    </div>
    <div class="al-table-wrap">
        <table class="al-table" id="tabla-ordenable">
            <thead><tr><th>Apellidos</th><th>Nombre(s)</th><th>Matricula</th><th>Correo</th><th class="c">Status</th></tr></thead>
            <tbody>
            <?php foreach ($lista as $a): $e = $estados[$a['matricula'] . '|' . $a['materia']] ?? null; $st = $e ? ($estadoAsist[$e] ?? null) : null; ?>
                <tr data-materia="<?php echo $h(mb_strtolower($a['materia'])); ?>" data-clave="<?php echo $h(mb_strtolower($a['apellidos'] . ' ' . $a['nombres'])); ?>" data-num="<?php echo $h($a['matricula']); ?>"
                    data-texto="<?php echo $h(mb_strtolower($a['apellidos'] . ' ' . $a['nombres'] . ' ' . $a['matricula'] . ' ' . $a['materia'] . ' ' . $a['correo'])); ?>">
                    <td><?php echo $h($a['apellidos']); ?></td>
                    <td><?php echo $h($a['nombres']); ?><?php if (count($materiasGrupo) > 1): ?><span class="dc-mini"><?php echo $h($a['materia']); ?></span><?php endif; ?></td>
                    <td><?php echo $h($a['matricula']); ?></td>
                    <td><?php echo $h($a['correo'] ?: '—'); ?></td>
                    <td class="c"><?php echo $st ? '<span class="al-badge ' . $st[1] . '">' . $st[0] . '</span>' : ''; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="al-empty" id="vacio-tabla" <?php echo $lista ? 'hidden' : ''; ?>>No hay alumnos en este grupo.</p>
    </div>
</section>

<?php elseif ($vista === 'riesgo'):
    $lista = array_values(array_filter($riesgoTodos, fn($f) => $f['grupo'] === $grupo));
    usort($lista, fn($a, $b) => (($b['estatus'] === 'critico') <=> ($a['estatus'] === 'critico')) ?: ($b['faltas'] <=> $a['faltas']) ?: strcasecmp($a['apellidos'], $b['apellidos']));
    $estatusTxt = ['critico' => ['Crítico', 'bad', 'Sin derecho a examen: superó el límite de faltas'], 'advertencia' => ['Advertencia', 'warn', '']]; ?>
<?php pestanasGrupo($grupos, $grupo, 'riesgo') ?>
<section class="al-panel">
    <div class="al-panel-head">
        <h1>Alumnos en Riesgo</h1>
        <div class="al-tools">
            <label class="al-search"><i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" id="buscar-tabla" placeholder="Search" autocomplete="off" aria-label="Buscar"></label>
            <label class="al-sort">Sort by :
                <select id="orden-tabla" aria-label="Ordenar">
                    <option value="nuevo">Newest</option><option value="az">A-Z</option><option value="za">Z-A</option><?php foreach ($materiasGrupo as $mg): if (count($materiasGrupo) > 1): ?><option value="m:<?php echo $h(mb_strtolower($mg)); ?>"><?php echo $h($mg); ?></option><?php endif; endforeach; ?>
                </select></label>
        </div>
    </div>
    <div class="al-table-wrap">
        <table class="al-table" id="tabla-ordenable">
            <thead><tr><th>Apellidos</th><th>Nombre(s)</th><th>Matricula</th><th class="c">Unidad</th><th class="c">Inasistencias</th><th class="c">Status</th><th class="c">Comunicarse</th></tr></thead>
            <tbody>
            <?php foreach ($lista as $a): ?>
                <tr data-materia="<?php echo $h(mb_strtolower($a['materia'])); ?>" data-clave="<?php echo $h(mb_strtolower($a['apellidos'] . ' ' . $a['nombres'])); ?>" data-num="<?php echo $h($a['matricula']); ?>"
                    data-texto="<?php echo $h(mb_strtolower($a['apellidos'] . ' ' . $a['nombres'] . ' ' . $a['matricula'] . ' ' . $a['materia'])); ?>">
                    <td><?php echo $h($a['apellidos']); ?></td>
                    <td><?php echo $h($a['nombres']); ?><span class="dc-mini"><?php echo $h($a['materia']); ?></span></td>
                    <td><?php echo $h($a['matricula']); ?></td>
                    <td class="c"><?php echo unidadDeFecha(); ?></td>
                    <td class="c"><span class="<?php echo $a['estatus'] === 'critico' ? 'dc-crit' : ''; ?>"><?php echo $a['faltas'] . '/' . $a['total']; ?></span></td>
                    <td class="c"><?php $se = $estatusTxt[$a['estatus']] ?? null;
                        if ($se):
                            $rest = faltasRestantes($a['faltas'], $a['limite']);
                            $tip = $se[2] ?: ($rest === 0 ? 'Una falta más y queda en crítico' : 'A ' . ($rest + 1) . ' faltas de pasar a crítico'); ?>
                        <span class="al-badge <?php echo $se[1]; ?>" title="<?php echo $h($tip); ?>"><?php echo $se[0]; ?></span>
                        <span class="dc-mini"><?php echo $h($a['estatus'] === 'critico' ? 'Sin derecho a examen' : 'A ' . ($rest + 1) . ' falta' . ($rest + 1 === 1 ? '' : 's') . ' de crítico'); ?></span>
                        <?php endif; ?></td>
                    <td class="c"><button type="button" class="al-btn green small js-mensaje"
                        data-para="<?php echo $h($a['matricula']); ?>" data-nombre="<?php echo $h($a['nombres'] . ' ' . $a['apellidos']); ?>"
                        data-texto="<?php echo $h($a['estatus'] === 'critico'
                            ? 'Hola, llevas ' . $a['faltas'] . ' inasistencias en ' . $a['materia'] . ' y superaste el límite (' . $a['limite'] . '): por ahora no tienes derecho a examen. Por favor acércate conmigo.'
                            : 'Hola, llevas ' . $a['faltas'] . ' inasistencias en ' . $a['materia'] . ' (el límite es ' . $a['limite'] . '). Estás a ' . (faltasRestantes($a['faltas'], $a['limite']) + 1) . ' falta(s) de perder el derecho a examen. Por favor acércate conmigo.'); ?>">
                        Enviar Mnje <i class="fa-solid fa-arrow-right"></i></button></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="al-empty" id="vacio-tabla" <?php echo $lista ? 'hidden' : ''; ?>>Ningún alumno de este grupo está en riesgo.</p>
    </div>
</section>

<dialog id="dlg-mensaje" class="dc-dialog">
    <form method="POST" action="docente_alumnado.php?vista=riesgo">
        <input type="hidden" name="accion" value="mensaje">
        <input type="hidden" name="para_id" id="m-para">
        <input type="hidden" name="grupo" value="<?php echo $h($grupo); ?>">
        <h2 class="dc-h2">Enviar mensaje</h2>
        <p class="al-sub" id="m-nombre"></p>
        <textarea name="cuerpo" id="m-cuerpo" rows="4" maxlength="600" required></textarea>
        <div class="al-actions">
            <button type="button" class="al-btn ghost" id="m-cancelar">Cancelar</button>
            <button type="submit" class="al-btn green">Enviar <i class="fa-solid fa-arrow-right"></i></button>
        </div>
    </form>
</dialog>

<?php elseif ($vista === 'justificantes'): ?>
<section class="al-panel">
    <div class="al-panel-head">
        <h1>Historial de Justificantes y Estatus</h1>
    </div>
    <div class="al-table-wrap">
        <table class="al-table">
            <thead><tr><th>Justificante</th><th>Materia</th><th class="c">Unidad</th><th class="c">Status</th><th class="c">Fecha de Solicitud</th><th class="c">Action</th></tr></thead>
            <tbody>
            <?php foreach ($justificantes as $j): $st = $estadoJust[$j['estado']] ?? ['—', 'info']; ?>
                <tr>
                    <td><?php echo $h(etiquetaJustificante($j['causa'] ?? null)); ?><span class="dc-mini"><?php echo $h($j['alumno_nombre']); ?></span></td>
                    <td><?php echo $h($j['nombre_materia']); ?></td>
                    <td class="c"><?php echo ((int)($j['unidad'] ?? 0) >= 1 && (int)$j['unidad'] <= NUM_UNIDADES) ? (int)$j['unidad'] : '—'; ?></td>
                    <td class="c"><span class="al-badge <?php echo $st[1]; ?>"><?php echo $st[0]; ?></span></td>
                    <td class="c"><?php echo date('d/m/Y', strtotime($j['creado_en'])); ?></td>
                    <td class="c"><a class="al-chip" href="docente_alumnado.php?vista=detalle&id=<?php echo (int)$j['id']; ?>">Detalles</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (!$justificantes): ?><p class="al-empty">Tus alumnos todavía no han enviado reportes.</p><?php endif; ?>
    </div>
</section>

<?php elseif ($vista === 'detalle'): $j = $detalle; $st = $estadoJust[$j['estado']] ?? ['—', 'info']; ?>
<section class="al-panel">
    <a href="docente_alumnado.php?vista=justificantes" class="al-back"><i class="fa-solid fa-arrow-left"></i> Historial de Justificantes</a>
    <div class="al-det-head">
        <h1>Detalle del Justificante</h1>
        <span class="al-badge big <?php echo $st[1]; ?>"><?php echo $st[0]; ?></span>
    </div>

    <div class="dc-box dc-box-menta">
        <div><dt>Justificante</dt><dd><?php echo $h(etiquetaJustificante($j['causa'] ?? null)); ?></dd></div>
        <div><dt>Alumno</dt><dd><?php echo $h($j['alumno_nombre'] . ' · ' . $j['alumno_id']); ?></dd></div>
        <div><dt>Fecha de solicitud</dt><dd><?php echo date('d/m/Y', strtotime($j['creado_en'])); ?></dd></div>
    </div>

    <div class="dc-box">
        <div class="dc-row">
            <div><dt>Materia</dt><dd><?php echo $h($j['nombre_materia']); ?></dd></div>
            <div><dt>Unidad</dt><dd><?php echo ((int)($j['unidad'] ?? 0) >= 1 && (int)$j['unidad'] <= NUM_UNIDADES) ? (int)$j['unidad'] : '—'; ?></dd></div>
            <div><dt>Docente</dt><dd><?php echo $h($user['nombre']); ?></dd></div>
        </div>
        <hr>
        <div class="dc-row">
            <div><dt>Justificar</dt><dd><?php echo ($j['tipo_reporte'] ?? '') === 'retardo' ? 'Retardo' : 'Inasistencia'; ?></dd></div>
            <div><dt>Fecha de la Inasistencia/Retardo</dt><dd><?php echo date('d/m/Y', strtotime($j['fecha'])); ?></dd></div>
        </div>
        <hr>
        <div class="dc-row">
            <div><dt>Causa</dt><dd><?php echo $h(!empty($j['causa']) ? (CAUSAS_JUSTIFICANTE[$j['causa']][0] ?? $j['causa']) : '—'); ?></dd></div>
            <div><dt>Motivo</dt><dd><?php echo nl2br($h($j['motivo'])); ?></dd></div>
        </div>
    </div>

    <?php if ($j['estado'] === 'rechazado' && !empty($j['comentario_docente'])): ?>
        <div class="al-just bad"><h3>Tu comentario al rechazar</h3><p><?php echo nl2br($h($j['comentario_docente'])); ?></p></div>
    <?php endif; ?>

    <h2 class="dc-h2 dc-gap-s">Documento adjunto</h2>
    <?php if (!empty($j['archivo'])): ?>
        <div class="al-doc">
            <span><i class="fa-regular fa-file"></i> <?php echo $h($j['archivo_nombre'] ?: 'Documento'); ?></span>
            <a class="al-btn ghost small" href="ver_justificante.php?id=<?php echo (int)$j['id']; ?>&descargar=1"><i class="fa-solid fa-download"></i> Descargar</a>
        </div>
    <?php else: ?>
        <p class="al-sub muted">El alumno no adjuntó ningún documento.</p>
    <?php endif; ?>

    <form method="POST" action="docente_alumnado.php?vista=detalle&id=<?php echo (int)$j['id']; ?>" class="dc-resolver" id="form-resolver">
        <input type="hidden" name="accion" value="resolver">
        <input type="hidden" name="id" value="<?php echo (int)$j['id']; ?>">
        <?php if ($j['estado'] === 'pendiente'): ?>
            <label class="dc-comment" id="caja-comentario">Comentario (obligatorio si lo rechazas)
                <textarea name="comentario" rows="3" maxlength="500" placeholder="Ej: El comprobante no corresponde a la fecha de la falta."></textarea>
            </label>
        <?php endif; ?>
        <div class="al-actions between">
            <span class="al-note"><i class="fa-solid fa-lock"></i> Reporte enviado · Información de solo consulta</span>
            <?php if ($j['estado'] === 'pendiente'): ?>
                <span class="dc-btns">
                    <button type="submit" name="decision" value="aceptar" class="al-btn green">Aprobar</button>
                    <button type="submit" name="decision" value="rechazar" class="al-btn red" id="btn-rechazar">Rechazar</button>
                </span>
            <?php endif; ?>
        </div>
    </form>
</section>
<?php endif; ?>

<script src="public/alumno.js"></script>
<script src="public/docente.js"></script>
<?php require_once __DIR__ . '/footer.php'; ?>
