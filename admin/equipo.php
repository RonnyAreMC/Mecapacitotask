<?php
/**
 * Equipo: colaboradores con usuario de Git, foto y rol.
 * Soporta varios equipos (Programacion, Analistas, ...) via ?e=<clave>.
 * Los equipos son un catalogo parametrizable en Ajustes.
 */
require_once __DIR__ . '/lib/core/bootstrap.php';

$miembrosRepo = new MiembroRepo();
$tareasRepo   = new TareaRepo();

$equipos = Catalogo::equipos();
$eq = MiembroRepo::equipoValido($_GET['e'] ?? '');
[$eqLabel, $eqIcono] = $equipos[$eq];

// El interruptor de administrador se muestra solo al admin y solo en el
// equipo de analistas: son los jefes que pueden editar el panel.
$puedeAcceso = esAdmin();
$yoId = (int)(Auth::usuario()['id'] ?? 0);
// Todos los proyectos, para el modal donde el admin elige cuáles ve un supervisor
$proyectosTodos = (new ProyectoRepo())->todos();

$equipo = array_values(array_filter(
    $miembrosRepo->todos(),
    fn($m) => MiembroRepo::enEquipo($m, $eq)   // también quien está en varios
));

// Solo se abre la ficha ajena siendo administrador
$yo = (int)(Auth::usuario()['id'] ?? 0);

// Los que ya no están (dados de baja): solo el admin los ve, abajo, con su histórico
$deBajaEq = esAdmin() ? array_values(array_filter($miembrosRepo->todosConBaja(), fn($m) => MiembroRepo::deBaja($m) && MiembroRepo::enEquipo($m, $eq))) : [];
usort($deBajaEq, fn($a, $b) => strcmp((string)($b['baja'] ?? ''), (string)($a['baja'] ?? '')));
// Pasantías que ya terminaron o terminan en la semana (para el aviso de arriba)
$pasantesFin = $pasantesPronto = [];
foreach ($equipo as $m) {
    $dP = MiembroRepo::diasPasantia($m);
    if ($dP === null) continue;
    if ($dP < 0) $pasantesFin[] = $m; elseif ($dP <= 7) $pasantesPronto[] = $m;
}

// Tareas por miembro: abiertas (no finales), total asignadas y detalle.
// Para quien no es administrador, solo cuentan las de sus propios proyectos.
$alcance  = alcanceProyectos();
$finales  = Catalogo::estadosFinales();
$abiertas = [];
$asignadas = [];
$tareasDe = [];
$nombresProyecto = [];
$proyVisibles = [];
$proyectosDe = [];   // [miembro => [proyecto_id => proyecto]]: lo que sale en su tarjeta
foreach (soloProyectosVisibles((new ProyectoRepo())->todos()) as $p) {
    $nombresProyecto[(int)$p['id']] = $p['nombre'];
    if (($p['estado'] ?? 'activo') === 'completado') continue;
    $proyVisibles[(int)$p['id']] = $p;
    // Un proyecto sin equipo definido es de todos: no se le pone a nadie por eso
    $deEse = array_merge((array)(ProyectoRepo::miembrosDe($p) ?? []), [ProyectoRepo::poDe($p), (int)($p['po_relevo'] ?? 0), ProyectoRepo::scrumDe($p), ProyectoRepo::smRelevoDe($p)]);
    foreach ($deEse as $midP) if ((int)$midP > 0) $proyectosDe[(int)$midP][(int)$p['id']] = $p;
}
foreach ($tareasRepo->todas() as $t) {
    if ($alcance !== null && !isset($alcance[(int)$t['proyecto_id']])) continue;
    $abierta = !in_array($t['estado'] ?? '', $finales, true);
    foreach (TareaRepo::asignadosDe($t) as $mid) {   // cuenta para cada responsable
        $asignadas[$mid] = ($asignadas[$mid] ?? 0) + 1;
        if ($abierta && isset($proyVisibles[(int)$t['proyecto_id']])) $proyectosDe[$mid][(int)$t['proyecto_id']] = $proyVisibles[(int)$t['proyecto_id']];
        if ($abierta) {
            $abiertas[$mid] = ($abiertas[$mid] ?? 0) + 1;
            $tareasDe[$mid][] = $t;
        }
    }
}

