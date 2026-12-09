<?php
/**
 * Cuidado del código: señales de que alguien podría estar llevándose los repos, para
 * administración y gerencia. Solo detecta e identifica quién; no bloquea ni trae código.
 *
 * Lógica y datos: lib/security/Codigo.php (GitLab admin + copias locales por el token).
 * Estilos: admin.css («Cuidado del código»).
 */
require_once __DIR__ . '/lib/core/bootstrap.php';
require_once __DIR__ . '/lib/team/Perfiles.php';
require_once __DIR__ . '/lib/security/Codigo.php';
$yo = Auth::usuario();
if (!$yo) redirigir('login.php');
if (!Auth::esAdmin() && !in_array(Perfiles::cargo($yo), ['gerencia', 'subgerencia'], true))
    redirigir('index.php', 'El cuidado del código lo ven administración y gerencia.', 'info');
$esAdmin = Auth::esAdmin();

require_once __DIR__ . '/lib/security/Secretos.php';
$foto = Codigo::snapshot();
$secretos = Secretos::hallazgos();
$locales = Codigo::copiasLocales();
$miembros = (new MiembroRepo())->mapa();
$senales = (array)($foto['senales'] ?? []);
$altas = array_filter($senales, fn($x) => ($x['nivel'] ?? '') === 'alto');
$tono = fn(string $n) => $n === 'alto' ? 'rosa' : 'ambar';
$fecha = fn(string $f) => $f !== '' ? date('d/m/Y', strtotime($f)) : '—';

$acciones = ($esAdmin ? '<form method="post" action="actions.php" style="display:inline"><input type="hidden" name="accion" value="codigo_refrescar">'
        . '<button class="mc-iconbtn mc-iconbtn--tinte" aria-label="Revisar ahora" data-ds-tip="Revisar GitLab ahora">' . UI::iconoDS('reintentar', 20) . '</button></form>' : '')
    . '<button type="button" class="mc-iconbtn mc-iconbtn--tinte" data-cl-abrir="dlg-cd-info" aria-label="Qué se mira y qué no" data-ds-tip="Qué se mira y qué no">' . UI::iconoDS('info', 20) . '</button>';

UI::inicio('Cuidado del código', 'codigo');
UI::cabecera('<span class="cl-titulo-ico cd-titulo-ico" aria-hidden="true">' . UI::iconoDS('candado', 30) . '</span><span class="text-secondary">Cuidado</span> del código',
    'Señales de que alguien podría llevarse los repos. Solo avisa; no bloquea nada ni trae código.', $acciones);
