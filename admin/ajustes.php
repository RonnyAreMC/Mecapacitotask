<?php
/**
 * Ajustes: parametrizacion del panel, organizada en tabs.
 *  - Identidad: textos y colores de marca
 *  - Catalogos: estados de tarea, prioridades, estados de proyecto y equipos
 *  - Iconos: galeria visual (clic para elegir, sin escribir clases)
 *  - Roles: sugerencias de rol
 *  - Correo: notificaciones (SMTP o API de Gmail)
 * Todo se guarda junto en data/config.json con un solo boton.
 */
require_once __DIR__ . '/lib/core/bootstrap.php';
Auth::requiereAdmin();

$cfg = Config::all();
$co  = $cfg['correo'];

// Galería: el set completo del design system (admin/iconos). Los ya elegidos
// van primero y se conservan aunque sean de los viejos fa-*, para no dejar sin
// ícono a un proyecto que se creó antes de la migración.
$galeriaIconos = array_values(array_unique(array_merge($cfg['iconos'], UI::nombresIconos())));

UI::inicio('Ajustes', 'ajustes');
UI::cabecera(
    'Ajustes del <span class="text-secondary">panel</span>',
    'Todo es parametrizable. Los cambios se guardan con el botón "Guardar ajustes".',
    (is_file(__DIR__ . '/actualizar.php') ? '<a class="btn-outline btn-meca btn-azul" href="actualizar.php" title="Después de subir una versión nueva: revisa que esté todo y deja la IA lista">'
        . '<i class="fa-solid fa-rotate"></i> Actualizar el panel</a> ' : '') .
    '<form method="post" action="actions.php" class="inline-form"
           data-confirmar="Se perderán todos los ajustes personalizados y el panel volverá a sus valores por defecto."
           data-confirmar-titulo="¿Restaurar los defaults?" data-confirmar-ok="Sí, restaurar">
       <input type="hidden" name="accion" value="config_reset">
       <button class="btn-outline btn-meca btn-rojo"><i class="fa-solid fa-rotate-left"></i> Restaurar defaults</button>
     </form>'
);
?>

<!-- Tabs -->
<div class="tabs-meca" data-clave="ajustes">
  <button type="button" class="tab-btn active" data-tab="identidad"><?= UI::icono('UserPaper') ?> Identidad</button>
  <button type="button" class="tab-btn" data-tab="catalogos"><?= UI::icono('MenuBoard') ?> Catálogos</button>
  <button type="button" class="tab-btn" data-tab="iconos"><?= UI::icono('ArrangeSquare') ?> Íconos</button>
  <button type="button" class="tab-btn" data-tab="roles"><?= UI::icono('UserAppoint') ?> Roles</button>
  <button type="button" class="tab-btn" data-tab="correo"><?= UI::icono('EmailEnvelope') ?> Correo</button>
  <button type="button" class="tab-btn" data-tab="reuniones"><?= UI::icono('CalendarCheck') ?> Reuniones</button>
  <button type="button" class="tab-btn" data-tab="deploys"><?= UI::icono('Upload') ?> Despliegues</button>
  <button type="button" class="tab-btn" data-tab="acceso"><?= UI::icono('ShieldTick') ?> Acceso y respaldo</button>
</div>

