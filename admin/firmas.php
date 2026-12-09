<?php
/**
 * Firma de documentos: la lista. Arriba lo que te toca firmar; después lo que
 * creaste y todo en lo que participas (el administrador ve todos). Cada fila
 * abre el documento (firma.php). «Nuevo documento» y «Mi firma» se hacen en
 * su modal. La lógica está en lib/firmas/Firmas.php.
 */
require_once __DIR__ . '/lib/core/bootstrap.php';
require_once __DIR__ . '/lib/firmas/firmas_ui.php';
require_once __DIR__ . '/lib/firmas/InformeSemanal.php';

$yo = Auth::usuario();
if (!$yo) redirigir('login.php', 'Tu sesión expiró. Entra de nuevo.', 'error');
$uid = (int)$yo['id'];
$mapa = (new MiembroRepo())->mapa();

$docs = array_values(array_filter(Firmas::todos(), fn($d) => Firmas::puedeVer($d, $yo)));
usort($docs, fn($a, $b) => strcmp((string)($b['actualizado'] ?? $b['creado'] ?? ''), (string)($a['actualizado'] ?? $a['creado'] ?? '')) ?: (int)$b['id'] <=> (int)$a['id']);

// Informe semanal: si te toca hacerlo y todavía no está el de esta semana, se puede generar ya
$confInf = InformeSemanal::conf();
$semInf = InformeSemanal::semana();
$hagoInforme = in_array($uid, $confInf['personas'], true);
$miInforme = $hagoInforme ? InformeSemanal::deLaSemana($uid, $semInf['clave']) : null;
// Mis informes semanales: los que el Hub me armó, del más nuevo al más viejo
$misInformes = array_values(array_filter(Firmas::todos(), fn($d) => ($d['tipo'] ?? '') === 'informe' && (int)($d['persona'] ?? 0) === $uid));
usort($misInformes, fn($a, $b) => strcmp((string)($b['semana'] ?? ''), (string)($a['semana'] ?? '')) ?: (int)$b['id'] <=> (int)$a['id']);

$tabs = [
    'turno'    => ['Te toca firmar', 'firma', array_values(array_filter($docs, fn($d) => Firmas::esMiTurno($d, $uid)))],
    'creados'  => ['Creados por ti', 'enviar', array_values(array_filter($docs, fn($d) => (int)($d['creado_por'] ?? 0) === $uid))],
    'todos'    => [Auth::esAdmin() ? 'Todos' : 'Donde participas', 'documento', $docs],
];
if ($hagoInforme || $misInformes) $tabs['informes'] = ['Mis informes mensuales', 'reportes', $misInformes];
$pedida = (string)($_GET['tab'] ?? '');
$activa = isset($tabs[$pedida]) ? $pedida : ($tabs['turno'][2] ? 'turno' : ($tabs['creados'][2] ? 'creados' : 'todos'));

$nuevoBtn = '<button type="button" class="mc-btn mc-btn--primary mc-btn--md" data-fd-abrir="dlg-doc-nuevo">' . UI::iconoDS('mas', 18) . '<span class="mc-btn__label">Nuevo documento</span></button>';