?>
<div class="ds cl cd">

  <?php if (!Codigo::activo()): ?>
  <section class="mc-card">
    <?= UI::vacioDS('nexo:pensando', 'Falta conectar GitLab',
        'Esto lee el GitLab de la empresa con el token de administrador. Config el token y el host en Ajustes → APIs (gitlab_token y gitlab_host).', '', 'md', false) ?>
  </section>
  <?php else: ?>

  <?php // Secretos en el código (lo más serio: va primero) ?>
  <?php if ($secretos): ?>
  <section class="mc-card cl-sec" aria-labelledby="cd-sec-t">
    <header class="cl-sec__cab">
      <h2 class="pe-h2" id="cd-sec-t"><span class="mc-tile cl-tile-claude" style="background:#FFE4E6" aria-hidden="true"><?= UI::iconoDS('candado', 18) ?></span> Secretos en el código</h2>
      <p>Claves, tokens o archivos de variables (.env) que se subieron en algún commit. Lo que aparece es una muestra tapada; cámbialos y sácalos del repo.</p>
    </header>
    <ul class="cd-lista">
      <?php foreach ($secretos as $h): ?>
      <li class="cd-fila">
        <b><span class="cd-nivel cd-nivel--<?= $tono((string)($h['nivel'] ?? 'medio')) ?>"><?= ($h['nivel'] ?? '') === 'alto' ? 'Fuerte' : 'Revisar' ?></span><?= e((string)$h['etiqueta']) ?><?php if (($h['muestra'] ?? '') !== ''): ?> <code class="cd-muestra"><?= e((string)$h['muestra']) ?></code><?php endif; ?></b>
        <small><?= e((string)$h['proyecto']) ?> · <code><?= e((string)$h['archivo']) ?></code><?= ($h['autor'] ?? '') !== '' ? ' · ' . e((string)$h['autor']) : '' ?><?= ($h['fecha'] ?? '') !== '' ? ' · ' . e($fecha((string)$h['fecha'])) : '' ?><?php if (($h['url'] ?? '') !== ''): ?> · <a href="<?= e((string)$h['url']) ?>" target="_blank" rel="noopener">ver el commit</a><?php endif; ?></small>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <?php // Señales ?>
  <section class="mc-card cl-sec" aria-labelledby="cd-sen-t">
    <header class="cl-sec__cab">
      <h2 class="pe-h2" id="cd-sen-t"><span class="mc-tile mc-tile--naranja" aria-hidden="true"><?= UI::iconoDS('bandera', 18) ?></span> Señales para mirar</h2>
      <p><?= $altas ? count($altas) . ' fuerte' . (count($altas) === 1 ? '' : 's') . ' · ' : '' ?><?= count($senales) ?> en total. Una señal no es una acusación: es algo para revisar.</p>
    </header>
    <?php if ($senales): ?>
    <ul class="cd-lista">
      <?php foreach (array_slice($senales, 0, 40) as $x): ?>
      <li class="cd-fila">
        <b><span class="cd-nivel cd-nivel--<?= $tono((string)$x['nivel']) ?>"><?= ($x['nivel'] ?? '') === 'alto' ? 'Fuerte' : 'Revisar' ?></span><?= e((string)$x['titulo']) ?></b>
        <small><?= e((string)$x['detalle']) ?><?php if (!empty($x['url'])): ?> · <a href="<?= e((string)$x['url']) ?>" target="_blank" rel="noopener">ver en GitLab</a><?php endif; ?></small>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php else: ?>
    <p class="cl-sec__vacio">Sin señales por ahora. Aquí saldrían llaves SSH nuevas, tokens que bajan el repo, forks a espacios personales y copias de más en una máquina.</p>
    <?php endif; ?>
  </section>

  <?php // Copias en las máquinas (por el token del panel) ?>
  <section class="mc-card cl-sec" aria-labelledby="cd-loc-t">
    <header class="cl-sec__cab">
      <h2 class="pe-h2" id="cd-loc-t"><span class="mc-tile mc-tile--azul" aria-hidden="true"><?= UI::iconoDS('computadora', 18) ?></span> Copias en las máquinas</h2>
      <p>Cuántas copias de los repos de la empresa tiene cada quien en su computadora. Solo el número y el nombre, con su permiso.</p>
    </header>
    <?php if ($locales): ?>
    <div class="cd-maquinas">
      <?php foreach ($locales as $l): ?>
      <article class="cd-maquina">
        <header>
          <?= isset($miembros[$l['mid']]) ? UI::avatar($miembros[$l['mid']], 30) : '' ?>
          <b><?= e($l['persona'] !== '' ? $l['persona'] : '#' . $l['mid']) ?></b>
          <span class="rs-tag rs-tag--<?= $l['total'] >= 6 ? 'rosa' : 'azul' ?>"><?= (int)$l['total'] ?> copias</span>
        </header>
        <ul>
          <?php foreach ($l['repos'] as $r): ?>
          <li><span class="cd-repo"><?= e((string)($r['slug'] ?? '')) ?></span><b><?= (int)($r['copias'] ?? 0) ?></b></li>
          <?php endforeach; ?>
        </ul>
        <small><?= e(Codigo::hace((int)$l['en'])) ?></small>
      </article>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <p class="cl-sec__vacio">Todavía no reporta ninguna máquina. Llega con el reporte de uso de Claude (una vez al día) de quienes lo tienen activo.</p>
    <?php endif; ?>
  </section>

  <?php // Tokens de acceso ?>
  <?php $tokens = (array)($foto['tokens'] ?? []); usort($tokens, fn($a, $b) => strcmp((string)($b['creado'] ?? ''), (string)($a['creado'] ?? ''))); ?>
  <section class="mc-card cl-sec" aria-labelledby="cd-tok-t">
    <header class="cl-sec__cab">
      <h2 class="pe-h2" id="cd-tok-t"><span class="mc-tile mc-tile--naranja" aria-hidden="true"><?= UI::iconoDS('api', 18) ?></span> Tokens de acceso</h2>
      <p>Los que pueden leer o escribir el repo están marcados: son los que sirven para bajar código sin la contraseña.</p>
    </header>
    <?php if ($tokens): ?>
    <div class="cd-tabla" role="table">
      <div class="cd-tr cd-tr--cab" role="row"><span>Nombre</span><span>De</span><span>Permisos</span><span>Creado</span><span>Último uso</span><span>Vence</span></div>
      <?php foreach (array_slice($tokens, 0, 60) as $t): $repo = !empty($t['repo']); ?>
      <div class="cd-tr<?= !empty($t['bloqueado']) ? ' cd-tr--repo' : ($repo ? ' cd-tr--repo' : '') ?>" role="row">
        <span data-c="Nombre"><?= $repo ? UI::iconoDS('candado', 14) : '' ?> <?= e((string)$t['nombre']) ?></span>
        <span data-c="De"><?= e((string)$t['quien']) ?><?= !empty($t['bloqueado']) ? ' <b class="cd-sin">bloqueado</b>' : '' ?></span>
        <span data-c="Permisos"><?= e(implode(', ', (array)$t['scopes'])) ?: '—' ?></span>
        <span data-c="Creado"><?= e($fecha((string)$t['creado'])) ?></span>
        <span data-c="Último uso"><?= e($fecha((string)$t['ultimo'])) ?></span>
        <span data-c="Vence"><?= ($t['vence'] ?? '') === '' ? '<b class="cd-sin">sin vencimiento</b>' : e($fecha((string)$t['vence'])) ?></span>
      </div>
      <?php endforeach; ?>
    </div>
    <?php else: ?><p class="cl-sec__vacio">No hay tokens de acceso activos.</p><?php endif; ?>
  </section>

  <?php // Forks ?>
  <?php $forks = (array)($foto['forks'] ?? []); ?>
  <?php if ($forks): ?>
  <section class="mc-card cl-sec" aria-labelledby="cd-fork-t">
    <header class="cl-sec__cab">
      <h2 class="pe-h2" id="cd-fork-t"><span class="mc-tile mc-tile--cian" aria-hidden="true"><?= UI::iconoDS('duplicar', 18) ?></span> Forks (copias del repo en GitLab)</h2>
      <p>Las que están en un espacio personal pesan más: es una copia del repo fuera de su grupo.</p>
    </header>
    <div class="cd-tabla" role="table">
      <div class="cd-tr cd-tr--cab cd-tr--f" role="row"><span>Copia</span><span>Del repo</span><span>De</span><span>Creado</span></div>
      <?php foreach ($forks as $f): ?>
      <div class="cd-tr cd-tr--f<?= !empty($f['personal']) ? ' cd-tr--repo' : '' ?>" role="row">
        <span data-c="Copia"><?= !empty($f['personal']) ? UI::iconoDS('perfil', 14) : '' ?> <a href="<?= e((string)$f['url']) ?>" target="_blank" rel="noopener"><?= e((string)$f['proyecto']) ?></a></span>
        <span data-c="Del repo"><?= e((string)$f['de']) ?></span>
        <span data-c="De"><?= e((string)($f['quien'] ?? '')) ?></span>
        <span data-c="Creado"><?= e($fecha((string)$f['creado'])) ?></span>
      </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <p class="cd-pie">
    <?= $foto ? 'Datos de GitLab (' . e((string)($foto['host'] ?? '')) . ') ' . e(Codigo::hace((int)($foto['en'] ?? 0))) . ' · ' . (int)($foto['n']['usuarios'] ?? 0) . ' usuarios, ' . (int)($foto['n']['llaves'] ?? 0) . ' llaves, ' . (int)($foto['n']['tokens'] ?? 0) . ' tokens.'
        : 'Todavía sin datos de GitLab: se refrescan cada hora.' ?>
    El conteo de clones del servidor no está en la API de esta edición de GitLab; eso vive en los registros del servidor.
  </p>
  <?php endif; ?>