<form method="post" action="actions.php" class="ajustes-form" enctype="multipart/form-data">
  <input type="hidden" name="accion" value="config_guardar">

  <!-- ================= TAB: Identidad ================= -->
  <div class="tab-panel" data-panel="identidad">
    <div class="ajustes-grid">
      <section class="card-base ajuste-card">
        <h2 class="font-display"><i class="fa-solid fa-palette text-secondary"></i> Colores de marca</h2>
        <p class="ajuste-ayuda">Toca una tarjeta para elegir el color. Se aplican a botones, enlaces y acentos de todo el panel.</p>
        <div class="tarjetas-color">
          <label class="tarjeta-color" style="--tc:<?= e($cfg['color_secundario']) ?>">
            <input type="color" name="color_secundario" value="<?= e($cfg['color_secundario']) ?>">
            <?= UI::icono('ds-ia', 'tc-icono') ?>
            <span class="tc-nombre">Color principal</span>
            <b class="tc-hex"><?= e(strtoupper($cfg['color_secundario'])) ?></b>
          </label>
          <label class="tarjeta-color" style="--tc:<?= e($cfg['color_acento']) ?>">
            <input type="color" name="color_acento" value="<?= e($cfg['color_acento']) ?>">
            <i class="fa-solid fa-star tc-icono"></i>
            <span class="tc-nombre">Color de acento</span>
            <b class="tc-hex"><?= e(strtoupper($cfg['color_acento'])) ?></b>
          </label>
        </div>
      </section>

      <section class="card-base ajuste-card">
        <h2 class="font-display"><i class="fa-solid fa-id-badge text-secondary"></i> Identidad del panel</h2>
        <div class="campo-doble">
          <label class="campo">
            <span>Título</span>
            <input class="input-meca" name="titulo" maxlength="30" value="<?= e($cfg['titulo']) ?>">
          </label>
          <label class="campo">
            <span>Subtítulo</span>
            <input class="input-meca" name="subtitulo" maxlength="30" value="<?= e($cfg['subtitulo']) ?>">
          </label>
        </div>

        <div class="campo logo-campo">
          <span>Logo del panel</span>
          <div class="logo-config">
            <span class="logo-prev"><img src="<?= e(logoPanel()) ?>" alt="Logo actual"></span>
            <div class="logo-config-txt">
              <?= UI::archivo(['name' => 'logo', 'variante' => 'inline', 'accept' => 'image/png,image/jpeg,image/webp', 'ayuda' => 'PNG cuadrado · máx 5 MB', 'maxMB' => 5]) ?>
              <small class="campo-ayuda">PNG con fondo transparente, cuadrado (se ve en el menú, el login y la pestaña del navegador).</small>
              <?php if (!empty($cfg['logo'])): ?>
              <label class="logo-quitar"><input type="checkbox" name="logo_quitar" value="1"> Quitar y volver al logo por defecto</label>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </section>

      <?php /* Temporada navideña: se ve aquí y se edita en su modal (dlg-navidad, al final de la página) */
        $nvT = UI::navidad();
        $nvFmt = fn(string $f) => (int)date('j', strtotime($f)) . ' ' . ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'][(int)date('n', strtotime($f)) - 1] . ' ' . date('Y', strtotime($f));
        $nvEstado = !$nvT['activa'] ? ['Apagada', 'bl-t--gris'] : ($nvT['vigente'] ? ['Encendida · se ve ahora', 'bl-t--verde'] : ['Encendida · empieza el ' . $nvFmt($nvT['inicio']), 'bl-t--azul']); ?>
      <section class="card-base ajuste-card nvaj">
        <span class="nvaj__ico" aria-hidden="true"><svg viewBox="0 0 24 24" width="28" height="28"><path d="M12 13c-2-4-6-5-9-3 1 1 1.3 2.2.6 3.2 1.4-.2 2.4.6 2.6 1.9 1-.9 2.3-.9 3.3 0 .3-1.3 1.4-2 2.5-2.1z" fill="#1F7A4D" stroke="#C9A227" stroke-width=".6" stroke-linejoin="round"/><path d="M12 13c2-4 6-5 9-3-1 1-1.3 2.2-.6 3.2-1.4-.2-2.4.6-2.6 1.9-1-.9-2.3-.9-3.3 0-.3-1.3-1.4-2-2.5-2.1z" fill="#27925C" stroke="#C9A227" stroke-width=".6" stroke-linejoin="round"/><circle cx="10.4" cy="13.6" r="2" fill="#C2333A"/><circle cx="13.6" cy="13.6" r="2" fill="#D9404A"/><circle cx="12" cy="11.4" r="2" fill="#B22A31"/></svg></span>
        <div class="nvaj__txt">
          <h2 class="font-display">Temporada navideña</h2>
          <p class="ajuste-ayuda">Adornos en dorado, verde y rojo sobre los colores del panel: pestañas con canto dorado, guirnalda de luces, esferas junto al título, el logo y tu foto con gorrito, regalos en los proyectos y Papá Noel que aparece en una esquina. Solo se ve entre sus fechas.</p>
        </div>
        <dl class="nvaj__datos">
          <div><dt>Estado</dt><dd><span class="bl-est <?= $nvEstado[1] ?>"><?= e($nvEstado[0]) ?></span></dd></div>
          <div><dt>Fechas</dt><dd><?= e($nvFmt($nvT['inicio'])) ?> → <?= e($nvFmt($nvT['fin'])) ?></dd></div>
          <div><dt>Copos y Papá Noel</dt><dd><?= ($nvT['copos'] ? 'Copos' : 'Sin copos') . ' · ' . ($nvT['santa'] ? 'Papá Noel' : 'sin Papá Noel') ?></dd></div>
        </dl>
        <button type="button" class="mc-iconbtn" onclick="document.getElementById('dlg-navidad').showModal()" aria-label="Editar la temporada navideña" data-ds-tip="Editar la temporada navideña"><?= UI::iconoDS('editar', 18) ?></button>
      </section>

      <?php /* Año nuevo / año viejo: del mismo catálogo de temporadas (encender una apaga la otra); se edita en dlg-anionuevo */
        $anT = UI::anioNuevo();
        $anEstado = !$anT['activa'] ? ['Apagado', 'bl-t--gris'] : ($anT['vigente'] ? ['Encendido · se ve ahora', 'bl-t--verde'] : ['Encendido · empieza el ' . $nvFmt($anT['inicio']), 'bl-t--azul']); ?>
      <section class="card-base ajuste-card nvaj">
        <span class="nvaj__ico" aria-hidden="true"><svg viewBox="0 0 24 24" width="28" height="28"><g stroke-width="1.6" stroke-linecap="round"><path d="M12 12V3" stroke="#C9A227"/><path d="M12 12l6.4-6.4" stroke="#E23B3B"/><path d="M12 12h9" stroke="#22A45D"/><path d="M12 12l6.4 6.4" stroke="#2B76F7"/><path d="M12 12v9" stroke="#F5C518"/><path d="M12 12l-6.4 6.4" stroke="#EC6FA8"/><path d="M12 12H3" stroke="#F97316"/><path d="M12 12L5.6 5.6" stroke="#8B5CF6"/></g><circle cx="12" cy="12" r="2.2" fill="#F1D27A"/></svg></span>
        <div class="nvaj__txt">
          <h2 class="font-display">Año nuevo · año viejo</h2>
          <p class="ajuste-ayuda">A la ecuatoriana: serpentinas bajo la cabecera, la cuenta regresiva a la medianoche, la cábala del color con el que cada quien recibe el <?= (int)$anT['anio'] ?> (amarillo, rojo, verde, blanco… y qué significa), el monigote del año viejo para quemarlo con su testamento y fuegos artificiales. Solo se ve entre sus fechas; al encenderlo se apaga la Navidad.</p>
        </div>
        <dl class="nvaj__datos">
          <div><dt>Estado</dt><dd><span class="bl-est <?= $anEstado[1] ?>"><?= e($anEstado[0]) ?></span></dd></div>
          <div><dt>Fechas</dt><dd><?= e($nvFmt($anT['inicio'])) ?> → <?= e($nvFmt($anT['fin'])) ?></dd></div>
          <div><dt>Qué lleva</dt><dd><?= e(implode(' · ', array_filter([$anT['cabala'] ? 'Cábalas' : '', $anT['monigote'] ? 'Año viejo (' . number_format((int)$anT['vida'], 0, ',', '.') . ' de vida)' : '', $anT['monigote'] && $anT['claude'] ? 'Mascota de Claude Code (' . number_format((int)$anT['vida_claude'], 0, ',', '.') . ')' : '', $anT['fuegos'] ? 'Fuegos' : '', $anT['pirotecnia'] ? 'Pirotecnia en el menú' : ''])) ?: 'Solo serpentinas y la cuenta') ?></dd></div>
        </dl>
        <button type="button" class="mc-iconbtn" onclick="document.getElementById('dlg-anionuevo').showModal()" aria-label="Editar el Año nuevo" data-ds-tip="Editar el Año nuevo"><?= UI::iconoDS('editar', 18) ?></button>
      </section>

    </div>
  </div>

  <!-- ================= TAB: Catalogos (stepper) ================= -->
  <div class="tab-panel" data-panel="catalogos" hidden>

    <div class="stepper" data-clave="catalogos">
      <button type="button" class="paso active" data-paso="1">
        <span class="paso-num">1</span>
        <span class="paso-txt"><i class="fa-solid fa-list-check"></i> Estados de tarea</span>
      </button>
      <span class="paso-linea"></span>
      <button type="button" class="paso" data-paso="2">
        <span class="paso-num">2</span>
        <span class="paso-txt"><i class="fa-solid fa-angles-up"></i> Prioridades</span>
      </button>
      <span class="paso-linea"></span>
      <button type="button" class="paso" data-paso="3">
        <span class="paso-num">3</span>
        <span class="paso-txt"><i class="fa-solid fa-folder-open"></i> Estados de proyecto</span>
      </button>
      <span class="paso-linea"></span>
      <button type="button" class="paso" data-paso="4">
        <span class="paso-num">4</span>
        <span class="paso-txt"><i class="fa-solid fa-people-group"></i> Equipos</span>
      </button>
    </div>

    <div class="paso-panel" data-paso-panel="1">
    <div class="ajustes-grid">
      <section class="card-base ajuste-card">
        <h2 class="font-display"><i class="fa-solid fa-list-check text-secondary"></i> Estados de tarea</h2>
        <p class="ajuste-ayuda">
          La bandera <i class="fa-solid fa-flag-checkered"></i> marca los que cuentan como <b>completada</b> para el % de avance.
        </p>
        <div class="mc-tabla">
          <div class="mc-tabla-head mc-head-azul">
            <span><i class="fa-solid fa-list-check"></i> Estado</span>
            <button type="button" class="mc-tabla-add btn-agregar-fila" data-lista="cuerpo-et" data-plantilla="tpl-et" data-insertar="inicio">
              <i class="fa-solid fa-plus"></i> Agregar
            </button>
          </div>
          <div class="mc-tabla-cuerpo ajuste-lista" id="cuerpo-et">
            <?php $i = 0; foreach ($cfg['estados_tarea'] as $k => $v): ?>
            <div class="mc-fila mf-estado">
              <input type="hidden" name="et[<?= $i ?>][key]" value="<?= e($k) ?>">
              <input class="input-meca input-icono" name="et[<?= $i ?>][icono]" value="<?= e($v['icono'] ?? 'fa-circle-dot') ?>" title="Ícono (clase Font Awesome)">
              <input class="mc-fila-dato" name="et[<?= $i ?>][label]" maxlength="24" value="<?= e($v['label']) ?>" placeholder="Nombre del estado">
              <input type="color" name="et[<?= $i ?>][color]" value="<?= e($v['color']) ?>" title="Color">
              <label class="chk-final" title="Cuenta como completada">
                <input type="checkbox" name="et[<?= $i ?>][final]" <?= !empty($v['final']) ? 'checked' : '' ?>>
                <i class="fa-solid fa-flag-checkered"></i>
              </label>
              <button type="button" class="accion-btn accion-peligro btn-quitar-fila" title="Eliminar"><i class="fa-solid fa-trash"></i></button>
            </div>
            <?php $i++; endforeach; ?>
          </div>
        </div>
      </section>

    </div>
    </div>

    <div class="paso-panel" data-paso-panel="2" hidden>
    <div class="ajustes-grid">
      <section class="card-base ajuste-card">
        <h2 class="font-display"><i class="fa-solid fa-angles-up text-secondary"></i> Prioridades</h2>
        <p class="ajuste-ayuda">El orden aquí define el orden en la tabla (la última es la más urgente).</p>
        <div class="mc-tabla">
          <div class="mc-tabla-head mc-head-naranja">
            <span><i class="fa-solid fa-angles-up"></i> Prioridad</span>
            <button type="button" class="mc-tabla-add btn-agregar-fila" data-lista="cuerpo-pr" data-plantilla="tpl-pr" data-insertar="inicio">
              <i class="fa-solid fa-plus"></i> Agregar
            </button>
          </div>
          <div class="mc-tabla-cuerpo ajuste-lista" id="cuerpo-pr">
            <?php $i = 0; foreach ($cfg['prioridades'] as $k => $v): ?>
            <div class="mc-fila mf-prio">
              <input type="hidden" name="pr[<?= $i ?>][key]" value="<?= e($k) ?>">
              <input class="input-meca input-icono" name="pr[<?= $i ?>][icono]" value="<?= e($v['icono'] ?? 'fa-equals') ?>" title="Ícono (clase Font Awesome)">
              <input class="mc-fila-dato" name="pr[<?= $i ?>][label]" maxlength="24" value="<?= e($v['label']) ?>" placeholder="Nombre de la prioridad">
              <input type="color" name="pr[<?= $i ?>][color]" value="<?= e($v['color']) ?>" title="Color">
              <button type="button" class="accion-btn accion-peligro btn-quitar-fila" title="Eliminar"><i class="fa-solid fa-trash"></i></button>
            </div>
            <?php $i++; endforeach; ?>
          </div>
        </div>
      </section>

    </div>
    </div>

    <div class="paso-panel" data-paso-panel="3" hidden>
    <div class="ajustes-grid">
      <section class="card-base ajuste-card">
        <h2 class="font-display"><i class="fa-solid fa-folder-open text-secondary"></i> Estados de proyecto</h2>
        <p class="ajuste-ayuda">Ej. "En propuesta", "Mantenimiento".</p>
        <div class="mc-tabla">
          <div class="mc-tabla-head mc-head-morado">
            <span><i class="fa-solid fa-folder-open"></i> Estado</span>
            <button type="button" class="mc-tabla-add btn-agregar-fila" data-lista="cuerpo-ep" data-plantilla="tpl-ep" data-insertar="inicio">
              <i class="fa-solid fa-plus"></i> Agregar
            </button>
          </div>
          <div class="mc-tabla-cuerpo ajuste-lista" id="cuerpo-ep">
            <?php $i = 0; foreach (Catalogo::estadosProyecto() as $k => [$label, $icono]): ?>
            <div class="mc-fila mf-simple">
              <input type="hidden" name="ep[<?= $i ?>][key]" value="<?= e($k) ?>">
              <input class="input-meca input-icono" name="ep[<?= $i ?>][icono]" value="<?= e($icono) ?>" title="Ícono (clase Font Awesome)">
              <input class="mc-fila-dato" name="ep[<?= $i ?>][label]" maxlength="24" value="<?= e($label) ?>" placeholder="Nombre del estado">
              <button type="button" class="accion-btn accion-peligro btn-quitar-fila" title="Eliminar"><i class="fa-solid fa-trash"></i></button>
            </div>
            <?php $i++; endforeach; ?>
          </div>
        </div>
      </section>

    </div>
    </div>

    <div class="paso-panel" data-paso-panel="4" hidden>
    <div class="ajustes-grid">
      <section class="card-base ajuste-card">
        <h2 class="font-display"><i class="fa-solid fa-people-group text-secondary"></i> Equipos</h2>
        <p class="ajuste-ayuda">Cada equipo tiene su página propia en el menú (ej. "Programadores", "Analistas", "Diseño").</p>
        <div class="mc-tabla">
          <div class="mc-tabla-head mc-head-verde">
            <span><i class="fa-solid fa-people-group"></i> Equipo</span>
            <button type="button" class="mc-tabla-add btn-agregar-fila" data-lista="cuerpo-eqs" data-plantilla="tpl-eqs" data-insertar="inicio">
              <i class="fa-solid fa-plus"></i> Agregar
            </button>
          </div>
          <div class="mc-tabla-cuerpo ajuste-lista" id="cuerpo-eqs">
            <?php $i = 0; foreach (Catalogo::equipos() as $k => [$label, $icono]): ?>
            <div class="mc-fila mf-simple">
              <input type="hidden" name="eqs[<?= $i ?>][key]" value="<?= e($k) ?>">
              <input class="input-meca input-icono" name="eqs[<?= $i ?>][icono]" value="<?= e($icono) ?>" title="Ícono (clase Font Awesome)">
              <input class="mc-fila-dato" name="eqs[<?= $i ?>][label]" maxlength="24" value="<?= e($label) ?>" placeholder="Nombre del equipo">
              <button type="button" class="accion-btn accion-peligro btn-quitar-fila" title="Eliminar"><i class="fa-solid fa-trash"></i></button>
            </div>
            <?php $i++; endforeach; ?>
          </div>
        </div>
      </section>
    </div>
    </div>

    <div class="paso-nav">
      <button type="button" class="btn-outline btn-meca btn-neutro btn-sm" id="paso-prev" disabled>
        <i class="fa-solid fa-arrow-left"></i> Anterior
      </button>
      <span class="paso-indicador" id="paso-indicador">Paso 1 de 4</span>
      <button type="button" class="btn-outline btn-meca btn-neutro btn-sm" id="paso-next">
        Siguiente <i class="fa-solid fa-arrow-right"></i>
      </button>
    </div>

    <p class="ajuste-ayuda ajuste-nota">
      <i class="fa-solid fa-circle-info"></i>
      Si quitas un estado, prioridad o equipo en uso, lo afectado pasa automáticamente a la primera opción de su catálogo.
    </p>
  </div>

  <!-- ================= TAB: Iconos ================= -->
  <div class="tab-panel" data-panel="iconos" hidden>
    <div class="ajustes-grid">
      <section class="card-base ajuste-card ajuste-card-ancha">
        <h2 class="font-display"><i class="fa-solid fa-icons text-secondary"></i> Íconos de proyecto</h2>
        <p class="ajuste-ayuda">
          Haz clic para elegir los íconos disponibles al crear un proyecto — se agregan solos, sin escribir nada.
          Los seleccionados se marcan hundidos y en color.
        </p>
        <input type="hidden" name="iconos" id="iconos-valor" value="<?= e(implode("\n", $cfg['iconos'])) ?>">
        <div class="icon-galeria">
          <?php foreach ($galeriaIconos as $ic): ?>
          <button type="button" class="ig-btn <?= in_array($ic, $cfg['iconos'], true) ? 'sel' : '' ?>"
                  data-icono="<?= e($ic) ?>" title="<?= e($ic) ?>">
            <?= UI::icono($ic) ?>
          </button>
          <?php endforeach; ?>
        </div>
        <p class="ajuste-ayuda"><span id="iconos-conteo"><?= count($cfg['iconos']) ?></span> seleccionados
          de <?= count($galeriaIconos) ?> disponibles. Aquí está el set entero del design
          system: si falta alguno, se suelta su SVG en <code>admin/iconos</code> y aparece
          en esta galería sin tocar nada más.
        </p>
      </section>
    </div>
  </div>

  <!-- ================= TAB: Roles ================= -->
  <div class="tab-panel" data-panel="roles" hidden>
    <div class="ajustes-grid">
      <section class="card-base ajuste-card ajuste-card-tabla">
        <h2 class="font-display"><i class="fa-solid fa-user-tag text-secondary"></i> Roles sugeridos</h2>
        <p class="ajuste-ayuda">Se sugieren al escribir el rol de un colaborador. Edita en línea y guarda con "Guardar ajustes".</p>
        <div class="mc-tabla">
          <div class="mc-tabla-head">
            <span><i class="fa-solid fa-user-tag"></i> Rol</span>
            <button type="button" class="mc-tabla-add btn-agregar-fila" data-lista="cuerpo-rl" data-plantilla="tpl-rl" data-insertar="inicio">
              <i class="fa-solid fa-plus"></i> Agregar
            </button>
          </div>
          <div class="mc-tabla-cuerpo ajuste-lista" id="cuerpo-rl">
            <?php foreach ($cfg['roles'] as $rol): ?>
            <div class="mc-fila">
              <input class="mc-fila-dato" name="rl[]" maxlength="40" value="<?= e($rol) ?>" readonly>
              <button type="button" class="accion-btn btn-editar-fila" title="Editar"><i class="fa-solid fa-pen"></i></button>
              <button type="button" class="accion-btn accion-peligro btn-quitar-fila" title="Eliminar"><i class="fa-solid fa-trash"></i></button>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </section>
    </div>
  </div>

  <!-- ================= TAB: Correo ================= -->
  <div class="tab-panel" data-panel="correo" hidden>
    <div class="ajustes-grid">
      <section class="card-base ajuste-card ajuste-card-ancha">
        <h2 class="font-display"><i class="fa-solid fa-envelope text-secondary"></i> Notificaciones por correo</h2>
        <p class="ajuste-ayuda">
          Cuando se asigne una tarea a alguien con correo registrado, le llegará un aviso automático.
        </p>

        <label class="chk-linea">
          <input type="checkbox" name="correo[activo]" <?= !empty($co['activo']) ? 'checked' : '' ?>>
          <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
          Activar envío de correos
        </label>

        <div class="campo-doble">
          <label class="campo"><span>Método de envío</span>
            <?= UI::select('correo[modo]', ['smtp' => 'SMTP (contraseña de aplicación)', 'gmail_api' => 'API de Gmail (OAuth de Google Cloud)'], $co['modo'] ?? 'smtp') ?>
          </label>
          <label class="campo"><span>Nombre del remitente</span>
            <input class="input-meca" name="correo[remitente]" value="<?= e($co['remitente']) ?>">
          </label>
        </div>
        <div class="campo-doble">
          <label class="campo"><span>Correo remitente (cuenta que envía)</span>
            <input class="input-meca" type="email" name="correo[usuario]" value="<?= e($co['usuario']) ?>" placeholder="tucorreo@gmail.com">
          </label>
          <label class="campo"><span>URL del panel (botón "Ver tablero" del correo)</span>
            <input class="input-meca" type="url" name="correo[url_panel]" value="<?= e($co['url_panel']) ?>" placeholder="https://panel.innotech-solutions.com.ec/admin">
            <?php $urlLogo = Mailer::logoUrlPublica(); ?>
            <small class="campo-ayuda">
              <?php if ($urlLogo !== ''): ?>
                De aquí sale también la imagen de los correos:
                <a href="<?= e($urlLogo) ?>" target="_blank" rel="noopener">abrirla en una pestaña</a>.
                Si ahí no se ve el logo, tampoco se verá en el correo.
              <?php else: ?>
                Sin esta URL los correos salen sin logo y sin botón: no hay forma de
                construir enlaces absolutos.
              <?php endif; ?>
            </small>
          </label>
        </div>

        <h3 class="correo-sub"><i class="fa-solid fa-bell text-secondary"></i> ¿Qué avisar?</h3>
        <label class="chk-linea">
          <input type="checkbox" name="correo[avisar_asignacion]" <?= !empty($co['avisar_asignacion']) ? 'checked' : '' ?>>
          <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
          Avisar a la persona cuando se le asigna una tarea
        </label>
        <label class="chk-linea">
          <input type="checkbox" name="correo[avisar_proyecto]" <?= !empty($co['avisar_proyecto']) ? 'checked' : '' ?>>
          <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
          Avisar cuando se le suma al equipo de un proyecto
        </label>
        <label class="chk-linea">
          <input type="checkbox" name="correo[avisar_intercambio]" <?= !empty($co['avisar_intercambio']) ? 'checked' : '' ?>>
          <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
          Avisar de las propuestas de intercambio de tareas y sus respuestas
        </label>
        <div class="chk-con-campo">
          <label class="chk-linea">
            <input type="checkbox" name="correo[avisar_recordatorio]" <?= !empty($co['avisar_recordatorio']) ? 'checked' : '' ?>>
            <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
            Recordar tareas próximas a vencer
          </label>
          <label class="campo campo-inline"><span>días antes</span>
            <input class="input-meca" type="number" min="0" max="30" name="correo[dias_recordatorio]" value="<?= (int)($co['dias_recordatorio'] ?? 3) ?>" style="width:90px">
          </label>
        </div>
        <p class="ajuste-ayuda">Avisos de <b>proyecto completado</b> (todas sus tareas entregadas) y de
          <b>requerimiento suelto terminado</b>. Los correos de abajo reciben SIEMPRE (mientras el correo esté configurado).</p>
        <label class="campo"><span>Correo del administrador (recibe los avisos de proyecto completado y de requerimiento terminado)</span>
          <input class="input-meca" type="email" name="correo[admin_email]" value="<?= e($co['admin_email'] ?? '') ?>" placeholder="tucorreo@gmail.com">
        </label>
        <label class="campo"><span>Otros correos que también reciben estos avisos</span>
          <textarea class="input-meca" name="correo[correos_aviso]" rows="3"
                    placeholder="jefe@empresa.com, coordinacion@empresa.com&#10;otro@empresa.com"><?= e($co['correos_aviso'] ?? '') ?></textarea>
          <small class="campo-ayuda">Uno por línea o separados por coma. Todos reciben el mismo aviso, sin depender de la casilla de abajo.</small>
        </label>
        <label class="chk-linea">
          <input type="checkbox" name="correo[avisar_completado]" <?= !empty($co['avisar_completado']) ? 'checked' : '' ?>>
          <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
          Avisar también a TODAS las personas con acceso de administrador
        </label>

        <p class="ajuste-ayuda"><b>Solo para SMTP</b> — con Gmail usa una
          <a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener">contraseña de aplicación</a>:</p>
        <div class="campo-doble">
          <label class="campo"><span>Servidor SMTP</span>
            <input class="input-meca" name="correo[host]" value="<?= e($co['host']) ?>" placeholder="smtp.gmail.com">
          </label>
          <label class="campo"><span>Puerto (587 o 465)</span>
            <input class="input-meca" type="number" name="correo[puerto]" value="<?= (int)$co['puerto'] ?>">
          </label>
        </div>
        <label class="campo"><span>Contraseña de aplicación</span>
          <input class="input-meca" type="password" name="correo[clave]" value="" placeholder="<?= !empty($co['clave']) ? '•••••••• guardada' : 'xxxx xxxx xxxx xxxx' ?>">
        </label>

        <p class="ajuste-ayuda"><b>Solo para API de Gmail</b> (proyecto de Google Cloud con scope <code>gmail.send</code>):</p>
        <label class="campo"><span>Client ID</span>
          <input class="input-meca" name="correo[client_id]" value="<?= e($co['client_id'] ?? '') ?>" placeholder="xxxx.apps.googleusercontent.com">
        </label>
        <div class="campo-doble">
          <label class="campo"><span>Client Secret</span>
            <input class="input-meca" type="password" name="correo[client_secret]" value="" placeholder="<?= !empty($co['client_secret']) ? '•••••••• guardado' : '' ?>">
          </label>
          <label class="campo"><span>Refresh Token</span>
            <input class="input-meca" type="password" name="correo[refresh_token]" value="" placeholder="<?= !empty($co['refresh_token']) ? '•••••••• guardado' : '' ?>">
          </label>
        </div>

        <!-- El refresh token no hay que buscarlo a mano: se consigue autorizando
             con la cuenta que enviará (Gmail manda desde quien autoriza). -->
        <div class="conectar-envio <?= !empty($co['refresh_token']) ? 'ok' : '' ?>">
          <div class="ce-txt">
            <?php if (!empty($co['refresh_token'])): ?>
              <strong><i class="fa-solid fa-circle-check"></i> Cuenta de envío conectada</strong>
              <small>Los correos salen desde <b><?= e($co['usuario'] ?: '—') ?></b>. Vuelve a conectar si cambias de cuenta.</small>
            <?php else: ?>
              <strong><i class="fa-solid fa-triangle-exclamation"></i> Falta conectar la cuenta de envío</strong>
              <small>Guarda primero el Client ID y el Secret. Luego autoriza <b>con la cuenta que enviará</b>
                     (no con la tuya): Gmail siempre manda desde quien autoriza.</small>
            <?php endif; ?>
          </div>
          <?php if (Mailer::puedeConectar()): ?>
          <a class="btn-google btn-sm" href="<?= e(Mailer::urlConectar()) ?>">
            <img src="../assets/google.svg" alt="" width="17" height="17">
            <?= !empty($co['refresh_token']) ? 'Volver a conectar' : 'Conectar cuenta de envío' ?>
          </a>
          <?php else: ?>
          <span class="ajuste-ayuda">Pon el Client ID y el Client Secret, guarda, y aquí aparecerá el botón.</span>
          <?php endif; ?>
        </div>
        <!-- La URI se calcula desde la URL con la que estás navegando ahora: si
             entras por localhost es la de localhost, y esa TAMBIÉN hay que
             registrarla en Google Cloud o sale redirect_uri_mismatch. -->
        <p class="ajuste-ayuda">
          URI de redirección que está usando este panel <b>ahora mismo</b> — regístrala en Google Cloud
          (Credenciales → tu ID de cliente → URIs de redireccionamiento autorizados):
        </p>
        <div class="chip-copiar" style="margin-bottom:6px">
          <code><?= e(GoogleLogin::redirectUri()) ?></code>
          <button type="button" class="accion-btn btn-copiar" data-copiar="<?= e(GoogleLogin::redirectUri()) ?>" title="Copiar"><i class="fa-regular fa-copy"></i></button>
        </div>
        <small class="campo-ayuda">
          Puedes tener varias registradas (la de local y la del servidor). Además, la pantalla de
          consentimiento necesita el permiso <code>gmail.send</code> y la <b>Gmail API habilitada</b> en el
          proyecto; si está en modo <b>Prueba</b>, añade esa cuenta como <b>usuario de prueba</b>
          (si no, el permiso caduca a los 7 días y los correos dejan de salir).
        </small>

        <div class="correo-prueba">
          <input class="input-meca" type="email" name="para" form="frm-correo-prueba" placeholder="tucorreo@gmail.com" required>
          <button class="btn-outline btn-meca btn-azul btn-sm" form="frm-correo-prueba">
            <i class="fa-solid fa-paper-plane"></i> Probar envío
          </button>
        </div>
        <small class="campo-ayuda">Guarda los ajustes primero y luego usa "Probar envío".</small>
      </section>
    </div>
  </div>

  <!-- ================= TAB: Zoom ================= -->
  <?php $zc = $cfg['zoom']; ?>
  <div class="tab-panel" data-panel="reuniones" hidden>
    <div class="ajustes-grid">
      <section class="card-base ajuste-card ajuste-card-ancha">
        <?php $rc = Reuniones::conf(); $disp = Reuniones::disponibles(); ?>
        <h2 class="font-display"><i class="fa-solid fa-calendar-check text-secondary"></i> Reuniones</h2>
        <p class="ajuste-ayuda">
          Aquí <b>no se crea ninguna reunión</b>: se definen las reglas que aplican a todos los proyectos.
          Cada reunión se crea en <b>Proyecto → Reuniones → Nueva reunión</b>, y es ahí donde eliges su día y
          su hora, y donde está la casilla <i>«Repetir todas las semanas»</i> con las fichas L M X J V S D
          (por ejemplo, todos los días de lunes a viernes a la misma hora).
        </p>

        <?php if (!$disp): ?>
        <div class="obs-intro reu-vacio">
          <i class="fa-solid fa-triangle-exclamation"></i>
          <span>
            <b>Todavía no puedes crear reuniones.</b> El panel no las inventa: necesita conectarse a Zoom o a
            Google. Hasta que hagas una de las dos cosas, en los proyectos verás «Configurar reuniones» en vez
            del botón «Nueva reunión», y lo de aquí abajo no tiene efecto.
            <br><br>
            <b>Opción A — Zoom.</b> Crea una app <i>Server-to-Server OAuth</i> en
            <a href="https://marketplace.zoom.us/develop/create" target="_blank" rel="noopener">Zoom Marketplace</a>
            y pega Account ID, Client ID y Client Secret en <a href="#zoom-credenciales">Conexión con Zoom</a>
            (aquí abajo), marcando «Activar reuniones de Zoom».
            <br>
            <b>Opción B — Google Meet.</b> En <a href="#tab-acceso">Acceso y respaldo → Acceso al panel</a>
            pon el Client ID y el Client Secret de Google y marca «enviar tareas al Google Calendar».
            Después, cada persona conecta su calendario en <b>Mi perfil → Conectar mi calendario</b>.
            <br><br>
            Con cualquiera de las dos basta. Si configuras las dos, podrás elegir por reunión.
          </span>
        </div>
        <?php endif; ?>

        <div class="campo-doble">
          <label class="campo"><span>Plataforma por defecto</span>
            <?= UI::select('reuniones[plataforma]', ['zoom' => 'Zoom', 'meet' => 'Google Meet'], $rc['plataforma']) ?>
            <small class="campo-ayuda">
              <?php if ($disp && !isset($disp[$rc['plataforma']])): ?>
              <b class="sem-txt-rojo">Ojo:</b> esa plataforma no está configurada, así que ahora mismo
              se usa <b><?= e(reset($disp)) ?></b>.
              <?php else: ?>
              La que se usa salvo que un proyecto tenga la suya propia
              (<b>Editar proyecto → Plataforma de reuniones</b>).
              <?php endif; ?>
            </small>
          </label>
          <label class="campo"><span>Duración por defecto</span>
            <?= UI::select('reuniones[duracion]', Reuniones::duraciones(), (string)$rc['duracion']) ?>
            <small class="campo-ayuda">La que viene marcada al abrir "Nueva reunión".</small>
          </label>
        </div>

        <label class="chk-linea">
          <input type="checkbox" name="reuniones[permitir_elegir]" <?= !empty($rc['permitir_elegir']) ? 'checked' : '' ?>>
          <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
          Dejar que el equipo elija la plataforma en cada reunión
        </label>
        <p class="ajuste-ayuda">Si lo desmarcas, el selector desaparece del formulario y todas salen
          por la plataforma de arriba. El selector solo aparece si las dos están configuradas.</p>

        <label class="chk-linea">
          <input type="checkbox" name="reuniones[agendar]" <?= !empty($rc['agendar']) ? 'checked' : '' ?>>
          <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
          Agendar la reunión en el Google Calendar de cada invitado
        </label>
        <p class="ajuste-ayuda">
          En <b>Meet</b>, quien tenga correo registrado recibe la invitación de Google (con aviso por correo).
          En <b>Zoom</b>, y para quien no tenga correo, se escribe el evento en su calendario usando su propia
          conexión de Google — hace falta que cada persona la active en <b>Mi perfil → Conectar mi calendario</b>.
        </p>

        <label class="campo"><span>Zona horaria de las reuniones</span>
          <input class="input-meca" name="reuniones[zona]" value="<?= e($rc['zona']) ?>" placeholder="vacío = la misma que Zoom (<?= e(Reuniones::zona()) ?>)">
          <small class="campo-ayuda">Se aplica a Zoom y a Google Meet por igual.</small>
        </label>
      </section>

      <section class="card-base ajuste-card ajuste-card-ancha">
        <h2 class="font-display" id="zoom-credenciales"><i class="fa-solid fa-video text-secondary"></i> Conexión con Zoom</h2>
        <p class="ajuste-ayuda">
          Credenciales para que el panel pueda crear reuniones de Zoom, con enlace para entrar y acceso a la grabación.
          Necesitas una app <b>Server-to-Server OAuth</b> en
          <a href="https://marketplace.zoom.us/develop/create" target="_blank" rel="noopener">Zoom Marketplace</a>
          con scopes <code>meeting:write</code>, <code>meeting:read</code> y <code>recording:read</code>.
          <br>La grabación en la nube requiere un plan Zoom de pago (Pro o superior).
        </p>

        <label class="chk-linea">
          <input type="checkbox" name="zoom[activo]" <?= !empty($zc['activo']) ? 'checked' : '' ?>>
          <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
          Activar reuniones de Zoom
        </label>

        <div class="campo-doble">
          <label class="campo"><span>Account ID</span>
            <input class="input-meca" name="zoom[account_id]" value="<?= e($zc['account_id']) ?>" placeholder="de la app S2S OAuth">
          </label>
          <label class="campo"><span>Zona horaria</span>
            <input class="input-meca" name="zoom[zona]" value="<?= e($zc['zona']) ?>" placeholder="America/Guayaquil">
          </label>
        </div>
        <div class="campo-doble">
          <label class="campo"><span>Client ID</span>
            <input class="input-meca" name="zoom[client_id]" value="<?= e($zc['client_id']) ?>">
          </label>
          <label class="campo"><span>Client Secret</span>
            <input class="input-meca" type="password" name="zoom[client_secret]" value="" placeholder="<?= !empty($zc['client_secret']) ? '•••••••• guardado' : '' ?>">
          </label>
        </div>

        <?php
          // Varias licencias: una licencia de Zoom da UNA reunión a la vez. Con más de
          // una, el panel reparte las reuniones y el calendario de horas dice cuál está libre.
          $zCuentas = array_values(array_filter((array)($zc['cuentas'] ?? []), 'is_array'));
          $zFila = function (int $i, array $x): string {
              $n = 'zoom[cuentas][' . $i . ']';
              $propias = !empty($x['propias']);
              return '<div class="zc-fila" data-zc-fila>'
                  . '<input type="hidden" name="' . $n . '[id]" value="' . e((string)($x['id'] ?? '')) . '">'
                  . '<div class="campo-doble">'
                  . '<label class="campo"><span>Nombre</span><input class="input-meca" name="' . $n . '[nombre]" maxlength="40" value="' . e((string)($x['nombre'] ?? '')) . '" placeholder="Ej. Zoom 2"></label>'
                  . '<label class="campo"><span>Correo del anfitrión (el usuario con la licencia)</span><input class="input-meca" type="email" name="' . $n . '[usuario]" maxlength="120" value="' . e((string)($x['usuario'] ?? '')) . '" placeholder="licencia2@innotech-solutions.com.ec"></label>'
                  . '</div>'
                  . '<div class="zc-opciones">'
                  . UI::checkDS($n . '[activa]', !array_key_exists('activa', $x) || !empty($x['activa']), 'Usarla', 'Si la apagas, no se le asignan reuniones nuevas.')
                  . UI::checkDS($n . '[propias]', $propias, 'Es otra cuenta de Zoom (con su propia app)', 'Márcalo si la licencia se compró en otra cuenta de Zoom, no dentro de la de siempre.', 'js-zc-propias')
                  . UI::checkDS($n . '[quitar]', false, 'Quitarla', 'Sus reuniones de antes siguen igual en Zoom.', 'zc-quitar')
                  . '</div>'
                  . '<div class="zc-propias"' . ($propias ? '' : ' hidden') . '>'
                  . '<div class="campo-doble">'
                  . '<label class="campo"><span>Account ID</span><input class="input-meca" name="' . $n . '[account_id]" value="' . e((string)($x['account_id'] ?? '')) . '"></label>'
                  . '<label class="campo"><span>Client ID</span><input class="input-meca" name="' . $n . '[client_id]" value="' . e((string)($x['client_id'] ?? '')) . '"></label>'
                  . '</div>'
                  . '<label class="campo"><span>Client Secret</span><input class="input-meca" type="password" name="' . $n . '[client_secret]" value="" placeholder="' . (!empty($x['client_secret']) ? '•••••••• guardado' : '') . '"></label>'
                  . '</div></div>';
          };
        ?>
        <div class="zc" id="zoom-cuentas" data-zc data-siguiente="<?= count($zCuentas) + 1 ?>">
          <h3 class="zc-tit">Licencias de Zoom <small>Cada licencia da una reunión a la vez</small></h3>
          <p class="ajuste-ayuda">Con más de una licencia caben varias reuniones a la misma hora. Al crear una reunión se elige la cuenta
            o, si no, el panel usa <b>la que esté libre</b>; el calendario de horas dice qué cuenta está libre en cada franja.
            Si la licencia nueva está <b>dentro de la misma cuenta de Zoom</b>, basta su nombre y el correo del usuario que tiene la licencia
            (la app necesita los permisos <code>user:read:admin</code> y <code>meeting:write:admin</code>).
            Si se compró en <b>otra cuenta de Zoom</b>, marca «Es otra cuenta de Zoom» y pon las credenciales de su propia app Server-to-Server.</p>
          <div class="campo-doble">
            <label class="campo"><span>Nombre de esta (la principal)</span>
              <input class="input-meca" name="zoom[nombre]" maxlength="40" value="<?= e((string)($zc['nombre'] ?? '')) ?>" placeholder="Zoom 1">
            </label>
            <label class="campo"><span>Su anfitrión <small>(vacío = el dueño de la app)</small></span>
              <input class="input-meca" type="email" name="zoom[usuario]" maxlength="120" value="<?= e((string)($zc['usuario'] ?? '')) ?>" placeholder="opcional">
            </label>
          </div>
          <div class="zc-lista" data-zc-lista>
            <?php foreach ($zCuentas as $i => $x) echo $zFila($i + 1, $x); ?>
          </div>
          <template data-zc-plantilla><?= $zFila(0, ['nombre' => '', 'activa' => true]) ?></template>
          <button type="button" class="btn-outline btn-meca btn-azul btn-sm" data-zc-agregar><i class="fa-solid fa-plus"></i> Agregar otra licencia</button>
        </div>

        <div class="correo-prueba">
          <span class="ajuste-ayuda" style="flex:1">Guarda primero; luego prueba la conexión con Zoom (con varias licencias, prueba cada una).</span>
          <button class="btn-outline btn-meca btn-azul btn-sm" form="frm-zoom-prueba">
            <i class="fa-solid fa-plug-circle-check"></i> Probar conexión
          </button>
          <?php if (is_file(__DIR__ . '/zoom_drive.php')): /* las grabaciones de Zoom a Google Drive, para liberar espacio */ ?>
          <a class="btn-primary btn-meca btn-sm" href="zoom_drive.php"><?= UI::iconoDS('publicar', 16) ?> Grabaciones a Drive</a>
          <?php endif; ?>
        </div>
      </section>

      <?php
        // WhatsApp (lib/notifications/Whatsapp.php + la pasarela de servicios/whatsapp)
        $waC = class_exists('Whatsapp') ? Whatsapp::conf() : array_replace(Config::defaults()['whatsapp'], (array)($cfg['whatsapp'] ?? []));
        $waCron = json_decode((string)@file_get_contents(__DIR__ . '/data/cron_whatsapp.json'), true);
        $waHace = is_array($waCron) ? time() - (int)($waCron['t'] ?? 0) : null;
      ?>
      <section class="card-base ajuste-card ajuste-card-ancha" id="whatsapp">
        <h2 class="font-display"><i class="fa-brands fa-whatsapp text-secondary"></i> WhatsApp</h2>
        <p class="ajuste-ayuda">
          <b>Encendido:</b> las reuniones avisan por WhatsApp en lugar del correo (invitación, cambios, cancelación y un
          recordatorio antes de empezar) y el código para recuperar la contraseña llega por WhatsApp. A quien no tenga un
          teléfono válido le sigue llegando por correo, y la campana del panel avisa igual.
          <b>Apagado:</b> todo va por correo, como siempre.
          <br>Necesita la pasarela de <code>servicios/whatsapp</code> encendida en cPanel (Setup Node.js App) y el cron
          <code>scripts/cron_whatsapp.php</code> cada minuto. Los pasos están en <code>servicios/whatsapp/README.md</code>.
        </p>

        <label class="chk-linea">
          <input type="checkbox" name="whatsapp[activo]" <?= !empty($waC['activo']) ? 'checked' : '' ?>>
          <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
          Avisar por WhatsApp en lugar del correo
        </label>

        <div class="campo-doble">
          <label class="campo"><span>Dirección de la pasarela</span>
            <input class="input-meca" type="url" name="whatsapp[url]" value="<?= e($waC['url']) ?>" placeholder="https://wa.innotech-solutions.com.ec">
          </label>
          <label class="campo"><span>Token</span>
            <input class="input-meca" type="password" name="whatsapp[token]" value="" autocomplete="off"
                   placeholder="<?= $waC['token'] !== '' ? '•••••••• guardado' : 'el mismo BAILEYS_TOKEN de cPanel' ?>">
          </label>
        </div>
        <label class="campo"><span>Recordatorio antes de cada reunión</span>
          <select class="input-meca" name="whatsapp[recordar_min]">
            <?php foreach ([0 => 'Sin recordatorio', 10 => '10 minutos antes', 15 => '15 minutos antes', 30 => '30 minutos antes', 60 => '1 hora antes'] as $mW => $tW): ?>
            <option value="<?= $mW ?>" <?= (int)$waC['recordar_min'] === $mW ? 'selected' : '' ?>><?= $tW ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <div class="correo-prueba">
          <span class="ajuste-ayuda" style="flex:1">
            <?php if ($waHace !== null && $waHace < 300): ?>
              Cron de WhatsApp corriendo (hace <?= max(1, (int)round($waHace / 60)) ?> min)<?= !empty($waCron['error']) ? ' · ' . e($waCron['error']) : '' ?>.
            <?php else: ?>
              Guarda primero. Falta el cron (cPanel → Cron Jobs, cada minuto): <code>/usr/local/bin/php <?= e(str_replace('\\', '/', __DIR__)) ?>/scripts/cron_whatsapp.php</code>
            <?php endif; ?>
          </span>
          <button type="button" class="btn-outline btn-meca btn-azul btn-sm" data-wa-estado>
            <i class="fa-solid fa-qrcode"></i> Ver estado y vincular
          </button>
          <button class="btn-outline btn-meca btn-azul btn-sm" form="frm-wa-prueba">
            <i class="fa-brands fa-whatsapp"></i> Enviarme una prueba
          </button>
        </div>
      </section>
    </div>
  </div>

  <!-- ================= TAB: Acceso y respaldo ================= -->
  <!-- ================= TAB: Despliegues ================= -->
  <div class="tab-panel" data-panel="deploys" hidden>
    <div class="ajustes-grid">
      <section class="card-base ajuste-card ajuste-card-ancha">
        <h2 class="font-display"><?= UI::icono('Upload') ?> Despliegues al servidor de pruebas</h2>
        <?php
          $dp = configDeploys();
          // Todo el equipo, para los dos selectores. El texto lleva el rol para
          // no confundir a dos personas que se llamen igual.
          $opcDeploy = [];
          foreach ($miembrosDeploy = (new MiembroRepo())->todos() as $m) {
              $opcDeploy[(int)$m['id']] = $m['nombre'] . ' · ' . ($m['rol'] ?? '');
          }
        ?>
        <p class="ajuste-ayuda">
          Aquí se deja dicho todo <b>una vez</b>: a qué proyectos afecta una subida y quién la
          registra. Después, esa persona solo pulsa <b>«Registrar deploy»</b> —un clic, sin
          formularios— y queda la fecha y la hora. El despliegue se lleva consigo todas las tareas
          ya completadas que ningún despliegue anterior había subido, así que nadie marca nada
          tarea por tarea: lo que se terminó anoche entra solo en la subida de mañana.
        </p>

        <label class="chk-linea">
          <input type="checkbox" name="deploys[activo]" <?= $dp['activo'] ? 'checked' : '' ?>>
          <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
          Activar el módulo de despliegues
        </label>

        <label class="campo"><span>Cómo se llama el destino</span>
          <input class="input-meca" name="deploys[entorno]" value="<?= e($dp['entorno']) ?>"
                 placeholder="Servidor de pruebas">
          <small class="campo-ayuda">Sale en el dashboard y en el módulo: «Último cambio subido a…».</small>
        </label>

        <label class="campo"><span>Enlace del servidor</span>
          <input class="input-meca" type="url" name="deploys[url]" value="<?= e($dp['url']) ?>"
                 placeholder="https://…">
          <small class="campo-ayuda">Para abrirlo desde Despliegues y desde la tira del dashboard.</small>
        </label>

        <div class="dep-cfg-fila">
          <label class="campo"><span>Encargados de subir los cambios</span>
            <?= UI::select('deploys[encargados]', $opcDeploy, $dp['encargados'], false, 'select-alto', true) ?>
            <small class="campo-ayuda">
              Los únicos (además de ti) que ven el botón y registran la subida. Ctrl/⌘ + clic para
              marcar varios.
            </small>
          </label>
          <label class="campo"><span>Quién más ve el módulo</span>
            <?= UI::select('deploys[visores]', $opcDeploy, $dp['visores'], false, 'select-alto', true) ?>
            <small class="campo-ayuda">
              Gente que solo consulta: entra, ve la hora de la última subida y qué se subió, pero
              no puede registrar nada.
            </small>
          </label>
        </div>

        <div class="dep-cfg-fila">
          <label class="campo"><span>Proyectos a los que afecta cada subida</span>
            <?php $opcProyDep = [];
                  foreach ((new ProyectoRepo())->todos() as $pp) $opcProyDep[(int)$pp['id']] = $pp['nombre']; ?>
            <?= UI::select('deploys[proyectos]', $opcProyDep, $dp['proyectos'], false, 'select-alto', true) ?>
            <small class="campo-ayuda">
              Se decide <b>aquí una vez</b>: al pulsar «Registrar deploy» la subida se marca en estos
              proyectos, sin preguntarle nada al encargado. Si no marcas ninguno, valen todos.
            </small>
          </label>
          <label class="campo"><span>Equipos que lo ven en el dashboard</span>
            <?php $opcEqDep = [];
                  foreach (Catalogo::equipos() as $ek => $ev) $opcEqDep[$ek] = $ev[0]; ?>
            <?= UI::select('deploys[equipos]', $opcEqDep, $dp['equipos'], false, 'select-alto', true) ?>
            <small class="campo-ayuda">
              Equipos enteros, sin ir persona por persona (p. ej. Analistas). Quien no esté aquí ni
              en las listas de arriba no ve la tira del dashboard.
            </small>
          </label>
        </div>

        <!-- Alias: el nombre con el que quien sube reconoce cada cosa. En el
             panel un proyecto se llama "Equipo Delta", pero quien lo sube al
             servidor lo conoce como "ms-academico", que es lo que ve en la
             carpeta y en el pipeline. Sin esto, al registrar la subida tiene
             que traducir de memoria.

             Se pintan TODOS los proyectos, pero solo se ven los marcados
             arriba: el JS los filtra al vuelo con lo que haya en el selector,
             sin esperar a guardar. Los ocultos siguen enviando su alias, así
             que desmarcar un proyecto un rato no borra lo que ya se escribió. -->
        <?php
          // Horario de subidas (lib/deploys/Cronograma.php): la hora límite para dejar los cambios y los deploys de GitLab
          $cr = $dp['cronograma'];
          $diasCr = [1 => ['L', 'Lunes'], 2 => ['M', 'Martes'], 3 => ['X', 'Miércoles'], 4 => ['J', 'Jueves'], 5 => ['V', 'Viernes'], 6 => ['S', 'Sábado'], 7 => ['D', 'Domingo']];
        ?>
        <div class="dep-crono-cfg">
          <span class="dep-alias-tit"><?= UI::icono('Clock') ?> Horario de subidas</span>
          <p class="ajuste-ayuda">
            Cada proyecto tiene una <b>hora límite</b>: hasta esa hora hay que dejar subidos los cambios, y en
            Despliegues se ve con su cuenta regresiva. Los deploys que terminan bien en GitLab (en la rama que sea,
            p. ej. <b>build</b>) se registran solos en el momento, con su hora real y las tareas completadas de
            sus proyectos, y se avisa a todos.
          </p>
          <label class="chk-linea">
            <input type="checkbox" name="deploys[cronograma][activo]" <?= $cr['activo'] ? 'checked' : '' ?>>
            <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
            Usar el horario de subidas
          </label>
          <div class="dep-cfg-fila">
            <label class="campo"><span>Hora límite</span>
              <input class="input-meca" type="time" name="deploys[cronograma][hora]" value="<?= e($cr['hora']) ?>" required>
              <small class="campo-ayuda">La de todos. Un proyecto puede tener la suya abajo (p. ej. la Agraria a las 15:00).</small>
            </label>
            <div class="campo"><span>Días</span>
              <div class="dep-dias" role="group" aria-label="Días con hora límite">
                <?php foreach ($diasCr as $nD => [$letra, $nombreD]): ?>
                <label class="dep-dia-chk" title="<?= e($nombreD) ?>">
                  <input type="checkbox" name="deploys[cronograma][dias][]" value="<?= $nD ?>" <?= in_array($nD, $cr['dias'], true) ? 'checked' : '' ?>>
                  <span><?= $letra ?></span>
                </label>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
          <div class="dep-cfg-fila">
            <label class="chk-linea">
              <input type="checkbox" name="deploys[cronograma][gitlab]" <?= $cr['gitlab'] ? 'checked' : '' ?>>
              <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
              Registrar solos los deploys que terminan bien en GitLab
            </label>
            <label class="campo"><span>Recordar antes de la hora límite</span>
              <?= UI::select('deploys[cronograma][aviso]', ['0' => 'No avisar antes', '15' => '15 minutos antes', '30' => '30 minutos antes', '60' => '1 hora antes'], (string)$cr['aviso'], false, '') ?>
            </label>
          </div>
          <p class="ajuste-ayuda">
            Para los deploys hace falta el token de GitLab (<a href="#tab-acceso">Acceso y respaldo</a>) y el
            repositorio en cada proyecto. Cuenta como deploy el pipeline que termina bien con algún job de
            deploy; si varios proyectos comparten el repo, el deploy es de todos ellos.
          </p>
        </div>

        <div class="dep-alias">
          <span class="dep-alias-tit">Cómo se llama cada proyecto para quien lo sube, y su hora límite</span>
          <p class="ajuste-ayuda">
            El alias técnico (p. ej. <b>ms-academico</b>). Es lo que sale al registrar la subida y en
            el aviso de confirmación, para no tener que traducir «Equipo Delta» de memoria. Déjalo en
            blanco y se usa el nombre del proyecto. La hora, solo si ese proyecto tiene otra hora límite
            que la general. El correo (o un grupo, como <b>uae@…</b>) recibe un aviso cuando empieza el
            despliegue y otro cuando los cambios ya están disponibles en el servidor de pruebas.
          </p>
          <div class="dep-alias-grid" data-alias-de="deploys[proyectos][]">
            <?php foreach ((new ProyectoRepo())->todos() as $pp): $pidA = (int)$pp['id']; ?>
            <label class="dep-alias-item" data-proy="<?= $pidA ?>"
                   style="--pc:<?= e(ProyectoRepo::colorBase($pp)) ?>">
              <span class="dep-alias-proy">
                <?= UI::icono($pp['icono'] ?? 'FolderOpen') ?>
                <span><?= e($pp['nombre']) ?></span>
              </span>
              <input class="input-meca" name="deploys[alias][<?= $pidA ?>]"
                     value="<?= e($dp['alias'][$pidA] ?? '') ?>"
                     placeholder="sin alias" maxlength="60" spellcheck="false">
              <input class="input-meca dep-alias-hora" type="time" name="deploys[cronograma][horas][<?= $pidA ?>]"
                     value="<?= e($dp['cronograma']['horas'][$pidA] ?? '') ?>" title="Hora límite propia (vacía = la general)"
                     aria-label="Hora límite de <?= e($pp['nombre']) ?>">
              <input class="input-meca dep-alias-correo" type="text" name="deploys[cronograma][correos][<?= $pidA ?>]"
                     value="<?= e($dp['cronograma']['correos'][$pidA] ?? '') ?>" placeholder="avisar por correo a…" spellcheck="false"
                     title="Correo o grupo (p. ej. uae@…): le llega un correo cuando empieza el despliegue y otro cuando los cambios ya están en el servidor de pruebas"
                     aria-label="Correo para avisar los despliegues de <?= e($pp['nombre']) ?>">
            </label>
            <?php endforeach; ?>
          </div>
        </div>

        <label class="chk-linea">
          <input type="checkbox" name="deploys[ver_po]" <?= $dp['ver_po'] ? 'checked' : '' ?>>
          <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
          Que los Product Owner y Scrum Masters lo vean siempre
        </label>
        <p class="ajuste-ayuda">
          Es para quien se hizo el módulo: saber cuándo probar sin preguntar por chat. Si lo
          apagas, solo entran las personas que marques arriba.
        </p>
      </section>
    </div>
  </div>

  <div class="tab-panel" data-panel="acceso" hidden>
    <div class="ajustes-grid">
      <section class="card-base ajuste-card">
        <h2 class="font-display"><i class="fa-brands fa-google text-secondary"></i> Acceso al panel</h2>
        <?php $gl = (array)($cfg['google_login'] ?? []); ?>
        <label class="chk-linea">
          <input type="checkbox" name="google_login[activo]" <?= !empty($gl['activo']) ? 'checked' : '' ?>>
          <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
          Permitir entrar con cuenta de Google
        </label>
        <p class="ajuste-ayuda">
          Solo entran los correos que ya existen como colaboradores. Si dejas vacías las credenciales,
          se reutilizan las del correo (API de Gmail). Registra esta <b>URI de redirección</b> en
          <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener">Google Cloud Console</a>:
        </p>
        <div class="chip-copiar" style="margin-bottom:6px">
          <code><?= e(GoogleLogin::redirectUri()) ?></code>
          <button type="button" class="accion-btn btn-copiar" data-copiar="<?= e(GoogleLogin::redirectUri()) ?>" title="Copiar"><i class="fa-regular fa-copy"></i></button>
        </div>
        <div class="campo-doble">
          <label class="campo"><span>Client ID (opcional)</span>
            <input class="input-meca" name="google_login[client_id]" value="<?= e($gl['client_id'] ?? '') ?>" placeholder="usa el del correo si lo dejas vacío">
          </label>
          <label class="campo"><span>Client Secret (opcional)</span>
            <input class="input-meca" type="password" name="google_login[client_secret]" value="" placeholder="<?= !empty($gl['client_secret']) ? '•••••••• guardado' : '' ?>">
          </label>
        </div>
        <label class="chk-linea">
          <input type="checkbox" name="google_login[vincular_por_nombre]" <?= !empty($gl['vincular_por_nombre']) ? 'checked' : '' ?>>
          <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
          Reconocer por nombre y apellido si el correo aún no está registrado
        </label>
        <label class="chk-linea">
          <input type="checkbox" name="google_login[calendario]" <?= !empty($gl['calendario']) ? 'checked' : '' ?>>
          <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
          Enviar las tareas al Google Calendar de cada responsable
        </label>
        <small class="campo-ayuda">
          Cuando una tarea tiene fecha, se crea un evento en el Google Calendar de su
          responsable. Cada persona debe <b>volver a entrar con Google</b> una vez para
          conceder el permiso de calendario (en Google Cloud Console agrega el scope
          <code>calendar.events</code> a la pantalla de consentimiento).
        </small>
        <small class="campo-ayuda">
          Con esto, la cuenta de Google «Jaione Cherres» entra como la colaboradora
          Jaione Cherres y su correo queda vinculado solo. Requiere que el nombre
          calce completo y que esa persona todavía no tenga correo.
          <b>Apágalo</b> si prefieres registrar tú cada correo a mano.
        </small>

      </section>

      <section class="card-base ajuste-card">
        <h2 class="font-display"><i class="fa-solid fa-user-plus text-secondary"></i> Registro de cuentas</h2>
        <?php $rg = Auth::registro(); ?>
        <label class="chk-linea">
          <input type="checkbox" name="registro[abierto]" <?= $rg['abierto'] ? 'checked' : '' ?>>
          <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
          Dejar que alguien cree su cuenta desde el login
        </label>
        <p class="ajuste-ayuda">
          La cuenta se crea <b>con Google</b>, que verifica el correo, y registrarse
          <b>no da acceso</b>: queda una solicitud que apruebas o rechazas en
          <a href="equipo.php">Equipo</a>. Hasta que la apruebes, esa persona no existe como
          colaborador (no sale en tareas, proyectos ni selectores).
        </p>
        <?php if (!GoogleLogin::listo()): ?>
        <p class="ajuste-ayuda ajuste-aviso">
          <i class="fa-solid fa-triangle-exclamation"></i>
          Necesita el <b>acceso con Google</b> de aquí arriba: sin él, la pantalla de registro
          avisa de que no está disponible.
        </p>
        <?php endif; ?>
        <label class="campo">
          <span>Dominios de correo permitidos</span>
          <input class="input-meca" name="registro[dominios]" value="<?= e($rg['dominios']) ?>"
                 placeholder="itb.edu.ec, innotech.ec">
        </label>
        <small class="campo-ayuda">
          Separados por comas. Se aceptan también sus subdominios (<code>mail.itb.edu.ec</code>).
          Déjalo vacío para admitir cualquier cuenta de Google.
        </small>
        <label class="chk-linea">
          <input type="checkbox" name="registro[avisar]" <?= $rg['avisar'] ? 'checked' : '' ?>>
          <span class="chk-caja"><i class="fa-solid fa-check"></i></span>
          Avisarme por correo de cada solicitud nueva
        </label>
        <small class="campo-ayuda">
          Se envía a todos los administradores con correo registrado
          <?php $ae = trim((string)($cfg['correo']['admin_email'] ?? '')); ?>
          <?= $ae !== '' ? 'y a ' . e($ae) . '.' : '(y al correo de contacto, si lo pones en Correo).' ?>
          Necesita el correo del panel configurado.
        </small>
      </section>

      <section class="card-base ajuste-card">
        <h2 class="font-display"><i class="fa-brands fa-github text-secondary"></i> Repositorios (GitHub y GitLab)</h2>
        <p class="ajuste-ayuda">
          El panel reconoce el proveedor por la dirección del repositorio, así que basta
          con pegar el enlace en cada proyecto. Los tokens son opcionales: sirven para leer
          repos privados y para no quedarse sin cuota de la API.
        </p>
        <label class="campo">
          <span><i class="fa-brands fa-github"></i> Token de GitHub (opcional)</span>
          <input class="input-meca" type="password" name="github_token" value="" placeholder="<?= !empty($cfg['github_token']) ? '•••••••• guardado' : 'ghp_...' ?>">
        </label>
        <small class="campo-ayuda">
          Para el mapa de actividad de repos privados y más cuota de la API.
          Créalo en <a href="https://github.com/settings/tokens" target="_blank" rel="noopener">github.com/settings/tokens</a> con permiso de solo lectura de repos.
        </small>

        <label class="campo">
          <span><i class="fa-brands fa-gitlab"></i> Token de GitLab (opcional)</span>
          <input class="input-meca" type="password" name="gitlab_token" value="" placeholder="<?= !empty($cfg['gitlab_token']) ? '•••••••• guardado' : 'glpat-...' ?>">
        </label>
        <small class="campo-ayuda">
          Token personal con permiso <code>read_api</code>. Créalo en tu propio GitLab, en
          <code>/-/user_settings/personal_access_tokens</code> (Preferencias → Access tokens);
          si usas <a href="https://gitlab.com/-/user_settings/personal_access_tokens" target="_blank" rel="noopener">gitlab.com</a>,
          ahí mismo. Sin token solo se leen repos públicos: los privados contestan
          «404 Project Not Found» y el gráfico de aportes se queda vacío.
        </small>

        <label class="campo">
          <span>Instancia propia de GitLab (opcional)</span>
          <input class="input-meca" name="gitlab_host" value="<?= e($cfg['gitlab_host'] ?? '') ?>" placeholder="git.miempresa.com">
        </label>
        <small class="campo-ayuda">
          Solo si tu GitLab está en un dominio que no lleva «gitlab» en el nombre; si no,
          se detecta solo. Puedes poner varios separados por coma. El token de arriba se
          usa para todos, así que si son instancias distintas usa una sola aquí.
        </small>
      </section>

      <!-- Panorama: el trabajo del panel entero en un JSON. Armar ese contexto a
           mano —ir proyecto por proyecto exportando tareas y luego pegar a ojo
           los requerimientos— llevaba un rato cada vez que había que contar en
           qué anda el equipo o preguntarle algo a Claude sobre todo el trabajo. -->
      <section class="card-base ajuste-card">
        <h2 class="font-display"><?= UI::icono('Dashboard') ?> Panorama completo</h2>
        <p class="ajuste-ayuda">
          Un archivo con <b>todo el trabajo del panel, por proyecto</b>: cada aplicativo con <b>todas</b> sus
          tareas —terminadas o no—, sus observaciones y sus subidas al servidor de pruebas, más los requerimientos
          sueltos, que no pertenecen a ninguno. Lleva un resumen por aplicativo —cuántas tareas en
          cada estado, cuántas terminadas de verdad y cuántas sin subir— y uno general.
          Sirve para pasárselo a Claude con todo el contexto de una, o para dejar un corte de lo hecho.
          <b>No lleva personas</b>: es un retrato de qué hay y en qué estado, no de quién hace qué.
        </p>
        <div class="respaldo-acciones">
          <button class="btn-primary btn-meca" form="frm-panorama">
            <?= UI::icono('ArrangeSquare') ?> Descargar panorama (.json)
          </button>
        </div>
      </section>

      <section class="card-base ajuste-card">
        <h2 class="font-display"><i class="fa-solid fa-file-arrow-down text-secondary"></i> Respaldo de la configuración</h2>
        <p class="ajuste-ayuda">
          Descarga todos estos ajustes en un archivo y súbelo en otra instalación
          (por ejemplo, del panel local al servidor) para no volver a escribirlos a mano.
          <b>El archivo lleva tus claves en texto plano</b>: guárdalo en un lugar seguro
          y bórralo cuando termines.
        </p>
        <div class="respaldo-acciones">
          <button class="btn-outline btn-meca btn-azul" form="frm-config-exportar">
            <i class="fa-solid fa-download"></i> Exportar configuración
          </button>
          <label class="respaldo-archivo">
            <input type="file" name="archivo" accept="application/json,.json" form="frm-config-importar" required>
            <span><i class="fa-solid fa-file-arrow-up"></i> Elegir archivo .json</span>
          </label>
          <button class="btn-primary btn-meca" form="frm-config-importar">
            <i class="fa-solid fa-upload"></i> Importar
          </button>
        </div>
      </section>
    </div>
  </div>

  <footer class="ajustes-guardar">
    <button type="submit" class="btn-primary btn-meca btn-agregar"><i class="fa-solid fa-floppy-disk"></i> Guardar ajustes</button>
  </footer>