/** Una fila de la lista. En el celular se vuelve tarjeta (assets/firmas.css). */
/** Las fotos de los firmantes, con un anillo de color según cómo va cada uno. */
$avatares = function (array $d) use ($mapa): string {
    $avs = '';
    foreach ($d['firmantes'] ?? [] as $k => $f) {
        [$txt] = FirmasUI::estadoFirmante($d, (int)$k);
        $cls = match (true) {
            ($f['estado'] ?? '') === 'firmado'   => ' is-ok',
            ($f['estado'] ?? '') === 'rechazado' => ' is-no',
            Firmas::turno($d) === (int)$k        => ' is-turno',
            default                              => '',
        };
        $m = $mapa[(int)$f['uid']] ?? null;
        $avs .= '<span class="fd-av' . $cls . '" title="' . e($f['rol'] . ': ' . ($m['nombre'] ?? '—') . ' · ' . $txt) . '">' . UI::avatar($m, 28) . '</span>';
    }
    return '<div class="fd-avs" aria-label="Firmantes">' . $avs . '</div>';
};
$fila = function (array $d, int $i) use ($avatares, $uid): string {
    $url = 'firma.php?id=' . (int)$d['id'];
    $mio = Firmas::esMiTurno($d, $uid);
    $actual = (string)($d['actualizado'] ?? $d['creado'] ?? '');
    $pags = (int)($d['paginas'] ?? 0);
    $gente = array_unique(array_filter(array_merge([(int)($d['creado_por'] ?? 0), (int)($d['persona'] ?? 0)], array_map(fn($f) => (int)$f['uid'], $d['firmantes'] ?? []))));
    $nombres = implode(' ', array_map(fn($u) => Firmas::nombre($u), $gente));
    return '<tr class="mc-table__row-in is-clickable' . ($mio ? ' fd-es-mio' : '') . '" style="--i:' . $i . '" tabindex="0" data-href="' . e($url) . '"'
        . ' data-personas=" ' . implode(' ', $gente) . ' " data-buscar="' . e(mb_strtolower($d['titulo'] . ' ' . ($d['archivo'] ?? '') . ' ' . $nombres)) . '">'
        . '<td class="fd-c-doc"><div class="mc-table__cell fd-doc">'
        . '<span class="mc-tile mc-tile--sm mc-tile--' . ($mio ? 'naranja' : 'petroleo') . '">' . UI::iconoDS($mio ? 'firma' : 'documento', 18) . '</span>'
        . '<span class="fd-doc__txt"><a class="fd-doc__tit" href="' . e($url) . '" title="' . e($d['titulo']) . '">' . e($d['titulo']) . '</a>'
        . '<small class="fd-doc__sub" title="' . e((string)($d['archivo'] ?? '')) . '">' . e((string)($d['archivo'] ?? '')) . ($pags ? ' · ' . $pags . ($pags === 1 ? ' página' : ' páginas') : '') . '</small></span></div></td>'
        . '<td class="fd-c-estado">' . FirmasUI::estado($d) . '</td>'
        . '<td class="fd-c-firm">' . $avatares($d) . '</td>'
        . '<td class="fd-c-fecha"><span title="Actualizado: ' . e(Firmas::fecha($actual)) . '">' . e(Firmas::fecha($actual, false)) . '</span></td>'
        . '<td class="mc-table__actions-c fd-c-acc"><a class="mc-iconbtn mc-iconbtn--sm mc-iconbtn--ghost" href="' . e($url) . '" aria-label="Ver el documento «' . e($d['titulo']) . '»" data-ds-tip="Ver documento">' . UI::iconoDS('ver-documento', 20) . '</a></td>'
        . '</tr>';
};
// Igual que una fila, pero con casilla para la firma masiva (pestaña «Te toca firmar»)
$filaTurno = function (array $d, int $i, bool $puede) use ($avatares, $uid): string {
    $url = 'firma.php?id=' . (int)$d['id'];
    $pags = (int)($d['paginas'] ?? 0);
    $esInf = ($d['tipo'] ?? '') === 'informe';
    return '<tr class="mc-table__row-in fd-es-mio" style="--i:' . $i . '">'
        . '<td class="fd-c-sel">' . ($puede ? '<label class="fd-check" title="Seleccionar para firmar"><input type="checkbox" name="sel[]" value="' . (int)$d['id'] . '" data-fd-sel><span aria-hidden="true"></span><span class="mc-sr-only">Firmar «' . e($d['titulo']) . '»</span></label>' : '') . '</td>'
        . '<td class="fd-c-doc"><div class="mc-table__cell fd-doc">'
        . '<span class="mc-tile mc-tile--sm mc-tile--naranja">' . UI::iconoDS($esInf ? 'reportes' : 'firma', 18) . '</span>'
        . '<span class="fd-doc__txt"><a class="fd-doc__tit" href="' . e($url) . '" title="' . e($d['titulo']) . '">' . e($d['titulo']) . '</a>'
        . '<small class="fd-doc__sub">' . e((string)($d['archivo'] ?? '')) . ($pags ? ' · ' . $pags . ($pags === 1 ? ' página' : ' páginas') : '') . '</small></span></div></td>'
        . '<td class="fd-c-estado">' . FirmasUI::estado($d) . '</td>'
        . '<td class="fd-c-firm">' . $avatares($d) . '</td>'
        . '<td class="mc-table__actions-c fd-c-acc"><a class="mc-iconbtn mc-iconbtn--sm mc-iconbtn--ghost" href="' . e($url) . '" aria-label="Abrir «' . e($d['titulo']) . '»" data-ds-tip="Abrir y firmar">' . UI::iconoDS('firma', 20) . '</a></td>'
        . '</tr>';
};

