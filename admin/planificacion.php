<?php
/**
 * Planificación estratégica: la reunión semanal de gerencia, subgerencia y las
 * coordinaciones, y el cronograma de lo que se acordó, día por día.
 *
 *   · Arriba, la semana (con flechas) y su reunión: se crea desde la Agenda el día
 *     que decidan; con su transcripción —o con notas pegadas— «Armar con la IA»
 *     llena los pendientes y marca qué ya está en el panel.
 *   · El cronograma: una columna por día (y «Sin día»). Cada pendiente dice si
 *     está en el panel (#tarea o R requerimiento, con su estado de hoy) o no; lo
 *     que no está pasa a requerimiento con un clic. Se marcan hechos o «no se hizo».
 *   · Abajo, el historial de las semanas anteriores.
 *
 * Lógica: lib/planning/PlanEstrategico.php · estilos: admin.css («Planificación
 * estratégica») · JS: assets/planificacion.js.
 */
require_once __DIR__ . '/lib/core/bootstrap.php';
require_once __DIR__ . '/lib/team/Perfiles.php';
require_once __DIR__ . '/lib/planning/PlanEstrategico.php';
if (!Auth::usuario()) redirigir('login.php');
if (!Perfiles::puedePlanificar(Auth::usuario())) redirigir('index.php', 'La planificación estratégica es de gerencia, subgerencia y las coordinaciones.', 'info');
if (!class_exists('IA') && is_file(__DIR__ . '/lib/ai/IA.php')) require_once __DIR__ . '/lib/ai/IA.php';

$lunes    = PlanEstrategico::lunes((string)($_GET['semana'] ?? ''));
$esActual = $lunes === PlanEstrategico::lunes();
$semana   = PlanEstrategico::semana($lunes);
$reunion  = PlanEstrategico::reunion($lunes);
$dias     = PlanEstrategico::dias($lunes);
$miembros = (new MiembroRepo())->mapa();
$proyectos = [];
foreach ((new ProyectoRepo())->todos() as $p) $proyectos[(int)$p['id']] = $p;
$tareasM = [];
foreach ((new TareaRepo())->todas() as $t) $tareasM[(int)$t['id']] = $t;
$reqsM = [];
foreach ((new RequerimientoRepo())->todos() as $r) $reqsM[(int)$r['id']] = $r;
$items = array_map(fn($it) => PlanEstrategico::vivo($it, $tareasM, $reqsM, $proyectos), $semana['items']);
$iaLista = class_exists('IA') && method_exists('IA', 'lista') && IA::lista();
$nombre = fn(int $mid) => trim((string)($miembros[$mid]['nombre'] ?? ''));
$corto = fn(int $mid) => explode(' ', $nombre($mid))[0];

// Por día (lo que no tiene día, primero)
$porDia = ['' => []] + array_fill_keys(array_keys($dias), []);
foreach ($items as $it) {
    $d = isset($porDia[$it['dia']]) ? $it['dia'] : '';
    $porDia[$d][] = $it;
}
if (!$porDia['']) unset($porDia['']);
$nTotal = count($items);
$nPanel = count(array_filter($items, fn($it) => $it['tipo'] !== 'nuevo'));
$nHechos = count(array_filter($items, fn($it) => $it['estadoVivo'] === 'hecho'));
$nNo = count(array_filter($items, fn($it) => $it['estadoVivo'] === 'no'));

