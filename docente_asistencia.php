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
asegurarTablasDocente($pdo);
generarFaltasPendientes($pdo); // cierra las clases que ya terminaron (falta automática)
$vista = $_GET['vista'] ?? 'historial';
if (!in_array($vista, ['historial', 'calendario', 'reubicar'], true)) $vista = 'historial';
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

try {
    $cursos = cursosDelDocente($pdo, $doc);
} catch (PDOException $e) {
    $cursos = [];
    $error = mensajeErrorBD($e, 'cargar tus materias', $user['rol'], 'docente_asistencia.php');
}

$form = ['materia' => '', 'unidad' => unidadDeFecha(), 'fecha' => '', 'evento' => '', 'caja' => '', 'motivo' => ''];

// -------------------------------------------------------------------------
// ACCIONES
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    foreach ($form as $k => $v) $form[$k] = trim((string)($_POST[$k] ?? $v));
    $curso = buscarCurso($cursos, $form['materia']);
    try {
        if ($accion === 'agendar') {
            $vista = 'calendario';
            $f = DateTime::createFromFormat('Y-m-d', $form['fecha']);
            $fOk = $f && $f->format('Y-m-d') === $form['fecha'];
            $unidad = (int)$form['unidad'];
            if (!$curso) $error = 'Elige la materia.';
            elseif ($unidad < 1 || $unidad > NUM_UNIDADES) $error = 'Elige la unidad.';
            elseif (!$fOk) $error = 'Indica la fecha límite.';
            elseif ($form['fecha'] < fechaHoy()) $error = 'La fecha límite no puede ser anterior a hoy.';
            elseif (mb_strlen($form['evento']) < 3 || mb_strlen($form['evento']) > 200) $error = 'Escribe la descripción del evento (3 a 200 caracteres).';
            else {
                $pdo->prepare("INSERT INTO calendario_academico (docente_id, clase_id, unidad, evento, fecha_limite) VALUES (:d,:c,:u,:e,:f)")
                    ->execute(['d' => $doc, 'c' => $curso['clases'][0], 'u' => $unidad, 'e' => $form['evento'], 'f' => $form['fecha']]);
                header('Location: docente_asistencia.php?vista=calendario&ok=agendado');
                exit;
            }
        } elseif ($accion === 'borrar_evento') {
            $pdo->prepare("DELETE FROM calendario_academico WHERE id = :i AND docente_id = :d")
                ->execute(['i' => (int)($_POST['id'] ?? 0), 'd' => $doc]);
            header('Location: docente_asistencia.php?vista=calendario&ok=borrado');
            exit;
        } elseif ($accion === 'reubicar') {
            $vista = 'reubicar';
            if (!$curso) {
                $error = 'Elige la materia.';
            } elseif (mb_strlen($form['motivo']) < 5 || mb_strlen($form['motivo']) > 300) {
                $error = 'Escribe el motivo (5 a 300 caracteres).';
            } else {
                $stmt = $pdo->prepare("SELECT device_id, nombre, aula FROM dispositivos WHERE device_id = :d AND estado = 'activo' LIMIT 1");
                $stmt->execute(['d' => $form['caja']]);
                $caja = $stmt->fetch();
                if (!$caja) {
                    $error = 'Elige una caja disponible.';
                } elseif (trim((string)$caja['aula']) === '') {
                    $error = 'Esa caja no tiene aula asignada; pídele al administrador que se la asigne.';
                } elseif (strcasecmp(trim((string)$curso['aula']), trim($caja['aula'])) === 0) {
                    $error = 'La clase ya está asignada a esa caja (aula ' . $caja['aula'] . ').';
                } else {
                    $pdo->beginTransaction();
                    $in = implode(',', array_fill(0, count($curso['clases']), '?'));
                    $pdo->prepare("UPDATE clases SET aula = ? WHERE docente_id = ? AND id IN ($in)")
                        ->execute(array_merge([trim($caja['aula']), $doc], $curso['clases']));
                    $pdo->prepare("INSERT INTO cambios_aula (docente_id, clase_id, aula_anterior, aula_nueva, caja, motivo) VALUES (:d,:c,:a,:n,:cj,:m)")
                        ->execute(['d' => $doc, 'c' => $curso['clases'][0], 'a' => $curso['aula'], 'n' => trim($caja['aula']),
                                   'cj' => $caja['device_id'], 'm' => $form['motivo']]);
                    $pdo->commit();
                    header('Location: docente_asistencia.php?vista=reubicar&ok=reubicado');
                    exit;
                }
            }
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = mensajeErrorBD($e, 'guardar el cambio', $user['rol'], 'docente_asistencia.php');
    }
}
if (($_GET['ok'] ?? '') === 'borrado') $aviso = 'Evento eliminado del calendario.';
if (($_GET['ok'] ?? '') === 'agendado') $aviso = 'Evento agregado al calendario académico.';
if (($_GET['ok'] ?? '') === 'reubicado') $aviso = 'Clase reubicada: la caja ya tomará asistencia en la nueva aula.';

