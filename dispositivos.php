<?php
// =========================================================================
// ADMIN · CAJAS ESP32
// Registro de cajas (una por aula), reubicaciones de aula y edición.
// =========================================================================
session_start();
define('AREA_ADMIN', true);
require_once __DIR__ . '/includes/conexion.php';
require_once __DIR__ . '/api/attendance_helper.php';
require_once __DIR__ . '/includes/reglas.php';
require_once __DIR__ . '/includes/docente_datos.php';

if (!isset($_SESSION['usuario'])) { header('Location: login.php'); exit; }
$user = $_SESSION['usuario'];
if ($user['rol'] !== 'administrativo') { header('Location: index.php'); exit; }

$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$error = '';
$aviso = '';
$vista = $_GET['vista'] ?? 'lista';
if (!in_array($vista, ['lista', 'nueva', 'editar', 'cambios'], true)) $vista = 'lista';
$editarId = trim($_GET['editar'] ?? '');
if ($editarId !== '') $vista = 'editar';

$avisos = [
    'registrada' => 'Caja registrada. Graba en el firmware el mismo DEVICE_ID y la misma password (DEVICE_PASS).',
    'actualizada' => 'Datos de la caja actualizados.',
    'eliminadas' => 'Cajas eliminadas.',
];
if (isset($avisos[$_GET['ok'] ?? ''])) $aviso = $avisos[$_GET['ok']];

$form = ['aula' => '', 'password' => '', 'estado' => 'activo'];

