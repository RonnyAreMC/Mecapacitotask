<?php
/**
 * Dashboard: resumen general y grid de proyectos.
 */
require_once __DIR__ . '/lib/core/bootstrap.php';

// Cada perfil entra a SU panel (lib/team/Perfiles.php): quien no programa (procesos, diseño, PO sin
// tareas de código, coordinación y gerencia) va al Resumen con su enfoque. Los proyectos siguen a
// un clic con «Proyectos» (?ver=proyectos), que es lo que usan los enlaces que van a las tarjetas.
if (empty($_GET['ver']) && Auth::usuario() && is_file(__DIR__ . '/lib/team/Perfiles.php')) {
    require_once __DIR__ . '/lib/team/Perfiles.php';
    if (Perfiles::enfoque(verComo() ?: Auth::usuario()) !== 'dev') {
        header('Location: ' . urlPanel('resumen.php'));
        exit;
    }
}

$proyectosRepo = new ProyectoRepo();
$miembrosRepo  = new MiembroRepo();
$tareasRepo    = new TareaRepo();

$proyectos = $proyectosRepo->todos();
$miembros  = $miembrosRepo->mapa();
$todasTareas = $tareasRepo->todas();

// Alcance del usuario: un colaborador de solo lectura ve unicamente
// los proyectos en los que participa (y las tareas de esos proyectos).
$alcance = alcanceProyectos();
if ($alcance !== null) {
    $proyectos   = soloProyectosVisibles($proyectos);
    $todasTareas = array_values(array_filter($todasTareas, fn($t) => isset($alcance[(int)$t['proyecto_id']])));
}

// "Ver como": solo los proyectos y tareas de esa persona
$verComo = verComo();
if ($verComo) {
    $vcId = (int)$verComo['id'];
    $todasTareas = array_values(array_filter($todasTareas, fn($t) => TareaRepo::tieneAsignado($t, $vcId)));
    $pidsVc = array_flip(array_map(fn($t) => (int)$t['proyecto_id'], $todasTareas));
    $proyectos = array_values(array_filter($proyectos, fn($p) => isset($pidsVc[(int)$p['id']])));
}

// Equipo completo, para elegir participantes al crear un proyecto
$opcionesEquipo = [];
$opcionesAnalistas = [0 => '— Sin PO —'];
// Quienes tienen rol de Scrum Master: el del proyecto es el único (además del
// administrador) que pone su horario de reuniones.
$opcionesScrum = [0 => '— Sin Scrum Master —'];
foreach ($miembrosRepo->todos() as $m) {
    $opcionesEquipo[$m['id']] = $m['nombre'] . ' · ' . $m['rol'];
    // El PO puede ser cualquiera (antes, solo los de Analistas)
    $opcionesAnalistas[$m['id']] = $m['nombre'] . ' · ' . $m['rol'];
    // El administrador también puede llevar un tablero: manda sobre todo.
    if (MiembroRepo::tieneAcceso($m, 'scrum') || MiembroRepo::tieneAcceso($m, 'admin')) {
        $opcionesScrum[$m['id']] = $m['nombre'] . ' · ' . $m['rol'];
    }
}


UI::inicio('Dashboard', 'dashboard');
UI::cabecera(
    'Proyectos <span class="text-secondary">' . e(Config::get('titulo')) . '</span>',
    $verComo
        ? 'Viendo solo los proyectos y tareas de <b>' . e($verComo['nombre']) . '</b>.'
        : ($alcance !== null
            ? 'Estos son los proyectos en los que participas.'
            : 'Gestiona los proyectos del equipo de programación: tareas, estados y colaboradores.'),
    // Botones de vidrio solo con ícono (el nombre, en la ayuda de vidrio) y, el
    // último para que no se corra al cambiar, el control Proyectos | Resumen:
    // el mismo que en resumen.php (estilos: admin.css, «Resumen del dashboard»)
    (Auth::esAdmin() && !$verComo && is_file(__DIR__ . '/tablero_equipos.php')
        ? '<a class="rs-boton rs-boton--icono" href="tablero_equipos.php" aria-label="Tablero de equipos" data-ds-tip="Tablero de equipos: dailies, avance y revisiones; quién va más bajo">' . UI::icono('ds-dashboard') . '</a>' : '')
    . '<button type="button" class="rs-boton rs-boton--icono" onclick="document.getElementById(\'dlg-dailies\').showModal()"
             aria-label="Dailies" data-ds-tip="Dailies: a qué hora se junta cada equipo">' . UI::icono('ds-agenda') . '</button>
     <button type="button" class="rs-boton rs-boton--icono rs-boton--primario solo-admin" onclick="document.getElementById(\'dlg-nuevo\').showModal()"
             aria-label="Nuevo proyecto" data-ds-tip="Nuevo proyecto">' . UI::icono('ds-mas') . '</button>
     <nav class="rs-vista" data-rs-vista data-activa="proyectos" aria-label="Vista del dashboard">
       <span class="rs-vista__pieza" aria-hidden="true"></span>
       <a class="rs-vista__op" href="index.php?ver=proyectos" data-vista-op="proyectos" aria-current="page" aria-label="Proyectos" data-ds-tip="Proyectos">' . UI::icono('ds-categoria') . '</a>
       <a class="rs-vista__op" href="resumen.php" data-vista-op="resumen" aria-label="Resumen" data-ds-tip="Resumen: tu día en un panel">' . UI::icono('ds-reportes') . '</a>
     </nav>',
    'nexo:saludando'   // en lugar de los indicadores: Nexo saluda, flotando suave
);

