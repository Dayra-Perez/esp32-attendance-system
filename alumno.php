<?php
// alumno.php
require_once 'includes/config.php';
require_once 'includes/conexion.php';

session_start();

// Validar que el usuario haya iniciado sesión y sea de rol alumno
if (!isset($_SESSION['usuario']) || !isset($_SESSION['usuario']['rol']) || $_SESSION['usuario']['rol'] !== 'alumno') {
    header("Location: login.php");
    exit();
}

$alumno_nombre = $_SESSION['usuario']['nombre'] ?? 'Alumno';
$alumno_matricula = $_SESSION['usuario']['matricula'] ?? '';

// 1. Obtener métricas generales del alumno filtrando por su matrícula
$sql_metricas = "SELECT 
                    SUM(CASE WHEN a.estado = 'asistencia' THEN 1 ELSE 0 END) AS total_asistencias,
                    SUM(CASE WHEN a.estado = 'retardo' THEN 1 ELSE 0 END) AS total_retardos,
                    SUM(CASE WHEN a.estado = 'falta' THEN 1 ELSE 0 END) AS total_faltas,
                    COUNT(a.id) AS total_registros
                 FROM asistencias a
                 INNER JOIN usuarios u ON a.usuario_id = u.id_o_como_se_llame (o directo por matricula si la relación es así) ..."; 

$sql_metricas = "SELECT 
                    SUM(CASE WHEN a.estado = 'asistencia' THEN 1 ELSE 0 END) AS total_asistencias,
                    SUM(CASE WHEN a.estado = 'retardo' THEN 1 ELSE 0 END) AS total_retardos,
                    SUM(CASE WHEN a.estado = 'falta' THEN 1 ELSE 0 END) AS total_faltas,
                    COUNT(*) AS total_registros
                 FROM asistencias a 
                 INNER JOIN usuarios u ON a.usuario_id = u.id 
                 WHERE u.matricula = :matricula";

try {
    $stmt = $pdo->prepare($sql_metricas);
    $stmt->execute(['matricula' => $alumno_matricula]);
    $metricas = $stmt->fetch();
} catch (Exception $e) {
    // Si la relación usa otro nombre de columna, puedes manejarlo aquí de forma segura
    $metricas = [];
}

$total_asistencias = $metricas['total_asistencias'] ?? 0;
$total_retardos = $metricas['total_retardos'] ?? 0;
$total_faltas = $metricas['total_faltas'] ?? 0;
$total_clases = $metricas['total_registros'] ?? 0;

// Calculo del  porcentaje de asistencia
$porcentaje_asistencia = ($total_clases > 0) ? round((($total_asistencias + ($total_retardos * 0.5)) / $total_clases) * 100, 1) : 100;

// 2. obtenemos el  historial  de asistencias del alumno
$sql_historial = "SELECT a.fecha, a.hora, a.estado, c.nombre_clase, c.codigo_materia 
                  FROM asistencias a 
                  INNER JOIN usuarios u ON a.usuario_id = u.id 
                  LEFT JOIN clases c ON a.clase_id = c.id 
                  WHERE u.matricula = :matricula 
                  ORDER BY a.fecha DESC, a.hora DESC";

try {
    $stmt_h = $pdo->prepare($sql_historial);
    $stmt_h->execute(['matricula' => $alumno_matricula]);
    $historial = $stmt_h->fetchAll();
} catch (Exception $e) {
    $historial = [];
}

include 'header.php';
?>