// Solicitudes de acceso pendientes (solo las ve el admin). No están atadas a
// un equipo: quien se registra solo deja su nombre, correo y contraseña, y es
// el administrador quien decide aquí a qué equipo y con qué rol entra.
$solicitudes = esAdmin() ? (new SolicitudRepo())->todas() : [];
$rolesCat = (array)Config::get('roles');

// Carga masiva pendiente de confirmar (la dejó actions.php al leer el archivo)
$importe = esAdmin() ? ($_SESSION['import_equipo'] ?? null) : null;
$importePrevia = $importe ? ImportadorEquipo::aplicar($importe['filas'], true) : null;

UI::inicio('Equipo ' . $eqLabel, 'equipo-' . $eq);
// Ilustración del encabezado: la del equipo, o una genérica para los que se crean en Ajustes
$eqArte = ['programacion' => 'equipo-programadores', 'analistas' => 'equipo-analistas', 'disenadores' => 'equipo-disenadores'][$eq] ?? 'entrada-equipo';
UI::cabecera(
    'Equipo de <span class="text-secondary">' . e(mb_strtolower($eqLabel)) . '</span>',
    'Colaboradores del equipo, sus usuarios de Git y sus fotos.',
    // Organizar equipos (equipos.php): pasar gente de un equipo a otro arrastrándola
    (esAdmin() && is_file(__DIR__ . '/equipos.php')
        ? '<a class="btn-outline btn-meca btn-azul solo-admin" href="equipos.php?desde=' . e($eq) . '">' . UI::iconoDS('transferencia', 18) . ' Organizar equipos</a>'
        : '') .
    '<button class="btn-outline btn-meca btn-azul solo-admin" onclick="document.getElementById(\'dlg-importar\').showModal()">
       <i class="fa-solid fa-file-arrow-up"></i> Cargar desde Excel
     </button>
     <button class="btn-primary btn-meca btn-agregar solo-admin" onclick="document.getElementById(\'dlg-nuevo-miembro\').showModal()">
       <i class="fa-solid fa-user-plus"></i> Agregar colaborador
     </button>',
    $eqArte
);
?>

<?php if ($importePrevia): ?>
<!-- Previsualización de la carga: se ve QUÉ va a pasar antes de escribir nada.
     Cargar veinte fichas a ciegas no hay forma de deshacerlo. -->