</form>

<!-- Form auxiliar para el correo de prueba (asociado via atributo form) -->
<form id="frm-correo-prueba" method="post" action="actions.php">
  <input type="hidden" name="accion" value="correo_prueba">
</form>
<form id="frm-zoom-prueba" method="post" action="actions.php">
  <input type="hidden" name="accion" value="zoom_prueba">
</form>
<form id="frm-wa-prueba" method="post" action="actions.php">
  <input type="hidden" name="accion" value="whatsapp_prueba">
</form>

<!-- WhatsApp: estado de la pasarela y QR para vincular el número -->
<dialog id="dlg-wa-estado" class="dlg-meca">
  <div class="dlg-form">
    <header>
      <h3 class="font-display"><i class="fa-brands fa-whatsapp text-secondary"></i> WhatsApp del panel</h3>
      <button type="button" class="dlg-close" onclick="this.closest('dialog').close()"><i class="fa-solid fa-xmark"></i></button>
    </header>
    <div class="wa-estado" data-wa-cuerpo>
      <p class="ajuste-ayuda">Consultando la pasarela…</p>
    </div>
  </div>
</dialog>
<script>
(() => {
  const btn = document.querySelector('[data-wa-estado]');
  const dlg = document.getElementById('dlg-wa-estado');
  if (!btn || !dlg || !dlg.showModal) return;
  const cuerpo = dlg.querySelector('[data-wa-cuerpo]');
  const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  let reloj = null;
  async function consultar() {
    const datos = new FormData();
    datos.append('accion', 'whatsapp_estado');
    let j = null;
    try {
      const r = await fetch('actions.php', { method: 'POST', body: datos, credentials: 'same-origin' });
      j = await r.json();
    } catch (e) { j = { ok: false, error: 'No se pudo consultar el panel.' }; }
    if (!dlg.open) return;
    const cola = j.cola ? '<p class="ajuste-ayuda">En cola: ' + j.cola.pendientes + ' · fallidos en 24 h: ' + j.cola.fallidos + '</p>' : '';
    if (!j.ok) {
      cuerpo.innerHTML = '<p class="wa-estado__malo"><i class="fa-solid fa-triangle-exclamation"></i> ' + esc(j.error) + '</p>';
    } else if (j.conectado) {
      cuerpo.innerHTML = '<p class="wa-estado__bien"><i class="fa-solid fa-circle-check"></i> Vinculado' + (j.numero ? ' al número <b>+' + esc(j.numero) + '</b>' : '') + '.</p>'
        + '<p class="ajuste-ayuda">Ya puede avisar las reuniones y mandar los códigos. Para cambiar de número, desvincúlalo desde el teléfono (WhatsApp → Dispositivos vinculados) y vuelve a abrir esta ventana.</p>' + cola;
      return;                                   // vinculado: ya no hace falta seguir preguntando
    } else if (j.qr) {
      cuerpo.innerHTML = '<p class="ajuste-ayuda">En el teléfono del número del panel: WhatsApp → <b>Dispositivos vinculados</b> → <b>Vincular un dispositivo</b>, y escanea este código.</p>'
        + '<img class="wa-estado__qr" src="' + esc(j.qr) + '" alt="Código QR para vincular WhatsApp" width="280" height="280">' + cola;
    } else {
      cuerpo.innerHTML = '<p class="ajuste-ayuda">La pasarela está preparando el código QR…</p>' + cola;
    }
    reloj = setTimeout(consultar, 4000);        // el QR cambia cada pocos segundos
  }
  btn.addEventListener('click', () => {
    cuerpo.innerHTML = '<p class="ajuste-ayuda">Consultando la pasarela…</p>';
    dlg.showModal();
    consultar();
  });
  dlg.addEventListener('close', () => { clearTimeout(reloj); reloj = null; });
})();
</script>

