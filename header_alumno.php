<?php
// Plantilla del área del alumno. La carga header.php cuando el rol es "alumno".
// Variables disponibles: $user, $current_page
require_once __DIR__ . '/includes/alumno_datos.php';
$enAsistencia = $current_page === 'asistencia.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Asistencia · Alumno</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="public/alumno.css">
    <link rel="stylesheet" href="public/docente.css">
</head>
<body class="alumno">
    <aside class="al-sidebar">
        <div class="al-profile">
            <div class="al-avatar"><?php echo htmlspecialchars(iniciales($user['nombre'])); ?></div>
            <div class="al-name"><?php echo htmlspecialchars($user['nombre']); ?></div>
        </div>

        <nav class="al-menu">
            <a href="asistencia.php" class="<?php echo $enAsistencia ? 'active' : ''; ?>">
                <i class="fa-regular fa-user"></i><span>Asistencia</span>
            </a>
        </nav>

        <a href="logout.php" class="al-logout">
            <i class="fa-solid fa-right-from-bracket"></i><span>Cerrar sesión</span>
        </a>
    </aside>

    <div class="al-main">