<section class="card-base imp-card">
  <div class="tabla-toolbar">
    <h2 class="font-display"><i class="fa-solid fa-file-arrow-up text-secondary"></i> Revisa la carga
      <span class="tabla-count"><?= count($importe['filas']) ?></span>
    </h2>
    <span class="ajuste-ayuda"><?= e($importe['archivo']) ?></span>
  </div>

  <div class="imp-resumen">
    <span class="imp-chip imp-nuevo"><b><?= $importePrevia['nuevos'] ?></b> nuevos</span>
    <span class="imp-chip imp-actualiza"><b><?= $importePrevia['actualizados'] ?></b> se actualizan</span>
    <span class="imp-chip imp-igual"><b><?= $importePrevia['iguales'] ?></b> sin cambios</span>
    <?php foreach ($importePrevia['proyectos'] as $nombreProy => $cuantos): ?>
    <span class="imp-chip imp-proy"><i class="fa-solid fa-folder-open"></i> <b><?= (int)$cuantos ?></b> a <?= e($nombreProy) ?></span>
    <?php endforeach; ?>
    <?php if ($importePrevia['sinProyecto']): ?>
    <span class="imp-chip"><b><?= $importePrevia['sinProyecto'] ?></b> solo como colaboradores</span>
    <?php endif; ?>
  </div>

  <?php if ($importePrevia['desconocidos']): ?>
  <!-- Un proyecto que no existe no frena la carga: entran igual y se asignan
       luego. Se dice una vez por nombre, no una por fila. -->
  <p class="imp-nota">
    <i class="fa-solid fa-circle-info"></i>
    <?php $partes = [];
      foreach ($importePrevia['desconocidos'] as $nom => $n) $partes[] = '«' . e($nom) . '» (' . (int)$n . ')';
      echo implode(', ', $partes); ?>
    no <?= count($importePrevia['desconocidos']) === 1 ? 'es un proyecto' : 'son proyectos' ?> del panel.
    Esas personas entran como colaboradoras y las asignas al proyecto cuando quieras.
  </p>
  <?php endif; ?>

  <div class="tabla-scroll imp-scroll">
    <table class="tabla-meca">
      <thead>
        <tr><th></th><th>Colaborador</th><th>Correo</th><th>Equipo</th><th>Proyecto</th><th>Nota</th></tr>
      </thead>
      <tbody>
        <?php foreach ($importePrevia['detalle'] as $d): ?>
        <tr>
          <td><span class="imp-tag imp-<?= e($d['accion']) ?>"><?= $d['accion'] === 'nuevo' ? 'nuevo' : ($d['accion'] === 'actualiza' ? 'actualiza' : '=') ?></span></td>
          <td><?= e($d['nombre']) ?></td>
          <td><?= $d['correo'] !== '' ? e($d['correo']) : '<span class="celda-muted">—</span>' ?></td>
          <td><?= e($d['equipo']) ?></td>
          <td><?= ($d['proyecto'] ?? '') !== ''
                    ? e($d['proyecto'])
                    : '<span class="celda-muted">sin asignar</span>' ?></td>
          <td class="celda-muted"><?= e($d['nota']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if ($importePrevia['avisos']): ?>
  <ul class="imp-avisos">
    <?php foreach ($importePrevia['avisos'] as $a): ?>
    <li><i class="fa-solid fa-triangle-exclamation"></i> <?= e($a) ?></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>

  <div class="imp-pie">
    <small class="ajuste-ayuda">
      Entran como colaboradores de <b>solo lectura</b>: cargar la lista no le da acceso al panel a nadie.
    </small>
    <div class="imp-botones">
      <form method="post" action="actions.php" class="inline-form">
        <input type="hidden" name="accion" value="equipo_importar_cancelar">
        <input type="hidden" name="volver" value="equipo.php?e=<?= e($eq) ?>">
        <button class="btn-outline btn-meca btn-rojo">Descartar</button>
      </form>
      <form method="post" action="actions.php" class="inline-form">
        <input type="hidden" name="accion" value="equipo_importar_confirmar">
        <input type="hidden" name="volver" value="equipo.php?e=<?= e($eq) ?>">
        <button class="btn-primary btn-meca btn-agregar"><i class="fa-solid fa-check"></i> Confirmar carga</button>
      </form>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($solicitudes): ?>
<!-- Solicitudes de acceso: gente que se registró y espera aprobación.
     Todavía no es del equipo, por eso va en su propia tarjeta y no en la tabla. -->
<section class="card-base sol-card">
  <div class="tabla-toolbar">
    <h2 class="font-display"><i class="fa-solid fa-user-clock text-secondary"></i> Solicitudes de acceso
      <span class="tabla-count"><?= count($solicitudes) ?></span>
    </h2>
    <span class="ajuste-ayuda">Tú decides el equipo y el rol. Entrará con la cuenta de Google con la que se registró.</span>
  </div>

  <div class="sol-lista">
    <?php foreach ($solicitudes as $s): $sid = (int)$s['id']; ?>
    <article class="sol-item">
      <div class="sol-quien">
        <?= UI::avatar(['nombre' => $s['nombre'], 'color' => 5], 42) ?>
        <div class="sol-datos">
          <strong><?= e($s['nombre']) ?></strong>
          <small>Pidió acceso el <?= e($s['creado'] ?? '') ?></small>
          <div class="sol-chips">
            <span class="sol-chip"><i class="fa-solid fa-envelope"></i> <?= e($s['email']) ?></span>
            <span class="sol-chip sol-chip-ok" title="El correo lo verificó Google al autorizar">
              <i class="fa-brands fa-google"></i> verificado
            </span>
          </div>
        </div>
      </div>

      <form method="post" action="actions.php" class="sol-acciones">
        <input type="hidden" name="accion" value="solicitud_aprobar">
        <input type="hidden" name="id" value="<?= $sid ?>">
        <input type="hidden" name="volver" value="equipo.php?e=<?= e($eq) ?>">
        <label class="sol-campo">
          <span>Equipo</span>
          <?= UI::select('equipo', array_map(fn($v) => $v[0], $equipos), $eq, false, 'select-sm') ?>
        </label>
        <label class="sol-campo">
          <span>Rol</span>
          <?= UI::select('rol', array_combine($rolesCat, $rolesCat), $rolesCat[0] ?? '', false, 'select-sm') ?>
        </label>
        <label class="sol-campo">
          <span>Acceso</span>
          <?= UI::select('acceso', Auth::ROLES, 'lector', false, 'select-sm') ?>
        </label>
        <div class="sol-botones">
          <button class="btn-primary btn-meca btn-sm"><i class="fa-solid fa-check"></i> Aprobar</button>
          <button type="button" class="btn-outline btn-meca btn-rojo btn-sm sol-no"
                  data-rechazar="<?= $sid ?>" data-nombre="<?= e($s['nombre']) ?>">
            <i class="fa-solid fa-xmark"></i> Rechazar
          </button>
        </div>
      </form>
    </article>
    <?php endforeach; ?>
  </div>
</section>

<!-- Modal: rechazar (el motivo viaja en el correo de aviso) -->
<dialog id="dlg-rechazar" class="dlg-meca">
  <form method="post" action="actions.php" class="dlg-form">
    <input type="hidden" name="accion" value="solicitud_rechazar">
    <input type="hidden" name="id" id="rc-id">
    <input type="hidden" name="volver" value="equipo.php?e=<?= e($eq) ?>">
    <header>
      <h3 class="font-display"><i class="fa-solid fa-user-xmark text-secondary"></i> Rechazar solicitud</h3>
      <button type="button" class="dlg-close" onclick="this.closest('dialog').close()"><i class="fa-solid fa-xmark"></i></button>
    </header>
    <p class="ajuste-ayuda">Se borrará la solicitud de <b id="rc-nombre"></b>. Si el correo del panel está
       configurado, se le avisa con el motivo que escribas (puedes dejarlo vacío).</p>
    <label class="campo"><span>Motivo (opcional)</span>
      <textarea class="input-meca" name="motivo" rows="2" maxlength="300"
                placeholder="Ej. No reconocemos esta cuenta; escríbenos desde tu correo institucional."></textarea>
    </label>
    <footer>
      <button type="button" class="btn-outline btn-meca btn-neutro" onclick="this.closest('dialog').close()">Cancelar</button>
      <button type="submit" class="btn-outline btn-meca btn-rojo"><i class="fa-solid fa-xmark"></i> Rechazar</button>
    </footer>
  </form>
</dialog>
<?php endif; ?>

<?php if (esAdmin() && ($pasantesFin || $pasantesPronto)):
    $enlacesP = fn(array $ms) => implode(', ', array_map(fn($m) => '<a href="colaborador.php?id=' . (int)$m['id'] . '">' . e((string)$m['nombre']) . '</a>', $ms)); ?>
<div class="eq-aviso-pasantes">
  <?php if ($pasantesFin): ?>
  <?= UI::alertaDS('warning', count($pasantesFin) === 1 ? 'Terminó una pasantía' : 'Terminaron ' . count($pasantesFin) . ' pasantías',
        $enlacesP($pasantesFin) . (count($pasantesFin) === 1 ? ' ya terminó su pasantía' : ' ya terminaron su pasantía')
        . ': si ya no están, dales de baja desde su perfil (su histórico se queda); si siguen, extiende la fecha.', true) ?>
  <?php endif; ?>
  <?php if ($pasantesPronto): ?>
  <?= UI::alertaDS('info', 'Pasantías por terminar', $enlacesP($pasantesPronto) . ' termina' . (count($pasantesPronto) === 1 ? '' : 'n') . ' su pasantía esta semana.', true) ?>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if (empty($equipo)): ?>
  <?php
    // Vacío: la escena del propio equipo (con su gente) si la tiene; si no, la genérica
    $vacioT = 'El equipo de ' . mb_strtolower($eqLabel) . ' está vacío';
    $vacioD = esAdmin() && is_file(__DIR__ . '/equipos.php')
        ? 'Agrega a alguien nuevo con el botón de arriba, o trae a alguien de otro equipo con «Organizar equipos».'
        : 'Agrega al primer colaborador con el botón de arriba.';
    echo $eqArte !== 'entrada-equipo' && is_file(__DIR__ . '/iconos/ilustraciones/' . $eqArte . '.svg') && is_file(__DIR__ . '/assets/ds.css')
        ? UI::vacioDS($eqArte, $vacioT, e($vacioD))
        : UI::vacio($eqIcono, $vacioT, $vacioD);
  ?>
<?php else: ?>

  <!-- Colaboradores en tarjetas (la «Card - Docente» del design system), sin bordes:
       quién es, en qué proyectos está, cómo contactarlo y cuántas tareas tiene abiertas -->
  <div class="card-base tabla-card eq-panel">
    <div class="tabla-toolbar">
      <h2 class="font-display"><?= UI::iconoEquipo($eq, $eqIcono, 'text-secondary') ?> Colaboradores
        <span class="tabla-count" data-buscar-count><?= count($equipo) ?></span>
      </h2>
      <label class="tabla-buscar">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input class="input-meca" type="search" data-tabla-buscar placeholder="Buscar por nombre, proyecto, usuario o correo…" autocomplete="off">
      </label>
    </div>
    <div class="eq-cards" data-buscar-lista>
      <?php foreach ($equipo as $m):
          $mid = (int)$m['id'];
          $pendientes = $abiertas[$mid] ?? 0;
          // La ficha ajena es solo para el administrador
          $ficha = (esAdmin() || $mid === $yo) ? 'colaborador.php?id=' . $mid : '';
          $susProy = array_values($proyectosDe[$mid] ?? []);
          usort($susProy, fn($a, $b) => strcasecmp((string)$a['nombre'], (string)$b['nombre']));
          $inactivo = isset($m['activo']) && !$m['activo'];
      ?>
      <article class="eq-card<?= $inactivo ? ' is-inactivo' : '' ?>" style="--av-c1:<?= Catalogo::colorDe($m['color'] ?? 0) ?>"
               data-buscar="<?= e(mb_strtolower(($m['nombre'] ?? '') . ' ' . ($m['rol'] ?? '') . ' ' . ($m['git_user'] ?? '') . ' ' . ($m['email'] ?? '')
                   . ' ' . implode(' ', array_map(fn($x) => (string)$x['nombre'], $susProy)))) ?>">
        <header class="eq-card__cab">
          <?= UI::avatar($m, 52) ?>
          <div class="eq-card__quien">
            <b title="<?= e($m['nombre']) ?>"><?= e($m['nombre']) ?></b>
            <span><?= e($m['rol'] ?? '') ?></span>
            <?php if (MiembroRepo::esPasante($m)): $dP = MiembroRepo::diasPasantia($m); ?>
            <span class="mb-chip mb-chip--pasante<?= $dP !== null && $dP < 0 ? ' is-fin' : ($dP !== null && $dP <= 7 ? ' is-pronto' : '') ?>"><?= e(MiembroRepo::textoPasante($m)) ?></span>
            <?php endif; ?>
          </div>
        </header>

        <div class="eq-card__bloque">
          <span class="eq-card__rot">Proyectos</span>
          <?php if ($susProy): ?>
          <div class="eq-card__chips">
            <?php foreach (array_slice($susProy, 0, 3) as $pr): ?>
            <span class="eq-chip" style="--pc:<?= e(ProyectoRepo::colorBase($pr)) ?>" title="<?= e($pr['nombre']) ?>"><?= e($pr['nombre']) ?></span>
            <?php endforeach; ?>
            <?php if (count($susProy) > 3): ?>
            <span class="eq-chip eq-chip--mas" title="<?= e(implode(', ', array_map(fn($x) => (string)$x['nombre'], array_slice($susProy, 3)))) ?>">+<?= count($susProy) - 3 ?></span>
            <?php endif; ?>
          </div>
          <?php else: ?>
          <span class="eq-card__nada">Sin proyectos todavía</span>
          <?php endif; ?>
        </div>

        <ul class="eq-card__contacto">
          <?php if (!empty($m['email'])): ?>
          <li><?= UI::iconoDS('correo', 16) ?><span title="<?= e($m['email']) ?>"><?= e($m['email']) ?></span>
            <button type="button" class="eq-copiar btn-copiar" data-copiar="<?= e($m['email']) ?>" title="Copiar correo" aria-label="Copiar correo"><i class="fa-regular fa-copy"></i></button></li>
          <?php endif; ?>
          <?php if (!empty($m['telefono'])):
              // Mal escrito: se marca en rojo y el panel le pide corregirlo cuando entre
              $telMal = !MiembroRepo::telefonoValido((string)$m['telefono']); ?>
          <li class="<?= $telMal ? 'is-mal' : '' ?>"<?= $telMal ? ' title="Número no válido: se le pedirá corregirlo cuando entre al panel"' : '' ?>>
            <?= $telMal ? '<i class="fa-solid fa-triangle-exclamation"></i>' : UI::iconoDS('telefono', 16) ?><span><?= e($m['telefono']) ?></span>
            <button type="button" class="eq-copiar btn-copiar" data-copiar="<?= e($m['telefono']) ?>" title="Copiar teléfono" aria-label="Copiar teléfono"><i class="fa-regular fa-copy"></i></button></li>
          <?php else: ?>
          <li class="is-vacio" title="Se le pide la próxima vez que entre al panel"><?= UI::iconoDS('telefono', 16) ?><span>Sin teléfono</span></li>
          <?php endif; ?>
          <?php if (!empty($m['git_user'])): ?>
          <li><i class="fa-brands fa-github"></i><span title="@<?= e($m['git_user']) ?>">@<?= e($m['git_user']) ?></span>
            <button type="button" class="eq-copiar btn-copiar" data-copiar="<?= e($m['git_user']) ?>" title="Copiar usuario de Git" aria-label="Copiar usuario de Git"><i class="fa-regular fa-copy"></i></button></li>
          <?php endif; ?>
        </ul>

        <div class="eq-card__dato">
          <span><b class="eq-card__num<?= $pendientes ? '' : ' is-cero' ?>"><?= $pendientes ?></b>
            <small>Tarea<?= $pendientes === 1 ? '' : 's' ?> abierta<?= $pendientes === 1 ? '' : 's' ?></small></span>
          <?= UI::iconoDS('requerimiento', 30, 'eq-card__dato-ico') ?>
        </div>

        <?php if ($puedeAcceso):
            // Los perfiles son varios: lo normal es "administrador y Scrum
            // Master". El color de la píldora lo pone el de más mando.
            $susAccesos = MiembroRepo::accesosDe($m);
            $mandaEn    = MiembroRepo::accesoDominante($susAccesos);
            $esAdm      = in_array('admin', $susAccesos, true); ?>
        <div class="eq-card__acceso celda-acceso">
          <span class="eq-card__rot">Perfil</span>
          <?php if ($mid === $yoId): ?>
            <span class="acceso-yo"><i class="fa-solid fa-shield-halved"></i> Tú (admin)</span>
          <?php else: ?>
          <form method="post" action="actions.php" class="inline-form">
            <input type="hidden" name="accion" value="miembro_acceso_set">
            <input type="hidden" name="id" value="<?= $mid ?>">
            <input type="hidden" name="volver" value="equipo.php?e=<?= e($eq) ?>">
            <!-- Sin esto, quitar TODAS las casillas no manda 'accesos' y la
                 acción no sabría distinguirlo de un formulario antiguo. -->
            <input type="hidden" name="accesos[]" value="">
            <?= UI::select('accesos', Auth::ROLES, $susAccesos, true,
                           'select-sm select-acceso es-' . e($mandaEn), true) ?>
          </form>
          <?php if (in_array('supervisor', $susAccesos, true)): ?>
            <button type="button" class="accion-btn sw-config" title="Configurar los proyectos que ve"
                    data-config-super='<?= e(json_encode([
                        'id' => $mid, 'nombre' => $m['nombre'],
                        'proyectos' => array_map('intval', (array)($m['proyectos_sup'] ?? [])),
                    ], JSON_UNESCAPED_UNICODE)) ?>'>
              <i class="fa-solid fa-gear"></i>
            </button>
          <?php endif; ?>
          <?php if ($esAdm && empty($m['pass_hash']) && empty($m['email'])): ?>
            <small class="sw-aviso"><i class="fa-solid fa-triangle-exclamation"></i> sin correo ni clave</small>
          <?php endif; ?>
          <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($ficha): ?>
        <a class="mc-btn mc-btn--primary mc-btn--md mc-btn--block eq-card__ver" href="<?= $ficha ?>">
          <?= UI::iconoDS('ver', 18) ?><span class="mc-btn__label">Ver perfil</span>
        </a>
        <?php endif; ?>
      </article>
      <?php endforeach; ?>
    </div>
    <p class="tabla-buscar-vacio eq-cards-vacio" data-buscar-vacio hidden>Nadie coincide con la búsqueda.</p>
  </div>
