<?php
// =========================================================================
// ADMIN · DOCENTES
// Lista, alta y edición de docentes. La matrícula se genera sola (AA3NNNN).
// =========================================================================
session_start();
define('AREA_ADMIN', true);
require_once __DIR__ . '/includes/conexion.php';
require_once __DIR__ . '/api/attendance_helper.php';
require_once __DIR__ . '/includes/reglas.php';
require_once __DIR__ . '/includes/docente_datos.php';
require_once __DIR__ . '/includes/carreras.php';

if (!isset($_SESSION['usuario'])) { header('Location: login.php'); exit; }
$user = $_SESSION['usuario'];
if ($user['rol'] !== 'administrativo') { header('Location: index.php'); exit; }

$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$error = '';
$aviso = '';
$vista = $_GET['vista'] ?? 'lista';
$editarId = trim($_GET['editar'] ?? '');
if ($editarId !== '') $vista = 'editar';
if (!in_array($vista, ['lista', 'nuevo', 'editar'], true)) $vista = 'lista';

if (($_GET['ok'] ?? '') === 'actualizado') $aviso = 'Datos del docente actualizados.';
if (isset($_SESSION['aviso_docente'])) { $aviso = $_SESSION['aviso_docente']; unset($_SESSION['aviso_docente']); }

$form = ['nombres' => '', 'apellidos' => '', 'correo' => '', 'carrera' => '', 'estado' => 'activo'];
$docenteEdit = null;
$docentes = [];

