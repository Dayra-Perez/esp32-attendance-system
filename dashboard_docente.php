<?php
// Dashboard del docente (lo carga index.php cuando el rol es "docente")
require_once __DIR__ . '/includes/conexion.php';
require_once __DIR__ . '/api/attendance_helper.php';
require_once __DIR__ . '/includes/docente_datos.php';

$user = $_SESSION['usuario'];
$doc = $user['matricula'];
$error = '';
$clasesHoy = [];
$riesgo = []; $pendientes = 0; $dias = null; $nAlumnos = 0;
asegurarColumnasJustificantes($pdo);
asegurarTablasDocente($pdo);
generarFaltasPendientes($pdo); // cierra las clases que ya terminaron (falta automática)

try {
    $filas = alumnosDelDocente($pdo, $doc);
    $riesgo = array_filter($filas, fn($f) => $f['estatus'] !== 'seguro');
    $nAlumnos = count(array_unique(array_column($filas, 'matricula')));
    $pendientes = contarPendientesDocente($pdo, $doc);
    $dias = diasProximoCierre($pdo, $doc);

    $stmt = $pdo->prepare("
        SELECT c.nombre_materia, c.hora_inicio, c.hora_fin, c.aula, c.grupo, c.semestre,
               (SELECT COUNT(*) FROM inscripciones i WHERE i.clase_id = c.id) AS alumnos
        FROM clases c WHERE c.docente_id = :d AND c.dia_semana = :dia ORDER BY c.hora_inicio
    ");
    $stmt->execute(['d' => $doc, 'dia' => obtenerDiaSemanaEspanol()]);
    $clasesHoy = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = mensajeErrorBD($e, 'cargar tu panel', $user['rol'] ?? null, 'index.php');
}
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$nombrePila = preg_replace('/^(M\.?A\.?|Dr\.?|Dra\.?|Mtro\.?|Mtra\.?|Ing\.?|Lic\.?)\s+/iu', '', trim($user['nombre']));

require_once __DIR__ . '/header.php';
?>
<h1 class="al-hello">Hola, <?php echo $h(explode(' ', $nombrePila)[0]); ?></h1>
<p class="al-head-sub"><?php echo ucfirst(obtenerDiaSemanaEspanol()) . ' ' . date('d/m/Y'); ?></p>
<?php if ($error): ?><div class="al-alert bad"><i class="fa-solid fa-circle-exclamation"></i> <?php echo $h($error); ?></div><?php endif; ?>

<div class="al-stats">
    <a class="al-stat" href="docente_alumnado.php"><small>Mis alumnos</small><strong><?php echo $nAlumnos; ?></strong></a>
    <a class="al-stat" href="docente_alumnado.php?vista=riesgo"><small>Alumnos en riesgo</small><strong><?php echo count(array_unique(array_column($riesgo, 'matricula'))); ?></strong></a>
    <a class="al-stat" href="docente_alumnado.php?vista=justificantes"><small>Reportes pendientes</small><strong><?php echo $pendientes; ?></strong></a>
    <a class="al-stat" href="docente_asistencia.php?vista=calendario"><small>Próximo evento</small><strong><?php echo $dias === null ? '—' : $dias . ($dias === 1 ? ' día' : ' días'); ?></strong></a>
</div>

<section class="al-panel">
    <h1>Clases de hoy</h1>
    <div class="al-table-wrap">
        <table class="al-table">
            <thead><tr><th>Materia</th><th class="c">Grupo</th><th>Horario</th><th>Aula</th><th class="c">Alumnos</th></tr></thead>
            <tbody>
            <?php foreach ($clasesHoy as $c): ?>
                <tr>
                    <td><?php echo $h($c['nombre_materia']); ?></td>
                    <td class="c"><?php echo $h(etiquetaGrupo($c['semestre'], $c['grupo'])); ?></td>
                    <td><?php echo date('H:i', strtotime($c['hora_inicio'])) . ' - ' . date('H:i', strtotime($c['hora_fin'])); ?></td>
                    <td><?php echo $h($c['aula'] ?: '—'); ?></td>
                    <td class="c"><?php echo (int)$c['alumnos']; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (!$clasesHoy): ?><p class="al-empty">Hoy no tienes clases.</p><?php endif; ?>
    </div>
</section>
<?php require_once __DIR__ . '/footer.php'; ?>