<?php endif; ?>

<?php if ($deBajaEq): ?>
<details class="card-base eq-bajas">
  <summary><?= UI::iconoDS('usuarios', 18) ?> <b>Ya no están</b> <span class="tabla-count"><?= count($deBajaEq) ?></span>
    <small>Dados de baja: no entran ni salen en las listas, pero su histórico de tareas sigue con su nombre.</small></summary>
  <ul class="eq-bajas__lista">
    <?php foreach ($deBajaEq as $mB): ?>
    <li>
      <?= UI::avatar($mB, 36) ?>
      <span class="eq-bajas__txt"><b><?= e((string)$mB['nombre']) ?></b>
        <small><?= e(trim((string)($mB['rol'] ?? '')) ?: 'Sin rol') ?> · de baja desde el <?= e(date('d/m/Y', strtotime((string)$mB['baja']) ?: time())) ?><?= trim((string)($mB['baja_motivo'] ?? '')) !== '' ? ' · «' . e((string)$mB['baja_motivo']) . '»' : '' ?></small></span>
      <a class="mc-btn mc-btn--ghost mc-btn--sm" href="colaborador.php?id=<?= (int)$mB['id'] ?>"><?= UI::iconoDS('ver', 16) ?><span class="mc-btn__label">Ver su histórico</span></a>
      <form method="post" action="actions.php" class="inline-form"
            data-confirmar="<?= e((string)$mB['nombre']) ?> vuelve al equipo: puede entrar otra vez al panel y regresa a los proyectos de los que salió."
            data-confirmar-titulo="¿Reincorporar?" data-confirmar-ok="Sí, reincorporar">
        <input type="hidden" name="accion" value="miembro_reincorporar">
        <input type="hidden" name="id" value="<?= (int)$mB['id'] ?>">
        <button class="mc-btn mc-btn--outline mc-btn--t-azul mc-btn--sm"><i class="fa-solid fa-user-check"></i><span class="mc-btn__label">Reincorporar</span></button>
      </form>
    </li>
    <?php endforeach; ?>
  </ul>