// -------------------------------------------------------------------------
// DATOS
// -------------------------------------------------------------------------
$historial = $eventos = $cambios = $cajas = [];
$diasCierre = null;
try {
    $historial = historialDelDocente($pdo, $doc);
    $diasCierre = diasProximoCierre($pdo, $doc);

    $stmt = $pdo->prepare("
        SELECT e.*, c.nombre_materia, c.grupo, c.semestre
        FROM calendario_academico e JOIN clases c ON c.id = e.clase_id
        WHERE e.docente_id = :d
        ORDER BY (e.fecha_limite < CURDATE()), IF(e.fecha_limite < CURDATE(), -TO_DAYS(e.fecha_limite), TO_DAYS(e.fecha_limite)), c.nombre_materia
    ");
    $stmt->execute(['d' => $doc]);
    $eventos = $stmt->fetchAll();

    $stmt = $pdo->prepare("
        SELECT x.*, c.nombre_materia, c.grupo, c.semestre
        FROM cambios_aula x JOIN clases c ON c.id = x.clase_id
        WHERE x.docente_id = :d ORDER BY x.creado_en DESC, x.id DESC LIMIT 50
    ");
    $stmt->execute(['d' => $doc]);
    $cambios = $stmt->fetchAll();

    $cajas = $pdo->query("SELECT device_id, nombre, aula FROM dispositivos WHERE estado = 'activo' AND aula IS NOT NULL AND aula <> '' ORDER BY aula, device_id")->fetchAll();
} catch (PDOException $e) {
    $error = $error ?: mensajeErrorBD($e, 'cargar tu asistencia', $user['rol'], 'docente_asistencia.php');
}

$estadoAsist = ['presente' => ['Presente', 'ok'], 'retardo' => ['Retardo', 'warn'], 'justificado' => ['Justificado', 'info'], 'falta' => ['Falta', 'bad'], 'inhabil' => ['Inhábil', 'mute']];
$activa = ['calendario' => 'cierre', 'reubicar' => 'aula'][$vista] ?? '';

require_once __DIR__ . '/header.php';
?>
<nav class="al-cards two" aria-label="Accesos">
    <a href="docente_asistencia.php?vista=calendario" class="al-card <?php echo $activa === 'cierre' ? 'selected' : ''; ?>">
        <span class="al-card-icon"><i class="fa-regular fa-calendar"></i></span>
        <span class="al-card-text"><small>Próximo Evento</small>
            <strong><?php echo $diasCierre === null ? '—' : $diasCierre . ($diasCierre === 1 ? ' Día' : ' Días'); ?></strong></span>
    </a>
    <a href="docente_asistencia.php?vista=reubicar" class="al-card <?php echo $activa === 'aula' ? 'selected' : ''; ?>">
        <span class="al-card-icon"><i class="fa-solid fa-chalkboard-user"></i></span>
        <span class="al-card-text"><small>Cambiar / Reubicar Aula</small></span>
    </a>
</nav>

<?php if ($aviso): ?><div class="al-alert ok"><i class="fa-solid fa-circle-check"></i> <?php echo $h($aviso); ?></div><?php endif; ?>
<?php if ($error): ?><div class="al-alert bad"><i class="fa-solid fa-circle-exclamation"></i> <?php echo $h($error); ?></div><?php endif; ?>

<?php if ($vista === 'historial'): ?>
<section class="al-panel">
    <div class="al-panel-head">
        <div><h1>Asistencia</h1><p class="al-sub">Historial</p></div>
        <div class="al-tools">
            <label class="al-search"><i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" id="buscar" placeholder="Search" autocomplete="off" aria-label="Buscar"></label>
            <label class="al-sort">Sort by :
                <select id="orden" aria-label="Ordenar">
                    <option value="nuevo">Newest</option><option value="viejo">Oldest</option><option value="materia">Materia</option>
                </select></label>
        </div>
    </div>
    <div class="al-table-wrap">
        <table class="al-table" id="tabla-historial">
            <thead><tr><th>Fecha</th><th>Hora</th><th class="c">Status</th></tr></thead>
            <tbody>
            <?php foreach ($historial as $r):
                $est = $estadoAsist[$r['estado'] ?? 'falta'] ?? $estadoAsist['falta'];
                $hora = $r['estado'] ? $r['hora'] : $r['hora_inicio']; ?>
                <tr data-fecha="<?php echo $h($r['fecha']); ?>" data-hora="<?php echo $h($hora); ?>"
                    data-materia="<?php echo $h(mb_strtolower($r['nombre_materia'])); ?>"
                    data-texto="<?php echo $h(mb_strtolower($r['nombre_materia'] . ' ' . $est[0] . ' ' . date('d/m/Y', strtotime($r['fecha'])))); ?>">
                    <td><?php echo date('d/m/Y', strtotime($r['fecha'])); ?><span class="dc-mini"><?php echo $h($r['nombre_materia']); ?></span></td>
                    <td><?php echo date('H:i', strtotime($hora)); ?></td>
                    <td class="c"><span class="al-badge <?php echo $est[1]; ?>"><?php echo $est[0]; ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="al-empty" id="vacio-historial" <?php echo $historial ? 'hidden' : ''; ?>>Aún no hay sesiones registradas.</p>
    </div>
</section>

<?php elseif ($vista === 'calendario'): ?>
<section class="al-panel">
    <h1>Calendario Académico</h1>
    <p class="al-sub">Eventos académicos: exámenes, entrega y cierre de calificaciones</p>
    <div class="al-table-wrap">
        <table class="al-table">
            <thead><tr><th>Materia</th><th class="c">Grupo</th><th class="c">Unidad</th><th>Evento</th><th class="c">Fecha Límite</th><th class="c">Días Restantes</th><th class="c"></th></tr></thead>
            <tbody>
            <?php foreach ($eventos as $e): ?>
                <tr>
                    <td><?php echo $h($e['nombre_materia']); ?></td>
                    <td class="c"><?php echo $h(etiquetaGrupo($e['semestre'], $e['grupo'])); ?></td>
                    <td class="c"><?php echo (int)$e['unidad']; ?></td>
                    <td><?php echo $h($e['evento']); ?></td>
                    <td class="c"><?php echo date('d/m/Y', strtotime($e['fecha_limite'])); ?></td>
                    <td class="c"><?php $dr = (int)floor((strtotime($e['fecha_limite']) - strtotime(fechaHoy())) / 86400); echo $dr < 0 ? 'Cerrado' : $dr; ?></td>
                    <td class="c"><form method="POST" action="docente_asistencia.php?vista=calendario" onsubmit="return confirm('¿Eliminar este evento?')" style="margin:0">
                        <input type="hidden" name="accion" value="borrar_evento"><input type="hidden" name="id" value="<?php echo (int)$e['id']; ?>">
                        <button type="submit" class="al-link" style="background:none;border:0;cursor:pointer" title="Eliminar" aria-label="Eliminar evento"><i class="fa-solid fa-trash"></i></button></form></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (!$eventos): ?><p class="al-empty">Aún no has agendado fechas.</p><?php endif; ?>
    </div>
</section>

<section class="al-panel dc-gap">
    <h1>Agregar Nuevo Evento</h1>
    <p class="al-sub">Aplicar examen, subir o cerrar calificaciones, entregas y otras fechas importantes</p>
    <form action="docente_asistencia.php?vista=calendario" method="POST" class="al-form">
        <input type="hidden" name="accion" value="agendar">
        <div class="al-grid dc-two-narrow">
            <label>Materia
                <select name="materia" required>
                    <option value="">Selecciona la materia</option>
                    <?php foreach ($cursos as $c): ?>
                        <option value="<?php echo $c['clave']; ?>" <?php echo $form['materia'] === $c['clave'] ? 'selected' : ''; ?>><?php echo $h($c['materia'] . ' · ' . $c['grupo']); ?></option>
                    <?php endforeach; ?>
                </select></label>
            <label>Unidad
                <select name="unidad" required>
                    <?php for ($u = 1; $u <= NUM_UNIDADES; $u++): ?>
                        <option value="<?php echo $u; ?>" <?php echo (int)$form['unidad'] === $u ? 'selected' : ''; ?>><?php echo $u; ?></option>
                    <?php endfor; ?>
                </select></label>
        </div>
        <label>Fecha Límite
            <input type="date" name="fecha" value="<?php echo $h($form['fecha']); ?>" min="<?php echo fechaHoy(); ?>" required></label>
        <label>Descripción del Evento
            <input type="text" name="evento" maxlength="200" value="<?php echo $h($form['evento']); ?>" placeholder="Ej: Aplicar examen de la unidad 2" required></label>
        <div class="al-actions">
            <a href="docente_asistencia.php" class="al-btn ghost">Cancelar</a>
            <button type="submit" class="al-btn green">Agregar evento</button>
        </div>
    </form>
</section>

<?php elseif ($vista === 'reubicar'): ?>
<section class="al-panel">
    <h1>Reubicar Clase</h1>
    <p class="al-sub">Programar caja ESP32</p>
    <form action="docente_asistencia.php?vista=reubicar" method="POST" class="al-form" id="form-reubicar">
        <input type="hidden" name="accion" value="reubicar">
        <div class="al-grid dc-two-narrow">
            <label>Materia
                <select name="materia" id="r-materia" required>
                    <option value="" data-grupo="">Selecciona la materia</option>
                    <?php foreach ($cursos as $c): ?>
                        <option value="<?php echo $c['clave']; ?>" data-grupo="<?php echo $h($c['grupo']); ?>" <?php echo $form['materia'] === $c['clave'] ? 'selected' : ''; ?>><?php echo $h($c['materia']); ?></option>
                    <?php endforeach; ?>
                </select></label>
            <label>Grupo
                <input type="text" id="r-grupo" value="<?php $cs = buscarCurso($cursos, $form['materia']); echo $h($cs['grupo'] ?? ''); ?>" disabled></label>
        </div>
        <label>Cajas Disponibles
            <select name="caja" required>
                <option value="">Selecciona la caja</option>
                <?php foreach ($cajas as $cj): ?>
                    <option value="<?php echo $h($cj['device_id']); ?>" <?php echo $form['caja'] === $cj['device_id'] ? 'selected' : ''; ?>><?php echo $h($cj['device_id'] . ' · Aula ' . $cj['aula']); ?></option>
                <?php endforeach; ?>
            </select></label>
        <label>Motivo
            <textarea name="motivo" rows="3" maxlength="300" required placeholder="Ej: Aula en mantenimiento"><?php echo $h($form['motivo']); ?></textarea></label>
        <div class="al-actions">
            <a href="docente_asistencia.php" class="al-btn ghost">Cancelar</a>
            <button type="submit" class="al-btn green">Enviar Reporte <i class="fa-solid fa-arrow-right"></i></button>
        </div>
    </form>
</section>

<section class="al-panel dc-gap">
    <h1>Historial de Cambios Realizados</h1>
    <div class="al-table-wrap">
        <table class="al-table">
            <thead><tr><th>Materia</th><th class="c">Grupo</th><th>Motivo</th><th class="c">Fecha</th><th class="c">Caja</th></tr></thead>
            <tbody>
            <?php foreach ($cambios as $x): ?>
                <tr>
                    <td><?php echo $h($x['nombre_materia']); ?></td>
                    <td class="c"><?php echo $h(etiquetaGrupo($x['semestre'], $x['grupo'])); ?></td>
                    <td><?php echo $h($x['motivo']); ?></td>
                    <td class="c"><?php echo date('d/m/Y', strtotime($x['creado_en'])); ?></td>
                    <td class="c"><?php echo $h($x['caja']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (!$cambios): ?><p class="al-empty">Todavía no has reubicado ninguna clase.</p><?php endif; ?>
    </div>
</section>
<?php endif; ?>

<script src="public/alumno.js"></script>
<script>
(function () {
    var m = document.getElementById('r-materia'), g = document.getElementById('r-grupo');
    if (m && g) m.addEventListener('change', function () { g.value = m.options[m.selectedIndex].getAttribute('data-grupo') || ''; });
})();
</script>
<?php require_once __DIR__ . '/footer.php'; ?>
