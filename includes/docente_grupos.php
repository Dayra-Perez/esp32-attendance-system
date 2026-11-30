<?php
// =========================================================================
// Grupos y materias de un docente (compartido por Mis Alumnos e Historial)
// =========================================================================
// Un "grupo" es una combinación carrera + grupo + semestre de las clases que
// el docente imparte. Dentro de cada grupo, una "materia" agrupa todas las
// filas de `clases` con el mismo nombre (una por día de la semana).

/**
 * Clave estable para agrupar clases por carrera + grupo + semestre.
 */
function claveGrupo($carrera, $grupo, $semestre) {
    return trim((string)$carrera) . '|' . trim((string)$grupo) . '|' . (int)$semestre;
}

/**
 * Identificador corto y estable para usar en URLs (grupos y materias).
 */
function idCorto($texto) {
    return substr(md5((string)$texto), 0, 8);
}

/**
 * Etiqueta de pestaña para un grupo ("Grupo 1 · Sem 9").
 */
function etiquetaGrupo($g) {
    if (($g['grupo'] === null || $g['grupo'] === '') && empty($g['semestre'])) {
        return 'Sin grupo definido';
    }
    $partes = [];
    if ($g['grupo'] !== null && $g['grupo'] !== '') {
        $partes[] = 'Grupo ' . $g['grupo'];
    }
    if (!empty($g['semestre'])) {
        $partes[] = 'Sem ' . $g['semestre'];
    }
    return implode(' · ', $partes);
}

/**
 * Grupos del docente, indexados por su id corto:
 *   id => ['id','carrera','grupo','semestre',
 *          'materias' => [ idMateria => ['id','nombre','clases'=>[claseId,...]] ]]
 */
function cargarGruposDocente(PDO $pdo, $matriculaDocente) {
    $stmt = $pdo->prepare("
        SELECT id, nombre_materia, carrera, grupo, semestre
        FROM clases
        WHERE docente_id = :d
        ORDER BY nombre_materia ASC, FIELD(dia_semana,'lunes','martes','miercoles','jueves','viernes','sabado'), hora_inicio
    ");
    $stmt->execute(['d' => $matriculaDocente]);

    $grupos = [];
    foreach ($stmt->fetchAll() as $c) {
        $gid = idCorto(claveGrupo($c['carrera'], $c['grupo'], $c['semestre']));
        if (!isset($grupos[$gid])) {
            $grupos[$gid] = [
                'id' => $gid, 'carrera' => $c['carrera'], 'grupo' => $c['grupo'],
                'semestre' => $c['semestre'], 'materias' => [],
            ];
        }
        $mid = idCorto($c['nombre_materia']);
        if (!isset($grupos[$gid]['materias'][$mid])) {
            $grupos[$gid]['materias'][$mid] = ['id' => $mid, 'nombre' => $c['nombre_materia'], 'clases' => []];
        }
        $grupos[$gid]['materias'][$mid]['clases'][] = (int)$c['id'];
    }

    uasort($grupos, function ($a, $b) {
        return [(string)$a['carrera'], (int)$a['semestre'], (string)$a['grupo']]
           <=> [(string)$b['carrera'], (int)$b['semestre'], (string)$b['grupo']];
    });

    return $grupos;
}