try {
    asegurarTablasDocente($pdo);
    asegurarTablaAulas($pdo);
    asegurarColumnasCajas($pdo);

    // ---------------------------------------------------------------------
    // ACCIONES
    // ---------------------------------------------------------------------
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $accion = $_POST['accion'] ?? '';
        $form['aula'] = trim($_POST['aula'] ?? '');
        $form['password'] = trim($_POST['password'] ?? '');
        $form['estado'] = ($_POST['estado'] ?? 'activo') === 'inactivo' ? 'inactivo' : 'activo';

        $aulaValida = function (string $aula) use ($pdo): bool {
            $s = $pdo->prepare("SELECT COUNT(*) FROM aulas WHERE nombre = :a");
            $s->execute(['a' => $aula]);
            return (int)$s->fetchColumn() > 0;
        };

        if ($accion === 'registrar') {
            $vista = 'nueva';
            if ($form['aula'] === '' || !$aulaValida($form['aula'])) {
                $error = 'Elige el aula de la caja.';
            } elseif (!preg_match('/^\d{5}$/', $form['password'])) {
                $error = 'El password debe tener exactamente 5 dígitos.';
            } elseif ($ya = cajaDeAula($pdo, $form['aula'])) {
                $error = 'El aula ' . $form['aula'] . ' ya tiene su caja (' . $ya['device_id'] . '). Solo puede haber una ESP32 por aula.';
            } else {
                $deviceId = 'ESP32-' . preg_replace('/[^A-Za-z0-9]/', '', $form['aula']);
                $s = $pdo->prepare("SELECT COUNT(*) FROM dispositivos WHERE device_id = :d");
                $s->execute(['d' => $deviceId]);
                if ((int)$s->fetchColumn() > 0) {
                    $error = "Ya existe una caja con el ID $deviceId.";
                } else {
                    $pdo->prepare("INSERT INTO dispositivos (device_id, nombre, aula, password, estado) VALUES (:d, :n, :a, :p, 'activo')")
                        ->execute(['d' => $deviceId, 'n' => 'Caja ' . $form['aula'], 'a' => $form['aula'], 'p' => $form['password']]);
                    header('Location: dispositivos.php?ok=registrada');
                    exit;
                }
            }
        } elseif ($accion === 'actualizar') {
            $vista = 'editar';
            $editarId = trim($_POST['device_id'] ?? '');
            $s = $pdo->prepare("SELECT * FROM dispositivos WHERE device_id = :d");
            $s->execute(['d' => $editarId]);
            $caja = $s->fetch();
            if (!$caja) {
                $error = 'No se encontró esa caja.';
            } elseif ($form['aula'] === '' || !$aulaValida($form['aula'])) {
                $error = 'Elige el aula de la caja.';
            } elseif (!preg_match('/^\d{5}$/', $form['password'])) {
                $error = 'El password debe tener exactamente 5 dígitos.';
            } elseif ($otra = cajaDeAula($pdo, $form['aula'], $editarId)) {
                $error = 'El aula ' . $form['aula'] . ' ya tiene su caja (' . $otra['device_id'] . '). Solo puede haber una ESP32 por aula.';
            } else {
                $cambioAula = trim((string)$caja['aula']) !== '' && $caja['aula'] !== $form['aula'];
                $nClases = 0;
                if ($cambioAula) {
                    $s = $pdo->prepare("SELECT COUNT(*) FROM clases WHERE aula = :a");
                    $s->execute(['a' => $caja['aula']]);
                    $nClases = (int)$s->fetchColumn();
                }
                if ($nClases > 0) {
                    $error = "No se puede cambiar el aula: hay $nClases clase(s) en {$caja['aula']} que usan esta caja. Reasígnalas primero en Clases.";
                } else {
                    $pdo->prepare("UPDATE dispositivos SET aula = :a, password = :p, estado = :e, nombre = :n WHERE device_id = :d")
                        ->execute(['a' => $form['aula'], 'p' => $form['password'], 'e' => $form['estado'], 'n' => 'Caja ' . $form['aula'], 'd' => $editarId]);
                    header('Location: dispositivos.php?ok=actualizada');
                    exit;
                }
            }
        } elseif ($accion === 'eliminar') {
            $ids = array_filter(array_map('trim', (array)($_POST['sel'] ?? [])));
            $borradas = 0;
            $bloqueadas = [];
            foreach ($ids as $id) {
                $s = $pdo->prepare("SELECT aula FROM dispositivos WHERE device_id = :d");
                $s->execute(['d' => $id]);
                $aula = $s->fetchColumn();
                if ($aula === false) continue;
                $s = $pdo->prepare("SELECT COUNT(*) FROM clases WHERE aula = :a");
                $s->execute(['a' => $aula]);
                if ($aula !== null && $aula !== '' && (int)$s->fetchColumn() > 0) { $bloqueadas[] = $id; continue; }
                $pdo->prepare("DELETE FROM dispositivos WHERE device_id = :d")->execute(['d' => $id]);
                $borradas++;
            }
            if ($bloqueadas) {
                $error = 'No se eliminaron (tienen clases asignadas): ' . implode(', ', $bloqueadas) . '.';
            }
            if ($borradas && !$bloqueadas) { header('Location: dispositivos.php?ok=eliminadas'); exit; }
            if ($borradas) $aviso = "$borradas caja(s) eliminada(s).";
            if (!$borradas && !$bloqueadas) $error = 'Marca al menos una caja para eliminar.';
        }
    }

    // ---------------------------------------------------------------------
    // DATOS
    // ---------------------------------------------------------------------
    $cajas = $pdo->query("SELECT * FROM dispositivos WHERE device_id <> '' ORDER BY id DESC")->fetchAll();
    $nCambios = (int)$pdo->query("SELECT COUNT(*) FROM cambios_aula")->fetchColumn();

    $aulasLibres = $pdo->query("SELECT a.nombre FROM aulas a
                                WHERE NOT EXISTS (SELECT 1 FROM dispositivos d WHERE d.aula = a.nombre)
                                ORDER BY LENGTH(a.nombre), a.nombre")->fetchAll(PDO::FETCH_COLUMN);

    $cajaEdit = null;
    if ($vista === 'editar') {
        $s = $pdo->prepare("SELECT * FROM dispositivos WHERE device_id = :d");
        $s->execute(['d' => $editarId]);
        $cajaEdit = $s->fetch() ?: null;
        if (!$cajaEdit) { $vista = 'lista'; if (!$error) $error = 'No se encontró esa caja.'; }
        elseif ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $form = ['aula' => (string)$cajaEdit['aula'], 'password' => (string)$cajaEdit['password'], 'estado' => $cajaEdit['estado']];
        }
    }

    $cambios = [];
    if ($vista === 'cambios') {
        $cambios = $pdo->query("SELECT x.*, u.nombre AS docente_nombre, c.nombre_materia
                                FROM cambios_aula x
                                LEFT JOIN usuarios u ON u.matricula = x.docente_id
                                LEFT JOIN clases c ON c.id = x.clase_id
                                ORDER BY x.creado_en DESC, x.id DESC")->fetchAll();
    }
} catch (PDOException $e) {
    $error = mensajeErrorBD($e, 'procesar las cajas ESP32', $user['rol'] ?? null, 'dispositivos.php');
    $cajas = $cajas ?? []; $nCambios = $nCambios ?? 0; $aulasLibres = $aulasLibres ?? []; $cambios = $cambios ?? []; $cajaEdit = $cajaEdit ?? null;
}

// Aulas que se pueden elegir al editar: las libres + la propia
$aulasEdit = $aulasLibres;
if ($cajaEdit && $cajaEdit['aula'] && !in_array($cajaEdit['aula'], $aulasEdit, true)) array_unshift($aulasEdit, $cajaEdit['aula']);