/**
 * Una fila de «Mis informes semanales»: la semana, cómo va la firma, las
 * cifras que salieron en el informe y quiénes lo firman.
 */
$filaInforme = function (array $d, int $i) use ($avatares, $semInf): string {
    $url = 'firma.php?id=' . (int)$d['id'];
    $c = (array)($d['contenido'] ?? []);
    $k = (array)($c['kpi'] ?? []);
    // Clave mensual «2026-11»; los informes viejos (semanales «2026-W48») caen a su fecha de creación
    $clv = (string)($d['semana'] ?? '');
    $t = preg_match('/^\d{4}-\d{2}$/', $clv) ? strtotime($clv . '-01') : 0;
    $sem = InformeSemanal::semana($t ?: strtotime((string)($d['creado'] ?? 'now')));
    $esta = ($d['semana'] ?? '') === $semInf['clave'];
    $num = fn(string $q) => isset($k[$q]) ? number_format((int)$k[$q], 0, ',', '.') : '—';
    $reu = !empty($k['reu_conv']) ? (int)$k['reu_asis'] . ' de ' . (int)$k['reu_conv'] : '—';
    $firmado = ($d['estado'] ?? '') === 'firmado';
    $pdf = 'firma_archivo.php?doc=' . (int)$d['id'] . '&pdf=' . ($firmado ? 'firmado' : 'original') . '&bajar=1';
    $sub = ($esta ? 'Esta semana · ' : '') . (string)($c['codigo'] ?? '');
    return '<tr class="mc-table__row-in is-clickable" style="--i:' . $i . '" tabindex="0" data-href="' . e($url) . '">'
        . '<td class="fi-c-sem"><div class="mc-table__cell fd-doc">'
        . '<span class="mc-tile mc-tile--sm mc-tile--' . ($esta ? 'azul' : 'petroleo') . '">' . UI::iconoDS('reportes', 18) . '</span>'
        . '<span class="fd-doc__txt"><a class="fd-doc__tit" href="' . e($url) . '" title="Semana ' . e($sem['texto']) . '">' . e($sem['corto']) . '</a>'
        . '<small class="fd-doc__sub">' . e(trim($sub, ' ·')) . '</small></span></div></td>'
        . '<td class="fi-c-estado">' . FirmasUI::estado($d) . '</td>'
        . '<td class="fi-c-num" data-label="Commits">' . $num('commits') . '</td>'
        . '<td class="fi-c-num" data-label="Tareas">' . $num('tareas') . '</td>'
        . '<td class="fi-c-num" data-label="Requerimientos">' . $num('reqs') . '</td>'
        . '<td class="fi-c-num" data-label="Reuniones"' . ($reu !== '—' ? ' title="Entraste a ' . e($reu) . ' reuniones"' : '') . '>' . $reu . '</td>'
        . '<td class="fi-c-firm">' . $avatares($d) . '</td>'
        . '<td class="mc-table__actions-c fi-c-acc"><div class="mc-table__actions">'
        . '<a class="mc-iconbtn mc-iconbtn--sm mc-iconbtn--ghost" href="' . e($pdf) . '" aria-label="Descargar el PDF del informe" data-ds-tip="Descargar PDF">' . UI::icono('adj-pdf', 'fd-ico-pdf') . '</a>'
        . '<a class="mc-iconbtn mc-iconbtn--sm mc-iconbtn--ghost" href="' . e($url) . '" aria-label="Ver el informe de la semana ' . e($sem['texto']) . '" data-ds-tip="Ver documento">' . UI::iconoDS('ver-documento', 20) . '</a>'
        . '</div></td></tr>';
};
/** El botón que arma ya el informe de esta semana (tarda unos segundos: lee los repositorios). */
$generarBtn = '<form method="post" action="actions.php" data-fd-espera="Armando tu informe…"><input type="hidden" name="accion" value="informe_generar_mio">'
    . '<button class="mc-btn mc-btn--secondary mc-btn--sm">' . UI::iconoDS('reportes', 16) . '<span class="mc-btn__label">Generarlo ahora</span></button></form>';
