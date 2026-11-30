<?php
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/config.php';

// =========================================================================
// FECHAS Y HORARIOS
// =========================================================================

/**
 * Retorna el día de la semana actual en español y minúsculas.
 */
function obtenerDiaSemanaEspanol() {
    $dias = [
        1 => 'lunes',
        2 => 'martes',
        3 => 'miercoles',
        4 => 'jueves',
        5 => 'viernes',
        6 => 'sabado',
        7 => 'domingo'
    ];
    $numDia = (int)date('N'); // 1 (lunes) a 7 (domingo)
    return $dias[$numDia];
}

/**
 * Convierte una hora "HH:MM:SS" a minutos transcurridos desde medianoche.
 * Evita usar strtotime(), que mezclaba la fecha de hoy con la hora de la clase.
 */
function minutosDelDia($hora) {
    $partes = explode(':', (string)$hora);
    $h = isset($partes[0]) ? (int)$partes[0] : 0;
    $m = isset($partes[1]) ? (int)$partes[1] : 0;
    return ($h * 60) + $m;
}

// =========================================================================
// CLASES
// =========================================================================

/**
 * Busca si existe una clase activa para el usuario en el día y hora actuales.
 *
 * Para los alumnos se usa primero la tabla `inscripciones` (asignación
 * explícita hecha por el administrador). Si el alumno no tiene inscripciones
 * registradas, se cae al método anterior por carrera/grupo/semestre.
 *
 * @param PDO   $pdo     Conexión a la base de datos.
 * @param array $usuario Datos del usuario.
 * @return array|null Datos de la clase activa o null si no hay clase.
 */