<!-- Respaldo: exportar (descarga) e importar (subida de un config.json) -->
<form id="frm-config-exportar" method="post" action="actions.php" data-descarga>
  <input type="hidden" name="accion" value="config_exportar">
</form>
<form id="frm-config-importar" method="post" action="actions.php" enctype="multipart/form-data"
      data-confirmar="Se reemplazarán los ajustes actuales con los del archivo. Tus proyectos, tareas y personas no se tocan."
      data-confirmar-titulo="¿Importar configuración?" data-confirmar-ok="Sí, importar">
  <input type="hidden" name="accion" value="config_importar">
</form>

<!-- Panorama completo (descarga). data-descarga: sin eso el JS deja el spinner
     girando para siempre, porque una descarga no recarga la página. -->
<form id="frm-panorama" method="post" action="actions.php" data-descarga>
  <input type="hidden" name="accion" value="panorama_json">
</form>

<!-- Plantillas para filas nuevas -->
<template id="tpl-et">
  <div class="mc-fila mf-estado editando">
    <input type="hidden" name="et[__i__][key]" value="">
    <input class="input-meca input-icono" name="et[__i__][icono]" value="fa-circle-dot" title="Ícono (clase Font Awesome)">
    <input class="mc-fila-dato" name="et[__i__][label]" maxlength="24" value="" placeholder="Nuevo estado...">
    <input type="color" name="et[__i__][color]" value="#2B76F7" title="Color">
    <label class="chk-final" title="Cuenta como completada">
      <input type="checkbox" name="et[__i__][final]">
      <i class="fa-solid fa-flag-checkered"></i>
    </label>
    <button type="button" class="accion-btn accion-peligro btn-quitar-fila" title="Eliminar"><i class="fa-solid fa-trash"></i></button>
  </div>