/* ---------- Horario de reuniones fijas ("dailies") ----------
   VER lo puede todo el mundo: un cuadro de horarios se comparte, y por eso se
   listan todos los proyectos y no solo los de cada quien. AÑADIR es otra cosa:
   solo el Scrum Master de ESE proyecto (y el administrador).

   El horario no sale del proyecto: se escribe aquí, porque un equipo tiene
   varias fijas (la daily, el refinamiento…) y porque lo que se consulta es la
   agenda del día, no el listado por proyecto. */
$hoyIso    = (int)date('N');
$ahora     = date('H:i');
$fijasRepo = new ReunionFijaRepo();
$mapaProy  = [];
foreach ($proyectosRepo->todos() as $p) {
    $mapaProy[(int)$p['id']] = $p;
}

$fijas = [];
foreach ($fijasRepo->todas() as $r) {
    $pid = (int)$r['proyecto_id'];
    if (!isset($mapaProy[$pid])) continue;   // proyecto borrado: la fija ya no dice nada
    $dias = ReunionFijaRepo::diasDe($r);
    $hoy  = in_array($hoyIso, $dias, true) && !Feriados::es(date('Y-m-d'));   // en feriado no hay reuniones fijas
    $fijas[] = [
        'r'        => $r,
        'proyecto' => $mapaProy[$pid],
        'dias'     => $dias,
        'hoy'      => $hoy,
        'pasada'   => $hoy && ($r['hora'] ?? '') < $ahora,
        'mia'      => puedeHorarioDelProyecto($pid),
    ];
}

// La siguiente de hoy: la primera que toca y todavía no ha pasado
$siguiente = null;
foreach ($fijas as $f) {
    if ($f['hoy'] && !$f['pasada']) { $siguiente = $f; break; }
}

// Proyectos donde ESTA persona puede poner horario (para el formulario):
// los que lleva como Scrum Master o como Product Owner.
$misProyectosScrum = [];
foreach ($mapaProy as $pid => $p) {
    if (puedeHorarioDelProyecto($pid)) {
        $misProyectosScrum[$pid] = $p['nombre'];
    }
}
?>

<?php
/* El resumen de tareas de cada tarjeta de abajo. Los indicadores de arriba
   (proyectos, tareas, terminadas…) se quitaron: arriba saluda Nexo. */
$finalesDash = Catalogo::estadosFinales();
$resumenes = [];
foreach ($proyectos as $p) $resumenes[(int)$p['id']] = $tareasRepo->resumen((int)$p['id']);
?>

<?php
/* Arriba, lo que nadie sabía sin preguntar por chat: a
   qué hora se subieron los últimos cambios al servidor de pruebas. */
