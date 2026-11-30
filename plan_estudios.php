<?php
session_start();
require_once __DIR__ . '/includes/conexion.php';
require_once __DIR__ . '/includes/carreras.php';

if (!isset($_SESSION['usuario'])) {
    header("Location: login.php");
    exit;
}
if ($_SESSION['usuario']['rol'] !== 'administrativo') {
    header("Location: index.php");
    exit;
}

$carreras = listarCarreras($pdo);
$planes = planesDeEstudio($pdo);
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

$sel = $_GET['carrera'] ?? ($carreras[0]['clave'] ?? '');
$actual = $carreras[0] ?? null;
foreach ($carreras as $c) {
    if ($c['clave'] === $sel) { $actual = $c; }
}
$plan = $actual ? ($planes[$actual['nombre']] ?? []) : [];
$ciclos = [1 => 'Primer ciclo (TSU)', 2 => 'Segundo ciclo', 3 => 'Tercer ciclo'];

require_once __DIR__ . '/header.php';
?>

<div class="top-bar">
    <div class="page-title">
        <h2>Planes de Estudio</h2>
        <p>Carreras de la Universidad Politécnica de Victoria y sus materias por cuatrimestre.</p>
    </div>
</div>

<div class="table-container" style="padding: 18px; margin-bottom: 20px;">
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        <?php foreach ($carreras as $c): ?>
            <a href="plan_estudios.php?carrera=<?php echo urlencode($c['clave']); ?>"
               class="<?php echo ($actual && $c['clave'] === $actual['clave']) ? 'btn-primary' : 'btn-filter'; ?>"
               style="padding: 8px 14px; font-size: 0.82rem; height: auto; text-decoration: none;">
                <?php echo $h($c['nombre']); ?>
                <?php if (!$c['tiene_plan']): ?><small style="opacity:.7;"> · sin plan cargado</small><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<?php if ($actual): ?>
<div class="table-container" style="padding: 22px;">
    <h3 style="margin: 0 0 4px;"><?php echo $h($actual['nombre']); ?></h3>
    <?php if ($actual['titulo_tsu']): ?>
        <p style="color: var(--text-muted); font-size: 0.85rem; margin: 0 0 18px;"><?php echo $h($actual['titulo_tsu']); ?> (cuatrimestres 1 a 6)</p>
    <?php endif; ?>

    <?php if (!$plan): ?>
        <p style="color: var(--text-muted);">Todavía no se ha cargado el mapa curricular de esta carrera.</p>
    <?php else: ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 14px;">
            <?php foreach ($plan as $cuatri => $materias):
                $horas = array_sum(array_map(fn($m) => $m['horas'] ?? 0, $materias)); ?>
                <div style="border: 1px solid rgba(128,128,128,.25); border-radius: 12px; padding: 14px; min-width: 0;">
                    <div style="font-weight: 600; margin-bottom: 8px;">
                        <?php echo (int)$cuatri; ?>.º cuatrimestre
                        <?php if ($horas): ?><span style="float: right; font-weight: 400; color: var(--text-muted); font-size: 0.75rem;"><?php echo $horas; ?> h</span><?php endif; ?>
                    </div>
                    <ul style="list-style: none; margin: 0; padding: 0; font-size: 0.8rem; display: flex; flex-direction: column; gap: 6px;">
                        <?php foreach ($materias as $m): ?>
                            <li style="display: flex; justify-content: space-between; gap: 8px; <?php echo $m['es_estadia'] ? 'font-weight:600;' : ''; ?>">
                                <span><?php echo $h($m['materia']); ?></span>
                                <?php if ($m['horas']): ?><span style="color: var(--text-muted); white-space: nowrap;"><?php echo (int)$m['horas']; ?> h</span><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if (count($plan) < (int)($actual['cuatrimestres'] ?? 10) && $actual['clave'] === 'ITI'): ?>
            <p style="color: var(--text-muted); font-size: 0.8rem; margin-top: 16px;">
                Solo está cargado el primer ciclo (TSU, cuatrimestres 1 a 6). Faltan los cuatrimestres 7 a 10 de la ingeniería.
            </p>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/footer.php'; ?>