</details>
<?php endif; ?>

<?php require_once __DIR__ . '/lib/team/campos_persona.php'; ?>

<!-- Modal: cargar el equipo desde una hoja de cálculo -->
<dialog id="dlg-importar" class="dlg-meca">
  <form method="post" action="actions.php" class="dlg-form" enctype="multipart/form-data">
    <input type="hidden" name="accion" value="equipo_importar">
    <input type="hidden" name="volver" value="equipo.php?e=<?= e($eq) ?>">
    <header>
      <h3 class="font-display"><i class="fa-solid fa-file-arrow-up text-secondary"></i> Cargar equipo</h3>
      <button type="button" class="dlg-close" onclick="this.closest('dialog').close()"><i class="fa-solid fa-xmark"></i></button>
    </header>

    <p class="ajuste-ayuda">
      Sube la hoja de Excel tal cual (<code>.xlsx</code>) o guardada como <code>.csv</code>.
      La primera fila tiene que ser la de los títulos; el orden de las columnas da igual.
    </p>

    <!-- Las columnas como fichas y no como tabla de ejemplo: una tabla de
         cuatro columnas no cabe en el modal y lo desbordaba a lo ancho. -->
    <div class="imp-cols">
      <span class="imp-col">Apellidos</span>
      <span class="imp-col">Nombres</span>
      <span class="imp-col">Correo</span>
      <span class="imp-col">Proyecto <em>o equipo</em></span>
      <span class="imp-col">Rol <em>opcional</em></span>
    </div>
    <small class="campo-ayuda">
      En la última columna puedes poner el <b>nombre de un proyecto</b> que ya exista
      (<?php
        $listaProy = array_map(fn($p) => $p['nombre'], soloProyectosVisibles((new ProyectoRepo())->todos()));
        echo $listaProy ? e(implode(' · ', array_slice($listaProy, 0, 4))) . (count($listaProy) > 4 ? '…' : '')
                        : 'todavía no hay proyectos';
      ?>) y esas personas quedan vinculadas a él al cargar. Si lo dejas vacío o el proyecto
      todavía no existe, entran igual como colaboradores y los asignas cuando quieras.
      También acepta un equipo (<?= e(implode(' · ', array_map(fn($v) => $v[0], $equipos))) ?>).
    </small>

    <?= UI::archivo(['name' => 'archivo', 'variante' => 'zona', 'accept' => '.xlsx,.csv,text/csv', 'ayuda' => 'Excel .xlsx o .csv']) ?>

    <small class="campo-ayuda">
      <i class="fa-solid fa-circle-info"></i> No se guarda nada al subirlo: primero verás el
      resumen de qué se crea y qué se actualiza.
    </small>

    <footer>
      <button type="button" class="btn-outline btn-meca btn-neutro" onclick="this.closest('dialog').close()">Cancelar</button>
      <button type="submit" class="btn-primary btn-meca"><i class="fa-solid fa-eye"></i> Leer y revisar</button>
    </footer>
  </form>