</template>
<template id="tpl-pr">
  <div class="mc-fila mf-prio editando">
    <input type="hidden" name="pr[__i__][key]" value="">
    <input class="input-meca input-icono" name="pr[__i__][icono]" value="fa-equals" title="Ícono (clase Font Awesome)">
    <input class="mc-fila-dato" name="pr[__i__][label]" maxlength="24" value="" placeholder="Nueva prioridad...">
    <input type="color" name="pr[__i__][color]" value="#F7931E" title="Color">
    <button type="button" class="accion-btn accion-peligro btn-quitar-fila" title="Eliminar"><i class="fa-solid fa-trash"></i></button>
  </div>
</template>
<template id="tpl-eqs">
  <div class="mc-fila mf-simple editando">
    <input type="hidden" name="eqs[__i__][key]" value="">
    <input class="input-meca input-icono" name="eqs[__i__][icono]" value="fa-users" title="Ícono (clase Font Awesome)">
    <input class="mc-fila-dato" name="eqs[__i__][label]" maxlength="24" value="" placeholder="Nuevo equipo...">
    <button type="button" class="accion-btn accion-peligro btn-quitar-fila" title="Eliminar"><i class="fa-solid fa-trash"></i></button>
  </div>
</template>
<template id="tpl-rl">
  <div class="mc-fila editando">
    <input class="mc-fila-dato" name="rl[]" maxlength="40" value="" placeholder="Nuevo rol...">
    <button type="button" class="accion-btn btn-editar-fila" title="Listo"><i class="fa-solid fa-check"></i></button>
    <button type="button" class="accion-btn accion-peligro btn-quitar-fila" title="Eliminar"><i class="fa-solid fa-trash"></i></button>
  </div>
