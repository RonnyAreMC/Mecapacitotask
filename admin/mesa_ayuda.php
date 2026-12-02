<?php
/**
 * Mesa de ayuda (lib/support/MesaAyuda.php): quién atiende ahora cada sala de
 * Teams (una fila por sala, con íconos y horas), el cronograma en dos vistas
 * (el calendario del mes de cada responsable, con un color por sala, y las
 * semanas con todo el equipo) y los responsables con su cuenta.
 * La ven los responsables, la coordinación y el administrador; la
 * coordinación y el administrador cambian las salas, las cuentas, la clave y
 * quién cubre cada turno, siempre en un modal.
 */
require_once __DIR__ . '/lib/core/bootstrap.php';
Auth::requiereLogin();
require_once __DIR__ . '/lib/support/MesaAyuda.php';
if (!MesaAyuda::puedeVer()) redirigir('index.php', 'La mesa de ayuda la ven sus responsables y la coordinación.', 'error');

$c       = MesaAyuda::conf();
$turnos  = MesaAyuda::turnos();
$ahora   = time();
$hoy     = date('Y-m-d', $ahora);
$yo      = verComo() ?: Auth::usuario();
$miN     = MesaAyuda::numeroDe((int)$yo['id']);
$editar  = MesaAyuda::puedeEditar() && !verComo();
$mapa    = (new MiembroRepo())->mapa();
$resp    = [];   // n => [m, correo, nombre, corto]
foreach ($c['responsables'] as $n => $r) {
    $m = $mapa[(int)($r['miembro'] ?? 0)] ?? null;
    $nombre = $m ? (string)$m['nombre'] : 'Responsable ' . $n;
    $resp[(int)$n] = ['m' => $m, 'correo' => (string)($r['correo'] ?? ''), 'nombre' => $nombre, 'corto' => explode(' ', trim($nombre))[0]];
}
ksort($resp);
$respDe  = fn(int $n) => $resp[$n] ?? ['m' => null, 'correo' => '', 'nombre' => 'Responsable ' . $n, 'corto' => 'R' . $n];
$avatar  = fn(array $r, int $px) => UI::avatar($r['m'] ?? ['nombre' => $r['nombre']], $px);
$marca   = fn(string $est) => $est === 'pasado' ? UI::iconoDS('check', 14) : ($est === 'vivo' ? '<i class="ma-pulso"></i>' : '');
$icoSala = fn(string $sk) => $sk === 'docentes' ? 'instructor' : ($sk === 'estudiantes' ? 'curso' : 'soporte');
$salas   = $c['salas'];
$vivo    = MesaAyuda::enVivo($ahora);
$hm      = fn(int $s) => $s >= 86400 ? (int)round($s / 86400) . ' días' : ($s >= 3600 ? intdiv($s, 3600) . ' h' . ($s % 3600 >= 60 ? ' ' . intdiv($s % 3600, 60) . ' min' : '') : max(1, intdiv($s + 59, 60)) . ' min');
$dias3   = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
$meses3  = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
$corta   = fn(string $f) => (int)date('j', strtotime($f)) . ' ' . $meses3[(int)date('n', strtotime($f)) - 1];
// «Hoy», «Mañana» o «Vie 4 dic»
$diaCorto = fn(string $f) => $f === $hoy ? 'Hoy' : ($f === date('Y-m-d', strtotime('+1 day', $ahora)) ? 'Mañana' : ucfirst($dias3[(int)date('w', strtotime($f))]) . ' ' . $corta($f));

// Lo de cada responsable: sus turnos, cuántos por sala y cuántos ya pasaron
$porN = [];
$deN  = [];   // n => fecha => [turnos]
foreach ($turnos as $t) {
    $k = (int)$t['n'];
    $porN[$k]['total'] = ($porN[$k]['total'] ?? 0) + 1;
    $porN[$k][$t['sala']] = ($porN[$k][$t['sala']] ?? 0) + 1;
    if (MesaAyuda::estado($t, $ahora) === 'pasado') $porN[$k]['hechos'] = ($porN[$k]['hechos'] ?? 0) + 1;
    $deN[$k][$t['fecha']][] = $t;
}

// La franja que corre (para la cabecera)
$franja = $vivo ? reset($vivo) : null;
$proxAbre = null;
if (!$franja) foreach ($turnos as $t) if (MesaAyuda::ini($t) > $ahora) { $proxAbre = $t; break; }
$terminada = !$franja && !$proxAbre && $turnos;

// Los avisos que vienen: la coordinación ve todos; cada responsable, los suyos
$prox = [];
foreach ($turnos as $t) {
    if (!$editar && (int)$t['n'] !== $miN) continue;
    $cuandoAv = MesaAyuda::ini($t) - (int)$c['aviso_min'] * 60;
    if (MesaAyuda::ini($t) > $ahora && empty($t['aviso_min'])) $prox[max($cuandoAv, $ahora)][] = $t;
    $diaAv = strtotime(date('Y-m-d', strtotime($t['fecha'] . ' -1 day')) . ' ' . $c['aviso_hora']);
    if ($diaAv > $ahora && empty($t['aviso_dia'])) $prox[$diaAv]['dia'][] = $t;
    if (count($prox) > 8) break;
}
ksort($prox);
$prox = array_slice($prox, 0, 6, true);