require_once __DIR__ . '/header.php';
?>
<nav class="al-cards two" aria-label="Cajas ESP32">
    <a href="dispositivos.php?vista=cambios" class="al-card <?php echo $vista === 'cambios' ? 'selected' : ''; ?>">
        <span class="al-card-icon"><i class="fa-solid fa-chalkboard-user"></i></span>
        <span class="al-card-text"><small>Cambios / Reubicacion de aulas</small><strong><?php echo $nCambios; ?></strong></span>
    </a>
    <a href="dispositivos.php?vista=nueva" class="al-card <?php echo $vista === 'nueva' ? 'selected' : ''; ?>">
        <span class="al-card-icon"><i class="fa-solid fa-microchip"></i></span>
        <span class="al-card-text"><span class="al-card-label">Registrar Nueva ESP32</span></span>
    </a>
</nav>

<?php if ($aviso): ?><div class="al-alert ok"><i class="fa-solid fa-circle-check"></i> <?php echo $h($aviso); ?></div><?php endif; ?>
<?php if ($error): ?><div class="al-alert bad"><i class="fa-solid fa-circle-exclamation"></i> <?php echo $h($error); ?></div><?php endif; ?>

<?php if ($vista === 'lista'): ?>
<form method="POST" action="dispositivos.php" id="form-cajas" onsubmit="return confirm('¿Eliminar las cajas marcadas?')">
<input type="hidden" name="accion" value="eliminar">
<section class="al-panel">
    <div class="al-panel-head">
        <div><h1>Registro</h1><p class="al-sub">Active Box</p></div>
        <div>
            <div class="al-tools">
                <label class="al-search"><i class="fa-solid fa-magnifying-glass"></i>
                    <input type="search" id="buscar-tabla" placeholder="Search" autocomplete="off" aria-label="Buscar"></label>
                <label class="al-sort">Sort by :
                    <select id="orden-tabla" aria-label="Ordenar">
                        <option value="nuevo">Newest</option><option value="az">A-Z</option><option value="za">Z-A</option>
                    </select></label>
            </div>
            <div class="ad-tools-row">
                <label class="ad-pill" title="Marcar todas"><input type="checkbox" id="marcar-todas" aria-label="Marcar todas"></label>
                <button type="submit" class="ad-iconbtn" title="Eliminar marcadas" aria-label="Eliminar marcadas"><i class="fa-regular fa-trash-can"></i></button>
            </div>
        </div>
    </div>
    <div class="al-table-wrap">
        <table class="al-table" id="tabla-ordenable">
            <thead><tr><th style="width:34px"></th><th>Caja</th><th class="c">Aula</th><th class="c">Password</th><th class="c">Status</th><th class="c"></th></tr></thead>
            <tbody>
            <?php foreach ($cajas as $c): ?>
                <tr data-clave="<?php echo $h(mb_strtolower($c['device_id'])); ?>" data-num="<?php echo str_pad((string)$c['id'], 8, '0', STR_PAD_LEFT); ?>"
                    data-texto="<?php echo $h(mb_strtolower($c['device_id'] . ' ' . $c['aula'])); ?>">
                    <td><input type="checkbox" class="chk" name="sel[]" value="<?php echo $h($c['device_id']); ?>" aria-label="Marcar <?php echo $h($c['device_id']); ?>"></td>
                    <td><?php echo $h($c['device_id']); ?></td>
                    <td class="c"><?php echo $h($c['aula'] ?: '—'); ?></td>
                    <td class="c"><?php echo $c['password'] !== null && $c['password'] !== '' ? $h($c['password']) : '<span class="al-sub muted">Sin password</span>'; ?></td>
                    <td class="c"><span class="al-badge <?php echo $c['estado'] === 'activo' ? 'ok' : 'bad'; ?>"><?php echo $c['estado'] === 'activo' ? 'Activa' : 'Inactiva'; ?></span></td>
                    <td class="c"><a class="ad-edit" href="dispositivos.php?editar=<?php echo urlencode($c['device_id']); ?>" title="Editar" aria-label="Editar <?php echo $h($c['device_id']); ?>"><i class="fa-solid fa-pencil"></i></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p class="al-empty" id="vacio-tabla" <?php echo $cajas ? 'hidden' : ''; ?>>Todavía no hay cajas registradas.</p>
    </div>
</section>
</form>