// Cabecera: la semana con sus flechas y el «+» (solo ícono, con su tooltip)
$ant = date('Y-m-d', strtotime($lunes . ' -7 days'));
$sig = date('Y-m-d', strtotime($lunes . ' +7 days'));
$acciones = '<nav class="pe-semana" aria-label="Semana">'
    . '<a class="mc-iconbtn mc-iconbtn--primary" href="planificacion.php?semana=' . $ant . '" aria-label="Semana anterior" data-ds-tip="Semana anterior">' . UI::iconoDS('chevron-izq', 18) . '</a>'
    . '<span class="pe-semana__txt"><b>' . e(PlanEstrategico::rango($lunes)) . '</b><small>' . ($esActual ? 'Esta semana' : ($lunes < PlanEstrategico::lunes() ? 'Semana pasada' : 'Semana que viene')) . '</small></span>'
    . '<a class="mc-iconbtn mc-iconbtn--primary" href="planificacion.php?semana=' . $sig . '" aria-label="Semana siguiente" data-ds-tip="Semana siguiente">' . UI::iconoDS('chevron-der', 18) . '</a>'
    . (!$esActual ? '<a class="mc-btn mc-btn--ghost mc-btn--sm" href="planificacion.php"><span class="mc-btn__label">Hoy</span></a>' : '')
    . '</nav>'
    . '<button type="button" class="mc-iconbtn mc-iconbtn--solido mc-iconbtn--verde" data-pe-nuevo aria-label="Agregar pendiente" data-ds-tip="Agregar pendiente">' . UI::iconoDS('mas', 20) . '</button>';

UI::inicio('Planificación estratégica', 'planificacion');
UI::cabecera('<span class="text-secondary">Planificación</span> estratégica',
    'Lo que se acuerda cada semana en la reunión de subgerencia y coordinaciones, día por día, y lo que se hizo.', $acciones);

$chipEstado = fn(string $k) => '<span class="rs-tag rs-tag--' . e(PlanEstrategico::ESTADOS[$k][1]) . '">' . e(PlanEstrategico::ESTADOS[$k][0]) . '</span>';
$datosItem = fn(array $it) => json_encode(['item' => $it['id'], 'texto' => $it['texto'], 'responsable' => (int)$it['responsable'], 'dia' => $it['dia'],
    'proyecto_id' => (int)$it['proyecto_id'], 'enlace' => $it['tipo'] === 'tarea' ? '#' . (int)$it['ref'] : ($it['tipo'] === 'requerimiento' ? 'R' . (int)$it['ref'] : ''), 'nota' => (string)$it['nota']], JSON_UNESCAPED_UNICODE);