$sub = trim(($c['cliente'] !== '' ? $c['cliente'] . ' · ' : '')
    . ($c['desde'] !== '' && $c['hasta'] !== '' ? (int)date('j', strtotime($c['desde'])) . '–' . $corta($c['hasta']) . ' · ' : '')
    . 'lun a vie · ' . $c['abre'] . '–' . $c['cierra']);
$tipAvisos = 'Avisos: el día anterior a las ' . $c['aviso_hora'] . ' y ' . (int)$c['aviso_min'] . ' min antes del turno';

UI::inicio('Mesa de ayuda', 'mesa-ayuda');
UI::cabecera('Mesa de ayuda', $sub);
?>
<link rel="stylesheet" href="<?= asset('assets/mesa.css') ?>">
<div class="ds ma-pagina" data-ma-ahora="<?= $ahora ?>">

  <!-- Ahora: una fila por sala -->
  <section class="mc-card ma-ahora" aria-label="Ahora">
    <header class="ma-ahora__cab" aria-live="polite">
      <?php if ($franja): $ini = MesaAyuda::ini($franja); $fin = MesaAyuda::fin($franja); ?>
      <span class="mc-status mc-status--success is-live"><span class="mc-status__dot"></span><span class="mc-status__content">En vivo</span></span>
      <span class="ma-ahora__franja" data-ds-tip="<?= e(MesaAyuda::TURNOS[$franja['turno']] ?? '') ?>"><?= UI::iconoDS($franja['turno'] === 'manana' ? 'sol' : 'reloj', 16) ?><b class="mc-num"><?= e($franja['inicio']) ?>–<?= e($franja['fin']) ?></b></span>
      <div class="ma-barra" data-ini="<?= $ini ?>" data-fin="<?= $fin ?>" data-ma-progreso>
        <span class="ma-barra__pista"><span class="ma-barra__lleno" style="width:<?= round(100 * ($ahora - $ini) / max(1, $fin - $ini)) ?>%"></span></span>
        <span class="ma-barra__txt mc-num" data-ma-quedan><?= e($hm($fin - $ahora)) ?></span>
      </div>
      <?php elseif ($proxAbre): ?>
      <span class="mc-status mc-status--neutral"><span class="mc-status__dot"></span><span class="mc-status__content">Cerrada</span></span>
      <span class="ma-ahora__franja"><?= UI::iconoDS('reloj', 16) ?>Abre <?= e(mb_strtolower($diaCorto($proxAbre['fecha']))) ?> <b class="mc-num"><?= e($proxAbre['inicio']) ?></b></span>
      <?php else: ?>
      <span class="mc-status mc-status--neutral"><span class="mc-status__dot"></span><span class="mc-status__content"><?= $terminada ? 'Terminada' : 'Sin turnos' ?></span></span>
      <?php endif; ?>
      <button type="button" class="mc-iconbtn mc-iconbtn--sm ma-ahora__avisos" data-abrir-dlg="dlg-avisos" aria-label="<?= e($tipAvisos) ?>" data-ds-tip="<?= e($tipAvisos) ?>"><?= UI::iconoDS('notificaciones', 18) ?></button>
    </header>

    <?php foreach ($salas as $sk => $s):
      $tv = $vivo[$sk] ?? null;
      $rv = $tv ? $respDe((int)$tv['n']) : null;
      $tono = MesaAyuda::tono($sk);
      $url = (string)($s['url'] ?? '');
      $deHoy = array_values(array_filter($turnos, fn($t) => $t['fecha'] === $hoy && $t['sala'] === $sk));
      $pend = array_filter($deHoy, fn($t) => MesaAyuda::ini($t) > $ahora);
      $sig = MesaAyuda::siguiente($sk, 0, $ahora);
      $chips = $deHoy;
      if (!$pend && $sig) $chips[] = $sig + ['_otro' => 1]; ?>
    <div class="ma-sf<?= $tv ? ' is-vivo' : '' ?>">
      <div class="ma-sf__sala">
        <span class="ma-sf__logo"><img src="<?= e(asset('assets/teams.svg')) ?>" alt="Teams" width="24" height="24"></span>
        <b class="ma-sf__nombre"><i class="ma-teams__tono ma-tono--<?= $tono ?>"></i><?= e($s['nombre'] ?? ucfirst($sk)) ?></b>
      </div>
      <div class="ma-sf__quien<?= $tv && (int)$tv['n'] === $miN ? ' is-mio' : '' ?>">
        <?php if ($rv): ?>
        <?= $avatar($rv, 32) ?>
        <b class="truncate" title="<?= e($rv['nombre']) ?>"><?= e($rv['nombre']) ?><?= (int)$tv['n'] === $miN ? ' (tú)' : '' ?></b>
        <span class="ma-sf__hasta mc-num" data-ds-tip="Hasta las <?= e($tv['fin']) ?><?= $tv['nota'] !== '' ? ' · ' . e($tv['nota']) : '' ?>"><?= UI::iconoDS('reloj', 14) ?><?= e($tv['fin']) ?></span>
        <?php else: ?>
        <span class="ma-sf__nadie"><?= UI::iconoDS('reloj', 16) ?></span><span class="ma-sf__libre">—</span>
        <?php endif; ?>
      </div>
      <div class="ma-sf__hoy">
        <?php foreach ($chips as $t): $rh = $respDe((int)$t['n']); $eh = MesaAyuda::estado($t, $ahora); ?>
        <span class="ma-slot ma-slot--chip is-<?= $eh ?><?= (int)$t['n'] === $miN ? ' is-mio' : '' ?>" data-ini="<?= MesaAyuda::ini($t) ?>" data-fin="<?= MesaAyuda::fin($t) ?>" data-estado="<?= $eh ?>"
              title="<?= e(($t['fecha'] !== $hoy ? $diaCorto($t['fecha']) . ' · ' : '') . $t['inicio'] . '–' . $t['fin'] . ' · ' . $rh['nombre']) ?>">
          <span class="ma-slot__hora mc-num"><?= !empty($t['_otro']) ? e($diaCorto($t['fecha'])) . ' ' : '' ?><?= e($t['inicio']) ?></span>
          <?= $avatar($rh, 20) ?><span class="ma-slot__nombre"><?= e($rh['corto']) ?></span>
          <span class="ma-slot__marca" aria-hidden="true"><?= $marca($eh) ?></span>
        </span>
        <?php endforeach; ?>
      </div>
      <div class="ma-sf__datos">
        <?php if (!empty($s['id'])): ?>
        <span class="ma-dato" data-ds-tip="ID de la reunión"><?= UI::iconoDS('reuniones', 14) ?><span class="mc-num"><?= e($s['id']) ?></span>
          <button type="button" class="mc-iconbtn mc-iconbtn--sm btn-copiar" data-copiar="<?= e(str_replace(' ', '', (string)$s['id'])) ?>" aria-label="Copiar el ID de la reunión"><?= UI::iconoDS('copiar', 14) ?></button></span>
        <?php endif; ?>
        <?php if (!empty($s['codigo'])): ?>
        <span class="ma-dato" data-ds-tip="Código de acceso"><?= UI::iconoDS('candado', 14) ?><span class="mc-num"><?= e($s['codigo']) ?></span>
          <button type="button" class="mc-iconbtn mc-iconbtn--sm btn-copiar" data-copiar="<?= e((string)$s['codigo']) ?>" aria-label="Copiar el código de acceso"><?= UI::iconoDS('copiar', 14) ?></button></span>
        <?php endif; ?>
      </div>
      <div class="ma-sf__acc">
        <?php if ($url !== ''): ?>
        <a class="mc-btn mc-btn--secondary mc-btn--sm ma-btn-teams" href="<?= e($url) ?>" target="_blank" rel="noopener" aria-label="Entrar a la sala de <?= e($s['nombre'] ?? $sk) ?> en Teams"><img src="<?= e(asset('assets/teams.svg')) ?>" alt="" width="18" height="18"><span class="mc-btn__label">Entrar</span></a>
        <?php endif; ?>
        <?php if ($editar): ?>
        <button type="button" class="mc-iconbtn mc-iconbtn--sm" data-abrir-dlg="dlg-sala-<?= e($sk) ?>" aria-label="Editar la sala de <?= e($s['nombre'] ?? $sk) ?>" data-ds-tip="Editar la sala"><?= UI::iconoDS('editar', 16) ?></button>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </section>

  <!-- El cronograma: el calendario de cada quien o las semanas con todo el equipo -->
  <section class="mc-card ma-cron" id="cronograma" data-ma-cron>
    <header class="mc-card__head ma-cron__head">
      <div class="mc-card__titles"><h2 class="mc-card__title">Cronograma</h2></div>
      <div class="mc-tabs mc-tabs--segmented mc-tabs--sm" role="group" aria-label="Vista">
        <button type="button" class="mc-tab is-active" data-ma-vista="cal" aria-pressed="true"><?= UI::iconoDS('agenda', 16) ?>Calendario</button>
        <button type="button" class="mc-tab" data-ma-vista="sem" aria-pressed="false"><?= UI::iconoDS('usuarios', 16) ?>Semanas</button>
      </div>
    </header>
    <div class="mc-card__body ma-cron__body">
      <?php if (!$turnos): ?>
      <div class="mc-empty mc-empty--sm"><span class="mc-empty__tile mc-tile mc-tile--petroleo"><?= UI::iconoDS('agenda', 22) ?></span>
        <p class="mc-empty__title">Todavía no hay turnos</p><p class="mc-empty__desc">Cuando la coordinación cargue el cronograma, aparece aquí.</p></div>
      <?php else: ?>

      <!-- Vista 1: el calendario del mes de una persona (la tuya, o la que elijas) -->
      <div class="ma-vista" data-ma-panel="cal">
        <?php
          $selN = $miN ?: (int)array_key_first($resp);
          $f0 = $turnos[0]['fecha'];
          $f1 = end($turnos)['fecha'];
          $lunes0 = date('Y-m-d', strtotime($f0 . ' -' . ((int)date('N', strtotime($f0)) - 1) . ' days'));
          $viernes1 = date('Y-m-d', strtotime($f1 . ' +' . max(0, 5 - (int)date('N', strtotime($f1))) . ' days'));
        ?>
        <div class="ma-cal__top">
          <div class="ma-personas" role="tablist" aria-label="De quién">
            <?php foreach ($resp as $n => $r): ?>
            <button type="button" role="tab" class="ma-persona<?= $n === $selN ? ' is-on' : '' ?>" data-ma-persona="<?= $n ?>" aria-selected="<?= $n === $selN ? 'true' : 'false' ?>" title="<?= e($r['nombre']) ?>">
              <?= $avatar($r, 24) ?><span class="ma-persona__n"><?= e($n === $miN ? 'Yo' : $r['corto']) ?></span></button>
            <?php endforeach; ?>
          </div>
          <div class="ma-leyenda" aria-label="Leyenda">
            <?php foreach ($salas as $sk => $s): ?><span class="ma-ley ma-ley--<?= MesaAyuda::tono($sk) ?>"><?= UI::iconoDS($icoSala($sk), 16) ?><?= e($s['nombre'] ?? $sk) ?></span><?php endforeach; ?>
            <span class="ma-ley ma-ley--pasado"><?= UI::iconoDS('check', 14) ?>Hecho</span>
            <span class="ma-ley ma-ley--vivo"><i></i>En vivo</span>
          </div>
        </div>
        <?php foreach ($resp as $n => $r):
          $sigN = MesaAyuda::siguiente(null, $n, $ahora);
          $pn = $porN[$n] ?? []; ?>
        <div class="ma-cal" data-ma-cal="<?= $n ?>"<?= $n === $selN ? '' : ' hidden' ?>>
          <div class="ma-cal__resumen">
            <span class="ma-dato" data-ds-tip="Próximo turno"><?= UI::iconoDS('reloj', 16) ?>
              <?php if ($sigN): ?><b><?= e($diaCorto($sigN['fecha'])) ?> <span class="mc-num"><?= e($sigN['inicio']) ?></span></b><i class="ma-teams__tono ma-tono--<?= MesaAyuda::tono($sigN['sala']) ?>"></i><span class="ma-cal__falta mc-num" data-ini="<?= MesaAyuda::ini($sigN) ?>"><span data-ma-falta>en <?= e($hm(MesaAyuda::ini($sigN) - $ahora)) ?></span></span>
              <?php else: ?><b>—</b><?php endif; ?></span>
            <span class="ma-dato" data-ds-tip="Turnos hechos"><?= UI::iconoDS('check', 16) ?><b class="mc-num"><?= (int)($pn['hechos'] ?? 0) ?>/<?= (int)($pn['total'] ?? 0) ?></b></span>
            <?php if ($r['correo'] !== ''): ?>
            <span class="ma-dato ma-dato--correo" data-ds-tip="Cuenta de la mesa"><?= UI::iconoDS('correo', 16) ?><span class="truncate"><?= e($r['correo']) ?></span>
              <button type="button" class="mc-iconbtn mc-iconbtn--sm btn-copiar" data-copiar="<?= e($r['correo']) ?>" aria-label="Copiar la cuenta"><?= UI::iconoDS('copiar', 14) ?></button></span>
            <?php endif; ?>
            <?php if (($n === $miN || $editar) && $c['clave'] !== ''): ?>
            <span class="ma-dato" data-ds-tip="Clave provisional"><?= UI::iconoDS('candado', 16) ?><span class="mc-num ma-clave" data-ma-clave="<?= e($c['clave']) ?>">••••••••</span>
              <button type="button" class="mc-iconbtn mc-iconbtn--sm" data-ma-ver-clave aria-label="Ver la clave"><?= UI::iconoDS('ver', 14) ?></button>
              <button type="button" class="mc-iconbtn mc-iconbtn--sm btn-copiar" data-copiar="<?= e($c['clave']) ?>" aria-label="Copiar la clave"><?= UI::iconoDS('copiar', 14) ?></button></span>
            <?php endif; ?>
          </div>
          <div class="ma-cal__grid" role="grid" aria-label="Turnos de <?= e($r['nombre']) ?>">
            <?php foreach (['Lun', 'Mar', 'Mié', 'Jue', 'Vie'] as $dw): ?><span class="ma-cal__dow" aria-hidden="true"><?= $dw ?></span><?php endforeach; ?>
            <?php for ($f = $lunes0; $f <= $viernes1; $f = date('Y-m-d', strtotime($f . ' +1 day'))):
              if ((int)date('N', strtotime($f)) >= 6) continue;
              $suyos = $deN[$n][$f] ?? [];
              $fuera = $f < $f0 || $f > $f1;
              $tonoC = $suyos ? MesaAyuda::tono($suyos[0]['sala']) : '';
              $tip = $suyos ? implode(' · ', array_map(fn($t) => MesaAyuda::nombreSala($t['sala']) . ' ' . $t['inicio'] . '–' . $t['fin'], $suyos)) : ''; ?>
            <div class="ma-cal__c<?= $suyos ? ' ma-cal__c--' . $tonoC : '' ?><?= $fuera ? ' is-fuera' : '' ?><?= $f === $hoy ? ' is-hoy' : '' ?><?= $f < $hoy ? ' is-antes' : '' ?>" role="gridcell"<?= $tip !== '' ? ' title="' . e(ucfirst(MesaAyuda::fechaLarga($f)) . ': ' . $tip) . '"' : '' ?>>
              <span class="ma-cal__d mc-num"><?= (int)date('j', strtotime($f)) ?></span>
              <?php foreach ($suyos as $t): $et = MesaAyuda::estado($t, $ahora); ?>
              <span class="ma-cal__t is-<?= $et ?>" data-ini="<?= MesaAyuda::ini($t) ?>" data-fin="<?= MesaAyuda::fin($t) ?>" data-estado="<?= $et ?>">
                <?= UI::iconoDS($icoSala($t['sala']), 14) ?><b class="mc-num"><?= e($t['inicio']) ?></b><span class="ma-cal__fin mc-num">–<?= e($t['fin']) ?></span><span class="ma-slot__marca" aria-hidden="true"><?= $marca($et) ?></span>
              </span>
              <?php endforeach; ?>
            </div>
            <?php endfor; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>

      <!-- Vista 2: las semanas con todo el equipo -->
      <div class="ma-vista" data-ma-panel="sem" hidden>
        <div class="ma-cal__top">
          <div class="ma-leyenda" aria-label="Leyenda">
            <?php foreach ($salas as $sk => $s): ?><span class="ma-ley ma-ley--<?= MesaAyuda::tono($sk) ?>"><?= UI::iconoDS($icoSala($sk), 16) ?><?= e($s['nombre'] ?? $sk) ?></span><?php endforeach; ?>
            <span class="ma-ley ma-ley--pasado"><?= UI::iconoDS('check', 14) ?>Hecho</span>
            <span class="ma-ley ma-ley--vivo"><i></i>En vivo</span>
            <?php if ($miN): ?><span class="ma-ley ma-ley--mio"><i></i>Tuyo</span><?php endif; ?>
          </div>
          <?php if ($miN): ?>
          <div class="mc-tabs mc-tabs--segmented mc-tabs--sm" role="group" aria-label="Qué turnos resaltar">
            <button type="button" class="mc-tab is-active" data-ma-filtro="todos" aria-pressed="true">Todos</button>
            <button type="button" class="mc-tab" data-ma-filtro="mios" aria-pressed="false">Los míos</button>
          </div>
          <?php endif; ?>
        </div>
        <?php
        // Agrupados por semana (lunes) y día
        $porDia = [];
        foreach ($turnos as $t) $porDia[$t['fecha']][$t['sala']][$t['turno']] = $t;
        $semanas = [];
        foreach (array_keys($porDia) as $f) $semanas[date('Y-m-d', strtotime($f . ' -' . ((int)date('N', strtotime($f)) - 1) . ' days'))][] = $f;
        $ns = 0;
        foreach ($semanas as $lunes => $fechas):
          $ns++;
          $fechasSem = [];
          for ($i = 0; $i < 5; $i++) $fechasSem[] = date('Y-m-d', strtotime($lunes . " +$i days"));
          $tsSem = array_merge(...array_map(fn($f) => array_merge(...array_values(array_map('array_values', $porDia[$f] ?? []))), $fechas));
          $pasada = !array_filter($tsSem, fn($t) => MesaAyuda::estado($t, $ahora) !== 'pasado');
          $enCurso = in_array($hoy, $fechasSem, true);
          $mios = count(array_filter($tsSem, fn($t) => (int)$t['n'] === $miN)); ?>
      <details class="ma-semana<?= $pasada ? ' is-pasada' : '' ?>"<?= $pasada ? '' : ' open' ?>>
        <summary>
          <?= UI::iconoDS('chevron-abajo', 16, 'ma-semana__chev') ?>
          <b>Semana <?= $ns ?></b>
          <span class="ma-semana__rango"><?= e($corta(reset($fechas))) ?> al <?= e($corta(end($fechas))) ?></span>
          <?php if ($pasada): ?><span class="mc-status mc-status--success mc-status--sm"><span class="mc-status__content">Cumplida</span></span>
          <?php elseif ($enCurso): ?><span class="mc-status mc-status--azul mc-status--sm"><span class="mc-status__content">Esta semana</span></span><?php endif; ?>
          <?php if ($miN && $mios): ?><span class="ma-semana__mios"><?= $mios ?> tuyo<?= $mios === 1 ? '' : 's' ?></span><?php endif; ?>
        </summary>
        <div class="ma-dias">
          <?php foreach ($fechasSem as $f):
            $dw = $dias3[(int)date('w', strtotime($f))];
            if (empty($porDia[$f])): ?>
          <div class="ma-dia is-sin" aria-hidden="true"><p class="ma-dia__cab"><span><?= $dw ?> <b class="mc-num"><?= (int)date('j', strtotime($f)) ?></b></span></p></div>
          <?php continue; endif; ?>
          <div class="ma-dia<?= $f === $hoy ? ' is-hoy' : '' ?><?= $f < $hoy ? ' is-pasado' : '' ?>"<?= $f === $hoy ? ' id="hoy"' : '' ?>>
            <p class="ma-dia__cab"><span><?= $dw ?> <b class="mc-num"><?= (int)date('j', strtotime($f)) ?></b></span><?php if ($f === $hoy): ?><span class="ma-dia__hoy">Hoy</span><?php endif; ?></p>
            <?php foreach ($salas as $sk => $s): if (empty($porDia[$f][$sk])) continue; ?>
            <div class="ma-dia__sala ma-tono--<?= MesaAyuda::tono($sk) ?>">
              <p class="ma-dia__sala-n" aria-label="<?= e($s['nombre'] ?? $sk) ?>" data-ds-tip="<?= e($s['nombre'] ?? $sk) ?>"><?= UI::iconoDS($icoSala($sk), 14) ?></p>
              <?php foreach (MesaAyuda::TURNOS as $tk => $tl): $t = $porDia[$f][$sk][$tk] ?? null; if (!$t) continue;
                $r = $resp[(int)$t['n']] ?? ['m' => null, 'nombre' => 'Responsable ' . $t['n'], 'corto' => 'R' . $t['n']];
                $est = MesaAyuda::estado($t, $ahora);
                $mio = (int)$t['n'] === $miN;
                $tip = $s['nombre'] . ' · ' . $tl . ' de ' . $t['inicio'] . ' a ' . $t['fin'] . ' · ' . $r['nombre'] . ($t['nota'] !== '' ? ' · ' . $t['nota'] : '');
                $tag = $editar ? 'button type="button" data-abrir-turno="' . (int)$t['id'] . '" data-n="' . (int)$t['n'] . '" data-desc="' . e(ucfirst(MesaAyuda::fechaLarga($f)) . ' · ' . $s['nombre'] . ' · ' . mb_strtolower($tl) . ' de ' . $t['inicio'] . ' a ' . $t['fin']) . '"' : 'div'; ?>
              <<?= $tag ?> class="ma-slot is-<?= $est ?><?= $mio ? ' is-mio' : '' ?>" data-ini="<?= MesaAyuda::ini($t) ?>" data-fin="<?= MesaAyuda::fin($t) ?>" data-estado="<?= $est ?>" title="<?= e($tip) ?>"<?= $editar ? ' aria-label="' . e('Cambiar responsable: ' . $tip) . '"' : '' ?>>
                <span class="ma-slot__hora mc-num"><?= e($t['inicio']) ?></span>
                <?= UI::avatar($r['m'] ?? ['nombre' => $r['nombre']], 22) ?>
                <span class="ma-slot__nombre truncate"><?= e($r['corto']) ?></span>
                <span class="ma-slot__marca" aria-hidden="true"><?= $est === 'pasado' ? UI::iconoDS('check', 14) : ($est === 'vivo' ? '<i class="ma-pulso"></i>' : '') ?></span>
              </<?= $editar ? 'button' : 'div' ?>>
              <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endforeach; ?>
        </div>
      </details>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
  </section>

  <!-- Los responsables y sus cuentas -->
  <section class="mc-card ma-resp-card">
    <header class="mc-card__head">
      <div class="mc-card__titles"><h2 class="mc-card__title">Responsables</h2></div>
      <?php if ($editar && $c['clave'] !== ''): ?>
      <div class="mc-card__actions ma-clave-cab">
        <span class="ma-clave-cab__lbl">Clave</span><span class="mc-num ma-clave" data-ma-clave="<?= e($c['clave']) ?>">••••••••</span>
        <button type="button" class="mc-iconbtn mc-iconbtn--sm" data-ma-ver-clave aria-label="Ver la clave" data-ds-tip="Ver la clave"><?= UI::iconoDS('ver', 16) ?></button>
        <button type="button" class="mc-iconbtn mc-iconbtn--sm btn-copiar" data-copiar="<?= e($c['clave']) ?>" aria-label="Copiar la clave" data-ds-tip="Copiar la clave"><?= UI::iconoDS('copiar', 16) ?></button>
        <button type="button" class="mc-iconbtn mc-iconbtn--sm" data-abrir-dlg="dlg-clave" aria-label="Cambiar la clave" data-ds-tip="Cambiar la clave"><?= UI::iconoDS('editar', 16) ?></button>
      </div>
      <?php endif; ?>
    </header>
    <div class="ma-resp-card__body">
      <ul class="ma-resp" role="list">
        <li class="ma-resp__fila ma-resp__cab" aria-hidden="true"><span>N.º</span><span>Persona</span><span>Cuenta</span><span>Turnos</span><span>Próximo turno</span><?php if ($editar): ?><span></span><?php endif; ?></li>
        <?php foreach ($resp as $n => $r): $sig = MesaAyuda::siguiente(null, $n, $ahora); $pn = $porN[$n] ?? []; ?>
        <li class="ma-resp__fila<?= $n === $miN ? ' is-mio' : '' ?>">
          <span class="ma-resp__n mc-num"><?= $n ?></span>
          <span class="ma-resp__persona"><?= UI::avatar($r['m'] ?? ['nombre' => $r['nombre']], 32) ?><b class="truncate" title="<?= e($r['nombre']) ?>"><?= e($r['nombre']) ?><?= $n === $miN ? ' (tú)' : '' ?></b></span>
          <span class="ma-resp__cuenta"><span class="truncate" title="<?= e($r['correo']) ?>"><?= e($r['correo'] ?: '—') ?></span>
            <?php if ($r['correo'] !== ''): ?><button type="button" class="mc-iconbtn mc-iconbtn--sm btn-copiar" data-copiar="<?= e($r['correo']) ?>" aria-label="Copiar la cuenta de <?= e($r['corto']) ?>" data-ds-tip="Copiar la cuenta"><?= UI::iconoDS('copiar', 16) ?></button><?php endif; ?></span>
          <span class="ma-resp__turnos"><span class="mc-num"><?= (int)($pn['hechos'] ?? 0) ?>/<?= (int)($pn['total'] ?? 0) ?></span>
            <small><?= implode(' · ', array_map(fn($sk) => (int)($pn[$sk] ?? 0) . ' ' . e(mb_strtolower(MesaAyuda::nombreSala($sk))), array_keys($salas))) ?></small></span>
          <span class="ma-resp__prox"><?= $sig ? '<b>' . e($diaCorto($sig['fecha'])) . '</b> <span class="mc-num">' . e($sig['inicio']) . '</span> · ' . e(MesaAyuda::nombreSala($sig['sala'])) : 'Sin turnos pendientes' ?></span>
          <?php if ($editar): ?>
          <span class="ma-resp__acc"><button type="button" class="mc-iconbtn mc-iconbtn--sm" data-abrir-dlg="dlg-cuenta-<?= $n ?>" aria-label="Editar el responsable <?= $n ?>" data-ds-tip="Editar"><?= UI::iconoDS('editar', 16) ?></button></span>
          <?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </section>