</div>

<dialog class="ds-modal cl-dlg" id="dlg-cd-info" aria-labelledby="dlg-cd-info-t">
  <div class="ds">
    <header class="ds-modal__head">
      <span class="mc-tile mc-tile--sm mc-tile--azul"><?= UI::iconoDS('info', 18) ?></span>
      <div><h2 class="ds-modal__title" id="dlg-cd-info-t">Qué se mira y qué no</h2>
        <p class="ds-modal__sub">Para cuidar el código sin vigilar a las personas.</p></div>
      <button type="button" class="mc-iconbtn mc-iconbtn--sm" data-cerrar-dlg aria-label="Cerrar"><?= UI::iconoDS('cerrar', 18) ?></button>
    </header>
    <div class="ds-modal__body">
      <ul class="cl-notas">
        <li><?= UI::iconoDS('check', 16) ?><span><b>Sí:</b> claves, tokens y archivos de variables (.env) subidos en un commit (se guarda una muestra tapada, nunca el secreto); llaves SSH y tokens nuevos (una máquina o una automatización lista para bajar el repo), forks a espacios personales, y cuántas copias de los repos de la empresa hay en cada máquina (solo el número y el nombre).</span></li>
        <li><?= UI::iconoDS('cerrar', 16) ?><span><b>No:</b> no bloquea nada, no trae código ni archivos, y no puede ver qué se hace con el código una vez fuera de GitLab (un USB o un repo personal no pasan por aquí).</span></li>
        <li><?= UI::iconoDS('candado', 16) ?><span>El conteo de clones del servidor no está en la API de GitLab Community; eso solo se ve en los registros del servidor de GitLab.</span></li>
        <li><?= UI::iconoDS('usuarios', 16) ?><span>Una señal es algo para revisar con calma, no una acusación: alguien con permiso que clona el repo se ve igual que quien se lo lleva.</span></li>
      </ul>
    </div>
    <footer class="ds-modal__foot">
      <button type="button" class="mc-btn mc-btn--primary mc-btn--md" data-cerrar-dlg><?= UI::iconoDS('check', 18) ?><span class="mc-btn__label">Entendido</span></button>
    </footer>
  </div>
</dialog>
<script src="<?= asset('assets/claude_licencias.js') ?>" defer></script>
<?php UI::fin(); ?>