$formAccion = function (string $accion, string $iid, string $contenido, string $extra = '', string $attrs = '') use ($lunes): string {
    return '<form method="post" action="actions.php" class="inline-form"' . $attrs . '><input type="hidden" name="accion" value="' . e($accion) . '">'
        . '<input type="hidden" name="semana" value="' . e($lunes) . '"><input type="hidden" name="item" value="' . e($iid) . '">' . $extra . $contenido . '</form>';
};
?>
<div class="ds pe" data-pe-pagina>

  <section class="mc-card pe-reu" aria-label="La reunión de la semana">
    <img class="pe-reu__ico" src="assets/apis/zoom-app.svg" width="48" height="48" alt="" aria-hidden="true"><?php // la reunión va por Zoom ?>
    <?php if ($reunion):
        $tsR = (int)$reunion['_ts'];
        $finR = $tsR + max(1, (int)($reunion['duracion'] ?? 60)) * 60;
        $estR = $finR <= time() ? 'paso' : ($tsR <= time() ? 'vivo' : 'luego');
        $diasN = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado']; ?>
    <div class="pe-reu__txt">
      <b title="<?= e((string)$reunion['topic']) ?>"><?= e((string)$reunion['topic']) ?></b>
      <small><?= e(ucfirst($diasN[(int)date('w', $tsR)]) . ' ' . date('j', $tsR) . ' · ' . date('H:i', $tsR) . ' · ' . (int)($reunion['duracion'] ?? 60) . ' min') ?>
        · <?= $estR === 'paso' ? 'ya pasó' : ($estR === 'vivo' ? '<b class="pe-vivo">en curso</b>' : 'por venir') ?></small>
    </div>
    <div class="pe-reu__acc">
      <?php if ($estR !== 'paso' && preg_match('#^https?://#i', trim((string)($reunion['join_url'] ?? '')))): ?>
      <a class="mc-btn mc-btn--success mc-btn--md" href="reunion_entrar.php?id=<?= (int)$reunion['id'] ?>"><?= UI::iconoDS('video', 18) ?><span class="mc-btn__label">Entrar</span></a>
      <?php endif; ?>
      <a class="mc-iconbtn mc-iconbtn--tinte" href="reunion.php?id=<?= (int)$reunion['id'] ?>&amp;desde=agenda" aria-label="Ver la reunión" data-ds-tip="Ver la reunión (grabación, transcripción y acta)"><?= UI::iconoDS('ver', 18) ?></a>
      <button type="button" class="mc-iconbtn mc-iconbtn--tinte" data-pe-ia="<?= $estR === 'paso' ? 'transcripcion' : 'notas' ?>" aria-label="Armar la semana con la IA" data-ds-tip="<?= $iaLista ? 'Armar la semana con la IA' : 'La IA no está configurada en la consola' ?>"<?= $iaLista ? '' : ' disabled' ?>><?= UI::iconoDS('ia', 20) ?></button>
    </div>
    <?php else: ?>
    <div class="pe-reu__txt">
      <b>Esta semana todavía no tiene su reunión</b>
      <small>Elijan el día: se agenda en Zoom con su grabación y, con la transcripción, la IA arma la semana.</small>
    </div>
    <div class="pe-reu__acc">
      <a class="mc-iconbtn mc-iconbtn--solido mc-iconbtn--verde" href="<?= e(PlanEstrategico::urlCrearReunion($lunes, PlanEstrategico::participantes($miembros))) ?>" aria-label="Crear la reunión de la semana en Zoom" data-ds-tip="Crear la reunión de la semana en Zoom"><?= UI::iconoDS('mas', 20) ?></a>
      <button type="button" class="mc-iconbtn mc-iconbtn--tinte" data-pe-ia="notas" aria-label="Armar la semana con la IA a partir de notas" data-ds-tip="<?= $iaLista ? 'Armar la semana con la IA a partir de notas' : 'La IA no está configurada en la consola' ?>"<?= $iaLista ? '' : ' disabled' ?>><?= UI::iconoDS('ia', 20) ?></button>
    </div>
    <?php endif; ?>
  </section>

  <?php if (trim((string)$semana['resumen']) !== ''): ?>
  <section class="mc-card pe-resumen" aria-label="Lo que se habló">
    <h2 class="pe-h2"><span class="mc-tile mc-tile--cian" aria-hidden="true"><?= UI::iconoDS('ia', 18) ?></span> Lo que se habló</h2>
    <p><?= nl2br(e((string)$semana['resumen'])) ?></p>
    <?php if (!empty($semana['armado_en'])): ?><small>Lo armó la IA con <?= ($semana['fuente'] ?? '') === 'transcripcion' ? 'la transcripción de la reunión' : 'las notas' ?>
      <?= (int)($semana['armado_por'] ?? 0) ? 'a pedido de ' . e($corto((int)$semana['armado_por'])) : '' ?> · <?= e(date('j/m H:i', strtotime((string)$semana['armado_en']))) ?></small><?php endif; ?>
  </section>
  <?php endif; ?>

  <section class="mc-card pe-crono" aria-labelledby="pe-crono-t">
    <header class="pe-crono__cab">
      <h2 class="pe-h2" id="pe-crono-t"><span class="mc-tile mc-tile--azul" aria-hidden="true"><?= UI::iconoDS('agenda', 18) ?></span> Cronograma de la semana</h2>
      <?php if ($nTotal): ?>
      <span class="pe-cuentas">
        <span class="rs-tag rs-tag--azul"><?= $nTotal ?> <?= $nTotal === 1 ? 'pendiente' : 'pendientes' ?></span>
        <span class="rs-tag rs-tag--cian" title="Enlazados a una tarea o un requerimiento del panel"><?= $nPanel ?> en el panel</span>
        <?php if ($nTotal - $nPanel): ?><span class="rs-tag rs-tag--ambar" title="Se acordaron pero no están en el panel"><?= $nTotal - $nPanel ?> no están</span><?php endif; ?>
        <span class="rs-tag rs-tag--verde"><?= $nHechos ?> <?= $nHechos === 1 ? 'hecho' : 'hechos' ?></span>
        <?php if ($nNo): ?><span class="rs-tag rs-tag--rosa"><?= $nNo ?> no se <?= $nNo === 1 ? 'hizo' : 'hicieron' ?></span><?php endif; ?>
      </span>
      <?php endif; ?>
    </header>

    <?php if (!$nTotal): ?>
      <?= UI::vacioDS('nexo:pensando', 'La semana está vacía', $reunion
          ? 'Cuando la reunión tenga su transcripción, usa «Armar con la IA». También puedes pegar notas o agregar los pendientes a mano.'
          : 'Crea la reunión de la semana o, si ya se reunieron, pega las notas y la IA arma los pendientes. También puedes agregarlos a mano.',
          '<button type="button" class="mc-iconbtn mc-iconbtn--solido mc-iconbtn--verde" data-pe-nuevo aria-label="Agregar pendiente" data-ds-tip="Agregar pendiente">' . UI::iconoDS('mas', 20) . '</button>', 'sm', false) ?>
    <?php else: ?>
    <div class="pe-dias">
      <?php foreach ($porDia as $dia => $lista): $esHoy = $dia === date('Y-m-d'); ?>
      <div class="pe-dia<?= $dia === '' ? ' pe-dia--sin' : '' ?><?= $esHoy ? ' is-hoy' : '' ?>">
        <header class="pe-dia__cab"><b><?= $dia === '' ? 'Sin día' : e($dias[$dia]) ?></b><?= $esHoy ? '<span class="pe-hoy">Hoy</span>' : '' ?><span class="pe-dia__n"><?= count($lista) ?></span></header>
        <?php if (!$lista): ?><p class="pe-dia__vacio">Nada para este día.</p><?php endif; ?>
        <?php foreach ($lista as $it):
            $est = $it['estadoVivo']; $resp = (int)$it['responsable']; $pid = (int)$it['proyecto_id']; ?>
        <article class="pe-item is-<?= e($est) ?>">
          <p class="pe-item__t"><?= e($it['texto']) ?></p>
          <div class="pe-item__meta">
            <?php if ($resp && isset($miembros[$resp])): ?><span class="pe-quien"><?= UI::avatar($miembros[$resp], 22) ?><?= e($corto($resp)) ?></span><?php endif; ?>
            <?php if ($pid && isset($proyectos[$pid])): ?><span class="eq-chip" style="--pc:<?= e(ProyectoRepo::colorBase($proyectos[$pid])) ?>"><?= e((string)$proyectos[$pid]['nombre']) ?></span><?php endif; ?>
          </div>
          <?php if ($it['enlace']): ?>
          <a class="pe-enlace" href="<?= e($it['enlace']['url']) ?>" title="<?= e($it['enlace']['titulo']) ?>"><?= UI::iconoDS('enlace', 14) ?><b><?= e($it['enlace']['cod']) ?></b><span>En el panel · <?= e(mb_strtolower($it['enlace']['estado'])) ?></span></a>
          <?php else: ?>
          <span class="pe-noesta"><?= UI::iconoDS('alerta', 14) ?> No está en el panel</span>
          <?php endif; ?>
          <?php if (trim((string)$it['nota']) !== ''): ?><small class="pe-item__nota"><?= e($it['nota']) ?></small><?php endif; ?>
          <footer class="pe-item__pie">
            <?= $chipEstado($est) ?>
            <span class="pe-item__acc">
              <?php if ($it['tipo'] === 'nuevo'): ?>
              <?= $formAccion('plan_item_requerimiento', $it['id'], '<button class="mc-iconbtn mc-iconbtn--sm pe-ac--cian" aria-label="Pasarlo al panel como requerimiento" data-ds-tip="Pasarlo al panel como requerimiento">' . UI::iconoDS('requerimiento', 16) . '</button>') ?>
              <?php endif; ?>
              <?php if (!$it['hechoPanel']): ?>
              <?= $est === 'hecho'
                  ? $formAccion('plan_item_estado', $it['id'], '<button class="mc-iconbtn mc-iconbtn--sm mc-iconbtn--primary" aria-label="Volver a pendiente" data-ds-tip="Volver a pendiente">' . UI::iconoDS('reintentar', 16) . '</button>', '<input type="hidden" name="estado" value="pendiente">')
                  : $formAccion('plan_item_estado', $it['id'], '<button class="mc-iconbtn mc-iconbtn--sm mc-iconbtn--success" aria-label="Marcar hecho" data-ds-tip="Marcar hecho">' . UI::iconoDS('check', 16) . '</button>', '<input type="hidden" name="estado" value="hecho">') ?>
              <?php if ($est !== 'no'): ?>
              <?= $formAccion('plan_item_estado', $it['id'], '<button class="mc-iconbtn mc-iconbtn--sm pe-ac--naranja" aria-label="No se hizo" data-ds-tip="No se hizo">' . UI::iconoDS('cerrar', 16) . '</button>', '<input type="hidden" name="estado" value="no">') ?>
              <?php endif; ?>
              <?php endif; ?>
              <button type="button" class="mc-iconbtn mc-iconbtn--sm mc-iconbtn--primary" aria-label="Editar" data-ds-tip="Editar" data-pe-editar="<?= e($datosItem($it)) ?>"><?= UI::iconoDS('editar', 16) ?></button>
              <?= $formAccion('plan_item_quitar', $it['id'], '<button class="mc-iconbtn mc-iconbtn--sm mc-iconbtn--danger" aria-label="Quitar" data-ds-tip="Quitar">' . UI::iconoDS('eliminar', 16) . '</button>', '',
                    ' data-confirmar="Se quita «' . e(mb_substr($it['texto'], 0, 80)) . '» de la semana. Lo que tenga en el panel no se toca." data-confirmar-titulo="¿Quitar este pendiente?" data-confirmar-ok="Sí, quitar"') ?>
            </span>
          </footer>
        </article>
        <?php endforeach; ?>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </section>

  <?php $historial = array_values(array_filter(PlanEstrategico::semanas(), fn($s) => $s['semana'] !== $lunes)); ?>
  <section class="mc-card pe-hist" aria-labelledby="pe-hist-t">
    <h2 class="pe-h2" id="pe-hist-t"><span class="mc-tile mc-tile--naranja" aria-hidden="true"><?= UI::iconoDS('reloj', 18) ?></span> Historial de semanas</h2>
    <?php if ($historial): ?>
    <ul class="pe-hist__lista">
      <?php foreach (array_slice($historial, 0, 26) as $s):
          $its = array_map(fn($it) => PlanEstrategico::vivo($it, $tareasM, $reqsM, $proyectos), (array)$s['items']);
          $h = count(array_filter($its, fn($it) => $it['estadoVivo'] === 'hecho'));
          $no = count(array_filter($its, fn($it) => $it['estadoVivo'] === 'no'));
          $tot = count($its);
          $pct = $tot ? (int)round($h * 100 / $tot) : 0; ?>
      <li><a class="pe-hist__fila" href="planificacion.php?semana=<?= e((string)$s['semana']) ?>">
        <span class="pf-avance" style="--pc:#16A34A;--v:<?= $pct ?>"><b><?= $pct ?>%</b></span>
        <span class="pe-hist__txt"><b>Semana del <?= e(PlanEstrategico::rango((string)$s['semana'])) ?></b>
          <small><?= $tot ?> <?= $tot === 1 ? 'pendiente' : 'pendientes' ?> · <?= $h ?> <?= $h === 1 ? 'hecho' : 'hechos' ?><?= $no ? ' · ' . $no . ' no se ' . ($no === 1 ? 'hizo' : 'hicieron') : '' ?></small></span>
        <?= UI::iconoDS('chevron-der', 18) ?></a></li>
      <?php endforeach; ?>
    </ul>
    <?php else: ?>
    <p class="pe-dia__vacio">Cuando pasen semanas con su planificación, aquí queda cómo le fue a cada una.</p>
    <?php endif; ?>
  </section>