</div>

<?php if ($editar):
  $cabDlg = fn(string $id, string $icono, string $tono, string $titulo, string $subt) =>
      '<header class="ds-modal__head"><span class="mc-tile mc-tile--sm mc-tile--' . $tono . '">' . UI::iconoDS($icono, 18) . '</span>'
      . '<div><h2 class="ds-modal__title" id="' . $id . '-t">' . e($titulo) . '</h2><p class="ds-modal__sub">' . e($subt) . '</p></div>'
      . '<button type="button" class="mc-iconbtn mc-iconbtn--sm" data-cerrar-dlg aria-label="Cerrar">' . UI::iconoDS('cerrar', 18) . '</button></header>';
  $pieDlg = '<footer class="ds-modal__foot"><button type="button" class="mc-btn mc-btn--ghost mc-btn--md" data-cerrar-dlg><span class="mc-btn__label">Cancelar</span></button>'
      . '<button class="mc-btn mc-btn--success mc-btn--md">' . UI::iconoDS('check', 18) . '<span class="mc-btn__label">Guardar</span></button></footer>';
  $opcPersonas = [];
  foreach ((new MiembroRepo())->todos() as $m) $opcPersonas[(int)$m['id']] = (string)$m['nombre'];
?>
<?php foreach ($salas as $sk => $s): ?>
<dialog class="ds-modal ma-dlg" id="dlg-sala-<?= e($sk) ?>" aria-labelledby="dlg-sala-<?= e($sk) ?>-t">
  <form method="post" action="actions.php" class="ds">
    <input type="hidden" name="accion" value="mesa_sala"><input type="hidden" name="sala" value="<?= e($sk) ?>">
    <?= $cabDlg('dlg-sala-' . $sk, $sk === 'docentes' ? 'instructor' : 'curso', MesaAyuda::tono($sk), 'Sala de ' . ($s['nombre'] ?? $sk), 'El enlace, el ID y el código de la reunión de Teams.') ?>
    <div class="ds-modal__body ma-form">
      <div class="mc-field ma-form__ancho"><label class="mc-field__label" for="sala-url-<?= e($sk) ?>">Enlace de la reunión</label>
        <div class="mc-input"><input class="mc-input__control" id="sala-url-<?= e($sk) ?>" name="url" type="url" value="<?= e($s['url'] ?? '') ?>" placeholder="https://teams.microsoft.com/meet/…"></div></div>
      <div class="mc-field"><label class="mc-field__label" for="sala-id-<?= e($sk) ?>">ID de la reunión</label>
        <div class="mc-input"><input class="mc-input__control" id="sala-id-<?= e($sk) ?>" name="id_reunion" value="<?= e($s['id'] ?? '') ?>" maxlength="40"></div></div>
      <div class="mc-field"><label class="mc-field__label" for="sala-cod-<?= e($sk) ?>">Código de acceso</label>
        <div class="mc-input"><input class="mc-input__control" id="sala-cod-<?= e($sk) ?>" name="codigo" value="<?= e($s['codigo'] ?? '') ?>" maxlength="40"></div></div>
    </div>
    <?= $pieDlg ?>
  </form>
