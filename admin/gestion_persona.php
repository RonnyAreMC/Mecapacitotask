<?php
/**
 * Panel de gestión · detalle de una persona: su trabajo de los últimos 30 días con
 * datos del Hub — commits y en qué proyectos contribuye, tareas cerradas y en curso,
 * requerimientos y reuniones. Lo ven coordinación (su equipo), subgerencia y gerencia.
 *
 * Reusa InformeSemanal::datos(). Vuelve a gestion.php.
 */
require_once __DIR__ . '/lib/core/bootstrap.php';
require_once __DIR__ . '/lib/team/Perfiles.php';
require_once __DIR__ . '/lib/dashboard/Gestion.php';
require_once __DIR__ . '/lib/firmas/InformeSemanal.php';
$yo = Auth::usuario();
if (!$yo) redirigir('login.php');
if (!Perfiles::puedePlanificar($yo)) redirigir('index.php', 'El panel de gestión es de coordinación, subgerencia y gerencia.', 'info');

$miembros = (new MiembroRepo())->mapa();
$pid = (int)($_GET['id'] ?? 0);
$m = $miembros[$pid] ?? null;
$visibles = array_keys(Perfiles::gente($yo, $miembros));
$puede = $m && !MiembroRepo::deBaja($m) && (Auth::esAdmin() || Perfiles::esDireccion($yo) || in_array($pid, $visibles, true) || $pid === (int)$yo['id']);
if (!$puede) redirigir('gestion.php', 'Esa persona no está en tu equipo.', 'info');

// Últimos 30 días
$ini = date('Y-m-d', strtotime('-30 days'));
$hoy = date('Y-m-d');
$per = ['desde' => $ini, 'hasta' => $hoy, 'lunes' => $ini, 'viernes' => $hoy, 'clave' => '', 'texto' => 'los últimos 30 días'];
$d = InformeSemanal::datos($m, $per);

$nCommits = array_sum(array_map(fn($p) => (int)$p['commits'], $d['commits_proyecto']));
$reuAsis = count(array_filter($d['reuniones'], fn($r) => $r['asistio']));
$equipos = Catalogo::equipos();
$eq = MiembroRepo::equipoDe($m);
$cargo = Perfiles::cargo($m) !== '' ? Perfiles::nombreCargo(Perfiles::cargo($m)) : ($equipos[$eq][0] ?? '');

UI::inicio('Gestión · ' . $m['nombre'], 'gestion');
UI::cabecera('<a class="ph-back" href="gestion.php">' . UI::iconoDS('chevron-izq', 16) . ' Panel de gestión</a><br>' . e($m['nombre']),
    'Su trabajo de los últimos 30 días, con datos del Hub.');
