<?php
// Dashboard del alumno (lo carga index.php cuando el rol es "alumno")
require_once __DIR__ . '/includes/conexion.php';
require_once __DIR__ . '/api/attendance_helper.php';
require_once __DIR__ . '/includes/docente_datos.php';

$user = $_SESSION['usuario'];
$matricula = $user['matricula'];
$error = '';
$cursos = $historial = $clasesHoy = $mensajes = [];

try {
    generarFaltasPendientes($pdo);
    $cursos = cursosDelAlumno($pdo, $matricula);
    $historial = historialDelAlumno($pdo, $matricula);

    $stmt = $pdo->prepare("
        SELECT c.nombre_materia, c.hora_inicio, c.hora_fin, c.aula, a.estado
        FROM inscripciones i
        JOIN clases c ON c.id = i.clase_id
        LEFT JOIN asistencias a ON a.clase_id = c.id AND a.usuario_id = :m1 AND a.fecha = :f
        WHERE i.alumno_id = :m2 AND c.dia_semana = :d
        ORDER BY c.hora_inicio
    ");
    $stmt->execute(['m1' => $matricula, 'f' => fechaHoy(), 'm2' => $matricula, 'd' => obtenerDiaSemanaEspanol()]);
    $clasesHoy = $stmt->fetchAll();

    // Mensajes de los docentes (se marcan como leídos al mostrarlos)
    asegurarTablasDocente($pdo);
    $stmt = $pdo->prepare("SELECT m.id, m.cuerpo, m.creado_en, m.leido, u.nombre AS de_nombre
                           FROM mensajes m JOIN usuarios u ON u.matricula = m.de_id
                           WHERE m.para_id = :m ORDER BY m.creado_en DESC, m.id DESC LIMIT 5");
    $stmt->execute(['m' => $matricula]);
    $mensajes = $stmt->fetchAll();
    $pdo->prepare("UPDATE mensajes SET leido = 1 WHERE para_id = :m AND leido = 0")->execute(['m' => $matricula]);
} catch (PDOException $e) {
    $error = mensajeErrorBD($e, 'cargar tu panel', $user['rol'] ?? null, 'index.php');
}

$cuenta = ['presente' => 0, 'retardo' => 0, 'justificado' => 0, 'falta' => 0];
$fechasRetardo = [];
foreach ($historial as $r) {
    $cuenta[$r['estado'] ?: 'falta']++;
    if ($r['estado'] === 'retardo') $fechasRetardo[] = $r['fecha'];
}
$total = array_sum($cuenta);
// 2 retardos acumulados en la misma unidad = 1 falta
$faltasTotales = $cuenta['falta'] + faltasPorRetardos($fechasRetardo);
$pct = $total ? round((($total - $faltasTotales) / $total) * 100) : 100;
$conDerecho = count(array_filter($cursos, fn($c) => $c['estatus'] !== 'critico'));
$enRiesgo = array_filter($cursos, fn($c) => $c['estatus'] !== 'seguro');
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$estadoTxt = ['presente' => ['Presente', 'ok'], 'retardo' => ['Retardo', 'warn'], 'justificado' => ['Justificado', 'info'], 'falta' => ['Falta', 'bad']];
$riesgoTxt = ['seguro' => ['Seguro', 'ok'], 'advertencia' => ['Advertencia', 'warn'], 'critico' => ['Crítico', 'bad']];

require_once __DIR__ . '/header.php';
?>
<h1 class="al-hello">Hola, <?php echo $h(explode(' ', trim($user['nombre']))[0]); ?></h1>
<p class="al-head-sub"><?php echo ucfirst(obtenerDiaSemanaEspanol()) . ' ' . date('d/m/Y'); ?></p>

<?php if ($error): ?><div class="al-alert bad"><i class="fa-solid fa-circle-exclamation"></i> <?php echo $h($error); ?></div><?php endif; ?>

<div class="al-stats">
    <div class="al-stat"><small>% de asistencia</small><strong><?php echo $pct; ?>%</strong></div>
    <div class="al-stat"><small>Retardos</small><strong><?php echo $cuenta['retardo']; ?></strong></div>
    <div class="al-stat"><small>Faltas</small><strong><?php echo $faltasTotales; ?></strong></div>
    <div class="al-stat"><small>Derecho a exámenes</small><strong><?php echo $conDerecho . '/' . count($cursos); ?></strong></div>
</div>

<?php if ($mensajes): ?>
<section class="al-panel" style="margin-bottom: 20px;">
    <h1>Mensajes de tus docentes</h1>
    <div class="al-table-wrap">
        <table class="al-table" style="min-width:0">
            <tbody>
            <?php foreach ($mensajes as $m): ?>
                <tr>
                    <td style="width:34%"><?php echo $h($m['de_nombre']); ?><span class="dc-mini"><?php echo date('d/m/Y H:i', strtotime($m['creado_en'])); ?></span></td>
                    <td><?php echo $h($m['cuerpo']); ?></td>
                    <td class="c"><?php echo $m['leido'] ? '' : '<span class="al-badge warn">Nuevo</span>'; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<div class="al-two">
    <section class="al-panel">
        <h1>Clases de hoy</h1>
        <div class="al-table-wrap">
            <table class="al-table">
                <thead><tr><th>Materia</th><th>Horario</th><th>Aula</th><th class="c">Status</th></tr></thead>
                <tbody>
                <?php foreach ($clasesHoy as $c): $st = $c['estado'] ? $estadoTxt[$c['estado']] : null; ?>
                    <tr>
                        <td><?php echo $h($c['nombre_materia']); ?></td>
                        <td><?php echo date('H:i', strtotime($c['hora_inicio'])) . ' - ' . date('H:i', strtotime($c['hora_fin'])); ?></td>
                        <td><?php echo $h($c['aula'] ?: '—'); ?></td>
                        <td class="c"><?php echo $st ? '<span class="al-badge ' . $st[1] . '">' . $st[0] . '</span>' : '<span class="al-sub muted">Pendiente</span>'; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (!$clasesHoy): ?><p class="al-empty">Hoy no tienes clases.</p><?php endif; ?>
        </div>
    </section>

    <section class="al-panel">
        <h1>Materias a vigilar</h1>
        <p class="al-sub">Derecho a exámen</p>
        <div class="al-table-wrap">
            <table class="al-table" style="min-width:0">
                <tbody>
                <?php foreach ($enRiesgo as $c): $st = $riesgoTxt[$c['estatus']]; ?>
                    <tr>
                        <td><?php echo $h($c['materia']); ?></td>
                        <td class="c"><?php echo $c['faltas'] . '/' . $c['limite']; ?> faltas</td>
                        <td class="c"><span class="al-badge <?php echo $st[1]; ?>"><?php echo $st[0]; ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (!$enRiesgo): ?><p class="al-empty">Todas tus materias están en estatus seguro.</p><?php endif; ?>
        </div>
        <div class="al-actions"><a href="asistencia.php?vista=riesgo" class="al-btn ghost small">Ver riesgo completo</a></div>
    </section>
</div>
<?php require_once __DIR__ . '/footer.php'; ?>