</dialog>
<?php endforeach; ?>

<?php foreach ($resp as $n => $r): ?>
<dialog class="ds-modal ma-dlg" id="dlg-cuenta-<?= $n ?>" aria-labelledby="dlg-cuenta-<?= $n ?>-t">
  <form method="post" action="actions.php" class="ds">
    <input type="hidden" name="accion" value="mesa_cuenta"><input type="hidden" name="n" value="<?= $n ?>">
    <?= $cabDlg('dlg-cuenta-' . $n, 'perfil', 'petroleo', 'Responsable ' . $n, 'Quién es en el equipo y con qué cuenta entra a Teams. Los avisos le llegan a esa persona.') ?>
    <div class="ds-modal__body ma-form">
      <div class="mc-field"><span class="mc-field__label">Persona</span>
        <?= UI::selectDS('miembro', $opcPersonas, (string)(int)($c['responsables'][$n]['miembro'] ?? 0), ['vacio' => 'Sin asignar', 'buscar' => true, 'tam' => 'md']) ?></div>
      <div class="mc-field"><label class="mc-field__label" for="cuenta-correo-<?= $n ?>">Cuenta de la mesa</label>
        <div class="mc-input"><input class="mc-input__control" id="cuenta-correo-<?= $n ?>" name="correo" type="email" value="<?= e($r['correo']) ?>" maxlength="120"></div></div>
    </div>
    <?= $pieDlg ?>
  </form>
