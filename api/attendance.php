<?php
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/attendance_helper.php';
require_once __DIR__ . '/rfid_helper.php';

// Leer datos JSON enviados
$inputData = json_decode(file_get_contents("php://input"), true);

if (!$inputData) {
    responderError("No se recibieron datos válidos", "Peticion vacia");
}

$id       = isset($inputData['id']) ? trim(strtoupper($inputData['id'])) : '';
$type     = isset($inputData['type']) ? trim(strtoupper($inputData['type'])) : '';
$deviceId = isset($inputData['device_id']) ? trim($inputData['device_id']) : '';

if ($id === '' || $type === '') {
    responderError("Faltan el ID y el tipo de lectura", "Datos incompletos");
}

try {
    // ---------------------------------------------------------------------
    // IDENTIFICAR LA CAJA (ID único por ESP32)
    // ---------------------------------------------------------------------
    $dispositivo = registrarDispositivo($pdo, $deviceId);

    if ($dispositivo && $dispositivo['estado'] === 'inactivo') {
        responderError("Esta caja está deshabilitada por el administrador", "Caja bloqueada");
    }

    // ---------------------------------------------------------------------
    // FLUJO C: AUTORIZACIÓN DEL DOCENTE (bypass con tarjeta del docente)
    // ---------------------------------------------------------------------
    if ($type === 'RFID_BYPASS') {
        $studentMatricula = isset($inputData['student_matricula'])
            ? trim(strtoupper($inputData['student_matricula'])) : '';

        if ($studentMatricula === '') {
            responderError("No se indicó a qué alumno autorizar", "Falta alumno");
        }

        // 1. La tarjeta debe pertenecer a un docente o administrativo activo
        $stmtDocente = $pdo->prepare("SELECT * FROM usuarios WHERE tarjeta_rfid = :rfid AND estado = 'activo' LIMIT 1");
        $stmtDocente->execute(['rfid' => $id]);
        $docente = $stmtDocente->fetch();

        if (!$docente) {
            responderError("Esa tarjeta no está registrada en el sistema", "Tarjeta desconoc");
        }
        if (!in_array($docente['rol'], ['docente', 'administrativo'], true)) {
            responderError("Solo un docente o administrativo puede autorizar", "No es docente");
        }

        // 2. El alumno debe existir y estar activo
        $stmtAlumno = $pdo->prepare("SELECT * FROM usuarios WHERE matricula = :matricula AND estado = 'activo' LIMIT 1");
        $stmtAlumno->execute(['matricula' => $studentMatricula]);
        $alumno = $stmtAlumno->fetch();

        if (!$alumno) {
            responderError("La matrícula $studentMatricula no existe o está inactiva", "Alumno no valido");
        }

        // 3. Resolver clase activa y estado (presente / retardo / falta)
        $claseActiva = obtenerClaseActiva($pdo, $alumno);
        validarClaseParaRegistro($pdo, $alumno, $claseActiva);
        validarAulaDispositivo($dispositivo, $claseActiva);
        $claseId = $claseActiva ? $claseActiva['id'] : null;

        if (yaRegistroAsistencia($pdo, $studentMatricula, $claseId)) {
            responder([
                "success" => true,
                "status" => "duplicado",
                "userName" => $alumno['nombre'],
                "message" => "Este alumno ya tenía su asistencia registrada"
            ], "Ya registrado");
        }

        $estadoAsistencia = determinarEstadoAsistencia($claseActiva);

        // 4. Guardar la asistencia
        registrarAsistencia(
            $pdo,
            $studentMatricula,
            $claseId,
            'AUTORIZADO_DOCENTE',
            $estadoAsistencia,
            $docente['matricula'],
            $deviceId
        );

        responder([
            "success" => true,
            "status" => "verified",
            "userName" => $alumno['nombre'],
            "estado" => $estadoAsistencia,
            "clase" => $claseActiva ? $claseActiva['nombre_materia'] : null,
            "message" => "Asistencia autorizada por " . $docente['nombre']
        ], strtoupper($estadoAsistencia));
    }

    // ---------------------------------------------------------------------
    // FLUJO A / B: RFID O MATRÍCULA (inicio de verificación)
    // ---------------------------------------------------------------------
    $usuario = null;

    if ($type === 'RFID') {
        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE tarjeta_rfid = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        $usuario = $stmt->fetch();

        // Si la tarjeta no existe, quizá hay un enrolamiento pendiente
        // solicitado desde la página web: se la asignamos en ese momento.
        if (!$usuario) {
            $enrol = buscarEnrolamientoPendiente($pdo, $deviceId);
            if ($enrol) {
                $resultado = completarEnrolamiento($pdo, $enrol, $id);
                responder($resultado, $resultado['success'] ? 'Tarjeta lista' : 'Error tarjeta');
            }
            responderError("Tarjeta no registrada. Pide que la den de alta.", "Tarjeta no dada");
        }

        if ($usuario['estado'] !== 'activo') {
            responderError("El usuario de esa tarjeta está dado de baja", "Usuario inactivo");
        }
    } elseif ($type === 'TECLADO') {
        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE matricula = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        $usuario = $stmt->fetch();

        if (!$usuario) {
            responderError("La matrícula $id no existe en el sistema", "Matricula no hay");
        }
        if ($usuario['estado'] !== 'activo') {
            responderError("Ese usuario está dado de baja", "Usuario inactivo");
        }
    } else {
        responderError("Tipo de lectura no reconocido: $type", "Lectura invalida");
    }

    // ---------------------------------------------------------------------
    // ¿Ya registró asistencia para la clase de este momento?
    // ---------------------------------------------------------------------
    $claseActiva = obtenerClaseActiva($pdo, $usuario);
    validarClaseParaRegistro($pdo, $usuario, $claseActiva);
    validarAulaDispositivo($dispositivo, $claseActiva);
    if (yaRegistroAsistencia($pdo, $usuario['matricula'], $claseActiva ? $claseActiva['id'] : null)) {
        responder([
            "success" => true,
            "status" => "duplicado",
            "userName" => $usuario['nombre'],
            "message" => "Ya tienes tu asistencia registrada en esta clase"
        ], "Ya registrado");
    }

    // ---------------------------------------------------------------------
    // TARJETA ESCANEADA: no hace falta código, se registra directamente.
    // El código de 4 dígitos solo se usa cuando la matrícula se teclea.
    // ---------------------------------------------------------------------
    if ($type === 'RFID') {
        $estadoAsistencia = determinarEstadoAsistencia($claseActiva);
        registrarAsistencia($pdo, $usuario['matricula'], $claseActiva ? $claseActiva['id'] : null,
                            'RFID_VERIFICADO', $estadoAsistencia, null, $deviceId);
        $etiquetas = ['presente' => 'Asistencia OK', 'retardo' => 'Con retardo', 'falta' => 'Llegaste tarde'];
        responder([
            "success" => true,
            "status" => "verified",
            "userName" => $usuario['nombre'],
            "matricula" => $usuario['matricula'],
            "estado" => $estadoAsistencia,
            "clase" => $claseActiva ? $claseActiva['nombre_materia'] : null,
            "message" => "Asistencia registrada como " . $estadoAsistencia
        ], $etiquetas[$estadoAsistencia] ?? 'Registrado');
    }

    // ---------------------------------------------------------------------
    // Matrícula tecleada: código de 4 dígitos que el alumno genera en la web
    // (Asistencia > "Mi código de pase de lista"). Si tiene uno vigente, la caja lo pide;
    // si no, queda el Flujo C (tarjeta del docente).
    // ---------------------------------------------------------------------
    $stmtCode = $pdo->prepare("
        SELECT id FROM codigos_verificacion
        WHERE usuario_id = :u AND estado = 'pendiente' AND expira_en > NOW()
        ORDER BY id DESC LIMIT 1
    ");
    $stmtCode->execute(['u' => $usuario['matricula']]);
    $codigoVigente = $stmtCode->fetch();

    if ($codigoVigente) {
        // Se recuerda cómo se identificó (tarjeta o matrícula) para el historial
        $pdo->prepare("UPDATE codigos_verificacion SET tipo_flujo = :t WHERE id = :id")
            ->execute(['t' => ($type === 'RFID' ? 'RFID' : 'MATRICULA'), 'id' => $codigoVigente['id']]);

        responder([
            "success" => true,
            "status" => "code_sent",
            "message" => "Escribe el código de 4 dígitos de tu página web",
            "userName" => $usuario['nombre'],
            "matricula" => $usuario['matricula']
        ], "Escribe codigo");
    }

    responder([
        "success" => true,
        "status" => "require_bypass",
        "message" => "No tienes un código vigente. Genéralo en la web o pide la tarjeta del docente.",
        "userName" => $usuario['nombre'],
        "matricula" => $usuario['matricula']
    ], "Sin codigo web");

} catch (PDOException $e) {
    error_log("[attendance.php] " . $e->getMessage());
    responderError("Error interno de la base de datos", "Error servidor");
}