// Solo los proyectos en los que participo: aquí salían los ocho del panel, y
// a quien no está en SIGE no le importa cuándo subió SIGE. El registro
// completo sigue en el módulo.
// Va como la primera diapositiva de «tu resumen» (lib/dashboard/resumen_tira.php), que
// suma tus tareas, lo que tienes por revisar, tu próxima reunión y lo pendiente.
$rtSlides = [];
if (puedeVerDeploys()) {
    $dtFilas = resumenDeploys(misProyectosDeploys($proyectos));
    if ($dtFilas) {
        $dtMiembros = $miembros;
        $dtVolver   = 'index';
        $dtCarrusel = true;
        require __DIR__ . '/lib/deploys/deploy_tira.php';
    }
} elseif (configDeploys()['activo'] && is_file(__DIR__ . '/lib/deploys/Cronograma.php')) {
    // Quien no entra a Despliegues (los dev) igual ve hasta cuándo puede subir los cambios de
    // sus proyectos, con la cuenta regresiva (lib/deploys/Cronograma.php): para eso es el horario
    require_once __DIR__ . '/lib/deploys/Cronograma.php';
    if (Cronograma::activo()) {
        $proxSub = 0;
        $quienesSub = [];
        foreach (misProyectosDeploys($proyectos) as $pSub) {
            $vSub = Cronograma::proxima((int)$pSub['id']);
            if ($vSub <= 0) continue;
            if ($proxSub === 0 || $vSub < $proxSub) { $proxSub = $vSub; $quienesSub = []; }
            if ($vSub === $proxSub) $quienesSub[] = aliasDeploy((int)$pSub['id']) ?: $pSub['nombre'];
        }
        if ($proxSub) {
            ob_start(); ?>
  <div class="dep-tira-main">
    <div class="dep-dato dep-dato--prox">
      <span class="dep-pulso dep-pulso--prox" aria-hidden="true"><?= UI::icono('Clock') ?></span>
      <div class="dep-dato__txt">
        <small>Hora límite para subir tus cambios</small>
        <b class="dep-hora"><?= e(Cronograma::diaLargo($proxSub)) ?> · <?= e(Cronograma::hora($proxSub)) ?></b>
        <span class="dep-sub"><b data-cuenta-regresiva data-corto data-hasta="<?= $proxSub ?>" data-ahora="<?= time() ?>">&nbsp;</b> · <?= e(implode(', ', $quienesSub)) ?></span>
      </div>
    </div>
  </div>
            <?php $rtSlides[] = ['clave' => 'deploys', 'nombre' => 'Subida de cambios', 'main' => ob_get_clean()];
        }
    }
}
$rtYo     = verComo() ?: Auth::usuario();
$rtTareas = $todasTareas;
require __DIR__ . '/lib/dashboard/resumen_tira.php';
?>

<?php if (empty($proyectos)): ?>
  <?php if ($verComo): ?>
    <?= UI::vacio('fa-mug-hot', 'Sin proyectos para ' . $verComo['nombre'], 'No tiene tareas asignadas en ningún proyecto. Quita el filtro "Ver como" para ver todo.') ?>
  <?php elseif ($alcance !== null): ?>
    <?= UI::vacio('fa-mug-hot', 'Todavía no participas en ningún proyecto', 'Cuando te asignen una tarea o te inviten a una reunión, el proyecto aparecerá aquí.') ?>
  <?php else: ?>
    <?= UI::vacio('fa-folder-plus', 'Aún no hay proyectos', 'Crea el primer proyecto del equipo con el botón "Nuevo proyecto".') ?>
  <?php endif; ?>