function obtenerClaseActiva($pdo, $usuario) {
    $dia = obtenerDiaSemanaEspanol();
    $horaActual = horaAhora();

    if ($usuario['rol'] === 'alumno') {
        // 1. Clases inscritas explícitamente
        $stmt = $pdo->prepare("
            SELECT c.*
            FROM clases c
            JOIN inscripciones i ON i.clase_id = c.id
            WHERE i.alumno_id = :matricula
              AND c.dia_semana = :dia
              AND :hora >= c.hora_inicio AND :hora2 < c.hora_fin
            ORDER BY c.hora_inicio ASC
            LIMIT 1
        ");
        $stmt->execute([
            'matricula' => $usuario['matricula'],
            'dia' => $dia,
            'hora' => $horaActual,
            'hora2' => $horaActual
        ]);
        $clase = $stmt->fetch();
        if ($clase) {
            return $clase;
        }

        // 2. Respaldo: coincidencia por carrera / grupo / semestre
        $stmt = $pdo->prepare("
            SELECT * FROM clases
            WHERE dia_semana = :dia
              AND carrera = :carrera
              AND grupo = :grupo
              AND semestre = :semestre
              AND :hora >= hora_inicio AND :hora2 < hora_fin
            LIMIT 1
        ");
        $stmt->execute([
            'dia' => $dia,
            'carrera' => $usuario['carrera'],
            'grupo' => $usuario['grupo'],
            'semestre' => $usuario['semestre'],
            'hora' => $horaActual,
            'hora2' => $horaActual
        ]);
        return $stmt->fetch() ?: null;
    }

    if ($usuario['rol'] === 'docente') {
        $stmt = $pdo->prepare("
            SELECT * FROM clases
            WHERE docente_id = :docente_id
              AND dia_semana = :dia
              AND :hora >= hora_inicio AND :hora2 < hora_fin
            LIMIT 1
        ");
        $stmt->execute([
            'docente_id' => $usuario['matricula'],
            'dia' => $dia,
            'hora' => $horaActual,
            'hora2' => $horaActual
        ]);
        return $stmt->fetch() ?: null;
    }

    return null;
}

/**
 * Determina el estado de la asistencia (presente, retardo, falta) según la
 * tolerancia configurada.
 *
 * @param array|null  $clase Datos de la clase activa.
 * @param string|null $hora  Hora del registro (por omisión, la hora actual).
 * @return string 'presente' | 'retardo' | 'falta'
 */
function determinarEstadoAsistencia($clase, $hora = null) {
    if (!$clase) {
        // Sin clase asociada en el horario: se registra como pase general
        return 'presente';
    }

    // La lista se pasa cada hora: los minutos se cuentan desde el inicio del
    // bloque de esa hora. Hasta TOLERANCIA_RETARDO minutos = presente; despues,
    // retardo. Falta solo si no se registra dentro del bloque.
    $hora = $hora ?: horaAhora();
    $bloque = bloqueDeHora($clase, $hora);
    $inicio = $bloque ? $bloque['inicio'] : $clase['hora_inicio'];
    $diferenciaMinutos = minutosDelDia($hora) - minutosDelDia($inicio);

    return ($diferenciaMinutos <= TOLERANCIA_RETARDO) ? 'presente' : 'retardo';
}

// =========================================================================
// DÍAS INHÁBILES, CURSOS Y ESTADÍSTICAS
// =========================================================================

/**
 * ¿El docente marcó esa fecha como día inhábil para esa clase?
 * Un día inhábil no se pasa lista ni cuenta para el porcentaje.
 */
function esDiaInhabil($pdo, $claseId, $fecha = null) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM dias_inhabiles WHERE clase_id = :c AND fecha = :f");
    $stmt->execute(['c' => $claseId, 'f' => $fecha ?: fechaHoy()]);
    return $stmt->fetchColumn() > 0;
}

/**
 * Valida que la lectura de la caja corresponda a una clase real y vigente.
 *
 * El pase de lista es SIEMPRE por clase: si un alumno o docente pasa la
 * tarjeta fuera de su horario no se guarda nada. Antes se guardaba un
 * "pase general" sin clase y se bloqueaba cualquier otro intento durante
 * una hora, por lo que parecía que solo se podía pasar lista una vez.
 * Termina la ejecución con un error para la caja si no procede.
 */
/** Índice (0, 1...) del bloque de una hora en que está la clase ahora. */
function bloqueActualDeClase($pdo, $claseId) {
    $stmt = $pdo->prepare("SELECT hora_inicio, hora_fin FROM clases WHERE id = :id");
    $stmt->execute(['id' => $claseId]);
    $c = $stmt->fetch();
    if (!$c) return 0;
    $b = bloqueDeHora($c, horaAhora());
    return $b ? $b['indice'] : 0;
}

/** Rechaza el registro si hoy está fuera del periodo del cuatrimestre o es fin de semana. */
function exigirPeriodoActivo($pdo) {
    if (!in_array(obtenerDiaSemanaEspanol(), DIAS_LECTIVOS, true)) {
        responderError("Hoy no hay clases (solo de lunes a viernes).", "Sin clases hoy");
    }
    if (!fechaEnPeriodo(fechaHoy(), $pdo)) {
        $p = periodoVigente($pdo);
        responderError("Fuera del periodo del cuatrimestre ({$p['fecha_inicio']} a {$p['fecha_fin']}).", "Fuera de periodo");
    }
}

function validarClaseParaRegistro($pdo, $usuario, $claseActiva) {
    exigirPeriodoActivo($pdo);
    if (!$claseActiva) {
        if (in_array($usuario['rol'], ['alumno', 'docente'], true)) {
            responderError(
                "No tienes una clase en este horario. Pasa lista dentro de tu clase.",
                "Sin clase ahora"
            );
        }
        return;
    }

    if (esDiaInhabil($pdo, $claseActiva['id'])) {
        responderError("El docente marcó hoy como día inhábil: no se pasa lista.", "Dia inhabil");
    }
}

/**
 * Fecha más reciente (hoy o antes) que cae en el día de la semana indicado.
 */
function ultimaFechaDeDia($diaSemana) {
    $numeros = ['lunes' => 1, 'martes' => 2, 'miercoles' => 3, 'jueves' => 4, 'viernes' => 5, 'sabado' => 6];
    $objetivo = $numeros[$diaSemana] ?? (int)date('N');
    $atras = ((int)date('N') - $objetivo + 7) % 7;
    return date('Y-m-d', strtotime("-$atras days", strtotime(fechaHoy())));
}

/**
 * Agrupa las clases de un docente en "cursos": la misma materia, carrera,
 * grupo y semestre se da en varios días y cada día es una fila de `clases`.
 * Los porcentajes del alumno se calculan sobre el curso completo.
 *
 * @param string|null $docenteId Matrícula del docente; null = todos (admin).
 * @return array Lista de cursos con 'clases' y 'clase_ids'.
 */
function cursosDeDocente($pdo, $docenteId = null) {
    $sql = "
        SELECT c.*, doc.nombre AS docente_nombre,
               (SELECT COUNT(*) FROM inscripciones i WHERE i.clase_id = c.id) AS inscritos
        FROM clases c
        JOIN usuarios doc ON doc.matricula = c.docente_id
    ";
    $params = [];
    if ($docenteId !== null) {
        $sql .= " WHERE c.docente_id = :d";
        $params['d'] = $docenteId;
    }
    $sql .= " ORDER BY c.nombre_materia, c.carrera, c.grupo, c.semestre,
              FIELD(c.dia_semana,'lunes','martes','miercoles','jueves','viernes','sabado'), c.hora_inicio";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $cursos = [];
    foreach ($stmt->fetchAll() as $c) {
        $clave = implode('|', [$c['docente_id'], $c['nombre_materia'], $c['carrera'], $c['grupo'], $c['semestre']]);
        if (!isset($cursos[$clave])) {
            $cursos[$clave] = [
                'clave' => md5($clave),
                'nombre_materia' => $c['nombre_materia'],
                'carrera' => $c['carrera'],
                'grupo' => $c['grupo'],
                'semestre' => $c['semestre'],
                'docente_id' => $c['docente_id'],
                'docente_nombre' => $c['docente_nombre'],
                'clases' => [],
                'clase_ids' => [],
            ];
        }
        $cursos[$clave]['clases'][] = $c;
        $cursos[$clave]['clase_ids'][] = (int)$c['id'];
    }
    return array_values($cursos);
}

/**
 * Estadísticas de asistencia de todos los alumnos inscritos en un curso.
 *
 * - "Sesiones" son los días en que de verdad hubo clase: las fechas con algún
 *   registro, sin contar los días marcados como inhábiles.
 * - Asistió = presente, retardo o justificado, menos 1 por cada 2 retardos en la misma unidad. Faltas = sesiones - asistidas.
 *
 * @param int[] $claseIds Ids de `clases` que forman el curso.
 * @return array ['sesiones' => int, 'alumnos' => [...], 'bajo_minimo' => int, 'promedio' => float|null]
 */
function estadisticasCurso($pdo, array $claseIds) {
    $vacio = ['sesiones' => 0, 'alumnos' => [], 'bajo_minimo' => 0, 'promedio' => null];
    if (empty($claseIds)) {
        return $vacio;
    }
    $claseIds = array_map('intval', $claseIds);
    $in = implode(',', $claseIds);

    $noInhabil = "NOT EXISTS (SELECT 1 FROM dias_inhabiles di WHERE di.clase_id = a.clase_id AND di.fecha = a.fecha)";

    $sesiones = (int)$pdo->query("
        SELECT COUNT(*) FROM (
            SELECT DISTINCT a.clase_id, a.fecha, a.bloque FROM asistencias a
            WHERE a.clase_id IN ($in) AND $noInhabil
        ) t
    ")->fetchColumn();

    $stmt = $pdo->query("
        SELECT u.matricula, u.nombre, u.estado AS estado_usuario,
               COUNT(DISTINCT CASE WHEN a.estado = 'presente'    THEN CONCAT(a.clase_id, '|', a.fecha, '|', a.bloque) END) AS presentes,
               COUNT(DISTINCT CASE WHEN a.estado = 'retardo'     THEN CONCAT(a.clase_id, '|', a.fecha, '|', a.bloque) END) AS retardos,
               COUNT(DISTINCT CASE WHEN a.estado = 'justificado' THEN CONCAT(a.clase_id, '|', a.fecha, '|', a.bloque) END) AS justificados
        FROM inscripciones i
        JOIN usuarios u ON u.matricula = i.alumno_id
        LEFT JOIN asistencias a
               ON a.usuario_id = u.matricula AND a.clase_id = i.clase_id AND $noInhabil
        WHERE i.clase_id IN ($in)
        GROUP BY u.matricula, u.nombre, u.estado
        ORDER BY u.nombre
    ");

    // Fechas de los retardos de cada alumno: 2 retardos en la misma unidad = 1 falta
    $retardosAlumno = [];
    foreach ($pdo->query("SELECT a.usuario_id, a.fecha FROM asistencias a
                          WHERE a.clase_id IN ($in) AND a.estado = 'retardo' AND $noInhabil")->fetchAll() as $rt) {
        $retardosAlumno[$rt['usuario_id']][] = $rt['fecha'];
    }

    $alumnos = [];
    $sumaPct = 0;
    $conPct = 0;
    $bajo = 0;
    foreach ($stmt->fetchAll() as $r) {
        $porRetardos = faltasPorRetardos($retardosAlumno[$r['matricula']] ?? []);
        $asistidas = max(0, min($sesiones, (int)$r['presentes'] + (int)$r['retardos'] + (int)$r['justificados']) - $porRetardos);
        $pct = $sesiones > 0 ? ($asistidas / $sesiones) * 100 : null;
        $enRiesgo = $pct !== null && $pct < PORCENTAJE_MINIMO_ASISTENCIA;

        if ($pct !== null) {
            $sumaPct += $pct;
            $conPct++;
            if ($enRiesgo) {
                $bajo++;
            }
        }

        $alumnos[$r['matricula']] = [
            'matricula' => $r['matricula'],
            'nombre' => $r['nombre'],
            'estado_usuario' => $r['estado_usuario'],
            'presentes' => (int)$r['presentes'],
            'retardos' => (int)$r['retardos'],
            'justificados' => (int)$r['justificados'],
            'asistidas' => $asistidas,
            'faltas' => max(0, $sesiones - $asistidas),
            'porcentaje' => $pct,
            'en_riesgo' => $enRiesgo,
        ];
    }

    return [
        'sesiones' => $sesiones,
        'alumnos' => $alumnos,
        'bajo_minimo' => $bajo,
        'promedio' => $conPct > 0 ? $sumaPct / $conPct : null,
    ];
}

/**
 * Porcentaje para mostrar: sin decimales si es entero ("80%"), con uno si no ("79.6%").
 */
function formatoPorcentaje($pct) {
    if ($pct === null) {
        return '—';
    }
    $r = round($pct, 1);
    return ($r == floor($r) ? (string)(int)$r : number_format($r, 1)) . '%';
}

/**
 * Justificantes pendientes de revisar para un docente (todos si es admin).
 */
function contarJustificantesPendientes($pdo, $docenteId = null) {
    $sql = "SELECT COUNT(*) FROM justificantes j JOIN clases c ON c.id = j.clase_id WHERE j.estado = 'pendiente'";
    $params = [];
    if ($docenteId !== null) {
        $sql .= " AND c.docente_id = :d";
        $params['d'] = $docenteId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

// =========================================================================
// DISPOSITIVOS (cajas ESP32)
// =========================================================================

/**
 * Registra o actualiza la caja que envió la petición.
 *
 * @return array|null Fila del dispositivo, o null si no se envió device_id.
 */
function registrarDispositivo($pdo, $deviceId, $ip = null) {
    $deviceId = trim((string)$deviceId);
    if ($deviceId === '') {
        return null;
    }

    $ip = $ip ?: ($_SERVER['REMOTE_ADDR'] ?? null);

    $stmt = $pdo->prepare("SELECT * FROM dispositivos WHERE device_id = :id LIMIT 1");
    $stmt->execute(['id' => $deviceId]);
    $dispositivo = $stmt->fetch();

    if (!$dispositivo) {
        // Alta automática: la caja aparece en el panel para que el admin la nombre
        $stmtNuevo = $pdo->prepare("
            INSERT INTO dispositivos (device_id, nombre, ultima_conexion, ultima_ip, total_lecturas)
            VALUES (:id, :nombre, NOW(), :ip, 1)
        ");
        $stmtNuevo->execute([
            'id' => $deviceId,
            'nombre' => 'Caja ' . $deviceId,
            'ip' => $ip
        ]);

        $stmt->execute(['id' => $deviceId]);
        return $stmt->fetch();
    }

    // Si el admin le puso password (5 dígitos) a la caja, la caja debe mandarla
    // en el encabezado X-Device-Pass (el firmware la envía en cada petición).
    if (!empty($dispositivo['password'])) {
        $enviada = $_SERVER['HTTP_X_DEVICE_PASS'] ?? '';
        if (!hash_equals((string)$dispositivo['password'], (string)$enviada)) {
            http_response_code(403);
            responderError('Password de la caja incorrecto', 'Password caja mal');
        }
    }

    $stmtUpd = $pdo->prepare("
        UPDATE dispositivos
        SET ultima_conexion = NOW(), ultima_ip = :ip, total_lecturas = total_lecturas + 1
        WHERE device_id = :id
    ");
    $stmtUpd->execute(['id' => $deviceId, 'ip' => $ip]);

    return $dispositivo;
}

// =========================================================================
// ASISTENCIAS
// =========================================================================

/**
 * ¿El usuario ya tiene asistencia registrada hoy para esa clase?
 * Evita registros duplicados si alguien pasa la tarjeta dos veces.
 */
function yaRegistroAsistencia($pdo, $matricula, $claseId, $fecha = null, $bloque = null) {
    $fecha = $fecha ?: fechaHoy();

    if ($claseId === null) {
        // Sin clase: se considera duplicado si ya pasó lista en la última hora
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM asistencias
            WHERE usuario_id = :matricula
              AND clase_id IS NULL
              AND fecha = :fecha
              AND hora >= :desde
        ");
        $stmt->execute([
            'matricula' => $matricula,
            'fecha' => $fecha,
            'desde' => date('H:i:s', strtotime('-1 hour'))
        ]);
        return $stmt->fetchColumn() > 0;
    }

    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM asistencias
        WHERE usuario_id = :matricula AND clase_id = :clase_id AND fecha = :fecha AND bloque = :bloque
    ");
    if ($bloque === null) {
        $bloque = bloqueActualDeClase($pdo, $claseId);
    }
    $stmt->execute([
        'matricula' => $matricula,
        'clase_id' => $claseId,
        'fecha' => $fecha,
        'bloque' => $bloque
    ]);
    return $stmt->fetchColumn() > 0;
}

/**
 * Inserta una asistencia usando SIEMPRE la fecha y hora de PHP
 * (zona horaria de la escuela), no la del servidor MySQL.
 */
function registrarAsistencia($pdo, $matricula, $claseId, $tipo, $estado, $docenteAutorizoId = null, $deviceId = null) {
    // La columna dispositivo_id tiene llave foránea contra `dispositivos`.
    // Si llega un identificador que no está dado de alta, el INSERT fallaría
    // y se perdería la asistencia. Vale más guardar el registro sin caja que
    // no guardarlo: se da de alta la caja al vuelo y, si aun así no existe,
    // se guarda en NULL.
    if (!empty($deviceId)) {
        $stmtDev = $pdo->prepare("SELECT COUNT(*) FROM dispositivos WHERE device_id = :id");
        $stmtDev->execute(['id' => $deviceId]);

        if ($stmtDev->fetchColumn() == 0) {
            registrarDispositivo($pdo, $deviceId);

            $stmtDev->execute(['id' => $deviceId]);
            if ($stmtDev->fetchColumn() == 0) {
                error_log("[registrarAsistencia] Caja desconocida '$deviceId'; se guarda sin dispositivo.");
                $deviceId = null;
            }
        }
    }

    $stmt = $pdo->prepare("
        INSERT INTO asistencias
            (usuario_id, clase_id, fecha, hora, bloque, tipo, estado, docente_autorizo_id, dispositivo_id)
        VALUES
            (:usuario_id, :clase_id, :fecha, :hora, :bloque, :tipo, :estado, :docente_autorizo_id, :dispositivo_id)
    ");
    $stmt->execute([
        'usuario_id' => $matricula,
        'clase_id' => $claseId,
        'fecha' => fechaHoy(),
        'hora' => horaAhora(),
        'bloque' => ($claseId !== null) ? bloqueActualDeClase($pdo, $claseId) : 0,
        'tipo' => $tipo,
        'estado' => $estado,
        'docente_autorizo_id' => $docenteAutorizoId,
        'dispositivo_id' => ($deviceId !== '' ? $deviceId : null)
    ]);
    return (int)$pdo->lastInsertId();
}

// =========================================================================
// RESPUESTAS JSON (mensajes cortos: la LCD de la caja es de 16 caracteres)
// =========================================================================

/**
 * Prepara un texto para la pantalla LCD: quita acentos y símbolos que la
 * pantalla no puede dibujar, y lo recorta a 16 caracteres.
 *
 * Es importante recortar DESPUÉS de pasar a ASCII: cortar a la mitad una letra
 * acentuada dejaba bytes UTF-8 inválidos y json_encode() devolvía false, así
 * que la caja se quedaba sin respuesta.
 */
function textoLcd($texto) {
    $acentos = [
        'á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n',
        'Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','Ü'=>'U','Ñ'=>'N',
        '¿'=>'', '¡'=>'', '“'=>'"', '”'=>'"', '–'=>'-', '—'=>'-', '…'=>'...',
    ];
    $texto = strtr((string)$texto, $acentos);
    $texto = preg_replace('/[^\x20-\x7E]/', '', $texto); // solo ASCII imprimible

    return trim(substr(trim($texto), 0, 16));
}

/**
 * Responde en JSON y termina la ejecución.
 *
 * @param string $lcd Mensaje corto para la pantalla de la caja.
 */
function responder($data, $lcd = null) {
    if ($lcd !== null) {
        $data['lcd'] = textoLcd($lcd);
    }

    $json = json_encode($data, JSON_UNESCAPED_UNICODE);

    if ($json === false) {
        // Último recurso: nunca dejar a la caja sin respuesta
        error_log('[responder] json_encode falló: ' . json_last_error_msg());
        $json = json_encode([
            'success' => false,
            'message' => 'Error al preparar la respuesta',
            'lcd' => 'Error respuesta'
        ]);
    }

    echo $json;
    exit;
}

/**
 * Respuesta de error estándar.
 */
function responderError($mensaje, $lcd = null, $extra = []) {
    responder(array_merge(['success' => false, 'message' => $mensaje], $extra), $lcd ?: $mensaje);
}

function validarAulaDispositivo($dispositivo, $claseActiva) {
    if (!$dispositivo || !$claseActiva) {
        return;
    }
    $aulaDispositivo = isset($dispositivo['aula']) ? trim($dispositivo['aula']) : '';
    $aulaClase = isset($claseActiva['aula']) ? trim($claseActiva['aula']) : '';

    if ($aulaDispositivo !== '' && $aulaClase !== '' && strcasecmp($aulaDispositivo, $aulaClase) !== 0) {
        responderError("Esta clase es en el aula " . $aulaClase . ", no en esta caja", "Aula " . $aulaClase);
    }
}

function generarFaltasParaClaseYFecha($pdo, $claseId, $fecha) {
    $stmt = $pdo->prepare("SELECT * FROM clases WHERE id = :id LIMIT 1");
    $stmt->execute(['id' => $claseId]);
    $clase = $stmt->fetch();
    if (!$clase) {
        return 0;
    }

    if ($fecha > fechaHoy() || !fechaEnPeriodo($fecha, $pdo)) {
        return 0;
    }
    if (esDiaInhabil($pdo, $claseId, $fecha)) {
        return 0;
    }

    $dias = [1 => 'lunes', 2 => 'martes', 3 => 'miercoles', 4 => 'jueves', 5 => 'viernes'];
    $diaSemanaFecha = $dias[(int)date('N', strtotime($fecha))] ?? '';
    if ($diaSemanaFecha === '' || strcasecmp($diaSemanaFecha, $clase['dia_semana']) !== 0) {
        return 0;
    }

    $esHoy = ($fecha === fechaHoy());
    $total = 0;

    // Cada hora de la clase es un pase de lista; se cierra al terminar su bloque.
    foreach (bloquesDeClase($clase) as $b) {
        if ($esHoy && horaAhora() < $b['fin']) {
            continue; // el bloque aún está abierto
        }

        $stmtInsert = $pdo->prepare("
            INSERT INTO asistencias (usuario_id, clase_id, fecha, hora, bloque, tipo, estado)
            SELECT i.alumno_id, :clase_id, :fecha, :hora_fin, :bloque, 'MATRICULA_VERIFICADA', 'falta'
            FROM inscripciones i
            JOIN usuarios u ON u.matricula = i.alumno_id
            WHERE i.clase_id = :clase_id2
              AND u.estado = 'activo'
              AND NOT EXISTS (
                  SELECT 1 FROM asistencias a
                  WHERE a.usuario_id = i.alumno_id
                    AND a.clase_id = :clase_id3
                    AND a.fecha = :fecha2
                    AND a.bloque = :bloque2
              )
        ");
        $stmtInsert->execute([
            'clase_id' => $claseId, 'fecha' => $fecha, 'hora_fin' => $b['fin'], 'bloque' => $b['indice'],
            'clase_id2' => $claseId, 'clase_id3' => $claseId, 'fecha2' => $fecha, 'bloque2' => $b['indice'],
        ]);
        $total += $stmtInsert->rowCount();

        if (!empty($clase['docente_id'])) {
            $stmtDoc = $pdo->prepare("
                INSERT INTO asistencias (usuario_id, clase_id, fecha, hora, bloque, tipo, estado)
                SELECT u.matricula, :clase_id, :fecha, :hora_fin, :bloque, 'MATRICULA_VERIFICADA', 'falta'
                FROM usuarios u
                WHERE u.matricula = :docente_id
                  AND u.estado = 'activo'
                  AND NOT EXISTS (
                      SELECT 1 FROM asistencias a
                      WHERE a.usuario_id = :docente_id2
                        AND a.clase_id = :clase_id2
                        AND a.fecha = :fecha2
                        AND a.bloque = :bloque2
                  )
            ");
            $stmtDoc->execute([
                'clase_id' => $claseId, 'fecha' => $fecha, 'hora_fin' => $b['fin'], 'bloque' => $b['indice'],
                'docente_id' => $clase['docente_id'], 'docente_id2' => $clase['docente_id'],
                'clase_id2' => $claseId, 'fecha2' => $fecha, 'bloque2' => $b['indice'],
            ]);
        }
    }

    return $total;
}

/**
 * Cierra los pases de lista que ya terminaron: a cada alumno inscrito que no
 * pasó tarjeta ni tecleó su matrícula se le pone FALTA automáticamente.
 *
 * Revisa desde el último día procesado hasta hoy (así, si nadie abrió el
 * sistema un día, esas clases también se cierran). Cada clase empieza a
 * contar desde el primer día en que se tomó lista en ella, para no llenar de
 * faltas las semanas en que todavía no se usaba la caja.
 * Para no hacer trabajo de más se ejecuta como mucho una vez por minuto.
 */
function generarFaltasPendientes($pdo, $forzar = false) {
    $archivo = __DIR__ . '/../data/faltas_automaticas.json';
    $estado = is_file($archivo) ? (json_decode((string)@file_get_contents($archivo), true) ?: []) : [];
    if (!$forzar && isset($estado['ts']) && time() - (int)$estado['ts'] < 60) {
        return;
    }

    try {
        $hoy = fechaHoy();
        $per = periodoVigente($pdo);
        // Días anteriores al último procesado ya quedaron cerrados por completo
        // Si el admin cambió el periodo, se vuelve a revisar desde su inicio
        $desde = (($estado['periodo'] ?? '') === $per['fecha_inicio']) ? ($estado['hasta'] ?? $per['fecha_inicio']) : $per['fecha_inicio'];
        if ($desde < $per['fecha_inicio']) $desde = $per['fecha_inicio'];
        $hasta = min($hoy, $per['fecha_fin']);

        $inicioClase = $pdo->query("SELECT clase_id, MIN(fecha) FROM asistencias WHERE clase_id IS NOT NULL GROUP BY clase_id")
                           ->fetchAll(PDO::FETCH_KEY_PAIR);
        $clasesPorDia = [];
        foreach ($pdo->query("SELECT id, dia_semana FROM clases")->fetchAll() as $c) {
            $clasesPorDia[$c['dia_semana']][] = (int)$c['id'];
        }
        $dias = [1 => 'lunes', 2 => 'martes', 3 => 'miercoles', 4 => 'jueves', 5 => 'viernes'];

        for ($t = strtotime($desde); $t !== false && date('Y-m-d', $t) <= $hasta; $t = strtotime('+1 day', $t)) {
            $fecha = date('Y-m-d', $t);
            $dia = $dias[(int)date('N', $t)] ?? null;
            if (!$dia || empty($clasesPorDia[$dia])) continue;
            foreach ($clasesPorDia[$dia] as $claseId) {
                // La clase empieza a contar el día en que se tomó lista por primera vez
                $ini = $inicioClase[$claseId] ?? $hoy;
                if ($fecha < $ini) continue;
                generarFaltasParaClaseYFecha($pdo, $claseId, $fecha);
            }
        }

        $estado = ['periodo' => $per['fecha_inicio'], 'hasta' => max($desde, $hasta), 'ts' => time()];
        @file_put_contents($archivo, json_encode($estado));
    } catch (PDOException $e) {
        error_log('[generarFaltasPendientes] ' . $e->getMessage());
    }
}


