<?php
// Plantilla del área del administrador (Docentes, Clases, Cajas ESP32).
// La carga header.php cuando el rol es administrativo y la página define AREA_ADMIN.
// Variables disponibles: $user, $current_page
require_once __DIR__ . '/includes/alumno_datos.php';
$enDocentes = $current_page === 'docentes.php';
$enClases = $current_page === 'clases.php';
$enCajas = $current_page === 'dispositivos.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administración</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="public/alumno.css">
    <link rel="stylesheet" href="public/docente.css">
    <link rel="stylesheet" href="public/admin.css">
</head>
<body class="alumno docente admin">
    <aside class="al-sidebar">
        <div class="al-profile">
            <div class="al-avatar"><?php echo htmlspecialchars(iniciales($user['nombre'])); ?></div>
            <div class="al-name"><?php echo htmlspecialchars($user['nombre']); ?></div>
        </div>

        <nav class="al-menu">
            <a href="docentes.php" class="<?php echo $enDocentes ? 'active' : ''; ?>">
                <i class="fa-solid fa-cube"></i><span>Docentes</span>
            </a>
            <a href="clases.php" class="<?php echo $enClases ? 'active' : ''; ?>">
                <i class="fa-solid fa-cube"></i><span>Clases</span>
            </a>
            <a href="dispositivos.php" class="<?php echo $enCajas ? 'active' : ''; ?>">
                <i class="fa-regular fa-id-badge"></i><span>Cajas ESP32</span>
            </a>
        </nav>

        <a href="logout.php" class="al-logout">
            <i class="fa-solid fa-right-from-bracket"></i><span>Cerrar sesión</span>
        </a>
    </aside>

    <div class="al-main">