</dialog>

<!-- Modal: nuevo colaborador -->
<dialog id="dlg-nuevo-miembro" class="dlg-meca dlg-persona">
  <form method="post" action="actions.php" class="dlg-form form-persona" enctype="multipart/form-data">
    <input type="hidden" name="accion" value="miembro_crear">
    <header>
      <h3 class="font-display"><i class="fa-solid fa-user-plus text-secondary"></i> Nuevo colaborador</h3>
      <button type="button" class="dlg-close" onclick="this.closest('dialog').close()"><i class="fa-solid fa-xmark"></i></button>
    </header>
    <?php camposPersona(false, $eq, $equipos); ?>
    <footer>
      <button type="button" class="btn-outline btn-meca btn-neutro" onclick="this.closest('dialog').close()">Cancelar</button>
      <button type="submit" class="btn-primary btn-meca btn-agregar"><i class="fa-solid fa-check"></i> Agregar al equipo</button>
    </footer>
  </form>
</dialog>

<!-- Modal: editar colaborador (se rellena por JS) -->
<dialog id="dlg-editar-miembro" class="dlg-meca dlg-persona">
  <form method="post" action="actions.php" class="dlg-form form-persona" enctype="multipart/form-data">
    <input type="hidden" name="accion" value="miembro_editar">
    <input type="hidden" name="id" id="em-id">
    <header>
      <h3 class="font-display"><i class="fa-solid fa-user-pen text-secondary"></i> Editar colaborador</h3>
      <button type="button" class="dlg-close" onclick="this.closest('dialog').close()"><i class="fa-solid fa-xmark"></i></button>
    </header>
    <?php camposPersona(true, $eq, $equipos); ?>
    <footer>
      <button type="button" class="btn-outline btn-meca btn-neutro" onclick="this.closest('dialog').close()">Cancelar</button>
      <button type="submit" class="btn-primary btn-meca btn-agregar"><i class="fa-solid fa-check"></i> Guardar cambios</button>
    </footer>
  </form>