$cuandoInf = 'Se arma solo el día ' . $confInf['dia_mes'] . ' de cada mes a las ' . $confInf['hora'] . ($confInf['activo'] ? '' : ' (cuando se active)');
$primerInf = InformeSemanal::primerInforme();
if ($primerInf) {
    $cuandoInf = 'Tu primer informe se arma solo el ' . $primerInf[1] . ' a las ' . $confInf['hora'] . ' y junta la semana ' . $primerInf[0]['texto'];
    $generarBtn = '';
}

UI::inicio('Firmas', 'firmas');
UI::cabecera(
    'Firma de <span class="text-secondary">documentos</span>',
    'Sube un PDF, elige quién firma y en qué orden. A cada uno le llega el aviso cuando le toca y, al final, queda el PDF con la hoja «Firmas de responsabilidad».',
    '<div class="fd-cab-acc">'
    . (Auth::esAdmin() ? '<a class="mc-iconbtn mc-iconbtn--tinte" href="firmas_param.php" aria-label="Parámetros de firmas: coordinaciones, cargos e informes" data-ds-tip="Parámetros">' . UI::iconoDS('configuracion', 20) . '</a>' : '')
    . '<button type="button" class="mc-iconbtn mc-iconbtn--tinte" data-fd-abrir="dlg-mi-firma" aria-label="Mi firma" data-ds-tip="Mi firma">' . UI::iconoDS('firma', 20) . '</button>'
    . '<button type="button" class="mc-iconbtn mc-iconbtn--tinte" data-fd-abrir="dlg-doc-nuevo" aria-label="Nuevo documento" data-ds-tip="Nuevo documento">' . UI::iconoDS('mas', 20) . '</button></div>'
);
?>
<div class="ds fd-pagina">
  <?php if (!Firmas::tieneFirma($uid) && !Firmas::certGuardado($uid)): ?>
  <div class="mc-alert mc-alert--tip fd-sinfirma" role="status"><?= UI::iconoDS('firma', 20, 'mc-alert__icon') ?>
    <div class="mc-alert__content"><p class="mc-alert__title">Todavía no guardas tu firma</p>
      <p class="mc-alert__desc">La necesitas para firmar los documentos que te lleguen: tu firma gráfica (dibujada o una foto) o tu firma electrónica (.p12).</p></div>
    <button type="button" class="mc-btn mc-btn--secondary mc-btn--sm" data-fd-abrir="dlg-mi-firma"><span class="mc-btn__label">Guardar mi firma</span></button>
  </div>
  <?php endif; ?>

  <?php if ($miInforme && ($miInforme['estado'] ?? '') === 'borrador'): ?>
  <div class="mc-alert mc-alert--info fd-sinfirma" role="status"><?= UI::iconoDS('reportes', 20, 'mc-alert__icon') ?>
    <div class="mc-alert__content"><p class="mc-alert__title">Tu informe mensual está listo</p>
      <p class="mc-alert__desc">Revísalo, corrige lo que haga falta y fírmalo para que siga su camino.</p></div>
    <a class="mc-btn mc-btn--secondary mc-btn--sm" href="firma.php?id=<?= (int)$miInforme['id'] ?>"><span class="mc-btn__label">Abrirlo</span></a>
  </div>
  <?php endif; ?>

  <?php /* Las pestañas (assets/ds.js) abren la del #ancla: se pone la que eligió el servidor si no hay otra */ ?>
  <script>if (!location.hash) history.replaceState(null, '', location.pathname + location.search + '#<?= $activa ?>');</script>
  <div class="mc-tabs mc-tabs--line" role="tablist" aria-label="Documentos" data-ds-tabs-auto>
    <?php foreach ($tabs as $tid => [$etq, $ico, $lista]): $on = $tid === $activa; ?>
    <button type="button" class="mc-tab<?= $on ? ' is-active' : '' ?>" role="tab" id="tab-<?= $tid ?>" aria-selected="<?= $on ? 'true' : 'false' ?>"
            aria-controls="panel-<?= $tid ?>" data-tab="<?= $tid ?>"<?= $on ? '' : ' tabindex="-1"' ?>>
      <?= UI::iconoDS($ico, 18) ?><span class="mc-tab__label"><?= e($etq) ?></span><?php if ($lista): ?><span class="mc-tab__count"><?= count($lista) ?></span><?php endif; ?>
    </button>
    <?php endforeach; ?>
    <span class="mc-tabs__ink"></span>
  </div>

  <?php foreach ($tabs as $tid => [$etq, , $lista]): ?>
  <section class="ds-panel fd-panel" id="panel-<?= $tid ?>" role="tabpanel" aria-labelledby="tab-<?= $tid ?>" data-panel="<?= $tid ?>"<?= $tid === $activa ? '' : ' hidden' ?>>
    <?php if ($tid === 'informes'): ?>
      <?php if (!$lista): ?>
        <?= UI::vacioDS('reportes-vacio', 'Todavía no tienes informes mensuales', $primerInf ? $cuandoInf . '.' : $cuandoInf . ' con tus commits, tareas, requerimientos y reuniones de la semana. Si lo necesitas antes, genéralo ahora.', $hagoInforme ? $generarBtn : '') ?>
      <?php else: ?>
        <?php if ($hagoInforme && !$miInforme && !$primerInf): ?>
        <div class="mc-alert mc-alert--info fd-sinfirma fi-semana" role="status"><?= UI::iconoDS('reportes', 20, 'mc-alert__icon') ?>
          <div class="mc-alert__content"><p class="mc-alert__title">Tu informe de <?= e($semInf['mes'] ?? $semInf['texto']) ?></p>
            <p class="mc-alert__desc"><?= e($cuandoInf) ?>. Si lo necesitas antes, genéralo ahora con lo que registraste en el Hub.</p></div>
          <?= $generarBtn ?>
        </div>
        <?php endif; ?>
        <div class="mc-table fd-inf">
          <div class="mc-table__scroll">
            <table class="mc-table__table">
              <thead><tr><th>Mes</th><th>Estado</th><th class="fi-c-num">Commits</th><th class="fi-c-num">Tareas</th><th class="fi-c-num">Requerimientos</th><th class="fi-c-num">Reuniones</th><th>Firman</th><th class="mc-table__actions-h"><span class="mc-sr-only">Acciones</span></th></tr></thead>
              <tbody><?php foreach ($lista as $i => $d) echo $filaInforme($d, min($i, 12)); ?></tbody>
            </table>
          </div>
        </div>
      <?php endif; ?>
    <?php elseif ($tid === 'turno'): ?>
      <?php $puedeMasiva = Firmas::tieneFirma($uid); ?>
      <form method="post" action="actions.php" class="mc-table fd-tabla fd-masiva" id="f-turno" data-fd-masiva>
        <div class="fd-masiva__bar">
          <label class="fd-check fd-check--todos" title="Seleccionar todos"><input type="checkbox" data-fd-todos<?= $puedeMasiva ? '' : ' disabled' ?>><span aria-hidden="true"></span><span>Seleccionar todos</span></label>
          <?php if ($puedeMasiva): ?>
          <button type="button" class="mc-btn mc-btn--primary mc-btn--sm" data-fd-masiva-abrir disabled><?= UI::iconoDS('firma', 16) ?><span class="mc-btn__label">Firmar <span data-fd-masiva-n>0</span> seleccionados</span></button>
          <?php else: ?>
          <span class="fd-masiva__hint"><?= UI::iconoDS('info', 15) ?> Guarda tu firma gráfica en «Mi firma» para firmar varios a la vez.</span>
          <?php endif; ?>
        </div>
        <div class="mc-table__scroll">
          <table class="mc-table__table">
            <thead><tr><th class="fd-c-sel"><span class="mc-sr-only">Firmar</span></th><th>Documento</th><th>Estado</th><th>Firmantes</th><th class="mc-table__actions-h"><span class="mc-sr-only">Abrir</span></th></tr></thead>
            <tbody><?php foreach ($lista as $i => $d) echo $filaTurno($d, min($i, 12), $puedeMasiva); ?></tbody>
          </table>
        </div>
      </form>
    <?php elseif (!$lista): ?>
      <?= match ($tid) {
          'turno'   => UI::vacioDS('nexo:descansando', 'Nada por firmar', 'Cuando te toque firmar un documento, aparece aquí y te llega el aviso en la campana y por correo.'),
          'creados' => UI::vacioDS('reportes-vacio', 'Todavía no creas documentos', 'Con «Nuevo documento» subes un PDF y eliges quién lo firma: Elaborado por, Revisado por, Aprobado por…', $nuevoBtn),
          default   => UI::vacioDS('reportes-vacio', 'Todavía no hay documentos', 'Los documentos que crees o que te toque firmar aparecen aquí con su estado.', $nuevoBtn),
      } ?>
    <?php else: ?>
    <div class="mc-table fd-tabla">
      <?php if (count($lista) > 3):
          // Las personas que aparecen en esta lista (quien lo creó, de quién es el informe y quién firma)
          $genteL = [];
          foreach ($lista as $dL) foreach (array_merge([(int)($dL['creado_por'] ?? 0), (int)($dL['persona'] ?? 0)], array_map(fn($f) => (int)$f['uid'], $dL['firmantes'] ?? [])) as $uL) if ($uL > 0) $genteL[$uL] = Firmas::nombre($uL);
          asort($genteL, SORT_LOCALE_STRING); ?>
      <div class="mc-table__toolbar fd-filtros">
        <label class="mc-table__search"><?= UI::iconoDS('buscar', 18) ?>
          <input type="search" placeholder="Buscar por título, archivo o persona" aria-label="Buscar documentos" data-fd-buscar></label>
        <?= UI::selectDS('', ['' => 'Todas las personas'] + array_map('strval', $genteL), '', ['tam' => 'md', 'buscar' => true, 'aria' => 'Filtrar por persona', 'attrs' => 'data-fd-persona']) ?>
      </div>
      <?php endif; ?>
      <div class="mc-table__scroll">
        <table class="mc-table__table">
          <thead><tr><th>Documento</th><th>Estado</th><th>Firmantes</th><th>Actualizado</th><th class="mc-table__actions-h"><span class="mc-sr-only">Abrir</span></th></tr></thead>
          <tbody>
            <?php foreach ($lista as $i => $d) echo $fila($d, min($i, 12)); ?>
            <tr class="fd-sin-resultados" hidden><td colspan="5"><?= UI::vacioDS('sin-resultados-cursos', 'Nada con esa búsqueda', 'Prueba con otra palabra o con otra persona.', '', 'sm', false) ?></td></tr>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
  </section>
  <?php endforeach; ?>
