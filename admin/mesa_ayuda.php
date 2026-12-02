<?php
/**
 * Mesa de ayuda (lib/support/MesaAyuda.php): quién atiende ahora cada sala de
 * Teams, el cronograma de turnos (lo que ya pasó, lo que está en vivo y lo
 * tuyo, marcado), los responsables con su cuenta y los avisos automáticos.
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
$verClave = $miN > 0 || $editar;
$mapa    = (new MiembroRepo())->mapa();
$resp    = [];   // n => [m, correo, nombre, corto]
foreach ($c['responsables'] as $n => $r) {
    $m = $mapa[(int)($r['miembro'] ?? 0)] ?? null;
    $nombre = $m ? (string)$m['nombre'] : 'Responsable ' . $n;
    $resp[(int)$n] = ['m' => $m, 'correo' => (string)($r['correo'] ?? ''), 'nombre' => $nombre, 'corto' => explode(' ', trim($nombre))[0]];
}
ksort($resp);
$salas   = $c['salas'];
$vivo    = MesaAyuda::enVivo($ahora);
$hm      = fn(int $s) => $s >= 3600 ? intdiv($s, 3600) . ' h' . ($s % 3600 >= 60 ? ' ' . intdiv($s % 3600, 60) . ' min' : '') : max(1, intdiv($s + 59, 60)) . ' min';
$dias3   = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
$meses3  = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
$corta   = fn(string $f) => (int)date('j', strtotime($f)) . ' ' . $meses3[(int)date('n', strtotime($f)) - 1];
// «Hoy», «Mañana» o «Vie 4 dic»
$diaCorto = fn(string $f) => $f === $hoy ? 'Hoy' : ($f === date('Y-m-d', strtotime('+1 day', $ahora)) ? 'Mañana' : ucfirst($dias3[(int)date('w', strtotime($f))]) . ' ' . $corta($f));

// Lo de cada responsable: cuántos turnos por sala, cuántos ya pasaron y el próximo
$porN = [];
foreach ($turnos as $t) {
    $k = (int)$t['n'];
    $porN[$k]['total'] = ($porN[$k]['total'] ?? 0) + 1;
    $porN[$k][$t['sala']] = ($porN[$k][$t['sala']] ?? 0) + 1;
    if (MesaAyuda::estado($t, $ahora) === 'pasado') $porN[$k]['hechos'] = ($porN[$k]['hechos'] ?? 0) + 1;
}

// La franja del día que está corriendo (para la línea de arriba)
$franja = $vivo ? reset($vivo) : null;
$proxAbre = null;
if (!$franja) foreach ($turnos as $t) if (MesaAyuda::ini($t) > $ahora) { $proxAbre = $t; break; }
$terminada = !$franja && !$proxAbre && $turnos;

$sub = trim(($c['cliente'] !== '' ? $c['cliente'] . ' · ' : '')
    . ($c['desde'] !== '' && $c['hasta'] !== '' ? 'del ' . (int)date('j', strtotime($c['desde'])) . ' al ' . preg_replace('/^\S+ /u', '', MesaAyuda::fechaLarga($c['hasta'])) . ', ' : '')
    . 'de lunes a viernes, de ' . $c['abre'] . ' a ' . $c['cierra'] . '.');

UI::inicio('Mesa de ayuda', 'mesa-ayuda');
UI::cabecera('Mesa de ayuda', $sub);
?>
<link rel="stylesheet" href="<?= asset('assets/mesa.css') ?>">
<div class="ds ma-pagina" data-ma-ahora="<?= $ahora ?>">

  <!-- Ahora: el estado de la mesa y la franja que corre -->
  <section class="ma-estado" aria-live="polite">
    <?php if ($franja): $ini = MesaAyuda::ini($franja); $fin = MesaAyuda::fin($franja); ?>
    <span class="mc-status mc-status--success is-live"><span class="mc-status__dot"></span><span class="mc-status__content">En vivo</span></span>
    <p class="ma-estado__txt">Turno de la <?= e(mb_strtolower(MesaAyuda::TURNOS[$franja['turno']] ?? '')) ?>, de <b class="mc-num"><?= e($franja['inicio']) ?></b> a <b class="mc-num"><?= e($franja['fin']) ?></b></p>
    <div class="ma-barra" data-ini="<?= $ini ?>" data-fin="<?= $fin ?>" data-ma-progreso>
      <span class="ma-barra__pista"><span class="ma-barra__lleno" style="width:<?= round(100 * ($ahora - $ini) / max(1, $fin - $ini)) ?>%"></span></span>
      <span class="ma-barra__txt" data-ma-quedan>quedan <?= e($hm($fin - $ahora)) ?></span>
    </div>
    <?php elseif ($proxAbre): ?>
    <span class="mc-status mc-status--neutral"><span class="mc-status__dot"></span><span class="mc-status__content">Cerrada</span></span>
    <p class="ma-estado__txt">Abre <?= e(MesaAyuda::cuando($proxAbre['fecha'], $ahora)) ?> a las <b class="mc-num"><?= e($proxAbre['inicio']) ?></b><?= $proxAbre['fecha'] !== $hoy && $proxAbre['fecha'] !== date('Y-m-d', strtotime('+1 day', $ahora)) ? '' : ' (' . e(MesaAyuda::fechaLarga($proxAbre['fecha'])) . ')' ?></p>
    <?php else: ?>
    <span class="mc-status mc-status--neutral"><span class="mc-status__dot"></span><span class="mc-status__content"><?= $terminada ? 'Terminada' : 'Sin turnos' ?></span></span>
    <p class="ma-estado__txt"><?= $terminada ? 'La mesa de ayuda terminó: se cubrieron los ' . count($turnos) . ' turnos.' : 'Todavía no hay turnos cargados.' ?></p>
    <?php endif; ?>
  </section>

  <div class="ma-top">
    <?php foreach ($salas as $sk => $s):
      $tv = $vivo[$sk] ?? null;
      $sig = MesaAyuda::siguiente($sk, 0, $ahora);
      $rv = $tv ? ($resp[(int)$tv['n']] ?? null) : null;
      $rs = $sig ? ($resp[(int)$sig['n']] ?? null) : null;
      $tono = MesaAyuda::tono($sk);
      $url = (string)($s['url'] ?? ''); ?>
    <article class="mc-card ma-sala<?= $tv ? ' is-vivo' : '' ?>">
      <header class="mc-card__head">
        <span class="mc-tile mc-tile--sm ma-tile-teams"><img src="<?= e(asset('assets/teams.svg')) ?>" alt="" width="22" height="22"></span>
        <div class="mc-card__titles"><h2 class="mc-card__title">Sala de <?= e($s['nombre'] ?? ucfirst($sk)) ?></h2><p class="mc-card__sub ma-teams"><i class="ma-teams__tono ma-tono--<?= $tono ?>"></i>Reunión de Teams</p></div>
        <?php if ($editar): ?>
        <div class="mc-card__actions"><button type="button" class="mc-iconbtn mc-iconbtn--sm" data-abrir-dlg="dlg-sala-<?= e($sk) ?>" aria-label="Editar la sala de <?= e($s['nombre'] ?? $sk) ?>" data-ds-tip="Editar la sala"><?= UI::iconoDS('editar', 16) ?></button></div>
        <?php endif; ?>
      </header>
      <div class="mc-card__body ma-sala__body">
        <div class="ma-quien<?= $tv && (int)$tv['n'] === $miN ? ' is-mio' : '' ?>">
          <?= $rv ? UI::avatar($rv['m'] ?? ['nombre' => $rv['nombre']], 40) : '<span class="ma-quien__vacio">' . UI::iconoDS('reloj', 18) . '</span>' ?>
          <span class="ma-quien__txt">
            <small><?= $tv ? 'Atiende ahora' : 'Nadie atiende ahora' ?></small>
            <b class="truncate" title="<?= e($rv['nombre'] ?? '') ?>"><?= $rv ? e($rv['nombre']) . ((int)$tv['n'] === $miN ? ' (tú)' : '') : ($sig ? 'Abre ' . e(MesaAyuda::cuando($sig['fecha'], $ahora)) . ' a las ' . e($sig['inicio']) : 'La sala ya cerró') ?></b>
            <?php if ($tv): ?><small>Hasta las <span class="mc-num"><?= e($tv['fin']) ?></span><?= !empty($tv['nota']) ? ' · ' . e($tv['nota']) : '' ?></small><?php endif; ?>
          </span>
        </div>
        <?php $deHoy = array_values(array_filter($turnos, fn($t) => $t['fecha'] === $hoy && $t['sala'] === $sk));
        if ($deHoy): ?>
        <div class="ma-hoy">
          <p class="ma-hoy__t">Hoy en esta sala</p>
          <ol class="ma-hoy__lista">
            <?php foreach ($deHoy as $t): $rh = $resp[(int)$t['n']] ?? ['m' => null, 'nombre' => 'Responsable ' . $t['n'], 'corto' => 'R' . $t['n']]; $eh = MesaAyuda::estado($t, $ahora); ?>
            <li class="ma-slot is-<?= $eh ?><?= (int)$t['n'] === $miN ? ' is-mio' : '' ?>" data-ini="<?= MesaAyuda::ini($t) ?>" data-fin="<?= MesaAyuda::fin($t) ?>" data-estado="<?= $eh ?>">
              <span class="ma-slot__hora mc-num"><?= e($t['inicio']) ?>–<?= e($t['fin']) ?></span>
              <?= UI::avatar($rh['m'] ?? ['nombre' => $rh['nombre']], 22) ?>
              <span class="ma-slot__nombre truncate"><?= e($rh['corto']) ?></span>
              <span class="ma-slot__marca" aria-hidden="true"><?= $eh === 'pasado' ? UI::iconoDS('check', 14) : ($eh === 'vivo' ? '<i class="ma-pulso"></i>' : '') ?></span>
            </li>
            <?php endforeach; ?>
          </ol>
        </div>
        <?php endif; ?>
        <?php if ($sig && $rs && $sig['fecha'] !== $hoy): ?>
        <p class="ma-sigue"><?= UI::avatar($rs['m'] ?? ['nombre' => $rs['nombre']], 22) ?>
          <span class="truncate">Sigue <b><?= e($rs['corto']) ?></b><?= (int)$sig['n'] === $miN ? ' (tú)' : '' ?>, <?= e(MesaAyuda::cuando($sig['fecha'], $ahora)) ?> a las <span class="mc-num"><?= e($sig['inicio']) ?></span></span></p>
        <?php endif; ?>
        <dl class="ma-datos">
          <div><dt>ID de la reunión</dt><dd><span class="mc-num truncate"><?= e($s['id'] ?? '—') ?></span>
            <?php if (!empty($s['id'])): ?><button type="button" class="mc-iconbtn mc-iconbtn--sm btn-copiar" data-copiar="<?= e(str_replace(' ', '', (string)$s['id'])) ?>" aria-label="Copiar el ID" data-ds-tip="Copiar el ID"><?= UI::iconoDS('copiar', 16) ?></button><?php endif; ?></dd></div>
          <div><dt>Código de acceso</dt><dd><span class="mc-num truncate"><?= e($s['codigo'] ?? '—') ?></span>
            <?php if (!empty($s['codigo'])): ?><button type="button" class="mc-iconbtn mc-iconbtn--sm btn-copiar" data-copiar="<?= e((string)$s['codigo']) ?>" aria-label="Copiar el código" data-ds-tip="Copiar el código"><?= UI::iconoDS('copiar', 16) ?></button><?php endif; ?></dd></div>
        </dl>
      </div>
      <footer class="ma-sala__pie">
        <?php if ($url !== ''): ?>
        <a class="mc-btn mc-btn--secondary mc-btn--md mc-btn--block ma-btn-teams" href="<?= e($url) ?>" target="_blank" rel="noopener"><img src="<?= e(asset('assets/teams.svg')) ?>" alt="" width="20" height="20"><span class="mc-btn__label">Entrar a la sala en Teams</span></a>
        <?php else: ?>
        <p class="ma-nota">Falta el enlace de esta sala.</p>
        <?php endif; ?>
      </footer>
    </article>
    <?php endforeach; ?>

    <?php if ($miN): $mi = $resp[$miN]; $miVivo = null; foreach ($vivo as $tv) if ((int)$tv['n'] === $miN) $miVivo = $tv;
      $miSig = MesaAyuda::siguiente(null, $miN, $ahora); $hechos = (int)($porN[$miN]['hechos'] ?? 0); $tot = (int)($porN[$miN]['total'] ?? 0); ?>
    <article class="mc-card ma-mio<?= $miVivo ? ' is-vivo' : '' ?>">
      <header class="mc-card__head">
        <span class="mc-tile mc-tile--sm mc-tile--petroleo"><?= UI::iconoDS('perfil', 18) ?></span>
        <div class="mc-card__titles"><h2 class="mc-card__title">Tu turno</h2><p class="mc-card__sub">Eres el responsable <?= $miN ?></p></div>
      </header>
      <div class="mc-card__body ma-mio__body">
        <?php if ($miVivo): ?>
        <p class="ma-mio__ahora"><span class="mc-status mc-status--success is-live mc-status--sm"><span class="mc-status__dot"></span><span class="mc-status__content">Estás de turno</span></span>
          <span>Sala de <?= e(MesaAyuda::nombreSala($miVivo['sala'])) ?> hasta las <b class="mc-num"><?= e($miVivo['fin']) ?></b></span></p>
        <?php endif; ?>
        <?php if ($miSig): ?>
        <div class="ma-mio__prox" data-ini="<?= MesaAyuda::ini($miSig) ?>">
          <small><?= $miVivo ? 'Después' : 'Tu próximo turno' ?></small>
          <b><?= e(ucfirst(MesaAyuda::cuando($miSig['fecha'], $ahora))) ?>, de <span class="mc-num"><?= e($miSig['inicio']) ?></span> a <span class="mc-num"><?= e($miSig['fin']) ?></span></b>
          <span>Sala de <?= e(MesaAyuda::nombreSala($miSig['sala'])) ?> · <span data-ma-falta>en <?= e($hm(MesaAyuda::ini($miSig) - $ahora)) ?></span></span>
        </div>
        <?php $luego = array_slice(array_values(array_filter($turnos, fn($t) => (int)$t['n'] === $miN && MesaAyuda::ini($t) > MesaAyuda::ini($miSig))), 0, 2);
          if ($luego): ?>
        <div class="ma-hoy">
          <p class="ma-hoy__t">Luego</p>
          <ol class="ma-hoy__lista">
            <?php foreach ($luego as $t): ?>
            <li class="ma-slot is-futuro"><span class="ma-slot__hora mc-num"><?= e($diaCorto($t['fecha'])) ?></span>
              <span class="ma-slot__nombre truncate"><span class="mc-num"><?= e($t['inicio']) ?></span> · <?= e(MesaAyuda::nombreSala($t['sala'])) ?></span></li>
            <?php endforeach; ?>
          </ol>
        </div>
        <?php endif; ?>
        <?php elseif (!$miVivo): ?>
        <p class="ma-mio__prox"><small>Tu próximo turno</small><b>Ya cubriste todos tus turnos.</b></p>
        <?php endif; ?>
        <dl class="ma-datos">
          <div><dt>Tu cuenta</dt><dd><span class="truncate" title="<?= e($mi['correo']) ?>"><?= e($mi['correo'] ?: '—') ?></span>
            <?php if ($mi['correo'] !== ''): ?><button type="button" class="mc-iconbtn mc-iconbtn--sm btn-copiar" data-copiar="<?= e($mi['correo']) ?>" aria-label="Copiar la cuenta" data-ds-tip="Copiar la cuenta"><?= UI::iconoDS('copiar', 16) ?></button><?php endif; ?></dd></div>
          <?php if ($c['clave'] !== ''): ?>
          <div><dt>Clave provisional</dt><dd><span class="mc-num ma-clave" data-ma-clave="<?= e($c['clave']) ?>">••••••••</span>
            <button type="button" class="mc-iconbtn mc-iconbtn--sm" data-ma-ver-clave aria-label="Ver la clave" data-ds-tip="Ver la clave"><?= UI::iconoDS('ver', 16) ?></button>
            <button type="button" class="mc-iconbtn mc-iconbtn--sm btn-copiar" data-copiar="<?= e($c['clave']) ?>" aria-label="Copiar la clave" data-ds-tip="Copiar la clave"><?= UI::iconoDS('copiar', 16) ?></button></dd></div>
          <?php endif; ?>
        </dl>
        <div class="ma-avance" aria-label="Turnos cubiertos">
          <span>Llevas <b class="mc-num"><?= $hechos ?></b> de <b class="mc-num"><?= $tot ?></b> turnos</span>
          <span class="ma-barra__pista"><span class="ma-barra__lleno" style="width:<?= $tot ? round(100 * $hechos / $tot) : 0 ?>%"></span></span>
        </div>
      </div>
      <footer class="ma-sala__pie"><p class="ma-nota"><?= UI::iconoDS('notificaciones', 16) ?> Te avisamos el día anterior a las <?= e($c['aviso_hora']) ?> y <?= (int)$c['aviso_min'] ?> minutos antes de cada turno.</p></footer>
    </article>
    <?php else:
      // La coordinación: lo que va a salir y cuándo
      $prox = [];
      foreach ($turnos as $t) {
          $cuandoAv = MesaAyuda::ini($t) - (int)$c['aviso_min'] * 60;
          if (MesaAyuda::ini($t) > $ahora && empty($t['aviso_min'])) $prox[max($cuandoAv, $ahora)][] = $t;
          $diaAv = strtotime(date('Y-m-d', strtotime($t['fecha'] . ' -1 day')) . ' ' . $c['aviso_hora']);
          if ($diaAv > $ahora && empty($t['aviso_dia'])) $prox[$diaAv]['dia'][] = $t;
          if (count($prox) > 6) break;
      }
      ksort($prox);
      $prox = array_slice($prox, 0, 4, true); ?>
    <article class="mc-card ma-mio">
      <header class="mc-card__head">
        <span class="mc-tile mc-tile--sm mc-tile--naranja"><?= UI::iconoDS('notificaciones', 18) ?></span>
        <div class="mc-card__titles"><h2 class="mc-card__title">Próximos avisos</h2><p class="mc-card__sub">Campana, celular y correo de cada responsable</p></div>
      </header>
      <div class="mc-card__body">
        <?php if (!$prox): ?>
        <p class="ma-nota">No quedan avisos por enviar.</p>
        <?php else: ?>
        <ol class="ma-avisos">
          <?php foreach ($prox as $ts => $grupo):
            $dia = $grupo['dia'] ?? [];
            unset($grupo['dia']);
            foreach ([['pronto', $grupo], ['dia', $dia]] as [$tipoAv, $lista]):
              if (!$lista) continue;
              $quienes = array_values(array_unique(array_map(fn($t) => $resp[(int)$t['n']]['corto'] ?? '—', $lista))); ?>
          <li>
            <span class="ma-avisos__hora mc-num"><?= e(date('Y-m-d', $ts) === $hoy ? date('H:i', $ts) : $corta(date('Y-m-d', $ts)) . ' ' . date('H:i', $ts)) ?></span>
            <span class="ma-avisos__txt"><b class="truncate"><?= e(implode(', ', $quienes)) ?></b>
              <small><?= $tipoAv === 'dia' ? 'Aviso de su turno de mañana' : (int)$c['aviso_min'] . ' min antes: ' . e(implode(' y ', array_unique(array_map(fn($t) => MesaAyuda::nombreSala($t['sala']), $lista)))) . ' a las ' . e($lista[0]['inicio']) ?></small></span>
          </li>
          <?php endforeach; endforeach; ?>
        </ol>
        <?php endif; ?>
      </div>
      <footer class="ma-sala__pie"><p class="ma-nota">Cada responsable recibe uno el día anterior a las <?= e($c['aviso_hora']) ?> y otro <?= (int)$c['aviso_min'] ?> minutos antes de su turno.</p></footer>
    </article>
    <?php endif; ?>
  </div>

  <!-- El cronograma: semana por semana, de lunes a viernes -->
  <section class="mc-card ma-cron" id="cronograma" data-ma-cron>
    <header class="mc-card__head ma-cron__head">
      <div class="mc-card__titles"><h2 class="mc-card__title">Cronograma</h2>
        <p class="mc-card__sub"><?= count($turnos) ?> turnos · mañana de 07:00 a 12:30 y tarde de 12:30 a 18:00</p></div>
      <div class="ma-leyenda" aria-label="Leyenda">
        <span class="ma-ley ma-ley--vivo"><i></i>En vivo</span>
        <span class="ma-ley ma-ley--pasado"><?= UI::iconoDS('check', 14) ?>Ya pasó</span>
        <?php if ($miN): ?><span class="ma-ley ma-ley--mio"><i></i>Tuyo</span><?php endif; ?>
        <?php foreach ($salas as $sk => $s): ?><span class="ma-ley ma-ley--<?= MesaAyuda::tono($sk) ?>"><i></i><?= e($s['nombre'] ?? $sk) ?></span><?php endforeach; ?>
      </div>
      <?php if ($miN): ?>
      <div class="mc-tabs mc-tabs--segmented mc-tabs--sm" role="group" aria-label="Qué turnos resaltar">
        <button type="button" class="mc-tab is-active" data-ma-filtro="todos" aria-pressed="true">Todos</button>
        <button type="button" class="mc-tab" data-ma-filtro="mios" aria-pressed="false">Mis turnos</button>
      </div>
      <?php endif; ?>
    </header>
    <div class="mc-card__body ma-cron__body">
      <?php if (!$turnos): ?>
      <div class="mc-empty mc-empty--sm"><span class="mc-empty__tile mc-tile mc-tile--petroleo"><?= UI::iconoDS('agenda', 22) ?></span>
        <p class="mc-empty__title">Todavía no hay turnos</p><p class="mc-empty__desc">Cuando la coordinación cargue el cronograma, aparece aquí.</p></div>
      <?php else:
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
          <div class="ma-dia is-sin"><p class="ma-dia__cab"><span><?= $dw ?> <b class="mc-num"><?= (int)date('j', strtotime($f)) ?></b></span></p><p class="ma-dia__sin">Sin mesa</p></div>
          <?php continue; endif; ?>
          <div class="ma-dia<?= $f === $hoy ? ' is-hoy' : '' ?><?= $f < $hoy ? ' is-pasado' : '' ?>"<?= $f === $hoy ? ' id="hoy"' : '' ?>>
            <p class="ma-dia__cab"><span><?= $dw ?> <b class="mc-num"><?= (int)date('j', strtotime($f)) ?></b></span><?php if ($f === $hoy): ?><span class="ma-dia__hoy">Hoy</span><?php endif; ?></p>
            <?php foreach ($salas as $sk => $s): if (empty($porDia[$f][$sk])) continue; ?>
            <div class="ma-dia__sala ma-tono--<?= MesaAyuda::tono($sk) ?>">
              <p class="ma-dia__sala-n"><i></i><?= e($s['nombre'] ?? $sk) ?></p>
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
      <?php endforeach; endif; ?>
    </div>
  </section>

  <!-- Los responsables y sus cuentas -->
  <section class="mc-card ma-resp-card">
    <header class="mc-card__head">
      <div class="mc-card__titles"><h2 class="mc-card__title">Responsables</h2>
        <p class="mc-card__sub">Cada uno entra a Teams con su cuenta de la mesa<?= $verClave && $c['clave'] !== '' ? '; la clave provisional es la misma para todas' : '' ?>.</p></div>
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
<script src="<?= asset('assets/mesa.js') ?>" defer></script>
<?php UI::fin(); ?>