<?php elseif ($vista === 'nueva'): ?>
<section class="al-panel">
    <h1>Registrar Nueva ESP32</h1>
    <hr class="ad-hr">
    <form method="POST" action="dispositivos.php?vista=nueva" class="al-form" autocomplete="off">
        <input type="hidden" name="accion" value="registrar">
        <div class="ad-grid2" style="grid-template-columns: minmax(0,1fr) minmax(0,1fr)">
            <label>Caja
                <input type="text" id="caja-id" class="ad-ro" value="ESP32-" disabled>
            </label>
            <label>Aula
                <select name="aula" id="aula-sel" required>
                    <option value=""></option>
                    <?php foreach ($aulasLibres as $a): ?>
                        <option value="<?php echo $h($a); ?>" <?php echo $form['aula'] === $a ? 'selected' : ''; ?>><?php echo $h($a); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <label style="max-width:420px">Password (5 Dígitos)
            <input type="text" name="password" inputmode="numeric" pattern="\d{5}" maxlength="5" required value="<?php echo $h($form['password']); ?>">
        </label>
        <div class="al-actions">
            <a href="dispositivos.php" class="al-btn ghost">Cancelar</a>
            <button type="submit" class="al-btn green">Registrar</button>
        </div>
    </form>
</section>

<?php elseif ($vista === 'editar' && $cajaEdit): ?>
<section class="al-panel">
    <h1><?php echo $h($cajaEdit['device_id']); ?></h1>
    <a href="dispositivos.php" class="ad-back"><i class="fa-solid fa-arrow-left"></i> Registro</a>
    <hr class="ad-hr">
    <form method="POST" action="dispositivos.php?editar=<?php echo urlencode($cajaEdit['device_id']); ?>" class="al-form" autocomplete="off">
        <input type="hidden" name="accion" value="actualizar">
        <input type="hidden" name="device_id" value="<?php echo $h($cajaEdit['device_id']); ?>">
        <div class="ad-grid2" style="grid-template-columns: minmax(0,1fr) minmax(0,1fr)">
            <label>Aula
                <select name="aula" required>
                    <?php foreach ($aulasEdit as $a): ?>
                        <option value="<?php echo $h($a); ?>" <?php echo $form['aula'] === $a ? 'selected' : ''; ?>><?php echo $h($a); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Password
                <span style="display:flex;gap:10px;align-items:center">
                    <input type="text" name="password" inputmode="numeric" pattern="\d{5}" maxlength="5" required value="<?php echo $h($form['password']); ?>">
                    <button type="submit" class="ad-iconbtn" title="Guardar" aria-label="Guardar"><i class="fa-solid fa-floppy-disk"></i></button>
                </span>
            </label>
        </div>
        <fieldset class="al-radios"><legend>Status</legend>
            <label><input type="radio" name="estado" value="activo" <?php echo $form['estado'] === 'activo' ? 'checked' : ''; ?>> Activa</label>
            <label><input type="radio" name="estado" value="inactivo" <?php echo $form['estado'] === 'inactivo' ? 'checked' : ''; ?>> Inactiva</label>
        </fieldset>
        <div class="al-actions">
            <a href="dispositivos.php" class="al-btn ghost">Cancelar</a>
            <button type="submit" class="al-btn green">Guardar cambios <i class="fa-solid fa-arrow-right"></i></button>
        </div>
    </form>
</section>

<?php elseif ($vista === 'cambios'): ?>
<section class="al-panel">
    <h1>Cambios Realizados</h1>
    <div class="al-table-wrap">
        <table class="al-table">
            <thead><tr><th>Caja</th><th class="c">Aula</th><th>Docente</th><th>Motivo</th></tr></thead>
            <tbody>
            <?php foreach ($cambios as $x): ?>
                <tr>
                    <td><?php echo $h($x['caja']); ?><span class="dc-mini"><?php echo date('d/m/Y H:i', strtotime($x['creado_en'])); ?></span></td>
                    <td class="c"><?php echo $h($x['aula_nueva']); ?><span class="dc-mini">antes: <?php echo $h($x['aula_anterior'] ?: '—'); ?></span></td>
                    <td><?php echo $h($x['docente_nombre'] ?: $x['docente_id']); ?><span class="dc-mini"><?php echo $h($x['nombre_materia'] ?: ''); ?></span></td>
                    <td><?php echo $h($x['motivo']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (!$cambios): ?><p class="al-empty">Aún no hay cambios de aula.</p><?php endif; ?>
    </div>
</section>
<?php endif; ?>

<script src="public/docente.js"></script>
<script>
(function () {
    var sel = document.getElementById('aula-sel'), id = document.getElementById('caja-id');
    if (sel && id) {
        var pinta = function () { id.value = 'ESP32-' + sel.value.replace(/[^A-Za-z0-9]/g, ''); };
        sel.addEventListener('change', pinta); pinta();
    }
    var todas = document.getElementById('marcar-todas');
    if (todas) todas.addEventListener('change', function () {
        document.querySelectorAll('.chk').forEach(function (c) { if (!c.closest('tr').hidden) c.checked = todas.checked; });
    });
})();
</script>
<?php require_once __DIR__ . '/footer.php'; ?>