<?php else: ?>
<?php
// La salud de cada proyecto con la colorimetría: su barra de avance va con el tono de su estado
if (is_file(__DIR__ . '/lib/releases/Releases.php')) require_once __DIR__ . '/lib/releases/Releases.php';
$colorimetria = [];
foreach (Colorimetria::proyectos() as $fCol) $colorimetria[(int)$fCol['ref']] = $fCol['estado'];
?>
<section class="proyectos-admin-grid">
  <?php $iCard = 0; foreach ($proyectos as $p):
      $resumen = $resumenes[(int)$p['id']] ?? $tareasRepo->resumen((int)$p['id']);
      $total   = array_sum($resumen);
      $avance  = $tareasRepo->avance((int)$p['id']);
      $hechas  = $tareasRepo->completadas((int)$p['id']);
      $portada = UI::portadaDe($p);
      $color   = ProyectoRepo::colorBase($p);

      // Miembros con tareas en este proyecto
      $equipo = [];
      foreach ($tareasRepo->delProyecto((int)$p['id']) as $t) {
          foreach (TareaRepo::asignadosDe($t) as $mid) {
              if (isset($miembros[$mid])) $equipo[$mid] = $miembros[$mid];
          }
      }
  ?>
  <article class="proyecto-admin-card card-base<?= $portada ? '' : ' sin-portada' ?>" style="--pc:<?= $color ?>;--i:<?= $iCard++ ?>">
    <a class="pac-portada" href="proyecto.php?id=<?= (int)$p['id'] ?>" tabindex="-1" aria-hidden="true">
      <?php if ($portada): ?>
      <img src="<?= e(asset('iconos/ilustraciones/' . $portada . '.svg')) ?>" alt="" width="520" height="420" loading="lazy" decoding="async">
      <?php else: ?>
      <span class="pac-portada-icono"><?= UI::icono($p['icono'] ?? 'FolderOpen') ?></span>
      <?php endif; ?>
      <?= UI::badgeEstadoProyecto($p['estado']) ?>
      <span class="pac-icon"><?= UI::icono($p['icono'] ?? 'FolderOpen') ?></span>
    </a>
    <div class="pac-body">
      <h2 class="font-display"><a href="proyecto.php?id=<?= (int)$p['id'] ?>"><?= e($p['nombre']) ?></a></h2>
      <p class="pac-desc"><?= e($p['descripcion']) ?: 'Sin descripción.' ?></p>

      <!-- Solo lo que se pregunta: cuántas tareas hay y cuántas ya están
           terminadas (el detalle por estado está en el tablero). -->
      <?php $estCol = $colorimetria[(int)$p['id']] ?? 'nm'; ?>
      <p class="pac-resumen">
        <?php /* Solo ícono y número; lo que significa sale al pasar el mouse */ ?>
        <span data-ds-tip="<?= $total === 1 ? 'Tarea' : 'Tareas' ?>" aria-label="<?= $total ?> <?= $total === 1 ? 'tarea' : 'tareas' ?>"><?= UI::iconoDS('estado-check-cuadro', 16, 'pac-resumen__ico') ?><b><?= $total ?></b></span>
        <span class="pac-hechas" data-ds-tip="<?= $hechas === 1 ? 'Terminada' : 'Terminadas' ?>" aria-label="<?= $hechas ?> <?= $hechas === 1 ? 'terminada' : 'terminadas' ?>"><?= UI::iconoDS('estado-cumple', 16, 'pac-resumen__ico') ?><b><?= $hechas ?></b></span>
        <?php /* El estado del proyecto con la colorimetría: solo su ícono, en el mismo tono de la barra */ ?>
        <span class="pac-estado col-s-<?= e($estCol) ?>" data-ds-tip="<?= e(Colorimetria::nombre($estCol)) ?>" aria-label="Estado: <?= e(Colorimetria::nombre($estCol)) ?>"><?= Colorimetria::icono($estCol, 18) ?></span>
      </p>
      <div class="pac-progress col-s-<?= e($estCol) ?>" title="<?= e(Colorimetria::nombre($estCol)) ?>">
        <?= UI::progreso($avance, 'var(--col-solid)') ?>
      </div>

      <div class="pac-foot">
        <?= UI::avatarStack(array_values($equipo)) ?>
        <div class="pac-links">
          <?php if (!esSupervisor()): /* el supervisor no ve los repositorios */ ?>
          <?php foreach (ProyectoRepo::repos($p) as $repo): ?>
          <a href="<?= e($repo['url']) ?>" target="_blank" rel="noopener" class="pac-repo" title="Repositorio <?= e($repo['label']) ?>">
            <i class="fa-solid <?= e($repo['icono']) ?>"></i>
          </a>
          <?php endforeach; ?>
          <?php endif; ?>
          <?php /* Solo la flecha, con el mismo borde que los botones de los repos */ ?>
          <a href="proyecto.php?id=<?= (int)$p['id'] ?>" class="pac-repo pac-ir" title="Ver tablero" aria-label="Ver el tablero de <?= e($p['nombre']) ?>">
            <i class="fa-solid fa-arrow-right"></i>
          </a>
        </div>
      </div>
    </div>
  </article>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<!-- Modal: nuevo proyecto (asistente por pasos) -->
