<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Para la insignia de justificantes pendientes del menú
require_once __DIR__ . '/includes/conexion.php';
require_once __DIR__ . '/api/attendance_helper.php';

// Verificar si el usuario está autenticado
if (!isset($_SESSION['usuario'])) {
    header("Location: login.php");
    exit;
}

$user = $_SESSION['usuario'];
$current_page = basename($_SERVER['PHP_SELF']);

// El alumno tiene su propio diseño (menú morado, tarjetas verdes)
if ($user['rol'] === 'alumno') {
    require __DIR__ . '/header_alumno.php';
    return;
}

// El administrador tiene su propio diseño en Docentes, Clases y Cajas ESP32
// (esas páginas definen AREA_ADMIN; las demás conservan la plantilla clásica).
if ($user['rol'] === 'administrativo' && defined('AREA_ADMIN')) {
    require __DIR__ . '/header_admin.php';
    return;
}

// El docente tiene su propio diseño: Dashboard, Asistencia y Alumnado.
// Las páginas viejas lo mandan a las nuevas; las nuevas definen AREA_DOCENTE.
if ($user['rol'] === 'docente') {
    if (!defined('AREA_DOCENTE')) {
        header('Location: index.php');
        exit;
    }
    require __DIR__ . '/header_docente.php';
    return;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema de Asistencia ESP32</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- FontAwesome para Iconos -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- CSS del Dashboard -->
    <link rel="stylesheet" href="public/dashboard.css">
    <link rel="stylesheet" href="public/tema.css">
</head>
<body>
    <!-- Sidebar de Navegación -->
    <aside class="sidebar">
        <div class="sidebar-brand">
            <div class="brand-icon">
                <i class="fa-solid fa-clock"></i>
            </div>
            <div class="brand-name">IoT Attendance</div>
        </div>

        <div class="sidebar-profile">
            <div class="profile-avatar">
                <?php echo strtoupper(substr($user['nombre'], 0, 1)); ?>
            </div>
            <div class="profile-info">
                <div class="profile-name" title="<?php echo htmlspecialchars($user['nombre']); ?>">
                    <?php echo htmlspecialchars($user['nombre']); ?>
                </div>
                <div class="profile-role">
                    <?php if ($user['rol'] === 'alumno'): ?>
                        <span class="badge badge-role-alumno" style="padding: 2px 6px; font-size: 0.65rem;">Alumno</span>
                    <?php elseif ($user['rol'] === 'docente'): ?>
                        <span class="badge badge-role-docente" style="padding: 2px 6px; font-size: 0.65rem;">Docente</span>
                    <?php else: ?>
                        <span class="badge badge-role-admin" style="padding: 2px 6px; font-size: 0.65rem;">Admin</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <ul class="sidebar-menu">
            <?php if ($user['rol'] === 'alumno'): ?>
                <li class="menu-item <?php echo $current_page === 'mis_clases.php' ? 'active' : ''; ?>">
                    <a href="mis_clases.php">
                        <i class="fa-solid fa-graduation-cap"></i>
                        <span>Mis Clases</span>
                    </a>
                </li>
                <li class="menu-item <?php echo $current_page === 'justificar.php' ? 'active' : ''; ?>">
                    <a href="justificar.php">
                        <i class="fa-solid fa-file-medical"></i>
                        <span>Justificar Falta</span>
                    </a>
                </li>
            <?php endif; ?>

            <?php if ($user['rol'] === 'docente'): ?>
                <?php
                    // Justificantes por revisar (insignia en el menú)
                    $justPendientes = 0;
                    if (isset($pdo) && function_exists('contarJustificantesPendientes')) {
                        try {
                            $justPendientes = contarJustificantesPendientes($pdo, $user['rol'] === 'docente' ? $user['matricula'] : null);
                        } catch (Throwable $e) {
                            $justPendientes = 0;
                        }
                    }
                ?>
                <li class="menu-item <?php echo $current_page === 'mis_grupos.php' ? 'active' : ''; ?>">
                    <a href="mis_grupos.php">
                        <i class="fa-solid fa-people-group"></i>
                        <span><?php echo $user['rol'] === 'docente' ? 'Mis Grupos' : 'Grupos y Alumnos'; ?></span>
                    </a>
                </li>
                <li class="menu-item <?php echo $current_page === 'justificantes.php' ? 'active' : ''; ?>">
                    <a href="justificantes.php">
                        <i class="fa-solid fa-file-circle-check"></i>
                        <span>Justificantes<?php echo $justPendientes > 0 ? ' <span class="badge badge-retardo" style="padding: 1px 7px;">' . $justPendientes . '</span>' : ''; ?></span>
                    </a>
                </li>
            <?php endif; ?>

            <?php if ($user['rol'] === 'docente'): ?>
                <li class="menu-item <?php echo $current_page === 'pase_lista.php' ? 'active' : ''; ?>">
                    <a href="pase_lista.php">
                        <i class="fa-solid fa-clipboard-user"></i>
                        <span>Pase de Lista</span>
                    </a>
                </li>
            <?php endif; ?>

            <?php if ($user['rol'] === 'administrativo'): ?>
                <li class="menu-item"><a href="docentes.php"><i class="fa-solid fa-cube"></i><span>Docentes</span></a></li>
                <li class="menu-item"><a href="clases.php"><i class="fa-solid fa-cube"></i><span>Clases</span></a></li>
                <li class="menu-item"><a href="dispositivos.php"><i class="fa-regular fa-id-badge"></i><span>Cajas ESP32</span></a></li>
            <?php endif; ?>
        </ul>

        <div class="sidebar-footer">
            <a href="logout.php" class="btn-primary" style="background: var(--danger); box-shadow: 0 4px 10px var(--danger-glow); padding: 10px;">
                <i class="fa-solid fa-right-from-bracket"></i>
                <span>Cerrar Sesión</span>
            </a>
        </div>
    </aside>

    <!-- Wrapper para Contenido Principal -->
    <div class="main-wrapper">
