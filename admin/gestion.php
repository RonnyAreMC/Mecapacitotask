<?php
/**
 * Panel de gestión: rendimiento de los últimos 7 días de la gente que uno lleva.
 * Para coordinación (su equipo), subgerencia y gerencia (todos). Es la vista rápida
 * del día a día; el informe formal es mensual y firmado (Firma de documentos).
 *
 * Lógica: lib/dashboard/Gestion.php · estilos: admin.css («Panel de gestión»).
 */
require_once __DIR__ . '/lib/core/bootstrap.php';
require_once __DIR__ . '/lib/team/Perfiles.php';
require_once __DIR__ . '/lib/dashboard/Gestion.php';
$yo = Auth::usuario();
if (!$yo) redirigir('login.php');
if (!Perfiles::puedePlanificar($yo)) redirigir('index.php', 'El panel de gestión es de coordinación, subgerencia y gerencia.', 'info');

$g = Gestion::rendimiento($yo);
$r = $g['resumen'];
$miembros = (new MiembroRepo())->mapa();

UI::inicio('Panel de gestión', 'gestion');
UI::cabecera('<span class="cl-titulo-ico" style="background:var(--tone-azul-bg,#E8F0FE)" aria-hidden="true">' . UI::iconoDS('reportes', 30) . '</span><span class="text-secondary">Panel</span> de gestión',
    'Rendimiento de los últimos 7 días de tu gente: quién hizo cuánto, quién está cargado y quién lleva días sin moverse.');