<dialog id="dlg-nuevo" class="dlg-meca dlg-wizard">
  <form method="post" action="actions.php" class="dlg-form wz">
    <input type="hidden" name="accion" value="proyecto_crear">
    <?= UI::wizardRiel('fa-folder-plus', 'Nuevo proyecto', 'Se creará en el panel del equipo', UI::PASOS_PROYECTO) ?>
    <div class="wz-cuerpo">
      <header>
        <div>
          <h4 class="wz-titulo-paso"></h4>
          <p class="wz-ayuda-paso"></p>
        </div>
        <button type="button" class="dlg-close" onclick="this.closest('dialog').close()"><i class="fa-solid fa-xmark"></i></button>
      </header>

      <section class="wz-panel">
        <label class="campo">
          <span>Nombre del proyecto</span>
          <input class="input-meca" name="nombre" required maxlength="80" placeholder="Ej. App de delivery">
        </label>
        <label class="campo">
          <span>Descripción</span>
          <textarea class="input-meca" name="descripcion" rows="3" placeholder="¿De qué trata el proyecto?"></textarea>
        </label>
        <label class="campo">
          <span>Fecha de inicio</span>
          <input class="input-meca" type="date" name="fecha_inicio">
          <small class="campo-ayuda">Cuándo arranca el proyecto. Puedes dejarlo vacío.</small>
        </label>
      </section>

      <section class="wz-panel">
        <label class="campo">
          <span>Participantes del proyecto</span>
          <?= UI::select('miembros', $opcionesEquipo, [], false, '', true) ?>
          <small class="campo-ayuda">Al asignar tareas solo aparecerán estas personas. Si no eliges a nadie, el proyecto queda abierto a todo el equipo.</small>
        </label>
        <label class="campo">
          <span><i class="fa-solid fa-user-tie"></i> Product Owner</span>
          <?= UI::select('po', $opcionesAnalistas, 0) ?>
          <small class="campo-ayuda">El PO del proyecto (se elige entre los analistas). Junto con el Scrum Master, crea y edita las tareas y pone el horario de reuniones.</small>
        </label>
        <label class="campo">
          <span><i class="fa-solid fa-user-shield"></i> Product Owner de relevo</span>
          <?= UI::select('po_relevo', [0 => '— Sin PO de relevo —'] + array_diff_key($opcionesAnalistas, [0 => true]), 0) ?>
          <small class="campo-ayuda">Cubre al PO principal cuando no está (vacaciones, permisos): tiene sus mismos permisos en el proyecto.</small>
        </label>
        <label class="campo">
          <span><i class="fa-solid fa-user-gear"></i> Scrum Master</span>
          <?= UI::select('scrum', $opcionesScrum, 0) ?>
          <small class="campo-ayuda">Quién lleva este proyecto. Junto con el Product Owner, es quien pone su horario de reuniones diarias.</small>
        </label>
        <label class="campo">
          <span><i class="fa-solid fa-users-gear"></i> Scrum Master de relevo</span>
          <?= UI::select('sm_relevo', [0 => '— Sin SM de relevo —'] + array_diff_key($opcionesScrum, [0 => true]), 0) ?>
          <small class="campo-ayuda">Cubre al Scrum Master principal cuando no está (vacaciones, permisos): tiene sus mismos permisos en el proyecto.</small>
        </label>
      </section>

      <section class="wz-panel">
        <div class="campo" data-sin-resumen>
          <span><i class="fa-solid fa-code-branch"></i> Repositorios</span>
          <?= UI::reposEditor() ?>
        </div>
        <label class="campo">
          <span>Estado</span>
          <?= UI::select('estado', array_map(fn($v) => $v[0], Catalogo::estadosProyecto()), 'activo') ?>
        </label>
      </section>

      <section class="wz-panel">
        <div class="campo" data-sin-resumen>
          <span>Portada</span>
          <?= UI::selectorPortada() ?>
        </div>
        <div class="campo" data-sin-resumen>
          <span>Ícono</span>
          <?= UI::selectorIcono() ?>
        </div>
        <div class="campo" data-sin-resumen>
          <span>Color</span>
          <?= UI::colorPicker(0) ?>
        </div>
      </section>

      <div class="wz-pie">
        <span class="wz-contador"></span>
        <div class="wz-acciones">
          <button type="button" class="btn-outline btn-meca btn-neutro wz-atras"><i class="fa-solid fa-arrow-left"></i> Atrás</button>
          <button type="button" class="btn-primary btn-meca wz-siguiente">Siguiente <i class="fa-solid fa-arrow-right"></i></button>
          <button type="submit" class="btn-primary btn-meca btn-agregar wz-guardar"><i class="fa-solid fa-check"></i> Crear proyecto</button>
        </div>
      </div>
    </div>
  </form>
</dialog>

<?php require __DIR__ . '/lib/meetings/modal_dailies.php'; ?>

<?php UI::fin(); ?>