<div class="container my-4">
    <!-- Encabezado de Bienvenida -->
    <div class="row mb-4 align-items-center bg-white p-4 rounded shadow-sm border-start border-primary border-5">
        <div class="col-md-8">
            <h2 class="fw-bold text-dark mb-1">¡Hola, <?= htmlspecialchars($alumno_nombre); ?>! 👋</h2>
            <p class="text-muted mb-0">Matrícula: <span class="badge bg-secondary"><?= htmlspecialchars($alumno_matricula); ?></span> | Panel del Estudiante</p>
        </div>
        <div class="col-md-4 text-md-end mt-3 mt-md-0">
            <a href="logout.php" class="btn btn-outline-danger btn-sm">
                <i class="fas fa-sign-out-alt me-1"></i> Cerrar Sesión
            </a>
        </div>
    </div>

    <!-- Tarjetas de Métricas de Asistencia -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card text-center border-0 shadow-sm bg-success text-white h-100">
                <div class="card-body py-3">
                    <i class="fas fa-check-circle fa-2x mb-2 opacity-75"></i>
                    <h3 class="fw-bold mb-0"><?= $total_asistencias; ?></h3>
                    <small class="text-uppercase fw-semibold">Asistencias</small>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card text-center border-0 shadow-sm bg-warning text-dark h-100">
                <div class="card-body py-3">
                    <i class="fas fa-clock fa-2x mb-2 opacity-75"></i>
                    <h3 class="fw-bold mb-0"><?= $total_retardos; ?></h3>
                    <small class="text-uppercase fw-semibold">Retardos</small>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card text-center border-0 shadow-sm bg-danger text-white h-100">
                <div class="card-body py-3">
                    <i class="fas fa-times-circle fa-2x mb-2 opacity-75"></i>
                    <h3 class="fw-bold mb-0"><?= $total_faltas; ?></h3>
                    <small class="text-uppercase fw-semibold">Inasistencias</small>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card text-center border-0 shadow-sm bg-info text-white h-100">
                <div class="card-body py-3">
                    <i class="fas fa-percentage fa-2x mb-2 opacity-75"></i>
                    <h3 class="fw-bold mb-0"><?= $porcentaje_asistencia; ?>%</h3>
                    <small class="text-uppercase fw-semibold">Efectividad</small>
                </div>
            </div>
        </div>
    </div>

    <!-- Tabla de Registro e Historial -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="fw-bold mb-0 text-primary">
                <i class="fas fa-calendar-alt me-2"></i>Historial de Asistencias del Periodo
            </h5>
            <span class="badge bg-light text-dark border"><?= count($historial); ?> registros</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th scope="col" class="ps-3">Fecha</th>
                            <th scope="col">Hora</th>
                            <th scope="col">Materia / Clase</th>
                            <th scope="col" class="text-center">Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($historial)): ?>
                            <?php foreach ($historial as $row): ?>
                                <tr>
                                    <td class="ps-3 fw-semibold">
                                        <?= date('d/m/Y', strtotime($row['fecha'])); ?>
                                    </td>
                                    <td class="text-muted">
                                        <i class="far fa-clock me-1"></i><?= date('g:i A', strtotime($row['hora'])); ?>
                                    </td>
                                    <td>
                                        <span class="fw-semibold"><?= htmlspecialchars($row['nombre_clase'] ?? 'Clase General'); ?></span>
                                        <?php if (!empty($row['codigo_materia'])): ?>
                                            <br><small class="text-muted"><?= htmlspecialchars($row['codigo_materia']); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php 
                                            $badge_class = 'bg-secondary';
                                            $estado_texto = ucfirst($row['estado']);
                                            
                                            if ($row['estado'] == 'asistencia') {
                                                $badge_class = 'bg-success';
                                                $estado_texto = 'Presente';
                                            } elseif ($row['estado'] == 'retardo') {
                                                $badge_class = 'bg-warning text-dark';
                                                $estado_texto = 'Retardo';
                                            } elseif ($row['estado'] == 'falta') {
                                                $badge_class = 'bg-danger';
                                                $estado_texto = 'Inasistencia';
                                            }
                                        ?>
                                        <span class="badge rounded-pill <?= $badge_class; ?> px-3 py-2">
                                            <?= $estado_texto; ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="text-center py-4 text-muted">
                                    <i class="fas fa-folder-open fa-2x mb-2 text-secondary"></i>
                                    <p class="mb-0">Aún no registras asistencias ni inasistencias en este periodo.</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>