?>
<div class="ds cl gx">

  <?php if (!$r['personas']): ?>
  <section class="mc-card">
    <?= UI::vacioDS('nexo:pensando', 'Todavía no hay gente que mostrar', 'Aquí sale el rendimiento de tu equipo. Si eres coordinación, tu equipo; si eres dirección, todos.', '', 'md', false) ?>
  </section>
  <?php else: ?>

  <div class="gx-cifras">
    <div class="gx-cifra"><b><?= (int)$r['personas'] ?></b><span>personas</span></div>
    <div class="gx-cifra gx-cifra--verde"><b><?= (int)$r['hechas7'] ?></b><span>tareas hechas (7 días)</span></div>
    <div class="gx-cifra<?= $r['atrasadas'] ? ' gx-cifra--rojo' : '' ?>"><b><?= (int)$r['atrasadas'] ?></b><span>tareas atrasadas</span></div>
    <div class="gx-cifra<?= $r['sinMovimiento'] ? ' gx-cifra--ambar' : '' ?>"><b><?= (int)$r['sinMovimiento'] ?></b><span>sin moverse (7 días)</span></div>
  </div>

  <?php
  // Datos para los gráficos: todas las personas (sin el que mira repetido)
  $todas = [];
  foreach ($g['grupos'] as $filas) foreach ($filas as $f) $todas[] = $f;
  $topTareas = $todas; usort($topTareas, fn($a, $b) => $b['hechas7'] <=> $a['hechas7']);
  $topTareas = array_slice(array_filter($topTareas, fn($f) => $f['hechas7'] > 0), 0, 15);
  $topReqs = array_filter($todas, fn($f) => $f['reqAbiertos'] > 0); usort($topReqs, fn($a, $b) => $b['reqAbiertos'] <=> $a['reqAbiertos']);
  $topReqs = array_slice($topReqs, 0, 15);
  $serie = fn($filas, $campo) => array_map(fn($f) => [$f['nombre'], (int)$f[$campo]], $filas);
  ?>
  <?php if ($topTareas || $topReqs): ?>
  <section class="mc-card cl-sec gx-graficos" aria-label="Gráficos">
    <header class="cl-sec__cab">
      <h2 class="pe-h2"><span class="mc-tile mc-tile--verde" aria-hidden="true"><?= UI::iconoDS('progreso', 18) ?></span> En números</h2>
      <p>Tareas cumplidas en los últimos 7 días y requerimientos sueltos abiertos, por persona.</p>
    </header>
    <div class="gx-graf-par">
      <?php if ($topTareas): ?>
      <div class="gx-graf" data-gx-chart="<?= e(json_encode(['titulo' => 'Tareas cumplidas (7 días)', 'color' => '#1E9E62', 'datos' => $serie($topTareas, 'hechas7')], JSON_UNESCAPED_UNICODE)) ?>" data-apex="<?= e(asset('assets/apexcharts.min.js')) ?>"></div>
      <?php endif; ?>
      <?php if ($topReqs): ?>
      <div class="gx-graf" data-gx-chart="<?= e(json_encode(['titulo' => 'Requerimientos sueltos abiertos', 'color' => '#2970EB', 'datos' => $serie($topReqs, 'reqAbiertos')], JSON_UNESCAPED_UNICODE)) ?>" data-apex="<?= e(asset('assets/apexcharts.min.js')) ?>"></div>
      <?php else: ?>
      <p class="cl-sec__vacio">No hay requerimientos sueltos abiertos en tu equipo.</p>
      <?php endif; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php // Ranking: quién más movió esta semana (toda la gente junta)
  $ranking = $todas; usort($ranking, fn($a, $b) => [$b['actividad'], $b['hechas7']] <=> [$a['actividad'], $a['hechas7']]);
  $ranking = array_slice($ranking, 0, 12);
  if (count($todas) > 2 && $ranking[0]['actividad'] > 0): ?>
  <section class="mc-card cl-sec gx-rank" aria-labelledby="gx-rank-t">
    <header class="cl-sec__cab"><h2 class="pe-h2" id="gx-rank-t"><span class="mc-tile mc-tile--amarillo" aria-hidden="true"><?= UI::iconoDS('trofeo', 18) ?></span> Ranking de actividad (7 días)</h2>
      <p>Quién más movió esta semana: tareas hechas, historias de usuario y reuniones. Toca a cualquiera para ver su detalle.</p></header>
    <ol class="gx-rank__lista">
      <?php foreach ($ranking as $i => $f): ?>
      <li class="gx-rank__fila" tabindex="0" data-href="gestion_persona.php?id=<?= (int)$f['id'] ?>">
        <span class="gx-rank__pos gx-rank__pos--<?= $i < 3 ? ($i + 1) : 'x' ?>"><?= $i + 1 ?></span>
        <?= isset($miembros[$f['id']]) ? UI::avatar($miembros[$f['id']], 30) : '' ?>
        <a class="gx-rank__nom" href="gestion_persona.php?id=<?= (int)$f['id'] ?>"><?= e($f['nombre']) ?></a>
        <span class="gx-rank__cifras">
          <b><?= (int)$f['hechas7'] ?></b> hechas<?php if ($f['hu7']): ?> · <b><?= (int)$f['hu7'] ?></b> HU<?php endif; ?> · <b><?= (int)$f['reuniones7'] ?></b> reuniones
        </span>
      </li>
      <?php endforeach; ?>
    </ol>
  </section>
  <?php endif; ?>

  <?php foreach ($g['grupos'] as $titulo => $filas): ?>
  <section class="mc-card cl-sec" aria-label="<?= e($titulo) ?>">
    <header class="cl-sec__cab">
      <h2 class="pe-h2"><span class="mc-tile mc-tile--azul" aria-hidden="true"><?= UI::iconoDS('usuarios', 18) ?></span> <?= e($titulo) ?> <span class="gx-n"><?= count($filas) ?></span></h2>
      <p>Ordenados de quien menos movió esta semana hacia arriba.</p>
    </header>
    <div class="gx-tabla" role="table">
      <div class="gx-tr gx-tr--cab" role="row"><span>Persona</span><span>Hechas 7d</span><span>En curso</span><span>Abiertas</span><span>Atrasadas</span><span>Reuniones</span><span>Últim. actividad</span></div>
      <?php foreach ($filas as $f): ?>
      <div class="gx-tr gx-tr--click<?= $f['sinMov'] ? ' gx-tr--quieto' : ($f['cargado'] ? ' gx-tr--cargado' : '') ?>" role="row" tabindex="0" data-href="gestion_persona.php?id=<?= (int)$f['id'] ?>">
        <span class="gx-persona" data-c="Persona">
          <?= isset($miembros[$f['id']]) ? UI::avatar($miembros[$f['id']], 28) : '' ?>
          <a class="gx-persona__nom" href="gestion_persona.php?id=<?= (int)$f['id'] ?>"><?= e($f['nombre']) ?></a>
          <?php if ($f['flojo']): ?><span class="gx-tag gx-tag--ambar">bajo</span><?php elseif ($f['cargado']): ?><span class="gx-tag gx-tag--rojo">cargado</span><?php endif; ?>
        </span>
        <span data-c="Hechas 7d"><b class="gx-num<?= $f['hechas7'] === 0 ? ' gx-cero' : '' ?>"><?= (int)$f['hechas7'] ?></b><?php if ($f['hu7']): ?> <small>+<?= (int)$f['hu7'] ?> HU</small><?php endif; ?></span>
        <span data-c="En curso"><?= (int)$f['enCurso'] ?></span>
        <span data-c="Abiertas"><?= (int)$f['abiertas'] ?><?php if ($f['reqAbiertos']): ?> <small><?= (int)$f['reqAbiertos'] ?> req</small><?php endif; ?></span>
        <span data-c="Atrasadas"><b class="<?= $f['atrasadas'] ? 'gx-mal' : '' ?>"><?= (int)$f['atrasadas'] ?></b></span>
        <span data-c="Reuniones"><?= (int)$f['reuniones7'] ?></span>
        <span data-c="Últim. actividad" class="<?= $f['sinMov'] ? 'gx-mal' : '' ?>"><?= e(Gestion::cuando((string)$f['ultimo'])) ?></span>
      </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endforeach; ?>

  <p class="cd-pie">Últimos 7 días (desde el <?= e(date('d/m', strtotime($g['hace7']))) ?>). «Bajo» = poco movimiento con trabajo pendiente; «cargado» = muchas tareas abiertas o atrasadas. El informe formal es mensual y firmado, en Firma de documentos.</p>
  <?php endif; ?>
</div>
<script src="<?= asset('assets/gestion.js') ?>" defer></script>
<?php UI::fin(); ?>