?>
<div class="ds cl gx gxd">

  <section class="mc-card gxd-cab">
    <?= UI::avatar($m, 56) ?>
    <div class="gxd-cab__txt">
      <b><?= e($m['nombre']) ?></b>
      <small><?= e(trim($cargo . ($eq && $equipos[$eq][0] !== $cargo ? ' · ' . $equipos[$eq][0] : ''), ' ·')) ?></small>
    </div>
  </section>

  <div class="gx-cifras gxd-kpi">
    <div class="gx-cifra"><b><?= $d['sin_commits'] ? '—' : (int)$nCommits ?></b><span>commits</span></div>
    <div class="gx-cifra"><b><?= count($d['commits_proyecto']) ?></b><span>proyectos</span></div>
    <div class="gx-cifra gx-cifra--verde"><b><?= (int)$d['n_tareas'] ?></b><span>tareas cerradas</span></div>
    <div class="gx-cifra"><b><?= count($d['curso']) ?></b><span>en curso</span></div>
    <div class="gx-cifra"><b><?= (int)$d['n_reqs'] ?></b><span>requerimientos</span></div>
    <div class="gx-cifra"><b><?= $reuAsis ?>/<?= count($d['reuniones']) ?></b><span>reuniones</span></div>
  </div>

  <section class="mc-card cl-sec" aria-labelledby="gxd-proy">
    <header class="cl-sec__cab"><h2 class="pe-h2" id="gxd-proy"><span class="mc-tile mc-tile--azul" aria-hidden="true"><?= UI::iconoDS('gitlab', 18) ?></span> Proyectos a los que contribuye</h2>
      <p>Commits de los últimos 30 días en los repos de sus proyectos.</p></header>
    <?php if ($d['commits_proyecto']): ?>
    <ul class="cd-lista">
      <?php foreach ($d['commits_proyecto'] as $p): ?>
      <li class="cd-fila"><b><?= e((string)$p['proyecto']) ?> <span class="gx-tag gx-tag--azul"><?= (int)$p['commits'] ?> commits</span></b>
        <small><?= e((string)$p['repos']) ?><?= ($p['ultimo'] ?? '') !== '' ? ' · último ' . e((string)$p['ultimo']) : '' ?></small></li>
      <?php endforeach; ?>
    </ul>
    <?php else: ?><p class="cl-sec__vacio"><?= e((string)($d['commits_nota'] ?: ($d['sin_commits'] ? 'Sus repositorios no los lee el Hub (correo institucional o equipo de diseño).' : 'Sin commits en los últimos 30 días.'))) ?></p><?php endif; ?>
  </section>

  <div class="gxd-par">
    <section class="mc-card cl-sec">
      <header class="cl-sec__cab"><h2 class="pe-h2"><span class="mc-tile mc-tile--verde" aria-hidden="true"><?= UI::iconoDS('check', 18) ?></span> Tareas cerradas</h2></header>
      <?php if ($d['hechas']): ?><ul class="cd-lista"><?php foreach (array_slice($d['hechas'], 0, 20) as $h): ?>
        <li class="cd-fila"><b><?= e((string)$h['actividad']) ?></b><small><?= e((string)$h['origen']) ?> · <?= e((string)$h['fecha']) ?></small></li>
      <?php endforeach; ?></ul><?php else: ?><p class="cl-sec__vacio">Sin tareas cerradas en los últimos 30 días.</p><?php endif; ?>
    </section>
    <section class="mc-card cl-sec">
      <header class="cl-sec__cab"><h2 class="pe-h2"><span class="mc-tile mc-tile--naranja" aria-hidden="true"><?= UI::iconoDS('reloj', 18) ?></span> En curso</h2></header>
      <?php if ($d['curso']): ?><ul class="cd-lista"><?php foreach (array_slice($d['curso'], 0, 20) as $c): ?>
        <li class="cd-fila"><b><?= e((string)$c['titulo']) ?></b><small><?= e((string)($c['origen'] ?: 'Tarea')) ?><?= ($c['limite'] ?? '') !== '' ? ' · entrega ' . e(date('d/m', strtotime((string)$c['limite']))) : '' ?></small></li>
      <?php endforeach; ?></ul><?php else: ?><p class="cl-sec__vacio">Nada en curso.</p><?php endif; ?>
    </section>
  </div>

  <?php if ($d['commits']): ?>
  <section class="mc-card cl-sec">
    <header class="cl-sec__cab"><h2 class="pe-h2"><span class="mc-tile mc-tile--cian" aria-hidden="true"><?= UI::iconoDS('codigo', 18) ?></span> Últimos commits</h2></header>
    <ul class="cd-lista"><?php foreach (array_slice($d['commits'], 0, 15) as $c): ?>
      <li class="cd-fila"><b><?= e((string)$c['mensaje']) ?></b><small><?= e((string)$c['proyecto']) ?> · <?= e((string)$c['fecha']) ?></small></li>
    <?php endforeach; ?></ul>
  </section>
  <?php endif; ?>

  <p class="cd-pie">Datos del <?= e(date('d/m', strtotime($ini))) ?> al <?= e(date('d/m', strtotime($hoy))) ?>. Los commits salen de los repos de GitLab/GitHub de sus proyectos, cruzados por sus identidades de Git.</p>
</div>
<?php UI::fin(); ?>