</dialog>
<?php endforeach; ?>

<dialog class="ds-modal ma-dlg ma-dlg--sm" id="dlg-clave" aria-labelledby="dlg-clave-t">
  <form method="post" action="actions.php" class="ds">
    <input type="hidden" name="accion" value="mesa_clave">
    <?= $cabDlg('dlg-clave', 'candado', 'naranja', 'Clave de las cuentas', 'La ven solo los responsables y la coordinación. No va en los avisos ni en los correos.') ?>
    <div class="ds-modal__body ma-form">
      <div class="mc-field ma-form__ancho"><label class="mc-field__label" for="clave-mesa">Clave provisional</label>
        <div class="mc-input"><input class="mc-input__control" id="clave-mesa" name="clave" value="<?= e($c['clave']) ?>" maxlength="60" autocomplete="off"></div></div>
    </div>
    <?= $pieDlg ?>
  </form>
</dialog>

<dialog class="ds-modal ma-dlg" id="dlg-turno" aria-labelledby="dlg-turno-t">
  <form method="post" action="actions.php" class="ds">
    <input type="hidden" name="accion" value="mesa_turno"><input type="hidden" name="turno" value="" data-ma-turno-id>
    <?= $cabDlg('dlg-turno', 'transferencia', 'azul', 'Cambiar responsable', 'Elige quién cubre este turno. Los avisos le llegan a quien entra.') ?>
    <div class="ds-modal__body">
      <p class="ma-turno-desc" data-ma-turno-desc></p>
      <div class="ma-opciones" role="radiogroup" aria-label="Responsable">
        <?php foreach ($resp as $n => $r): ?>
        <label class="ma-opcion"><input type="radio" name="n" value="<?= $n ?>" class="mc-sr-only">
          <?= UI::avatar($r['m'] ?? ['nombre' => $r['nombre']], 32) ?>
          <span class="ma-opcion__txt"><b class="truncate"><?= e($r['nombre']) ?></b><small>Responsable <?= $n ?> · <?= (int)($porN[$n]['total'] ?? 0) ?> turnos</small></span>
          <span class="ma-opcion__check" aria-hidden="true"><?= UI::iconoDS('check', 16) ?></span>
        </label>
        <?php endforeach; ?>
      </div>
    </div>
    <?= $pieDlg ?>
  </form>
