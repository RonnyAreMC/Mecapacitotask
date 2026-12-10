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

$subt = trim($cargo . ($eq && ($equipos[$eq][0] ?? '') !== $cargo ? ' · ' . ($equipos[$eq][0] ?? '') : ''), ' ·');
UI::inicio('Gestión · ' . $m['nombre'], 'gestion');
echo '<a class="ph-back gxd-volver" href="gestion.php">' . UI::iconoDS('chevron-izq', 16) . ' Panel de gestión</a>';
UI::cabecera('<span class="gxd-head">' . UI::avatar($m, 48) . '<span>' . e($m['nombre']) . '</span></span>',
    'Su trabajo de los últimos 30 días, con datos del Hub' . ($subt !== '' ? ' · ' . $subt : '') . '.');
?>
<div class="ds cl gx gxd">

  <div class="gx-cifras gxd-kpi">
    <div class="gx-cifra"><b><?= $d['sin_commits'] ? '—' : (int)$nCommits ?></b><span>commits</span></div>
    <div class="gx-cifra"><b><?= count($d['commits_proyecto']) ?></b><span>proyectos</span></div>
    <div class="gx-cifra gx-cifra--verde"><b><?= (int)$d['n_tareas'] ?></b><span>tareas cerradas</span></div>
    <div class="gx-cifra"><b><?= count($d['curso']) ?></b><span>en curso</span></div>
    <div class="gx-cifra"><b><?= (int)$d['n_reqs'] ?></b><span>requerimientos</span></div>
    <div class="gx-cifra"><b><?= $reuAsis ?>/<?= count($d['reuniones']) ?></b><span>reuniones</span></div>
  </div>

  <?php
  // Una tabla con paginador (lib: assets/gestion.js, [data-gx-paginar])
  $tabla = function (string $ico, string $tono, string $titulo, string $sub, array $cabs, array $filas, string $vacio, int $por = 10) {
      ob_start(); ?>
    <section class="mc-card cl-sec">
      <header class="cl-sec__cab"><h2 class="pe-h2"><span class="mc-tile mc-tile--<?= e($tono) ?>" aria-hidden="true"><?= UI::iconoDS($ico, 18) ?></span> <?= e($titulo) ?><?= $filas ? ' <span class="gx-n">' . count($filas) . '</span>' : '' ?></h2><?= $sub !== '' ? '<p>' . e($sub) . '</p>' : '' ?></header>
      <?php if ($filas): ?>
      <div class="mc-table gx-tabla"><div class="mc-table__scroll"><table class="mc-table__table">
        <thead><tr><?php foreach ($cabs as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr></thead>
        <tbody data-gx-paginar="<?= (int)$por ?>">
          <?php foreach ($filas as $fila): ?><tr><?php foreach ($fila as $cel): ?><td><?= $cel ?></td><?php endforeach; ?></tr><?php endforeach; ?>
        </tbody>
      </table></div></div>
      <?php else: ?><p class="cl-sec__vacio"><?= e($vacio) ?></p><?php endif; ?>
    </section>
  <?php return ob_get_clean(); };

  // Proyectos a los que contribuye
  echo $tabla('gitlab', 'azul', 'Proyectos a los que contribuye', 'Commits de los últimos 30 días en los repos de sus proyectos.',
    ['Proyecto', 'Repos', 'Commits', 'Último'],
    array_map(fn($p) => ['<b>' . e((string)$p['proyecto']) . '</b>', e((string)$p['repos']), '<b>' . (int)$p['commits'] . '</b>', e((string)($p['ultimo'] ?? '—'))], $d['commits_proyecto']),
    $d['commits_nota'] ?: ($d['sin_commits'] ? 'Sus repositorios no los lee el Hub (correo institucional o equipo de diseño).' : 'Sin commits en los últimos 30 días.'));

  // Tareas cerradas
  echo $tabla('check', 'verde', 'Tareas cerradas', '', ['Tarea', 'Origen', 'Fecha'],
    array_map(fn($h) => [e((string)$h['actividad']), e((string)$h['origen']), e((string)$h['fecha'])], $d['hechas']),
    'Sin tareas cerradas en los últimos 30 días.');

  // En curso
  echo $tabla('reloj', 'naranja', 'En curso', '', ['Tarea', 'Origen', 'Entrega'],
    array_map(fn($c) => [e((string)$c['titulo']), e((string)($c['origen'] ?: 'Tarea')), ($c['limite'] ?? '') !== '' ? e(date('d/m/Y', strtotime((string)$c['limite']))) : '—'], $d['curso']),
    'Nada en curso.');

  // Últimos commits (detalle)
  if ($d['commits']) echo $tabla('codigo', 'cian', 'Últimos commits', 'Hasta los 30 más recientes.', ['Fecha', 'Proyecto', 'Mensaje'],
    array_map(fn($c) => [e((string)$c['fecha']), e((string)$c['proyecto']), e((string)$c['mensaje'])], $d['commits']), '', 12);
  ?>

  <p class="cd-pie">Datos del <?= e(date('d/m', strtotime($ini))) ?> al <?= e(date('d/m', strtotime($hoy))) ?>. Los commits salen de los repos de GitLab/GitHub de sus proyectos, cruzados por sus identidades de Git.</p>
</div>
<script src="<?= asset('assets/gestion.js') ?>" defer></script>
<?php UI::fin(); ?>
