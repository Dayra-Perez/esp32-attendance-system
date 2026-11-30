<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
$rol = $_SESSION['usuario']['rol'] ?? '';
if ($rol === '') { header('Location: login.php'); exit; }
$destino = ['alumno' => 'asistencia.php', 'docente' => 'docente_asistencia.php'][$rol] ?? 'clases.php';
header('Location: ' . $destino);
exit;