</dialog>
<?php endif; ?>
<dialog class="ds-modal ma-dlg ma-dlg--sm" id="dlg-avisos" aria-labelledby="dlg-avisos-t">
  <div class="ds">
    <header class="ds-modal__head"><span class="mc-tile mc-tile--sm mc-tile--naranja"><?= UI::iconoDS('notificaciones', 18) ?></span>
      <div><h2 class="ds-modal__title" id="dlg-avisos-t"><?= $editar ? 'Próximos avisos' : 'Tus próximos avisos' ?></h2>
        <p class="ds-modal__sub">El día anterior a las <?= e($c['aviso_hora']) ?> y <?= (int)$c['aviso_min'] ?> min antes · campana, celular y correo</p></div>
      <button type="button" class="mc-iconbtn mc-iconbtn--sm" data-cerrar-dlg aria-label="Cerrar"><?= UI::iconoDS('cerrar', 18) ?></button></header>
    <div class="ds-modal__body">
      <?php if (!$prox): ?>
      <p class="ma-nota">No quedan avisos por enviar.</p>
      <?php else: ?>
      <ol class="ma-avisos">
        <?php foreach ($prox as $ts => $grupo):
          $dia = $grupo['dia'] ?? [];
          unset($grupo['dia']);
          foreach ([['pronto', $grupo], ['dia', $dia]] as [$tipoAv, $lista]):
            if (!$lista) continue;
            $quienes = array_values(array_unique(array_map(fn($t) => $respDe((int)$t['n'])['corto'], $lista))); ?>
        <li>
          <span class="ma-avisos__hora mc-num"><?= e(date('Y-m-d', $ts) === $hoy ? date('H:i', $ts) : $diaCorto(date('Y-m-d', $ts)) . ' ' . date('H:i', $ts)) ?></span>
          <?= UI::iconoDS($tipoAv === 'dia' ? 'agenda' : 'reloj', 16) ?>
          <span class="ma-avisos__txt"><b class="truncate"><?= e($editar ? implode(', ', $quienes) : ($tipoAv === 'dia' ? 'Tu turno de mañana' : 'Tu turno de las ' . $lista[0]['inicio'])) ?></b>
            <small><?= $tipoAv === 'dia' ? 'Día anterior' : (int)$c['aviso_min'] . ' min antes · ' . e(implode(', ', array_unique(array_map(fn($t) => MesaAyuda::nombreSala($t['sala']), $lista)))) ?></small></span>
        </li>
        <?php endforeach; endforeach; ?>
      </ol>
      <?php endif; ?>
    </div>
    <footer class="ds-modal__foot"><button type="button" class="mc-btn mc-btn--ghost mc-btn--md" data-cerrar-dlg><span class="mc-btn__label">Cerrar</span></button></footer>
  </div>
</dialog>
<script src="<?= asset('assets/mesa.js') ?>" defer></script>
<?php UI::fin(); ?>
