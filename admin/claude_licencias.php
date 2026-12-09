<?php
/**
 * Licencias de Claude: cuánto lleva gastado cada cuenta (las Ultra de la empresa)
 * en su semana y en sus 5 horas, con su ritmo, el gráfico de la semana y hasta
 * dónde llegó cada semana anterior.
 *
 * Los datos los manda el Claude Code de cada persona con su token del panel, una
 * o dos veces al día (con aviso de uso de datos). Solo entran las cuentas de la
 * empresa. La ven administración, gerencia y subgerencia. No tiene ajustes.
 *
 * Lógica: lib/ai/ClaudeUso.php · recibe: claude_uso_api.php · estilos: admin.css
 * («Licencias de Claude») · JS: assets/claude_licencias.js.
 */
require_once __DIR__ . '/lib/core/bootstrap.php';
require_once __DIR__ . '/lib/team/Perfiles.php';
require_once __DIR__ . '/lib/ai/ClaudeUso.php';
$yo = Auth::usuario();
if (!$yo) redirigir('login.php');
if (!Auth::esAdmin() && !Perfiles::esDireccion($yo)) redirigir('index.php', 'Las licencias de Claude las ven administración, gerencia y subgerencia.', 'info');

$cuentas = ClaudeUso::tablero();
$https = !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$base = ($https ? 'https' : 'http') . '://' . preg_replace('/[^a-z0-9.:-]/i', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
$lineaInstalar = 'curl -fsSL "' . $base . urlPanel('claude_uso_api.php') . '?instalar=1" | bash';
$miembros = (new MiembroRepo())->mapa();

// Un color por cuenta (el mismo en su tarjeta y en su línea del gráfico)
$paleta = ['#2970EB', '#1E9E62', '#E8590C', '#7A5AF8', '#0891B2', '#D6336C'];
$colorDe = [];
foreach ($cuentas as $i => $c) $colorDe[$c['email']] = $paleta[$i % count($paleta)];

$pct = fn($v) => $v === null ? '' : (string)(int)round((float)$v);
$faltan = function (int $ts): string {
    $s = $ts - time();
    if ($s <= 0) return 'ya';
    if ($s < 3600) return 'en ' . max(1, (int)round($s / 60)) . ' min';
    if ($s < 86400) return 'en ' . (int)round($s / 3600) . ' h';
    $d = (int)floor($s / 86400);
    return 'en ' . $d . ($d === 1 ? ' día' : ' días');
};
$fechaCorta = function (int $ts): string {
    $dias = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    return $dias[(int)date('w', $ts)] . ' ' . date('j', $ts) . ' ' . $meses[(int)date('n', $ts) - 1];
};

$acciones = '<button type="button" class="mc-iconbtn mc-iconbtn--tinte" data-cl-abrir="dlg-cl-conectar" aria-label="Cómo llega el dato y aviso de datos" data-ds-tip="Cómo llega el dato y aviso de datos">' . UI::iconoDS('info', 20) . '</button>';

UI::inicio('Licencias de Claude', 'claude_licencias');
UI::cabecera('<span class="cl-titulo-ico" aria-hidden="true">' . UI::iconoDS('claude', 30) . '</span><span class="text-secondary">Licencias</span> de Claude',
    'Cuánto lleva gastado cada cuenta de la empresa en su semana y quién la está usando. Llega solo, una o dos veces al día.', $acciones);
?>
<div class="ds cl">

  <?php if (!$cuentas): ?>
  <section class="mc-card cl-vacio">
    <?= UI::vacioDS('nexo:pensando', 'Todavía no están cargadas las cuentas de la empresa',
        'Aquí salen las licencias de Claude de la empresa, con su uso de la semana. La lista de cuentas se carga una sola vez en el servidor.', '', 'md', false) ?>
  </section>
  <?php else: ?>

  <div class="cl-cuentas">
    <?php foreach ($cuentas as $c):
        $sem = $c['semana']; $cin = $c['cinco']; $rit = $c['ritmo'];
        $pSem = $sem['pct'] === null ? null : (float)$sem['pct'];
        $pCin = $cin['pct'] === null ? null : (float)$cin['pct']; ?>
    <article class="mc-card cl-cuenta cl-cuenta--<?= $c['en'] ? e($c['tono']) : 'espera' ?>" style="--cc:<?= e($colorDe[$c['email']]) ?>">
      <header class="cl-cuenta__cab">
        <span class="cl-cuenta__logo" aria-hidden="true"><?= UI::iconoDS('claude', 24) ?></span>
        <div class="cl-cuenta__quien">
          <b><?= e($c['nombre']) ?></b>
          <small title="<?= e($c['email']) ?>"><?= e($c['email'] !== '' ? $c['email'] : 'Cuenta de Claude') ?></small>
        </div>
        <?php if ($c['plan'] !== ''): ?><span class="rs-tag rs-tag--<?= stripos($c['plan'], 'ultra') !== false ? 'azul' : 'cian' ?>"><?= e($c['plan']) ?></span><?php endif; ?>
      </header>

      <?php if (!$c['en']): ?>
      <div class="cl-espera">
        <div class="cl-anillo" style="--p:0" role="img" aria-label="Sin datos todavía"><span><b>—</b><small>sin datos</small></span></div>
        <div class="cl-espera__txt">
          <b>Esperando su primer dato</b>
          <small>Aparece cuando alguien con el reporte de uso activo abra Claude Code con esta cuenta.</small>
        </div>
      </div>
      <?php else: ?>
      <div class="cl-cuenta__cuerpo">
        <div class="cl-anillo" style="--p:<?= e((string)min(100, (int)round($pSem ?? 0))) ?>" role="img" aria-label="<?= e($pSem === null ? 'Sin dato de la semana' : $pct($pSem) . ' % de la semana') ?>">
          <span><b><?= $pSem === null ? '—' : e($pct($pSem)) . '<i>%</i>' ?></b><small>de la semana</small></span>
        </div>
        <ul class="cl-datos">
          <li>
            <span class="cl-ico cl-ico--azul" aria-hidden="true"><?= UI::iconoDS('reloj', 16) ?></span>
            <div><?php if ($sem['nueva']): ?><b>Semana nueva</b><small>Se reinició y todavía no se ha vuelto a usar.</small>
              <?php elseif ($sem['reset']): ?><b>Se reinicia <?= e(ClaudeUso::cuando($sem['reset'])) ?></b><small><?= e($faltan($sem['reset'])) ?></small>
              <?php else: ?><b>Sin fecha de reinicio</b><small>Llega con el próximo dato.</small><?php endif; ?></div>
          </li>
          <?php if ($pCin !== null): ?>
          <li>
            <span class="cl-ico cl-ico--cian" aria-hidden="true"><?= UI::iconoDS('horas', 16) ?></span>
            <div class="cl-cinco">
              <b>5 horas: <?= $pCin === null ? 'sin dato' : e($pct($pCin)) . ' %' ?></b>
              <span class="cl-barra" aria-hidden="true"><i style="width:<?= e((string)min(100, (int)round($pCin ?? 0))) ?>%"></i></span>
              <small><?= $cin['nueva'] ? 'Se reinició.' : ($cin['reset'] ? 'Se reinicia ' . e(ClaudeUso::cuando($cin['reset'])) : '') ?></small>
            </div>
          </li>
          <?php endif; ?>
          <li class="cl-ritmo cl-ritmo--<?= $rit['acaba'] ? 'rojo' : ($rit['cierra'] !== null && $rit['cierra'] >= 85 ? 'ambar' : 'verde') ?>">
            <span class="cl-ico" aria-hidden="true"><?= UI::iconoDS($rit['acaba'] ? 'alerta' : 'progreso', 16) ?></span>
            <div><?php if ($rit['acaba'] && $pSem !== null && $pSem >= 100): ?><b>Llegó al límite de la semana</b><small>Vuelve <?= e(ClaudeUso::cuando($sem['reset'])) ?>.</small>
              <?php elseif ($rit['acaba']): ?><b>A este ritmo se acaba <?= e(ClaudeUso::cuando($rit['acaba'])) ?></b><small>antes de que se reinicie la semana</small>
              <?php elseif ($rit['cierra'] !== null): ?><b>A este ritmo cierra la semana en <?= (int)$rit['cierra'] ?> %</b><small>si se sigue usando igual</small>
              <?php else: ?><b>Ritmo: todavía sin datos suficientes</b><small>Se calcula tras unas horas de uso en la semana.</small><?php endif; ?></div>
          </li>
        </ul>
      </div>
      <?php endif; ?>

      <footer class="cl-cuenta__pie<?= $c['viejo'] ? ' is-viejo' : '' ?>">
        <?php if ($c['en'] && $c['quien'] !== ''): ?>
        <?= isset($miembros[$c['quienId']]) ? UI::avatar($miembros[$c['quienId']], 22) : '' ?>
        <span>La usa <b><?= e($c['quien']) ?></b> · último dato <?= e(ClaudeUso::hace($c['en'])) ?></span>
        <?php else: ?>
        <span class="cl-punto" aria-hidden="true"></span><span><?= $c['en'] ? 'Último dato ' . e(ClaudeUso::hace($c['en'])) : 'Sin datos todavía' ?></span>
        <?php endif; ?>
      </footer>
    </article>
    <?php endforeach; ?>
  </div>

  <?php
  $series = array_values(array_map(fn($c) => ['name' => $c['nombre'], 'color' => $colorDe[$c['email']], 'data' => $c['serie']], array_filter($cuentas, fn($c) => count($c['serie']) > 0)));
  ?>
  <section class="mc-card cl-sec" aria-labelledby="cl-graf-t">
    <header class="cl-sec__cab">
      <h2 class="pe-h2" id="cl-graf-t"><span class="mc-tile mc-tile--azul" aria-hidden="true"><?= UI::iconoDS('progreso', 18) ?></span> Cómo se gastó la semana</h2>
      <p>El % de la semana de cada cuenta, día por día. Baja a 0 cuando se reinicia.</p>
    </header>
    <?php if ($series): ?>
    <div class="cl-graf" data-cl-graf="<?= e(json_encode($series, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" data-apex="<?= e(asset('assets/apexcharts.min.js')) ?>">
      <p class="cl-graf__carga">Cargando el gráfico…</p>
    </div>
    <?php else: ?>
    <p class="cl-sec__vacio">El gráfico aparece con los primeros días de datos.</p>
    <?php endif; ?>
  </section>

  <section class="mc-card cl-sec" aria-labelledby="cl-hist-t">
    <header class="cl-sec__cab">
      <h2 class="pe-h2" id="cl-hist-t"><span class="mc-tile mc-tile--naranja" aria-hidden="true"><?= UI::iconoDS('reloj', 18) ?></span> Semanas anteriores</h2>
      <p>Hasta dónde llegó cada cuenta en las semanas que ya cerraron.</p>
    </header>
    <?php if (array_filter($cuentas, fn($c) => $c['historial'])): ?>
    <div class="cl-hist">
      <?php foreach ($cuentas as $c): if (!$c['historial']) continue; ?>
      <div class="cl-hist__cuenta" style="--cc:<?= e($colorDe[$c['email']]) ?>">
        <b class="cl-hist__nombre"><span class="cl-punto" aria-hidden="true"></span><?= e($c['nombre']) ?></b>
        <ul>
          <?php foreach ($c['historial'] as $h): $tono = $h['max'] >= 100 ? 'rojo' : ($h['max'] >= 85 ? 'ambar' : 'verde'); ?>
          <li class="cl-hist__fila cl-hist__fila--<?= $tono ?>">
            <span>Cerró el <?= e($fechaCorta($h['fin'])) ?></span>
            <span class="cl-barra" aria-hidden="true"><i style="width:<?= (int)min(100, $h['max']) ?>%"></i></span>
            <b><?= (int)$h['max'] ?> %</b>
          </li>
          <?php endforeach; ?>
        </ul>
      </div>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <p class="cl-sec__vacio">Cuando cierre la primera semana de cada cuenta, aquí queda hasta dónde llegó.</p>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</div>

<dialog class="ds-modal cl-dlg" id="dlg-cl-conectar" aria-labelledby="dlg-cl-conectar-t">
  <div class="ds">
    <header class="ds-modal__head">
      <span class="mc-tile mc-tile--sm cl-tile-claude"><?= UI::iconoDS('claude', 20) ?></span>
      <div><h2 class="ds-modal__title" id="dlg-cl-conectar-t">Cómo llega el dato</h2>
        <p class="ds-modal__sub">Con el token que cada quien ya tiene en su Claude Code. Sin configurar nada aquí.</p></div>
      <button type="button" class="mc-iconbtn mc-iconbtn--sm" data-cerrar-dlg aria-label="Cerrar"><?= UI::iconoDS('cerrar', 18) ?></button>
    </header>
    <div class="ds-modal__body">
      <ol class="cl-pasos">
        <li><b>A quien ya tiene su token, su asistente lo activa.</b>
          El equipo ya lo aceptó en reunión: la próxima vez que consulte sus tareas, el asistente lo deja activo y le cuenta el aviso de datos.</li>
        <li><b>O se activa a mano, con un comando en la terminal:</b>
          <div class="cl-codigo"><code><?= e($lineaInstalar) ?></code>
            <button type="button" class="mc-iconbtn mc-iconbtn--sm mc-iconbtn--tinte btn-copiar" data-copiar="<?= e($lineaInstalar) ?>" aria-label="Copiar el comando" data-ds-tip="Copiar"><?= UI::iconoDS('copiar', 16) ?></button></div>
        </li>
        <li><b>Desde ahí llega solo, una o dos veces al día.</b>
          El token dice quién es; Claude Code dice con qué cuenta trabaja y cuánto lleva gastado. En su barra ve:
          <span class="cl-muestra">Opus · Mecapacito · semana 41 % · 5 h 23 %</span></li>
      </ol>
      <ul class="cl-notas">
        <li><?= UI::iconoDS('candado', 16) ?><span><b>Aviso de uso de datos.</b> <?= e(ClaudeUso::AVISO) ?></span></li>
        <li><?= UI::iconoDS('usuarios', 16) ?><span>Se cuenta por la cuenta que tiene abierta en ese momento: si cambia de cuenta, el dato va a la otra.</span></li>
        <li><?= UI::iconoDS('info', 16) ?><span>Lo que se usa en claude.ai también descuenta de la semana: se ve aquí la próxima vez que esa cuenta use Claude Code.</span></li>
      </ul>
    </div>
    <footer class="ds-modal__foot">
      <button type="button" class="mc-btn mc-btn--primary mc-btn--md" data-cerrar-dlg><?= UI::iconoDS('check', 18) ?><span class="mc-btn__label">Entendido</span></button>
    </footer>
  </div>
</dialog>
<script src="<?= asset('assets/claude_licencias.js') ?>" defer></script>
<?php UI::fin(); ?>