</template>
<template id="tpl-ep">
  <div class="mc-fila mf-simple editando">
    <input type="hidden" name="ep[__i__][key]" value="">
    <input class="input-meca input-icono" name="ep[__i__][icono]" value="fa-flag" title="Ícono (clase Font Awesome)">
    <input class="mc-fila-dato" name="ep[__i__][label]" maxlength="24" value="" placeholder="Nuevo estado...">
    <button type="button" class="accion-btn accion-peligro btn-quitar-fila" title="Eliminar"><i class="fa-solid fa-trash"></i></button>
  </div>
</template>

<!-- Modal: Temporada navideña (la tarjeta está en Ajustes → Identidad) -->
<?php $nvM = UI::navidad(); ?>
<dialog class="ds-modal" id="dlg-navidad" aria-labelledby="dlg-nv-t">
  <form method="post" action="actions.php" class="ds">
    <input type="hidden" name="accion" value="navidad_conf">
    <header class="ds-modal__head">
      <span class="mc-tile mc-tile--sm mc-tile--azul" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18"><path d="M12 2.5l2.4 5.6 6.1.6-4.6 4 1.4 6-5.3-3.2-5.3 3.2 1.4-6-4.6-4 6.1-.6z" fill="#F1D27A" stroke="#9C7A12" stroke-width="1" stroke-linejoin="round"/></svg></span>
      <div><h2 class="ds-modal__title" id="dlg-nv-t">Temporada navideña</h2>
        <p class="ds-modal__sub">Se enciende para todo el panel y se apaga sola al pasar la fecha final.</p></div>
      <button type="button" class="mc-iconbtn mc-iconbtn--sm" data-cerrar-dlg aria-label="Cerrar"><?= UI::iconoDS('cerrar', 18) ?></button>
    </header>
    <div class="ds-modal__body nvaj-form">
      <?= UI::checkDS('activa', $nvM['activa'], 'Encendida para todo el panel', 'Solo se ve entre estas fechas: antes y después el panel luce como siempre, sin que nadie la apague.') ?>
      <div class="campo-doble">
        <label class="campo"><span>Desde</span><input class="input-meca" type="date" name="inicio" value="<?= e($nvM['inicio']) ?>" required></label>
        <label class="campo"><span>Hasta</span><input class="input-meca" type="date" name="fin" value="<?= e($nvM['fin']) ?>" required></label>
      </div>
      <?= UI::checkDS('copos', $nvM['copos'], 'Copos en el menú', 'Unos pocos copos, dorados y blancos, cayendo despacio solo en el menú lateral.') ?>
      <?= UI::checkDS('santa', $nvM['santa'], 'Papá Noel en las esquinas', 'Una vez por hora aparece en 3D en una esquina de abajo, saluda y se va (unos segundos).') ?>
    </div>
    <footer class="ds-modal__foot">
      <button type="button" class="mc-btn mc-btn--ghost mc-btn--md" data-cerrar-dlg><span class="mc-btn__label">Cancelar</span></button>
      <button class="mc-btn mc-btn--primary mc-btn--md"><?= UI::iconoDS('check', 18) ?><span class="mc-btn__label">Guardar</span></button>
    </footer>
  </form>