</dialog>

<!-- Modal: proyectos que puede ver un Supervisor (se rellena por JS) -->
<dialog id="dlg-config-super" class="dlg-meca dlg-persona">
  <form method="post" action="actions.php" class="dlg-form">
    <input type="hidden" name="accion" value="supervisor_proyectos">
    <input type="hidden" name="id" id="cs-id">
    <header>
      <h3 class="font-display"><i class="fa-solid fa-user-shield text-secondary"></i> Proyectos de <span id="cs-nombre">…</span></h3>
      <button type="button" class="dlg-close" onclick="this.closest('dialog').close()"><i class="fa-solid fa-xmark"></i></button>
    </header>
    <div class="dlg-cuerpo">
      <p class="campo-ayuda">Marca los proyectos que este supervisor podrá ver. Solo verá esos, y dentro solo el <b>Kanban</b> y el <b>detalle</b> de las tareas.</p>
      <?php if (!$proyectosTodos): ?>
        <p class="cs-vacio">Aún no hay proyectos que asignar.</p>
      <?php else: ?>
      <div class="cs-lista">
        <?php foreach ($proyectosTodos as $p): ?>
        <label class="cs-item">
          <input type="checkbox" name="proyectos[]" value="<?= (int)$p['id'] ?>">
          <?= UI::icono($p['icono'] ?? 'FolderOpen') ?>
          <span class="truncate"><?= e($p['nombre']) ?></span>
        </label>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
    <footer>
      <button type="button" class="btn-outline btn-meca btn-neutro" onclick="this.closest('dialog').close()">Cancelar</button>
      <button type="submit" class="btn-primary btn-meca btn-agregar"><i class="fa-solid fa-check"></i> Guardar</button>
    </footer>
  </form>
</dialog>

<!-- Roles sugeridos (parametrizables en Ajustes) -->
<datalist id="lista-roles">
  <?php foreach (Catalogo::roles() as $rol): ?>
  <option value="<?= e($rol) ?>"></option>
  <?php endforeach; ?>
</datalist>

<?php UI::fin(); ?>
