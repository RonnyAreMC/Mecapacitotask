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

  <?php foreach ($g['grupos'] as $titulo => $filas): ?>
  <section class="mc-card cl-sec" aria-label="<?= e($titulo) ?>">
    <header class="cl-sec__cab">
      <h2 class="pe-h2"><span class="mc-tile mc-tile--azul" aria-hidden="true"><?= UI::iconoDS('usuarios', 18) ?></span> <?= e($titulo) ?> <span class="gx-n"><?= count($filas) ?></span></h2>
      <p>Ordenados de quien menos movió esta semana hacia arriba.</p>
    </header>
    <div class="gx-tabla" role="table">
      <div class="gx-tr gx-tr--cab" role="row"><span>Persona</span><span>Hechas 7d</span><span>En curso</span><span>Abiertas</span><span>Atrasadas</span><span>Reuniones</span><span>Últim. actividad</span></div>
      <?php foreach ($filas as $f): ?>
      <div class="gx-tr<?= $f['sinMov'] ? ' gx-tr--quieto' : ($f['cargado'] ? ' gx-tr--cargado' : '') ?>" role="row">
        <span class="gx-persona" data-c="Persona">
          <?= isset($miembros[$f['id']]) ? UI::avatar($miembros[$f['id']], 28) : '' ?>
          <b><?= e($f['nombre']) ?></b>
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
<?php UI::fin(); ?>