</dialog>

<?php $anM = UI::anioNuevo(); ?>
<dialog class="ds-modal" id="dlg-anionuevo" aria-labelledby="dlg-an-t">
  <form method="post" action="actions.php" class="ds">
    <input type="hidden" name="accion" value="anionuevo_conf">
    <header class="ds-modal__head">
      <span class="mc-tile mc-tile--sm mc-tile--amarillo" aria-hidden="true"><svg viewBox="0 0 24 24" width="18" height="18"><g stroke-width="1.8" stroke-linecap="round"><path d="M12 12V3" stroke="#C9A227"/><path d="M12 12l6.4-6.4" stroke="#E23B3B"/><path d="M12 12h9" stroke="#22A45D"/><path d="M12 12l6.4 6.4" stroke="#2B76F7"/><path d="M12 12v9" stroke="#F5C518"/><path d="M12 12l-6.4 6.4" stroke="#EC6FA8"/><path d="M12 12H3" stroke="#F97316"/><path d="M12 12L5.6 5.6" stroke="#8B5CF6"/></g></svg></span>
      <div><h2 class="ds-modal__title" id="dlg-an-t">Año nuevo · año viejo</h2>
        <p class="ds-modal__sub">Se enciende para todo el panel, se apaga sola al pasar la fecha final y apaga la Navidad.</p></div>
      <button type="button" class="mc-iconbtn mc-iconbtn--sm" data-cerrar-dlg aria-label="Cerrar"><?= UI::iconoDS('cerrar', 18) ?></button>
    </header>
    <div class="ds-modal__body nvaj-form">
      <?= UI::checkDS('activa', $anM['activa'], 'Encendido para todo el panel', 'Solo se ve entre estas fechas. Al encenderlo, la temporada navideña se apaga.') ?>
      <div class="campo-doble">
        <label class="campo"><span>Desde</span><input class="input-meca" type="date" name="inicio" value="<?= e($anM['inicio']) ?>" required></label>
        <label class="campo"><span>Hasta</span><input class="input-meca" type="date" name="fin" value="<?= e($anM['fin']) ?>" required></label>
      </div>
      <?= UI::checkDS('cabala', $anM['cabala'], 'La cábala del color', 'Cada quien elige con qué color recibe el año (amarillo: requerimientos a montón; rojo: cero pipelines fallando; verde: todo pasa a la primera…) y el panel se tiñe de ese color. Con las otras cábalas: las uvas, las maletas, las lentejas.') ?>
      <?= UI::checkDS('monigote', $anM['monigote'], 'El monigote del año viejo', 'Un año viejo en 3D, el mismo para todos: cada quien le mete sus golpes y una tabla dice quién le ha pegado más. Se le prende fuego, lee su testamento y queda en ceniza.') ?>
      <label class="campo"><span>Vida del año viejo</span><input class="input-meca" type="number" name="vida" min="100" max="1000000" step="100" value="<?= (int)$anM['vida'] ?>" required>
        <small class="campo-ayuda">Cuánto aguanta entre todos antes de caerse. El puño quita 1; el palo 3, el fierro 6, la laptop 12 y la camareta 30. Lo que ya le quitaron se queda.</small></label>
      <?= UI::checkDS('claude', $anM['claude'], 'La mascota de Claude Code al lado', 'Otro año viejo, chiquito y con menos vida: la mascota de Claude Code. Se le pega igual, con las mismas herramientas, y se quema junto con el otro.') ?>
      <label class="campo"><span>Vida de la mascota de Claude Code</span><input class="input-meca" type="number" name="vida_claude" min="100" max="1000000" step="100" value="<?= (int)$anM['vida_claude'] ?>" required>
        <small class="campo-ayuda">La suya aparte; lo que le quitan también suma en la tabla de quién le ha pegado más.</small></label>
      <?= UI::checkDS('herr_libres', $anM['herr_libres'], 'Todas las herramientas desbloqueadas', 'Palo, fierro, laptop y camareta para todos. Apagado, cada una se desbloquea con 1, 5, 10 y 20 tareas terminadas en los últimos 7 días.') ?>
      <?= UI::checkDS('pirotecnia', $anM['pirotecnia'], 'Mini pirotecnia en el menú', 'Unos fuegos chiquitos que revientan de vez en cuando detrás de los íconos del menú. Con «reducir movimiento» no salen.') ?>
      <?= UI::checkDS('fuegos', $anM['fuegos'], 'Fuegos artificiales', 'Al quemar el año viejo y al llegar la medianoche, unos segundos. Con «reducir movimiento» no salen.') ?>
    </div>
    <footer class="ds-modal__foot">
      <button type="button" class="mc-btn mc-btn--ghost mc-btn--md" data-cerrar-dlg><span class="mc-btn__label">Cancelar</span></button>
      <button class="mc-btn mc-btn--primary mc-btn--md"><?= UI::iconoDS('check', 18) ?><span class="mc-btn__label">Guardar</span></button>
    </footer>
  </form>
</dialog>

<?php UI::fin(); ?>