function contrasenaTemporal(): string {
    $abc = 'abcdefghjkmnpqrstuvwxyzACDEFGHJKLMNPQRSTUVWXYZ23456789';
    $s = '';
    for ($i = 0; $i < 8; $i++) $s .= $abc[random_int(0, strlen($abc) - 1)];
    return $s;
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $accion = $_POST['accion'] ?? '';
        $form = [
            'nombres'   => trim(preg_replace('/\s+/', ' ', $_POST['nombres'] ?? '')),
            'apellidos' => trim(preg_replace('/\s+/', ' ', $_POST['apellidos'] ?? '')),
            'correo'    => trim($_POST['correo'] ?? ''),
            'carrera'   => trim($_POST['carrera'] ?? ''),
            'estado'    => ($_POST['estado'] ?? 'activo') === 'inactivo' ? 'inactivo' : 'activo',
        ];
        if ($form['carrera'] !== '' && !in_array($form['carrera'], array_column(listarCarreras($pdo), 'nombre'), true)) $form['carrera'] = '';
        $nombreCompleto = trim($form['nombres'] . ' ' . $form['apellidos']);

        if ($accion === 'guardar') {
            $vista = 'nuevo';
            if ($form['nombres'] === '' || $form['apellidos'] === '') {
                $error = 'Escribe los nombres y los apellidos del docente.';
            } elseif ($form['correo'] !== '' && !filter_var($form['correo'], FILTER_VALIDATE_EMAIL)) {
                $error = 'El correo no es válido.';
            } else {
                $pdo->beginTransaction();
                $matricula = siguienteMatricula($pdo);
                $correo = strtolower($matricula) . '@upv.edu.mx';
                $s = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE correo = :c");
                $s->execute(['c' => $correo]);
                if ((int)$s->fetchColumn() > 0) {
                    $pdo->rollBack();
                    $error = 'Ese correo ya está registrado en otro usuario.';
                } else {
                    $pass = contrasenaTemporal();
                    $pdo->prepare("INSERT INTO usuarios (matricula, nombre, rol, estado, contrasena, correo, carrera) VALUES (:m, :n, 'docente', :e, :p, :c, :ca)")
                        ->execute(['m' => $matricula, 'n' => $nombreCompleto, 'e' => $form['estado'], 'p' => password_hash($pass, PASSWORD_DEFAULT), 'c' => $correo, 'ca' => $form['carrera'] ?: null]);
                    $pdo->commit();
                    $_SESSION['aviso_docente'] = "Docente registrado. Matrícula: $matricula · Contraseña temporal: $pass (anótala, no se vuelve a mostrar).";
                    header('Location: docentes.php');
                    exit;
                }
            }
        } elseif ($accion === 'actualizar') {
            $vista = 'editar';
            $editarId = trim($_POST['matricula'] ?? '');
            $s = $pdo->prepare("SELECT * FROM usuarios WHERE matricula = :m AND rol = 'docente'");
            $s->execute(['m' => $editarId]);
            if (!$s->fetch()) {
                $error = 'No se encontró ese docente.';
            } elseif ($form['nombres'] === '' || $form['apellidos'] === '') {
                $error = 'Escribe los nombres y los apellidos del docente.';
            } elseif ($form['correo'] !== '' && !filter_var($form['correo'], FILTER_VALIDATE_EMAIL)) {
                $error = 'El correo no es válido.';
            } else {
                $correo = strtolower($editarId) . '@upv.edu.mx';
                $s = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE correo = :c AND matricula <> :m");
                $s->execute(['c' => $correo, 'm' => $editarId]);
                if ((int)$s->fetchColumn() > 0) {
                    $error = 'Ese correo ya está registrado en otro usuario.';
                } else {
                    $pdo->prepare("UPDATE usuarios SET nombre = :n, correo = :c, estado = :e, carrera = :ca WHERE matricula = :m")
                        ->execute(['n' => $nombreCompleto, 'c' => $correo, 'e' => $form['estado'], 'ca' => $form['carrera'] ?: null, 'm' => $editarId]);
                    if (!empty($_POST['reset'])) {
                        $pass = contrasenaTemporal();
                        $pdo->prepare("UPDATE usuarios SET contrasena = :p WHERE matricula = :m")
                            ->execute(['p' => password_hash($pass, PASSWORD_DEFAULT), 'm' => $editarId]);
                        $_SESSION['aviso_docente'] = "Datos actualizados. Nueva contraseña temporal de $editarId: $pass (anótala, no se vuelve a mostrar).";
                        header('Location: docentes.php');
                        exit;
                    }
                    header('Location: docentes.php?ok=actualizado');
                    exit;
                }
            }
        }
    }

    $stmt = $pdo->query("SELECT matricula, nombre, correo, estado FROM usuarios WHERE rol = 'docente' ORDER BY fecha_creacion DESC, matricula DESC");
    $docentes = $stmt->fetchAll();

    if ($vista === 'editar') {
        $s = $pdo->prepare("SELECT * FROM usuarios WHERE matricula = :m AND rol = 'docente'");
        $s->execute(['m' => $editarId]);
        $docenteEdit = $s->fetch() ?: null;
        if (!$docenteEdit) { $vista = 'lista'; if (!$error) $error = 'No se encontró ese docente.'; }
        elseif ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            [$ap, $no] = dividirNombre($docenteEdit['nombre']);
            $form = ['nombres' => $no, 'apellidos' => $ap, 'correo' => (string)$docenteEdit['correo'], 'carrera' => (string)$docenteEdit['carrera'], 'estado' => $docenteEdit['estado']];
        }
    }
    $sigMatricula = siguienteMatricula($pdo);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $error = mensajeErrorBD($e, 'procesar los docentes', $user['rol'] ?? null, 'docentes.php');
    $sigMatricula = $sigMatricula ?? '';
}

require_once __DIR__ . '/header.php';
?>
<nav class="al-cards one" aria-label="Docentes" style="grid-template-columns:minmax(0,420px)">
    <a href="docentes.php?vista=nuevo" class="al-card <?php echo $vista === 'nuevo' ? 'selected' : ''; ?>">
        <span class="al-card-icon"><i class="fa-solid fa-user-check"></i></span>
        <span class="al-card-text"><span class="al-card-label">Registrar Nuevo Docente</span></span>
    </a>
</nav>

<?php if ($aviso): ?><div class="al-alert ok"><i class="fa-solid fa-circle-check"></i> <?php echo $h($aviso); ?></div><?php endif; ?>
<?php if ($error): ?><div class="al-alert bad"><i class="fa-solid fa-circle-exclamation"></i> <?php echo $h($error); ?></div><?php endif; ?>