</div>

<?php
$opPersonas = [];
foreach ($miembros as $m) if (!MiembroRepo::deBaja($m)) $opPersonas[(string)(int)$m['id']] = (string)$m['nombre'];
asort($opPersonas, SORT_NATURAL | SORT_FLAG_CASE);
$opProy = [];
foreach ($proyectos as $p) if (($p['estado'] ?? 'activo') !== 'completado') $opProy[(string)(int)$p['id']] = (string)$p['nombre'];
asort($opProy, SORT_NATURAL | SORT_FLAG_CASE);
?>
<dialog class="ds-modal pe-dlg" id="dlg-pe-item" aria-labelledby="dlg-pe-item-t">
  <form method="post" action="actions.php" class="ds">
    <input type="hidden" name="accion" value="plan_item_guardar">
    <input type="hidden" name="semana" value="<?= e($lunes) ?>">
    <input type="hidden" name="item" value="">
    <header class="ds-modal__head">
      <span class="mc-tile mc-tile--sm mc-tile--azul"><?= UI::iconoDS('agenda', 18) ?></span>
      <div><h2 class="ds-modal__title" id="dlg-pe-item-t" data-pe-item-t>Agregar pendiente</h2>
        <p class="ds-modal__sub">Semana del <?= e(PlanEstrategico::rango($lunes)) ?>.</p></div>
      <button type="button" class="mc-iconbtn mc-iconbtn--sm" data-cerrar-dlg aria-label="Cerrar"><?= UI::iconoDS('cerrar', 18) ?></button>
    </header>
    <div class="ds-modal__body">
      <label class="campo"><span>Qué hay que hacer</span>
        <textarea class="input-meca" name="texto" rows="2" required maxlength="300" placeholder="Ej. Revisar con Jaione el avance del módulo de matrícula"></textarea></label>
      <div class="ds-modal__fila">
        <label class="campo"><span>Responsable</span><?= UI::selectDS('responsable', $opPersonas, '', ['tam' => 'md', 'buscar' => true, 'vacio' => 'Sin responsable', 'aria' => 'Responsable']) ?></label>
        <label class="campo"><span>Día</span><?= UI::selectDS('dia', $dias, '', ['tam' => 'md', 'vacio' => 'Sin día', 'aria' => 'Día']) ?></label>
      </div>
      <div class="ds-modal__fila">
        <label class="campo"><span>Proyecto <small class="ds-opcional">(opcional)</small></span><?= UI::selectDS('proyecto_id', $opProy, '', ['tam' => 'md', 'buscar' => count($opProy) > 8, 'vacio' => 'Ninguno', 'aria' => 'Proyecto']) ?></label>
        <label class="campo"><span>Está en el panel como <small class="ds-opcional">(opcional)</small></span>
          <input class="input-meca" name="enlace" maxlength="12" placeholder="#123 (tarea) o R45 (requerimiento)" autocomplete="off"></label>
      </div>
      <label class="campo"><span>Nota <small class="ds-opcional">(opcional)</small></span>
        <textarea class="input-meca" name="nota" rows="2" maxlength="500" placeholder="Ej. Se acordó revisarlo el jueves con el PO"></textarea></label>
    </div>
    <footer class="ds-modal__foot">
      <button type="button" class="mc-btn mc-btn--ghost mc-btn--md" data-cerrar-dlg><span class="mc-btn__label">Cancelar</span></button>
      <button class="mc-btn mc-btn--primary mc-btn--md"><?= UI::iconoDS('check', 18) ?><span class="mc-btn__label">Guardar</span></button>
    </footer>
  </form>