</div>

<?= FirmasUI::modalDocumento(null, $yo) ?>
<?= FirmasUI::modalMiFirma($yo, 'firmas.php') ?>

<?php // Firma masiva: confirmar una vez y firmar todos los seleccionados con la firma gráfica ?>
<dialog class="ds-modal fd-dlg" id="dlg-fd-masiva" aria-labelledby="dlg-fd-masiva-t">
  <form method="post" action="actions.php" class="ds">
    <input type="hidden" name="accion" value="firma_masiva">
    <input type="hidden" name="ids" value="" data-fd-masiva-ids>
    <header class="ds-modal__head">
      <span class="mc-tile mc-tile--sm mc-tile--naranja"><?= UI::iconoDS('firma', 18) ?></span>
      <div><h2 class="ds-modal__title" id="dlg-fd-masiva-t">Firmar varios documentos</h2>
        <p class="ds-modal__sub">Vas a firmar <b data-fd-masiva-n>0</b> documento(s) con tu firma gráfica, en una sola vez.</p></div>
      <button type="button" class="mc-iconbtn mc-iconbtn--sm" data-cerrar-dlg aria-label="Cerrar"><?= UI::iconoDS('cerrar', 18) ?></button>
    </header>
    <div class="ds-modal__body">
      <p class="fd-masiva__lista" data-fd-masiva-nombres></p>
      <?php if (!empty($yo['pass_hash'])): ?>
      <label class="campo"><span>Confirma con tu contraseña</span>
        <input class="input-meca" type="password" name="clave" autocomplete="current-password" required placeholder="Tu contraseña del panel"></label>
      <?php else: ?>
      <?= UI::checkDS('confirmo', false, 'Confirmo que firmo estos documentos', 'Tu firma gráfica queda en cada uno, como responsable.') ?>
      <?php endif; ?>
      <p class="fd-masiva__nota"><?= UI::iconoDS('info', 15) ?> Solo se firman los que están en tu turno. Si alguno no se puede (te falta tu firma o ya no es tu turno), se salta y te lo decimos.</p>
    </div>
    <footer class="ds-modal__foot">
      <button type="button" class="mc-btn mc-btn--ghost mc-btn--md" data-cerrar-dlg><span class="mc-btn__label">Cancelar</span></button>
      <button class="mc-btn mc-btn--primary mc-btn--md"><?= UI::iconoDS('firma', 18) ?><span class="mc-btn__label">Firmar seleccionados</span></button>
    </footer>
  </form>
