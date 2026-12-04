<?php
/**
 * Mis actividades (lib/tasks/Actividades.php): lo que cada quien hace fuera de
 * las tareas que le asignaron y que va a su informe semanal como actividad
 * complementaria.
 *  - «Tarea propia»: se la anota en uno de sus proyectos, directo (nadie la valida).
 *  - «Requerimiento propio»: uno suelto que le pidieron o que salió de la persona, directo.
 *  - «Participé en…»: ayudó en una tarea de otro proyecto o en un requerimiento
 *    suelto; el responsable sigue siendo el mismo y lo confirma.
 *  - «Por confirmar»: las participaciones en lo suyo que alguien registró.
 * Todo se crea y se confirma en modales (lib/tasks/actividades_ui.php).
 */
require_once __DIR__ . '/lib/core/bootstrap.php';
Auth::requiereLogin();
require_once __DIR__ . '/lib/tasks/actividades_ui.php';
if (Auth::esSupervisor()) redirigir('index.php', 'Las actividades son del equipo de trabajo.', 'error');

$real = Auth::usuario();

// El buscador del modal «Participé en…» (JSON)
if (isset($_GET['buscar'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['items' => Actividades::buscar((string)$_GET['buscar'], (int)$real['id'])], JSON_UNESCAPED_UNICODE);
    exit;
}

$yo        = verComo() ?: $real;
$uid       = (int)$yo['id'];
$puede     = !verComo();
$mapa      = (new MiembroRepo())->mapa();
$pend      = $puede ? Actividades::pendientesPara((int)$real['id']) : [];
$mios      = Actividades::misRegistros($uid);
$proyectos = $puede ? Actividades::proyectosPara($uid) : [];
$tipos     = Actividades::TIPOS;

// Semanas (de lunes a domingo), como el informe
$lunesDe = fn(string $f) => date('Y-m-d', strtotime($f . ' -' . ((int)date('N', strtotime($f)) - 1) . ' days'));
$esta    = $lunesDe(date('Y-m-d'));
$meses   = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
$fCorta  = fn(string $f) => $f === '' ? '—' : (int)date('j', strtotime($f)) . ' ' . $meses[(int)date('n', strtotime($f)) - 1];
$nomSem  = function (string $lunes) use ($esta, $meses): string {
    if ($lunes === $esta) return 'Esta semana';
    if ($lunes === date('Y-m-d', strtotime($esta . ' -7 days'))) return 'Semana pasada';
    $dom = strtotime($lunes . ' +6 days');
    $a = strtotime($lunes);
    return (int)date('j', $a) . (date('n', $a) !== date('n', $dom) ? ' ' . $meses[(int)date('n', $a) - 1] : '') . '–' . (int)date('j', $dom) . ' ' . $meses[(int)date('n', $dom) - 1];
};
$porSemana = [];
foreach ($mios as $r) $porSemana[$lunesDe($r['fecha'] ?: date('Y-m-d'))][] = $r;
krsort($porSemana);
$cuentanEsta = count(array_filter($porSemana[$esta] ?? [], fn($r) => $r['estado'] !== 'rechazada' && $r['hecha']));
$clases = array_count_values(array_column($mios, 'clase'));   // tarea | req | part
$TAGS = ['tarea' => ['Tarea propia', 'azul'], 'req' => ['Requerimiento propio', 'naranja'], 'part' => ['Participación', 'petroleo']];

$icoTipo = fn(string $t) => UI::iconoDS($tipos[$t][1] ?? 'estado-check-cuadro', 18);
$estado  = fn(array $r) => '<span class="mc-status mc-status--' . e($r['tono']) . ' mc-status--sm"><span class="mc-status__dot"></span><span class="mc-status__content">'
    . e($r['clase'] === 'tarea' && !$r['hecha'] && $r['estado'] !== 'rechazada' ? 'En curso' : $r['estado_txt']) . '</span></span>';
$meta = function (array $r, bool $conPersona = false) use ($mapa, $tipos, $fCorta): string {
    $partes = [];
    if ($conPersona) $partes[] = '<b class="truncate">' . e((string)($mapa[$r['miembro_id']]['nombre'] ?? 'Alguien')) . '</b>';
    $partes[] = '<span class="ac-tag ac-tag--' . e($r['clase']) . '">' . e(['tarea' => 'Tarea propia', 'req' => 'Requerimiento propio', 'part' => 'Participación'][$r['clase']] ?? '') . '</span>';
    $partes[] = '<span class="truncate" title="' . e($r['contexto']) . '">' . e($r['contexto']) . '</span>';
    if (isset($tipos[$r['tipo_act']])) $partes[] = e($tipos[$r['tipo_act']][0]);
    $partes[] = '<span class="mc-num">' . e($fCorta($r['fecha'])) . '</span>';
    if ($r['horas'] > 0) $partes[] = '<span class="mc-num">' . e(Actividades::horas($r['horas'])) . '</span>';
    return implode('', array_map(fn($x) => '<span class="ac-mi">' . $x . '</span>', $partes));
};

$btnRegistrar = '<button type="button" class="mc-btn mc-btn--primary mc-btn--md" data-act-abrir="dlg-act-nueva">' . UI::iconoDS('mas', 18) . '<span class="mc-btn__label">Registrar actividad</span></button>';
$acciones = $puede ? $btnRegistrar : '';

UI::inicio('Mis actividades', 'actividades');
UI::cabecera('Mis actividades', 'Lo que haces fuera de tus tareas asignadas. Si cuenta, va a tu informe semanal.', $acciones);
?>
<link rel="stylesheet" href="<?= asset('assets/actividades.css') ?>">
<div class="ds ac-pagina">

  <?php if ($pend): ?>
  <!-- Las participaciones en lo suyo (o de su proyecto) que alguien registró -->
  <section class="mc-card ac-card" id="por-validar" aria-labelledby="ac-val-t">
    <header class="mc-card__head">
      <span class="mc-tile mc-tile--sm mc-tile--naranja"><?= UI::iconoDS('estado-check-cuadro', 18) ?></span>
      <div class="mc-card__titles"><h2 class="mc-card__title" id="ac-val-t">Por confirmar <span class="ac-n mc-num"><?= count($pend) ?></span></h2>
        <p class="mc-card__sub">Dicen que participaron en algo tuyo. ¿Cuenta para su informe semanal?</p></div>
    </header>
    <ul class="ac-lista">
      <?php foreach ($pend as $r): $quien = $mapa[$r['miembro_id']] ?? null; ?>
      <li class="ac-item ac-item--val">
        <span class="ac-item__ava"><?= UI::avatar($quien, 36) ?></span>
        <div class="ac-item__txt">
          <b class="ac-item__tit"><?= e($r['titulo']) ?></b>
          <small class="ac-item__meta"><?= $meta($r, true) ?></small>
          <?php if ($r['detalle'] !== ''): ?><p class="ac-item__det"><?= e($r['detalle']) ?></p><?php endif; ?>
        </div>
        <div class="ac-item__acc">
          <button type="button" class="mc-btn mc-btn--ghost mc-btn--sm" data-act-no data-clase="<?= e($r['clase']) ?>" data-id="<?= (int)$r['id'] ?>" data-que="<?= e($r['titulo']) ?>">
            <?= UI::iconoDS('cerrar', 16) ?><span class="mc-btn__label">No cuenta</span></button>
          <form method="post" action="actions.php" class="ac-item__form">
            <input type="hidden" name="accion" value="act_validar"><input type="hidden" name="cuenta" value="1">
            <input type="hidden" name="clase" value="<?= e($r['clase']) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <input type="hidden" name="volver" value="actividades.php">
            <button class="mc-btn mc-btn--success mc-btn--sm"><?= UI::iconoDS('check', 16) ?><span class="mc-btn__label">Cuenta</span></button>
          </form>
        </div>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <!-- Lo que registró: sus tareas propias y sus participaciones, por semana -->
  <section class="mc-card ac-card" aria-labelledby="ac-mios-t">
    <header class="mc-card__head">
      <span class="mc-tile mc-tile--sm mc-tile--azul"><?= UI::iconoDS('progreso', 18) ?></span>
      <div class="mc-card__titles"><h2 class="mc-card__title" id="ac-mios-t"><?= $puede ? 'Mis registros' : 'Registros de ' . e((string)$yo['nombre']) ?></h2>
        <p class="mc-card__sub"><?= $cuentanEsta ? 'Esta semana: <b class="mc-num">' . $cuentanEsta . '</b> en tu informe' : 'Últimos 60 días' ?></p></div>
      <?php if (count($clases) > 1): ?>
      <div class="mc-card__actions">
        <div class="mc-tabs mc-tabs--segmented mc-tabs--sm ac-filtro" role="group" aria-label="Qué mostrar">
          <button type="button" class="mc-tab is-active" data-act-filtro="todo" aria-pressed="true">Todo</button>
          <?php foreach (['tarea' => 'Tareas', 'req' => 'Requerimientos', 'part' => 'Participaciones'] as $kc => $tc): if (empty($clases[$kc])) continue; ?>
          <button type="button" class="mc-tab" data-act-filtro="<?= $kc ?>" aria-pressed="false"><?= $tc ?> <span class="mc-num ac-filtro__n"><?= (int)$clases[$kc] ?></span></button>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
    </header>
    <?php if (!$mios): ?>
    <div class="mc-empty ac-vacio">
      <span class="mc-empty__tile mc-has-pattern"><span class="mc-dots"></span><?= UI::iconoDS('estado-check-cuadro', 24) ?></span>
      <h3 class="mc-empty__title">Aún no registras actividades</h3>
      <p class="mc-empty__desc">Una tarea que te anotaste, un requerimiento que te pidieron directo o algo en lo que ayudaste a otro equipo.</p>
      <?php if ($puede): ?><div class="ac-vacio__acc"><?= $btnRegistrar ?></div><?php endif; ?>
    </div>
    <?php else: ?>
    <?php foreach ($porSemana as $lunes => $regs): ?>
    <div class="ac-semana" data-act-semana>
      <h3 class="ac-semana__t"><?= e($nomSem($lunes)) ?></h3>
      <ul class="ac-lista">
        <?php foreach ($regs as $r): ?>
        <li class="ac-item<?= $r['estado'] === 'rechazada' ? ' is-fuera' : '' ?>" data-act-clase="<?= e($r['clase']) ?>">
          <span class="mc-tile mc-tile--sm mc-tile--<?= $TAGS[$r['clase']][1] ?? 'azul' ?>" data-ds-tip="<?= e($tipos[$r['tipo_act']][0] ?? 'Actividad') ?>"><?= $icoTipo($r['tipo_act']) ?></span>
          <div class="ac-item__txt">
            <b class="ac-item__tit"><?= e($r['titulo']) ?></b>
            <small class="ac-item__meta"><?= $meta($r) ?></small>
            <?php if ($r['clase'] === 'part' && $r['detalle'] !== ''): ?><p class="ac-item__det"><?= e($r['detalle']) ?></p><?php endif; ?>
            <?php if ($r['estado'] === 'rechazada' && $r['motivo'] !== ''): ?>
            <p class="ac-item__motivo"><?= UI::iconoDS('info', 14) ?><span><?= e($r['motivo']) ?><?= isset($mapa[$r['revisor']]) ? ' — ' . e(explode(' ', (string)$mapa[$r['revisor']]['nombre'])[0]) : '' ?></span></p>
            <?php endif; ?>
          </div>
          <div class="ac-item__estado">
            <?= $estado($r) ?>
            <?php if ($r['clase'] === 'tarea' && $r['proyecto_id']): ?>
            <a class="mc-iconbtn mc-iconbtn--sm" href="proyecto.php?id=<?= (int)$r['proyecto_id'] ?>" aria-label="Ver en el tablero" data-ds-tip="Ver en el tablero"><?= UI::iconoDS('chevron-der', 16) ?></a>
            <?php elseif ($r['clase'] === 'req' && $puede): ?>
            <a class="mc-iconbtn mc-iconbtn--sm" href="bandeja.php" aria-label="Ver en tus requerimientos" data-ds-tip="Ver en tus requerimientos"><?= UI::iconoDS('chevron-der', 16) ?></a>
            <?php else: ?><span class="ac-item__hueco" aria-hidden="true"></span>
            <?php endif; ?>
          </div>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </section>
</div>
<?php
if ($puede) {
    echo ActividadesUI::modalElegir((bool)$proyectos);
    if ($proyectos) echo ActividadesUI::modalPropia($proyectos);
    echo ActividadesUI::modalReq();
    echo ActividadesUI::modalParticipar();
    if ($pend) echo ActividadesUI::modalNoCuenta();
}
?>
<script src="<?= asset('assets/actividades.js') ?>" defer></script>
<?php UI::fin(); ?>