<?php if ($vista === 'lista'): ?>
<section class="al-panel">
    <div class="al-panel-head">
        <div><h1>Docentes</h1><p class="al-sub">Active Members</p></div>
        <div class="al-tools">
            <label class="al-search"><i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" id="buscar-tabla" placeholder="Search" autocomplete="off" aria-label="Buscar"></label>
            <label class="al-sort">Sort by :
                <select id="orden-tabla" aria-label="Ordenar">
                    <option value="nuevo">Newest</option><option value="az">A-Z</option><option value="za">Z-A</option>
                </select></label>
        </div>
    </div>
    <div class="al-table-wrap">
        <table class="al-table" id="tabla-ordenable">
            <thead><tr><th>Apellidos</th><th>Nombre(s)</th><th>Matricula</th><th>Correo</th><th class="c">Status</th><th class="c"></th></tr></thead>
            <tbody>
            <?php foreach ($docentes as $d): [$ap, $no] = dividirNombre($d['nombre']); ?>
                <tr data-clave="<?php echo $h(mb_strtolower($ap . ' ' . $no)); ?>" data-num="<?php echo $h($d['matricula']); ?>"
                    data-texto="<?php echo $h(mb_strtolower($ap . ' ' . $no . ' ' . $d['matricula'] . ' ' . $d['correo'])); ?>">
                    <td><?php echo $h($ap); ?></td>
                    <td><?php echo $h($no); ?></td>
                    <td><?php echo $h($d['matricula']); ?></td>
                    <td><?php echo $h($d['correo'] ?: '—'); ?></td>
                    <td class="c"><span class="al-badge <?php echo $d['estado'] === 'activo' ? 'ok' : 'bad'; ?>"><?php echo $d['estado'] === 'activo' ? 'Activo' : 'Inactivo'; ?></span></td>
                    <td class="c"><a class="ad-edit" href="docentes.php?editar=<?php echo urlencode($d['matricula']); ?>" title="Editar" aria-label="Editar <?php echo $h($d['nombre']); ?>"><i class="fa-solid fa-pencil"></i></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="al-empty" id="vacio-tabla" <?php echo $docentes ? 'hidden' : ''; ?>>Todavía no hay docentes registrados.</p>
    </div>
</section>

<?php else: $editando = $vista === 'editar'; ?>
<section class="al-panel">
    <h1>Detalles del Registro</h1>
    <hr class="ad-hr">
    <form method="POST" action="<?php echo $editando ? 'docentes.php?editar=' . urlencode($editarId) : 'docentes.php?vista=nuevo'; ?>" class="al-form" autocomplete="off">
        <input type="hidden" name="accion" value="<?php echo $editando ? 'actualizar' : 'guardar'; ?>">
        <?php if ($editando): ?><input type="hidden" name="matricula" value="<?php echo $h($editarId); ?>"><?php endif; ?>
        <div class="ad-grid2">
            <label>Nombre(s)<input type="text" name="nombres" required maxlength="60" value="<?php echo $h($form['nombres']); ?>"></label>
            <label>Apellidos<input type="text" name="apellidos" required maxlength="60" value="<?php echo $h($form['apellidos']); ?>"></label>
        </div>
        <hr class="ad-hr" style="margin:0">
        <div class="ad-grid3" style="grid-template-columns:repeat(2,minmax(0,1fr))">
            <label>Carrera
                <select name="carrera">
                    <option value=""></option>
                    <?php foreach (array_column(listarCarreras($pdo), 'nombre') as $n): ?>
                        <option value="<?php echo $h($n); ?>" <?php echo $form['carrera'] === $n ? 'selected' : ''; ?>><?php echo $h($n); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Matrícula
                <input type="text" class="ad-ro" disabled value="<?php echo $h($editando ? $editarId : $sigMatricula); ?>">
            </label>
            <label>Correo<input type="text" class="ad-ro" disabled value="<?php echo $h(strtolower($editando ? $editarId : $sigMatricula) . '@upv.edu.mx'); ?>"></label>
            <label>Status
                <select name="estado">
                    <option value="activo" <?php echo $form['estado'] === 'activo' ? 'selected' : ''; ?>>Activo</option>
                    <option value="inactivo" <?php echo $form['estado'] === 'inactivo' ? 'selected' : ''; ?>>Inactivo</option>
                </select>
            </label>
        </div>
        <?php if ($editando): ?>
            <label style="flex-direction:row;align-items:center;gap:8px;font-weight:400"><input type="checkbox" name="reset" value="1" style="width:auto"> Generar una contraseña temporal nueva</label>
        <?php endif; ?>
        <div class="al-actions">
            <a href="docentes.php" class="al-btn ghost">Cancelar</a>
            <button type="submit" class="al-btn green">Guardar</button>
        </div>
    </form>
</section>
<?php endif; ?>

<script src="public/docente.js"></script>
<?php require_once __DIR__ . '/footer.php'; ?>