</dialog>
<script>
(() => {
  const form = document.getElementById('f-turno');
  if (!form) return;
  const dlg = document.getElementById('dlg-fd-masiva');
  const btn = form.querySelector('[data-fd-masiva-abrir]');
  const nSpan = form.querySelector('[data-fd-masiva-n]');
  const todos = form.querySelector('[data-fd-todos]');
  const seleccion = () => [...form.querySelectorAll('[data-fd-sel]:checked')];
  const refrescar = () => { const n = seleccion().length; if (nSpan) nSpan.textContent = n; if (btn) btn.disabled = n === 0; };
  form.addEventListener('change', (e) => {
    if (e.target.matches('[data-fd-todos]')) form.querySelectorAll('[data-fd-sel]').forEach((c) => { c.checked = e.target.checked; });
    refrescar();
  });
  if (btn && dlg) btn.addEventListener('click', () => {
    const ids = seleccion().map((c) => c.value);
    if (!ids.length) return;
    dlg.querySelector('[data-fd-masiva-ids]').value = ids.join(',');
    dlg.querySelectorAll('[data-fd-masiva-n]').forEach((x) => { x.textContent = ids.length; });
    const nombres = seleccion().map((c) => c.closest('tr')?.querySelector('.fd-doc__tit')?.textContent?.trim()).filter(Boolean);
    const cont = dlg.querySelector('[data-fd-masiva-nombres]');
    if (cont) cont.textContent = nombres.slice(0, 8).join(' · ') + (nombres.length > 8 ? ` y ${nombres.length - 8} más` : '');
    dlg.showModal();
  });
  refrescar();
})();
</script>
<script src="<?= asset('assets/firmas.js') ?>" defer></script>
<?php UI::fin(); ?>