</dialog>

<dialog class="ds-modal pe-dlg" id="dlg-pe-ia" aria-labelledby="dlg-pe-ia-t">
  <form method="post" action="actions.php" class="ds" data-pe-ia-form>
    <input type="hidden" name="accion" value="plan_ia">
    <input type="hidden" name="semana" value="<?= e($lunes) ?>">
    <header class="ds-modal__head">
      <span class="mc-tile mc-tile--sm mc-tile--azul"><?= UI::iconoDS('ia', 18) ?></span>
      <div><h2 class="ds-modal__title" id="dlg-pe-ia-t">Armar la semana con la IA</h2>
        <p class="ds-modal__sub">Lee lo que se habló, arma los pendientes y los cruza con las tareas y los requerimientos abiertos del panel.</p></div>
      <button type="button" class="mc-iconbtn mc-iconbtn--sm" data-cerrar-dlg aria-label="Cerrar"><?= UI::iconoDS('cerrar', 18) ?></button>
    </header>
    <div class="ds-modal__body">
      <div class="campo"><span>¿De dónde lo lee?</span>
        <div class="pe-fuentes" role="radiogroup" aria-label="De dónde lo lee">
          <label class="pe-fuente<?= $reunion ? '' : ' is-off' ?>"><input type="radio" name="fuente" value="transcripcion" class="mc-sr-only"<?= $reunion ? '' : ' disabled' ?>>
            <?= UI::iconoDS('reuniones', 20) ?><b>La transcripción de la reunión</b><small><?= $reunion ? 'La que guarda Zoom al terminar.' : 'Esta semana todavía no tiene su reunión.' ?></small></label>
          <label class="pe-fuente"><input type="radio" name="fuente" value="notas" class="mc-sr-only" checked>
            <?= UI::iconoDS('notas', 20) ?><b>Notas o una transcripción pegada</b><small>De Teams, del celular o lo que anotaron.</small></label>
        </div>
      </div>
      <label class="campo" data-pe-notas><span>Las notas de la reunión</span>
        <textarea class="input-meca pe-notas" name="notas" rows="8" maxlength="60000" placeholder="Pega aquí la transcripción o lo que se habló: qué se revisa, quién lo hace y cuándo."></textarea></label>
      <label class="campo"><span>¿Algo más que deba saber? <small class="ds-opcional">(opcional)</small></span>
        <input class="input-meca" name="extra" maxlength="600" placeholder="Ej. El jueves es feriado; lo de UBE va primero"></label>
      <?php if (array_filter($semana['items'], fn($it) => ($it['origen'] ?? '') === 'ia')): ?>
      <?= UI::checkDS('reemplazar', false, 'Rehacer lo que armó la IA antes', 'Quita sus pendientes que siguen sin marcar; lo agregado a mano y lo ya marcado se queda.') ?>
      <?php endif; ?>
    </div>
    <footer class="ds-modal__foot">
      <button type="button" class="mc-btn mc-btn--ghost mc-btn--md" data-cerrar-dlg><span class="mc-btn__label">Cancelar</span></button>
      <button class="mc-btn mc-btn--primary mc-btn--md" data-pe-ia-ok><?= UI::iconoDS('ia', 18) ?><span class="mc-btn__label">Armar con la IA</span></button>
    </footer>
  </form>
</dialog>
<script src="<?= asset('assets/planificacion.js') ?>" defer></script>
<?php UI::fin(); ?>
